<?php
/**
 * Sets the rule on a theme's own quantity field (SPEC §9 component 12, F7).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Storefront;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\StockLimit;

/**
 * Loads one small script, only on a product page whose product or a variation has a rule (Must never 6).
 */
final class FieldFixer {

	private const HANDLE = 'perfqr-field-fixer';

	/**
	 * Add the hook. Front end only.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueue the script and the rule's numbers, when this page has a rule.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product instanceof \WC_Product || ! self::has_rule( $product ) ) {
			return;
		}
		$src = plugins_url( 'assets/js/field-fixer.js', PERFQR_FILE );
		if ( '' === $src ) {
			return;
		}
		wp_register_script(
			self::HANDLE,
			$src,
			array(),
			PERFQR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$limits = StockLimit::limits( $product );
		$data   = array(
			'min'  => $limits['min'],
			'max'  => $limits['max'],
			'step' => $limits['step'],
		);
		wp_add_inline_script( self::HANDLE, 'window.perfqrRule=' . wp_json_encode( $data ) . ';', 'before' );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Whether the product or any of its variations has a rule or a stock override.
	 *
	 * @param \WC_Product $product The product.
	 */
	private static function has_rule( \WC_Product $product ): bool {
		$products = array( $product );
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child instanceof \WC_Product ) {
					$products[] = $child;
				}
			}
		}
		foreach ( $products as $item ) {
			if ( array_filter( Resolver::rules( $item ), 'is_int' ) || null !== StockLimit::limits( $item )['only_left'] ) {
				return true;
			}
		}
		return false;
	}
}
