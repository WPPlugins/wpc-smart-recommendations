<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Algorithms' ) ) {
	class Wpcrc_Algorithms {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		/**
		 * Mine co-purchase pairs from order history.
		 * Score = count(pair) / sqrt(count(A) * count(B)) — cosine similarity proxy.
		 */
		public static function compute_copurchase( $batch_size = 100, $lookback_days = 90 ) {
			$orders = wc_get_orders( [
				'status'     => [ 'completed', 'processing' ],
				'limit'      => $batch_size,
				'date_after' => gmdate( 'Y-m-d', strtotime( "-{$lookback_days} days" ) ),
				'orderby'    => 'date',
				'order'      => 'DESC',
				'return'     => 'ids',
			] );

			if ( empty( $orders ) ) {
				return 0;
			}

			$pairs          = [];
			$product_counts = [];

			foreach ( $orders as $order_id ) {
				$order       = wc_get_order( $order_id );
				$product_ids = [];

				foreach ( $order->get_items() as $item ) {
					$pid           = $item->get_product_id();
					$product_ids[] = $pid;

					$product_counts[ $pid ] = ( $product_counts[ $pid ] ?? 0 ) + 1;
				}

				$product_ids = array_values( array_unique( $product_ids ) );
				$count       = count( $product_ids );

				// Generate all pairs from this order
				for ( $i = 0; $i < $count; $i ++ ) {
					for ( $j = $i + 1; $j < $count; $j ++ ) {
						$a   = min( $product_ids[ $i ], $product_ids[ $j ] );
						$b   = max( $product_ids[ $i ], $product_ids[ $j ] );
						$key = $a . '_' . $b;

						$pairs[ $key ] = ( $pairs[ $key ] ?? 0 ) + 1;
					}
				}
			}

			if ( empty( $pairs ) ) {
				return 0;
			}

			// Normalize scores and upsert
			$rows    = [];
			$now     = current_time( 'mysql' );
			$expires = gmdate( 'Y-m-d H:i:s', strtotime( '+1 day' ) );

			foreach ( $pairs as $key => $count ) {
				$ids     = explode( '_', $key );
				$a       = (int) $ids[0];
				$b       = (int) $ids[1];
				$count_a = $product_counts[ $a ] ?? 1;
				$count_b = $product_counts[ $b ] ?? 1;
				$score   = $count / sqrt( $count_a * $count_b );
				$score   = min( 1.0, $score );

				$rows[] = [ $a, $b, $score, $count ];
				$rows[] = [ $b, $a, $score, $count ]; // Bidirectional
			}

			self::upsert_pairs( $rows, 'copurchase', $now, $expires );

			return count( $rows );
		}

		/**
		 * Mine co-view pairs from behavioral data.
		 * Products viewed in the same session.
		 */
		public static function compute_coview( $lookback_days = 30 ) {
			global $wpdb;

			$table  = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
			$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$lookback_days} days" ) );

			// Get product pairs viewed in same session
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for mining co-view product pairs.
			$results = $wpdb->get_results( $wpdb->prepare(
				"SELECT b1.product_id AS product_a, b2.product_id AS product_b, COUNT(DISTINCT b1.session_id) AS co_count
				FROM {$table} b1
				INNER JOIN {$table} b2 ON b1.session_id = b2.session_id AND b1.product_id < b2.product_id
				WHERE b1.behavior_type = 'product_view'
				AND b2.behavior_type = 'product_view'
				AND b1.created_at > %s
				GROUP BY b1.product_id, b2.product_id
				HAVING co_count >= 2
				ORDER BY co_count DESC
				LIMIT 5000",
				$cutoff
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( empty( $results ) ) {
				return 0;
			}

			$rows    = [];
			$now     = current_time( 'mysql' );
			$expires = gmdate( 'Y-m-d H:i:s', strtotime( '+1 day' ) );

			// Get total view counts for normalization
			$max_count = 1;
			foreach ( $results as $row ) {
				if ( $row->co_count > $max_count ) {
					$max_count = $row->co_count;
				}
			}

			foreach ( $results as $row ) {
				$score  = min( 1.0, $row->co_count / $max_count );
				$rows[] = [ (int) $row->product_a, (int) $row->product_b, $score, (int) $row->co_count ];
				$rows[] = [ (int) $row->product_b, (int) $row->product_a, $score, (int) $row->co_count ];
			}

			self::upsert_pairs( $rows, 'coview', $now, $expires );

			return count( $rows );
		}

		/**
		 * Compute category affinity recommendations.
		 * Based on session-level category browsing patterns.
		 */
		public static function compute_category_affinity( $lookback_days = 30 ) {
			global $wpdb;

			$table  = esc_sql( Wpcrc_Helper::table( 'sessions' ) );
			$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$lookback_days} days" ) );

			// Get sessions with multiple categories
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for computing category affinity.
			$sessions = $wpdb->get_results( $wpdb->prepare(
				"SELECT session_id, categories_viewed
				FROM {$table}
				WHERE started_at > %s AND categories_viewed IS NOT NULL
				LIMIT 1000",
				$cutoff
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( empty( $sessions ) ) {
				return 0;
			}

			$category_products = [];

			foreach ( $sessions as $session ) {
				$categories = json_decode( $session->categories_viewed, true );

				if ( ! is_array( $categories ) || count( $categories ) < 2 ) {
					continue;
				}

				// Get top products from each viewed category
				foreach ( $categories as $cat_slug => $view_count ) {
					if ( $view_count < 2 ) {
						continue;
					}

					if ( ! isset( $category_products[ $cat_slug ] ) ) {
						$term = get_term_by( 'slug', $cat_slug, 'product_cat' );

						if ( ! $term ) {
							continue;
						}

						$products = wc_get_products( [
							'category' => [ $cat_slug ],
							'limit'    => 8,
							'orderby'  => 'popularity',
							'return'   => 'ids',
							'status'   => 'publish',
						] );

						$category_products[ $cat_slug ] = $products;
					}
				}
			}

			// Create pairs from cross-category products
			$rows    = [];
			$now     = current_time( 'mysql' );
			$expires = gmdate( 'Y-m-d H:i:s', strtotime( '+1 day' ) );
			$cats    = array_keys( $category_products );

			for ( $i = 0; $i < count( $cats ); $i ++ ) {
				for ( $j = $i + 1; $j < count( $cats ); $j ++ ) {
					$products_a = $category_products[ $cats[ $i ] ] ?? [];
					$products_b = $category_products[ $cats[ $j ] ] ?? [];

					foreach ( $products_a as $pa ) {
						foreach ( $products_b as $pb ) {
							if ( $pa === $pb ) {
								continue;
							}

							$rows[] = [ $pa, $pb, 0.3, 1 ];
							$rows[] = [ $pb, $pa, 0.3, 1 ];
						}
					}
				}
			}

			if ( ! empty( $rows ) ) {
				self::upsert_pairs( $rows, 'category_affinity', $now, $expires );
			}

			return count( $rows );
		}

		/**
		 * Mine co-wishlist pairs.
		 * Products wishlisted by the same users indicate similar interest.
		 */
		public static function compute_wishlist( $lookback_days = 60 ) {
			global $wpdb;

			if ( ! class_exists( 'WPCleverWoosw' ) ) {
				return 0;
			}

			$table  = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
			$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$lookback_days} days" ) );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for mining co-wishlist pairs.
			$results = $wpdb->get_results( $wpdb->prepare(
				"SELECT b1.product_id AS product_a, b2.product_id AS product_b, COUNT(DISTINCT b1.user_id) AS co_count
				FROM {$table} b1
				INNER JOIN {$table} b2 ON b1.user_id = b2.user_id AND b1.product_id < b2.product_id
				WHERE b1.behavior_type = 'wishlist_add'
				AND b2.behavior_type = 'wishlist_add'
				AND b1.user_id > 0
				AND b1.created_at > %s
				GROUP BY b1.product_id, b2.product_id
				HAVING co_count >= 2
				ORDER BY co_count DESC
				LIMIT 3000",
				$cutoff
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( empty( $results ) ) {
				return 0;
			}

			$rows      = [];
			$now       = current_time( 'mysql' );
			$expires   = gmdate( 'Y-m-d H:i:s', strtotime( '+1 day' ) );
			$max_count = 1;

			foreach ( $results as $row ) {
				if ( $row->co_count > $max_count ) {
					$max_count = $row->co_count;
				}
			}

			foreach ( $results as $row ) {
				$score  = min( 1.0, $row->co_count / $max_count );
				$rows[] = [ (int) $row->product_a, (int) $row->product_b, $score, (int) $row->co_count ];
				$rows[] = [ (int) $row->product_b, (int) $row->product_a, $score, (int) $row->co_count ];
			}

			self::upsert_pairs( $rows, 'wishlist', $now, $expires );

			return count( $rows );
		}

		/**
		 * Mine co-compare pairs.
		 * Products compared in the same session indicate user evaluating alternatives.
		 */
		public static function compute_compare( $lookback_days = 60 ) {
			global $wpdb;

			if ( ! class_exists( 'WPCleverWoosc' ) ) {
				return 0;
			}

			$table  = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
			$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$lookback_days} days" ) );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for mining co-compare pairs.
			$results = $wpdb->get_results( $wpdb->prepare(
				"SELECT b1.product_id AS product_a, b2.product_id AS product_b, COUNT(DISTINCT b1.session_id) AS co_count
				FROM {$table} b1
				INNER JOIN {$table} b2 ON b1.session_id = b2.session_id AND b1.product_id < b2.product_id
				WHERE b1.behavior_type = 'compare_add'
				AND b2.behavior_type = 'compare_add'
				AND b1.created_at > %s
				GROUP BY b1.product_id, b2.product_id
				HAVING co_count >= 2
				ORDER BY co_count DESC
				LIMIT 3000",
				$cutoff
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( empty( $results ) ) {
				return 0;
			}

			$rows      = [];
			$now       = current_time( 'mysql' );
			$expires   = gmdate( 'Y-m-d H:i:s', strtotime( '+1 day' ) );
			$max_count = 1;

			foreach ( $results as $row ) {
				if ( $row->co_count > $max_count ) {
					$max_count = $row->co_count;
				}
			}

			foreach ( $results as $row ) {
				$score  = min( 1.0, $row->co_count / $max_count );
				$rows[] = [ (int) $row->product_a, (int) $row->product_b, $score, (int) $row->co_count ];
				$rows[] = [ (int) $row->product_b, (int) $row->product_a, $score, (int) $row->co_count ];
			}

			self::upsert_pairs( $rows, 'compare', $now, $expires );

			return count( $rows );
		}

		/**
		 * Compute trending products using time-decay scoring.
		 * Score = Σ (event_weight × e^(-λ × days_ago))
		 *
		 * @return array product_id => score (sorted desc), also cached as transient.
		 */
		public static function compute_trending( $lookback_days = 14 ) {
			global $wpdb;

			$table  = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
			$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$lookback_days} days" ) );
			$lambda = Wpcrc_Helper::get_time_decay_lambda();
			$now_ts = time();

			$weights = [
				'product_view' => 1.0,
				'add_to_cart'  => 5.0,
				'purchase'     => 10.0,
				'wishlist_add' => 4.0,
				'compare_add'  => 3.0,
			];

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for computing trending scores.
			$events = $wpdb->get_results( $wpdb->prepare(
				"SELECT product_id, behavior_type, created_at
				FROM {$table}
				WHERE created_at > %s
				AND behavior_type IN ('product_view','add_to_cart','purchase','wishlist_add','compare_add')
				ORDER BY product_id",
				$cutoff
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			if ( empty( $events ) ) {
				delete_transient( 'wpcrc_trending' );

				return [];
			}

			$scores = [];

			foreach ( $events as $event ) {
				$weight     = $weights[ $event->behavior_type ] ?? 1.0;
				$event_time = strtotime( $event->created_at );
				$days_ago   = max( 0, ( $now_ts - $event_time ) / DAY_IN_SECONDS );
				$decay      = exp( - $lambda * $days_ago );
				$pid        = (int) $event->product_id;

				$scores[ $pid ] = ( $scores[ $pid ] ?? 0 ) + ( $weight * $decay );
			}

			arsort( $scores );
			set_transient( 'wpcrc_trending', $scores, HOUR_IN_SECONDS * 2 );

			return $scores;
		}

		/**
		 * Get global fallback products across the entire website (best-selling or latest products).
		 * Used when no behavioral or category-specific data exists.
		 *
		 * @param int   $limit   Number of products to retrieve.
		 * @param array $exclude Product IDs to exclude.
		 *
		 * @return int[] Array of product IDs.
		 */
		public static function get_global_fallback_products( $limit = 4, $exclude = [] ) {
			$limit   = max( 1, absint( $limit ) );
			$exclude = array_filter( array_map( 'absint', (array) $exclude ) );
			$results = [];

			$exclude_unpurchasable = Wpcrc_Helper::get_setting( 'exclude_unpurchasable', 'yes' ) === 'yes';
			$exclude_types         = (array) Wpcrc_Helper::get_setting( 'exclude_types', [] );

			// 1. Try best-selling / popular products across the entire store
			if ( function_exists( 'wc_get_products' ) ) {
				$popular_ids = wc_get_products( [
					'status'  => 'publish',
					'limit'   => $limit * 2,
					'orderby' => 'popularity',
					'order'   => 'DESC',
					'return'  => 'ids',
					'exclude' => $exclude,
				] );

				foreach ( $popular_ids as $pid ) {
					$pid = (int) $pid;
					$p   = wc_get_product( $pid );

					if ( ! $p || $p->get_status() !== 'publish' ) {
						continue;
					}

					if ( $exclude_unpurchasable && ( ! $p->is_purchasable() || ! $p->is_in_stock() ) ) {
						continue;
					}

					if ( ! empty( $exclude_types ) && in_array( $p->get_type(), $exclude_types, true ) ) {
						continue;
					}

					$results[] = $pid;

					if ( count( $results ) >= $limit ) {
						break;
					}
				}
			}

			// 2. If not enough best sellers (e.g. newly installed store with no sales yet), fill with latest products
			if ( count( $results ) < $limit && function_exists( 'wc_get_products' ) ) {
				$needed      = $limit - count( $results );
				$all_exclude = array_unique( array_merge( $exclude, $results ) );

				$latest_ids = wc_get_products( [
					'status'  => 'publish',
					'limit'   => $needed * 2,
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
					'exclude' => $all_exclude,
				] );

				foreach ( $latest_ids as $pid ) {
					$pid = (int) $pid;
					$p   = wc_get_product( $pid );

					if ( ! $p || $p->get_status() !== 'publish' ) {
						continue;
					}

					if ( $exclude_unpurchasable && ( ! $p->is_purchasable() || ! $p->is_in_stock() ) ) {
						continue;
					}

					if ( ! empty( $exclude_types ) && in_array( $p->get_type(), $exclude_types, true ) ) {
						continue;
					}

					$results[] = $pid;

					if ( count( $results ) >= $limit ) {
						break;
					}
				}
			}

			// 3. Fallback using get_posts if wc_get_products returned nothing
			if ( count( $results ) < $limit ) {
				$needed      = $limit - count( $results );
				$all_exclude = array_unique( array_merge( $exclude, $results ) );

				$post_ids = get_posts( [
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => $needed * 2,
					'post__not_in'   => $all_exclude,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'fields'         => 'ids',
				] );

				foreach ( $post_ids as $pid ) {
					$pid = (int) $pid;
					$p   = wc_get_product( $pid );

					if ( ! $p || $p->get_status() !== 'publish' ) {
						continue;
					}

					if ( $exclude_unpurchasable && ( ! $p->is_purchasable() || ! $p->is_in_stock() ) ) {
						continue;
					}

					if ( ! empty( $exclude_types ) && in_array( $p->get_type(), $exclude_types, true ) ) {
						continue;
					}

					$results[] = $pid;

					if ( count( $results ) >= $limit ) {
						break;
					}
				}
			}

			return array_slice( $results, 0, $limit );
		}

		/**
		 * Fallback: category-based recommendations, followed by global best sellers or latest products.
		 * Used when insufficient behavioral data exists.
		 */
		public static function get_fallback_recommendations( $product_id, $limit = 4 ) {
			$product_id = absint( $product_id );
			$product    = wc_get_product( $product_id );
			$cat_ids    = $product ? $product->get_category_ids() : [];
			$results    = [];

			$exclude_unpurchasable = Wpcrc_Helper::get_setting( 'exclude_unpurchasable', 'yes' ) === 'yes';
			$exclude_types         = (array) Wpcrc_Helper::get_setting( 'exclude_types', [] );

			// 1. Try category products first if category exists
			if ( ! empty( $cat_ids ) ) {
				// 1a. Try popular products in the same category
				$cat_popular = get_posts( [
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => $limit * 2,
					'post__not_in'   => [ $product_id ],
					'orderby'        => 'meta_value_num',
					'meta_key'       => 'total_sales',
					'order'          => 'DESC',
					'tax_query'      => [
						[
							'taxonomy' => 'product_cat',
							'field'    => 'term_id',
							'terms'    => $cat_ids,
						],
					],
					'fields'         => 'ids',
				] );

				foreach ( $cat_popular as $pid ) {
					$p = wc_get_product( $pid );

					if ( ! $p || $p->get_status() !== 'publish' ) {
						continue;
					}

					if ( $exclude_unpurchasable && ( ! $p->is_purchasable() || ! $p->is_in_stock() ) ) {
						continue;
					}

					if ( ! empty( $exclude_types ) && in_array( $p->get_type(), $exclude_types, true ) ) {
						continue;
					}

					$results[] = (int) $pid;

					if ( count( $results ) >= $limit ) {
						break;
					}
				}

				// 1b. If not enough, try latest products in the same category
				if ( count( $results ) < $limit ) {
					$cat_latest = get_posts( [
						'post_type'      => 'product',
						'post_status'    => 'publish',
						'posts_per_page' => ( $limit - count( $results ) ) * 2,
						'post__not_in'   => array_merge( [ $product_id ], $results ),
						'orderby'        => 'date',
						'order'          => 'DESC',
						'tax_query'      => [
							[
								'taxonomy' => 'product_cat',
								'field'    => 'term_id',
								'terms'    => $cat_ids,
							],
						],
						'fields'         => 'ids',
					] );

					foreach ( $cat_latest as $pid ) {
						$p = wc_get_product( $pid );

						if ( ! $p || $p->get_status() !== 'publish' ) {
							continue;
						}

						if ( $exclude_unpurchasable && ( ! $p->is_purchasable() || ! $p->is_in_stock() ) ) {
							continue;
						}

						if ( ! empty( $exclude_types ) && in_array( $p->get_type(), $exclude_types, true ) ) {
							continue;
						}

						$results[] = (int) $pid;

						if ( count( $results ) >= $limit ) {
							break;
						}
					}
				}
			}

			// 2. If still not enough (or product has no category), fall back to global best sellers or latest products
			if ( count( $results ) < $limit ) {
				$needed          = $limit - count( $results );
				$exclude         = array_unique( array_merge( [ $product_id ], $results ) );
				$global_fallback = self::get_global_fallback_products( $needed, $exclude );
				$results         = array_unique( array_merge( $results, $global_fallback ) );
			}

			return array_slice( $results, 0, $limit );
		}

		/**
		 * Get recommendations for a product.
		 */
		public static function get_recommendations( $product_id, $algorithm = 'copurchase', $limit = 4 ) {
			global $wpdb;

			$table = esc_sql( Wpcrc_Helper::table( 'pairs' ) );
			$now   = current_time( 'mysql' );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for fetching product recommendation pairs.
			$results = $wpdb->get_results( $wpdb->prepare(
				"SELECT recommended_product_id, score, sample_size
				FROM {$table}
				WHERE source_product_id = %d
				AND algorithm = %s
				AND expires_at > %s
				ORDER BY score DESC
				LIMIT %d",
				$product_id,
				$algorithm,
				$now,
				$limit
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$product_ids           = [];
			$exclude_unpurchasable = Wpcrc_Helper::get_setting( 'exclude_unpurchasable', 'yes' ) === 'yes';
			$exclude_types         = (array) Wpcrc_Helper::get_setting( 'exclude_types', [] );

			foreach ( $results as $row ) {
				$product = wc_get_product( $row->recommended_product_id );

				if ( ! $product ) {
					continue;
				}

				if ( $exclude_unpurchasable && ( ! $product->is_purchasable() || ! $product->is_in_stock() ) ) {
					continue;
				}

				if ( ! empty( $exclude_types ) && in_array( $product->get_type(), $exclude_types, true ) ) {
					continue;
				}

				$product_ids[] = (int) $row->recommended_product_id;
			}

			// Fallback if not enough results
			if ( count( $product_ids ) < $limit ) {
				$fallback    = self::get_fallback_recommendations( $product_id, $limit - count( $product_ids ) );
				$product_ids = array_unique( array_merge( $product_ids, $fallback ) );
			}

			return apply_filters( 'wpcrc_recommendations', array_slice( $product_ids, 0, $limit ), $product_id, $algorithm );
		}

		/**
		 * Get blended recommendations from multiple algorithms.
		 */
		public static function get_blended_recommendations( $product_id, $limit = 4 ) {
			global $wpdb;

			$table      = esc_sql( Wpcrc_Helper::table( 'pairs' ) );
			$now        = current_time( 'mysql' );
			$algorithms = (array) apply_filters( 'wpcrc_active_algorithms', [ 'copurchase', 'coview', 'category_affinity' ] );
			$algorithms = array_values( array_filter( array_map( 'sanitize_key', $algorithms ) ) );

			if ( empty( $algorithms ) ) {
				$algorithms = [ 'copurchase', 'coview', 'category_affinity' ];
			}

			$placeholders = implode( ',', array_fill( 0, count( $algorithms ), '%s' ) );
			$params       = array_merge( [ (int) $product_id ], $algorithms, [ $now, (int) ( $limit * 2 ) ] );

			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for blended recommendations.
			$results = $wpdb->get_results( $wpdb->prepare(
				"SELECT recommended_product_id, MAX(score) AS max_score, SUM(score) AS total_score, COUNT(*) AS algo_count
				FROM {$table}
				WHERE source_product_id = %d
				AND algorithm IN ({$placeholders})
				AND expires_at > %s
				GROUP BY recommended_product_id
				ORDER BY total_score DESC
				LIMIT %d",
				$params
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

			$product_ids           = [];
			$exclude_unpurchasable = Wpcrc_Helper::get_setting( 'exclude_unpurchasable', 'yes' ) === 'yes';
			$exclude_types         = (array) Wpcrc_Helper::get_setting( 'exclude_types', [] );

			foreach ( $results as $row ) {
				$product = wc_get_product( $row->recommended_product_id );

				if ( ! $product ) {
					continue;
				}

				if ( $exclude_unpurchasable && ( ! $product->is_purchasable() || ! $product->is_in_stock() ) ) {
					continue;
				}

				if ( ! empty( $exclude_types ) && in_array( $product->get_type(), $exclude_types, true ) ) {
					continue;
				}

				$product_ids[] = (int) $row->recommended_product_id;

				if ( count( $product_ids ) >= $limit ) {
					break;
				}
			}

			// Fallback
			if ( count( $product_ids ) < $limit ) {
				$fallback    = self::get_fallback_recommendations( $product_id, $limit - count( $product_ids ) );
				$product_ids = array_unique( array_merge( $product_ids, $fallback ) );
			}

			return apply_filters( 'wpcrc_blended_recommendations', array_slice( $product_ids, 0, $limit ), $product_id );
		}

		/**
		 * Batch upsert recommendation pairs.
		 */
		protected static function upsert_pairs( $rows, $algorithm, $now, $expires ) {
			global $wpdb;

			$table = esc_sql( Wpcrc_Helper::table( 'pairs' ) );

			foreach ( array_chunk( $rows, 50 ) as $chunk ) {
				$row_placeholders = '( %d, %d, %s, %f, %d, %s, %s )';
				$values_sql       = esc_sql( implode( ', ', array_fill( 0, count( $chunk ), $row_placeholders ) ) );
				$chunk_params     = [];

				foreach ( $chunk as $row ) {
					array_push(
						$chunk_params,
						(int) $row[0],
						(int) $row[1],
						$algorithm,
						(float) $row[2],
						(int) $row[3],
						$now,
						$expires
					);
				}

				if ( ! empty( $chunk_params ) ) {
					// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for upserting recommendation pairs.
					$wpdb->query( $wpdb->prepare(
						"INSERT INTO {$table} (source_product_id, recommended_product_id, algorithm, score, sample_size, computed_at, expires_at)
						VALUES {$values_sql}
						ON DUPLICATE KEY UPDATE score = VALUES(score), sample_size = VALUES(sample_size), computed_at = VALUES(computed_at), expires_at = VALUES(expires_at)",
						$chunk_params
					) );
					// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				}
			}
		}
	}

	function Wpcrc_Algorithms() {
		return Wpcrc_Algorithms::instance();
	}
}
