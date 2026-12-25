=== Performant Quantity Rules for WooCommerce ===
Tags: minimum quantity, maximum quantity, quantity step, woocommerce, wholesale
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Set a minimum, a maximum and a “sold in multiples of” quantity per product, variation or category, and have the cart and checkout enforce it.

== Description ==

Performant Quantity Rules for WooCommerce is in development and not yet released.

== Frequently Asked Questions ==

= What does a shopper see when a quantity is not allowed? =

The quantity is refused and a message names the product, the rule and what to choose instead. With a product called "Box of nails":

* Below the minimum: Box of nails has a minimum of 6. Please choose 6 or more.
* Above the maximum: Box of nails has a maximum of 50. Please choose 50 or fewer.
* Above the maximum, counting what is already in the cart: Box of nails has a maximum of 50 and your cart already has 40. You can add 10 more.
* When the cart already holds the maximum: Box of nails has a maximum of 50 and your cart already has 50, so no more can be added.
* Not a multiple of the pack size: Box of nails is sold in multiples of 6. Please choose 6 or 12.
* When only one of the nearest quantities is allowed: Box of nails is sold in multiples of 6. Please choose 6.

When stock is lower than the rule, the last units can still be bought, and the product page says "Only 4 left" ("Only 1 left" for the last one).

The messages are translatable. Developers can change any of them with the `perfqr_message` filter, which receives the text, its code (`minimum`, `maximum`, `maximum_in_cart`, `step` or `only_left`) and its context (the product and the numbers).

== Changelog ==

= 0.1.0 =
* In development.
* Quantity rules fields (minimum, maximum, multiple of) on products and variations.
* Needs WooCommerce 10.7 or newer. Without it, a notice shows on the Plugins screen and no rules are enforced. Deactivation keeps all data.
