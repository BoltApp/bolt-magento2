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
 *
 * @copyright  Copyright (c) 2017-2023 Bolt Financial, Inc (https://www.boltapp.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Model\Api;

use Bolt\Boltpay\Api\ExternalCustomerEntityRepositoryInterface as ExternalCustomerEntityRepository;
use Bolt\Boltpay\Api\OAuthRedirectInterface;
use Bolt\Boltpay\Helper\Bugsnag;
use Bolt\Boltpay\Helper\Cart as CartHelper;
use Bolt\Boltpay\Helper\FeatureSwitch\Decider as DeciderHelper;
use Bolt\Boltpay\Helper\Hook;
use Bolt\Boltpay\Helper\Log as LogHelper;
use Bolt\Boltpay\Helper\Session as SessionHelper;
use Bolt\Boltpay\Helper\SSOHelper;
use Bolt\Boltpay\Helper\SSOStateHelper;
use Bolt\Boltpay\Helper\Config;
use Exception;
use Magento\Customer\Api\CustomerRepositoryInterface as CustomerRepository;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Customer\Model\CustomerFactory;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\UrlInterface as Url;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Framework\Webapi\Rest\Response;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Sales\Api\OrderRepositoryInterface as OrderRepository;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Customer\Model\EmailNotification;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Framework\Session\Config\ConfigInterface as SessionConfigInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\App\PageCache\FormKey as CookieFormKey;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Bolt\Boltpay\Block\Js;

class OAuthRedirect implements OAuthRedirectInterface
{
    /**
     * @var Response
     */
    private $response;

    /**
     * @var DeciderHelper
     */
    private $deciderHelper;

    /**
     * @var SSOHelper
     */
    private $ssoHelper;

    /**
     * @var LogHelper
     */
    private $logHelper;

    /**
     * @var CartHelper
     */
    private $cartHelper;

    /**
     * @var SessionHelper
    */
    private $sessionHelper;

    /**
     * @var ExternalCustomerEntityRepository
     */
    private $externalCustomerEntityRepository;

    /**
     * @var CustomerRepository
     */
    private $customerRepository;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var CustomerSession
     */
    private $customerSession;

    /**
     * @var CustomerInterfaceFactory
     */
    private $customerInterfaceFactory;

    /**
     * @var CustomerFactory
     */
    private $customerFactory;

    /**
     * @var OrderRepository
     */
    private $orderRepository;

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var QuoteFactory
     */
    private $quoteFactory;

    /**
     * @var Url
     */
    private $url;

    /**
     * @var Bugsnag
     */
    private $bugsnag;

    /**
     * @var EmailNotification
     */
    private $emailNotification;

    /**
     * @var \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory
     */
    private $cookieMetadataFactory;

    /**
     * @var \Magento\Framework\Stdlib\Cookie\PhpCookieManager
     */
    private $cookieMetadataManager;

    /**
     * @var CartManagementInterface
     */
    private $cartManagement;

    /**
     * @var CartRepositoryInterface
     */
    private $cartRepository;

    /**
     * @var SessionConfigInterface
     */
    private $sessionConfig;

    /**
     * @var FormKey
     */
    private $formKey;

    /**
     * @var CookieFormKey
     */
    private $cookieFormKey;

    /**
     * @var Config
     */
    private $config;

    /**
     * @var RedirectInterface
     */
    private $redirect;

    /**
     * @var SSOStateHelper
     */
    private $ssoStateHelper;

    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @var MessageManager
     */
    private $messageManager;

    /**
     * @param Response $response
     * @param DeciderHelper $deciderHelper
     * @param SSOHelper $ssoHelper
     * @param LogHelper $logHelper
     * @param CartHelper $cartHelper
     * @param SessionHelper $sessionHelper
     * @param ExternalCustomerEntityRepository $externalCustomerEntityRepository
     * @param CustomerRepository $customerRepository
     * @param StoreManagerInterface $storeManager
     * @param CustomerSession $customerSession
     * @param CustomerInterfaceFactory $customerInterfaceFactory
     * @param CustomerFactory $customerFactory
     * @param OrderRepository $orderRepository
     * @param ResourceConnection $resourceConnection
     * @param QuoteFactory $quoteFactory
     * @param Url $url
     * @param Bugsnag $bugsnag
     * @param EmailNotification $emailNotification
     * @param CartManagementInterface $cartManagement
     * @param CartRepositoryInterface $cartRepository
     * @param SessionConfigInterface $sessionConfig
     * @param FormKey $formKey
     * @param CookieFormKey $cookieFormKey
     * @param Config $config
     * @param RedirectInterface $redirect
     * @param SSOStateHelper|null $ssoStateHelper
     * @param RequestInterface|null $request
     * @param MessageManager|null $messageManager
     */
    public function __construct(
        Response $response,
        DeciderHelper $deciderHelper,
        SSOHelper $ssoHelper,
        LogHelper $logHelper,
        CartHelper $cartHelper,
        SessionHelper $sessionHelper,
        ExternalCustomerEntityRepository $externalCustomerEntityRepository,
        CustomerRepository $customerRepository,
        StoreManagerInterface $storeManager,
        CustomerSession $customerSession,
        CustomerInterfaceFactory $customerInterfaceFactory,
        CustomerFactory $customerFactory,
        OrderRepository $orderRepository,
        ResourceConnection $resourceConnection,
        QuoteFactory $quoteFactory,
        Url $url,
        Bugsnag $bugsnag,
        EmailNotification $emailNotification,
        CartManagementInterface $cartManagement,
        CartRepositoryInterface $cartRepository,
        SessionConfigInterface $sessionConfig,
        FormKey $formKey,
        CookieFormKey $cookieFormKey,
        Config $config,
        RedirectInterface $redirect,
        ?SSOStateHelper $ssoStateHelper = null,
        ?RequestInterface $request = null,
        ?MessageManager $messageManager = null
    ) {
        $this->response = $response;
        $this->deciderHelper = $deciderHelper;
        $this->ssoHelper = $ssoHelper;
        $this->logHelper = $logHelper;
        $this->cartHelper = $cartHelper;
        $this->sessionHelper = $sessionHelper;
        $this->externalCustomerEntityRepository = $externalCustomerEntityRepository;
        $this->customerRepository = $customerRepository;
        $this->storeManager = $storeManager;
        $this->customerSession = $customerSession;
        $this->customerInterfaceFactory = $customerInterfaceFactory;
        $this->customerFactory = $customerFactory;
        $this->orderRepository = $orderRepository;
        $this->resourceConnection = $resourceConnection;
        $this->quoteFactory = $quoteFactory;
        $this->url = $url;
        $this->bugsnag = $bugsnag;
        $this->emailNotification = $emailNotification;
        $this->cartManagement = $cartManagement;
        $this->cartRepository = $cartRepository;
        $this->sessionConfig = $sessionConfig;
        $this->formKey = $formKey;
        $this->cookieFormKey = $cookieFormKey;
        $this->config = $config;
        $this->redirect = $redirect;
        $this->ssoStateHelper = $ssoStateHelper
            ?: \Magento\Framework\App\ObjectManager::getInstance()->get(SSOStateHelper::class);
        $this->request = $request
            ?: \Magento\Framework\App\ObjectManager::getInstance()->get(RequestInterface::class);
        $this->messageManager = $messageManager
            ?: \Magento\Framework\App\ObjectManager::getInstance()->get(MessageManager::class);
    }

    /**
     * Retrieve cookie manager
     *
     * @return \Magento\Framework\Stdlib\Cookie\PhpCookieManager
     */
    private function getCookieManager()
    {
        if (!$this->cookieMetadataManager) {
            $this->cookieMetadataManager = \Magento\Framework\App\ObjectManager::getInstance()->get(
                \Magento\Framework\Stdlib\Cookie\PhpCookieManager::class
            );
        }
        return $this->cookieMetadataManager;
    }

    /**
     * Retrieve cookie metadata factory
     *
     * @deprecated 100.1.0
     * @return \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory
     */
    private function getCookieMetadataFactory()
    {
        if (!$this->cookieMetadataFactory) {
            $this->cookieMetadataFactory = \Magento\Framework\App\ObjectManager::getInstance()->get(
                \Magento\Framework\Stdlib\Cookie\CookieMetadataFactory::class
            );
        }
        return $this->cookieMetadataFactory;
    }
    /**
     * Login with Bolt SSO and redirect
     *
     * @api
     *
     * @param string $code
     * @param string $scope
     * @param string $state
     * @param string $reference
     *
     * @return void
     *
     * @throws NoSuchEntityException
     * @throws WebapiException
     */
    public function login($code = '', $scope = '', $state = '', $reference = '')
    {
        Hook::$fromBolt = true;
        if (!$this->deciderHelper->isBoltSSOEnabled()) {
            $this->bugsnag->notifyError('OAuthRedirect', 'BoltSSO feature is disabled');
            throw new NoSuchEntityException(__('Request does not match any route.'));
        }

        if ($code === '' || $scope === '' || $state === '') {
            $this->bugsnag->notifyError('OAuthRedirect', 'Bad Request');
            throw new WebapiException(__('Bad Request'), 0, WebapiException::HTTP_BAD_REQUEST);
        }

        if (!$this->checkState($state)) {
            return;
        }

        list($clientID, $clientSecret, $boltPublicKey) = $this->ssoHelper->getOAuthConfiguration();

        $token = $this->ssoHelper->exchangeToken($code, $scope, $clientID, $clientSecret);
        if (is_string($token)) {
            $this->bugsnag->notifyError('OAuthRedirect', $token);
            throw new WebapiException(__('Internal Server Error'), 0, WebapiException::HTTP_INTERNAL_ERROR);
        }

        $payload = $this->ssoHelper->parseAndValidateJWT($token->{'id_token'}, $clientID, $boltPublicKey);
        if (is_string($payload)) {
            $this->bugsnag->notifyError('OAuthRedirect', $payload);
            throw new WebapiException(__('Internal Server Error'), 0, WebapiException::HTTP_INTERNAL_ERROR);
        }

        $externalID = $payload['sub'];

        $websiteId = $this->storeManager->getStore()->getWebsiteId();
        $storeId = $this->storeManager->getStore()->getId();

        $externalCustomerEntity = null;
        $customer = null;
        try {
            $externalCustomerEntity = $this->externalCustomerEntityRepository->getByExternalID($externalID);
        } catch (NoSuchEntityException $nsee) {
            // external customer entity not found
        }
        try {
            if ($externalCustomerEntity !== null) {
                $customer = $this->customerRepository->getById($externalCustomerEntity->getCustomerID());
            } else {
                $customer = $this->customerRepository->get($payload['email'], $websiteId);
            }
        } catch (NoSuchEntityException $nsee) {
            // customer not found
        }

        // External customer entity exists, but the customer it links to doesn't
        // This should happen very rarely, if at all, which is why we notify bugsnag when this happens
        if ($externalCustomerEntity !== null && $customer === null) {
            $this->bugsnag->notifyError(
                'OAuthRedirect',
                'external customer entity ' . $externalID . ' linked to nonexistent customer ' . $externalCustomerEntity->getCustomerID()
            );
        }

        // If
        // - external customer entity isn't linked
        // - customer exists in M2
        // - email is not verified
        // Notify bugsnag and throw an exception
        if ($externalCustomerEntity === null && $customer !== null && !$payload['email_verified']) {
            $this->bugsnag->notifyError(
                'OAuthRedirect',
                'customer with email ' . $payload['email'] . ' found but email is not verified'
            );
            throw new WebapiException(__('Internal Server Error'), 0, WebapiException::HTTP_INTERNAL_ERROR);
        }

        try {
            if (!$customer) {
                $customer = $this->createNewCustomer($websiteId, $storeId, $payload);
                // Send confirmation email
                try {
                    if ($customer->getId()) {
                        $this->emailNotification->newAccount($customer, \Magento\Customer\Model\EmailNotificationInterface::NEW_ACCOUNT_EMAIL_REGISTERED_NO_PASSWORD,'', $customer->getStoreId());
                    }
                } catch (\Exception $exception) {
                    $this->bugsnag->notifyException($exception);
                }
            }

            // The reference parameter is actually the Bolt Parent Quote ID. It arrives in the query string,
            // so it is only trusted when it names a quote held by the shopper's own checkout session.
            // Otherwise no order or cart is linked; the login itself still completes.
            $referenceBound = $reference !== '' && $this->isReferenceBoundToSession($reference);
            if ($reference !== '' && !$referenceBound) {
                $this->bugsnag->notifyError(
                    'OAuthRedirect',
                    'reference ' . $reference . ' does not match the checkout session, ignoring it'
                );
                // Product page checkout: Bolt can log the shopper in before the store page saves the order
                // they just paid for. Order/Save links it then, if it is saved in this same session.
                if (ctype_digit((string)$reference)) {
                    $this->sessionHelper->setSsoPendingOrderLink($reference, $customer);
                }
            }

            if ($referenceBound) {
                $order = $this->cartHelper->getOrderByQuoteId($reference);
                if ($order !== false && !$this->canAssignOrderToCustomer($order, $payload)) {
                    $this->bugsnag->notifyError(
                        'OAuthRedirect',
                        'order for reference ' . $reference . ' is not a guest order for the verified SSO email'
                    );
                } elseif ($order !== false) {
                    $order->setCustomerId($customer->getId());
                    $order->setCustomerFirstname($customer->getFirstname());
                    $order->setCustomerMiddlename($customer->getMiddlename());
                    $order->setCustomerLastname($customer->getLastname());
                    $order->setCustomerGroupId($customer->getGroupId());
                    $order->setCustomerIsGuest(0);
                    $this->orderRepository->save($order);
                }

                // The checkout may not have been completed yet, but the user may have logged in via Bolt SSO
                $quote = $this->cartHelper->getQuoteById($reference);
                // quote shouldn't be attached to any customer to prevent issues by sso repeated authorization
                if ($quote !== false && !$quote->getCustomerId()) {
                    try {
                        // we should make current customer cart as inactive and use guest cart as customer cart if login from bolt modal
                        $customerActiveQuote = $this->cartRepository->getActiveForCustomer($customer->getId());
                        $customerActiveQuote->setIsActive(false);
                        $this->cartHelper->saveQuote($customerActiveQuote);
                    } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
                        $this->bugsnag->notifyException($e);
                    }
                    $quote->setCustomer($customer);
                    $quote->setCustomerIsGuest(false);
                    $this->cartHelper->saveQuote($quote);
                    $this->updateImmutableQuotes($quote, $customer);
                } elseif($quote === false) {
                    $this->bugsnag->notifyError("Cannot find quote", "ID: {$reference}");
                }
            } elseif ($reference === '') {
                // user logs in outside of bolt modal but we still need to update quote
                // if it exists
                $checkoutSession = $this->sessionHelper->getCheckoutSession();
                if ($checkoutSession) {
                    $quote = $checkoutSession->getQuote();
                    // quote shouldn't be attached to any customer to prevent issues by sso repeated authorization
                    if ($quote->getId() && !$quote->getCustomerId()) {
                        try {
                            // we should merge quote here for magento 2.3.X version and below, because
                            // https://github.com/magento/magento2/blob/44a7b6079bcac5ba92040b16f4f74024b4f34d09/app/code/Magento/Quote/Model/QuoteManagement.php#L297
                            // doesn't have "quote merging part" as we have on magento 2.4.X
                            // https://github.com/magento/magento2/blob/5844ade68b2f9632e3888c81c946068eba6328bb/app/code/Magento/Quote/Model/QuoteManagement.php#L337
                            $customerActiveQuote = $this->cartRepository->getActiveForCustomer($customer->getId());
                            $quote->merge($customerActiveQuote);
                            $customerActiveQuote->setIsActive(false);
                            $this->cartHelper->saveQuote($customerActiveQuote);
                        } catch (NoSuchEntityException $e) {
                            $this->bugsnag->notifyException($e);
                        }
                        // call the function that merge 2 carts: guest cart and customer cart
                        $this->cartManagement->assignCustomer($quote->getId(),$customer->getId(),$customer->getStoreId());
                        $this->updateImmutableQuotes($quote, $customer);
                    }
                }
            }

            $this->linkLoginAndRedirect($externalID, $customer->getId());
        } catch (Exception $e) {
            $this->bugsnag->notifyException($e);
            throw new WebapiException(__('Internal Server Error'), 0, WebapiException::HTTP_INTERNAL_ERROR);
        }
    }

    /**
     * Check that this shopper's session issued the state, which shows that the login started in this browser.
     *
     * Enforcement is behind a feature switch. While it is off a state that does not match is reported
     * and the login goes on. A session that issued no state is not reported then, because that is every
     * login until Bolt's scripts ask the storefront for a state.
     *
     * A refused login is answered here. A shopper whose browser was sent to this URL goes to the
     * sign-in page with a message. A call made by Bolt's script gets a 403, so that Bolt can tell
     * the login failed.
     *
     * @param string $state
     *
     * @return bool false when the login was refused and the shopper was sent to the sign-in page
     *
     * @throws WebapiException
     */
    private function checkState($state)
    {
        $result = $this->ssoStateHelper->consume($state);
        if ($result === SSOStateHelper::RESULT_MATCH) {
            return true;
        }

        $enforced = $this->deciderHelper->isSSOStateEnforced();
        // "none_issued" is the normal case while Bolt's scripts do not ask the store for a state,
        // so it is reported only once a switch says Bolt sends store states to this store
        if ($enforced
            || $result !== SSOStateHelper::RESULT_NONE_ISSUED
            || $this->deciderHelper->isSSOStateNotIssuedReported()
        ) {
            $this->bugsnag->notifyError(
                'OAuthRedirect',
                'SSO state check failed (' . $result . '), ' . ($enforced ? 'login refused' : 'not enforced')
            );
        }
        if (!$enforced) {
            return true;
        }
        if (!$this->isPageNavigation()) {
            throw new WebapiException(__('Forbidden'), 0, WebapiException::HTTP_FORBIDDEN);
        }
        $this->messageManager->addErrorMessage(__('We could not sign you in. Please sign in again.'));
        $this->response->setRedirect($this->url->getUrl('customer/account/login'))->sendResponse();
        return false;
    }

    /**
     * Tells a browser that was sent to this URL apart from a call made by Bolt's script.
     *
     * @return bool
     */
    private function isPageNavigation()
    {
        $fetchMode = $this->request->getHeader('Sec-Fetch-Mode');
        if ($fetchMode) {
            return strtolower((string)$fetchMode) === 'navigate';
        }
        // browsers that do not send Sec-Fetch-Mode still ask for HTML when they load a page
        return stripos((string)$this->request->getHeader('Accept'), 'text/html') !== false;
    }

    /**
     * Whether the reference (Bolt parent quote id) belongs to the current checkout session:
     * the session's quote, or the quote of the order just placed in it, or their Bolt parent quote.
     *
     * @param string $reference
     *
     * @return bool
     */
    private function isReferenceBoundToSession($reference)
    {
        $reference = (string)$reference;
        if (!ctype_digit($reference)) {
            return false;
        }

        $checkoutSession = $this->sessionHelper->getCheckoutSession();
        if (!$checkoutSession) {
            return false;
        }

        $sessionQuoteIds = array_unique(array_filter([
            (string)$checkoutSession->getQuoteId(),
            (string)$checkoutSession->getLastQuoteId(),
            (string)$checkoutSession->getLastSuccessQuoteId(),
        ]));

        foreach ($sessionQuoteIds as $sessionQuoteId) {
            if ($sessionQuoteId === $reference) {
                return true;
            }
            // The session may hold the immutable (child) quote while Bolt refers to its parent
            $sessionQuote = $this->cartHelper->getQuoteById($sessionQuoteId);
            if ($sessionQuote && (string)$sessionQuote->getBoltParentQuoteId() === $reference) {
                return true;
            }
        }

        return false;
    }

    /**
     * Only a guest order placed with the SSO email may be moved into the SSO customer's account. The email need
     * not be verified yet (a Bolt account created right after payment is not); the reference is already bound to
     * this shopper's checkout session, which is what stops another shopper's order being claimed.
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @param array                                    $payload id_token payload
     *
     * @return bool
     */
    private function canAssignOrderToCustomer($order, $payload)
    {
        if ($order->getCustomerId()) {
            return false;
        }

        if (empty($payload['email'])) {
            return false;
        }

        $orderEmail = strtolower(trim((string)$order->getCustomerEmail()));
        return $orderEmail !== '' && $orderEmail === strtolower(trim((string)$payload['email']));
    }

    /**
     * Update all immutable (child) quotes with logged-in customer
     *
     * @param Quote               $parentQuote
     * @param CustomerInterface   $customer
     */
    private function updateImmutableQuotes($parentQuote, $customer)
    {
        $quoteTable = $this->resourceConnection->getTableName('quote');
        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()
            ->from(
                ['c' => $quoteTable],
                ['*']
            )
            ->where('c.bolt_parent_quote_id = :bolt_parent_quote_id')
            ->where('c.entity_id != :entity_id');
        $bind = [
            'bolt_parent_quote_id' => $parentQuote->getId(),
            'entity_id' => $parentQuote->getId()
        ];

        $results = $connection->fetchAll($select, $bind);
        foreach ($results as $data) {
            $immutableQuote = $this->quoteFactory->create();
            $immutableQuote->setData($data);
            $immutableQuote->setCustomer($customer);
            $immutableQuote->setCustomerIsGuest(false);
            $this->cartHelper->saveQuote($immutableQuote);
        }
    }

    /**
     * Create new customer from provided parameters
     *
     * @param int   $websiteId
     * @param int   $storeId
     * @param mixed $payload
     */
    private function createNewCustomer($websiteId, $storeId, $payload)
    {
        $newCustomer = $this->customerInterfaceFactory->create();
        $newCustomer->setWebsiteId($websiteId);
        $newCustomer->setStoreId($storeId);
        $newCustomer->setFirstname($payload['first_name']);
        $newCustomer->setLastname($payload['last_name']);
        $newCustomer->setEmail($payload['email']);
        $newCustomer->setConfirmation(null);
        return $this->customerRepository->save($newCustomer);
    }

    /**
     * Link the external ID to customer if needed, log in, and redirect
     *
     * @param string $externalID
     * @param int    $customerID
     */
    private function linkLoginAndRedirect($externalID, $customerID)
    {
        $this->externalCustomerEntityRepository->upsert($externalID, $customerID);
        $customer = $this->customerRepository->getById($customerID);
        $this->customerSession->setCustomerDataAsLoggedIn($customer);

        if ($this->getCookieManager()->getCookie('mage-cache-sessid')) {
            $metadata = $this->getCookieMetadataFactory()->createCookieMetadata();
            $metadata->setPath('/');
            $this->getCookieManager()->deleteCookie('mage-cache-sessid', $metadata);
        }

        $redirectUrl = $this->url->getUrl('customer/account');

        // redirect to the wishlist or any other action that required login before the user logged in.
        if ($this->customerSession->getBeforeRequestParams()) {
            $redirectUrl = $this->url->getUrl(
                $this->customerSession->getBeforeModuleName() . '/' .
                $this->customerSession->getBeforeControllerName() . '/' .
                $this->customerSession->getBeforeAction(),
                $this->customerSession->getBeforeRequestParams()
            );
        }

        $checkoutSession = $this->sessionHelper->getCheckoutSession();

        if (
            $this->getCookieManager()->getCookie('bolt_initiate_checkout')
            && $this->hasCart($checkoutSession)
        ) {
            $checkoutSession->setBoltInitiateCheckout(true);
            if (!$this->deciderHelper->ifShouldDisableRedirectCustomerToCartPageAfterTheyLogIn()) {
                $redirectUrl = $this->url->getUrl('checkout/cart');
            }
        }

        if ($this->config->isBoltSSORedirectRefererEnabled() && ($referer = $this->redirect->getRefererUrl())) {
            $redirectUrl = $referer;
            $separator = (parse_url($redirectUrl, PHP_URL_QUERY)) ? '&' : '?';
            $redirectUrl .= $separator . Js::BOLT_SSO_QUERY_PARAM . '=1';
        }

        $this->response->setRedirect($redirectUrl)->sendResponse();
    }

    /**
     * @param $checkoutSession
     * @return bool
     */
    protected function hasCart($checkoutSession)
    {
        return $checkoutSession->hasQuote()
            && count($checkoutSession->getQuote()->getAllVisibleItems()) > 0;
    }
}
