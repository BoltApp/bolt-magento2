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
 * @copyright  Copyright (c) 2017-2026 Bolt Financial, Inc (https://www.boltapp.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Controller\Sso;

use Bolt\Boltpay\Helper\Bugsnag;
use Bolt\Boltpay\Helper\Config as ConfigHelper;
use Bolt\Boltpay\Helper\FeatureSwitch\Decider;
use Bolt\Boltpay\Helper\SSOStateHelper;
use Exception;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;

/**
 * Hands the storefront a fresh OAuth state for a Bolt SSO login.
 *
 * The storefront asks for it when the shopper logs in, because pages can come from the
 * full page cache and cannot carry a value that belongs to one session.
 */
class State extends Action
{
    /**
     * @var JsonFactory
     */
    private $resultJsonFactory;

    /**
     * @var FormKeyValidator
     */
    private $formKeyValidator;

    /**
     * @var SSOStateHelper
     */
    private $ssoStateHelper;

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var Decider
     */
    private $decider;

    /**
     * @var Bugsnag
     */
    private $bugsnag;

    /**
     * @param Context          $context
     * @param JsonFactory      $resultJsonFactory
     * @param FormKeyValidator $formKeyValidator
     * @param SSOStateHelper   $ssoStateHelper
     * @param ConfigHelper     $configHelper
     * @param Decider          $decider
     * @param Bugsnag          $bugsnag
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        FormKeyValidator $formKeyValidator,
        SSOStateHelper $ssoStateHelper,
        ConfigHelper $configHelper,
        Decider $decider,
        Bugsnag $bugsnag
    ) {
        parent::__construct($context);
        $this->resultJsonFactory = $resultJsonFactory;
        $this->formKeyValidator = $formKeyValidator;
        $this->ssoStateHelper = $ssoStateHelper;
        $this->configHelper = $configHelper;
        $this->decider = $decider;
        $this->bugsnag = $bugsnag;
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true);
        $result->setHeader('Pragma', 'no-cache', true);

        if (!$this->configHelper->isBoltSSOEnabled() || !$this->decider->isBoltSSOEnabled()) {
            return $result->setHttpResponseCode(404)->setData(['status' => 'failure']);
        }

        // Magento skips its own form key check on requests marked as AJAX, so it is done here.
        if (!$this->getRequest()->isPost() || !$this->formKeyValidator->validate($this->getRequest())) {
            return $result->setHttpResponseCode(403)->setData(['status' => 'failure']);
        }

        try {
            return $result->setData(['status' => 'success', 'state' => $this->ssoStateHelper->issue()]);
        } catch (Exception $e) {
            $this->bugsnag->notifyException($e);
            return $result->setHttpResponseCode(500)->setData(['status' => 'failure']);
        }
    }
}
