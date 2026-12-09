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
 * @copyright  Copyright (c) 2017-2024 Bolt Financial, Inc (https://www.boltapp.com)
 * @license    http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 */

namespace Bolt\Boltpay\Helper;

use Bolt\Boltpay\Helper\Api as ApiHelper;
use Bolt\Boltpay\Helper\Config as ConfigHelper;
use Bolt\Boltpay\Helper\Log as LogHelper;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\DataObjectFactory;
use Magento\Framework\Webapi\Exception as WebapiException;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Framework\Webapi\Rest\Response;

/**
 * Boltpay web hook helper
 *
 * @SuppressWarnings(PHPMD.TooManyFields)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class Hook extends AbstractHelper
{
    public static $fromBolt = false;
    public static $is_from_remove_discount_hook = false;

    const HMAC_HEADER = 'X-Bolt-Hmac-Sha256';

    /**
     * Most fallback signature checks against the Bolt API per store per minute.
     * A request that fails local HMAC verification can be sent by anyone, so without a cap
     * every forged hit makes the store send an outbound request to Bolt.
     */
    const VERIFY_API_FALLBACK_LIMIT_PER_MINUTE = 30;

    const VERIFY_API_FALLBACK_CACHE_KEY_PREFIX = 'BOLT_HOOK_VERIFY_API_FALLBACK_';

    // hook types
    const HT_PENDING = 'pending';
    const HT_PAYMENT = 'payment';
    const HT_VOID = 'void';
    const HT_CREDIT = 'credit';
    const HT_CAPTURE = 'capture';
    const HT_AUTH = 'auth';
    const HT_REJECTED_REVERSIBLE = 'rejected_reversible';
    const HT_REJECTED_IRREVERSIBLE = 'rejected_irreversible';
    const HT_FAILED_PAYMENT = 'failed_payment';

    /**
     * @var ConfigHelper
     */
    private $configHelper;

    /**
     * @var LogHelper
     */
    private $logHelper;

    /**
     * @var ApiHelper
     */
    private $apiHelper;

    /**
     * @var Request
     */
    private $request;

    /**
     * @var DataObjectFactory
     */
    private $dataObjectFactory;

    /**
     * @var Bugsnag
     */
    private $bugsnag;

    /**
     * @var Response
     */
    private $response;

    /**
     * @var null|int
     */
    private $storeId = null;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @param Context           $context
     * @param Request           $request
     * @param Config            $configHelper
     * @param LogHelper         $logHelper
     * @param Api               $apiHelper
     * @param DataObjectFactory $dataObjectFactory
     * @param Bugsnag           $bugsnag
     * @param Response          $response
     * @param CacheInterface|null $cache
     */
    public function __construct(
        Context $context,
        Request $request,
        ConfigHelper $configHelper,
        LogHelper $logHelper,
        ApiHelper $apiHelper,
        DataObjectFactory $dataObjectFactory,
        Bugsnag $bugsnag,
        Response $response,
        ?CacheInterface $cache = null
    ) {
        parent::__construct($context);
        $this->request = $request;
        $this->configHelper = $configHelper;
        $this->logHelper = $logHelper;
        $this->apiHelper = $apiHelper;
        $this->dataObjectFactory = $dataObjectFactory;
        $this->bugsnag = $bugsnag;
        $this->response = $response;
        $this->cache = $cache ?: ObjectManager::getInstance()->get(CacheInterface::class);
    }

    /**
     * Verifying Hook Requests via API call.
     *
     * @param string $payload
     * @param string $hmac_header
     *
     * @return bool
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function verifyWebhookApi($payload, $hmac_header)
    {
        // An unsigned request can't be verified by Bolt either, so don't spend an outbound call on it.
        if (!is_string($hmac_header) || $hmac_header === '') {
            return false;
        }

        $storeId = $this->getStoreId();
        if (!$this->allowVerifyApiFallback($storeId)) {
            return false;
        }

        //Request Data
        $requestData = $this->dataObjectFactory->create();
        $requestData->setApiData(json_decode((string)$payload));
        $requestData->setDynamicApiUrl(ApiHelper::API_VERIFY_SIGNATURE);
        $requestData->setApiKey($this->configHelper->getApiKey($storeId));

        $headers = [
            self::HMAC_HEADER => $hmac_header
        ];

        $requestData->setHeaders($headers);

        $requestData->setStatusOnly(true);

        //Build Request
        $request = $this->apiHelper->buildRequest($requestData);
        try {
            $result = $this->apiHelper->sendRequest($request);
        } catch (\Exception $e) {
            return false;
        }

        if ($result == 200) {
            // The local signing secret didn't match but Bolt confirmed the signature,
            // so the secret configured for this store is most likely stale.
            $this->logHelper->addInfoLog(
                '[-= Webhook verified by the Bolt API fallback; check the signing secret for store '
                . $storeId . ' =-]'
            );
            return true;
        }

        return false;
    }

    /**
     * Count fallback verification calls per store and minute, and refuse them past the limit.
     *
     * @param null|int $storeId
     *
     * @return bool true when another fallback call is allowed
     */
    private function allowVerifyApiFallback($storeId)
    {
        $cacheKey = self::VERIFY_API_FALLBACK_CACHE_KEY_PREFIX
            . (int)$storeId . '_' . (int)floor(time() / 60);
        try {
            $count = (int)$this->cache->load($cacheKey);
            if ($count >= self::VERIFY_API_FALLBACK_LIMIT_PER_MINUTE) {
                if ($count === self::VERIFY_API_FALLBACK_LIMIT_PER_MINUTE) {
                    $this->logHelper->addErrorLog(
                        '[-= Webhook verification fallback limit reached for store ' . (int)$storeId . ' =-]'
                    );
                    $this->cache->save((string)($count + 1), $cacheKey, [], 120);
                }
                return false;
            }
            $this->cache->save((string)($count + 1), $cacheKey, [], 120);
        } catch (\Exception $e) {
            // If the cache is unavailable, keep the previous behaviour rather than rejecting genuine hooks.
            return true;
        }

        return true;
    }

    /**
     * Verifying Signature using pre-exchanged signing secret key.
     *
     * @param string $payload
     * @param string $hmac_header
     *
     * @return bool
     */
    public function verifySignature($payload, $hmac_header)
    {
        return $this->computeSignature($payload) == $hmac_header;
    }

    /**
     * Verify request body against X-Bolt-Hmac-Sha256 header
     *
     * @return bool
     */
    public function verifyRequest()
    {
        $payload = $this->request->getContent();
        $hmac_header = $this->request->getHeader(self::HMAC_HEADER);
        return $this->verifySignature($payload, $hmac_header);
    }

    /**
     * Compute signature using payment secret key
     *
     * @param $payload a string for which a signature is required
     *
     * @return string
     */
    public function computeSignature($payload)
    {
        $signing_secret = $this->configHelper->getSigningSecret($this->getStoreId());
        $computed_signature = base64_encode(hash_hmac('sha256', (string)$payload, $signing_secret, true));
        return $computed_signature;
    }

    /**
     * Verifying Hook Request. If signing secret is not defined or fails fallback to api call.
     *
     * @throws WebapiException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function verifyWebhook()
    {
        if ($this->request->getHttpMethod() == "GET") {
            $url = $this->request->getRequestUri();
            $payload = parse_url($url, PHP_URL_QUERY);
        } else {
            $payload = $this->request->getContent();
        }
        $hmac_header = $this->request->getHeader(self::HMAC_HEADER);

        if (!$this->verifySignature($payload, $hmac_header) && !$this->verifyWebhookApi($payload, $hmac_header)) {
            throw new WebapiException(__('Precondition Failed'), 6001, 412);
        }
    }

    /**
     * Set bugsnag metadata bolt_trace_id
     */
    public function setCommonMetaData()
    {
        if ($boltTraceId = $this->request->getHeader(ConfigHelper::BOLT_TRACE_ID_HEADER)) {
            $this->bugsnag->registerCallback(function ($report) use ($boltTraceId) {
                $report->setMetaData([
                    'META DATA' => [
                        'bolt_trace_id' => $boltTraceId,
                    ]
                ]);
            });
        }
    }

    /**
     * Set additional response headers
     */
    public function setHeaders()
    {
        $this->response->getHeaders()->addHeaders([
            'User-Agent'            => 'BoltPay/Magento-'.$this->configHelper->getStoreVersion() . '/' . $this->configHelper->getModuleVersion(),
            'X-Bolt-Plugin-Version' => $this->configHelper->getModuleVersion(),
        ]);
    }

    /**
     * @param null|int $storeId
     */
    public function setStoreId($storeId = null)
    {
        $this->storeId = $storeId;
    }

    /**
     * @return null|int
     */
    public function getStoreId()
    {
        return $this->storeId;
    }

    /**
     * @param null|int $storeId
     *
     * @throws WebapiException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function preProcessWebhook($storeId = null)
    {
        $this->setStoreId($storeId);

        $this->setCommonMetaData();
        $this->setHeaders();
        $this->verifyWebhook();
    }
}
