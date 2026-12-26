import { testsCli } from './debug-log';

// The quantity-rules lab (SPEC §12): a store to test against. Fixtures live in tests/fixtures/.
const PLUGIN = 'wp-content/plugins/performant-quantity-rules-for-woocommerce';
const FIXTURES = `${ PLUGIN }/tests/fixtures`;
const THEME = 'perfqr-lab-classic';
const BLOCK_THEME = 'twentytwentyfive';

export type LabProduct = { sku: string; name: string; slug: string };
export type LabUrls = Record< string, { id: number; url: string } >;

/** Mirrors the table at the top of tests/fixtures/qr-lab/products.php. */
export const LAB_PRODUCTS: readonly LabProduct[] = [
	{ sku: 'qrlab-01', name: 'Lab box of 6', slug: 'lab-box-of-6' },
	{ sku: 'qrlab-02', name: 'Lab min 6, 4 in stock', slug: 'lab-min-6-4-in-stock' },
	{ sku: 'qrlab-03', name: 'Lab step 6, 4 in stock', slug: 'lab-step-6-4-in-stock' },
	{ sku: 'qrlab-04', name: 'Lab min 6, backorders', slug: 'lab-min-6-backorders' },
	{ sku: 'qrlab-05', name: 'Lab max 50', slug: 'lab-max-50' },
	{ sku: 'qrlab-06', name: 'Lab in boxes', slug: 'lab-in-boxes' },
	{ sku: 'qrlab-07', name: 'Lab own min 2 in boxes', slug: 'lab-own-min-2-in-boxes' },
	{ sku: 'qrlab-08', name: 'Lab fours and sixes', slug: 'lab-fours-and-sixes' },
	{ sku: 'qrlab-09', name: 'Lab in child category', slug: 'lab-in-child-category' },
	{ sku: 'qrlab-10', name: 'Lab variable', slug: 'lab-variable' },
	{ sku: 'qrlab-11', name: 'Lab no rule', slug: 'lab-no-rule' },
	{ sku: 'qrlab-12', name: 'Lab sold individually', slug: 'lab-sold-individually' },
	{ sku: 'qrlab-13', name: 'Lab cannot be met', slug: 'lab-cannot-be-met' },
	{ sku: 'qrlab-14', name: 'Lab one and one', slug: 'lab-one-and-one' },
];

function evalFile( file: string, ...args: string[] ): string {
	return testsCli( `wp eval-file ${ FIXTURES }/qr-lab/${ file } ${ args.join( ' ' ) }` );
}

/** Set the store up, install the classic theme and create the products; returns their ids and URLs. */
export function labUp( { cart }: { cart: 'classic' | 'block' } ): LabUrls {
	testsCli(
		`active="$(wp theme list --status=active --field=name)"; ` +
			`if [ "$active" != "${ THEME }" ]; then wp option update qrlab_previous_theme "$active"; fi; ` +
			`rm -rf wp-content/themes/${ THEME } && cp -r ${ FIXTURES }/themes/${ THEME } wp-content/themes/${ THEME }`
	);
	evalFile( 'store.php', `cart=${ cart }` );
	return JSON.parse( evalFile( 'products.php', 'small' ) ) as LabUrls;
}

export function useTheme( theme: 'block' | 'classic' | 'replaces-input' ): void {
	if ( theme === 'block' ) {
		if ( ! testsCli( `wp theme list --field=name` ).split( '\n' ).includes( BLOCK_THEME ) ) {
			throw new Error( `the block theme ${ BLOCK_THEME } is not installed` );
		}
		testsCli( `wp theme activate ${ BLOCK_THEME }` );
		return;
	}
	testsCli( `wp option update qrlab_replace_input ${ theme === 'replaces-input' ? 'yes' : 'no' } && wp theme activate ${ THEME }` );
}

export function useCart( cart: 'classic' | 'block' ): void {
	evalFile( 'store.php', `cart=${ cart }` );
}

/** Remove the products, restore the earlier theme, and delete the lab's theme folder and options. */
export function labDown(): void {
	evalFile( 'products.php', 'remove' );
	testsCli(
		`previous="$(wp option get qrlab_previous_theme 2>/dev/null)"; ` +
			`wp theme activate "\${previous:-${ BLOCK_THEME }}"; ` +
			`rm -rf wp-content/themes/${ THEME }; ` +
			`for option in qrlab_replace_input qrlab_previous_theme theme_mods_perfqr-lab-classic; do wp option delete "$option" >/dev/null 2>&1 || true; done`
	);
}
