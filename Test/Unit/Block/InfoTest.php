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
 * @copyright  Copyright (c) 2024 Bolt Financial, Inc (https://www.boltapp.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Test\Unit\Block;

use Bolt\Boltpay\Block\Info;
use Bolt\Boltpay\Test\Unit\TestHelper;
use Bolt\Boltpay\Model\Payment as BoltPayment;
use Magento\Sales\Model\Order;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Class InfoTest
 *
 * @coversDefaultClass \Bolt\Boltpay\Block\Info
 */
class InfoTest extends BoltTestCase
{
    /**
     * @var Info|MockObject
     */
    protected $mock;

    protected function setUpInternal()
    {
        $this->mock = $this->createPartialMockWithMethods(
            Info::class,
            [
                'getArea',
                'getInfo',
                'getMethod',
                'getCcType',
                'getCcLast4',
                'getAdditionalInformation',
                'getOrder',
                'getAdditionalData',
                'setTemplate',
                'toHtml',
            ]
        );
    }

    /**
     * @test
     */
    #[Test]
    public function prepareSpecificInformationCreditCard()
    {
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getArea')->willReturn('frontend');
        $this->mock->expects(self::once())->method('getCcType')->willReturn('visa');
        $this->mock->expects(self::once())->method('getCcLast4')->willReturn('1111');
        $data = TestHelper::invokeMethod($this->mock, '_prepareSpecificInformation', [null]);
        $this->assertEquals(
            [
                'Credit Card Type' => 'VISA',
                'Credit Card Number' => 'xxxx-1111'
            ],
            $data->getData()
        );
    }

    /**
     * @test
     */
    #[Test]
    public function prepareSpecificInformationPaypal()
    {
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getArea')->willReturn('frontend');
        $this->mock->expects(self::once())->method('getCcType')->willReturn('');
        $this->mock->expects(self::once())->method('getCcLast4')->willReturn('');
        $data = TestHelper::invokeMethod($this->mock, '_prepareSpecificInformation', [null]);
        $this->assertEquals(
            [],
            $data->getData()
        );
    }

    /**
     * @test
     * that a card order processed by Bolt Payments shows the title set in the store
     *
     * @dataProvider boltPaymentsProcessorProvider
     *
     * @param string|null $processor
     */
    #[Test]
    #[DataProvider('boltPaymentsProcessorProvider')]
    public function displayPaymentMethodTitleCreditCard($processor)
    {
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getAdditionalInformation')->willReturn($processor);
        $this->expectStoreTitle('Bolt Pay');
        $this->assertEquals('Bolt Pay', $this->mock->displayPaymentMethodTitle());
    }

    /**
     * Data provider for {@see displayPaymentMethodTitleCreditCard}
     *
     * @return array
     */
    public static function boltPaymentsProcessorProvider()
    {
        return [
            'no processor'      => [null],
            'vantiv'            => ['vantiv'],
            'jupico_payfac'     => ['jupico_payfac'],
            'rainforest_payfac' => ['rainforest_payfac'],
        ];
    }

    /**
     * @test
     * that a processor outside Bolt Payments is still named, even without a display name of its own
     */
    #[Test]
    public function displayPaymentMethodTitleOutsideProcessor()
    {
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getAdditionalInformation')->willReturn('stripe');
        $this->assertEquals('Bolt-Stripe', $this->mock->displayPaymentMethodTitle());
    }

    /**
     * @test
     * that an order created through the API shows the title Bolt sent
     */
    #[Test]
    public function displayPaymentMethodTitleApiFlow()
    {
        $this->mock->setData('cc_trans_id', 'TEST-BOLT-TRNX');
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getAdditionalData')->willReturn('Bolt-PayPal');
        $this->assertEquals('Bolt-PayPal', $this->mock->displayPaymentMethodTitle());
    }

    /**
     * @test
     * that an order created through the API without a title from Bolt shows the title set in the store
     */
    #[Test]
    public function displayPaymentMethodTitleApiFlowWithoutTitle()
    {
        $this->mock->setData('cc_trans_id', 'TEST-BOLT-TRNX');
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getAdditionalData')->willReturn(null);
        $this->expectStoreTitle('Bolt Pay');
        $this->assertEquals('Bolt Pay', $this->mock->displayPaymentMethodTitle());
    }

    /**
     * Expects the title to be read once from the store configuration
     *
     * @param string $title
     */
    private function expectStoreTitle($title)
    {
        $paymentMock = $this->createPartialMockWithMethods(BoltPayment::class, ['getConfigData']);
        $orderMock = $this->createPartialMockWithMethods(Order::class, ['getStoreId']);
        $orderMock->expects(self::once())->method('getStoreId')->willReturn(1);
        $paymentMock->expects(self::once())->method('getConfigData')->with('title', 1)->willReturn($title);
        $this->mock->expects(self::once())->method('getMethod')->willReturn($paymentMock);
        $this->mock->expects(self::once())->method('getOrder')->willReturn($orderMock);
    }

    /**
     * @test
     */
    #[Test]
    public function displayPaymentMethodTitlePayPal()
    {
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getAdditionalInformation')->willReturn('paypal');
        $data = TestHelper::invokeMethod($this->mock, 'displayPaymentMethodTitle', [null]);
        $this->assertEquals(
            'Bolt-PayPal',
            $data
        );
    }

    /**
     * @test
     */
    #[Test]
    public function displayPaymentMethodTitleApplePay()
    {
        $this->mock->expects(self::once())->method('getInfo')->willReturnSelf();
        $this->mock->expects(self::once())->method('getAdditionalData')->willReturn('applepay');
        $data = TestHelper::invokeMethod($this->mock, 'displayPaymentMethodTitle', [null]);
        $this->assertEquals(
            'Bolt-Applepay',
            $data
        );
    }

    /**
     * @test
     * that toPdf will set custom template and call toHtml
     *
     * @covers ::toPdf
     */
    #[Test]
    public function toPdf_always_setsTemplateAndRendersHTML()
    {
        $testHTML = <<<'HTML'
Bolt-Braintree{{pdf_row_separator}}

            Credit Card Type:
        VISA        {{pdf_row_separator}}
            Credit Card Number:
        xxxx-1111        {{pdf_row_separator}}
HTML;
        $this->mock->expects(static::once())->method('setTemplate')->with('Bolt_Boltpay::info/pdf/default.phtml');
        $this->mock->expects(static::once())->method('toHtml')->willReturn($testHTML);
        static::assertEquals($testHTML, $this->mock->toPdf());
    }
}
