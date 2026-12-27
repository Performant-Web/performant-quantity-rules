<?php
/**
 * Messages: the refusal and "Only N left" texts (SPEC §9 component 11, F4, F9, Must never 2).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Messages;
use WP_UnitTestCase;

/**
 * Covers text(), for_quantity(), the perfqr_message filter and the readme FAQ.
 */
class MessagesTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
	}

	private function product( string $name = 'Box of nails' ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( '10' );
		$product->save();
		return $product;
	}

	/**
	 * A context: a product named $name and the numbers.
	 *
	 * @param array<string, int|null> $numbers The code's numbers.
	 * @param string                  $name    The product's name.
	 */
	private function ctx( array $numbers, string $name = 'Box of nails' ): array {
		return array( 'product' => $this->product( $name ) ) + $numbers;
	}

	private function limits( int $min, ?int $max, int $step ): array {
		return array(
			'min'       => $min,
			'max'       => $max,
			'step'      => $step,
			'only_left' => null,
		);
	}

	/**
	 * Each code with the FAQ's example numbers; the readme must show every one.
	 *
	 * @return array<string, array{0: string, 1: array<string, int|null>}>
	 */
	private function faq_examples(): array {
		return array(
			'minimum'              => array( 'minimum', array( 'min' => 6 ) ),
			'maximum'              => array( 'maximum', array( 'max' => 50 ) ),
			'maximum_in_cart'      => array(
				'maximum_in_cart',
				array(
					'max'       => 50,
					'in_cart'   => 40,
					'remaining' => 10,
				),
			),
			'maximum_in_cart_full' => array(
				'maximum_in_cart',
				array(
					'max'       => 50,
					'in_cart'   => 50,
					'remaining' => 0,
				),
			),
			'step'                 => array(
				'step',
				array(
					'step'  => 6,
					'below' => 6,
					'above' => 12,
				),
			),
			'step_one'             => array(
				'step',
				array(
					'step'  => 6,
					'below' => null,
					'above' => 6,
				),
			),
			'only_left'            => array( 'only_left', array( 'count' => 4 ) ),
			'only_left_one'        => array( 'only_left', array( 'count' => 1 ) ),
		);
	}

	public function test_minimum_is_specs_exact_words() {
		$text = Messages::text( 'minimum', $this->ctx( array( 'min' => 6 ) ) );
		$this->assertSame( 'Box of nails has a minimum of 6. Please choose 6 or more.', $text );
	}

	public function test_maximum() {
		$text = Messages::text( 'maximum', $this->ctx( array( 'max' => 50 ) ) );
		$this->assertSame( 'Box of nails has a maximum of 50. Please choose 50 or fewer.', $text );
	}

	public function test_step_names_both_nearest_quantities() {
		$context = array(
			'product' => $this->product(),
			'step'    => 6,
			'below'   => 6,
			'above'   => 12,
		);
		$this->assertSame( 'Box of nails is sold in multiples of 6. Please choose 6 or 12.', Messages::text( 'step', $context ) );
	}

	public function test_step_names_the_one_that_exists() {
		$context = array(
			'product' => $this->product(),
			'step'    => 6,
			'below'   => null,
			'above'   => 12,
		);
		$this->assertSame( 'Box of nails is sold in multiples of 6. Please choose 12.', Messages::text( 'step', $context ) );
		$context['below'] = 6;
		$context['above'] = null;
		$this->assertSame( 'Box of nails is sold in multiples of 6. Please choose 6.', Messages::text( 'step', $context ) );
	}

	public function test_maximum_in_cart_says_how_many_more() {
		$context = array(
			'product'   => $this->product(),
			'max'       => 50,
			'in_cart'   => 40,
			'remaining' => 10,
		);
		$this->assertSame(
			'Box of nails has a maximum of 50 and your cart already has 40. You can add 10 more.',
			Messages::text( 'maximum_in_cart', $context )
		);
	}

	public function test_maximum_in_cart_with_none_remaining() {
		$context = array(
			'product'   => $this->product(),
			'max'       => 50,
			'in_cart'   => 50,
			'remaining' => 0,
		);

		$text = Messages::text( 'maximum_in_cart', $context );
		$this->assertStringEndsWith( 'so no more can be added.', $text );
		$this->assertSame( 'Box of nails has a maximum of 50 and your cart already has 50, so no more can be added.', $text );
	}

	public function test_only_left_singular_and_plural() {
		$this->assertSame( 'Only 1 left', Messages::text( 'only_left', array( 'count' => 1 ) ) );
		$this->assertSame( 'Only 4 left', Messages::text( 'only_left', array( 'count' => 4 ) ) );
	}

	public function test_numbers_are_formatted_for_the_locale() {
		$text = Messages::text( 'minimum', $this->ctx( array( 'min' => 1200 ) ) );
		$this->assertSame( 'Box of nails has a minimum of 1,200. Please choose 1,200 or more.', $text );
	}

	public function test_for_quantity_picks_the_code() {
		$product = $this->product();
		$this->assertSame(
			'Box of nails has a minimum of 6. Please choose 6 or more.',
			Messages::for_quantity( $product, $this->limits( 6, null, 1 ), 4 )
		);
		$this->assertSame(
			'Box of nails is sold in multiples of 6. Please choose 6 or 12.',
			Messages::for_quantity( $product, $this->limits( 6, null, 6 ), 8 )
		);
		$this->assertSame(
			'Box of nails has a maximum of 50 and your cart already has 40. You can add 10 more.',
			Messages::for_quantity( $product, $this->limits( 1, 50, 1 ), 60, 40 )
		);
		$this->assertSame(
			'Box of nails has a maximum of 50. Please choose 50 or fewer.',
			Messages::for_quantity( $product, $this->limits( 1, 50, 1 ), 55 )
		);
		$this->assertSame( '', Messages::for_quantity( $product, $this->limits( 6, null, 6 ), 12 ) );
	}

	public function test_for_quantity_never_gives_a_negative_remaining() {
		$text = Messages::for_quantity( $this->product(), $this->limits( 1, 50, 1 ), 70, 60 );
		$this->assertSame( 'Box of nails has a maximum of 50 and your cart already has 60, so no more can be added.', $text );
	}

	public function test_cart_max_says_how_many_more_fit() {
		$this->assertSame(
			'Your cart can hold 20 items; you can add 2 more.',
			Messages::text(
				'cart_max',
				array(
					'max'       => 20,
					'remaining' => 2,
				)
			)
		);
		$this->assertSame(
			'Your cart can hold 1 item; you can add 1 more.',
			Messages::text(
				'cart_max',
				array(
					'max'       => 1,
					'remaining' => 1,
				)
			)
		);
	}

	public function test_cart_max_with_no_room_says_the_cart_is_full() {
		$this->assertSame(
			'Your cart can hold 20 items and is full.',
			Messages::text(
				'cart_max',
				array(
					'max'       => 20,
					'remaining' => 0,
				)
			)
		);
		$this->assertSame(
			'Your cart can hold 1 item and is full.',
			Messages::text(
				'cart_max',
				array(
					'max'       => 1,
					'remaining' => 0,
				)
			)
		);
	}

	public function test_cart_min_says_how_many_more_are_needed() {
		$this->assertSame(
			'Your cart needs at least 12 items; add 4 more.',
			Messages::text(
				'cart_min',
				array(
					'min'     => 12,
					'missing' => 4,
				)
			)
		);
		$this->assertSame(
			'Your cart needs at least 1 item; add 1 more.',
			Messages::text(
				'cart_min',
				array(
					'min'     => 1,
					'missing' => 1,
				)
			)
		);
	}

	/**
	 * The category_max text.
	 *
	 * @param string $name      The category name.
	 * @param int    $max       The total maximum.
	 * @param int    $remaining How many more fit.
	 */
	private function category_max( string $name, int $max, int $remaining ): string {
		$context              = array( 'category' => $name );
		$context['max']       = $max;
		$context['remaining'] = $remaining;
		return Messages::text( 'category_max', $context );
	}

	/**
	 * The category_min text.
	 *
	 * @param string $name    The category name.
	 * @param int    $missing How many more are needed.
	 */
	private function category_min( string $name, int $missing ): string {
		$context            = array( 'category' => $name );
		$context['missing'] = $missing;
		return Messages::text( 'category_min', $context );
	}

	public function test_category_max_names_the_category_and_how_many_more_fit() {
		$this->assertSame( 'Screws can hold 10 items in your cart; you can add 4 more.', $this->category_max( 'Screws', 10, 4 ) );
		$this->assertSame( 'Screws can hold 1 item in your cart; you can add 1 more.', $this->category_max( 'Screws', 1, 1 ) );
	}

	public function test_category_max_with_no_room_says_the_category_is_full() {
		$this->assertSame( 'Screws can hold 10 items in your cart and is full.', $this->category_max( 'Screws', 10, 0 ) );
		$this->assertSame( 'Screws can hold 1 item in your cart and is full.', $this->category_max( 'Screws', 1, 0 ) );
	}

	public function test_category_min_says_how_many_more_from_the_category() {
		$this->assertSame( 'Add 4 more from Screws.', $this->category_min( 'Screws', 4 ) );
		$this->assertSame( 'Add 1 more from Screws.', $this->category_min( 'Screws', 1 ) );
		$this->assertSame( 'Add 1 more from Nuts.', $this->category_min( '<b>Nuts</b>', 1 ) );
	}

	public function test_the_category_texts_pass_through_the_filter_with_their_codes() {
		$codes  = array();
		$filter = function ( $text, $code ) use ( &$codes ) {
			$codes[] = $code;
			return $text;
		};
		add_filter( 'perfqr_message', $filter, 10, 2 );
		$this->category_max( 'Screws', 10, 4 );
		$this->category_min( 'Screws', 4 );
		remove_filter( 'perfqr_message', $filter, 10 );
		$this->assertSame( array( 'category_max', 'category_min' ), $codes );
	}

	public function test_the_cart_texts_pass_through_the_filter_with_their_codes() {
		$codes    = array();
		$callback = function ( $text, $code ) use ( &$codes ) {
			$codes[] = $code;
			return $text;
		};
		add_filter( 'perfqr_message', $callback, 10, 2 );
		Messages::text(
			'cart_max',
			array(
				'max'       => 20,
				'remaining' => 2,
			)
		);
		Messages::text(
			'cart_max',
			array(
				'max'       => 20,
				'remaining' => 0,
			)
		);
		Messages::text(
			'cart_min',
			array(
				'min'     => 12,
				'missing' => 4,
			)
		);
		remove_filter( 'perfqr_message', $callback, 10 );

		$this->assertSame( array( 'cart_max', 'cart_max', 'cart_min' ), $codes );
	}

	public function test_cart_numbers_are_formatted_for_the_locale() {
		$this->assertSame(
			'Your cart can hold 2,000 items; you can add 1,500 more.',
			Messages::text(
				'cart_max',
				array(
					'max'       => 2000,
					'remaining' => 1500,
				)
			)
		);
	}

	public function test_filter_receives_text_code_and_context_and_replaces_the_text() {
		$seen     = array();
		$callback = function ( $text, $code, $context ) use ( &$seen ) {
			$seen = array( $text, $code, $context );
			return 'Custom';
		};
		add_filter( 'perfqr_message', $callback, 10, 3 );
		$context = $this->ctx( array( 'min' => 6 ) );
		$text    = Messages::text( 'minimum', $context );
		remove_filter( 'perfqr_message', $callback, 10 );

		$this->assertSame( 'Custom', $text );
		$this->assertSame( 'Box of nails has a minimum of 6. Please choose 6 or more.', $seen[0] );
		$this->assertSame( 'minimum', $seen[1] );
		$this->assertSame( $context, $seen[2] );
	}

	public function test_a_filter_returning_a_non_string_is_ignored() {
		$callback = fn() => array( 'not a string' );
		add_filter( 'perfqr_message', $callback );

		$text = Messages::text( 'minimum', $this->ctx( array( 'min' => 6 ) ) );
		remove_filter( 'perfqr_message', $callback );
		$this->assertSame( 'Box of nails has a minimum of 6. Please choose 6 or more.', $text );
	}

	public function test_product_name_tags_are_stripped() {
		$text = Messages::text( 'minimum', $this->ctx( array( 'min' => 6 ), '<b>Nails</b>' ) );
		$this->assertStringNotContainsString( '<', $text );
		$this->assertSame( 'Nails has a minimum of 6. Please choose 6 or more.', $text );
	}

	public function test_unknown_code_gives_empty_text() {
		$this->assertSame( '', Messages::text( 'nope', array( 'product' => $this->product() ) ) );
	}

	public function test_every_text_appears_in_the_readme_faq() {
		$readme  = (string) file_get_contents( PERFQR_DIR . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$product = $this->product();
		foreach ( $this->faq_examples() as $name => list( $code, $numbers ) ) {
			$text = Messages::text( $code, array( 'product' => $product ) + $numbers );
			$this->assertNotSame( '', $text, $name );
			$this->assertStringContainsString( $text, $readme, $name );
		}
		$this->assertStringContainsString( 'perfqr_message', $readme );
	}
}
