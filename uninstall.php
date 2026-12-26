<?php
/**
 * Uninstall: removes the rule meta and the keep-data option on every site, unless that site ticked
 * "Keep quantity rules" (SPEC §14). Products and orders are never touched. The plugin is not booted here.
 *
 * @package Performant\QuantityRules
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Lifecycle.php';

Performant\QuantityRules\Lifecycle::uninstall();
