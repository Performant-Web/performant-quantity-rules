<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\QuantityRules
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-quantity-rules-for-woocommerce/performant-quantity-rules-for-woocommerce.php' );

// WooCommerce is not a Composer dependency, so PHPStan has no WC_Product. This stub gives it the three
// methods Rules\Store, Rules\Resolver and Rules\StockLimit call; at runtime the real class is loaded and this block does nothing.
if ( ! class_exists( 'WC_Product' ) ) {
	/**
	 * Stub for analysis only.
	 */
	class WC_Product {

		/**
		 * Stub.
		 *
		 * @param string $key Meta key.
		 * @param bool   $single Whether to return one value.
		 * @return mixed
		 */
		public function get_meta( string $key = '', bool $single = true ): mixed {
			return '';
		}

		/**
		 * Stub.
		 *
		 * @param string $key Meta key.
		 * @param mixed  $value Meta value.
		 */
		public function update_meta_data( string $key, mixed $value ): void {
		}

		/**
		 * Stub.
		 *
		 * @param string $key Meta key.
		 */
		public function delete_meta_data( string $key ): void {
		}

		/**
		 * Stub.

		 * @return int
		 */
		public function get_id(): int {
			return 0;
		}

		/**
		 * Stub.

		 * @return int
		 */
		public function get_parent_id(): int {
			return 0;
		}

		/**
		 * Stub.
		 *
		 * @param string $type Type.
		 * @return bool
		 */
		public function is_type( string $type ): bool {
			return false;
		}

		/**
		 * Stub.

		 * @return array
		 */
		public function get_category_ids(): array {
			return array();
		}

		/**
		 * Stub.
		 *
		 * @return bool
		 */
		public function is_sold_individually(): bool {
			return false;
		}

		/**
		 * Stub.
		 *
		 * @return int
		 */
		public function get_max_purchase_quantity(): int {
			return -1;
		}

		/**
		 * Stub.
		 *
		 * @return bool
		 */
		public function managing_stock(): bool {
			return false;
		}

		/**
		 * Stub.
		 *
		 * @return bool
		 */
		public function backorders_allowed(): bool {
			return false;
		}

		/**
		 * Stub.
		 *
		 * @return int|null
		 */
		public function get_stock_quantity(): ?int {
			return null;
		}

		/**
		 * Stub.
		 *
		 * @return string
		 */
		public function get_name(): string {
			return '';
		}

		/**
		 * Stub.
		 *
		 * @return int[]
		 */
		public function get_children(): array {
			return array();
		}
	}
}

if ( ! function_exists( 'wc_get_product' ) ) {
	/**
	 * Stub for analysis only.
	 *
	 * @param mixed $the_product Product id.
	 * @return WC_Product|false
	 */
	function wc_get_product( $the_product = false ) {
		return false;
	}
}

// WooCommerce pieces the admin fields call; stubs for analysis only.
if ( ! function_exists( 'woocommerce_wp_text_input' ) ) {
	/**
	 * Stub.
	 *
	 * @param array<string, mixed> $field Field arguments.
	 */
	function woocommerce_wp_text_input( array $field ): void {
	}
}
if ( ! class_exists( 'WC_Admin_Meta_Boxes' ) ) {
	/**
	 * Stub.
	 */
	class WC_Admin_Meta_Boxes {

		/**
		 * Stub.
		 *
		 * @param string $text The message.
		 */
		public static function add_error( string $text ): void {
		}
	}
}
if ( ! class_exists( 'WC_Product_Variation' ) ) {
	/**
	 * Stub.
	 */
	class WC_Product_Variation extends WC_Product {
	}
}

// What Storefront\AddToCart calls; stubs for analysis only.
if ( ! function_exists( 'wc_add_notice' ) ) {
	/**
	 * Stub.
	 *
	 * @param string $message The notice.
	 * @param string $type    The type.
	 */
	function wc_add_notice( string $message, string $type = 'success' ): void {
	}
}
if ( ! function_exists( 'wc_get_notices' ) ) {
	/**
	 * Stub.
	 *
	 * @param string $type The notice type.
	 * @return array<int, array{notice: string}>
	 */
	function wc_get_notices( string $type = '' ): array {
		return array();
	}
}
if ( ! class_exists( 'WC_Cart' ) ) {
	/**
	 * Stub.
	 */
	class WC_Cart {

		/**
		 * Stub.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public function get_cart(): array {
			return array();
		}
	}
}
if ( ! class_exists( 'WooCommerce' ) ) {
	/**
	 * Stub.
	 */
	class WooCommerce {

		/**
		 * The cart; null before it loads.
		 *
		 * @var WC_Cart|null
		 */
		public $cart = null;
	}
}
if ( ! function_exists( 'WC' ) ) {
	/**
	 * Stub.
	 */
	function WC(): WooCommerce {
		return new WooCommerce();
	}
}
