<?php
/**
 * F11 refusals on the save path: a user without manage_woocommerce, or a request without WooCommerce's nonce, changes
 * nothing (QUALITY §9 item 4). WooCommerce's settings save owns both checks; these tests prove our fields sit behind them.
 *
 * @package Performant\QuantityRules
 */

namespace Performant\QuantityRules\Tests;

use Performant\QuantityRules\Admin\TotalFields;
use Performant\QuantityRules\Lifecycle;
use Performant\QuantityRules\Rules\TotalLimits;
use WP_UnitTestCase;

/**
 * Covers Admin\TotalFields through WooCommerce's own save (WC_Admin_Settings::save), not the bare field callbacks.
 */
class CartLimitSettingsTest extends WP_UnitTestCase {

	private const MIN_ERROR = 'Cart minimum quantity must be a whole number from 1 to 999,999,999, or blank.';

	private const MAX_ERROR = 'Cart maximum quantity must be a whole number from 1 to 999,999,999, or blank.';

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_load_cart' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce.' );
		}
		require_once WC()->plugin_path() . '/includes/admin/class-wc-admin-settings.php';
		$this->set_errors( array() );
		TotalLimits::flush();
		update_option( 'perfqr_cart_min', '12', false );
		update_option( 'perfqr_cart_max', '20', false );
	}

	public function tear_down() {
		remove_filter( 'woocommerce_get_settings_products', array( Lifecycle::class, 'settings' ) );
		remove_filter( 'woocommerce_get_settings_products', array( TotalFields::class, 'settings' ), 11 );
		remove_filter( 'woocommerce_admin_settings_sanitize_option_perfqr_cart_min', array( TotalFields::class, 'sanitize_min' ) );
		remove_filter( 'woocommerce_admin_settings_sanitize_option_perfqr_cart_max', array( TotalFields::class, 'sanitize_max' ) );
		delete_option( 'perfqr_cart_min' );
		delete_option( 'perfqr_cart_max' );
		delete_option( 'perfqr_keep_data' );
		$_POST    = array();
		$_REQUEST = array();
		unset( $GLOBALS['current_tab'], $GLOBALS['current_section'] );
		$this->set_errors( array() );
		wp_set_current_user( 0 );
		TotalLimits::flush();
		parent::tear_down();
	}

	/**
	 * Save the General section as WooCommerce's settings page does: its save(), with the nonce in the request.
	 *
	 * @param int                   $user_id The user saving.
	 * @param array<string, string> $posted  The posted fields.
	 * @param bool                  $nonce   Whether to send WooCommerce's settings nonce.
	 */
	private function save_as( int $user_id, array $posted, bool $nonce = true ): void {
		Lifecycle::register();
		TotalFields::register();
		wp_set_current_user( $user_id );
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's globals.
		$GLOBALS['current_tab']     = 'products';
		$GLOBALS['current_section'] = '';
		// phpcs:enable
		\WC_Admin_Settings::get_settings_pages();

		$body = wp_slash( $posted + array( 'perfqr_keep_data' => 'no' ) );
		if ( $nonce ) {
			$body['_wpnonce'] = wp_create_nonce( 'woocommerce-settings' );
		}
		$_POST    = $body;
		$_REQUEST = $body;
		\WC_Admin_Settings::save();
	}

	/**
	 * Replace WooCommerce's pending settings errors.
	 *
	 * @param string[] $errors The errors.
	 */
	private function set_errors( array $errors ): void {
		$property = new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' );
		$property->setAccessible( true );
		$property->setValue( null, $errors );
	}

	/**
	 * WooCommerce's pending settings errors.
	 *
	 * @return string[]
	 */
	private function errors(): array {
		$property = new \ReflectionProperty( \WC_Admin_Settings::class, 'errors' );
		$property->setAccessible( true );
		return (array) $property->getValue();
	}

	/**
	 * An administrator with WooCommerce's shop capability, so the positive control really can save.
	 */
	private function shop_manager(): int {
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'manage_woocommerce' );
		return $user->ID;
	}

	/**
	 * The stored minimum and maximum, as the shopper's cart would read them.
	 *
	 * @return array{0: mixed, 1: mixed}
	 */
	private function stored(): array {
		return array( get_option( 'perfqr_cart_min' ), get_option( 'perfqr_cart_max' ) );
	}

	public function test_positive_control_a_capable_user_with_the_nonce_saves_new_values() {
		$this->save_as(
			$this->shop_manager(),
			array(
				'perfqr_cart_min' => '3',
				'perfqr_cart_max' => '30',
			)
		);

		$this->assertSame( array( '3', '30' ), $this->stored() );
	}

	public function test_a_user_without_manage_woocommerce_changes_nothing() {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
		$this->assertFalse( user_can( $subscriber, 'manage_woocommerce' ) );

		$this->expectException( \WPDieException::class );
		try {
			$this->save_as(
				$subscriber,
				array(
					'perfqr_cart_min' => '3',
					'perfqr_cart_max' => '30',
				)
			);
		} finally {
			$this->assertSame( array( '12', '20' ), $this->stored() );
		}
	}

	public function test_a_request_without_woocommerce_nonce_changes_nothing() {
		$this->expectException( \WPDieException::class );
		try {
			$this->save_as(
				$this->shop_manager(),
				array(
					'perfqr_cart_min' => '3',
					'perfqr_cart_max' => '30',
				),
				false
			);
		} finally {
			$this->assertSame( array( '12', '20' ), $this->stored() );
		}
	}

	/**
	 * Through the full save: a refused value keeps the earlier value of its field and says why.
	 *
	 * @dataProvider bad_values
	 *
	 * @param string $field   The field given the bad value.
	 * @param string $bad     The value.
	 * @param string $message The message WooCommerce shows.
	 */
	public function test_a_bad_value_keeps_the_stored_value_and_says_why( string $field, string $bad, string $message ) {
		$this->save_as(
			$this->shop_manager(),
			array(
				'perfqr_cart_min' => '12',
				'perfqr_cart_max' => '20',
				$field            => $bad,
			)
		);

		$this->assertSame( array( '12', '20' ), $this->stored() );
		$this->assertContains( $message, $this->errors() );
	}

	/**
	 * The bad values, each for one field, with the message WooCommerce shows.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function bad_values(): array {
		return array(
			'minimum negative'   => array( 'perfqr_cart_min', '-1', self::MIN_ERROR ),
			'minimum non-number' => array( 'perfqr_cart_min', 'many', self::MIN_ERROR ),
			'maximum zero'       => array( 'perfqr_cart_max', '0', self::MAX_ERROR ),
			'maximum non-number' => array( 'perfqr_cart_max', 'lots', self::MAX_ERROR ),
		);
	}

	public function test_a_maximum_below_the_minimum_keeps_both_stored_values() {
		$this->save_as(
			$this->shop_manager(),
			array(
				'perfqr_cart_min' => '12',
				'perfqr_cart_max' => '5',
			)
		);

		$this->assertSame( array( '12', '20' ), $this->stored() );
		$this->assertContains( 'Cart minimum quantity is higher than the cart maximum quantity.', $this->errors() );
	}
}
