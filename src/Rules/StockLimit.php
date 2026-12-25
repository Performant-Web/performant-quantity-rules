<?php
/**
 * Applies stock, backorders and sold-individually to the rule (SPEC §9, F9, Must never 3 and 4).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Rules;

/**
 * Turns the resolved rule into the limits a cart line's total quantity must meet,
 * and the arithmetic every later check uses. No output, no hooks.
 */
final class StockLimit {

	/**
	 * The limits for a product or variation, from its resolved rule.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @return array{min: int, max: int|null, step: int, only_left: int|null}
	 */
	public static function limits( \WC_Product $product ): array {
		return self::apply( Resolver::rules( $product ), $product );
	}

	/**
	 * Apply stock to a rule.
	 *
	 * @param array<string, int|null> $rules   The rule: min, max and step, null is no rule.
	 * @param \WC_Product             $product The product or variation.
	 * @return array{min: int, max: int|null, step: int, only_left: int|null}
	 */
	public static function apply( array $rules, \WC_Product $product ): array {
		if ( $product->is_sold_individually() ) {
			// WooCommerce allows one per order; a rule above 1 would leave the product unbuyable (Must never 3).
			return self::shape( 1, 1, 1, null );
		}

		$step = max( 1, (int) ( $rules['step'] ?? 1 ) );
		$min  = max( 1, (int) ( $rules['min'] ?? 1 ) );
		$max  = isset( $rules['max'] ) ? (int) $rules['max'] : null;

		// "Sold in multiples of" counts from zero, and an HTML step counts from min, so min must be a multiple.
		$min = (int) ( ceil( $min / $step ) * $step );

		if ( null !== $max && $max < $min ) {
			// No quantity would be allowed: the maximum gives way (Must never 3; provisional, issue #10).
			$max = null;
		}

		// WooCommerce's own figure: -1 when stock is not managed or backorders are allowed.
		$stock = (int) $product->get_max_purchase_quantity();
		if ( $stock <= 0 ) {
			return self::shape( $min, $max, $step, null );
		}
		if ( $stock < $min || $stock < $step ) {
			// The last units can always be bought (Must never 4).
			return self::shape( 1, $stock, 1, $stock );
		}
		return self::shape( $min, null === $max ? $stock : min( $max, $stock ), $step, null );
	}

	/**
	 * Whether a cart line's total quantity meets the limits.
	 *
	 * @param array{min: int, max: int|null, step: int, only_left: int|null} $limits   From apply().
	 * @param int                                                            $quantity The line's total.
	 */
	public static function allows( array $limits, int $quantity ): bool {
		$step = max( 1, $limits['step'] );
		return $quantity >= 1
			&& $quantity >= $limits['min']
			&& ( null === $limits['max'] || $quantity <= $limits['max'] )
			&& 0 === $quantity % $step;
	}

	/**
	 * The largest allowed quantity under $quantity and the smallest above it, null when there is none.
	 *
	 * @param array{min: int, max: int|null, step: int, only_left: int|null} $limits   From apply().
	 * @param int                                                            $quantity The quantity asked for.
	 * @return array{below: int|null, above: int|null}
	 */
	public static function nearest( array $limits, int $quantity ): array {
		$step  = max( 1, $limits['step'] );
		$first = (int) ( ceil( max( 1, $limits['min'] ) / $step ) * $step );
		$last  = null === $limits['max'] ? null : intdiv( $limits['max'], $step ) * $step;

		$below = $quantity > 1 ? intdiv( $quantity - 1, $step ) * $step : 0;
		if ( null !== $last ) {
			$below = min( $below, $last );
		}

		$above = $quantity >= 0 ? ( intdiv( $quantity, $step ) + 1 ) * $step : $first;
		$above = max( $above, $first );

		return array(
			'below' => $below >= $first ? $below : null,
			'above' => null === $last || $above <= $last ? $above : null,
		);
	}

	/**
	 * The limits array, in one place so every return has the same keys in the same order.
	 *
	 * @param int      $min       Smallest allowed total.
	 * @param int|null $max       Largest allowed total, null for none.
	 * @param int      $step      Totals are multiples of this.
	 * @param int|null $only_left Units left when stock overrode the rule, else null.
	 * @return array{min: int, max: int|null, step: int, only_left: int|null}
	 */
	private static function shape( int $min, ?int $max, int $step, ?int $only_left ): array {
		return array(
			'min'       => $min,
			'max'       => $max,
			'step'      => $step,
			'only_left' => $only_left,
		);
	}
}
