<?php
/**
 * Storefront\FieldFixer: the script loads only on a product page with a rule (F7, Must never 6).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Storefront;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Storefront\FieldFixer;
use WP_UnitTestCase;

/**
 * Goes to the product's own page and fires wp_enqueue_scripts.
 */
class FieldFixerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Resolver::register();
		Resolver::flush();
		wp_deregister_script( 'perfqr-field-fixer' );
		wp_dequeue_script( 'perfqr-field-fixer' );
	}

	private function enqueue_on( int $id ): void {
		$this->go_to( get_permalink( $id ) );
		FieldFixer::enqueue();
	}

	private function simple( array $meta ): int {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Fixer test' );
		$product->set_regular_price( '10' );
		$product->save();
		foreach ( $meta as $key => $value ) {
			update_post_meta( $product->get_id(), $key, $value );
		}
		Resolver::flush();
		return $product->get_id();
	}

	public function test_loads_on_a_product_with_a_rule_with_the_rule_inline() {
		$id = $this->simple(
			array(
				'_perfqr_min'  => 6,
				'_perfqr_max'  => 60,
				'_perfqr_step' => 6,
			)
		);
		$this->enqueue_on( $id );

		$this->assertTrue( wp_script_is( 'perfqr-field-fixer', 'enqueued' ) );
		$inline = wp_scripts()->get_data( 'perfqr-field-fixer', 'before' );
		$this->assertStringContainsString( 'window.perfqrRule={"min":6,"max":60,"step":6}', implode( '', $inline ) );
	}

	public function test_loads_when_only_one_variation_has_a_rule() {
		$product = new \WC_Product_Variable();
		$product->set_name( 'Fixer variable' );
		$product->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $product->get_id() );
		$variation->set_regular_price( '10' );
		$variation->save();
		update_post_meta( $variation->get_id(), '_perfqr_min', 12 );
		Resolver::flush();
		\WC_Product_Variable::sync( $product->get_id() );
		wc_delete_product_transients( $product->get_id() );

		$this->enqueue_on( $product->get_id() );

		$this->assertTrue( wp_script_is( 'perfqr-field-fixer', 'enqueued' ) );
	}

	public function test_does_not_load_on_a_product_without_a_rule() {
		$this->enqueue_on( $this->simple( array() ) );

		$this->assertFalse( wp_script_is( 'perfqr-field-fixer', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfqr-field-fixer', 'registered' ) );
	}

	/**
	 * Queries FieldFixer::enqueue() adds over the page's own warmed render, on a cold rule cache.
	 *
	 * @param int $id The product.
	 * @return array{0:int,1:string[]} The count and the SQL.
	 */
	private function cold_enqueue_queries( int $id ): array {
		global $wpdb;
		wp_cache_flush();
		$this->go_to( get_permalink( $id ) );
		$product = wc_get_product( $id );
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				wc_get_product( $child_id );
			}
		}
		Resolver::flush();
		$seen = array();
		$grab = static function ( $sql ) use ( &$seen ) {
			$seen[] = $sql;
			return $sql;
		};
		add_filter( 'query', $grab );
		$before = $wpdb->num_queries;
		FieldFixer::enqueue();
		remove_filter( 'query', $grab );
		return array( $wpdb->num_queries - $before, $seen );
	}

	public function test_a_category_rule_adds_at_most_2_queries_cold() {
		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $term, 'perfqr_min', 3 );
		$id = $this->simple( array() );
		wp_set_object_terms( $id, array( $term ), 'product_cat' );
		Resolver::flush();

		list( $count, $sql ) = $this->cold_enqueue_queries( $id );

		$this->assertTrue( wp_script_is( 'perfqr-field-fixer', 'enqueued' ) );
		$this->assertLessThanOrEqual( 2, $count, wp_json_encode( $sql ) );
	}

	/**
	 * A variable product with 20 variations, none with a rule yet.
	 *
	 * @return int[] The product id and the first variation's id.
	 */
	private function twenty_variations(): array {
		$product = new \WC_Product_Variable();
		$product->set_name( 'Twenty variations' );
		$product->save();
		$first = 0;
		for ( $i = 0; $i < 20; $i++ ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_regular_price( '10' );
			$variation->save();
			$first = $first ? $first : $variation->get_id();
		}
		Resolver::flush();
		\WC_Product_Variable::sync( $product->get_id() );
		wc_delete_product_transients( $product->get_id() );
		return array( $product->get_id(), $first );
	}

	public function test_a_variable_product_with_20_variations_adds_at_most_2_queries_cold() {
		list( $id, $first ) = $this->twenty_variations();
		update_post_meta( $first, '_perfqr_min', 12 );
		Resolver::flush();
		\WC_Product_Variable::sync( $id );
		wc_delete_product_transients( $id );

		list( $count, $sql ) = $this->cold_enqueue_queries( $id );

		$this->assertTrue( wp_script_is( 'perfqr-field-fixer', 'enqueued' ) );
		$this->assertLessThanOrEqual( 2, $count, wp_json_encode( $sql ) );
	}

	/**
	 * Self-check: the cold count must see per-variation work. With no rule anywhere, has_rule() reads every
	 * variation, so a query per rule lookup must show up as one per product (21 here), not be hidden by the warm step.
	 */
	public function test_the_cold_count_sees_one_query_per_variation_lookup() {
		global $wpdb;
		list( $id ) = $this->twenty_variations();
		$probe      = static function () use ( $wpdb ) {
			$wpdb->get_var( 'SELECT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A probe the counter must see; not shipped code.
			return null;
		};
		add_filter( 'perfqr_rules', $probe, 99 );

		list( $count ) = $this->cold_enqueue_queries( $id );

		remove_filter( 'perfqr_rules', $probe, 99 );
		$this->assertGreaterThanOrEqual( 21, $count, 'The counter missed the per-variation rule lookups.' );
	}

	public function test_script_is_under_2_kb() {
		$this->assertLessThan( 2048, filesize( dirname( __DIR__, 3 ) . '/assets/js/field-fixer.js' ) );
	}
}
