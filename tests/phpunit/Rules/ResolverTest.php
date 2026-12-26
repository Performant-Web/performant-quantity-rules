<?php
/**
 * Rules\Resolver: the effective rule by variation, product and categories (SPEC §9, F2, F3, F10).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Rules;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers precedence, category inheritance, the filter and the memo.
 */
class ResolverTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Resolver::register();
		Resolver::flush();
	}

	private function rule( ?int $min = null, ?int $max = null, ?int $step = null ): array {
		return array(
			'min'  => $min,
			'max'  => $max,
			'step' => $step,
		);
	}

	private function category( array $rule, int $parent_id = 0 ): int {
		$id = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'parent'   => $parent_id,
			)
		);
		Store::save_term( $id, $rule );
		return $id;
	}

	private function product( array $rule = array(), array $categories = array() ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Resolver test' );
		$product->set_regular_price( '10' );
		$product->set_category_ids( $categories );
		Store::set_product( $product, $rule );
		$product->save();
		return $product;
	}

	public function test_category_value_applies_unless_the_product_has_its_own() {
		$cat = $this->category( $this->rule( 4 ) );

		$this->assertSame( $this->rule( 4 ), Resolver::rules( $this->product( array(), array( $cat ) ) ) );
		$this->assertSame( $this->rule( 2 ), Resolver::rules( $this->product( $this->rule( 2 ), array( $cat ) ) ) );
	}

	public function test_several_categories_combine() {
		$a = $this->category( $this->rule( 3, 40, 4 ) );
		$b = $this->category( $this->rule( 5, 30, 6 ) );

		$this->assertSame( $this->rule( 5, 30, 12 ), Resolver::rules( $this->product( array(), array( $a, $b ) ) ) );
	}

	public function test_child_category_inherits_the_nearest_ancestor_per_field() {
		$grand  = $this->category( $this->rule( 2, 90 ) );
		$parent = $this->category( $this->rule( 4 ), $grand );
		$child  = $this->category( array(), $parent );

		$this->assertSame( $this->rule( 4, 90 ), Resolver::rules( $this->product( array(), array( $child ) ) ) );
	}

	public function test_variation_inherits_field_by_field() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Resolver variable' );
		Store::set_product( $parent, $this->rule( 6, null, 6 ) );
		$parent->save();

		$make = function ( array $rule ) use ( $parent ) {
			$v = new \WC_Product_Variation();
			$v->set_parent_id( $parent->get_id() );
			$v->set_regular_price( '10' );
			Store::set_product( $v, $rule );
			$v->save();
			return $v;
		};

		$this->assertSame( $this->rule( 12, null, 6 ), Resolver::rules( $make( $this->rule( 12 ) ) ) );
		$this->assertSame( $this->rule( 6, null, 6 ), Resolver::rules( $make( array() ) ) );
		$this->assertSame( $this->rule( 6, 20, 6 ), Resolver::rules( $make( $this->rule( null, 20 ) ) ) );
	}

	public function test_filter_result_is_normalised() {
		$product = $this->product();
		$filter  = function () {
			return array(
				'min' => '8',
				'max' => -1,
			);
		};
		add_filter( 'perfqr_rules', $filter );

		$this->assertSame( $this->rule( 8 ), Resolver::rules( $product ) );
		remove_filter( 'perfqr_rules', $filter );
	}

	public function test_memo_and_flush_on_category_change() {
		$cat     = $this->category( $this->rule( 4 ) );
		$product = $this->product( array(), array( $cat ) );
		$this->assertSame( $this->rule( 4 ), Resolver::rules( $product ) );

		global $wpdb;
		$before = $wpdb->num_queries;
		Resolver::rules( $product );
		$this->assertSame( 0, $wpdb->num_queries - $before );

		Store::save_term( $cat, $this->rule( 7 ) );
		$this->assertSame( $this->rule( 7 ), Resolver::rules( $product ) );
	}

	public function test_variation_of_a_deleted_parent_uses_only_its_own_values() {
		$cat    = $this->category( $this->rule( 4, null, 6 ) );
		$parent = $this->product( array(), array( $cat ) );

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		Store::set_product( $variation, $this->rule( 12 ) );
		$variation->save();

		wp_delete_post( $parent->get_id(), true );
		Resolver::flush();

		$this->assertSame( $this->rule( 12 ), Resolver::rules( $variation ) );
	}

	public function test_a_category_deleted_after_assignment_is_skipped() {
		$kept    = $this->category( $this->rule( 4 ) );
		$gone    = $this->category( $this->rule( 9, 30, 5 ) );
		$product = $this->product( array(), array( $kept, $gone ) );

		wp_delete_term( $gone, 'product_cat' );
		Resolver::flush();

		$this->assertSame( $this->rule( 4 ), Resolver::rules( wc_get_product( $product->get_id() ) ) );
	}

	public function test_categories_whose_steps_overflow_resolve_to_no_step() {
		$a       = $this->category( $this->rule( null, null, 99991 ) );
		$b       = $this->category( $this->rule( null, null, 99989 ) );
		$product = $this->product( array(), array( $a, $b ) );

		// The filter receives the resolver's own answer, before normalise() can hide it.
		$seen    = null;
		$capture = function ( $rules ) use ( &$seen ) {
			$seen = $rules;
			return $rules;
		};
		add_filter( 'perfqr_rules', $capture );
		$rule = Resolver::rules( $product );
		remove_filter( 'perfqr_rules', $capture );

		$this->assertSame( $this->rule(), $seen );
		$this->assertSame( $this->rule(), $rule );
	}

	public function test_a_minimum_and_step_of_one_resolve_to_one() {
		$this->assertSame( $this->rule( 1, null, 1 ), Resolver::rules( $this->product( $this->rule( 1, null, 1 ) ) ) );
	}

	public function test_cold_cache_costs_at_most_two_queries() {
		$p1      = $this->category( $this->rule( 2 ) );
		$p2      = $this->category( $this->rule( 3 ) );
		$c1      = $this->category( array(), $p1 );
		$c2      = $this->category( array(), $p2 );
		$product = $this->product( array(), array( $c1, $c2 ) );

		Resolver::flush();
		wp_cache_flush();
		wp_load_alloptions(); // Loaded by WordPress itself on every request, before any plugin code.
		global $wpdb;
		$before = $wpdb->num_queries;
		$rule   = Resolver::rules( $product );

		$this->assertSame( 3, $rule['min'] );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before );
	}
}
