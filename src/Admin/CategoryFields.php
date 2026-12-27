<?php
/**
 * The Quantity rules fields on the product category screens (SPEC §9, F3).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Admin;

use Performant\QuantityRules\Rules\Store;

/**
 * Renders the three fields on the category add and edit screens and saves them through Rules\Store.
 */
final class CategoryFields {

	public const ACTION = 'perfqr_save_category_rules';
	public const NONCE  = 'perfqr_category_nonce';

	/**
	 * Hook the fields, the saves and the error notice.
	 */
	public static function register(): void {
		add_action( 'product_cat_add_form_fields', array( self::class, 'render_add' ) );
		add_action( 'product_cat_edit_form_fields', array( self::class, 'render_edit' ) );
		add_filter( 'pre_insert_term', array( self::class, 'check_new' ), 10, 2 );
		add_action( 'created_product_cat', array( self::class, 'save' ) );
		add_action( 'edited_product_cat', array( self::class, 'save' ) );
		add_action( 'admin_notices', array( self::class, 'render_notice' ) );
	}

	/**
	 * The field labels, keyed by rule field.
	 *
	 * @return array<string, string>
	 */
	private static function labels(): array {
		return array(
			'min'  => __( 'Minimum quantity', 'performant-quantity-rules-for-woocommerce' ),
			'max'  => __( 'Maximum quantity', 'performant-quantity-rules-for-woocommerce' ),
			'step' => __( 'Sold in multiples of', 'performant-quantity-rules-for-woocommerce' ),
		);
	}

	/**
	 * The three fields on the add form.
	 */
	public static function render_add(): void {
		wp_nonce_field( self::ACTION, self::NONCE );
		foreach ( self::labels() as $field => $label ) {
			echo '<div class="form-field"><label for="perfqr_' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label>';
			self::input( $field, '' );
			echo '<p>' . esc_html( self::description() ) . '</p></div>';
		}
	}

	/**
	 * The three fields on the edit screen, with the stored values.
	 *
	 * @param \WP_Term $term The category being edited.
	 */
	public static function render_edit( $term ): void {
		$rule = Store::term( (int) $term->term_id );
		wp_nonce_field( self::ACTION, self::NONCE );
		foreach ( self::labels() as $field => $label ) {
			echo '<tr class="form-field"><th scope="row"><label for="perfqr_' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label></th><td>';
			self::input( $field, (string) ( $rule[ $field ] ?? '' ) );
			echo '<p class="description">' . esc_html( self::description() ) . '</p></td></tr>';
		}
	}

	/**
	 * One number input.
	 *
	 * @param string $field The rule field.
	 * @param string $value Its stored value.
	 */
	private static function input( string $field, string $value ): void {
		printf(
			'<input type="number" min="1" step="1" id="%1$s" name="%1$s" value="%2$s" />',
			esc_attr( 'perfqr_' . $field ),
			esc_attr( $value )
		);
	}

	/**
	 * The help text under each field.
	 */
	private static function description(): string {
		return __( 'Leave blank for no rule. Products and subcategories without their own value use this one.', 'performant-quantity-rules-for-woocommerce' );
	}

	/**
	 * Whether the request carries our valid nonce.
	 */
	public static function nonce_ok(): bool {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! is_scalar( $_POST[ self::NONCE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This is the nonce check.
			return false;
		}
		return (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST[ self::NONCE ] ) ), self::ACTION );
	}

	/**
	 * The submitted fields, unslashed. Call only after nonce_ok().
	 *
	 * @return array<string, mixed>
	 */
	private static function submitted(): array {
		$raw = array();
		foreach ( Store::FIELDS as $field ) {
			$raw[ $field ] = isset( $_POST[ 'perfqr_' . $field ] ) ? wp_unslash( $_POST[ 'perfqr_' . $field ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked by the caller; Store::parse() validates.
		}
		return $raw;
	}

	/**
	 * Refuse a new category whose rule is bad, so WordPress shows the message on the add form.
	 *
	 * @param mixed  $term     The term name, or an error from an earlier filter.
	 * @param string $taxonomy The taxonomy.
	 * @return mixed
	 */
	public static function check_new( $term, $taxonomy ) {
		if ( 'product_cat' !== $taxonomy || is_wp_error( $term ) || ! self::nonce_ok() ) {
			return $term;
		}
		$parsed = Store::parse( self::submitted() );
		if ( $parsed['errors'] ) {
			return new \WP_Error( 'perfqr_invalid_rule', (string) reset( $parsed['errors'] ) );
		}
		return $term;
	}

	/**
	 * Save the rule of a created or edited category. A bad field means none of the three is written.
	 *
	 * @param int $term_id The category id.
	 */
	public static function save( $term_id ): void {
		$term_id = (int) $term_id;
		if ( $term_id < 1 || ! self::nonce_ok() ) {
			return;
		}
		if ( ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		$parsed = Store::parse( self::submitted() );
		if ( $parsed['errors'] ) {
			self::add_errors( array_values( $parsed['errors'] ) );
			return;
		}
		Store::save_term( $term_id, $parsed['values'] );
	}

	/**
	 * Keep messages for the next category screen, after any already kept (Admin\RoleFields adds its own).
	 *
	 * @param string[] $messages The messages.
	 */
	public static function add_errors( array $messages ): void {
		$kept = get_transient( self::transient_key() );
		set_transient( self::transient_key(), array_merge( is_array( $kept ) ? $kept : array(), $messages ), MINUTE_IN_SECONDS );
	}

	/**
	 * Show the stored messages once, on the category screens only.
	 */
	public static function render_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-product_cat' !== $screen->id ) {
			return;
		}
		$messages = get_transient( self::transient_key() );
		if ( ! is_array( $messages ) ) {
			return;
		}
		delete_transient( self::transient_key() );
		foreach ( $messages as $message ) {
			echo '<div class="notice notice-error" data-perfqr-notice><p>' . esc_html( (string) $message ) . '</p></div>';
		}
	}

	/**
	 * The per-user transient holding the messages across the edit redirect.
	 */
	private static function transient_key(): string {
		return 'perfqr_category_errors_' . get_current_user_id();
	}
}
