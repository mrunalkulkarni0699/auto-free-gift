# Auto Free Gift for WooCommerce

A WooCommerce extension that automatically adds a configured free gift to the cart when an offer condition is met.

**Current plugin version:** 1.1.3

## Features

- Cart subtotal threshold offers.
- Offers triggered by selected products or total item quantity.
- Multiple offers with highest-tier or all-tier amount logic.
- Start and end dates for scheduled offers.
- Gift quantity locking and zero-price cart display.
- Cart progress and qualification messages.

## Requirements

- WordPress 5.8+
- PHP 7.4+
- WooCommerce 6.0+

## Installation

Install the plugin ZIP from **Plugins → Add New → Upload Plugin**, or copy this repository's contents into `wp-content/plugins/auto-free-gift/` and activate it.

## Development and testing

1. Use a local WordPress installation with WooCommerce.
2. Test each offer trigger, coupons, cart quantity changes, gift stock limits, scheduled dates, cart/checkout, and order metadata.
3. Test both classic cart/checkout and Cart/Checkout Blocks before claiming Blocks compatibility.
4. Run PHP syntax checks and the WordPress Plugin Check plugin before release.

## Support and contributions

Please open a GitHub issue with the WordPress, PHP, WooCommerce, theme, and reproduction details. Pull requests should include a clear description and testing notes.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
