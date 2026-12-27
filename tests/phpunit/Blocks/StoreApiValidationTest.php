<?php
/**
 * Blocks\StoreApiLimits: refusals in the Store API (F5, F6, SPEC §9).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Blocks;

use Performant\QuantityRules\Blocks\StoreApiLimits;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\TotalLimits;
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

	/**
	 * Empty the cart, add six, then ask for quantity 0 on the line. Returns what the shopper's cart shows afterwards.
	 */
	private function zero_update_outcome(): array {
		WC()->cart->empty_cart();
		$product = $this->product( array( '_perfqr_min' => 6 ) );
		$this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 6,
			)
		);
		$key      = $this->cart()['items'][0]['key'];
		$response = $this->post(
			'/wc/store/v1/cart/update-item',
			array(
				'key'      => $key,
				'quantity' => 0,
			)
		);
		return array(
			'status' => $response->get_status(),
			'code'   => $response->get_data()['code'] ?? null,
			'items'  => count( $this->cart()['items'] ),
		);
	}

	public function test_update_item_to_zero_is_answered_as_without_the_plugin() {
		$with_plugin = $this->zero_update_outcome();

		remove_filter( 'woocommerce_store_api_product_quantity_minimum', array( StoreApiLimits::class, 'minimum' ), 20 );
		remove_filter( 'woocommerce_store_api_product_quantity_maximum', array( StoreApiLimits::class, 'maximum' ), 20 );
		remove_filter( 'woocommerce_store_api_product_quantity_multiple_of', array( StoreApiLimits::class, 'multiple_of' ), 20 );
		remove_filter( 'woocommerce_store_api_cart_item_quantity_validation', array( StoreApiLimits::class, 'validate_quantity' ), 20 );
		remove_filter( 'rest_request_before_callbacks', array( StoreApiLimits::class, 'preflight' ), 10 );
		$without_plugin = $this->zero_update_outcome();
		StoreApiLimits::register();

		$this->assertNotSame( 'perfqr_minimum', $with_plugin['code'] );
		$this->assertSame( $without_plugin, $with_plugin );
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

	private function add( \WC_Product $product, int $quantity ): \WP_REST_Response {
		return $this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => $quantity,
			)
		);
	}

	private function checkout(): \WP_REST_Response {
		return $this->post(
			'/wc/store/v1/checkout',
			array(
				'billing_address' => array( 'email' => 'a@example.com' ),
				'payment_method'  => 'bacs',
			)
		);
	}

	private function category( string $name, array $meta ): int {
		$term = wp_insert_term( $name, 'product_cat' );
		foreach ( $meta as $key => $value ) {
			update_term_meta( $term['term_id'], $key, $value );
		}
		return (int) $term['term_id'];
	}

	public function tear_down() {
		delete_option( TotalLimits::MIN_OPTION );
		delete_option( TotalLimits::MAX_OPTION );
		TotalLimits::flush();
		parent::tear_down();
	}

	public function test_add_item_past_the_cart_maximum_is_refused_and_the_cart_stays() {
		update_option( TotalLimits::MAX_OPTION, 20 );
		TotalLimits::flush();
		$product = $this->product( array() );
		$this->assertSame( 201, $this->add( $product, 18 )->get_status() );

		$response = $this->add( $product, 5 );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqr_cart_max', $response->get_data()['code'] );
		$this->assertStringContainsString( '2', $response->get_data()['message'] );
		$this->assertSame( 18, $this->cart()['items'][0]['quantity'] );
	}

	public function test_add_item_past_a_category_total_is_refused() {
		$term    = $this->category( 'Boxes', array( TotalLimits::TERM_MAX => 10 ) );
		$product = $this->product( array() );
		wp_set_object_terms( $product->get_id(), array( $term ), 'product_cat' );
		TotalLimits::flush();
		$this->assertSame( 201, $this->add( $product, 8 )->get_status() );

		$response = $this->add( $product, 5 );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqr_category_max', $response->get_data()['code'] );
		$this->assertSame( 8, $this->cart()['items'][0]['quantity'] );
	}

	public function test_update_item_lowering_a_line_is_accepted_with_a_cart_maximum() {
		update_option( TotalLimits::MAX_OPTION, 20 );
		TotalLimits::flush();
		$product = $this->product( array() );
		$this->add( $product, 20 );
		$key = $this->cart()['items'][0]['key'];

		$response = $this->post(
			'/wc/store/v1/cart/update-item',
			array(
				'key'      => $key,
				'quantity' => 15,
			)
		);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 15, $this->cart()['items'][0]['quantity'] );
	}

	public function test_a_cart_below_the_cart_minimum_is_listed_and_checkout_refuses() {
		$product = $this->product( array() );
		$this->add( $product, 8 );
		update_option( TotalLimits::MIN_OPTION, 12 );
		TotalLimits::flush();

		$this->assertStringContainsString( '4', wp_json_encode( $this->cart()['errors'] ) );
		$this->assertNotSame( array(), $this->cart()['errors'] );
		$before   = $this->order_count();
		$response = $this->checkout();
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertSame( $before, $this->order_count() );
		$this->assertSame( 8, $this->cart()['items'][0]['quantity'] );
	}

	public function test_a_cart_below_a_category_minimum_is_listed_and_checkout_refuses() {
		$term    = $this->category( 'Crates', array( TotalLimits::TERM_MIN => 6 ) );
		$product = $this->product( array() );
		wp_set_object_terms( $product->get_id(), array( $term ), 'product_cat' );
		$this->add( $product, 4 );
		TotalLimits::flush();

		$this->assertStringContainsString( 'Crates', wp_json_encode( $this->cart()['errors'] ) );
		$before = $this->order_count();
		$this->assertGreaterThanOrEqual( 400, $this->checkout()->get_status() );
		$this->assertSame( $before, $this->order_count() );
		$this->assertSame( 4, $this->cart()['items'][0]['quantity'] );
	}
}
