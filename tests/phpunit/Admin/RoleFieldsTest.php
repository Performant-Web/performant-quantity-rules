<?php
/**
 * Admin\RoleFields: the "Rules for roles" table and its saves (SPEC §9, F13, flow 13).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Admin;

use Performant\QuantityRules\Admin\CategoryFields;
use Performant\QuantityRules\Admin\ProductFields;
use Performant\QuantityRules\Admin\RoleFields;
use WP_UnitTestCase;

/**
 * Posts into $_POST as the product and category screens would and runs the saves.
 */
class RoleFieldsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		\WC_Install::create_roles();
		add_role( 'wholesale_customer', 'Wholesale customer' );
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
		remove_role( 'wholesale_customer' );
		delete_transient( 'perfqr_category_errors_' . get_current_user_id() );
		parent::tear_down();
	}

	private function product(): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->save();
		return $product;
	}

	private function row( string $role, string $min = '', string $max = '', string $step = '' ): array {
		return array(
			'role' => $role,
			'min'  => $min,
			'max'  => $max,
			'step' => $step,
		);
	}

	private function stored( string $role, ?int $min = null, ?int $max = null, ?int $step = null ): array {
		return array(
			'role' => $role,
			'min'  => $min,
			'max'  => $max,
			'step' => $step,
		);
	}

	private function save_product( \WC_Product $product, array $rows, ?string $nonce = null ): \WC_Product {
		$_POST = array(
			'perfqr_product_nonce' => $nonce ?? wp_create_nonce( ProductFields::PRODUCT_ACTION ),
			'perfqr_roles'         => $rows,
		);
		RoleFields::save_product( $product );
		$product->save();
		return wc_get_product( $product->get_id() );
	}

	private function save_category( int $term_id, array $rows, ?string $nonce = null ): void {
		$_POST = array(
			CategoryFields::NONCE => $nonce ?? wp_create_nonce( CategoryFields::ACTION ),
			'perfqr_roles'        => $rows,
		);
		RoleFields::save_category( $term_id );
	}

	private function errors(): array {
		return array_map( 'strval', \WC_Admin_Meta_Boxes::$meta_box_errors );
	}

	public function test_a_valid_product_table_is_stored_and_blank_rows_are_skipped(): void {
		$saved = $this->save_product( $this->product(), array( $this->row( 'wholesale_customer', '24', '', '12' ), $this->row( 'guest', '', '5' ), $this->row( '' ) ) );
		$this->assertSame( array( $this->stored( 'wholesale_customer', 24, null, 12 ), $this->stored( 'guest', null, 5 ) ), $saved->get_meta( '_perfqr_roles' ) );
		$this->assertSame( array(), $this->errors() );
	}

	public function test_a_valid_category_table_is_stored(): void {
		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$this->save_category( $term, array( $this->row( 'customer', '2' ), $this->row( '' ) ) );
		$this->assertSame( array( $this->stored( 'customer', 2 ) ), get_term_meta( $term, 'perfqr_roles', true ) );
	}

	/**
	 * Tables the save refuses, with the message each one shows.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function bad_tables(): array {
		$row = static fn( $role, $min = '' ) => array(
			'role' => $role,
			'min'  => $min,
		);
		return array(
			'unknown role' => array( array( $row( 'nobody_here', '3' ) ), 'Rules for roles: nobody_here is not a role on this site.' ),
			'duplicate'    => array( array( $row( 'customer', '3' ), $row( 'customer', '4' ) ), 'Rules for roles: Customer is listed twice.' ),
			'zero'         => array( array( $row( 'customer', '0' ) ), 'Rules for roles, Customer: Minimum quantity must be' ),
			'negative'     => array( array( $row( 'customer', '-1' ) ), 'Rules for roles, Customer: Minimum quantity must be' ),
			'text'         => array( array( $row( 'customer', 'abc' ) ), 'Rules for roles, Customer: Minimum quantity must be' ),
			'decimal'      => array( array( $row( 'customer', '1.5' ) ), 'Rules for roles, Customer: Minimum quantity must be' ),
		);
	}

	/**
	 * A bad row anywhere leaves the product's stored table as it was.
	 *
	 * @dataProvider bad_tables
	 * @param array  $rows    The submitted rows.
	 * @param string $message The start of the message shown.
	 */
	public function test_a_bad_product_table_changes_nothing_and_says_why( array $rows, string $message ): void {
		$product = $this->save_product( $this->product(), array( $this->row( 'guest', '9' ) ) );
		$saved   = $this->save_product( $product, array_merge( array( $this->row( 'wholesale_customer', '24' ) ), $rows ) );
		$this->assertSame( array( $this->stored( 'guest', 9 ) ), $saved->get_meta( '_perfqr_roles' ) );
		$this->assertStringStartsWith( $message, $this->errors()[0] ?? '' );
	}

	/**
	 * A bad row anywhere leaves the category's stored table as it was.
	 *
	 * @dataProvider bad_tables
	 * @param array  $rows    The submitted rows.
	 * @param string $message The start of the message shown.
	 */
	public function test_a_bad_category_table_changes_nothing_and_says_why( array $rows, string $message ): void {
		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $term, 'perfqr_roles', array( $this->stored( 'guest', 9 ) ) );
		$this->save_category( $term, $rows );
		$this->assertSame( array( $this->stored( 'guest', 9 ) ), get_term_meta( $term, 'perfqr_roles', true ) );
		$kept = get_transient( 'perfqr_category_errors_' . get_current_user_id() );
		$this->assertIsArray( $kept );
		$this->assertStringStartsWith( $message, (string) $kept[0] );
	}

	public function test_no_nonce_or_a_bad_nonce_saves_nothing(): void {
		$product = $this->product();
		$_POST   = array( 'perfqr_roles' => array( $this->row( 'customer', '3' ) ) );
		RoleFields::save_product( $product );
		$this->assertSame( '', $product->get_meta( '_perfqr_roles' ) );
		$this->assertSame( '', $this->save_product( $product, array( $this->row( 'customer', '3' ) ), 'bad' )->get_meta( '_perfqr_roles' ) );

		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		RoleFields::save_category( $term );
		$this->save_category( $term, array( $this->row( 'customer', '3' ) ), 'bad' );
		$this->assertSame( '', get_term_meta( $term, 'perfqr_roles', true ) );
	}

	public function test_a_user_without_the_capability_saves_nothing(): void {
		$product = $this->product();
		$term    = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertSame( '', $this->save_product( $product, array( $this->row( 'customer', '3' ) ) )->get_meta( '_perfqr_roles' ) );
		$this->save_category( $term, array( $this->row( 'customer', '3' ) ) );
		$this->assertSame( '', get_term_meta( $term, 'perfqr_roles', true ) );
	}

	public function test_removing_the_last_row_deletes_the_key(): void {
		$product = $this->save_product( $this->product(), array( $this->row( 'customer', '3' ) ) );
		$this->assertNotSame( '', $product->get_meta( '_perfqr_roles' ) );
		$saved = $this->save_product( $product, array( $this->row( '', '3' ), $this->row( '' ) ) );
		$this->assertFalse( metadata_exists( 'post', $saved->get_id(), '_perfqr_roles' ) );

		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$this->save_category( $term, array( $this->row( 'customer', '3' ) ) );
		$this->save_category( $term, array( $this->row( '' ) ) );
		$this->assertFalse( metadata_exists( 'term', $term, 'perfqr_roles' ) );
	}

	public function test_the_table_lists_the_sites_roles_and_guest_with_the_stored_row_and_a_blank_one(): void {
		$product                   = $this->save_product( $this->product(), array( $this->row( 'wholesale_customer', '24' ) ) );
		$GLOBALS['product_object'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global.
		ob_start();
		RoleFields::render_product();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Rules for roles', $html );
		$this->assertStringContainsString( '<option value="wholesale_customer" selected=\'selected\'>Wholesale customer</option>', $html );
		$this->assertStringContainsString( '<option value="guest">Guest (not logged in)</option>', $html );
		$this->assertStringContainsString( 'name="perfqr_roles[0][min]" value="24"', $html );
		$this->assertStringContainsString( 'name="perfqr_roles[1][min]" value=""', $html );
		$this->assertStringNotContainsString( 'perfqr_roles[2]', $html );
	}

	/**
	 * SPEC §10: the product editor with role rows adds at most one query over no plugin.
	 */
	public function test_product_editor_with_role_rows_adds_at_most_one_query(): void {
		$product = $this->product();
		$product->update_meta_data( '_perfqr_min', '6' );
		$product->update_meta_data( '_perfqr_roles', array( $this->stored( 'customer', 3 ) ) );
		$product->save();
		$GLOBALS['product_object'] = wc_get_product( $product->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's global.
		$hooks                     = array(
			array( array( ProductFields::class, 'render_product_group' ), 10 ),
			array( array( RoleFields::class, 'render_product' ), 11 ),
		);
		$render                    = static function () {
			ob_start();
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
			do_action( 'woocommerce_product_options_general_product_data' );
			ob_end_clean();
		};
		foreach ( $hooks as $hook ) {
			add_action( 'woocommerce_product_options_general_product_data', $hook[0], $hook[1] );
		}
		$with = $this->queries_of( $render );
		foreach ( $hooks as $hook ) {
			remove_action( 'woocommerce_product_options_general_product_data', $hook[0], $hook[1] );
		}
		$without = $this->queries_of( $render );
		$this->assertLessThanOrEqual( 1, $with - $without );
	}

	private function queries_of( callable $run ): int {
		$run();
		$before = get_num_queries();
		$run();
		return get_num_queries() - $before;
	}
}
