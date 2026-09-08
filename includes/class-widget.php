<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcrc_Widget' ) ) {
    class Wpcrc_Widget extends WP_Widget {

        public function __construct() {
            parent::__construct(
                    'wpcrc_recommendations',
                    esc_html__( 'WPC Recommendations', 'wpc-smart-recommendations' ),
                    [
                            'description' => esc_html__( 'Display personalized product recommendations.', 'wpc-smart-recommendations' ),
                    ]
            );
        }

        /**
         * Frontend widget output.
         */
        public function widget( $args, $instance ) {
            $title   = ! empty( $instance['title'] ) ? $instance['title'] : esc_html__( 'Recommended for you', 'wpc-smart-recommendations' );
            $limit   = ! empty( $instance['limit'] ) ? absint( $instance['limit'] ) : 4;
            $columns = ! empty( $instance['columns'] ) ? absint( $instance['columns'] ) : 2;
            $source  = ! empty( $instance['source'] ) ? $instance['source'] : 'personalized';
            $layout  = ! empty( $instance['layout'] ) ? $instance['layout'] : 'grid';

            $user_id    = get_current_user_id();
            $product_id = 0;

            // Determine product context
            if ( $source === 'current_product' && is_product() ) {
                $product_id = get_the_ID();
            }

            // Get recommendations and prepend pinned products
            if ( $source === 'trending' ) {
                $trending    = Wpcrc::get_trending( $limit );
                $product_ids = ! empty( $trending ) ? wp_list_pluck( $trending, 'id' ) : [];
                $related     = array_filter( array_map( 'wc_get_product', $product_ids ) );
                $related     = Wpcrc::static_prepend_pinned( 'trending_pinned', $related );
            } elseif ( $source === 'recent_viewed' ) {
                // Render placeholder — JS fills from localStorage
                echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

                if ( $title ) {
                    echo $args['before_title'] . apply_filters( 'widget_title', $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }

                $rv_class = 'wpcrc-recently-viewed wpcrc-widget wpcrc-widget-sidebar';

                if ( $layout === 'list' ) {
                    $rv_class .= ' wpcrc-layout-list';
                }

                echo '<div class="' . esc_attr( $rv_class ) . '" data-limit="' . esc_attr( $limit ) . '" data-columns="' . esc_attr( $columns ) . '" data-layout="' . esc_attr( $layout ) . '">';

                if ( $layout === 'list' ) {
                    echo '<div class="wpcrc-products wpcrc-products-list"></div>';
                } else {
                    echo '<div class="wpcrc-products wpcrc-products-grid wpcrc-columns-' . esc_attr( $columns ) . '"></div>';
                }

                echo '</div>';

                echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

                return;
            } elseif ( $product_id > 0 ) {
                $products    = Wpcrc::get_merged_recommendations( $product_id, $limit );
                $product_ids = ! empty( $products ) ? wp_list_pluck( $products, 'id' ) : [];
                $related     = array_filter( array_map( 'wc_get_product', $product_ids ) );
                $related     = Wpcrc::static_prepend_pinned( 'product_pinned', $related, [ $product_id ] );
            } else {
                $products    = Wpcrc::get_for_user( $user_id, $limit );
                $product_ids = ! empty( $products ) ? wp_list_pluck( $products, 'id' ) : [];
                $related     = array_filter( array_map( 'wc_get_product', $product_ids ) );
                $related     = Wpcrc::static_prepend_pinned( 'fy_pinned', $related );
            }

            if ( empty( $related ) ) {
                return;
            }

            // Product link attributes
            $product_link = Wpcrc_Helper::get_setting( 'product_link', 'same_tab' );
            $link_class   = '';
            $link_extra   = '';

            if ( $product_link === 'new_tab' ) {
                $link_extra = ' target="_blank" rel="noopener"';
            } elseif ( $product_link === 'quick_view' ) {
                $link_class = ' woosq-link';
            }

            echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

            if ( $title ) {
                echo $args['before_title'] . apply_filters( 'widget_title', $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }

            if ( $layout === 'list' ) {
                // List layout
                echo '<div class="wpcrc-widget wpcrc-widget-sidebar wpcrc-visible">';
                echo '<div class="wpcrc-products wpcrc-products-list">';

                foreach ( $related as $product ) {
                    Wpcrc_Helper::get_template( 'content-product-list.php', [
                            'product'    => $product,
                            'link_class' => $link_class,
                            'link_extra' => $link_extra,
                            'context'    => 'widget',
                    ] );
                }

                echo '</div></div>';
            } else {
                // Grid layout
                echo '<div class="wpcrc-widget wpcrc-widget-sidebar wpcrc-visible">';
                echo '<div class="wpcrc-products wpcrc-products-grid wpcrc-columns-' . esc_attr( $columns ) . '">';

                foreach ( $related as $product ) {
                    Wpcrc_Helper::get_template( 'content-product-grid.php', [
                            'product'    => $product,
                            'link_class' => $link_class,
                            'link_extra' => $link_extra,
                            'context'    => 'widget',
                    ] );
                }

                echo '</div></div>';
            }

            echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        /**
         * Widget settings form in admin.
         */
        public function form( $instance ) {
            wp_enqueue_script( 'wpcrc-widget', WPCRC_URI . 'assets/js/widget.js', [ 'jquery' ], WPCRC_VERSION, true );

            $title   = ! empty( $instance['title'] ) ? $instance['title'] : esc_html__( 'Recommended for you', 'wpc-smart-recommendations' );
            $limit   = ! empty( $instance['limit'] ) ? absint( $instance['limit'] ) : 4;
            $columns = ! empty( $instance['columns'] ) ? absint( $instance['columns'] ) : 2;
            $source  = ! empty( $instance['source'] ) ? $instance['source'] : 'personalized';
            $layout  = ! empty( $instance['layout'] ) ? $instance['layout'] : 'grid';
            ?>
            <p>
                <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'wpc-smart-recommendations' ); ?></label>
                <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"
                       name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>"
                       type="text" value="<?php echo esc_attr( $title ); ?>"/>
            </p>
            <p>
                <label for="<?php echo esc_attr( $this->get_field_id( 'source' ) ); ?>"><?php esc_html_e( 'Source:', 'wpc-smart-recommendations' ); ?></label>
                <select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'source' ) ); ?>"
                        name="<?php echo esc_attr( $this->get_field_name( 'source' ) ); ?>">
                    <option value="personalized" <?php selected( $source, 'personalized' ); ?>><?php esc_html_e( 'Personalized for user', 'wpc-smart-recommendations' ); ?></option>
                    <option value="current_product" <?php selected( $source, 'current_product' ); ?>><?php esc_html_e( 'Related to current product', 'wpc-smart-recommendations' ); ?></option>
                    <option value="trending" <?php selected( $source, 'trending' ); ?>><?php esc_html_e( 'Trending products', 'wpc-smart-recommendations' ); ?></option>
                    <option value="recent_viewed" <?php selected( $source, 'recent_viewed' ); ?>><?php esc_html_e( 'Recent viewed products', 'wpc-smart-recommendations' ); ?></option>
                </select>
            </p>
            <p>
                <label for="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"><?php esc_html_e( 'Number of products:', 'wpc-smart-recommendations' ); ?></label>
                <input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'limit' ) ); ?>"
                       name="<?php echo esc_attr( $this->get_field_name( 'limit' ) ); ?>"
                       type="number" min="1" max="12" value="<?php echo esc_attr( $limit ); ?>"/>
            </p>
            <p>
                <label for="<?php echo esc_attr( $this->get_field_id( 'layout' ) ); ?>"><?php esc_html_e( 'Layout:', 'wpc-smart-recommendations' ); ?></label>
                <select class="widefat wpcrc-widget-layout"
                        id="<?php echo esc_attr( $this->get_field_id( 'layout' ) ); ?>"
                        name="<?php echo esc_attr( $this->get_field_name( 'layout' ) ); ?>">
                    <option value="grid" <?php selected( $layout, 'grid' ); ?>><?php esc_html_e( 'Grid', 'wpc-smart-recommendations' ); ?></option>
                    <option value="list" <?php selected( $layout, 'list' ); ?>><?php esc_html_e( 'List', 'wpc-smart-recommendations' ); ?></option>
                </select>
            </p>
            <p class="wpcrc-widget-columns-wrap<?php echo $layout === 'list' ? ' hidden' : ''; ?>">
                <label for="<?php echo esc_attr( $this->get_field_id( 'columns' ) ); ?>"><?php esc_html_e( 'Columns:', 'wpc-smart-recommendations' ); ?></label>
                <input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'columns' ) ); ?>"
                       name="<?php echo esc_attr( $this->get_field_name( 'columns' ) ); ?>"
                       type="number" min="1" max="4" value="<?php echo esc_attr( $columns ); ?>"/>
            </p>
            <?php
        }

        /**
         * Save widget settings.
         */
        public function update( $new_instance, $old_instance ) {
            return [
                    'title'   => sanitize_text_field( $new_instance['title'] ?? '' ),
                    'limit'   => absint( $new_instance['limit'] ?? 4 ),
                    'columns' => absint( $new_instance['columns'] ?? 2 ),
                    'source'  => sanitize_key( $new_instance['source'] ?? 'personalized' ),
                    'layout'  => sanitize_key( $new_instance['layout'] ?? 'grid' ),
            ];
        }
    }

    // Register the widget
    add_action( 'widgets_init', function () {
        register_widget( 'Wpcrc_Widget' );
    } );

    // Enqueue widget admin scripts
    add_action( 'admin_enqueue_scripts', function ( $hook ) {
        if ( in_array( $hook, [ 'widgets.php', 'customize.php' ], true ) ) {
            wp_enqueue_script( 'wpcrc-widget', WPCRC_URI . 'assets/js/widget.js', [ 'jquery' ], WPCRC_VERSION, true );
        }
    } );

    add_action( 'customize_controls_enqueue_scripts', function () {
        wp_enqueue_script( 'wpcrc-widget', WPCRC_URI . 'assets/js/widget.js', [ 'jquery' ], WPCRC_VERSION, true );
    } );
}
