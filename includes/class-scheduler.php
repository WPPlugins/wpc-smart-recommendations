<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Scheduler' ) ) {
	class Wpcrc_Scheduler {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			add_action( 'wpcrc_compute_recommendations', [ $this, 'compute' ] );
			add_action( 'wpcrc_cleanup_expired', [ $this, 'cleanup' ] );
			add_action( 'wpcrc_aggregate_scores', [ $this, 'aggregate' ] );
		}

		/**
		 * Compute recommendation pairs (runs twice daily).
		 */
		public function compute() {
			$copurchase_count = Wpcrc_Algorithms::compute_copurchase( 200, 90 );
			$coview_count     = Wpcrc_Algorithms::compute_coview( 30 );
			$cat_count        = Wpcrc_Algorithms::compute_category_affinity( 30 );
			$wishlist_count   = Wpcrc_Algorithms::compute_wishlist( 60 );
			$compare_count    = Wpcrc_Algorithms::compute_compare( 60 );

			$window = absint( Wpcrc_Helper::get_setting( 'trending_window', 14 ) );
			Wpcrc_Algorithms::compute_trending( $window );

			do_action( 'wpcrc_after_compute', [
				'copurchase'        => $copurchase_count,
				'coview'            => $coview_count,
				'category_affinity' => $cat_count,
				'wishlist'          => $wishlist_count,
				'compare'           => $compare_count,
			] );
		}

		/**
		 * Cleanup expired data (runs daily).
		 */
		public function cleanup() {
			global $wpdb;

			$now = current_time( 'mysql' );

			// Remove expired recommendation pairs.
			$pairs_table = esc_sql( Wpcrc_Helper::table( 'pairs' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table deletion for expired recommendation pairs.
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"DELETE FROM {$pairs_table} WHERE expires_at < %s",
					$now
				)
			);

			// Remove old behavioral data (configurable retention period).
			$behavior_table = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
			$retention      = absint( Wpcrc_Helper::get_setting( 'behavior_retention', 30 ) );
			$cutoff         = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention} days" ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table deletion for old behavioral data.
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"DELETE FROM {$behavior_table} WHERE created_at < %s",
					$cutoff
				)
			);

			// Remove old session data (90 days).
			$sessions_table = esc_sql( Wpcrc_Helper::table( 'sessions' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table deletion for old session data.
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"DELETE FROM {$sessions_table} WHERE started_at < %s",
					$cutoff
				)
			);

			do_action( 'wpcrc_after_cleanup' );
		}

		/**
		 * Aggregate interest scores (runs hourly).
		 */
		public function aggregate() {
			$count = Wpcrc_Interest_Scorer::compute_all_scores( 500 );
			do_action( 'wpcrc_after_aggregate', $count );
		}
	}

	function Wpcrc_Scheduler() {
		return Wpcrc_Scheduler::instance();
	}
}
