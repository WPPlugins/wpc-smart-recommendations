<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Behavior_Tracker' ) ) {
	class Wpcrc_Behavior_Tracker {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			// AJAX handlers for behavioral tracking
			add_action( 'wc_ajax_wpcrc_track', [ $this, 'ajax_track' ] );

			// Hook into WPC plugin events
			add_action( 'woocommerce_add_to_cart', [ $this, 'on_add_to_cart' ], 10, 6 );
			add_action( 'woocommerce_remove_cart_item', [ $this, 'on_remove_from_cart' ], 10, 2 );
			add_action( 'woocommerce_checkout_order_processed', [ $this, 'on_purchase' ], 10, 3 );
		}

		/**
		 * AJAX handler for frontend JS tracker events.
		 * Receives batched events from tracker.js.
		 */
		public function ajax_track() {
			// Respect tracking scope — reject guests when set to logged-in only
			$scope = Wpcrc_Helper::get_setting( 'tracking_scope', 'all' );

			if ( $scope === 'logged_in' && ! is_user_logged_in() ) {
				wp_send_json_error( 'Tracking disabled for guests' );
			}
			$raw  = file_get_contents( 'php://input' );
			$data = json_decode( $raw, true );

			// Fallback: jQuery.post sends form-encoded data, so php://input
			// contains "data=..." which is not valid JSON.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public analytics tracking endpoint; nonces cannot be used due to full page caching.
			if ( ! is_array( $data ) && ! empty( $_POST['data'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public analytics tracking endpoint; nonces cannot be used due to full page caching.
				$data = json_decode( sanitize_text_field( wp_unslash( $_POST['data'] ) ), true );
			}

			if ( ! is_array( $data ) || empty( $data['e'] ) ) {
				wp_send_json_error( 'Invalid data' );
			}

			$session_id  = sanitize_text_field( $data['s'] ?? '' );
			$user_id     = get_current_user_id();
			$device_type = Wpcrc_Helper::get_device_type();

			if ( empty( $session_id ) ) {
				$session_id = Wpcrc_Helper::get_session_id();
			}

			global $wpdb;
			$table = esc_sql( Wpcrc_Helper::table( 'behavior' ) );

			// Client-side event types only.
			// Server-side types (add_to_cart, remove_from_cart, purchase,
			// wishlist_add, wishlist_remove, compare_add) are tracked via
			// WooCommerce action hooks in on_add_to_cart(), on_purchase(), etc.
			$valid_types = [
				'product_view',
				'product_view_long',
				'quick_view',
				'image_zoom',
				'variation_select',
				'review_read',
				'tab_switch',
				'return_visit',
			];

			$values = [];
			$params = [];

			foreach ( $data['e'] as $event ) {
				$type = sanitize_text_field( $event['t'] ?? '' );

				if ( ! in_array( $type, $valid_types, true ) ) {
					continue;
				}

				$product_id = absint( $event['p'] ?? 0 );

				if ( ! $product_id ) {
					continue;
				}

				$behavior_value = isset( $event['v'] ) ? wp_json_encode( $event['v'] ) : null;
				$duration       = absint( $event['d'] ?? 0 );
				$timestamp      = gmdate( 'Y-m-d H:i:s', absint( $event['ts'] ?? time() ) );

				$values[] = '( %s, %d, %d, %s, %s, %d, %s, %s )';
				array_push(
					$params,
					$session_id,
					$user_id,
					$product_id,
					$type,
					$behavior_value,
					$duration,
					$device_type,
					$timestamp
				);
			}

			if ( ! empty( $params ) ) {
				$values_sql = esc_sql( implode( ', ', $values ) );

				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table batch insert for behavioral events.
				$wpdb->query(
					$wpdb->prepare(
						"INSERT INTO {$table} (session_id, user_id, product_id, behavior_type, behavior_value, duration_seconds, device_type, created_at)
						VALUES {$values_sql}",
						$params
					)
				);
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

				// Update session data
				Wpcrc_Session_Manager::update_from_events( $session_id, $user_id, $device_type, $data['e'] );
			}

			wp_send_json_success( [ 'tracked' => count( $values ) ] );
		}

		/**
		 * Track add to cart events (server-side).
		 */
		public function on_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
			$this->record_behavior( $product_id, 'add_to_cart', [
				'quantity'     => $quantity,
				'variation_id' => $variation_id,
			] );
		}

		/**
		 * Track remove from cart events (server-side).
		 */
		public function on_remove_from_cart( $cart_item_key, $cart ) {
			$item = $cart->get_cart_item( $cart_item_key );

			if ( ! empty( $item['product_id'] ) ) {
				$this->record_behavior( $item['product_id'], 'remove_from_cart', [
					'quantity' => $item['quantity'] ?? 1,
				] );
			}
		}

		/**
		 * Track purchase event and mark session as converted.
		 */
		public function on_purchase( $order_id, $posted_data, $order ) {
			$session_id = Wpcrc_Helper::get_session_id();

			foreach ( $order->get_items() as $item ) {
				$this->record_behavior( $item->get_product_id(), 'purchase', [
					'order_id' => $order_id,
					'quantity' => $item->get_quantity(),
				] );
			}

			// Mark session as converted
			Wpcrc_Session_Manager::mark_converted( $session_id );
		}

		/**
		 * Record a single behavioral event (server-side).
		 */
		protected function record_behavior( $product_id, $type, $meta = [] ) {
			global $wpdb;

			$table = Wpcrc_Helper::table( 'behavior' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert for single behavioral event.
			$wpdb->insert( $table, [
				'session_id'       => Wpcrc_Helper::get_session_id(),
				'user_id'          => get_current_user_id(),
				'product_id'       => $product_id,
				'behavior_type'    => $type,
				'behavior_value'   => ! empty( $meta ) ? wp_json_encode( $meta ) : null,
				'duration_seconds' => 0,
				'device_type'      => Wpcrc_Helper::get_device_type(),
				'created_at'       => current_time( 'mysql' ),
			], [ '%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s' ] );
		}
	}

	function Wpcrc_Behavior_Tracker() {
		return Wpcrc_Behavior_Tracker::instance();
	}
}
