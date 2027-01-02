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

use Bolt\Boltpay\Controller\Order\Save;
use Bolt\Boltpay\Helper\Bugsnag;
use Bolt\Boltpay\Helper\Config;
use Bolt\Boltpay\Helper\Order as OrderHelper;
use Bolt\Boltpay\Helper\Cart as CartHelper;
use Magento\Checkout\Model\Session;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory as ResultJsonFactory;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use Magento\Quote\Model\Quote;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use PHPUnit_Framework_MockObject_MockObject as MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Class HintsTest
 * @package Bolt\Boltpay\Test\Unit\Controller\Order
 * @coversDefaultClass \Bolt\Boltpay\Controller\Order\Save
 */
class SaveTest extends BoltTestCase
{
    const ORDER_ID = 1234;
    const QUOTE_ID = 5678;
    const PPC_QUOTE_ID = 5679;
    const PARENT_QUOTE_ID = 5677;
    const CUSTOMER_ID = 42;
    const INCREMENT_ID = 1235;
    const STATUS = "Ready";
    const REFERENCE = "referenceValue";
    const SUCCESS_URL = "http://url.return.value/";
    const EXCEPTION_MESSAGE = "Exception Message";

    /**
     * @var Order | MockObject
     */
    private $orderMock;

    /**
     * @var Quote | MockObject
     */
    private $quoteMock;

    /**
     * @var Bugsnag | MockObject
     */
    private $bugsnagMock;

    /**
     * @var OrderHelper | MockObject
     */
    private $orderHelper;

    /**
     * @var Session | MockObject
     */
    private $checkoutSession;

    /**
     * @var Config | MockObject
     */
    private $configHelper;

    /**
     * @var DataObjectFactory
     */
    private $dataObjectFactory;

    /**
     * @var Context
     */
    private $context;
    
    /**
     * @var MockObject|ResultJsonFactory mocked instance of JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @var CustomerSession | MockObject
     */
    private $customerSession;

    protected function setUpInternal()
    {
        $this->initRequiredMocks();
    }

    /**
     * @test
     * that constructor sets internal properties
     *
     * @covers ::__construct
     */
    #[Test]
    public function constructor_always_setsInternalProperties()
    {
        $instance = new Save(
            $this->context,
            $this->resultJsonFactory,
            $this->checkoutSession,
            $this->orderHelper,
            $this->configHelper,
            $this->bugsnagMock,
            $this->dataObjectFactory,
            $this->customerSession
        );

        static::assertAttributeEquals($this->resultJsonFactory, 'resultJsonFactory', $instance);
        static::assertAttributeEquals($this->checkoutSession, 'checkoutSession', $instance);
        static::assertAttributeEquals($this->orderHelper, 'orderHelper', $instance);
        static::assertAttributeEquals($this->configHelper, 'configHelper', $instance);
        static::assertAttributeEquals($this->bugsnagMock, 'bugsnag', $instance);
        static::assertAttributeEquals($this->dataObjectFactory, 'dataObjectFactory', $instance);
        static::assertAttributeEquals($this->customerSession, 'customerSession', $instance);
    }

    /**
     * @test
     * @param $isPPCCase true for PPC case, when we need to save checkout quote
     *
     * @dataProvider executeProvider
     */
    #[Test]
    #[DataProvider('executeProvider')]
    public function execute_HappyPath($isPPCCase)
    {
        $result = [
            'status' => 'success',
            'success_url' => self::SUCCESS_URL
        ];

        $json = $this->getMockBuilder(Json::class)
            ->disableOriginalConstructor()
            ->getMock();
        $json->expects($this->once())
            ->method('setData')
            ->with($result);
        $jsonFactory = $this->getMockBuilder(ResultJsonFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $jsonFactory->method('create')->willReturn($json);

        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturn(self::SUCCESS_URL);
        $this->context->method('getUrl')->willReturn($url);

        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturn(self::REFERENCE);

        // a product page checkout quote is created server-to-server for a guest
        $savedQuote = $isPPCCase
            ? $this->createBoundTestQuote(self::QUOTE_ID, self::QUOTE_ID, null, CartHelper::BOLT_CHECKOUT_TYPE_PPC)
            : $this->quoteMock;
        $this->orderHelper->method('saveUpdateOrder')->willReturn([$savedQuote, $this->orderMock]);

        $checkoutSession = $this->getMockBuilderWithMethods(Session::class, [
                'setLastQuoteId',
                'setLastSuccessQuoteId',
                'clearHelperData',
                'replaceQuote',
                'setQuoteId',
                'setLastOrderId',
                'setLastRealOrderId',
                'setLastOrderStatus',
                'getQuote',
                'getQuoteId'
            ])
            ->disableOriginalConstructor()
            ->getMock();

        //clearQuoteSession
        $checkoutSession->expects($this->once())->method('setLastQuoteId')->with(self::QUOTE_ID)->willReturnSelf();
        $checkoutSession->expects($this->once())->method('setLastSuccessQuoteId')->with(self::QUOTE_ID)->willReturnSelf();
        $checkoutSession->expects($this->once())->method('clearHelperData')->willReturnSelf();

        //clearOrderSession
        $checkoutSession->expects($this->once())->method('setLastOrderId')->with(self::ORDER_ID)->willReturnSelf();
        $checkoutSession->expects($this->once())->method('setLastRealOrderId')->with(self::INCREMENT_ID)->willReturnSelf();
        $checkoutSession->expects($this->once())->method('setLastOrderStatus')->with(self::STATUS)->willReturnSelf();

        if ($isPPCCase) {
            $checkoutQuote = $this->createMock(Order::class);
            $checkoutQuote->method('getId')->willReturn(self::PPC_QUOTE_ID);
            $checkoutSession->expects($this->once())->method('getQuote')->willReturn($checkoutQuote);
            $checkoutSession->method('getQuoteId')->willReturn(self::PPC_QUOTE_ID);
            //replaceQuote
            $checkoutSession->method('replaceQuote')->with($checkoutQuote);
        } else {
            $checkoutSession->expects($this->once())->method('getQuote')->willReturn(null);
            $checkoutSession->method('getQuoteId')->willReturn(self::QUOTE_ID);
            //replaceQuote
            $checkoutSession->method('replaceQuote')->with($this->quoteMock);
        }

        $save = $this->getMockBuilderWithMethods(Save::class, [
                'getRequest',
                'replaceQuote',
                'clearQuoteSession',
                'clearOrderSession'
            ])
            ->setConstructorArgs([
                $this->context,
                $jsonFactory,
                $checkoutSession,
                $this->orderHelper,
                $this->configHelper,
                $this->bugsnagMock,
                $this->dataObjectFactory,
                $this->customerSession
            ])
            ->getMock();

        $save->method('getRequest')->willReturn($request);

        $this->bugsnagMock->expects($this->never())->method('notifyError');

        $save->execute();
    }

    public static function executeProvider()
    {
        return [[true], [false]];
    }

    /**
     * @test
     */
    #[Test]
    public function execute_Exception()
    {
        $expected = [
            'status' => 'error',
            'code' => 6009,
            'message' => 'The order could not be saved.',
            'reference' => null
        ];
        $exception = new \Exception(self::EXCEPTION_MESSAGE);

        $request = $this->createMock(RequestInterface::class);
        $request->expects($this->once())->method('getParam')->with('reference');

        $this->bugsnagMock->expects($this->once())->method('notifyException')->with($exception);

        $this->orderHelper->method('saveUpdateOrder')->willThrowException($exception);

        $json = $this->getMockBuilder(Json::class)
            ->disableOriginalConstructor()
            ->getMock();
        $json->expects($this->once())->method('setHttpResponseCode')->with(422);
        $json->expects($this->once())->method('setData')->with($expected);
        $jsonFactory = $this->getMockBuilder(ResultJsonFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $jsonFactory->method('create')->willReturn($json);

        $save = $this->getMockBuilderWithMethods(Save::class, ['getRequest'])
            ->setConstructorArgs([
                $this->context,
                $jsonFactory,
                $this->checkoutSession,
                $this->orderHelper,
                $this->configHelper,
                $this->bugsnagMock,
                $this->dataObjectFactory,
                $this->customerSession
            ])
            ->getMock();

        $save->method('getRequest')->willReturn($request);

        $save->execute();
    }

    /**
     * @test
     * that a posted reference reaches the order lookup
     */
    #[Test]
    public function execute_referenceInPostRequest_isLookedUp()
    {
        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getParam')->willReturn(self::REFERENCE);
        $request->method('isPost')->willReturn(true);

        $this->orderHelper->expects($this->once())->method('saveUpdateOrder')->with(self::REFERENCE)
            ->willThrowException(new \Exception(self::EXCEPTION_MESSAGE));

        $json = $this->getMockBuilder(Json::class)
            ->disableOriginalConstructor()
            ->getMock();
        $jsonFactory = $this->getMockBuilder(ResultJsonFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $jsonFactory->method('create')->willReturn($json);

        $save = $this->getMockBuilderWithMethods(Save::class, ['getRequest'])
            ->setConstructorArgs([
                $this->context,
                $jsonFactory,
                $this->checkoutSession,
                $this->orderHelper,
                $this->configHelper,
                $this->bugsnagMock,
                $this->dataObjectFactory,
                $this->customerSession
            ])
            ->getMock();

        $save->method('getRequest')->willReturn($request);

        $save->execute();
    }

    /**
     * @test
     * that a reference arriving in a GET request is refused before any order is looked up
     */
    #[Test]
    public function execute_referenceInGetRequest_isRefused()
    {
        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getParam')->willReturn(self::REFERENCE);
        $request->method('isPost')->willReturn(false);

        $this->orderHelper->expects($this->never())->method('saveUpdateOrder');
        $this->checkoutSession->expects($this->never())->method('clearQuote');
        $this->checkoutSession->expects($this->never())->method('replaceQuote');

        $json = $this->getMockBuilder(Json::class)
            ->disableOriginalConstructor()
            ->getMock();
        $json->expects($this->once())->method('setHttpResponseCode')->with(422);
        $jsonFactory = $this->getMockBuilder(ResultJsonFactory::class)
            ->disableOriginalConstructor()
            ->getMock();
        $jsonFactory->method('create')->willReturn($json);

        $save = $this->getMockBuilderWithMethods(Save::class, ['getRequest'])
            ->setConstructorArgs([
                $this->context,
                $jsonFactory,
                $this->checkoutSession,
                $this->orderHelper,
                $this->configHelper,
                $this->bugsnagMock,
                $this->dataObjectFactory,
                $this->customerSession
            ])
            ->getMock();

        $save->method('getRequest')->willReturn($request);

        $save->execute();
    }

    /**
     * @test
     * that the session holding the Bolt parent quote of the saved (immutable) quote gets the order
     */
    #[Test]
    public function execute_sessionHoldsParentQuote_setsLastOrder()
    {
        $quote = $this->createBoundTestQuote(self::QUOTE_ID, self::PARENT_QUOTE_ID, null);
        $checkoutSession = $this->createCheckoutSessionMock(self::PARENT_QUOTE_ID);
        $checkoutSession->expects($this->once())->method('setLastOrderId')->with(self::ORDER_ID)->willReturnSelf();
        $checkoutSession->expects($this->once())->method('setLastQuoteId')->with(self::QUOTE_ID)->willReturnSelf();

        $this->runSave($checkoutSession, $quote, 'success');
    }

    /**
     * @test
     * that a quote assigned to the logged in customer is accepted even when the session holds another cart
     */
    #[Test]
    public function execute_quoteOfLoggedInCustomer_setsLastOrder()
    {
        $quote = $this->createBoundTestQuote(self::QUOTE_ID, self::QUOTE_ID, self::CUSTOMER_ID);
        $this->customerSession->method('getCustomerId')->willReturn(self::CUSTOMER_ID);
        $checkoutSession = $this->createCheckoutSessionMock(self::PPC_QUOTE_ID);
        $checkoutSession->expects($this->once())->method('setLastOrderId')->with(self::ORDER_ID)->willReturnSelf();

        $this->runSave($checkoutSession, $quote, 'success');
    }

    /**
     * @test
     * that a reference for someone else's transaction does not put their order into this session
     */
    #[Test]
    public function execute_quoteNotInSession_keepsCallersOwnCart()
    {
        $quote = $this->createBoundTestQuote(self::QUOTE_ID, self::PARENT_QUOTE_ID, self::CUSTOMER_ID);
        $ownCart = $this->createBoundTestQuote(self::PPC_QUOTE_ID, null, null);
        // a different shopper, logged in or not, with their own cart
        $this->customerSession->method('getCustomerId')->willReturn(self::CUSTOMER_ID + 1);
        $checkoutSession = $this->createCheckoutSessionMock(self::PPC_QUOTE_ID, $ownCart);
        foreach ([
            'setLastQuoteId', 'setLastSuccessQuoteId', 'clearHelperData',
            'setLastOrderId', 'setLastRealOrderId', 'setLastOrderStatus', 'clearQuote'
        ] as $method) {
            $checkoutSession->expects($this->never())->method($method);
        }
        // order creation swapped the session quote, so the caller's own cart is put back
        $checkoutSession->expects($this->once())->method('replaceQuote')->with($ownCart);
        $this->bugsnagMock->expects($this->once())->method('notifyError');

        $this->runSave($checkoutSession, $quote, 'success');
    }

    /**
     * @test
     * that a guest with no cart in the session cannot claim an order by its reference
     */
    #[Test]
    public function execute_emptySession_clearsSessionQuote()
    {
        $quote = $this->createBoundTestQuote(self::QUOTE_ID, self::PARENT_QUOTE_ID, null);
        $this->customerSession->method('getCustomerId')->willReturn(null);
        $checkoutSession = $this->createCheckoutSessionMock(null);
        $checkoutSession->expects($this->never())->method('setLastOrderId');
        $checkoutSession->expects($this->never())->method('replaceQuote');
        // no cart of their own, so the quote put there by order creation is removed
        $checkoutSession->expects($this->once())->method('clearQuote');

        $this->runSave($checkoutSession, $quote, 'success');
    }

    /**
     * @test
     * that a product page checkout quote of a registered customer still has to be the caller's own
     */
    #[Test]
    public function execute_registeredCustomersPpcQuote_notInSessionOfAnotherShopper()
    {
        $quote = $this->createBoundTestQuote(
            self::QUOTE_ID,
            self::QUOTE_ID,
            self::CUSTOMER_ID,
            CartHelper::BOLT_CHECKOUT_TYPE_PPC
        );
        $this->customerSession->method('getCustomerId')->willReturn(null);
        $checkoutSession = $this->createCheckoutSessionMock(null);
        $checkoutSession->expects($this->never())->method('setLastOrderId');
        $checkoutSession->expects($this->once())->method('clearQuote');

        $this->runSave($checkoutSession, $quote, 'success');
    }

    /**
     * @test
     * that the error response does not echo the exception text
     */
    #[Test]
    public function execute_exception_doesNotLeakMessage()
    {
        $exception = new \Exception('Unknown quote id: 999');
        $this->orderHelper->method('saveUpdateOrder')->willThrowException($exception);
        $this->bugsnagMock->expects($this->once())->method('notifyException')->with($exception);

        $json = $this->getMockBuilder(Json::class)->disableOriginalConstructor()->getMock();
        $json->expects($this->once())->method('setData')->with($this->callback(function ($data) {
            return $data['status'] === 'error'
                && strpos($data['message'], '999') === false
                && $data['reference'] === self::REFERENCE;
        }));
        $jsonFactory = $this->getMockBuilder(ResultJsonFactory::class)->disableOriginalConstructor()->getMock();
        $jsonFactory->method('create')->willReturn($json);

        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getParam')->willReturn(self::REFERENCE);
        $request->method('isPost')->willReturn(true);

        $save = $this->getMockBuilderWithMethods(Save::class, ['getRequest'])
            ->setConstructorArgs([
                $this->context,
                $jsonFactory,
                $this->checkoutSession,
                $this->orderHelper,
                $this->configHelper,
                $this->bugsnagMock,
                $this->dataObjectFactory,
                $this->customerSession
            ])
            ->getMock();
        $save->method('getRequest')->willReturn($request);

        $save->execute();
    }

    /**
     * @test
     * that a failed order creation does not leave the transaction's quote in the caller's session
     */
    #[Test]
    public function execute_saveFails_restoresCallersOwnCart()
    {
        $ownCart = $this->createBoundTestQuote(self::PPC_QUOTE_ID, null, null);
        $checkoutSession = $this->createCheckoutSessionMock(self::PPC_QUOTE_ID, $ownCart);
        $checkoutSession->expects($this->once())->method('replaceQuote')->with($ownCart);
        $checkoutSession->expects($this->never())->method('setLastOrderId');

        $this->orderHelper->method('saveUpdateOrder')->willThrowException(new \Exception('submit failed'));

        $json = $this->getMockBuilder(Json::class)->disableOriginalConstructor()->getMock();
        $json->expects($this->once())->method('setHttpResponseCode')->with(422);
        $jsonFactory = $this->getMockBuilder(ResultJsonFactory::class)->disableOriginalConstructor()->getMock();
        $jsonFactory->method('create')->willReturn($json);

        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getParam')->willReturn(self::REFERENCE);
        $request->method('isPost')->willReturn(true);

        $save = $this->getMockBuilderWithMethods(Save::class, ['getRequest'])
            ->setConstructorArgs([
                $this->context,
                $jsonFactory,
                $checkoutSession,
                $this->orderHelper,
                $this->configHelper,
                $this->bugsnagMock,
                $this->dataObjectFactory,
                $this->customerSession
            ])
            ->getMock();
        $save->method('getRequest')->willReturn($request);

        $save->execute();
    }

    /**
     * @param int      $id
     * @param int      $parentId
     * @param int|null $customerId
     * @param int|null $checkoutType
     *
     * @return Quote|MockObject
     */
    private function createBoundTestQuote($id, $parentId, $customerId, $checkoutType = null)
    {
        $quote = $this->getMockBuilderWithMethods(
            Quote::class,
            ['getId', 'getBoltParentQuoteId', 'getCustomerId', 'getBoltCheckoutType']
        )
            ->disableOriginalConstructor()
            ->getMock();
        $quote->method('getBoltCheckoutType')->willReturn($checkoutType);
        $quote->method('getId')->willReturn($id);
        $quote->method('getBoltParentQuoteId')->willReturn($parentId);
        $quote->method('getCustomerId')->willReturn($customerId);
        return $quote;
    }

    /**
     * @param int|null           $sessionQuoteId
     * @param Quote|MockObject|null $sessionQuote
     *
     * @return Session|MockObject
     */
    private function createCheckoutSessionMock($sessionQuoteId, $sessionQuote = null)
    {
        $checkoutSession = $this->getMockBuilderWithMethods(Session::class, [
                'setLastQuoteId',
                'setLastSuccessQuoteId',
                'clearHelperData',
                'replaceQuote',
                'setLastOrderId',
                'setLastRealOrderId',
                'setLastOrderStatus',
                'getQuote',
                'getQuoteId',
                'clearQuote'
            ])
            ->disableOriginalConstructor()
            ->getMock();
        $checkoutSession->method('getQuoteId')->willReturn($sessionQuoteId);
        $checkoutSession->method('getQuote')->willReturn($sessionQuote);
        foreach ([
            'setLastQuoteId', 'setLastSuccessQuoteId', 'clearHelperData',
            'setLastOrderId', 'setLastRealOrderId', 'setLastOrderStatus'
        ] as $method) {
            $checkoutSession->method($method)->willReturnSelf();
        }
        return $checkoutSession;
    }

    /**
     * @param Session|MockObject $checkoutSession
     * @param Quote|MockObject   $quote
     * @param string             $expectedStatus
     */
    private function runSave($checkoutSession, $quote, $expectedStatus)
    {
        $this->orderHelper->method('saveUpdateOrder')->with(self::REFERENCE)->willReturn([$quote, $this->orderMock]);

        $json = $this->getMockBuilder(Json::class)->disableOriginalConstructor()->getMock();
        $json->expects($this->once())->method('setData')->with($this->callback(function ($data) use ($expectedStatus) {
            return $data['status'] === $expectedStatus;
        }));
        $jsonFactory = $this->getMockBuilder(ResultJsonFactory::class)->disableOriginalConstructor()->getMock();
        $jsonFactory->method('create')->willReturn($json);

        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturn(self::SUCCESS_URL);
        $this->context->method('getUrl')->willReturn($url);

        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getParam')->willReturn(self::REFERENCE);
        $request->method('isPost')->willReturn(true);

        $save = $this->getMockBuilderWithMethods(Save::class, ['getRequest'])
            ->setConstructorArgs([
                $this->context,
                $jsonFactory,
                $checkoutSession,
                $this->orderHelper,
                $this->configHelper,
                $this->bugsnagMock,
                $this->dataObjectFactory,
                $this->customerSession
            ])
            ->getMock();
        $save->method('getRequest')->willReturn($request);

        $save->execute();
    }

    protected function initRequiredMocks()
    {
        $this->orderHelper = $this->createMock(OrderHelper::class);
        $this->orderMock = $this->createMock(Order::class);
        $this->quoteMock = $this->createMock(Quote::class);
        $this->context = $this->createMock(Context::class);
        $this->checkoutSession = $this->createMock(Session::class);
        $this->dataObjectFactory = $this->createMock(DataObjectFactory::class);
        $this->resultJsonFactory = $this->createMock(ResultJsonFactory::class);
        $this->configHelper = $this->createMock(Config::class);
        $this->bugsnagMock = $this->createMock(Bugsnag::class);
        $this->customerSession = $this->createMock(CustomerSession::class);

        //Set up method returns
        $this->orderMock->method('getId')->willReturn(self::ORDER_ID);
        $this->orderMock->method('getIncrementId')->willReturn(self::INCREMENT_ID);
        $this->orderMock->method('getStatus')->willReturn(self::STATUS);

        $this->quoteMock->method('getId')->willReturn(self::QUOTE_ID);

        $this->configHelper->method('getSuccessPageRedirect')->willReturn(self::SUCCESS_URL);
    }
}
