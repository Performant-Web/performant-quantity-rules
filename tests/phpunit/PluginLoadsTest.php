<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFQR_VERSION' ) );
		$this->assertTrue( defined( 'PERFQR_FILE' ) );
		$this->assertTrue( defined( 'PERFQR_DIR' ) );
		$this->assertFileExists( PERFQR_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFQR_FILE, false, false );
		$this->assertSame( $data['Version'], PERFQR_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFQR_VERSION . "\n", (string) file_get_contents( PERFQR_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		if ( ! defined( 'WC_VERSION' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce: boot() does nothing more without it (SPEC §14).' );
		}
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfqr_loaded' ) );
	}
}
