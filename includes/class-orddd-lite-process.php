<?php
/**
 * Order Delivery Date for WooCommerce Lite
 *
 * Processes performed on the frontend checkout page
 *
 * @author      Tyche Softwares
 * @package     Order-Delivery-Date-Lite-for-WooCommerce/Frontend/Checkout-Page-Processes
 * @since       1.5
 */

/**
 * Class for adding processes to be performed on the checkout page
 */
class Orddd_Lite_Process {

	/**
	 * Adds hidden fields and delivery date field on the frontend checkout page
	 *
	 * @hook woocommerce_after_checkout_billing_form
	 * @hook woocommerce_after_checkout_shipping_form
	 * @hook woocommerce_before_order_notes
	 * @hook woocommerce_after_order_notes
	 *
	 * @globals array $orddd_lite_weekdays Weekdays array
	 *
	 * @param resource $checkout WooCommerce checkout object.
	 * @since 1.5
	 */
	public static function orddd_lite_my_custom_checkout_field( $checkout = '' ) {

		if ( 'on' !== get_option( 'orddd_lite_enable_delivery_date' ) ) {
			return false;
		}
		$hidden_variables = Orddd_Lite_Common::orddd_lite_load_hidden_fields();
		echo ( $hidden_variables ); // phpcs:ignore

		$orddd_lite_holiday_color         = get_option( 'orddd_lite_holiday_color' );
		$orddd_lite_booked_dates_color    = get_option( 'orddd_lite_booked_dates_color' );
		$orddd_lite_available_dates_color = get_option( 'orddd_lite_available_dates_color' );

		echo '<style type="text/css">
		.holidays {
			background-color: ' . esc_attr( $orddd_lite_holiday_color ) . ' !important;
		}
		.booked_dates {
			background-color: ' . esc_attr( $orddd_lite_booked_dates_color ) . ' !important;
		}
		.available-deliveries, .available-deliveries a {
			background: ' . esc_attr( $orddd_lite_available_dates_color ) . ' !important;
		}
		.partially-booked, .partially-booked a {
			background: linear-gradient(to bottom right, ' . esc_attr( $orddd_lite_booked_dates_color ) . '59 0%, ' . esc_attr( $orddd_lite_booked_dates_color ) . '59 50%, ' . esc_attr( $orddd_lite_available_dates_color ) . ' 50%, ' . esc_attr( $orddd_lite_available_dates_color ) . ' 100%) !important;
		}  
		</style>';

		$validate_date_field = ( 'checked' === get_option( 'orddd_lite_date_field_mandatory' ) ) ? true : false;
		$validate_time_field = ( 'checked' === get_option( 'orddd_lite_time_slot_mandatory' ) ) ? true : false;
		$number_of_dates     = get_option( 'orddd_lite_number_of_dates' );
		$date_field_label    = '' !== get_option( 'orddd_lite_delivery_date_field_label' ) ? get_option( 'orddd_lite_delivery_date_field_label' ) : __( 'Delivery Date', 'order-delivery-date' );
		$time_field_label    = '' !== get_option( 'orddd_lite_delivery_timeslot_field_label' ) ? get_option( 'orddd_lite_delivery_timeslot_field_label' ) : __( 'Delivery Time', 'order-delivery-date' );
		$time_slot_options   = array();
		$time_slot_enabled   = false;

		// Add time slot values if enabled.
		if ( 'on' === get_option( 'orddd_lite_enable_time_slot' ) ) {
			$time_slot_str     = get_option( 'orddd_lite_delivery_time_slot_log' );
			$time_slots        = json_decode( $time_slot_str, true );
			$time_slot_options = array( __( 'Select a time slot', 'order-delivery-date' ) );
			$time_slot_enabled = true;
		}

		do_action( 'orddd_lite_before_checkout_fields', $checkout );
		$is_delivery_enabled = Orddd_Lite_Common::orddd_lite_is_delivery_enabled();
		if ( 'yes' === $is_delivery_enabled ) {
			wc_get_template(
				'orddd-lite-datepicker-template.php',
				array(
					'date_field_label'    => $date_field_label,
					'checkout'            => $checkout,
					'validate_date_field' => $validate_date_field,
					'time_slot_enabled'   => $time_slot_enabled,
					'time_field_label'    => $time_field_label,
					'time_slot_options'   => $time_slot_options,
					'validate_time_field' => $validate_time_field,
				),
				'order-delivery-date-for-woocommerce/',
				ORDDD_LITE_TEMPLATE_PATH
			);

			do_action( 'orddd_lite_after_checkout_fields', $checkout );
		}
	}

	/**
	 * Saves the selected delivery date into the post meta table
	 *
	 * @hook woocommerce_checkout_update_order_meta
	 *
	 * @param int $order_id Order ID.
	 * @since 1.5
	 */
	public static function orddd_lite_my_custom_checkout_field_update_order_meta( $order_id, $data ) {
		
		$order = wc_get_order( $order_id );
		if ( isset( $_POST['e_deliverydate'] ) && '' !== $_POST['e_deliverydate'] ) { //phpcs:ignore
			$delivery_date = '';
			$date_format   = 'dd-mm-y';

			if ( isset( $_POST['h_deliverydate'] ) ) { //phpcs:ignore
				$delivery_date = sanitize_text_field( wp_unslash( $_POST['h_deliverydate'] ) ); //phpcs:ignore
			}

			$timestamp = Orddd_Lite_Common::orddd_lite_get_timestamp( $delivery_date, $date_format );

			// Security (SEC-003): derive the displayed delivery date from the validated
			// hidden date so the human-readable value stored on the order can never
			// diverge from the booked timestamp. Only fall back to the posted display
			// value if the hidden date cannot be parsed.
			global $orddd_lite_date_formats;
			$display_label  = sanitize_text_field( wp_unslash( $_POST['e_deliverydate'] ) ); //phpcs:ignore
			$display_format = get_option( 'orddd_lite_delivery_date_format' );
			if ( '' !== $delivery_date && $timestamp && isset( $orddd_lite_date_formats[ $display_format ] ) ) {
				$regenerated = date_i18n( $orddd_lite_date_formats[ $display_format ], (int) $timestamp );
				$regenerated = Orddd_Lite_Common::delivery_date_lite_language( $regenerated, (int) $timestamp );
				if ( '' !== $regenerated ) {
					$display_label = $regenerated;
				}
			}

			Orddd_Lite_Common::update_order_meta( $order_id, get_option( 'orddd_lite_delivery_date_field_label' ), $display_label, $order );
			Orddd_Lite_Common::update_order_meta( $order_id, '_orddd_lite_timestamp', $timestamp, $order );
			self::orddd_lite_update_lockout_days( $delivery_date );
		} else {
			$delivery_enabled    = Orddd_Lite_Common::orddd_lite_is_delivery_enabled();
			$is_delivery_enabled = 'yes';
			if ( 'no' === $delivery_enabled ) {
				$is_delivery_enabled = 'no';
			}

			if ( 'yes' === $is_delivery_enabled ) {
				Orddd_Lite_Common::update_order_meta( $order_id, get_option( 'orddd_lite_delivery_date_field_label' ), '', $order );
			}
		}
		$order->save();

		// Clear the selection made on the cart page so that it is not charged on the customer's next cart.
		if ( WC()->session ) {
			WC()->session->__unset( 'h_deliverydate' );
			WC()->session->__unset( 'orddd_lite_time_slot' );
		}
	}

	/**
	 * Add selected time slot in the post meta
	 *
	 * @hook woocommerce_checkout_update_order_meta
	 * @globals resource $wpdb WordPress Object
	 * @globals resource $woocommerce WooCommerce Object
	 *
	 * @param int $order_id Order ID.
	 * @since 3.11.0
	 */
	public static function orddd_update_order_meta_time_slot( $order_id, $data ) {
		$order = wc_get_order( $order_id );

		if ( ! is_object( $order ) ) {
			return;
		}

		$time_slot_label = '' !== get_option( 'orddd_lite_delivery_timeslot_field_label' ) ? get_option( 'orddd_lite_delivery_timeslot_field_label' ) : 'Time Slot';

		// Fix: never save a time slot when time slots are disabled.
		if ( 'on' !== get_option( 'orddd_lite_enable_time_slot' ) ) {
			return;
		}

		if ( isset( $_POST['orddd_lite_time_slot'] ) && '' != $_POST['orddd_lite_time_slot'] ) { //phpcs:ignore
			$time_slot = $_POST['orddd_lite_time_slot']; //phpcs:ignore

			if ( has_filter( 'orddd_before_timeslot_update' ) ) {
				$time_slot = apply_filters( 'orddd_before_timeslot_update', $time_slot );
			}

			$h_deliverydate = '';
			if ( isset( $_POST['h_deliverydate'] ) ) { //phpcs:ignore
				$h_deliverydate = $_POST['h_deliverydate']; //phpcs:ignore
			}
			
			$order = wc_get_order( $order_id );
			
			if ( '' !== $time_slot && 'choose' !== $time_slot && 'NA' !== $time_slot && 'select' !== $time_slot ) {
				if ( 'asap' === $time_slot ) {
					Orddd_Lite_Common::update_order_meta( $order_id, $time_slot_label, esc_attr( __( 'As Soon As Possible.', 'order-delivery-date' ) ), $order );
					Orddd_Lite_Common::update_order_meta( $order_id, '_orddd_time_slot', esc_attr( __( 'As Soon As Possible.', 'order-delivery-date' ) ), $order  );
				} else {
					$order_time_slot = $time_slot;
					$time_format     = get_option( 'orddd_lite_delivery_time_format' );
					$time_slot_arr   = explode( ' - ', $time_slot );

					if ( '1' === $time_format ) {
						$from_time = date( 'H:i', strtotime( $time_slot_arr[0] ) ); //phpcs:ignore
						if ( isset( $time_slot_arr[1] ) ) {
							$to_time         = date( 'H:i', strtotime( $time_slot_arr[1] ) ); //phpcs:ignore
							$order_time_slot = $from_time . ' - ' . $to_time;
						} else {
							$order_time_slot = $from_time;
						}
					} else {
						$from_time = date( 'H:i', strtotime( $time_slot_arr[0] ) ); //phpcs:ignore
					}
					Orddd_Lite_Common::update_order_meta( $order_id, $time_slot_label, esc_attr( $time_slot ), $order  );
					Orddd_Lite_Common::update_order_meta( $order_id, '_orddd_time_slot', $order_time_slot, $order  );

					$delivery_date  = $h_deliverydate;
					$delivery_date .= ' ' . $from_time;
					$timestamp      = strtotime( $delivery_date );

					Orddd_Lite_Common::update_order_meta( $order_id, '_orddd_lite_timeslot_timestamp', $timestamp, $order  );

					$total_fees = WC()->session->get( '_total_delivery_charges' );
					if ( '' !== $total_fees && null !== $total_fees ) {
						Orddd_Lite_Common::update_order_meta( $order_id, '_total_delivery_charges', $total_fees, $order  );
						WC()->session->__unset( '_total_delivery_charges' );
					} else {
						Orddd_Lite_Common::update_order_meta( $order_id, '_total_delivery_charges', '0', $order  );
					}

					self::orddd_lite_update_lockout_timeslot( $h_deliverydate, $order_time_slot );
				}
				
				$order->save();
			}

			do_action( 'orddd_after_timeslot_update', $time_slot, $order_id );
		}
	}


	/**
	 * Updates the lockout for the delivery date in the options table
	 *
	 * @param string $delivery_date Selected Delivery Date.
	 * @since 1.5
	 */
	public static function orddd_lite_update_lockout_days( $delivery_date ) {

		$lockout_date = gmdate( 'n-j-Y', strtotime( $delivery_date ) );
		$lockout_days = get_option( 'orddd_lite_lockout_days' );
		if ( '' === $lockout_days || '{}' === $lockout_days || '[]' === $lockout_days ) {
			$lockout_days_arr = array();
		} else {
			$lockout_days_arr = json_decode( $lockout_days );
		}
		// existing lockout days.
		$existing_days = array();
		foreach ( $lockout_days_arr as $k => $v ) {
			$orders = $v->o;
			if ( $lockout_date === $v->d ) {
				$orders = $v->o + 1;
			}
			$existing_days[]        = $v->d;
			$lockout_days_new_arr[] = array(
				'o' => $orders,
				'd' => $v->d,
			);
		}
		// add the currently selected date if it does not already exist.
		if ( ! in_array( $lockout_date, $existing_days, true ) ) {
			$lockout_days_new_arr[] = array(
				'o' => 1,
				'd' => $lockout_date,
			);
		}
		$lockout_days_jarr = wp_json_encode( $lockout_days_new_arr );
		update_option( 'orddd_lite_lockout_days', $lockout_days_jarr );
	}


	/**
	 * Update number of order for Delivery date and Time slot in options table
	 *
	 * @globals resource $wpdb WordPress Object
	 *
	 * @param string $delivery_date Selected Delivery date on the checkout page.
	 * @param string $timeslot Selected time slot on the checkout page.
	 *
	 * @since 3.11.0
	 */
	public static function orddd_lite_update_lockout_timeslot( $delivery_date, $timeslot ) {
		if ( '' === $timeslot || __( 'As Soon As Possible.', 'order-delivery-date' ) === $timeslot ) {
			return;
		}

		$lockout_date        = $delivery_date;
		$time_format_to_show = Orddd_Lite_Common::orddd_lite_get_time_format();
		$lockout_time        = get_option( 'orddd_lite_lockout_time_slot' );
		if ( '' == $lockout_time || '{}' == $lockout_time || '[]' == $lockout_time || 'null' == $lockout_time ) { //phpcs:ignore
			$lockout_time_arr = array();
		} else {
			$lockout_time_arr = json_decode( $lockout_time );
		}
		$existing_timeslots   = array();
		$existing_dates       = array();
		$lockout_time_new_arr = array();
		$total_quantities     = 1;
		$timeslot             = Orddd_Lite_Common::orddd_lite_change_time_slot_format( $timeslot, $time_format_to_show );

		foreach ( $lockout_time_arr as $k => $v ) {
			$orders = $v->o;
			if ( $timeslot == $v->t && $lockout_date == $v->d ) { //phpcs:ignore
				$orders = $v->o + $total_quantities;
			}
			$existing_timeslots[ $v->d ][] = $v->t;
			$existing_dates[]              = $v->d;
			$lockout_time_new_arr[]        = array(
				'o' => $orders,
				't' => $v->t,
				'd' => $v->d,
			);
		}

		// add the currently selected date if it does not already exist.
		if ( ( isset( $existing_timeslots[ $lockout_date ] ) && ! in_array( $timeslot, $existing_timeslots[ $lockout_date ], true ) ) || ! in_array( $lockout_date, $existing_dates, true ) ) {
			$lockout_time_new_arr[] = array(
				'o' => $total_quantities,
				't' => $timeslot,
				'd' => $lockout_date,
			);
		}

		$lockout_time_jarr = wp_json_encode( $lockout_time_new_arr );
		update_option( 'orddd_lite_lockout_time_slot', $lockout_time_jarr );

	}

	/**
	 * Show delivery date in the email notification for the WooCommerce version below 2.3
	 *
	 * @hook woocommerce_email_order_meta_keys
	 *
	 * @param array $keys Array of custom fields to be included in notification email.
	 * @return array $keys
	 * @since 1.3
	 */
	public static function orddd_lite_add_delivery_date_to_order_woo_deprecated( $keys ) {
		// phpcs:ignore
		$label_name = __( get_option( 'orddd_lite_delivery_date_field_label' ), 'order-delivery-date' );
		$keys[]     = get_option( 'orddd_lite_delivery_date_field_label' );
		return $keys;
	}

	/**
	 * Show Time Slot in the email notification for the WooCommerce version below 2.3
	 *
	 * @hook woocommerce_email_order_meta_keys
	 *
	 * @param array $keys Array of custom fields to be included in notification email.
	 * @return array $keys
	 * @since
	 */
	public static function orddd_lite_add_time_slot_to_order_woo_deprecated( $keys ) {
		// phpcs:ignore
		$label_name = __( get_option( 'orddd_lite_delivery_timeslot_field_label' ), 'order-delivery-date' );
		$keys[]     = get_option( 'orddd_lite_delivery_timeslot_field_label' );
		return $keys;
	}

	/**
	 * Display Delivery Date in Customer notification email for WooCOmmerce version 2.3 and above
	 *
	 * @hook woocommerce_email_order_meta_fields
	 * @param array    $fields Custom fields to be added in the notification email.
	 * @param bool     $sent_to_admin Whether to send the email to admin or not.
	 * @param resource $order Order Object.
	 * @return array fields
	 * @since 1.3
	 */
	public static function orddd_lite_add_delivery_date_to_order_woo_new( $fields, $sent_to_admin, $order ) {
		if ( version_compare( get_option( 'woocommerce_version' ), '3.0.0', '>=' ) ) {
			$order_id = $order->get_id();
		} else {
			$order_id = $order->id;
		}
		
		$label = '' !== get_option( 'orddd_lite_delivery_date_field_label' ) ? get_option( 'orddd_lite_delivery_date_field_label' ) : 'Delivery Date';
		$value = Orddd_Lite_Common::get_order_meta( $order_id, $label, true );
		if ( 'Delivery Date' === $label ) {
			$label = __( 'Delivery Date', 'order-delivery-date' );
		}
		if ( '' === $value ) {
			$value = Orddd_Lite_Common::orddd_lite_get_order_delivery_date( $order_id );
		}
		$fields[ $label ] = array(
			// phpcs:ignore
			'label' => $label,
			'value' => $value,
		);

		return $fields;
	}

	/**
	 * Display Time Slot in Customer notification email for WooCOmmerce version 2.3 and above
	 *
	 * @hook woocommerce_email_order_meta_fields
	 * @param array    $fields Custom fields to be added in the notification email.
	 * @param bool     $sent_to_admin Whether to send the email to admin or not.
	 * @param resource $order Order Object.
	 * @return array fields
	 * @since 1.3
	 */
	public static function orddd_lite_add_time_slot_to_order_woo_new( $fields, $sent_to_admin, $order ) {
		if ( version_compare( get_option( 'woocommerce_version' ), '3.0.0', '>=' ) ) {
			$order_id = $order->get_id();
		} else {
			$order_id = $order->id;
		}

		$time_slot_label = ( '' !== get_option( 'orddd_lite_delivery_timeslot_field_label' ) && false !== get_option( 'orddd_lite_delivery_timeslot_field_label' ) ) ? get_option( 'orddd_lite_delivery_timeslot_field_label' ) : 'Time Slot';

		$fields[ $time_slot_label ] = array(
			// phpcs:ignore
			'label' => __( $time_slot_label, 'order-delivery-date' ),
			'value' => Orddd_Lite_Common::get_order_meta( $order_id, $time_slot_label, true ),
		);
		return $fields;
	}

	/**
	 * Validate delivery date field
	 *
	 * @hook woocommerce_checkout_process
	 * @since 1.4
	 **/
	public static function orddd_lite_validate_date_wpefield() {

		$is_delivery_enabled = Orddd_Lite_Common::orddd_lite_is_delivery_enabled();

		$delivery_date = '';
		//phpcs:disable

		if ( isset( $_POST['h_deliverydate'] )  && ! empty( $_POST['h_deliverydate'] ) ) {
			$delivery_date = sanitize_text_field( wp_unslash( $_POST['h_deliverydate'] ) );
		} elseif ( isset( $_POST['e_deliverydate'] ) && ! empty( $_POST['e_deliverydate'] ) ) {
			$delivery_date = sanitize_text_field( wp_unslash( $_POST['e_deliverydate'] ) ); 
			$delivery_date = gmdate( 'd-m-Y', strtotime( $delivery_date ) );
		}

		if ( isset( $_POST['orddd_lite_time_slot'] ) ) { // phpcs:ignore
			$ts = wc_clean( wp_unslash( $_POST['orddd_lite_time_slot'] ) ); // phpcs:ignore
		} else {
			$ts = '';
		}

		if ( 'yes' === $is_delivery_enabled ) {
			// Check if set, if its not set add an error.
			if ( 'checked' === get_option( 'orddd_lite_date_field_mandatory' ) && '' === $delivery_date ) {
				// phpcs:ignore
				$message                              = '<strong>' . __( get_option( 'orddd_lite_delivery_date_field_label' ), 'order-delivery-date' ) . '</strong>' . ' ' . __( 'is a required field.', 'order-delivery-date' );
				wc_add_notice( $message, $notice_type = 'error' );
			}

			if ( 'on' === get_option( 'orddd_lite_enable_time_slot' ) && 'checked' === get_option( 'orddd_lite_time_slot_mandatory' ) ) {
				if ( '' === $ts || 'choose' === $ts || 'select' === $ts || 'NA' === $ts ) {
					$message = '<strong>' . __( get_option( 'orddd_lite_delivery_timeslot_field_label' ), 'order-delivery-date' ) . '</strong> ' . __( 'is a required field.', 'order-delivery-date' ); //phpcs:ignore
					wc_add_notice( $message, $notice_type = 'error' );
				}
			}
		} else {
			return;
		}
		
		$min_time_in_secs = '' !== get_option( 'orddd_lite_minimumOrderDays' ) ? get_option( 'orddd_lite_minimumOrderDays' ) * 60 * 60 : 0;


		
		if ( '' === $delivery_date ) {
			return;
		}

		$delivery_time = strtotime( $delivery_date );

		// -----------------------------------------------------------------
		// Security (SEC-002 / SEC-003 / SEC-004): the booking constraints are
		// enforced by the datepicker UI only. Re-validate them on the server so
		// a crafted checkout request cannot book an unavailable date, an unknown
		// time slot, a date whose display value differs from the stored value, or
		// exceed the configured delivery capacity.
		// -----------------------------------------------------------------
		if ( false !== $delivery_time ) {

			// (SEC-003) Reject disabled weekdays.
			$orddd_weekday = (int) gmdate( 'w', $delivery_time );
			if ( 'checked' !== get_option( 'orddd_lite_weekday_' . $orddd_weekday ) ) {
				wc_add_notice( __( 'The selected delivery date is not available for delivery. Please select another date.', 'order-delivery-date' ), 'error' );
			}

			// (SEC-003) Reject holidays (stored as n-j-Y).
			$orddd_holidays_opt = get_option( 'orddd_lite_holidays' );
			if ( '' !== $orddd_holidays_opt && '[]' !== $orddd_holidays_opt ) {
				$orddd_holidays = json_decode( $orddd_holidays_opt );
				if ( is_array( $orddd_holidays ) ) {
					$orddd_day_key = gmdate( 'n-j-Y', $delivery_time );
					foreach ( $orddd_holidays as $orddd_h ) {
						if ( isset( $orddd_h->d ) && $orddd_day_key === $orddd_h->d ) {
							wc_add_notice( __( 'The selected delivery date is a holiday. Please select another date.', 'order-delivery-date' ), 'error' );
							break;
						}
					}
				}
			}

			// (SEC-003) Reject dates beyond the allowed booking window.
			$orddd_num_dates = (int) get_option( 'orddd_lite_number_of_dates' );
			if ( $orddd_num_dates > 0 ) {
				$orddd_max_time = strtotime( '+' . $orddd_num_dates . ' days', current_time( 'timestamp' ) ); // phpcs:ignore
				if ( $delivery_time > $orddd_max_time ) {
					wc_add_notice( __( 'The selected delivery date is outside the allowed delivery period. Please select another date.', 'order-delivery-date' ), 'error' );
				}
			}

			// (SEC-004) Reject once the configured daily capacity is reached.
			$orddd_max_per_day = (int) get_option( 'orddd_lite_lockout_date_after_orders' );
			if ( $orddd_max_per_day > 0 ) {
				$orddd_lockout = get_option( 'orddd_lite_lockout_days' );
				if ( '' !== $orddd_lockout && '[]' !== $orddd_lockout && '{}' !== $orddd_lockout ) {
					$orddd_lockout_arr = json_decode( $orddd_lockout );
					$orddd_day_lock    = gmdate( 'n-j-Y', $delivery_time );
					if ( is_array( $orddd_lockout_arr ) ) {
						foreach ( $orddd_lockout_arr as $orddd_l ) {
							if ( isset( $orddd_l->d, $orddd_l->o ) && $orddd_day_lock === $orddd_l->d && (int) $orddd_l->o >= $orddd_max_per_day ) {
								wc_add_notice( __( 'No delivery capacity remains for the selected date. Please select another date.', 'order-delivery-date' ), 'error' );
								break;
							}
						}
					}
				}
			}

			// (SEC-002) Reject a time slot that does not exist in configuration.
			if ( 'on' === get_option( 'orddd_lite_enable_time_slot' ) ) {
				$orddd_submitted_slot = isset( $_POST['orddd_lite_time_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['orddd_lite_time_slot'] ) ) : ''; // phpcs:ignore
				if ( ! in_array( $orddd_submitted_slot, array( '', 'choose', 'select', 'NA', 'asap' ), true )
					&& ! self::orddd_lite_is_valid_time_slot( $orddd_submitted_slot, $orddd_weekday ) ) {
					wc_add_notice( __( 'The selected delivery time slot is not valid. Please select another time slot.', 'order-delivery-date' ), 'error' );
				}
			}
		}

		$gmt = false;
		if( has_filter( 'orddd_gmt_calculations' ) ) {
			$gmt = apply_filters( 'orddd_gmt_calculations', '' );
		}
		$current_time  = current_time( 'timestamp', $gmt );
	

		if ( 'on' === get_option( 'orddd_lite_enable_time_slot' ) ) {
			
			$time_slot = isset( $_POST['orddd_lite_time_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['orddd_lite_time_slot'] ) ) : '';
			//phpcs:enable

			if ( ! ( '' === $time_slot || 'select' === $time_slot || 'asap' === $time_slot || 'NA' === $time_slot ) ) {

				$time_slot_arr = explode( ' - ', $time_slot );
				$from_time     = $time_slot_arr[0];
				if ( isset( $time_slot_arr[1] ) ) {
					$to_time = $time_slot_arr[1];
				} else {
					$to_time = '00';
				}				

				$min_time_on_last_slot = apply_filters( 'orddd_min_delivery_on_last_slot', false );
				if ( $min_time_on_last_slot ) {
					$delivery_time = strtotime( $delivery_date . " " . $to_time );
				} else {
					$delivery_time = strtotime( $delivery_date . " " . $from_time );   
				}
			} else {
				$delivery_time = $delivery_time + 24 * 60 * 60 ;
			}
			 
		} else {
			$delivery_time = $delivery_time + 24 * 60 * 60 ; 
		}

		if ( $min_time_in_secs > 0 ) {
			$delivery_time = $delivery_time - $min_time_in_secs;
		}

		if ( $current_time > $delivery_time ) {
			if ( empty( $time_slot_arr ) ) {
				$message = __( 'The cut-off time for the selected date has expired. Please select another delivery date.', 'order-delivery-date' );
			} else {
				$message = __( 'The selected time slot has expired. Please select another time slot for delivery.', 'order-delivery-date' );
			}
			wc_add_notice( $message, $notice_type = 'error' );
		}
	}

	/**
	 * Check whether a submitted time slot exists in the configured slot log and is
	 * applicable to the given weekday. Used to reject fabricated / unavailable
	 * slots on the server (security finding SEC-002). Both the submitted slot and
	 * the stored slot keys are normalised through strtotime()/date( 'G:i' ) so that
	 * 12h/24h and leading-zero variations compare equal.
	 *
	 * @param string $time_slot Submitted time slot label, e.g. "10:00 - 12:00".
	 * @param int    $weekday   Weekday index (0 = Sunday) of the delivery date.
	 * @return bool
	 */
	public static function orddd_lite_is_valid_time_slot( $time_slot, $weekday ) {
		$log = get_option( 'orddd_lite_delivery_time_slot_log' );
		if ( in_array( $log, array( '', 'null', '{}', '[]', false ), true ) ) {
			return false;
		}
		$log_arr = json_decode( $log );
		if ( ! is_array( $log_arr ) ) {
			return false;
		}

		$parts = explode( ' - ', $time_slot );
		$from  = date( 'G:i', strtotime( $parts[0] ) ); // phpcs:ignore
		if ( isset( $parts[1] ) && '' !== $parts[1] ) {
			$selected = $from . ' - ' . date( 'G:i', strtotime( $parts[1] ) ); // phpcs:ignore
		} else {
			$selected = $from;
		}

		foreach ( $log_arr as $v ) {
			$ft = date( 'G:i', strtotime( $v->fh . ':' . trim( $v->fm ) ) ); // phpcs:ignore
			if ( 00 != $v->th ) { // phpcs:ignore
				$key = $ft . ' - ' . date( 'G:i', strtotime( $v->th . ':' . trim( $v->tm ) ) ); // phpcs:ignore
			} else {
				$key = $ft;
			}

			if ( $selected !== $key ) {
				continue;
			}

			// Check weekday applicability. dd is either a JSON array or a single value.
			$dd   = isset( $v->dd ) ? $v->dd : 'all';
			$days = json_decode( $dd );
			if ( ! is_array( $days ) ) {
				$days = array( $dd );
			}
			if ( in_array( 'all', $days, true ) || in_array( 'orddd_lite_weekday_' . $weekday, $days, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Display Delivery Date on Order Recieved Page
	 *
	 * @hook woocommerce_order_details_after_order_table
	 *
	 * @globals array orddd_lite_date_formats Date Format array
	 *
	 * @param resource $order Order Object.
	 * @since 1.0
	 */
	public static function orddd_lite_add_delivery_date_to_order_page_woo( $order ) {
		global $orddd_lite_date_formats;
		if ( version_compare( get_option( 'woocommerce_version' ), '3.0.0', '>=' ) ) {
			$order_id = $order->get_id();
		} else {
			$order_id = $order->id;
		}
		$delivery_date_formatted = Orddd_Lite_Common::orddd_lite_get_order_delivery_date( $order_id );
		if ( '' !== $delivery_date_formatted ) {
			// phpcs:ignore
			echo '<p><strong>' . __( get_option( 'orddd_lite_delivery_date_field_label' ), 'order-delivery-date' ) . ':</strong> ' . $delivery_date_formatted . '</p>';
		}
	}

	/**
	 * Display Time Slot on Order Recieved Page
	 *
	 * @hook woocommerce_order_details_after_order_table
	 *
	 * @globals array orddd_lite_date_formats Date Format array
	 *
	 * @param resource $order Order Object.
	 * @since
	 */
	public static function orddd_lite_add_time_slot_to_order_page_woo( $order ) {
		if ( version_compare( get_option( 'woocommerce_version' ), '3.0.0', '>=' ) ) {
			$order_id = $order->get_id();
		} else {
			$order_id = $order->id;
		}

		$order_page_time_slot = Orddd_Lite_Common::orddd_get_order_timeslot( $order_id );
		$time_field_label     = '' !== get_option( 'orddd_lite_delivery_timeslot_field_label' ) ? get_option( 'orddd_lite_delivery_timeslot_field_label' ) : 'Time Slot';
		if ( '' !== $order_page_time_slot ) {
			echo '<p><strong>' . __( $time_field_label, 'order-delivery-date' ) . ':</strong> ' . $order_page_time_slot . '</p>'; // phpcs:ignore
		}
	}

	/**
	 * Add Time slot drop down on select of the date on checkout page
	 *
	 * @hook wp_ajax_nopriv_check_for_time_slot_orddd
	 * @hook wp_ajax_check_for_time_slot_orddd
	 *
	 * @globals array $orddd_weekdays Weekdays array
	 * @globals resource $wpdb WordPress Object
	 *
	 * @since
	 */
	public static function check_for_time_slot_orddd() {

		$time_format_to_show = Orddd_Lite_Common::orddd_lite_get_time_format();

		// Time slot in Session variable.
		$session_time_slot = '';
		if ( isset( $_POST['time_slot_session'] ) ) { // phpcs:ignore
			$session_time_slot = $_POST['time_slot_session']; // phpcs:ignore
		}

		// Time slot selected for the order. This is for the edit order page in admin.
		// The order's saved slot is only revealed to the shop staff editing that order, or to the
		// logged-in customer who owns it. Anyone else gets the plain slot list with nothing pre-selected.
		$time_slot_for_order = '';
		if ( isset( $_POST['order_id'] ) ) { // phpcs:ignore
			$order_id = absint( wp_unslash( $_POST['order_id'] ) ); // phpcs:ignore
			$order    = $order_id ? wc_get_order( $order_id ) : false;

			if ( $order ) {
				$can_view = false;

				if ( current_user_can( 'edit_shop_order', $order_id ) ) {
					// Admin edit-order screen: require the nonce issued for that screen.
					$can_view = isset( $_POST['timeslot_nonce'] ) // phpcs:ignore
						&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['timeslot_nonce'] ) ), 'orddd_lite_timeslot_order' ); // phpcs:ignore
				} elseif ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) {
					// Customer looking at their own order.
					$can_view = true;
				}

				if ( $can_view ) {
					$time_slot_for_order = Orddd_Lite_Common::orddd_get_order_timeslot( $order_id );
				}
			}
		}

		$time_slots_to_show_timestamp = Orddd_Lite_Common::orddd_lite_get_timeslot_display( $time_slot_for_order );

		$auto_populate_time_slot = get_option( 'orddd_auto_populate_first_available_time_slot' );
		asort( $time_slots_to_show_timestamp );
		if ( isset( $time_slots_to_show_timestamp['asap'] ) ) {
			$asap_value  = $time_slots_to_show_timestamp['asap'];
			$merge_array = array( 'asap' => $asap_value );
			unset( $time_slots_to_show_timestamp['asap'] );
			$time_slots_to_show_timestamp = array_merge( $merge_array, $time_slots_to_show_timestamp );
		}

		if ( is_array( $time_slots_to_show_timestamp ) && count( $time_slots_to_show_timestamp ) > 1 ) {
			unset( $time_slots_to_show_timestamp['NA'] );
		}

		// Additional time slot to check.
		$additional_time_slot = '';
		if ( has_filter( 'orddd_populate_delivery_time' ) ) {
			$additional_time_slot_str = apply_filters( 'orddd_populate_delivery_time', '' );

			$additional_time_slot_arr = explode( ' - ', $additional_time_slot_str );
			$ft                       = '';
			if ( isset( $additional_time_slot_arr[0] ) ) {
				$ft = date( $time_format_to_show, strtotime( $additional_time_slot_arr[0] ) ); //phpcs:ignore
			}

			if ( isset( $additional_time_slot_arr[1] ) ) {
				$tt                   = date( $time_format_to_show, strtotime( $additional_time_slot_arr[1] ) ); //phpcs:ignore
				$additional_time_slot = $ft . ' - ' . $tt;
			} else {
				$additional_time_slot = $ft;
			}
		}

		$i             = 1;
		$time_slot_var = '';
		// Changing the seperator for time slots from comma(,) to backslash(/) to avoid conflicts with the
		// decimal seperator and thousand seperator.
		$time_slot_var .= 'select/';

		foreach ( $time_slots_to_show_timestamp as $key => $value ) {

			$sel = '';
			if ( '' !== $additional_time_slot && $key === $additional_time_slot ) {
				$sel = 'selected';
			} elseif ( '' !== $session_time_slot && $key === $session_time_slot ) {
				$sel = 'selected';
			} elseif ( ( '' !== $time_slot_for_order && $key === $time_slot_for_order ) ) {
				$sel = 'selected';
			} elseif ( 1 === $i && 'on' === get_option( 'orddd_lite_auto_populate_first_available_time_slot' ) ) {
				$sel = 'selected';
			}

			$current_date = isset( $_POST['current_date'] ) ? $_POST['current_date'] : false; //phpcs:ignore

			$timeslot_charges = Orddd_Lite_Common::orddd_lite_get_timeslot_charges( $key, $current_date );

			$timeslot_charges_label = '';
			if ( '' !== $timeslot_charges ) {
				$timeslot_charges_label = '(' . $timeslot_charges . ')';
				if ( has_filter( 'orddd_timeslot_charges_label' ) ) {
					$timeslot_charges_label = apply_filters( 'orddd_timeslot_charges_label', $timeslot_charges_label );
				}
			}

			$key_i18n = '';
			if ( 'asap' !== $key && 'NA' !== $key ) {

				if ( 'h:i A' === $time_format_to_show ) {
					$key = Orddd_Lite_Common::orddd_lite_change_time_slot_format( $key, $time_format_to_show );
				}

				$time_arr = explode( ' - ', $key );

				$from_time = date_i18n( $time_format_to_show, strtotime( $current_date . ' ' . $time_arr[0] ) );
				if ( isset( $time_arr[1] ) ) {
					$to_time  = date_i18n( $time_format_to_show, strtotime( $current_date . ' ' . $time_arr[1] ) );
					$key_i18n = $from_time . ' - ' . $to_time;
				} else {
					$key_i18n = $from_time;
				}
			}

			if ( '' !== $sel ) {
				$time_slot_var .= $key . '_' . $key_i18n . '_' . $timeslot_charges_label . '_' . $sel . '/';
			} else {
				$time_slot_var .= $key . '_' . $key_i18n . '_' . $timeslot_charges_label . '/';
			}

			$i++;
		}

		$time_slot_var = substr( $time_slot_var, 0, strlen( $time_slot_var ) - 1 );
		wp_send_json( $time_slot_var );
		die();
	}

	/**
	 * Add time slot charges on cart & checkout.
	 *
	 * @param WC_Cart $cart Cart object.
	 * @return void
	 */
	public static function orddd_lite_add_delivery_date_fee( $cart ) {
		global $woocommerce, $orddd_lite_weekdays, $wpdb;
		$gmt = false;
		if ( has_filter( 'orddd_gmt_calculations' ) ) {
			$gmt = apply_filters( 'orddd_gmt_calculations', '' );
		}

		$current_time  = current_time( 'timestamp', $gmt ); //phpcs:ignore
		$delivery_date = '';
		$time_slot     = '';
		$total_fees    = 0;
		
		// Security (SEC-002): post_data is only the authoritative source during the
		// update_order_review AJAX, where the real checkout fields are not posted at
		// top level. On the final checkout submission the real h_deliverydate /
		// orddd_lite_time_slot fields ARE posted at top level and are what get saved on
		// the order, so they must take precedence. Parsing post_data first allowed an
		// attacker to send a cheap/free slot in post_data (dropping the fee) while the
		// real, paid slot was still saved against the order. Only trust post_data when
		// the real fields are absent from the request.
		$orddd_has_real_fields = ( isset( $_POST['h_deliverydate'] ) || isset( $_POST['orddd_lite_time_slot'] ) ); // phpcs:ignore

		if ( isset( $_POST['post_data'] ) && ! $orddd_has_real_fields ) { // phpcs:ignore

			$delivery_date_type = preg_match( '/h_deliverydate=(.*?)&/', $_POST['post_data'], $matches ); // phpcs:ignore
			if ( isset( $matches[1] ) ) {
				$delivery_date = $matches[1];
			}

			$time_slot_type = preg_match( '/&orddd_lite_time_slot=(.*?)&/', $_POST['post_data'], $matches ); // phpcs:ignore

			if ( isset( $matches[1] ) ) {
				$time_slot = urldecode( $matches[1] );
			}
		}

		$delivery_on_cart = get_option( 'orddd_lite_delivery_date_on_cart_page' );
		$is_cart          = is_cart();
		
		if ( version_compare( get_bloginfo( 'version' ), '4.7.0', '>=' ) ) {
			$is_ajax = wp_doing_ajax();
		} else {
			$is_ajax = is_ajax();
		}
		
		
		if ( '' === $delivery_date ) {
			// WooCommerce rebuilds the cart form on every update & posts empty values, so use the session for those.
			// An empty date posted along with a time slot means that the customer has cleared the date.
			if ( isset( $_POST['h_deliverydate'] ) && ( ! $is_cart || '' !== $_POST['h_deliverydate'] || ! empty( $_POST['orddd_lite_time_slot'] ) ) ) { // phpcs:ignore
				$delivery_date = sanitize_text_field( wp_unslash( $_POST['h_deliverydate'] ) ); // phpcs:ignore
				if ( $is_cart && 'on' === $delivery_on_cart ) {
					WC()->session->set( 'h_deliverydate', $delivery_date );
				}
			} elseif ( ( $is_cart || $is_ajax ) && 'on' === $delivery_on_cart && WC()->session->get( 'h_deliverydate' ) ) {
				$delivery_date = WC()->session->get( 'h_deliverydate' );
			} elseif ( function_exists( 'wc_is_block_cart' ) && wc_is_block_cart() ) {
				$delivery_date = WC()->session->get( 'h_deliverydate' );
			} elseif ( function_exists( 'wc_is_block_checkout' ) && wc_is_block_checkout() ) {
				$delivery_date = WC()->session->get( 'h_deliverydate' );
			} elseif ( ! $is_cart ) {
				$delivery_date = WC()->session->get( 'h_deliverydate' );
			} else {
				$delivery_date = '';
			}
		}

		if ( '' === $time_slot ) {
			if ( isset( $_POST['orddd_lite_time_slot'] ) && ( ! $is_cart || '' !== $_POST['orddd_lite_time_slot'] ) ) { // phpcs:ignore
				$time_slot = sanitize_text_field( wp_unslash( $_POST['orddd_lite_time_slot'] ) ); // phpcs:ignore
				if ( $is_cart && 'on' === $delivery_on_cart ) {
					WC()->session->set( 'orddd_lite_time_slot', $time_slot );
				}
			} elseif ( ( $is_cart || $is_ajax ) && 'on' === $delivery_on_cart && WC()->session->get( 'orddd_lite_time_slot' ) ) {
				$time_slot = WC()->session->get( 'orddd_lite_time_slot' );
			} elseif ( function_exists( 'wc_is_block_cart' ) && wc_is_block_cart() ) {
				$time_slot = WC()->session->get( 'orddd_lite_time_slot' );
			} elseif ( function_exists( 'wc_is_block_checkout' ) && wc_is_block_checkout() ) {
				$time_slot = WC()->session->get( 'orddd_lite_time_slot' );
			} elseif ( ! $is_cart ) {
				$time_slot = WC()->session->get( 'orddd_lite_time_slot' );
			} else {
				$time_slot = '';
			}
		}

		if ( '' !== $time_slot && 'choose' !== $time_slot && 'NA' !== $time_slot && 'select' !== $time_slot && ! is_null( $time_slot ) ) {
			$time_slot_arr = explode( ' - ', $time_slot );
			$from_time     = date( 'G:i', strtotime( $time_slot_arr[0] ) ); //phpcs:ignore
			if ( isset( $time_slot_arr[1] ) && '' !== $time_slot_arr[1] ) {
				$to_time           = date( 'G:i', strtotime( $time_slot_arr[1] ) ); //phpcs:ignore
				$timeslot_selected = $from_time . ' - ' . $to_time;
			} else {
				$timeslot_selected = $from_time;
			}

			$time_slot_fees_to_add = 0;

			$timeslot_log_arr   = array();
			$delivery_dates_arr = array();
			$temp_date_arr      = array();

			$timeslot_log_str = get_option( 'orddd_lite_delivery_time_slot_log' );
			if ( 'null' == $timeslot_log_str || '' == $timeslot_log_str || '{}' == $timeslot_log_str || '[]' == $timeslot_log_str ) { //phpcs:ignore
				$timeslot_log_arr = array();
			} else {
				$timeslot_log_arr = json_decode( $timeslot_log_str );
			}

			$date_to_check = ! empty( $delivery_date ) ? date( 'n-j-Y', strtotime( $delivery_date ) ) : ''; //phpcs:ignore
			foreach ( $timeslot_log_arr as $k => $v ) {
				$ft = $v->fh . ':' . trim( $v->fm );
				if ( $v->th != 00 ) { //phpcs:ignore
					$tt            = $v->th . ':' . trim( $v->tm );
					$time_slot_key = $ft . ' - ' . $tt;
				} else {
					$time_slot_key = $ft;
				}

				$weekday = ! empty( $delivery_date ) ? date( 'w', strtotime( $delivery_date ) ) : ''; //phpcs:ignore
				if ( gettype( json_decode( $v->dd ) ) === 'array' && count( json_decode( $v->dd ) ) > 0 ) {
					$dd = json_decode( $v->dd );
					foreach ( $dd as $dkey => $dval ) {
						if ( $timeslot_selected === $time_slot_key && ( 'orddd_lite_weekday_' . $weekday === $dval || 'all' === $dval ) ) {
							$additional_charges       = $v->additional_charges;
							$additional_charges_label = $v->additional_charges_label;
							if ( $additional_charges > 0 && '' !== $additional_charges ) {
								if ( $time_slot_fees_to_add < $additional_charges ) {
									$time_slot_fees_to_add = $additional_charges;
									if ( isset( $additional_charges_label ) && '' !== $additional_charges_label ) {
										$time_slot_charges_label = $additional_charges_label;
									} else {
										$time_slot_charges_label = 'Time Slot Charges';
									}
								}
							}
						}
					}
				} else {
					if ( $timeslot_selected === $time_slot_key && ( 'orddd_lite_weekday_' . $weekday === $v->dd || 'all' === $v->dd ) ) {
						$additional_charges       = $v->additional_charges;
						$additional_charges_label = $v->additional_charges_label;
						if ( $additional_charges > 0 && '' !== $additional_charges ) {
							if ( $time_slot_fees_to_add < $additional_charges ) {
								$time_slot_fees_to_add = $additional_charges;
								if ( isset( $additional_charges_label ) && '' !== $additional_charges_label ) {
									$time_slot_charges_label = $additional_charges_label;
								} else {
									$time_slot_charges_label = 'Time Slot Charges';
								}
							}
						}
					}
				}
			}

			if ( $time_slot_fees_to_add > 0 && '' !== $time_slot_fees_to_add ) {
				if ( is_object( $cart ) ) {
					$cart->add_fee( __( $time_slot_charges_label, 'order-delivery-date' ), $time_slot_fees_to_add, false ); //phpcs:ignore
				}
			}

			WC()->session->set( '_total_delivery_charges', $time_slot_fees_to_add );
		}
	}

	/**
	 * Add hidden fields on the Cart page.
	 *
	 * @hook woocommerce_after_cart_table
	 *
	 * @since 3.16.0
	 */
	public static function orddd_lite_show_hidden_fields() {
		echo '<input type="hidden" name="h_deliverydate" id="hidden_deliverydate" value="">';
		echo '<input type="hidden" name="orddd_lite_time_slot" id="hidden_timeslot" value="">';
	}
}
$orddd_lite_process = new Orddd_Lite_Process();
