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
use Bolt\Boltpay\Model\Api\OAuthRedirect;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use Bolt\Boltpay\Test\Unit\TestHelper;
use Bolt\Boltpay\Test\Unit\TestUtils;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Webapi\Exception as WebapiException;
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
     * @inheritdoc
     */
    public function setUpInternal()
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->oAuthRedirect = $this->objectManager->create(OAuthRedirect::class);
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
     * @test
     * that a guest order placed under the email Bolt verified for the shopper is linked to their account
     */
    #[Test]
    public function login_withReferenceOfGuestOrderUnderVerifiedEmail_linksOrder()
    {
        $quote = TestUtils::createQuote();
        $order = TestUtils::createDumpyOrder(['quote_id' => $quote->getId(), 'customer_email' => 'T@t.com']);

        $customerId = $this->loginWithReference($quote->getId());

        $savedOrder = TestUtils::getOrderById($order->getId());
        static::assertEquals($customerId, $savedOrder->getCustomerId());
        static::assertEquals(0, $savedOrder->getCustomerIsGuest());
        TestUtils::cleanupSharedFixtures([$order]);
    }

    /**
     * @test
     * that the guest order and cart of the browser session making the request are linked, whatever their email
     */
    #[Test]
    public function login_withReferenceOfSessionCart_linksOrderAndCart()
    {
        $quote = TestUtils::createQuote();
        $order = TestUtils::createDumpyOrder(['quote_id' => $quote->getId()]);

        $customerId = $this->loginWithReference($quote->getId(), $quote->getId());

        static::assertEquals($customerId, TestUtils::getOrderById($order->getId())->getCustomerId());
        static::assertEquals($customerId, TestUtils::getQuoteById($quote->getId())->getCustomerId());
        TestUtils::cleanupSharedFixtures([$order]);
    }
}
