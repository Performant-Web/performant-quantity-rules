import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { labUp, labDown, useTheme, type LabUrls } from './utils/lab';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli } from './utils/debug-log';

/**
 * Plugin conflict set (QUALITY §6, STANDARDS §1 item 4).
 *
 * The list, and its source: SPEC §11 (Compatibility), "Runs alongside: WooCommerce, a classic theme and a
 * block theme, Elementor and a page cache".
 *   - Elementor (slug `elementor`)
 *   - WP Super Cache (slug `wp-super-cache`), for "a page cache"
 *   - a classic theme and a block theme: the lab themes, run for each plugin.
 * The factory's research/PRODUCTION_PROFILE.md was not readable when this was written; adding its plugins is
 * a separate issue. A plugin that fails to install fails its test: no skip.
 *
 * Each test activates the plugin next to ours, runs the main flow (add 4 of a minimum of 6: refused; add 6:
 * accepted) and expects no PHP fatal in debug.log, no console error from our files, and the cart to hold 6,
 * not a quantity changed twice.
 *
 * The plugin is used as installed when the site already has it (the dev image ships Elementor and WP Super
 * Cache for a sandbox with no internet). Otherwise the latest version is installed with WP-CLI and deleted
 * after. A failed install still fails the test, no skip. Each group records which path it took as a
 * `conflict-source` annotation, so the report names it.
 */
const CONFLICT_SET = [
	{ name: 'Elementor', slug: 'elementor' },
	{ name: 'WP Super Cache', slug: 'wp-super-cache' },
] as const;

for ( const plugin of CONFLICT_SET ) {
	for ( const theme of [ 'classic', 'block' ] as const ) {
		test.describe( `Conflict: ${ plugin.name } (${ theme } theme)`, () => {
			let lab: LabUrls;
			let needsInstall = false;
			test.beforeAll( () => {
				lab = labUp( { cart: 'classic' } );
				useTheme( theme );
				// Missing from the site: install the latest version (this spec deletes it afterwards).
				needsInstall = testsCli( `wp plugin is-installed ${ plugin.slug } && echo no || echo yes` ).trim() === 'yes';
				if ( needsInstall ) {
					testsCli( `wp plugin install ${ plugin.slug }` );
				}
				testsCli( `wp plugin activate ${ plugin.slug }` );
				const version = testsCli( `wp plugin get ${ plugin.slug } --field=version` ).trim();
				const source = needsInstall ? 'installed from wordpress.org' : 'pre-installed';
				const description = `${ plugin.slug } ${ version } (${ source })`;
				test.info().annotations.push( { type: 'conflict-source', description } );
				// Annotations show in the HTML report only; the console line is what the CI log shows.
				console.log( `conflict-source: ${ description }` );
			} );
			test.afterAll( () => {
				testsCli( `wp plugin deactivate ${ plugin.slug }; ${ needsInstall ? `wp plugin delete ${ plugin.slug }; ` : '' }true` );
				labDown();
			} );

			test( 'the rule holds and nothing of ours errors', async ( { page } ) => {
				clearDebugLog();
				const ours: string[] = [];
				page.on( 'console', ( message ) => {
					if ( message.type() === 'error' && message.location().url.includes( 'performant-quantity-rules' ) ) {
						ours.push( message.text() );
					}
				} );
				page.on( 'pageerror', ( error ) => {
					if ( ( error.stack ?? '' ).includes( 'performant-quantity-rules' ) ) {
						ours.push( error.message );
					}
				} );

				const url = Object.values( lab ).find( ( p ) => p.url.includes( 'lab-box-of-6' ) )!.url;
				await page.goto( url );
				const field = page.locator( 'input.qty' );
				await field.evaluate( ( el: HTMLInputElement ) => {
					[ 'min', 'step' ].forEach( ( a ) => el.removeAttribute( a ) );
				} );
				await field.fill( '4' );
				await page.locator( 'button.single_add_to_cart_button' ).click();
				await expect( page.locator( '.woocommerce-error, .wc-block-components-notice-banner' ).first() ).toContainText( 'minimum of 6' );

				await page.goto( url );
				await page.locator( 'input.qty' ).fill( '6' );
				await page.locator( 'button.single_add_to_cart_button' ).click();
				await expect( page.locator( '.woocommerce-message, .wc-block-components-notice-banner' ).first() ).toBeVisible();

				await page.goto( '/cart/' );
				await expect( page.locator( 'input.qty' ).first() ).toHaveValue( '6' );

				expect( ours, 'console errors from our files' ).toEqual( [] );
				expect( ourLogLines( readDebugLog() ), 'PHP fatal or notice from our files' ).toEqual( [] );
			} );
		} );
	}
}
