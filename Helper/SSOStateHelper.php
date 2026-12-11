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

namespace Bolt\Boltpay\Helper;

use Magento\Customer\Model\Session as CustomerSession;

/**
 * Issues and checks the OAuth state of a Bolt SSO login.
 *
 * The state is kept in the shopper's session, so a login link built in another browser
 * carries a state this session never issued.
 */
class SSOStateHelper
{
    public const SESSION_KEY = 'bolt_sso_states';

    public const STATE_BYTES = 16;

    public const LIFETIME_SECONDS = 900;

    /** A shopper may start a login in several tabs; older states are dropped beyond this. */
    public const MAX_OUTSTANDING = 5;

    public const RESULT_MATCH = 'match';

    public const RESULT_MISMATCH = 'mismatch';

    /** The session holds no state: Bolt never asked this page for one. */
    public const RESULT_NONE_ISSUED = 'none_issued';

    /** Every state the session issued has passed its lifetime. */
    public const RESULT_EXPIRED = 'expired';

    /**
     * @var CustomerSession
     */
    private $customerSession;

    /**
     * @param CustomerSession $customerSession
     */
    public function __construct(CustomerSession $customerSession)
    {
        $this->customerSession = $customerSession;
    }

    /**
     * Create a state, remember it in the session and return it
     *
     * @return string
     *
     * @throws \Exception if the system has no source of secure random bytes
     */
    public function issue()
    {
        $state = bin2hex(random_bytes(self::STATE_BYTES));

        $states = $this->getOutstanding();
        $states[$state] = time() + self::LIFETIME_SECONDS;
        if (count($states) > self::MAX_OUTSTANDING) {
            $states = array_slice($states, -self::MAX_OUTSTANDING, null, true);
        }
        $this->customerSession->setData(self::SESSION_KEY, $states);

        return $state;
    }

    /**
     * Check a state received on the OAuth redirect. A state that matches is removed, so it works once.
     *
     * @param string $state
     *
     * @return string one of the RESULT_ constants
     */
    public function consume($state)
    {
        $states = $this->getOutstanding();
        if (!$states) {
            $hadStates = !empty($this->customerSession->getData(self::SESSION_KEY));
            $this->customerSession->unsetData(self::SESSION_KEY);
            return $hadStates ? self::RESULT_EXPIRED : self::RESULT_NONE_ISSUED;
        }

        $matched = null;
        if (is_string($state) && $state !== '') {
            foreach (array_keys($states) as $issued) {
                // array keys that look like integers come back as int
                if (hash_equals((string)$issued, $state)) {
                    $matched = $issued;
                }
            }
        }

        if ($matched === null) {
            $this->customerSession->setData(self::SESSION_KEY, $states);
            return self::RESULT_MISMATCH;
        }

        unset($states[$matched]);
        $this->customerSession->setData(self::SESSION_KEY, $states);
        return self::RESULT_MATCH;
    }

    /**
     * States in the session that have not expired, oldest first
     *
     * @return array state => expiry timestamp
     */
    private function getOutstanding()
    {
        $states = $this->customerSession->getData(self::SESSION_KEY);
        if (!is_array($states)) {
            return [];
        }
        $now = time();
        return array_filter($states, function ($expiresAt) use ($now) {
            return is_int($expiresAt) && $expiresAt > $now;
        });
    }
}
