<?php
/**
 * Plugin Name:       Performant Quantity Rules for WooCommerce
 * Description:       Set a minimum, a maximum and a “sold in multiples of” quantity per product, variation or category, and have the cart and checkout enforce it.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.3
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-quantity-rules-for-woocommerce
 *
 * @package Performant\QuantityRules
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFQR_VERSION', '0.1.0' );
define( 'PERFQR_FILE', __FILE__ );
define( 'PERFQR_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\QuantityRules\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\QuantityRules\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\QuantityRules\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\QuantityRules\Plugin::class, 'boot' ) );
