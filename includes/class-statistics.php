<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Statistics' ) ) {
	class Wpcrc_Statistics {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			add_action( 'wp_ajax_wpcrc_get_stats', [ $this, 'ajax_get_stats' ] );
			add_action( 'wc_ajax_wpcrc_track_stat', [ $this, 'ajax_track_stat' ] );

			// Mark cart items from recommendations
			add_action( 'wc_ajax_wpcrc_mark_cart_source', [ $this, 'ajax_mark_cart_source' ] );

			// Persist recommendation source flag in cart item data
			add_filter( 'woocommerce_add_cart_item_data', [ $this, 'add_cart_item_source' ], 10, 2 );

			// Copy source flag from cart item to order item meta
			add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'save_order_item_source' ], 10, 4 );

			// Track purchases — only count attributed revenue
			add_action( 'woocommerce_order_status_completed', [ $this, 'track_purchase' ] );
			add_action( 'woocommerce_order_status_processing', [ $this, 'track_purchase' ] );
		}

		/**
		 * AJAX: Mark products in cart session as sourced from recommendations.
		 */
		public function ajax_mark_cart_source() {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public AJAX endpoint marking cart item source from cached pages.
			$product_ids = array_map( 'absint', (array) ( wp_unslash( $_POST['product_ids'] ?? [] ) ) );

			if ( empty( $product_ids ) ) {
				wp_send_json_error();
			}

			// Store in WC session so the add_cart_item_data filter can read it
			$existing = WC()->session ? WC()->session->get( 'wpcrc_sources', [] ) : [];
			$merged   = array_unique( array_merge( $existing, $product_ids ) );

			if ( WC()->session ) {
				WC()->session->set( 'wpcrc_sources', $merged );
			}

			wp_send_json_success();
		}

		/**
		 * Add recommendation source flag to cart item data.
		 * Triggered when product is added to cart.
		 */
		public function add_cart_item_source( $cart_item_data, $product_id ) {
			// Check URL param (non-AJAX add-to-cart).
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading URL parameter when item is added to cart.
			if ( ! empty( $_REQUEST['wpcrc_source'] ) ) {
				$cart_item_data['_wpcrc_source'] = 1;

				return $cart_item_data;
			}

			// Check WC session (AJAX add-to-cart marked by frontend JS)
			if ( WC()->session ) {
				$sources = WC()->session->get( 'wpcrc_sources', [] );

				if ( in_array( $product_id, $sources, true ) ) {
					$cart_item_data['_wpcrc_source'] = 1;

					// Remove from session after use
					$sources = array_diff( $sources, [ $product_id ] );
					WC()->session->set( 'wpcrc_sources', array_values( $sources ) );
				}
			}

			return $cart_item_data;
		}

		/**
		 * Copy recommendation source from cart item to order item meta.
		 */
		public function save_order_item_source( $item, $cart_item_key, $values, $order ) {
			if ( ! empty( $values['_wpcrc_source'] ) ) {
				$item->add_meta_data( '_wpcrc_source', 1, true );
			}
		}

		/**
		 * Track purchase stats — only count items attributed to recommendations.
		 * Records purchase count and attributed revenue.
		 */
		public function track_purchase( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				return;
			}

			// Prevent double-counting
			if ( $order->get_meta( '_wpcrc_stats_tracked' ) ) {
				return;
			}

			$attributed_revenue = 0.0;
			$attributed_count   = 0;

			foreach ( $order->get_items() as $item ) {
				if ( $item->get_meta( '_wpcrc_source' ) ) {
					$attributed_revenue += (float) $item->get_total();
					$attributed_count ++;
				}
			}

			$order->update_meta_data( '_wpcrc_stats_tracked', 1 );

			if ( $attributed_count > 0 ) {
				$order->update_meta_data( '_wpcrc_attributed_revenue', $attributed_revenue );
			}

			$order->save();

			if ( $attributed_count > 0 ) {
				self::record( 'purchase', $attributed_revenue, $attributed_count );
			}
		}

		/**
		 * Record a stat event (impression, click, add_to_cart, purchase).
		 */
		public static function record( $type, $revenue = 0.0, $count = 1 ) {
			global $wpdb;

			$table = esc_sql( Wpcrc_Helper::table( 'stats' ) );
			$today = current_time( 'Y-m-d' );
			$count = max( 1, (int) $count );

			$column_map = [
				'impression'  => 'impressions',
				'click'       => 'clicks',
				'add_to_cart' => 'add_to_carts',
				'purchase'    => 'purchases',
			];

			if ( ! isset( $column_map[ $type ] ) ) {
				return;
			}

			$column = esc_sql( $column_map[ $type ] );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $revenue > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for recording statistics with revenue.
				$wpdb->query(
					$wpdb->prepare(
						"INSERT INTO {$table} (stat_date, {$column}, revenue) VALUES (%s, %d, %f)
						ON DUPLICATE KEY UPDATE {$column} = {$column} + %d, revenue = revenue + %f",
						$today,
						$count,
						(float) $revenue,
						$count,
						(float) $revenue
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for recording statistics.
				$wpdb->query(
					$wpdb->prepare(
						"INSERT INTO {$table} (stat_date, {$column}) VALUES (%s, %d)
						ON DUPLICATE KEY UPDATE {$column} = {$column} + %d",
						$today,
						$count,
						$count
					)
				);
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		/**
		 * AJAX: Track a stat from frontend JS.
		 */
		public function ajax_track_stat() {
			// Origin/Referer check instead of nonce (nonces expire in cached pages).
			// This endpoint only increments counters — no user data mutation.
			if ( ! self::verify_request_origin() ) {
				wp_send_json_error( 'Invalid origin' );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public analytics tracking endpoint; Origin/Referer checked above.
			$type    = sanitize_key( wp_unslash( $_POST['type'] ?? '' ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public analytics tracking endpoint; Origin/Referer checked above.
			$revenue = floatval( wp_unslash( $_POST['revenue'] ?? 0 ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public analytics tracking endpoint; Origin/Referer checked above.
			$count   = absint( wp_unslash( $_POST['count'] ?? 1 ) ) ?: 1;

			if ( ! in_array( $type, [ 'impression', 'click', 'add_to_cart', 'purchase' ], true ) ) {
				wp_send_json_error();
			}

			self::record( $type, $revenue, $count );

			wp_send_json_success();
		}

		/**
		 * AJAX: Get stats data for chart (admin only).
		 */
		public function ajax_get_stats() {
			check_ajax_referer( 'wpcrc_admin_nonce', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( 'Unauthorized' );
			}

			$range     = sanitize_key( wp_unslash( $_POST['range'] ?? '7d' ) );
			$date_from = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? '' ) );
			$date_to   = sanitize_text_field( wp_unslash( $_POST['date_to'] ?? '' ) );

			if ( $range === 'custom' && $date_from && $date_to ) {
				$start = $date_from;
				$end   = $date_to;
			} elseif ( $range === '30d' ) {
				$start = gmdate( 'Y-m-d', strtotime( '-30 days' ) );
				$end   = current_time( 'Y-m-d' );
			} else {
				$start = gmdate( 'Y-m-d', strtotime( '-7 days' ) );
				$end   = current_time( 'Y-m-d' );
			}

			$data = self::get_range( $start, $end );

			wp_send_json_success( $data );
		}

		/**
		 * Get stats for a date range, filling gaps with zeros.
		 */
		public static function get_range( $start, $end ) {
			global $wpdb;

			$table   = esc_sql( Wpcrc_Helper::table( 'stats' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for fetching statistics date range.
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT stat_date, impressions, clicks, add_to_carts, purchases, revenue
				FROM {$table}
				WHERE stat_date BETWEEN %s AND %s
				ORDER BY stat_date ASC",
					$start,
					$end
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			// Build lookup
			$lookup = [];
			foreach ( $results as $row ) {
				$lookup[ $row->stat_date ] = $row;
			}

			// Fill gaps
			$data   = [];
			$period = new DatePeriod(
				new DateTime( $start ),
				new DateInterval( 'P1D' ),
				( new DateTime( $end ) )->modify( '+1 day' )
			);

			foreach ( $period as $date ) {
				$d   = $date->format( 'Y-m-d' );
				$row = $lookup[ $d ] ?? null;

				$data[] = [
					'date'         => $d,
					'impressions'  => (int) ( $row->impressions ?? 0 ),
					'clicks'       => (int) ( $row->clicks ?? 0 ),
					'add_to_carts' => (int) ( $row->add_to_carts ?? 0 ),
					'purchases'    => (int) ( $row->purchases ?? 0 ),
					'revenue'      => (float) ( $row->revenue ?? 0 ),
				];
			}

			// Totals
			$totals = [
				'impressions'  => array_sum( array_column( $data, 'impressions' ) ),
				'clicks'       => array_sum( array_column( $data, 'clicks' ) ),
				'add_to_carts' => array_sum( array_column( $data, 'add_to_carts' ) ),
				'purchases'    => array_sum( array_column( $data, 'purchases' ) ),
				'revenue'      => array_sum( array_column( $data, 'revenue' ) ),
			];

			$totals['ctr'] = $totals['impressions'] > 0
				? round( ( $totals['clicks'] / $totals['impressions'] ) * 100, 2 )
				: 0;

			$totals['conversion_rate'] = $totals['clicks'] > 0
				? round( ( $totals['purchases'] / $totals['clicks'] ) * 100, 2 )
				: 0;

			return [
				'daily'  => $data,
				'totals' => $totals,
			];
		}

		/**
		 * Verify that the request originates from this site.
		 * Used instead of nonce for cache-compatible analytics endpoints.
		 *
		 * @return bool True if origin matches site host or is indeterminate.
		 */
		protected static function verify_request_origin() {
			$home_host = wp_parse_url( home_url(), PHP_URL_HOST );

			// Check Origin header (sent by sendBeacon and fetch)
			if ( ! empty( $_SERVER['HTTP_ORIGIN'] ) ) {
				$origin_host = wp_parse_url( sanitize_url( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ), PHP_URL_HOST );

				return $origin_host === $home_host;
			}

			// Fallback to Referer header
			$referer = wp_get_referer();

			if ( $referer ) {
				$referer_host = wp_parse_url( $referer, PHP_URL_HOST );

				return $referer_host === $home_host;
			}

			// No origin info — allow (some browsers/privacy extensions strip these headers)
			return true;
		}
	}

	function Wpcrc_Statistics() {
		return Wpcrc_Statistics::instance();
	}
}
