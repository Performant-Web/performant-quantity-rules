<?php
/**
 * The quantity-rules lab fixtures (SPEC §12).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use WP_UnitTestCase;

/**
 * Covers tests/fixtures/qr-lab and the classic lab theme.
 */
class LabTest extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../fixtures';

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
	}

	/**
	 * Runs a fixture as wp eval-file does; returns the variables it defined.
	 *
	 * @param string $file Fixture file under qr-lab/.
	 * @param string $arg  The one argument, e.g. cart=block.
	 */
	private function run_fixture( string $file, string $arg ): array {
		global $args;
		$args = array( $arg ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- what wp eval-file provides.
		ob_start();
		include self::FIXTURES . '/qr-lab/' . $file;
		ob_end_clean();
		return get_defined_vars();
	}

	private function lab_ids(): array {
		global $wpdb;
		return $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE 'qrlab-%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_small_creates_the_products_categories_and_rules() {
		$this->run_fixture( 'products.php', 'small' );

		$this->assertCount( 14, $this->lab_ids() );
		$this->assertSame( '4', get_term_meta( get_term_by( 'name', 'Lab boxes', 'product_cat' )->term_id, 'perfqr_min', true ) );
		$this->assertSame( '4', get_term_meta( get_term_by( 'name', 'Lab fours', 'product_cat' )->term_id, 'perfqr_step', true ) );
		$this->assertSame( '6', get_term_meta( get_term_by( 'name', 'Lab sixes', 'product_cat' )->term_id, 'perfqr_step', true ) );
		$this->assertSame( '4', get_term_meta( get_term_by( 'name', 'Lab parent', 'product_cat' )->term_id, 'perfqr_min', true ) );
		$this->assertNotFalse( get_term_by( 'name', 'Lab child', 'product_cat' ) );

		$variable = wc_get_product( wc_get_product_id_by_sku( 'qrlab-10' ) );
		$minimums = array_map(
			static fn( $id ) => get_post_meta( $id, '_perfqr_min', true ),
			$variable->get_children()
		);
		sort( $minimums );
		$this->assertSame( array( '', '12' ), $minimums );

		$stocked = wc_get_product( wc_get_product_id_by_sku( 'qrlab-02' ) );
		$this->assertSame( 4, $stocked->get_stock_quantity() );
		$this->assertSame( 'no', $stocked->get_backorders() );
	}

	public function test_small_twice_creates_no_duplicate_and_remove_cleans_up() {
		$this->run_fixture( 'products.php', 'small' );
		$this->run_fixture( 'products.php', 'small' );
		$this->assertCount( 14, $this->lab_ids() );
		$this->assertCount( 2, wc_get_product( wc_get_product_id_by_sku( 'qrlab-10' ) )->get_children() );

		$this->run_fixture( 'products.php', 'remove' );
		$this->assertSame( array(), $this->lab_ids() );
		$this->assertFalse( get_term_by( 'name', 'Lab boxes', 'product_cat' ) );
		$this->assertFalse( get_term_by( 'name', 'Lab child', 'product_cat' ) );
	}

	public function test_store_sets_up_classic_and_block_pages() {
		kses_remove_filters(); // WP-CLI runs without a user, so no kses; the fixture must store the text exactly.
		$this->run_fixture( 'store.php', 'cart=classic' );
		$this->assertSame( '[woocommerce_cart]', get_post( wc_get_page_id( 'cart' ) )->post_content );
		$this->assertSame( '[woocommerce_checkout]', get_post( wc_get_page_id( 'checkout' ) )->post_content );
		$this->assertSame( 'no', get_option( 'woocommerce_coming_soon' ) );
		$this->assertSame( 'yes', get_option( 'woocommerce_cheque_settings' )['enabled'] );

		$vars     = $this->run_fixture( 'store.php', 'cart=block' );
		$cart     = get_post( wc_get_page_id( 'cart' ) )->post_content;
		$checkout = get_post( wc_get_page_id( 'checkout' ) )->post_content;
		$this->assertStringContainsString( '<!-- wp:woocommerce/cart -->', $cart );
		$this->assertStringContainsString( '<!-- wp:woocommerce/checkout -->', $checkout );
		$this->assertSame( $vars['qrlab_cart_block'], $cart );
		$this->assertSame( $vars['qrlab_checkout_block'], $checkout );

		$this->run_fixture( 'store.php', 'cart=block' );
		$this->assertSame( $cart, get_post( wc_get_page_id( 'cart' ) )->post_content );
		$this->assertSame( $checkout, get_post( wc_get_page_id( 'checkout' ) )->post_content );

		$this->run_fixture( 'store.php', 'cart=classic' );
		$this->assertSame( '[woocommerce_cart]', get_post( wc_get_page_id( 'cart' ) )->post_content );
		$this->assertSame( '[woocommerce_checkout]', get_post( wc_get_page_id( 'checkout' ) )->post_content );
	}

	private function quantity_input( array $args ): string {
		extract( $args ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- the template reads these as variables.
		ob_start();
		include self::FIXTURES . '/themes/perfqr-lab-classic/woocommerce/global/quantity-input.php';
		return (string) ob_get_clean();
	}

	public function test_theme_input_drops_the_attributes_only_when_asked() {
		$args = array(
			'min_value'    => 6,
			'max_value'    => 60,
			'step'         => 6,
			'input_name'   => 'quantity',
			'input_value'  => 6,
			'input_id'     => 'q',
			'classes'      => array( 'input-text', 'qty', 'text' ),
			'type'         => 'number',
			'inputmode'    => 'numeric',
			'readonly'     => false,
			'placeholder'  => '',
			'product_name' => '',
			'autocomplete' => 'off',
			'label'        => 'Quantity',
		);
		update_option( 'qrlab_replace_input', 'yes' );
		$replaced = $this->quantity_input( $args );
		$this->assertStringContainsString( '<input', $replaced );
		foreach ( array( 'min=', 'max=', 'step=' ) as $attribute ) {
			$this->assertStringNotContainsString( $attribute, $replaced );
		}

		update_option( 'qrlab_replace_input', 'no' );
		$own = $this->quantity_input( $args );
		$this->assertStringContainsString( 'min="6"', $own );
		$this->assertStringContainsString( 'max="60"', $own );
		$this->assertStringContainsString( 'step="6"', $own );
	}
}
