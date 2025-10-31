/**
 * @file admin-notices.js
 * @description Handles interactivity for custom admin notices, such as the review request.
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        // Target our specific review notice
        var $notice = $('.seom-review-notice');
        if (!$notice.length) {
            return;
        }

        // Handle clicks on our action links and the native dismiss button
        $notice.on('click', 'a[data-action], button.notice-dismiss', function(e) {
            e.preventDefault();

            var $button = $(this);
            var action = 'dismiss'; // Default action for the 'X' button

            if ($button.is('a')) {
                action = $button.data('action');
            }
            
            // If the user is leaving a review, just hide the notice and don't pester them again.
            if (action === 'review') {
                action = 'done'; // Treat it as "done" so it doesn't show again.
                // The link will open in a new tab, so we just hide the notice here.
            }

            // Disable buttons to prevent multiple clicks
            $notice.find('a').css('pointer-events', 'none');

            // Send AJAX request to save the user's choice
            $.ajax({
                url: seom_notice_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'seom_dismiss_review_notice',
                    nonce: seom_notice_params.nonce,
                    dismiss_action: action // 'later', 'done', or 'dismiss'
                }
            });

            // Immediately hide the notice for a smooth user experience
            $notice.fadeOut(300, function() {
                $(this).remove();
            });
        });
    });

})(jQuery);