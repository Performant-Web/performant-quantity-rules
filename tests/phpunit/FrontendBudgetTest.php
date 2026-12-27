<?php
/**
 * Must never 6: no script or style of ours on a page without a rule, and the v0.2 query budgets (SPEC §10).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Blocks\StoreApiLimits;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\Store;
use Performant\QuantityRules\Rules\TotalLimits;
use Performant\QuantityRules\Storefront\FieldFixer;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Renders pages with no rule and checks nothing of ours is queued and no query is added. Also the v0.2 budget lines:
 * cart options, role rows, category totals and the cart's checks cost no query beyond v0.1.
 */
class FrontendBudgetTest extends WP_UnitTestCase {

	private const LINES = 20;

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Resolver::register();
		Resolver::flush();
		TotalLimits::flush();
	}

	private function ours(): array {
		$found = array();
		foreach ( array( wp_scripts(), wp_styles() ) as $assets ) {
			foreach ( $assets->queue as $handle ) {
				if ( str_starts_with( $handle, 'perfqr-' ) ) {
					$found[] = $handle;
				}
			}
		}
		return $found;
	}

	/**
	 * Warm what the page's own render loads anyway: the queried product and, for a variable product, its children.
	 *
	 * @param string $url The page.
	 */
	private function render( string $url ): void {
		$this->go_to( $url );
		$product = wc_get_product( get_queried_object_id() );
		if ( $product instanceof \WC_Product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				wc_get_product( $child_id );
			}
		}
	}

	/**
	 * Queries run while enqueuing on a page, with or without our hook, and their SQL.
	 *
	 * @param string $url       The page.
	 * @param bool   $with_hook Whether our enqueue hook is on.
	 * @return array{0:int,1:string[]} The count and the SQL.
	 */
	private function queries_on( string $url, bool $with_hook ): array {
		$this->render( $url );
		global $wpdb;
		$seen = array();
		$grab = static function ( $sql ) use ( &$seen ) {
			$seen[] = $sql;
			return $sql;
		};
		add_filter( 'query', $grab );
		$before = $wpdb->num_queries;
		if ( $with_hook ) {
			FieldFixer::enqueue();
		}
		remove_filter( 'query', $grab );
		return array( $wpdb->num_queries - $before, $seen );
	}

	/**
	 * Queries FieldFixer::enqueue costs on a product page on a cold rule cache, the page's own loads already done.
	 *
	 * @param string $url The product page.
	 */
	private function enqueue_cost( string $url ): int {
		$this->render( $url );
		wp_cache_flush();
		Resolver::flush();
		global $wpdb;
		$before = $wpdb->num_queries;
		FieldFixer::enqueue();
		return $wpdb->num_queries - $before;
	}

	/**
	 * A product with no rule, a page each for home, a post, the product archive and the product.
	 *
	 * @return string[] The pages, product last.
	 */
	private function no_rule_urls(): array {
		$post    = self::factory()->post->create();
		$product = new \WC_Product_Simple();
		$product->set_name( 'No rule' );
		$product->set_regular_price( '10' );
		$product->save();
		return array(
			home_url( '/' ),
			get_permalink( $post ),
			home_url( '/?post_type=product' ),
			get_permalink( $product->get_id() ),
		);
	}

	/**
	 * Asserts the given pages queue nothing of ours and add no query with our hook on.
	 *
	 * @param string[] $urls The pages.
	 */
	private function assert_pages_stay_free( array $urls ): void {
		foreach ( $urls as $url ) {
			// Warm the caches and the rule lookup the page's own render needs anyway, so the comparison is fair.
			$this->queries_on( $url, true );
			list( $without )    = $this->queries_on( $url, false );
			list( $with, $sql ) = $this->queries_on( $url, true );
			$this->assertSame( array(), $this->ours(), $url );
			$this->assertSame( $without, $with, "Queries added on $url: " . wp_json_encode( $sql ) );
		}
	}

	public function test_pages_without_a_rule_load_nothing_and_add_no_query() {
		$this->assert_pages_stay_free( $this->no_rule_urls() );
	}

	/**
	 * SPEC §10 v0.2: the cart options are not autoloaded, so a page with no rule still costs nothing with them stored.
	 */
	public function test_pages_without_a_rule_stay_free_with_cart_limits_stored() {
		update_option( TotalLimits::MIN_OPTION, '2', false );
		update_option( TotalLimits::MAX_OPTION, '50', false );
		$alloptions = wp_load_alloptions();
		$this->assertArrayNotHasKey( TotalLimits::MIN_OPTION, $alloptions );
		$this->assertArrayNotHasKey( TotalLimits::MAX_OPTION, $alloptions );
		$this->assert_pages_stay_free( $this->no_rule_urls() );
	}

	/**
	 * SPEC §10 v0.2: role rows on a product and its category add no query over the same page with the general rule only,
	 * and the script stays under 2 KB.
	 */
	public function test_product_page_with_role_rows_costs_no_more_than_the_general_rule() {
		$cat     = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		$product = new \WC_Product_Simple();
		$product->set_name( 'Role rows' );
		$product->set_regular_price( '10' );
		$product->set_category_ids( array( $cat ) );
		$product->save();
		Store::set_product(
			$product,
			array(
				'min'  => 1,
				'max'  => null,
				'step' => null,
			)
		);
		$product->save();
		Store::save_term(
			$cat,
			array(
				'min'  => 1,
				'max'  => null,
				'step' => null,
			)
		);
		$url   = get_permalink( $product->get_id() );
		$plain = $this->enqueue_cost( $url );

		$this->store_role_rows( $product->get_id(), $cat );
		$with = $this->enqueue_cost( $url );

		$this->assertLessThanOrEqual( $plain, $with, "With role rows {$with}, without {$plain}." );
		$this->assertLessThan( 2048, filesize( dirname( PERFQR_FILE ) . '/assets/js/field-fixer.js' ), 'The FieldFixer script is 2 KB or more.' );
	}

	/**
	 * Role rows for "guest", the role every test request has, on a product and on its category.
	 *
	 * @param int $product_id The product.
	 * @param int $cat        The category.
	 */
	private function store_role_rows( int $product_id, int $cat ): void {
		update_post_meta(
			$product_id,
			'_perfqr_roles',
			array(
				array(
					'role' => 'guest',
					'min'  => 2,
					'max'  => 8,
					'step' => null,
				),
			)
		);
		update_term_meta(
			$cat,
			'perfqr_roles',
			array(
				array(
					'role' => 'guest',
					'min'  => 1,
					'max'  => 10,
					'step' => null,
				),
			)
		);
		Resolver::flush();
	}

	/**
	 * Twenty products in one category, each with two in the cart. Returns the product ids.
	 *
	 * @param int $cat The category.
	 * @return int[]
	 */
	private function fill_cart( int $cat ): array {
		wc_load_cart();
		WC()->cart->empty_cart();
		$ids = array();
		for ( $i = 0; $i < self::LINES; $i++ ) {
			$product = new \WC_Product_Simple();
			$product->set_name( 'Box ' . $i );
			$product->set_regular_price( '10' );
			$product->set_category_ids( array( $cat ) );
			$product->save();
			WC()->cart->add_to_cart( $product->get_id(), 2 );
			$ids[] = $product->get_id();
		}
		return $ids;
	}

	/**
	 * Stores the v0.2 data the cart reads: cart limits, a category total and role rows on each product and the category.
	 *
	 * @param int[] $ids The products.
	 * @param int   $cat The category.
	 */
	private function store_cart_data( array $ids, int $cat ): void {
		update_option( TotalLimits::MIN_OPTION, '2', false );
		update_option( TotalLimits::MAX_OPTION, '100', false );
		update_term_meta( $cat, TotalLimits::TERM_MIN, '1' );
		update_term_meta( $cat, TotalLimits::TERM_MAX, '100' );
		foreach ( $ids as $id ) {
			$this->store_role_rows( $id, $cat );
		}
		Resolver::flush();
		TotalLimits::flush();
	}

	/**
	 * Queries the classic cart check (woocommerce_check_cart_items) costs on a cold cache.
	 */
	private function classic_check_cost(): int {
		global $wpdb;
		wp_cache_flush();
		Resolver::flush();
		TotalLimits::flush();
		$before = $wpdb->num_queries;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		do_action( 'woocommerce_check_cart_items' );
		return $wpdb->num_queries - $before;
	}

	/**
	 * Queries the Store API cart route costs on a cold cache.
	 */
	private function store_api_cost(): int {
		global $wpdb;
		wp_cache_flush();
		Resolver::flush();
		TotalLimits::flush();
		if ( ! has_filter( 'woocommerce_store_api_product_quantity_minimum', array( StoreApiLimits::class, 'minimum' ) ) ) {
			StoreApiLimits::register();
		}
		rest_get_server();
		$start    = $wpdb->num_queries;
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return $wpdb->num_queries - $start;
	}

	/**
	 * SPEC §10 v0.2: a classic and a Store API cart of twenty lines cost no query beyond the same cart with no cart
	 * limit, totals or role rows.
	 */
	public function test_twenty_line_cart_with_totals_and_role_rows_costs_no_more_queries() {
		$cat = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		Store::save_term(
			$cat,
			array(
				'min'  => 1,
				'max'  => null,
				'step' => null,
			)
		);
		$ids = $this->fill_cart( $cat );

		$classic_plain = $this->classic_check_cost();
		$api_plain     = $this->store_api_cost();

		$this->store_cart_data( $ids, $cat );
		$classic_with = $this->classic_check_cost();
		$api_with     = $this->store_api_cost();

		$this->assertLessThanOrEqual( $classic_plain, $classic_with, "Classic check: with {$classic_with}, without {$classic_plain}." );
		$this->assertLessThanOrEqual( $api_plain, $api_with, "Store API cart: with {$api_with}, without {$api_plain}." );
	}

	/**
	 * Self-check: the comparison above must catch one extra query on a product page. A probe query added to the
	 * rule lookup inside the counted window has to show up as exactly one more query.
	 */
	public function test_the_count_sees_one_extra_query_on_a_product_page() {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( 'Probe' );
		$product->set_regular_price( '10' );
		$product->save();
		$url   = get_permalink( $product->get_id() );
		$probe = static function ( $rules ) use ( $wpdb ) {
			$wpdb->get_var( 'SELECT 1' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A probe the counter must see; not shipped code.
			return $rules;
		};
		$this->queries_on( $url, true );
		Resolver::flush();
		list( $plain ) = $this->queries_on( $url, true );
		Resolver::flush();
		add_filter( 'perfqr_rules', $probe, 99 );
		list( $with ) = $this->queries_on( $url, true );
		remove_filter( 'perfqr_rules', $probe, 99 );
		$this->assertSame( $plain + 1, $with, 'The count missed the extra query on a product page.' );
	}
}
