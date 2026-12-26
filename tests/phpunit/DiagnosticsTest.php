<?php
/**
 * Lifecycle diagnostics: the Site Health Info section (SPEC F8 criterion 5, §7 "Copy diagnostics").
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Lifecycle;
use Performant\QuantityRules\Rules\Resolver;
use WP_UnitTestCase;

/**
 * Builds products, variations and categories with rules, then reads the Info section.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	private const SECTION = 'performant-quantity-rules';

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		\WC_Install::create_roles();
		wp_roles()->for_site();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Resolver::flush();
		Lifecycle::register();
	}

	public function tear_down() {
		remove_filter( 'debug_information', array( Lifecycle::class, 'debug_information' ) );
		delete_option( 'perfqr_keep_data' );
		parent::tear_down();
	}

	/**
	 * A saved simple product with rule meta.
	 *
	 * @param string               $name Product name.
	 * @param array<string, mixed> $meta Rule fields: min, max, step.
	 */
	private function product( string $name, array $meta ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		foreach ( $meta as $field => $value ) {
			$product->update_meta_data( '_perfqr_' . $field, (string) $value );
		}
		$product->save();
		return $product;
	}

	/**
	 * The Performant Quantity Rules section, after the Info filter has run.
	 *
	 * @return array<string, array{label: string, value: string}>
	 */
	private function fields(): array {
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own Info filter.
		$this->assertArrayHasKey( self::SECTION, $info );
		$values = array();
		foreach ( $info[ self::SECTION ]['fields'] as $key => $field ) {
			$values[ $key ] = $field['value'];
		}
		return $values;
	}

	public function test_counts_versions_and_keep_data_for_a_site_with_rules() {
		$this->product( 'Plain one', array( 'min' => 2 ) );
		$this->product( 'Plain two', array( 'max' => 9 ) );
		// Min 10 and max 11 with a multiple of 6: no multiple fits, so this one cannot be met.
		$this->product(
			'Unmeetable one',
			array(
				'min'  => 10,
				'max'  => 11,
				'step' => 6,
			)
		);

		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Variable parent' );
		$parent->save();
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->update_meta_data( '_perfqr_min', '3' );
		$variation->save();

		$term = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Category Zed',
			)
		);
		update_term_meta( $term, 'perfqr_step', 4 );

		$fields = $this->fields();

		$this->assertSame( 3, (int) $fields['products_with_rule'] );
		$this->assertSame( 1, (int) $fields['variations_with_rule'] );
		$this->assertSame( 1, (int) $fields['categories_with_rule'] );
		$this->assertSame( 1, (int) $fields['unmeetable_rules'] );
		$this->assertSame( PERFQR_VERSION, $fields['plugin_version'] );
		$this->assertSame( WC_VERSION, $fields['woocommerce_version'] );
		$this->assertSame( 'No', $fields['keep_data'] );
	}

	public function test_the_section_holds_no_product_or_category_names() {
		$this->product( 'Secret gadget alpha', array( 'min' => 2 ) );
		$term = self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'name'     => 'Secret category beta',
			)
		);
		update_term_meta( $term, 'perfqr_min', 2 );

		$info       = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own Info filter.
		$serialised = (string) wp_json_encode( $info[ self::SECTION ] );

		$this->assertStringNotContainsString( 'Secret gadget alpha', $serialised );
		$this->assertStringNotContainsString( 'Secret category beta', $serialised );
		$this->assertStringNotContainsString( 'private', $serialised );
	}

	public function test_every_count_is_zero_with_no_rules() {
		$fields = $this->fields();

		foreach ( array( 'products_with_rule', 'variations_with_rule', 'categories_with_rule', 'unmeetable_rules' ) as $key ) {
			$this->assertSame( 0, (int) $fields[ $key ], $key );
		}
	}

	public function test_keep_data_reads_yes_only_for_the_value_yes() {
		update_option( 'perfqr_keep_data', 'yes' );
		$this->assertSame( 'Yes', $this->fields()['keep_data'] );

		update_option( 'perfqr_keep_data', 'no' );
		$this->assertSame( 'No', $this->fields()['keep_data'] );
	}
}
