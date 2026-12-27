import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import { labUp, labDown, type LabUrls } from './utils/lab';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';

const ROLE = 'wholesale_customer';
const USERS = { wholesale: 'perfqr_e2e_wholesale', customer: 'perfqr_e2e_customer' } as const;
const PASSWORD = 'perfqr-e2e-password';
const REFUSED = '.woocommerce-error, .wc-block-components-notice-banner.is-error';

/** A signed-in shopper in a fresh browser context, without the admin's cookies. */
async function shopper( browser: Browser, login: string ): Promise< Page > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await submitLoginForm( page, login, PASSWORD );
	return page;
}

/** Add a quantity on the product page, with the browser's own min and step checks removed. */
async function addOnPage( page: Page, url: string, quantity: string ): Promise< void > {
	await page.goto( url );
	const field = page.locator( 'input.qty' );
	await field.evaluate( ( el: HTMLInputElement ) => {
		el.removeAttribute( 'min' );
		el.removeAttribute( 'step' );
	} );
	await field.fill( quantity );
	await page.locator( 'button.single_add_to_cart_button' ).click();
}

/** The product's quantity in the shopper's classic cart, or null for an empty cart. */
async function expectInCart( page: Page, quantity: string | null ): Promise< void > {
	await page.goto( '/cart/' );
	if ( quantity === null ) {
		await expect( page.getByText( /cart is currently empty/i ) ).toBeVisible();
		return;
	}
	await expect( page.locator( '.woocommerce-cart-form input.qty' ) ).toHaveValue( quantity );
}

// Admin\RoleFields main flow (F13, flow 13): a role row set by the owner is enforced for that role only.
test.describe( 'Rules for roles', () => {
	let product: { id: number; url: string };
	test.beforeAll( () => {
		const lab: LabUrls = labUp( { cart: 'classic' } );
		product = Object.values( lab ).find( ( p ) => p.url.includes( 'lab-no-rule' ) )!;
		testsCli(
			`wp post meta update ${ product.id } _perfqr_min 6 && ` +
				`wp role create ${ ROLE } 'Wholesale customer' --clone=customer && ` +
				`wp user create ${ USERS.wholesale } ${ USERS.wholesale }@example.test --role=${ ROLE } --user_pass=${ PASSWORD } && ` +
				`wp user create ${ USERS.customer } ${ USERS.customer }@example.test --role=customer --user_pass=${ PASSWORD }`
		);
	} );
	test.afterAll( () => {
		testsCli(
			`for user in ${ USERS.wholesale } ${ USERS.customer }; do wp user delete "$user" --yes >/dev/null 2>&1 || true; done; ` +
				`wp role delete ${ ROLE } >/dev/null 2>&1 || true`
		);
		labDown();
	} );

	test( 'the owner adds a wholesale row and the server applies each shopper its own role', async ( { page, browser } ) => {
		// Two shoppers sign in and visit seven pages between them: more than the default budget on a slow stack.
		test.setTimeout( 300_000 );
		await page.goto( `/wp-admin/post.php?post=${ product.id }&action=edit` );
		await page.locator( 'select[name="perfqr_roles[0][role]"]' ).selectOption( ROLE );
		await page.locator( 'input[name="perfqr_roles[0][min]"]' ).fill( '24' );
		await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
		await expect( page.locator( 'select[name="perfqr_roles[0][role]"]' ) ).toHaveValue( ROLE );
		await expect( page.locator( 'input[name="perfqr_roles[0][min]"]' ) ).toHaveValue( '24' );
		await expect( page.locator( 'select[name="perfqr_roles[1][role]"]' ) ).toHaveValue( '' );

		const wholesale = await shopper( browser, USERS.wholesale );
		await addOnPage( wholesale, product.url, '12' );
		await expect( wholesale.locator( REFUSED ).first() ).toContainText( 'minimum of 24' );

		const customer = await shopper( browser, USERS.customer );
		await addOnPage( customer, product.url, '6' );
		await expect( customer.locator( REFUSED ) ).toHaveCount( 0 );
		await expectInCart( customer, '6' );

		// The request a page cached for another role would send: no field of ours, only the quantity.
		const bare = `${ product.url }${ product.url.includes( '?' ) ? '&' : '?' }add-to-cart=${ product.id }&quantity=12`;
		await wholesale.goto( bare );
		await expect( wholesale.locator( REFUSED ).first() ).toContainText( 'minimum of 24' );
		await customer.goto( bare );
		await expect( customer.locator( REFUSED ) ).toHaveCount( 0 );
		await expectInCart( customer, '18' );
		await expectInCart( wholesale, null );

		await wholesale.context().close();
		await customer.context().close();
	} );
} );
