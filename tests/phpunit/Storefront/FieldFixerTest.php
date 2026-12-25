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

	public function test_script_is_under_2_kb() {
		$this->assertLessThan( 2048, filesize( dirname( __DIR__, 3 ) . '/assets/js/field-fixer.js' ) );
	}
}
