<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Helper' ) ) {
	class Wpcrc_Helper {
		protected static $instance = null;
		protected static $settings = [];
		protected static $localization = [];

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			self::$settings     = (array) get_option( 'wpcrc_settings', [] );
			self::$localization = (array) get_option( 'wpcrc_localization', [] );
		}

		public static function get_settings() {
			return apply_filters( 'wpcrc_get_settings', self::$settings );
		}

		public static function get_setting( $name, $default = false ) {
			if ( ! empty( self::$settings ) && isset( self::$settings[ $name ] ) ) {
				$setting = self::$settings[ $name ];
			} else {
				$setting = get_option( 'wpcrc_' . $name, $default );
			}

			return apply_filters( 'wpcrc_get_setting', $setting, $name, $default );
		}

		public static function localization( $key = '', $default = '' ) {
			$str = '';

			if ( ! empty( $key ) && ! empty( self::$localization[ $key ] ) ) {
				$str = self::$localization[ $key ];
			} elseif ( ! empty( $default ) ) {
				$str = $default;
			}

			return apply_filters( 'wpcrc_localization_' . $key, $str );
		}

		public static function sanitize_array( $arr ) {
			foreach ( (array) $arr as $k => $v ) {
				if ( is_array( $v ) ) {
					$arr[ $k ] = self::sanitize_array( $v );
				} else {
					$arr[ $k ] = sanitize_post_field( 'post_content', $v, 0, 'db' );
				}
			}

			return $arr;
		}

		public static function generate_key( $length = 4 ) {
			$key     = '';
			$key_str = 'abcdefghijklmnopqrstuvwxyz0123456789';

			for ( $i = 0; $i < $length; $i ++ ) {
				$key .= $key_str[ random_int( 0, strlen( $key_str ) - 1 ) ];
			}

			if ( is_numeric( $key ) ) {
				$key = self::generate_key( $length );
			}

			return $key;
		}

		/**
		 * Get table name with WP prefix.
		 */
		public static function table( $name ) {
			global $wpdb;

			return $wpdb->prefix . WPCRC_DB_PREFIX . $name;
		}

		/**
		 * Locate a template file.
		 * Checks theme/wpcrc/ first, then plugin templates/ directory.
		 *
		 * @param string $template_name Template filename (e.g. content-product-grid.php).
		 *
		 * @return string Full path to template file.
		 */
		public static function locate_template( $template_name ) {
			// Check theme override: wp-content/themes/{theme}/wpcrc/{template}
			$theme_template = locate_template( 'wpcrc/' . $template_name );

			if ( $theme_template ) {
				return $theme_template;
			}

			// Fallback to plugin templates directory
			return WPCRC_DIR . 'templates/' . $template_name;
		}

		/**
		 * Load a template with given variables.
		 *
		 * @param string $template_name Template filename.
		 * @param array $args Variables to extract into the template scope.
		 */
		public static function get_template( $template_name, $args = [] ) {
			$template = self::locate_template( $template_name );

			if ( ! file_exists( $template ) ) {
				return;
			}

			extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

			include $template;
		}

		/**
		 * Generate a session ID for tracking.
		 */
		public static function get_session_id() {
			if ( ! isset( $_COOKIE['wpcrc_session'] ) ) {
				$session_id = wp_generate_uuid4();

				// HttpOnly = false: JS needs to read/write this cookie for cache-safe session tracking.
				// Session ID is generated client-side when page cache is active.
				setcookie( 'wpcrc_session', $session_id, time() + DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), false );

				return $session_id;
			}

			return sanitize_text_field( wp_unslash( $_COOKIE['wpcrc_session'] ) );
		}

		/**
		 * Detect device type from user agent.
		 */
		public static function get_device_type() {
			if ( ! isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
				return 'desktop';
			}

			$ua = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );

			if ( preg_match( '/Mobile|Android.*Mobile|iPhone|iPod/i', $ua ) ) {
				return 'mobile';
			}

			if ( preg_match( '/iPad|Android(?!.*Mobile)|Tablet/i', $ua ) ) {
				return 'tablet';
			}

			return 'desktop';
		}

		/**
		 * Get default signal weights for interest score computation.
		 */
		public static function get_signal_weights() {
			$defaults = [
				'product_view'      => 1.0,
				'product_view_long' => 3.0,
				'quick_view'        => 1.5,
				'image_zoom'        => 2.0,
				'variation_select'  => 2.5,
				'add_to_cart'       => 5.0,
				'remove_from_cart'  => - 2.0,
				'wishlist_add'      => 4.0,
				'wishlist_remove'   => - 3.0,
				'compare_add'       => 3.0,
				'search_click'      => 2.0,
				'review_read'       => 2.5,
				'return_visit'      => 3.5,
				'purchase'          => 10.0,
			];

			return apply_filters( 'wpcrc_signal_weights', $defaults );
		}

		/**
		 * Get time decay lambda (default: 0.05, half-life ~14 days).
		 */
		public static function get_time_decay_lambda() {
			return (float) apply_filters( 'wpcrc_time_decay_lambda', 0.05 );
		}

		/**
		 * Create all database tables.
		 */
		public static function create_tables() {
			global $wpdb;
			$charset_collate = $wpdb->get_charset_collate();

			// Table 1: Recommendation pairs (computed output)
			$table_pairs = self::table( 'pairs' );
			$sql_pairs   = "CREATE TABLE IF NOT EXISTS $table_pairs (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				source_product_id bigint(20) NOT NULL,
				recommended_product_id bigint(20) NOT NULL,
				algorithm varchar(30) NOT NULL,
				score decimal(10,6) NOT NULL,
				sample_size int(11) DEFAULT 0,
				computed_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY idx_source (source_product_id, algorithm),
				KEY idx_expires (expires_at),
				UNIQUE KEY idx_pair (source_product_id, recommended_product_id, algorithm)
			) $charset_collate;";

			// Table 2: Behavioral signals tracking
			$table_behavior = self::table( 'behavior' );
			$sql_behavior   = "CREATE TABLE IF NOT EXISTS $table_behavior (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				session_id varchar(64) NOT NULL,
				user_id bigint(20) DEFAULT 0,
				product_id bigint(20) NOT NULL,
				behavior_type varchar(30) NOT NULL,
				behavior_value text DEFAULT NULL,
				duration_seconds int(11) DEFAULT 0,
				device_type varchar(10) DEFAULT 'desktop',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY idx_session (session_id),
				KEY idx_product (product_id, behavior_type),
				KEY idx_user (user_id, behavior_type),
				KEY idx_created (created_at),
				KEY idx_type_date (behavior_type, created_at)
			) $charset_collate;";

			// Table 4: Session-level browsing patterns
			$table_sessions = self::table( 'sessions' );
			$sql_sessions   = "CREATE TABLE IF NOT EXISTS $table_sessions (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				session_id varchar(64) NOT NULL,
				user_id bigint(20) DEFAULT 0,
				device_type varchar(10) DEFAULT 'desktop',
				started_at datetime NOT NULL,
				ended_at datetime DEFAULT NULL,
				total_products_viewed int(11) DEFAULT 0,
				total_duration_seconds int(11) DEFAULT 0,
				categories_viewed text DEFAULT NULL,
				conversion tinyint(1) DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY idx_session (session_id),
				KEY idx_user (user_id),
				KEY idx_started (started_at),
				KEY idx_conversion (conversion, started_at)
			) $charset_collate;";


			// Table 5: Aggregated product interest scores
			$table_scores = self::table( 'scores' );
			$sql_scores   = "CREATE TABLE IF NOT EXISTS $table_scores (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				user_id bigint(20) NOT NULL,
				product_id bigint(20) NOT NULL,
				interest_score decimal(10,4) NOT NULL,
				view_count int(11) DEFAULT 0,
				total_view_seconds int(11) DEFAULT 0,
				wishlist_added tinyint(1) DEFAULT 0,
				compared tinyint(1) DEFAULT 0,
				carted tinyint(1) DEFAULT 0,
				purchased tinyint(1) DEFAULT 0,
				last_interaction datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY idx_user_product (user_id, product_id),
				KEY idx_score (interest_score),
				KEY idx_last (last_interaction)
			) $charset_collate;";

			// Table 6: Daily aggregated recommendation statistics
			$table_stats = self::table( 'stats' );
			$sql_stats   = "CREATE TABLE IF NOT EXISTS $table_stats (
				id bigint(20) NOT NULL AUTO_INCREMENT,
				stat_date date NOT NULL,
				impressions int(11) DEFAULT 0,
				clicks int(11) DEFAULT 0,
				add_to_carts int(11) DEFAULT 0,
				purchases int(11) DEFAULT 0,
				revenue decimal(12,2) DEFAULT 0.00,
				PRIMARY KEY  (id),
				UNIQUE KEY idx_date (stat_date)
			) $charset_collate;";

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql_pairs );
			dbDelta( $sql_behavior );
			dbDelta( $sql_sessions );
			dbDelta( $sql_scores );
			dbDelta( $sql_stats );
		}
	}

	function Wpcrc_Helper() {
		return Wpcrc_Helper::instance();
	}
}
