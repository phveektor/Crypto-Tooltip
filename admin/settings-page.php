<?php
// Crypto Tooltip Admin Settings Page Template
function crypto_tooltip_settings_page_template() {
    $options = get_option('crypto_tooltip_settings');
    $enabled = isset($options['enabled']) ? $options['enabled'] : '';
    $color = isset($options['color']) ? $options['color'] : '#222222';
    $cache = isset($options['cache_duration']) ? $options['cache_duration'] : 3600;
    $api_url = isset($options['api_url']) ? $options['api_url'] : 'https://api.alternative.me/v2/ticker/?convert=USD';
    ?>
    <div class="wrap">
        <h1>Crypto Tooltip Settings</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('crypto_tooltip_settings');
            ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">Enable Plugin</th>
                    <td>
                        <input type="checkbox" name="crypto_tooltip_settings[enabled]" value="1" <?php checked(1, $enabled, true); ?> /> Enable
                    </td>
                </tr>
                
                <tr valign="top">
                    <th scope="row">Tooltip Color</th>
                    <td>
                        <input type="color" name="crypto_tooltip_settings[color]" value="<?php echo esc_attr($color); ?>" pattern="#([a-fA-F0-9]{6})" />
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">Cache Duration (seconds)</th>
                    <td>
                        <input type="number" name="crypto_tooltip_settings[cache_duration]" value="<?php echo esc_attr($cache); ?>" min="60" max="86400" required />
                        <p class="description">How long to cache API results (default: 3600 seconds)</p>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">API URL</th>
                    <td>
                        <input type="url" name="crypto_tooltip_settings[api_url]" value="<?php echo esc_attr($api_url); ?>" size="60" required pattern="https?://.+" />
                        <p class="description">Endpoint for fetching cryptocurrency data</p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}