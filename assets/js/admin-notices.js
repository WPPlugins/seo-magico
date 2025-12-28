/**
 * @file admin-notices.js
 * @description Handles interactivity for custom admin notices, such as the review request.
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        // Target our specific review notice
        var $notice = $('.smg-review-notice');
        if (!$notice.length) {
            return;
        }

        // Handle clicks on our action links and the native dismiss button
        $notice.on('click', 'a[data-action], button.notice-dismiss', function(e) {
            var $button = $(this);
            var action = 'dismiss'; // Default action for the 'X' button

            if ($button.is('a')) {
                action = $button.data('action');
            }

            // CORRECCIÓN: Solo prevenimos el comportamiento por defecto si NO es el botón de reseña.
            // Si es 'review', queremos que el navegador abra el enlace en una pestaña nueva.
            if (action !== 'review') {
                e.preventDefault();
            }

            // If the user is leaving a review, just hide the notice and don't pester them again.
            if (action === 'review') {
                action = 'done'; // Treat it as "done" so it doesn't show again via Ajax
            }

            // Disable buttons to prevent multiple clicks
            // (Nota: visualmente desactivamos, pero el enlace de reseña ya se habrá abierto)
            $notice.find('a').addClass('disabled'); 

            // Send AJAX request to save the user's choice
            $.ajax({
                url: smg_notice_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_dismiss_review_notice', // Asegúrate que este nombre coincida con tu PHP (add_action wp_ajax_...)
                    nonce: smg_notice_params.nonce,
                    dismiss_action: action // 'later', 'done', or 'dismiss'
                }
            });

            
            var delay = (action === 'done') ? 500 : 300;
            
            $notice.delay(100).fadeOut(delay, function() {
                $(this).remove();
            });
        });
    });

})(jQuery);