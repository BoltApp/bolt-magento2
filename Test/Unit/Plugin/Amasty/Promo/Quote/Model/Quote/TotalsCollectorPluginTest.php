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
 * @copyright  Copyright (c) 2026 Bolt Financial, Inc (https://www.bolt.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Test\Unit\Plugin\Amasty\Promo\Quote\Model\Quote;

use Amasty\Promo\Plugin\Quote\Model\Quote\TotalsCollectorPlugin as AmastyTotalsCollectorPlugin;
use Bolt\Boltpay\Helper\Hook;
use Bolt\Boltpay\Plugin\Amasty\Promo\Quote\Model\Quote\TotalsCollectorPlugin;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use Bolt\Boltpay\Test\Unit\TestHelper;
use Magento\Framework\App\State;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\TotalsCollector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * @coversDefaultClass \Bolt\Boltpay\Plugin\Amasty\Promo\Quote\Model\Quote\TotalsCollectorPlugin
 */
class TotalsCollectorPluginTest extends BoltTestCase
{
    /** @var TotalsCollectorPlugin */
    private $plugin;

    /** @var bool */
    private $fromBolt;

    /** @var bool */
    private $fromRemoveDiscountHook;

    protected function setUpInternal()
    {
        $this->fromBolt = Hook::$fromBolt;
        $this->fromRemoveDiscountHook = Hook::$is_from_remove_discount_hook;

        $state = $this->getMockBuilder(State::class)->disableOriginalConstructor()->getMock();
        $this->plugin = new TotalsCollectorPlugin($state);
    }

    protected function tearDownInternal()
    {
        Hook::$fromBolt = $this->fromBolt;
        Hook::$is_from_remove_discount_hook = $this->fromRemoveDiscountHook;
    }

    /**
     * Magento passes the generated Interceptor (a subclass of Amasty's plugin) as $subject.
     * Writing a property on it from the subclass scope creates a dynamic property, which is
     * deprecated on PHP 8.2+ and turned into a 500 by Magento's error handler.
     *
     * @test
     * @covers ::beforeAroundCollectAddressTotals
     */
    #[Test]
    public function beforeAroundCollectAddressTotals_fromRemoveDiscountHook_doesNotCreateDynamicPropertyOnSubject()
    {
        Hook::$fromBolt = false;
        Hook::$is_from_remove_discount_hook = true;

        // A mock is a generated subclass, just like Magento's Interceptor.
        $subject = $this->getMockBuilder(AmastyTotalsCollectorPlugin::class)
            ->disableOriginalConstructor()
            ->getMock();
        $nextSubject = $this->getMockBuilder(TotalsCollector::class)->disableOriginalConstructor()->getMock();
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()->getMock();
        $address = $this->getMockBuilder(Address::class)->disableOriginalConstructor()->getMock();

        $this->plugin->beforeAroundCollectAddressTotals($subject, $nextSubject, function () {
        }, $quote, $address);

        static::assertArrayNotHasKey('proceedFlag', get_object_vars($subject));
    }

    /**
     * @test
     * @dataProvider isWritableFromSubclassProvider
     * @covers ::isWritableFromSubclass
     *
     * @param string $className
     * @param string $propertyName
     * @param bool   $expected
     */
    #[Test]
    #[DataProvider('isWritableFromSubclassProvider')]
    public function isWritableFromSubclass_byDeclaration_onlyAllowsInheritableInstanceProperties(
        $className,
        $propertyName,
        $expected
    ) {
        static::assertSame(
            $expected,
            TestHelper::invokeMethod($this->plugin, 'isWritableFromSubclass', [$className, $propertyName])
        );
    }

    /**
     * Anonymous classes stand in for the ways an Amasty Promo version may declare proceedFlag.
     * \Exception supplies a real parent with a protected ($message) and a private ($trace) property.
     *
     * @return array
     */
    public static function isWritableFromSubclassProvider()
    {
        return [
            'protected'           => [get_class(new class { protected $proceedFlag = true; }), 'proceedFlag', true],
            'public'              => [get_class(new class { public $proceedFlag = true; }), 'proceedFlag', true],
            'private'             => [get_class(new class { private $proceedFlag = true; }), 'proceedFlag', false],
            'static'              => [get_class(new class { protected static $proceedFlag = true; }), 'proceedFlag', false],
            'undeclared'          => [get_class(new class { }), 'proceedFlag', false],
            'inherited protected' => [get_class(new class extends \Exception { }), 'message', true],
            'parent private'      => [get_class(new class extends \Exception { }), 'trace', false],
        ];
    }
}
