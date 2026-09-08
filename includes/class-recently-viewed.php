<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Recently_Viewed' ) ) {
	class Wpcrc_Recently_Viewed {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			add_action( 'wc_ajax_wpcrc_get_recently_viewed', [ $this, 'ajax_get' ] );
		}

		/**
		 * AJAX handler: return product HTML for recently viewed IDs.
		 */
		public function ajax_get() {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public endpoint for fetching visitor recently viewed products from client localStorage on cached pages.
			$ids   = isset( $_POST['ids'] ) ? array_map( 'absint', wp_unslash( (array) $_POST['ids'] ) ) : [];
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public endpoint for fetching visitor recently viewed products from client localStorage on cached pages.
			$limit = absint( wp_unslash( $_POST['limit'] ?? 6 ) );

			if ( empty( $ids ) ) {
				wp_send_json_error( 'No IDs' );
			}

			$ids      = array_slice( array_unique( $ids ), 0, $limit );
			$products = [];

			foreach ( $ids as $id ) {
				$product = wc_get_product( $id );

				if ( $product && $product->is_visible() ) {
					$products[] = [
						'id'       => $id,
						'name'     => $product->get_name(),
						'url'      => $product->get_permalink(),
						'image'    => wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src( 'woocommerce_thumbnail' ),
						'price'    => $product->get_price_html(),
						'in_stock' => $product->is_in_stock(),
						'badge'    => Wpcrc::get_social_badge( $id ),
					];
				}
			}

			wp_send_json_success( $products );
		}
	}

	function Wpcrc_Recently_Viewed() {
		return Wpcrc_Recently_Viewed::instance();
	}
}
