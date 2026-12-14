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
     * @inheritdoc
     */
    public function tearDownInternal()
    {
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
    public function login_goesOn_whenStateDoesNotMatchButIsNotEnforced()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        TestUtils::saveFeatureSwitch(Definitions::M2_ENFORCE_SSO_STATE, false);
        $this->mockSuccessfulTokenExchange();
        $this->objectManager->get(SSOStateHelper::class)->issue();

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
