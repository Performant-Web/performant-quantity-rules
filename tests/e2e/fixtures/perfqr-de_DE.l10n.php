<?php
/**
 * Test-only German translation of two strings (performant-quantity-rules-for-woocommerce, org textdomain check).
 * tests/ never ships (.distignore).
 *
 * tests/e2e/org/textdomain.spec.ts copies it into the tests site's wp-content/languages/plugins and
 * removes it afterwards. WordPress loads a domain's translations just in time only when a file for
 * the site's locale exists, so without one an early __() call goes unnoticed.
 *
 * @package Performant\QuantityRules
 */

return array(
	'project-id-version' => 'Performant Quantity Rules (e2e fixture)',
	'language'           => 'de_DE',
	'messages'           => array(
		'Quantity rules'   => 'Mengenregeln',
		'Minimum quantity' => 'Mindestmenge',
	),
);
