<?php
/**
 * Admin\ProductFields: the fields and their saves (SPEC §9, F1, F2).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Admin;

use Performant\QuantityRules\Admin\ProductFields;
use WP_UnitTestCase;

/**
 * Posts into $_POST as the product screen would and runs the save hooks.
 */
class ProductFieldsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		// The test install may not carry WooCommerce's product capabilities; the roles are rebuilt as an install does.
		\WC_Install::create_roles();
		wp_roles()->for_site();
		if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
			require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
		}
		\WC_Admin_Meta_Boxes::$meta_box_errors = array();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		\WC_Admin_Meta_Boxes::$meta_box_errors = array();
		$_POST = array(); // phpcs:ignore Generic.Formatting.MultipleStatementAlignment
		parent::tear_down();
	}

	private function product(): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->save();
		return $product;
	}

	/**
	 * Post the product fields and run the save hook; returns the reloaded product.
	 *
	 * @param \WC_Product $product The product.
	 * @param string      $min     Minimum, as typed.
	 * @param string      $max     Maximum, as typed.
	 * @param string      $step    Multiple of, as typed.
	 * @param string|null $nonce   A nonce, or null for a valid one.
	 * @return \WC_Product
	 */
	private function save( \WC_Product $product, string $min, string $max, string $step, ?string $nonce = null ): \WC_Product {
		$_POST = array(
			'perfqr_product_nonce' => $nonce ?? wp_create_nonce( 'perfqr_save_product_rules' ),
			'perfqr_min'           => $min,
			'perfqr_max'           => $max,
			'perfqr_step'          => $step,
		);
		ProductFields::save_product( $product );
		$product->save();
		return wc_get_product( $product->get_id() );
	}

	public function test_valid_values_are_stored(): void {
		$saved = $this->save( $this->product(), '6', '60', '6' );
		$this->assertSame( '6', $saved->get_meta( '_perfqr_min' ) );
		$this->assertSame( '60', $saved->get_meta( '_perfqr_max' ) );
		$this->assertSame( '6', $saved->get_meta( '_perfqr_step' ) );
	}

	/**
	 * Values the fields refuse.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function bad_values(): array {
		return array(
			'zero in min'     => array( '0', '', '' ),
			'negative in max' => array( '', '-1', '' ),
			'text in step'    => array( '', '', 'abc' ),
			'decimal in min'  => array( '2.5', '', '' ),
		);
	}

	/**
	 * Each bad value is refused whole.
	 *
	 * @param string $min  Minimum, as typed.
	 * @param string $max  Maximum, as typed.
	 * @param string $step Multiple of, as typed.
	 * @dataProvider bad_values
	 */
	public function test_bad_values_store_nothing_and_keep_earlier_ones( string $min, string $max, string $step ): void {
		$product = $this->save( $this->product(), '6', '60', '6' );
		$saved   = $this->save( $product, $min, $max, $step );
		$this->assertSame( '6', $saved->get_meta( '_perfqr_min' ) );
		$this->assertSame( '60', $saved->get_meta( '_perfqr_max' ) );
		$this->assertSame( '6', $saved->get_meta( '_perfqr_step' ) );
		$this->assertNotEmpty( \WC_Admin_Meta_Boxes::$meta_box_errors );
	}

	public function test_min_above_max_is_stored_as_typed(): void {
		$saved = $this->save( $this->product(), '10', '5', '' );
		$this->assertSame( '10', $saved->get_meta( '_perfqr_min' ) );
		$this->assertSame( '5', $saved->get_meta( '_perfqr_max' ) );
	}

	public function test_no_nonce_or_wrong_nonce_stores_nothing(): void {
		$product = $this->product();
		$saved   = $this->save( $product, '6', '', '', 'wrong' );
		$this->assertSame( '', $saved->get_meta( '_perfqr_min' ) );

		$_POST = array( 'perfqr_min' => '6' );
		ProductFields::save_product( $product );
		$product->save();
		$this->assertSame( '', wc_get_product( $product->get_id() )->get_meta( '_perfqr_min' ) );
	}

	public function test_customer_cannot_save_and_shop_manager_can(): void {
		$product = $this->product();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( '', $this->save( $product, '6', '', '' )->get_meta( '_perfqr_min' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertSame( '6', $this->save( $product, '6', '', '' )->get_meta( '_perfqr_min' ) );
	}

	/**
	 * Run the variation save for one position.
	 *
	 * @param array<int, \WC_Product_Variation> $variations The variations by position.
	 * @param array<int, array<string, string>> $posted     Fields by position.
	 */
	private function save_variations( array $variations, array $posted ): void {
		$_POST = array(
			'perfqr_variation_nonce' => array(),
			'perfqr_variation_min'   => array(),
			'perfqr_variation_max'   => array(),
			'perfqr_variation_step'  => array(),
		);
		foreach ( $posted as $i => $fields ) {
			$_POST['perfqr_variation_nonce'][ $i ] = wp_create_nonce( 'perfqr_save_variation_rules' );
			foreach ( array( 'min', 'max', 'step' ) as $field ) {
				$_POST[ 'perfqr_variation_' . $field ][ $i ] = $fields[ $field ] ?? '';
			}
		}
		foreach ( $variations as $i => $variation ) {
			ProductFields::save_variation( $variation, $i );
			$variation->save();
		}
	}

	/**
	 * Two saved variations of a new variable product.
	 *
	 * @return array<int, \WC_Product_Variation>
	 */
	private function variations(): array {
		$parent = new \WC_Product_Variable();
		$parent->save();
		$made = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->save();
			$made[] = $variation;
		}
		return $made;
	}

	public function test_variation_values_are_stored_on_that_variation_only(): void {
		$v = $this->variations();
		$this->save_variations( $v, array( array( 'min' => '12' ), array() ) );
		$this->assertSame( '12', wc_get_product( $v[0]->get_id() )->get_meta( '_perfqr_min' ) );
		$this->assertSame( '', wc_get_product( $v[1]->get_id() )->get_meta( '_perfqr_min' ) );
	}

	public function test_bad_variation_value_does_not_stop_the_others(): void {
		$v = $this->variations();
		$this->save_variations( $v, array( array( 'min' => '0' ), array( 'min' => '6' ) ) );
		$this->assertSame( '', wc_get_product( $v[0]->get_id() )->get_meta( '_perfqr_min' ) );
		$this->assertSame( '6', wc_get_product( $v[1]->get_id() )->get_meta( '_perfqr_min' ) );
		$this->assertNotEmpty( \WC_Admin_Meta_Boxes::$meta_box_errors );
	}

	public function test_blank_variation_fields_delete_the_meta(): void {
		$v      = $this->variations();
		$posted = array(
			array(
				'min'  => '12',
				'step' => '3',
			),
		);
		$this->save_variations( $v, $posted );
		$this->save_variations( array( wc_get_product( $v[0]->get_id() ) ), array( array() ) );
		$again = wc_get_product( $v[0]->get_id() );
		$this->assertSame( '', $again->get_meta( '_perfqr_min' ) );
		$this->assertSame( '', $again->get_meta( '_perfqr_step' ) );
	}

	public function test_group_renders_labelled_inputs_values_and_nonce(): void {
		// WooCommerce's own global, which the group reads.
		$GLOBALS['product_object'] = $this->save( $this->product(), '6', '60', '6' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		ob_start();
		ProductFields::render_product_group();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'show_if_simple', $html );
		$this->assertStringContainsString( 'show_if_variable', $html );
		$this->assertStringContainsString( 'perfqr_product_nonce', $html );
		foreach ( array( 'Minimum quantity', 'Maximum quantity', 'Sold in multiples of' ) as $label ) {
			$this->assertStringContainsString( $label, $html );
		}
		$this->assertMatchesRegularExpression( '/id="perfqr_max"[^>]*value="60"/', $html );
		unset( $GLOBALS['product_object'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Queries spent running one render callback, after a first run has warmed the caches.
	 *
	 * @param callable $render The render call.
	 * @return int
	 */
	private function queries_of( callable $render ): int {
		global $wpdb;
		ob_start();
		$render();
		ob_end_clean();
		$start = $wpdb->num_queries;
		ob_start();
		$render();
		ob_end_clean();
		return $wpdb->num_queries - $start;
	}

	/**
	 * SPEC §10: the product fields add at most one query to the product editor.
	 */
	public function test_product_group_adds_at_most_one_query(): void {
		$product = $this->product();
		$product->update_meta_data( '_perfqr_min', '6' );
		$product->save();
		$GLOBALS['product_object'] = wc_get_product( $product->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global.

		$render = static function () {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
			do_action( 'woocommerce_product_options_general_product_data' );
		};
		$with   = $this->queries_of( $render );

		remove_action( 'woocommerce_product_options_general_product_data', array( ProductFields::class, 'render_product_group' ) );
		$without = $this->queries_of( $render );

		add_action( 'woocommerce_product_options_general_product_data', array( ProductFields::class, 'render_product_group' ) );

		$this->assertLessThanOrEqual( 1, $with - $without );
	}

	/**
	 * SPEC §10: one variation's fields add at most one query.
	 */
	public function test_variation_fields_add_at_most_one_query(): void {
		$parent = new \WC_Product_Variable();
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->update_meta_data( '_perfqr_min', '3' );
		$variation->save();
		$post = get_post( $variation->get_id() );

		$render = static function () use ( $post ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
			do_action( 'woocommerce_product_after_variable_attributes', 0, array(), $post );
		};
		$with   = $this->queries_of( $render );

		remove_action( 'woocommerce_product_after_variable_attributes', array( ProductFields::class, 'render_variation_group' ), 10 );
		$without = $this->queries_of( $render );

		add_action( 'woocommerce_product_after_variable_attributes', array( ProductFields::class, 'render_variation_group' ), 10, 3 );

		$this->assertLessThanOrEqual( 1, $with - $without );
	}
}
