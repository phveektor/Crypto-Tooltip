<?php
/**
 * Crypto API Handler
 *
 * @package Crypto_Tooltip
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Crypto_API
 * Handles fetching, normalizing, and caching cryptocurrency data safely.
 */
class Crypto_API
{
    public const DEFAULT_API_URL     = 'https://api.alternative.me/v2/ticker/?convert=USD';
    private const CACHE_KEY          = 'crypto_api_data';
    private const STALE_CACHE_KEY    = 'crypto_api_data_stale';
    private const BACKOFF_KEY        = 'crypto_api_error_backoff';
    private const LOCK_KEY           = 'crypto_api_fetching';
    private const SELECTED_COINS_KEY = 'crypto_selected_coins';

    private string $api_url;
    private int $cache_ttl;

    public function __construct(string $api_url = '', int $cache_ttl = 3600)
    {
        $this->api_url   = self::validate_api_url($api_url);
        $this->cache_ttl = max(300, min(86400, $cache_ttl));
    }

    /**
     * Validate that custom API URLs use HTTPS and pass WordPress URL checks.
     */
    public static function validate_api_url(string $url): string
    {
        $trimmed = trim($url);
        if ('' === $trimmed) {
            return self::DEFAULT_API_URL;
        }

        $parsed = wp_parse_url($trimmed);
        if (
            !is_array($parsed)
            || empty($parsed['scheme'])
            || strtolower($parsed['scheme']) !== 'https'
            || !wp_http_validate_url($trimmed)
        ) {
            return self::DEFAULT_API_URL;
        }

        return $trimmed;
    }

    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register_rest_routes']);
    }

    public static function register_rest_routes(): void
    {
        register_rest_route('crypto-tooltip/v1', '/data', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [self::class, 'rest_callback'],
            'permission_callback' => '__return_true',
        ]);
    }

    public static function rest_callback(WP_REST_Request $request): WP_REST_Response
    {
        $options = get_option('crypto_tooltip_settings', []);

        if (empty($options['enabled'])) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Ticker is currently disabled.',
            ], 403);
        }

        $cache_duration = (int) ($options['cache_duration'] ?? 3600);
        $coins_desktop  = min(12, max(3, (int) ($options['coins_desktop'] ?? 6)));

        $api   = new self((string) ($options['api_url'] ?? ''), $cache_duration);
        $coins = $api->get_featured_and_random_coins($coins_desktop);

        if (empty($coins) || isset($coins[0]['error'])) {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Market data temporarily unavailable.',
            ], 503, [
                'Cache-Control' => 'no-cache, must-revalidate',
            ]);
        }

        $edge_ttl = max(60, min(300, $cache_duration));

        return new WP_REST_Response([
            'success' => true,
            'data'    => $coins,
        ], 200, [
            'Cache-Control' => 'public, max-age=' . $edge_ttl . ', s-maxage=' . $edge_ttl,
        ]);
    }

    /**
     * Clear all cached API and coin-selection transients without flushing unrelated object cache.
     */
    public static function clear_cache(): void
    {
        delete_transient(self::CACHE_KEY);
        delete_transient(self::STALE_CACHE_KEY);
        delete_transient(self::BACKOFF_KEY);
        delete_transient(self::LOCK_KEY);
        delete_transient(self::SELECTED_COINS_KEY);
    }

    /**
     * Get compact symbol-indexed coin data from transient cache or upstream API.
     *
     * @return array<string, array{symbol: string, name: string, price: float, percent_change_24h: float}>|array{error: string}
     */
    public function get_data(): array
    {
        $cached = get_transient(self::CACHE_KEY);
        if (is_array($cached) && !empty($cached) && !isset($cached['error'])) {
            return $this->ensure_compact_map($cached);
        }

        // Prevent stampeding upstream when in error backoff or when another PHP worker is fetching.
        if (get_transient(self::BACKOFF_KEY) || get_transient(self::LOCK_KEY)) {
            $stale = get_transient(self::STALE_CACHE_KEY);
            if (is_array($stale) && !empty($stale)) {
                return $stale;
            }
            return ['error' => 'upstream_unavailable'];
        }

        set_transient(self::LOCK_KEY, 1, 15);

        $response = wp_safe_remote_get($this->api_url, [
            'timeout'     => 4,
            'redirection' => 2,
            'headers'     => [
                'Accept' => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            return $this->handle_fetch_failure('API request failed: ' . $response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            return $this->handle_fetch_failure('Unexpected HTTP status: ' . $status_code);
        }

        $body = wp_remote_retrieve_body($response);
        if ('' === $body) {
            return $this->handle_fetch_failure('Empty API response');
        }

        $json = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || empty($json['data']) || !is_array($json['data'])) {
            return $this->handle_fetch_failure('Invalid API JSON payload');
        }

        $normalized = $this->normalize_raw_payload($json['data']);
        if (empty($normalized)) {
            return $this->handle_fetch_failure('No valid coins in payload');
        }

        set_transient(self::CACHE_KEY, $normalized, $this->cache_ttl);
        set_transient(self::STALE_CACHE_KEY, $normalized, max(DAY_IN_SECONDS, $this->cache_ttl * 4));
        delete_transient(self::LOCK_KEY);

        return $normalized;
    }

    /**
     * Get BTC + ETH as featured coins, then stable random others for the cache lifecycle.
     *
     * @param int $count Total coins to return.
     * @return array<int, array{symbol?: string, name?: string, price?: float, percent_change_24h?: float, featured?: bool, error?: string}>
     */
    public function get_featured_and_random_coins(int $count = 5): array
    {
        $count  = max(1, min(20, $count));
        $lookup = $this->get_data();

        if (isset($lookup['error'])) {
            return [['error' => $lookup['error']]];
        }

        if (empty($lookup)) {
            return [['error' => 'no_data']];
        }

        $btc            = $lookup['BTC'] ?? null;
        $eth            = $lookup['ETH'] ?? null;
        $featured_count = ($btc ? 1 : 0) + ($eth ? 1 : 0);
        $take           = max(0, $count - $featured_count);

        $selected_symbols = [];
        if ($take > 0) {
            $cached_selection = get_transient(self::SELECTED_COINS_KEY);
            $valid_cached     = is_array($cached_selection)
                && count($cached_selection) === $take
                && count(array_intersect_key($lookup, array_flip($cached_selection))) === $take;

            if ($valid_cached) {
                $selected_symbols = $cached_selection;
            } else {
                $others = array_values(array_diff(array_keys($lookup), ['BTC', 'ETH']));
                if (!empty($others)) {
                    shuffle($others);
                    $selected_symbols = array_slice($others, 0, $take);
                    set_transient(self::SELECTED_COINS_KEY, $selected_symbols, $this->cache_ttl);
                }
            }
        }

        $result = [];
        if ($btc) {
            $btc['featured'] = true;
            $result[]        = $btc;
        }
        if ($eth) {
            $eth['featured'] = true;
            $result[]        = $eth;
        }
        foreach ($selected_symbols as $sym) {
            if (isset($lookup[$sym])) {
                $coin             = $lookup[$sym];
                $coin['featured'] = false;
                $result[]         = $coin;
            }
        }

        return $result;
    }

    /**
     * Normalize raw alternative.me API response into a lightweight symbol-indexed map (~80% smaller).
     *
     * @param array<int|string, mixed> $raw_items
     * @return array<string, array{symbol: string, name: string, price: float, percent_change_24h: float}>
     */
    private function normalize_raw_payload(array $raw_items): array
    {
        $map = [];

        foreach ($raw_items as $coin) {
            if (!is_array($coin)) {
                continue;
            }
            $symbol = strtoupper(sanitize_text_field((string) ($coin['symbol'] ?? '')));
            if ('' === $symbol) {
                continue;
            }

            // Support already-normalized compact items or raw API items.
            $price = isset($coin['quotes']['USD']['price'])
                ? (float) $coin['quotes']['USD']['price']
                : (float) ($coin['price'] ?? 0);

            $change = isset($coin['quotes']['USD']['percent_change_24h'])
                ? (float) $coin['quotes']['USD']['percent_change_24h']
                : (float) ($coin['quotes']['USD']['percentage_change_24h'] ?? $coin['percent_change_24h'] ?? 0);

            $map[$symbol] = [
                'symbol'             => $symbol,
                'name'               => sanitize_text_field((string) ($coin['name'] ?? $symbol)),
                'price'              => $price,
                'percent_change_24h' => $change,
            ];
        }

        return $map;
    }

    /**
     * Ensure legacy un-normalized cached transient entries from <= 2.2.0 are converted seamlessly.
     *
     * @param array<int|string, mixed> $cached
     * @return array<string, array{symbol: string, name: string, price: float, percent_change_24h: float}>
     */
    private function ensure_compact_map(array $cached): array
    {
        $first = reset($cached);
        if (is_array($first) && isset($first['price'], $first['percent_change_24h'], $first['symbol'])) {
            return $cached;
        }

        $compact = $this->normalize_raw_payload($cached);
        if (!empty($compact)) {
            set_transient(self::CACHE_KEY, $compact, $this->cache_ttl);
            set_transient(self::STALE_CACHE_KEY, $compact, max(DAY_IN_SECONDS, $this->cache_ttl * 4));
        }

        return $compact;
    }

    /**
     * Record internal debug log, set short backoff, and serve stale data if available.
     *
     * @return array<string, array{symbol: string, name: string, price: float, percent_change_24h: float}>|array{error: string}
     */
    private function handle_fetch_failure(string $internal_reason): array
    {
        delete_transient(self::LOCK_KEY);
        set_transient(self::BACKOFF_KEY, 1, 120);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[CryptoTooltip] ' . $internal_reason);
        }

        $stale = get_transient(self::STALE_CACHE_KEY);
        if (is_array($stale) && !empty($stale)) {
            return $stale;
        }

        return ['error' => 'upstream_unavailable'];
    }
}

// Initialize REST API route logic.
Crypto_API::init();
