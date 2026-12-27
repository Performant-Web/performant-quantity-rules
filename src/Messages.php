<?php
/**
 * The texts a shopper sees: refusals and "Only N left" (SPEC §9 component 11, F4, F9, Must never 2).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules;

use Performant\QuantityRules\Rules\StockLimit;

/**
 * Builds each text from a code and its numbers. Returns plain text: every caller escapes for its output.
 * No hooks of its own; the text passes through the perfqr_message filter.
 */
final class Messages {

	/**
	 * The text for a code.
	 *
	 * @param string               $code    minimum, maximum, maximum_in_cart, step, only_left, cart_max, cart_min,
	 *                                      category_max or category_min.
	 * @param array<string, mixed> $context product (\WC_Product) and the integers the code needs; the cart codes
	 *                                      need no product: cart_max takes max and remaining, cart_min min and missing;
	 *                                      category_max takes category (its name), max and remaining, category_min
	 *                                      category and missing.
	 * @return string Plain text, or '' for an unknown code.
	 */
	public static function text( string $code, array $context ): string {
		$text = self::build( $code, $context );
		if ( '' === $text ) {
			return '';
		}
		$filtered = apply_filters( 'perfqr_message', $text, $code, $context );
		return is_string( $filtered ) ? $filtered : $text;
	}

	/**
	 * The refusal for a cart line's total quantity, or '' when the quantity is allowed.
	 * One decision point, so add to cart, the classic cart and the blocks word a refusal the same way.
	 *
	 * @param \WC_Product                                                    $product  The product or variation.
	 * @param array{min: int, max: int|null, step: int, only_left: int|null} $limits   From StockLimit.
	 * @param int                                                            $quantity The line's total.
	 * @param int                                                            $in_cart  Units already in the cart.
	 */
	public static function for_quantity( \WC_Product $product, array $limits, int $quantity, int $in_cart = 0 ): string {
		$refusal = self::refusal( $product, $limits, $quantity, $in_cart );
		return null === $refusal ? '' : $refusal['text'];
	}

	/**
	 * The refusal with its code (minimum, maximum, maximum_in_cart or step), or null when the quantity is allowed.
	 * The Store API sends the code as `perfqr_<code>` so a headless frontend can tell our refusals apart.
	 *
	 * @param \WC_Product                                                    $product  The product or variation.
	 * @param array{min: int, max: int|null, step: int, only_left: int|null} $limits   From StockLimit.
	 * @param int                                                            $quantity The line's total.
	 * @param int                                                            $in_cart  Units already in the cart.
	 * @return array{code: string, text: string}|null
	 */
	public static function refusal( \WC_Product $product, array $limits, int $quantity, int $in_cart = 0 ): ?array {
		if ( StockLimit::allows( $limits, $quantity ) ) {
			return null;
		}
		$context = array( 'product' => $product );
		$max     = $limits['max'];
		if ( $quantity < $limits['min'] ) {
			$code = 'minimum';
			$more = array( 'min' => $limits['min'] );
		} elseif ( null !== $max && $quantity > $max && $in_cart > 0 ) {
			$code = 'maximum_in_cart';
			$more = array(
				'max'       => $max,
				'in_cart'   => $in_cart,
				'remaining' => max( 0, $max - $in_cart ),
			);
		} elseif ( null !== $max && $quantity > $max ) {
			$code = 'maximum';
			$more = array( 'max' => $max );
		} else {
			$code = 'step';
			$more = array( 'step' => $limits['step'] ) + StockLimit::nearest( $limits, $quantity );
		}
		$text = self::text( $code, $context + $more );
		return '' === $text ? null : array(
			'code' => $code,
			'text' => $text,
		);
	}

	/**
	 * The unfiltered text.
	 *
	 * @param string               $code    The code.
	 * @param array<string, mixed> $context The product and numbers.
	 */
	private static function build( string $code, array $context ): string {
		switch ( $code ) {
			case 'minimum':
				/* translators: 1: product name, 2: the minimum quantity. */
				return sprintf( __( '%1$s has a minimum of %2$s. Please choose %2$s or more.', 'performant-quantity-rules-for-woocommerce' ), self::name( $context ), self::number( $context, 'min' ) );
			case 'maximum':
				/* translators: 1: product name, 2: the maximum quantity. */
				return sprintf( __( '%1$s has a maximum of %2$s. Please choose %2$s or fewer.', 'performant-quantity-rules-for-woocommerce' ), self::name( $context ), self::number( $context, 'max' ) );
			case 'maximum_in_cart':
				return self::maximum_in_cart( $context );
			case 'step':
				return self::step( $context );
			case 'cart_max':
				return self::cart_max( $context );
			case 'cart_min':
				/* translators: 1: the cart minimum quantity, 2: how many more items are needed. */
				return sprintf( _n( 'Your cart needs at least %1$s item; add %2$s more.', 'Your cart needs at least %1$s items; add %2$s more.', (int) ( $context['min'] ?? 0 ), 'performant-quantity-rules-for-woocommerce' ), self::number( $context, 'min' ), self::number( $context, 'missing' ) );
			case 'category_max':
				return self::category_max( $context );
			case 'category_min':
				/* translators: 1: how many more items are needed, 2: the category name. */
				return sprintf( _n( 'Add %1$s more from %2$s.', 'Add %1$s more from %2$s.', (int) ( $context['missing'] ?? 0 ), 'performant-quantity-rules-for-woocommerce' ), self::number( $context, 'missing' ), self::category( $context ) );
			case 'only_left':
				$count = (int) ( $context['count'] ?? 0 );
				/* translators: %s: units left in stock. */
				return sprintf( _n( 'Only %s left', 'Only %s left', $count, 'performant-quantity-rules-for-woocommerce' ), number_format_i18n( $count ) );
		}
		return '';
	}

	/**
	 * The maximum, counting what the cart already holds.
	 *
	 * @param array<string, mixed> $context product, max, in_cart, remaining.
	 */
	private static function maximum_in_cart( array $context ): string {
		$name    = self::name( $context );
		$max     = self::number( $context, 'max' );
		$in_cart = self::number( $context, 'in_cart' );
		if ( (int) ( $context['remaining'] ?? 0 ) <= 0 ) {
			/* translators: 1: product name, 2: the maximum quantity, 3: quantity already in the cart. */
			return sprintf( __( '%1$s has a maximum of %2$s and your cart already has %3$s, so no more can be added.', 'performant-quantity-rules-for-woocommerce' ), $name, $max, $in_cart );
		}
		/* translators: 1: product name, 2: the maximum quantity, 3: quantity already in the cart, 4: how many more may be added. */
		return sprintf( __( '%1$s has a maximum of %2$s and your cart already has %3$s. You can add %4$s more.', 'performant-quantity-rules-for-woocommerce' ), $name, $max, $in_cart, self::number( $context, 'remaining' ) );
	}

	/**
	 * The cart maximum (F11): how many more items fit, or that the cart is full.
	 *
	 * @param array<string, mixed> $context max, remaining.
	 */
	private static function cart_max( array $context ): string {
		$max = (int) ( $context['max'] ?? 0 );
		if ( (int) ( $context['remaining'] ?? 0 ) <= 0 ) {
			/* translators: %s: the cart maximum quantity. */
			return sprintf( _n( 'Your cart can hold %s item and is full.', 'Your cart can hold %s items and is full.', $max, 'performant-quantity-rules-for-woocommerce' ), self::number( $context, 'max' ) );
		}
		/* translators: 1: the cart maximum quantity, 2: how many more items may be added. */
		return sprintf( _n( 'Your cart can hold %1$s item; you can add %2$s more.', 'Your cart can hold %1$s items; you can add %2$s more.', $max, 'performant-quantity-rules-for-woocommerce' ), self::number( $context, 'max' ), self::number( $context, 'remaining' ) );
	}

	/**
	 * A category's total maximum (F12): how many more items from it fit, or that it is full.
	 *
	 * @param array<string, mixed> $context category, max, remaining.
	 */
	private static function category_max( array $context ): string {
		$max  = (int) ( $context['max'] ?? 0 );
		$name = self::category( $context );
		if ( (int) ( $context['remaining'] ?? 0 ) <= 0 ) {
			/* translators: 1: the category name, 2: the category's total maximum quantity. */
			return sprintf( _n( '%1$s can hold %2$s item in your cart and is full.', '%1$s can hold %2$s items in your cart and is full.', $max, 'performant-quantity-rules-for-woocommerce' ), $name, self::number( $context, 'max' ) );
		}
		/* translators: 1: the category name, 2: the category's total maximum quantity, 3: how many more items may be added. */
		return sprintf( _n( '%1$s can hold %2$s item in your cart; you can add %3$s more.', '%1$s can hold %2$s items in your cart; you can add %3$s more.', $max, 'performant-quantity-rules-for-woocommerce' ), $name, self::number( $context, 'max' ), self::number( $context, 'remaining' ) );
	}

	/**
	 * The category's name from the context, as plain text.
	 *
	 * @param array<string, mixed> $context Holds category.
	 */
	private static function category( array $context ): string {
		return wp_strip_all_tags( is_scalar( $context['category'] ?? null ) ? (string) $context['category'] : '' );
	}

	/**
	 * The multiple, naming the nearest allowed quantities that exist.
	 *
	 * @param array<string, mixed> $context product, step, below and above (either may be null).
	 */
	private static function step( array $context ): string {
		$name = self::name( $context );
		$step = self::number( $context, 'step' );
		$near = array_values( array_filter( array( $context['below'] ?? null, $context['above'] ?? null ), 'is_int' ) );
		if ( isset( $near[0], $near[1] ) ) {
			/* translators: 1: product name, 2: the multiple, 3: nearest allowed quantity below, 4: nearest above. */
			return sprintf( __( '%1$s is sold in multiples of %2$s. Please choose %3$s or %4$s.', 'performant-quantity-rules-for-woocommerce' ), $name, $step, number_format_i18n( $near[0] ), number_format_i18n( $near[1] ) );
		}
		if ( isset( $near[0] ) ) {
			/* translators: 1: product name, 2: the multiple, 3: the nearest allowed quantity. */
			return sprintf( __( '%1$s is sold in multiples of %2$s. Please choose %3$s.', 'performant-quantity-rules-for-woocommerce' ), $name, $step, number_format_i18n( $near[0] ) );
		}
		/* translators: 1: product name, 2: the multiple. */
		return sprintf( __( '%1$s is sold in multiples of %2$s.', 'performant-quantity-rules-for-woocommerce' ), $name, $step );
	}

	/**
	 * The product's name as plain text; a variation's name includes its attributes (F6).
	 *
	 * @param array<string, mixed> $context Holds product.
	 */
	private static function name( array $context ): string {
		$product = $context['product'] ?? null;
		return $product instanceof \WC_Product ? wp_strip_all_tags( $product->get_name() ) : '';
	}

	/**
	 * A number from the context, formatted for the site's locale.
	 *
	 * @param array<string, mixed> $context The context.
	 * @param string               $key     The number's key.
	 */
	private static function number( array $context, string $key ): string {
		return number_format_i18n( (int) ( $context[ $key ] ?? 0 ) );
	}
}
