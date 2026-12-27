import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useTheme, type LabUrls } from './utils/lab';
import { testsCli } from './utils/debug-log';

// Blocks\StoreApiLimits main flow on the Checkout block (F6): a line a changed rule breaks stops the order.
for ( const theme of [ 'block', 'classic' ] as const ) {
	test.describe( `Checkout block (${ theme } theme)`, () => {
		let lab: LabUrls;
		test.beforeAll( () => {
			lab = labUp( { cart: 'block' } );
			useTheme( theme );
		} );
		test.afterAll( () => labDown() );

		const find = ( slug: string ) => Object.values( lab ).find( ( p ) => p.url.includes( slug ) )!;
		const orders = () => testsCli( 'wp post list --post_type=shop_order --post_status=any --format=count' ).trim();

		test( 'refuses a rule-breaking line and creates no order', async ( { page } ) => {
			await page.goto( find( 'lab-box-of-6' ).url );
			await page.locator( 'input.qty' ).fill( '6' );
			await page.locator( 'button.single_add_to_cart_button' ).click();
			testsCli( 'wp post meta update "$(wp post list --post_type=product --name=lab-box-of-6 --field=ID)" _perfqr_min 8' );
			const before = orders();

			await page.goto( '/checkout/' );
			await expect( page.locator( '.wc-block-components-notice-banner.is-error' ).first() ).toContainText( 'Lab box of 6 has a minimum of' );
			// WooCommerce 11.4.1 (the pinned version) leaves Place Order enabled; the click is refused by the cart error.
			const place = page.getByRole( 'button', { name: 'Place Order' } );
			await expect( place ).toBeEnabled();
			await place.click();
			await expect( page.locator( '.wc-block-components-notice-banner.is-error' ).first() ).toContainText( 'Lab box of 6 has a minimum of' );
			expect( orders() ).toBe( before );
		} );
	} );
}
