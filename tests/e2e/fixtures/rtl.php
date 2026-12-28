<?php
/**
 * Test-only right-to-left switch (org admin-visual spec). tests/ never ships (.distignore).
 *
 * tests/e2e/org/admin-visual.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it afterwards. While the option perfqr_e2e_rtl is 1, the site's locale reads right-to-left,
 * so the screens are shot in both directions without a language pack.
 *
 * @package Performant\QuantityRules
 */

add_action(
	'init',
	static function () {
		global $wp_locale;
		if ( $wp_locale && '1' === get_option( 'perfqr_e2e_rtl' ) ) {
			$wp_locale->text_direction = 'rtl';
		}
	},
	0
);
