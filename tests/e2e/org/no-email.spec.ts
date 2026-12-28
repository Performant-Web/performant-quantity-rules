import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { runDueCron, wpCli } from '../utils/debug-log';
import { labDown, labUp, type LabUrls } from '../utils/lab';
import { mailCalls, mailLogger, CATEGORY_SCREEN, productScreen } from '../utils/org';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3): with the plugin active, saving a product and a category and the
// due cron events make no wp_mail() call. SPEC names no mail, so the allowed list is empty. The test-only
// mu-plugin tests/e2e/fixtures/mail-logger.php short-circuits every wp_mail() on pre_wp_mail, so nothing is
// sent, and notes each call with its call stack. The whole log must stay empty, so a mail that core sends
// because of us is caught too.
const OURS = 'plugins/performant-quantity-rules-for-woocommerce/';

test.describe( 'Org pain suite: no email', () => {
	let lab: LabUrls;

	test.beforeAll( () => {
		lab = labUp( { cart: 'classic' } );
		mailLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		mailLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		labDown();
	} );

	test( 'activation, saving our fields and cron send no email', async ( { page, requestUtils } ) => {
		// Positive control (QUALITY §8.1): one mail sent from the test itself must reach the logger, so the
		// checks below can't pass on a broken logger. The log is emptied by the next mailCalls() call.
		wpCli( `eval 'wp_mail( "a@example.com", "probe", "probe" );'` );
		expect( mailCalls().map( ( call ) => call.subject ), 'the probe mail is logged' ).toContain( 'probe' );

		await setPluginStatus( requestUtils, 'inactive' );
		mailCalls();
		await setPluginStatus( requestUtils, 'active' );

		await page.goto( productScreen( lab ) );
		await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
		await expect( page.locator( '#perfqr_min' ) ).toBeVisible();
		await page.goto( CATEGORY_SCREEN );

		runDueCron();

		const calls = mailCalls();
		const ours = calls.filter( ( call ) => call.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'wp_mail() calls made from our files' ).toEqual( [] );
		expect( calls, 'wp_mail() calls during flows where core sends none either' ).toEqual( [] );
	} );
} );
