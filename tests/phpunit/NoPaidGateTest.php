<?php
/**
 * No rule depends on a licence, an account or a remote call (SPEC §12, P4).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\Store;
use WP_UnitTestCase;

/**
 * Category and variation rules resolve with no perfqr_ option and no HTTP request.
 */
class NoPaidGateTest extends WP_UnitTestCase {

	public function test_rules_resolve_without_options_or_http() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Resolver::register();
		Resolver::flush();

		$calls  = 0;
		$filter = function ( $pre ) use ( &$calls ) {
			++$calls;
			return $pre;
		};
		add_filter( 'pre_http_request', $filter );

		$cat = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		Store::save_term( $cat, array( 'min' => 4 ) );

		$parent = new \WC_Product_Variable();
		$parent->set_name( 'No gate' );
		$parent->set_category_ids( array( $cat ) );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		Store::set_product( $variation, array( 'max' => 9 ) );
		$variation->save();

		$this->assertSame(
			array(
				'min'  => 4,
				'max'  => 9,
				'step' => null,
			),
			Resolver::rules( $variation )
		);
		$this->assertSame( 0, $calls );
		remove_filter( 'pre_http_request', $filter );
	}
}
