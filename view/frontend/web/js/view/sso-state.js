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
define([], function () {
    'use strict';

    return function (config) {
        var stateUrl = config.stateUrl;

        function getFormKey() {
            var match = document.cookie.match(/(?:^|;\s*)form_key=([^;]*)/);
            return match ? decodeURIComponent(match[1]) : '';
        }

        /**
         * Bolt's scripts call this when a shopper logs in with Bolt SSO. It asks the store for an
         * OAuth state tied to the shopper's session. It resolves with an empty string when the
         * store cannot give one, and Bolt then uses a state of its own.
         *
         * @returns {Promise<string>}
         */
        window.getBoltOAuthState = function () {
            var formKey = getFormKey();
            if (!formKey || typeof window.fetch !== 'function') {
                return Promise.resolve('');
            }
            return window.fetch(stateUrl, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'form_key=' + encodeURIComponent(formKey)
            }).then(function (response) {
                return response.ok ? response.json() : {};
            }).then(function (data) {
                return data && typeof data.state === 'string' ? data.state : '';
            }).catch(function () {
                return '';
            });
        };
    };
});
