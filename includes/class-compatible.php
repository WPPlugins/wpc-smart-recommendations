<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Compatible' ) ) {
	class Wpcrc_Compatible {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			// Detect and integrate with other WPC plugins
			add_action( 'init', [ $this, 'detect_plugins' ], 20 );
		}

		/**
		 * Detect installed WPC plugins and register integration hooks.
		 */
		public function detect_plugins() {
			// WPC Smart Wishlist
			if ( class_exists( 'WPCleverWoosw' ) ) {
				add_action( 'woosw_after_add', [ $this, 'on_wishlist_add' ], 10, 2 );
				add_action( 'woosw_after_remove', [ $this, 'on_wishlist_remove' ], 10, 2 );
				add_filter( 'wpcrc_active_algorithms', [ $this, 'add_wishlist_algorithm' ] );
			}

			// WPC Smart Compare
			if ( class_exists( 'WPCleverWoosc' ) ) {
				add_action( 'woosc_after_add', [ $this, 'on_compare_add' ], 10 );
				add_filter( 'wpcrc_active_algorithms', [ $this, 'add_compare_algorithm' ] );
			}

			// WPC Smart Quick View — add quick view button to rec widgets
			if ( class_exists( 'WPCleverWoosq' ) ) {
				add_filter( 'wpcrc_product_card_buttons', [ $this, 'add_quick_view_button' ], 10, 2 );
			}

			// WPC Fly Cart — ensure AJAX add to cart works in rec widgets
			if ( class_exists( 'WPCleverWoofc' ) ) {
				add_filter( 'wpcrc_product_card_classes', [ $this, 'add_ajax_cart_class' ] );
			}
		}

		/**
		 * Track wishlist add event.
		 */
		public function on_wishlist_add( $product_id, $key ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert for tracking wishlist add events.
			$wpdb->insert( Wpcrc_Helper::table( 'behavior' ), [
				'session_id'     => Wpcrc_Helper::get_session_id(),
				'user_id'        => get_current_user_id(),
				'product_id'     => $product_id,
				'behavior_type'  => 'wishlist_add',
				'behavior_value' => wp_json_encode( [ 'list_key' => $key ] ),
				'device_type'    => Wpcrc_Helper::get_device_type(),
				'created_at'     => current_time( 'mysql' ),
			], [ '%s', '%d', '%d', '%s', '%s', '%s', '%s' ] );
		}

		/**
		 * Track wishlist remove event.
		 */
		public function on_wishlist_remove( $product_id, $key ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert for tracking wishlist remove events.
			$wpdb->insert( Wpcrc_Helper::table( 'behavior' ), [
				'session_id'     => Wpcrc_Helper::get_session_id(),
				'user_id'        => get_current_user_id(),
				'product_id'     => $product_id,
				'behavior_type'  => 'wishlist_remove',
				'behavior_value' => wp_json_encode( [ 'list_key' => $key ] ),
				'device_type'    => Wpcrc_Helper::get_device_type(),
				'created_at'     => current_time( 'mysql' ),
			], [ '%s', '%d', '%d', '%s', '%s', '%s', '%s' ] );
		}

		public function add_wishlist_algorithm( $algorithms ) {
			$algorithms[] = 'wishlist';

			return $algorithms;
		}

		/**
		 * Track compare add event.
		 */
		public function on_compare_add( $product_id ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert for tracking compare add events.
			$wpdb->insert( Wpcrc_Helper::table( 'behavior' ), [
				'session_id'    => Wpcrc_Helper::get_session_id(),
				'user_id'       => get_current_user_id(),
				'product_id'    => $product_id,
				'behavior_type' => 'compare_add',
				'device_type'   => Wpcrc_Helper::get_device_type(),
				'created_at'    => current_time( 'mysql' ),
			], [ '%s', '%d', '%d', '%s', '%s', '%s' ] );
		}

		public function add_compare_algorithm( $algorithms ) {
			$algorithms[] = 'compare';

			return $algorithms;
		}

		public function add_quick_view_button( $buttons, $product_id ) {
			$buttons .= '<a href="#" class="woosq-btn" data-id="' . esc_attr( $product_id ) . '"></a>';

			return $buttons;
		}

		public function add_ajax_cart_class( $classes ) {
			$classes[] = 'wpcrc-ajax-cart';

			return $classes;
		}
	}

	function Wpcrc_Compatible() {
		return Wpcrc_Compatible::instance();
	}
}
