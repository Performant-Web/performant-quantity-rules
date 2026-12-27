<?php
/**
 * The public read of a product's effective rule, for other plugins such as a quantity calculator (SPEC §9, F10).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules;

use Performant\QuantityRules\Rules\Resolver;

/**
 * Behind the global perfqr_get_rules() in functions.php. Returns the rule the way the shopper's cart sees it,
 * before stock is considered, so a caller can show the pack size even when stock is low.
 */
final class Api {

	/**
	 * The answer when there is no rule or the input is not a product.
	 *
	 * @return array{min: null, max: null, step: null}
	 */
	private static function none(): array {
		return array(
			'min'  => null,
			'max'  => null,
			'step' => null,
		);
	}

	/**
	 * The effective rule for a product or variation.
	 *
	 * @param \WC_Product|int   $product A product or variation, or its id. Anything else gives no rule.
	 * @param \WP_User|int|null $user    Whose roles count; anything else is the current user.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	public static function get_rules( $product, $user = null ): array {
		if ( is_int( $product ) ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product instanceof \WC_Product ) {
			return self::none();
		}
		if ( is_int( $user ) ) {
			$user = get_userdata( $user );
		}
		return Resolver::rules( $product, $user instanceof \WP_User ? $user : null );
	}
}
