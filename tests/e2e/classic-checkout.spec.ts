import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useTheme, type LabUrls } from './utils/lab';
import { testsCli } from './utils/debug-log';
import { orderCount } from './utils/orders';

// Classic checkout main flow (F6): a cart that breaks a rule creates no order and names the line.
for ( const theme of [ 'block', 'classic' ] as const ) {
	test.describe( `Classic checkout (${ theme } theme)`, () => {
		let lab: LabUrls;
		const placed: number[] = [];
		test.beforeAll( () => {
			lab = labUp( { cart: 'classic' } );
			useTheme( theme );
		} );
		test.afterAll( () => {
			for ( const id of placed ) {
				testsCli( `wp eval '$o = wc_get_order( ${ id } ); if ( $o ) { $o->delete( true ); }'` );
			}
			labDown();
		} );

		const find = ( slug: string ) => Object.values( lab ).find( ( p ) => p.url.includes( slug ) )!;

		test( 'refuses a rule-breaking cart, then places the order once fixed', async ( { page } ) => {
			const product = find( 'lab-box-of-6' );
			await page.goto( product.url );
			await page.locator( 'input.qty' ).fill( '12' );
			await page.locator( 'button.single_add_to_cart_button' ).click();

			const before = orderCount();

			await page.goto( '/checkout/' );
			await page.locator( '#billing_first_name' ).fill( 'Ada' );
			await page.locator( '#billing_last_name' ).fill( 'Lovelace' );
			await page.locator( '#billing_address_1' ).fill( '1 Main St' );
			await page.locator( '#billing_city' ).fill( 'Toronto' );
			await page.locator( '#billing_postcode' ).fill( '90210' );
			await page.locator( '#billing_phone' ).fill( '5555555555' );
			await page.locator( '#billing_email' ).fill( 'ada@example.com' );
			await page.locator( '#payment_method_cheque' ).check();
			// The rule changes while the shopper fills in the form (the checkout page itself shows no form for a broken cart).
			testsCli( `wp post meta update ${ product.id } _perfqr_max 8` );
			await page.locator( '#place_order' ).click();
			await expect( page.locator( '.woocommerce-error, .woocommerce-NoticeGroup' ).first() ).toContainText( 'maximum of 8' );
			expect( orderCount() ).toBe( before );

			// Fix the quantity in the cart, then place the order.
			await page.goto( '/cart/' );
			const qty = page.locator( 'input.qty' ).first();
			await qty.fill( '6' );
			// Wait for the update's POST to come back before leaving the page, or the checkout still sees 12.
			const updated = page.waitForResponse( ( r ) => r.request().method() === 'POST' && r.url().includes( '/cart' ) );
			await page.getByRole( 'button', { name: 'Update cart' } ).click();
			await updated;
			await page.goto( '/checkout/' );
			await page.locator( '#payment_method_cheque' ).check();
			await page.locator( '#place_order' ).click();
			await expect( page ).toHaveURL( /order-received/ );
			placed.push( Number( /order-received\/(\d+)/.exec( page.url() )![ 1 ] ) );
			expect( orderCount() ).toBe( before + 1 );
		} );
	} );
}
