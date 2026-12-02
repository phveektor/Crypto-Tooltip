=== Crypto Tooltip ===
Contributors: phveektor
Tags: cryptocurrency, tooltip, prices, bitcoin, crypto
Requires at least: 6.0
Tested up to: 6.8
Stable tag: 2.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

== Description ==

Crypto Tooltip displays a compact, lightweight row of cryptocurrency "bubbles" above posts or near the post thumbnail. Each bubble shows a coin symbol and 24h percent change; hovering or tapping a bubble reveals a tooltip with the coin name and current USD price.

Key features:

- Server-side insertion for reliable placement on themes that use standard post output or the_post_thumbnail().
- Shows BTC plus a configurable number of random coins.
- Mobile-friendly tap popup and desktop hover tooltips with subtle animations.
- Caches API responses using transients to reduce external requests (configurable cache TTL).
- Admin settings to control API endpoint, cache TTL, coin count, color, style and placement.

== Installation ==

1. Upload the `crypto-tooltip` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to Settings → Crypto Tooltip to configure API URL, cache duration, number of coins and placement.

Notes:

- The plugin attempts server-side insertion before the first `<article>` element or other common wrappers. If your theme uses a non-standard structure, use the placement selector option on the settings page to target the featured-image element or other element.
- By default the plugin uses `https://api.alternative.me/v2/ticker/?convert=USD`. You can override this in settings.

== Frequently Asked Questions ==

= Which API does the plugin use? =
By default it uses `https://api.alternative.me/v2/ticker/?convert=USD`. You can supply another compatible endpoint in settings.

= How often is data refreshed? =
API data is cached using WordPress transients. The cache duration is configurable in seconds via the settings page (default 3600 seconds).

= My theme doesn't show the bubbles — what can I do? =
Check the Position/placement settings. The plugin tries several insertion points (`<article>`, `<main>`, `#primary`, featured image), and you can set a CSS selector to target a specific element in your theme.

== Screenshots ==

1. Bubbles shown above an article with hover tooltip.
2. Mobile tap popup showing price and details.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrade actions required.

== Arbitrary section ==

If you have questions or want to report a bug, please open an issue on the plugin repository or use the Support tab after uploading the plugin to WordPress.org.
