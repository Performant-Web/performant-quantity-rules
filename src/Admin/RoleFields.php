<?php
/**
 * The "Rules for roles" table on products and categories, saved with nonce and capability (SPEC §9, F13).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Admin;

use Performant\QuantityRules\Rules\Store;

/**
 * A plain table with no script: one row per saved role, then one blank row. To add a row the owner saves.
 */
final class RoleFields {

	private const FIELD = 'perfqr_roles';

	/**
	 * Hook the tables and the saves, after the three general fields.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'render_product' ), 11 );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_product' ) );
		add_action( 'product_cat_add_form_fields', array( self::class, 'render_category_add' ), 11 );
		add_action( 'product_cat_edit_form_fields', array( self::class, 'render_category_edit' ), 11 );
		add_action( 'created_product_cat', array( self::class, 'save_category' ) );
		add_action( 'edited_product_cat', array( self::class, 'save_category' ) );
	}

	/**
	 * The table on the General tab, under the Quantity rules group. The group's nonce covers it.
	 */
	public static function render_product(): void {
		global $product_object;
		$rows = $product_object instanceof \WC_Product ? Store::product_roles( $product_object ) : array();
		echo '<div class="options_group show_if_simple show_if_variable perfqr-roles" style="padding:0 12px 12px">';
		echo '<p><strong>' . esc_html__( 'Rules for roles', 'performant-quantity-rules-for-woocommerce' ) . '</strong></p>';
		self::table( $rows );
		echo '</div>';
	}

	/**
	 * The table on the add-category form.
	 */
	public static function render_category_add(): void {
		echo '<div class="form-field perfqr-roles"><label>' . esc_html__( 'Rules for roles', 'performant-quantity-rules-for-woocommerce' ) . '</label>';
		self::table( array() );
		echo '</div>';
	}

	/**
	 * The table on the edit-category screen, with the stored rows.
	 *
	 * @param \WP_Term $term The category being edited.
	 */
	public static function render_category_edit( $term ): void {
		echo '<tr class="form-field perfqr-roles"><th scope="row">' . esc_html__( 'Rules for roles', 'performant-quantity-rules-for-woocommerce' ) . '</th><td>';
		self::table( Store::term_roles( (int) $term->term_id ) );
		echo '</td></tr>';
	}

	/**
	 * The table: the stored rows, then one blank row.
	 *
	 * @param array<int, array{role: string, min: int|null, max: int|null, step: int|null}> $rows The stored rows.
	 */
	private static function table( array $rows ): void {
		$labels = array(
			'min'  => __( 'Minimum', 'performant-quantity-rules-for-woocommerce' ),
			'max'  => __( 'Maximum', 'performant-quantity-rules-for-woocommerce' ),
			'step' => __( 'Sold in multiples of', 'performant-quantity-rules-for-woocommerce' ),
		);
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Role', 'performant-quantity-rules-for-woocommerce' ) . '</th>';
		foreach ( $labels as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows[] = array(
			'role' => '',
			'min'  => null,
			'max'  => null,
			'step' => null,
		);
		foreach ( array_values( $rows ) as $i => $row ) {
			self::row( $i, $row, $labels );
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'A row replaces the general rule for shoppers with that role; leave a field blank to keep the general one. To add another row, save, and a new blank row appears. To remove a row, choose no role and save.', 'performant-quantity-rules-for-woocommerce' ) . '</p>';
	}

	/**
	 * One row: a role select and three number inputs.
	 *
	 * @param int                                                               $i      The row's position.
	 * @param array{role: string, min: int|null, max: int|null, step: int|null} $row    The row.
	 * @param array<string, string>                                             $labels The field labels.
	 */
	private static function row( int $i, array $row, array $labels ): void {
		$name = self::FIELD . '[' . $i . ']';
		echo '<tr><td><select name="' . esc_attr( $name . '[role]' ) . '" aria-label="' . esc_attr__( 'Role', 'performant-quantity-rules-for-woocommerce' ) . '">';
		echo '<option value="">' . esc_html__( '(no role)', 'performant-quantity-rules-for-woocommerce' ) . '</option>';
		foreach ( Store::role_names() as $role => $role_name ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $role ), selected( $row['role'], $role, false ), esc_html( $role_name ) );
		}
		echo '</select></td>';
		foreach ( $labels as $field => $label ) {
			printf(
				'<td><input type="number" min="1" step="1" class="small-text" name="%1$s" value="%2$s" aria-label="%3$s" /></td>',
				esc_attr( $name . '[' . $field . ']' ),
				esc_attr( (string) ( $row[ $field ] ?? '' ) ),
				esc_attr( $label )
			);
		}
		echo '</tr>';
	}

	/**
	 * The submitted rows, unslashed, or null when the table was not on the form. Call only after a nonce check.
	 *
	 * @return array<mixed>|null
	 */
	private static function submitted(): ?array {
		if ( ! isset( $_POST[ self::FIELD ] ) || ! is_array( $_POST[ self::FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by the caller.
			return null;
		}
		return (array) wp_unslash( $_POST[ self::FIELD ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked by the caller; Store::parse_roles() validates.
	}

	/**
	 * Save the product's rows. WooCommerce saves the object right after this. A bad row changes nothing.
	 *
	 * @param \WC_Product $product The product being saved.
	 */
	public static function save_product( $product ): void {
		if ( ! isset( $_POST['perfqr_product_nonce'] ) || ! is_scalar( $_POST['perfqr_product_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This is the nonce check.
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['perfqr_product_nonce'] ) ), ProductFields::PRODUCT_ACTION ) ) {
			return;
		}
		// WooCommerce's meta capability, granted through edit_products.
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}
		$raw = self::submitted();
		if ( null === $raw ) {
			return;
		}
		$parsed = Store::parse_roles( $raw );
		foreach ( $parsed['errors'] as $message ) {
			\WC_Admin_Meta_Boxes::add_error( $message );
		}
		if ( ! $parsed['errors'] ) {
			Store::set_product_roles( $product, $parsed['values'] );
		}
	}

	/**
	 * Save a created or edited category's rows. A bad row changes nothing; the messages show on the next screen.
	 *
	 * @param int $term_id The category id.
	 */
	public static function save_category( $term_id ): void {
		$term_id = (int) $term_id;
		if ( $term_id < 1 || ! CategoryFields::nonce_ok() ) {
			return;
		}
		if ( ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		$raw = self::submitted();
		if ( null === $raw ) {
			return;
		}
		$parsed = Store::parse_roles( $raw );
		if ( $parsed['errors'] ) {
			CategoryFields::add_errors( $parsed['errors'] );
			return;
		}
		Store::save_term_roles( $term_id, $parsed['values'] );
	}
}
