<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Interest_Scorer' ) ) {
	class Wpcrc_Interest_Scorer {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Recompute interest scores for all users from behavioral data.
		 * Called via cron (hourly).
		 */
		public static function compute_all_scores( $batch_size = 500 ) {
			global $wpdb;

			// Table names are built from $wpdb->prefix + hardcoded constant — not user input.
			$behavior_table = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
			$scores_table   = esc_sql( Wpcrc_Helper::table( 'scores' ) );
			$weights        = Wpcrc_Helper::get_signal_weights();
			$lambda         = Wpcrc_Helper::get_time_decay_lambda();
			$now            = time();
			$cutoff         = gmdate( 'Y-m-d H:i:s', strtotime( '-90 days' ) );

			// Get distinct user+product pairs with aggregated stats.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for distinct user and product behavior stats.
			$pairs = $wpdb->get_results( $wpdb->prepare(
				"SELECT user_id, product_id,
					SUM(CASE WHEN behavior_type = 'product_view' THEN 1 ELSE 0 END) AS view_count,
					SUM(CASE WHEN behavior_type = 'product_view' THEN duration_seconds ELSE 0 END) AS total_view_seconds,
					MAX(CASE WHEN behavior_type = 'wishlist_add' THEN 1 ELSE 0 END) AS wishlist_added,
					MAX(CASE WHEN behavior_type = 'compare_add' THEN 1 ELSE 0 END) AS compared,
					MAX(CASE WHEN behavior_type = 'add_to_cart' THEN 1 ELSE 0 END) AS carted,
					MAX(CASE WHEN behavior_type = 'purchase' THEN 1 ELSE 0 END) AS purchased,
					MAX(created_at) AS last_interaction
				FROM {$behavior_table}
				WHERE created_at > %s
				GROUP BY user_id, product_id
				LIMIT %d",
				$cutoff,
				$batch_size
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( empty( $pairs ) ) {
				return 0;
			}

			// Collect all user_id + product_id pairs for batch event fetch.
			$conditions_sql = implode( ' OR ', array_fill( 0, count( $pairs ), '(user_id = %d AND product_id = %d)' ) );
			$params         = [ $cutoff ];

			foreach ( $pairs as $pair ) {
				$params[] = (int) $pair->user_id;
				$params[] = (int) $pair->product_id;
			}

			// Single batch query to get all raw events for decay scoring.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for batch fetching raw behavior events.
			$all_events = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT user_id, product_id, behavior_type, duration_seconds, created_at
					FROM {$behavior_table}
					WHERE created_at > %s
					AND ({$conditions_sql})
					ORDER BY user_id, product_id",
					$params
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			// Group events by user_id + product_id.
			$events_map = [];

			foreach ( $all_events as $event ) {
				$key                  = $event->user_id . '_' . $event->product_id;
				$events_map[ $key ][] = $event;
			}

			$values = [];

			foreach ( $pairs as $pair ) {
				$key    = $pair->user_id . '_' . $pair->product_id;
				$events = $events_map[ $key ] ?? [];
				$score  = 0.0;

				foreach ( $events as $event ) {
					$weight     = $weights[ $event->behavior_type ] ?? 0;
					$event_time = strtotime( $event->created_at );
					$days_ago   = max( 0, ( $now - $event_time ) / DAY_IN_SECONDS );
					$decay      = exp( - $lambda * $days_ago );
					$score      += $weight * $decay;
				}

				$score      = round( $score, 4 );
				$updated_at = current_time( 'mysql' );

				$values[] = [
					'user_id'            => (int) $pair->user_id,
					'product_id'         => (int) $pair->product_id,
					'score'              => (float) $score,
					'view_count'         => (int) $pair->view_count,
					'total_view_seconds' => (int) $pair->total_view_seconds,
					'wishlist_added'     => (int) $pair->wishlist_added,
					'compared'           => (int) $pair->compared,
					'carted'             => (int) $pair->carted,
					'purchased'          => (int) $pair->purchased,
					'last_interaction'   => $pair->last_interaction,
					'updated_at'         => $updated_at,
				];
			}

			if ( ! empty( $values ) ) {
				foreach ( array_chunk( $values, 50 ) as $chunk ) {
					$values_sql   = esc_sql( implode( ',', array_fill( 0, count( $chunk ), '(%d, %d, %f, %d, %d, %d, %d, %d, %d, %s, %s)' ) ) );
					$chunk_params = [];

					foreach ( $chunk as $row ) {
						array_push(
							$chunk_params,
							$row['user_id'],
							$row['product_id'],
							$row['score'],
							$row['view_count'],
							$row['total_view_seconds'],
							$row['wishlist_added'],
							$row['compared'],
							$row['carted'],
							$row['purchased'],
							$row['last_interaction'],
							$row['updated_at']
						);
					}

					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table batch upsert for user interest scores.
					$wpdb->query( $wpdb->prepare(
						"INSERT INTO {$scores_table} (user_id, product_id, interest_score, view_count, total_view_seconds, wishlist_added, compared, carted, purchased, last_interaction, updated_at)
						VALUES {$values_sql}
						ON DUPLICATE KEY UPDATE
							interest_score = VALUES(interest_score),
							view_count = VALUES(view_count),
							total_view_seconds = VALUES(total_view_seconds),
							wishlist_added = VALUES(wishlist_added),
							compared = VALUES(compared),
							carted = VALUES(carted),
							purchased = VALUES(purchased),
							last_interaction = VALUES(last_interaction),
							updated_at = VALUES(updated_at)",
						$chunk_params
					) );
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				}
			}

			return count( $values );
		}

		/**
		 * Get personalized recommendations for a user based on interest scores.
		 */
		public static function get_personalized( $user_id, $limit = 8, $exclude = [] ) {
			global $wpdb;

			$table = esc_sql( Wpcrc_Helper::table( 'scores' ) );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! empty( $exclude ) ) {
				$exclude_ids  = array_map( 'absint', $exclude );
				$placeholders = implode( ',', array_fill( 0, count( $exclude_ids ), '%d' ) );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for personalized recommendations with exclusions.
				$results = $wpdb->get_results( $wpdb->prepare(
					"SELECT product_id, interest_score
					FROM {$table}
					WHERE user_id = %d AND purchased = 0 AND product_id NOT IN ({$placeholders})
					ORDER BY interest_score DESC
					LIMIT %d",
					array_merge( [ (int) $user_id ], $exclude_ids, [ (int) $limit ] )
				) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for personalized recommendations.
				$results = $wpdb->get_results( $wpdb->prepare(
					"SELECT product_id, interest_score
					FROM {$table}
					WHERE user_id = %d AND purchased = 0
					ORDER BY interest_score DESC
					LIMIT %d",
					(int) $user_id,
					(int) $limit
				) );
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

			$product_ids = [];

			foreach ( $results as $row ) {
				$product = wc_get_product( $row->product_id );

				if ( $product && $product->is_purchasable() && $product->is_in_stock() ) {
					$product_ids[] = (int) $row->product_id;
				}
			}

			return $product_ids;
		}
	}

	function Wpcrc_Interest_Scorer() {
		return Wpcrc_Interest_Scorer::instance();
	}
}
