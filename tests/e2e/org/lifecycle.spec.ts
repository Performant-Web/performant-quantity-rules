import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. A second run ticks "Keep data on
// uninstall" in WooCommerce > Settings > Products and checks the rules survive uninstall (#39).
const UNINSTALL = 'plugin uninstall performant-quantity-rules-for-woocommerce --skip-delete';

function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-quantity-rules-for-woocommerce/tests/e2e/fixtures/leftovers.php' ) );
}

/** A product and a category with a rule, stored through WP-CLI. */
function storeRules(): { product: string; term: string } {
	const product = wpCli( 'post create --post_type=product --post_status=publish --post_title="Lifecycle ruled" --porcelain' ).trim();
	const term = wpCli( 'term create product_cat "Lifecycle ruled" --porcelain' ).trim();
	wpCli( `post meta update ${ Number( product ) } _perfqr_min 2` );
	wpCli( `term meta update ${ Number( term ) } perfqr_step 3` );
	return { product, term };
}

function removeProducts( { product, term }: { product: string; term: string } ): void {
	wpCli( `post delete ${ Number( product ) } --force` );
	wpCli( `term delete product_cat ${ Number( term ) }` );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		const ids = storeRules();

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( UNINSTALL ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
		expect( wpCli( `post get ${ Number( ids.product ) } --field=post_type` ).trim(), 'the product is never touched' ).toBe( 'product' );
		removeProducts( ids );
	} );

	test( 'with "Keep data on uninstall" ticked, uninstall keeps the rules', async ( { page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		const ids = storeRules();

		await page.goto( '/wp-admin/admin.php?page=wc-settings&tab=products' );
		await page.getByRole( 'checkbox', { name: 'Keep quantity rules when the plugin is deleted' } ).check();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByRole( 'checkbox', { name: 'Keep quantity rules when the plugin is deleted' } ) ).toBeChecked();

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( UNINSTALL ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers() ).toEqual( [ 'option:perfqr_keep_data', 'postmeta:_perfqr_min', 'termmeta:perfqr_step' ] );

		// Untick through WP-CLI and uninstall again: now nothing is left.
		wpCli( 'option update perfqr_keep_data no' );
		expect( wpCli( UNINSTALL ) ).toContain( 'Success' );
		expect( leftovers(), 'nothing with our prefix after the second uninstall' ).toEqual( [] );
		removeProducts( ids );
	} );
} );
