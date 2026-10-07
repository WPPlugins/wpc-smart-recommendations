<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Backend' ) ) {
    class Wpcrc_Backend {
        protected static $instance = null;

        public static function instance() {
            if ( is_null( self::$instance ) ) {
                self::$instance = new self();
            }

            return self::$instance;
        }

        function __construct() {
            add_action( 'admin_init', [ $this, 'register_settings' ] );
            add_filter( 'pre_update_option', [ $this, 'last_saved' ], 10, 2 );
            add_action( 'admin_menu', [ $this, 'admin_menu' ] );
            add_action( 'admin_enqueue_scripts', [ $this, 'admin_enqueue_scripts' ] );
            add_filter( 'plugin_action_links', [ $this, 'action_links' ], 10, 2 );

            // Run initial computation on first activation
            add_action( 'admin_init', [ $this, 'maybe_initial_scan' ] );

            // AJAX for testing tab
            add_action( 'wp_ajax_wpcrc_test_recommendations', [ $this, 'ajax_test_recommendations' ] );

            // AJAX for page search
            add_action( 'wp_ajax_wpcrc_search_pages', [ $this, 'ajax_search_pages' ] );

            // Product data tab for manual recommendations
            add_filter( 'woocommerce_product_data_tabs', [ $this, 'product_data_tab' ] );
            add_action( 'woocommerce_product_data_panels', [ $this, 'product_data_panel' ] );
            add_action( 'woocommerce_process_product_meta', [ $this, 'save_product_meta' ] );
        }

        function register_settings() {
            register_setting( 'wpcrc_settings', 'wpcrc_settings', [
                    'type'              => 'array',
                    'sanitize_callback' => [ Wpcrc_Helper::class, 'sanitize_array' ],
            ] );
        }

        function last_saved( $value, $option ) {
            if ( $option == 'wpcrc_settings' ) {
                $value['_last_saved']    = current_time( 'timestamp' );
                $value['_last_saved_by'] = get_current_user_id();
            }

            return $value;
        }

        function admin_menu() {
            add_submenu_page( 'wpclever', esc_html__( 'WPC Smart Recommendations', 'wpc-smart-recommendations' ), esc_html__( 'Recommendations', 'wpc-smart-recommendations' ), 'manage_options', 'wpclever-wpcrc', [
                    $this,
                    'admin_menu_content',
            ] );
        }

        function admin_enqueue_scripts( $hook ) {
            // Load on product edit pages for the Recommendations data tab
            if ( in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
                $screen = get_current_screen();

                if ( $screen && $screen->post_type === 'product' ) {
                    wp_enqueue_style( 'wpcrc-backend', WPCRC_URI . 'assets/css/backend.css', [], WPCRC_VERSION );
                    wp_enqueue_script( 'wpcrc-product-meta', WPCRC_URI . 'assets/js/backend.js', [
                            'jquery',
                            'selectWoo',
                            'jquery-ui-sortable'
                    ], WPCRC_VERSION, true );
                    wp_enqueue_style( 'select2' );
                    wp_localize_script( 'wpcrc-product-meta', 'wpcrc_admin', [
                            'ajax_url'     => admin_url( 'admin-ajax.php' ),
                            'nonce_search' => wp_create_nonce( 'search-products' ),
                    ] );
                }
            }

            if ( strpos( $hook, 'wpclever-wpcrc' ) === false ) {
                return;
            }

            wp_enqueue_style( 'wpcrc-backend', WPCRC_URI . 'assets/css/backend.css', [ 'woocommerce_admin_styles' ], WPCRC_VERSION );
            wp_enqueue_script( 'wpcrc-backend', WPCRC_URI . 'assets/js/backend.js', [
                    'jquery',
                    'selectWoo',
                    'jquery-ui-sortable'
            ], WPCRC_VERSION, true );
            wp_enqueue_style( 'select2' );

            wp_localize_script( 'wpcrc-backend', 'wpcrc_admin', [
                    'ajax_url'        => admin_url( 'admin-ajax.php' ),
                    'nonce'           => wp_create_nonce( 'wpcrc_admin_nonce' ),
                    'nonce_search'    => wp_create_nonce( 'search-products' ),
                    'nonce_customers' => wp_create_nonce( 'search-customers' ),
                    'nonce_pages'     => wp_create_nonce( 'wpcrc_search_pages' ),
            ] );
        }

        function admin_menu_content() {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $active_tab = sanitize_key( wp_unslash( $_GET['tab'] ?? 'settings' ) );

            $tabs = [
                'settings'   => esc_html__( 'Settings', 'wpc-smart-recommendations' ),
                'statistics' => esc_html__( 'Statistics', 'wpc-smart-recommendations' ),
                'status'     => esc_html__( 'Status', 'wpc-smart-recommendations' ),
                'preview'    => esc_html__( 'Preview', 'wpc-smart-recommendations' ),
            ];
            $title_badge = $tabs[ $active_tab ] ?? esc_html__( 'Settings', 'wpc-smart-recommendations' );
            ?>
            <div class="wrap wpcrc-settings-wrap">
                <!-- Header banner -->
                <div class="wpcrc-settings-header">
                    <div class="wpcrc-settings-header-inner">
                        <div class="wpcrc-header-left">
                            <div class="wpcrc-logo">
                                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <path d="M16 6l2.29 2.29-4.88 4.88-4-4L2 16.59 3.41 18l6-6 4 4 6.3-6.29L22 12V6z"/>
                                </svg>
                            </div>
                            <div>
                                <h1>
                                    <?php echo esc_html__( 'WPC Smart Recommendations', 'wpc-smart-recommendations' ) . ' ' . esc_html( WPCRC_VERSION ); ?>
                                </h1>
                                <p class="wpcrc-tagline">
                                    <?php esc_html_e( 'Smart product recommendations with behavioral tracking and personalization.', 'wpc-smart-recommendations' ); ?>
                                </p>
                            </div>
                        </div>
                        <?php if ( $title_badge ) : ?>
                            <div class="wpcrc-settings-status-badge"><?php echo esc_html( $title_badge ); ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Navigation -->
                <div class="wpcrc-admin-nav">
                    <div class="wpcrc-nav-container">
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcrc&tab=settings' ) ); ?>"
                           class="wpcrc-nav-item <?php echo esc_attr( $active_tab === 'settings' ? 'active' : '' ); ?>">
                            <?php esc_html_e( 'Settings', 'wpc-smart-recommendations' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcrc&tab=statistics' ) ); ?>"
                           class="wpcrc-nav-item <?php echo esc_attr( $active_tab === 'statistics' ? 'active' : '' ); ?>">
                            <?php esc_html_e( 'Statistics', 'wpc-smart-recommendations' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcrc&tab=status' ) ); ?>"
                           class="wpcrc-nav-item <?php echo esc_attr( $active_tab === 'status' ? 'active' : '' ); ?>">
                            <?php esc_html_e( 'Status', 'wpc-smart-recommendations' ); ?>
                        </a>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wpclever-wpcrc&tab=preview' ) ); ?>"
                           class="wpcrc-nav-item <?php echo esc_attr( $active_tab === 'preview' ? 'active' : '' ); ?>">
                            <?php esc_html_e( 'Preview', 'wpc-smart-recommendations' ); ?>
                        </a>
                    </div>
                </div>

                <?php if ( isset( $_GET['settings-updated'] ) && sanitize_text_field( wp_unslash( $_GET['settings-updated'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                    <div class="notice notice-success is-dismissible">
                        <p><?php esc_html_e( 'Settings saved successfully.', 'wpc-smart-recommendations' ); ?></p>
                    </div>
                <?php } ?>

                <div class="wpcrc-settings-page-content">
                    <?php
                    if ( $active_tab === 'settings' ) {
                        $this->render_settings_tab();
                    } elseif ( $active_tab === 'statistics' ) {
                        $this->render_statistics_tab();
                    } elseif ( $active_tab === 'status' ) {
                        $this->render_status_tab();
                    } elseif ( $active_tab === 'preview' ) {
                        $this->render_preview_tab();
                    }
                    ?>
                </div>
            </div>
            <?php
        }

        /**
         * Render Settings tab.
         */
        protected function render_settings_tab() {
            $show_copurchase    = Wpcrc_Helper::get_setting( 'show_copurchase', 'yes' );
            $show_coview        = Wpcrc_Helper::get_setting( 'show_coview', 'yes' );
            $show_best_category = Wpcrc_Helper::get_setting( 'show_best_category', 'yes' );
            $show_recently      = Wpcrc_Helper::get_setting( 'show_recently_viewed', 'yes' );
            $show_on_cart       = Wpcrc_Helper::get_setting( 'show_on_cart', 'yes' );
            $cart_position      = Wpcrc_Helper::get_setting( 'cart_position', 'after_cross_sells' );
            $checkout_position  = Wpcrc_Helper::get_setting( 'checkout_position', 'none' );
            $cart_layout        = Wpcrc_Helper::get_setting( 'cart_layout', 'grid' );
            $cart_columns       = Wpcrc_Helper::get_setting( 'cart_columns', 4 );
            $trending_layout    = Wpcrc_Helper::get_setting( 'trending_layout', 'grid' );
            $trending_columns   = Wpcrc_Helper::get_setting( 'trending_columns', 4 );
            $show_sort          = Wpcrc_Helper::get_setting( 'sort_order', 'default' );
            $rec_limit          = Wpcrc_Helper::get_setting( 'recommendation_limit', 8 );
            $cart_limit         = Wpcrc_Helper::get_setting( 'cart_limit', 4 );
            $columns            = Wpcrc_Helper::get_setting( 'columns', 4 );
            $layout             = Wpcrc_Helper::get_setting( 'layout', 'grid' );
            $position           = Wpcrc_Helper::get_setting( 'product_page_position', 'after_related' );
            $popup_delay        = Wpcrc_Helper::get_setting( 'popup_delay', 10 );
            $exclude_unp        = Wpcrc_Helper::get_setting( 'exclude_unpurchasable', 'yes' );
            $exclude_types      = (array) Wpcrc_Helper::get_setting( 'exclude_types', [] );
            $product_link       = Wpcrc_Helper::get_setting( 'product_link', 'same_tab' );
            $popup_for_you      = Wpcrc_Helper::get_setting( 'popup_for_you', 'no' );
            $fy_limit           = Wpcrc_Helper::get_setting( 'fy_limit', 8 );
            $fy_layout          = Wpcrc_Helper::get_setting( 'fy_layout', 'list' );
            $fy_columns         = Wpcrc_Helper::get_setting( 'fy_columns', 4 );
            ?>
            <form method="post" action="options.php">
                <?php settings_fields( 'wpcrc_settings' ); ?>

                <div class="wpcrc-settings-tabs">
                    <button type="button" class="wpcrc-settings-tab active"
                            data-tab="general"><?php esc_html_e( 'General', 'wpc-smart-recommendations' ); ?></button>
                    <button type="button" class="wpcrc-settings-tab"
                            data-tab="personalized"><?php esc_html_e( 'Personalized', 'wpc-smart-recommendations' ); ?></button>
                    <button type="button" class="wpcrc-settings-tab"
                            data-tab="product-page"><?php esc_html_e( 'Product Page', 'wpc-smart-recommendations' ); ?></button>
                    <button type="button" class="wpcrc-settings-tab"
                            data-tab="trending"><?php esc_html_e( 'Trending', 'wpc-smart-recommendations' ); ?></button>
                    <button type="button" class="wpcrc-settings-tab"
                            data-tab="cart-page"><?php esc_html_e( 'Cart & Checkout', 'wpc-smart-recommendations' ); ?></button>
                    <button type="button" class="wpcrc-settings-tab"
                            data-tab="algorithms"><?php esc_html_e( 'Algorithms', 'wpc-smart-recommendations' ); ?></button>
                    <button type="button" class="wpcrc-settings-tab"
                            data-tab="rules"><?php esc_html_e( 'Rules', 'wpc-smart-recommendations' ); ?> <span class="wpcrc-tab-badge-pro">PRO</span></button>
                </div>

                <div class="wpcrc-settings-tab-content active" data-tab="general">
                    <div class="wpcrc-card">
                        <h2 class="wpcrc-card-title"><?php esc_html_e( 'General Settings', 'wpc-smart-recommendations' ); ?></h2>
                        <p class="wpcrc-card-desc">
                            <?php esc_html_e( 'These settings apply globally to all recommendation contexts (product page, personalized popup, shortcodes).', 'wpc-smart-recommendations' ); ?>
                        </p>
                        <table class="wpcrc-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Sort order', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[sort_order]">
                                            <option value="default" <?php selected( $show_sort, 'default' ); ?>>
                                                <?php esc_html_e( 'Default (by relevance)', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="price_asc" <?php selected( $show_sort, 'price_asc' ); ?>>
                                                <?php esc_html_e( 'Price: Low to High', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="price_desc" <?php selected( $show_sort, 'price_desc' ); ?>>
                                                <?php esc_html_e( 'Price: High to Low', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'How recommended products are sorted in the list.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <?php esc_html_e( 'Exclude unpurchasable products', 'wpc-smart-recommendations' ); ?>
                                </th>
                                <td>
                                    <label><select name="wpcrc_settings[exclude_unpurchasable]">
                                            <option value="yes" <?php selected( $exclude_unp, 'yes' ); ?>>
                                                <?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="no" <?php selected( $exclude_unp, 'no' ); ?>>
                                                <?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Hide out-of-stock and non-purchasable products from recommendations.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Exclude recently purchased', 'wpc-smart-recommendations' ); ?>
                                </th>
                                <td>
                                    <label><select name="wpcrc_settings[exclude_purchased_days]">
                                            <option value="0" <?php selected( Wpcrc_Helper::get_setting( 'exclude_purchased_days', '0' ), '0' ); ?>><?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?></option>
                                            <option value="7" <?php selected( Wpcrc_Helper::get_setting( 'exclude_purchased_days', '0' ), '7' ); ?>><?php esc_html_e( 'Last 7 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="14" <?php selected( Wpcrc_Helper::get_setting( 'exclude_purchased_days', '0' ), '14' ); ?>>
                                                <?php esc_html_e( 'Last 14 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="30" <?php selected( Wpcrc_Helper::get_setting( 'exclude_purchased_days', '0' ), '30' ); ?>>
                                                <?php esc_html_e( 'Last 30 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="60" <?php selected( Wpcrc_Helper::get_setting( 'exclude_purchased_days', '0' ), '60' ); ?>>
                                                <?php esc_html_e( 'Last 60 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="90" <?php selected( Wpcrc_Helper::get_setting( 'exclude_purchased_days', '0' ), '90' ); ?>>
                                                <?php esc_html_e( 'Last 90 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Hide products the logged-in user has already purchased within this period.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Exclude product types', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <select name="wpcrc_settings[exclude_types][]" class="wpcrc-select-product-types"
                                            multiple="multiple" style="width: 400px;">
                                        <?php
                                        $product_types = wc_get_product_types();

                                        foreach ( $product_types as $type_slug => $type_name ) {
                                            $selected = in_array( $type_slug, $exclude_types, true ) ? 'selected' : '';
                                            echo '<option value="' . esc_attr( $type_slug ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $type_name ) . '</option>';
                                        }
                                        ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'Selected product types will be excluded from recommendations.', 'wpc-smart-recommendations' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Product link', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[product_link]">
                                            <option value="same_tab" <?php selected( $product_link, 'same_tab' ); ?>>
                                                <?php esc_html_e( 'Same tab', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="new_tab" <?php selected( $product_link, 'new_tab' ); ?>>
                                                <?php esc_html_e( 'New tab', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="quick_view" <?php selected( $product_link, 'quick_view' ); ?>>
                                                <?php esc_html_e( 'Quick View popup', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'How product links open in recommendation widgets. Quick View requires WPC Smart Quick View plugin.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Social proof badges', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[social_badges]">
                                            <option value="yes" <?php selected( Wpcrc_Helper::get_setting( 'social_badges', 'no' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?></option>
                                            <option value="no" <?php selected( Wpcrc_Helper::get_setting( 'social_badges', 'no' ), 'no' ); ?>><?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?></option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Show micro-copy like "🔥 12 people bought this today" on recommended products.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Cache TTL', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[cache_ttl]">
                                            <option value="0" <?php selected( Wpcrc_Helper::get_setting( 'cache_ttl', '2' ), '0' ); ?>>
                                                <?php esc_html_e( 'Disabled', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="1" <?php selected( Wpcrc_Helper::get_setting( 'cache_ttl', '2' ), '1' ); ?>>
                                                <?php esc_html_e( '1 hour', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="2" <?php selected( Wpcrc_Helper::get_setting( 'cache_ttl', '2' ), '2' ); ?>>
                                                <?php esc_html_e( '2 hours', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="4" <?php selected( Wpcrc_Helper::get_setting( 'cache_ttl', '2' ), '4' ); ?>>
                                                <?php esc_html_e( '4 hours', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="8" <?php selected( Wpcrc_Helper::get_setting( 'cache_ttl', '2' ), '8' ); ?>>
                                                <?php esc_html_e( '8 hours', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="24" <?php selected( Wpcrc_Helper::get_setting( 'cache_ttl', '2' ), '24' ); ?>><?php esc_html_e( '24 hours', 'wpc-smart-recommendations' ); ?></option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'How long to cache recommendation results. Higher values improve performance on high-traffic stores.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Behavioral tracking', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <?php $tracking_scope = Wpcrc_Helper::get_setting( 'tracking_scope', 'all' ); ?>
                                    <label><select name="wpcrc_settings[tracking_scope]">
                                            <option value="all" <?php selected( $tracking_scope, 'all' ); ?>>
                                                <?php esc_html_e( 'All visitors', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="logged_in" <?php selected( $tracking_scope, 'logged_in' ); ?>>
                                                <?php esc_html_e( 'Logged-in users only', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'For high-traffic stores, tracking only logged-in users significantly reduces server load and database growth.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Data retention', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <?php $retention = Wpcrc_Helper::get_setting( 'behavior_retention', '30' ); ?>
                                    <label><select name="wpcrc_settings[behavior_retention]">
                                            <option value="7" <?php selected( $retention, '7' ); ?>>
                                                <?php esc_html_e( '7 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="14" <?php selected( $retention, '14' ); ?>>
                                                <?php esc_html_e( '14 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="30" <?php selected( $retention, '30' ); ?>>
                                                <?php esc_html_e( '30 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="60" <?php selected( $retention, '60' ); ?>>
                                                <?php esc_html_e( '60 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="90" <?php selected( $retention, '90' ); ?>>
                                                <?php esc_html_e( '90 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="180" <?php selected( $retention, '180' ); ?>>
                                                <?php esc_html_e( '180 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="365" <?php selected( $retention, '365' ); ?>>
                                                <?php esc_html_e( '365 days', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Behavioral data and sessions older than this will be automatically deleted daily. Shorter retention reduces database size.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="wpcrc-settings-tab-content" data-tab="personalized">
                    <div class="wpcrc-card">
                        <h2 class="wpcrc-card-title">
                            <?php esc_html_e( 'Personalized Recommendations', 'wpc-smart-recommendations' ); ?>
                        </h2>
                        <p class="wpcrc-card-desc">
                            <?php esc_html_e( 'Personalized recommendations based on user browsing history and purchase behavior. Shown as a popup once per session on any page (except product pages). Shortcode: [wpcrc_for_you]', 'wpc-smart-recommendations' ); ?>
                        </p>
                        <table class="wpcrc-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Show popup', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[popup_for_you]" id="wpcrc-fy-select">
                                            <option value="no" <?php selected( $popup_for_you, 'no' ); ?>>
                                                <?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="all" <?php selected( $popup_for_you, 'all' ); ?>>
                                                <?php esc_html_e( 'All visitors', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="user" <?php selected( $popup_for_you, 'user' ); ?>>
                                                <?php esc_html_e( 'Logged-in users only', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="guest" <?php selected( $popup_for_you, 'guest' ); ?>>
                                                <?php esc_html_e( 'Guests only', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Popup delay', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="0" max="30" name="wpcrc_settings[fy_popup_delay]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'fy_popup_delay', 3 ) ); ?>"
                                                  class="small-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Seconds to wait before showing the popup after page load.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Products to show', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="2" max="100" name="wpcrc_settings[fy_limit]"
                                                  value="<?php echo esc_attr( $fy_limit ); ?>"
                                                  class="small-text"/></label>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Layout', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[fy_layout]" id="wpcrc-fy-layout-select">
                                            <option value="grid" <?php selected( $fy_layout, 'grid' ); ?>>
                                                <?php esc_html_e( 'Grid', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="carousel" <?php selected( $fy_layout, 'carousel' ); ?>>
                                                <?php esc_html_e( 'Carousel', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="list" <?php selected( $fy_layout, 'list' ); ?>>
                                                <?php esc_html_e( 'List', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep" id="wpcrc-fy-columns-row"
                                style="<?php echo ( $popup_for_you === 'no' || $fy_layout === 'list' ) ? 'display:none;' : ''; ?>">
                                <th scope="row"><?php esc_html_e( 'Columns', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="2" max="6" name="wpcrc_settings[fy_columns]"
                                                  value="<?php echo esc_attr( $fy_columns ); ?>"/></label>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Pinned products', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <select name="wpcrc_settings[fy_pinned][]" class="wpcrc-product-search"
                                            multiple="multiple"
                                            style="width: 400px;"
                                            data-placeholder="<?php esc_attr_e( 'Search for products&hellip;', 'wpc-smart-recommendations' ); ?>">
                                        <?php
                                        $fy_pinned = (array) Wpcrc_Helper::get_setting( 'fy_pinned', [] );
                                        foreach ( $fy_pinned as $pid ) {
                                            $p = wc_get_product( $pid );
                                            if ( $p ) {
                                                echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( $p->get_name() ) . ' (#' . absint( $pid ) . ')</option>';
                                            }
                                        }
                                        ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'These products will always appear at the top of the personalized recommendations list.', 'wpc-smart-recommendations' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Icon', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="text" name="wpcrc_settings[fy_icon]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'fy_icon', '' ) ); ?>"
                                                  placeholder="✨" class="regular-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Emoji or text icon displayed in the popup hero section.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Hero name', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="text" name="wpcrc_settings[fy_hero_name]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'fy_hero_name', '' ) ); ?>"
                                                  placeholder="<?php esc_attr_e( 'Picked For You', 'wpc-smart-recommendations' ); ?>"
                                                  class="regular-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Main heading in the popup hero panel.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Hero description', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="text" name="wpcrc_settings[fy_hero_desc]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'fy_hero_desc', '' ) ); ?>"
                                                  placeholder="<?php esc_attr_e( 'Based on your browsing history', 'wpc-smart-recommendations' ); ?>"
                                                  class="regular-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Subtitle text below the hero name.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Products heading', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="text" name="wpcrc_settings[fy_heading]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'fy_heading', '' ) ); ?>"
                                                  placeholder="<?php esc_attr_e( 'Recommended for you', 'wpc-smart-recommendations' ); ?>"
                                                  class="regular-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Heading above the product list in the popup body.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr class="wpcrc-fy-dep"
                                style="<?php echo esc_attr( $popup_for_you === 'no' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Exclude pages', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <select name="wpcrc_settings[fy_exclude_pages][]" class="wpcrc-page-search"
                                            multiple="multiple"
                                            style="width: 400px;"
                                            data-placeholder="<?php esc_attr_e( 'Search for pages&hellip;', 'wpc-smart-recommendations' ); ?>">
                                        <?php
                                        $fy_exclude_pages = (array) Wpcrc_Helper::get_setting( 'fy_exclude_pages', [] );
                                        foreach ( $fy_exclude_pages as $page_id ) {
                                            $page = get_post( $page_id );
                                            if ( $page && $page->post_status === 'publish' ) {
                                                echo '<option value="' . esc_attr( $page_id ) . '" selected>' . esc_html( $page->post_title ) . ' (#' . absint( $page_id ) . ')</option>';
                                            }
                                        }
                                        ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'The popup will not appear on the selected pages. Product pages are always excluded.', 'wpc-smart-recommendations' ); ?>
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="wpcrc-settings-tab-content" data-tab="product-page">
                    <div class="wpcrc-card">
                        <h2 class="wpcrc-card-title">
                            <?php esc_html_e( 'Product Page Recommendations', 'wpc-smart-recommendations' ); ?>
                        </h2>
                        <p class="wpcrc-card-desc">
                            <?php esc_html_e( 'Product-specific recommendations merged from enabled algorithms (co-purchase, co-view, category, etc.). Shortcode: [wpcrc_product]', 'wpc-smart-recommendations' ); ?>
                        </p>
                        <table class="wpcrc-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Position', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[product_page_position]"
                                                   id="wpcrc-position-select">
                                            <option value="none" <?php selected( $position, 'none' ); ?>>
                                                <?php esc_html_e( 'None', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="below_add_to_cart" <?php selected( $position, 'below_add_to_cart' ); ?>>
                                                <?php esc_html_e( 'Below add-to-cart button', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="below_meta" <?php selected( $position, 'below_meta' ); ?>>
                                                <?php esc_html_e( 'Below product meta', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="below_summary" <?php selected( $position, 'below_summary' ); ?>>
                                                <?php esc_html_e( 'Below product summary', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="before_related" <?php selected( $position, 'before_related' ); ?>>
                                                <?php esc_html_e( 'Before related products', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="after_related" <?php selected( $position, 'after_related' ); ?>>
                                                <?php esc_html_e( 'After related products', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="override_related" <?php selected( $position, 'override_related' ); ?>>
                                                <?php esc_html_e( 'Override native related', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="in_tab" <?php selected( $position, 'in_tab' ); ?>>
                                                <?php esc_html_e( 'In a new tab', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="popup" <?php selected( $position, 'popup' ); ?>>
                                                <?php esc_html_e( 'In a popup', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr id="wpcrc-popup-delay-row"
                                style="<?php echo esc_attr( $position !== 'popup' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Popup idle delay', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="1" max="120" name="wpcrc_settings[popup_delay]"
                                                  value="<?php echo esc_attr( $popup_delay ); ?>"
                                                  class="small-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Show popup after this many seconds of user inactivity.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Products to show', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="2" max="100"
                                                  name="wpcrc_settings[recommendation_limit]"
                                                  value="<?php echo esc_attr( $rec_limit ); ?>"
                                                  class="small-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Total number of recommended products to display (merged from all algorithms).', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Layout', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[layout]" id="wpcrc-layout-select">
                                            <option value="grid" <?php selected( $layout, 'grid' ); ?>>
                                                <?php esc_html_e( 'Grid', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="carousel" <?php selected( $layout, 'carousel' ); ?>>
                                                <?php esc_html_e( 'Carousel', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="list" <?php selected( $layout, 'list' ); ?>>
                                                <?php esc_html_e( 'List', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Grid uses WooCommerce product cards. Carousel adds horizontal scrolling. List shows a compact vertical list.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr id="wpcrc-columns-row" style="<?php echo esc_attr( $layout === 'list' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Columns', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="2" max="6" name="wpcrc_settings[columns]"
                                                  value="<?php echo esc_attr( $columns ); ?>"/></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Pinned products', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <select name="wpcrc_settings[product_pinned][]" class="wpcrc-product-search"
                                            multiple="multiple"
                                            style="width: 400px;"
                                            data-placeholder="<?php esc_attr_e( 'Search for products&hellip;', 'wpc-smart-recommendations' ); ?>">
                                        <?php
                                        $product_pinned = (array) Wpcrc_Helper::get_setting( 'product_pinned', [] );
                                        foreach ( $product_pinned as $pid ) {
                                            $p = wc_get_product( $pid );
                                            if ( $p ) {
                                                echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( $p->get_name() ) . ' (#' . absint( $pid ) . ')</option>';
                                            }
                                        }
                                        ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'These products will always appear at the top of the product page recommendations list.', 'wpc-smart-recommendations' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Products heading', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="text" name="wpcrc_settings[product_heading]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'product_heading', '' ) ); ?>"
                                                  placeholder="<?php esc_attr_e( 'Recommended for you', 'wpc-smart-recommendations' ); ?>"
                                                  class="regular-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Heading above the product recommendations list. Leave empty to use default.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="wpcrc-settings-tab-content" data-tab="cart-page">
                    <div class="wpcrc-card">
                        <h2 class="wpcrc-card-title">
                            <?php esc_html_e( 'Cart & Checkout Recommendations', 'wpc-smart-recommendations' ); ?>
                        </h2>
                        <p class="wpcrc-card-desc">
                            <?php esc_html_e( 'Recommendations for all products in the cart, merged and deduplicated. Uses the same algorithms as Product Page. Shortcode: [wpcrc_cart]', 'wpc-smart-recommendations' ); ?>
                        </p>
                        <table class="wpcrc-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Position on Cart page', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[cart_position]">
                                            <option value="none" <?php selected( $cart_position, 'none' ); ?>>
                                                <?php esc_html_e( 'None', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="before_cross_sells" <?php selected( $cart_position, 'before_cross_sells' ); ?>><?php esc_html_e( 'Before cross-sells', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="after_cross_sells" <?php selected( $cart_position, 'after_cross_sells' ); ?>><?php esc_html_e( 'After cross-sells', 'wpc-smart-recommendations' ); ?></option>
                                            <option value="override_cross_sells" <?php selected( $cart_position, 'override_cross_sells' ); ?>>
                                                <?php esc_html_e( 'Override native cross-sells', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Position on Checkout page', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[checkout_position]">
                                            <option value="none" <?php selected( $checkout_position, 'none' ); ?>>
                                                <?php esc_html_e( 'None', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="before_order_review" <?php selected( $checkout_position, 'before_order_review' ); ?>>
                                                <?php esc_html_e( 'Before order review', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="after_order_review" <?php selected( $checkout_position, 'after_order_review' ); ?>>
                                                <?php esc_html_e( 'After order review', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="before_customer_details" <?php selected( $checkout_position, 'before_customer_details' ); ?>>
                                                <?php esc_html_e( 'Before customer details', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="after_customer_details" <?php selected( $checkout_position, 'after_customer_details' ); ?>>
                                                <?php esc_html_e( 'After customer details', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Products to show', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="1" max="100" name="wpcrc_settings[cart_limit]"
                                                  value="<?php echo esc_attr( $cart_limit ); ?>"
                                                  class="small-text"/></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Layout', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[cart_layout]" id="wpcrc-cart-layout-select">
                                            <option value="grid" <?php selected( $cart_layout, 'grid' ); ?>>
                                                <?php esc_html_e( 'Grid', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="carousel" <?php selected( $cart_layout, 'carousel' ); ?>>
                                                <?php esc_html_e( 'Carousel', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="list" <?php selected( $cart_layout, 'list' ); ?>>
                                                <?php esc_html_e( 'List', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr id="wpcrc-cart-columns-row"
                                style="<?php echo esc_attr( $cart_layout === 'list' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Columns', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="2" max="6" name="wpcrc_settings[cart_columns]"
                                                  value="<?php echo esc_attr( $cart_columns ); ?>"/></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Pinned products', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <select name="wpcrc_settings[cart_pinned][]" class="wpcrc-product-search"
                                            multiple="multiple"
                                            style="width: 400px;"
                                            data-placeholder="<?php esc_attr_e( 'Search for products&hellip;', 'wpc-smart-recommendations' ); ?>">
                                        <?php
                                        $cart_pinned = (array) Wpcrc_Helper::get_setting( 'cart_pinned', [] );
                                        foreach ( $cart_pinned as $pid ) {
                                            $p = wc_get_product( $pid );
                                            if ( $p ) {
                                                echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( $p->get_name() ) . ' (#' . absint( $pid ) . ')</option>';
                                            }
                                        }
                                        ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'These products will always appear at the top of the cart page recommendations list.', 'wpc-smart-recommendations' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Products heading', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="text" name="wpcrc_settings[cart_heading]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'cart_heading', '' ) ); ?>"
                                                  placeholder="<?php esc_attr_e( 'You might also like', 'wpc-smart-recommendations' ); ?>"
                                                  class="regular-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Heading above the cart recommendations list. Leave empty to use default.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                <div class="wpcrc-settings-tab-content" data-tab="trending">
                    <div class="wpcrc-card">
                        <h2 class="wpcrc-card-title"><?php esc_html_e( 'Trending Now', 'wpc-smart-recommendations' ); ?></h2>
                        <p class="wpcrc-card-desc">
                            <?php esc_html_e( 'Most popular products across the store using time-decay scoring on views, add-to-carts, and purchases. Shortcode: [wpcrc_trending]', 'wpc-smart-recommendations' ); ?>
                        </p>
                        <table class="wpcrc-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Position', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[trending_position]">
                                            <option value="none" <?php selected( Wpcrc_Helper::get_setting( 'trending_position', 'none' ), 'none' ); ?>><?php esc_html_e( 'None', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="below_summary" <?php selected( Wpcrc_Helper::get_setting( 'trending_position', 'none' ), 'below_summary' ); ?>>
                                                <?php esc_html_e( 'Below product summary', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="before_related" <?php selected( Wpcrc_Helper::get_setting( 'trending_position', 'none' ), 'before_related' ); ?>>
                                                <?php esc_html_e( 'Before related products', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="after_related" <?php selected( Wpcrc_Helper::get_setting( 'trending_position', 'none' ), 'after_related' ); ?>>
                                                <?php esc_html_e( 'After related products', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Products to show', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="2" max="100" name="wpcrc_settings[trending_limit]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'trending_limit', 8 ) ); ?>"
                                                  class="small-text"/></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Time window (days)', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="3" max="90" name="wpcrc_settings[trending_window]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'trending_window', 14 ) ); ?>"
                                                  class="small-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Recent events within this window are weighted higher.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Layout', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[trending_layout]"
                                                   id="wpcrc-trending-layout-select">
                                            <option value="grid" <?php selected( $trending_layout, 'grid' ); ?>>
                                                <?php esc_html_e( 'Grid', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="carousel" <?php selected( $trending_layout, 'carousel' ); ?>>
                                                <?php esc_html_e( 'Carousel', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="list" <?php selected( $trending_layout, 'list' ); ?>>
                                                <?php esc_html_e( 'List', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                </td>
                            </tr>
                            <tr id="wpcrc-trending-columns-row"
                                style="<?php echo esc_attr( $trending_layout === 'list' ? 'display:none;' : '' ); ?>">
                                <th scope="row"><?php esc_html_e( 'Columns', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="number" min="2" max="6" name="wpcrc_settings[trending_columns]"
                                                  value="<?php echo esc_attr( $trending_columns ); ?>"/></label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Pinned products', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <select name="wpcrc_settings[trending_pinned][]" class="wpcrc-product-search"
                                            multiple="multiple" style="width: 400px;"
                                            data-placeholder="<?php esc_attr_e( 'Search for products&hellip;', 'wpc-smart-recommendations' ); ?>">
                                        <?php
                                        $trending_pinned = (array) Wpcrc_Helper::get_setting( 'trending_pinned', [] );
                                        foreach ( $trending_pinned as $pid ) {
                                            $p = wc_get_product( $pid );
                                            if ( $p ) {
                                                echo '<option value="' . esc_attr( $pid ) . '" selected>' . esc_html( $p->get_name() ) . ' (#' . absint( $pid ) . ')</option>';
                                            }
                                        }
                                        ?>
                                    </select>
                                    <p class="description">
                                        <?php esc_html_e( 'These products will always appear at the top of the trending list.', 'wpc-smart-recommendations' ); ?>
                                    </p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Products heading', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><input type="text" name="wpcrc_settings[trending_heading]"
                                                  value="<?php echo esc_attr( Wpcrc_Helper::get_setting( 'trending_heading', '' ) ); ?>"
                                                  placeholder="<?php esc_attr_e( 'Trending now', 'wpc-smart-recommendations' ); ?>"
                                                  class="regular-text"/></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Heading above the trending products list. Leave empty to use default.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>

                        </table>
                    </div>
                </div>

                <div class="wpcrc-settings-tab-content" data-tab="algorithms">
                    <div class="wpcrc-card">
                        <h2 class="wpcrc-card-title"><?php esc_html_e( 'Algorithm Sources', 'wpc-smart-recommendations' ); ?></h2>
                        <p class="wpcrc-card-desc">
                            <?php esc_html_e( 'Products from enabled algorithms are merged into a single list. Products appearing in more algorithms rank higher.', 'wpc-smart-recommendations' ); ?>
                        </p>
                        <table class="wpcrc-form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Customers also bought', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[show_copurchase]">
                                            <option value="yes" <?php selected( $show_copurchase, 'yes' ); ?>>
                                                <?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="no" <?php selected( $show_copurchase, 'no' ); ?>>
                                                <?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Based on order history co-purchase patterns.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Customers also viewed', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[show_coview]">
                                            <option value="yes" <?php selected( $show_coview, 'yes' ); ?>>
                                                <?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="no" <?php selected( $show_coview, 'no' ); ?>>
                                                <?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Based on browsing session co-view data.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Based on Save for Later', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <?php if ( class_exists( 'WPCleverWoosl' ) ) { ?>
                                        <label><select name="wpcrc_settings[show_save_later]">
                                                <option value="yes" <?php selected( Wpcrc_Helper::get_setting( 'show_save_later', 'yes' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?></option>
                                                <option value="no" <?php selected( Wpcrc_Helper::get_setting( 'show_save_later', 'yes' ), 'no' ); ?>><?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?></option>
                                            </select></label>
                                        <span
                                                class="description"><?php esc_html_e( 'Products saved for later by the same users.', 'wpc-smart-recommendations' ); ?></span>
                                    <?php } else { ?>
                                        <label><select disabled>
                                                <option>
                                                    <?php esc_html_e( 'Requires WPC Save for Later', 'wpc-smart-recommendations' ); ?>
                                                </option>
                                            </select></label>
                                    <?php } ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Based on Wishlist', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <?php if ( class_exists( 'WPCleverWoosw' ) ) { ?>
                                        <label><select name="wpcrc_settings[show_wishlist]">
                                                <option value="yes" <?php selected( Wpcrc_Helper::get_setting( 'show_wishlist', 'yes' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?></option>
                                                <option value="no" <?php selected( Wpcrc_Helper::get_setting( 'show_wishlist', 'yes' ), 'no' ); ?>><?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?></option>
                                            </select></label>
                                        <span
                                                class="description"><?php esc_html_e( 'Products wishlisted by the same users.', 'wpc-smart-recommendations' ); ?></span>
                                    <?php } else { ?>
                                        <label><select disabled>
                                                <option>
                                                    <?php esc_html_e( 'Requires WPC Smart Wishlist', 'wpc-smart-recommendations' ); ?>
                                                </option>
                                            </select></label>
                                    <?php } ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Based on Compare', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <?php if ( class_exists( 'WPCleverWoosc' ) ) { ?>
                                        <label><select name="wpcrc_settings[show_compare]">
                                                <option value="yes" <?php selected( Wpcrc_Helper::get_setting( 'show_compare', 'yes' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?></option>
                                                <option value="no" <?php selected( Wpcrc_Helper::get_setting( 'show_compare', 'yes' ), 'no' ); ?>><?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?></option>
                                            </select></label>
                                        <span
                                                class="description"><?php esc_html_e( 'Products compared together in the same session.', 'wpc-smart-recommendations' ); ?></span>
                                    <?php } else { ?>
                                        <label><select disabled>
                                                <option>
                                                    <?php esc_html_e( 'Requires WPC Smart Compare', 'wpc-smart-recommendations' ); ?>
                                                </option>
                                            </select></label>
                                    <?php } ?>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Best sellers in category', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[show_best_category]">
                                            <option value="yes" <?php selected( $show_best_category, 'yes' ); ?>>
                                                <?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="no" <?php selected( $show_best_category, 'no' ); ?>>
                                                <?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Fallback: top sellers from the same category.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'On sale in category', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[show_onsale]">
                                            <option value="yes" <?php selected( Wpcrc_Helper::get_setting( 'show_onsale', 'no' ), 'yes' ); ?>><?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?></option>
                                            <option value="no" <?php selected( Wpcrc_Helper::get_setting( 'show_onsale', 'no' ), 'no' ); ?>><?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?></option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Products currently on sale in the same category.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row"><?php esc_html_e( 'Recently viewed', 'wpc-smart-recommendations' ); ?></th>
                                <td>
                                    <label><select name="wpcrc_settings[show_recently_viewed]">
                                            <option value="yes" <?php selected( $show_recently, 'yes' ); ?>>
                                                <?php esc_html_e( 'Yes', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                            <option value="no" <?php selected( $show_recently, 'no' ); ?>>
                                                <?php esc_html_e( 'No', 'wpc-smart-recommendations' ); ?>
                                            </option>
                                        </select></label>
                                    <span
                                            class="description"><?php esc_html_e( 'Tracked via browser localStorage.', 'wpc-smart-recommendations' ); ?></span>
                                </td>
                            </tr>

                        </table>
                    </div>
                </div>

                <div class="wpcrc-settings-tab-content" data-tab="rules">
                    <div class="wpcrc-card">
                        <h2 class="wpcrc-card-title"><?php esc_html_e( 'Priority Rules', 'wpc-smart-recommendations' ); ?></h2>
                        <p class="wpcrc-card-desc">
                            <?php esc_html_e( 'Rules modify recommendation scores. Products matching a rule can be boosted, penalized, or excluded. Drag to reorder — rules are applied from top to bottom.', 'wpc-smart-recommendations' ); ?>
                        </p>

                        <div class="wpcrc-rules-pro-notice">
                            <div class="wpcrc-rules-pro-notice-icon">
                                <svg viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                                </svg>
                            </div>
                            <div class="wpcrc-rules-pro-notice-body">
                                <div class="wpcrc-rules-pro-notice-badge">
                                    <?php esc_html_e( 'Premium Feature', 'wpc-smart-recommendations' ); ?>
                                </div>
                                <h4 class="wpcrc-rules-pro-notice-title">
                                    <?php esc_html_e( 'Priority Rules Execution is Available in Premium', 'wpc-smart-recommendations' ); ?>
                                </h4>
                                <p class="wpcrc-rules-pro-notice-desc">
                                    <?php esc_html_e( 'You can create, customize, and save priority rules below. However, scoring adjustments and product exclusion rules are executed exclusively in the Premium version. All rules configured here will be automatically applied when you upgrade to Premium.', 'wpc-smart-recommendations' ); ?>
                                </p>
                                <div class="wpcrc-rules-pro-notice-actions">
                                    <a href="<?php echo esc_url( 'https://wpclever.net/downloads/smart-recommendations/' ); ?>" target="_blank" rel="noopener noreferrer" class="wpcrc-btn-pro">
                                        <?php esc_html_e( 'Upgrade to Premium', 'wpc-smart-recommendations' ); ?>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <line x1="5" y1="12" x2="19" y2="12"></line>
                                            <polyline points="12 5 19 12 12 19"></polyline>
                                        </svg>
                                    </a>
                                </div>
                            </div>
                        </div>

                        <div id="wpcrc-rules-container">
                            <?php
                            $rules = (array) Wpcrc_Helper::get_setting( 'priority_rules', [] );

                            if ( ! empty( $rules ) ) {
                                foreach ( $rules as $i => $rule ) {
                                    self::render_rule_row( $i, $rule );
                                }
                            }
                            ?>
                        </div>

                        <div class="wpcrc-add-rule" id="wpcrc-add-rule">
                            <span>+</span> <?php esc_html_e( 'Add New Rule', 'wpc-smart-recommendations' ); ?>
                        </div>
                    </div>
                </div>

                <div class="wpcrc-submit-row">
                    <?php
                    submit_button( '', 'primary', 'submit', false );

                    if ( function_exists( 'wpc_last_saved' ) ) {
                        wpc_last_saved( WPCRC_Helper::get_settings() );
                    }
                    ?>
                    <a class="wpclever_export wpcrc-export-btn"
                       data-key="wpcrc_settings"
                       data-name="<?php esc_attr_e( 'WPC Smart Recommendations Settings', 'wpc-smart-recommendations' ); ?>"><span
                                class="dashicons dashicons-database-export"></span> <?php esc_html_e( 'Import / Export', 'wpc-smart-recommendations' ); ?></a>
                </div>
            </form>
            <?php
        }

        /**
         * Render a single rule row for the settings UI.
         */
        protected static function render_rule_row( $index, $rule = [] ) {
            $defaults = [
                    'enabled'         => 'yes',
                    'condition_type'  => 'product_age',
                    'condition_op'    => '<',
                    'condition_value' => '30',
                    'action_type'     => 'boost',
                    'action_value'    => '50',
            ];
            $rule     = wp_parse_args( $rule, $defaults );
            $prefix   = "wpcrc_settings[priority_rules][{$index}]";
            ?>
            <div class="wpcrc-rule-row">
                <span class="wpcrc-rule-handle dashicons dashicons-menu"
                      title="<?php esc_attr_e( 'Drag to reorder', 'wpc-smart-recommendations' ); ?>"></span>
                <label class="wpcrc-switch">
                    <input type="hidden" name="<?php echo esc_attr( $prefix ); ?>[enabled]" value="no"/>
                    <input type="checkbox" class="wpcrc-rule-enabled" name="<?php echo esc_attr( $prefix ); ?>[enabled]"
                           value="yes"
                            <?php checked( $rule['enabled'], 'yes' ); ?> />
                    <span class="wpcrc-switch-slider"></span>
                </label>

                <span><?php esc_html_e( 'If', 'wpc-smart-recommendations' ); ?></span>

                <select name="<?php echo esc_attr( $prefix ); ?>[condition_type]" class="wpcrc-rule-condition-type">
                    <option value="product_age" <?php selected( $rule['condition_type'], 'product_age' ); ?>>
                        <?php esc_html_e( 'Product age (days)', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="price" <?php selected( $rule['condition_type'], 'price' ); ?>>
                        <?php esc_html_e( 'Price', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="stock_quantity" <?php selected( $rule['condition_type'], 'stock_quantity' ); ?>>
                        <?php esc_html_e( 'Stock quantity', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="on_sale" <?php selected( $rule['condition_type'], 'on_sale' ); ?>>
                        <?php esc_html_e( 'On sale', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="featured" <?php selected( $rule['condition_type'], 'featured' ); ?>>
                        <?php esc_html_e( 'Featured', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="category" <?php selected( $rule['condition_type'], 'category' ); ?>>
                        <?php esc_html_e( 'Category (IDs)', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="tag" <?php selected( $rule['condition_type'], 'tag' ); ?>>
                        <?php esc_html_e( 'Tag (IDs)', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="product_type" <?php selected( $rule['condition_type'], 'product_type' ); ?>>
                        <?php esc_html_e( 'Product type', 'wpc-smart-recommendations' ); ?>
                    </option>
                </select>

                <select name="<?php echo esc_attr( $prefix ); ?>[condition_op]">
                    <option value="<" <?php selected( $rule['condition_op'], '<' ); ?>>&lt;</option>
                    <option value="<=" <?php selected( $rule['condition_op'], '<=' ); ?>>&le;</option>
                    <option value="=" <?php selected( $rule['condition_op'], '=' ); ?>>=</option>
                    <option value="!=" <?php selected( $rule['condition_op'], '!=' ); ?>>&ne;</option>
                    <option value=">=" <?php selected( $rule['condition_op'], '>=' ); ?>>&ge;</option>
                    <option value=">" <?php selected( $rule['condition_op'], '>' ); ?>>&gt;</option>
                    <option value="in" <?php selected( $rule['condition_op'], 'in' ); ?>>in</option>
                    <option value="not_in" <?php selected( $rule['condition_op'], 'not_in' ); ?>>not in</option>
                </select>

                <input type="text" name="<?php echo esc_attr( $prefix ); ?>[condition_value]"
                       value="<?php echo esc_attr( $rule['condition_value'] ); ?>" placeholder="value"
                       class="wpcrc-rule-condition-val"/>

                <span><?php esc_html_e( 'then', 'wpc-smart-recommendations' ); ?></span>

                <select name="<?php echo esc_attr( $prefix ); ?>[action_type]">
                    <option value="boost" <?php selected( $rule['action_type'], 'boost' ); ?>>
                        <?php esc_html_e( 'Boost %', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="penalize" <?php selected( $rule['action_type'], 'penalize' ); ?>>
                        <?php esc_html_e( 'Penalize %', 'wpc-smart-recommendations' ); ?>
                    </option>
                    <option value="exclude" <?php selected( $rule['action_type'], 'exclude' ); ?>>
                        <?php esc_html_e( 'Exclude', 'wpc-smart-recommendations' ); ?>
                    </option>
                </select>

                <input type="number" name="<?php echo esc_attr( $prefix ); ?>[action_value]"
                       value="<?php echo esc_attr( $rule['action_value'] ); ?>" min="0" max="500"
                       class="wpcrc-rule-action-val"/>

                <button type="button" class="wpcrc-remove-rule"
                        title="<?php esc_attr_e( 'Remove', 'wpc-smart-recommendations' ); ?>">&times;
                </button>
            </div>
            <?php
        }

        /**
         * Render Status tab.
         */
        protected function render_status_tab() {
            global $wpdb;

            $pairs_table    = esc_sql( Wpcrc_Helper::table( 'pairs' ) );
            $behavior_table = esc_sql( Wpcrc_Helper::table( 'behavior' ) );
            $sessions_table = esc_sql( Wpcrc_Helper::table( 'sessions' ) );
            $scores_table   = esc_sql( Wpcrc_Helper::table( 'scores' ) );

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table count for admin data status.
            $pairs_count    = $wpdb->get_var( "SELECT COUNT(*) FROM {$pairs_table}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table count for admin data status.
            $behavior_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$behavior_table}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table count for admin data status.
            $sessions_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$sessions_table}" );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table count for admin data status.
            $scores_count   = $wpdb->get_var( "SELECT COUNT(*) FROM {$scores_table}" );

            // Algorithm breakdown.
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query for algorithm breakdown.
            $algorithms = $wpdb->get_results( "SELECT algorithm, COUNT(*) as count FROM {$pairs_table} GROUP BY algorithm" );

            // WPC plugin detection
            $has_wishlist   = class_exists( 'WPCleverWoosw' );
            $has_compare    = class_exists( 'WPCleverWoosc' );
            $has_save_later = class_exists( 'WPCleverWoosl' );

            $next_compute   = wp_next_scheduled( 'wpcrc_compute_recommendations' );
            $next_cleanup   = wp_next_scheduled( 'wpcrc_cleanup_expired' );
            $next_aggregate = wp_next_scheduled( 'wpcrc_aggregate_scores' );
            ?>
            <div class="wpcrc-card">
                <h2 class="wpcrc-card-title"><?php esc_html_e( 'Data Status', 'wpc-smart-recommendations' ); ?></h2>
                <table class="wpcrc-form-table">
                    <tr>
                        <th><?php esc_html_e( 'Recommendation pairs', 'wpc-smart-recommendations' ); ?></th>
                        <td><strong><?php echo esc_html( number_format_i18n( $pairs_count ) ); ?></strong></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Behavioral events', 'wpc-smart-recommendations' ); ?></th>
                        <td><strong><?php echo esc_html( number_format_i18n( $behavior_count ) ); ?></strong></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Sessions tracked', 'wpc-smart-recommendations' ); ?></th>
                        <td><strong><?php echo esc_html( number_format_i18n( $sessions_count ) ); ?></strong></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Interest scores', 'wpc-smart-recommendations' ); ?></th>
                        <td><strong><?php echo esc_html( number_format_i18n( $scores_count ) ); ?></strong></td>
                    </tr>
                    <?php if ( ! empty( $algorithms ) ) { ?>
                        <?php foreach ( $algorithms as $algo ) { ?>
                            <tr>
                                <th><?php echo esc_html( ucfirst( $algo->algorithm ) ); ?></th>
                                <td><?php echo esc_html( number_format_i18n( $algo->count ) ); ?> pairs</td>
                            </tr>
                        <?php } ?>
                    <?php } ?>
                </table>
            </div>

            <div class="wpcrc-card">
                <h2 class="wpcrc-card-title"><?php esc_html_e( 'Scheduled Jobs', 'wpc-smart-recommendations' ); ?></h2>
                <table class="wpcrc-form-table">
                    <tr>
                        <th><?php esc_html_e( 'Next computation', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $next_compute ? esc_html( date_i18n( 'Y-m-d H:i:s', $next_compute ) ) : '—'; ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Next cleanup', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $next_cleanup ? esc_html( date_i18n( 'Y-m-d H:i:s', $next_cleanup ) ) : '—'; ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Next score aggregation', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $next_aggregate ? esc_html( date_i18n( 'Y-m-d H:i:s', $next_aggregate ) ) : '—'; ?></td>
                    </tr>
                </table>
            </div>

            <div class="wpcrc-card">
                <h2 class="wpcrc-card-title"><?php esc_html_e( 'Cache Status', 'wpc-smart-recommendations' ); ?></h2>
                <?php $cache_stats = Wpcrc_Cache::get_stats(); ?>
                <table class="wpcrc-form-table">
                    <tr>
                        <th><?php esc_html_e( 'Cached entries', 'wpc-smart-recommendations' ); ?></th>
                        <td><strong><?php echo esc_html( number_format_i18n( $cache_stats['entries'] ) ); ?></strong>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'TTL', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $cache_stats['ttl_hours'] > 0 ? esc_html( $cache_stats['ttl_hours'] . ' hours' ) : '<span class="wpcrc-status-inactive">' . esc_html__( 'Disabled', 'wpc-smart-recommendations' ) . '</span>'; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'External object cache', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $cache_stats['object_cache'] ? '<span class="wpcrc-status-active">✓ ' . esc_html__( 'Active', 'wpc-smart-recommendations' ) . '</span>' : '<span class="wpcrc-status-inactive">✗ ' . esc_html__( 'Not detected', 'wpc-smart-recommendations' ) . '</span>'; ?>
                        </td>
                    </tr>
                </table>
            </div>
            <div class="wpcrc-card">
                <h2 class="wpcrc-card-title"><?php esc_html_e( 'WPC Plugin Integrations', 'wpc-smart-recommendations' ); ?></h2>
                <table class="wpcrc-form-table">
                    <tr>
                        <th><?php esc_html_e( 'Smart Wishlist', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $has_wishlist ? '<span class="wpcrc-status-active">✓ ' . esc_html__( 'Active', 'wpc-smart-recommendations' ) . '</span>' : '<span class="wpcrc-status-inactive">✗ ' . esc_html__( 'Not installed', 'wpc-smart-recommendations' ) . '</span>'; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Smart Compare', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $has_compare ? '<span class="wpcrc-status-active">✓ ' . esc_html__( 'Active', 'wpc-smart-recommendations' ) . '</span>' : '<span class="wpcrc-status-inactive">✗ ' . esc_html__( 'Not installed', 'wpc-smart-recommendations' ) . '</span>'; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Save for Later', 'wpc-smart-recommendations' ); ?></th>
                        <td><?php echo $has_save_later ? '<span class="wpcrc-status-active">✓ ' . esc_html__( 'Active', 'wpc-smart-recommendations' ) . '</span>' : '<span class="wpcrc-status-inactive">✗ ' . esc_html__( 'Not installed', 'wpc-smart-recommendations' ) . '</span>'; ?>
                        </td>
                    </tr>
                </table>
            </div>
            <?php
        }

        /**
         * Render Preview tab.
         */
        protected function render_preview_tab() {
            $current_user = wp_get_current_user();
            ?>
            <div class="wpcrc-card">
                <h2 class="wpcrc-card-title"><?php esc_html_e( 'Preview Recommendations', 'wpc-smart-recommendations' ); ?></h2>
                <p class="wpcrc-card-desc">
                    <?php esc_html_e( 'Select a user and product to preview the recommendations that would be generated.', 'wpc-smart-recommendations' ); ?>
                </p>
                <table class="wpcrc-form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'User', 'wpc-smart-recommendations' ); ?></th>
                        <td>
                            <select id="wpcrc-test-user" style="width: 400px;"
                                    data-placeholder="<?php esc_attr_e( 'Search for a user...', 'wpc-smart-recommendations' ); ?>">
                                <option value="<?php echo esc_attr( $current_user->ID ); ?>" selected>
                                    <?php echo esc_html( $current_user->display_name . ' (#' . $current_user->ID . ' — ' . $current_user->user_email . ')' ); ?>
                                </option>
                            </select>
                            <span
                                    class="description"><?php esc_html_e( 'Personalization is based on this user\'s browsing and purchase history.', 'wpc-smart-recommendations' ); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Product', 'wpc-smart-recommendations' ); ?></th>
                        <td>
                            <select id="wpcrc-test-product" style="width: 400px;"
                                    data-placeholder="<?php esc_attr_e( 'Search for a product...', 'wpc-smart-recommendations' ); ?>">
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th></th>
                        <td>
                            <button type="button" class="button button-primary" id="wpcrc-run-test">
                                <?php esc_html_e( 'Generate Preview', 'wpc-smart-recommendations' ); ?>
                            </button>
                            <span class="spinner" id="wpcrc-test-spinner" style="float: none;"></span>
                        </td>
                    </tr>
                </table>
            </div>

            <div id="wpcrc-test-results" style="display: none;">
                <div class="wpcrc-card">
                    <h2 class="wpcrc-card-title">
                        <?php esc_html_e( 'Results', 'wpc-smart-recommendations' ); ?>
                        <span id="wpcrc-test-count" style="font-weight: normal; margin-left: 8px;"></span>
                    </h2>
                    <table class="wp-list-table widefat fixed striped" id="wpcrc-test-table">
                        <thead>
                        <tr>
                            <th style="width: 60px;"><?php esc_html_e( 'Image', 'wpc-smart-recommendations' ); ?></th>
                            <th><?php esc_html_e( 'Product', 'wpc-smart-recommendations' ); ?></th>
                            <th style="width: 100px;"><?php esc_html_e( 'Price', 'wpc-smart-recommendations' ); ?></th>
                            <th style="width: 80px;"><?php esc_html_e( 'Score', 'wpc-smart-recommendations' ); ?></th>
                            <th style="width: 200px;"><?php esc_html_e( 'Sources', 'wpc-smart-recommendations' ); ?></th>
                            <th style="width: 100px;"><?php esc_html_e( 'Status', 'wpc-smart-recommendations' ); ?></th>
                        </tr>
                        </thead>
                        <tbody id="wpcrc-test-tbody"></tbody>
                    </table>
                </div>
            </div>
            <?php
        }

        /**
         * AJAX handler for searching pages (used by selectWoo).
         */
        public function ajax_search_pages() {
            check_ajax_referer( 'wpcrc_search_pages', 'security' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( [ 'message' => esc_html__( 'Permission denied.', 'wpc-smart-recommendations' ) ] );
            }

            $term = sanitize_text_field( wp_unslash( $_GET['term'] ?? '' ) );

            if ( empty( $term ) ) {
                wp_send_json( [] );
            }

            $pages = get_posts( [
                    'post_type'      => 'page',
                    'post_status'    => 'publish',
                    's'              => $term,
                    'posts_per_page' => 20,
                    'orderby'        => 'title',
                    'order'          => 'ASC',
            ] );

            $results = [];

            foreach ( $pages as $page ) {
                $results[] = [
                        'id'   => $page->ID,
                        'text' => $page->post_title . ' (#' . $page->ID . ')',
                ];
            }

            wp_send_json( $results );
        }

        /**
         * AJAX handler for testing recommendations.
         */
        public function ajax_test_recommendations() {
            check_ajax_referer( 'wpcrc_admin_nonce', 'nonce' );

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Unauthorized' );
            }

            $product_id = absint( wp_unslash( $_POST['product_id'] ?? 0 ) );
            $user_id    = absint( wp_unslash( $_POST['user_id'] ?? 0 ) );

            if ( ! $user_id ) {
                wp_send_json_error( 'User is required' );
            }

            // Temporarily switch user context for personalization
            $original_user = get_current_user_id();

            if ( $user_id !== $original_user ) {
                wp_set_current_user( $user_id );
            }

            $limit = absint( Wpcrc_Helper::get_setting( 'recommendation_limit', 8 ) );

            if ( $product_id ) {
                // Product-based: recommendations for a specific product
                $recs = Wpcrc::get_merged_recommendations( $product_id, $limit );
                $mode = 'product';
            } else {
                // User-based: personalized recommendations (like sidebar widget)
                $recs = Wpcrc::get_for_user( $user_id, $limit );
                $mode = 'user';
            }

            // Restore original user
            if ( $user_id !== $original_user ) {
                wp_set_current_user( $original_user );
            }

            $results = [];

            foreach ( $recs as $rec ) {
                $product = wc_get_product( $rec['id'] );

                if ( ! $product ) {
                    continue;
                }

                $results[] = [
                        'id'        => $rec['id'],
                        'name'      => $product->get_name(),
                        'price'     => $product->get_price_html(),
                        'image'     => $product->get_image( [ 50, 50 ] ),
                        'score'     => $rec['score'],
                        'sources'   => $rec['sources'] ?? [],
                        'status'    => $product->get_status(),
                        'in_stock'  => $product->is_in_stock(),
                        'edit_url'  => get_edit_post_link( $rec['id'], 'raw' ),
                        'permalink' => $product->get_permalink(),
                ];
            }

            wp_send_json_success( [
                    'mode'    => $mode,
                    'count'   => count( $results ),
                    'results' => $results,
            ] );
        }

        /**
         * Render Statistics tab (Free Version - Premium Upsell).
         */
        protected function render_statistics_tab() {
            include WPCRC_DIR . 'templates/admin/statistics.php';
        }

        /**
         * Run initial order scan on first activation.
         */
        public function maybe_initial_scan() {
            if ( ! current_user_can( 'manage_options' ) ) {
                return;
            }

            if ( get_option( 'wpcrc_initial_scan_done' ) ) {
                return;
            }

            // Run initial co-purchase computation
            Wpcrc_Algorithms::compute_copurchase( 100, 365 );
            update_option( 'wpcrc_initial_scan_done', time() );
        }

        function action_links( $links, $file ) {
            static $plugin;

            if ( ! isset( $plugin ) ) {
                $plugin = plugin_basename( WPCRC_FILE );
            }

            if ( $plugin === $file ) {
                $settings = '<a href="' . esc_url( admin_url( 'admin.php?page=wpclever-wpcrc&tab=settings' ) ) . '">' . esc_html__( 'Settings', 'wpc-smart-recommendations' ) . '</a>';
                array_unshift( $links, $settings );
            }

            return (array) $links;
        }

        /**
         * Add "Recommendations" tab to WooCommerce product data tabs.
         */
        public function product_data_tab( $tabs ) {
            $tabs['wpcrc'] = [
                    'label'    => esc_html__( 'Recommendations', 'wpc-smart-recommendations' ),
                    'target'   => 'wpcrc_product_data',
                    'class'    => [],
                    'priority' => 80,
            ];

            return $tabs;
        }

        /**
         * Render the "Recommendations" product data panel.
         */
        public function product_data_panel() {
            global $post;

            $product_id  = $post->ID;
            $manual_recs = get_post_meta( $product_id, '_wpcrc_manual_recs', true );
            $manual_recs = is_array( $manual_recs ) ? $manual_recs : [];
            ?>
            <div id="wpcrc_product_data" class="panel woocommerce_options_panel">
                <div class="options_group">
                    <?php wp_nonce_field( 'wpcrc_save_product_meta', 'wpcrc_product_meta_nonce' ); ?>
                    <p class="form-field">
                        <label
                                for="wpcrc_manual_recs"><?php esc_html_e( 'Manual recommendations', 'wpc-smart-recommendations' ); ?></label>
                        <select id="wpcrc_manual_recs" name="wpcrc_manual_recs[]" class="wpcrc-product-search"
                                multiple="multiple"
                                style="width: 100%;"
                                data-placeholder="<?php esc_attr_e( 'Search for products&hellip;', 'wpc-smart-recommendations' ); ?>">
                            <?php
                            foreach ( $manual_recs as $pid ) {
                                $p = wc_get_product( $pid );

                                if ( $p ) {
                                    echo '<option value="' . esc_attr( $pid ) . '" selected>'
                                         . esc_html( $p->get_name() ) . ' (#' . absint( $pid ) . ')</option>';
                                }
                            }
                            ?>
                        </select>
                        <span class="description">
                            <?php esc_html_e( 'These products will always appear first in recommendations for this product, overriding algorithm results. Drag to reorder.', 'wpc-smart-recommendations' ); ?>
                        </span>
                    </p>
                </div>
            </div>
            <?php
        }

        /**
         * Save manual recommendations product meta.
         */
        public function save_product_meta( $product_id ) {
            if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
                return;
            }

            if ( ! current_user_can( 'edit_post', $product_id ) ) {
                return;
            }

            if ( ! isset( $_POST['wpcrc_product_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpcrc_product_meta_nonce'] ) ), 'wpcrc_save_product_meta' ) ) {
                return;
            }

            if ( isset( $_POST['wpcrc_manual_recs'] ) ) {
                $recs = array_filter( array_map( 'absint', wp_unslash( (array) $_POST['wpcrc_manual_recs'] ) ) );
                update_post_meta( $product_id, '_wpcrc_manual_recs', $recs );
            } else {
                delete_post_meta( $product_id, '_wpcrc_manual_recs' );
            }

            // Bust recommendation cache for this product.
            Wpcrc_Cache::invalidate_product( $product_id );
        }
    }

    function Wpcrc_Backend() {
        return Wpcrc_Backend::instance();
    }
}
