/**
 * @file ui-helpers.js
 * @description Contains UI helper functions that are global to the plugin.
 * Includes the notification system, pagination rendering, and theme switcher.
 */
(function($) {
    'use strict';
/**
     * Shows a floating toast notification in the corner of the screen.
     * @param {string} message - The message to display.
     * @param {string} [type='info'] - The notification type ('info', 'success', 'warn', 'error').
     */
    window.smgShowNotification = function(message, type = 'info') {
        var $container = $('#smg-notification-container');
        
        // --- INICIO DE LA MODIFICACIÓN ---
        // Si el contenedor de avisos no existe (ej. en la página de Woo),
        // no falles silenciosamente. Muestra el error en la consola.
        if (!$container.length) {
            if (type === 'error' || type === 'warn') {
                console.error('SMG Notification Error (Container not found):', message);
            } else {
                console.log('SMG Notification (Container not found):', message);
            }
            return; // Detener la función aquí
        }
        // --- FIN DE LA MODIFICACIÓN ---

        var $notification = $('<div class="smg-notification"></div>');
        
        var allowedTypes = ['success', 'warn', 'error', 'info'];
        if (allowedTypes.includes(type)) {
            $notification.addClass(type === 'info' ? '' : type);
        }
        
        $notification.text(message);
        $container.append($notification);
        
        // Force a reflow to enable the CSS transition
        $notification.outerHeight(); 
        
        $notification.addClass('show');

        // Auto-dismiss after a delay
        setTimeout(function() {
            $notification.removeClass('show');
            setTimeout(function() {
                $notification.remove();
            }, 500); // Wait for fade-out animation to complete
        }, 5000);
    };

    /**
     * Renders the pagination controls for the tables.
     * @param {jQuery} $container - The container element where pagination will be rendered.
     * @param {number} totalPages - The total number of pages.
     * @param {number} currentPage - The current page.
     * @param {number} totalItems - The total number of items.
     */
    window.smgRenderPagination = function($container, totalPages, currentPage, totalItems) {
        $container.empty();
        if (!totalItems) return;
        var info = '<div class="tablenav-pages"><span class="displaying-num">' + totalItems + ' items</span>';
        var links = '';
        if (totalPages > 1) {
            links += '<span class="pagination-links">';
            if (currentPage > 1) links += '<a class="prev page-numbers" href="#" data-page="' + (currentPage - 1) + '">«</a>';
            for (var i = 1; i <= totalPages; i++) {
                if (i == currentPage) links += '<span aria-current="page" class="page-numbers current">' + i + '</span>';
                else if (i == 1 || i == totalPages || (i >= currentPage - 1 && i <= currentPage + 1)) links += '<a class="page-numbers" href="#" data-page="' + i + '">' + i + '</a>';
                else if (i == currentPage - 2 || i == currentPage + 2) links += '<span class="page-numbers dots">…</span>';
            }
            if (currentPage < totalPages) links += '<a class="next page-numbers" href="#" data-page="' + (currentPage + 1) + '">»</a>';
            links += '</span>';
        }
        $container.html(info + links + '</div>');
    };


    $(document).ready(function() {
        // Handler for the theme switcher (light/dark).
        $('body').on('click', '#smg-theme-toggle', function() {
            var $mainWrapper = $('#smg-main-wrapper');
            var $icon = $(this).find('img');
            var newTheme;
        
            if ($mainWrapper.hasClass('smg-dark-theme')) {
                $mainWrapper.removeClass('smg-dark-theme').addClass('smg-light-theme');
                $icon.attr('src', smg_main_ajax.icon_urls.moon);
                newTheme = 'light';
            } else {
                $mainWrapper.removeClass('smg-light-theme').addClass('smg-dark-theme');
                $icon.attr('src', smg_main_ajax.icon_urls.sun);
                newTheme = 'dark';
            }
            
            // Save the theme preference via AJAX.
            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_save_theme',
                    nonce: smg_main_ajax.nonce,
                    theme: newTheme
                }
            });
        });

        // Handler for the "Select All" checkbox in tables.
        $('body').on('change', '#cb-select-all-1', function() {
            var $table = $(this).closest('table');
            $table.find('tbody .check-column input[type="checkbox"]').prop('checked', this.checked);
        });
    });

})(jQuery);