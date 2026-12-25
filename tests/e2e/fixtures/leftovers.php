<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\QuantityRules
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfqr_like  = '%' . $wpdb->esc_like( 'perfqr' ) . '%';
$perfqr_found = array();
$perfqr_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfqr_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfqr_found[] = $where . ':' . $name;
	}
};

$perfqr_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfqr_sites as $perfqr_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfqr_site );
	}
	$perfqr_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfqr_like ) );
	$perfqr_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfqr_like ) );
	$perfqr_scan( 'termmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $perfqr_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfqr_hooks ) {
		foreach ( array_keys( (array) $perfqr_hooks ) as $perfqr_hook ) {
			if ( false !== strpos( (string) $perfqr_hook, 'perfqr' ) ) {
				$perfqr_found[] = 'cron:' . $perfqr_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfqr_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfqr' ) . '%' ) );
	$perfqr_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfqr_groups ) ) ) ) {
		$perfqr_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfqr_groups} WHERE slug LIKE %s", $perfqr_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfqr_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfqr_like ) );
}
$perfqr_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfqr_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfqr*' ) as $perfqr_path ) {
	$perfqr_found[] = 'uploads:' . basename( (string) $perfqr_path );
}

$perfqr_found = array_values( array_unique( $perfqr_found ) );
sort( $perfqr_found );
echo wp_json_encode( $perfqr_found );
