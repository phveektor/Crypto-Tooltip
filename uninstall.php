<?php
/**
 * Uninstall Crypto Tooltip Plugin
 *
 * Removes all plugin data when uninstalled without flushing unrelated site object cache.
 *
 * @package Crypto_Tooltip
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('crypto_tooltip_settings');

foreach ([
    'crypto_api_data',
    'crypto_api_data_stale',
    'crypto_api_error_backoff',
    'crypto_api_fetching',
    'crypto_selected_coins',
] as $transient_key) {
    delete_transient($transient_key);
}
