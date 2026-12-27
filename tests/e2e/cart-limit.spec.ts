import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useCart, useTheme, type LabUrls } from './utils/lab';
import { testsCli } from './utils/debug-log';
import { orderCount } from './utils/orders';

// Flow 11 (F11): a cart maximum refuses an add on the classic cart; a cart below its minimum stops the order on the blocks.
test.describe( 'Cart limit', () => {
	let lab: LabUrls;
	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
		testsCli( 'wp option update perfqr_cart_max 20 && wp option update perfqr_cart_min 12' );
	} );
	test.afterAll( () => {
		testsCli( 'wp option delete perfqr_cart_max && wp option delete perfqr_cart_min' );
		labDown();
	} );

	const find = ( slug: string ) => Object.values( lab ).find( ( p ) => p.url.includes( slug ) )!;
	const notice = ( page: import( '@playwright/test' ).Page ) => page.locator( '.woocommerce-error, .wc-block-components-notice-banner.is-error' ).first();

	test( 'refuses an add past the cart maximum on the classic cart', async ( { page } ) => {
		await page.goto( find( 'lab-no-rule' ).url );
		await page.locator( 'input.qty' ).fill( '18' );
		await page.locator( 'button.single_add_to_cart_button' ).click();
		await page.goto( find( 'lab-no-rule' ).url );
		await page.locator( 'input.qty' ).fill( '5' );
		await page.locator( 'button.single_add_to_cart_button' ).click();
		await expect( notice( page ) ).toContainText( 'add 2 more' );

		await page.goto( '/cart/' );
		await expect( page.locator( 'input.qty' ).first() ).toHaveValue( '18' );
	} );

	test( 'stops the order below the cart minimum on the Cart and Checkout blocks', async ( { page } ) => {
		// The page is signed in as the admin, so the 18 the test above added is still in this cart: 18 + 8 is over the maximum of 20.
		testsCli( 'wp wc tool run clear_sessions --user=1' );
		useCart( 'block' );
		useTheme( 'block' );
		await page.goto( find( 'lab-no-rule' ).url );
		await page.locator( 'input.qty' ).fill( '8' );
		await page.locator( 'button.single_add_to_cart_button' ).click();

		await page.goto( '/cart/' );
		await expect( notice( page ) ).toContainText( 'add 4 more' );
		await expect( page.locator( '.wc-block-components-quantity-selector__input' ).first() ).toHaveValue( '8' );

		const before = orderCount();
		await page.goto( '/checkout/' );
		await expect( notice( page ) ).toContainText( 'add 4 more' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( notice( page ) ).toContainText( 'add 4 more' );
		expect( orderCount() ).toBe( before );
	} );
} );
