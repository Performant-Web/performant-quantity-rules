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
