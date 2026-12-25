<?php
/**
 * Blocks\StoreApiLimits: refusals in the Store API (F5, F6, SPEC §9).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Blocks;

use Performant\QuantityRules\Blocks\StoreApiLimits;
use Performant\QuantityRules\Rules\Resolver;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Goes through WooCommerce's own Store API routes with a Store API nonce.
 */
class StoreApiValidationTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_load_cart' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		Resolver::register();
		Resolver::flush();
		if ( ! has_filter( 'rest_request_before_callbacks', array( StoreApiLimits::class, 'preflight' ) ) ) {
			StoreApiLimits::register();
		}
		rest_get_server();
	}

	private function product( array $meta ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Box' );
		$product->set_regular_price( '10' );
		$product->save();
		foreach ( $meta as $key => $value ) {
			update_post_meta( $product->get_id(), $key, $value );
		}
		Resolver::flush();
		return wc_get_product( $product->get_id() );
	}

	private function post( string $route, array $params ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	private function cart(): array {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
		return json_decode( wp_json_encode( $response->get_data() ), true );
	}

	private function order_count(): int {
		$args = array(
			'limit'  => -1,
			'status' => array_keys( wc_get_order_statuses() ),
			'return' => 'ids',
		);
		return count( wc_get_orders( $args ) );
	}

	public function test_add_item_below_the_minimum_is_refused() {
		$product  = $this->product( array( '_perfqr_min' => 6 ) );
		$response = $this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 4,
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqr_minimum', $response->get_data()['code'] );
		$this->assertSame( array(), $this->cart()['items'] );
	}

	public function test_update_item_off_the_step_is_refused_and_the_line_stays() {
		$product = $this->product(
			array(
				'_perfqr_min'  => 6,
				'_perfqr_step' => 6,
			)
		);
		$added   = $this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 12,
			)
		);
		$this->assertSame( 201, $added->get_status(), wp_json_encode( $added->get_data() ) );
		$key = $this->cart()['items'][0]['key'];

		$response = $this->post(
			'/wc/store/v1/cart/update-item',
			array(
				'key'      => $key,
				'quantity' => 10,
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqr_step', $response->get_data()['code'] );
		$this->assertSame( 12, $this->cart()['items'][0]['quantity'] );
	}

	public function test_a_changed_rule_flags_the_line_and_checkout_refuses() {
		$product = $this->product( array() );
		$this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 3,
			)
		);
		update_post_meta( $product->get_id(), '_perfqr_min', 4 );
		Resolver::flush();

		$cart = $this->cart();
		$this->assertSame( 3, $cart['items'][0]['quantity'] );
		$this->assertStringContainsString( 'Box', wp_json_encode( $cart['errors'] ) );

		$before   = $this->order_count();
		$response = $this->post(
			'/wc/store/v1/checkout',
			array(
				'billing_address' => array( 'email' => 'a@example.com' ),
				'payment_method'  => 'bacs',
			)
		);
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertStringContainsString( 'Box', wp_json_encode( $response->get_data() ) );
		$this->assertSame( $before, $this->order_count() );
		$this->assertSame( 3, $this->cart()['items'][0]['quantity'] );
	}
}
