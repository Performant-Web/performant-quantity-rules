<?php
/**
 * A classic cart line is never changed by a rule that moves under it (Must never 2, F5 criterion 3, F6).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Storefront;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Storefront\CartCheck;
use Performant\QuantityRules\Storefront\InputArgs;
use WP_UnitTestCase;

/**
 * Loads the cart from the session and renders the cart page after the minimum moved above the line.
 */
class CartLineKeptTest extends WP_UnitTestCase {

	/**
	 * Backtraces of every write to a line quantity.
	 *
	 * @var string[]
	 */
	private array $writes = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		wc_load_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
		Resolver::register();
		Resolver::flush();
		if ( ! has_filter( 'woocommerce_update_cart_validation', array( CartCheck::class, 'validate_update' ) ) ) {
			CartCheck::register();
			InputArgs::register();
		}
		$record = function () {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_wp_debug_backtrace_summary -- A test naming the writer.
			$this->writes[] = implode( ' < ', wp_debug_backtrace_summary( null, 3, false ) );
		};
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hooks.
		add_action( 'woocommerce_after_cart_item_quantity_update', $record );
		add_action( 'woocommerce_cart_item_set_quantity', $record );
		// phpcs:enable
	}

	/**
	 * The cart page defines WOOCOMMERCE_CART for good, which would make is_cart() true in later tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_line_of_4_stays_4_after_the_minimum_moves_to_8() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Box' );
		$product->set_regular_price( '10' );
		$product->save();
		$id  = $product->get_id();
		$key = WC()->cart->add_to_cart( $id, 4 );
		WC()->cart->set_session();
		$this->writes = array();

		update_post_meta( $id, '_perfqr_min', 8 );
		Resolver::flush();

		WC()->cart->get_cart_from_session();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WooCommerce's constant.
		define( 'WOOCOMMERCE_CART', true );
		ob_start();
		\WC_Shortcode_Cart::output( array() );
		$html = ob_get_clean();
		WC()->cart->get_cart_from_session();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		do_action( 'woocommerce_check_cart_items' );

		$this->assertSame( array(), $this->writes, 'Something wrote a quantity: ' . implode( ' | ', $this->writes ) );
		$this->assertSame( 4, (int) WC()->cart->get_cart()[ $key ]['quantity'] );
		$this->assertStringContainsString( 'Box has a minimum of 8', wp_strip_all_tags( $html . implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) ) );
	}
}
