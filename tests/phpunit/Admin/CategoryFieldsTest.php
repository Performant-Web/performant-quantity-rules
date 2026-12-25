<?php
/**
 * Admin\CategoryFields: the fields and their saves (SPEC §9, F3).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Admin;

use Performant\QuantityRules\Admin\CategoryFields;
use WP_UnitTestCase;

/**
 * Posts into $_POST as the category screens would and runs the save hooks.
 */
class CategoryFieldsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
		CategoryFields::register();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_POST = array(); // phpcs:ignore Generic.Formatting.MultipleStatementAlignment
		delete_transient( 'perfqr_category_errors_' . get_current_user_id() );
		parent::tear_down();
	}

	private function category(): int {
		return self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
	}

	private function post( string $min, string $max, string $step, ?string $nonce = null ): void {
		$_POST = array(
			'perfqr_category_nonce' => $nonce ?? wp_create_nonce( 'perfqr_save_category_rules' ),
			'perfqr_min'            => $min,
			'perfqr_max'            => $max,
			'perfqr_step'           => $step,
		);
	}

	private function save( int $id, string $min, string $max, string $step, ?string $nonce = null ): void {
		$this->post( $min, $max, $step, $nonce );
		CategoryFields::save( $id );
	}

	public function test_valid_values_are_stored_and_blank_is_not(): void {
		$id = $this->category();
		$this->save( $id, '4', '', '6' );
		$this->assertSame( '4', get_term_meta( $id, 'perfqr_min', true ) );
		$this->assertSame( '6', get_term_meta( $id, 'perfqr_step', true ) );
		$this->assertSame( '', get_term_meta( $id, 'perfqr_max', true ) );
	}

	public function test_a_bad_field_stores_nothing_keeps_earlier_values_and_sets_the_message(): void {
		$id = $this->category();
		$this->save( $id, '4', '', '6' );
		$this->save( $id, '0', '', '8' );
		$this->assertSame( '4', get_term_meta( $id, 'perfqr_min', true ) );
		$this->assertSame( '6', get_term_meta( $id, 'perfqr_step', true ) );
		$messages = get_transient( 'perfqr_category_errors_' . get_current_user_id() );
		$this->assertIsArray( $messages );
		$this->assertStringContainsString( 'Minimum quantity', $messages[0] );
	}

	public function test_without_a_valid_nonce_nothing_is_stored(): void {
		$id = $this->category();
		$this->save( $id, '4', '', '', 'wrong' );
		$this->assertSame( '', get_term_meta( $id, 'perfqr_min', true ) );
		$_POST = array( 'perfqr_min' => '4' );
		CategoryFields::save( $id );
		$this->assertSame( '', get_term_meta( $id, 'perfqr_min', true ) );
	}

	public function test_a_customer_cannot_save_and_a_shop_manager_can(): void {
		$id = $this->category();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->save( $id, '4', '', '' );
		$this->assertSame( '', get_term_meta( $id, 'perfqr_min', true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->save( $id, '4', '', '' );
		$this->assertSame( '4', get_term_meta( $id, 'perfqr_min', true ) );
	}

	public function test_a_new_category_with_a_bad_rule_is_refused(): void {
		$this->post( 'abc', '', '' );
		$result = wp_insert_term( 'Refused', 'product_cat' );
		$this->assertWPError( $result );
		$this->assertSame( 'perfqr_invalid_rule', $result->get_error_code() );
		$this->assertEmpty( term_exists( 'Refused', 'product_cat' ) );
	}

	public function test_a_new_category_with_valid_values_gets_its_meta(): void {
		$this->post( '3', '', '3' );
		$result = wp_insert_term( 'Accepted', 'product_cat' );
		$this->assertIsArray( $result );
		$this->assertSame( '3', get_term_meta( $result['term_id'], 'perfqr_min', true ) );
	}

	public function test_the_notice_prints_once_on_the_category_screen_only(): void {
		set_transient( 'perfqr_category_errors_' . get_current_user_id(), array( 'Minimum quantity must be a whole number.' ), 60 );
		set_current_screen( 'dashboard' );
		ob_start();
		CategoryFields::render_notice();
		$this->assertSame( '', ob_get_clean() );
		set_current_screen( 'edit-product_cat' );
		ob_start();
		CategoryFields::render_notice();
		$first = ob_get_clean();
		ob_start();
		CategoryFields::render_notice();
		$second = ob_get_clean();
		$this->assertStringContainsString( 'data-perfqr-notice', $first );
		$this->assertSame( '', $second );
	}
}
