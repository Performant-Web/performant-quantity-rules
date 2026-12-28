# SPEC: Performant Quantity Rules for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-quantity-rules-for-woocommerce` (free on WordPress.org when checked 2026-12-25; recheck before submission). The repository is `performant-quantity-rules` |
| Status | approved 2026-12-25 |
| Category | store-operations |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-quantity-rules.md` (figures of 2026-12-25), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfqr_` (meta, hooks, options); namespace `Performant\QuantityRules`; text domain `performant-quantity-rules-for-woocommerce` |

## 1. One-liner

Set a minimum, a maximum and a “sold in multiples of” quantity per product, variation or category, and have the cart and checkout enforce it.

(137 characters.)

## 2. The problem and who has it

A store that sells by the box, the pallet or the case (building products, wholesale, B2B) cannot let a shopper buy 7 of something sold in 6s, or 1 of something with a minimum of 10. WooCommerce has no setting for this. Without one, the store owner fixes the orders by hand, or phones the customer, or ships the wrong amount.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner or wholesaler | Make the shop sell only the quantities it can ship | A rule set in the product screen or on a category holds on every path to the order: product page, cart, both blocks, checkout |
| Shopper | Know why a quantity was refused and what to type instead | A plain message that names the rule; the quantity is never changed behind their back |
| Agency or developer | Add rules to a client's store without breaking the theme or the block cart | Server-side enforcement does not depend on the theme's quantity input; nothing loads on pages without a rule |

## 3. Evidence: the pains we fix

From the 1–2★ reviews of the plugins in §4 (review pages read 2026-12-25; titles only, no names) and from the plugin pages.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | It stops working after an update or on a block cart: "Not Work", "Does not work as expected", "Really Doesn't Work", "Another fail" | [reviews, 1★](https://wordpress.org/plugins/minmax-quantity-for-woocommerce/#reviews); [reviews of wc-min-max-quantities](https://wordpress.org/support/plugin/wc-min-max-quantities/reviews/?filter=1) | The Cart and Checkout blocks are enforced through WooCommerce's Store API as well as the classic hooks, and both are in the CI matrix against the current and previous WooCommerce (F5, F6) |
| P2 | It breaks on the owner's theme: "Wish I'd never updated! DOESN'T WORK AT ALL ON MY OLDER TEMPLATE" | [reviews of woocommerce-max-quantity](https://wordpress.org/support/plugin/woocommerce-max-quantity/reviews/?filter=1) | The rule is checked on the server when the item is added and when the cart changes, so a theme that replaces the quantity input can show a wrong field but never gets a wrong cart (Must never 1, F4, F7) |
| P3 | Variations and categories are missed: "Kind of works, for simple products"; "Does not work, does not edit categories" | [reviews of woocommerce-max-quantity](https://wordpress.org/support/plugin/woocommerce-max-quantity/reviews/?filter=2); [reviews of wc-min-max-quantities](https://wordpress.org/support/plugin/wc-min-max-quantities/reviews/?filter=1) | Rules on products, variations and categories, all free, with a stated order of precedence (F1 to F3) |
| P4 | A paid gate on the basic job: a review titled "Not free"; the leading plugin lists category limits among its paid features | [reviews of wc-min-max-quantities](https://wordpress.org/support/plugin/wc-min-max-quantities/reviews/?filter=1); [plugin page](https://wordpress.org/plugins/minmax-quantity-for-woocommerce/) | Minimum, maximum, step, variations and categories are all in the free plugin (§7) |
| P5 | Thin support: "No support ?" | [reviews of minmax-quantity-for-woocommerce](https://wordpress.org/support/plugin/minmax-quantity-for-woocommerce/reviews/?filter=1) | "Copy diagnostics" for support, and a check that names the rules that cannot be met (F8) |

## 4. Competitors and our angle

Read on 2026-12-25 from the WordPress.org plugin API and plugin pages; no plugin was installed.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Min and Max Quantity for WooCommerce](https://wordpress.org/plugins/minmax-quantity-for-woocommerce/) | 20,000+ | 2026-11-16 | 4.8/5 (219) | Free quantity limits for products, variations and the whole cart, and cost limits for the cart; message placeholders | Its page lists limits for categories, groups and attributes among the paid features; 7 one- and two-star reviews |
| [Min Max Control (step control)](https://wordpress.org/plugins/woo-min-max-quantity-step-control-single/) | 10,000+ | 2026-12-16 | 4.7/5 (79) | Minimum, maximum and step | Not read in detail (§15) |
| [Min Max Quantities (step control)](https://wordpress.org/plugins/wc-min-max-quantities/) | 10,000+ | 2026-12-14 | 4.8/5 (60) | Minimum, maximum and step | A review titled "Not free"; one says categories cannot be edited |
| [Min Max Step Quantity Limits Manager](https://wordpress.org/plugins/product-quantity-for-woocommerce/) | 3,000+ | 2026-12-22 | 4.9/5 (51) | Highly rated | Not read in detail (§15) |
| [Maximum, Minimum and Multiple Quantity](https://wordpress.org/plugins/woocommerce-max-quantity/) | 3,000+ | 2026-11-17 | 4.4/5 (36) | Minimum, maximum and multiple | Reviews say it fails on an older template and on variable products |
| [Minimum and Maximum Quantity](https://wordpress.org/plugins/min-and-max-quantity-for-woocommerce/) | 3,000+ | 2026-10-26 | 4.0/5 (16) | Minimum and maximum | 19% one- and two-star |

**Our angle in one sentence:** rules on products, variations and categories, all free, enforced on the server and in both cart blocks, that tell the shopper what happened and never change a quantity silently.

**Parity with the closest competitor's free version** (Min and Max Quantity for WooCommerce, page of 2026-12-25).

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Quantity limits for products | v0.1: minimum, maximum and step | F1 |
| Quantity limits for product variations | v0.1 | F2 |
| Quantity limits for products in the cart (a total across the cart) | later: v0.1 limits each line, not the cart total | §7 |
| Cost limits for the cart | not doing: this plugin limits quantities | §7 |
| `%remaining_value%` and `%excess_value%` in messages | v0.1: the messages name the rule and the nearest allowed quantity | F4 |
| *Listed as paid:* limits for categories | v0.1, free | F3 |
| *Listed as paid:* limits for groups of products and for attributes; infinite groups | later (groups) / not doing (attributes) | §7 |
| **v0.2:** their "products in the cart" limit | **v0.2:** a minimum and a maximum for the whole cart's quantity (not its cost) | F11 |
| **v0.2:** their groups of products | **v0.2: not yet.** Groups need a new kind of stored data, which waits for the owner's decision (see the pull request); the category total (F12) covers the common case | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Quantity Rules for WooCommerce |
| Tags (up to 5) | minimum quantity, maximum quantity, quantity step, woocommerce, wholesale |
| Other phrases for the readme | woocommerce minimum quantity; woocommerce quantity step; sell by the box; sell by the pallet; order in multiples |

How these were chosen: the competitors are named "Min Max Quantity"; the box and pallet use is how owners describe the need, so it goes in the readme. Search volumes were not measured (factory `research/METHOD.md`, known limits). `woocommerce` names a product we work with (NAMING rule 4).

## 6. Must never

On top of STANDARDS §1. Checked against §4: the closest competitor limits quantities and warns; none of these rules is stricter than that except rule 1, which is the point of the plugin.

1. **Let a rule be broken.** A quantity outside the rule never gets into the cart or the order from the storefront, whatever the theme's quantity input shows (F4 to F7). The one exception is rule 4.
2. **Change a cart quantity without telling the shopper.** An item below the minimum or off the step is refused with a message; a quantity is never rounded, raised or lowered by the plugin without a visible message naming the old and new quantity. The product page's quantity field starts at the minimum, which is a default, not a change (F4, F5).
3. **Leave a product unbuyable by a rule.** If a minimum or step cannot be met with the stock on hand, the editor warns the owner (F8) and the storefront falls back to what stock allows (rule 4).
4. **Block the last units.** When stock is lower than the minimum or the step, and backorders are off, the shopper may buy the remaining stock; the rule's minimum and step give way and the page says "Only N left" (F9).
5. **Touch an order it did not see.** Orders made in the admin, by REST outside the Store API and by other plugins' own order creation are not checked (§11).
6. **Load on a page without a rule.** No script, style or query of ours on a page that shows no product with a rule, no cart and no checkout (§10).
7. **Store personal data or call outside the site** (§13).

## 7. Scope

What v0.1 does, all of it free.

| Capability | In v0.1 |
| --- | --- |
| Minimum, maximum and "sold in multiples of" per product | yes (F1) |
| The same per variation, inheriting the product's | yes (F2) |
| The same per product category | yes (F3) |
| Enforced on the product page input, add to cart, cart update, the classic cart and checkout, and the Cart and Checkout blocks | yes (F4 to F7) |
| A plain message for each refusal | yes (F4) |
| An editor warning for rules that cannot be met, and a Site Health test listing them | yes (F8) |
| Stock overrides the rule for the last units | yes (F9) |
| A function and filters other plugins can use, including the step as a pack size | yes (§9) |
| Copy diagnostics | yes (F8) |

**Not doing (v1), and why:**
- **A limit on the whole cart** (total quantity or total cost): different job, and the largest source of surprises. Later, once per-line rules are proven.
- **A category rule that sums several products** (for example "at least 10 from this category in all"): v0.1 applies a category rule to each product line separately (F3). Later.
- **A rule per user role or customer:** later.
- **Rules on attributes or on groups of products:** later.
- **Changing quantities in orders made in the admin:** the owner is trusted there (§11).
- **A settings page:** every setting lives on the product or the category; messages change through filters (design-guidance 13).
- **Editable message text on a screen:** the messages are translatable and filterable.
- **Decimal quantities:** WooCommerce's own cart works in whole numbers unless another plugin changes it; v0.1 rules are whole numbers.

**What v0.2 adds** (all free; each line is marked **v0.2**; nothing above changes):

| Capability | In v0.2 |
| --- | --- |
| **v0.2:** A minimum and a maximum for the quantity of the whole cart (the "limit on the whole cart" above, quantity only) | yes (F11) |
| **v0.2:** A minimum and a maximum for the total quantity of a category's products in the cart (the "category rule that sums several products" above) | yes (F12) |
| **v0.2:** A rule per user role, on a product or a category (the "rule per user role" above) | yes (F13) |

**v0.2, still not doing:**
- **A limit on the cart's cost:** stays "not doing" (§4).
- **Rules on attributes:** stays "not doing" (§4).
- **Groups of products:** still later. A group is a new kind of stored data that uninstall would have to delete; it waits for the owner (pull request, "Decisions for Mike").
- **A rule per individual customer:** a role is read from the signed-in user when needed and nothing about the person is stored; a per-customer rule would store who the customer is.

## 8. User flows and acceptance criteria

1. **F1 Set a rule on a product.** Product data → "Quantity rules" fields: minimum, maximum, multiple of. Blank means no rule for that field.
   - [x] Given a simple product, when the owner saves minimum 6, maximum 60, multiple of 6, then the values are stored and the product page shows a quantity field starting at 6 with step 6 and maximum 60.
   - [x] Given the owner types a minimum of 0, a negative number, text or a decimal, when saving, then the value is rejected with a message and nothing is stored.
   - [x] Given a minimum of 10 and a maximum of 5, when saving, then the owner is warned (F8) and the fields are kept as typed.
   - [x] Given a user without `edit_products`, when posting the fields, then nothing is saved (nonce and capability).
2. **F2 Set a rule on a variation.** Each variation has the same three fields, blank by default.
   - [x] Given a product rule of minimum 6 and a variation with minimum 12, when the shopper picks that variation, then the quantity field shows minimum 12, and the other variations still show 6.
   - [x] Given a variation field is blank, when the shopper picks it, then it inherits the product's value for that field, field by field.
   - [x] Given a variable product, when two variations of it are in the cart, then each line is checked on its own, and the product's total across variations is not limited (§7).
3. **F3 Set a rule on a category.** The category screen has the same three fields. Precedence for each field: the variation, then the product, then its categories. With several categories, the highest minimum, the lowest maximum, and the least common multiple of the steps apply.
   - [x] Given a category minimum of 4 and a product in it with no minimum, when added to the cart with 3, then it is refused; with 4 it is accepted.
   - [x] Given a product minimum of 2 in that category, when added with 2, then it is accepted: the product's own value wins over the category's.
   - [x] Given a product in two categories with steps 4 and 6, then the step is 12.
   - [x] Given a child category with no rule, then it inherits its parent's rule (nearest ancestor with a value).
4. **F4 Product page and add to cart.** A rule is checked in the page's input and again on the server.
   - [x] Given a minimum of 6, when the page loads, then the quantity field's value, `min`, `max` and `step` attributes match the rule.
   - [x] Given a theme that replaces the field, or a request made without the field, when adding 4 of a product with minimum 6, then the add is refused, the cart is unchanged, and the message says "<Product> has a minimum of 6. Please choose 6 or more." (the exact words are final in the first PR and kept in the readme and FAQ).
   - [x] Given a step of 6, when adding 8, then the message names the nearest allowed quantities, 6 and 12.
   - [x] Given 40 of a product with maximum 50 in the cart, when adding 20, then the add is refused with the message naming how many more may be added (10), and the cart is unchanged.
   - [x] Given add to cart by AJAX on the shop or category page, when the quantity is refused, then the shopper sees the message in the usual WooCommerce notice area, and no item is added.
5. **F5 Cart page (classic and block).** Quantity changes in the cart.
   - [x] Given a cart line of 12 with step 6, when the shopper sets 10 on the classic cart, then the update is refused with a message and the line stays at 12.
   - [x] Given the Cart block, when the shopper uses the quantity selector, then it uses the rule's minimum, maximum and step (from the Store API), and a request made directly to the Store API with a bad quantity gets an error and the cart is unchanged.
   - [x] Given a rule is changed by the owner while a shopper's cart holds a quantity that no longer fits, when the shopper opens the cart or checkout, then the line is flagged with a message, checkout is blocked, and the quantity is not changed (Must never 2).
6. **F6 Checkout.** The last check before an order exists.
   - [x] Given the classic checkout, when the cart holds a quantity that breaks a rule, then the order is not created, and the message names the line.
   - [x] Given the Checkout block, when the cart holds a quantity that breaks a rule, then the Store API refuses the order with an error that names the line.
   - [x] Given an order made in the admin with any quantity, then it is created (§11).
7. **F7 Themes and builders that replace the quantity input.** Server rules do not depend on the input.
   - [x] Given a test theme that prints its own quantity field without our attributes, when adding an invalid quantity, then F4's refusal applies.
   - [x] Given a page with a rule product and a theme field, then a small script sets `min`, `max` and `step` on that field only on pages with a rule product, and the page works without it (§10).
   - [ ] Given a block theme and a classic theme, both in the CI matrix, then F4 to F6 pass on each.
8. **F8 Editor warning, Site Health and diagnostics.**
   - [x] Given a minimum above the product's stock with backorders off, when the owner saves, then a warning appears in the editor: "The minimum is higher than the stock, so the stock decides (F9)."
   - [x] Given a maximum below the minimum, or a minimum that no multiple of the step can satisfy inside the maximum (minimum 10, maximum 11, step 6), then the warning names the field.
   - [x] Given any such product, then the Site Health test "Quantity rules that cannot be met" lists it, with a link to its editor.
   - [x] Given no such product, then the test passes.
   - [x] Given the owner chooses "Copy diagnostics" in the Site Health info section, then the text holds the plugin, WooCommerce and theme versions and the number of rules, and no product names.
9. **F9 Stock wins for the last units.**
   - [x] Given a minimum of 6, 4 in stock and backorders off, when the shopper opens the product, then the page says "Only 4 left" and allows 1 to 4.
   - [x] Given a step of 6 and 4 in stock, then 1 to 4 are allowed.
   - [x] Given a minimum of 6 and 4 in stock with backorders on, then the rule applies: 6 or more.
   - [x] Given the shopper's cart already holds 3 of 4 in stock, then 1 more is allowed.
10. **F10 A calculator reads the step.** (Developer feature.)
    - [x] Given `perfqr_get_rules( $product )`, then it returns `min`, `max` and `step` as integers or null, after precedence and before stock.
    - [ ] Given Quantity Calculator is active, then its "sold in multiples of" defaults to this step for products that have one (tested in the calculator's repo).

11. **F11 Limit the whole cart (v0.2).** A minimum and a maximum for the total quantity of all lines in the cart, set in WooCommerce → Settings → Products → General, under "Quantity rules" (the same block as §14). Blank means no limit.
    - [ ] Given a cart maximum of 20 and a cart holding 18, when the shopper adds 5, then the add is refused with "Your cart can hold 20 items; you can add 2 more." and the cart is unchanged (also by AJAX and the Store API).
    - [ ] Given a cart minimum of 12 and a cart holding 8, when the shopper opens the cart or checkout, then the cart shows "Your cart needs at least 12 items; add 4 more." and checkout is blocked. Adding to the cart is never refused because of the minimum, and no quantity is changed (Must never 2).
    - [ ] Given a cart minimum and every item in the cart is already at the stock available, then the minimum still applies, because the shopper can add other products; the message says how many more are needed (§15 item 6).
    - **Empty:** no cart limit set, then nothing changes and no query is made. An empty cart is not flagged by the minimum.
    - **Error:** a minimum higher than the maximum, a zero, a negative number, text or a decimal is rejected on save with a message, and the old value stays.
    - **Permission:** the fields save only with a nonce and `manage_woocommerce`; without it nothing is saved.
12. **F12 Limit a category's total (v0.2).** The category screen gets two more fields: "Total minimum" and "Total maximum", the quantity across all products of that category (and its child categories) in the cart. F3's per-line fields are unchanged.
    - [ ] Given a category total maximum of 10 with 6 in the cart from product A, when the shopper adds 5 of product B in that category, then the add is refused with a message naming the category and "you can add 4 more", and the cart is unchanged.
    - [ ] Given a category total minimum of 10 with 6 in the cart, when the shopper opens the cart or checkout, then the line group is flagged, "Add 4 more from <Category>.", checkout is blocked and no quantity is changed. The add to cart is not refused for the minimum.
    - [ ] Given a product in two categories that each have a total, then it counts toward both; both are checked.
    - [ ] Given a child category with no total, then it counts toward its nearest ancestor's total (as in F3).
    - **Empty:** a category with blank totals adds no check. A cart with no product from the category is not flagged by the minimum.
    - **Error:** a total minimum above the total maximum, or a bad value, is rejected on save as in F1.
    - **Permission:** saved only with a nonce and `manage_product_terms`.
13. **F13 A rule per user role (v0.2).** Product data and the category screen get a "Rules for roles" table: a row per role with minimum, maximum and multiple of. A guest is the role "guest" (the visitor is not logged in).
    - [ ] Given a product with minimum 6 and a row "wholesale_customer: minimum 24", when a shopper with that role adds 12, then it is refused with "…a minimum of 24…"; for a customer with no row, 6 is accepted.
    - [ ] Given a user with two roles that both have rows, then the highest minimum, the lowest maximum and the least common multiple of the steps apply (as in F3).
    - [ ] Given a role row with a blank field, then that field falls back to the same level's general value, then to F3's order (variation, product, categories); a role row never makes the page ignore the general rule for another field.
    - [ ] Given a page cache that serves a product page built for another role, when the shopper adds a quantity, then the server applies the shopper's own role rules (Must never 1).
    - **Empty:** no role rows means the rule is exactly as in v0.1; the table starts with no rows.
    - **Error:** an unknown role, a duplicate role, or a bad value is rejected on save with a message and nothing in the table is changed.
    - **Permission:** saved only with a nonce and `edit_products` (products) or `manage_product_terms` (categories).

## 9. Design

**Components** (one job each):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Rules\Store` | Reads and writes the rule fields (post meta on products and variations, term meta on categories) | WordPress |
| 2 | `Rules\Resolver` | Works out the effective rule for a product or variation: precedence, categories, ancestors | 1 |
| 3 | `Rules\StockLimit` | Applies stock and backorders to the rule (F9) | 2 |
| 4 | `Admin\ProductFields` | The product and variation fields, saved with nonce and capability | 1 |
| 5 | `Admin\CategoryFields` | The category fields | 1 |
| 6 | `Admin\RuleChecker` | Finds rules that cannot be met; the editor warning and the Site Health test | 2, 3 |
| 7 | `Storefront\InputArgs` | Fills `woocommerce_quantity_input_args` and the variation data with the rule | 2, 3 |
| 8 | `Storefront\AddToCart` | Validates a new item on add to cart, including AJAX | 2, 3, 11 |
| 9 | `Storefront\CartCheck` | Validates cart updates and the cart and checkout as a whole; blocks checkout | 2, 3, 11 |
| 10 | `Blocks\StoreApiLimits` | Sets limits for the Cart and Checkout blocks and validates items through the Store API | 2, 3, 11 |
| 11 | `Messages` | The refusal and notice texts, filterable | WordPress |
| 12 | `Storefront\FieldFixer` | A small script that sets attributes on a theme's own quantity field, only on pages with a rule | 7 |
| 13 | `Api` | `perfqr_get_rules()` and the filters in §9 below | 2 |
| 14 | `Lifecycle` | Requirement check, activation, uninstall, diagnostics | WordPress |
| 15 | `Rules\RoleRules` (**v0.2**) | Reads the role rows of a product or category and picks the ones for the current user's roles | 1 |
| 16 | `Rules\TotalLimits` (**v0.2**) | Adds up the cart and each category's quantity; works out what may still be added and what is missing (F11, F12). `AddToCart`, `CartCheck` and `StoreApiLimits` call it | 1, 2, 3 |
| 17 | `Admin\RoleFields` (**v0.2**) | The "Rules for roles" table on products and categories | 1, 15 |
| 18 | `Admin\TotalFields` (**v0.2**) | The cart limit fields in the WooCommerce settings block and the category total fields | 1 |

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Product and variation minimum, maximum, multiple of | post meta `_perfqr_min`, `_perfqr_max`, `_perfqr_step` | blank | Yes, unless "Keep data" is ticked |
| Category minimum, maximum, multiple of | term meta `perfqr_min`, `perfqr_max`, `perfqr_step` | blank | Yes, unless "Keep data" is ticked |
| Keep data on uninstall | option `perfqr_keep_data` | off | Yes |
| **v0.2:** Cart minimum and maximum | options `perfqr_cart_min`, `perfqr_cart_max` (not autoloaded) | blank | Yes, unless "Keep data" is ticked |
| **v0.2:** Category total minimum and maximum | term meta `perfqr_total_min`, `perfqr_total_max` | blank | Yes, unless "Keep data" is ticked |
| **v0.2:** Role rows | post meta `_perfqr_roles` and term meta `perfqr_roles` (a list of role, minimum, maximum, step) | none | Yes, unless "Keep data" is ticked |

No custom tables, no transients, no cron.

**v0.2:** still no custom tables, transients or cron. Every new key starts with `_perfqr_` or `perfqr_`, so the uninstall that removes "all rule meta and options" (§14) covers them without a change to it.

**Hooks and REST:** no REST routes of ours. WooCommerce hooks to verify against the current release before use (§15 item 1): `woocommerce_quantity_input_args`, `woocommerce_available_variation`, `woocommerce_add_to_cart_validation`, `woocommerce_update_cart_validation`, `woocommerce_check_cart_items`. Store API filters, read from WooCommerce's `QuantityLimits` class (trunk, 2026-12-25): `woocommerce_store_api_product_quantity_minimum`, `woocommerce_store_api_product_quantity_maximum`, `woocommerce_store_api_product_quantity_multiple_of`, `woocommerce_store_api_product_quantity_editable` and `woocommerce_store_api_cart_item_quantity_validation` (return a `WP_Error` to refuse). Each filter receives the value, the product and the cart item.

For developers: function `perfqr_get_rules( $product )`; filters `perfqr_rules` (the rule array, per product), `perfqr_message` (a text, with its code and context). The step is documented as the pack size for Quantity Calculator.

**v0.2 hooks:** filter `perfqr_cart_limits` (the cart minimum and maximum), filter `perfqr_user_roles` (the roles used for F13, default the signed-in user's roles, or `guest`). `perfqr_get_rules()` gains an optional second argument, the user, defaulting to the current one; its result for a user with no role rows is unchanged.

**Admin UI:** one "Quantity rules" group in the General tab of Product data (simple products) and in each variation; three fields on the category add and edit screens; a notice in the editor; one Site Health test. No menu item, no settings page, no notice outside these screens.

**v0.2 admin UI:** the cart limit fields in the existing "Quantity rules" block of WooCommerce → Settings → Products → General; two total fields and a "Rules for roles" table on the category screens; the same table in Product data. Still no menu item and no settings page of our own.

**Component → flows map** (QUALITY.md §8, item 6):

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Rules/Store`, `src/Rules/Resolver` | F1, F2, F3, F10 | administrator, shop_manager |
| `src/Rules/StockLimit` | F9 | customer (guest) |
| `src/Admin/ProductFields`, `src/Admin/CategoryFields` | F1, F2, F3 | administrator, shop_manager |
| `src/Admin/RuleChecker` | F8 | administrator, shop_manager |
| `src/Storefront/InputArgs`, `src/Storefront/FieldFixer` | F4, F7 | guest, customer |
| `src/Storefront/AddToCart` | F4, F7 | guest, customer |
| `src/Storefront/CartCheck` | F5, F6 | guest, customer |
| `src/Blocks/StoreApiLimits` | F5, F6 | guest, customer |
| `src/Messages` | F4, F5, F6 | guest, customer |
| `src/Api` | F10 | developer |
| `src/Lifecycle` | F8, §14 | administrator |
| `src/Rules/RoleRules`, `src/Admin/RoleFields` (**v0.2**) | F13 | administrator, shop_manager; shopper by role |
| `src/Rules/TotalLimits` (**v0.2**) | F11, F12 | guest, customer |
| `src/Admin/TotalFields` (**v0.2**) | F11, F12 | administrator, shop_manager |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no rule product, cart or checkout (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Product page with a rule | ≤ +2 queries (category rules, cold cache), +0 with a persistent object cache; the script is under 2 KB and loads only here | a test counting queries |
| Add to cart, cart update, checkout | ≤ +3 queries per cart line (cold cache) and ≤ +20 ms for a cart of 20 lines; no more than one lookup per product per request | a test on that request; time judged nightly |
| Product, variation or category save | ≤ +2 queries | a test on the save |
| Our admin screens | no screen of our own; the product fields add ≤ +1 query to the product editor | a test |
| Background work | none | |
| **v0.2:** Cart and checkout with totals or role rows | no extra query beyond the v0.1 budget: the totals are added up from lines already loaded, the cart options are read once and only on cart, checkout and add to cart, and role rows come with the product and category meta already read; ≤ +1 ms for a cart of 20 lines | a test counting queries; time judged nightly |
| **v0.2:** Product page | ≤ +0 queries over v0.1 (role rows are in the meta already read); the script stays under 2 KB | a test counting queries |
| **v0.2:** A page with no rule product, cart or checkout | still +0 queries and 0 bytes: the cart options are not autoloaded | `FrontendBudgetTest` |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: WooCommerce, a classic theme and a block theme, Elementor and a page cache. A cache plugin that serves a product page from cache works, because the rule is also checked on the server.
- Multisite: supported per site; network activation behaves as activation on each site.
- Block editor, classic editor: the product editor is WooCommerce's; the Cart and Checkout blocks and the classic cart and checkout shortcodes are all supported. Shortcodes and widgets of our own: none.
- WooCommerce: HPOS and the block checkout are declared compatible. Stock is read through the product object.
- **Where rules do not apply:** orders created in the admin, orders created by REST outside the Store API, imports, subscription renewals and other plugins that create orders in code. Rules apply to the storefront only. This is stated in the readme and the FAQ.
- Other quantity plugins: if another plugin also sets limits, the stricter value shows on the page; we do not remove its limits.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F5, F6 | Playwright `block-cart.spec`, `block-checkout.spec`; PHPUnit `StoreApiLimitsTest` | Cart and Checkout blocks show and enforce the rule; a direct Store API request with a bad quantity is refused and leaves the cart unchanged |
| P2, F7 | Playwright `theme-replaces-input.spec` with a fixture theme | Invalid quantities are refused though the field has no attributes |
| P3, F2, F3 | PHPUnit `ResolverTest` | Precedence variation, product, category, ancestor; several categories give highest minimum, lowest maximum, LCM step |
| P4 | PHPUnit `NoPaidGateTest` | Category and variation rules work with no key or account |
| P5, F8 | PHPUnit `RuleCheckerTest`, `DiagnosticsTest`; Playwright `site-health.spec` | Unmeetable rules are listed; diagnostics hold no product names |
| F1 | PHPUnit `ProductFieldsTest` | Valid values saved; bad values rejected; no save without nonce or capability |
| F4 | PHPUnit `AddToCartTest`; Playwright `add-to-cart.spec` (page and AJAX) | Refusal, message and unchanged cart for minimum, maximum, step and quantity already in the cart |
| F5 | Playwright `classic-cart.spec` | Update refused; changed rule flags the line and blocks checkout without changing the quantity |
| F6 | Playwright `classic-checkout.spec`; admin order test | No order from the storefront breaks a rule; an admin order is created |
| F9 | PHPUnit `StockLimitTest` | Stock below minimum or step lets the last units be bought; backorders on keep the rule |
| F10 | PHPUnit `ApiTest` | `perfqr_get_rules()` returns the rule before stock |
| Must never 2 | PHPUnit `NoSilentChangeTest` | Across every path, a cart quantity before and after a refused action is equal |
| Must never 6 | PHPUnit `FrontendBudgetTest` | A page with no rule product loads no asset and makes no extra query |
| §14 | PHPUnit `LifecycleTest` | Deactivate keeps data; uninstall removes it, or keeps it with the box ticked |
| F11 (**v0.2**) | PHPUnit `CartLimitTest`; Playwright `cart-limit.spec` (classic and block) | Maximum refuses an add by page, AJAX and Store API; minimum flags the cart and blocks checkout, never refuses an add and never changes a quantity; bad values are rejected; no save without nonce and `manage_woocommerce` |
| F12 (**v0.2**) | PHPUnit `CategoryTotalTest` | Totals add up across products and child categories; a product in two categories counts toward both; minimum and maximum behave as F11; permission and bad values |
| F13 (**v0.2**) | PHPUnit `RoleRulesTest`; Playwright `role-rules.spec` | Role rows replace the field for that role only; several roles combine as F3; unknown or duplicate roles rejected; a guest gets the "guest" row; a cached page does not change what the server enforces |
| Must never 2 (**v0.2**) | PHPUnit `NoSilentChangeTest` (extended) | The new totals and role paths leave cart quantities equal before and after a refusal |
| Must never 3 and 4 (**v0.2**) | PHPUnit `StockLimitTest` (extended) | A role's rule still gives way to stock for the last units |

Edge cases to test: a variable product with the rule only on one variation; a product with no stock management; a product sold individually; a variation with a blank rule under a product rule; a category rule changed after the product is in a cart; two categories with steps 4 and 6; a minimum of 1 and a step of 1 (no effect); a rule with a maximum lower than the stock; a guest and a logged-in customer; a multisite subsite; a product with a rule from another plugin too; WooCommerce deactivated (a notice on the Plugins screen, no fatal error); a very large maximum.

**v0.2 edge cases:** a cart total maximum lower than one product's own minimum; a product in a category and its child with both totals; a user with no role; a user whose role is removed after the rule was saved; a cart minimum with only products sold individually; a role rule on a variation's product with a blank variation.

## 13. Privacy, security and outside connections

- **External requests:** none. No telemetry.
- **Personal data:** none stored. Cart quantities stay in WooCommerce's own session. No exporter or eraser is needed.
- **Security:** fields saved only with a nonce and `edit_product` for a product or variation (`manage_product_terms` for categories); values cast to whole numbers; messages escaped on output; the cart check runs before WooCommerce touches the cart.
- **v0.2:** the user's roles are read when a rule is worked out and are not stored, logged or sent. The role rows hold role names only. Cart limits and totals are computed from the cart in the request; nothing new is kept for a shopper. Settings save only with a nonce and the capability named in F11 to F13; role names are checked against the site's registered roles.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** a requirement check that shows a notice on the Plugins screen, and does nothing else, when WooCommerce is missing or too old. Rules are blank until set.
- **Upgrade:** meta keys never change name; a later version adds, never renames. No upgrade is needed from 0.1.
- **Deactivate:** keeps all data; the rules stop being enforced.
- **Uninstall:** removes all rule meta and options on every site, unless that site ticked "Keep data on uninstall"; products and orders are never touched. The tick box ("Keep quantity rules when the plugin is deleted", unticked by default) is in WooCommerce → Settings → Products → General, under "Quantity rules", added by `Lifecycle` (§15 item 3, provisional until the release gate).
- **v0.2:** the new keys of §9 follow the same rules (kept or removed together with the v0.1 keys); no new uninstall step is added.

## 15. Open questions

1. The developer verifies each classic hook in §9 against the current WooCommerce release, and which of them an AJAX add to cart on a shop page passes through. Resolved by the developer, in the first PR, with a test per hook.
2. WooCommerce core has no setting for minimum, maximum or step: `woocommerce_quantity_input_args` and the Store API filters are the extension points, and stock sets the maximum (read from `QuantityLimits`, 2026-12-25). The developer confirms no newer core feature (a native Cart block rule) exists in the release being built against.
3. Where the "Keep data on uninstall" box lives with no settings page. Provisionally resolved (#39): WooCommerce → Settings → Products → General, a "Quantity rules" block with one checkbox; Mike reviews it at the release gate.
4. Whether the Cart block's quantity selector shows the message from the Store API error or a generic one. The developer checks on the current release and records the result in the readme.
5. Exact behaviour with a theme that replaces the add-to-cart form entirely (a builder's own widget). The developer lists the builders tested in the compatibility section of the readme.
6. **v0.2:** whether a cart minimum should give way when the whole catalogue cannot reach it (for example a cart minimum of 12 and fewer than 12 items in stock in the shop). v0.2 does not handle it; the minimum applies and the owner is trusted to set a reachable number. Recommendation: leave it so, and add a Site Health line later if owners report it.
7. **v0.2:** whether role rules should be offered on variations too. v0.2 stores them on products and categories; a variation takes its product's role row. Recommendation: wait for the first users' feedback.

## 16. Sources

- Factory `research/performant-quantity-rules.md`: plugin API `query_plugins` and `plugin_information` data and the review pages (`/support/plugin/<slug>/reviews/?filter=1` and `filter=2`), 2026-12-25.
- [Min and Max Quantity for WooCommerce](https://wordpress.org/plugins/minmax-quantity-for-woocommerce/): feature lists, version 3.3, 20,000+ installs, 2026-11-16, read 2026-12-25.
- WooCommerce source, [`StoreApi/Utilities/QuantityLimits.php`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/src/StoreApi/Utilities/QuantityLimits.php) and [`CartItemSchema.php`](https://github.com/woocommerce/woocommerce/blob/trunk/plugins/woocommerce/src/StoreApi/Schemas/V1/CartItemSchema.php), trunk, read 2026-12-25.
