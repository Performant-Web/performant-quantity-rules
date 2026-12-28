import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useTheme, type LabUrls } from './utils/lab';
import { testsCli } from './utils/debug-log';

/*
 * Accuracy (QUALITY §9, #120): what the screens say about the site, compared with WooCommerce's or
 * WP-CLI's own answer on the same state, read in the same test.
 *
 * | Claim                                  | Screen                    | Source of truth                                  |
 * | "Quantity rules that cannot be met"    | Site Health               | the rule's meta and WooCommerce's stock          |
 * | "Checked the first N products"         | Site Health               | WP-CLI count of products and variations           |
 * | "Only N left"                          | product page              | wc_get_product()->get_stock_quantity()           |
 * | the cart line's limit (its max)        | classic cart              | wc_get_product()->get_stock_quantity()           |
 * | "you can add N more" (category room)   | product page refusal      | the category's total max minus the Store API cart |
 * | "Products with a rule"                 | Site Health Info (Copy)   | WP-CLI count of rule meta                        |
 *
 * Not compared, and why:
 * - "Only N left" in the cart: the classic cart prints no availability text (WooCommerce's choice), so the
 *   cart's claim is the line's limit, which is compared instead.
 * - The "Checked the first N products" note appears only past 500 products; building 500 here would take
 *   minutes, so the spec checks the note is absent below the cap (and present when the site is above it).
 * - Translated texts: the spec reads the English screens only; the numbers are the same in any language.
 */
test.describe( 'Accuracy', () => {
	let lab: LabUrls;
	const STOCK = 3;
	const CATEGORY_MAX = 6;

	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
		useTheme( 'classic' );
		const low = lab[ 'qrlab-02' ].id;
		testsCli( `wp eval 'wc_update_product_stock( wc_get_product( ${ low } ), ${ STOCK }, "set" );'` );
		testsCli( `wp term meta update "$(wp term list product_cat --name="Lab boxes" --field=term_id)" perfqr_total_max ${ CATEGORY_MAX }` );
	} );
	test.afterAll( () => labDown() );

	const stockOf = ( id: number ) => Number( testsCli( `wp eval 'echo (int) wc_get_product( ${ id } )->get_stock_quantity();'` ).trim() );
	const metaOf = ( id: number, key: string ) => testsCli( `wp post meta get ${ id } ${ key }` ).trim();
	const numberIn = async ( page: Page, selector: string, pattern: RegExp ) => {
		const text = ( await page.locator( selector ).first().textContent() ) ?? '';
		const match = text.match( pattern );
		expect( match, `"${ text }" should match ${ pattern }` ).not.toBeNull();
		return Number( match![ 1 ] );
	};
	const addToCart = async ( page: Page, sku: string, quantity: number ) => {
		await page.goto( lab[ sku ].url );
		await page.locator( 'input.qty' ).fill( String( quantity ) );
		await page.locator( 'button.single_add_to_cart_button' ).click();
		await page.waitForLoadState( 'domcontentloaded' );
	};

	test( 'each screen matches WooCommerce and WP-CLI on the same state', async ( { page } ) => {
		const low = lab[ 'qrlab-02' ].id;

		await test.step( 'Site Health lists the product whose minimum is above its stock, and only rules that cannot be met', async () => {
			const stock = stockOf( low );
			const min = Number( metaOf( low, '_perfqr_min' ) );
			expect( min ).toBeGreaterThan( stock );

			await page.goto( '/wp-admin/site-health.php' );
			const button = page.getByRole( 'button', { name: /Quantity rules that cannot be met/ } ).first();
			await expect( button ).toBeVisible( { timeout: 30000 } );
			await button.click();
			const item = page.locator( '#health-check-accordion-block-perfqr_unmeetable_rules' );
			await expect( item.getByRole( 'link', { name: 'Lab min 6, 4 in stock' } ) ).toHaveAttribute( 'href', new RegExp( `post=${ low }&` ) );
			// Lab box of 6: min 6, max 60, step 6, stock not managed; WooCommerce sells it, so it is not listed.
			expect( stockOf( lab[ 'qrlab-01' ].id ) ).toBe( 0 );
			await expect( item.getByRole( 'link', { name: 'Lab box of 6' } ) ).toHaveCount( 0 );

			const total = Number( testsCli( `wp post list --post_type=product,product_variation --post_status=any --format=count` ).trim() );
			const note = item.getByText( /Checked the first \d+ products by ID/ );
			if ( total <= 500 ) {
				await expect( note ).toHaveCount( 0 );
			} else if ( ruleCount( 'product' ) + ruleCount( 'product_variation' ) > 500 ) {
				await expect( note ).toHaveText( /Checked the first 500 products/ );
			}
		} );

		await test.step( '"Only N left" on the product page is WooCommerce\'s stock', async () => {
			await page.goto( lab[ 'qrlab-02' ].url );
			const shown = await numberIn( page, 'p.stock', /Only (\d+) left/ );
			expect( shown ).toBe( stockOf( low ) );
		} );

		await test.step( 'the cart line can hold no more than WooCommerce\'s stock', async () => {
			await addToCart( page, 'qrlab-02', 1 );
			await page.goto( '/cart/' );
			const line = page.locator( '.woocommerce-cart-form__cart-item' ).filter( { hasText: 'Lab min 6, 4 in stock' } );
			await expect( line.locator( 'input.qty' ) ).toHaveAttribute( 'max', String( stockOf( low ) ) );
		} );

		await test.step( 'the category room in a refusal is the total max minus the Store API cart', async () => {
			await addToCart( page, 'qrlab-06', 4 );
			await addToCart( page, 'qrlab-07', 4 );
			const shown = await numberIn( page, '.woocommerce-error', /Lab boxes can hold \d+ items in your cart; you can add (\d+) more/ );

			const max = Number( testsCli( `wp term meta get "$(wp term list product_cat --name="Lab boxes" --field=term_id)" perfqr_total_max` ).trim() );
			const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
			const inBoxes = [ lab[ 'qrlab-06' ].id, lab[ 'qrlab-07' ].id ];
			const held = ( cart.items as { id: number; quantity: number }[] )
				.filter( ( item ) => inBoxes.includes( item.id ) )
				.reduce( ( sum, item ) => sum + item.quantity, 0 );
			expect( held ).toBeGreaterThan( 0 );
			expect( shown ).toBe( max - held );
		} );

		await test.step( 'Site Health Info (Copy diagnostics) counts the products with a rule as WP-CLI does', async () => {
			await page.goto( '/wp-admin/site-health.php?tab=debug' );
			await page.getByRole( 'button', { name: 'Performant Quantity Rules' } ).click();
			const cell = page.locator( 'tr' ).filter( { hasText: 'Products with a rule' } ).locator( 'td' ).last();
			await expect( cell ).toHaveText( String( ruleCount( 'product' ) ) );
		} );
	} );
} );

/** Distinct posts of a type with a min, max or step set, counted by WP-CLI from the meta table. */
function ruleCount( type: 'product' | 'product_variation' ): number {
	return Number(
		testsCli(
			`wp eval 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND pm.meta_key IN (\\"_perfqr_min\\", \\"_perfqr_max\\", \\"_perfqr_step\\") AND pm.meta_value <> \\"\\"", "${ type }" ) );'`
		).trim()
	);
}
