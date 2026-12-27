<?php
/**
 * Must never 2: a refused action never changes a cart quantity, on every path (SPEC §7, §12).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Blocks\StoreApiLimits;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\TotalLimits;
use Performant\QuantityRules\Storefront\AddToCart;
use Performant\QuantityRules\Storefront\CartCheck;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Each test makes one refusal and compares the cart's quantities before and after.
 */
class NoSilentChangeTest extends WP_UnitTestCase {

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
		if ( ! has_filter( 'woocommerce_update_cart_validation', array( CartCheck::class, 'validate_update' ) ) ) {
			CartCheck::register();
		}
		if ( ! has_filter( 'rest_request_before_callbacks', array( StoreApiLimits::class, 'preflight' ) ) ) {
			StoreApiLimits::register();
		}
		rest_get_server();
	}

	public function tear_down() {
		TotalLimits::flush();
		parent::tear_down();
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

	/**
	 * The cart's quantities by line.
	 *
	 * @return array<string,int> Cart item key => quantity.
	 */
	private function snapshot(): array {
		$quantities = array();
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$quantities[ $key ] = (int) $item['quantity'];
		}
		return $quantities;
	}

	private function error_notices(): string {
		return wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
	}

	/**
	 * Makes the rule stricter after the line is in the cart, as an admin edit would.
	 */
	private function cart_line_then_raise_minimum(): array {
		$product = $this->product( array() );
		$key     = WC()->cart->add_to_cart( $product->get_id(), 3 );
		update_post_meta( $product->get_id(), '_perfqr_min', 4 );
		Resolver::flush();
		WC()->cart->cart_contents[ $key ]['data'] = wc_get_product( $product->get_id() );
		return array( $product, $key );
	}

	private function post( string $route, array $params ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	private function store_cart(): array {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
		return json_decode( wp_json_encode( $response->get_data() ), true );
	}

	private function store_quantities(): array {
		return wp_list_pluck( $this->store_cart()['items'], 'quantity', 'key' );
	}

	public function test_classic_add_to_cart_refusal_keeps_quantities() {
		$product = $this->product( array( '_perfqr_max' => 5 ) );
		WC()->cart->add_to_cart( $product->get_id(), 4 );
		$before = $this->snapshot();

		$_REQUEST['add-to-cart'] = (string) $product->get_id();
		$_REQUEST['quantity']    = '3';
		\WC_Form_Handler::add_to_cart_action( '' );
		unset( $_REQUEST['add-to-cart'], $_REQUEST['quantity'] );

		$this->assertSame( $before, $this->snapshot() );
		$this->assertNotSame( '', $this->error_notices() );
	}

	/**
	 * WooCommerce's update handler defines WOOCOMMERCE_CART for good, so it gets its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_classic_cart_update_refusal_keeps_quantities() {
		$product = $this->product( array( '_perfqr_step' => 6 ) );
		$key     = WC()->cart->add_to_cart( $product->get_id(), 12 );
		$before  = $this->snapshot();
		$nonce   = wp_create_nonce( 'woocommerce-cart' );

		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$_POST['update_cart']    = '1';
		$_REQUEST['update_cart'] = '1';
		$_POST['_wpnonce']       = $nonce;
		$_REQUEST['_wpnonce']    = $nonce;
		$_POST['cart']           = array( $key => array( 'qty' => '10' ) );
		\WC_Form_Handler::update_cart_action();
		unset( $_POST['update_cart'], $_POST['cart'], $_POST['_wpnonce'], $_REQUEST['_wpnonce'], $_REQUEST['update_cart'] );
		// phpcs:enable

		$this->assertSame( $before, $this->snapshot() );
		$this->assertNotSame( '', $this->error_notices() );
	}

	public function test_cart_and_category_total_refusals_and_flags_keep_quantities() {
		update_option( 'perfqr_cart_max', '5' );
		update_option( 'perfqr_cart_min', '50' );
		TotalLimits::flush();
		$cat = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $cat, 'perfqr_total_max', '3' );
		update_term_meta( $cat, 'perfqr_total_min', '9' );
		$product = $this->product( array() );
		$product->set_category_ids( array( $cat ) );
		$product->save();
		$product = wc_get_product( $product->get_id() );
		WC()->cart->add_to_cart( $product->get_id(), 2 );
		TotalLimits::flush();
		$before = $this->snapshot();

		$this->assertFalse( AddToCart::validate( true, $product->get_id(), 2 ) );
		$this->assertFalse( AddToCart::validate( true, $this->product( array() )->get_id(), 4 ) );
		wc_clear_notices();
		CartCheck::check_cart();
		$this->assertNotSame( '', $this->error_notices() );
		$this->assertSame( $before, $this->snapshot() );
	}

	public function test_check_cart_items_after_a_rule_change_keeps_quantities() {
		$this->cart_line_then_raise_minimum();
		$before = $this->snapshot();

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		do_action( 'woocommerce_check_cart_items' );

		$this->assertSame( $before, $this->snapshot() );
		$this->assertNotSame( '', $this->error_notices() );
	}

	public function test_store_api_add_item_refusal_keeps_quantities() {
		$product = $this->product( array( '_perfqr_max' => 5 ) );
		$added   = $this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 4,
			)
		);
		$this->assertSame( 201, $added->get_status(), wp_json_encode( $added->get_data() ) );
		$before = $this->store_quantities();

		$response = $this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 3,
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertNotEmpty( $response->get_data()['message'] );
		$this->assertSame( $before, $this->store_quantities() );
	}

	public function test_store_api_update_item_refusal_keeps_quantities() {
		$product = $this->product( array( '_perfqr_step' => 6 ) );
		$this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 12,
			)
		);
		$before = $this->store_quantities();
		$key    = (string) array_key_first( $before );

		$response = $this->post(
			'/wc/store/v1/cart/update-item',
			array(
				'key'      => $key,
				'quantity' => 10,
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertNotEmpty( $response->get_data()['message'] );
		$this->assertSame( $before, $this->store_quantities() );
	}

	public function test_store_api_cart_after_a_rule_change_flags_the_line_and_keeps_quantities() {
		$product = $this->product( array() );
		$this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 3,
			)
		);
		$before = $this->store_quantities();
		update_post_meta( $product->get_id(), '_perfqr_min', 4 );
		Resolver::flush();

		$cart = $this->store_cart();

		$this->assertSame( $before, wp_list_pluck( $cart['items'], 'quantity', 'key' ) );
		$this->assertStringContainsString( 'Box', wp_json_encode( $cart['errors'] ) );
		$this->assertSame( 3, $cart['items'][0]['quantity_limits']['minimum'] );
	}

	public function test_store_api_checkout_after_a_rule_change_keeps_quantities() {
		$product = $this->product( array() );
		$this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 3,
			)
		);
		$before = $this->store_quantities();
		update_post_meta( $product->get_id(), '_perfqr_min', 4 );
		Resolver::flush();

		$response = $this->post(
			'/wc/store/v1/checkout',
			array(
				'billing_address' => array( 'email' => 'a@example.com' ),
				'payment_method'  => 'bacs',
			)
		);

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertStringContainsString( 'Box', wp_json_encode( $response->get_data() ) );
		$this->assertSame( $before, $this->store_quantities() );
	}

	public function test_store_api_cart_maximum_refusal_keeps_quantities() {
		update_option( TotalLimits::MAX_OPTION, 10 );
		TotalLimits::flush();
		$product = $this->product( array() );
		$this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 8,
			)
		);
		$before = $this->store_quantities();

		$response = $this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 5,
			)
		);
		delete_option( TotalLimits::MAX_OPTION );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfqr_cart_max', $response->get_data()['code'] );
		$this->assertSame( $before, $this->store_quantities() );
	}

	public function test_store_api_checkout_below_the_cart_minimum_keeps_quantities() {
		$product = $this->product( array() );
		$this->post(
			'/wc/store/v1/cart/add-item',
			array(
				'id'       => $product->get_id(),
				'quantity' => 3,
			)
		);
		$before = $this->store_quantities();
		update_option( TotalLimits::MIN_OPTION, 12 );
		TotalLimits::flush();

		$cart     = $this->store_cart();
		$response = $this->post(
			'/wc/store/v1/checkout',
			array(
				'billing_address' => array( 'email' => 'a@example.com' ),
				'payment_method'  => 'bacs',
			)
		);
		delete_option( TotalLimits::MIN_OPTION );

		$this->assertNotSame( array(), $cart['errors'] );
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertSame( $before, $this->store_quantities() );
	}
}
