<?php
/**
 * F12: the category total minimum and maximum fields and their arithmetic (SPEC §7 v0.2, §9 components 16 and 18).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Admin\CategoryFields;
use Performant\QuantityRules\Admin\TotalFields;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\TotalLimits;
use Performant\QuantityRules\Storefront\AddToCart;
use Performant\QuantityRules\Storefront\CartCheck;
use WP_UnitTestCase;

/**
 * Covers the category parts of Admin\TotalFields and Rules\TotalLimits.
 */
class CategoryTotalTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_load_cart' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		TotalLimits::flush();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_POST = array();
		delete_transient( 'perfqr_category_errors_' . get_current_user_id() );
		if ( class_exists( 'WooCommerce' ) ) {
			WC()->cart->empty_cart();
		}
		TotalLimits::flush();
		parent::tear_down();
	}

	/**
	 * Post the totals with CategoryFields' nonce, unless told not to.
	 *
	 * @param string $min   The posted total minimum.
	 * @param string $max   The posted total maximum.
	 * @param bool   $nonce Whether to send the nonce.
	 */
	private function post( string $min, string $max, bool $nonce = true ): void {
		$_POST = array(
			'perfqr_total_min' => $min,
			'perfqr_total_max' => $max,
		);
		if ( $nonce ) {
			$_POST[ CategoryFields::NONCE ] = wp_create_nonce( CategoryFields::ACTION );
		}
	}

	private function errors(): array {
		$errors = get_transient( 'perfqr_category_errors_' . get_current_user_id() );
		return is_array( $errors ) ? $errors : array();
	}

	/**
	 * A category, with totals when given.
	 *
	 * @param int|null $min       Total minimum.
	 * @param int|null $max       Total maximum.
	 * @param int      $parent_id Parent category.
	 */
	private function category( ?int $min, ?int $max, int $parent_id = 0 ): int {
		$term = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'parent'   => $parent_id,
			)
		);
		if ( null !== $min ) {
			update_term_meta( $term, 'perfqr_total_min', (string) $min );
		}
		if ( null !== $max ) {
			update_term_meta( $term, 'perfqr_total_max', (string) $max );
		}
		return $term;
	}

	/**
	 * A simple product in these categories.
	 *
	 * @param int[] $categories Category ids.
	 */
	private function product( array $categories ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Product' );
		$product->set_regular_price( '5' );
		$product->set_category_ids( $categories );
		$product->save();
		return $product;
	}

	private function add( \WC_Product $product, int $quantity ): string {
		$parent = $product->get_parent_id();
		$key    = $parent > 0 ? WC()->cart->add_to_cart( $parent, $quantity, $product->get_id() ) : WC()->cart->add_to_cart( $product->get_id(), $quantity );
		TotalLimits::flush();
		return (string) $key;
	}

	public function test_saving_totals_stores_them() {
		$term = $this->category( null, null );
		$this->post( '10', '20' );
		TotalFields::save_category( $term );
		$this->assertSame( '10', get_term_meta( $term, 'perfqr_total_min', true ) );
		$this->assertSame( '20', get_term_meta( $term, 'perfqr_total_max', true ) );
		$this->assertSame( array(), $this->errors() );

		$this->post( '', '20' );
		TotalFields::save_category( $term );
		$this->assertFalse( metadata_exists( 'term', $term, 'perfqr_total_min' ) );
	}

	/**
	 * A bad value, or a minimum above the maximum, keeps both stored totals.
	 *
	 * @dataProvider bad_totals
	 *
	 * @param string $min     The posted total minimum.
	 * @param string $max     The posted total maximum.
	 * @param string $message The expected notice.
	 */
	public function test_bad_totals_write_neither_and_say_why( string $min, string $max, string $message ) {
		$term = $this->category( 5, 30 );
		$this->post( $min, $max );
		TotalFields::save_category( $term );
		$this->assertSame( '5', get_term_meta( $term, 'perfqr_total_min', true ) );
		$this->assertSame( '30', get_term_meta( $term, 'perfqr_total_max', true ) );
		$this->assertSame( array( $message ), $this->errors() );
	}

	public function bad_totals(): array {
		$min = 'Total minimum must be a whole number from 1 to 999,999,999, or blank.';
		$max = 'Total maximum must be a whole number from 1 to 999,999,999, or blank.';
		return array(
			'min over max' => array( '21', '20', 'Total minimum is higher than the total maximum.' ),
			'zero'         => array( '0', '20', $min ),
			'text'         => array( '10', 'abc', $max ),
			'decimal'      => array( '1.5', '20', $min ),
		);
	}

	public function test_a_new_category_with_a_bad_total_is_refused() {
		$this->post( 'abc', '' );
		$result = TotalFields::check_new_category( 'New', 'product_cat' );
		$this->assertWPError( $result );
		$this->assertSame( 'Total minimum must be a whole number from 1 to 999,999,999, or blank.', $result->get_error_message() );
		$this->post( '2', '3' );
		$this->assertSame( 'New', TotalFields::check_new_category( 'New', 'product_cat' ) );
	}

	public function test_no_nonce_or_no_capability_saves_nothing() {
		$term = $this->category( null, null );
		$this->post( '10', '20', false );
		TotalFields::save_category( $term );
		$this->assertSame( '', get_term_meta( $term, 'perfqr_total_min', true ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->post( '10', '20' );
		TotalFields::save_category( $term );
		$this->assertSame( '', get_term_meta( $term, 'perfqr_total_min', true ) );
		$this->assertSame( '', get_term_meta( $term, 'perfqr_total_max', true ) );
	}

	public function test_category_room_is_the_maximum_less_the_cart() {
		$cat = $this->category( null, 10 );
		$a   = $this->product( array( $cat ) );
		$b   = $this->product( array( $cat ) );
		$key = $this->add( $a, 6 );
		$this->assertSame( array( $cat => 4 ), TotalLimits::category_room( $b ) );
		$this->assertSame( array( $cat => 10 ), TotalLimits::category_room( $a, $key ) );
		$this->add( $b, 4 );
		$this->assertSame( array( $cat => 0 ), TotalLimits::category_room( $b ) );
		$this->assertSame( array(), TotalLimits::category_room( $this->product( array() ) ) );
	}

	public function test_category_missing_is_the_minimum_less_the_cart() {
		$cat   = $this->category( 10, null );
		$other = $this->category( 3, null );
		$this->add( $this->product( array( $cat ) ), 6 );
		$this->assertSame( array( $cat => 4 ), TotalLimits::category_missing() );
		$this->assertArrayNotHasKey( $other, TotalLimits::category_missing() );
	}

	public function test_an_empty_category_is_never_short() {
		$this->category( 10, null );
		$this->assertSame( array(), TotalLimits::category_missing() );
	}

	public function test_a_product_counts_toward_each_category_and_ancestor_once() {
		$one    = $this->category( null, 10 );
		$two    = $this->category( 5, null );
		$parent = $this->category( null, 20 );
		$child  = $this->category( null, null, $parent );
		$ruled  = $this->category( null, 8, $parent );
		$this->add( $this->product( array( $one, $two ) ), 3 );
		$this->add( $this->product( array( $child ) ), 2 );
		$this->add( $this->product( array( $ruled, $parent ) ), 4 );

		$totals = TotalLimits::category_totals();
		$this->assertSame( 3, $totals[ $one ]['quantity'] );
		$this->assertSame( 3, $totals[ $two ]['quantity'] );
		$this->assertSame( 6, $totals[ $parent ]['quantity'] );
		$this->assertSame( 4, $totals[ $ruled ]['quantity'] );
		$this->assertArrayNotHasKey( $child, $totals );
		$this->assertSame( get_term( $parent )->name, $totals[ $parent ]['name'] );
		$this->assertSame( 20, $totals[ $parent ]['max'] );
		$this->assertNull( $totals[ $parent ]['min'] );
	}

	public function test_a_variation_counts_toward_its_parents_categories() {
		$cat     = $this->category( null, 10 );
		$product = new \WC_Product_Variable();
		$product->set_name( 'Shirt' );
		$product->set_category_ids( array( $cat ) );
		$product->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $product->get_id() );
		$variation->set_regular_price( '5' );
		$variation->save();
		$variation = wc_get_product( $variation->get_id() );

		$this->add( $variation, 7 );
		$this->assertSame( 7, TotalLimits::category_totals()[ $cat ]['quantity'] );
		$this->assertSame( array( $cat => 3 ), TotalLimits::category_room( $variation ) );
	}

	public function test_the_totals_add_no_query_after_resolver() {
		$categories = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$categories[] = $this->category( 1, 100 );
		}
		for ( $i = 0; $i < 20; $i++ ) {
			$this->add( $this->product( array( $categories[ $i % 5 ] ) ), 1 );
		}
		wp_cache_flush();
		Resolver::flush();
		TotalLimits::flush();
		WC()->cart->get_cart_from_session();
		foreach ( WC()->cart->get_cart() as $item ) {
			Resolver::rules( $item['data'] );
		}

		global $wpdb;
		$before = $wpdb->num_queries;
		$totals = TotalLimits::category_totals();
		TotalLimits::category_missing();
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertCount( 5, $totals );
		$this->assertSame( 4, $totals[ $categories[0] ]['quantity'] );
	}

	private function notices(): string {
		return wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
	}

	public function test_adding_past_a_category_maximum_names_the_category() {
		$cat = $this->category( null, 10 );
		$a   = $this->product( array( $cat ) );
		$b   = $this->product( array( $cat ) );
		$this->add( $a, 6 );
		wc_clear_notices();

		$this->assertFalse( AddToCart::validate( true, $b->get_id(), 5 ) );
		$this->assertStringContainsString( 'you can add 4 more', $this->notices() );
		$this->assertStringContainsString( get_term( $cat )->name, $this->notices() );
		$this->assertSame( 6, WC()->cart->get_cart_contents_count() );
		$this->assertTrue( AddToCart::validate( true, $b->get_id(), 4 ) );
	}

	public function test_a_product_in_two_categories_is_checked_against_both() {
		$one = $this->category( null, 10 );
		$two = $this->category( null, 3 );
		$a   = $this->product( array( $one ) );
		$b   = $this->product( array( $one, $two ) );
		$this->add( $a, 1 );
		wc_clear_notices();
		$this->assertFalse( AddToCart::validate( true, $b->get_id(), 4 ) );
		$this->assertStringContainsString( get_term( $two )->name, $this->notices() );
		$this->assertTrue( AddToCart::validate( true, $b->get_id(), 3 ) );
	}

	public function test_a_category_below_its_minimum_is_flagged_and_blocks_checkout() {
		$cat = $this->category( 10, null );
		$this->add( $this->product( array( $cat ) ), 6 );
		wc_clear_notices();
		CartCheck::check_cart();
		$this->assertSame( 'Add 4 more from ' . get_term( $cat )->name . '.', $this->notices() );
		$this->assertSame( 6, WC()->cart->get_cart_contents_count() );
		$this->assertTrue( AddToCart::validate( true, $this->product( array( $cat ) )->get_id(), 1 ) );
	}
}
