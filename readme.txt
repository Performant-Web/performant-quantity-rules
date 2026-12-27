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

The messages are translatable. Developers can change any of them with the `perfqr_message` filter, which receives the text, its code (`minimum`, `maximum`, `maximum_in_cart`, `step`, `only_left`, `cart_max`, `cart_min`, `category_max` or `category_min`) and its context (the product and the numbers).

= Do the rules work with the Cart and Checkout blocks? =

Yes. The quantity selector in the Cart block steps by the rule and stops at the minimum and maximum. When a rule changes and a line in the cart no longer fits, the Cart and Checkout blocks show our message for that line, keep the quantity as it is and do not let the order be placed. A request sent straight to the Store API with a quantity off the rule is refused with an error code starting `perfqr_` and the cart is left unchanged.

= Does it work with my theme, page builder or cache? =

Yes. The rule is checked on the server when an item is added to the cart and when the cart or checkout changes. A theme, page builder or cached page that shows its own quantity field can show the wrong limits, but it can never put a wrong quantity in the cart.

Our checks run against a block theme (Twenty Twenty-Five), a classic theme, and a theme that prints its own quantity field. On product pages with a rule, a small script sets the minimum, maximum and step on such a field.

Page caches work for the same reason: the check runs on the server, so a cached product page cannot add a quantity the rule refuses.

If another quantity plugin also sets limits, the stricter limit is shown and we do not remove its limits.

Page builders: the server check applies to any builder's add-to-cart button. We have not yet tested a specific page builder, so this entry names none.

= Where do the rules not apply? =

Rules apply to the storefront: the product page, the cart, the checkout and the Cart and Checkout blocks. Orders created in the admin, orders created through the REST API outside the Store API, imports, subscription renewals and orders other plugins create in code are not checked, so the store can always make an order by hand.

= What happens to my rules when I delete the plugin? =

Deactivating keeps everything. Deleting the plugin removes the minimum, maximum and multiple-of values from products, variations and categories, the cart minimum and maximum, and the plugin's settings, on every site of a network. To keep them, tick "Keep quantity rules when the plugin is deleted" in WooCommerce > Settings > Products before deleting; on a network, each site has its own box. Products, categories and orders are never deleted or changed.

= Can other plugins read the rules? =

Yes. Call `perfqr_get_rules( $product )` with a product or variation object, or with its id. Check first with `function_exists( 'perfqr_get_rules' )`, because the function exists only when WooCommerce is active. It returns an array with `min`, `max` and `step`, each a whole number or null (no rule). The rule is the one that applies after the variation, product and category precedence, before stock is considered.

`step` is the pack size: the quantity a product is "sold in multiples of". A quantity calculator can use it as its increment. Two filters change what the function sees: `perfqr_rules` receives the rule array for a product, and `perfqr_message` receives the text of a message with its code and context. The `perfqr_cart_limits` filter receives the cart minimum and maximum, as an array with `min` and `max`.

== Changelog ==

= 0.2.0 =
* In development.
* Category total minimum and maximum: two fields, "Total minimum" and "Total maximum", on the product category screens. They count every product in the category and its subcategories together in one cart; a product in several categories counts toward each. A zero, a negative number, text, a decimal, or a minimum above the maximum is refused with a message and neither value changes; blank means no limit. The cart and checkout use them in a later step. Uninstall removes them unless "Keep quantity rules" is ticked.
* Cart minimum and maximum quantity: two fields in WooCommerce > Settings > Products, under "Quantity rules". A zero, a negative number, text, a decimal, or a minimum above the maximum is refused with a message and the old value stays; blank means no limit. The cart and checkout use them in a later step. Uninstall removes them unless "Keep quantity rules" is ticked.
* Rules for roles: a table on the product's General tab and on the category screens sets a minimum, maximum and multiple of for one role, or for guests. Unknown or repeated roles and bad values are refused with a message, and nothing in the table changes. Uninstall removes the rows with the other rules unless "Keep quantity rules" is ticked.

= 0.1.0 =
* In development.
* Uninstall removes the quantity rules and the plugin's setting on every site, unless "Keep quantity rules when the plugin is deleted" is ticked in WooCommerce > Settings > Products. Products, categories and orders are never touched.
* Cart and Checkout blocks: quantities off the rule are refused in the Store API, with our message.
* Quantity rules fields (minimum, maximum, multiple of) on products and variations.
* Needs WooCommerce 10.7 or newer. Without it, a notice shows on the Plugins screen and no rules are enforced. Deactivation keeps all data.
* Tools > Site Health > Info has a Performant Quantity Rules section for support: plugin, WooCommerce and theme versions, counts of rules, rules that cannot be met, and the keep-data setting. No product or category names.
* A theme that replaces the quantity field still gets the rule: a small script sets its minimum, maximum and step on product pages that have a rule, and nowhere else.
