<?php
/**
 * Global functions for other plugins. Loaded by Plugin::boot() once WooCommerce is confirmed (SPEC §9).
 *
 * @package Performant\QuantityRules
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perfqr_get_rules' ) ) {
	/**
	 * The effective quantity rule for a product or variation, before stock: min, max and step, each an integer or null.
	 *
	 * The step is the pack size ("sold in multiples of"): a quantity calculator can use it as its increment.
	 * Filter the result with `perfqr_rules`. Check `function_exists( 'perfqr_get_rules' )` before calling.
	 *
	 * @param \WC_Product|int   $product A product or variation, or its id.
	 * @param \WP_User|int|null $user    Whose roles count (role rows, F13); anything else is the current user.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	function perfqr_get_rules( $product, $user = null ): array {
		return \Performant\QuantityRules\Api::get_rules( $product, $user );
	}
}
