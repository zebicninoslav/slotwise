<?php
/**
 * Front end: the [slotwise] shortcode, the Slotwise block and the booking page.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend.
 */
class SW_Frontend {

	const PAGE_OPTION = 'slotwise_page_id';

	const ACCOUNT_OPTION = 'slotwise_account_page_id';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'slotwise', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'slotwise_account', array( __CLASS__, 'account_shortcode' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_state' ), 10, 2 );
		if ( function_exists( 'register_block_type' ) ) {
			register_block_type(
				'slotwise/booking',
				array(
					'api_version'     => 3,
					'title'           => __( 'Slotwise booking', 'slotwise' ),
					'category'        => 'widgets',
					'icon'            => 'calendar-alt',
					'attributes'      => array(
						'service'  => array( 'type' => 'number', 'default' => 0 ),
						'category' => array( 'type' => 'number', 'default' => 0 ),
						'staff'    => array( 'type' => 'number', 'default' => 0 ),
					),
					'render_callback' => array( __CLASS__, 'shortcode' ),
				)
			);
		}
	}

	/**
	 * Creates the booking page once.
	 */
	public static function create_page() {
		$id = (int) get_option( self::PAGE_OPTION );
		if ( $id && get_post( $id ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Book online', 'slotwise' ),
				'post_name'    => 'book',
				'post_content' => '<!-- wp:shortcode -->[slotwise]<!-- /wp:shortcode -->',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( self::PAGE_OPTION, (int) $id );
		}
	}

	/**
	 * Creates the "My bookings" page once.
	 */
	public static function create_account_page() {
		$id = (int) get_option( self::ACCOUNT_OPTION );
		if ( ( $id && get_post( $id ) ) || ! function_exists( 'wp_insert_post' ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'My bookings', 'slotwise' ),
				'post_name'    => 'my-bookings',
				'post_content' => '<!-- wp:shortcode -->[slotwise_account]<!-- /wp:shortcode -->',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			update_option( self::ACCOUNT_OPTION, (int) $id );
		}
	}

	/**
	 * "My bookings" page URL (the booking page in account mode if there is none).
	 *
	 * @return string
	 */
	public static function account_page_url() {
		$id = (int) get_option( self::ACCOUNT_OPTION );
		return $id && get_post( $id ) ? (string) get_permalink( $id ) : add_query_arg( 'account', '1', self::page_url() );
	}

	/**
	 * [slotwise_account]: the customer's bookings.
	 *
	 * @return string
	 */
	public static function account_shortcode() {
		return self::mount(
			'booking',
			array(
				'mode'   => 'account',
				'locale' => str_replace( '_', '-', get_locale() ),
			)
		);
	}

	/**
	 * Booking page URL.
	 *
	 * @return string
	 */
	public static function page_url() {
		$id = (int) get_option( self::PAGE_OPTION );
		return $id ? (string) get_permalink( $id ) : home_url( '/' );
	}

	/**
	 * The customer's private link to a booking.
	 *
	 * @param array $row Row with ref and token.
	 * @return string
	 */
	public static function booking_url( array $row ) {
		return add_query_arg(
			array(
				'booking' => rawurlencode( $row['ref'] ),
				'key'     => rawurlencode( $row['token'] ),
			),
			self::page_url()
		);
	}

	/**
	 * Loads one of the apps and returns its mount point.
	 *
	 * @param string $entry  booking | admin.
	 * @param array  $config Data for the app.
	 * @return string
	 */
	public static function mount( $entry, array $config ) {
		$asset = include SLOTWISE_DIR . 'build/' . $entry . '.asset.php';
		wp_enqueue_script( 'slotwise-' . $entry, SLOTWISE_URL . 'build/' . $entry . '.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'slotwise-' . $entry, SLOTWISE_URL . 'build/' . $entry . '.css', array(), $asset['version'] );
		wp_set_script_translations( 'slotwise-' . $entry, 'slotwise' );
		$accent = SW_Settings::get( 'accent' );
		return '<div class="sw-root sw-' . esc_attr( $entry ) . '-root" style="--sw-accent:' . esc_attr( $accent ) . '" data-config="' . esc_attr( wp_json_encode( $config ) ) . '"></div>';
	}

	/**
	 * [slotwise service="3" category="1" staff="2"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'service'  => 0,
				'category' => 0,
				'staff'    => 0,
			),
			(array) $atts,
			'slotwise'
		);
		return self::mount(
			'booking',
			array(
				'service'  => (int) $atts['service'],
				'category' => (int) $atts['category'],
				'staff'    => (int) $atts['staff'],
				'locale'   => str_replace( '_', '-', get_locale() ),
			)
		);
	}

	/**
	 * Marks the booking page in the pages list.
	 *
	 * @param array   $states States.
	 * @param WP_Post $post   Page.
	 * @return array
	 */
	public static function post_state( $states, $post ) {
		if ( (int) get_option( self::PAGE_OPTION ) === (int) $post->ID ) {
			$states['slotwise'] = __( 'Slotwise booking page', 'slotwise' );
		}
		if ( (int) get_option( self::ACCOUNT_OPTION ) === (int) $post->ID ) {
			$states['slotwise_account'] = __( 'Slotwise customer bookings', 'slotwise' );
		}
		return $states;
	}
}
