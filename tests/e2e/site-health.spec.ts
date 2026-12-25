import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown } from './utils/lab';

// Admin\RuleChecker main flow (F8): the Site Health test lists the lab's unmeetable product.
test.describe( 'Site Health', () => {
	test.beforeAll( () => {
		labUp( { cart: 'classic' } );
	} );
	test.afterAll( () => labDown() );

	test( 'lists a product whose rule cannot be met, linked to its editor', async ( { page } ) => {
		await page.goto( '/wp-admin/site-health.php' );
		const item = page.locator( '#health-check-accordion-block-perfqr_unmeetable_rules' );
		await expect( page.getByRole( 'button', { name: /Quantity rules that cannot be met/ } ).first() ).toBeVisible( { timeout: 30000 } );
		await page.getByRole( 'button', { name: /Quantity rules that cannot be met/ } ).first().click();
		const link = item.getByRole( 'link', { name: 'Lab cannot be met' } );
		await expect( link ).toBeVisible();
		await expect( link ).toHaveAttribute( 'href', /post\.php\?post=\d+&action=edit/ );
	} );
} );
