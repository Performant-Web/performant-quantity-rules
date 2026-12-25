<?php
/**
 * Activation, deactivation and the WooCommerce notice (SPEC §14, CORE C1, C12).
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
