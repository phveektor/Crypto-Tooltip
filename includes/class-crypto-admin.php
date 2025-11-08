<?php
class Crypto_Admin {
    private $option_name = 'crypto_tooltip_settings';

    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
    }

    public function add_settings_page() {
        add_options_page(
            'Crypto Tooltip Settings',
            'Crypto Tooltip',
            'manage_options',
            'crypto-tooltip-settings',
            array($this, 'render_settings_page')
        );
    }

    public function register_settings() {
    register_setting($this->option_name, $this->option_name, array($this, 'validate_settings'));
        add_settings_section(
            'crypto_tooltip_main',
            'Main Settings',
            null,
            'crypto-tooltip-settings'
        );
        add_settings_field(
            'enabled',
            'Enable Plugin',
            array($this, 'field_enabled'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'color',
            'Tooltip Color',
            array($this, 'field_color'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'cache_duration',
            'Cache Duration',
            array($this, 'field_cache_duration'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'api_url',
            'API URL',
            array($this, 'field_api_url'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'secondary_api_url',
            'Secondary API URL (Fallback)',
            array($this, 'field_secondary_api_url'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        // New fields
    // marquee feature removed
        add_settings_field(
            'coins_count',
            'Number of Coins',
            array($this, 'field_coins_count'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'style',
            'Style',
            array($this, 'field_style'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'placement_selector',
            'Placement Selector',
            array($this, 'field_placement_selector'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'position',
            'Position',
            array($this, 'field_position'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
        add_settings_field(
            'categories',
            'Display Categories',
            array($this, 'field_categories'),
            'crypto-tooltip-settings',
            'crypto_tooltip_main'
        );
    }

    public function validate_settings($input) {
        // Validate enabled
        $input['enabled'] = isset($input['enabled']) ? 1 : 0;
        // Validate color
        if (!preg_match('/^#[a-fA-F0-9]{6}$/', $input['color'])) {
            add_settings_error($this->option_name, 'invalid_color', 'Invalid color format.', 'error');
            $input['color'] = '#222222';
        }
        // Validate cache duration
        $input['cache_duration'] = intval($input['cache_duration']);
        if ($input['cache_duration'] < 60 || $input['cache_duration'] > 86400) {
            add_settings_error($this->option_name, 'invalid_cache', 'Cache duration must be between 60 and 86400 seconds.', 'error');
            $input['cache_duration'] = 3600;
        }
        // Validate API URL
        if (!filter_var($input['api_url'], FILTER_VALIDATE_URL)) {
            add_settings_error($this->option_name, 'invalid_api_url', 'Invalid API URL.', 'error');
            $input['api_url'] = 'https://api.alternative.me/v2/ticker/?convert=USD';
        }
        // Validate Secondary API URL
        if (!empty($input['secondary_api_url']) && !filter_var($input['secondary_api_url'], FILTER_VALIDATE_URL)) {
            add_settings_error($this->option_name, 'invalid_secondary_api_url', 'Invalid Secondary API URL.', 'error');
            $input['secondary_api_url'] = 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&order=market_cap_desc&per_page=10&page=1';
        }
    // marquee removed
        // Validate coins_count
        $input['coins_count'] = intval($input['coins_count']);
        if ($input['coins_count'] < 1 || $input['coins_count'] > 20) {
            add_settings_error($this->option_name, 'invalid_coins', 'Number of coins must be between 1 and 20.', 'error');
            $input['coins_count'] = 4;
        }
        // Validate style
    $allowed_styles = array('message','water','glass','fancy');
        if (!in_array($input['style'], $allowed_styles, true)) {
            $input['style'] = 'message';
        }
        // Validate placement selector (optional CSS selector)
        if (isset($input['placement_selector'])) {
            $input['placement_selector'] = sanitize_text_field(trim($input['placement_selector']));
        } else {
            $input['placement_selector'] = '';
        }
        // Validate position
        $allowed_positions = array('above_post', 'above_article', 'below_title');
        if (!isset($input['position']) || !in_array($input['position'], $allowed_positions, true)) {
            $input['position'] = 'above_article';
        }
        // Validate categories
        if (isset($input['categories'])) {
            $input['categories'] = array_map('intval', (array)$input['categories']);
        } else {
            $input['categories'] = array();
        }
        return $input;
    }

    public function field_cache_duration() {
        $options = get_option($this->option_name);
        $cache = isset($options['cache_duration']) ? $options['cache_duration'] : 3600;
        echo '<input type="number" name="' . $this->option_name . '[cache_duration]" value="' . esc_attr($cache) . '" min="60" max="86400" required />';
    }

    public function field_api_url() {
        $options = get_option($this->option_name);
        $api_url = isset($options['api_url']) ? $options['api_url'] : 'https://api.alternative.me/v2/ticker/?convert=USD';
        echo '<input type="url" name="' . $this->option_name . '[api_url]" value="' . esc_attr($api_url) . '" size="60" required pattern="https?://.+" />';
    }

    public function field_secondary_api_url() {
        $options = get_option($this->option_name);
        $secondary_api_url = isset($options['secondary_api_url']) ? $options['secondary_api_url'] : 'https://api.coingecko.com/api/v3/coins/markets?vs_currency=usd&order=market_cap_desc&per_page=10&page=1';
        echo '<input type="url" name="' . $this->option_name . '[secondary_api_url]" value="' . esc_attr($secondary_api_url) . '" size="60" pattern="https?://.+" />';
        echo '<p class="description">Fallback API if primary fails.</p>';
    }

    // marquee field removed

    public function field_coins_count() {
        $options = get_option($this->option_name);
        $count = isset($options['coins_count']) ? $options['coins_count'] : 4;
        echo '<input type="number" name="' . $this->option_name . '[coins_count]" value="' . esc_attr($count) . '" min="1" max="20" />';
    }

    public function field_style() {
        $options = get_option($this->option_name);
        $style = isset($options['style']) ? $options['style'] : 'message';
        $choices = array(
            'message' => 'Message Bubble',
            'water' => 'Water Bubble',
            'glass' => 'Glass',
            'fancy' => 'Fancy'
        );
        echo '<select name="' . $this->option_name . '[style]">';
        foreach ($choices as $key => $label) {
            echo '<option value="' . esc_attr($key) . '"' . selected($key, $style, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    public function field_placement_selector() {
        $options = get_option($this->option_name);
        $sel = isset($options['placement_selector']) ? $options['placement_selector'] : '';
        echo '<input type="text" name="' . $this->option_name . '[placement_selector]" value="' . esc_attr($sel) . '" size="60" placeholder="e.g. .post-thumbnail img or .entry-image img" />';
        echo '<p class="description">Optional: CSS selector that targets your theme\'s featured image element. If set, the plugin will try this selector first.</p>';
    }

    public function render_settings_page() {
        $options = get_option($this->option_name);
        ?>
        <div class="wrap">
            <h1>Crypto Tooltip Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields($this->option_name);
                do_settings_sections('crypto-tooltip-settings');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function field_enabled() {
        $options = get_option($this->option_name);
        $enabled = isset($options['enabled']) ? $options['enabled'] : '';
        echo '<input type="checkbox" name="' . $this->option_name . '[enabled]" value="1"' . checked(1, $enabled, false) . ' /> Enable plugin';
    }

    public function field_position() {
        $options = get_option($this->option_name);
        $pos = isset($options['position']) ? $options['position'] : 'above_article';
        $choices = array(
            'above_post' => 'Above post (before content)',
            'above_article' => 'Above article (before featured image/date/author)',
            'below_title' => 'Below title'
        );
        echo '<select name="' . $this->option_name . '[position]">';
        foreach ($choices as $k => $label) {
            echo '<option value="' . esc_attr($k) . '"' . selected($k, $pos, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }    

    public function field_categories() {
        $options = get_option($this->option_name);
        $selected = isset($options['categories']) ? (array)$options['categories'] : array();
        $categories = get_categories(array('parent' => 0, 'hide_empty' => false));
        echo '<p>Select top-level categories where the plugin should display. Subcategories will be included automatically.</p>';
        foreach ($categories as $cat) {
            echo '<label><input type="checkbox" name="' . $this->option_name . '[categories][]" value="' . esc_attr($cat->term_id) . '"' . checked(in_array($cat->term_id, $selected), true, false) . ' /> ' . esc_html($cat->name) . '</label><br>';
        }
        if (empty($categories)) {
            echo '<p>No categories found.</p>';
        }
    }

    public function field_color() {
        $options = get_option($this->option_name);
        $color = isset($options['color']) ? $options['color'] : '#222222';
        echo '<input type="color" name="' . $this->option_name . '[color]" value="' . esc_attr($color) . '" />';
    }
}