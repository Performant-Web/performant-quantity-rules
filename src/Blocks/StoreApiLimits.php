<?php
/**
 * The rule's minimum, maximum and step in the Store API (SPEC §9 component 10, F5; the limits half).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Blocks;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\StockLimit;
use Performant\QuantityRules\Rules\Store;

/**
 * Fills WooCommerce's Store API quantity filters, which the Cart block and any headless frontend read.
 * Signature of each: ( $value, WC_Product $product, array|null $cart_item ), from QuantityLimits.php.
 * The stricter value wins when another plugin also filters (SPEC §11), as Storefront\InputArgs does.
 */
final class StoreApiLimits {

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_store_api_product_quantity_minimum', array( self::class, 'minimum' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( self::class, 'maximum' ), 20, 2 );
		add_filter( 'woocommerce_store_api_product_quantity_multiple_of', array( self::class, 'multiple_of' ), 20, 2 );
	}

	/**
	 * The higher minimum; on a cart line never above what the line holds, so a broken line is flagged, not changed.
	 *
	 * @param mixed $value     The value so far.
	 * @param mixed $product   The product.
	 * @param mixed $cart_item The cart item, or null.
	 * @return mixed
	 */
	public static function minimum( $value, $product, $cart_item = null ) {
		$limits = self::limits( $product );
		if ( null === $limits || ! is_numeric( $value ) ) {
			return $value;
		}
		$min = max( (int) $value, $limits['min'] );
		if ( is_array( $cart_item ) && isset( $cart_item['quantity'] ) && (int) $cart_item['quantity'] > 0 ) {
			$min = min( $min, (int) $cart_item['quantity'] );
		}
		return $min;
	}

	/**
	 * The lower maximum, when the rule sets one.
	 *
	 * @param mixed $value   The value so far.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	public static function maximum( $value, $product ) {
		$limits = self::limits( $product );
		if ( null === $limits || null === $limits['max'] || ! is_numeric( $value ) ) {
			return $value;
		}
		return min( (int) $value, $limits['max'] );
	}

	/**
	 * The step; the least common multiple when another plugin has a different one.
	 *
	 * @param mixed $value   The value so far.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	public static function multiple_of( $value, $product ) {
		$limits = self::limits( $product );
		if ( null === $limits || $limits['step'] <= 1 || ! is_numeric( $value ) ) {
			return $value;
		}
		$theirs = (int) $value;
		$ours   = $limits['step'];
		if ( $theirs <= 1 || $theirs === $ours ) {
			return $ours;
		}
		$gcd = self::gcd( $ours, $theirs );
		return min( Store::MAX_VALUE, intdiv( $ours, $gcd ) * $theirs );
	}

	/**
	 * The limits, or null when there is no rule and stock does not override (then nothing is touched).
	 *
	 * @param mixed $product The product.
	 * @return array{min: int, max: int|null, step: int, only_left: int|null}|null
	 */
	private static function limits( $product ): ?array {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}
		$rules  = Resolver::rules( $product );
		$limits = StockLimit::limits( $product );
		if ( null === $rules['min'] && null === $rules['max'] && null === $rules['step'] && null === $limits['only_left'] ) {
			return null;
		}
		return $limits;
	}

	/**
	 * Greatest common divisor.
	 *
	 * @param int $a First.
	 * @param int $b Second.
	 */
	private static function gcd( int $a, int $b ): int {
		while ( 0 !== $b ) {
			$t = $b;
			$b = $a % $b;
			$a = $t;
		}
		return $a;
	}
}
