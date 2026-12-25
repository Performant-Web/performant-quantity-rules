<?php
/**
 * Quantity input: the theme's own field when the option qrlab_replace_input is "yes" (it ignores
 * the template's arguments and prints no min, max or step), WooCommerce's own template otherwise.
 *
 * @package PerfqrLabClassic
 */

defined( 'ABSPATH' ) || exit;

if ( 'yes' === get_option( 'qrlab_replace_input' ) ) {
	echo '<input type="number" class="input-text qty text" name="quantity" value="1" aria-label="Quantity">';
	return;
}

include WC()->plugin_path() . '/templates/global/quantity-input.php';
