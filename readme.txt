/*
Plugin Name: Auto Free Gift for WooCommerce
Description: Automatically adds a free gift to the cart.
Version: 1.1.3
Author: Mrunal Kulkarni
*/

=== Auto Free Gift for WooCommerce ===
Tags: woocommerce, free gift, gift, cart, promotion
Requires at least: 5.8
Requires PHP: 7.4
Tested up to: 6.9
Stable tag: 1.1.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatically add a free gift to the WooCommerce cart when configured offer conditions are met.

== Description ==

Auto Free Gift for WooCommerce helps store owners create automatic gift offers. A gift can be added to the cart when a customer reaches a cart amount, buys selected products, or buys a minimum number of items.

Features in this release:

* Configure multiple gift offers.
* Choose cart amount, selected-product, or item-quantity conditions.
* Choose whether to grant the highest reached amount offer or every reached amount offer.
* Schedule offers with start and end dates.
* Set the gift product and gift quantity for each offer.
* Display cart progress and gift confirmation messages.
* Mark gift items in the cart and order line item metadata.

WooCommerce must be installed and active. Please test the plugin with your theme, payment, tax, coupon, and checkout setup before using it on a live store.

== Installation ==

1. Upload the `auto-free-gift` folder to the `/wp-content/plugins/` directory, or install the ZIP through Plugins > Add New > Upload Plugin.
2. Activate **Auto Free Gift for WooCommerce**.
3. Open WooCommerce > Free Gift.
4. Add an offer, select its condition, choose the gift product and quantity, then save.

== Frequently Asked Questions ==

= Which products can be used as gifts? =

Choose a published WooCommerce product or variation that is purchasable and in stock. The plugin sets the gift line price to zero while it is treated as a gift.

= Can I schedule an offer? =

Yes. Set a start date, end date, or both. Leave both empty for an offer without a date window.

= Can I create more than one offer? =

Yes. You can create multiple offers and choose how amount-based tiers are applied.

= Does the gift count toward the offer threshold? =

The plugin excludes lines marked as gifts from its item-count and qualifying-product checks. Gift pricing is set to zero.

== Requirements ==

* WordPress 5.8 or later.
* PHP 7.4 or later.
* WooCommerce 6.0 or later (declared in the plugin header).

== Changelog ==

= 1.1.3 =
* Validate scheduled dates as real calendar dates.
* Removed unverified WooCommerce HPOS and Cart/Checkout Blocks compatibility declarations pending dedicated testing.

= 1.1.2 =
* Existing plugin functionality.
