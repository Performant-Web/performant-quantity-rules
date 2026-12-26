<?php
/**
 * Admin\RuleChecker: detection, the editor notice and the Site Health test (SPEC §9, F8).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests\Admin;

use Performant\QuantityRules\Admin\RuleChecker;
use WP_UnitTestCase;

/**
 * Builds products with rules and reads what the checker says.
 */
class RuleCheckerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		\Performant\QuantityRules\Rules\Resolver::flush();
	}

	public function tear_down() {
		unset( $GLOBALS['post'] );
		set_current_screen( 'front' );
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * A saved simple product.
	 *
	 * @param array<string, mixed> $meta  Rule fields: min, max, step.
	 * @param array<string, mixed> $props Product properties by setter name.
	 */
	private function product( array $meta = array(), array $props = array() ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Checked ' . wp_generate_password( 6, false ) );
		foreach ( $props as $setter => $value ) {
			$product->{'set_' . $setter}( $value );
		}
		foreach ( $meta as $field => $value ) {
			$product->update_meta_data( '_perfqr_' . $field, (string) $value );
		}
		$product->save();
		return $product;
	}

	/**
	 * Rule fields from alternating names and values.
	 *
	 * @param mixed ...$pairs Field, value, field, value.
	 * @return array<string, int>
	 */
	private function rule( ...$pairs ): array {
		$rule = array();
		foreach ( array_chunk( $pairs, 2 ) as $pair ) {
			$rule[ $pair[0] ] = $pair[1];
		}
		return $rule;
	}

	/**
	 * Codes of a new product's problems.
	 *
	 * @param array<string, mixed> $meta  Rule fields.
	 * @param array<string, mixed> $props Product properties.
	 * @return string[] The codes.
	 */
	private function codes( array $meta, array $props = array() ): array {
		return array_keys( RuleChecker::problems( $this->product( $meta, $props ) ) );
	}

	/**
	 * Stock properties.
	 *
	 * @param int  $stock      Units.
	 * @param bool $backorders Allow backorders.
	 */
	private function stocked( int $stock, bool $backorders = false ): array {
		return array(
			'manage_stock'   => true,
			'stock_quantity' => $stock,
			'backorders'     => $backorders ? 'yes' : 'no',
		);
	}

	public function test_min_above_stock(): void {
		$this->assertSame( array( 'min_above_stock' ), $this->codes( $this->rule( 'min', 6 ), $this->stocked( 4 ) ) );
		$this->assertSame( array(), $this->codes( $this->rule( 'min', 6 ), $this->stocked( 4, true ) ) );
	}

	public function test_max_below_min_names_both(): void {
		$problems = RuleChecker::problems( $this->product( $this->rule( 'min', 10, 'max', 5 ) ) );
		$this->assertSame( array( 'max_below_min' ), array_keys( $problems ) );
		$this->assertStringContainsString( '(5)', $problems['max_below_min'] );
		$this->assertStringContainsString( '(10)', $problems['max_below_min'] );
	}

	public function test_no_multiple_fits(): void {
		$this->assertSame( array( 'no_multiple_fits' ), $this->codes( $this->rule( 'min', 10, 'max', 11, 'step', 6 ) ) );
	}

	public function test_step_above_stock(): void {
		$this->assertSame( array( 'step_above_stock' ), $this->codes( $this->rule( 'step', 6 ), $this->stocked( 4 ) ) );
	}

	public function test_sold_individually(): void {
		$this->assertSame( array( 'sold_individually' ), $this->codes( $this->rule( 'min', 6 ), array( 'sold_individually' => true ) ) );
	}

	public function test_inherited_category_minimum(): void {
		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $term, 'perfqr_min', '6' );
		$product = $this->product( array(), $this->stocked( 4 ) );
		$product->set_category_ids( array( $term ) );
		$product->save();
		$this->assertSame( array( 'min_above_stock' ), array_keys( RuleChecker::problems( $product ) ) );
	}

	public function test_a_met_rule_gives_none(): void {
		$this->assertSame( array(), $this->codes( $this->rule( 'min', 6, 'max', 60, 'step', 6 ) ) );
	}

	private function notice(): string {
		ob_start();
		RuleChecker::render_notice();
		return (string) ob_get_clean();
	}

	public function test_notice_on_product_screen_names_the_variation(): void {
		$variable = new \WC_Product_Variable();
		$variable->set_name( 'Shirt' );
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'Large' ) );
		$attribute->set_variation( true );
		$variable->set_attributes( array( $attribute ) );
		$variable->save();
		$large = new \WC_Product_Variation();
		$large->set_parent_id( $variable->get_id() );
		$large->set_attributes( array( 'size' => 'Large' ) );
		$large->update_meta_data( '_perfqr_min', '10' );
		$large->update_meta_data( '_perfqr_max', '5' );
		$large->save();
		\Performant\QuantityRules\Rules\Resolver::flush();

		$GLOBALS['post'] = get_post( $variable->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'product' );
		$html = $this->notice();
		$this->assertStringContainsString( 'Large', $html );
		$this->assertStringContainsString( RuleChecker::GUIDE_URL, $html );

		set_current_screen( 'dashboard' );
		$this->assertSame( '', $this->notice() );
	}

	public function test_notice_on_category_screen(): void {
		$term = self::factory()->term->create( array( 'taxonomy' => 'product_cat' ) );
		update_term_meta( $term, 'perfqr_min', '10' );
		update_term_meta( $term, 'perfqr_max', '5' );
		$_GET['tag_ID'] = (string) $term;
		set_current_screen( 'edit-product_cat' );
		$this->assertStringContainsString( 'data-perfqr-notice', $this->notice() );
	}

	public function test_notice_warns_when_minimum_is_above_stock_without_backorders(): void {
		$unmet  = $this->product( $this->rule( 'min', 6 ), $this->stocked( 4 ) );
		$backed = $this->product( $this->rule( 'min', 6 ), $this->stocked( 4, true ) );
		$this->assertStringContainsString( 'The minimum is higher than the stock, so the stock decides.', $this->product_notice( $unmet->get_id() ) );
		$this->assertSame( '', $this->product_notice( $backed->get_id() ) );
	}

	private function product_notice( int $product_id ): string {
		$GLOBALS['post'] = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'product' );
		return $this->notice();
	}

	public function test_site_health_good_without_problems(): void {
		$this->product( $this->rule( 'min', 6 ) );
		$this->assertSame( 'good', RuleChecker::run_test()['status'] );
	}

	public function test_site_health_lists_problems_in_id_order_with_links(): void {
		$first = $this->product( $this->rule( 'min', 10, 'max', 5 ) );
		$this->product( $this->rule( 'min', 2 ) );
		$second = $this->product( $this->rule( 'min', 10, 'max', 5 ) );
		$result = RuleChecker::run_test();
		$this->assertSame( 'recommended', $result['status'] );
		$html = $result['description'];
		$this->assertSame( 2, substr_count( $html, '<li>' ) );
		$this->assertLessThan( strpos( $html, $second->get_name() ), strpos( $html, $first->get_name() ) );
		$this->assertStringContainsString( 'post=' . $first->get_id(), $html );
		$this->assertStringContainsString( RuleChecker::GUIDE_URL, $result['actions'] );
	}

	public function test_site_health_lists_twenty_and_counts_the_rest(): void {
		for ( $i = 0; $i < 25; $i++ ) {
			$this->product( $this->rule( 'min', 10, 'max', 5 ) );
		}
		$html = RuleChecker::run_test()['description'];
		$this->assertSame( 20, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'and 5 more.', $html );
	}

	public function test_site_health_skips_the_trash(): void {
		$product = $this->product( $this->rule( 'min', 10, 'max', 5 ) );
		wp_trash_post( $product->get_id() );
		$this->assertSame( 'good', RuleChecker::run_test()['status'] );
	}
}
