<?php
/**
 * Bolt magento2 plugin
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * @category   Bolt
 * @package    Bolt_Boltpay
 * @copyright  Copyright (c) 2017-2023 Bolt Financial, Inc (https://www.boltapp.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Controller\Order;

use Exception;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\App\ObjectManager;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Quote\Model\Quote;
use Bolt\Boltpay\Helper\Order as OrderHelper;
use Bolt\Boltpay\Helper\Config as ConfigHelper;
use Bolt\Boltpay\Helper\Cart as CartHelper;
use Magento\Sales\Model\Order;
use Bolt\Boltpay\Helper\Bugsnag;

/**
 * Class Save.
 * Converts / saves the quote into an order.
 * Updates the order payment/transaction info. Closes the quote / order session.
 */
class Save extends Action
{
    /**
     * @var JsonFactory
     */
    private $resultJsonFactory;

    /** @var CheckoutSession */
    private $checkoutSession;

    /**
     * @var OrderHelper
     */
    private $orderHelper;

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var Bugsnag
     */
    private $bugsnag;

    /**
     * @var DataObjectFactory
     */
    private $dataObjectFactory;

    /**
     * @var CustomerSession
     */
    private $customerSession;

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param CheckoutSession $checkoutSession
     * @param OrderHelper $orderHelper
     * @param ConfigHelper $configHelper
     * @param Bugsnag $bugsnag
     * @param DataObjectFactory $dataObjectFactory
     * @param CustomerSession|null $customerSession
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        CheckoutSession $checkoutSession,
        OrderHelper $orderHelper,
        configHelper $configHelper,
        Bugsnag $bugsnag,
        DataObjectFactory $dataObjectFactory,
        ?CustomerSession $customerSession = null
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $resultJsonFactory;
        $this->checkoutSession   = $checkoutSession;
        $this->orderHelper       = $orderHelper;
        $this->configHelper      = $configHelper;
        $this->bugsnag           = $bugsnag;
        $this->dataObjectFactory = $dataObjectFactory;
        $this->customerSession   = $customerSession ?: ObjectManager::getInstance()->get(CustomerSession::class);
    }

    /**
     * @return Json
     * @throws Exception
     */
    public function execute()
    {
        $reference = null;
        $sessionQuote = null;
        // set once saveUpdateOrder() may have swapped the session quote (Order::prepareQuote -> loadSession)
        $sessionMayHoldOrderQuote = false;
        try {
            // read the raw id first: getQuote() drops an inactive (immutable) quote id from the session
            $sessionQuoteId = $this->checkoutSession->getQuoteId();
            $sessionQuote = $this->checkoutSession->getQuote();
            // get the transaction reference parameter
            $reference = $this->getRequest()->getParam('reference');
            // the Bolt checkout callbacks post the reference, so one in a link or a redirect is refused
            if ($this->getRequest() instanceof HttpRequest && !$this->getRequest()->isPost()) {
                throw new Exception('Invalid request method.');
            }
            // call order save and update
            $sessionMayHoldOrderQuote = true;
            list($quote, $order) = $this->orderHelper->saveUpdateOrder($reference);

            if (!$order || !$quote) {
                throw new Exception('save and update order call failed');
            }

            // The shopper may have logged in with Bolt SSO for this order before it was saved here.
            // The pending link is kept in this checkout session, so it only matches the session's own order.
            try {
                $this->orderHelper->linkSsoPendingOrder($order);
            } catch (Exception $linkException) {
                $this->bugsnag->notifyException($linkException);
            }

            // The reference is posted by the browser, so it can name anyone's transaction. Saving the order
            // is what the Bolt webhook does anyway, but the order is only put into this checkout session
            // (and so shown on its success page) when its quote belongs to this session.
            $sessionQuoteIds = [$sessionQuoteId, $sessionQuote ? $sessionQuote->getId() : null];
            if ($this->isQuoteBoundToSession($quote, $sessionQuoteIds)) {
                if ($sessionQuote && $sessionQuote->getId() != $quote->getId()) {
                    // If we had quote linked to session and it's not immutableQuote
                    // then we in product page, non-pre-auth checkout flow
                    // Session quote represents regular cart and we want to save it and restore after order creation
                    $this->replaceQuote($sessionQuote);
                } else {
                    // clear the session data
                    $this->replaceQuote($quote);
                }
                //Clear quote session
                $this->clearQuoteSession($quote);
                //Clear order session
                $this->clearOrderSession($order);
                $sessionMayHoldOrderQuote = false;
            } else {
                $this->bugsnag->notifyError(
                    'Order save',
                    'quote ' . $quote->getId() . ' for the posted reference does not belong to the checkout session'
                );
                // creating the order put its quote into this session, so give the caller their own cart back
                $this->restoreSessionQuote($sessionQuote);
                $sessionMayHoldOrderQuote = false;
            }

            // return the success page redirect URL
            $result = $this->resultJsonFactory->create();
            return $result->setData([
                'status' => 'success',
                'success_url' => $this->_url->getUrl($this->configHelper->getSuccessPageRedirect()),
            ]);
        } catch (Exception $e) {
            $this->bugsnag->notifyException($e);
            if ($sessionMayHoldOrderQuote) {
                // a failed order creation can leave the transaction's quote, with its addresses and email,
                // active in this session
                try {
                    $this->restoreSessionQuote($sessionQuote);
                } catch (Exception $restoreException) {
                    $this->bugsnag->notifyException($restoreException);
                }
            }
            $result = $this->resultJsonFactory->create();
            $result->setHttpResponseCode(422);
            // the exception text can name quotes, orders or Bolt API errors, so it goes to Bugsnag only
            return $result->setData([
                'status' => 'error',
                'code' => 6009,
                'message' => (string)__('The order could not be saved.'),
                'reference' => is_scalar($reference) ? (string)$reference : null,
            ]);
        }
    }

    /**
     * Put the caller's own cart back into the checkout session, or empty it if they had none
     *
     * @param Quote|null $sessionQuote the session quote read before the order was saved
     *
     * @return void
     */
    private function restoreSessionQuote($sessionQuote)
    {
        if ($sessionQuote && $sessionQuote->getId()) {
            $this->replaceQuote($sessionQuote);
        } else {
            $this->checkoutSession->clearQuote();
        }
    }

    /**
     * Whether the quote Bolt returned for the reference belongs to the shopper's own session:
     * - the session holds it or its Bolt parent quote (cart page checkout, or the immutable quote
     *   put into the session by the create_order hook)
     * - it was assigned to the logged in customer
     * - it is a guest product page checkout quote. Bolt creates those server-to-server, so nothing ties
     *   them to the browser; they keep the previous behaviour so the shopper still gets the success page
     *
     * @param Quote $quote
     * @param array $sessionQuoteIds
     *
     * @return bool
     */
    private function isQuoteBoundToSession($quote, array $sessionQuoteIds)
    {
        $quoteId = (string)$quote->getId();
        $parentQuoteId = (string)$quote->getBoltParentQuoteId();

        foreach ($sessionQuoteIds as $sessionQuoteId) {
            $sessionQuoteId = (string)$sessionQuoteId;
            if ($sessionQuoteId !== '' && ($sessionQuoteId === $quoteId || $sessionQuoteId === $parentQuoteId)) {
                return true;
            }
        }

        $customerId = (string)$this->customerSession->getCustomerId();
        if ($customerId !== '' && $customerId === (string)$quote->getCustomerId()) {
            return true;
        }

        return (int)$quote->getBoltCheckoutType() === CartHelper::BOLT_CHECKOUT_TYPE_PPC
            && !$quote->getCustomerId();
    }

    /**
     * @param Quote $quote
     * @return void
     */
    private function replaceQuote($quote)
    {
        $this->checkoutSession->replaceQuote($quote);
    }

    /**
     * Clear quote session after successful order
     *
     * @param Quote $quote
     *
     * @return void
     */
    private function clearQuoteSession($quote)
    {
        $this->checkoutSession->setLastQuoteId($quote->getId())
                              ->setLastSuccessQuoteId($quote->getId())
                              ->clearHelperData();
    }

    /**
     * Clear order session after successful order
     *
     * @param Order $order
     *
     * @return void
     */
    private function clearOrderSession($order)
    {
        $this->checkoutSession->setLastOrderId($order->getId())
                              ->setLastRealOrderId($order->getIncrementId())
                              ->setLastOrderStatus($order->getStatus());
    }
}
