<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Rules' ) ) {
	class Wpcrc_Rules {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Get all active priority rules from settings.
		 *
		 * In the Free version, priority rule execution is locked (Premium feature).
		 * Returns an empty array so recommendation score calculation remains clean.
		 * Full evaluation is executed in the Premium version.
		 *
		 * @return array
		 */
		public static function get_active_rules() {
			// Priority rules execution is available exclusively in the Premium version.
			return [];
		}

		/**
		 * Apply all rules to a product and return modified score.
		 *
		 * In the Free version, returns the original score unmodified.
		 * Full condition evaluation and score adjustments are handled in the Premium version.
		 *
		 * @param array      $rules   Active rules.
		 * @param WC_Product $product Product object.
		 * @param float      $score   Current score.
		 *
		 * @return float Current score unmodified.
		 */
		public static function apply( $rules, $product, $score ) {
			// Rule processing is handled in the Premium version.
			return $score;
		}
	}

	function Wpcrc_Rules() {
		return Wpcrc_Rules::instance();
	}
}

