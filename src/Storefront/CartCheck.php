<?php
/**
 * The classic cart checks: the "Update cart" check and the whole-cart check (SPEC §9 component 9, F5, F6).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Storefront;

use Performant\QuantityRules\Messages;
use Performant\QuantityRules\Rules\StockLimit;

/**
 * Refuses a cart update off the rule and flags lines a changed rule now breaks. Never changes a quantity (Must never 2).
 * The Cart and Checkout blocks are Blocks\StoreApiLimits'.
 */
final class CartCheck {

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_update_cart_validation', array( self::class, 'validate_update' ), 20, 4 );
		add_action( 'woocommerce_check_cart_items', array( self::class, 'check_cart' ) );
	}

	/**
	 * Refuse a line update whose total would break the rule; WooCommerce then keeps the old quantity.
	 *
	 * @param mixed $passed        Whether earlier checks passed.
	 * @param mixed $cart_item_key The cart line key.
	 * @param mixed $values        The cart line.
	 * @param mixed $quantity      The new quantity.
	 * @return mixed
	 */
	public static function validate_update( $passed, $cart_item_key = '', $values = array(), $quantity = 0 ) {
		if ( ! $passed || (int) $quantity <= 0 || ! is_array( $values ) || ! isset( $values['data'] ) || ! $values['data'] instanceof \WC_Product ) {
			return $passed;
		}
		$product = $values['data'];
		$others  = AddToCart::in_cart( (int) ( $values['product_id'] ?? 0 ), (int) ( $values['variation_id'] ?? 0 ), (string) $cart_item_key );
		$text    = Messages::for_quantity( $product, StockLimit::limits( $product ), (int) $quantity + $others, $others );
		if ( '' === $text ) {
			return $passed;
		}
		wc_add_notice( esc_html( $text ), 'error' );
		return false;
	}

	/**
	 * Flag each line whose product's total across lines breaks the rule. WooCommerce refuses checkout while an error stands.
	 */
	public static function check_cart(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$totals = array();
		foreach ( WC()->cart->get_cart() as $line ) {
			$id            = (int) ( $line['variation_id'] ?? 0 ) > 0 ? (int) $line['variation_id'] : (int) ( $line['product_id'] ?? 0 );
			$totals[ $id ] = ( $totals[ $id ] ?? 0 ) + (int) ( $line['quantity'] ?? 0 );
		}
		$shown = array_map( static fn( $n ) => wp_strip_all_tags( $n['notice'] ), wc_get_notices( 'error' ) );
		foreach ( WC()->cart->get_cart() as $line ) {
			$product = $line['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$id   = $product->get_id();
			$text = Messages::for_quantity( $product, StockLimit::limits( $product ), $totals[ $id ] ?? 0 );
			if ( '' === $text || in_array( $text, $shown, true ) ) {
				continue;
			}
			$shown[] = $text;
			wc_add_notice( esc_html( $text ), 'error' );
		}
	}
}
