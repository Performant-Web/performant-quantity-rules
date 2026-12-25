<?php
/**
 * Requirement checks: PHP 8.0+ and WordPress 6.8+ (DECISIONS.md row 29).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Requirements;
use WP_UnitTestCase;

/**
 * Covers Requirements::unmet().
 */
class RequirementsTest extends WP_UnitTestCase {

	public function test_minimums_match_the_spec() {
		$this->assertSame( '8.0', Requirements::MIN_PHP );
		$this->assertSame( '6.8', Requirements::MIN_WP );
	}

	public function test_supported_versions_have_no_unmet_requirements() {
		$this->assertSame( array(), Requirements::unmet( '8.0.0', '6.8' ) );
		$this->assertSame( array(), Requirements::unmet( '8.5.1', '7.2-alpha-61000' ) );
	}

	public function test_old_php_is_reported() {
		$unmet = Requirements::unmet( '7.4.33', '6.8' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '8.0', $unmet[0] );
	}

	public function test_old_wordpress_is_reported() {
		$unmet = Requirements::unmet( '8.3.0', '6.7.2' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( '6.8', $unmet[0] );
	}

	public function test_both_old_are_both_reported() {
		$this->assertCount( 2, Requirements::unmet( '7.4.0', '6.5' ) );
	}

	public function test_are_met_agrees_with_unmet() {
		$this->assertTrue( Requirements::are_met( '8.0.0', '6.8-RC1' ) );
		$this->assertFalse( Requirements::are_met( '7.4.33', '6.8' ) );
		$this->assertFalse( Requirements::are_met( '8.3.0', '6.7.2' ) );
	}

	public function test_plugin_header_matches_the_minimums() {
		$data = get_plugin_data( PERFQR_FILE, false, false );
		$this->assertSame( Requirements::MIN_PHP, $data['RequiresPHP'] );
		$this->assertSame( Requirements::MIN_WP, $data['RequiresWP'] );
	}

	public function test_woocommerce_minimum_matches_the_header() {
		$this->assertSame( '10.7', Requirements::MIN_WC );
		$data = get_file_data( PERFQR_FILE, array( 'wc' => 'WC requires at least' ) );
		$this->assertSame( Requirements::MIN_WC, $data['wc'] );
	}

	public function test_missing_woocommerce_is_reported() {
		$unmet = Requirements::unmet_woocommerce( null );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( 'Activate WooCommerce', $unmet[0] );
		$this->assertStringContainsString( '10.7', $unmet[0] );
	}

	public function test_old_woocommerce_is_reported_with_its_version() {
		$unmet = Requirements::unmet_woocommerce( '10.6.2' );
		$this->assertCount( 1, $unmet );
		$this->assertStringContainsString( 'Update WooCommerce', $unmet[0] );
		$this->assertStringContainsString( '10.6.2', $unmet[0] );
	}

	public function test_supported_woocommerce_has_no_unmet_requirements() {
		$this->assertSame( array(), Requirements::unmet_woocommerce( '10.7.0' ) );
		$this->assertSame( array(), Requirements::unmet_woocommerce( '11.3.2' ) );
		$this->assertSame( array(), Requirements::unmet_woocommerce( '11.4-beta.1' ) );
	}
}
