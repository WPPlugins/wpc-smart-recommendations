/**
 * WPC Smart Recommendations — Frontend
 * Handles recently viewed display and lazy loading.
 */
(function ($) {
    'use strict';

    if (typeof wpcrc_front === 'undefined') {
        return;
    }

    $(document).ready(function () {
        loadRecentlyViewed();
        initAjaxShortcodes();
        initLazyLoad();
        initPopup();
        initPopupForYou();
        initStatsTracking();
        initCarousels();
    });

    /**
     * Load AJAX-enabled shortcodes (cache-safe).
     * Finds placeholder divs and fetches fresh content via WC AJAX.
     */
    function initAjaxShortcodes() {
        var placeholders = document.querySelectorAll('.wpcrc-ajax-placeholder');

        if (!placeholders.length) {
            return;
        }

        placeholders.forEach(function (el) {
            var shortcode = el.dataset.shortcode || '';
            var atts = el.dataset.atts || '{}';

            if (!shortcode) {
                return;
            }

            $.post(
                wpcrc_front.wc_ajax_url.replace('%%endpoint%%', 'wpcrc_render_shortcode'),
                {shortcode: shortcode, atts: atts},
                function (response) {
                    if (response.success && response.data) {
                        var $newContent = $(response.data);
                        $(el).replaceWith($newContent);

                        // Re-initialize carousel navigation for dynamically loaded content
                        $newContent.find('.wpcrc-carousel-track').each(function () {
                            var $carousel = $(this).closest('.wpcrc-carousel');
                            var debounceTimer;

                            $(this).on('scroll', function () {
                                clearTimeout(debounceTimer);
                                debounceTimer = setTimeout(function () {
                                    var track = $carousel.find('.wpcrc-carousel-track')[0];
                                    if (!track) return;
                                    var scrollLeft = track.scrollLeft;
                                    var maxScroll = track.scrollWidth - track.clientWidth;
                                    $carousel.find('.wpcrc-carousel-prev').toggleClass('disabled', scrollLeft <= 1);
                                    $carousel.find('.wpcrc-carousel-next').toggleClass('disabled', scrollLeft >= maxScroll - 1);
                                }, 50);
                            });
                        });
                    } else {
                        $(el).remove();
                    }
                }
            );
        });
    }

    /**
     * Load recently viewed products from localStorage and display via AJAX.
     */
    function loadRecentlyViewed() {
        var containers = $('.wpcrc-recently-viewed');
        if (!containers.length) {
            return;
        }

        var stored = [];
        try {
            stored = JSON.parse(localStorage.getItem('wpcrc_recently_viewed')) || [];
        } catch (e) {
            return;
        }

        var currentId = parseInt(wpcrc_front.product_id || 0, 10);
        stored = stored.filter(function (id) {
            return id !== currentId;
        });

        if (!stored.length) {
            containers.remove();
            return;
        }

        // Find the max limit across all containers
        var maxLimit = 6;
        containers.each(function () {
            var l = parseInt($(this).data('limit'), 10) || 6;
            if (l > maxLimit) maxLimit = l;
        });

        $.post(wpcrc_front.wc_ajax_url.replace('%%endpoint%%', 'wpcrc_get_recently_viewed'), {
            ids: stored.slice(0, maxLimit),
            limit: maxLimit
        }, function (response) {
            if (response.success && response.data.length) {
                containers.each(function () {
                    var $container = $(this);
                    var limit = parseInt($container.data('limit'), 10) || 6;
                    var layout = $container.data('layout') || 'grid';
                    var items = response.data.slice(0, limit);
                    var html = '';

                    var isQuickView = (wpcrc_front.product_link === 'quick_view' && wpcrc_front.has_quick_view === 'yes');
                    var linkTarget = (wpcrc_front.product_link === 'new_tab') ? ' target="_blank" rel="noopener"' : '';

                    if (layout === 'list') {
                        items.forEach(function (product) {
                            var badge = product.badge ? '<div class="wpcrc-badge wpcrc-badge-' + product.badge.type + '"><span class="wpcrc-badge-icon">' + product.badge.icon + '</span> ' + product.badge.text + '</div>' : '';
                            var qvClass = isQuickView ? ' woosq-link' : '';
                            var qvAttr = isQuickView ? ' data-id="' + product.id + '"' : '';
                            html += '<div class="wpcrc-product">';
                            html += '<div class="wpcrc-product-thumb">';
                            html += '<a href="' + product.url + '" class="wpcrc-product-link' + qvClass + '"' + linkTarget + qvAttr + '>';
                            html += '<img src="' + product.image + '" alt="' + product.name + '" loading="lazy">';
                            html += '</a></div>';
                            html += '<div class="wpcrc-product-data">';
                            html += '<div class="wpcrc-product-name"><a href="' + product.url + '" class="wpcrc-product-name-link' + qvClass + '"' + linkTarget + qvAttr + '>' + product.name + '</a></div>';
                            html += badge;
                            html += '<div class="wpcrc-product-price">' + product.price + '</div>';
                            html += '</div></div>';
                        });
                        $container.find('.wpcrc-products-list').html(html);
                    } else {
                        items.forEach(function (product) {
                            var badge = product.badge ? '<div class="wpcrc-badge wpcrc-badge-' + product.badge.type + '"><span class="wpcrc-badge-icon">' + product.badge.icon + '</span> ' + product.badge.text + '</div>' : '';
                            var qvClass = isQuickView ? ' woosq-link' : '';
                            var qvAttr = isQuickView ? ' data-id="' + product.id + '"' : '';
                            html += '<div class="wpcrc-product">';
                            html += '<div class="wpcrc-product-thumb">';
                            html += '<a href="' + product.url + '" class="wpcrc-product-link' + qvClass + '"' + linkTarget + qvAttr + '>';
                            html += '<img src="' + product.image + '" alt="' + product.name + '" loading="lazy">';
                            html += '</a></div>';
                            html += '<div class="wpcrc-product-data">';
                            html += '<div class="wpcrc-product-name"><a href="' + product.url + '" class="wpcrc-product-name-link' + qvClass + '"' + linkTarget + qvAttr + '>' + product.name + '</a></div>';
                            html += badge;
                            html += '<div class="wpcrc-product-price">' + product.price + '</div>';
                            html += '</div></div>';
                        });

                        // Insert into the correct container for grid or carousel
                        var $grid = $container.find('.wpcrc-products-grid');
                        var $carousel = $container.find('.wpcrc-carousel-track');
                        ($carousel.length ? $carousel : $grid).html(html);
                    }

                    $container.addClass('wpcrc-loaded');
                });
            } else {
                containers.remove();
            }
        });
    }

    /**
     * Lazy load widgets using IntersectionObserver.
     */
    function initLazyLoad() {
        if (!window.IntersectionObserver) {
            $('.wpcrc-widget').addClass('wpcrc-visible');
            return;
        }

        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    $(entry.target).addClass('wpcrc-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, {
            rootMargin: '200px 0px',
            threshold: 0.01
        });

        document.querySelectorAll('.wpcrc-widget').forEach(function (el) {
            observer.observe(el);
        });
    }

    /**
     * Idle-triggered popup for product recommendations.
     * Resets the timer on any user interaction (mouse, keyboard, scroll, touch).
     */
    function initPopup() {
        var $overlay = $('#wpcrc-popup-overlay');

        if (!$overlay.length) {
            return;
        }

        var delay = parseInt(wpcrc_front.popup_delay, 10);
        delay = (!isNaN(delay) && delay >= 0) ? delay * 1000 : 10000;
        var timer = null;
        var shown = false;
        var sessionKey = 'wpcrc_popup_shown_' + (wpcrc_front.product_id || 0);

        // Don't show again if already shown for this product in this session
        if (sessionStorage.getItem(sessionKey)) {
            return;
        }

        function showPopup() {
            if (shown) {
                return;
            }
            shown = true;
            $overlay.addClass('wpcrc-popup-active');
            sessionStorage.setItem(sessionKey, '1');
        }

        function closePopup() {
            $overlay.removeClass('wpcrc-popup-active');
        }

        function resetTimer() {
            clearTimeout(timer);
            if (!shown) {
                timer = setTimeout(showPopup, delay);
            }
        }

        // Start idle timer
        resetTimer();

        // Reset on user interaction
        var events = 'mousemove keydown scroll touchstart click';
        $(document).on(events, resetTimer);

        // Close only via X button
        $overlay.on('click', '.wpcrc-popup-close', closePopup);
    }

    /**
     * Personalized "For You" popup — shown once per session immediately on page load.
     */
    function initPopupForYou() {
        var $overlay = $('#wpcrc-popup-for-you');

        if (!$overlay.length) {
            return;
        }

        var sessionKey = 'wpcrc_popup_for_you_shown';

        // Only show once per session
        if (sessionStorage.getItem(sessionKey)) {
            return;
        }

        // Show after configured delay
        var parsedDelay = parseInt(wpcrc_front.fy_popup_delay, 10);
        var delayMs = (!isNaN(parsedDelay) && parsedDelay >= 0) ? parsedDelay * 1000 : 3000;

        setTimeout(function () {
            $overlay.addClass('wpcrc-popup-active');
            sessionStorage.setItem(sessionKey, '1');
        }, delayMs);

        // Close handlers
        function closePopup() {
            $overlay.removeClass('wpcrc-popup-active');
        }

        // Close only via X button
        $overlay.on('click', '.wpcrc-popup-close', closePopup);
    }

    /**
     * Track impressions and clicks for recommendation widgets.
     * Impressions: IntersectionObserver on widget containers.
     * Clicks: event delegation on product links inside widgets.
     */
    function initStatsTracking() {
        var widgetSelector = '.wpcrc-products';
        var tracked = new WeakSet();

        // Helper: send stat via sendBeacon (fire-and-forget)
        function trackStat(type, count) {
            var url = wpcrc_front.wc_ajax_url.replace('%%endpoint%%', 'wpcrc_track_stat');
            var data = new FormData();
            data.append('type', type);
            data.append('count', count || 1);

            if (navigator.sendBeacon) {
                navigator.sendBeacon(url, data);
            } else {
                $.post(url, {type: type, count: count || 1});
            }
        }

        // Track impressions when widget becomes visible
        if (window.IntersectionObserver) {
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting && !tracked.has(entry.target)) {
                        tracked.add(entry.target);

                        // Count visible products
                        var count = entry.target.querySelectorAll(
                            '.product, .wpcrc-list-item, [data-product-id]'
                        ).length || 1;

                        trackStat('impression', count);
                        observer.unobserve(entry.target);
                    }
                });
            }, {threshold: 0.1});

            document.querySelectorAll(widgetSelector).forEach(function (el) {
                observer.observe(el);
            });
        }

        // Track popup impressions when shown
        $('.wpcrc-popup-overlay').each(function () {
            var $popup = $(this);
            var popupTracked = false;

            var mo = new MutationObserver(function () {
                if (!popupTracked && $popup.hasClass('wpcrc-popup-active')) {
                    popupTracked = true;
                    var count = $popup.find('.product, .wpcrc-list-item, [data-product-id]').length || 1;
                    trackStat('impression', count);
                    mo.disconnect();
                }
            });

            mo.observe(this, {attributes: true, attributeFilter: ['class']});
        });

        // Track clicks on product links inside recommendation widgets
        // Exclude add-to-cart buttons (tracked separately)
        var clickSelector = widgetSelector + ' a, .wpcrc-popup-body a';

        $(document).on('click', clickSelector, function () {
            var $el = $(this);

            if ($el.hasClass('add_to_cart_button') || $el.hasClass('ajax_add_to_cart')) {
                return;
            }

            trackStat('click');
        });

        // Track add-to-cart from recommendation widgets
        // Exclude quick view links that may inherit add_to_cart_button class
        var atcSelector = widgetSelector + ' .add_to_cart_button, .wpcrc-popup-body .add_to_cart_button';

        $(document).on('click', atcSelector, function () {
            var $btn = $(this);

            if ($btn.hasClass('woosq-link') || $btn.hasClass('woosq-btn')) {
                return;
            }

            trackStat('add_to_cart');

            // Append wpcrc_source param for non-AJAX add-to-cart (fallback)
            var href = $btn.attr('href');

            if (href && href.indexOf('wpcrc_source') === -1) {
                $btn.attr('href', href + (href.indexOf('?') > -1 ? '&' : '?') + 'wpcrc_source=1');
            }
        });

        // Inject wpcrc_source into WC AJAX add-to-cart data BEFORE the request is sent.
        // The 'adding_to_cart' event fires synchronously before the AJAX call,
        // so add_cart_item_source() on the server receives it via $_REQUEST.
        $(document.body).on('adding_to_cart', function (e, $btn, data) {
            if ($btn && $btn.closest(widgetSelector + ', .wpcrc-popup-body').length) {
                data.wpcrc_source = 1;
            }
        });
    }

    /**
     * Initialize carousel navigation for scroll-snap carousels.
     * Handles prev/next button clicks and disabled state updates.
     */
    function initCarousels() {
        // Use event delegation for dynamically loaded carousels
        $(document).on('click', '.wpcrc-carousel-prev', function () {
            var $track = $(this).closest('.wpcrc-carousel').find('.wpcrc-carousel-track');
            var scrollAmount = $track.outerWidth() * 0.8;
            $track[0].scrollBy({left: -scrollAmount, behavior: 'smooth'});
        });

        $(document).on('click', '.wpcrc-carousel-next', function () {
            var $track = $(this).closest('.wpcrc-carousel').find('.wpcrc-carousel-track');
            var scrollAmount = $track.outerWidth() * 0.8;
            $track[0].scrollBy({left: scrollAmount, behavior: 'smooth'});
        });

        // Update button disabled state on scroll
        function updateNavState($carousel) {
            var $track = $carousel.find('.wpcrc-carousel-track');
            var el = $track[0];

            if (!el) return;

            var scrollLeft = el.scrollLeft;
            var maxScroll = el.scrollWidth - el.clientWidth;

            $carousel.find('.wpcrc-carousel-prev').toggleClass('disabled', scrollLeft <= 1);
            $carousel.find('.wpcrc-carousel-next').toggleClass('disabled', scrollLeft >= maxScroll - 1);
        }

        // Attach scroll listeners to existing carousels
        $('.wpcrc-carousel-track').each(function () {
            var $carousel = $(this).closest('.wpcrc-carousel');
            var debounceTimer;

            $(this).on('scroll', function () {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(function () {
                    updateNavState($carousel);
                }, 50);
            });

            // Initial state
            updateNavState($carousel);
        });
    }

})(jQuery);
