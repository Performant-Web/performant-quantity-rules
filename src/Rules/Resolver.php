<?php
/**
 * Works out the effective rule for a product or variation (SPEC §9, F2, F3, F10).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Rules;

/**
 * Precedence, field by field: the variation, then its product, then the categories (nearest ancestor first).
 * Stock is not considered here; that is Rules\StockLimit.
 */
final class Resolver {

	private const POST_KEYS = array( '_perfqr_min', '_perfqr_max', '_perfqr_step', '_perfqr_roles' );
	private const TERM_KEYS = array( 'perfqr_min', 'perfqr_max', 'perfqr_step', 'perfqr_roles' );

	/**
	 * Results for this request, by product id and roles (SPEC §10: one lookup per product).
	 *
	 * @var array<string, array{min: int|null, max: int|null, step: int|null}>
	 */
	private static array $memo = array();

	/**
	 * Hook the memo clearing. Called once from Plugin::boot().
	 */
	public static function register(): void {
		foreach ( array( 'added', 'updated', 'deleted' ) as $event ) {
			add_action( $event . '_post_meta', array( self::class, 'on_post_meta' ), 10, 3 );
			add_action( $event . '_term_meta', array( self::class, 'on_term_meta' ), 10, 3 );
		}
		add_action( 'edited_product_cat', array( self::class, 'flush' ) );
		add_action( 'delete_product_cat', array( self::class, 'flush' ) );
		add_action( 'set_object_terms', array( self::class, 'on_set_object_terms' ), 10, 4 );
		// Post ids are per site: a memo kept across switch_to_blog() would give another site's rule to this site's product.
		add_action( 'switch_blog', array( self::class, 'flush' ) );
	}

	/**
	 * Forget every result.
	 */
	public static function flush(): void {
		self::$memo = array();
	}

	/**
	 * Clear when one of our product meta keys changes.
	 *
	 * @param mixed $meta_id  Unused.
	 * @param mixed $object_id Unused.
	 * @param mixed $meta_key The key.
	 */
	public static function on_post_meta( $meta_id, $object_id, $meta_key ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( in_array( $meta_key, self::POST_KEYS, true ) ) {
			self::flush();
		}
	}

	/**
	 * Clear when one of our category meta keys changes.
	 *
	 * @param mixed $meta_id  Unused.
	 * @param mixed $object_id Unused.
	 * @param mixed $meta_key The key.
	 */
	public static function on_term_meta( $meta_id, $object_id, $meta_key ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( in_array( $meta_key, self::TERM_KEYS, true ) ) {
			self::flush();
		}
	}

	/**
	 * Clear when a product's categories change.
	 *
	 * @param mixed $object_id Unused.
	 * @param mixed $terms     Unused.
	 * @param mixed $tt_ids    Unused.
	 * @param mixed $taxonomy  The taxonomy.
	 */
	public static function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( 'product_cat' === $taxonomy ) {
			self::flush();
		}
	}

	/**
	 * The effective rule for a product or variation, before stock.
	 *
	 * @param \WC_Product   $product The product or variation.
	 * @param \WP_User|null $user    Whose roles count; null is the current user.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	public static function rules( \WC_Product $product, ?\WP_User $user = null ): array {
		$roles = RoleRules::roles( $user );
		sort( $roles );
		$id = $product->get_id() . '|' . implode( ',', $roles );
		if ( isset( self::$memo[ $id ] ) ) {
			return self::$memo[ $id ];
		}

		$rules = self::resolve( $product, $roles );

		/**
		 * Filters the effective rule for a product, before stock.
		 *
		 * @param array       $rules   Array with min, max and step; null is no rule.
		 * @param \WC_Product $product The product or variation.
		 */
		$filtered = apply_filters( 'perfqr_rules', $rules, $product );
		$rules    = self::normalise( $filtered );

		self::$memo[ $id ] = $rules;
		return $rules;
	}

	/**
	 * Apply precedence without the filter.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @param string[]    $roles   The roles that count.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	private static function resolve( \WC_Product $product, array $roles ): array {
		$rules  = Store::product( $product );
		$source = $product;
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent instanceof \WC_Product ) {
				$source = $parent;
				$rules  = self::fill( $rules, self::level( Store::product_roles( $parent ), Store::product( $parent ), $roles ) );
			}
		} else {
			$rules = self::level( Store::product_roles( $product ), $rules, $roles );
		}

		if ( in_array( null, $rules, true ) ) {
			$rules = self::fill( $rules, self::categories_rule( $source->get_category_ids(), $roles ) );
		}
		return $rules;
	}

	/**
	 * One level: role fields replace the general ones; a blank role field keeps the general one.
	 *
	 * @param array<int, array{role: string, min: int|null, max: int|null, step: int|null}> $rows    Role rows.
	 * @param array<string, int|null>                                                       $general General rule.
	 * @param string[]                                                                      $roles   Roles that count.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	private static function level( array $rows, array $general, array $roles ): array {
		return self::fill( RoleRules::pick( $rows, $roles ), $general );
	}

	/**
	 * Take each blank field of $rules from $fallback.
	 *
	 * @param array<string, int|null> $rules    The rule so far.
	 * @param array<string, int|null> $fallback The next source.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	private static function fill( array $rules, array $fallback ): array {
		return array(
			'min'  => $rules['min'] ?? $fallback['min'],
			'max'  => $rules['max'] ?? $fallback['max'],
			'step' => $rules['step'] ?? $fallback['step'],
		);
	}

	/**
	 * The combined rule of several categories: highest minimum, lowest maximum, least common multiple of the steps.
	 *
	 * @param int[]    $category_ids The product's category ids.
	 * @param string[] $roles        The roles that count.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	private static function categories_rule( array $category_ids, array $roles ): array {
		$none = array(
			'min'  => null,
			'max'  => null,
			'step' => null,
		);
		if ( ! $category_ids ) {
			return $none;
		}

		// The parent map is an autoloaded option, so only the meta costs a query (SPEC §10).
		$parents = array();
		foreach ( _get_term_hierarchy( 'product_cat' ) as $parent_id => $children ) {
			foreach ( $children as $child_id ) {
				$parents[ (int) $child_id ] = (int) $parent_id;
			}
		}
		$chains = array();
		$all    = array();
		foreach ( $category_ids as $id ) {
			$chains[ $id ] = self::chain( (int) $id, $parents );
			$all           = array_merge( $all, $chains[ $id ] );
		}
		update_meta_cache( 'term', array_unique( $all ) );

		$mins  = array();
		$maxes = array();
		$steps = array();
		foreach ( $chains as $chain ) {
			$rule = self::inherited( $chain, $roles );
			if ( null !== $rule['min'] ) {
				$mins[] = $rule['min'];
			}
			if ( null !== $rule['max'] ) {
				$maxes[] = $rule['max'];
			}
			if ( null !== $rule['step'] ) {
				$steps[] = $rule['step'];
			}
		}
		return array(
			'min'  => $mins ? max( $mins ) : null,
			'max'  => $maxes ? min( $maxes ) : null,
			'step' => self::lcm( $steps ),
		);
	}

	/**
	 * A category and its ancestors, nearest first.
	 *
	 * @param int             $id      The category.
	 * @param array<int, int> $parents Parent id by category id.
	 * @return int[]
	 */
	private static function chain( int $id, array $parents ): array {
		$chain = array();
		while ( $id > 0 && ! in_array( $id, $chain, true ) ) {
			$chain[] = $id;
			$id      = $parents[ $id ] ?? 0;
		}
		return $chain;
	}

	/**
	 * One category's rule: each field from the nearest of it and its ancestors that has a value.
	 *
	 * @param int[]    $chain The category then its ancestors.
	 * @param string[] $roles The roles that count.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	private static function inherited( array $chain, array $roles ): array {
		$rule = array(
			'min'  => null,
			'max'  => null,
			'step' => null,
		);
		foreach ( $chain as $term_id ) {
			$rule = self::fill( $rule, self::level( Store::term_roles( $term_id ), Store::term( $term_id ), $roles ) );
		}
		return $rule;
	}

	/**
	 * Least common multiple, or null for none or when it passes the largest allowed value.
	 *
	 * @param int[] $steps The steps.
	 * @return int|null
	 */
	public static function lcm( array $steps ): ?int {
		if ( ! $steps ) {
			return null;
		}
		$lcm = 1;
		foreach ( $steps as $step ) {
			$a = $lcm;
			$b = $step;
			while ( 0 !== $b ) {
				$t = $a % $b;
				$a = $b;
				$b = $t;
			}
			$lcm = intdiv( $lcm, $a ) * $step;
			if ( $lcm > Store::MAX_VALUE ) {
				return null;
			}
		}
		return $lcm;
	}

	/**
	 * Make a filtered rule safe: each field a whole number from 1 to the largest value, else null.
	 * TotalLimits uses it for the cart limits too, so a filter's value is read the same way everywhere.
	 *
	 * @param mixed $rules Whatever a filter returned.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	public static function normalise( mixed $rules ): array {
		$rules = is_array( $rules ) ? $rules : array();
		$out   = array();
		foreach ( Store::FIELDS as $field ) {
			$value         = $rules[ $field ] ?? null;
			$whole         = is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^[0-9]{1,9}$/', trim( $value ) ) );
			$out[ $field ] = ( $whole && (int) $value >= 1 && (int) $value <= Store::MAX_VALUE ) ? (int) $value : null;
		}
		return $out;
	}
}
