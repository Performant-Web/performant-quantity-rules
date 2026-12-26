<?php
/**
 * Must never 6: no script or style of ours on a page without a rule.
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Storefront\FieldFixer;
use WP_UnitTestCase;

/**
 * Renders pages with no rule and checks nothing of ours is queued and no query is added.
 */
class FrontendBudgetTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Resolver::register();
		Resolver::flush();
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

	public function test_pages_without_a_rule_load_nothing_and_add_no_query() {
		$post    = self::factory()->post->create();
		$product = new \WC_Product_Simple();
		$product->set_name( 'No rule' );
		$product->set_regular_price( '10' );
		$product->save();
		$urls = array(
			home_url( '/' ),
			get_permalink( $post ),
			home_url( '/?post_type=product' ),
			get_permalink( $product->get_id() ),
		);
		foreach ( $urls as $url ) {
			// Warm the caches and the rule lookup the page's own render needs anyway, so the comparison is fair.
			$this->queries_on( $url, true );
			list( $without )    = $this->queries_on( $url, false );
			list( $with, $sql ) = $this->queries_on( $url, true );
			$this->assertSame( array(), $this->ours(), $url );
			$this->assertSame( $without, $with, "Queries added on $url: " . wp_json_encode( $sql ) );
		}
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
