<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\QuantityRules
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-quantity-rules-for-woocommerce/performant-quantity-rules-for-woocommerce.php' );

// WooCommerce is not a Composer dependency, so PHPStan has no WC_Product. This stub gives it the three
// methods Rules\Store calls; at runtime the real class is loaded and this block does nothing.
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
	}
}
