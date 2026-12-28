import { testsCli } from './debug-log';
import type { LabUrls } from './lab';

// Helpers for the org pain suite's screen specs (tests/e2e/org/): our two screens, the site language,
// the test-only fixtures they copy into the tests site, and the mail log.
const PLUGIN = 'wp-content/plugins/performant-quantity-rules-for-woocommerce';
const FIXTURES = `${ PLUGIN }/tests/e2e/fixtures`;
const MU_PLUGINS = 'wp-content/mu-plugins';
const MAIL_LOG = 'wp-content/perfqr-mail.jsonl';

/** Our two screens: the product edit screen (the simple product of the lab) and the category list. */
export const CATEGORY_SCREEN = '/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product';

export function productScreen( lab: LabUrls ): string {
	const id = Object.values( lab ).find( ( product ) => product.url.includes( 'lab-box-of-6' ) )!.id;
	return `/wp-admin/post.php?post=${ id }&action=edit`;
}

/**
 * Test-only German translation of our strings (tests/e2e/fixtures/perfqr-de_DE.l10n.php). WordPress
 * loads a domain just in time only when its translation file exists, so the file is what makes an
 * early __() call visible in the debug log.
 */
export function textdomainFixtures( on: boolean ): void {
	testsCli(
		on
			? `mkdir -p ${ MU_PLUGINS } wp-content/languages/plugins && cp ${ FIXTURES }/locale-de.php ${ MU_PLUGINS }/perfqr-locale-de.php && cp ${ FIXTURES }/perfqr-de_DE.l10n.php wp-content/languages/plugins/performant-quantity-rules-for-woocommerce-de_DE.l10n.php`
			: `rm -f ${ MU_PLUGINS }/perfqr-locale-de.php ${ MU_PLUGINS }/perfqr-textdomain-probe.php wp-content/languages/plugins/performant-quantity-rules-for-woocommerce-de_DE.l10n.php`
	);
}

/**
 * Test-only right-to-left switch (tests/e2e/fixtures/rtl.php): `on` installs it, `off` removes it. It
 * turns the admin right-to-left only while the option perfqr_e2e_rtl is 1, which the spec sets per test.
 */
export function rtlFixture( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? `mkdir -p ${ MU_PLUGINS } && cp ${ FIXTURES }/rtl.php ${ MU_PLUGINS }/perfqr-rtl.php`
			: `rm -f ${ MU_PLUGINS }/perfqr-rtl.php`
	);
}

export type MailCall = { subject: string; recipients: number; callers: string[] };

/** Test-only mail logger (tests/e2e/fixtures/mail-logger.php): `on` installs it with an empty log, `off` removes it. */
export function mailLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? `mkdir -p ${ MU_PLUGINS } && cp ${ FIXTURES }/mail-logger.php ${ MU_PLUGINS }/perfqr-mail-logger.php && rm -f ${ MAIL_LOG }`
			: `rm -f ${ MU_PLUGINS }/perfqr-mail-logger.php ${ MAIL_LOG }`
	);
}

/** The wp_mail() calls the logger has seen so far, then emptied. */
export function mailCalls(): MailCall[] {
	const lines = testsCli( `cat ${ MAIL_LOG } 2>/dev/null || true; rm -f ${ MAIL_LOG }` );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as MailCall );
}
