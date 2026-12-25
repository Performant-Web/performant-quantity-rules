import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// Admin\CategoryFields main flow (F3).
test( 'a category keeps its rule and refuses a bad one', async ( { page } ) => {
	const name = `Perfqr cat ${ Date.now() }`;
	await page.goto( '/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product' );
	await page.locator( '#tag-name' ).fill( name );
	await page.locator( '#perfqr_min' ).fill( '4' );
	await page.locator( '#submit' ).click();
	const row = page.locator( '#the-list tr' ).filter( { hasText: name } ).first();
	await expect( row ).toBeVisible();

	await row.getByRole( 'link', { name, exact: true } ).first().click();
	await expect( page.locator( '#perfqr_min' ) ).toHaveValue( '4' );
	await page.locator( '#perfqr_step' ).fill( '6' );
	await page.getByRole( 'button', { name: 'Update' } ).click();
	await expect( page.locator( '#perfqr_min' ) ).toHaveValue( '4' );
	await expect( page.locator( '#perfqr_step' ) ).toHaveValue( '6' );

	// type=number would stop 0 in the browser; the server check is what is tested.
	await page.locator( '#perfqr_min' ).evaluate( ( el: HTMLInputElement ) => {
		el.type = 'text';
		el.value = '0';
	} );
	await page.getByRole( 'button', { name: 'Update' } ).click();
	await expect( page.locator( '[data-perfqr-notice]' ).filter( { hasText: 'Minimum quantity' } ) ).toBeVisible();
	await expect( page.locator( '#perfqr_min' ) ).toHaveValue( '4' );
} );
