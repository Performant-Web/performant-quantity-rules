<?php
/**
 * SPEC §12 edge cases not covered elsewhere: a very large maximum, a guest and a customer, a multisite subsite.
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Blocks\StoreApiLimits;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\Store;
use Performant\QuantityRules\Rules\StockLimit;
use Performant\QuantityRules\Storefront\AddToCart;
use Performant\QuantityRules\Storefront\InputArgs;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Goes through WooCommerce's own add to cart form handler and Store API routes, as a shopper's requests do.
 */
class EdgeCasesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_load_cart' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
		Resolver::register();
		Resolver::flush();
		if ( ! has_filter( 'woocommerce_add_to_cart_validation', array( AddToCart::class, 'validate' ) ) ) {
			AddToCart::register();
		}
		if ( ! has_filter( 'rest_request_before_callbacks', array( StoreApiLimits::class, 'preflight' ) ) ) {
			StoreApiLimits::register();
		}
		rest_get_server();
	}

	/**
	 * A saved simple product with the given rule meta and, optionally, stock management.
	 *
	 * @param array<string, int> $meta  Rule meta keys and values.
	 * @param int|null           $stock Stock to manage, or null for none.
	 */
	private function product( array $meta, ?int $stock = null ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Box' );
		$product->set_regular_price( '10' );
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
			$product->set_backorders( 'no' );
		}
		$product->save();
		foreach ( $meta as $key => $value ) {
			update_post_meta( $product->get_id(), $key, $value );
		}
		Resolver::flush();
		return wc_get_product( $product->get_id() );
	}

	/**
	 * What WooCommerce's form and AJAX handlers do: run the validation filter, then add.
	 *
	 * @param int $product_id The product.
	 * @param int $quantity   The quantity.
	 * @return string|false The cart key, or false when refused.
	 */
	private function add( int $product_id, int $quantity ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, 0, array() );
		return $passed ? WC()->cart->add_to_cart( $product_id, $quantity ) : false;
	}

	/**
	 * The validation filter's verdict alone, without adding to the cart.
	 *
	 * @param int $product_id The product.
	 * @param int $quantity   The quantity.
	 */
	private function validates( int $product_id, int $quantity ): bool {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		return (bool) apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, 0, array() );
	}

	private function notices(): string {
		return wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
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

	public function test_very_large_maximum_lets_the_maximum_be_bought_and_refuses_one_more() {
		$product = $this->product( array( '_perfqr_max' => Store::MAX_VALUE ) );

		$this->assertNotFalse( $this->add( $product->get_id(), Store::MAX_VALUE ) );
		$this->assertSame( '', $this->notices(), 'Buying the maximum is not a perfqr_ refusal.' );

		$this->assertFalse( $this->add( $product->get_id(), 1 ) );
		// The shopper reads the number formatted for the locale (number_format_i18n), not the raw integer.
		$this->assertStringContainsString( '999,999,999', $this->notices() );
		$this->assertSame( Store::MAX_VALUE, WC()->cart->get_cart_contents_count() );
	}

	public function test_very_large_maximum_is_the_quantity_field_max() {
		$product = $this->product( array( '_perfqr_max' => Store::MAX_VALUE ) );

		$args = InputArgs::input_args(
			array(
				'min_value'   => 1,
				'max_value'   => '',
				'input_value' => 1,
				'input_name'  => 'quantity',
			),
			$product
		);

		$this->assertSame( Store::MAX_VALUE, $args['max_value'] );
	}

	public function test_very_large_step_has_no_overflow_in_nearest() {
		$rule   = array(
			'min'  => null,
			'max'  => null,
			'step' => Store::MAX_VALUE,
		);
		$limits = StockLimit::apply( $rule, $this->product( array() ) );

		$this->assertTrue( StockLimit::allows( $limits, Store::MAX_VALUE ) );
		$this->assertSame(
			array(
				'below' => null,
				'above' => Store::MAX_VALUE,
			),
			StockLimit::nearest( $limits, Store::MAX_VALUE - 1 )
		);
	}

	/**
	 * A minimum below which the Store API refuses an add, for whoever is the current user.
	 */
	private function assert_store_refusal_below_minimum(): void {
		$product = $this->product( array( '_perfqr_min' => 6 ) );
		WC()->cart->empty_cart();
		$before = $this->cart()['items'];

		$response = $this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 4,
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqr_minimum', $response->get_data()['code'] );
		$this->assertSame( $before, $this->cart()['items'] );
	}

	public function test_guest_is_refused_below_minimum_through_store_api() {
		wp_set_current_user( 0 );

		$this->assert_store_refusal_below_minimum();
	}

	public function test_customer_is_refused_below_minimum_through_store_api() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$this->assert_store_refusal_below_minimum();
	}

	public function test_subsite_rule_does_not_leak_into_the_main_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite run (bin/check runs one).' );
		}
		$main = get_current_blog_id();
		$site = self::factory()->blog->create();

		switch_to_blog( $site );
		if ( class_exists( 'WC_Install' ) ) {
			// A new site has no WooCommerce tables until its install runs (bootstrap does this for the main site).
			\WC_Install::install();
		}
		$on_site = $this->product( array( '_perfqr_min' => 6 ) );
		$id      = $on_site->get_id();
		$this->assertFalse( $this->validates( $id, 2 ), 'The rule holds on the subsite.' );
		switch_to_blog( $main );

		// A product on the main site with the same post id and no rule.
		$plain = wp_insert_post(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
				'post_title'  => 'Plain',
				'import_id'   => $id,
			)
		);
		$this->assertSame( $id, $plain, 'The main site has a product with the subsite\'s post id.' );
		// Only the rule is checked here: this bare post has no price, so WooCommerce would refuse the cart add for that.
		$this->assertTrue( $this->validates( $plain, 2 ), 'The subsite\'s rule must not refuse the main site\'s product.' );
	}
}
