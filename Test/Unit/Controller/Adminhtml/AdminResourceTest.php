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
 * @copyright  Copyright (c) 2017-2026 Bolt Financial, Inc (https://www.boltapp.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Test\Unit\Controller\Adminhtml;

use Bolt\Boltpay\Test\Unit\BoltTestCase;
use Magento\Backend\App\AbstractAction;
use PHPUnit\Framework\Attributes\Test;

class AdminResourceTest extends BoltTestCase
{
    /**
     * @test
     * that every admin controller names the permission it needs, so a new one cannot ship on the
     * backend default that every admin role holds
     */
    #[Test]
    public function everyAdminController_declaresItsOwnResource()
    {
        $root = dirname(__DIR__, 4) . '/Controller/Adminhtml';
        $files = new \RegexIterator(
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)),
            '/\.php$/'
        );
        $checked = 0;
        foreach ($files as $file) {
            $class = 'Bolt\Boltpay\Controller\Adminhtml'
                . str_replace('/', '\\', substr($file->getPathname(), strlen($root), -4));
            static::assertTrue(is_subclass_of($class, AbstractAction::class), $class);
            // core parents such as Sales\Order\Create pick the resource per action in _isAllowed instead
            $ownCheck = (new \ReflectionMethod($class, '_isAllowed'))->getDeclaringClass()->getName();
            static::assertTrue(
                $class::ADMIN_RESOURCE !== AbstractAction::ADMIN_RESOURCE || $ownCheck !== AbstractAction::class,
                $class
            );
            $checked++;
        }
        static::assertGreaterThan(0, $checked);
    }
}
