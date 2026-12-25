<?php
/**
 * Blocks\StoreApiLimits: the rule in the Store API's product and cart responses (F5, SPEC §9).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Blocks;

use Performant\QuantityRules\Blocks\StoreApiLimits;
use Performant\QuantityRules\Rules\Resolver;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Goes through WooCommerce's own Store API routes.
 */
class StoreApiLimitsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_load_cart' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		Resolver::register();
		Resolver::flush();
		if ( ! has_filter( 'woocommerce_store_api_product_quantity_minimum', array( StoreApiLimits::class, 'minimum' ) ) ) {
			StoreApiLimits::register();
		}
		rest_get_server();
	}

	private function product( array $meta, ?int $stock = null ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Box' );
		$product->set_regular_price( '10' );
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
		}
		$product->save();
		foreach ( $meta as $key => $value ) {
			update_post_meta( $product->get_id(), $key, $value );
		}
		Resolver::flush();
		return wc_get_product( $product->get_id() );
	}

	private function data( string $route ): array {
		$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		return json_decode( wp_json_encode( $response->get_data() ), true );
	}

	private function add_to_cart( int $id ): array {
		return $this->data( '/wc/store/v1/products/' . $id )['add_to_cart'];
	}

	private function cart_limits(): array {
		return $this->data( '/wc/store/v1/cart' )['items'][0];
	}

	public function test_product_response_carries_the_rule() {
		$product = $this->product(
			array(
				'_perfqr_min'  => 6,
				'_perfqr_max'  => 60,
				'_perfqr_step' => 6,
			)
		);
		$limits  = $this->add_to_cart( $product->get_id() );
		$this->assertSame( 6, $limits['minimum'] );
		$this->assertSame( 60, $limits['maximum'] );
		$this->assertSame( 6, $limits['multiple_of'] );
	}

	public function test_variation_limits() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		$variation->save();
		update_post_meta( $variation->get_id(), '_perfqr_min', 12 );
		Resolver::flush();

		$this->assertSame( 12, $this->add_to_cart( $variation->get_id() )['minimum'] );
	}

	public function test_stock_overrides_the_rule() {
		$product = $this->product( array( '_perfqr_min' => 6 ), 4 );
		$limits  = $this->add_to_cart( $product->get_id() );
		$this->assertSame( 1, $limits['minimum'] );
		$this->assertSame( 4, $limits['maximum'] );
	}

	public function test_no_rule_leaves_woocommerce_values() {
		$product = $this->product( array() );
		$with    = $this->add_to_cart( $product->get_id() );
		remove_all_filters( 'woocommerce_store_api_product_quantity_minimum', 20 );
		$without = $this->add_to_cart( $product->get_id() );
		$this->assertSame( $without, $with );
		$this->assertSame( 1, $with['minimum'] );
	}

	public function test_cart_item_limits() {
		$product = $this->product(
			array(
				'_perfqr_min'  => 6,
				'_perfqr_max'  => 60,
				'_perfqr_step' => 6,
			)
		);
		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body_params(
			array(
				'id'       => $product->get_id(),
				'quantity' => 6,
			)
		);
		$added = rest_do_request( $request );
		$this->assertSame( 201, $added->get_status(), wp_json_encode( $added->get_data() ) );

		$limits = $this->cart_limits()['quantity_limits'];
		$this->assertSame( 6, $limits['minimum'] );
		$this->assertSame( 60, $limits['maximum'] );
		$this->assertSame( 6, $limits['multiple_of'] );
	}

	public function test_a_broken_line_keeps_its_quantity() {
		$product = $this->product( array() );
		WC()->cart->add_to_cart( $product->get_id(), 3 );
		update_post_meta( $product->get_id(), '_perfqr_min', 4 );
		Resolver::flush();

		$item = $this->cart_limits();
		$this->assertSame( 3, $item['quantity'] );
		$this->assertLessThanOrEqual( 3, $item['quantity_limits']['minimum'] );
	}

	public function test_stricter_value_from_another_filter_shows() {
		$product = $this->product(
			array(
				'_perfqr_max'  => 60,
				'_perfqr_step' => 4,
			)
		);
		add_filter(
			'woocommerce_store_api_product_quantity_maximum',
			function () {
				return 30;
			},
			10
		);
		add_filter(
			'woocommerce_store_api_product_quantity_multiple_of',
			function () {
				return 6;
			},
			10
		);
		$limits = $this->add_to_cart( $product->get_id() );
		$this->assertSame( 24, $limits['maximum'] ); // 30 floored to a multiple of 12.
		$this->assertSame( 12, $limits['multiple_of'] );
	}
}
