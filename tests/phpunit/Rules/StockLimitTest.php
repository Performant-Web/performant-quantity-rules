<?php
/**
 * Rules\StockLimit: stock, backorders and sold-individually applied to the rule (SPEC §9, F9, Must never 3 and 4).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Rules;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\StockLimit;
use Performant\QuantityRules\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers apply(), limits(), allows() and nearest().
 */
class StockLimitTest extends WP_UnitTestCase {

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

	private function limits( int $min, ?int $max, int $step, ?int $only_left ): array {
		return array(
			'min'       => $min,
			'max'       => $max,
			'step'      => $step,
			'only_left' => $only_left,
		);
	}

	private function near( ?int $below, ?int $above ): array {
		return array(
			'below' => $below,
			'above' => $above,
		);
	}

	/**
	 * A saved simple product.
	 *
	 * @param int|null $stock      Stock to manage, or null for no stock management.
	 * @param string   $backorders 'no', 'notify' or 'yes'.
	 */
	private function product( ?int $stock = null, string $backorders = 'no' ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'StockLimit test' );
		$product->set_regular_price( '10' );
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
			$product->set_backorders( $backorders );
		}
		$product->save();
		return $product;
	}

	public function test_stock_below_minimum_lets_the_last_units_be_bought() {
		$limits = StockLimit::apply( $this->rule( 6 ), $this->product( 4 ) );

		$this->assertSame( $this->limits( 1, 4, 1, 4 ), $limits );
		$this->assertTrue( StockLimit::allows( $limits, 3 + 1 ) );
		$this->assertFalse( StockLimit::allows( $limits, 5 ) );
	}

	public function test_stock_below_step_lets_the_last_units_be_bought() {
		$limits = StockLimit::apply( $this->rule( null, null, 6 ), $this->product( 4 ) );

		$this->assertSame( $this->limits( 1, 4, 1, 4 ), $limits );
		$this->assertTrue( StockLimit::allows( $limits, 4 ) );
		$this->assertFalse( StockLimit::allows( $limits, 5 ) );
	}

	public function test_role_minimum_above_stock_still_lets_the_last_units_be_bought() {
		$product = $this->product( 4 );
		$product->update_meta_data(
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
		$product->save();
		$user = self::factory()->user->create_and_get( array( 'role' => 'customer' ) );
		wp_set_current_user( $user->ID );
		Resolver::flush();

		$this->assertSame( 24, Resolver::rules( $product )['min'] );
		$limits = StockLimit::limits( $product );
		$this->assertSame( 1, $limits['min'] );
		$this->assertSame( 4, $limits['max'] );
		wp_set_current_user( 0 );
	}

	public function test_backorders_keep_the_rule() {
		$limits = StockLimit::apply( $this->rule( 6 ), $this->product( 4, 'notify' ) );

		$this->assertSame( $this->limits( 6, null, 1, null ), $limits );
		$this->assertFalse( StockLimit::allows( $limits, 4 ) );
	}

	public function test_variation_with_stock_managed_by_its_parent() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'StockLimit variable' );
		$parent->set_manage_stock( true );
		$parent->set_stock_quantity( 4 );
		$parent->set_backorders( 'no' );
		$parent->save();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		$variation->save();
		$variation = wc_get_product( $variation->get_id() );

		$this->assertSame( $this->limits( 1, 4, 1, 4 ), StockLimit::apply( $this->rule( 6 ), $variation ) );
	}

	public function test_maximum_below_minimum_gives_way() {
		$product = $this->product();

		$this->assertSame( $this->limits( 10, null, 1, null ), StockLimit::apply( $this->rule( 10, 5 ), $product ) );
		$this->assertSame( $this->limits( 12, null, 6, null ), StockLimit::apply( $this->rule( 10, 11, 6 ), $product ) );
	}

	public function test_sold_individually_stays_buyable() {
		$product = $this->product();
		$product->set_sold_individually( true );
		$product->save();

		$this->assertSame( $this->limits( 1, 1, 1, null ), StockLimit::apply( $this->rule( 6 ), $product ) );
	}

	public function test_out_of_stock_leaves_the_rule() {
		$this->assertSame( $this->limits( 6, 60, 6, null ), StockLimit::apply( $this->rule( 6, 60, 6 ), $this->product( 0 ) ) );
	}

	public function test_stock_above_the_rule() {
		$rule = $this->rule( 6, 60, 6 );

		$this->assertSame( $this->limits( 6, 60, 6, null ), StockLimit::apply( $rule, $this->product( 100 ) ) );
		$this->assertSame( $this->limits( 6, 40, 6, null ), StockLimit::apply( $rule, $this->product( 40 ) ) );
		$this->assertSame( $this->limits( 6, 60, 6, null ), StockLimit::apply( $rule, $this->product() ) );
	}

	public function test_no_rule_and_minimum_rounded_up_to_the_step() {
		$product = $this->product();

		$this->assertSame( $this->limits( 1, null, 1, null ), StockLimit::apply( $this->rule( 1, null, 1 ), $product ) );
		$this->assertSame( $this->limits( 12, null, 6, null ), StockLimit::apply( $this->rule( 10, null, 6 ), $product ) );
	}

	public function test_limits_reads_the_resolved_rule() {
		$product = $this->product( 100 );
		Store::set_product( $product, $this->rule( 6, 60, 6 ) );
		$product->save();

		$this->assertSame( $this->limits( 6, 60, 6, null ), StockLimit::limits( $product ) );
	}

	public function test_no_rule_allows_every_positive_quantity() {
		$limits = StockLimit::limits( $this->product() );

		$this->assertSame( $this->limits( 1, null, 1, null ), $limits );
		$this->assertTrue( StockLimit::allows( $limits, 1 ) );
		$this->assertTrue( StockLimit::allows( $limits, 9999 ) );
		$this->assertFalse( StockLimit::allows( $limits, 0 ) );
		$this->assertFalse( StockLimit::allows( $limits, -3 ) );
	}

	public function test_allows_checks_step() {
		$limits = $this->limits( 6, 60, 6, null );

		$this->assertTrue( StockLimit::allows( $limits, 12 ) );
		$this->assertFalse( StockLimit::allows( $limits, 8 ) );
		$this->assertFalse( StockLimit::allows( $limits, 66 ) );
	}

	public function test_nearest() {
		$this->assertSame( $this->near( 6, 12 ), StockLimit::nearest( $this->limits( 1, null, 6, null ), 8 ) );
		$this->assertSame( $this->near( null, 6 ), StockLimit::nearest( $this->limits( 6, null, 1, null ), 4 ) );
		$this->assertSame( $this->near( 50, null ), StockLimit::nearest( $this->limits( 1, 50, 1, null ), 55 ) );
		$this->assertSame( $this->near( 60, null ), StockLimit::nearest( $this->limits( 1, 60, 6, null ), 61 ) );
	}
}
