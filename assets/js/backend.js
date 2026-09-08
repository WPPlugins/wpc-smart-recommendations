/**
 * WPC Smart Recommendations — Backend
 */
(function ($) {
    'use strict';

    var statsChart = null;

    $(document).ready(function () {
        // Initialize selectWoo for product type multi-select
        $('.wpcrc-select-product-types').selectWoo({
            placeholder: 'Select product types...',
            allowClear: true
        });

        // Initialize selectWoo for pinned product search
        $('.wpcrc-product-search').selectWoo({
            ajax: {
                url: wpcrc_admin.ajax_url,
                dataType: 'json',
                delay: 250,
                data: function (params) {
                    return {
                        term: params.term,
                        action: 'woocommerce_json_search_products_and_variations',
                        security: wpcrc_admin.nonce_search
                    };
                },
                processResults: function (data) {
                    var results = [];
                    if (data) {
                        $.each(data, function (id, text) {
                            results.push({id: id, text: text});
                        });
                    }
                    return {results: results};
                },
                cache: true
            },
            minimumInputLength: 2,
            allowClear: true
        });

        // Enable drag-to-reorder for multi-select product search
        $('.wpcrc-product-search').each(function () {
            var $select = $(this);
            var $container = $select.next('.select2-container')
                .find('.select2-selection__rendered');

            if (!$container.length) {
                return;
            }

            $container.sortable({
                items: '> .select2-selection__choice',
                tolerance: 'pointer',
                cursor: 'grabbing',
                containment: 'parent',
                stop: function () {
                    // Reorder <option> elements to match visual order
                    $container.find('.select2-selection__choice').each(function () {
                        var title = $(this).attr('title') || $(this).text().replace('×', '').trim();
                        var $opt = $select.find('option').filter(function () {
                            return $(this).text().trim() === title;
                        });

                        if ($opt.length) {
                            $select.append($opt);
                        }
                    });
                }
            });
        });

        // Initialize selectWoo for page search (exclude pages)
        $('.wpcrc-page-search').selectWoo({
            ajax: {
                url: wpcrc_admin.ajax_url,
                dataType: 'json',
                delay: 250,
                data: function (params) {
                    return {
                        term: params.term,
                        action: 'wpcrc_search_pages',
                        security: wpcrc_admin.nonce_pages
                    };
                },
                processResults: function (data) {
                    return {results: data || []};
                },
                cache: true
            },
            minimumInputLength: 2,
            allowClear: true
        });

        // Toggle Columns row based on Layout selection
        $('#wpcrc-layout-select').on('change', function () {
            if ($(this).val() === 'grid') {
                $('#wpcrc-columns-row').show();
            } else {
                $('#wpcrc-columns-row').hide();
            }
        });

        // Toggle Popup delay row based on Position selection
        $('#wpcrc-position-select').on('change', function () {
            if ($(this).val() === 'popup') {
                $('#wpcrc-popup-delay-row').show();
            } else {
                $('#wpcrc-popup-delay-row').hide();
            }
        });

        // Toggle Personalized Recommendations dependent rows
        $('#wpcrc-fy-select').on('change', function () {
            if ($(this).val() === 'no') {
                $('.wpcrc-fy-dep').hide();
            } else {
                $('.wpcrc-fy-dep').show();
                // Re-check columns visibility based on layout
                if ($('#wpcrc-fy-layout-select').val() === 'list') {
                    $('#wpcrc-fy-columns-row').hide();
                }
            }
        });

        // Toggle FY Columns row based on FY Layout selection
        $('#wpcrc-fy-layout-select').on('change', function () {
            if ($(this).val() === 'grid') {
                $('#wpcrc-fy-columns-row').show();
            } else {
                $('#wpcrc-fy-columns-row').hide();
            }
        });

        // Toggle Cart Columns row based on Cart Layout selection
        $('#wpcrc-cart-layout-select').on('change', function () {
            if ($(this).val() === 'grid') {
                $('#wpcrc-cart-columns-row').show();
            } else {
                $('#wpcrc-cart-columns-row').hide();
            }
        });

        // Toggle Trending Columns row based on Trending Layout selection
        $('#wpcrc-trending-layout-select').on('change', function () {
            if ($(this).val() === 'grid') {
                $('#wpcrc-trending-columns-row').show();
            } else {
                $('#wpcrc-trending-columns-row').hide();
            }
        });

        // Settings sub-tab switching
        $('.wpcrc-settings-tab').on('click', function () {
            var tab = $(this).data('tab');
            var tabLabel = $(this).clone().children().remove().end().text().trim();
            $('.wpcrc-settings-tab').removeClass('active');
            $(this).addClass('active');
            $('.wpcrc-settings-tab-content').removeClass('active');
            $('.wpcrc-settings-tab-content[data-tab="' + tab + '"]').addClass('active');
            if (tabLabel) {
                $('.wpcrc-settings-status-badge').text(tabLabel);
            }
        });

        // Toggle description visibility
        $('.wpcrc-toggle-desc').on('click', function (e) {
            e.preventDefault();
            $(this).next('.wpcrc-desc-content').slideToggle(200);
        });

        // Statistics chart
        initStatsChart();
        initStatsControls();

        // Testing tab
        initTestingTab();

        // Priority rules repeater
        initRulesRepeater();
    });

    /**
     * Initialize the statistics chart with initial data.
     */
    function initStatsChart() {
        var canvas = document.getElementById('wpcrc-stats-chart');
        if (!canvas || typeof Chart === 'undefined') {
            return;
        }

        var dataEl = document.getElementById('wpcrc-stats-initial-data');
        if (!dataEl) {
            return;
        }

        var data;
        try {
            data = JSON.parse(dataEl.textContent);
        } catch (e) {
            return;
        }

        renderChart(data);
    }

    /**
     * Render or update the Chart.js chart.
     */
    function renderChart(data) {
        var canvas = document.getElementById('wpcrc-stats-chart');
        if (!canvas) {
            return;
        }

        var daily = data.daily || [];
        var labels = daily.map(function (d) {
            return d.date.substring(5); // MM-DD
        });

        if (statsChart) {
            statsChart.destroy();
        }

        var ctx = canvas.getContext('2d');

        statsChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Impressions',
                        data: daily.map(function (d) {
                            return d.impressions;
                        }),
                        borderColor: '#2271b1',
                        backgroundColor: 'rgba(34, 113, 177, 0.08)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2,
                        pointRadius: 3
                    },
                    {
                        label: 'Clicks',
                        data: daily.map(function (d) {
                            return d.clicks;
                        }),
                        borderColor: '#00a32a',
                        backgroundColor: 'rgba(0, 163, 42, 0.08)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2,
                        pointRadius: 3
                    },
                    {
                        label: 'Add to Carts',
                        data: daily.map(function (d) {
                            return d.add_to_carts;
                        }),
                        borderColor: '#dba617',
                        backgroundColor: 'rgba(219, 166, 23, 0.08)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2,
                        pointRadius: 3
                    },
                    {
                        label: 'Purchases',
                        data: daily.map(function (d) {
                            return d.purchases;
                        }),
                        borderColor: '#d63638',
                        backgroundColor: 'rgba(214, 54, 56, 0.08)',
                        fill: true,
                        tension: 0.3,
                        borderWidth: 2,
                        pointRadius: 3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    intersect: false,
                    mode: 'index'
                },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            usePointStyle: true,
                            padding: 20
                        }
                    },
                    tooltip: {
                        backgroundColor: 'rgba(0, 0, 0, 0.8)',
                        padding: 12,
                        cornerRadius: 6
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        },
                        grid: {
                            color: 'rgba(0, 0, 0, 0.04)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    /**
     * Initialize date range controls.
     */
    function initStatsControls() {
        // Range buttons
        $(document).on('click', '.wpcrc-range-btn', function () {
            var range = $(this).data('range');

            $('.wpcrc-range-btn').removeClass('active');
            $(this).addClass('active');

            if (range === 'custom') {
                $('.wpcrc-stats-custom-range').slideDown(200);
                return;
            }

            $('.wpcrc-stats-custom-range').slideUp(200);
            loadStats(range);
        });

        // Apply custom range
        $(document).on('click', '#wpcrc-apply-range', function () {
            var from = $('#wpcrc-date-from').val();
            var to = $('#wpcrc-date-to').val();

            if (from && to) {
                loadStats('custom', from, to);
            }
        });
    }

    /**
     * Load stats data via AJAX.
     */
    function loadStats(range, dateFrom, dateTo) {
        if (typeof wpcrc_admin === 'undefined') {
            return;
        }

        var params = {
            action: 'wpcrc_get_stats',
            nonce: wpcrc_admin.nonce,
            range: range
        };

        if (range === 'custom') {
            params.date_from = dateFrom;
            params.date_to = dateTo;
        }

        $.post(wpcrc_admin.ajax_url, params, function (response) {
            if (!response.success) {
                return;
            }

            var data = response.data;
            var totals = data.totals;

            // Update summary cards
            $('#wpcrc-stat-impressions').text(totals.impressions.toLocaleString());
            $('#wpcrc-stat-clicks').text(totals.clicks.toLocaleString());
            $('#wpcrc-stat-ctr').text(totals.ctr + '%');
            $('#wpcrc-stat-add-to-carts').text(totals.add_to_carts.toLocaleString());
            $('#wpcrc-stat-purchases').text(totals.purchases.toLocaleString());
            $('#wpcrc-stat-revenue').text('$' + totals.revenue.toLocaleString());

            // Update chart
            renderChart(data);
        });
    }

    /**
     * Initialize the Testing tab.
     */
    function initTestingTab() {
        var $user = $('#wpcrc-test-user');
        var $product = $('#wpcrc-test-product');

        if (!$user.length) {
            return;
        }

        // User search via selectWoo
        $user.selectWoo({
            ajax: {
                url: wpcrc_admin.ajax_url,
                dataType: 'json',
                delay: 300,
                data: function (params) {
                    return {
                        action: 'woocommerce_json_search_customers',
                        term: params.term,
                        security: wpcrc_admin.nonce_customers
                    };
                },
                processResults: function (data) {
                    var items = [];
                    if (data) {
                        $.each(data, function (id, text) {
                            items.push({id: id, text: text});
                        });
                    }
                    return {results: items};
                },
                cache: true
            },
            minimumInputLength: 2,
            allowClear: true
        });

        // Product search via selectWoo
        $product.selectWoo({
            ajax: {
                url: wpcrc_admin.ajax_url,
                dataType: 'json',
                delay: 300,
                data: function (params) {
                    return {
                        action: 'woocommerce_json_search_products_and_variations',
                        term: params.term,
                        security: wpcrc_admin.nonce_search
                    };
                },
                processResults: function (data) {
                    var items = [];
                    if (data) {
                        $.each(data, function (id, text) {
                            items.push({id: id, text: text});
                        });
                    }
                    return {results: items};
                },
                cache: true
            },
            minimumInputLength: 2,
            allowClear: true
        });

        // Generate Preview button
        $(document).on('click', '#wpcrc-run-test', function () {
            var productId = $product.val();
            var userId = $user.val();

            if (!userId) {
                alert('Please select a user.');
                return;
            }

            var $btn = $(this);
            var $spinner = $('#wpcrc-test-spinner');

            $btn.prop('disabled', true);
            $spinner.addClass('is-active');

            $.post(wpcrc_admin.ajax_url, {
                action: 'wpcrc_test_recommendations',
                nonce: wpcrc_admin.nonce,
                product_id: productId || 0,
                user_id: userId
            }, function (response) {
                $btn.prop('disabled', false);
                $spinner.removeClass('is-active');

                if (!response.success) {
                    alert(response.data || 'Error');
                    return;
                }

                var data = response.data;
                var $results = $('#wpcrc-test-results');
                var $tbody = $('#wpcrc-test-tbody');

                $tbody.empty();

                var modeLabel = data.mode === 'user' ? 'User-based' : 'Product-based';
                $('#wpcrc-test-count').text('— ' + modeLabel + ' (' + data.count + ' products)');

                if (data.count === 0) {
                    var emptyMsg = data.mode === 'user'
                        ? 'No personalized recommendations found for this user.'
                        : 'No recommendations found for this product/user combination.';
                    $tbody.append(
                        '<tr><td colspan="6" style="text-align:center;padding:20px;">' +
                        emptyMsg +
                        '</td></tr>'
                    );
                } else {
                    var sourceLabels = {
                        'copurchase': 'Also bought',
                        'coview': 'Also viewed',
                        'category_affinity': 'Category best',
                        'wishlist': 'Wishlist',
                        'compare': 'Compare',
                        'manual': 'Manual'
                    };
                    var sourceColors = {
                        'copurchase': '#2271b1',
                        'coview': '#00a32a',
                        'category_affinity': '#dba617',
                        'wishlist': '#d63638',
                        'compare': '#8c5e9b',
                        'manual': '#1d2327'
                    };

                    $.each(data.results, function (i, item) {
                        var stockLabel = item.in_stock
                            ? '<span style="color:green;">✓ In stock</span>'
                            : '<span style="color:#d63638;">✗ Out of stock</span>';

                        var sourceBadges = '';
                        if (item.sources && item.sources.length) {
                            $.each(item.sources, function (j, src) {
                                var label = sourceLabels[src] || src;
                                var color = sourceColors[src] || '#666';
                                sourceBadges += '<span style="display:inline-block;padding:2px 8px;margin:2px;border-radius:3px;font-size:12px;color:#fff;background:' + color + ';">' + label + '</span>';
                            });
                        }

                        $tbody.append(
                            '<tr>' +
                            '<td>' + item.image + '</td>' +
                            '<td><a href="' + item.edit_url + '" target="_blank"><strong>' + item.name + '</strong></a>' +
                            ' <small style="color:#999;">#' + item.id + '</small>' +
                            ' <a href="' + item.permalink + '" target="_blank" title="View" style="text-decoration:none;">↗</a></td>' +
                            '<td>' + item.price + '</td>' +
                            '<td><code>' + item.score + '</code></td>' +
                            '<td>' + sourceBadges + '</td>' +
                            '<td>' + stockLabel + '</td>' +
                            '</tr>'
                        );
                    });
                }

                $results.slideDown(300);
            });
        });
    }

    /**
     * Initialize Priority Rules repeater (add/remove/reorder rows).
     */
    function initRulesRepeater() {
        var $container = $('#wpcrc-rules-container');

        if (!$container.length) {
            return;
        }

        // Make rules sortable via drag handle
        $container.sortable({
            handle: '.wpcrc-rule-handle',
            items: '> .wpcrc-rule-row',
            axis: 'y',
            cursor: 'grabbing',
            placeholder: 'wpcrc-rule-placeholder',
            tolerance: 'pointer',
            update: function () {
                reindexRules($container);
            }
        });

        // Apply disabled state on page load for existing Off rules
        $container.find('.wpcrc-rule-enabled').each(function () {
            $(this).closest('.wpcrc-rule-row').toggleClass('wpcrc-rule-disabled', !this.checked);
        });

        // Toggle disabled state on change
        $(document).on('change', '.wpcrc-rule-enabled', function () {
            $(this).closest('.wpcrc-rule-row').toggleClass('wpcrc-rule-disabled', !this.checked);
        });

        // Add new rule
        $(document).on('click', '#wpcrc-add-rule', function () {
            var index = $container.find('.wpcrc-rule-row').length;
            var prefix = 'wpcrc_settings[priority_rules][' + index + ']';

            var html = '<div class="wpcrc-rule-row">' +
                '<span class="wpcrc-rule-handle dashicons dashicons-menu" title="Drag to reorder"></span>' +
                '<label class="wpcrc-switch">' +
                '<input type="hidden" name="' + prefix + '[enabled]" value="no"/>' +
                '<input type="checkbox" class="wpcrc-rule-enabled" name="' + prefix + '[enabled]" value="yes" checked/>' +
                '<span class="wpcrc-switch-slider"></span>' +
                '</label>' +
                ' <span>If</span> ' +
                '<select name="' + prefix + '[condition_type]">' +
                '<option value="product_age">Product age (days)</option>' +
                '<option value="price">Price</option>' +
                '<option value="stock_quantity">Stock quantity</option>' +
                '<option value="on_sale">On sale</option>' +
                '<option value="featured">Featured</option>' +
                '<option value="category">Category (IDs)</option>' +
                '<option value="tag">Tag (IDs)</option>' +
                '<option value="product_type">Product type</option>' +
                '</select>' +
                ' <select name="' + prefix + '[condition_op]">' +
                '<option value="<">&lt;</option><option value="<=">&le;</option>' +
                '<option value="=">=</option><option value="!=">&ne;</option>' +
                '<option value=">=">&ge;</option><option value=">">&gt;</option>' +
                '<option value="in">in</option><option value="not_in">not in</option>' +
                '</select>' +
                ' <input type="text" name="' + prefix + '[condition_value]" value="30" placeholder="value" class="wpcrc-rule-condition-val"/>' +
                ' <span>then</span> ' +
                '<select name="' + prefix + '[action_type]">' +
                '<option value="boost">Boost %</option>' +
                '<option value="penalize">Penalize %</option>' +
                '<option value="exclude">Exclude</option>' +
                '</select>' +
                ' <input type="number" name="' + prefix + '[action_value]" value="50" min="0" max="500" class="wpcrc-rule-action-val"/>' +
                ' <button type="button" class="wpcrc-remove-rule" title="Remove">&times;</button>' +
                '</div>';

            $container.append(html);
            $container.sortable('refresh');
        });

        // Remove rule and reindex
        $(document).on('click', '.wpcrc-remove-rule', function () {
            var $row = $(this).closest('.wpcrc-rule-row');
            $row.slideUp(200, function () {
                $row.remove();
                reindexRules($container);
            });
        });
    }

    /**
     * Reindex all rule row field names after reorder or removal.
     */
    function reindexRules($container) {
        $container.find('.wpcrc-rule-row').each(function (i) {
            $(this).find('select, input').each(function () {
                var name = $(this).attr('name');
                if (name) {
                    $(this).attr('name', name.replace(
                        /priority_rules\[\d+\]/,
                        'priority_rules[' + i + ']'
                    ));
                }
            });
        });
    }

})(jQuery);
