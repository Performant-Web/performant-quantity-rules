<?php
/**
 * The rule's minimum, maximum and step in the Store API, and its refusals (SPEC §9 component 10, F5, F6).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Blocks;

use Performant\QuantityRules\Messages;
use Performant\QuantityRules\Rules\Resolver;
use Performant\QuantityRules\Rules\StockLimit;
use Performant\QuantityRules\Rules\Store;
use Performant\QuantityRules\Storefront\AddToCart;

/**
 * Fills WooCommerce's Store API quantity filters, which the Cart block and any headless frontend read.
 * Signature of each: ( $value, WC_Product $product, array|null $cart_item ), from QuantityLimits.php.
 * The stricter value wins when another plugin also filters (SPEC §11), as Storefront\InputArgs does.
 */
final class StoreApiLimits {

	/**
	 * Add the hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_store_api_product_quantity_minimum', array( self::class, 'minimum' ), 20, 3 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( self::class, 'maximum' ), 20, 2 );
		add_filter( 'woocommerce_store_api_product_quantity_multiple_of', array( self::class, 'multiple_of' ), 20, 2 );
		// Signature from QuantityLimits.php: ( true $valid, int|float $quantity, WC_Product $product, array $cart_item ).
		add_filter( 'woocommerce_store_api_cart_item_quantity_validation', array( self::class, 'validate_quantity' ), 20, 4 );
		add_filter( 'rest_request_before_callbacks', array( self::class, 'preflight' ), 10, 3 );
	}

	/**
	 * Refuse a line whose total breaks the rule, with our text and code (Must never 1, 2). Runs only when
	 * WooCommerce's own limits (which already hold our min, max and step) have not refused first.
	 *
	 * @param mixed $valid     True so far.
	 * @param mixed $quantity  The new quantity.
	 * @param mixed $product   The product.
	 * @param mixed $cart_item The cart line.
	 * @return mixed
	 */
	public static function validate_quantity( $valid, $quantity = 0, $product = null, $cart_item = array() ) {
		// A quantity of 0 or less removes the line, which buys nothing, so WooCommerce answers it as it would without us.
		if ( is_wp_error( $valid ) || (int) $quantity <= 0 || ! $product instanceof \WC_Product || ! is_array( $cart_item ) ) {
			return $valid;
		}
		$others = AddToCart::in_cart( (int) ( $cart_item['product_id'] ?? 0 ), (int) ( $cart_item['variation_id'] ?? 0 ), (string) ( $cart_item['key'] ?? '' ) );
		return self::error( $product, (int) $quantity + $others, $others ) ?? $valid;
	}

	/**
	 * Answer a bad add-item or update-item request with our refusal before WooCommerce's generic one; the cart is untouched.
	 *
	 * @param mixed $response The response so far.
	 * @param mixed $handler  The route handler.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	public static function preflight( $response, $handler = null, $request = null ) {
		unset( $handler );
		if ( ! $request instanceof \WP_REST_Request || 'POST' !== $request->get_method() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $response;
		}
		$route = $request->get_route();
		if ( 1 !== preg_match( '#^/wc/store/(?:v\d+/)?cart/(add-item|update-item)$#', $route, $match ) ) {
			return $response;
		}
		// A quantity of 0 or less removes the line, which buys nothing, so WooCommerce answers it as it would without us.
		if ( null === $request->get_param( 'quantity' ) || (int) $request->get_param( 'quantity' ) <= 0 ) {
			return $response;
		}
		$except = '';
		if ( 'update-item' === $match[1] ) {
			$key  = (string) $request->get_param( 'key' );
			$line = WC()->cart->get_cart()[ $key ] ?? array();
			if ( empty( $line['data'] ) ) {
				return $response;
			}
			$product = $line['data'];
			$others  = AddToCart::in_cart( (int) ( $line['product_id'] ?? 0 ), (int) ( $line['variation_id'] ?? 0 ), $key );
			$total   = (int) $request->get_param( 'quantity' ) + $others;
			$except  = $key;
		} else {
			$product = wc_get_product( (int) $request->get_param( 'id' ) );
			if ( ! $product instanceof \WC_Product || $product->is_type( 'variable' ) ) {
				return $response;
			}
			$parent = $product->get_parent_id();
			$others = AddToCart::in_cart( $parent > 0 ? $parent : $product->get_id(), $parent > 0 ? $product->get_id() : 0 );
			$total  = (int) $request->get_param( 'quantity' ) + $others;
		}
		if ( ! $product instanceof \WC_Product ) {
			return $response;
		}
		// The product's own rule first, then the cart and category maximums; a minimum never refuses (F11, F12).
		$error = self::error( $product, $total, $others );
		if ( null === $error ) {
			$detail = AddToCart::total_refusal_detail( $product, (int) $request->get_param( 'quantity' ), $except );
			$error  = null === $detail ? null : new \WP_Error( 'perfqr_' . $detail['code'], $detail['text'], array( 'status' => 400 ) );
		}
		return $error ?? $response;
	}

	/**
	 * The refusal as a WP_Error with a `perfqr_` code, or null when the quantity is allowed.
	 *
	 * @param \WC_Product $product The product.
	 * @param int         $total   The line's total quantity, counting other lines of the same product.
	 * @param int         $others  Units on other lines of the same product.
	 */
	private static function error( \WC_Product $product, int $total, int $others ): ?\WP_Error {
		$refusal = Messages::refusal( $product, StockLimit::limits( $product ), $total, $others );
		return null === $refusal ? null : new \WP_Error( 'perfqr_' . $refusal['code'], $refusal['text'], array( 'status' => 400 ) );
	}

	/**
	 * The higher minimum; on a cart line never above what the line holds, so a broken line is flagged, not changed.
	 *
	 * @param mixed $value     The value so far.
	 * @param mixed $product   The product.
	 * @param mixed $cart_item The cart item, or null.
	 * @return mixed
	 */
	public static function minimum( $value, $product, $cart_item = null ) {
		$limits = self::limits( $product );
		if ( null === $limits || ! is_numeric( $value ) ) {
			return $value;
		}
		$min = max( (int) $value, $limits['min'] );
		if ( is_array( $cart_item ) && isset( $cart_item['quantity'] ) && (int) $cart_item['quantity'] > 0 ) {
			$min = min( $min, (int) $cart_item['quantity'] );
		}
		return $min;
	}

	/**
	 * The lower maximum, when the rule sets one.
	 *
	 * @param mixed $value   The value so far.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	public static function maximum( $value, $product ) {
		$limits = self::limits( $product );
		if ( null === $limits || null === $limits['max'] || ! is_numeric( $value ) ) {
			return $value;
		}
		return min( (int) $value, $limits['max'] );
	}

	/**
	 * The step; the least common multiple when another plugin has a different one.
	 *
	 * @param mixed $value   The value so far.
	 * @param mixed $product The product.
	 * @return mixed
	 */
	public static function multiple_of( $value, $product ) {
		$limits = self::limits( $product );
		if ( null === $limits || $limits['step'] <= 1 || ! is_numeric( $value ) ) {
			return $value;
		}
		$theirs = (int) $value;
		$ours   = $limits['step'];
		if ( $theirs <= 1 || $theirs === $ours ) {
			return $ours;
		}
		$gcd = self::gcd( $ours, $theirs );
		return min( Store::MAX_VALUE, intdiv( $ours, $gcd ) * $theirs );
	}

	/**
	 * The limits, or null when there is no rule and stock does not override (then nothing is touched).
	 *
	 * @param mixed $product The product.
	 * @return array{min: int, max: int|null, step: int, only_left: int|null}|null
	 */
	private static function limits( $product ): ?array {
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}
		$rules  = Resolver::rules( $product );
		$limits = StockLimit::limits( $product );
		if ( null === $rules['min'] && null === $rules['max'] && null === $rules['step'] && null === $limits['only_left'] ) {
			return null;
		}
		return $limits;
	}

	/**
	 * Greatest common divisor.
	 *
	 * @param int $a First.
	 * @param int $b Second.
	 */
	private static function gcd( int $a, int $b ): int {
		while ( 0 !== $b ) {
			$t = $b;
			$b = $a % $b;
			$a = $t;
		}
		return $a;
	}
}
