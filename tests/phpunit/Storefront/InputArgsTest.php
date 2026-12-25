<?php
/**
 * Storefront\InputArgs: the quantity field, variation data and Only N left (F1, F2, F4, F9).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Storefront;

use Performant\QuantityRules\Plugin;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Storefront\InputArgs;
use WP_UnitTestCase;

/**
 * One test per WooCommerce hook, through WooCommerce's own callers.
 */
class InputArgsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Resolver::register();
		Resolver::flush();
		if ( ! has_filter( 'woocommerce_quantity_input_args', array( InputArgs::class, 'input_args' ) ) ) {
			InputArgs::register();
		}
	}

	private function product( array $meta, ?int $stock = null, string $backorders = 'no' ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'InputArgs test' );
		$product->set_regular_price( '10' );
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
			$product->set_backorders( $backorders );
		}
		$product->save();
		foreach ( $meta as $key => $value ) {
			update_post_meta( $product->get_id(), $key, $value );
		}
		Resolver::flush();
		return wc_get_product( $product->get_id() );
	}

	public function test_quantity_input_args_hook() {
		$product = $this->product(
			array(
				'_perfqr_min'  => 6,
				'_perfqr_max'  => 60,
				'_perfqr_step' => 6,
			)
		);
		$html    = woocommerce_quantity_input( array(), $product, false );

		$this->assertStringContainsString( 'value="6"', $html );
		$this->assertStringContainsString( 'min="6"', $html );
		$this->assertStringContainsString( 'max="60"', $html );
		$this->assertStringContainsString( 'step="6"', $html );
	}

	public function test_no_rule_leaves_woocommerce_output() {
		$product = $this->product( array() );
		$with    = woocommerce_quantity_input( array(), $product, false );
		remove_filter( 'woocommerce_quantity_input_args', array( InputArgs::class, 'input_args' ), 20 );
		$without = woocommerce_quantity_input( array(), $product, false );
		InputArgs::register();

		$strip = static fn( string $html ): string => preg_replace( '/quantity_[0-9a-f]+/', 'quantity_x', $html );
		$this->assertSame( $strip( $without ), $strip( $with ) );
	}

	public function test_availability_text_hook() {
		$product = $this->product( array( '_perfqr_min' => 6 ), 4 );
		$html    = woocommerce_quantity_input( array(), $product, false );

		$this->assertStringContainsString( 'min="1"', $html );
		$this->assertStringContainsString( 'max="4"', $html );
		$this->assertSame( 'Only 4 left', $product->get_availability()['availability'] );

		$backorder = $this->product( array( '_perfqr_min' => 6 ), 4, 'notify' );
		$this->assertStringContainsString( 'min="6"', woocommerce_quantity_input( array(), $backorder, false ) );
		$this->assertStringNotContainsString( 'Only 4 left', $backorder->get_availability()['availability'] );
	}

	public function test_stricter_value_wins() {
		$product = $this->product( array( '_perfqr_max' => 60 ) );
		$filter  = static function ( $args ) {
			$args['max_value'] = 30;
			return $args;
		};
		add_filter( 'woocommerce_quantity_input_args', $filter, 10 );
		$html = woocommerce_quantity_input( array(), $product, false );
		remove_filter( 'woocommerce_quantity_input_args', $filter, 10 );

		$this->assertStringContainsString( 'max="30"', $html );
	}

	public function test_cart_line_keeps_its_quantity() {
		$product = $this->product( array( '_perfqr_min' => 6 ) );
		$page    = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_cart_page_id', $page );
		$this->go_to( get_permalink( $page ) );
		$args = apply_filters(
			'woocommerce_quantity_input_args', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
			array(
				'input_value' => 4,
				'min_value'   => 0,
				'max_value'   => '',
				'step'        => 1,
			),
			$product
		);

		$this->assertTrue( is_cart() );
		$this->assertSame( 4, $args['input_value'] );
		$this->assertLessThanOrEqual( 4, $args['min_value'] );
	}

	public function test_grouped_child_keeps_minimum_zero() {
		$product = $this->product( array( '_perfqr_min' => 6 ) );
		$args    = apply_filters(
			'woocommerce_quantity_input_args', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
			array(
				'input_name'  => 'quantity[' . $product->get_id() . ']',
				'input_value' => 0,
				'min_value'   => 0,
				'max_value'   => '',
				'step'        => 1,
			),
			$product
		);

		$this->assertSame( 0, $args['min_value'] );
		$this->assertSame( 0, $args['input_value'] );
	}

	public function test_available_variation_hook() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'InputArgs variable' );
		$parent->save();
		update_post_meta( $parent->get_id(), '_perfqr_min', 6 );

		$ids = array();
		foreach ( array(
			'Small' => null,
			'Large' => 12,
		) as $name => $min ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_regular_price( '10' );
			$variation->save();
			if ( $min ) {
				update_post_meta( $variation->get_id(), '_perfqr_min', $min );
			}
			$ids[ $name ] = $variation->get_id();
		}
		Resolver::flush();
		\WC_Product_Variable::sync( $parent->get_id() );
		$parent = wc_get_product( $parent->get_id() );

		$small = $parent->get_available_variation( wc_get_product( $ids['Small'] ) );
		$large = $parent->get_available_variation( wc_get_product( $ids['Large'] ) );

		$this->assertSame( 6, $small['min_qty'] );
		$this->assertSame( 12, $large['min_qty'] );
		$this->assertArrayHasKey( 'perfqr_step', $large );
	}

	public function test_two_category_rules_cost_at_most_two_queries() {
		$product = $this->product( array() );
		$cats    = array( self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) ), self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) ) );
		foreach ( $cats as $cat ) {
			update_term_meta( $cat, 'perfqr_min', 4 );
		}
		wp_set_object_terms( $product->get_id(), $cats, 'product_cat' );
		$product = wc_get_product( $product->get_id() );

		$render = function () use ( $product ) {
			wp_cache_flush();
			Resolver::flush();
			$count   = 0;
			$counter = static function ( $query ) use ( &$count ) {
				++$count;
				return $query;
			};
			add_filter( 'query', $counter );
			woocommerce_quantity_input( array(), $product, false );
			remove_filter( 'query', $counter );
			return $count;
		};
		// The baseline goes first so one-off template lookups are paid before the measured render.
		remove_filter( 'woocommerce_quantity_input_args', array( InputArgs::class, 'input_args' ), 20 );
		$without = $render();
		InputArgs::register();
		$with = $render();

		$this->assertLessThanOrEqual( 2, $with - $without );
	}
}
