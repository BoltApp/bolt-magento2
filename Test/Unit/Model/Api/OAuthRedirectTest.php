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
use PHPUnit\Framework\Attributes\DataProvider;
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
        // By default the redirect comes from the store's own page, as a real login does
        $request = $this->createMock(\Magento\Framework\Webapi\Rest\Request::class);
        $request->method('getHeader')->willReturnCallback(function ($name) {
            return $name === 'Sec-Fetch-Site' ? 'same-origin' : false;
        });
        TestHelper::setProperty($this->oAuthRedirect, 'request', $request);
    }

    /**
     * Makes the request carry the given headers and expects the login to get as far as the code exchange or not
     *
     * @param array $headers
     * @param bool  $reachesCodeExchange
     */
    private function loginWithRequestHeaders($headers, $reachesCodeExchange)
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_ENABLE_BOLT_SSO, true);
        $request = $this->createMock(\Magento\Framework\Webapi\Rest\Request::class);
        $request->method('getHeader')->willReturnCallback(function ($name) use ($headers) {
            return $headers[$name] ?? false;
        });
        $request->method('getHttpHost')->willReturn('store.example.com');
        $config = $this->createMock(\Bolt\Boltpay\Helper\Config::class);
        $config->method('getCdnUrl')->willReturn('https://connect.boltapp.com');
        $config->method('getAccountUrl')->willReturn('https://account.boltapp.com');
        $config->method('getApiUrl')->willReturn('https://api.boltapp.com/');
        TestHelper::setProperty($this->oAuthRedirect, 'config', $config);
        TestHelper::setProperty($this->oAuthRedirect, 'request', $request);

        $ssoHelper = $this->createMock(SSOHelper::class);
        $ssoHelper->method('getOAuthConfiguration')->willReturn(['clientid', 'clientsecret', 'boltpublickey']);
        $ssoHelper->expects($reachesCodeExchange ? static::once() : static::never())->method('exchangeToken')
            ->willReturn('stop here');
        TestHelper::setProperty($this->oAuthRedirect, 'ssoHelper', $ssoHelper);

        $this->expectException(WebapiException::class);
        $this->expectExceptionMessage($reachesCodeExchange ? 'Internal Server Error' : 'Bad Request');
        $this->oAuthRedirect->login('code', 'scope', 'state', '');
    }

    /**
     * @test
     * that a redirect the browser reports as started somewhere other than this store or Bolt is refused
     *
     * @dataProvider requestsStartedElsewhere
     */
    #[Test]
    #[DataProvider('requestsStartedElsewhere')]
    public function login_startedElsewhere_isRefusedBeforeTheCodeIsUsed($headers)
    {
        $this->loginWithRequestHeaders($headers, false);
    }

    public static function requestsStartedElsewhere()
    {
        return [
            'link on another site' => [['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://example.org/page']],
            'another site, referer hidden' => [['Sec-Fetch-Site' => 'cross-site']],
            'look-alike of a Bolt host' => [
                ['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://boltapp.com.example.org/']
            ],
            'opened from a mail or chat app' => [['Sec-Fetch-Site' => 'none']],
            'look-alike ending in bolt.com' => [['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://evilbolt.com/']],
            'look-alike starting with bolt.com' => [
                ['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://connect.bolt.com.evil.net/']
            ],
            'other bolt.com subdomain' => [['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://help.bolt.com/']],
            'bare bolt.com' => [['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://bolt.com/']],
            'Bolt host over plain HTTP' => [['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'http://connect.bolt.com/']],
            'no Sec-Fetch-Site, link on another site' => [['Referer' => 'https://example.org/page']],
            'no Sec-Fetch-Site, referer hidden' => [[]],
            'no Sec-Fetch-Site, look-alike of the store' => [['Referer' => 'https://store.example.com.example.org/']],
        ];
    }

    /**
     * @test
     * that the ways Bolt really starts the redirect, and browsers that report nothing, still get through
     *
     * @dataProvider requestsStartedByStoreOrBolt
     */
    #[Test]
    #[DataProvider('requestsStartedByStoreOrBolt')]
    public function login_startedByStoreOrBolt_reachesTheCodeExchange($headers)
    {
        $this->loginWithRequestHeaders($headers, true);
    }

    public static function requestsStartedByStoreOrBolt()
    {
        return [
            'request made by the store page (Bolt modal)' => [['Sec-Fetch-Site' => 'same-origin']],
            'store page on a sibling subdomain' => [['Sec-Fetch-Site' => 'same-site']],
            'redirect from a Bolt page (social login)' => [
                ['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://account.boltapp.com/']
            ],
            'redirect from a bolt.com page (social login)' => [
                ['Sec-Fetch-Site' => 'cross-site', 'Referer' => 'https://connect.bolt.com/account/signin']
            ],
            'no Sec-Fetch-Site, request made by the store page' => [
                ['Referer' => 'http://store.example.com/customer/account/login/']
            ],
            'no Sec-Fetch-Site, redirect from a Bolt page' => [['Referer' => 'https://account.boltapp.com/']],
        ];
    }

    /**
     * @test
     * that the off switch lets a redirect started elsewhere through
     */
    #[Test]
    public function login_startedElsewhereWithCheckSwitchedOff_reachesTheCodeExchange()
    {
        TestUtils::saveFeatureSwitch(Definitions::M2_SKIP_SSO_REDIRECT_ORIGIN_CHECK, true);
        try {
            $this->loginWithRequestHeaders(['Sec-Fetch-Site' => 'none'], true);
        } finally {
            TestUtils::saveFeatureSwitch(Definitions::M2_SKIP_SSO_REDIRECT_ORIGIN_CHECK, false);
        }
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
}
