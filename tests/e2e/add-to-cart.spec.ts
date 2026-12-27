import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useTheme, type LabUrls } from './utils/lab';

// Storefront\AddToCart main flow (F4, F7): a refused quantity shows its notice and adds nothing.
for ( const theme of [ 'block', 'classic', 'replaces-input' ] as const ) {
	test.describe( `Add to cart (${ theme } theme)`, () => {
		let lab: LabUrls;
		test.beforeAll( () => {
			lab = labUp( { cart: 'classic' } );
			useTheme( theme );
		} );
		test.afterAll( () => labDown() );

		const find = ( slug: string ) => Object.values( lab ).find( ( p ) => p.url.includes( slug ) )!;

		test( 'the product page refuses 4 of a minimum of 6', async ( { page } ) => {
			await page.goto( find( 'lab-box-of-6' ).url );
			const field = page.locator( 'input.qty' );
			await field.evaluate( ( el: HTMLInputElement ) => {
				el.removeAttribute( 'min' );
				el.removeAttribute( 'step' );
			} );
			await field.fill( '4' );
			await page.locator( 'button.single_add_to_cart_button' ).click();
			await expect( page.locator( '.woocommerce-error, .wc-block-components-notice-banner' ).first() ).toContainText( 'minimum of 6' );
			await page.goto( '/cart/' );
			await expect( page.getByText( /cart is currently empty/i ) ).toBeVisible();
		} );

		test( 'AJAX add to cart on the shop page shows the message', async ( { page } ) => {
			await page.goto( '/shop/' );
			const button = page.locator( '.add_to_cart_button[data-product_sku="qrlab-04"]' );
			await button.click();
			// A block theme's Product Button adds through the Store API and shows the notice on the shop page itself;
			// a classic theme's AJAX button goes to the product page, which prints it.
			await expect( page ).toHaveURL( theme === 'block' ? /\/shop\/?$/ : /lab-min-6-backorders/ );
			await expect( page.locator( '.woocommerce-error, .wc-block-components-notice-banner' ).first() ).toContainText( 'minimum of 6' );
		} );
	} );
}
