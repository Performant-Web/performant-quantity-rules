<?php
/**
 * The whole cart's quantity limits: what the cart may still take and what it still lacks (SPEC §9 component 16, F11).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Rules;

/**
 * Static helpers only. Reads the cart in memory; the options are read once per request, on first use, never on a
 * page load by themselves (SPEC §10).
 */
final class TotalLimits {

	public const MIN_OPTION = 'perfqr_cart_min';

	public const MAX_OPTION = 'perfqr_cart_max';

	/**
	 * The limits for this request, once read.
	 *
	 * @var array{min: int|null, max: int|null}|null
	 */
	private static ?array $limits = null;

	/**
	 * The cart minimum and maximum, each a whole number or null (no limit), after the perfqr_cart_limits filter.
	 *
	 * @return array{min: int|null, max: int|null}
	 */
	public static function cart_limits(): array {
		if ( null === self::$limits ) {
			// One query for both options: neither is autoloaded.
			wp_prime_option_caches( array( self::MIN_OPTION, self::MAX_OPTION ) );
			$stored = array(
				'min' => get_option( self::MIN_OPTION, '' ),
				'max' => get_option( self::MAX_OPTION, '' ),
			);

			/**
			 * Filters the cart minimum and maximum quantity.
			 *
			 * @param array{min: int|string|null, max: int|string|null} $stored The stored values; blank is no limit.
			 */
			$rule         = Resolver::normalise( apply_filters( 'perfqr_cart_limits', $stored ) );
			self::$limits = array(
				'min' => $rule['min'],
				'max' => $rule['max'],
			);
		}
		return self::$limits;
	}

	/**
	 * Forget the limits read in this request, so the next call reads them again.
	 */
	public static function flush(): void {
		self::$limits = null;
	}

	/**
	 * The total quantity of the cart's lines.
	 *
	 * @param string $except_key A cart item key to leave out (the line being changed), or '' for none.
	 */
	public static function cart_quantity( string $except_key = '' ): int {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;
		if ( ! $cart instanceof \WC_Cart ) {
			return 0;
		}
		$total = 0;
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( '' !== $except_key && $key === $except_key ) {
				continue;
			}
			$total += max( 0, (int) ( $item['quantity'] ?? 0 ) );
		}
		return $total;
	}

	/**
	 * How many more items the cart may take: the maximum less the cart, never below 0. Null with no maximum.
	 *
	 * @param string $except_key A cart item key to leave out (the line being changed), or '' for none.
	 */
	public static function cart_room( string $except_key = '' ): ?int {
		$max = self::cart_limits()['max'];
		if ( null === $max ) {
			return null;
		}
		return max( 0, $max - self::cart_quantity( $except_key ) );
	}

	/**
	 * How many more items the cart needs to reach the minimum. 0 with no minimum, and for an empty cart (F11 Empty).
	 */
	public static function cart_missing(): int {
		$min = self::cart_limits()['min'];
		if ( null === $min ) {
			return 0;
		}
		$quantity = self::cart_quantity();
		return 0 === $quantity ? 0 : max( 0, $min - $quantity );
	}
}
