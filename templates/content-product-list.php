<?php
/**
 * Product list item template.
 *
 * This template can be overridden by copying it to
 * yourtheme/wpcrc/content-product-list.php
 *
 * Uses the same CSS classes as content-product-grid.php.
 * List/grid styling is controlled by the parent wrapper.
 *
 * @var WC_Product $product Product object.
 * @var string $link_class Additional link CSS classes.
 * @var string $link_extra Additional link HTML attributes.
 * @var string $context Usage context (product, trending, cart, etc.).
 */

defined( 'ABSPATH' ) || exit;

$pid          = $product->get_id();
$permalink    = $product->get_permalink();
$image        = $product->get_image( 'woocommerce_thumbnail' );
$name         = $product->get_name();
$price        = $product->get_price_html();
$rating       = wc_get_rating_html( $product->get_average_rating(), $product->get_rating_count() );
$product_link = Wpcrc_Helper::get_setting( 'product_link', 'same_tab' );

// Quick View: add class and data-id when enabled and plugin is active
if ( $product_link === 'quick_view' && class_exists( 'WPCleverWoosq' ) ) {
    $link_class .= ' woosq-link';
    $link_extra .= ' data-id="' . esc_attr( $pid ) . '"';
}
?>
<div class="wpcrc-product" data-product-id="<?php echo esc_attr( $pid ); ?>">
    <div class="wpcrc-product-thumb">
        <a href="<?php echo esc_url( $permalink ); ?>" class="wpcrc-product-link<?php echo esc_attr( $link_class ); ?>"
                <?php echo $link_extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </a>
    </div>
    <div class="wpcrc-product-data">
        <div class="wpcrc-product-name">
            <a href="<?php echo esc_url( $permalink ); ?>"
               class="wpcrc-product-name-link<?php echo esc_attr( $link_class ); ?>"
                    <?php echo $link_extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $name ); ?></a>
        </div>
        <?php Wpcrc::render_social_badge( $pid ); ?>
        <?php if ( $rating ) { ?>
            <div class="wpcrc-product-rating">
                <?php echo $rating; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
        <?php } ?>
        <div class="wpcrc-product-price">
            <?php echo $price; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
        <?php
        // Set global product for WC template functions
        $GLOBALS['product'] = $product;
        ?>
        <div class="wpcrc-product-atc"><?php woocommerce_template_loop_add_to_cart(); ?></div>
    </div>
</div>