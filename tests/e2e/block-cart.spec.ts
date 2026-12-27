import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useTheme, type LabUrls } from './utils/lab';
import { testsCli } from './utils/debug-log';

// Blocks\StoreApiLimits main flow on the Cart block (F5, F7): the selector steps by the rule; a changed rule flags the line.
for ( const theme of [ 'block', 'classic' ] as const ) {
	test.describe( `Cart block (${ theme } theme)`, () => {
		let lab: LabUrls;
		test.beforeAll( () => {
			lab = labUp( { cart: 'block' } );
			useTheme( theme );
		} );
		test.afterAll( () => labDown() );

		const find = ( slug: string ) => Object.values( lab ).find( ( p ) => p.url.includes( slug ) )!;

		test( 'steps by the rule, then flags a line a changed rule breaks', async ( { page } ) => {
			await page.goto( find( 'lab-box-of-6' ).url );
			await page.locator( 'input.qty' ).fill( '6' );
			await page.locator( 'button.single_add_to_cart_button' ).click();

			await page.goto( '/cart/' );
			const quantity = page.locator( '.wc-block-components-quantity-selector__input' ).first();
			await expect( quantity ).toHaveValue( '6' );
			await page.locator( '.wc-block-components-quantity-selector__button--plus' ).first().click();
			await expect( quantity ).toHaveValue( '12' );
			await page.locator( '.wc-block-components-quantity-selector__button--minus' ).first().click();
			await expect( quantity ).toHaveValue( '6' );
			await expect( page.locator( '.wc-block-components-quantity-selector__button--minus' ).first() ).toBeDisabled();

			testsCli( 'wp post meta update "$(wp post list --post_type=product --name=lab-box-of-6 --field=ID)" _perfqr_min 8' );
			await page.goto( '/cart/' );
			await expect( page.locator( '.wc-block-components-notice-banner.is-error, .wc-block-components-validation-error' ).first() ).toContainText( 'Lab box of 6 has a minimum of' );
			await expect( page.locator( '.wc-block-components-quantity-selector__input' ).first() ).toHaveValue( '6' );
		} );
	} );
}
