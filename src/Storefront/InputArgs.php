<?php
/**
 * The quantity field's attributes, variation data and "Only N left" text (SPEC §9 component 7, F1, F2, F4, F9).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Storefront;

use Performant\QuantityRules\Messages;
use Performant\QuantityRules\Rules\StockLimit;

/**
 * Fills WooCommerce's quantity input args, variation data and availability text with the rule.
 * Hooks are added at boot but do nothing until WooCommerce calls them.
 */
final class InputArgs {

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_quantity_input_args', array( self::class, 'input_args' ), 20, 2 );
		add_filter( 'woocommerce_available_variation', array( self::class, 'variation_data' ), 20, 3 );
		add_filter( 'woocommerce_get_availability_text', array( self::class, 'availability_text' ), 20, 2 );
	}

	/**
	 * Merge the rule into the field's args; the stricter value wins (SPEC §11).
	 *
	 * @param mixed $args    WooCommerce's args.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	public static function input_args( $args, $product ) {
		if ( ! is_array( $args ) || ! $product instanceof \WC_Product ) {
			return $args;
		}
		$limits  = StockLimit::limits( $product );
		$in_cart = function_exists( 'is_cart' ) && is_cart();
		$grouped = isset( $args['input_name'] ) && is_string( $args['input_name'] ) && str_starts_with( $args['input_name'], 'quantity[' );

		$current = isset( $args['input_value'] ) ? (int) $args['input_value'] : 0;
		$min     = max( (int) ( $args['min_value'] ?? 0 ), $limits['min'] );
		if ( $grouped ) {
			// A minimum on one child must not make the whole grouped product unbuyable (Must never 3).
			$min = (int) ( $args['min_value'] ?? 0 );
		} elseif ( $in_cart && $current > 0 ) {
			// A line that no longer fits shows its real quantity and never blocks the update (Must never 2).
			$min = min( $min, $current );
		}

		$existing_max = isset( $args['max_value'] ) && is_numeric( $args['max_value'] ) ? (int) $args['max_value'] : 0;
		$max          = $args['max_value'] ?? '';
		if ( null !== $limits['max'] ) {
			$max = $existing_max > 0 ? min( $existing_max, $limits['max'] ) : $limits['max'];
		}

		$args['min_value'] = $min;
		$args['max_value'] = $max;
		if ( $limits['step'] > 1 ) {
			$args['step'] = $limits['step'];
		}
		if ( ! $in_cart && ! $grouped && $current < $min ) {
			// The page's default, not a change to anything the shopper chose.
			$args['input_value'] = $min;
		}
		return $args;
	}

	/**
	 * Put the variation's limits in the data WooCommerce's script applies on a pick (F2).
	 *
	 * @param mixed $data      The variation data.
	 * @param mixed $product   The variable product.
	 * @param mixed $variation The variation.
	 * @return mixed
	 */
	public static function variation_data( $data, $product, $variation ) {
		if ( ! is_array( $data ) || ! $variation instanceof \WC_Product ) {
			return $data;
		}
		$limits              = StockLimit::limits( $variation );
		$data['min_qty']     = $limits['min'];
		$data['max_qty']     = null === $limits['max'] ? '' : $limits['max'];
		$data['perfqr_step'] = $limits['step'];
		return $data;
	}

	/**
	 * "Only N left" whenever stock overrode the rule (F9, Must never 4).
	 *
	 * @param mixed $text    WooCommerce's text.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	public static function availability_text( $text, $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return $text;
		}
		$limits = StockLimit::limits( $product );
		if ( null === $limits['only_left'] ) {
			return $text;
		}
		$message = Messages::text(
			'only_left',
			array(
				'product' => $product,
				'count'   => $limits['only_left'],
			)
		);
		return '' === $message ? $text : $message;
	}
}
