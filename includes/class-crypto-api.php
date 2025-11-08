<?php

class Crypto_API {
    private $api_url = 'https://api.alternative.me/v2/ticker/?convert=USD';
    private $cache_key = 'crypto_api_data';
    private $cache_ttl = 3600;
    private static $instance = null;

    public static function get_instance($api_url = '', $cache_ttl = 0) {
        if (self::$instance === null) {
            self::$instance = new self($api_url, $cache_ttl);
        }
        return self::$instance;
    }

    public function __construct($api_url = '', $cache_ttl = 0) {
        if (!empty($api_url)) {
            $this->api_url = $api_url;
        }
        if (!empty($cache_ttl) && is_int($cache_ttl)) {
            $this->cache_ttl = $cache_ttl;
        } elseif (defined('HOUR_IN_SECONDS')) {
            $this->cache_ttl = HOUR_IN_SECONDS;
        }
    }

    public function get_data() {
        $data = get_transient($this->cache_key);
        if ($data === false) {
            $response = wp_remote_get($this->api_url, array('timeout' => 10));
            if (is_wp_error($response)) {
                // Try secondary API
                $options = get_option('crypto_tooltip_settings');
                $secondary_url = !empty($options['secondary_api_url']) ? $options['secondary_api_url'] : '';
                if (!empty($secondary_url)) {
                    $response = wp_remote_get($secondary_url, array('timeout' => 10));
                    if (is_wp_error($response)) {
                        // Try to get from localStorage cache for offline support
                        if (isset($_COOKIE['crypto_api_offline_cache'])) {
                            $cached_data = json_decode(stripslashes($_COOKIE['crypto_api_offline_cache']), true);
                            if ($cached_data && isset($cached_data['timestamp']) && (time() - $cached_data['timestamp'] < 3600)) {
                                return $cached_data['data'];
                            }
                        }
                        return array('error' => 'Both primary and secondary API requests failed.');
                    }
                    $body = wp_remote_retrieve_body($response);
                    if (empty($body)) {
                        return array('error' => 'Empty secondary API response');
                    }
                    $json = json_decode($body, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        return array('error' => 'Invalid secondary API response');
                    }
                    // Normalize CoinGecko data to alternative.me format
                    $data = $this->normalize_coingecko_data($json);
                } else {
                    return array('error' => 'API request failed: ' . $response->get_error_message());
                }
            } else {
                $body = wp_remote_retrieve_body($response);
                if (empty($body)) {
                    return array('error' => 'Empty API response');
                }
                $json = json_decode($body, true);
                if (json_last_error() !== JSON_ERROR_NONE || empty($json['data'])) {
                    return array('error' => 'Invalid API response or data missing');
                }
                $data = $json['data'];
            }
            set_transient($this->cache_key, $data, $this->cache_ttl);
        }
        if (!is_array($data)) {
            return array('error' => 'Cached data is invalid');
        }
        return $data;
    }

    /**
     * Normalize CoinGecko API data to alternative.me format
     */
    private function normalize_coingecko_data($json) {
        $normalized = array();
        foreach ($json as $coin) {
            $id = $coin['id'];
            $normalized[$id] = array(
                'id' => $coin['id'],
                'name' => $coin['name'],
                'symbol' => strtoupper($coin['symbol']),
                'website_slug' => $coin['id'],
                'rank' => $coin['market_cap_rank'],
                'circulating_supply' => $coin['circulating_supply'],
                'total_supply' => $coin['total_supply'],
                'max_supply' => $coin['max_supply'],
                'quotes' => array(
                    'USD' => array(
                        'price' => $coin['current_price'],
                        'volume_24h' => $coin['total_volume'],
                        'market_cap' => $coin['market_cap'],
                        'percentage_change_1h' => $coin['price_change_percentage_1h_in_currency'] ?? null,
                        'percentage_change_24h' => $coin['price_change_percentage_24h'],
                        'percentage_change_7d' => $coin['price_change_percentage_7d_in_currency'] ?? null,
                        'percent_change_1h' => $coin['price_change_percentage_1h_in_currency'] ?? null,
                        'percent_change_24h' => $coin['price_change_percentage_24h'],
                        'percent_change_7d' => $coin['price_change_percentage_7d_in_currency'] ?? null,
                    )
                ),
                'last_updated' => strtotime($coin['last_updated'])
            );
        }
        return $normalized;
    }

    /**
     * Return BTC (if found) plus ($count - 1) random coins.
     * Normalizes each coin to contain: symbol, name, price, percent_change_24h
     */
    public function get_btc_and_random_coins($count = 4) {
        $data = $this->get_data();
        if (isset($data['error'])) {
            return array(array('error' => $data['error']));
        }
        $flat = array_values($data);
        if (empty($flat)) {
            return array(array('error' => 'no_data'));
        }

        $btc = null;
        $others = array();
        foreach ($flat as $coin) {
            $symbol = isset($coin['symbol']) ? strtoupper($coin['symbol']) : '';
            $name = isset($coin['name']) ? $coin['name'] : '';
            if ($symbol === 'BTC') {
                $btc = $coin;
            } elseif (stripos($name, 'bitcoin') !== false && !$btc) {
                $btc = $coin;
            } else {
                $others[] = $coin;
            }
        }

        if (!$btc) {
            $btc = reset($flat);
            if ($btc) {
                // remove the first from others if present
                foreach ($others as $k => $c) {
                    if (isset($c['symbol']) && $c['symbol'] === $btc['symbol']) {
                        unset($others[$k]);
                        break;
                    }
                }
            }
        }

        shuffle($others);
        $take = max(0, intval($count) - ($btc ? 1 : 0));
        $selected = array_slice($others, 0, $take);

        $normalize = function ($c) {
            $symbol = isset($c['symbol']) ? $c['symbol'] : '';
            $name = isset($c['name']) ? $c['name'] : '';
            $price = 0;
            $pct = 0;
            if (isset($c['quotes']['USD']['price'])) {
                $price = floatval($c['quotes']['USD']['price']);
            }
            // API variants: percent_change_24h or percentage_change_24h
            if (isset($c['quotes']['USD']['percent_change_24h'])) {
                $pct = floatval($c['quotes']['USD']['percent_change_24h']);
            } elseif (isset($c['quotes']['USD']['percentage_change_24h'])) {
                $pct = floatval($c['quotes']['USD']['percentage_change_24h']);
            }
            return array(
                'symbol' => $symbol,
                'name' => $name,
                'price' => $price,
                'percent_change_24h' => $pct,
            );
        };

        $result = array();
        if ($btc) {
            $result[] = $normalize($btc);
        }
        foreach ($selected as $coin) {
            $result[] = $normalize($coin);
        }
        return $result;
    }

    /**
     * Get detailed information for a specific coin by symbol
     */
    public function get_coin_details($symbol) {
        $data = $this->get_data();
        if (isset($data['error'])) {
            return array('error' => $data['error']);
        }

        $symbol = strtoupper($symbol);
        foreach ($data as $coin) {
            if (isset($coin['symbol']) && strtoupper($coin['symbol']) === $symbol) {
                return $this->normalize_detailed_coin($coin);
            }
        }

        return array('error' => 'Coin not found');
    }

    /**
     * Normalize a single coin with full detailed information
     */
    private function normalize_detailed_coin($coin) {
        $symbol = isset($coin['symbol']) ? strtoupper($coin['symbol']) : '';
        $name = isset($coin['name']) ? $coin['name'] : '';
        $rank = isset($coin['rank']) ? intval($coin['rank']) : 0;

        // Price data
        $price = 0;
        $market_cap = 0;
        $volume_24h = 0;
        $circulating_supply = 0;
        $total_supply = 0;
        $max_supply = 0;

        if (isset($coin['quotes']['USD'])) {
            $usd = $coin['quotes']['USD'];
            $price = isset($usd['price']) ? floatval($usd['price']) : 0;
            $market_cap = isset($usd['market_cap']) ? floatval($usd['market_cap']) : 0;
            $volume_24h = isset($usd['volume_24h']) ? floatval($usd['volume_24h']) : 0;
        }

        // Supply data
        $circulating_supply = isset($coin['circulating_supply']) ? floatval($coin['circulating_supply']) : 0;
        $total_supply = isset($coin['total_supply']) ? floatval($coin['total_supply']) : 0;
        $max_supply = isset($coin['max_supply']) ? floatval($coin['max_supply']) : 0;

        // Price changes
        $change_1h = 0;
        $change_24h = 0;
        $change_7d = 0;

        if (isset($coin['quotes']['USD'])) {
            $usd = $coin['quotes']['USD'];
            $change_1h = isset($usd['percent_change_1h']) ? floatval($usd['percent_change_1h']) : (isset($usd['percentage_change_1h']) ? floatval($usd['percentage_change_1h']) : 0);
            $change_24h = isset($usd['percent_change_24h']) ? floatval($usd['percent_change_24h']) : (isset($usd['percentage_change_24h']) ? floatval($usd['percentage_change_24h']) : 0);
            $change_7d = isset($usd['percent_change_7d']) ? floatval($usd['percent_change_7d']) : (isset($usd['percentage_change_7d']) ? floatval($usd['percentage_change_7d']) : 0);
        }

        $last_updated = isset($coin['last_updated']) ? intval($coin['last_updated']) : time();

        return array(
            'symbol' => $symbol,
            'name' => $name,
            'rank' => $rank,
            'price' => $price,
            'market_cap' => $market_cap,
            'volume_24h' => $volume_24h,
            'circulating_supply' => $circulating_supply,
            'total_supply' => $total_supply,
            'max_supply' => $max_supply,
            'change_1h' => $change_1h,
            'change_24h' => $change_24h,
            'change_7d' => $change_7d,
            'last_updated' => $last_updated,
        );
    }
}