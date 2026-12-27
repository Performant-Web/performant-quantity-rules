<?php
/**
 * The cart minimum and maximum fields in WooCommerce > Settings > Products > General (SPEC §9 component 18, F11).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Admin;

use Performant\QuantityRules\Rules\Store;
use Performant\QuantityRules\Rules\TotalLimits;

/**
 * Adds the two fields to the "Quantity rules" block that Lifecycle draws, and checks them on save. WooCommerce's
 * settings API saves them, with its own nonce and the manage_woocommerce capability.
 */
final class TotalFields {

	private const BLOCK = 'perfqr_options';

	/**
	 * Hook the settings and their checks. Called from Plugin::boot() in the admin.
	 */
	public static function register(): void {
		// After Lifecycle::settings (10), which draws the block.
		add_filter( 'woocommerce_get_settings_products', array( self::class, 'settings' ), 11, 2 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . TotalLimits::MIN_OPTION, array( self::class, 'sanitize_min' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . TotalLimits::MAX_OPTION, array( self::class, 'sanitize_max' ), 10, 3 );
	}

	/**
	 * Put the two fields before the end of our block in the General section; anywhere else, change nothing.
	 *
	 * @param mixed  $settings The section's settings; another plugin's filter may have broken the array.
	 * @param string $section  The section id; '' is General.
	 * @return mixed
	 */
	public static function settings( $settings, $section = '' ) {
		if ( '' !== $section || ! is_array( $settings ) ) {
			return $settings;
		}
		foreach ( $settings as $index => $setting ) {
			if ( is_array( $setting ) && 'sectionend' === ( $setting['type'] ?? '' ) && self::BLOCK === ( $setting['id'] ?? '' ) ) {
				array_splice( $settings, (int) $index, 0, self::fields() );
				break;
			}
		}
		return $settings;
	}

	/**
	 * Check the posted cart minimum.
	 *
	 * @param mixed                $value     The value WooCommerce cleaned.
	 * @param array<string, mixed> $option    The field.
	 * @param mixed                $raw_value The posted value, unslashed.
	 * @return string|null The value to store, or null to store nothing.
	 */
	public static function sanitize_min( $value, $option, $raw_value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		return self::sanitize( 'min', $raw_value );
	}

	/**
	 * Check the posted cart maximum.
	 *
	 * @param mixed                $value     The value WooCommerce cleaned.
	 * @param array<string, mixed> $option    The field.
	 * @param mixed                $raw_value The posted value, unslashed.
	 * @return string|null The value to store, or null to store nothing.
	 */
	public static function sanitize_max( $value, $option, $raw_value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		return self::sanitize( 'max', $raw_value );
	}

	/**
	 * A refused value, or a minimum above the maximum, keeps the stored value and says why. Blank deletes the option.
	 *
	 * @param string $field     'min' or 'max'.
	 * @param mixed  $raw_value The posted value.
	 * @return string|null
	 */
	private static function sanitize( string $field, $raw_value ): ?string {
		if ( null === $raw_value ) {
			return null;
		}
		$value = self::parse( $field, $raw_value );
		if ( false === $value ) {
			self::report( self::errors()[ $field ] );
			return null;
		}
		$pair = self::effective_pair();
		if ( null !== $pair['min'] && null !== $pair['max'] && $pair['min'] > $pair['max'] ) {
			// Both fields see the clash; the maximum's check says so, unless that check never gets this far.
			if ( 'max' === $field || false === $pair['max_valid'] ) {
				self::report( __( 'Cart minimum quantity is higher than the cart maximum quantity.', 'performant-quantity-rules-for-woocommerce' ) );
			}
			return null;
		}
		if ( null === $value ) {
			delete_option( self::option( $field ) );
			return null;
		}
		return (string) $value;
	}

	/**
	 * The minimum and maximum this save would leave: the posted value where it is valid, else the stored one;
	 * and whether the posted maximum is valid.
	 *
	 * @return array{min: int|null, max: int|null, max_valid: bool}
	 */
	private static function effective_pair(): array {
		$pair  = array();
		$valid = array();
		foreach ( array( 'min', 'max' ) as $field ) {
			$name = self::option( $field );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checked its nonce before saving.
			$raw             = isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : null;
			$posted          = null === $raw ? false : self::parse( $field, $raw );
			$pair[ $field ]  = false === $posted ? self::parse_stored( get_option( $name, '' ) ) : $posted;
			$valid[ $field ] = false !== $posted;
		}
		return array(
			'min'       => $pair['min'],
			'max'       => $pair['max'],
			'max_valid' => $valid['max'],
		);
	}

	/**
	 * One value through Store's rules: a whole number from 1 to 999,999,999, null for blank, false when refused.
	 *
	 * @param string $field 'min' or 'max'.
	 * @param mixed  $raw   The value.
	 * @return int|null|false
	 */
	private static function parse( string $field, $raw ) {
		$parsed = Store::parse( array( $field => $raw ) );
		return $parsed['errors'] ? false : ( $parsed['values'][ $field ] ?? null );
	}

	/**
	 * A stored value, null when it is blank or not valid.
	 *
	 * @param mixed $stored The option's value.
	 */
	private static function parse_stored( $stored ): ?int {
		$value = self::parse( 'min', $stored );
		return is_int( $value ) ? $value : null;
	}

	/**
	 * Show a message above the settings.
	 *
	 * @param string $message The message.
	 */
	private static function report( string $message ): void {
		if ( class_exists( \WC_Admin_Settings::class ) ) {
			\WC_Admin_Settings::add_error( $message );
		}
	}

	/**
	 * The option for a field.
	 *
	 * @param string $field 'min' or 'max'.
	 */
	private static function option( string $field ): string {
		return 'min' === $field ? TotalLimits::MIN_OPTION : TotalLimits::MAX_OPTION;
	}

	/**
	 * What the owner sees when a value is refused, naming the field (F11 Error).
	 *
	 * @return array{min: string, max: string}
	 */
	private static function errors(): array {
		return array(
			'min' => __( 'Cart minimum quantity must be a whole number from 1 to 999,999,999, or blank.', 'performant-quantity-rules-for-woocommerce' ),
			'max' => __( 'Cart maximum quantity must be a whole number from 1 to 999,999,999, or blank.', 'performant-quantity-rules-for-woocommerce' ),
		);
	}

	/**
	 * The two fields.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function fields(): array {
		$attributes = array(
			'min'  => 1,
			'max'  => Store::MAX_VALUE,
			'step' => 1,
		);
		return array(
			array(
				'id'                => TotalLimits::MIN_OPTION,
				'type'              => 'number',
				'title'             => __( 'Cart minimum quantity', 'performant-quantity-rules-for-woocommerce' ),
				'desc'              => __( 'The fewest items, counting every line, a cart needs before checkout. Blank means no minimum.', 'performant-quantity-rules-for-woocommerce' ),
				'default'           => '',
				'autoload'          => false,
				'custom_attributes' => $attributes,
			),
			array(
				'id'                => TotalLimits::MAX_OPTION,
				'type'              => 'number',
				'title'             => __( 'Cart maximum quantity', 'performant-quantity-rules-for-woocommerce' ),
				'desc'              => __( 'The most items, counting every line, a cart may hold. Blank means no maximum.', 'performant-quantity-rules-for-woocommerce' ),
				'default'           => '',
				'autoload'          => false,
				'custom_attributes' => $attributes,
			),
		);
	}
}
