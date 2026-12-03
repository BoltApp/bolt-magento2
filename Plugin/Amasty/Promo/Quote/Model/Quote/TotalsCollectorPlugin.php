<?php
/**
 * @author Amasty Team
 * @copyright Copyright (c) 2024 Amasty (https://www.amasty.com)
 * @package Amasty_Promo
 */

namespace Bolt\Boltpay\Plugin\Amasty\Promo\Quote\Model\Quote;

use Bolt\Boltpay\Helper\Hook;
use Amasty\Promo\Plugin\Quote\Model\Quote\TotalsCollectorPlugin as AmastyTotalsCollectorPlugin;
use Magento\Framework\App\State;
use Magento\Framework\App\Area;

class TotalsCollectorPlugin
{
    /**
     * @var State
     */
    private $state;

    /**
     * @var bool|null
     */
    private $canWriteAmastyProceedFlag;

    /**
     * @param State $state
     */
    public function __construct(State $state)
    {
        $this->state = $state;
    }

    /**
     * @param AmastyTotalsCollectorPlugin $subject
     * @param \Magento\Quote\Model\Quote\TotalsCollector $nextSubject
     * @param callable $nextProceed
     * @param \Magento\Quote\Model\Quote $quote
     * @param \Magento\Quote\Model\Quote\Address $address
     */
    public function beforeAroundCollectAddressTotals(
        AmastyTotalsCollectorPlugin $subject,
        \Magento\Quote\Model\Quote\TotalsCollector $nextSubject,
        callable $nextProceed,
        \Magento\Quote\Model\Quote $quote,
        \Magento\Quote\Model\Quote\Address $address
    )
    {
        // during add/remove bolt addon items (route etc.) we need to skip amasty promo items processing
        // because during web-api rest calls from bolt amasty doesn't have access to the current session promo items state data: "ampromo_items"
        // which could lead to the restoring already removed items
        if (Hook::$fromBolt && $this->state->getAreaCode() === Area::AREA_WEBAPI_REST) {
            $address->setData('amastyFreeGiftProcessed', true);
        }

        // $subject is Magento's generated Interceptor, a subclass of Amasty's plugin, so the closure below runs in
        // the Interceptor's scope. Only write proceedFlag when Amasty declares it non-private and non-static, i.e.
        // when the write really reaches Amasty's property. Where it is private or undeclared, the write only
        // created a dynamic property on the Interceptor: a no-op before PHP 8.2, and on PHP 8.2+ an E_DEPRECATED
        // that Magento turns into an exception, failing every coupon removal from Bolt with HTTP 500.
        if (Hook::$is_from_remove_discount_hook && $this->canWriteAmastyProceedFlag()) {
            $proceedFlag = function () use ($subject) {
                $subject->proceedFlag = false;
            };
            $proceedFlag->call($subject);
        }
    }

    /**
     * @return bool
     */
    private function canWriteAmastyProceedFlag()
    {
        if ($this->canWriteAmastyProceedFlag === null) {
            $this->canWriteAmastyProceedFlag = $this->isWritableFromSubclass(
                AmastyTotalsCollectorPlugin::class,
                'proceedFlag'
            );
        }
        return $this->canWriteAmastyProceedFlag;
    }

    /**
     * Whether a subclass of $className can write $propertyName as an instance property without creating a
     * dynamic property: it must be declared (on the class or inherited by it), non-static and non-private.
     *
     * @param string $className
     * @param string $propertyName
     * @return bool
     */
    private function isWritableFromSubclass($className, $propertyName)
    {
        if (!property_exists($className, $propertyName)) {
            return false;
        }
        $property = new \ReflectionProperty($className, $propertyName);
        return !$property->isPrivate() && !$property->isStatic();
    }
}
