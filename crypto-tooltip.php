<?php
/**
 * Plugin Name: Crypto Tooltip
 * Plugin URI: https://github.com/phvvektor
 * Description: Displays cryptocurrency prices as animated pill bubbles above posts.
 * Version: 2.3.0
 * Author: Phveektor
 * Author URI: https://github.com/phvvektor
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: crypto-tooltip
 * Requires at least: 6.0
 * Requires PHP: 8.3
 *
 * @package Crypto_Tooltip
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('CRYPTO_TOOLTIP_VERSION', '2.3.0');
define('CRYPTO_TOOLTIP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CRYPTO_TOOLTIP_PLUGIN_PATH', plugin_dir_path(__FILE__));

require_once CRYPTO_TOOLTIP_PLUGIN_PATH . 'includes/class-crypto-api.php';
require_once CRYPTO_TOOLTIP_PLUGIN_PATH . 'includes/class-crypto-display.php';

/**
 * Default plugin settings (single source of truth).
 *
 * @return array<string, mixed>
 */
function crypto_tooltip_default_settings(): array
{
    return [
        'enabled'            => 1,
        'color'              => '#222222',
        'cache_duration'     => 3600,
        'api_url'            => Crypto_API::DEFAULT_API_URL,
        'coins_desktop'      => 6,
        'coins_mobile'       => 3,
        'style'              => 'message',
        'position'           => 'above_post',
        'categories'         => [],
        'disclaimer_enabled' => 1,
        'disclaimer_text'    => 'Disclaimer: Cryptocurrency prices displayed above are for informational purposes only and do not constitute financial, investment, or trading advice.',
    ];
}

/**
 * Retrieve plugin settings merged with defaults and normalized types.
 *
 * @return array<string, mixed>
 */
function crypto_tooltip_get_settings(): array
{
    $stored   = get_option('crypto_tooltip_settings', []);
    $options  = wp_parse_args(is_array($stored) ? $stored : [], crypto_tooltip_default_settings());
    $options['categories'] = array_values(array_unique(array_map('intval', (array) $options['categories'])));

    return $options;
}

/**
 * Activation hook.
 */
function crypto_tooltip_activate(): void
{
    if (!get_option('crypto_tooltip_settings')) {
        add_option('crypto_tooltip_settings', crypto_tooltip_default_settings());
    }
}
register_activation_hook(__FILE__, 'crypto_tooltip_activate');

/**
 * Deactivation hook.
 */
function crypto_tooltip_deactivate(): void
{
    Crypto_API::clear_cache();
}
register_deactivation_hook(__FILE__, 'crypto_tooltip_deactivate');

/**
 * Check if current post matches selected categories (including ancestor categories).
 *
 * @param array<string, mixed> $options
 */
function crypto_tooltip_check_categories(array $options, int $post_id = 0): bool
{
    if (empty($options['categories'])) {
        return true;
    }

    $target_id = $post_id ?: (get_queried_object_id() ?: (int) get_the_ID());
    if ($target_id <= 0) {
        return false;
    }

    $selected        = array_map('intval', (array) $options['categories']);
    $post_categories = get_the_category($target_id);
    if (empty($post_categories)) {
        return false;
    }

    foreach ($post_categories as $cat) {
        if (in_array((int) $cat->term_id, $selected, true)) {
            return true;
        }
        foreach (get_ancestors((int) $cat->term_id, 'category') as $ancestor_id) {
            if (in_array((int) $ancestor_id, $selected, true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Determine whether frontend CSS/JS should load on the current request.
 *
 * @param array<string, mixed> $options
 */
function crypto_tooltip_should_enqueue_assets(array $options): bool
{
    if (empty($options['enabled']) || is_admin() || is_feed() || wp_is_json_request()) {
        return false;
    }

    if (is_singular('post') && crypto_tooltip_check_categories($options)) {
        return true;
    }

    if (is_singular()) {
        $post = get_queried_object();
        if ($post instanceof WP_Post && has_shortcode($post->post_content, 'crypto_tooltip')) {
            return true;
        }
    }

    return false;
}

/**
 * Enqueue frontend assets conditionally (or force-enqueue when shortcode renders late).
 */
function crypto_tooltip_enqueue_assets(bool $force = false): void
{
    $options = crypto_tooltip_get_settings();

    if (!$force && !crypto_tooltip_should_enqueue_assets($options)) {
        return;
    }

    if (wp_style_is('crypto-tooltip-css', 'enqueued') && wp_script_is('crypto-tooltip-js', 'enqueued')) {
        return;
    }

    wp_enqueue_style(
        'crypto-tooltip-css',
        CRYPTO_TOOLTIP_PLUGIN_URL . 'assets/css/crypto-tooltip.css',
        [],
        CRYPTO_TOOLTIP_VERSION
    );

    $script_args = version_compare((string) ($GLOBALS['wp_version'] ?? '6.0'), '6.3', '>=')
        ? ['in_footer' => true, 'strategy' => 'defer']
        : true;

    wp_enqueue_script(
        'crypto-tooltip-js',
        CRYPTO_TOOLTIP_PLUGIN_URL . 'assets/js/crypto-tooltip.js',
        [],
        CRYPTO_TOOLTIP_VERSION,
        $script_args
    );

    $cache_duration = (int) ($options['cache_duration'] ?? 3600);
    $js_config      = [
        'rest_url'         => esc_url_raw(rest_url('crypto-tooltip/v1/data')),
        'auto_refresh'     => !empty($options['enabled']),
        'refresh_interval' => max(300, min(3600, $cache_duration)),
    ];

    wp_add_inline_script(
        'crypto-tooltip-js',
        'var cryptoTooltipConfig = ' . wp_json_encode($js_config) . ';',
        'before'
    );

    $color = sanitize_hex_color((string) ($options['color'] ?? '')) ?: '#3b82f6';
    wp_add_inline_style(
        'crypto-tooltip-css',
        ":root { --crypto-color: {$color}; }"
    );
}
add_action('wp_enqueue_scripts', static fn() => crypto_tooltip_enqueue_assets(false));

/**
 * Generate disclaimer HTML when enabled and non-empty.
 *
 * @param array<string, mixed> $options
 */
function crypto_tooltip_disclaimer_html(array $options): string
{
    if (empty($options['disclaimer_enabled'])) {
        return '';
    }

    $text = trim((string) ($options['disclaimer_text'] ?? ''));
    if ('' === $text) {
        return '';
    }

    return '<div class="crypto-disclaimer" role="note" aria-label="' . esc_attr__('Disclaimer', 'crypto-tooltip') . '">'
        . '<span class="crypto-disclaimer-icon" aria-hidden="true">&#9432;</span> '
        . esc_html($text)
        . '</div>';
}

/**
 * Generate crypto bubbles HTML.
 */
function crypto_tooltip_generate_html(bool $bypass_category_check = false): string
{
    $options = crypto_tooltip_get_settings();

    if (empty($options['enabled'])) {
        return '';
    }

    if (!$bypass_category_check && !crypto_tooltip_check_categories($options)) {
        return '';
    }

    $api = new Crypto_API(
        (string) ($options['api_url'] ?? ''),
        (int) ($options['cache_duration'] ?? 3600)
    );

    $coins_desktop = min(12, max(3, (int) ($options['coins_desktop'] ?? 6)));
    $coins_mobile  = min(6, max(2, (int) ($options['coins_mobile'] ?? 3)));
    $coins         = $api->get_featured_and_random_coins($coins_desktop);

    if (empty($coins) || isset($coins[0]['error'])) {
        return '';
    }

    $display = new Crypto_Display($api, $options);
    return $display->render($coins, $coins_mobile);
}

/**
 * Initialize plugin hooks.
 */
function crypto_tooltip_init(): void
{
    $options = crypto_tooltip_get_settings();

    if (is_admin()) {
        add_action('admin_menu', 'crypto_tooltip_add_admin_menu');
        add_action('admin_init', 'crypto_tooltip_register_settings');
        add_action('update_option_crypto_tooltip_settings', [Crypto_API::class, 'clear_cache']);
        return;
    }

    if (empty($options['enabled'])) {
        return;
    }

    global $crypto_tooltip_done;
    if (!isset($crypto_tooltip_done)) {
        $crypto_tooltip_done = false;
    }

    // Manual shortcode placement: [crypto_tooltip]
    add_shortcode('crypto_tooltip', static function (): string {
        global $crypto_tooltip_done;
        $crypto_tooltip_done = true;
        crypto_tooltip_enqueue_assets(true);
        return crypto_tooltip_generate_html(true);
    });

    // Auto-insert above post content at priority 12 (after wpautop 10 & do_shortcode 11).
    add_filter('the_content', static function (mixed $content): string {
        $content_str = is_string($content) ? $content : '';
        if (
            is_admin()
            || is_feed()
            || wp_is_json_request()
            || doing_filter('get_the_excerpt')
            || !is_singular('post')
            || !in_the_loop()
            || !is_main_query()
        ) {
            return $content_str;
        }

        global $crypto_tooltip_done;
        $opts = crypto_tooltip_get_settings();

        if ($crypto_tooltip_done) {
            return $content_str;
        }

        $ticker_html = crypto_tooltip_generate_html();
        if ('' === $ticker_html) {
            return $content_str;
        }

        $crypto_tooltip_done = true;
        $disclaimer_html     = crypto_tooltip_disclaimer_html($opts);

        return $ticker_html . $content_str . $disclaimer_html;
    }, 12);
}
add_action('plugins_loaded', 'crypto_tooltip_init');

// =============================================================================
// ADMIN SETTINGS
// =============================================================================

function crypto_tooltip_add_admin_menu(): void
{
    add_options_page(
        __('Crypto Tooltip Settings', 'crypto-tooltip'),
        __('Crypto Tooltip', 'crypto-tooltip'),
        'manage_options',
        'crypto-tooltip-settings',
        'crypto_tooltip_render_settings_page'
    );
}

function crypto_tooltip_register_settings(): void
{
    register_setting(
        'crypto_tooltip_settings',
        'crypto_tooltip_settings',
        ['sanitize_callback' => 'crypto_tooltip_sanitize_settings']
    );

    add_settings_section(
        'crypto_tooltip_general',
        __('General Settings', 'crypto-tooltip'),
        static fn() => null,
        'crypto-tooltip-settings'
    );

    add_settings_field('enabled', __('Enable Plugin', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $checked = checked(!empty($options['enabled']), true, false);
        echo "<input type='checkbox' name='crypto_tooltip_settings[enabled]' value='1' {$checked} />";
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('color', __('Theme Color', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $color   = esc_attr((string) $options['color']);
        echo "<input type='color' name='crypto_tooltip_settings[color]' value='{$color}' />";
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('coins_desktop', __('Coins (Desktop)', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $count   = (int) $options['coins_desktop'];
        echo "<input type='number' name='crypto_tooltip_settings[coins_desktop]' value='" . esc_attr((string) $count) . "' min='3' max='12' />";
        echo "<p class='description'>" . esc_html__('BTC + ETH + random coins (3-12)', 'crypto-tooltip') . '</p>';
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('coins_mobile', __('Coins (Mobile)', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $count   = (int) $options['coins_mobile'];
        echo "<input type='number' name='crypto_tooltip_settings[coins_mobile]' value='" . esc_attr((string) $count) . "' min='2' max='6' />";
        echo "<p class='description'>" . esc_html__('Coins visible on mobile (2-6)', 'crypto-tooltip') . '</p>';
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('cache_duration', __('Cache Duration (seconds)', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $cache   = (int) $options['cache_duration'];
        echo "<input type='number' name='crypto_tooltip_settings[cache_duration]' value='" . esc_attr((string) $cache) . "' min='300' max='86400' />";
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('style', __('Visual Style', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $style   = (string) $options['style'];
        $styles  = ['message' => 'Default', 'water' => 'Water', 'glass' => 'Glass', 'fancy' => 'Fancy'];
        echo "<select name='crypto_tooltip_settings[style]'>";
        foreach ($styles as $key => $label) {
            $sel = selected($style, $key, false);
            echo "<option value='" . esc_attr($key) . "' {$sel}>" . esc_html($label) . '</option>';
        }
        echo '</select>';
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('categories', __('Show on Categories', 'crypto-tooltip'), static function (): void {
        $options    = crypto_tooltip_get_settings();
        $selected   = (array) $options['categories'];
        $categories = get_categories(['hide_empty' => false]);

        echo "<select name='crypto_tooltip_settings[categories][]' multiple style='height:100px;width:200px;'>";
        foreach ($categories as $cat) {
            $sel = selected(in_array((int) $cat->term_id, $selected, true), true, false);
            echo "<option value='" . esc_attr((string) $cat->term_id) . "' {$sel}>" . esc_html($cat->name) . '</option>';
        }
        echo '</select>';
        echo "<p class='description'>" . esc_html__('Leave empty to show on all posts.', 'crypto-tooltip') . '</p>';
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('disclaimer_enabled', __('Show Disclaimer', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $checked = checked(!empty($options['disclaimer_enabled']), true, false);
        echo "<input type='checkbox' name='crypto_tooltip_settings[disclaimer_enabled]' value='1' {$checked} />";
        echo "<p class='description'>" . esc_html__('Append a disclaimer note below the post content when the ticker is visible.', 'crypto-tooltip') . '</p>';
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');

    add_settings_field('disclaimer_text', __('Disclaimer Text', 'crypto-tooltip'), static function (): void {
        $options = crypto_tooltip_get_settings();
        $text    = esc_textarea((string) $options['disclaimer_text']);
        echo "<textarea name='crypto_tooltip_settings[disclaimer_text]' rows='3' style='width:100%;max-width:520px;border-radius:8px;border:1px solid #cbd5e1;padding:10px 14px;font-size:13px;'>{$text}</textarea>";
        echo "<p class='description'>" . esc_html__('Displayed below post content only on posts where the crypto ticker is shown.', 'crypto-tooltip') . '</p>';
    }, 'crypto-tooltip-settings', 'crypto_tooltip_general');
}

/**
 * Sanitize admin settings while preserving fields omitted from the form.
 *
 * @param mixed $input
 * @return array<string, mixed>
 */
function crypto_tooltip_sanitize_settings(mixed $input): array
{
    $existing = crypto_tooltip_get_settings();
    $data     = is_array($input) ? $input : [];

    $raw_api_url = array_key_exists('api_url', $data)
        ? (string) $data['api_url']
        : (string) ($existing['api_url'] ?? Crypto_API::DEFAULT_API_URL);

    $raw_position = array_key_exists('position', $data)
        ? (string) $data['position']
        : (string) ($existing['position'] ?? 'above_post');

    return [
        'enabled'            => !empty($data['enabled']) ? 1 : 0,
        'color'              => sanitize_hex_color((string) ($data['color'] ?? '#222222')) ?: '#222222',
        'coins_desktop'      => min(12, max(3, (int) ($data['coins_desktop'] ?? 6))),
        'coins_mobile'       => min(6, max(2, (int) ($data['coins_mobile'] ?? 3))),
        'cache_duration'     => min(86400, max(300, (int) ($data['cache_duration'] ?? 3600))),
        'api_url'            => Crypto_API::validate_api_url($raw_api_url),
        'style'              => in_array($data['style'] ?? '', ['message', 'water', 'glass', 'fancy'], true)
            ? (string) $data['style']
            : 'message',
        'position'           => in_array($raw_position, ['above_title', 'below_featured_image', 'above_post'], true)
            ? $raw_position
            : 'above_post',
        'categories'         => array_values(array_unique(array_filter(array_map('intval', (array) ($data['categories'] ?? []))))),
        'disclaimer_enabled' => !empty($data['disclaimer_enabled']) ? 1 : 0,
        'disclaimer_text'    => sanitize_textarea_field((string) ($data['disclaimer_text'] ?? '')),
    ];
}

function crypto_tooltip_render_settings_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <style>
        .crypto-admin-wrap { max-width: 800px; margin: 20px 20px 20px 0; font-family: -apple-system, system-ui, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", sans-serif; }
        .crypto-admin-header { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: white; padding: 35px 40px; border-radius: 12px 12px 0 0; text-align: left; }
        .crypto-admin-header h1 { color: white; margin: 0; font-size: 28px; font-weight: 700; letter-spacing: -0.5px; }
        .crypto-admin-header p { color: #94a3b8; margin: 10px 0 0 0; font-size: 15px; }
        .crypto-admin-body { background: white; padding: 40px; border-radius: 0 0 12px 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); border: 1px solid #e2e8f0; border-top: none; }
        .crypto-admin-wrap .form-table th { font-weight: 600; color: #1e293b; padding-left: 0; }
        .crypto-admin-wrap .form-table td { padding-left: 0; }
        .crypto-admin-wrap input[type=number], .crypto-admin-wrap select { border-radius: 8px; border: 1px solid #cbd5e1; padding: 8px 14px; box-shadow: none; transition: all 0.2s ease; background: #f8fafc; }
        .crypto-admin-wrap input[type=number]:focus, .crypto-admin-wrap select:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1); background: white; outline: none; }
        .crypto-admin-wrap .button-primary { background: #3b82f6 !important; border: none !important; border-radius: 8px !important; padding: 6px 28px !important; font-weight: 600; text-shadow: none; box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3) !important; transition: all 0.2s ease; }
        .crypto-admin-wrap .button-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(59, 130, 246, 0.4) !important; background: #2563eb !important; }
        .crypto-admin-wrap .description { color: #64748b; font-style: normal; margin-top: 8px; font-size: 13px; line-height: 1.5; }
        .crypto-admin-wrap input[type=color] { border: 0; padding: 0; width: 44px; height: 44px; border-radius: 8px; cursor: pointer; }
        .crypto-admin-wrap input[type=color]::-webkit-color-swatch-wrapper { padding: 0; }
        .crypto-admin-wrap input[type=color]::-webkit-color-swatch { border: none; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
    </style>
    <div class="wrap crypto-admin-wrap">
        <div class="crypto-admin-header">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <p><?php esc_html_e('Configure your premium cryptocurrency ticker visualization.', 'crypto-tooltip'); ?></p>
        </div>
        <div class="crypto-admin-body">
            <form action="options.php" method="post">
                <?php
                settings_fields('crypto_tooltip_settings');
                do_settings_sections('crypto-tooltip-settings');
                submit_button(__('Save Settings', 'crypto-tooltip'));
                ?>
            </form>
        </div>
    </div>
    <?php
}
