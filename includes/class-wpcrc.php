<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc' ) ) {
    class Wpcrc {
        protected static $instance = null;

        public static function instance() {
            if ( is_null( self::$instance ) ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        function __construct() {
            add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );

            // AJAX shortcode rendering (cache-safe)
            add_action( 'wc_ajax_wpcrc_render_shortcode', [ $this, 'ajax_render_shortcode' ] );

            // Display hooks based on product page position
            $position = Wpcrc_Helper::get_setting( 'product_page_position', 'after_related' );

            if ( $position === 'override_related' ) {
                // Inject recommendations into native WC Related section
                add_filter( 'woocommerce_related_products', [ $this, 'smart_related' ], 100, 3 );
                add_filter( 'woocommerce_product_related_posts_shuffle', '__return_false' );
                remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
                add_action( 'woocommerce_after_single_product_summary', [ $this, 'output_related_products' ], 20 );
            } elseif ( $position === 'below_add_to_cart' ) {
                add_action( 'woocommerce_after_add_to_cart_form', [ $this, 'display_product_page' ] );
            } elseif ( $position === 'below_meta' ) {
                add_action( 'woocommerce_product_meta_end', [ $this, 'display_product_page' ] );
            } elseif ( $position === 'below_summary' ) {
                add_action( 'woocommerce_after_single_product_summary', [ $this, 'display_product_page' ], 9 );
            } elseif ( $position === 'after_related' ) {
                add_action( 'woocommerce_after_single_product_summary', [ $this, 'display_product_page' ], 25 );
            } elseif ( $position === 'before_related' ) {
                add_action( 'woocommerce_after_single_product_summary', [ $this, 'display_product_page' ], 15 );
            } elseif ( $position === 'in_tab' ) {
                add_filter( 'woocommerce_product_tabs', [ $this, 'add_recommendations_tab' ] );
            } elseif ( $position === 'popup' ) {
                add_action( 'wp_footer', [ $this, 'render_popup' ] );
            }

            // Trending section
            $trending_pos = Wpcrc_Helper::get_setting( 'trending_position', 'none' );

            if ( $trending_pos === 'below_summary' ) {
                add_action( 'woocommerce_after_single_product_summary', [ $this, 'display_trending' ], 9 );
            } elseif ( $trending_pos === 'after_related' ) {
                add_action( 'woocommerce_after_single_product_summary', [ $this, 'display_trending' ], 25 );
            } elseif ( $trending_pos === 'before_related' ) {
                add_action( 'woocommerce_after_single_product_summary', [ $this, 'display_trending' ], 15 );
            }

            // Cart page recommendations
            $cart_position = Wpcrc_Helper::get_setting( 'cart_position', 'after_cross_sells' );

            if ( $cart_position !== 'none' ) {
                if ( $cart_position === 'before_cross_sells' ) {
                    add_action( 'woocommerce_before_cart_collaterals', [ $this, 'display_cart_page' ] );
                } elseif ( $cart_position === 'override_cross_sells' ) {
                    add_filter( 'woocommerce_cart_crosssell_ids', [ $this, 'override_cross_sell_ids' ], 100 );
                    add_action( 'woocommerce_before_cart_collaterals', [ $this, 'open_cross_sell_wrapper' ], 1 );
                    add_action( 'woocommerce_after_cart', [ $this, 'close_cross_sell_wrapper' ], 1 );
                } else {
                    add_action( 'woocommerce_after_cart', [ $this, 'display_cart_page' ] );
                }
            }

            // Checkout page recommendations
            $checkout_position = Wpcrc_Helper::get_setting( 'checkout_position', 'none' );

            if ( $checkout_position !== 'none' ) {
                if ( $checkout_position === 'before_order_review' ) {
                    add_action( 'woocommerce_checkout_before_order_review_heading', [ $this, 'display_cart_page' ] );
                } elseif ( $checkout_position === 'after_order_review' ) {
                    add_action( 'woocommerce_checkout_after_order_review', [ $this, 'display_cart_page' ] );
                } elseif ( $checkout_position === 'before_customer_details' ) {
                    add_action( 'woocommerce_checkout_before_customer_details', [ $this, 'display_cart_page' ] );
                } elseif ( $checkout_position === 'after_customer_details' ) {
                    add_action( 'woocommerce_checkout_after_customer_details', [ $this, 'display_cart_page' ] );
                }
            }

            // Shortcode
            add_shortcode( 'wpcrc_product', [ $this, 'shortcode' ] );
            add_shortcode( 'wpcrc_trending', [ $this, 'shortcode_trending' ] );
            add_shortcode( 'wpcrc_for_you', [ $this, 'shortcode_for_you' ] );
            add_shortcode( 'wpcrc_cart', [ $this, 'shortcode_cart' ] );
            add_shortcode( 'wpcrc_order', [ $this, 'shortcode_order' ] );
            add_shortcode( 'wpcrc_recent_viewed', [ $this, 'shortcode_recent_viewed' ] );

            // Personalized popup (once per session, any page)
            $popup_for_you = Wpcrc_Helper::get_setting( 'popup_for_you', 'no' );

            if ( $popup_for_you !== 'no' ) {
                $is_logged_in = is_user_logged_in();

                if (
                        $popup_for_you === 'all' ||
                        ( $popup_for_you === 'user' && $is_logged_in ) ||
                        ( $popup_for_you === 'guest' && ! $is_logged_in )
                ) {
                    add_action( 'wp_footer', [ $this, 'render_popup_for_you' ] );
                }
            }
        }

        /**
         * Enqueue frontend scripts and styles.
         */
        public function enqueue_scripts() {
            $popup_for_you = Wpcrc_Helper::get_setting( 'popup_for_you', 'no' );

            if ( ! is_product() && ! is_cart() && ! is_checkout() && ! is_shop() && $popup_for_you === 'no' ) {
                return;
            }

            wp_enqueue_style( 'wpcrc-frontend', WPCRC_URI . 'assets/css/frontend.css', [], WPCRC_VERSION );
            wp_enqueue_script( 'wpcrc-frontend', WPCRC_URI . 'assets/js/frontend.js', [ 'jquery' ], WPCRC_VERSION, true );

            // Behavioral tracker — skip for guests when scope is logged-in only
            $tracking_scope = Wpcrc_Helper::get_setting( 'tracking_scope', 'all' );
            $should_track   = ( $tracking_scope === 'all' ) || is_user_logged_in();
            $product_id     = is_product() ? get_the_ID() : 0;

            if ( $should_track ) {
                wp_enqueue_script( 'wpcrc-tracker', WPCRC_URI . 'assets/js/tracker.js', [], WPCRC_VERSION, true );

                // Session ID and nonce are NOT embedded here — they get stale in page cache.
                // Session is generated client-side in tracker.js (crypto.randomUUID).
                wp_localize_script( 'wpcrc-tracker', 'wpcrc_vars', [
                        'wc_ajax_url'     => WC_AJAX::get_endpoint( '%%endpoint%%' ),
                        'is_product_page' => is_product(),
                        'product_id'      => $product_id,
                        'cookie_path'     => COOKIEPATH,
                ] );
            }

            // Nonce is NOT embedded — it expires in cached HTML.
            // Analytics endpoints use Origin/Referer verification instead.
            wp_localize_script( 'wpcrc-frontend', 'wpcrc_front', [
                    'wc_ajax_url'    => WC_AJAX::get_endpoint( '%%endpoint%%' ),
                    'product_id'     => $product_id,
                    'popup_delay'    => absint( Wpcrc_Helper::get_setting( 'popup_delay', 10 ) ),
                    'fy_popup_delay' => absint( Wpcrc_Helper::get_setting( 'fy_popup_delay', 3 ) ),
                    'product_link'   => Wpcrc_Helper::get_setting( 'product_link', 'same_tab' ),
                    'has_quick_view' => class_exists( 'WPCleverWoosq' ) ? 'yes' : 'no',
            ] );
        }

        /**
         * Collect products from all algorithms, merge into a single list.
         * Products appearing in more algorithms get a higher rank (frequency-based).
         */
        public static function get_merged_recommendations( $product_id, $limit = 8 ) {
            // Check cache first
            $cache_key = Wpcrc_Cache::product_key( $product_id, $limit );
            $cached    = Wpcrc_Cache::get( $cache_key );

            if ( $cached !== false ) {
                return $cached;
            }

            $algorithms = [
                    'copurchase'        => Wpcrc_Helper::get_setting( 'show_copurchase', 'yes' ),
                    'coview'            => Wpcrc_Helper::get_setting( 'show_coview', 'yes' ),
                    'category_affinity' => Wpcrc_Helper::get_setting( 'show_best_category', 'yes' ),
            ];

            // Premium algorithms — only include when WPC plugins are active
            if ( class_exists( 'WPCleverWoosw' ) ) {
                $algorithms['wishlist'] = Wpcrc_Helper::get_setting( 'show_wishlist', 'yes' );
            }

            if ( class_exists( 'WPCleverWoosc' ) ) {
                $algorithms['compare'] = Wpcrc_Helper::get_setting( 'show_compare', 'yes' );
            }

            if ( class_exists( 'WPCleverWoosl' ) ) {
                $algorithms['save_later'] = Wpcrc_Helper::get_setting( 'show_save_later', 'yes' );
            }

            $algorithms['onsale'] = Wpcrc_Helper::get_setting( 'show_onsale', 'no' );

            $frequency = []; // product_id => count of algorithms it appears in
            $sources   = []; // product_id => list of algorithm names

            foreach ( $algorithms as $algo => $enabled ) {
                if ( $enabled !== 'yes' ) {
                    continue;
                }

                if ( $algo === 'category_affinity' ) {
                    $ids = Wpcrc_Algorithms::get_fallback_recommendations( $product_id, $limit );
                } elseif ( $algo === 'onsale' ) {
                    $ids = self::get_onsale_in_category( $product_id, $limit );
                } elseif ( $algo === 'save_later' ) {
                    $ids = self::get_save_later_related( $product_id, $limit );
                } else {
                    $ids = Wpcrc_Algorithms::get_recommendations( $product_id, $algo, $limit );
                }

                foreach ( $ids as $id ) {
                    $id = (int) $id;

                    if ( $id === $product_id ) {
                        continue;
                    }

                    $frequency[ $id ] = ( $frequency[ $id ] ?? 0 ) + 1;

                    if ( ! isset( $sources[ $id ] ) ) {
                        $sources[ $id ] = [];
                    }

                    $sources[ $id ][] = $algo;
                }
            }

            // Fallback to global best-sellers or latest products if no algorithms produced results
            if ( empty( $frequency ) ) {
                $fallback_ids = Wpcrc_Algorithms::get_global_fallback_products( $limit, [ $product_id ] );

                foreach ( $fallback_ids as $fid ) {
                    $frequency[ (int) $fid ] = 1;
                    $sources[ (int) $fid ]   = [ 'fallback' ];
                }
            }

            if ( empty( $frequency ) ) {
                return [];
            }

            // Count only enabled algorithms for proper normalization
            $enabled_count = count( array_filter( $algorithms, function ( $v ) {
                return $v === 'yes';
            } ) );

            // Personalization: boost scores using per-user interest data
            $user_id    = get_current_user_id();
            $candidates = [];

            // Batch-load user interest scores for all candidate products
            if ( $user_id > 0 ) {
                self::preload_user_interests( $user_id, array_keys( $frequency ) );
            }

            foreach ( $frequency as $id => $count ) {
                // Base score from algorithm frequency (normalized 0-1)
                $algo_score = $enabled_count > 0 ? $count / $enabled_count : 0;

                // Personal score from interest_scorer (0 if guest or no data)
                $personal_score = 0.0;

                if ( $user_id > 0 ) {
                    $personal_score = self::get_user_interest( $user_id, $id );
                }

                // Blended score: 60% algorithm relevance + 40% personal interest
                $blended = ( $algo_score * 0.6 ) + ( $personal_score * 0.4 );

                $candidates[ $id ] = $blended;
            }

            // Sort by blended score (highest first)
            arsort( $candidates );

            // Build product data array with exclusion filters
            $products = self::filter_products( $candidates, $limit, $sources );

            // Fill up with more fallback products if filtered results are fewer than requested limit
            if ( count( $products ) < $limit ) {
                $existing_ids  = array_merge( [ $product_id ], wp_list_pluck( $products, 'id' ) );
                $more_fallback = Wpcrc_Algorithms::get_global_fallback_products( $limit - count( $products ), $existing_ids );

                if ( ! empty( $more_fallback ) ) {
                    $more_candidates = [];
                    $more_sources    = [];

                    foreach ( $more_fallback as $fid ) {
                        $more_candidates[ (int) $fid ] = 0.5;
                        $more_sources[ (int) $fid ]    = [ 'fallback' ];
                    }

                    $more_products = self::filter_products( $more_candidates, $limit - count( $products ), $more_sources );
                    $products      = array_merge( $products, $more_products );
                }
            }

            // Apply admin sort order
            $sort_order = Wpcrc_Helper::get_setting( 'sort_order', 'default' );

            if ( $sort_order === 'price_asc' ) {
                usort( $products, function ( $a, $b ) {
                    return $a['price'] <=> $b['price'];
                } );
            } elseif ( $sort_order === 'price_desc' ) {
                usort( $products, function ( $a, $b ) {
                    return $b['price'] <=> $a['price'];
                } );
            }

            $products = apply_filters( 'wpcrc_merged_recommendations', $products, $product_id );

            // Cache the result
            Wpcrc_Cache::set( $cache_key, $products );

            return $products;
        }

        /**
         * Get personalized recommendations for a user — standalone, no product context needed.
         * Usable from sidebar, chat widget, REST API, etc.
         *
         * @param int $user_id User ID (0 = guest, returns global popular).
         * @param int $limit Max products to return.
         * @param array $exclude Product IDs to exclude (e.g. cart items).
         *
         * @return array Array of ['id', 'score', 'price'] entries.
         */
        public static function get_for_user( $user_id = 0, $limit = 8, $exclude = [] ) {
            // Only cache when no custom excludes (widget/shortcode default calls)
            $use_cache = empty( $exclude ) && $user_id > 0;

            if ( $use_cache ) {
                $cache_key = Wpcrc_Cache::user_key( $user_id, $limit );
                $cached    = Wpcrc_Cache::get( $cache_key );

                if ( $cached !== false ) {
                    return $cached;
                }
            }

            $candidates = [];

            if ( $user_id > 0 ) {
                // Get products this user has shown interest in (not purchased)
                $personal = Wpcrc_Interest_Scorer::get_personalized( $user_id, $limit * 3, $exclude );

                foreach ( $personal as $pid ) {
                    // For each interested product, get related recommendations
                    $related = Wpcrc_Algorithms::get_blended_recommendations( $pid, 4 );

                    foreach ( $related as $rid ) {
                        $rid = (int) $rid;

                        if ( $rid === $pid || in_array( $rid, $exclude, true ) ) {
                            continue;
                        }

                        $interest           = self::get_user_interest( $user_id, $rid );
                        $candidates[ $rid ] = ( $candidates[ $rid ] ?? 0 ) + 0.5 + $interest;
                    }
                }

                // Also add directly interested products (high score, not purchased)
                foreach ( $personal as $pid ) {
                    $pid = (int) $pid;

                    if ( in_array( $pid, $exclude, true ) ) {
                        continue;
                    }

                    $interest           = self::get_user_interest( $user_id, $pid );
                    $candidates[ $pid ] = ( $candidates[ $pid ] ?? 0 ) + $interest;
                }
            }

            // Fallback for guests or users with no data: best-selling or latest products
            if ( empty( $candidates ) ) {
                $fallback_ids = Wpcrc_Algorithms::get_global_fallback_products( $limit * 2, $exclude );

                foreach ( $fallback_ids as $pid ) {
                    $candidates[ $pid ] = 1.0;
                }
            }
            // Mix in on-sale products when enabled
            if ( Wpcrc_Helper::get_setting( 'show_onsale', 'no' ) === 'yes' ) {
                $onsale_ids = wc_get_product_ids_on_sale();

                if ( ! empty( $onsale_ids ) ) {
                    // Shuffle and take a subset to keep results diverse
                    shuffle( $onsale_ids );
                    $onsale_sample = array_slice( $onsale_ids, 0, $limit );

                    foreach ( $onsale_sample as $oid ) {
                        $oid = (int) $oid;

                        if ( in_array( $oid, $exclude, true ) ) {
                            continue;
                        }

                        // Boost existing candidates or add with moderate base score
                        $candidates[ $oid ] = ( $candidates[ $oid ] ?? 0 ) + 0.3;
                    }
                }
            }

            arsort( $candidates );

            $result = self::filter_products( $candidates, $limit );

            // Fill up with more fallback products if filtered results are fewer than limit
            if ( count( $result ) < $limit ) {
                $existing_ids  = array_merge( $exclude, wp_list_pluck( $result, 'id' ) );
                $more_fallback = Wpcrc_Algorithms::get_global_fallback_products( $limit - count( $result ), $existing_ids );

                if ( ! empty( $more_fallback ) ) {
                    $more_candidates = [];

                    foreach ( $more_fallback as $fid ) {
                        $more_candidates[ (int) $fid ] = 0.5;
                    }

                    $more_products = self::filter_products( $more_candidates, $limit - count( $result ) );
                    $result        = array_merge( $result, $more_products );
                }
            }

            // Cache the result
            if ( $use_cache ) {
                Wpcrc_Cache::set( $cache_key, $result );
            }

            return $result;
        }

        /* ================================================================
		 * PUBLIC API — clean product ID arrays for external use.
		 * Other plugins can call:
		 *   Wpcrc::get_product_recs( $product_id )
		 *   Wpcrc::get_user_recs( $user_id )
		 *   Wpcrc::get_cart_recs()
		 * ================================================================ */

        /**
         * Get recommended product IDs for a given product.
         * Includes manual picks, global pinned, and algorithm results.
         *
         * @param int $product_id Source product ID.
         * @param int $limit Max products to return.
         *
         * @return int[] Array of product IDs (ordered by relevance).
         */
        public static function get_product_recs( $product_id = 0, $limit = 0 ) {
            $product_id = absint( $product_id );

            if ( ! $product_id ) {
                global $product;

                if ( $product instanceof WC_Product ) {
                    $product_id = $product->get_id();
                }
            }

            if ( ! $product_id ) {
                return [];
            }

            if ( ! $limit ) {
                $limit = absint( Wpcrc_Helper::get_setting( 'recommendation_limit', 8 ) );
            }

            $recs    = self::get_merged_recommendations( $product_id, $limit );
            $rec_ids = ! empty( $recs ) ? wp_list_pluck( $recs, 'id' ) : [];

            // Convert to WC_Product objects for pinned/manual operations
            $products = array_filter( array_map( 'wc_get_product', $rec_ids ) );
            $products = self::prepend_pinned_products( 'product_pinned', $products, [ $product_id ] );
            $products = self::prepend_manual_recs( $product_id, $products );

            return array_map( function ( $p ) {
                return $p->get_id();
            }, array_slice( $products, 0, $limit ) );
        }

        /**
         * Get personalized product IDs for a user.
         * Falls back to popular products for guests.
         *
         * @param int $user_id User ID (0 = guest).
         * @param int $limit Max products to return.
         * @param array $exclude Product IDs to exclude.
         *
         * @return int[] Array of product IDs (ordered by relevance).
         */
        public static function get_user_recs( $user_id = 0, $limit = 0, $exclude = [] ) {
            if ( ! $limit ) {
                $limit = absint( Wpcrc_Helper::get_setting( 'fy_limit', 8 ) );
            }

            $recs    = self::get_for_user( $user_id, $limit, $exclude );
            $rec_ids = ! empty( $recs ) ? wp_list_pluck( $recs, 'id' ) : [];

            $products = array_filter( array_map( 'wc_get_product', $rec_ids ) );
            $products = self::prepend_pinned_products( 'fy_pinned', $products, $exclude );

            return array_map( function ( $p ) {
                return $p->get_id();
            }, array_slice( $products, 0, $limit ) );
        }

        /**
         * Get recommended product IDs based on current cart contents.
         * Aggregates recommendations from all cart products, excluding
         * products already in the cart.
         *
         * @param int $limit Max products to return.
         *
         * @return int[] Array of product IDs (ordered by relevance).
         */
        public static function get_cart_recs( $limit = 0 ) {
            if ( ! function_exists( 'WC' ) || is_null( WC()->cart ) ) {
                return [];
            }

            $cart_items = WC()->cart->get_cart();
            $cart_pids  = [];

            foreach ( $cart_items as $item ) {
                $cart_pids[] = $item['product_id'];
            }

            if ( empty( $cart_pids ) ) {
                return [];
            }

            if ( ! $limit ) {
                $limit = absint( Wpcrc_Helper::get_setting( 'cart_limit', 4 ) );
            }

            // Aggregate recommendations across all cart products
            $frequency = [];

            foreach ( $cart_pids as $pid ) {
                $recs = self::get_merged_recommendations( $pid, 4 );

                foreach ( $recs as $rec ) {
                    $id = (int) $rec['id'];

                    if ( in_array( $id, $cart_pids, true ) ) {
                        continue;
                    }

                    $frequency[ $id ] = ( $frequency[ $id ] ?? 0 ) + $rec['score'];
                }
            }

            // Fallback for newly installed stores with no cart recommendations: best-selling or latest products
            if ( empty( $frequency ) ) {
                $fallback_ids = Wpcrc_Algorithms::get_global_fallback_products( $limit, $cart_pids );

                foreach ( $fallback_ids as $fid ) {
                    $frequency[ (int) $fid ] = 1.0;
                }
            }

            if ( empty( $frequency ) ) {
                return [];
            }

            arsort( $frequency );

            // Validate and filter to visible products
            $result = [];

            foreach ( $frequency as $id => $score ) {
                $product = wc_get_product( $id );

                if ( $product && $product->is_visible() ) {
                    $result[] = $product;
                }

                if ( count( $result ) >= $limit ) {
                    break;
                }
            }

            // Fill up with more fallback products if visible results are fewer than limit
            if ( count( $result ) < $limit ) {
                $existing_ids  = array_merge( $cart_pids, array_map( function ( $p ) { return $p->get_id(); }, $result ) );
                $more_fallback = Wpcrc_Algorithms::get_global_fallback_products( $limit - count( $result ), $existing_ids );

                foreach ( $more_fallback as $fid ) {
                    $p = wc_get_product( $fid );

                    if ( $p && $p->is_visible() ) {
                        $result[] = $p;
                    }

                    if ( count( $result ) >= $limit ) {
                        break;
                    }
                }
            }

            $result = self::prepend_pinned_products( 'cart_pinned', $result, $cart_pids );

            return array_map( function ( $p ) {
                return $p->get_id();
            }, array_slice( $result, 0, $limit ) );
        }

        /**
         * Get recommendation IDs based on products in a completed order.
         * Works like get_cart_recs but sources product IDs from WC_Order.
         *
         * Usage:
         *   Wpcrc::get_order_recs(123)       // uses default limit
         *   Wpcrc::get_order_recs(123, 6)    // custom limit
         *
         * @param int $order_id WooCommerce order ID.
         * @param int $limit Max number of recommendations (0 = use setting).
         *
         * @return int[] Array of product IDs (ordered by relevance).
         */
        public static function get_order_recs( $order_id, $limit = 0 ) {
            $order = wc_get_order( $order_id );

            if ( ! $order ) {
                return [];
            }

            $order_pids = [];

            foreach ( $order->get_items() as $item ) {
                $pid = $item->get_product_id();

                if ( $pid ) {
                    $order_pids[] = $pid;
                }
            }

            if ( empty( $order_pids ) ) {
                return [];
            }

            if ( ! $limit ) {
                $limit = absint( Wpcrc_Helper::get_setting( 'cart_limit', 4 ) );
            }

            // Aggregate recommendations across all order products
            $frequency = [];

            foreach ( $order_pids as $pid ) {
                $recs = self::get_merged_recommendations( $pid, 4 );

                foreach ( $recs as $rec ) {
                    $id = (int) $rec['id'];

                    // Exclude products already in the order
                    if ( in_array( $id, $order_pids, true ) ) {
                        continue;
                    }

                    $frequency[ $id ] = ( $frequency[ $id ] ?? 0 ) + $rec['score'];
                }
            }

            // Fallback for newly installed stores with no order recommendations: best-selling or latest products
            if ( empty( $frequency ) ) {
                $fallback_ids = Wpcrc_Algorithms::get_global_fallback_products( $limit, $order_pids );

                foreach ( $fallback_ids as $fid ) {
                    $frequency[ (int) $fid ] = 1.0;
                }
            }

            if ( empty( $frequency ) ) {
                return [];
            }

            arsort( $frequency );

            // Validate and filter to visible products
            $result = [];

            foreach ( $frequency as $id => $score ) {
                $product = wc_get_product( $id );

                if ( $product && $product->is_visible() ) {
                    $result[] = $product;
                }

                if ( count( $result ) >= $limit ) {
                    break;
                }
            }

            // Fill up with more fallback products if visible results are fewer than limit
            if ( count( $result ) < $limit ) {
                $existing_ids  = array_merge( $order_pids, array_map( function ( $p ) { return $p->get_id(); }, $result ) );
                $more_fallback = Wpcrc_Algorithms::get_global_fallback_products( $limit - count( $result ), $existing_ids );

                foreach ( $more_fallback as $fid ) {
                    $p = wc_get_product( $fid );

                    if ( $p && $p->is_visible() ) {
                        $result[] = $p;
                    }

                    if ( count( $result ) >= $limit ) {
                        break;
                    }
                }
            }

            return array_map( function ( $p ) {
                return $p->get_id();
            }, array_slice( $result, 0, $limit ) );
        }

        /**
         * Batch-load interest scores for a user and a set of product IDs.
         * Populates the static cache so get_user_interest() avoids individual queries.
         *
         * @param int $user_id User ID.
         * @param array $product_ids Product IDs to preload.
         */
        protected static function preload_user_interests( $user_id, $product_ids ) {
            global $wpdb;

            if ( empty( $product_ids ) || $user_id < 1 ) {
                return;
            }

            static $loaded_users = [];

            // Avoid reloading the same user in a single request
            $cache_key = $user_id . '_' . md5( implode( ',', $product_ids ) );

            if ( isset( $loaded_users[ $cache_key ] ) ) {
                return;
            }

            $loaded_users[ $cache_key ] = true;

            $table     = esc_sql( Wpcrc_Helper::table( 'scores' ) );
            $clean_ids = array_map( 'absint', $product_ids );
            $id_places = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for preloading user interest scores.
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT product_id, interest_score FROM {$table} WHERE user_id = %d AND product_id IN ({$id_places})",
                    array_merge( [ $user_id ], $clean_ids )
                )
            );

            // Build lookup for found products
            $found = [];

            foreach ( $results as $row ) {
                $found[ (int) $row->product_id ] = (float) $row->interest_score;
            }

            // Populate static cache for all requested IDs (0 for missing)
            static $cache_ref = null;

            // We need to access the same static $cache used by get_user_interest
            foreach ( $product_ids as $pid ) {
                $raw        = $found[ $pid ] ?? 0;
                $normalized = $raw > 0 ? min( 1.0, $raw / ( $raw + 10 ) ) : 0.0;

                // Store in the static cache of get_user_interest
                self::$interest_cache[ $user_id . '_' . $pid ] = $normalized;
            }
        }

        /**
         * Static cache for user interest scores.
         * Shared between preload_user_interests() and get_user_interest().
         *
         * @var array
         */
        protected static $interest_cache = [];

        /**
         * Get a user's normalized interest score for a product (0.0 to 1.0).
         * Uses preloaded cache when available, falls back to individual query.
         */
        protected static function get_user_interest( $user_id, $product_id ) {
            global $wpdb;

            $key = $user_id . '_' . $product_id;

            if ( isset( self::$interest_cache[ $key ] ) ) {
                return self::$interest_cache[ $key ];
            }

            $table = esc_sql( Wpcrc_Helper::table( 'scores' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for user interest score.
            $score = $wpdb->get_var(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT interest_score FROM {$table} WHERE user_id = %d AND product_id = %d",
                    $user_id,
                    $product_id
                )
            );

            // Normalize: cap at 1.0 using sigmoid-like function
            $raw                          = (float) ( $score ?? 0 );
            $normalized                   = $raw > 0 ? min( 1.0, $raw / ( $raw + 10 ) ) : 0.0;
            self::$interest_cache[ $key ] = $normalized;

            return $normalized;
        }

        /**
         * Get the product page recommendations heading.
         * Priority: product_heading setting > localization widget_title > default.
         *
         * @return string
         */
        protected static function get_product_heading() {
            $custom = Wpcrc_Helper::get_setting( 'product_heading', '' );

            if ( $custom !== '' ) {
                return $custom;
            }

            return Wpcrc_Helper::localization( 'widget_title', esc_html__( 'Recommended for you', 'wpc-smart-recommendations' ) );
        }

        /**
         * Get social proof badge data for a product.
         * Returns the highest-priority badge or null.
         *
         * Priority: purchases today > low stock > wishlist count
         *
         * @param int $product_id Product ID.
         *
         * @return array|null {icon, text, type} or null if no badge.
         */
        public static function get_social_badge( $product_id ) {
            if ( Wpcrc_Helper::get_setting( 'social_badges', 'no' ) !== 'yes' ) {
                return null;
            }

            // 1. Purchases today
            global $wpdb;
            $behavior_table = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
            $today          = current_time( 'Y-m-d' );

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for today purchase count.
            $purchases = (int) $wpdb->get_var(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT COUNT(*) FROM {$behavior_table} WHERE product_id = %d AND behavior_type = 'purchase' AND created_at >= %s",
                    $product_id,
                    $today . ' 00:00:00'
                )
            );

            if ( $purchases >= 3 ) {
                return [
                        'icon' => '🔥',
                        'text' => sprintf(
                        /* translators: %d: number of people */
                                _n( '%d person bought this today', '%d people bought this today', $purchases, 'wpc-smart-recommendations' ),
                                $purchases
                        ),
                        'type' => 'hot',
                ];
            }

            // 2. Low stock
            $product = wc_get_product( $product_id );

            if ( $product && $product->managing_stock() ) {
                $stock         = $product->get_stock_quantity();
                $low_threshold = absint( get_option( 'woocommerce_notify_low_stock_amount', 5 ) );

                if ( $stock > 0 && $stock <= $low_threshold ) {
                    return [
                            'icon' => '⚡',
                            'text' => sprintf(
                            /* translators: %d: stock quantity */
                                    _n( 'Only %d left in stock', 'Only %d left in stock', $stock, 'wpc-smart-recommendations' ),
                                    $stock
                            ),
                            'type' => 'urgency',
                    ];
                }
            }

            // 3. Wishlist count
            if ( class_exists( 'WPCleverWoosw' ) ) {
                $wishlist_count = (int) get_post_meta( $product_id, 'woosw_count', true );

                if ( $wishlist_count >= 5 ) {
                    return [
                            'icon' => '❤️',
                            'text' => sprintf(
                            /* translators: %d: number of people */
                                    _n( '%d person wishlisted this', '%d people wishlisted this', $wishlist_count, 'wpc-smart-recommendations' ),
                                    $wishlist_count
                            ),
                            'type' => 'popular',
                    ];
                }
            }

            return null;
        }

        /**
         * Render social proof badge HTML for a product.
         *
         * @param int $product_id Product ID.
         */
        public static function render_social_badge( $product_id ) {
            $badge = self::get_social_badge( $product_id );

            if ( ! $badge ) {
                return;
            }

            printf(
                    '<div class="wpcrc-badge wpcrc-badge-%s"><span class="wpcrc-badge-icon">%s</span> %s</div>',
                    esc_attr( $badge['type'] ),
                    esc_html( $badge['icon'] ),
                    esc_html( $badge['text'] )
            );
        }

        /**
         * Get on-sale product IDs from the same categories as the given product.
         *
         * @param int $product_id Source product ID.
         * @param int $limit Max results.
         *
         * @return array Product IDs.
         */
        protected static function get_onsale_in_category( $product_id, $limit = 8 ) {
            $product = wc_get_product( $product_id );

            if ( ! $product ) {
                return [];
            }

            $category_ids = $product->get_category_ids();

            if ( empty( $category_ids ) ) {
                return [];
            }

            $onsale_ids = wc_get_product_ids_on_sale();

            if ( empty( $onsale_ids ) ) {
                return [];
            }

            $args = [
                    'post_type'      => 'product',
                    'post_status'    => 'publish',
                    'posts_per_page' => $limit,
                    'post__in'       => $onsale_ids,
                    'post__not_in'   => [ $product_id ],
                    'fields'         => 'ids',
                    'tax_query'      => [
                            [
                                    'taxonomy' => 'product_cat',
                                    'field'    => 'term_id',
                                    'terms'    => $category_ids,
                            ],
                    ],
                    'orderby'        => 'rand',
            ];

            return get_posts( $args );
        }

        /**
         * Get related products based on Save for Later lists.
         * Finds users who saved the same product, returns other products they saved.
         *
         * @param int $product_id Source product ID.
         * @param int $limit Max results.
         *
         * @return array Product IDs.
         */
        protected static function get_save_later_related( $product_id, $limit = 8 ) {
            // Check cache
            $cache_key = Wpcrc_Cache::save_later_key( $product_id );
            $cached    = Wpcrc_Cache::get( $cache_key );

            if ( $cached !== false ) {
                return array_slice( $cached, 0, $limit );
            }

            global $wpdb;

            // Find users who have this product in their save-for-later list
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Querying usermeta directly for save-for-later products.
            $user_ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT user_id FROM {$wpdb->usermeta}
				WHERE meta_key = 'woosl_products'
				AND meta_value LIKE %s
				LIMIT 50",
                    '%"' . $wpdb->esc_like( $product_id ) . '"%'
            ) );

            if ( empty( $user_ids ) ) {
                return [];
            }

            // Collect all products saved by these users
            $frequency = [];

            foreach ( $user_ids as $uid ) {
                $saved = get_user_meta( $uid, 'woosl_products', true );

                if ( ! is_array( $saved ) ) {
                    continue;
                }

                foreach ( $saved as $pid ) {
                    $pid = (int) $pid;

                    if ( $pid === $product_id || $pid < 1 ) {
                        continue;
                    }

                    $frequency[ $pid ] = ( $frequency[ $pid ] ?? 0 ) + 1;
                }
            }

            if ( empty( $frequency ) ) {
                return [];
            }

            // Sort by frequency (most commonly co-saved first)
            arsort( $frequency );

            $result = array_keys( $frequency );

            // Cache full result (slice on read)
            Wpcrc_Cache::set( $cache_key, $result );

            return array_slice( $result, 0, $limit );
        }

        /**
         * Get product IDs the current user has recently purchased.
         * Results are cached per request. Returns empty for guests or when disabled.
         *
         * @return array Product IDs.
         */
        protected static function get_recently_purchased_ids() {
            static $cache = null;

            if ( $cache !== null ) {
                return $cache;
            }

            $cache = [];
            $days  = absint( Wpcrc_Helper::get_setting( 'exclude_purchased_days', 0 ) );

            if ( $days < 1 ) {
                return $cache;
            }

            $user_id = get_current_user_id();

            if ( ! $user_id ) {
                return $cache;
            }

            $orders = wc_get_orders( [
                    'customer_id' => $user_id,
                    'status'      => [ 'wc-completed', 'wc-processing' ],
                    'date_after'  => gmdate( 'Y-m-d', strtotime( "-{$days} days" ) ),
                    'limit'       => 50,
                    'return'      => 'ids',
            ] );

            foreach ( $orders as $order_id ) {
                $order = wc_get_order( $order_id );

                if ( ! $order ) {
                    continue;
                }

                foreach ( $order->get_items() as $item ) {
                    $cache[] = (int) $item->get_product_id();
                }
            }

            $cache = array_unique( $cache );

            return $cache;
        }

        /**
         * Filter and build product data array from scored candidates.
         * Shared by get_merged_recommendations() and get_for_user().
         */
        protected static function filter_products( $candidates, $limit, $sources = [] ) {
            $products              = [];
            $exclude_unpurchasable = Wpcrc_Helper::get_setting( 'exclude_unpurchasable', 'yes' ) === 'yes';
            $exclude_types         = (array) Wpcrc_Helper::get_setting( 'exclude_types', [] );
            $rules                 = class_exists( 'Wpcrc_Rules' ) ? Wpcrc_Rules::get_active_rules() : [];
            $recently_purchased    = self::get_recently_purchased_ids();

            foreach ( $candidates as $id => $score ) {
                $product = wc_get_product( $id );

                if ( ! $product || $product->get_status() !== 'publish' ) {
                    continue;
                }

                // Exclude recently purchased products
                if ( in_array( $id, $recently_purchased, true ) ) {
                    continue;
                }

                if ( $exclude_unpurchasable && ( ! $product->is_purchasable() || ! $product->is_in_stock() ) ) {
                    continue;
                }

                if ( ! empty( $exclude_types ) && in_array( $product->get_type(), $exclude_types, true ) ) {
                    continue;
                }

                // Apply priority rules
                if ( ! empty( $rules ) ) {
                    $rule_result = Wpcrc_Rules::apply( $rules, $product, $score );

                    if ( $rule_result === false ) {
                        continue; // Excluded by rule
                    }

                    $score = $rule_result;
                }

                $item = [
                        'id'    => (int) $id,
                        'score' => round( (float) $score, 4 ),
                        'price' => (float) $product->get_price(),
                ];

                if ( ! empty( $sources[ $id ] ) ) {
                    $item['sources'] = $sources[ $id ];
                }

                $products[] = $item;

                if ( count( $products ) >= $limit ) {
                    break;
                }
            }

            return $products;
        }

        /**
         * Prepend per-product manual recommendations to a WC_Product array.
         * Called AFTER prepend_pinned_products() to ensure manual picks
         * always appear first (highest priority).
         *
         * @param int $product_id Source product ID.
         * @param array $products Array of WC_Product objects.
         *
         * @return array
         */
        protected static function prepend_manual_recs( $product_id, $products ) {
            $manual_ids = get_post_meta( $product_id, '_wpcrc_manual_recs', true );

            if ( empty( $manual_ids ) || ! is_array( $manual_ids ) ) {
                return $products;
            }

            $manual = [];

            foreach ( $manual_ids as $mid ) {
                $mid = absint( $mid );

                if ( $mid && $mid !== $product_id ) {
                    $p = wc_get_product( $mid );

                    if ( $p && $p->get_status() === 'publish' ) {
                        $manual[] = $p;
                    }
                }
            }

            if ( empty( $manual ) ) {
                return $products;
            }

            // Remove manual IDs from original list to avoid duplicates
            $manual_id_list = array_map( function ( $p ) {
                return $p->get_id();
            }, $manual );

            $products = array_filter( $products, function ( $p ) use ( $manual_id_list ) {
                return ! in_array( $p->get_id(), $manual_id_list, true );
            } );

            return array_merge( $manual, array_values( $products ) );
        }

        /**
         * Prepend admin-pinned products to a WC_Product array.
         * Duplicates are removed from the original list.
         *
         * @param string $setting_key Setting key for the pinned product IDs.
         * @param array $products Array of WC_Product objects.
         * @param array $exclude Product IDs to exclude from pinned list.
         *
         * @return array
         */
        protected static function prepend_pinned_products( $setting_key, $products, $exclude = [] ) {
            $pinned_ids = array_filter( array_map( 'absint', (array) Wpcrc_Helper::get_setting( $setting_key, [] ) ) );

            if ( empty( $pinned_ids ) ) {
                return $products;
            }

            // Remove excluded IDs from pinned list
            if ( ! empty( $exclude ) ) {
                $pinned_ids = array_diff( $pinned_ids, $exclude );
            }

            if ( empty( $pinned_ids ) ) {
                return $products;
            }

            $pinned = [];

            foreach ( $pinned_ids as $pid ) {
                $p = wc_get_product( $pid );

                if ( $p && $p->get_status() === 'publish' ) {
                    $pinned[] = $p;
                }
            }

            if ( empty( $pinned ) ) {
                return $products;
            }

            // Remove pinned IDs from original list to avoid duplicates
            $pinned_id_list = array_map( function ( $p ) {
                return $p->get_id();
            }, $pinned );

            $products = array_filter( $products, function ( $p ) use ( $pinned_id_list ) {
                return ! in_array( $p->get_id(), $pinned_id_list, true );
            } );

            return array_merge( $pinned, array_values( $products ) );
        }

        /**
         * Public wrapper for prepend_pinned_products (used by widget).
         *
         * @param string $setting_key Setting key for the pinned product IDs.
         * @param array $products Array of WC_Product objects.
         * @param array $exclude Product IDs to exclude.
         *
         * @return array
         */
        public static function static_prepend_pinned( $setting_key, $products, $exclude = [] ) {
            return self::prepend_pinned_products( $setting_key, $products, $exclude );
        }

        /**
         * Add a "Recommended for you" tab to WC product tabs.
         *
         * @param array $tabs Existing product tabs.
         *
         * @return array
         */
        public function add_recommendations_tab( $tabs ) {
            global $product;

            if ( ! $product && get_the_ID() ) {
                $product = wc_get_product( get_the_ID() );
            }

            if ( ! $product ) {
                return $tabs;
            }

            $recs = self::get_product_recs( $product->get_id(), 1 );

            if ( empty( $recs ) ) {
                return $tabs;
            }

            $tabs['wpcrc'] = [
                    'title'    => self::get_product_heading(),
                    'priority' => 40,
                    'callback' => [ $this, 'render_tab' ],
            ];

            return $tabs;
        }

        /**
         * Render the recommendations tab content.
         */
        public function render_tab() {
            global $product;

            if ( ! $product && get_the_ID() ) {
                $product = wc_get_product( get_the_ID() );
            }

            if ( ! $product ) {
                return;
            }

            $product_id       = $product->get_id();
            $rec_ids          = self::get_product_recs( $product_id );
            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return;
            }

            $columns = absint( Wpcrc_Helper::get_setting( 'columns', 4 ) );
            $layout  = Wpcrc_Helper::get_setting( 'layout', 'grid' );

            // No heading needed — WC tab already shows the title
            if ( $layout === 'list' ) {
                self::render_product_list( $related_products, '', 'tab' );
            } elseif ( $layout === 'carousel' ) {
                self::render_product_carousel( $related_products, '', $columns, 'tab' );
            } else {
                self::render_product_grid( $related_products, '', $columns, 'tab' );
            }
        }

        /**
         * Render recommendation popup (hidden by default, shown by JS after idle).
         */
        public function render_popup() {
            if ( ! is_product() ) {
                return;
            }

            global $product;

            if ( ! $product ) {
                return;
            }

            $product_id       = $product->get_id();
            $rec_ids          = self::get_product_recs( $product_id );
            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return;
            }

            $layout  = Wpcrc_Helper::get_setting( 'layout', 'grid' );
            $columns = absint( Wpcrc_Helper::get_setting( 'columns', 4 ) );
            $title   = self::get_product_heading();
            ?>
            <div id="wpcrc-popup-overlay" class="wpcrc-popup-overlay">
                <div class="wpcrc-popup-modal wpcrc-popup-split">
					<span class="wpcrc-popup-close"
                          aria-label="<?php esc_attr_e( 'Close', 'wpc-smart-recommendations' ); ?>">&times;</span>
                    <div class="wpcrc-popup-hero">
                        <?php echo $product->get_image( 'woocommerce_single' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        ?>
                        <div class="wpcrc-popup-hero-overlay">
                            <div class="wpcrc-popup-hero-name"><?php echo esc_html( $product->get_name() ); ?></div>
                            <div class="wpcrc-popup-hero-price">
                                <?php echo $product->get_price_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                ?>
                            </div>
                        </div>
                    </div>
                    <div class="wpcrc-popup-body">
                        <?php
                        if ( $layout === 'list' ) {
                            self::render_product_list( $related_products, $title, 'popup' );
                        } elseif ( $layout === 'carousel' ) {
                            self::render_product_carousel( $related_products, $title, $columns, 'popup' );
                        } else {
                            self::render_product_grid( $related_products, $title, $columns, 'popup' );
                        }
                        ?>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Render personalized "For You" popup (shown once per session on any page).
         */
        public function render_popup_for_you() {
            // Skip admin, AJAX, and single product pages (already have product-specific recs)
            if ( is_admin() || wp_doing_ajax() || is_product() ) {
                return;
            }

            // Skip excluded pages
            $exclude_pages = array_map( 'absint', (array) Wpcrc_Helper::get_setting( 'fy_exclude_pages', [] ) );

            if ( ! empty( $exclude_pages ) && is_page( $exclude_pages ) ) {
                return;
            }

            $user_id = get_current_user_id();
            $limit   = absint( Wpcrc_Helper::get_setting( 'fy_limit', 8 ) );

            $rec_ids = self::get_user_recs( $user_id, $limit );

            if ( empty( $rec_ids ) ) {
                return;
            }

            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return;
            }

            $layout  = Wpcrc_Helper::get_setting( 'fy_layout', 'list' );
            $columns = absint( Wpcrc_Helper::get_setting( 'fy_columns', 4 ) );

            // Customizable popup text — fall back to defaults if empty
            $fy_icon      = Wpcrc_Helper::get_setting( 'fy_icon', '' );
            $fy_hero_name = Wpcrc_Helper::get_setting( 'fy_hero_name', '' );
            $fy_hero_desc = Wpcrc_Helper::get_setting( 'fy_hero_desc', '' );
            $fy_heading   = Wpcrc_Helper::get_setting( 'fy_heading', '' );

            $icon      = $fy_icon !== '' ? $fy_icon : '✨';
            $hero_name = $fy_hero_name !== '' ? $fy_hero_name : esc_html__( 'Picked For You', 'wpc-smart-recommendations' );
            $hero_desc = $fy_hero_desc !== '' ? $fy_hero_desc : esc_html__( 'Based on your browsing history', 'wpc-smart-recommendations' );
            $title     = $fy_heading !== '' ? $fy_heading : esc_html__( 'Recommended for you', 'wpc-smart-recommendations' );
            ?>
            <div id="wpcrc-popup-for-you" class="wpcrc-popup-overlay">
                <div class="wpcrc-popup-modal wpcrc-popup-split">
					<span class="wpcrc-popup-close"
                          aria-label="<?php esc_attr_e( 'Close', 'wpc-smart-recommendations' ); ?>">&times;</span>
                    <div class="wpcrc-popup-hero wpcrc-popup-hero-branded">
                        <div class="wpcrc-popup-hero-overlay">
                            <span class="wpcrc-popup-hero-icon"><?php echo esc_html( $icon ); ?></span>
                            <div class="wpcrc-popup-hero-name"><?php echo esc_html( $hero_name ); ?></div>
                            <div class="wpcrc-popup-hero-desc"><?php echo esc_html( $hero_desc ); ?></div>
                        </div>
                    </div>
                    <div class="wpcrc-popup-body">
                        <?php
                        if ( $layout === 'list' ) {
                            self::render_product_list( $related_products, $title, 'popup-for-you' );
                        } elseif ( $layout === 'carousel' ) {
                            self::render_product_carousel( $related_products, $title, $columns, 'popup-for-you' );
                        } else {
                            self::render_product_grid( $related_products, $title, $columns, 'popup-for-you' );
                        }
                        ?>
                    </div>
                </div>
            </div>
            <?php
        }

        /**
         * Display merged recommendations on product page using WC related template.
         */
        public function display_product_page() {
            global $product;

            if ( ! $product ) {
                return;
            }

            $product_id       = $product->get_id();
            $rec_ids          = self::get_product_recs( $product_id );
            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return;
            }

            $columns = absint( Wpcrc_Helper::get_setting( 'columns', 4 ) );
            $layout  = Wpcrc_Helper::get_setting( 'layout', 'grid' );
            $title   = self::get_product_heading();

            if ( $layout === 'list' ) {
                self::render_product_list( $related_products, $title, 'product-page' );
            } elseif ( $layout === 'carousel' ) {
                self::render_product_carousel( $related_products, $title, $columns, 'product-page' );
            } else {
                self::render_product_grid( $related_products, $title, $columns, 'product-page' );
            }
        }

        /**
         * Get trending products with time-decay scoring.
         *
         * @param int $limit Max products.
         * @param array $exclude Product IDs to exclude.
         *
         * @return array Array of ['id', 'score', 'price'] entries.
         */
        public static function get_trending( $limit = 8, $exclude = [] ) {
            $scores = get_transient( 'wpcrc_trending' );

            if ( $scores === false ) {
                $window = absint( Wpcrc_Helper::get_setting( 'trending_window', 14 ) );
                $scores = Wpcrc_Algorithms::compute_trending( $window );
            }

            if ( empty( $scores ) ) {
                // Fallback for newly installed stores with no behavioral data: best-selling or latest products
                $fallback_ids = Wpcrc_Algorithms::get_global_fallback_products( $limit, $exclude );
                $scores       = [];

                foreach ( $fallback_ids as $fid ) {
                    $scores[ (int) $fid ] = 1.0;
                }
            }

            if ( empty( $scores ) ) {
                return [];
            }

            foreach ( $exclude as $id ) {
                unset( $scores[ $id ] );
            }

            return self::filter_products( $scores, $limit );
        }

        /**
         * Display trending section on product page.
         */
        public function display_trending() {
            $limit   = absint( Wpcrc_Helper::get_setting( 'trending_limit', 8 ) );
            $columns = absint( Wpcrc_Helper::get_setting( 'trending_columns', 4 ) );

            $exclude = [];

            if ( is_product() ) {
                $exclude[] = get_the_ID();
            }

            $trending         = self::get_trending( $limit, $exclude );
            $rec_ids          = ! empty( $trending ) ? wp_list_pluck( $trending, 'id' ) : [];
            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );
            $related_products = self::prepend_pinned_products( 'trending_pinned', $related_products, $exclude );

            if ( empty( $related_products ) ) {
                return;
            }

            $heading = Wpcrc_Helper::get_setting( 'trending_heading', '' );
            $heading = $heading !== '' ? $heading : Wpcrc_Helper::localization( 'trending_title', esc_html__( 'Trending now', 'wpc-smart-recommendations' ) );
            $layout  = Wpcrc_Helper::get_setting( 'trending_layout', 'grid' );

            if ( $layout === 'list' ) {
                self::render_product_list( $related_products, $heading, 'trending' );
            } elseif ( $layout === 'carousel' ) {
                self::render_product_carousel( $related_products, $heading, $columns, 'trending' );
            } else {
                self::render_product_grid( $related_products, $heading, $columns, 'trending' );
            }
        }

        /**
         * Shortcode: [wpcrc_trending limit="8" columns="4"]
         */
        public function shortcode_trending( $atts ) {
            $atts = shortcode_atts( [
                    'limit'   => absint( Wpcrc_Helper::get_setting( 'trending_limit', 8 ) ),
                    'columns' => absint( Wpcrc_Helper::get_setting( 'trending_columns', 4 ) ),
                    'layout'  => Wpcrc_Helper::get_setting( 'trending_layout', 'grid' ),
                    'ajax'    => 'false',
            ], $atts );

            if ( $atts['ajax'] === 'true' ) {
                return self::ajax_placeholder( 'wpcrc_trending', $atts );
            }

            $trending         = self::get_trending( absint( $atts['limit'] ) );
            $rec_ids          = ! empty( $trending ) ? wp_list_pluck( $trending, 'id' ) : [];
            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );
            $related_products = self::prepend_pinned_products( 'trending_pinned', $related_products );

            if ( empty( $related_products ) ) {
                return '';
            }

            ob_start();
            $heading = Wpcrc_Helper::get_setting( 'trending_heading', '' );
            $heading = $heading !== '' ? $heading : Wpcrc_Helper::localization( 'trending_title', esc_html__( 'Trending now', 'wpc-smart-recommendations' ) );

            if ( $atts['layout'] === 'list' ) {
                self::render_product_list( $related_products, $heading, 'trending' );
            } elseif ( $atts['layout'] === 'carousel' ) {
                self::render_product_carousel( $related_products, $heading, absint( $atts['columns'] ), 'trending' );
            } else {
                self::render_product_grid( $related_products, $heading, absint( $atts['columns'] ), 'trending' );
            }

            return ob_get_clean();
        }

        /**
         * Display recommendations on cart page.
         */
        public function display_cart_page() {
            $rec_ids = self::get_cart_recs();

            if ( empty( $rec_ids ) ) {
                return;
            }

            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return;
            }

            $title   = Wpcrc_Helper::get_setting( 'cart_heading', '' );
            $title   = $title !== '' ? $title : Wpcrc_Helper::localization( 'cart_title', esc_html__( 'You might also like', 'wpc-smart-recommendations' ) );
            $columns = absint( Wpcrc_Helper::get_setting( 'cart_columns', 4 ) );
            $layout  = Wpcrc_Helper::get_setting( 'cart_layout', 'grid' );

            if ( $layout === 'list' ) {
                self::render_product_list( $related_products, $title, 'cart' );
            } elseif ( $layout === 'carousel' ) {
                self::render_product_carousel( $related_products, $title, $columns, 'cart' );
            } else {
                self::render_product_grid( $related_products, $title, $columns, 'cart' );
            }
        }

        /**
         * Override WooCommerce cross-sell IDs with smart recommendations.
         *
         * @param array $cross_sell_ids Original cross-sell product IDs.
         *
         * @return array
         */
        public function override_cross_sell_ids( $cross_sell_ids ) {
            $recs = self::get_cart_recs();

            return ! empty( $recs ) ? $recs : $cross_sell_ids;
        }

        /**
         * Shortcode: [wpcrc_cart limit="4" columns="4" layout="grid"]
         */
        public function shortcode_cart( $atts ) {
            $atts = shortcode_atts( [
                    'limit'   => absint( Wpcrc_Helper::get_setting( 'cart_limit', 4 ) ),
                    'columns' => absint( Wpcrc_Helper::get_setting( 'cart_columns', 4 ) ),
                    'layout'  => Wpcrc_Helper::get_setting( 'cart_layout', 'grid' ),
                    'ajax'    => 'false',
            ], $atts );

            if ( $atts['ajax'] === 'true' ) {
                return self::ajax_placeholder( 'wpcrc_cart', $atts );
            }

            $rec_ids = self::get_cart_recs( absint( $atts['limit'] ) );

            if ( empty( $rec_ids ) ) {
                return '';
            }

            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return '';
            }

            ob_start();
            $title = Wpcrc_Helper::get_setting( 'cart_heading', '' );
            $title = $title !== '' ? $title : Wpcrc_Helper::localization( 'cart_title', esc_html__( 'You might also like', 'wpc-smart-recommendations' ) );

            if ( $atts['layout'] === 'list' ) {
                self::render_product_list( $related_products, $title, 'cart' );
            } elseif ( $atts['layout'] === 'carousel' ) {
                self::render_product_carousel( $related_products, $title, absint( $atts['columns'] ), 'cart' );
            } else {
                self::render_product_grid( $related_products, $title, absint( $atts['columns'] ), 'cart' );
            }

            return ob_get_clean();
        }

        /**
         * Shortcode: [wpcrc_order order_id="123" limit="4" columns="4" layout="grid" title="You might also like"]
         *
         * If order_id is omitted, auto-detects from the WooCommerce thankyou endpoint.
         * Can be used on thank-you pages, order confirmation emails, or any page with an explicit order_id.
         */
        public function shortcode_order( $atts ) {
            $atts = shortcode_atts( [
                    'order_id' => 0,
                    'limit'    => absint( Wpcrc_Helper::get_setting( 'cart_limit', 4 ) ),
                    'columns'  => absint( Wpcrc_Helper::get_setting( 'cart_columns', 4 ) ),
                    'layout'   => Wpcrc_Helper::get_setting( 'cart_layout', 'grid' ),
                    'title'    => Wpcrc_Helper::localization( 'cart_title', esc_html__( 'You might also like', 'wpc-smart-recommendations' ) ),
                    'ajax'     => 'false',
            ], $atts );

            if ( $atts['ajax'] === 'true' ) {
                return self::ajax_placeholder( 'wpcrc_order', $atts );
            }

            $order_id = absint( $atts['order_id'] );

            // Auto-detect from thankyou page endpoint
            if ( ! $order_id ) {
                global $wp;

                if ( isset( $wp->query_vars['order-received'] ) ) {
                    $order_id = absint( $wp->query_vars['order-received'] );
                }
            }

            if ( ! $order_id ) {
                return '';
            }

            $rec_ids = self::get_order_recs( $order_id, absint( $atts['limit'] ) );

            if ( empty( $rec_ids ) ) {
                return '';
            }

            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return '';
            }

            ob_start();

            if ( $atts['layout'] === 'list' ) {
                self::render_product_list( $related_products, $atts['title'], 'order' );
            } elseif ( $atts['layout'] === 'carousel' ) {
                self::render_product_carousel( $related_products, $atts['title'], absint( $atts['columns'] ), 'order' );
            } else {
                self::render_product_grid( $related_products, $atts['title'], absint( $atts['columns'] ), 'order' );
            }

            return ob_get_clean();
        }

        /**
         * Replace WC native related products with smart recommendations.
         *
         * @param array $related_posts Original related product IDs.
         * @param int $product_id Current product ID.
         * @param array $args Query args including 'limit' and 'excluded_ids'.
         *
         * @return array
         */
        public function smart_related( $related_posts, $product_id, $args = [] ) {
            $limit = ! empty( $args['limit'] ) ? absint( $args['limit'] ) : ( count( $related_posts ) ?: 4 );
            $recs  = self::get_product_recs( $product_id, $limit );

            if ( ! empty( $recs ) ) {
                return $recs;
            }

            return $related_posts;
        }

        /**
         * Output related products with plugin's limit and columns.
         */
        public function output_related_products() {
            echo '<div class="wpcrc-products wpcrc-related-wrapper">';

            woocommerce_related_products( [
                    'posts_per_page' => absint( Wpcrc_Helper::get_setting( 'recommendation_limit', 8 ) ),
                    'columns'        => absint( Wpcrc_Helper::get_setting( 'columns', 4 ) ),
                    'orderby'        => 'none',
            ] );

            echo '</div>';
        }

        /**
         * Open tracking wrapper around WC cross-sells output.
         */
        public function open_cross_sell_wrapper() {
            echo '<div class="wpcrc-products wpcrc-cross-sell-wrapper">';
        }

        /**
         * Close tracking wrapper around WC cross-sells output.
         */
        public function close_cross_sell_wrapper() {
            echo '</div>';
        }

        /**
         * Shortcode: [wpcrc_recommendations id="123" limit="8"]
         */
        public function shortcode( $atts ) {
            global $product;

            $default_id = ( $product instanceof WC_Product ) ? $product->get_id() : get_the_ID();

            $atts = shortcode_atts( [
                    'id'     => $default_id,
                    'limit'  => 8,
                    'title'  => '',
                    'layout' => 'grid',
                    'ajax'   => 'false',
            ], $atts );

            if ( $atts['ajax'] === 'true' ) {
                return self::ajax_placeholder( 'wpcrc_product', $atts );
            }

            $rec_ids          = self::get_product_recs( absint( $atts['id'] ), absint( $atts['limit'] ) );
            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return '';
            }

            $columns = absint( Wpcrc_Helper::get_setting( 'columns', 4 ) );
            $title   = $atts['title'];

            ob_start();

            if ( $atts['layout'] === 'list' ) {
                self::render_product_list( $related_products, $title, 'shortcode' );
            } elseif ( $atts['layout'] === 'carousel' ) {
                self::render_product_carousel( $related_products, $title, $columns, 'shortcode' );
            } else {
                self::render_product_grid( $related_products, $title, $columns, 'shortcode' );
            }

            return ob_get_clean();
        }

        /**
         * Shortcode [wpcrc_for_you] — personalized recommendations for the current user.
         * Falls back to popular products for guests or users with no data.
         *
         * @param array $atts Shortcode attributes: limit, title, columns.
         *
         * @return string
         */
        public function shortcode_for_you( $atts ) {
            $atts = shortcode_atts( [
                    'limit'   => 8,
                    'title'   => esc_html__( 'Recommended for you', 'wpc-smart-recommendations' ),
                    'columns' => 0,
                    'layout'  => 'grid',
                    'ajax'    => 'false',
            ], $atts );

            if ( $atts['ajax'] === 'true' ) {
                return self::ajax_placeholder( 'wpcrc_for_you', $atts );
            }

            $user_id = get_current_user_id();
            $limit   = absint( $atts['limit'] ) ?: 8;
            $columns = absint( $atts['columns'] ) ?: absint( Wpcrc_Helper::get_setting( 'columns', 4 ) );

            // Exclude current product if on a product page
            $exclude = [];

            if ( is_singular( 'product' ) ) {
                $exclude[] = get_the_ID();
            }

            $rec_ids          = self::get_user_recs( $user_id, $limit, $exclude );
            $related_products = array_filter( array_map( 'wc_get_product', $rec_ids ) );

            if ( empty( $related_products ) ) {
                return '';
            }

            ob_start();

            if ( $atts['layout'] === 'list' ) {
                self::render_product_list( $related_products, $atts['title'], 'for-you' );
            } elseif ( $atts['layout'] === 'carousel' ) {
                self::render_product_carousel( $related_products, $atts['title'], $columns, 'for-you' );
            } else {
                self::render_product_grid( $related_products, $atts['title'], $columns, 'for-you' );
            }

            return ob_get_clean();
        }

        /**
         * Shortcode [wpcrc_recent_viewed] — recently viewed products.
         * Data lives in localStorage, so we render a placeholder container
         * that frontend JS fills via AJAX.
         *
         * @param array $atts Shortcode attributes: limit, title, columns, layout.
         *
         * @return string
         */
        public function shortcode_recent_viewed( $atts ) {
            $atts = shortcode_atts( [
                    'limit'   => 6,
                    'title'   => esc_html__( 'Recently viewed', 'wpc-smart-recommendations' ),
                    'columns' => absint( Wpcrc_Helper::get_setting( 'columns', 4 ) ),
                    'layout'  => 'grid',
            ], $atts );

            $limit   = absint( $atts['limit'] ) ?: 6;
            $columns = absint( $atts['columns'] ) ?: 4;
            $layout  = sanitize_key( $atts['layout'] );
            $title   = esc_html( $atts['title'] );

            $class = 'wpcrc-recently-viewed wpcrc-widget';

            if ( $layout === 'list' ) {
                $class .= ' wpcrc-layout-list';
            }

            ob_start();
            ?>
            <div class="<?php echo esc_attr( $class ); ?>" data-limit="<?php echo esc_attr( $limit ); ?>"
                 data-columns="<?php echo esc_attr( $columns ); ?>" data-layout="<?php echo esc_attr( $layout ); ?>">
                <?php if ( $title ) { ?>
                    <h2><?php echo esc_html( $title ); ?></h2>
                <?php } ?>
                <?php if ( $layout === 'list' ) { ?>
                    <div class="wpcrc-products wpcrc-products-list"></div>
                <?php } else { ?>
                    <div class="wpcrc-products wpcrc-products-grid wpcrc-columns-<?php echo esc_attr( $columns ); ?>"></div>
                <?php } ?>
            </div>
            <?php
            return ob_get_clean();
        }

        /**
         * Generate a placeholder div for AJAX-loaded shortcodes.
         * Contains data attributes that frontend JS uses to fetch content after page load.
         *
         * @param string $shortcode Shortcode tag name.
         * @param array  $atts     Shortcode attributes (ajax key is excluded).
         *
         * @return string HTML placeholder.
         */
        protected static function ajax_placeholder( $shortcode, $atts ) {
            // Remove 'ajax' from attributes — not needed server-side
            unset( $atts['ajax'] );

            return sprintf(
                '<div class="wpcrc-ajax-placeholder wpcrc-widget" data-shortcode="%s" data-atts="%s"><div class="wpcrc-ajax-loading"></div></div>',
                esc_attr( $shortcode ),
                esc_attr( wp_json_encode( $atts ) )
            );
        }

        /**
         * WC AJAX handler: render a shortcode server-side and return its HTML.
         * Called by frontend JS for cache-safe AJAX loading.
         */
        public function ajax_render_shortcode() {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Cache-safe public AJAX rendering of recommendation widgets.
            $shortcode = sanitize_key( wp_unslash( $_POST['shortcode'] ?? '' ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Cache-safe public AJAX rendering of recommendation widgets.
            $atts_json = sanitize_text_field( wp_unslash( $_POST['atts'] ?? '{}' ) );
            $atts      = json_decode( $atts_json, true );

            if ( ! is_array( $atts ) ) {
                $atts = [];
            }

            // Whitelist allowed shortcodes
            $allowed = [ 'wpcrc_product', 'wpcrc_trending', 'wpcrc_for_you', 'wpcrc_cart', 'wpcrc_order' ];

            if ( ! in_array( $shortcode, $allowed, true ) ) {
                wp_send_json_error( 'Invalid shortcode' );
            }

            // Force ajax=false to prevent infinite recursion
            $atts['ajax'] = 'false';

            // Sanitize attributes
            $sanitized = [];

            foreach ( $atts as $key => $value ) {
                $sanitized[ sanitize_key( $key ) ] = sanitize_text_field( $value );
            }

            // Build and execute the shortcode
            $shortcode_str = '[' . $shortcode;

            foreach ( $sanitized as $key => $value ) {
                $shortcode_str .= ' ' . $key . '="' . esc_attr( $value ) . '"';
            }

            $shortcode_str .= ']';

            $html = do_shortcode( $shortcode_str );

            wp_send_json_success( $html );
        }

        /**
         * Render a product grid using content-product-grid.php template.
         * Template can be overridden in theme at wpcrc/content-product-grid.php.
         *
         * @param array $products WC_Product objects.
         * @param string $title Section heading.
         * @param int $columns Number of columns.
         * @param string $context Usage context for CSS targeting.
         */
        protected static function render_product_grid( $products, $title, $columns, $context = 'default' ) {
            $product_link = Wpcrc_Helper::get_setting( 'product_link', 'same_tab' );

            // Build link attributes
            $link_class = '';
            $link_extra = '';

            if ( $product_link === 'new_tab' ) {
                $link_extra = ' target="_blank" rel="noopener"';
            } elseif ( $product_link === 'quick_view' ) {
                $link_class = ' woosq-link';
            }

            echo '<div class="wpcrc-grid wpcrc-grid-' . esc_attr( $context ) . '">';

            if ( $title ) {
                echo '<h2 class="wpcrc-grid-title">' . esc_html( $title ) . '</h2>';
            }

            echo '<div class="wpcrc-products wpcrc-products-grid wpcrc-columns-' . esc_attr( $columns ) . '">';

            foreach ( $products as $product ) {
                Wpcrc_Helper::get_template( 'content-product-grid.php', [
                        'product'    => $product,
                        'link_class' => $link_class,
                        'link_extra' => $link_extra,
                        'context'    => $context,
                ] );
            }

            echo '</div></div>';
        }

        /**
         * Render products in a vertical list layout.
         *
         * @param array $products WC_Product objects.
         * @param string $title Section heading.
         * @param string $context Usage context for CSS targeting.
         */
        protected static function render_product_list( $products, $title, $context = 'default' ) {
            $product_link = Wpcrc_Helper::get_setting( 'product_link', 'same_tab' );

            // Build link attributes
            $link_class = '';
            $link_extra = '';

            if ( $product_link === 'new_tab' ) {
                $link_extra = ' target="_blank" rel="noopener"';
            } elseif ( $product_link === 'quick_view' ) {
                $link_class = ' woosq-link';
            }

            echo '<div class="wpcrc-list wpcrc-list-' . esc_attr( $context ) . '">';

            if ( $title ) {
                echo '<h2 class="wpcrc-list-title">' . esc_html( $title ) . '</h2>';
            }

            echo '<div class="wpcrc-products wpcrc-products-list">';

            foreach ( $products as $product ) {
                Wpcrc_Helper::get_template( 'content-product-list.php', [
                        'product'    => $product,
                        'link_class' => $link_class,
                        'link_extra' => $link_extra,
                        'context'    => $context,
                ] );
            }

            echo '</div></div>';
        }

        /**
         * Render products in a horizontal carousel layout using CSS scroll-snap.
         *
         * @param array $products WC_Product objects.
         * @param string $title Section heading.
         * @param int $columns Number of visible columns (determines item width).
         * @param string $context Usage context for CSS targeting.
         */
        protected static function render_product_carousel( $products, $title, $columns, $context = 'default' ) {
            $product_link = Wpcrc_Helper::get_setting( 'product_link', 'same_tab' );

            // Build link attributes
            $link_class = '';
            $link_extra = '';

            if ( $product_link === 'new_tab' ) {
                $link_extra = ' target="_blank" rel="noopener"';
            } elseif ( $product_link === 'quick_view' ) {
                $link_class = ' woosq-link';
            }

            $carousel_id = 'wpcrc-carousel-' . wp_unique_id();

            echo '<div class="wpcrc-carousel wpcrc-carousel-' . esc_attr( $context ) . '" id="' . esc_attr( $carousel_id ) . '">';

            if ( $title ) {
                echo '<div class="wpcrc-carousel-header">';
                echo '<h2 class="wpcrc-carousel-title">' . esc_html( $title ) . '</h2>';
                echo '<div class="wpcrc-carousel-nav">';
                echo '<span class="wpcrc-carousel-prev" aria-label="' . esc_attr__( 'Previous', 'wpc-smart-recommendations' ) . '">&#8249;</span>';
                echo '<span class="wpcrc-carousel-next" aria-label="' . esc_attr__( 'Next', 'wpc-smart-recommendations' ) . '">&#8250;</span>';
                echo '</div></div>';
            } else {
                echo '<div class="wpcrc-carousel-header wpcrc-carousel-header-nav-only">';
                echo '<div class="wpcrc-carousel-nav">';
                echo '<span class="wpcrc-carousel-prev" aria-label="' . esc_attr__( 'Previous', 'wpc-smart-recommendations' ) . '">&#8249;</span>';
                echo '<span class="wpcrc-carousel-next" aria-label="' . esc_attr__( 'Next', 'wpc-smart-recommendations' ) . '">&#8250;</span>';
                echo '</div></div>';
            }

            echo '<div class="wpcrc-carousel-track wpcrc-columns-' . esc_attr( $columns ) . '">';

            foreach ( $products as $product ) {
                Wpcrc_Helper::get_template( 'content-product-grid.php', [
                        'product'    => $product,
                        'link_class' => $link_class,
                        'link_extra' => $link_extra,
                        'context'    => $context,
                ] );
            }

            echo '</div></div>';
        }
    }

    function Wpcrc() {
        return Wpcrc::instance();
    }
}
