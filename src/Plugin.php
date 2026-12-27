<?php
/**
 * Plugin entry point.
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		// Without a usable WooCommerce the plugin shows one notice and wires nothing else (SPEC §14).
		if ( Requirements::unmet_woocommerce( Requirements::woocommerce_version() ) ) {
			add_action( 'admin_notices', array( Lifecycle::class, 'render_woocommerce_notice' ) );
			return;
		}

		require_once __DIR__ . '/functions.php';

		Rules\Resolver::register();
		Rules\TotalLimits::register();
		Storefront\InputArgs::register();
		Storefront\AddToCart::register();
		Storefront\CartCheck::register();
		Blocks\StoreApiLimits::register();

		if ( ! is_admin() ) {
			Storefront\FieldFixer::register();
		}

		if ( is_admin() ) {
			Admin\ProductFields::register();
			Admin\CategoryFields::register();
			Admin\RoleFields::register();
			Admin\RuleChecker::register();
			Admin\TotalFields::register();
			Lifecycle::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfqr_loaded' );
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFQR_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFQR_FILE, true );
		}
	}
}
