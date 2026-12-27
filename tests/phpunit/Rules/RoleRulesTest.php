<?php
/**
 * Role rows on products and categories, picked by the shopper's roles (SPEC §8 F13, §9).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Rules;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\Store;
use WP_UnitTestCase;

/**
 * Covers picking, combining, fallback, guests, removed roles, variations, categories, the memo and the filter.
 */
class RoleRulesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		Resolver::register();
		Resolver::flush();
	}

	private function row( string $role, ?int $min = null, ?int $max = null, ?int $step = null ): array {
		return compact( 'role', 'min', 'max', 'step' );
	}

	private function user( string ...$roles ): \WP_User {
		$user = self::factory()->user->create_and_get( array( 'role' => '' ) );
		$user->set_role( '' );
		foreach ( $roles as $role ) {
			$user->add_role( $role );
		}
		return $user;
	}

	private function simple( array $general, array $rows, array $categories = array() ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Role test' );
		$product->set_regular_price( '10' );
		Store::set_product( $product, $general );
		$product->update_meta_data( '_perfqr_roles', $rows );
		$product->set_category_ids( $categories );
		$product->save();
		return $product;
	}

	private function category( array $general, array $rows, int $parent_id = 0 ): int {
		$id = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'parent'   => $parent_id,
			)
		);
		Store::save_term( $id, $general );
		update_term_meta( $id, 'perfqr_roles', $rows );
		return $id;
	}

	public function test_role_row_replaces_the_general_value_for_that_role_only() {
		$product = $this->simple( array( 'min' => 6 ), array( $this->row( 'wholesale_customer', 24 ) ) );
		add_role( 'wholesale_customer', 'Wholesale' );

		$this->assertSame( 24, Resolver::rules( $product, $this->user( 'wholesale_customer' ) )['min'] );
		$this->assertSame( 6, Resolver::rules( $product, $this->user( 'customer' ) )['min'] );
	}

	public function test_two_roles_combine_as_categories_do() {
		add_role( 'wholesale_customer', 'Wholesale' );
		$product = $this->simple(
			array(),
			array(
				$this->row( 'wholesale_customer', 24, 100, 4 ),
				$this->row( 'customer', 12, 80, 6 ),
			)
		);

		$rule = Resolver::rules( $product, $this->user( 'wholesale_customer', 'customer' ) );
		$this->assertSame(
			array(
				'min'  => 24,
				'max'  => 80,
				'step' => 12,
			),
			$rule
		);
	}

	public function test_blank_role_field_falls_back_to_the_product_then_the_category() {
		$cat     = $this->category( array( 'max' => 90 ), array() );
		$product = $this->simple( array( 'step' => 2 ), array( $this->row( 'customer', 10 ) ), array( $cat ) );

		$rule = Resolver::rules( $product, $this->user( 'customer' ) );
		$this->assertSame( 10, $rule['min'] );
		$this->assertSame( 2, $rule['step'] );
		$this->assertSame( 90, $rule['max'] );
	}

	public function test_guest_row_applies_signed_out_and_a_user_with_no_role_gets_none() {
		$product = $this->simple( array( 'min' => 2 ), array( $this->row( 'guest', 50 ), $this->row( 'customer', 7 ) ) );

		wp_set_current_user( 0 );
		$this->assertSame( 50, Resolver::rules( $product )['min'] );
		$this->assertSame( 2, Resolver::rules( $product, $this->user() )['min'] );
	}

	public function test_row_for_a_removed_role_is_ignored_and_kept() {
		add_role( 'gone_role', 'Gone' );
		$product = $this->simple( array( 'min' => 2 ), array( $this->row( 'gone_role', 30 ) ) );
		$user    = $this->user( 'gone_role' );
		$this->assertSame( 30, Resolver::rules( $product, $user )['min'] );

		remove_role( 'gone_role' );
		Resolver::flush();
		$this->assertSame( 2, Resolver::rules( $product, $user )['min'] );
		$this->assertCount( 1, Store::product_roles( wc_get_product( $product->get_id() ) ) );
	}

	public function test_variation_own_value_wins_and_blank_takes_the_product_role_row() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Role variable' );
		$parent->update_meta_data( '_perfqr_roles', array( $this->row( 'customer', 24 ) ) );
		$parent->save();

		$own = new \WC_Product_Variation();
		$own->set_parent_id( $parent->get_id() );
		$own->set_regular_price( '10' );
		Store::set_product( $own, array( 'min' => 12 ) );
		$own->save();
		$blank = new \WC_Product_Variation();
		$blank->set_parent_id( $parent->get_id() );
		$blank->set_regular_price( '10' );
		$blank->save();

		$user = $this->user( 'customer' );
		$this->assertSame( 12, Resolver::rules( $own, $user )['min'] );
		$this->assertSame( 24, Resolver::rules( $blank, $user )['min'] );
	}

	public function test_category_role_row_applies_to_the_category_and_its_children() {
		$parent  = $this->category( array(), array( $this->row( 'customer', 8 ) ) );
		$child   = $this->category( array(), array(), $parent );
		$product = $this->simple( array(), array(), array( $child ) );

		$this->assertSame( 8, Resolver::rules( $product, $this->user( 'customer' ) )['min'] );
		$this->assertNull( Resolver::rules( $product, $this->user( 'subscriber' ) )['min'] );
	}

	public function test_two_users_in_one_request_get_their_own_results() {
		$product = $this->simple( array( 'min' => 6 ), array( $this->row( 'customer', 24 ) ) );

		$this->assertSame( 24, Resolver::rules( $product, $this->user( 'customer' ) )['min'] );
		$this->assertSame( 6, Resolver::rules( $product, $this->user( 'subscriber' ) )['min'] );
	}

	public function test_user_roles_filter_changes_the_roles_used() {
		$product = $this->simple( array( 'min' => 6 ), array( $this->row( 'customer', 24 ) ) );
		$filter  = function () {
			return array( 'customer' );
		};
		add_filter( 'perfqr_user_roles', $filter );

		$this->assertSame( 24, Resolver::rules( $product, $this->user( 'subscriber' ) )['min'] );
		remove_filter( 'perfqr_user_roles', $filter );
	}

	public function test_role_rows_cost_no_extra_queries() {
		$cat    = $this->category( array(), array( $this->row( 'customer', 8 ) ) );
		$plain  = $this->simple( array(), array(), array( $cat ) );
		$roled  = $this->simple( array(), array( $this->row( 'customer', 24 ) ), array( $cat ) );
		$user   = $this->user( 'customer' );
		$counts = array();
		foreach ( array( $plain, $roled ) as $product ) {
			$product = wc_get_product( $product->get_id() );
			$product->get_category_ids();
			$product->get_meta( '_perfqr_roles' );
			Resolver::flush();
			$before = get_num_queries();
			Resolver::rules( $product, $user );
			$counts[] = get_num_queries() - $before;
		}
		$this->assertSame( $counts[0], $counts[1] );
	}
}
