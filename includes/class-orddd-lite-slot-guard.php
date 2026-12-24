<?php
/**
 * Server-side checks for the time slot selected at checkout.
 *
 * @package order-delivery-date
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes sure that the charge and the order limit of a time slot are applied when the order is placed.
 */
class Orddd_Lite_Slot_Guard {

	const LOCK_NAME = 'orddd_lite_slot_';

	/**
	 * Time slot sent with a Store API checkout request. Null when none was sent.
	 *
	 * @var string|null
	 */
	public static $request_slot = null;

	/**
	 * Delivery date sent with a Store API checkout request. Null when none was sent.
	 *
	 * @var string|null
	 */
	public static $request_date = null;

	/**
	 * Add hooks.
	 */
	public static function init() {
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'capture_request' ), 10, 3 );
		// Priority 5: runs before anything is saved to the order or counted.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_block' ), 5, 2 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_classic' ), 20 );
	}

	/**
	 * Read the date and time slot from the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array Time slot and date, null for a value that was not sent.
	 */
	private static function read_request( $request ) {
		$extensions = $request['extensions'];
		$data       = isset( $extensions['order-delivery-date'] ) ? (array) $extensions['order-delivery-date'] : array();
		$custom     = array();
		if ( isset( $extensions['wc-stripe/express-checkout']['custom_checkout_data'] ) ) {
			$custom = (array) json_decode( wp_unslash( $extensions['wc-stripe/express-checkout']['custom_checkout_data'] ), true );
		}

		$slot = isset( $data['orddd_lite_time_slot'] ) ? $data['orddd_lite_time_slot'] : null;
		if ( empty( $slot ) && ! empty( $custom['orddd_lite_time_slot_hidden'] ) ) {
			$slot = $custom['orddd_lite_time_slot_hidden'];
		}
		$date = isset( $data['h_deliverydate'] ) ? $data['h_deliverydate'] : null;
		if ( empty( $date ) && ! empty( $custom['e_deliverydate_hidden'] ) ) {
			$date = $custom['e_deliverydate_hidden'];
		}

		return array(
			null === $slot ? null : sanitize_text_field( $slot ),
			null === $date ? null : sanitize_text_field( $date ),
		);
	}

	/**
	 * Keep the values of the checkout request so that the fee is calculated from them,
	 * whether or not the cart was updated beforehand.
	 *
	 * @param mixed           $response Response.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function capture_request( $response, $handler, $request ) {
		if ( preg_match( '#^/wc/store(/v\d+)?/checkout/?$#', $request->get_route() ) && 'GET' !== $request->get_method() ) {
			list( self::$request_slot, self::$request_date ) = self::read_request( $request );
		}
		return $response;
	}

	/**
	 * Convert a time slot to H:i or H:i - H:i.
	 *
	 * @param string $slot Time slot.
	 * @return string Empty when the value is not a time slot.
	 */
	public static function normalize( $slot ) {
		$time = '\d{1,2}:\d{1,2}(\s?[AaPp][Mm])?';
		if ( ! preg_match( '/^' . $time . '( - ' . $time . ')?$/D', trim( (string) $slot ) ) ) {
			return '';
		}
		return Orddd_Lite_Common::orddd_lite_change_time_slot_format( trim( $slot ), 'H:i' );
	}

	/**
	 * Check that the slot is offered on the date and is not full.
	 *
	 * @param string        $slot  Time slot.
	 * @param string        $date  Delivery date, d-m-Y.
	 * @param WC_Order|null $order Order being placed, if it exists.
	 * @return array|WP_Error|null Canonical slot and date, error, or null when there is nothing to check.
	 */
	public static function check( $slot, $date, $order = null ) {
		if ( 'on' !== get_option( 'orddd_lite_enable_time_slot' ) || in_array( (string) $slot, array( '', 'select', 'choose', 'NA' ), true ) ) {
			return null;
		}

		$invalid = new WP_Error( 'orddd_lite_invalid_time_slot', __( 'The selected time slot is not available. Please select another time slot.', 'order-delivery-date' ) );

		if ( 'asap' === $slot ) {
			return 'checked' === get_option( 'orddd_lite_time_slot_asap' ) ? null : $invalid;
		}

		if ( ! Orddd_Lite_Common::orddd_lite_is_valid_hidden_date( $date ) ) {
			return new WP_Error( 'orddd_lite_missing_delivery_date', __( 'Please select a delivery date for the selected time slot.', 'order-delivery-date' ) );
		}

		$timestamp = strtotime( $date );
		$date      = gmdate( 'j-n-Y', $timestamp );
		$weekday   = gmdate( 'w', $timestamp );
		$wanted    = self::normalize( $slot );

		// Same order of precedence as the time slot dropdown.
		$all     = Orddd_Lite_Common::orddd_get_timeslots( $date, $weekday, gmdate( 'n-j-Y', $timestamp ) );
		$key_day = 'orddd_lite_weekday_' . $weekday;
		$offered = array_merge(
			isset( $all[ $key_day ] ) ? $all[ $key_day ] : array(),
			isset( $all['all'] ) ? $all['all'] : array()
		);

		if ( '' === $wanted || ! array_key_exists( $wanted, $offered ) ) {
			return $invalid;
		}

		$disabled = Orddd_Lite_Common::get_timeslot_to_disable( $weekday, gmdate( 'n-j-Y', $timestamp ), Orddd_Lite_Common::orddd_lite_get_disabled_timeslot() );
		if ( in_array( $wanted, array_map( array( __CLASS__, 'normalize' ), $disabled ), true ) ) {
			return $invalid;
		}

		$canonical = Orddd_Lite_Common::orddd_lite_change_time_slot_format( $wanted, Orddd_Lite_Common::orddd_lite_get_time_format() );
		$result    = array(
			'slot' => $canonical,
			'date' => $date,
		);

		// A retry of an order that has already been counted for this slot.
		if ( $order && $order->get_meta( '_orddd_lite_booked_slot' ) === $date . '|' . $canonical ) {
			return $result;
		}

		$limit = (int) $offered[ $wanted ];
		if ( $limit > 0 ) {
			if ( ! self::lock() ) {
				return new WP_Error( 'orddd_lite_slot_busy', __( 'We could not confirm the time slot. Please try again.', 'order-delivery-date' ) );
			}
			$booked = Orddd_Lite_Common::orddd_get_timeslot_lockout();
			if ( isset( $booked[ $date ][ $canonical ] ) && $booked[ $date ][ $canonical ] >= $limit ) {
				self::unlock();
				return new WP_Error( 'orddd_lite_time_slot_full', __( 'The selected time slot is fully booked. Please select another time slot.', 'order-delivery-date' ) );
			}
		}

		return $result;
	}

	/**
	 * Block checkout.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the slot cannot be booked.
	 */
	public static function validate_block( $order, $request ) {
		list( $slot, $date ) = self::read_request( $request );
		if ( empty( $date ) && ! empty( $request['extensions']['order-delivery-date']['e_deliverydate'] ) ) {
			$date = gmdate( 'j-n-Y', strtotime( $request['extensions']['order-delivery-date']['e_deliverydate'] ) );
		}
		$result = self::check( $slot, $date, $order );

		if ( is_wp_error( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				esc_html( $result->get_error_code() ),
				esc_html( $result->get_error_message() ),
				400
			);
		}

		if ( $result && isset( $request['extensions']['order-delivery-date']['orddd_lite_time_slot'] ) ) {
			$extensions = $request['extensions'];
			$extensions['order-delivery-date']['orddd_lite_time_slot'] = $result['slot'];
			$extensions['order-delivery-date']['h_deliverydate']       = $result['date'];
			$request->set_param( 'extensions', $extensions );
		}
	}

	/**
	 * Classic checkout. WooCommerce has verified the checkout nonce before this hook.
	 */
	public static function validate_classic() {
		// phpcs:disable WordPress.Security.NonceVerification
		$slot   = isset( $_POST['orddd_lite_time_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['orddd_lite_time_slot'] ) ) : '';
		$date   = isset( $_POST['h_deliverydate'] ) ? sanitize_text_field( wp_unslash( $_POST['h_deliverydate'] ) ) : '';
		$order  = WC()->session->get( 'order_awaiting_payment' ) ? wc_get_order( WC()->session->get( 'order_awaiting_payment' ) ) : null;
		$result = self::check( $slot, $date, $order );

		if ( is_wp_error( $result ) ) {
			wc_add_notice( $result->get_error_message(), 'error' );
		} elseif ( $result ) {
			$_POST['orddd_lite_time_slot'] = $result['slot'];
			$_POST['h_deliverydate']       = $result['date'];
		}
		// phpcs:enable
	}

	/**
	 * Count the order against the slot once, then release the lock.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $date  Delivery date.
	 * @param string   $slot  Time slot.
	 */
	public static function book( $order, $date, $slot ) {
		$marker = $date . '|' . $slot;
		if ( $order->get_meta( '_orddd_lite_booked_slot' ) !== $marker ) {
			Orddd_Lite_Process::orddd_lite_update_lockout_timeslot( $date, $slot );
			$order->update_meta_data( '_orddd_lite_booked_slot', $marker );
		}
		self::unlock();
	}

	/**
	 * Stop two checkouts from taking the last place at the same time.
	 *
	 * @return bool False when another checkout held the lock for too long.
	 */
	private static function lock() {
		global $wpdb;
		$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', self::LOCK_NAME . md5( $wpdb->options ) ) );
		if ( '0' === (string) $got ) {
			return false;
		}
		// Read the counts again from the database now that we hold the lock.
		wp_cache_delete( 'orddd_lite_lockout_time_slot', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		register_shutdown_function( array( __CLASS__, 'unlock' ) );
		return true;
	}

	/**
	 * Release the lock.
	 */
	public static function unlock() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::LOCK_NAME . md5( $wpdb->options ) ) );
	}
}

Orddd_Lite_Slot_Guard::init();
