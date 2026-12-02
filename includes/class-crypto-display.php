<?php
/**
 * Crypto Display Handler
 *
 * @package Crypto_Tooltip
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Crypto_Display
 * Renders cryptocurrency bubbles HTML cleanly without wpautop newline artifacts.
 */
class Crypto_Display
{
    private const ALLOWED_STYLES = ['message', 'water', 'glass', 'fancy'];

    private array $options;

    public function __construct(?Crypto_API $api = null, array $options = [])
    {
        $this->options = $options;
    }

    /**
     * Format coin price cleanly without zero-truncating sub-cent tokens (e.g., SHIB/PEPE).
     */
    public static function format_price(float $price): string
    {
        if ($price <= 0.0) {
            return '0.00';
        }
        if ($price >= 1.0) {
            return number_format($price, 2);
        }
        if ($price >= 0.01) {
            return number_format($price, 4);
        }

        return rtrim(rtrim(number_format($price, 6), '0'), '.');
    }

    /**
     * Render the bubble container HTML.
     * Kept single-line per bubble so WordPress wpautop() never injects <br /> tags.
     *
     * @param array<int, array<string, mixed>> $coins Coin data array.
     * @param int                              $mobile_count Number of coins to show on mobile.
     * @return string
     */
    public function render(array $coins, int $mobile_count = 3): string
    {
        $raw_style = (string) ($this->options['style'] ?? 'message');
        $style     = in_array($raw_style, self::ALLOWED_STYLES, true) ? $raw_style : 'message';

        $html  = '<div class="crypto-tooltip-wrapper">';
        $html .= '<div class="crypto-bubble-container crypto-style-' . esc_attr($style) . '" role="region" aria-label="' . esc_attr__('Live cryptocurrency prices', 'crypto-tooltip') . '">';

        $index = 0;
        foreach ($coins as $coin) {
            if (!is_array($coin) || isset($coin['error'])) {
                continue;
            }

            $symbol       = (string) ($coin['symbol'] ?? '');
            $name         = (string) ($coin['name'] ?? $symbol);
            $price        = (float) ($coin['price'] ?? 0);
            $change       = (float) ($coin['percent_change_24h'] ?? 0);
            $change_class = $change >= 0 ? 'positive' : 'negative';
            $change_text  = ($change >= 0 ? '+' : '') . number_format($change, 2) . '%';
            $featured     = !empty($coin['featured']) ? ' featured' : '';
            $mob_hidden   = ($index >= $mobile_count) ? ' mobile-hidden' : '';

            $tooltip = sprintf(
                '%s - $%s (%s 24h)',
                $name,
                self::format_price($price),
                $change_text
            );

            $aria_label = sprintf(
                '%s price $%s, 24 hour change %s',
                $name,
                self::format_price($price),
                $change_text
            );

            $html .= '<div class="crypto-bubble' . $featured . $mob_hidden . '"'
                . ' role="button" tabindex="0" aria-expanded="false"'
                . ' aria-label="' . esc_attr($aria_label) . '"'
                . ' data-tooltip="' . esc_attr($tooltip) . '"'
                . ' data-symbol="' . esc_attr($symbol) . '">'
                . '<span class="crypto-symbol">' . esc_html($symbol) . '</span>'
                . '<span class="crypto-change ' . $change_class . '">' . esc_html($change_text) . '</span>'
                . '</div>';

            $index++;
        }

        $html .= '</div></div>';

        return $index > 0 ? $html : '';
    }
}
