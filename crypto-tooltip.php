<?php
/*
Plugin Name: Crypto Tooltip
Plugin URI: https://github.com/phveektor
Description: Displays cryptocurrency prices as too// Initialize plugin classes
function crypto_tooltip_init() {
    $options = get_option('crypto_tooltip_settings', array());
    if (is_admin()) {
        new Crypto_Admin();
    }
    // pass configured api_url and cache to API
    $api = new Crypto_API(!empty($options['api_url']) ? $options['api_url'] : '', !empty($options['cache_duration']) ? intval($options['cache_duration']) : 0);
    // instantiate display with api and settings
    $display = new Crypto_Display($api, $options);
    // If admin configured above_post or below_title, hook into the_content to prepend
    if (!empty($options['position']) && in_array($options['position'], array('above_post', 'below_title'))) {
        add_filter('the_content', array($display, 'prepend_to_content'));
    }
}ts.
Version: 1.0.0
Author: phveektor
Author URI: https://github.com/phveektor
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: crypto-tooltip
*/

// Include required files
require_once plugin_dir_path(__FILE__) . 'includes/class-crypto-api.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-crypto-display.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-crypto-admin.php';

// Activation hook
function crypto_tooltip_activate() {
    // Set default options
    $defaults = array(
        'enabled' => 1,
        'color' => '#222222',
        'cache_duration' => 3600,
        'api_url' => 'https://api.alternative.me/v2/ticker/?convert=USD',
        'secondary_api_url' => 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&order=market_cap_desc&per_page=10&page=1',
        'coins_count' => 4,
        'style' => 'message',
        'position' => 'above_article',
        'placement_selector' => '',
        'categories' => array()
    );
    if (!get_option('crypto_tooltip_settings')) {
        add_option('crypto_tooltip_settings', $defaults);
    }
}
register_activation_hook(__FILE__, 'crypto_tooltip_activate');

// Deactivation hook
function crypto_tooltip_deactivate() {
    // Remove transient cache
    delete_transient('crypto_api_data');
}
register_deactivation_hook(__FILE__, 'crypto_tooltip_deactivate');

// Uninstall hook for database cleanup
function crypto_tooltip_uninstall() {
    delete_option('crypto_tooltip_settings');
    delete_transient('crypto_api_data');
}
register_uninstall_hook(__FILE__, 'crypto_tooltip_uninstall');

// Enqueue assets
function crypto_tooltip_enqueue_assets() {
    wp_enqueue_style('crypto-tooltip-css', plugin_dir_url(__FILE__) . 'assets/css/crypto-tooltip.css');
    wp_enqueue_script('crypto-tooltip-js', plugin_dir_url(__FILE__) . 'assets/js/crypto-tooltip.js', array('jquery'), null, true);
    // Pass AJAX and auto-refresh settings to JS in a non-destructive way (merge into existing object)
    $options = get_option('crypto_tooltip_settings');
    $local = array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'auto_refresh' => !empty($options['enabled']),
        'style' => !empty($options['style']) ? $options['style'] : 'message',
        'placement_selector' => !empty($options['placement_selector']) ? $options['placement_selector'] : '',
        'position' => !empty($options['position']) ? $options['position'] : 'above_article',
        'coins_count' => !empty($options['coins_count']) ? intval($options['coins_count']) : 4
    );
    $json = wp_json_encode($local);
    $inline = "window.cryptoTooltipAjax = window.cryptoTooltipAjax || {}; Object.assign(window.cryptoTooltipAjax, {$json});";
    wp_add_inline_script('crypto-tooltip-js', $inline, 'before');
    // Set CSS variable for color
    $color = !empty($options['color']) ? $options['color'] : '#222222';
    $css_inline = ".crypto-bubble-container { --crypto-color: {$color}; }";
    wp_add_inline_style('crypto-tooltip-css', $css_inline);
}

// For above_article server-side injection: start output buffering on singular posts
function crypto_tooltip_start_buffer() {
    if (!is_singular('post')) return;
    ob_start('crypto_tooltip_buffer_callback');
}
add_action('template_redirect', 'crypto_tooltip_start_buffer');

// Function to check if post categories match selected
function crypto_tooltip_check_categories($options) {
    if (empty($options['categories'])) return true; // if none selected, show everywhere
    $selected = (array)$options['categories'];
    $post_categories = get_the_category();
    foreach ($post_categories as $cat) {
        if (in_array($cat->term_id, $selected)) return true;
        // check if parent is selected
        if ($cat->parent && in_array($cat->parent, $selected)) return true;
    }
    return false;
}

function crypto_tooltip_buffer_callback($buffer) {
    if (!class_exists('Crypto_Display')) return $buffer;
    $options = get_option('crypto_tooltip_settings', array());
    if (empty($options['enabled'])) return $buffer;
    if (empty($options['position']) || $options['position'] !== 'above_article') return $buffer;
    if (!crypto_tooltip_check_categories($options)) return $buffer;
    $api = Crypto_API::get_instance(!empty($options['api_url']) ? $options['api_url'] : '', !empty($options['cache_duration']) ? intval($options['cache_duration']) : 3600);
    $display = new Crypto_Display($api, $options);
    $count = !empty($options['coins_count']) ? intval($options['coins_count']) : 4;
    // Debug: ensure we always load at least 6 coins initially for desktop
    if (!wp_is_mobile() && $count < 6) {
        $count = 6;
    }
    $coins = $api->get_btc_and_random_coins($count);
    if (empty($coins) || isset($coins[0]['error'])) return $buffer;
    $bubble_html = $display->render_bubble_container($coins);

    // Try to insert before the first <article ...> element
    if (preg_match('/<article\b[^>]*>/i', $buffer, $matches, PREG_OFFSET_CAPTURE)) {
        $pos = $matches[0][1];
        return substr($buffer, 0, $pos) . $bubble_html . substr($buffer, $pos);
    }
    // Try common wrappers: <main>, <div id="primary">, or first <div class="post">
    if (preg_match('/<(main|div)\b[^>]*>/i', $buffer, $matches, PREG_OFFSET_CAPTURE)) {
        $pos = $matches[0][1];
        return substr($buffer, 0, $pos) . $bubble_html . substr($buffer, $pos);
    }
    // If not found and WP_DEBUG is on, log a message in HTML comments for debugging
    if (defined('WP_DEBUG') && WP_DEBUG) {
        return "<!-- crypto-tooltip: insertion point not found; tried <article>, <main>, <div> -->" . $buffer;
    }
    return $buffer;
}
add_action('wp_enqueue_scripts', 'crypto_tooltip_enqueue_assets');

// Initialize plugin classes
function crypto_tooltip_init() {
    $options = get_option('crypto_tooltip_settings', array());
    if (is_admin()) {
        new Crypto_Admin();
    }
    // pass configured api_url and cache to API
    $api = Crypto_API::get_instance(!empty($options['api_url']) ? $options['api_url'] : '', !empty($options['cache_duration']) ? intval($options['cache_duration']) : 0);
    // instantiate display with api and settings
    $display = new Crypto_Display($api, $options);
    // If admin configured above_post or below_title, hook into the_content to prepend
    if (!empty($options['position']) && in_array($options['position'], array('above_post', 'below_title'))) {
        add_filter('the_content', array($display, 'modify_content'));
    }
}
add_action('plugins_loaded', 'crypto_tooltip_init');

// AJAX handler removed - modal functionality eliminated
