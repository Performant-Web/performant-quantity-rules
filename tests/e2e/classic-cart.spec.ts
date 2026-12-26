import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, type LabUrls } from './utils/lab';
import { testsCli } from './utils/debug-log';

// Storefront\CartCheck main flow (F5, F6): an update off the rule is refused; a changed rule flags the line and blocks checkout.
test.describe( 'Classic cart', () => {
	let lab: LabUrls;
	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
	} );
	test.afterAll( () => labDown() );

	const orderCount = () => Number( testsCli( 'wp post list --post_type=shop_order --post_status=any --format=count; wp db query "SELECT COUNT(*) FROM $(wp db prefix)wc_orders" --skip-column-names 2>/dev/null || true' ).trim().split( '\n' ).map( Number ).reduce( ( a, b ) => a + b, 0 ) );
	const find = ( slug: string ) => Object.values( lab ).find( ( p ) => p.url.includes( slug ) )!;

	test( 'refuses an update off the rule, then flags a line a changed rule breaks', async ( { page } ) => {
		await page.goto( find( 'lab-box-of-6' ).url );
		await page.locator( 'input.qty' ).fill( '12' );
		await page.locator( 'button.single_add_to_cart_button' ).click();
		await page.goto( find( 'lab-in-boxes' ).url );
		await page.locator( 'input.qty' ).fill( '4' );
		await page.locator( 'button.single_add_to_cart_button' ).click();

		await page.goto( '/cart/' );
		const first = page.locator( 'input.qty' ).first();
		await first.evaluate( ( el: HTMLInputElement ) => {
			el.removeAttribute( 'min' );
			el.removeAttribute( 'step' );
		} );
		await first.fill( '10' );
		await page.getByRole( 'button', { name: 'Update cart' } ).click();
		await expect( page.locator( '.woocommerce-error, .wc-block-components-notice-banner' ).first() ).toContainText( 'Please choose 6 or 12' );
		await expect( page.locator( 'input.qty' ).first() ).toHaveValue( '12' );

		testsCli( 'wp term meta update "$(wp term list product_cat --name="Lab boxes" --field=term_id)" perfqr_min 8' );
		await page.goto( '/cart/' );
		await expect( page.locator( '.woocommerce-error, .wc-block-components-notice-banner' ).first() ).toContainText( 'minimum of 8' );
		await expect( page.locator( 'input.qty' ).nth( 1 ) ).toHaveValue( '4' );

		const before = orderCount();
		await page.getByRole( 'link', { name: 'Proceed to checkout' } ).click();
		await expect( page ).toHaveURL( /\/checkout\/?/ );
		// WooCommerce's checkout page refuses with its own text and prints our notice on the next page, the cart.
		await expect( page.getByText( 'There are some issues with the items in your cart' ) ).toBeVisible();
		await expect( page.locator( '#place_order' ) ).toHaveCount( 0 );
		await page.getByRole( 'link', { name: 'Return to cart' } ).click();
		await expect( page.locator( '.woocommerce-error, .wc-block-components-notice-banner' ).first() ).toContainText( 'minimum of 8' );
		await expect( page.locator( 'input.qty' ).nth( 1 ) ).toHaveValue( '4' );
		expect( orderCount() ).toBe( before );
	} );
} );
