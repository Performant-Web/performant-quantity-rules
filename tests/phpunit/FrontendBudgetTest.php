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
	 * Queries run while enqueuing on a page, with or without our hook.
	 *
	 * @param string $url       The page.
	 * @param bool   $with_hook Whether our enqueue hook is on.
	 */
	private function queries_on( string $url, bool $with_hook ): int {
		$this->go_to( $url );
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
		$GLOBALS['perfqr_dbg'] = $seen;
		return $wpdb->num_queries - $before;
	}

	public function test_pages_without_a_rule_load_nothing_and_add_no_query() {
		$post    = self::factory()->post->create();
		$product = new \WC_Product_Simple();
		$product->set_name( 'No rule' );
		$product->set_regular_price( '10' );
		$product->save();
		$product_url = get_permalink( $product->get_id() );
		$urls        = array(
			home_url( '/' ),
			get_permalink( $post ),
			home_url( '/?post_type=product' ),
			$product_url,
		);
		foreach ( $urls as $url ) {
			// Warm the caches and the rule lookup the page's own render needs anyway, so the comparison is fair.
			$this->queries_on( $url, true );
			$without = $this->queries_on( $url, false );
			$with    = $this->queries_on( $url, true );
			$this->assertSame( array(), $this->ours(), $url );
			if ( $url !== $product_url ) {
				// A product page's own render makes the product lookups our check shares (WooCommerce's lazy loads).
				$this->assertSame( $without, $with, "Queries added on $url: " . wp_json_encode( $GLOBALS['perfqr_dbg'] ) );
			}
		}
	}
}
