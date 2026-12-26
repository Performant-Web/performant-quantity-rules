<?php
/**
 * Storefront\CartCheck: the classic cart update and whole-cart checks (F5, F6, SPEC §10).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Storefront;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Storefront\CartCheck;
use WP_UnitTestCase;

/**
 * Reaches each hook through WooCommerce's own caller.
 */
class CartCheckTest extends WP_UnitTestCase {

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
		}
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

	private function notices(): string {
		return wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
	}

	private function update( string $key, int $quantity ): void {
		$nonce = wp_create_nonce( 'woocommerce-cart' );
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$_POST['update_cart']    = '1';
		$_REQUEST['update_cart'] = '1';
		$_POST['_wpnonce']       = $nonce;
		$_REQUEST['_wpnonce']    = $nonce;
		$_POST['cart']           = array( $key => array( 'qty' => (string) $quantity ) );
		\WC_Form_Handler::update_cart_action();
		unset( $_POST['update_cart'], $_POST['cart'], $_POST['_wpnonce'], $_REQUEST['_wpnonce'], $_REQUEST['update_cart'] );
		// phpcs:enable
	}

	/**
	 * What the cart and checkout pages do: fire WooCommerce's hook, on which WC_Cart::check_cart_items() also runs.
	 */
	private function run_check(): void {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		do_action( 'woocommerce_check_cart_items' );
	}

	private function line_quantity( string $key ): int {
		return (int) WC()->cart->get_cart()[ $key ]['quantity'];
	}

	/**
	 * WooCommerce's update handler defines WOOCOMMERCE_CART for good, which would make is_cart() true in later tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_update_off_step_is_refused_and_keeps_quantity() {
		$product = $this->product( array( '_perfqr_step' => 6 ) );
		$key     = WC()->cart->add_to_cart( $product->get_id(), 12 );

		$this->update( $key, 10 );
		$this->assertSame( 12, $this->line_quantity( $key ) );
		$this->assertStringContainsString( 'Please choose 6 or 12.', $this->notices() );
	}

	/**
	 * WooCommerce's update handler defines WOOCOMMERCE_CART for good, which would make is_cart() true in later tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_update_to_zero_and_to_valid_quantity_are_allowed() {
		$product = $this->product( array( '_perfqr_step' => 6 ) );
		$key     = WC()->cart->add_to_cart( $product->get_id(), 12 );

		$this->update( $key, 18 );
		$this->assertSame( 18, $this->line_quantity( $key ) );
		$this->assertSame( '', $this->notices() );

		$this->update( $key, 0 );
		$this->assertArrayNotHasKey( $key, WC()->cart->get_cart() );
	}

	public function test_changed_rule_flags_the_line_once_and_keeps_quantity() {
		$product = $this->product( array() );
		$key     = WC()->cart->add_to_cart( $product->get_id(), 3 );
		update_post_meta( $product->get_id(), '_perfqr_min', 4 );
		Resolver::flush();
		WC()->cart->cart_contents[ $key ]['data'] = wc_get_product( $product->get_id() );

		$this->run_check();
		$this->run_check();
		$this->assertCount( 1, wc_get_notices( 'error' ) );
		$this->assertStringContainsString( 'Box has a minimum of 4', $this->notices() );
		$this->assertSame( 3, $this->line_quantity( $key ) );
	}

	public function test_twenty_lines_cost_at_most_sixty_queries() {
		global $wpdb;
		for ( $i = 0; $i < 20; $i++ ) {
			WC()->cart->add_to_cart( $this->product( array( '_perfqr_min' => 1 ) )->get_id(), 1 );
		}
		remove_action( 'woocommerce_check_cart_items', array( CartCheck::class, 'check_cart' ) );
		wp_cache_flush();
		Resolver::flush();
		$start = $wpdb->num_queries;
		$this->run_check();
		$base = $wpdb->num_queries - $start;

		add_action( 'woocommerce_check_cart_items', array( CartCheck::class, 'check_cart' ) );
		wp_cache_flush();
		Resolver::flush();
		$start = $wpdb->num_queries;
		$this->run_check();
		$this->assertLessThanOrEqual( 60, $wpdb->num_queries - $start - $base );
	}

	/**
	 * SPEC §10: ten lines a changed rule now breaks cost at most 60 more queries and get one notice each.
	 */
	public function test_ten_broken_lines_cost_at_most_sixty_queries_and_ten_notices() {
		global $wpdb;
		$ids = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$product = $this->product( array( '_perfqr_min' => 1 ) );
			$product->set_name( 'Box ' . $i ); // Distinct names: the check shows one notice per distinct text.
			$product->save();
			WC()->cart->add_to_cart( $product->get_id(), 1 );
			if ( $i < 10 ) {
				$ids[] = $product->get_id();
			}
		}
		foreach ( $ids as $id ) {
			update_post_meta( $id, '_perfqr_min', 5 );
		}
		remove_action( 'woocommerce_check_cart_items', array( CartCheck::class, 'check_cart' ) );
		wp_cache_flush();
		Resolver::flush();
		$start = $wpdb->num_queries;
		$this->run_check();
		$base = $wpdb->num_queries - $start;
		$this->assertCount( 0, wc_get_notices( 'error' ) );

		add_action( 'woocommerce_check_cart_items', array( CartCheck::class, 'check_cart' ) );
		wp_cache_flush();
		Resolver::flush();
		$start = $wpdb->num_queries;
		$this->run_check();
		$this->assertLessThanOrEqual( 60, $wpdb->num_queries - $start - $base );
		$this->assertCount( 10, wc_get_notices( 'error' ) );
	}
}
