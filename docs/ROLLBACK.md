# Rolling back Performant Quantity Rules for WooCommerce

## Going back to the previous zip

1. Get the zip of the version you want from the plugin's GitHub releases (or the WordPress.org archive, once the plugin is listed there).
2. In WordPress, go to Plugins > Add New Plugin > Upload Plugin, choose the zip and install it, then choose "Replace current with uploaded".
3. Check Plugins and Tools > Site Health > Info > Performant Quantity Rules: the plugin version must be the one you installed.

Version 0.1.0 is the first release, so there is no earlier zip. To remove it, deactivate and delete it (see "What deleting removes" below).

Data written by a newer version is kept by an older one. Meta keys never change name between versions, and a version adds keys rather than renaming them. Going from 0.2.0 back to 0.1.0 therefore keeps every product and category rule, but the cart minimum and maximum, the category totals and the rules for roles stop being enforced: 0.1.0 does not read them. Their data stays in the database, and works again if you install 0.2.0 later.

## What the plugin stores

Everything the plugin stores is listed here. There are no custom tables, no files written, no scheduled events and no requests to other sites.

| Where | Keys | Written when |
| --- | --- | --- |
| Options | `perfqr_keep_data` (yes or no) | Saved from the "Keep quantity rules" box |
| Options | `perfqr_cart_min`, `perfqr_cart_max` | The cart limits are saved (not autoloaded); blank deletes them |
| Post meta on products and variations | `_perfqr_min`, `_perfqr_max`, `_perfqr_step`, `_perfqr_roles` | A rule or a role row is saved on the product or variation |
| Term meta on product categories | `perfqr_min`, `perfqr_max`, `perfqr_step`, `perfqr_roles`, `perfqr_total_min`, `perfqr_total_max` | A rule, a role row or a category total is saved on the category |
| Transients | a notice for the admin who saved a bad category value | Only after such a save; it expires after one minute |

Nothing is stored for a shopper. Cart quantities stay in WooCommerce's own session.

## What deactivating does

Deactivating stops the plugin loading. Its rules are no longer enforced: the cart, the Cart and Checkout blocks and the product pages accept any quantity WooCommerce allows. No data is deleted, and nothing is scheduled or cleared, so reactivating restores every rule as it was.

## What deleting removes

Deleting the plugin runs `uninstall.php`, which calls `Lifecycle::uninstall()`. On each site of a network (or the one site), unless that site has ticked "Keep quantity rules when the plugin is deleted" in WooCommerce > Settings > Products:

- the post meta keys above, on every product and variation;
- the term meta keys above, on every product category;
- the options `perfqr_keep_data`, `perfqr_cart_min` and `perfqr_cart_max`.

If the box is ticked, nothing is removed on that site. Products, categories, orders and order data are never deleted, and no order is changed. The removal runs without loading the rest of the plugin.

To keep the rules through a delete-and-reinstall, tick the box first, then delete the plugin.
