<?php
/**
 * Blocks\StoreApiLimits: the SPEC §10 query budget on a 20-line cart (F5, F6).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Blocks;

use Performant\QuantityRules\Blocks\StoreApiLimits;
use Performant\QuantityRules\Rules\Resolver;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Measures the cart and update-item routes with and without our Store API hooks, on a cold cache.
 */
class StoreApiBudgetTest extends WP_UnitTestCase {

	private const LINES = 20;

	/**
	 * How often the perfqr_rules filter ran, by product id.
	 *
	 * @var array<int, int>
	 */
	private array $calls = array();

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

	/**
	 * Twenty products with a minimum of 1 from one category rule, one line each.
	 *
	 * @return string The first line's cart key.
	 */
	private function fill_cart(): string {
		$cat = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		\Performant\QuantityRules\Rules\Store::save_term(
			$cat,
			array(
				'min'  => 1,
				'max'  => null,
				'step' => null,
			)
		);
		$first = '';
		for ( $i = 0; $i < self::LINES; $i++ ) {
			$product = new \WC_Product_Simple();
			$product->set_name( 'Box ' . $i );
			$product->set_regular_price( '10' );
			$product->set_category_ids( array( $cat ) );
			$product->save();
			$key   = WC()->cart->add_to_cart( $product->get_id(), 2 );
			$first = '' === $first ? $key : $first;
		}
		return $first;
	}

	private function remove_our_hooks(): void {
		remove_all_filters( 'woocommerce_store_api_product_quantity_minimum', 20 );
		remove_all_filters( 'woocommerce_store_api_product_quantity_maximum', 20 );
		remove_all_filters( 'woocommerce_store_api_product_quantity_multiple_of', 20 );
		remove_all_filters( 'woocommerce_store_api_cart_item_quantity_validation', 20 );
		remove_filter( 'rest_request_before_callbacks', array( StoreApiLimits::class, 'preflight' ), 10 );
	}

	/**
	 * Queries one request costs on a cold cache.
	 *
	 * @param string $method The method.
	 * @param string $route  The route.
	 * @param array  $params Body params.
	 * @return int
	 */
	private function cost( string $method, string $route, array $params = array() ): int {
		global $wpdb;
		wp_cache_flush();
		Resolver::flush();
		$this->calls = array();
		$request     = new WP_REST_Request( $method, $route );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body_params( $params );
		$start    = $wpdb->num_queries;
		$response = rest_do_request( $request );
		$queries  = $wpdb->num_queries - $start;
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return $queries;
	}

	private function count_filter_calls(): void {
		add_filter(
			'perfqr_rules',
			function ( $rules, $product ) {
				$id                 = $product->get_id();
				$this->calls[ $id ] = ( $this->calls[ $id ] ?? 0 ) + 1;
				return $rules;
			},
			10,
			2
		);
	}

	/**
	 * Runs one route with and without our hooks and checks the budget and the per-product lookup count.
	 *
	 * @param string $method The method.
	 * @param string $route  The route.
	 * @param array  $params Body params.
	 */
	private function assert_budget( string $method, string $route, array $params ): void {
		$this->count_filter_calls();
		$with  = $this->cost( $method, $route, $params );
		$calls = $this->calls;
		$this->remove_our_hooks();
		$without = $this->cost( $method, $route, $params );

		$this->assertLessThanOrEqual( 3 * self::LINES, $with - $without, "With {$with}, without {$without}." );
		$this->assertCount( self::LINES, $calls );
		foreach ( $calls as $id => $count ) {
			$this->assertSame( 1, $count, "perfqr_rules ran {$count} times for product {$id}." );
		}
	}

	public function test_get_cart_of_twenty_lines_stays_in_budget() {
		$this->fill_cart();
		$this->assert_budget( 'GET', '/wc/store/v1/cart', array() );
	}

	public function test_update_item_on_twenty_lines_stays_in_budget() {
		$key = $this->fill_cart();
		$this->assert_budget(
			'POST',
			'/wc/store/v1/cart/update-item',
			array(
				'key'      => $key,
				'quantity' => 3,
			)
		);
	}
}
