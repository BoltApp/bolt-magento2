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

namespace Bolt\Boltpay\Test\Unit\Model\Api;

use Bolt\Boltpay\Test\Unit\BoltTestCase;
use PHPUnit\Framework\Attributes\Test;

class AnonymousRoutesTest extends BoltTestCase
{
    /**
     * Routes that take no Magento token: each one checks the Bolt request signature
     * (or, for oauth_redirect, the Bolt OAuth code) itself.
     */
    const ANONYMOUS_ROUTES = [
        '/V1/bolt/boltpay/cart/update',
        '/V1/bolt/boltpay/debug',
        '/V1/bolt/boltpay/discount/validate',
        '/V1/bolt/boltpay/featureswitches/changed',
        '/V1/bolt/boltpay/getaccount',
        '/V1/bolt/boltpay/oauth_redirect',
        '/V1/bolt/boltpay/order/create',
        '/V1/bolt/boltpay/order/manage',
        '/V1/bolt/boltpay/product',
        '/V1/bolt/boltpay/shipping/methods',
        '/V1/bolt/boltpay/shippingoptions',
        '/V1/bolt/boltpay/tax',
        '/V2/bolt/boltpay/api',
        '/V2/bolt/boltpay/webhook',
    ];

    /**
     * @test
     * that a route is open without a Magento token only when it is on the list above,
     * so a new route has to be added here on purpose
     */
    #[Test]
    public function webapi_anonymousRoutes_areOnlyTheListedOnes()
    {
        $anonymous = [];
        foreach (simplexml_load_file(dirname(__DIR__, 4) . '/etc/webapi.xml')->route as $route) {
            foreach ($route->resources->resource as $resource) {
                if ((string)$resource['ref'] === 'anonymous') {
                    $anonymous[] = (string)$route['url'];
                }
            }
        }
        sort($anonymous);
        static::assertSame(self::ANONYMOUS_ROUTES, $anonymous);
    }
}
