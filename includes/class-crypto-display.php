<?php
class Crypto_Display {
    private $api;
    private $options;

    public function __construct($api = null, $options = array()) {
        $this->api = $api;
        $this->options = $options;
    }

    /**
     * Render just the bubble container HTML from a coins array.
     * This is reused by AJAX and the content renderer to avoid duplication.
     */
    public function render_bubble_container($coins) {
        $options = $this->options;
        $style = !empty($options['style']) ? esc_attr($options['style']) : 'message';
        $color = !empty($options['color']) ? esc_attr($options['color']) : '#222222';

        // Detect theme for better width handling
        $theme_classes = '';
        $current_theme = wp_get_theme();
        if (strpos($current_theme->get('Name'), 'Newsmag') !== false || strpos($current_theme->get_stylesheet(), 'newsmag') !== false) {
            $theme_classes = 'crypto-theme-newsmag';
        }

        $bubble_html = '<div class="crypto-bubble-container ' . $theme_classes . '">';
        foreach ($coins as $coin) {
            if (isset($coin['error'])) continue;
            $change = isset($coin['percent_change_24h']) ? floatval($coin['percent_change_24h']) : 0;
            $change_class = $change >= 0 ? 'positive' : 'negative';
            $price = isset($coin['price']) ? $coin['price'] : 0;
            $price_formatted = '$' . number_format($price, 2);
            if ($price >= 1000000) {
                $price_formatted = '$' . number_format($price / 1000000, 1) . 'M';
            } elseif ($price >= 1000) {
                $price_formatted = '$' . number_format($price / 1000, 1) . 'K';
            }
            $tooltip_text = (isset($coin['name']) ? $coin['name'] : '') . ' - $' . number_format($price, 2) . ' (' . number_format($change, 2) . '% 24h)';
            $bubble_html .= '<div class="crypto-bubble-container crypto-style-' . $style . '" role="button" tabindex="0" data-tooltip="' . esc_attr($tooltip_text) . '">';
            $bubble_html .= '<div class="crypto-bubble">';
            $bubble_html .= '<span class="crypto-symbol">' . esc_html(isset($coin['symbol']) ? $coin['symbol'] : '') . '</span>';
            $bubble_html .= '<span class="crypto-price">' . $price_formatted . '</span>';
            $bubble_html .= '<span class="crypto-change ' . $change_class . '">' . number_format($change, 2) . '%</span>';
            $bubble_html .= '</div>';
            $bubble_html .= '</div>';
        }
        $bubble_html .= '</div>';
        return $bubble_html;
    }

    // No client-side insertion fallbacks: insert server-side when thumbnail HTML is rendered.
    public function add_crypto_tooltip($content) {
        return $content;
    }

    /**
     * Hook into post_thumbnail_html to insert the bubble HTML before the featured image markup.
     * This is a server-side insertion and requires the theme to use the_post_thumbnail() or get_the_post_thumbnail().
     */
    public function insert_before_thumbnail($html, $post_id = null, $post_thumbnail_id = null, $size = null, $attr = null) {
        if (!is_singular('post')) {
            return $html;
        }
        $options = $this->options ?: get_option('crypto_tooltip_settings', array());
        if (empty($options['enabled'])) {
            return $html;
        }
        if (!crypto_tooltip_check_categories($options)) {
            return $html;
        }
        $count = !empty($options['coins_count']) ? intval($options['coins_count']) : 4;
        // Use injected API if present, otherwise create one from options
        if ($this->api instanceof Crypto_API) {
            $api = $this->api;
        } else {
            $api = new Crypto_API(!empty($options['api_url']) ? $options['api_url'] : '', !empty($options['cache_duration']) ? intval($options['cache_duration']) : 3600);
        }
        $coins = $api->get_btc_and_random_coins($count);
        if (empty($coins) || isset($coins[0]['error'])) {
            return $html;
        }
        $bubble_html = $this->render_bubble_container($coins);
        return $bubble_html . $html;
    }

    /**
     * Modify the post content based on position: prepend for above_post, append for below_title
     */
    public function modify_content($content) {
        if (!is_singular('post')) return $content;
        $options = $this->options ?: get_option('crypto_tooltip_settings', array());
        if (empty($options['enabled'])) return $content;
        if (empty($options['position']) || !in_array($options['position'], array('above_post', 'below_title'))) return $content;
        if (!crypto_tooltip_check_categories($options)) return $content;
        $count = !empty($options['coins_count']) ? intval($options['coins_count']) : 4;
        $api = $this->api instanceof Crypto_API ? $this->api : Crypto_API::get_instance(!empty($options['api_url']) ? $options['api_url'] : '', !empty($options['cache_duration']) ? intval($options['cache_duration']) : 3600);
        $coins = $api->get_btc_and_random_coins($count);
        if (empty($coins) || isset($coins[0]['error'])) return $content;
        $bubble_html = $this->render_bubble_container($coins);
        if ($options['position'] === 'below_title') {
            return $content . $bubble_html;
        } else {
            return $bubble_html . $content;
        }
    }
}
