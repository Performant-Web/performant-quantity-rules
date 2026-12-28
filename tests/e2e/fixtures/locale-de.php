<?php
/**
 * Test-only German locale switch (org textdomain spec). tests/ never ships (.distignore).
 *
 * WordPress falls back to en_US when the site's language isn't an installed core language, and the
 * tests site has no core language packs (no internet in the dev image). This must-use plugin filters the
 * locale to de_DE from the start, so the just-in-time loading check runs in German.
 *
 * @package Performant\QuantityRules
 */

add_filter(
	'locale',
	static function () {
		return 'de_DE';
	},
	1
);
