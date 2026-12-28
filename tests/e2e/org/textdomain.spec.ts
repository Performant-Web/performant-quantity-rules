import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, testsCli } from '../utils/debug-log';
import { labDown, labUp, type LabUrls } from '../utils/lab';
import { CATEGORY_SCREEN, productScreen, textdomainFixtures } from '../utils/org';

// Org pain suite, textdomain (QUALITY §3): in German, the admin, our screens and the front end log no
// "translation loading … triggered too early" notice for our domain: we translate nothing before `init`.
// WordPress loads a domain just in time only when a translation file exists, so the spec brings a
// test-only one (tests/e2e/fixtures/perfqr-de_DE.l10n.php) and forces the locale to German
// (tests/e2e/fixtures/locale-de.php, the tests site has no core language packs); our screens' strings in
// German show the file was used. A positive control first proves the detector sees an early call.
const DOMAIN = 'performant-quantity-rules-for-woocommerce';
const PROBE_MU = 'wp-content/mu-plugins/perfqr-textdomain-probe.php';

/** Lines of the debug log where WordPress says a translation of our domain loaded before `init`. */
function earlyLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
}

test.describe( 'Org pain suite: text domain', () => {
	let lab: LabUrls;

	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
		textdomainFixtures( true );
	} );

	test.afterAll( () => {
		testsCli( `rm -f ${ PROBE_MU }` );
		textdomainFixtures( false );
		labDown();
	} );

	test( 'no early text-domain loading of ours in a non-English locale', async ( { browser, page } ) => {
		// Positive control (QUALITY §8.1): a must-use plugin that translates our domain before `init` must be
		// logged, so the check below can't pass on a broken detector. The probe is removed before the real check.
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-quantity-rules-for-woocommerce/tests/e2e/fixtures/textdomain-probe.php ${ PROBE_MU }` );
		clearDebugLog();
		await page.goto( '/' );
		expect( earlyLines( readDebugLog() ), 'the probe translation call before init is logged' ).not.toEqual( [] );
		testsCli( `rm -f ${ PROBE_MU }` );

		clearDebugLog();
		await page.goto( '/wp-admin/index.php' );
		await page.goto( productScreen( lab ) );
		await expect( page.locator( '#wpbody-content' ), 'our strings are translated' ).toContainText( 'Mengenregeln' );
		await page.goto( CATEGORY_SCREEN );
		await expect( page.locator( '#wpbody-content' ) ).toContainText( 'Mindestmenge' );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await visitor.newPage().then( ( front ) => front.goto( '/' ) );
		await visitor.close();

		expect( earlyLines( readDebugLog() ), 'translations of ours loaded before init' ).toEqual( [] );
	} );
} );
