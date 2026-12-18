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

namespace Bolt\Boltpay\Test\Unit\Controller\Order;

use Bolt\Boltpay\Controller\Order\ReceivedUrl;
use Bolt\Boltpay\Helper\Log as LogHelper;
use Bolt\Boltpay\Helper\Cart as CartHelper;
use Bolt\Boltpay\Helper\Config as ConfigHelper;
use Bolt\Boltpay\Helper\Bugsnag;
use Bolt\Boltpay\Helper\Order as OrderHelper;
use Bolt\Boltpay\Test\Unit\TestHelper;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\UrlInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Model\Order;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use PHPUnit_Framework_MockObject_MockObject as MockObject;
use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface as Serialize;
use Bolt\Boltpay\Controller\ReceivedUrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * @coversDefaultClass \Bolt\Boltpay\Controller\Order\ReceivedUrl
 */
class ReceivedUrlTest extends BoltTestCase
{
    //TODO: figure out proper values for these things, probably some reverse engineering to be done.
    const DECODED_BOLT_PAYLOAD = '{"display_id":"' .self::JSON_DISPLAY_ID. '", "transaction_reference":"' .self::TRANSACTION_REFERENCE. '"}';
    const DISPLAY_ID = self::INCREMENT_ID;
    const INCREMENT_ID = 'increment_id';
    const JSON_DISPLAY_ID = self::INCREMENT_ID;

    const ORDER_ID = 'order_id';
    const QUOTE_ID = 'quote_id';
    const STORE_ID = '1234';
    const SIGNING_SECRET = 'signing secret';
    const FORMATTED_REFERENCE_URL = 'https://for.matted.ref/erence/url';
    const REDIRECT_URL = 'https://red.irect.url';
    const BACKEND_REDIRECT_URL = 'https://red.irect.url/backend';
    const ORDER_STATUS = 'order_status';
    const TRANSACTION_REFERENCE = 'transaction_reference';
    const NO_SUCH_ENTITY_MESSAGE = 'Could not find the order data.';
    const LOCALIZED_MESSAGE = 'Localized message';
    const UNEQUAL_MESSAGE = 'bolt_signature and Magento signature are not equal';

    /**
     * @var string
     */
    private $boltSignature;

    /**
     * @var string
     */
    private $encodedBoltPayload;

    /**
     * @var array
     */
    private $defaultRequestMap;

    /**
     * @var Context
     */
    private $context;

    /**
     * @var ConfigHelper | MockObject
     */
    private $configHelper;

    /**
     * @var CartHelper | MockObject
     */
    private $cartHelper;

    /**
     * @var Bugsnag | MockObject
     */
    private $bugsnag;

    /**
     * @var LogHelper | MockObject
     */
    private $logHelper;

    /**
     * @var CheckoutSession | MockObject
     */
    private $checkoutSession;

    /**
     * @var OrderHelper | MockObject
     */
    private $orderHelper;

    /**
     * @var BackendUrl\ | MockObject
     */
    private $backendUrl;

    /**
     * @var RedirectInterface | MockObject
     */
    private $redirect;
    
    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var Serialize
     */
    private $serialize;

    /**
     * @test
     * that hasBoltUrlReferer returns true when referrer for current request is a page on Bolt CDN (pay-by-link)
     *
     * @covers ::hasBoltUrlReferer
     *
     * @dataProvider hasBoltUrlReferer_withVariousHttpReferrersProvider
     *
     * @param string $referrerUrl of the currenct request
     * @param bool   $isAdminReferrer expected output of the method call
     *
     * @throws \ReflectionException if class tested doesn't have _request property or hasAdminUrlReferer method
     */
    #[Test]
    #[DataProvider('hasBoltUrlReferer_withVariousHttpReferrersProvider')]
    public function hasBoltUrlReferer_withVariousHttpReferrers_determinesIfUrlReferIsBoltCDN(
        $referrerUrl,
        $isBoltCDNReferrer
    ) {
        $om = new ObjectManager($this);
        $configHelper = $this->createMock(\Bolt\Boltpay\Helper\Config::class);
        $configHelper->expects(static::atMost(1))->method('getCdnUrl')->willReturn('https://connect-sandbox.boltapp.com');
        $instance = $om->getObject(\Bolt\Boltpay\Controller\Order\ReceivedUrl::class, ['configHelper' => $configHelper]);
        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->expects(static::once())->method('getServer')->with('HTTP_REFERER')->willReturn($referrerUrl);
        TestHelper::setProperty($instance, '_request', $request);
        static::assertEquals($isBoltCDNReferrer, TestHelper::invokeMethod($instance, 'hasBoltUrlReferer'));
    }

    /**
     * Data provider for {@see hasBoltUrlReferer_withVariousHttpReferrers_determinesIfUrlReferIsBoltCDN}
     *
     * @return array[] containing referrer url and expected result of the method tested
     */
    public static function hasBoltUrlReferer_withVariousHttpReferrersProvider()
    {
        return [
            [
                'referrerUrl'     => 'https://connect-sandbox.boltapp.com',
                'isBoltCDNReferrer' => true
            ],
            [
                'referrerUrl'     => 'https://connect-sandbox.boltapp.com/checkout',
                'isBoltCDNReferrer' => true
            ],
            [
                'referrerUrl'     => '',
                'isBoltCDNReferrer' => false
            ],
            [
                'referrerUrl'     => 'https://example.com/',
                'isBoltCDNReferrer' => false
            ],
            [
                'referrerUrl'     => 'https://example.com/admin',
                'isBoltCDNReferrer' => false
            ],
        ];
    }

    /**
     * @test
     */
    #[Test]
    public function execute_HappyPath()
    {
        $request = $this->initRequest($this->defaultRequestMap);

        $order = $this->createOrderMock(Order::STATE_PENDING_PAYMENT);
        $order->expects($this->once())
            ->method('addStatusHistoryComment')
            ->with('Bolt transaction: ' . self::FORMATTED_REFERENCE_URL)
            ->willReturnSelf();
        $order->expects($this->once())
            ->method('save')
            ->willReturnSelf();

        $quote = $this->createMock(Quote::class);
        $quote->method('getId')
            ->willReturn(self::QUOTE_ID);

        $url = $this->createUrlMock();

        $cartHelper = $this->createMock(CartHelper::class);
        $cartHelper->expects($this->once())
            ->method('getQuoteById')
            ->with(self::QUOTE_ID)
            ->willReturn($quote);

        $featureSwitchDeciderMock = $this->createMock(\Bolt\Boltpay\Helper\FeatureSwitch\Decider::class);
        $cartHelper->expects($this->any())
            ->method('getFeatureSwitchDeciderHelper')
            ->willReturn($featureSwitchDeciderMock);

        $checkoutSession = $this->getMockBuilderWithMethods(CheckoutSession::class, [
                'setLastQuoteId',
                'setLastSuccessQuoteId',
                'clearHelperData',
                'setLastOrderId',
                'setRedirectUrl',
                'setLastRealOrderId',
                'setLastOrderStatus'
            ])
            ->disableOriginalConstructor()
            ->getMock();
        //clearQuoteSession($quote)
        $checkoutSession->expects($this->once())
            ->method('setLastQuoteId')
            ->with(self::QUOTE_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setLastSuccessQuoteId')
            ->with(self::QUOTE_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('clearHelperData')
            ->willReturnSelf();

        //clearOrderSession($order, $redirectUrl)
        $checkoutSession->expects($this->once())
            ->method('setLastOrderId')
            ->with(self::ORDER_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setRedirectUrl')
            ->with(self::REDIRECT_URL)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setLastRealOrderId')
            ->with(self::INCREMENT_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setLastOrderStatus')
            ->with(self::ORDER_STATUS)
            ->willReturnSelf();

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->expects($this->once())
            ->method('getSigningSecret')
            ->with(self::STORE_ID)
            ->willReturn(self::SIGNING_SECRET);
        $configHelper->expects($this->once())
            ->method('getSuccessPageRedirect')
            ->with(self::STORE_ID)
            ->willReturn(self::REDIRECT_URL);

        $context = $this->createMock(Context::class);
        $context->method('getUrl')
            ->willReturn($url);

        $orderHelper = $this->createMock(OrderHelper::class);
        $orderHelper->expects($this->once())
            ->method('getExistingOrder')
            ->with(self::INCREMENT_ID)
            ->willReturn($order);
        $orderHelper->expects($this->once())
            ->method('formatReferenceUrl')
            ->with(self::TRANSACTION_REFERENCE)
            ->willReturn(self::FORMATTED_REFERENCE_URL);
        $orderHelper->expects($this->once())
            ->method('dispatchPostCheckoutEvents')
            ->with($this->equalTo($order), $this->equalTo($quote));

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $cartHelper,
            $this->bugsnag,
            $this->logHelper,
            $checkoutSession,
            $orderHelper
        );

        $receivedUrl->method('getRequest')
            ->willReturn($request);
        $receivedUrl->expects($this->once())
            ->method('_redirect')
            ->with(self::REDIRECT_URL);

        $receivedUrl->execute();
    }

    /**
     * @test
     * that customer will be redirected to backend received url endpoint if backoffice order is placed by admin
     *
     * @covers ::execute
     * @covers ::hasBoltUrlReferer
     * @covers ::redirectToAdminIfNeeded
     */
    #[Test]
    public function execute_ifBackofficeOrderPlacedByAdmin_redirectsToAdminReceivedUrl()
    {
        $request = $this->initRequest($this->defaultRequestMap);

        $order = $this->createOrderMock(Order::STATE_PENDING_PAYMENT);
        $quote = $this->createPartialMockWithMethods(Quote::class, [ 'getId', 'getStoreId', 'getBoltCheckoutType' ]);
        $quote->method('getId')
              ->willReturn(self::QUOTE_ID);
        $quote->expects(self::once())->method('getBoltCheckoutType')
              ->willReturn(CartHelper::BOLT_CHECKOUT_TYPE_BACKOFFICE);

        $cartHelper = $this->createMock(CartHelper::class);
        $cartHelper->expects($this->once())
                   ->method('getQuoteById')
                   ->with(self::QUOTE_ID)
                   ->willReturn($quote);

        $featureSwitchDeciderMock = $this->createMock(\Bolt\Boltpay\Helper\FeatureSwitch\Decider::class);
        $cartHelper->expects($this->any())
            ->method('getFeatureSwitchDeciderHelper')
            ->willReturn($featureSwitchDeciderMock);

        $checkoutSession = $this->createMock(CheckoutSession::class);

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->expects($this->once())
                     ->method('getSigningSecret')
                     ->with(self::STORE_ID)
                     ->willReturn(self::SIGNING_SECRET);

        $context = $this->createMock(Context::class);

        $orderHelper = $this->createMock(OrderHelper::class);
        $orderHelper->expects($this->once())
                    ->method('getExistingOrder')
                    ->with(self::INCREMENT_ID)
                    ->willReturn($order);

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $cartHelper,
            $this->bugsnag,
            $this->logHelper,
            $checkoutSession,
            $orderHelper
        );

        $this->redirect->expects(static::never())->method('getRefererUrl');
        $request->expects(static::atLeast(1))->method('getServer')->with('HTTP_REFERER')
            ->willReturn('https://example.com/admin/sales/order/create');
        $this->backendUrl->method('getUrl')
             ->willReturn(self::BACKEND_REDIRECT_URL);

        $receivedUrl->method('getRequest')
                    ->willReturn($request);
        $receivedUrl->expects($this->once())
                    ->method('_redirect')
                    ->with(self::BACKEND_REDIRECT_URL);

        $receivedUrl->execute();
    }

    /**
     * @test
     */
    #[Test]
    public function execute_IncorrectOrderState()
    {
        $request = $this->initRequest($this->defaultRequestMap);

        $order = $this->createOrderMock(Order::STATE_CLOSED);

        $quote = $this->createMock(Quote::class);
        $quote->method('getId')
            ->willReturn(self::QUOTE_ID);

        $url = $this->createUrlMock();

        $cartHelper = $this->createMock(CartHelper::class);
        $cartHelper->method('getQuoteById')
            ->willReturn($quote);

        $featureSwitchDeciderMock = $this->createMock(\Bolt\Boltpay\Helper\FeatureSwitch\Decider::class);
        $cartHelper->expects($this->any())
            ->method('getFeatureSwitchDeciderHelper')
            ->willReturn($featureSwitchDeciderMock);

        $checkoutSession = $this->getMockBuilderWithMethods(CheckoutSession::class, [
                'setLastQuoteId',
                'setLastSuccessQuoteId',
                'clearHelperData',
                'setLastOrderId',
                'setRedirectUrl',
                'setLastRealOrderId',
                'setLastOrderStatus'
            ])
            ->disableOriginalConstructor()
            ->getMock();

        //clearQuoteSession
        $checkoutSession->expects($this->once())
            ->method('setLastQuoteId')
            ->with(self::QUOTE_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setLastSuccessQuoteId')
            ->with(self::QUOTE_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('clearHelperData')
            ->willReturnSelf();

        //clearOrderSession
        $checkoutSession->expects($this->once())
            ->method('setLastOrderId')
            ->with(self::ORDER_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setRedirectUrl')
            ->with(self::REDIRECT_URL)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setLastRealOrderId')
            ->with(self::INCREMENT_ID)
            ->willReturnSelf();
        $checkoutSession->expects($this->once())
            ->method('setLastOrderStatus')
            ->with(self::ORDER_STATUS)
            ->willReturnSelf();

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->method('getSigningSecret')
            ->willReturn(self::SIGNING_SECRET);

        $orderHelper = $this->createMock(OrderHelper::class);
        $orderHelper->method('getExistingOrder')
            ->willReturn($order);

        $context = $this->createMock(Context::class);
        $context->method('getUrl')
            ->willReturn($url);

        $bugsnag = $this->createMock(Bugsnag::class);
        $bugsnag->expects($this->once())
            ->method('notifyError')
            ->with(
                $this->equalTo('Pre-Auth redirect wrong order state'), //Hard-coded string in class
                $this->equalTo('OrderNo: ' . self::INCREMENT_ID . ', State: ' . ORDER::STATE_CLOSED) //Parameterized string in class
            );

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $cartHelper,
            $bugsnag,
            $this->logHelper,
            $checkoutSession,
            $orderHelper
        );

        $receivedUrl->method('getRequest')
            ->willReturn($request);
        $receivedUrl->execute();
    }

    /**
     * @test
     */
    #[Test]
    public function execute_SignatureAndHashUnequal()
    {
        $request = $this->initRequest($this->defaultRequestMap);

        $messageManager = $this->createMessageManagerMock();

        $bugsnag = $this->createMock(Bugsnag::class);
        $bugsnag->expects($this->once())
            ->method('registerCallback')
            ->wilLReturnCallback(
                function (callable $callback) use ($request) {
                    $reportMock = $this->createPartialMockWithMethods(\stdClass::class, ['setMetaData']);
                    $reportMock->expects($this->once())
                        ->method('setMetaData')
                        ->with([
                            'bolt_signature' => $this->boltSignature,
                            'bolt_payload' => $this->encodedBoltPayload,
                            'store_id' => self::STORE_ID
                        ]);
                    $callback($reportMock);
                }
            );
        $bugsnag->expects($this->once())
            ->method('notifyError')
            ->with($this->equalTo('OrderReceivedUrl Error'), $this->equalTo(self::UNEQUAL_MESSAGE));

        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')
            ->willReturn($messageManager);

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->method('getSigningSecret')->willReturn('failing hash check!');

        $logHelper = $this->createMock(LogHelper::class);
        $logHelper->expects($this->once())
            ->method('addInfoLog')
            ->with(self::UNEQUAL_MESSAGE);

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $this->cartHelper,
            $bugsnag,
            $logHelper,
            $this->checkoutSession,
            $this->orderHelper
        );

        $receivedUrl->method('getRequest')->willReturn($request);
        $receivedUrl->expects($this->once())
            ->method('_redirect')
            ->with('/');

        $receivedUrl->execute();
    }

    /**
     * @test
     */
    #[Test]
    public function execute_NoSuchEntityException()
    {
        $request = $this->initRequest($this->defaultRequestMap);

        $message = $this->createMessageManagerMock();
        $message->expects($this->once())
            ->method('addErrorMessage');

        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')
            ->willReturn($message);

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->expects($this->once())
            ->method('getSigningSecret')
            ->with(self::STORE_ID)
            ->willReturn(self::SIGNING_SECRET);

        $orderHelper = $this->createMock(OrderHelper::class);
        $orderHelper->method('getExistingOrder')
            ->willReturn(null);

        $bugsnag = $this->createMock(Bugsnag::class);
        $bugsnag->expects($this->once())
            ->method('registerCallback')
            ->willReturnCallback(
                function (callable $callback) use ($request) {
                    $reportMock = $this->createPartialMockWithMethods(\stdClass::class, ['setMetaData']);
                    $reportMock->expects($this->once())
                        ->method('setMetaData')
                        ->with([
                            'order_id' => self::INCREMENT_ID,
                            'store_id' => self::STORE_ID
                        ]);
                    $callback($reportMock);
                }
            );
        $bugsnag->expects($this->once())
            ->method('notifyError')
            ->with($this->equalTo('NoSuchEntityException: '), $this->equalTo(self::NO_SUCH_ENTITY_MESSAGE));

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $this->cartHelper,
            $bugsnag,
            $this->logHelper,
            $this->checkoutSession,
            $orderHelper
        );

        $receivedUrl->method('getRequest')
            ->willReturn($request);
        $receivedUrl->expects($this->once())
            ->method('_redirect')
            ->with('/');

        $receivedUrl->execute();
    }

    /**
     * @test
     */
    #[Test]
    public function execute_LocalizedException()
    {
        $request = $this->initRequest($this->defaultRequestMap);

        $exception = new LocalizedException(new Phrase(self::LOCALIZED_MESSAGE));
        $logHelper = $this->createMock(LogHelper::class);

        $message = $this->createMessageManagerMock();
        $message->expects($this->once())
            ->method('addErrorMessage')
            ->with('Something went wrong. Please contact the seller.'); //Hardcoded string in class

        $orderHelper = $this->createMock(OrderHelper::class);
        $orderHelper->method('getExistingOrder')
            ->willThrowException($exception);

        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')
            ->willReturn($message);

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->expects($this->once())
            ->method('getSigningSecret')
            ->with(self::STORE_ID)
            ->willReturn(self::SIGNING_SECRET);

        $bugsnag = $this->createMock(Bugsnag::class);
        $bugsnag->expects($this->once())
            ->method('registerCallback')
            ->willReturnCallback(
                function (callable $callback) use ($request) {
                    $reportMock = $this->createPartialMockWithMethods(\stdClass::class, ['setMetaData']);
                    $reportMock->expects($this->once())
                        ->method('setMetaData')
                        ->with([
                            'bolt_signature' => $this->boltSignature,
                            'bolt_payload' => $this->encodedBoltPayload,
                            'store_id' => self::STORE_ID
                        ]);
                    $callback($reportMock);
                }
            );
        $bugsnag->expects($this->once())
            ->method('notifyError')
            ->with($this->equalTo('LocalizedException: '), $this->equalTo(self::LOCALIZED_MESSAGE));

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $this->cartHelper,
            $bugsnag,
            $logHelper,
            $this->checkoutSession,
            $orderHelper
        );

        $receivedUrl->method('getRequest')
            ->willReturn($request);
        $receivedUrl->expects($this->once())
            ->method('_redirect')
            ->with('/');

        $receivedUrl->execute();
    }

    /**
     * @test
     * that a signature computed with an empty key is rejected when the store has no signing secret
     *
     * @covers \Bolt\Boltpay\Controller\ReceivedUrlTrait::execute
     */
    #[Test]
    public function execute_withEmptySigningSecret_rejectsForgedSignature()
    {
        $forgedSignature = base64_encode(
            base64_encode(hash_hmac('sha256', $this->encodedBoltPayload, '', true))
        );
        $request = $this->initRequest([
            ['bolt_signature', null, $forgedSignature],
            ['bolt_payload', null, $this->encodedBoltPayload],
            ['store_id', null, self::STORE_ID]
        ]);

        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')->willReturn($this->createMessageManagerMock());

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->method('getSigningSecret')->with(self::STORE_ID)->willReturn('');

        $orderHelper = $this->createMock(OrderHelper::class);
        $orderHelper->expects($this->never())->method('getExistingOrder');

        $logHelper = $this->createMock(LogHelper::class);
        $logHelper->expects($this->once())->method('addInfoLog')->with(self::UNEQUAL_MESSAGE);

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $this->cartHelper,
            $this->bugsnag,
            $logHelper,
            $this->checkoutSession,
            $orderHelper
        );
        $receivedUrl->method('getRequest')->willReturn($request);
        $receivedUrl->expects($this->once())->method('_redirect')->with('/');

        $receivedUrl->execute();
    }

    /**
     * @test
     * that a payload signed with one store's secret is not accepted for an order of another store
     *
     * @covers \Bolt\Boltpay\Controller\ReceivedUrlTrait::execute
     */
    #[Test]
    public function execute_whenOrderBelongsToAnotherStore_rejectsRequest()
    {
        $request = $this->initRequest($this->defaultRequestMap);

        $order = $this->createMock(Order::class);
        $order->method('getStoreId')->willReturn(self::STORE_ID + 1);
        $order->expects($this->never())->method('addStatusHistoryComment');

        $message = $this->createMessageManagerMock();
        $message->expects($this->once())->method('addErrorMessage');
        $context = $this->createMock(Context::class);
        $context->method('getMessageManager')->willReturn($message);

        $configHelper = $this->createMock(ConfigHelper::class);
        $configHelper->method('getSigningSecret')->with(self::STORE_ID)->willReturn(self::SIGNING_SECRET);

        $orderHelper = $this->createMock(OrderHelper::class);
        $orderHelper->method('getExistingOrder')->with(self::INCREMENT_ID)->willReturn($order);

        $cartHelper = $this->createMock(CartHelper::class);
        $cartHelper->expects($this->never())->method('getQuoteById');

        $bugsnag = $this->createMock(Bugsnag::class);
        $bugsnag->expects($this->once())->method('notifyError')
            ->with($this->equalTo('LocalizedException: '), $this->anything());

        $receivedUrl = $this->initReceivedUrlMock(
            $context,
            $configHelper,
            $cartHelper,
            $bugsnag,
            $this->logHelper,
            $this->checkoutSession,
            $orderHelper
        );
        $receivedUrl->method('getRequest')->willReturn($request);
        $receivedUrl->expects($this->once())->method('_redirect')->with('/');

        $receivedUrl->execute();
    }

    public function setUpInternal()
    {
        $this->initRequiredMocks();
        $this->initAuthentication();
        $this->initRequestMap();
    }

    private function initRequiredMocks()
    {
        $this->context = $this->createMock(Context::class);
        $this->configHelper = $this->createMock(ConfigHelper::class);
        $this->cartHelper = $this->createMock(CartHelper::class);
        $featureSwitchDeciderMock = $this->createMock(\Bolt\Boltpay\Helper\FeatureSwitch\Decider::class);
        $this->cartHelper->expects($this->any())
            ->method('getFeatureSwitchDeciderHelper')
            ->willReturn($featureSwitchDeciderMock);

        $this->bugsnag = $this->createMock(Bugsnag::class);
        $this->logHelper = $this->createMock(LogHelper::class);
        $this->checkoutSession = $this->getMockBuilderWithMethods(CheckoutSession::class, [
                'setLastQuoteId',
                'setLastSuccessQuoteId',
                'clearHelperData',
                'setLastOrderId',
                'setRedirectUrl',
                'setLastRealOrderId',
                'setLastOrderStatus'
            ])
            ->disableOriginalConstructor()
            ->getMock();
        $this->orderHelper = $this->createMock(OrderHelper::class);
        $this->backendUrl = $this->createMock(BackendUrl::class);
        $this->redirect = $this->createMock(RedirectInterface::class);
        $this->cache = $this->createMock(CacheInterface::class);
        $this->serialize = $this->createMock(Serialize::class);
    }

    private function createOrderMock($state)
    {
        $order = $this->createMock(Order::class);
        $order->method('getState')
              ->wilLReturn($state);
        $order->method('getQuoteId')
              ->willReturn(self::QUOTE_ID);
        $order->method('getId')
              ->willReturn(self::ORDER_ID);
        $order->method('getStoreId')
              ->willReturn(self::STORE_ID);
        $order->method('getIncrementId')
              ->willReturn(self::INCREMENT_ID);
        $order->method('getStatus')
              ->willReturn(self::ORDER_STATUS);
        return $order;
    }

    private function initReceivedUrlMock($context, $configHelper, $cartHelper, $bugsnag, $logHelper, $checkoutSession, $orderHelper)
    {
        $receivedUrl = $this->getMockBuilderWithMethods(ReceivedUrl::class, [
                'getRequest',
                '_redirect'
            ])
            ->setConstructorArgs([
                $context,
                $configHelper,
                $cartHelper,
                $bugsnag,
                $logHelper,
                $checkoutSession,
                $orderHelper,
                $this->backendUrl,
                $this->cache,
                $this->serialize
            ])
            ->getMock();
        return $receivedUrl;
    }

    //sets up things to pass the check in ReceivedUrlTrait->execute()
    private function initAuthentication()
    {
        $this->encodedBoltPayload = base64_encode(self::DECODED_BOLT_PAYLOAD);
        $hashBoltPayloadWithKey = hash_hmac('sha256', $this->encodedBoltPayload, self::SIGNING_SECRET, true);
        $this->boltSignature = base64_encode(base64_encode($hashBoltPayloadWithKey));
    }

    private function initRequestMap()
    {
        $this->defaultRequestMap = [
            ['bolt_signature', null, $this->boltSignature],
            ['bolt_payload', null, $this->encodedBoltPayload],
            ['store_id', null, self::STORE_ID]
        ];
    }

    private function initRequest($requestMap)
    {
        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->expects($this->exactly(3))
            ->method('getParam')
            ->willReturnMap($requestMap);

        return $request;
    }

    private function createMessageManagerMock()
    {
        $messageManager = $this->createMock(ManagerInterface::class);
        $messageManager->method('addErrorMessage');

        return $messageManager;
    }

    private function createUrlMock()
    {
        $url = $this->createMock(UrlInterface::class);
        $url->expects($this->once())
            ->method('setScope')
            ->with(self::STORE_ID);
        $url->method('getUrl')
            ->willReturn(self::REDIRECT_URL);

        return $url;
    }
}
