<?php
/**
 * Lab classic theme set-up.
 *
 * @package PerfqrLabClassic
 */

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'woocommerce' );
		add_theme_support( 'title-tag' );
	}
);
