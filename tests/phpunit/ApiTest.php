<?php
/**
 * The public read of the effective rule for other plugins: perfqr_get_rules() (SPEC §9, F10).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers the function, the id or product input, the before-stock result and the filter.
 */
class ApiTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		require_once PERFQR_DIR . '/src/functions.php';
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

	private function product( array $rule ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Api test' );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 4 );
		$product->set_backorders( 'no' );
		Store::set_product( $product, $rule );
		$product->save();
		return $product;
	}

	public function test_returns_the_rule_before_stock_for_a_product_or_its_id() {
		$product = $this->product( $this->rule( 6, 60, 6 ) );

		$this->assertSame( $this->rule( 6, 60, 6 ), perfqr_get_rules( $product ) );
		$this->assertSame( $this->rule( 6, 60, 6 ), perfqr_get_rules( $product->get_id() ) );
	}

	public function test_variation_inherits_from_its_product() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Api variable' );
		Store::set_product( $parent, $this->rule( 6 ) );
		$parent->save();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		$variation->save();

		$this->assertSame( 6, perfqr_get_rules( $variation )['min'] );
	}

	public function test_categories_combine_into_the_step() {
		$a = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$b = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		Store::save_term( $a, $this->rule( null, null, 4 ) );
		Store::save_term( $b, $this->rule( null, null, 6 ) );

		$product = new \WC_Product_Simple();
		$product->set_name( 'Api categories' );
		$product->set_regular_price( '10' );
		$product->set_category_ids( array( $a, $b ) );
		$product->save();

		$this->assertSame( 12, perfqr_get_rules( $product )['step'] );
	}

	public function test_user_argument_picks_the_role_rule_and_no_rows_equals_v01() {
		$with = $this->product( $this->rule( 6 ) );
		$with->update_meta_data(
			'_perfqr_roles',
			array(
				array(
					'role' => 'customer',
					'min'  => 24,
					'max'  => null,
					'step' => null,
				),
			)
		);
		$with->save();
		$plain = $this->product( $this->rule( 6 ) );
		$user  = self::factory()->user->create_and_get( array( 'role' => 'customer' ) );

		$this->assertSame( 24, perfqr_get_rules( $with, $user )['min'] );
		$this->assertSame( 24, perfqr_get_rules( $with, $user->ID )['min'] );
		$this->assertSame( 6, perfqr_get_rules( $with )['min'] );
		$this->assertSame( $this->rule( 6 ), perfqr_get_rules( $plain, $user ) );
	}

	public function test_unknown_id_and_other_inputs_give_all_nulls() {
		$none = $this->rule();

		$this->assertSame( $none, perfqr_get_rules( 999999999 ) );
		$this->assertSame( $none, perfqr_get_rules( 'not a product' ) );
		$this->assertSame( $none, perfqr_get_rules( null ) );
	}

	public function test_perfqr_rules_filter_applies() {
		$product = $this->product( array() );
		$filter  = function () {
			return array( 'min' => 8 );
		};
		add_filter( 'perfqr_rules', $filter );

		$this->assertSame( 8, perfqr_get_rules( $product )['min'] );
		remove_filter( 'perfqr_rules', $filter );
	}
}
