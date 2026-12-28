import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { labDown, labUp, type LabUrls } from '../utils/lab';
import { CATEGORY_SCREEN, productScreen, rtlFixture } from '../utils/org';

// Org pain suite, admin visual (QUALITY §3): the product edit screen and the product category screen,
// left-to-right and right-to-left. This PR captures them and checks the direction and the screen's
// heading. Pixel baselines are not committed here: they come from the repo's normal baseline update,
// and are then compared with toHaveScreenshot in a follow-up. Right-to-left comes from
// tests/e2e/fixtures/rtl.php (no language pack).
const SHOT = { animations: 'disabled' } as const;

/** Only our part of the screen: the page's content, without the admin bar and menu. */
async function shot( page: Page, name: string ): Promise< void > {
	await page.evaluate( () => ( document.activeElement as HTMLElement | null )?.blur() );
	await page.evaluate( () => document.fonts.ready );
	const body = page.locator( '#wpbody-content' );
	await test.info().attach( name, { body: await body.screenshot( SHOT ), contentType: 'image/png' } );
}

test.describe( 'Admin screens, visual', () => {
	let lab: LabUrls;

	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
		rtlFixture( 'on' );
	} );

	test.afterAll( () => {
		rtlFixture( 'off' );
		labDown();
		expect( testsCli( 'test -e wp-content/mu-plugins/perfqr-rtl.php && echo yes || echo no' ).trim() ).toBe( 'no' );
	} );

	test.afterEach( () => {
		testsCli( 'wp option delete perfqr_e2e_rtl >/dev/null 2>&1 || true' );
	} );

	test( 'the product screen, left-to-right', async ( { page } ) => {
		await page.goto( productScreen( lab ) );
		await expect( page.locator( 'html' ) ).not.toHaveAttribute( 'dir', 'rtl' );
		await expect( page.locator( '#perfqr_min' ) ).toBeVisible();
		await shot( page, 'product-ltr.png' );
	} );

	test( 'the product screen, right-to-left', async ( { page } ) => {
		testsCli( 'wp option update perfqr_e2e_rtl 1 --autoload=no >/dev/null' );
		await page.goto( productScreen( lab ) );
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );
		await expect( page.locator( '#perfqr_min' ) ).toBeVisible();
		await shot( page, 'product-rtl.png' );
	} );

	test( 'the product category screen, left-to-right', async ( { page } ) => {
		await page.goto( CATEGORY_SCREEN );
		await expect( page.locator( 'html' ) ).not.toHaveAttribute( 'dir', 'rtl' );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Product categories' } ) ).toBeVisible();
		await shot( page, 'category-ltr.png' );
	} );

	test( 'the product category screen, right-to-left', async ( { page } ) => {
		testsCli( 'wp option update perfqr_e2e_rtl 1 --autoload=no >/dev/null' );
		await page.goto( CATEGORY_SCREEN );
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Product categories' } ) ).toBeVisible();
		await shot( page, 'category-rtl.png' );
	} );
} );
