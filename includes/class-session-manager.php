<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Session_Manager' ) ) {
	class Wpcrc_Session_Manager {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Update session record from tracked events.
		 */
		public static function update_from_events( $session_id, $user_id, $device_type, $events ) {
			global $wpdb;

			$table = esc_sql( Wpcrc_Helper::table( 'sessions' ) );
			$now   = current_time( 'mysql' );

			// Check if session exists.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for checking existing session.
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT * FROM {$table} WHERE session_id = %s",
					$session_id
				)
			);

			$products_viewed = [];
			$total_duration  = 0;
			$categories      = [];

			foreach ( $events as $event ) {
				$type       = $event['t'] ?? '';
				$product_id = absint( $event['p'] ?? 0 );
				$duration   = absint( $event['d'] ?? 0 );

				if ( $type === 'product_view' && $product_id ) {
					$products_viewed[] = $product_id;
					$total_duration    += $duration;

					// Get product categories
					$product = wc_get_product( $product_id );

					if ( $product ) {
						$cats = $product->get_category_ids();

						foreach ( $cats as $cat_id ) {
							$term = get_term( $cat_id, 'product_cat' );

							if ( $term && ! is_wp_error( $term ) ) {
								$slug                = $term->slug;
								$categories[ $slug ] = ( $categories[ $slug ] ?? 0 ) + 1;
							}
						}
					}
				}
			}

			if ( $existing ) {
				// Merge with existing session data
				$existing_cats = json_decode( $existing->categories_viewed, true ) ?: [];

				foreach ( $categories as $slug => $count ) {
					$existing_cats[ $slug ] = ( $existing_cats[ $slug ] ?? 0 ) + $count;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update for session data.
				$wpdb->update( $table, [
					'ended_at'               => $now,
					'total_products_viewed'  => $existing->total_products_viewed + count( $products_viewed ),
					'total_duration_seconds' => $existing->total_duration_seconds + $total_duration,
					'categories_viewed'      => wp_json_encode( $existing_cats ),
				], [ 'session_id' => $session_id ], [ '%s', '%d', '%d', '%s' ], [ '%s' ] );
			} else {
				// Create new session
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert for new session.
				$wpdb->insert( $table, [
					'session_id'             => $session_id,
					'user_id'                => $user_id,
					'device_type'            => $device_type,
					'started_at'             => $now,
					'ended_at'               => $now,
					'total_products_viewed'  => count( $products_viewed ),
					'total_duration_seconds' => $total_duration,
					'categories_viewed'      => wp_json_encode( $categories ),
					'conversion'             => 0,
				], [ '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%d' ] );
			}
		}

		/**
		 * Mark a session as converted (purchase completed).
		 */
		public static function mark_converted( $session_id ) {
			global $wpdb;

			$table = Wpcrc_Helper::table( 'sessions' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update for session conversion.
			$wpdb->update(
				$table,
				[ 'conversion' => 1, 'ended_at' => current_time( 'mysql' ) ],
				[ 'session_id' => $session_id ],
				[ '%d', '%s' ],
				[ '%s' ]
			);
		}
	}

	function Wpcrc_Session_Manager() {
		return Wpcrc_Session_Manager::instance();
	}
}
