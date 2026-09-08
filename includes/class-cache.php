<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Cache' ) ) {
	class Wpcrc_Cache {
		protected static $instance = null;

		/** @var string Cache group prefix */
		const PREFIX = 'wpcrc_';

		/** @var array In-memory request cache to avoid redundant transient reads */
		protected static $runtime = [];

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			// Invalidate product cache when product is updated
			add_action( 'woocommerce_update_product', [ __CLASS__, 'invalidate_product' ] );
			add_action( 'woocommerce_delete_product', [ __CLASS__, 'invalidate_product' ] );

			// Invalidate after recommendation computation
			add_action( 'wpcrc_after_compute', [ __CLASS__, 'flush_all' ] );

			// Invalidate when settings change
			add_action( 'update_option_wpcrc_settings', [ __CLASS__, 'flush_all' ] );

			// Invalidate when an order completes (new copurchase data)
			add_action( 'woocommerce_order_status_completed', [ __CLASS__, 'on_order_complete' ] );
		}

		/**
		 * Get cache TTL in seconds based on admin setting.
		 *
		 * @return int TTL in seconds (0 = disabled).
		 */
		public static function get_ttl() {
			$hours = absint( Wpcrc_Helper::get_setting( 'cache_ttl', 2 ) );

			return $hours * HOUR_IN_SECONDS;
		}

		/**
		 * Check if caching is enabled.
		 *
		 * @return bool
		 */
		public static function is_enabled() {
			return self::get_ttl() > 0;
		}

		/**
		 * Get cached value.
		 *
		 * @param string $key Cache key.
		 *
		 * @return mixed|false Cached value or false if not found.
		 */
		public static function get( $key ) {
			if ( ! self::is_enabled() ) {
				return false;
			}

			$full_key = self::PREFIX . $key;

			// Check runtime cache first
			if ( isset( self::$runtime[ $full_key ] ) ) {
				return self::$runtime[ $full_key ];
			}

			$value = get_transient( $full_key );

			if ( $value !== false ) {
				self::$runtime[ $full_key ] = $value;
			}

			return $value;
		}

		/**
		 * Set cached value.
		 *
		 * @param string $key Cache key.
		 * @param mixed $value Value to cache.
		 * @param int $ttl Override TTL (0 = use default).
		 */
		public static function set( $key, $value, $ttl = 0 ) {
			if ( ! self::is_enabled() ) {
				return;
			}

			$full_key = self::PREFIX . $key;

			if ( $ttl === 0 ) {
				$ttl = self::get_ttl();
			}

			set_transient( $full_key, $value, $ttl );
			self::$runtime[ $full_key ] = $value;
		}

		/**
		 * Delete a specific cache entry.
		 *
		 * @param string $key Cache key.
		 */
		public static function delete( $key ) {
			$full_key = self::PREFIX . $key;

			delete_transient( $full_key );
			unset( self::$runtime[ $full_key ] );
		}

		/**
		 * Build cache key for product recommendations.
		 *
		 * @param int $product_id Product ID.
		 * @param int $limit Result limit.
		 *
		 * @return string
		 */
		public static function product_key( $product_id, $limit ) {
			return 'rec_p' . $product_id . '_l' . $limit;
		}

		/**
		 * Build cache key for user personalized recommendations.
		 *
		 * @param int $user_id User ID.
		 * @param int $limit Result limit.
		 *
		 * @return string
		 */
		public static function user_key( $user_id, $limit ) {
			return 'rec_u' . $user_id . '_l' . $limit;
		}

		/**
		 * Build cache key for save_later related products.
		 *
		 * @param int $product_id Product ID.
		 *
		 * @return string
		 */
		public static function save_later_key( $product_id ) {
			return 'sl_p' . $product_id;
		}

		/**
		 * Invalidate all caches related to a specific product.
		 *
		 * @param int $product_id Product ID.
		 */
		public static function invalidate_product( $product_id ) {
			// Clear product-specific caches for common limits
			foreach ( [ 4, 6, 8, 10, 12 ] as $limit ) {
				self::delete( self::product_key( $product_id, $limit ) );
			}

			self::delete( self::save_later_key( $product_id ) );

			// Clear trending cache since product data changed
			delete_transient( 'wpcrc_trending' );
		}

		/**
		 * Invalidate user-specific caches when order completes.
		 *
		 * @param int $order_id Order ID.
		 */
		public static function on_order_complete( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				return;
			}

			$user_id = $order->get_user_id();

			if ( $user_id > 0 ) {
				foreach ( [ 4, 6, 8, 10, 12 ] as $limit ) {
					self::delete( self::user_key( $user_id, $limit ) );
				}
			}

			// Clear product caches for items in the order
			foreach ( $order->get_items() as $item ) {
				self::invalidate_product( $item->get_product_id() );
			}
		}

		/**
		 * Flush all recommendation caches.
		 */
		public static function flush_all() {
			global $wpdb;

			// Delete all wpcrc_ transients
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk deleting plugin transients directly from options table.
			$wpdb->query(
				"DELETE FROM {$wpdb->options}
				WHERE option_name LIKE '_transient_wpcrc_%'
				OR option_name LIKE '_transient_timeout_wpcrc_%'"
			);

			// Clear trending
			delete_transient( 'wpcrc_trending' );

			// Clear runtime cache
			self::$runtime = [];
		}

		/**
		 * Get cache stats for Status tab.
		 *
		 * @return array
		 */
		public static function get_stats() {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counting plugin transients directly from options table.
			$count = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->options}
				WHERE option_name LIKE '_transient_wpcrc_%'
				AND option_name NOT LIKE '_transient_timeout_%'"
			);

			return [
				'entries'      => $count,
				'ttl_hours'    => absint( Wpcrc_Helper::get_setting( 'cache_ttl', 2 ) ),
				'object_cache' => wp_using_ext_object_cache(),
			];
		}
	}

	function Wpcrc_Cache() {
		return Wpcrc_Cache::instance();
	}
}
