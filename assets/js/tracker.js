/**
 * WPC Smart Recommendations — Behavioral Tracker
 * Lightweight (~3KB gzipped). Batches events and sends every 30s or on page unload.
 */
(function () {
    'use strict';

    if (typeof wpcrc_vars === 'undefined') {
        return;
    }

    var BATCH_INTERVAL = 30000;
    var LONG_VIEW_THRESHOLD = 30;
    var events = [];
    var maxScrollPct = 0;
    var visibleTime = 0;
    var lastVisible = Date.now();
    var isVisible = true;

    // --- Session ID (cache-safe, generated client-side) ---
    function getSessionId() {
        var key = 'wpcrc_session_id';
        var sid = sessionStorage.getItem(key);

        if (!sid) {
            // Try reading from existing cookie
            var match = document.cookie.match(new RegExp('(?:^|; )wpcrc_session=([^;]*)'));
            sid = match ? decodeURIComponent(match[1]) : '';
        }

        if (!sid) {
            // Generate new UUID
            if (typeof crypto !== 'undefined' && crypto.randomUUID) {
                sid = crypto.randomUUID();
            } else {
                sid = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
                    var r = Math.random() * 16 | 0;
                    var v = c === 'x' ? r : (r & 0x3 | 0x8);
                    return v.toString(16);
                });
            }
        }

        sessionStorage.setItem(key, sid);

        // Sync to cookie so server-side hooks (add_to_cart, purchase) can read it
        document.cookie = 'wpcrc_session=' + sid + '; path=' + (wpcrc_vars.cookie_path || '/') + '; max-age=86400; SameSite=Lax';

        return sid;
    }

    // --- Recently Viewed (localStorage) ---
    if (wpcrc_vars.is_product_page && wpcrc_vars.product_id) {
        var key = 'wpcrc_recently_viewed';
        var stored = [];

        try {
            stored = JSON.parse(localStorage.getItem(key)) || [];
        } catch (e) {
            stored = [];
        }

        var pid = parseInt(wpcrc_vars.product_id, 10);
        stored = stored.filter(function (id) {
            return id !== pid;
        });
        stored.unshift(pid);
        stored = stored.slice(0, 20);

        try {
            localStorage.setItem(key, JSON.stringify(stored));
        } catch (e) {
            // Storage full
        }
    }

    // --- Throttle utility ---
    function throttle(fn, delay) {
        var lastCall = 0;
        return function () {
            var now = Date.now();
            if (now - lastCall >= delay) {
                lastCall = now;
                fn.apply(this, arguments);
            }
        };
    }

    // --- 1. Scroll depth tracking ---
    window.addEventListener('scroll', throttle(function () {
        var scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        var docHeight = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
        var winHeight = window.innerHeight;
        var pct = Math.round(((scrollTop + winHeight) / docHeight) * 100);
        maxScrollPct = Math.max(maxScrollPct, Math.min(pct, 100));
    }, 500));

    // --- 2. Visibility tracking ---
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            visibleTime += (Date.now() - lastVisible);
            isVisible = false;
        } else {
            lastVisible = Date.now();
            isVisible = true;
        }
    });

    // --- 3. Product page tracking ---
    if (wpcrc_vars.is_product_page && wpcrc_vars.product_id) {
        // Track page unload
        window.addEventListener('beforeunload', function () {
            if (isVisible) {
                visibleTime += (Date.now() - lastVisible);
            }

            var seconds = Math.round(visibleTime / 1000);

            pushEvent('product_view', {scroll_pct: maxScrollPct}, seconds);

            if (seconds >= LONG_VIEW_THRESHOLD) {
                pushEvent('product_view_long', {scroll_pct: maxScrollPct, tab_visible: true}, seconds);
            }

            flushEvents(true);
        });

        // Track image gallery clicks
        document.addEventListener('click', function (e) {
            var target = e.target;
            if (target.closest('.woocommerce-product-gallery img, .flex-control-thumbs img, .woocommerce-product-gallery__trigger')) {
                pushEvent('image_zoom', {zoomed: true});
            }
        });

        // Track review section visibility
        var reviewEl = document.getElementById('reviews');
        if (reviewEl && window.IntersectionObserver) {
            var reviewTracked = false;
            var observer = new IntersectionObserver(function (entries) {
                if (entries[0].isIntersecting && !reviewTracked) {
                    reviewTracked = true;
                    var reviewCount = document.querySelectorAll('.woocommerce-Reviews .comment, #reviews .review').length;
                    pushEvent('review_read', {review_count: reviewCount});
                }
            }, {threshold: 0.3});
            observer.observe(reviewEl);
        }

        // Track tab switches
        document.addEventListener('click', function (e) {
            var tabLink = e.target.closest('.woocommerce-tabs .wc-tab-link, .woocommerce-tabs a[href^="#tab-"]');
            if (tabLink) {
                var href = tabLink.getAttribute('href') || '';
                var tab = href.replace('#tab-', '').replace('#', '');
                pushEvent('tab_switch', {tab: tab});
            }
        });

        // Track return visits
        var returnKey = 'wpcrc_visits_' + wpcrc_vars.product_id;
        var visits = {};

        try {
            visits = JSON.parse(localStorage.getItem(returnKey)) || {};
        } catch (e) {
            visits = {};
        }

        var today = new Date().toISOString().split('T')[0];

        if (visits.count && visits.first_date !== today) {
            visits.count++;
            var firstDate = new Date(visits.first_date);
            var daysSince = Math.floor((Date.now() - firstDate.getTime()) / 86400000);
            pushEvent('return_visit', {visit_count: visits.count, days_since_first: daysSince});
        } else if (!visits.count) {
            visits = {count: 1, first_date: today};
        }

        visits.last_date = today;

        try {
            localStorage.setItem(returnKey, JSON.stringify(visits));
        } catch (e) {
            // Storage full
        }
    }

    // --- 4. Variation selection tracking ---
    if (typeof jQuery !== 'undefined') {
        jQuery(document).on('change', '.variations select, .woovr-variation-item', function () {
            pushEvent('variation_select', {
                attribute: jQuery(this).attr('name') || jQuery(this).data('attribute') || '',
                value: jQuery(this).val() || jQuery(this).data('value') || ''
            });
        });
    }

    // --- 5. Recommendation click tracking + stats ---
    document.addEventListener('click', function (e) {
        var link = e.target.closest('.wpcrc-product-link');
        if (link) {
            var productId = link.closest('.wpcrc-product')?.dataset?.productId;
            var source = link.dataset.recSource;
            var algo = link.dataset.recAlgo;

            if (productId && source) {
                pushEvent('rec_click', {
                    recommended_id: parseInt(productId, 10),
                    source_id: parseInt(source, 10),
                    algorithm: algo || ''
                });
                flushEvents(true);

                // Record stat: click
                trackStat('click');
            }
        }

        // Track add-to-cart from recommendation widget
        var atcBtn = e.target.closest('.wpcrc-add-to-cart');
        if (atcBtn) {
            trackStat('add_to_cart');
        }
    });

    // --- 6. Track widget impressions ---
    if (window.IntersectionObserver) {
        var impObserver = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    var widget = entry.target;
                    var productCount = widget.querySelectorAll('.wpcrc-product').length;

                    // Track all impressions in a single request
                    if (productCount > 0) {
                        trackStat('impression', null, productCount);
                    }

                    impObserver.unobserve(widget);
                }
            });
        }, {threshold: 0.3});

        // Observe after DOM is ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', observeWidgets);
        } else {
            observeWidgets();
        }

        function observeWidgets() {
            document.querySelectorAll('.wpcrc-widget').forEach(function (el) {
                impObserver.observe(el);
            });
        }
    }

    // --- Stats helper ---
    function trackStat(type, revenue, count) {
        var url = wpcrc_vars.wc_ajax_url.replace('%%endpoint%%', 'wpcrc_track_stat');
        var formData = new FormData();
        formData.append('type', type);
        if (revenue) {
            formData.append('revenue', revenue);
        }
        if (count && count > 1) {
            formData.append('count', count);
        }

        if (navigator.sendBeacon) {
            navigator.sendBeacon(url, formData);
        } else if (typeof jQuery !== 'undefined') {
            jQuery.post(url, {type: type, revenue: revenue || 0, count: count || 1});
        }
    }

    // --- Event helpers ---
    function pushEvent(type, value, duration) {
        events.push({
            t: type,
            p: parseInt(wpcrc_vars.product_id, 10) || 0,
            v: value || {},
            d: duration || 0,
            ts: Math.floor(Date.now() / 1000)
        });
    }

    function flushEvents(sync) {
        if (!events.length) {
            return;
        }

        var payload = JSON.stringify({
            s: getSessionId(),
            e: events
        });

        events = [];

        if (sync && navigator.sendBeacon) {
            navigator.sendBeacon(
                wpcrc_vars.wc_ajax_url.replace('%%endpoint%%', 'wpcrc_track'),
                new Blob([payload], {type: 'application/json'})
            );
        } else if (typeof jQuery !== 'undefined') {
            jQuery.post(wpcrc_vars.wc_ajax_url.replace('%%endpoint%%', 'wpcrc_track'), {data: payload});
        }
    }

    // --- Periodic flush ---
    setInterval(flushEvents, BATCH_INTERVAL);

})();
