/**
 * WPC Smart Recommendations — Widget Admin
 */
(function ($) {
    'use strict';

    $(document).on('change', '.wpcrc-widget-layout', function () {
        var $wrap = $(this).closest('.widget-content, .form, form, .wp-block-legacy-widget__edit-form').find('.wpcrc-widget-columns-wrap');

        if (!$wrap.length) {
            $wrap = $(this).closest('p').next('.wpcrc-widget-columns-wrap');
        }

        if ($(this).val() === 'list') {
            $wrap.addClass('hidden').hide();
        } else {
            $wrap.removeClass('hidden').show();
        }
    });

    $(document).on('widget-added widget-updated', function (event, $widget) {
        $widget.find('.wpcrc-widget-layout').each(function () {
            var $wrap = $(this).closest('.widget-content, .form, form, .wp-block-legacy-widget__edit-form').find('.wpcrc-widget-columns-wrap');

            if (!$wrap.length) {
                $wrap = $(this).closest('p').next('.wpcrc-widget-columns-wrap');
            }

            if ($(this).val() === 'list') {
                $wrap.addClass('hidden').hide();
            } else {
                $wrap.removeClass('hidden').show();
            }
        });
    });
})(jQuery);
