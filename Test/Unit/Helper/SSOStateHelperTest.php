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

namespace Bolt\Boltpay\Test\Unit\Helper;

use Bolt\Boltpay\Helper\SSOStateHelper;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use Magento\Customer\Model\Session as CustomerSession;
use PHPUnit\Framework\Attributes\Test;

/**
 * @coversDefaultClass \Bolt\Boltpay\Helper\SSOStateHelper
 */
class SSOStateHelperTest extends BoltTestCase
{
    /**
     * @var array
     */
    private $sessionData = [];

    /**
     * @var SSOStateHelper
     */
    private $ssoStateHelper;

    public function setUpInternal()
    {
        $this->sessionData = [];
        // setData and unsetData reach the session storage through __call
        $customerSession = $this->createPartialMockWithMethods(
            CustomerSession::class,
            ['getData', 'setData', 'unsetData']
        );
        $customerSession->method('setData')->willReturnCallback(function ($key, $value) use ($customerSession) {
            $this->sessionData[$key] = $value;
            return $customerSession;
        });
        $customerSession->method('getData')->willReturnCallback(function ($key) {
            return $this->sessionData[$key] ?? null;
        });
        $customerSession->method('unsetData')->willReturnCallback(function ($key) use ($customerSession) {
            unset($this->sessionData[$key]);
            return $customerSession;
        });
        $this->ssoStateHelper = new SSOStateHelper($customerSession);
    }

    /**
     * @test
     */
    #[Test]
    public function issue_returnsRandomHexStateAndStoresIt()
    {
        $first = $this->ssoStateHelper->issue();
        $second = $this->ssoStateHelper->issue();

        static::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first);
        static::assertNotSame($first, $second);
        static::assertSame([$first, $second], array_keys($this->sessionData[SSOStateHelper::SESSION_KEY]));
    }

    /**
     * @test
     */
    #[Test]
    public function consume_returnsNoneIssued_whenSessionHoldsNoState()
    {
        static::assertSame(SSOStateHelper::RESULT_NONE_ISSUED, $this->ssoStateHelper->consume('anything'));
    }

    /**
     * @test
     */
    #[Test]
    public function consume_acceptsAnIssuedStateOnlyOnce()
    {
        $state = $this->ssoStateHelper->issue();
        $other = $this->ssoStateHelper->issue();

        static::assertSame(SSOStateHelper::RESULT_MATCH, $this->ssoStateHelper->consume($state));
        static::assertSame(SSOStateHelper::RESULT_MISMATCH, $this->ssoStateHelper->consume($state));
        static::assertSame(SSOStateHelper::RESULT_MATCH, $this->ssoStateHelper->consume($other));
    }

    /**
     * @test
     */
    #[Test]
    public function consume_returnsMismatch_forAStateTheSessionDidNotIssue()
    {
        $this->ssoStateHelper->issue();

        static::assertSame(SSOStateHelper::RESULT_MISMATCH, $this->ssoStateHelper->consume('attackerstate'));
        static::assertSame(SSOStateHelper::RESULT_MISMATCH, $this->ssoStateHelper->consume(''));
    }

    /**
     * @test
     */
    #[Test]
    public function consume_reportsExpired_whenEveryIssuedStateHasExpired()
    {
        $this->sessionData[SSOStateHelper::SESSION_KEY] = ['expiredstate' => time() - 1];

        static::assertSame(SSOStateHelper::RESULT_EXPIRED, $this->ssoStateHelper->consume('expiredstate'));
        static::assertArrayNotHasKey(SSOStateHelper::SESSION_KEY, $this->sessionData);
        static::assertSame(SSOStateHelper::RESULT_NONE_ISSUED, $this->ssoStateHelper->consume('expiredstate'));
    }

    /**
     * @test
     */
    #[Test]
    public function issue_keepsOnlyTheNewestStates()
    {
        $states = [];
        for ($i = 0; $i < SSOStateHelper::MAX_OUTSTANDING + 1; $i++) {
            $states[] = $this->ssoStateHelper->issue();
        }

        static::assertCount(SSOStateHelper::MAX_OUTSTANDING, $this->sessionData[SSOStateHelper::SESSION_KEY]);
        static::assertSame(SSOStateHelper::RESULT_MISMATCH, $this->ssoStateHelper->consume($states[0]));
        static::assertSame(SSOStateHelper::RESULT_MATCH, $this->ssoStateHelper->consume(end($states)));
    }
}
