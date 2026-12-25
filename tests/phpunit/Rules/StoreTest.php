<?php
/**
 * Rules\Store: reading, parsing and writing the rule fields (SPEC §9, F1).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Rules;

use Performant\QuantityRules\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers products, variations and categories.
 */
class StoreTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
	}

	/**
	 * A rule as Store returns it; null is blank.
	 *
	 * @param int|null $min  Minimum.
	 * @param int|null $max  Maximum.
	 * @param int|null $step Multiple of.
	 * @return array{min: int|null, max: int|null, step: int|null}
	 */
	private function rule( ?int $min = null, ?int $max = null, ?int $step = null ): array {
		return array(
			'min'  => $min,
			'max'  => $max,
			'step' => $step,
		);
	}

	/**
	 * Submitted fields, as the screens pass them to parse().
	 *
	 * @param string $min  Minimum, as typed.
	 * @param string $max  Maximum, as typed.
	 * @param string $step Multiple of, as typed.
	 * @return array<string, string>
	 */
	private function submitted( string $min = '', string $max = '', string $step = '' ): array {
		return array(
			'min'  => $min,
			'max'  => $max,
			'step' => $step,
		);
	}

	private function simple_product(): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Store test' );
		$product->set_regular_price( '10' );
		$product->save();
		return $product;
	}

	private function queries(): int {
		global $wpdb;
		return (int) $wpdb->num_queries;
	}

	public function test_parse_accepts_whole_numbers_and_trims() {
		$result = Store::parse( $this->submitted( '6', ' 60 ', '999999999' ) );

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( $this->rule( 6, 60, 999999999 ), $result['values'] );
	}

	public function test_parse_refuses_bad_values_with_the_field_message() {
		$bad = array( '0', '-1', 'abc', '2.5', '1e3', '1000000000' );
		foreach ( $bad as $text ) {
			$result = Store::parse( $this->submitted( $text ) );
			$this->assertSame(
				array( 'min' => 'Minimum quantity must be a whole number from 1 to 999,999,999, or blank.' ),
				$result['errors'],
				"min '$text'"
			);
		}

		$result = Store::parse( $this->submitted( '', '', '2.5' ) );
		$this->assertSame(
			array( 'step' => 'Sold in multiples of must be a whole number from 1 to 999,999,999, or blank.' ),
			$result['errors']
		);

		$result = Store::parse( $this->submitted( '', 'abc' ) );
		$this->assertSame(
			array( 'max' => 'Maximum quantity must be a whole number from 1 to 999,999,999, or blank.' ),
			$result['errors']
		);
	}

	public function test_parse_gives_null_for_blank_and_missing() {
		$result = Store::parse(
			array(
				'min' => '  ',
				'max' => '',
			)
		);

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( $this->rule(), $result['values'] );
	}

	public function test_parse_with_one_bad_field_stores_nothing() {
		$result = Store::parse( $this->submitted( '6', '0', '6' ) );

		$this->assertCount( 1, $result['errors'] );
		$this->assertSame( array(), $result['values'] );
	}

	public function test_product_save_stores_and_reads_back_the_rule() {
		$product = $this->simple_product();
		Store::set_product( $product, $this->rule( 6, 60, 6 ) );
		$product->save();

		$this->assertSame( '6', get_post_meta( $product->get_id(), '_perfqr_min', true ) );
		$this->assertSame( '60', get_post_meta( $product->get_id(), '_perfqr_max', true ) );
		$this->assertSame( '6', get_post_meta( $product->get_id(), '_perfqr_step', true ) );

		$reloaded = wc_get_product( $product->get_id() );
		$this->assertSame( $this->rule( 6, 60, 6 ), Store::product( $reloaded ) );
	}

	public function test_variation_save_stores_the_rule() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Store variable' );
		$parent->save();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		Store::set_product( $variation, $this->rule( 6, 60, 6 ) );
		$variation->save();

		$reloaded = wc_get_product( $variation->get_id() );
		$this->assertSame( '6', get_post_meta( $variation->get_id(), '_perfqr_min', true ) );
		$this->assertSame( $this->rule( 6, 60, 6 ), Store::product( $reloaded ) );
	}

	public function test_setting_a_field_to_null_deletes_its_meta_row() {
		$product = $this->simple_product();
		Store::set_product( $product, $this->rule( 6, 60, 6 ) );
		$product->save();

		$product = wc_get_product( $product->get_id() );
		Store::set_product( $product, $this->rule( 6, null, 6 ) );
		$product->save();

		$this->assertSame( '', get_post_meta( $product->get_id(), '_perfqr_max', true ) );
		$this->assertFalse( metadata_exists( 'post', $product->get_id(), '_perfqr_max' ) );
	}

	public function test_a_stored_bad_value_reads_as_null() {
		$product = $this->simple_product();
		update_post_meta( $product->get_id(), '_perfqr_min', 'abc' );
		update_post_meta( $product->get_id(), '_perfqr_step', '0' );

		$reloaded = wc_get_product( $product->get_id() );
		$this->assertSame( $this->rule(), Store::product( $reloaded ) );
	}

	public function test_term_save_and_read_round_trip_and_null_deletes() {
		$term_id = wp_insert_term( 'Store category', 'product_cat' )['term_id'];

		Store::save_term( $term_id, $this->rule( 4, null, 6 ) );
		$this->assertSame( $this->rule( 4, null, 6 ), Store::term( $term_id ) );
		$this->assertSame( '4', get_term_meta( $term_id, 'perfqr_min', true ) );

		Store::save_term( $term_id, $this->rule( null, null, 6 ) );
		$this->assertFalse( metadata_exists( 'term', $term_id, 'perfqr_min' ) );
	}

	public function test_a_deleted_term_reads_as_null_and_writing_it_does_nothing() {
		$term_id = wp_insert_term( 'Gone category', 'product_cat' )['term_id'];
		wp_delete_term( $term_id, 'product_cat' );

		$this->assertSame( $this->rule(), Store::term( $term_id ) );
		Store::save_term( $term_id, $this->rule( 4 ) );
		$this->assertFalse( metadata_exists( 'term', $term_id, 'perfqr_min' ) );
	}

	public function test_saving_one_changed_product_rule_adds_at_most_two_queries() {
		$product = $this->simple_product();
		Store::set_product( $product, $this->rule( 6, 60, 6 ) );
		$product->save();

		// Prime the object's meta, then measure a save with nothing changed.
		$product = wc_get_product( $product->get_id() );
		Store::product( $product );
		$before = $this->queries();
		$product->save();
		$unchanged = $this->queries() - $before;

		// The same save with one changed field.
		Store::set_product( $product, $this->rule( 12, 60, 6 ) );
		$before = $this->queries();
		$product->save();
		$changed = $this->queries() - $before;

		$this->assertLessThanOrEqual( $unchanged + 2, $changed );
	}

	public function test_saving_one_changed_term_rule_adds_at_most_two_queries() {
		$term_id = wp_insert_term( 'Budget category', 'product_cat' )['term_id'];
		Store::save_term( $term_id, $this->rule( 4, 40, 4 ) );
		Store::term( $term_id );

		$before = $this->queries();
		Store::save_term( $term_id, $this->rule( 4, 40, 4 ) );
		$unchanged = $this->queries() - $before;
		$this->assertSame( 0, $unchanged );

		$before = $this->queries();
		Store::save_term( $term_id, $this->rule( 8, 40, 4 ) );
		$changed = $this->queries() - $before;
		$this->assertLessThanOrEqual( 2, $changed );
	}
}
