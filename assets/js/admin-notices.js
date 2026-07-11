/**
 * @file admin-notices.js
 * @description Reliable review-notice persistence with an admin-post fallback.
 */
(function($) {
    'use strict';

    $(function() {
        var $notice = $('.smg-review-notice');
        if (!$notice.length) {
            return;
        }

        function removeNotice() {
            $notice.stop(true, true).fadeOut(250, function() {
                $(this).remove();
            });
        }

        $notice.on('click', 'a[data-action], button.notice-dismiss', function(event) {
            var $control = $(this);
            var isLink = $control.is('a');
            var action = isLink ? String($control.data('action') || 'dismiss') : 'dismiss';
            var fallbackUrl = isLink ? $control.attr('href') : '';

            // The review link intentionally opens the reliable admin-post fallback in a new tab.
            // That endpoint saves the permanent choice before redirecting to WordPress.org.
            if (action === 'review') {
                removeNotice();
                return;
            }

            event.preventDefault();

            $notice.find('a, button').addClass('disabled').attr('aria-disabled', 'true');

            $.ajax({
                url: smg_notice_params.ajax_url,
                method: 'POST',
                dataType: 'json',
                data: {
                    action: 'smg_dismiss_review_notice',
                    nonce: smg_notice_params.nonce,
                    dismiss_action: action
                }
            }).done(function(response) {
                if (response && response.success) {
                    removeNotice();
                    return;
                }

                if (fallbackUrl) {
                    window.location.assign(fallbackUrl);
                }
            }).fail(function() {
                // If admin-ajax is blocked, the nonce-protected admin-post URL still persists the choice.
                if (fallbackUrl) {
                    window.location.assign(fallbackUrl);
                    return;
                }

                $notice.find('a, button').removeClass('disabled').removeAttr('aria-disabled');
            });
        });
    });
})(jQuery);
