import { testsCli } from './debug-log';

/**
 * Orders the shop holds: legacy shop_order posts plus rows in the HPOS table.
 * No fallback on purpose: a missing table fails the spec loudly instead of counting as 0.
 */
export function orderCount(): number {
	return testsCli(
		'set -e; wp post list --post_type=shop_order --post_status=any --format=count; wp db query "SELECT COUNT(*) FROM $(wp db prefix)wc_orders" --skip-column-names'
	)
		.trim()
		.split( '\n' )
		.map( Number )
		.reduce( ( a, b ) => a + b, 0 );
}
