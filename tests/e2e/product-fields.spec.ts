import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, type LabUrls } from './utils/lab';

import type { Page } from '@playwright/test';

/** The variation row whose chosen attribute is the given option (the row's title also lists every option). */
const rowFor = ( page: Page, option: string ) =>
	page.locator( '.woocommerce_variation' ).filter( { has: page.locator( 'option[selected]', { hasText: option } ) } );

// Admin\ProductFields main flow (F1, F2): the fields on a simple product and on a variation.
test.describe( 'Product fields', () => {
	let lab: LabUrls;
	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
	} );
	test.afterAll( () => labDown() );

	test( 'a simple product keeps its rule and refuses a bad one', async ( { page, admin } ) => {
		const id = Object.values( lab ).find( ( p ) => p.url.includes( 'lab-box-of-6' ) )!.id;
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.locator( '#perfqr_min' ).fill( '6' );
		await page.locator( '#perfqr_max' ).fill( '60' );
		await page.locator( '#perfqr_step' ).fill( '6' );
		await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
		await expect( page.locator( '#perfqr_max' ) ).toHaveValue( '60' );
		await expect( page.locator( '#perfqr_step' ) ).toHaveValue( '6' );

		// type=number would stop 0 in the browser's own validation; the server check is what is tested.
		await page.locator( '#perfqr_min' ).evaluate( ( el: HTMLInputElement ) => {
			el.type = 'text';
			el.value = '0';
		} );
		await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
		await expect( page.locator( '#woocommerce_errors, .woocommerce-message, .error' ).filter( { hasText: 'Minimum quantity' } ).first() ).toBeVisible();
		await expect( page.locator( '#perfqr_min' ) ).toHaveValue( '6' );
	} );

	test( 'a variation keeps its own minimum', async ( { page } ) => {
		const id = Object.values( lab ).find( ( p ) => p.url.includes( 'lab-variable' ) )!.id;
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await page.locator( '.variations_tab a' ).click();
		const rows = page.locator( '.woocommerce_variation' );
		await rows.first().locator( 'h3' ).click();
		const large = rowFor( page, 'Large' );
		await large.locator( 'input[name^="perfqr_variation_min"]' ).fill( '12' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( large.locator( 'input[name^="perfqr_variation_min"]' ) ).toHaveValue( '12' );

		await page.reload();
		await page.locator( '.variations_tab a' ).click();
		for ( const row of await page.locator( '.woocommerce_variation' ).all() ) {
			await row.locator( 'h3' ).click();
		}
		const small = rowFor( page, 'Small' );
		await expect( rowFor( page, 'Large' ).locator( 'input[name^="perfqr_variation_min"]' ) ).toHaveValue( '12' );
		await expect( small.locator( 'input[name^="perfqr_variation_min"]' ) ).toHaveValue( '' );

		// A bad value is refused with a visible message, and the earlier value stays (SPEC F2, P5).
		// type=number would refuse 'abc' in the browser itself, so the field is made text first; the server check is what is tested.
		const largeMin = rowFor( page, 'Large' ).locator( 'input[name^="perfqr_variation_min"]' );
		if ( !( await largeMin.isVisible() ) ) {
			await rowFor( page, 'Large' ).locator( 'h3' ).click();
		}
		await expect( largeMin ).toBeVisible();
		await largeMin.evaluate( ( el: HTMLInputElement ) => {
			el.type = 'text';
		} );
		await largeMin.fill( 'abc' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Minimum quantity must be a whole number' ).first() ).toBeVisible();

		await page.reload();
		await page.locator( '.variations_tab a' ).click();
		for ( const row of await page.locator( '.woocommerce_variation' ).all() ) {
			await row.locator( 'h3' ).click();
		}
		await expect( rowFor( page, 'Large' ).locator( 'input[name^="perfqr_variation_min"]' ) ).toHaveValue( '12' );
	} );
} );
