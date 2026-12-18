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
 * @copyright  Copyright (c) 2017-2024 Bolt Financial, Inc (https://www.boltapp.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Test\Unit\Model\Api;

use Bolt\Boltpay\Helper\FeatureSwitch\Definitions;
use Bolt\Boltpay\Helper\SSOHelper;
use Bolt\Boltpay\Helper\SSOStateHelper;
use Bolt\Boltpay\Model\Api\OAuthRedirect;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use Bolt\Boltpay\Test\Unit\TestHelper;
use Bolt\Boltpay\Test\Unit\TestUtils;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\Test;

/**
 * @coversDefaultClass \Bolt\Boltpay\Model\Api\OAuthRedirect
 */
class OAuthRedirectTest extends BoltTestCase
{
    /**
     * @var OAuthRedirect
     */
    private $oAuthRedirect;

    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @inheritdoc
     */
    public function setUpInternal()
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->oAuthRedirect = $this->objectManager->create(OAuthRedirect::class);
        // the same session object the endpoint reads through the Bolt session helper
        $this->checkoutSession = $this->objectManager->get(\Bolt\Boltpay\Helper\Session::class)->getCheckoutSession();
        $this->checkoutSession->clearStorage();
    }

    /**
     * @inheritdoc
     */
    protected function tearDownInternal()
    {
        $this->checkoutSession->clearStorage();
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, false);
        TestUtils::saveFeatureSwitch(Definitions::M2_REPORT_SSO_STATE_NOT_ISSUED, false);
        $this->objectManager->get(\Magento\Customer\Model\Session::class)->unsetData(SSOStateHelper::SESSION_KEY);
    }

    /**
     * @test
     */
    #[Test]
    public function login_throwsNoSuchEntityException_ifSSONotEnabled()
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            false
        );
        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Request does not match any route.');
        $this->oAuthRedirect->login();
    }

    /**
     * @test
     */
    #[Test]
    public function login_throwsWebapiException_ifCodeIsEmpty()
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            true
        );
        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Bad Request');
        $this->oAuthRedirect->login('', 'scope', 'state', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_throwsWebapiException_ifScopeIsEmpty()
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            true
        );
        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Bad Request');
        $this->oAuthRedirect->login('code', '', 'state', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_throwsWebapiException_ifStateIsEmpty()
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            true
        );
        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Bad Request');
        $this->oAuthRedirect->login('code', 'scope', '', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_throwsWebapiException_ifTokenExchangeReturnsString()
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            true
        );
        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Internal Server Error');
        $this->oAuthRedirect->login('code', 'scope', 'state', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_throwsWebapiException_ifParseAndValidateTokenFailed()
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            true
        );
        $ssoHelper = $this->createMock(SSOHelper::class);
        $ssoHelper->method('getOAuthConfiguration')->willReturn(['clientid', 'clientsecret', 'boltpublickey']);
        $ssoHelper->method('exchangeToken')->willReturn((object)['access_token' => 'test access token', 'id_token' => 'test id token']);
        $ssoHelper->method('parseAndValidateJWT')->willReturn('test string');

        TestHelper::setProperty($this->oAuthRedirect, 'ssoHelper', $ssoHelper);
        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Internal Server Error');
        $this->oAuthRedirect->login('code', 'scope', 'state', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_isSuccessful()
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            true
        );
        $ssoHelper = $this->createMock(SSOHelper::class);
        $ssoHelper->expects(static::once())->method('getOAuthConfiguration')->willReturn(['clientid', 'clientsecret', 'boltpublickey']);
        $ssoHelper->expects(static::once())->method('exchangeToken')->willReturn((object)['access_token' => 'test access token', 'id_token' => 'test id token']);
        $ssoHelper->expects(static::once())->method('parseAndValidateJWT')->willReturn([
            'sub' => 'abc',
            'first_name' => 'first',
            'last_name' => 'last',
            'email' => 't@t.com',
            'email_verified' => true
        ]);
        TestHelper::setProperty($this->oAuthRedirect, 'ssoHelper', $ssoHelper);
        $this->oAuthRedirect->login('code', 'scope', 'state', '');
        $this->assertEquals('t@t.com', TestHelper::getProperty($this->oAuthRedirect, 'customerSession')->getCustomer()->getEmail());
    }

    /**
     * @test
     */
    #[Test]
    public function login_doesNotReassignOrder_ifReferenceIsNotInCheckoutSession()
    {
        $email = $this->uniqueEmail();
        $quote = TestUtils::createQuote();
        $order = $this->createGuestOrder($quote->getId(), $email);

        // The order is not this shopper's: nothing in their checkout session refers to it
        $this->loginWithBoltSSO($email, true, $quote->getId());

        $order = TestUtils::getOrderById($order->getId());
        $this->assertEmpty($order->getCustomerId());
        $this->assertEquals(1, (int)$order->getCustomerIsGuest());
    }

    /**
     * @test
     */
    #[Test]
    public function login_doesNotAttachQuote_ifReferenceIsNotInCheckoutSession()
    {
        $quote = TestUtils::createQuote();

        $this->loginWithBoltSSO($this->uniqueEmail(), true, $quote->getId());

        $this->assertEmpty($this->reloadQuote($quote->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_doesNotReassignOrder_ifReferenceIsNotNumeric()
    {
        $email = $this->uniqueEmail();
        $quote = TestUtils::createQuote();
        $order = $this->createGuestOrder($quote->getId(), $email);
        $this->checkoutSession->setLastSuccessQuoteId($quote->getId());

        $this->loginWithBoltSSO($email, true, $quote->getId() . ' OR 1=1');

        $this->assertEmpty(TestUtils::getOrderById($order->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_doesNotReassignRegisteredCustomerOrder()
    {
        $email = $this->uniqueEmail();
        $owner = $this->createCustomer($this->uniqueEmail());
        $quote = TestUtils::createQuote();
        $order = $this->createGuestOrder($quote->getId(), $email, [
            'customer_id' => $owner->getId(),
            'customer_is_guest' => 0,
        ]);
        $this->checkoutSession->setLastSuccessQuoteId($quote->getId());

        $this->loginWithBoltSSO($email, true, $quote->getId());

        $this->assertEquals($owner->getId(), TestUtils::getOrderById($order->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_doesNotReassignGuestOrder_ifEmailDoesNotMatch()
    {
        $quote = TestUtils::createQuote();
        $order = $this->createGuestOrder($quote->getId(), $this->uniqueEmail());
        $this->checkoutSession->setLastSuccessQuoteId($quote->getId());

        $this->loginWithBoltSSO($this->uniqueEmail(), true, $quote->getId());

        $this->assertEmpty(TestUtils::getOrderById($order->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_reassignsGuestOrder_ifEmailMatchesButIsNotVerifiedYet()
    {
        // e.g. a Bolt account created right after paying for this session's order
        $email = $this->uniqueEmail();
        $quote = TestUtils::createQuote();
        $order = $this->createGuestOrder($quote->getId(), $email);
        $this->checkoutSession->setLastSuccessQuoteId($quote->getId());

        $this->loginWithBoltSSO($email, false, $quote->getId());

        $this->assertEquals($this->getLoggedInCustomerId(), TestUtils::getOrderById($order->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_doesNotReassignGuestOrder_ifEmailIsNotVerifiedAndReferenceIsNotInSession()
    {
        $email = $this->uniqueEmail();
        $quote = TestUtils::createQuote();
        $order = $this->createGuestOrder($quote->getId(), $email);

        $this->loginWithBoltSSO($email, false, $quote->getId());

        $this->assertEmpty(TestUtils::getOrderById($order->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_reassignsGuestOrder_ifReferenceIsInSessionAndEmailMatches()
    {
        $email = $this->uniqueEmail();
        $quote = TestUtils::createQuote();
        $order = $this->createGuestOrder($quote->getId(), strtoupper($email));
        $this->checkoutSession->setLastSuccessQuoteId($quote->getId());

        $this->loginWithBoltSSO($email, true, $quote->getId());

        $customerId = $this->getLoggedInCustomerId();
        $order = TestUtils::getOrderById($order->getId());
        $this->assertNotEmpty($customerId);
        $this->assertEquals($customerId, $order->getCustomerId());
        $this->assertEquals(0, (int)$order->getCustomerIsGuest());
    }

    /**
     * @test
     */
    #[Test]
    public function login_reassignsGuestOrder_ifSessionHoldsImmutableQuoteOfReference()
    {
        $email = $this->uniqueEmail();
        $parentQuote = TestUtils::createQuote();
        $immutableQuote = TestUtils::createQuote(['bolt_parent_quote_id' => $parentQuote->getId()]);
        $order = $this->createGuestOrder($parentQuote->getId(), $email);
        $this->checkoutSession->setLastQuoteId($immutableQuote->getId());

        $this->loginWithBoltSSO($email, true, $parentQuote->getId());

        $this->assertEquals($this->getLoggedInCustomerId(), TestUtils::getOrderById($order->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_attachesQuote_ifReferenceIsTheSessionQuote()
    {
        $quote = TestUtils::createQuote(['is_active' => 1]);
        $this->checkoutSession->setQuoteId($quote->getId());

        $this->loginWithBoltSSO($this->uniqueEmail(), true, $quote->getId());

        $this->assertEquals($this->getLoggedInCustomerId(), $this->reloadQuote($quote->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_leavesSessionCartAlone_ifReferenceIsNotInCheckoutSession()
    {
        $sessionQuote = TestUtils::createQuote(['is_active' => 1]);
        $otherQuote = TestUtils::createQuote();
        $this->checkoutSession->setQuoteId($sessionQuote->getId());

        // e.g. a product page checkout cart, which Bolt creates outside the shopper's session
        $this->loginWithBoltSSO($this->uniqueEmail(), true, $otherQuote->getId());

        $this->assertEmpty($this->reloadQuote($sessionQuote->getId())->getCustomerId());
        $this->assertEmpty($this->reloadQuote($otherQuote->getId())->getCustomerId());
    }

    /**
     * @test
     */
    #[Test]
    public function login_remembersUnboundReferenceForOrderSave()
    {
        // product page checkout: Bolt logs the shopper in before the store page saves the paid order
        $quote = TestUtils::createQuote();
        $email = $this->uniqueEmail();

        $this->loginWithBoltSSO($email, false, $quote->getId());

        $link = $this->objectManager->get(\Bolt\Boltpay\Helper\Session::class)
            ->takeSsoPendingOrderLink($quote->getId());
        $this->assertEquals($this->getLoggedInCustomerId(), $link['customer_id']);
        $this->assertEquals($email, $link['email']);
    }

    /**
     * Run a successful Bolt SSO login whose verified id_token carries the given email
     *
     * @param string $email
     * @param bool   $emailVerified
     * @param string $reference
     */
    private function loginWithBoltSSO($email, $emailVerified, $reference)
    {
        TestUtils::saveFeatureSwitch(
            Definitions::M2_ENABLE_BOLT_SSO,
            true
        );
        $ssoHelper = $this->createMock(SSOHelper::class);
        $ssoHelper->method('getOAuthConfiguration')->willReturn(['clientid', 'clientsecret', 'boltpublickey']);
        $ssoHelper->method('exchangeToken')->willReturn((object)['access_token' => 'test access token', 'id_token' => 'test id token']);
        $ssoHelper->method('parseAndValidateJWT')->willReturn([
            'sub' => 'sub-' . $email,
            'first_name' => 'first',
            'last_name' => 'last',
            'email' => $email,
            'email_verified' => $emailVerified
        ]);
        TestHelper::setProperty($this->oAuthRedirect, 'ssoHelper', $ssoHelper);
        $this->oAuthRedirect->login('code', 'scope', 'state', (string)$reference);
    }

    /**
     * @return int|null
     */
    private function getLoggedInCustomerId()
    {
        return TestHelper::getProperty($this->oAuthRedirect, 'customerSession')->getCustomerId();
    }

    /**
     * @return string
     */
    private function uniqueEmail()
    {
        return 'sso-' . uniqid('', true) . '@example.com';
    }

    /**
     * @param int    $quoteId
     * @param string $email
     * @param array  $data
     *
     * @return \Magento\Sales\Model\Order
     */
    private function createGuestOrder($quoteId, $email, $data = [])
    {
        return TestUtils::createDumpyOrder(
            array_merge(['quote_id' => $quoteId], $data),
            [
                'firstname' => 'John',
                'lastname' => 'McCombs',
                'street' => '4553 Annalee Way',
                'city' => 'Knoxville',
                'postcode' => '37921',
                'telephone' => '111111111',
                'country_id' => 'US',
                'region_id' => '56',
                'email' => $email,
            ]
        );
    }

    /**
     * @param string $email
     *
     * @return \Magento\Customer\Api\Data\CustomerInterface
     */
    private function createCustomer($email)
    {
        $store = $this->objectManager->get(StoreManagerInterface::class)->getStore();
        $customer = $this->objectManager->get(CustomerInterfaceFactory::class)->create();
        $customer->setWebsiteId($store->getWebsiteId());
        $customer->setStoreId($store->getId());
        $customer->setFirstname('Order');
        $customer->setLastname('Owner');
        $customer->setEmail($email);
        return $this->objectManager->get(CustomerRepositoryInterface::class)->save($customer);
    }

    /**
     * @param int $quoteId
     *
     * @return Quote
     */
    private function reloadQuote($quoteId)
    {
        return $this->objectManager->create(Quote::class)->loadByIdWithoutStore($quoteId);
    }

    // The two attack tests below come from PR #2024 (Santhosh Charan Murarishetty)

    /**
     * Logs in the Bolt shopper t@t.com with the given reference
     *
     * @param string   $reference
     * @param int|null $sessionQuoteId the cart held by the browser session making the request
     *
     * @return int id of the logged in customer
     */
    private function loginWithReference($reference, $sessionQuoteId = null)
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        $ssoHelper = $this->createMock(SSOHelper::class);
        $ssoHelper->method('getOAuthConfiguration')->willReturn(['clientid', 'clientsecret', 'boltpublickey']);
        $ssoHelper->method('exchangeToken')->willReturn((object)['access_token' => 'token', 'id_token' => 'id token']);
        $ssoHelper->method('parseAndValidateJWT')->willReturn([
            'sub' => 'abc',
            'first_name' => 'first',
            'last_name' => 'last',
            'email' => 't@t.com',
            'email_verified' => true
        ]);
        TestHelper::setProperty($this->oAuthRedirect, 'ssoHelper', $ssoHelper);
        // the checkout session is shared with the rest of the suite, so its cart is put back afterwards
        $checkoutSession = $this->objectManager->get(\Magento\Checkout\Model\Session::class);
        $previousQuoteId = $checkoutSession->getQuoteId();
        $checkoutSession->setQuoteId($sessionQuoteId);
        try {
            $this->oAuthRedirect->login('code', 'scope', 'state', (string)$reference);
        } finally {
            $checkoutSession->setQuoteId($previousQuoteId);
        }
        return TestHelper::getProperty($this->oAuthRedirect, 'customerSession')->getCustomerId();
    }

    /**
     * @test
     * that a reference naming somebody else's guest order and cart leaves both untouched
     */
    #[Test]
    public function login_withReferenceOfAnotherShoppersOrderAndCart_linksNeither()
    {
        $quote = TestUtils::createQuote();
        $order = TestUtils::createDumpyOrder(['quote_id' => $quote->getId()]);

        $this->loginWithReference($quote->getId());

        $savedOrder = TestUtils::getOrderById($order->getId());
        static::assertEmpty($savedOrder->getCustomerId());
        static::assertEquals(1, $savedOrder->getCustomerIsGuest());
        static::assertEmpty(TestUtils::getQuoteById($quote->getId())->getCustomerId());
        TestUtils::cleanupSharedFixtures([$order]);
    }

    /**
     * @test
     * that an order already on another customer's account is not moved
     */
    #[Test]
    public function login_withReferenceOfAnotherCustomersOrder_doesNotMoveIt()
    {
        $store = $this->objectManager->get(\Magento\Store\Model\StoreManagerInterface::class)->getStore();
        $owner = $this->objectManager->create(\Magento\Customer\Model\Customer::class);
        $owner->setWebsiteId($store->getWebsiteId())->setStoreId($store->getId())->setGroupId(1)
            ->setEmail(uniqid('owner') . '@t.com')->setFirstname('Order')->setLastname('Owner')->save();
        $quote = TestUtils::createQuote();
        $order = TestUtils::createDumpyOrder(
            ['quote_id' => $quote->getId(), 'customer_id' => $owner->getId(), 'customer_is_guest' => 0, 'customer_email' => 't@t.com']
        );

        $this->loginWithReference($quote->getId(), $quote->getId());

        static::assertEquals($owner->getId(), TestUtils::getOrderById($order->getId())->getCustomerId());
        TestUtils::cleanupSharedFixtures([$order]);
        $owner->delete();
    }

    /**
     * Makes the login reach the customer lookup without calling Bolt
     */
    private function mockSuccessfulTokenExchange()
    {
        $ssoHelper = $this->createMock(SSOHelper::class);
        $ssoHelper->method('getOAuthConfiguration')->willReturn(['clientid', 'clientsecret', 'boltpublickey']);
        $ssoHelper->method('exchangeToken')->willReturn((object)['access_token' => 'test access token', 'id_token' => 'test id token']);
        $ssoHelper->method('parseAndValidateJWT')->willReturn([
            'sub' => 'abc',
            'first_name' => 'first',
            'last_name' => 'last',
            'email' => 't@t.com',
            'email_verified' => true
        ]);
        TestHelper::setProperty($this->oAuthRedirect, 'ssoHelper', $ssoHelper);
        return $ssoHelper;
    }

    /**
     * @test
     */
    #[Test]
    public function login_isRefusedBeforeTheTokenExchange_whenStateIsEnforcedAndWasNotIssuedByTheSession()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $ssoHelper = $this->mockSuccessfulTokenExchange();
        $ssoHelper->expects(static::never())->method('exchangeToken');
        $this->objectManager->get(SSOStateHelper::class)->issue();

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Forbidden');
        $this->oAuthRedirect->login('code', 'scope', 'attackerstate', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_isRefused_whenStateIsEnforcedAndTheSessionIssuedNone()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $this->mockSuccessfulTokenExchange();

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Forbidden');
        $this->oAuthRedirect->login('code', 'scope', 'somestate', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_isSuccessful_whenStateIsEnforcedAndWasIssuedByTheSession()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $this->mockSuccessfulTokenExchange();
        $state = $this->objectManager->get(SSOStateHelper::class)->issue();

        $this->oAuthRedirect->login('code', 'scope', $state, '');

        $this->assertEquals('t@t.com', TestHelper::getProperty($this->oAuthRedirect, 'customerSession')->getCustomer()->getEmail());
    }

    /**
     * @test
     */
    #[Test]
    public function login_isRefused_whenStateIsEnforcedAndWasAlreadyUsed()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $this->mockSuccessfulTokenExchange();
        $state = $this->objectManager->get(SSOStateHelper::class)->issue();
        $this->oAuthRedirect->login('code', 'scope', $state, '');

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Forbidden');
        $this->oAuthRedirect->login('code', 'scope', $state, '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_isRefusedBeforeTheTokenExchange_whenStateIsEnforcedAndHasExpired()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $ssoHelper = $this->mockSuccessfulTokenExchange();
        $ssoHelper->expects(static::never())->method('exchangeToken');
        $this->objectManager->get(\Magento\Customer\Model\Session::class)
            ->setData(SSOStateHelper::SESSION_KEY, ['expiredstate' => time() - 1]);
        $bugsnag = $this->createMock(\Bolt\Boltpay\Helper\Bugsnag::class);
        $bugsnag->expects(static::once())->method('notifyError')
            ->with('OAuthRedirect', 'SSO state check failed (expired), login refused');
        TestHelper::setProperty($this->oAuthRedirect, 'bugsnag', $bugsnag);

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Forbidden');
        $this->oAuthRedirect->login('code', 'scope', 'expiredstate', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_sendsTheShopperToTheSignInPage_whenARefusedLoginIsAPageNavigation()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $ssoHelper = $this->mockSuccessfulTokenExchange();
        $ssoHelper->expects(static::never())->method('exchangeToken');
        $this->mockRequestHeaders(['Sec-Fetch-Mode' => 'navigate']);
        $response = $this->createMock(\Magento\Framework\Webapi\Rest\Response::class);
        $response->expects(static::once())->method('setRedirect')
            ->with(static::stringContains('customer/account/login'))->willReturnSelf();
        $response->expects(static::once())->method('sendResponse');
        TestHelper::setProperty($this->oAuthRedirect, 'response', $response);
        $messageManager = $this->createMock(\Magento\Framework\Message\ManagerInterface::class);
        $messageManager->expects(static::once())->method('addErrorMessage');
        TestHelper::setProperty($this->oAuthRedirect, 'messageManager', $messageManager);

        $this->oAuthRedirect->login('code', 'scope', 'somestate', '');
    }

    /**
     * Makes the login see the given request headers
     *
     * @param array $headers
     */
    private function mockRequestHeaders(array $headers)
    {
        $request = $this->createMock(\Magento\Framework\App\Request\Http::class);
        $request->method('getHeader')->willReturnCallback(function ($name) use ($headers) {
            return $headers[$name] ?? false;
        });
        TestHelper::setProperty($this->oAuthRedirect, 'request', $request);
    }

    /**
     * @test
     */
    #[Test]
    public function login_sendsTheShopperToTheSignInPage_whenARefusedLoginAsksForHtmlAndSendsNoFetchMode()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $this->mockSuccessfulTokenExchange();
        $this->mockRequestHeaders(['Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8']);
        $response = $this->createMock(\Magento\Framework\Webapi\Rest\Response::class);
        $response->expects(static::once())->method('setRedirect')
            ->with(static::stringContains('customer/account/login'))->willReturnSelf();
        $response->expects(static::once())->method('sendResponse');
        TestHelper::setProperty($this->oAuthRedirect, 'response', $response);

        $this->oAuthRedirect->login('code', 'scope', 'somestate', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_isForbidden_whenARefusedScriptCallAsksForHtml()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, true);
        $this->mockSuccessfulTokenExchange();
        $this->mockRequestHeaders(['Sec-Fetch-Mode' => 'cors', 'Accept' => 'text/html']);

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage('Forbidden');
        $this->oAuthRedirect->login('code', 'scope', 'somestate', '');
    }

    /**
     * @test
     */
    #[Test]
    public function login_goesOn_whenStateDoesNotMatchButIsNotEnforced()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, false);
        $this->mockSuccessfulTokenExchange();
        $this->objectManager->get(SSOStateHelper::class)->issue();
        $bugsnag = $this->createMock(\Bolt\Boltpay\Helper\Bugsnag::class);
        $bugsnag->expects(static::once())->method('notifyError')
            ->with('OAuthRedirect', 'SSO state check failed (mismatch), not enforced');
        TestHelper::setProperty($this->oAuthRedirect, 'bugsnag', $bugsnag);

        $this->oAuthRedirect->login('code', 'scope', 'otherstate', '');

        $this->assertEquals('t@t.com', TestHelper::getProperty($this->oAuthRedirect, 'customerSession')->getCustomer()->getEmail());
    }

    /**
     * @test
     */
    #[Test]
    public function login_goesOnAndIsReported_whenTheSessionIssuedNoStateAndReportingIsOn()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, false);
        TestUtils::saveFeatureSwitch(Definitions::M2_REPORT_SSO_STATE_NOT_ISSUED, true);
        $this->mockSuccessfulTokenExchange();
        $bugsnag = $this->createMock(\Bolt\Boltpay\Helper\Bugsnag::class);
        $bugsnag->expects(static::once())->method('notifyError')
            ->with('OAuthRedirect', 'SSO state check failed (none_issued), not enforced');
        TestHelper::setProperty($this->oAuthRedirect, 'bugsnag', $bugsnag);

        $this->oAuthRedirect->login('code', 'scope', 'somestate', '');

        $this->assertEquals('t@t.com', TestHelper::getProperty($this->oAuthRedirect, 'customerSession')->getCustomer()->getEmail());
    }

    /**
     * @test
     */
    #[Test]
    public function login_isNotReported_whenTheSessionIssuedNoStateAndReportingIsOff()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, false);
        TestUtils::saveFeatureSwitch(Definitions::M2_REPORT_SSO_STATE_NOT_ISSUED, false);
        $this->mockSuccessfulTokenExchange();
        $bugsnag = $this->createMock(\Bolt\Boltpay\Helper\Bugsnag::class);
        $bugsnag->expects(static::never())->method('notifyError');
        TestHelper::setProperty($this->oAuthRedirect, 'bugsnag', $bugsnag);

        $this->oAuthRedirect->login('code', 'scope', 'somestate', '');
    }
}
