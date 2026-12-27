<?php
/**
 * The cart's and each category's quantity limits: what may still be added and what is missing (SPEC §9 component 16,
 * F11, F12).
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

	public const TERM_MIN = 'perfqr_total_min';

	public const TERM_MAX = 'perfqr_total_max';

	/**
	 * Category totals for this request, by excluded cart item key.
	 *
	 * @var array<string, array<int, array{name: string, quantity: int, min: int|null, max: int|null}>>
	 */
	private static array $categories = array();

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
		self::flush_categories();
	}

	/**
	 * Hook the clearing of the category totals when the cart changes. Called once from Plugin::boot().
	 */
	public static function register(): void {
		$events = array( 'woocommerce_cart_updated', 'woocommerce_add_to_cart', 'woocommerce_cart_item_removed', 'woocommerce_after_cart_item_quantity_update', 'woocommerce_cart_emptied' );
		foreach ( $events as $event ) {
			add_action( $event, array( self::class, 'flush_categories' ) );
		}
	}

	/**
	 * Forget the category totals worked out in this request.
	 */
	public static function flush_categories(): void {
		self::$categories = array();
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

	/**
	 * Each category with a total that the cart's products count toward, keyed by term id. A line counts once toward
	 * each of its product's categories and their ancestors; a variation counts toward its parent's categories.
	 *
	 * @param string $except_key A cart item key to leave out (the line being changed), or '' for none.
	 * @return array<int, array{name: string, quantity: int, min: int|null, max: int|null}>
	 */
	public static function category_totals( string $except_key = '' ): array {
		if ( isset( self::$categories[ $except_key ] ) ) {
			return self::$categories[ $except_key ];
		}
		$cart       = function_exists( 'WC' ) ? WC()->cart : null;
		$quantities = array();
		if ( $cart instanceof \WC_Cart ) {
			foreach ( $cart->get_cart() as $key => $item ) {
				$product = $item['data'] ?? null;
				if ( ( '' !== $except_key && $key === $except_key ) || ! $product instanceof \WC_Product ) {
					continue;
				}
				foreach ( self::categories_of( $product ) as $term_id ) {
					$quantities[ $term_id ] = ( $quantities[ $term_id ] ?? 0 ) + max( 0, (int) ( $item['quantity'] ?? 0 ) );
				}
			}
		}
		$totals = array();
		foreach ( self::limits_of( array_keys( $quantities ) ) as $term_id => $limits ) {
			$term               = get_term( $term_id, 'product_cat' );
			$totals[ $term_id ] = array(
				'name'     => $term instanceof \WP_Term ? wp_strip_all_tags( $term->name ) : '',
				'quantity' => $quantities[ $term_id ],
			) + $limits;
		}
		self::$categories[ $except_key ] = $totals;
		return $totals;
	}

	/**
	 * How many more items each limiting category of a product may take: its total maximum less what the cart
	 * already holds from it, never below 0. Empty when none of its categories has a total maximum.
	 *
	 * @param \WC_Product $product    The product or variation.
	 * @param string      $except_key A cart item key to leave out (the line being changed), or '' for none.
	 * @return array<int, int>
	 */
	public static function category_room( \WC_Product $product, string $except_key = '' ): array {
		$totals = self::category_totals( $except_key );
		$room   = array();
		foreach ( self::limits_of( self::categories_of( $product ) ) as $term_id => $limits ) {
			if ( null !== $limits['max'] ) {
				$room[ $term_id ] = max( 0, $limits['max'] - ( $totals[ $term_id ]['quantity'] ?? 0 ) );
			}
		}
		return $room;
	}

	/**
	 * How many more items each category below its total minimum needs. A category with nothing in the cart is
	 * never short (F12 Empty).
	 *
	 * @return array<int, int>
	 */
	public static function category_missing(): array {
		$missing = array();
		foreach ( self::category_totals() as $term_id => $total ) {
			if ( null !== $total['min'] && $total['quantity'] > 0 && $total['quantity'] < $total['min'] ) {
				$missing[ $term_id ] = $total['min'] - $total['quantity'];
			}
		}
		return $missing;
	}

	/**
	 * A product's categories and all their ancestors, each once. A variation's are its parent's.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @return int[]
	 */
	private static function categories_of( \WC_Product $product ): array {
		$source = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		// Reads the object term cache the product's own load filled.
		$terms = get_the_terms( $source, 'product_cat' );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$ids = wp_list_pluck( $terms, 'term_id' );
		// The parent map is an autoloaded option, so it costs no query (SPEC §10).
		$parents = array();
		foreach ( _get_term_hierarchy( 'product_cat' ) as $parent_id => $children ) {
			foreach ( $children as $child_id ) {
				$parents[ (int) $child_id ] = (int) $parent_id;
			}
		}
		$all = array();
		foreach ( $ids as $id ) {
			for ( $id = (int) $id; $id > 0 && ! isset( $all[ $id ] ); $id = $parents[ $id ] ?? 0 ) {
				$all[ $id ] = $id;
			}
		}
		return array_values( $all );
	}

	/**
	 * The total minimum and maximum of the categories that have one, keyed by term id. One meta read for all of
	 * them, which Resolver's read of the same chains has usually already made.
	 *
	 * @param int[] $term_ids The categories.
	 * @return array<int, array{min: int|null, max: int|null}>
	 */
	private static function limits_of( array $term_ids ): array {
		if ( ! $term_ids ) {
			return array();
		}
		update_meta_cache( 'term', $term_ids );
		$limits = array();
		foreach ( $term_ids as $term_id ) {
			$rule = Resolver::normalise(
				array(
					'min' => get_term_meta( $term_id, self::TERM_MIN, true ),
					'max' => get_term_meta( $term_id, self::TERM_MAX, true ),
				)
			);
			if ( null !== $rule['min'] || null !== $rule['max'] ) {
				$limits[ $term_id ] = array(
					'min' => $rule['min'],
					'max' => $rule['max'],
				);
			}
		}
		return $limits;
	}
}
