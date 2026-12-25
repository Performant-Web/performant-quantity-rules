<?php
/**
 * Activation, deactivation and the WooCommerce notice (SPEC §14, CORE C1, C12).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules;

/**
 * Nothing is stored or scheduled on activation: rules are blank until set. Deactivation keeps all data
 * (SPEC §9, §14).
 */
final class Lifecycle {

	/**
	 * Activation. Stores nothing, schedules nothing and makes no request. Nothing is per site, so network
	 * activation needs no loop over the sites (SPEC §11).
	 *
	 * @param bool $network_wide Whether the plugin was network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
	}

	/**
	 * Deactivation. Deletes nothing: the plugin stops loading, so its rules stop being enforced (SPEC §14).
	 *
	 * @return void
	 */
	public static function deactivate() {
	}

	/**
	 * Show the WooCommerce requirement on the Plugins screen only, when WooCommerce is missing or too old.
	 *
	 * @param string|null|false $wc_version WooCommerce version, null when not loaded. False (the default, as
	 *                                      admin_notices calls it) reads the running version.
	 * @return void
	 */
	public static function render_woocommerce_notice( $wc_version = false ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		if ( false === $wc_version ) {
			$wc_version = Requirements::woocommerce_version();
		}
		foreach ( Requirements::unmet_woocommerce( $wc_version ) as $message ) {
			printf( '<div class="notice notice-error" data-perfqr-notice><p>%s</p></div>', esc_html( $message ) );
		}
	}
}
