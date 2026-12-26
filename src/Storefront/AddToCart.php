<?php
/**
 * The server check when an item is added to the cart (SPEC §9 component 8, F4, F7, F9).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Storefront;

use Performant\QuantityRules\Messages;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\StockLimit;

/**
 * Refuses an add to cart whose line total breaks the rule, whatever sent it: the product page, a shop page by AJAX,
 * a theme's own field or a request without the field.
 */
final class AddToCart {

	/**
	 * Add the hook. Not limited to admin or to the product page: AJAX add to cart runs through wc-ajax.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_add_to_cart_validation', array( self::class, 'validate' ), 20, 4 );
	}

	/**
	 * Refuse the add when the line's total would break the rule; the cart is then left as it was (Must never 1, 2).
	 *
	 * @param mixed $passed       Whether earlier checks passed.
	 * @param mixed $product_id   The product id.
	 * @param mixed $quantity     The quantity being added.
	 * @param mixed $variation_id The variation id, or 0.
	 * @return mixed
	 */
	public static function validate( $passed, $product_id = 0, $quantity = 1, $variation_id = 0 ) {
		if ( ! $passed ) {
			return $passed;
		}
		$id      = (int) $variation_id > 0 ? (int) $variation_id : (int) $product_id;
		$product = wc_get_product( $id );
		if ( ! $product instanceof \WC_Product ) {
			return $passed;
		}

		$rules  = Resolver::rules( $product );
		$limits = StockLimit::limits( $product );
		// No rule and no stock cap: nothing to check, so return before reading the cart (SPEC §10). Sold individually
		// is a limit of its own (one per order), so it still goes on to Messages.
		if ( null === $rules['min'] && null === $rules['max'] && null === $rules['step'] && null === $limits['only_left']
			&& ! $product->is_sold_individually() ) {
			return $passed;
		}
		$in_cart = self::in_cart( (int) $product_id, (int) $variation_id );
		$text    = Messages::for_quantity( $product, $limits, (int) $quantity + $in_cart, $in_cart );
		if ( '' === $text ) {
			return $passed;
		}
		wc_add_notice( esc_html( $text ), 'error' );
		return false;
	}

	/**
	 * Units of the same product or variation already in the cart, summed over every line (read from memory, no query).
	 *
	 * @param int    $product_id   The product id.
	 * @param int    $variation_id The variation id, or 0.
	 * @param string $except_key   A cart line to leave out (the line being updated).
	 */
	public static function in_cart( int $product_id, int $variation_id, string $except_key = '' ): int {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0;
		}
		$total = 0;
		foreach ( WC()->cart->get_cart() as $key => $line ) {
			if ( (string) $key === $except_key ) {
				continue;
			}
			$same = $variation_id > 0
				? (int) ( $line['variation_id'] ?? 0 ) === $variation_id
				: (int) ( $line['product_id'] ?? 0 ) === $product_id && 0 === (int) ( $line['variation_id'] ?? 0 );
			if ( $same ) {
				$total += (int) ( $line['quantity'] ?? 0 );
			}
		}
		return $total;
	}
}
