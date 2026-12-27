<?php
/**
 * Reads, parses and writes the rule fields on products, variations and categories (SPEC §9, F1).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Rules;

/**
 * Static helpers only. A rule is array{ min: int|null, max: int|null, step: int|null }; null means blank.
 */
final class Store {

	public const FIELDS = array( 'min', 'max', 'step' );

	/**
	 * The largest value a field may hold: large enough for any pallet, small enough for the step arithmetic later.
	 */
	public const MAX_VALUE = 999999999;

	/**
	 * What a shopper or owner sees when a field is refused (F1). Plain words that name the field.
	 *
	 * @var array<string, string>
	 */
	private const ERRORS = array(
		'min'  => 'Minimum quantity must be a whole number from 1 to 999,999,999, or blank.',
		'max'  => 'Maximum quantity must be a whole number from 1 to 999,999,999, or blank.',
		'step' => 'Sold in multiples of must be a whole number from 1 to 999,999,999, or blank.',
	);

	/**
	 * Read the rule stored on a product or variation.
	 *
	 * @param \WC_Product $product The product or variation.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	public static function product( \WC_Product $product ): array {
		$rule = array();
		foreach ( self::FIELDS as $field ) {
			$rule[ $field ] = self::stored( $product->get_meta( '_perfqr_' . $field, true ) );
		}
		return $rule;
	}

	/**
	 * Read the rule stored on a category.
	 *
	 * @param int $term_id The product category's term id.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	public static function term( int $term_id ): array {
		$rule = array();
		foreach ( self::FIELDS as $field ) {
			$rule[ $field ] = self::stored( get_term_meta( $term_id, 'perfqr_' . $field, true ) );
		}
		return $rule;
	}

	/**
	 * Read the role rows stored on a product (a variation has none).
	 *
	 * @param \WC_Product $product The product.
	 * @return array<int, array{role: string, min: int|null, max: int|null, step: int|null}>
	 */
	public static function product_roles( \WC_Product $product ): array {
		return self::role_rows( $product->get_meta( '_perfqr_roles', true ) );
	}

	/**
	 * Read the role rows stored on a category.
	 *
	 * @param int $term_id The product category's term id.
	 * @return array<int, array{role: string, min: int|null, max: int|null, step: int|null}>
	 */
	public static function term_roles( int $term_id ): array {
		return self::role_rows( get_term_meta( $term_id, 'perfqr_roles', true ) );
	}

	/**
	 * Check a submitted rule. Nothing is stored when any field is refused, so `values` is then empty.
	 *
	 * @param array<string, mixed> $raw The submitted fields, already unslashed. Missing keys count as blank.
	 * @return array{values: array<string, int|null>, errors: array<string, string>}
	 */
	public static function parse( array $raw ): array {
		$values = array();
		$errors = array();
		foreach ( self::FIELDS as $field ) {
			$value = self::parse_value( $raw[ $field ] ?? '' );
			if ( false === $value ) {
				$errors[ $field ] = self::ERRORS[ $field ];
			} else {
				$values[ $field ] = $value;
			}
		}

		if ( $errors ) {
			return array(
				'values' => array(),
				'errors' => $errors,
			);
		}
		return array(
			'values' => $values,
			'errors' => array(),
		);
	}

	/**
	 * Write a parsed rule to a product or variation. Does not save: the caller's save writes it.
	 *
	 * @param \WC_Product             $product The product or variation.
	 * @param array<string, int|null> $values  A rule from parse().
	 */
	public static function set_product( \WC_Product $product, array $values ): void {
		foreach ( self::FIELDS as $field ) {
			$key     = '_perfqr_' . $field;
			$value   = $values[ $field ] ?? null;
			$current = (string) $product->get_meta( $key, true );
			if ( self::as_string( $value ) === $current ) {
				continue;
			}
			if ( null === $value ) {
				$product->delete_meta_data( $key );
			} else {
				$product->update_meta_data( $key, (string) $value );
			}
		}
	}

	/**
	 * Write a parsed rule to a category. Writes only the fields that changed, and nothing to a term that does not exist.
	 *
	 * @param positive-int            $term_id The product category's term id.
	 * @param array<string, int|null> $values  A rule from parse().
	 */
	public static function save_term( int $term_id, array $values ): void {
		// One read for all three keys: each write clears the term-meta cache, so reading per field would query again.
		$stored  = get_term_meta( $term_id );
		$changed = array();
		foreach ( self::FIELDS as $field ) {
			$key   = 'perfqr_' . $field;
			$value = $values[ $field ] ?? null;
			if ( self::as_string( $value ) !== (string) ( $stored[ $key ][0] ?? '' ) ) {
				$changed[ $key ] = $value;
			}
		}

		if ( ! $changed ) {
			return;
		}
		// WordPress would store meta for a deleted term, so check the term before the first write.
		if ( ! get_term( $term_id, 'product_cat' ) instanceof \WP_Term ) {
			return;
		}
		foreach ( $changed as $key => $value ) {
			if ( null === $value ) {
				delete_term_meta( $term_id, $key );
			} else {
				update_term_meta( $term_id, $key, (string) $value );
			}
		}
	}

	/**
	 * Check a submitted "Rules for roles" table. Any refused row refuses the whole table: `values` is then empty.
	 * A row with no role is skipped, which is how a row is removed.
	 *
	 * @param array<mixed> $raw The submitted rows, already unslashed: each array{role, min, max, step}.
	 * @return array{values: list<array{role: string, min: int|null, max: int|null, step: int|null}>, errors: list<string>}
	 */
	public static function parse_roles( array $raw ): array {
		$names  = self::role_names();
		$values = array();
		$errors = array();
		foreach ( $raw as $row ) {
			$row  = is_array( $row ) ? $row : array();
			$role = is_scalar( $row['role'] ?? null ) ? trim( (string) $row['role'] ) : '';
			if ( '' === $role ) {
				continue;
			}
			$name = $names[ $role ] ?? $role;
			if ( ! isset( $names[ $role ] ) ) {
				/* translators: %s: the role name. */
				$errors[] = sprintf( __( 'Rules for roles: %s is not a role on this site.', 'performant-quantity-rules-for-woocommerce' ), $name );
				continue;
			}
			if ( in_array( $role, array_column( $values, 'role' ), true ) ) {
				/* translators: %s: the role name. */
				$errors[] = sprintf( __( 'Rules for roles: %s is listed twice.', 'performant-quantity-rules-for-woocommerce' ), $name );
				continue;
			}
			$parsed = self::parse( $row );
			foreach ( $parsed['errors'] as $message ) {
				/* translators: 1: the role name, 2: what is wrong with the field. */
				$errors[] = sprintf( __( 'Rules for roles, %1$s: %2$s', 'performant-quantity-rules-for-woocommerce' ), $name, $message );
			}
			$values[] = array(
				'role' => $role,
				'min'  => $parsed['values']['min'] ?? null,
				'max'  => $parsed['values']['max'] ?? null,
				'step' => $parsed['values']['step'] ?? null,
			);
		}
		return $errors ? array(
			'values' => array(),
			'errors' => array_values( array_unique( $errors ) ),
		) : array(
			'values' => $values,
			'errors' => array(),
		);
	}

	/**
	 * The roles a row may name, keyed by role: the site's registered roles, translated, then "guest".
	 *
	 * @return array<string, string>
	 */
	public static function role_names(): array {
		$names                     = array_map( 'translate_user_role', wp_roles()->get_names() );
		$names[ RoleRules::GUEST ] = __( 'Guest (not logged in)', 'performant-quantity-rules-for-woocommerce' );
		return $names;
	}

	/**
	 * Write parsed role rows to a product. No rows deletes the key; it is never stored empty. Does not save.
	 *
	 * @param \WC_Product                                                             $product The product.
	 * @param list<array{role: string, min: int|null, max: int|null, step: int|null}> $rows    Rows from parse_roles().
	 */
	public static function set_product_roles( \WC_Product $product, array $rows ): void {
		if ( self::product_roles( $product ) === $rows ) {
			return;
		}
		if ( $rows ) {
			$product->update_meta_data( '_perfqr_roles', $rows );
		} else {
			$product->delete_meta_data( '_perfqr_roles' );
		}
	}

	/**
	 * Write parsed role rows to a category. No rows deletes the key; nothing is written to a term that does not exist.
	 *
	 * @param positive-int                                                            $term_id The product category's term id.
	 * @param list<array{role: string, min: int|null, max: int|null, step: int|null}> $rows    Rows from parse_roles().
	 */
	public static function save_term_roles( int $term_id, array $rows ): void {
		if ( self::term_roles( $term_id ) === $rows || ! get_term( $term_id, 'product_cat' ) instanceof \WP_Term ) {
			return;
		}
		if ( $rows ) {
			update_term_meta( $term_id, 'perfqr_roles', $rows );
		} else {
			delete_term_meta( $term_id, 'perfqr_roles' );
		}
	}

	/**
	 * Role rows from a stored value; anything that is not a list of rows with a role reads as no rows.
	 *
	 * @param mixed $stored The raw meta value.
	 * @return array<int, array{role: string, min: int|null, max: int|null, step: int|null}>
	 */
	private static function role_rows( mixed $stored ): array {
		$rows = array();
		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['role'] ?? null ) || '' === $row['role'] ) {
				continue;
			}
			$rows[] = array(
				'role' => $row['role'],
				'min'  => self::stored( $row['min'] ?? null ),
				'max'  => self::stored( $row['max'] ?? null ),
				'step' => self::stored( $row['step'] ?? null ),
			);
		}
		return $rows;
	}

	/**
	 * A stored value as a whole number, or null when it is blank or not a valid rule value.
	 *
	 * @param mixed $stored The raw meta value.
	 * @return int|null
	 */
	private static function stored( mixed $stored ): ?int {
		$value = self::parse_value( $stored );
		return is_int( $value ) ? $value : null;
	}

	/**
	 * One submitted value: an int, null for blank, or false when it is refused.
	 *
	 * @param mixed $input The raw value.
	 * @return int|null|false
	 */
	private static function parse_value( mixed $input ): int|null|false {
		if ( ! is_scalar( $input ) ) {
			return false;
		}
		$text = trim( (string) $input );
		if ( '' === $text ) {
			return null;
		}
		if ( ! preg_match( '/^[0-9]+$/', $text ) ) {
			return false;
		}
		$number = (int) $text;
		return ( $number >= 1 && $number <= self::MAX_VALUE ) ? $number : false;
	}

	/**
	 * The value as the string WordPress stores it, or '' for null.
	 *
	 * @param int|null $value The rule value.
	 * @return string
	 */
	private static function as_string( ?int $value ): string {
		return null === $value ? '' : (string) $value;
	}
}
