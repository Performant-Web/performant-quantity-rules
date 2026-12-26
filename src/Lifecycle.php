<?php
/**
 * Activation, deactivation, the WooCommerce notice and the Site Health diagnostics (SPEC §14, CORE C1, C8, C12).
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules;

/**
 * Nothing is stored or scheduled on activation: rules are blank until set. Deactivation keeps all data
 * (SPEC §9, §14).
 */
final class Lifecycle {

	private const SECTION = 'performant-quantity-rules';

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

	/**
	 * Hook the Site Health Info section. Called from Plugin::boot() in the admin, after the WooCommerce gate.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'debug_information', array( self::class, 'debug_information' ) );
	}

	/**
	 * Add our section to Tools > Site Health > Info, which WordPress's "Copy site info" button copies.
	 * Counts and versions only: no names, ids or URLs, so the copied text is safe to paste to support (SPEC F8).
	 *
	 * @param array<string, mixed> $info The sections WordPress has built so far.
	 * @return array<string, mixed>
	 */
	public static function debug_information( array $info ): array {
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Quantity Rules', 'performant-quantity-rules-for-woocommerce' ),
			'fields' => self::diagnostic_fields(),
		);
		return $info;
	}

	/**
	 * The plain-text fields of the Info section.
	 *
	 * @return array<string, array{label: string, value: string}>
	 */
	private static function diagnostic_fields(): array {
		$theme  = wp_get_theme();
		$fields = array(
			'plugin_version'      => array(
				'label' => __( 'Plugin version', 'performant-quantity-rules-for-woocommerce' ),
				'value' => PERFQR_VERSION,
			),
			'woocommerce_version' => array(
				'label' => __( 'WooCommerce version', 'performant-quantity-rules-for-woocommerce' ),
				'value' => (string) ( Requirements::woocommerce_version() ?? __( 'Not loaded', 'performant-quantity-rules-for-woocommerce' ) ),
			),
			'theme'               => array(
				'label' => __( 'Active theme', 'performant-quantity-rules-for-woocommerce' ),
				'value' => self::theme_text( $theme ),
			),
		);
		$parent = $theme->parent();
		if ( $parent ) {
			$fields['parent_theme'] = array(
				'label' => __( 'Parent theme', 'performant-quantity-rules-for-woocommerce' ),
				'value' => self::theme_text( $parent ),
			);
		}
		return $fields + self::rule_count_fields();
	}

	/**
	 * The rule counts, the unmeetable count and the keep-data answer.
	 *
	 * @return array<string, array{label: string, value: string}>
	 */
	private static function rule_count_fields(): array {
		list( $found, $capped ) = Admin\RuleChecker::scan();
		$unmeetable             = $capped ? __( '500 or more', 'performant-quantity-rules-for-woocommerce' ) : (string) count( $found );
		$keep                   = 'yes' === get_option( 'perfqr_keep_data' ) ? __( 'Yes', 'performant-quantity-rules-for-woocommerce' ) : __( 'No', 'performant-quantity-rules-for-woocommerce' );

		return array(
			'products_with_rule'   => array(
				'label' => __( 'Products with a rule', 'performant-quantity-rules-for-woocommerce' ),
				'value' => (string) self::count_with_rule( 'product' ),
			),
			'variations_with_rule' => array(
				'label' => __( 'Variations with a rule', 'performant-quantity-rules-for-woocommerce' ),
				'value' => (string) self::count_with_rule( 'product_variation' ),
			),
			'categories_with_rule' => array(
				'label' => __( 'Categories with a rule', 'performant-quantity-rules-for-woocommerce' ),
				'value' => (string) self::count_with_rule( 'product_cat' ),
			),
			'unmeetable_rules'     => array(
				'label' => __( 'Rules that cannot be met', 'performant-quantity-rules-for-woocommerce' ),
				'value' => $unmeetable,
			),
			'keep_data'            => array(
				'label' => __( 'Keep data on uninstall', 'performant-quantity-rules-for-woocommerce' ),
				'value' => $keep,
			),
		);
	}

	/**
	 * Distinct products, variations or categories with any rule value set. Counts only: no names or ids leave here.
	 *
	 * @param string $type 'product' or 'product_variation' for posts, 'product_cat' for terms.
	 * @return int
	 */
	private static function count_with_rule( string $type ): int {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A one-off count on the Info tab.
		if ( 'product_cat' === $type ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT tm.term_id) FROM {$wpdb->termmeta} AS tm INNER JOIN {$wpdb->term_taxonomy} AS tt ON tt.term_id = tm.term_id WHERE tt.taxonomy = %s AND tm.meta_key IN (%s, %s, %s) AND tm.meta_value <> ''", 'product_cat', 'perfqr_min', 'perfqr_max', 'perfqr_step' ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} AS pm INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id WHERE p.post_type = %s AND pm.meta_key IN (%s, %s, %s) AND pm.meta_value <> ''", $type, '_perfqr_min', '_perfqr_max', '_perfqr_step' ) );
		// phpcs:enable
	}

	/**
	 * A theme's name and version, as one line.
	 *
	 * @param \WP_Theme $theme The theme.
	 * @return string
	 */
	private static function theme_text( \WP_Theme $theme ): string {
		return trim( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) );
	}
}
