<?php
/**
 * wp-admin: one menu item that opens the Slotwise app.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class SW_Admin {

	const SLUG = 'slotwise';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SLOTWISE_FILE ), array( __CLASS__, 'links' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'media' ) );
	}

	/**
	 * Admin URL at an app route.
	 *
	 * @param string $route Route, e.g. bookings/12.
	 * @return string
	 */
	public static function url( $route = '' ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return $route ? $url . '#/' . $route : $url;
	}

	/**
	 * Menu with shortcuts into the app.
	 */
	public static function menu() {
		add_menu_page( 'Slotwise', 'Slotwise', SW_Install::CAP, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-calendar-alt', 3 );
		$items = array(
			''         => __( 'Dashboard', 'slotwise' ),
			'calendar' => __( 'Calendar', 'slotwise' ),
			'bookings' => __( 'Bookings', 'slotwise' ),
			'services' => __( 'Services', 'slotwise' ),
			'staff'    => __( 'Staff', 'slotwise' ),
			'pricing'  => __( 'Pricing', 'slotwise' ),
			'settings' => __( 'Settings', 'slotwise' ),
		);
		foreach ( $items as $route => $label ) {
			add_submenu_page( self::SLUG, $label, $label, SW_Install::CAP, $route ? self::SLUG . '#/' . $route : self::SLUG, $route ? '__return_null' : array( __CLASS__, 'render' ) );
		}
	}

	/**
	 * Media library for image pickers on our screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function media( $hook ) {
		if ( 'toplevel_page_' . self::SLUG === $hook ) {
			wp_enqueue_media();
		}
	}

	/**
	 * The app.
	 */
	public static function render() {
		echo '<div class="wrap sw-wrap"><h1 class="screen-reader-text">Slotwise</h1>';
		echo SW_Frontend::mount( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'admin',
			array(
				'locale'      => str_replace( '_', '-', get_user_locale() ),
				'currency'    => SW_Settings::get( 'currency' ),
				'timeFormat'  => SW_Settings::get( 'timeFormat' ),
				'weekStart'   => SW_Settings::get( 'weekStart' ),
				'bookingPage' => SW_Frontend::page_url(),
				'adminUrl'    => admin_url(),
				'today'       => SW_DB::today(),
				'payment'     => SW_Payments::has_woocommerce() ? SW_Settings::get( 'payment' ) : 'none',
			)
		);
		echo '</div>';
	}

	/**
	 * Plugin list link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Open', 'slotwise' ) . '</a>' );
		return $links;
	}
}
