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
		 * @return array
		 */
		public static function get_active_rules() {
			$rules = (array) Wpcrc_Helper::get_setting( 'priority_rules', [] );

			return array_filter( $rules, function ( $rule ) {
				return ! empty( $rule['enabled'] ) && $rule['enabled'] === 'yes';
			} );
		}

		/**
		 * Apply all rules to a product and return modified score.
		 * Returns false if the product should be excluded.
		 *
		 * @param array $rules Active rules.
		 * @param WC_Product $product Product object.
		 * @param float $score Current score.
		 *
		 * @return float|false Modified score or false to exclude.
		 */
		public static function apply( $rules, $product, $score ) {
			foreach ( $rules as $rule ) {
				if ( ! self::matches_condition( $rule, $product ) ) {
					continue;
				}

				$action = $rule['action_type'] ?? '';
				$value  = (float) ( $rule['action_value'] ?? 0 );

				switch ( $action ) {
					case 'boost':
						// Increase score by percentage
						$score *= ( 1 + $value / 100 );
						break;

					case 'penalize':
						// Decrease score by percentage
						$score *= max( 0, 1 - $value / 100 );
						break;

					case 'exclude':
						return false;
				}
			}

			return $score;
		}

		/**
		 * Check if a product matches a rule's condition.
		 *
		 * @param array $rule Rule config.
		 * @param WC_Product $product Product object.
		 *
		 * @return bool
		 */
		protected static function matches_condition( $rule, $product ) {
			$type     = $rule['condition_type'] ?? '';
			$operator = $rule['condition_op'] ?? '=';
			$value    = $rule['condition_value'] ?? '';

			switch ( $type ) {
				case 'product_age':
					// Days since product was published
					$published = strtotime( $product->get_date_created() ? $product->get_date_created()->date( 'Y-m-d' ) : '' );
					$age_days  = $published ? (int) ( ( time() - $published ) / DAY_IN_SECONDS ) : 9999;

					return self::compare_numeric( $age_days, $operator, (int) $value );

				case 'category':
					$cat_ids = $product->get_category_ids();
					$target  = array_map( 'absint', explode( ',', $value ) );

					if ( $operator === '=' || $operator === 'in' ) {
						return ! empty( array_intersect( $cat_ids, $target ) );
					}

					return empty( array_intersect( $cat_ids, $target ) ); // not_in

				case 'tag':
					$tag_ids = $product->get_tag_ids();
					$target  = array_map( 'absint', explode( ',', $value ) );

					if ( $operator === '=' || $operator === 'in' ) {
						return ! empty( array_intersect( $tag_ids, $target ) );
					}

					return empty( array_intersect( $tag_ids, $target ) );

				case 'price':
					$price = (float) $product->get_price();

					return self::compare_numeric( $price, $operator, (float) $value );

				case 'stock_quantity':
					$stock = $product->get_stock_quantity();
					$stock = $stock !== null ? (int) $stock : 9999;

					return self::compare_numeric( $stock, $operator, (int) $value );

				case 'on_sale':
					$on_sale = $product->is_on_sale();

					return ( $operator === '=' ) ? $on_sale : ! $on_sale;

				case 'featured':
					$featured = $product->is_featured();

					return ( $operator === '=' ) ? $featured : ! $featured;

				case 'product_type':
					return ( $operator === '=' )
						? $product->get_type() === $value
						: $product->get_type() !== $value;
			}

			return false;
		}

		/**
		 * Compare two numeric values.
		 */
		protected static function compare_numeric( $actual, $operator, $expected ) {
			switch ( $operator ) {
				case '<':
					return $actual < $expected;
				case '<=':
					return $actual <= $expected;
				case '>':
					return $actual > $expected;
				case '>=':
					return $actual >= $expected;
				case '=':
					return $actual == $expected; // phpcs:ignore WordPress.PHP.StrictComparisons
				case '!=':
					return $actual != $expected; // phpcs:ignore WordPress.PHP.StrictComparisons
			}

			return false;
		}
	}

	function Wpcrc_Rules() {
		return Wpcrc_Rules::instance();
	}
}
