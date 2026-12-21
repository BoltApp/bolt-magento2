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

namespace Bolt\Boltpay\Test\Unit\Controller\Sso;

use Bolt\Boltpay\Controller\Sso\State;
use Bolt\Boltpay\Helper\Bugsnag;
use Bolt\Boltpay\Helper\Config as ConfigHelper;
use Bolt\Boltpay\Helper\FeatureSwitch\Decider;
use Bolt\Boltpay\Helper\SSOStateHelper;
use Bolt\Boltpay\Test\Unit\BoltTestCase;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * @coversDefaultClass \Bolt\Boltpay\Controller\Sso\State
 */
class StateTest extends BoltTestCase
{
    /** @var \PHPUnit\Framework\MockObject\MockObject|HttpRequest */
    private $request;

    /** @var \PHPUnit\Framework\MockObject\MockObject|Json */
    private $resultJson;

    /** @var \PHPUnit\Framework\MockObject\MockObject|FormKeyValidator */
    private $formKeyValidator;

    /** @var \PHPUnit\Framework\MockObject\MockObject|SSOStateHelper */
    private $ssoStateHelper;

    /** @var \PHPUnit\Framework\MockObject\MockObject|ConfigHelper */
    private $configHelper;

    /** @var \PHPUnit\Framework\MockObject\MockObject|Decider */
    private $decider;

    /** @var State */
    private $controller;

    public function setUpInternal()
    {
        $this->request = $this->createMock(HttpRequest::class);
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);

        $this->resultJson = $this->createMock(Json::class);
        $this->resultJson->method('setHeader')->willReturnSelf();
        $this->resultJson->method('setHttpResponseCode')->willReturnSelf();
        $this->resultJson->method('setData')->willReturnSelf();
        $resultJsonFactory = $this->createMock(JsonFactory::class);
        $resultJsonFactory->method('create')->willReturn($this->resultJson);

        $this->formKeyValidator = $this->createMock(FormKeyValidator::class);
        $this->ssoStateHelper = $this->createMock(SSOStateHelper::class);
        $this->configHelper = $this->createMock(ConfigHelper::class);
        $this->decider = $this->createMock(Decider::class);

        $this->controller = new State(
            $context,
            $resultJsonFactory,
            $this->formKeyValidator,
            $this->ssoStateHelper,
            $this->configHelper,
            $this->decider,
            $this->createMock(Bugsnag::class)
        );
    }

    private function enableSso()
    {
        $this->configHelper->method('isBoltSSOEnabled')->willReturn(true);
        $this->decider->method('isBoltSSOEnabled')->willReturn(true);
    }

    /**
     * @test
     */
    #[Test]
    public function execute_returnsAFreshState_forAPostWithAValidFormKey()
    {
        $this->enableSso();
        $this->request->method('isPost')->willReturn(true);
        $this->formKeyValidator->method('validate')->with($this->request)->willReturn(true);
        $this->ssoStateHelper->expects(static::once())->method('issue')->willReturn('issuedstate');
        $this->resultJson->expects(static::once())->method('setData')
            ->with(['status' => 'success', 'state' => 'issuedstate']);
        $this->resultJson->expects(static::never())->method('setHttpResponseCode');

        $this->controller->execute();
    }

    /**
     * @test
     */
    #[Test]
    public function execute_isForbidden_withoutAValidFormKey()
    {
        $this->enableSso();
        $this->request->method('isPost')->willReturn(true);
        $this->formKeyValidator->method('validate')->willReturn(false);
        $this->ssoStateHelper->expects(static::never())->method('issue');
        $this->resultJson->expects(static::once())->method('setHttpResponseCode')->with(403);

        $this->controller->execute();
    }

    /**
     * @test
     */
    #[Test]
    public function execute_isForbidden_forAGetRequest()
    {
        $this->enableSso();
        $this->request->method('isPost')->willReturn(false);
        $this->formKeyValidator->method('validate')->willReturn(true);
        $this->ssoStateHelper->expects(static::never())->method('issue');
        $this->resultJson->expects(static::once())->method('setHttpResponseCode')->with(403);

        $this->controller->execute();
    }

    /**
     * @test
     * @dataProvider ssoDisabledProvider
     */
    #[Test]
    #[DataProvider('ssoDisabledProvider')]
    public function execute_isNotFound_whenSsoIsDisabled($configEnabled, $switchEnabled)
    {
        $this->configHelper->method('isBoltSSOEnabled')->willReturn($configEnabled);
        $this->decider->method('isBoltSSOEnabled')->willReturn($switchEnabled);
        $this->ssoStateHelper->expects(static::never())->method('issue');
        $this->resultJson->expects(static::once())->method('setHttpResponseCode')->with(404);

        $this->controller->execute();
    }

    public static function ssoDisabledProvider()
    {
        return [
            'feature switch off' => [true, false],
            'config setting off' => [false, true],
        ];
    }

    /**
     * @test
     */
    #[Test]
    public function execute_tellsCachesNotToStoreTheResponse()
    {
        $this->enableSso();
        $this->request->method('isPost')->willReturn(true);
        $this->formKeyValidator->method('validate')->willReturn(true);
        $this->ssoStateHelper->method('issue')->willReturn('issuedstate');
        $headers = [];
        $this->resultJson->method('setHeader')->willReturnCallback(function ($name, $value) use (&$headers) {
            $headers[$name] = $value;
            return $this->resultJson;
        });

        $this->controller->execute();

        static::assertStringContainsString('no-store', $headers['Cache-Control']);
    }
}
