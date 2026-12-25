<?php
/**
 * The Quantity rules fields on products and variations, saved with nonce and capability (SPEC §9, F1, F2).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Admin;

use Performant\QuantityRules\Rules\Store;

/**
 * Renders the three fields and saves them inside WooCommerce's own product and variation saves.
 */
final class ProductFields {

	private const PRODUCT_ACTION   = 'perfqr_save_product_rules';
	private const VARIATION_ACTION = 'perfqr_save_variation_rules';

	/**
	 * Hook the fields and the saves.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'render_product_group' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( self::class, 'render_variation_group' ), 10, 3 );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_product' ) );
		add_action( 'woocommerce_admin_process_variation_object', array( self::class, 'save_variation' ), 10, 2 );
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
	 * The group on the General tab. Hidden for grouped and external products, which have no quantity of their own.
	 */
	public static function render_product_group(): void {
		global $product_object;
		$rule = $product_object instanceof \WC_Product ? Store::product( $product_object ) : array();
		$tips = array(
			'min'  => __( 'Leave blank for no rule.', 'performant-quantity-rules-for-woocommerce' ),
			'max'  => __( 'Leave blank for no rule.', 'performant-quantity-rules-for-woocommerce' ),
			'step' => __( 'Leave blank for no rule. For example 6 when sold by the box of 6.', 'performant-quantity-rules-for-woocommerce' ),
		);
		echo '<div class="options_group show_if_simple show_if_variable">';
		echo '<p class="form-field"><strong>' . esc_html__( 'Quantity rules', 'performant-quantity-rules-for-woocommerce' ) . '</strong></p>';
		wp_nonce_field( self::PRODUCT_ACTION, 'perfqr_product_nonce' );
		foreach ( self::labels() as $field => $label ) {
			woocommerce_wp_text_input(
				array(
					'id'                => 'perfqr_' . $field,
					'label'             => $label,
					'type'              => 'number',
					'value'             => $rule[ $field ] ?? '',
					'desc_tip'          => true,
					'description'       => $tips[ $field ],
					'custom_attributes' => array(
						'min'  => 1,
						'step' => 1,
					),
				)
			);
		}
		echo '</div>';
	}

	/**
	 * The three fields in one variation's panel.
	 *
	 * @param int                  $loop           Position of the variation in the list.
	 * @param array<string, mixed> $variation_data Unused.
	 * @param \WP_Post             $variation      The variation post.
	 */
	public static function render_variation_group( $loop, $variation_data, $variation ): void {
		unset( $variation_data );
		$item = wc_get_product( $variation->ID );
		$rule = $item instanceof \WC_Product ? Store::product( $item ) : array();
		$loop = (int) $loop;
		$cls  = array(
			'min'  => 'form-row form-row-first',
			'max'  => 'form-row form-row-last',
			'step' => 'form-row form-row-full',
		);
		wp_nonce_field( self::VARIATION_ACTION, 'perfqr_variation_nonce[' . $loop . ']', false );
		foreach ( self::labels() as $field => $label ) {
			$name = 'perfqr_variation_' . $field;
			echo '<p class="' . esc_attr( $cls[ $field ] ) . '"><label for="' . esc_attr( $name . $loop ) . '">' . esc_html( $label ) . '</label>';
			printf(
				'<input type="number" min="1" step="1" class="short" id="%1$s" name="%2$s" value="%3$s" placeholder="%4$s" /></p>',
				esc_attr( $name . $loop ),
				esc_attr( $name . '[' . $loop . ']' ),
				esc_attr( (string) ( $rule[ $field ] ?? '' ) ),
				esc_attr__( 'Same as product', 'performant-quantity-rules-for-woocommerce' )
			);
		}
	}

	/**
	 * Save the product's rule. WooCommerce saves the object right after this.
	 *
	 * @param \WC_Product $product The product being saved.
	 */
	public static function save_product( $product ): void {
		if ( ! isset( $_POST['perfqr_product_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This is the nonce check.
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['perfqr_product_nonce'] ) ), self::PRODUCT_ACTION ) ) {
			return;
		}
		// WooCommerce's meta capability, granted through edit_products.
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}
		$raw = array();
		foreach ( Store::FIELDS as $field ) {
			$raw[ $field ] = isset( $_POST[ 'perfqr_' . $field ] ) ? wp_unslash( $_POST[ 'perfqr_' . $field ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked above; Store::parse() validates.
		}
		self::apply( $product, $raw );
	}

	/**
	 * Save one variation's rule. WooCommerce saves the object right after this.
	 *
	 * @param \WC_Product_Variation $variation The variation being saved.
	 * @param int                   $i         Its position in the submitted list.
	 */
	public static function save_variation( $variation, $i ): void {
		$i = (int) $i;
		if ( ! isset( $_POST['perfqr_variation_nonce'][ $i ] ) || ! is_scalar( $_POST['perfqr_variation_nonce'][ $i ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['perfqr_variation_nonce'][ $i ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! wp_verify_nonce( $nonce, self::VARIATION_ACTION ) ) {
			return;
		}
		// WooCommerce's meta capability, granted through edit_products.
		if ( ! current_user_can( 'edit_product', $variation->get_parent_id() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			return;
		}
		$raw = array();
		foreach ( Store::FIELDS as $field ) {
			$raw[ $field ] = isset( $_POST[ 'perfqr_variation_' . $field ][ $i ] ) ? wp_unslash( $_POST[ 'perfqr_variation_' . $field ][ $i ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked above; Store::parse() validates.
		}
		self::apply( $variation, $raw );
	}

	/**
	 * Parse and write; with any bad field nothing of ours changes and each message is shown.
	 *
	 * @param \WC_Product          $product The product or variation.
	 * @param array<string, mixed> $raw     The submitted fields, unslashed.
	 */
	private static function apply( \WC_Product $product, array $raw ): void {
		$parsed = Store::parse( $raw );
		if ( $parsed['errors'] ) {
			foreach ( $parsed['errors'] as $message ) {
				\WC_Admin_Meta_Boxes::add_error( $message );
			}
			return;
		}
		Store::set_product( $product, $parsed['values'] );
	}
}
