<?php
/**
 * Global settings and the custom booking form fields.
 *
 * @package Slotwise
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class SW_Settings {

	const OPTION = 'slotwise_settings';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'businessName'   => '',
			'currency'       => 'EUR',
			'approval'       => 'auto',
			'step'           => 30,
			'chooseStaff'    => true,
			'phoneRequired'  => false,
			'notifyEmail'    => '',
			'emailsEnabled'  => true,
			'weekStart'      => 1,
			'timeFormat'     => '24',
			'fields'         => array(),
			'accent'         => '#4f46e5',
			'payment'        => 'none',
			'holdMinutes'    => 30,
			'deposit'        => array( 'type' => 'none', 'value' => 0 ),
			'customerCancel'     => true,
			'cancelHours'        => 24,
			'customerReschedule' => true,
			'rescheduleHours'    => 24,
			'rescheduleLimit'    => 0,
			'reminderHours'      => 24,
			'reminder2Hours'     => 0,
			'followUpHours'      => 0,
			'reviewUrl'          => '',
			'waitlist'           => true,
		);
	}

	/**
	 * All settings, cleaned.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return self::clean( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Saves a partial update.
	 *
	 * @param array $in Values.
	 * @return array|WP_Error
	 */
	public static function update( array $in ) {
		$current = self::all();
		$next    = self::clean( array_merge( $current, array_intersect_key( $in, $current ) ) );
		if ( isset( $in['notifyEmail'] ) && '' !== trim( (string) $in['notifyEmail'] ) && '' === $next['notifyEmail'] ) {
			return new WP_Error( 'sw_email', __( 'Please enter a valid email address.', 'slotwise' ), array( 'status' => 400 ) );
		}
		if ( isset( $in['reviewUrl'] ) && '' !== trim( (string) $in['reviewUrl'] ) && '' === $next['reviewUrl'] ) {
			return new WP_Error( 'sw_url', __( 'Please enter a full link starting with https://', 'slotwise' ), array( 'status' => 400, 'field' => 'reviewUrl' ) );
		}
		update_option( self::OPTION, $next );
		return $next;
	}

	/**
	 * Cleans settings.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function clean( array $in ) {
		$s        = array_merge( self::defaults(), $in );
		$currency = strtoupper( (string) $s['currency'] );
		$email    = sanitize_email( (string) $s['notifyEmail'] );
		$accent   = sanitize_hex_color( (string) $s['accent'] );
		return array(
			'businessName'  => sanitize_text_field( (string) $s['businessName'] ),
			'currency'      => preg_match( '/^[A-Z]{3}$/', $currency ) ? $currency : 'EUR',
			'approval'      => 'manual' === $s['approval'] ? 'manual' : 'auto',
			'step'          => in_array( (int) $s['step'], array( 5, 10, 15, 20, 30, 45, 60, 90, 120 ), true ) ? (int) $s['step'] : 30,
			'chooseStaff'   => (bool) $s['chooseStaff'],
			'phoneRequired' => (bool) $s['phoneRequired'],
			'notifyEmail'   => is_email( $email ) ? $email : '',
			'emailsEnabled' => (bool) $s['emailsEnabled'],
			'weekStart'     => 0 === (int) $s['weekStart'] ? 0 : 1,
			'timeFormat'    => '12' === (string) $s['timeFormat'] ? '12' : '24',
			'fields'        => self::clean_fields( is_array( $s['fields'] ) ? $s['fields'] : array() ),
			'accent'        => $accent ? $accent : '#4f46e5',
			'payment'       => 'woocommerce' === $s['payment'] ? 'woocommerce' : 'none',
			'holdMinutes'   => max( 5, min( 1440, (int) $s['holdMinutes'] ) ),
			'deposit'       => SW_Pricing::clean_deposit( (array) $s['deposit'], false ),
			'customerCancel'     => (bool) $s['customerCancel'],
			'cancelHours'        => max( 0, min( 2160, (int) $s['cancelHours'] ) ),
			'customerReschedule' => (bool) $s['customerReschedule'],
			'rescheduleHours'    => max( 0, min( 2160, (int) $s['rescheduleHours'] ) ),
			'rescheduleLimit'    => max( 0, min( 20, (int) $s['rescheduleLimit'] ) ),
			'reminderHours'      => max( 0, min( 720, (int) $s['reminderHours'] ) ),
			'reminder2Hours'     => max( 0, min( 720, (int) $s['reminder2Hours'] ) ),
			'followUpHours'      => max( 0, min( 720, (int) $s['followUpHours'] ) ),
			'reviewUrl'          => preg_match( '~^https?://~i', trim( (string) $s['reviewUrl'] ) ) ? esc_url_raw( trim( (string) $s['reviewUrl'] ) ) : '',
			'waitlist'           => (bool) $s['waitlist'],
		);
	}

	/**
	 * Custom form fields: label, type, required, options, which services.
	 *
	 * @param array $fields Raw fields.
	 * @return array
	 */
	public static function clean_fields( array $fields ) {
		$types = array( 'text', 'textarea', 'select', 'checkbox', 'number', 'date' );
		$out   = array();
		foreach ( array_slice( $fields, 0, 30 ) as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$label = sanitize_text_field( (string) ( $f['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$id = sanitize_key( (string) ( $f['id'] ?? '' ) );
			if ( '' === $id || isset( $out[ $id ] ) ) {
				$id = 'f' . substr( md5( $label . count( $out ) ), 0, 8 );
			}
			$type    = in_array( $f['type'] ?? '', $types, true ) ? $f['type'] : 'text';
			$options = array();
			if ( 'select' === $type ) {
				$raw     = is_array( $f['options'] ?? null ) ? $f['options'] : explode( "\n", (string) ( $f['options'] ?? '' ) );
				$options = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $raw ) ) ) );
				if ( ! $options ) {
					$type = 'text';
				}
			}
			$out[ $id ] = array(
				'id'       => $id,
				'label'    => $label,
				'type'     => $type,
				'required' => ! empty( $f['required'] ),
				'options'  => $options,
				'services' => array_values( array_filter( array_map( 'intval', (array) ( $f['services'] ?? array() ) ) ) ),
			);
		}
		return array_values( $out );
	}

	/**
	 * Fields shown for a service.
	 *
	 * @param int $service_id Service.
	 * @return array
	 */
	public static function fields_for( $service_id ) {
		return array_values( array_filter( self::get( 'fields' ), fn( $f ) => ! $f['services'] || in_array( (int) $service_id, $f['services'], true ) ) );
	}

	/**
	 * Checks and cleans submitted answers. Returns label => value pairs so a
	 * booking keeps what the guest saw even if the form changes later.
	 *
	 * @param int   $service_id Service.
	 * @param array $answers    Raw answers by field ID.
	 * @return array|WP_Error
	 */
	public static function answers( $service_id, array $answers ) {
		$out = array();
		foreach ( self::fields_for( $service_id ) as $f ) {
			$raw = $answers[ $f['id'] ] ?? '';
			switch ( $f['type'] ) {
				case 'checkbox':
					$value = rest_sanitize_boolean( $raw ) ? __( 'Yes', 'slotwise' ) : '';
					break;
				case 'select':
					$value = in_array( $raw, $f['options'], true ) ? $raw : '';
					break;
				case 'number':
					$value = is_numeric( $raw ) ? (string) ( 0 + $raw ) : '';
					break;
				case 'date':
					$value = (string) SW_DB::date( $raw );
					break;
				case 'textarea':
					$value = mb_substr( sanitize_textarea_field( (string) $raw ), 0, 2000 );
					break;
				default:
					$value = mb_substr( sanitize_text_field( (string) $raw ), 0, 255 );
			}
			if ( $f['required'] && '' === $value ) {
				/* translators: %s: field label */
				return new WP_Error( 'sw_field', sprintf( __( 'Please fill in "%s".', 'slotwise' ), $f['label'] ), array( 'status' => 400, 'field' => $f['id'] ) );
			}
			if ( '' !== $value ) {
				$out[] = array(
					'id'    => $f['id'],
					'label' => $f['label'],
					'value' => $value,
				);
			}
		}
		return $out;
	}
}
