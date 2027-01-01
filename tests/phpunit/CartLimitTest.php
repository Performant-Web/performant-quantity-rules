<?php
/**
 * F11: the cart minimum and maximum settings and their arithmetic (SPEC §7 v0.2, §9 components 16 and 18).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Admin\TotalFields;
use Performant\QuantityRules\Lifecycle;
use Performant\QuantityRules\Rules\Store;
use Performant\QuantityRules\Rules\TotalLimits;
use Performant\QuantityRules\Storefront\AddToCart;
use Performant\QuantityRules\Storefront\CartCheck;
use WP_UnitTestCase;

/**
 * Covers Admin\TotalFields and Rules\TotalLimits.
 */
class CartLimitTest extends WP_UnitTestCase {

	private const MIN_ERROR = 'Cart minimum quantity must be a whole number from 1 to 999,999,999, or blank.';

	private const MAX_ERROR = 'Cart maximum quantity must be a whole number from 1 to 999,999,999, or blank.';

	private const CLASH = 'Cart minimum quantity is higher than the cart maximum quantity.';

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_load_cart' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		require_once WC()->plugin_path() . '/includes/admin/class-wc-admin-settings.php';
		$this->set_errors( array() );
		wc_load_cart();
		WC()->cart->empty_cart();
		TotalLimits::flush();
	}

	public function tear_down() {
		remove_filter( 'woocommerce_get_settings_products', array( Lifecycle::class, 'settings' ) );
		remove_filter( 'woocommerce_get_settings_products', array( TotalFields::class, 'settings' ), 11 );
		remove_filter( 'woocommerce_admin_settings_sanitize_option_perfqr_cart_min', array( TotalFields::class, 'sanitize_min' ) );
		remove_filter( 'woocommerce_admin_settings_sanitize_option_perfqr_cart_max', array( TotalFields::class, 'sanitize_max' ) );
		delete_option( 'perfqr_cart_min' );
		delete_option( 'perfqr_cart_max' );
		$_POST = array();
		if ( class_exists( 'WooCommerce' ) ) {
			$this->set_errors( array() );
			WC()->cart->empty_cart();
		}
		TotalLimits::flush();
		parent::tear_down();
	}

	/**
	 * The General section's settings with our filters on.
	 *
	 * @param string $section The section id.
	 * @return array<int, array<string, mixed>>
	 */
	private function settings( string $section = '' ): array {
		Lifecycle::register();
		TotalFields::register();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
		return apply_filters( 'woocommerce_get_settings_products', array(), $section );
	}

	/**
	 * Save the General section as WooCommerce's settings page does, with these posted values.
	 *
	 * @param array<string, string> $posted The posted fields.
	 */
	private function save( array $posted ): void {
		$_POST = wp_slash( $posted + array( 'perfqr_keep_data' => 'no' ) );
		\WC_Admin_Settings::save_fields( $this->settings() );
		$_POST = array();
	}

	/**
	 * Replace WooCommerce's pending settings errors.
	 *
	 * @param string[] $errors The errors.
	 */
	private function set_errors( array $errors ): void {
		$property = new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' );
		$property->setAccessible( true );
		$property->setValue( null, $errors );
	}

	/**
	 * WooCommerce's pending settings errors.
	 *
	 * @return string[]
	 */
	private function errors(): array {
		$property = new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' );
		$property->setAccessible( true );
		return (array) $property->getValue();
	}

	/**
	 * Put lines with these quantities in the cart.
	 *
	 * @param int ...$quantities One quantity per product.
	 * @return string[] The cart item keys.
	 */
	private function fill_cart( int ...$quantities ): array {
		$keys = array();
		foreach ( $quantities as $quantity ) {
			$product = new \WC_Product_Simple();
			$product->set_name( 'Box' );
			$product->set_regular_price( '10' );
			$product->save();
			$keys[] = (string) WC()->cart->add_to_cart( $product->get_id(), $quantity );
		}
		return $keys;
	}

	public function test_the_two_fields_are_in_the_general_block_only_and_not_autoloaded() {
		$general = $this->settings();
		$ids     = array_column( $general, 'id' );
		$min     = array_search( 'perfqr_cart_min', $ids, true );
		$max     = array_search( 'perfqr_cart_max', $ids, true );
		$end     = array_keys(
			array_filter( $general, static fn( $s ) => 'sectionend' === $s['type'] && 'perfqr_options' === $s['id'] )
		)[0];

		$this->assertIsInt( $min );
		$this->assertSame( $min + 1, $max );
		$this->assertSame( $max + 1, $end );
		$this->assertGreaterThan( array_search( 'perfqr_options', $ids, true ), $min );
		foreach ( array( $min, $max ) as $index ) {
			$this->assertSame( 'number', $general[ $index ]['type'] );
			$this->assertFalse( $general[ $index ]['autoload'] );
		}
		$this->assertSame( 'Cart minimum quantity', $general[ $min ]['title'] );
		$this->assertSame( 'Cart maximum quantity', $general[ $max ]['title'] );

		$inventory = array_column( $this->settings( 'inventory' ), 'id' );
		$this->assertNotContains( 'perfqr_cart_min', $inventory );
		$this->assertNotContains( 'perfqr_cart_max', $inventory );
	}

	public function test_saving_valid_values_stores_them_not_autoloaded() {
		$this->save(
			array(
				'perfqr_cart_min' => '12',
				'perfqr_cart_max' => '20',
			)
		);

		$this->assertSame( '12', get_option( 'perfqr_cart_min' ) );
		$this->assertSame( '20', get_option( 'perfqr_cart_max' ) );
		$this->assertArrayNotHasKey( 'perfqr_cart_min', wp_load_alloptions() );
		$this->assertArrayNotHasKey( 'perfqr_cart_max', wp_load_alloptions() );
		$this->assertSame( array(), $this->errors() );
	}

	/**
	 * Bad values for one field.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function bad_values(): array {
		$cases = array();
		foreach ( array( '0', '-1', 'abc', '1.5', '1000000000' ) as $bad ) {
			$cases[ "min {$bad}" ] = array( 'perfqr_cart_min', $bad );
			$cases[ "max {$bad}" ] = array( 'perfqr_cart_max', $bad );
		}
		return $cases;
	}

	/**
	 * A bad value keeps both stored values and names its field.
	 *
	 * @dataProvider bad_values
	 *
	 * @param string $field The field given the bad value.
	 * @param string $bad   The value.
	 */
	public function test_a_bad_value_keeps_the_old_one_and_names_the_field( string $field, string $bad ) {
		update_option( 'perfqr_cart_min', '12', false );
		update_option( 'perfqr_cart_max', '20', false );

		$this->save(
			array(
				'perfqr_cart_min' => '12',
				'perfqr_cart_max' => '20',
				$field            => $bad,
			)
		);

		$this->assertSame( '12', get_option( 'perfqr_cart_min' ) );
		$this->assertSame( '20', get_option( 'perfqr_cart_max' ) );
		$this->assertSame( array( 'perfqr_cart_min' === $field ? self::MIN_ERROR : self::MAX_ERROR ), $this->errors() );
	}

	public function test_a_minimum_above_the_maximum_keeps_both_old_values_with_one_message() {
		update_option( 'perfqr_cart_min', '12', false );
		update_option( 'perfqr_cart_max', '30', false );

		$this->save(
			array(
				'perfqr_cart_min' => '21',
				'perfqr_cart_max' => '20',
			)
		);

		$this->assertSame( '12', get_option( 'perfqr_cart_min' ) );
		$this->assertSame( '30', get_option( 'perfqr_cart_max' ) );
		$this->assertSame( array( self::CLASH ), $this->errors() );
	}

	public function test_a_minimum_above_the_stored_maximum_is_refused_when_the_posted_maximum_is_bad() {
		update_option( 'perfqr_cart_max', '20', false );

		$this->save(
			array(
				'perfqr_cart_min' => '21',
				'perfqr_cart_max' => 'abc',
			)
		);

		$this->assertFalse( get_option( 'perfqr_cart_min' ) );
		$this->assertSame( '20', get_option( 'perfqr_cart_max' ) );
		$this->assertSame( array( self::CLASH, self::MAX_ERROR ), $this->errors() );
	}

	public function test_blank_deletes_the_option() {
		update_option( 'perfqr_cart_min', '12', false );
		update_option( 'perfqr_cart_max', '20', false );

		$this->save(
			array(
				'perfqr_cart_min' => '',
				'perfqr_cart_max' => ' ',
			)
		);

		$this->assertFalse( get_option( 'perfqr_cart_min' ) );
		$this->assertFalse( get_option( 'perfqr_cart_max' ) );
		$this->assertSame( array(), $this->errors() );
	}

	public function test_room_is_the_maximum_less_the_cart() {
		update_option( 'perfqr_cart_max', '20', false );
		$keys = $this->fill_cart( 10, 8 );

		$this->assertSame( 18, TotalLimits::cart_quantity() );
		$this->assertSame( 2, TotalLimits::cart_room() );
		$this->assertSame( 12, TotalLimits::cart_room( $keys[0] ) );
	}

	public function test_room_is_never_below_zero() {
		update_option( 'perfqr_cart_max', '5', false );
		$this->fill_cart( 8 );

		$this->assertSame( 0, TotalLimits::cart_room() );
	}

	public function test_missing_is_the_minimum_less_the_cart() {
		update_option( 'perfqr_cart_min', '12', false );
		$this->fill_cart( 5, 3 );

		$this->assertSame( 4, TotalLimits::cart_missing() );
	}

	public function test_an_empty_cart_is_never_short() {
		update_option( 'perfqr_cart_min', '12', false );

		$this->assertSame( 0, TotalLimits::cart_missing() );
	}

	public function test_no_options_give_no_limit_and_read_both_in_one_query() {
		$this->fill_cart( 8 );
		$before = get_num_queries();
		$limits = TotalLimits::cart_limits();
		$read   = get_num_queries() - $before;

		$before  = get_num_queries();
		$room    = TotalLimits::cart_room();
		$missing = TotalLimits::cart_missing();

		$this->assertSame( 0, get_num_queries() - $before );
		$this->assertLessThanOrEqual( 1, $read );
		$this->assertSame(
			array(
				'min' => null,
				'max' => null,
			),
			$limits
		);
		$this->assertNull( $room );
		$this->assertSame( 0, $missing );
	}

	public function test_the_filter_changes_the_limits_and_is_normalised() {
		update_option( 'perfqr_cart_min', '12', false );
		update_option( 'perfqr_cart_max', '20', false );
		$seen     = null;
		$callback = static function ( $limits ) use ( &$seen ) {
			$seen = $limits;
			return array(
				'min' => 'lots',
				'max' => '30',
			);
		};
		add_filter( 'perfqr_cart_limits', $callback );
		$this->fill_cart( 8 );

		$limits = TotalLimits::cart_limits();
		$room   = TotalLimits::cart_room();
		remove_filter( 'perfqr_cart_limits', $callback );

		$this->assertSame(
			array(
				'min' => '12',
				'max' => '20',
			),
			$seen
		);
		$this->assertSame(
			array(
				'min' => null,
				'max' => 30,
			),
			$limits
		);
		$this->assertSame( 22, $room );
	}

	/**
	 * Run the add to cart check as the form handler and wc-ajax do; true when it passes.
	 *
	 * @param \WC_Product $product  The product.
	 * @param int         $quantity The quantity.
	 */
	private function try_add( \WC_Product $product, int $quantity ): bool {
		wc_clear_notices();
		if ( ! has_filter( 'woocommerce_add_to_cart_validation', array( AddToCart::class, 'validate' ) ) ) {
			AddToCart::register();
		}
		return (bool) apply_filters( 'woocommerce_add_to_cart_validation', true, $product->get_id(), $quantity ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
	}

	private function notices(): string {
		return wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
	}

	public function test_adding_past_the_cart_maximum_is_refused_and_the_cart_unchanged() {
		update_option( 'perfqr_cart_max', '20' );
		TotalLimits::flush();
		$this->fill_cart( 18 );
		$before = WC()->cart->get_cart_contents_count();
		$box    = new \WC_Product_Simple();
		$box->set_regular_price( '1' );
		$box->save();

		$this->assertFalse( $this->try_add( $box, 5 ) );
		$this->assertSame( 'Your cart can hold 20 items; you can add 2 more.', $this->notices() );
		$this->assertSame( $before, WC()->cart->get_cart_contents_count() );
		$this->assertTrue( $this->try_add( $box, 2 ) );
	}

	public function test_a_cart_minimum_never_refuses_an_add_and_is_flagged_at_checkout() {
		update_option( 'perfqr_cart_min', '12' );
		TotalLimits::flush();
		$this->fill_cart( 8 );
		$box = new \WC_Product_Simple();
		$box->set_regular_price( '1' );
		$box->save();
		$this->assertTrue( $this->try_add( $box, 1 ) );

		wc_clear_notices();
		CartCheck::check_cart();
		$this->assertSame( 'Your cart needs at least 12 items; add 4 more.', $this->notices() );
		$this->assertSame( 8, WC()->cart->get_cart_contents_count() );
	}

	public function test_an_empty_cart_gets_no_notice() {
		update_option( 'perfqr_cart_min', '12' );
		TotalLimits::flush();
		wc_clear_notices();
		CartCheck::check_cart();
		$this->assertSame( '', $this->notices() );
	}

	public function test_an_empty_cart_check_reads_no_cart_limit_option() {
		// A block theme's Mini-Cart runs the cart check on every page for a visitor with an empty cart (SPEC §10: +0 queries).
		global $wpdb;
		wp_cache_flush();
		TotalLimits::flush();
		$before = $wpdb->num_queries;
		CartCheck::check_cart();
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_a_cart_over_a_lowered_maximum_is_flagged_not_changed() {
		$this->fill_cart( 8 );
		update_option( 'perfqr_cart_max', '5' );
		TotalLimits::flush();
		wc_clear_notices();
		CartCheck::check_cart();
		$this->assertStringContainsString( 'Your cart can hold 5 items and is full.', $this->notices() );
		$this->assertSame( 8, WC()->cart->get_cart_contents_count() );
	}

	public function test_updating_a_line_leaves_that_line_out_of_the_maximum() {
		update_option( 'perfqr_cart_max', '10' );
		TotalLimits::flush();
		$keys = $this->fill_cart( 6, 4 );
		$item = WC()->cart->get_cart()[ $keys[0] ];
		wc_clear_notices();
		$this->assertTrue( CartCheck::validate_update( true, $keys[0], $item, 6 ) );
		$this->assertTrue( CartCheck::validate_update( true, $keys[0], $item, 2 ) );
		$this->assertFalse( CartCheck::validate_update( true, $keys[0], $item, 7 ) );
	}

	/**
	 * A simple product that keeps its own stock, with backorders off.
	 *
	 * @param int $stock The units in stock.
	 */
	private function stocked_product( int $stock ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Stocked box' );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock );
		$product->set_backorders( 'no' );
		$product->save();
		return $product;
	}

	/**
	 * A simple product that is sold individually: one per order.
	 */
	private function sold_individually(): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'One only' );
		$product->set_regular_price( '10' );
		$product->set_sold_individually( true );
		$product->save();
		return $product;
	}

	/**
	 * Guards the cart-minimum flag in CartCheck::check_totals: fails if that flag is removed.
	 */
	public function test_stock_does_not_lower_the_cart_minimum_and_the_cart_is_flagged() {
		update_option( 'perfqr_cart_min', '12' );
		TotalLimits::flush();
		foreach ( array( 4, 4 ) as $quantity ) {
			WC()->cart->add_to_cart( $this->stocked_product( $quantity )->get_id(), $quantity );
		}
		$before = WC()->cart->get_cart_contents_count();
		$this->assertSame( 8, $before );

		wc_clear_notices();
		CartCheck::check_cart();

		$this->assertSame( 'Your cart needs at least 12 items; add 4 more.', $this->notices() );
		$this->assertCount( 1, wc_get_notices( 'error' ) );
		$this->assertSame( $before, WC()->cart->get_cart_contents_count() );
	}

	public function test_a_cart_maximum_below_a_product_minimum_refuses_both_adds_and_changes_nothing() {
		update_option( 'perfqr_cart_max', '20' );
		TotalLimits::flush();
		$product = new \WC_Product_Simple();
		$product->set_name( 'Lab product' );
		$product->set_regular_price( '1' );
		$product->save();
		Store::set_product(
			$product,
			array(
				'min'  => 24,
				'max'  => null,
				'step' => null,
			)
		);
		$product->save();
		$before = WC()->cart->get_cart_contents_count();

		$this->assertFalse( $this->try_add( $product, 24 ) );
		$this->assertSame( 'Your cart can hold 20 items; you can add 20 more.', $this->notices() );
		$this->assertSame( $before, WC()->cart->get_cart_contents_count() );

		$this->assertFalse( $this->try_add( $product, 20 ) );
		$this->assertSame( 'Lab product has a minimum of 24. Please choose 24 or more.', $this->notices() );
		$this->assertSame( $before, WC()->cart->get_cart_contents_count() );
	}

	/**
	 * Guards the cart-minimum flag in CartCheck::check_totals: fails if that flag is removed.
	 */
	public function test_a_cart_minimum_of_only_sold_individually_products_is_flagged_and_a_third_clears_it() {
		update_option( 'perfqr_cart_min', '3' );
		TotalLimits::flush();
		WC()->cart->add_to_cart( $this->sold_individually()->get_id(), 1 );
		WC()->cart->add_to_cart( $this->sold_individually()->get_id(), 1 );
		$before = WC()->cart->get_cart_contents_count();
		$this->assertSame( 2, $before );

		wc_clear_notices();
		CartCheck::check_cart();

		$this->assertSame( 'Your cart needs at least 3 items; add 1 more.', $this->notices() );
		$this->assertCount( 1, wc_get_notices( 'error' ) );
		$this->assertSame( $before, WC()->cart->get_cart_contents_count() );
		foreach ( WC()->cart->get_cart() as $line ) {
			$this->assertSame( 1, $line['quantity'] );
		}

		$third = $this->sold_individually();
		$this->assertTrue( $this->try_add( $third, 1 ) );
		WC()->cart->add_to_cart( $third->get_id(), 1 );
		wc_clear_notices();
		CartCheck::check_cart();

		$this->assertSame( '', $this->notices() );
	}

	public function test_twenty_lines_with_a_cart_limit_and_two_category_totals_stay_in_budget() {
		update_option( 'perfqr_cart_max', '500' );
		update_option( 'perfqr_cart_min', '2' );
		$cats = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$cats[] = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
			update_term_meta( $cats[ $i ], 'perfqr_total_max', '400' );
			update_term_meta( $cats[ $i ], 'perfqr_total_min', '2' );
		}
		for ( $i = 0; $i < 20; $i++ ) {
			$product = new \WC_Product_Simple();
			$product->set_regular_price( '1' );
			$product->set_category_ids( array( $cats[ $i % 2 ] ) );
			$product->save();
			WC()->cart->add_to_cart( $product->get_id(), 1 );
		}
		$extra = new \WC_Product_Simple();
		$extra->set_regular_price( '1' );
		$extra->set_category_ids( array( $cats[0] ) );
		$extra->save();
		TotalLimits::flush();
		wp_cache_flush();
		WC()->cart->get_cart_from_session();
		global $wpdb;

		$start = $wpdb->num_queries;
		$this->try_add( $extra, 1 );
		CartCheck::check_cart();
		$this->assertLessThanOrEqual( 60, $wpdb->num_queries - $start );
	}
}
