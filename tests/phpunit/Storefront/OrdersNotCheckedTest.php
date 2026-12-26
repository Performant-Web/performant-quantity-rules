<?php
/**
 * Orders made in the admin or in code are not checked (SPEC §11, Must never 5).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Storefront;

use Performant\QuantityRules\Rules\Resolver;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * A rule-breaking quantity goes into an order made by hand.
 */
class OrdersNotCheckedTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		wc_clear_notices();
	}

	private function min6_product(): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Box of 6' );
		$product->set_regular_price( '10' );
		$product->save();
		update_post_meta( $product->get_id(), '_perfqr_min', 6 );
		Resolver::flush();
		return wc_get_product( $product->get_id() );
	}

	public function test_order_made_in_code_keeps_a_quantity_below_the_minimum() {
		$product = $this->min6_product();
		$order   = wc_create_order();
		$order->add_product( $product, 3 );
		$order->calculate_totals();

		$items = array_values( $order->get_items() );
		$this->assertCount( 1, $items );
		$this->assertSame( 3, $items[0]->get_quantity() );
		$this->assertCount( 0, wc_get_notices( 'error' ) );
	}

	public function test_rest_order_by_an_administrator_keeps_a_quantity_below_the_minimum() {
		$product = $this->min6_product();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wc/v3/orders' );
		$request->set_header( 'content-type', 'application/json' );
		$line = array(
			'product_id' => $product->get_id(),
			'quantity'   => 3,
		);
		$request->set_body( wp_json_encode( array( 'line_items' => array( $line ) ) ) );
		$response = rest_do_request( $request );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 3, $response->get_data()['line_items'][0]['quantity'] );
	}
}
