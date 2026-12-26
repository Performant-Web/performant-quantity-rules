<?php
/**
 * Storefront\AddToCart: the server check on add to cart (F4, F7, F9, SPEC §10).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Storefront;

use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Storefront\AddToCart;
use WP_UnitTestCase;

/**
 * Goes through WooCommerce's own add_to_cart() so a renamed hook fails.
 */
class AddToCartTest extends WP_UnitTestCase {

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
		if ( ! has_filter( 'woocommerce_add_to_cart_validation', array( AddToCart::class, 'validate' ) ) ) {
			AddToCart::register();
		}
	}

	private function product( array $meta, ?int $stock = null ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Box' );
		$product->set_regular_price( '10' );
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
		}
		$product->save();
		foreach ( $meta as $key => $value ) {
			update_post_meta( $product->get_id(), $key, $value );
		}
		Resolver::flush();
		return wc_get_product( $product->get_id() );
	}

	/**
	 * What WooCommerce's form and AJAX handlers do: run the validation filter, then add.
	 *
	 * @param int                 $product_id   The product.
	 * @param int                 $quantity     The quantity.
	 * @param int                 $variation_id The variation, or 0.
	 * @param array<string,mixed> $variation    The variation's attributes.
	 * @return string|false The cart key, or false when refused.
	 */
	private function add( int $product_id, int $quantity, int $variation_id = 0, array $variation = array() ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's hook.
		$passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation );
		return $passed ? WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation ) : false;
	}

	/**
	 * A product category with a minimum set on the term, as the category screen saves it.
	 *
	 * @param int $minimum The category's minimum.
	 * @return int The term id.
	 */
	private function category( int $minimum ): int {
		$term = wp_insert_term( 'Bulk ' . wp_rand(), 'product_cat' );
		update_term_meta( $term['term_id'], 'perfqr_min', $minimum );
		return $term['term_id'];
	}

	private function place( int $product_id, int $term_id ): void {
		wp_set_object_terms( $product_id, $term_id, 'product_cat' );
		Resolver::flush();
	}

	/**
	 * A variable shirt with sizes small and large; the parent carries $parent_meta.
	 *
	 * @param array<string,mixed> $parent_meta The parent product's rule.
	 * @return array{0: int, 1: int[]} The parent id and the two variation ids.
	 */
	private function variable_shirt( array $parent_meta ): array {
		$variable = new \WC_Product_Variable();
		$variable->set_name( 'Shirt' );
		$variable->set_attributes( array( $this->attribute() ) );
		$variable->save();
		foreach ( $parent_meta as $key => $value ) {
			update_post_meta( $variable->get_id(), $key, $value );
		}
		$children = array();
		foreach ( array( 'small', 'large' ) as $size ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $variable->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( '5' );
			$children[] = $variation->save();
		}
		Resolver::flush();
		return array( $variable->get_id(), $children );
	}

	private function attribute(): \WC_Product_Attribute {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'size' );
		$attribute->set_options( array( 'small', 'large' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		return $attribute;
	}

	private function notices(): string {
		return wp_strip_all_tags( implode( ' ', wp_list_pluck( wc_get_notices( 'error' ), 'notice' ) ) );
	}

	public function test_below_minimum_is_refused_and_cart_unchanged() {
		$product = $this->product( array( '_perfqr_min' => 6 ) );
		$before  = WC()->cart->get_cart_contents_count();

		$this->assertFalse( $this->add( $product->get_id(), 4 ) );
		$this->assertSame( $before, WC()->cart->get_cart_contents_count() );
		$this->assertStringContainsString( 'Box has a minimum of 6. Please choose 6 or more.', $this->notices() );
	}

	public function test_step_names_nearest_quantities() {
		$product = $this->product( array( '_perfqr_step' => 6 ) );

		$this->assertFalse( $this->add( $product->get_id(), 8 ) );
		$this->assertStringContainsString( 'Please choose 6 or 12.', $this->notices() );
	}

	public function test_maximum_counts_the_cart() {
		$product = $this->product( array( '_perfqr_max' => 50 ) );
		$this->assertNotFalse( $this->add( $product->get_id(), 40 ) );

		$this->assertFalse( $this->add( $product->get_id(), 20 ) );
		$this->assertStringContainsString( 'You can add 10 more.', $this->notices() );
		$this->assertSame( 40, WC()->cart->get_cart_contents_count() );
	}

	public function test_last_units_allowed_on_top_of_cart() {
		$product = $this->product( array( '_perfqr_min' => 6 ), 4 );
		$this->assertNotFalse( $this->add( $product->get_id(), 3 ) );

		$this->assertNotFalse( $this->add( $product->get_id(), 1 ) );
		$this->assertSame( 4, WC()->cart->get_cart_contents_count() );
	}

	public function test_variations_are_checked_on_their_own() {
		$variable = new \WC_Product_Variable();
		$variable->set_name( 'Shirt' );
		$variable->set_attributes( array( $this->attribute() ) );
		$variable->save();
		$children = array();
		foreach ( array( 'small', 'large' ) as $size ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $variable->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_regular_price( '5' );
			$children[] = $variation->save();
		}
		update_post_meta( $children[0], '_perfqr_min', 6 );
		Resolver::flush();
		$attrs = static fn( int $id ): array => wc_get_product( $id )->get_variation_attributes();

		$this->assertFalse( $this->add( $variable->get_id(), 2, $children[0], $attrs( $children[0] ) ) );
		$this->assertNotFalse( $this->add( $variable->get_id(), 2, $children[1], $attrs( $children[1] ) ) );
	}

	public function test_variation_lines_are_not_summed_against_product_maximum() {
		list( $parent, $children ) = $this->variable_shirt( array( '_perfqr_max' => 5 ) );
		$attrs                     = static fn( int $id ): array => wc_get_product( $id )->get_variation_attributes();

		$this->assertNotFalse( $this->add( $parent, 4, $children[0], $attrs( $children[0] ) ) );
		$this->assertNotFalse( $this->add( $parent, 4, $children[1], $attrs( $children[1] ) ) );
		$this->assertSame( 8, WC()->cart->get_cart_contents_count() );
	}

	public function test_category_minimum_refuses_then_accepts_product_without_own_minimum() {
		$product = $this->product( array() );
		$this->place( $product->get_id(), $this->category( 4 ) );
		$before = WC()->cart->get_cart_contents_count();

		$this->assertFalse( $this->add( $product->get_id(), 3 ) );
		$this->assertSame( $before, WC()->cart->get_cart_contents_count() );
		$this->assertStringContainsString( 'minimum of 4', $this->notices() );
		$this->assertNotFalse( $this->add( $product->get_id(), 4 ) );
	}

	public function test_product_minimum_beats_category_minimum() {
		$product = $this->product( array( '_perfqr_min' => 2 ) );
		$this->place( $product->get_id(), $this->category( 4 ) );

		$this->assertNotFalse( $this->add( $product->get_id(), 2 ) );
	}

	public function test_no_rule_adds_without_notice() {
		$product = $this->product( array() );

		$this->assertNotFalse( $this->add( $product->get_id(), 2 ) );
		$this->assertSame( '', $this->notices() );
	}

	public function test_form_handler_path_refuses() {
		$product                 = $this->product( array( '_perfqr_min' => 6 ) );
		$_REQUEST['add-to-cart'] = (string) $product->get_id();
		$_REQUEST['quantity']    = '2';
		\WC_Form_Handler::add_to_cart_action( '' );
		unset( $_REQUEST['add-to-cart'], $_REQUEST['quantity'] );

		$this->assertSame( 0, WC()->cart->get_cart_contents_count() );
		$this->assertStringContainsString( 'minimum of 6', $this->notices() );
	}

	public function test_one_rule_lookup_per_product_with_twenty_lines() {
		$calls = array();
		add_filter(
			'perfqr_rules',
			static function ( $rules, $product ) use ( &$calls ) {
				$calls[ $product->get_id() ] = ( $calls[ $product->get_id() ] ?? 0 ) + 1;
				return $rules;
			},
			10,
			2
		);
		$ids = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$ids[] = $this->product( array( '_perfqr_min' => 1 ) )->get_id();
		}
		foreach ( $ids as $id ) {
			$this->add( $id, 1 );
		}
		$calls = array();
		Resolver::flush();
		$this->add( $ids[0], 1 );
		$this->assertSame( 1, $calls[ $ids[0] ] ?? 0, 'The first add looks the rule up once.' );

		$this->add( $ids[0], 1 );
		$this->assertSame( 1, $calls[ $ids[0] ] ?? 0, 'The second add of the same product is served from the memo.' );
	}
}
