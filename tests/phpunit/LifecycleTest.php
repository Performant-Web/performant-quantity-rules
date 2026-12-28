<?php
/**
 * Activation, deactivation, the WooCommerce notice, the keep-data setting and uninstall (SPEC §14, CORE C1, C12).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/screen.php';
	}

	public function tear_down() {
		remove_filter( 'woocommerce_get_settings_products', array( Lifecycle::class, 'settings' ) );
		delete_option( 'perfqr_keep_data' );
		delete_option( 'perfqr_cart_min' );
		delete_option( 'perfqr_cart_max' );
		parent::tear_down();
	}

	/**
	 * Uninstall loads Lifecycle.php alone, with no autoloader (the plugin is not booted), so the class may not
	 * name another class of ours in a constant. It did once (Rules\TotalLimits::TERM_MIN) and uninstall died.
	 */
	public function test_lifecycle_loads_and_its_constants_resolve_without_the_autoloader() {
		$code = 'require "' . dirname( __DIR__, 2 ) . '/src/Lifecycle.php";'
			. '$c = ( new ReflectionClass( "Performant\\\\QuantityRules\\\\Lifecycle" ) )->getConstants();'
			. 'echo count( $c );';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Runs a bare PHP, to prove no autoloader is needed.
		exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1', $output, $status );

		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertGreaterThan( 0, (int) end( $output ), implode( "\n", $output ) );
	}

	public function test_keep_data_box_is_in_the_general_products_section_only() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Lifecycle::register();

		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's filter.
		$general   = array_column( apply_filters( 'woocommerce_get_settings_products', array(), '' ), null, 'id' );
		$inventory = array_column( apply_filters( 'woocommerce_get_settings_products', array(), 'inventory' ), null, 'id' );
		// phpcs:enable

		$this->assertArrayHasKey( 'perfqr_keep_data', $general );
		$this->assertSame( 'checkbox', $general['perfqr_keep_data']['type'] );
		$this->assertSame( 'no', $general['perfqr_keep_data']['default'] );
		$this->assertFalse( $general['perfqr_keep_data']['autoload'] );
		$this->assertArrayNotHasKey( 'perfqr_keep_data', $inventory );
	}

	public function test_uninstall_removes_rules_and_the_option_but_no_product_or_order() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		$ids = $this->store_rules();
		update_option( 'perfqr_keep_data', 'no', false );

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->leftover_meta() );
		$this->assertFalse( get_option( 'perfqr_keep_data' ) );
		$this->assertFalse( get_option( 'perfqr_cart_min' ) );
		$this->assertFalse( get_option( 'perfqr_cart_max' ) );
		$this->assertSame( array(), $this->perfqr_option_names() );
		$this->assertInstanceOf( \WP_Post::class, get_post( $ids['product'] ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $ids['variation'] ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $ids['term'], 'product_cat' ) );
		$this->assertInstanceOf( \WC_Order::class, wc_get_order( $ids['order'] ) );
	}

	public function test_uninstall_keeps_everything_when_keep_data_is_ticked() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		$ids = $this->store_rules();
		update_option( 'perfqr_keep_data', 'yes', false );

		Lifecycle::uninstall();

		$this->assertSame( '2', get_post_meta( $ids['product'], '_perfqr_min', true ) );
		$this->assertSame( '10', get_post_meta( $ids['product'], '_perfqr_max', true ) );
		$this->assertSame( '2', get_post_meta( $ids['product'], '_perfqr_step', true ) );
		$this->assertSame( '3', get_post_meta( $ids['variation'], '_perfqr_min', true ) );
		$this->assertSame( '4', get_term_meta( $ids['term'], 'perfqr_min', true ) );
		$this->assertSame( '20', get_term_meta( $ids['term'], 'perfqr_max', true ) );
		$this->assertSame( '4', get_term_meta( $ids['term'], 'perfqr_step', true ) );
		$this->assertSame( '6', get_term_meta( $ids['term'], 'perfqr_total_min', true ) );
		$this->assertSame( '30', get_term_meta( $ids['term'], 'perfqr_total_max', true ) );
		$this->assertSame( 'customer', get_post_meta( $ids['product'], '_perfqr_roles', true )[0]['role'] );
		$this->assertSame( 'guest', get_term_meta( $ids['term'], 'perfqr_roles', true )[0]['role'] );
		$this->assertSame( 'yes', get_option( 'perfqr_keep_data' ) );
		$this->assertSame( '12', get_option( 'perfqr_cart_min' ) );
		$this->assertSame( '20', get_option( 'perfqr_cart_max' ) );
	}

	public function test_uninstall_on_a_network_honours_each_sites_choice() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite run (bin/check runs one).' );
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		$remove = self::factory()->blog->create();
		$keep   = self::factory()->blog->create();
		$on     = array(
			$remove => $this->rules_on( $remove, 'no' ),
			$keep   => $this->rules_on( $keep, 'yes' ),
		);

		Lifecycle::uninstall();

		switch_to_blog( $remove );
		$this->assertSame( array(), $this->leftover_meta() );
		$this->assertFalse( get_option( 'perfqr_keep_data' ) );
		$this->assertInstanceOf( \WP_Post::class, get_post( $on[ $remove ]['post'] ) );
		restore_current_blog();

		switch_to_blog( $keep );
		$this->assertSame( '5', get_post_meta( $on[ $keep ]['post'], '_perfqr_min', true ) );
		$this->assertSame( '5', get_term_meta( $on[ $keep ]['term'], 'perfqr_min', true ) );
		$this->assertSame( 'yes', get_option( 'perfqr_keep_data' ) );
		restore_current_blog();
	}

	public function test_activation_stores_nothing_and_makes_no_request() {
		$options_before = $this->perfqr_option_names();
		$requests       = array();
		$record         = static function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = $url;
			return $preempt;
		};
		add_filter( 'pre_http_request', $record, 10, 3 );

		Lifecycle::activate();

		remove_filter( 'pre_http_request', $record, 10 );
		$this->assertSame( $options_before, $this->perfqr_option_names() );
		$this->assertSame( array(), $requests );
		$this->assertStringNotContainsString( 'perfqr', (string) wp_json_encode( _get_cron_array() ) );
	}

	public function test_deactivation_keeps_product_and_category_values() {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (the product_cat taxonomy).' );
		}
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $product, '_perfqr_min', 6 );
		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $term, 'perfqr_step', 6 );

		Lifecycle::deactivate();

		$this->assertSame( '6', get_post_meta( $product, '_perfqr_min', true ) );
		$this->assertSame( '6', get_term_meta( $term, 'perfqr_step', true ) );
	}

	public function test_woocommerce_notice_shows_on_the_plugins_screen_only() {
		set_current_screen( 'plugins' );
		ob_start();
		Lifecycle::render_woocommerce_notice( null );
		$on_plugins = ob_get_clean();
		$this->assertSame( 1, substr_count( $on_plugins, 'data-perfqr-notice' ) );

		set_current_screen( 'dashboard' );
		ob_start();
		Lifecycle::render_woocommerce_notice( null );
		$on_dashboard = ob_get_clean();
		$this->assertSame( '', $on_dashboard );
	}

	public function test_network_activation_adds_no_option_to_any_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite run (bin/check runs one).' );
		}
		$site        = self::factory()->blog->create();
		$main_before = $this->perfqr_option_names();
		$site_before = $this->perfqr_option_names_on( $site );

		Lifecycle::activate( true );

		$this->assertSame( $main_before, $this->perfqr_option_names() );
		$this->assertSame( $site_before, $this->perfqr_option_names_on( $site ) );
	}

	/**
	 * WooCommerce's checkbox saves 'yes' only for a posted '1' or 'yes'; anything else is stored as 'no'.
	 *
	 * @return array<int, array{0: mixed, 1: string}>
	 */
	public static function posted_keep_data(): array {
		return array(
			'1 is yes'      => array( '1', 'yes' ),
			'yes is yes'    => array( 'yes', 'yes' ),
			'on is no'      => array( 'on', 'no' ),
			'YES is no'     => array( 'YES', 'no' ),
			'array is no'   => array( array( 'yes' ), 'no' ),
			'nothing is no' => array( null, 'no' ),
		);
	}

	/**
	 * Keep data is stored as yes or no only.
	 *
	 * @dataProvider posted_keep_data
	 *
	 * @param mixed  $posted The posted value.
	 * @param string $stored What the option holds afterwards.
	 */
	public function test_keep_data_stores_only_yes_or_no( $posted, string $stored ) {
		$box = array_values(
			array_filter( Lifecycle::settings( array(), '' ), static fn( $s ) => 'perfqr_keep_data' === ( $s['id'] ?? '' ) )
		);
		// An unticked box is absent from the post, but the post is not empty (WooCommerce skips an empty one).
		$data = null === $posted ? array( 'perfqr_other' => '1' ) : array( 'perfqr_keep_data' => $posted );

		\WC_Admin_Settings::save_fields( $box, $data );

		$this->assertSame( $stored, get_option( 'perfqr_keep_data' ) );
	}

	/**
	 * Uninstall deletes unless the stored value is exactly 'yes'.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function values_that_are_not_yes(): array {
		return array(
			'1'     => array( '1' ),
			'on'    => array( 'on' ),
			'YES'   => array( 'YES' ),
			'true'  => array( true ),
			'array' => array( array( 'yes' ) ),
			'no'    => array( 'no' ),
			'empty' => array( '' ),
		);
	}

	/**
	 * Each value that is not the string yes leaves the rules in place when Keep data is read.
	 *
	 * @dataProvider values_that_are_not_yes
	 *
	 * @param mixed $stored The value of the option.
	 */
	public function test_uninstall_reads_no_value_other_than_yes_as_keep( $stored ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		$ids = $this->store_rules();
		update_option( 'perfqr_keep_data', $stored, false );

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->leftover_meta() );
		$this->assertSame( array(), $this->perfqr_option_names() );
		$this->assertInstanceOf( \WP_Post::class, get_post( $ids['product'] ) );
	}

	/**
	 * A product, a variation and a category with rule meta, and an order.
	 *
	 * @return array{product: int, variation: int, term: int, order: int}
	 */
	private function store_rules() {
		$product = new \WC_Product_Variable();
		$product->set_name( 'Ruled' );
		$product->update_meta_data( '_perfqr_min', '2' );
		$product->update_meta_data( '_perfqr_max', '10' );
		$product->update_meta_data( '_perfqr_step', '2' );
		$product->update_meta_data(
			'_perfqr_roles',
			array(
				array(
					'role' => 'customer',
					'min'  => 3,
				),
			)
		);
		$product->save();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $product->get_id() );
		$variation->update_meta_data( '_perfqr_min', '3' );
		$variation->save();

		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $term, 'perfqr_min', 4 );
		update_term_meta( $term, 'perfqr_max', 20 );
		update_term_meta( $term, 'perfqr_step', 4 );
		update_term_meta( $term, 'perfqr_total_min', 6 );
		update_term_meta( $term, 'perfqr_total_max', 30 );
		update_term_meta(
			$term,
			'perfqr_roles',
			array(
				array(
					'role' => 'guest',
					'min'  => 5,
				),
			)
		);

		$order = wc_create_order();

		update_option( 'perfqr_cart_min', '12', false );
		update_option( 'perfqr_cart_max', '20', false );

		return array(
			'product'   => $product->get_id(),
			'variation' => $variation->get_id(),
			'term'      => $term,
			'order'     => $order->get_id(),
		);
	}

	/**
	 * A post and a category with a rule on another site, and that site's keep-data answer.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $keep    'yes' or 'no'.
	 * @return array{post: int, term: int}
	 */
	private function rules_on( $blog_id, $keep ) {
		switch_to_blog( $blog_id );
		$post = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $post, '_perfqr_min', 5 );
		$term = wp_insert_term( 'Ruled ' . $blog_id, 'product_cat' );
		update_term_meta( $term['term_id'], 'perfqr_min', 5 );
		update_option( 'perfqr_keep_data', $keep, false );
		restore_current_blog();
		return array(
			'post' => $post,
			'term' => $term['term_id'],
		);
	}

	/**
	 * Our post and term meta keys left on the current site.
	 *
	 * @return string[]
	 */
	private function leftover_meta() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A test reads what the plugin stored.
		$post = $wpdb->get_col( "SELECT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_perfqr\\_%'" );
		$term = $wpdb->get_col( "SELECT meta_key FROM {$wpdb->termmeta} WHERE meta_key LIKE 'perfqr\\_%'" );
		// phpcs:enable
		return array_merge( $post, $term );
	}

	/**
	 * Option names containing our prefix on the current site.
	 *
	 * @return string[]
	 */
	private function perfqr_option_names() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A test reads what the plugin stored.
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%perfqr%' ORDER BY option_name" );
	}

	/**
	 * Option names containing our prefix on another site of the network.
	 *
	 * @param int $blog_id Site ID.
	 * @return string[]
	 */
	private function perfqr_option_names_on( $blog_id ) {
		switch_to_blog( $blog_id );
		$names = $this->perfqr_option_names();
		restore_current_blog();
		return $names;
	}
}
