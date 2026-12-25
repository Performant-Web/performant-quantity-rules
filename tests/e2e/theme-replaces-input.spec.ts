import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useTheme, type LabUrls } from './utils/lab';

// Storefront\FieldFixer main flow (F7): a theme that replaces the quantity field still gets the rule.
test.describe( 'Theme replaces the quantity input', () => {
	let lab: LabUrls;
	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
		useTheme( 'replaces-input' );
	} );
	test.afterAll( () => labDown() );

	const find = ( slug: string ) => Object.values( lab ).find( ( p ) => p.url.includes( slug ) )!;

	test( 'the field gets min, max and step, and a variation changes them', async ( { page } ) => {
		await page.goto( find( 'lab-box-of-6' ).url );
		const field = page.locator( 'form.cart input[name="quantity"]' );
		await expect( field ).toHaveAttribute( 'min', '6' );
		await expect( field ).toHaveAttribute( 'max', '60' );
		await expect( field ).toHaveAttribute( 'step', '6' );
		await expect( field ).toHaveValue( '6' );

		await page.goto( find( 'lab-variable' ).url );
		const select = page.locator( 'form.variations_form select' ).first();
		await select.selectOption( { label: 'Large' } );
		await expect( field ).toHaveAttribute( 'min', '12' );
		await select.selectOption( { label: 'Small' } );
		await expect( field ).toHaveAttribute( 'min', '6' );
	} );

	test( 'with the attributes removed, the server still refuses 4', async ( { page } ) => {
		await page.goto( find( 'lab-box-of-6' ).url );
		const field = page.locator( 'form.cart input[name="quantity"]' );
		await field.evaluate( ( el: HTMLInputElement ) => {
			[ 'min', 'max', 'step' ].forEach( ( a ) => el.removeAttribute( a ) );
		} );
		await field.fill( '4' );
		await page.locator( 'button.single_add_to_cart_button' ).click();
		await expect( page.locator( '.woocommerce-error, .wc-block-components-notice-banner' ).first() ).toContainText( 'minimum of 6' );
		await page.goto( '/cart/' );
		await expect( page.getByText( /cart is currently empty/i ) ).toBeVisible();
	} );
} );
