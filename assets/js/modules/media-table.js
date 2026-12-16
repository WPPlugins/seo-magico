/**
 * @file media-table.js
 * @description Manages the Media table, including asynchronous data loading, pagination,
 * sorting, and search via AJAX.
 */
(function($) {
    'use strict';

    function isGeminiReady() {
        return !(window.smg_main_ajax && smg_main_ajax.gemini_ready === false);
    }

    function escapeAttribute(value) {
        return $('<div/>').text(String(value || '')).html().replace(/"/g, '&quot;');
    }

    /**
     * Loads and renders images in the media table.
     * This function is global (window.smgLoadMedia) to be callable from other modules.
     */
    var tableRequest = null, tableRequestVersion = 0;
    function queueBusy() {
        var q=window.SMG_Queue;
        return !!(q && (q.isBulkMode || q.isProcessing || q.isPaused || q.queue.length));
    }
    window.smgLoadMedia = function() {
        if(queueBusy()) return;
        var $mediaTableBody = $('#smg-media-table-body');
        if (!$mediaTableBody.length) return;

        // Get the current state of the table.
        var mediaCurrentPage = $mediaTableBody.data('currentPage') || 1;
        var mediaOrderBy = $mediaTableBody.data('orderBy') || 'coverage';
        var mediaOrder = $mediaTableBody.data('order') || 'ASC';
        // --- INICIO MODIFICACIÓN: Obtener término de búsqueda ---
        var searchTerm = $('#smg-media-search-input').val() || '';
        // --- FIN MODIFICACIÓN ---

        var version = ++tableRequestVersion;
        if (tableRequest && tableRequest.readyState !== 4) tableRequest.abort();
        var hasRows = $mediaTableBody.find('tr[data-id]').length > 0;
        if (!hasRows) $mediaTableBody.html('<tr><td colspan="5" class="smg-table-loading">' + smg_main_ajax.i18n.loadingImages + '</td></tr>');
        $('#smg-media-reload-notice').remove();
        function loadFailed() {
            if (version !== tableRequestVersion) return;
            if (!hasRows) $mediaTableBody.empty();
            var $notice=$('<div/>',{id:'smg-media-reload-notice','class':'notice notice-info',role:'status'});
            $notice.append($('<p/>').text(smg_main_ajax.i18n.errorLoadingImages+' '),$('<button/>',{type:'button','class':'button'}).text(smg_main_ajax.i18n.retry||'Retry').on('click',window.smgLoadMedia));
            $notice.insertBefore('#smg-media-table');
        }
        tableRequest = $.ajax({
            url: smg_main_ajax.ajax_url,
            type: 'POST',
            timeout: 20000,
            data: {
                action: 'smg_get_media',
                nonce: smg_main_ajax.nonce,
                paged: mediaCurrentPage,
                orderBy: mediaOrderBy,
                order: mediaOrder,
                // --- INICIO MODIFICACIÓN: Enviar término de búsqueda ---
                search_term: searchTerm
                // --- FIN MODIFICACIÓN ---
            },
            success: function(response) {
                if (version !== tableRequestVersion || queueBusy()) return;
                if (response && response.success && response.data && Array.isArray(response.data.images)) {
                    $('#smg-media-pagination').empty();
                    $mediaTableBody.empty();
                    $('#smg-media-table').find('#cb-select-all-1').prop('checked', false);
                    if (response.data.images.length > 0) {
                        $.each(response.data.images, function(index, image) {
                            var progressBar = `<div class="smg-progress-bar-container"><div class="smg-progress-bar" style="width:${image.coverage}%;"><span>${image.coverage}%</span></div></div>`;
                            var generateTitle = isGeminiReady()
                                ? (smg_main_ajax.i18n.mediaGenerate||'Generate SEO with AI')
                                : ((smg_main_ajax.i18n && smg_main_ajax.i18n.geminiRequiredForGeneration) || 'Connect Gemini to use AI generation.');
                            var generateAttrs = isGeminiReady() ? '' : ' disabled aria-disabled="true"';
                            
                          var row = `<tr data-id="${image.id}">
                                <th class="check-column"><input type="checkbox" name="media[]" value="${image.id}"></th>
                                <td>${image.thumbnail_html}</td>
                                <td class="smg-title-cell"><strong>${escapeAttribute(image.title)}</strong><br><small>${escapeAttribute(image.filename)}</small></td>
                                <td>${progressBar}</td>
                                <td class="smg-actions-cell">
                                    <div class="smg-row-actions"><button type="button" class="smg-action-button-gradient smg-generate-image-seo-button" title="${escapeAttribute(generateTitle)}"${generateAttrs} data-id="${image.id}"><img src="${smg_main_ajax.icon_urls.icon_white}" alt="Icon" class="smg-action-icon"></button>
                                    <button type="button" class="button icon smg-edit-button-media smg-action-button-neutral" title="${escapeAttribute(smg_main_ajax.i18n.mediaEdit||'Edit Manually')}" data-id="${image.id}" data-title="${escapeAttribute(image.title)}"><span class="dashicons dashicons-edit"></span></button></div>
                                </td>
                            </tr>`;
                            
                            $mediaTableBody.append(row);
                        });
                        if (window.smgRenderPagination) {
                            window.smgRenderPagination($('#smg-media-pagination'), response.data.totalPages, response.data.currentPage, response.data.totalItems);
                        }
                    } else {
                        // --- INICIO MODIFICACIÓN: Mensaje específico si hay búsqueda ---
                        var noResultsText = searchTerm ? smg_main_ajax.i18n.noPostsFound : smg_main_ajax.i18n.noImagesFound; // Reutilizamos i18n de posts
                        // FIX: Removed inline style, added class
                        $mediaTableBody.append('<tr><td colspan="5" class="smg-table-no-results">' + noResultsText + '</td></tr>');
                        // --- FIN MODIFICACIÓN ---
                    }
                    $(document).trigger('smg:media-loaded');
                } else {
                    loadFailed();
                }
            },
            error: function(xhr,status) {
                if (status !== 'abort') loadFailed();
            }
        });
    };

    $(document).ready(function() {
        var $mediaTable = $('#smg-media-table');
        if (!$mediaTable.length) return;

        var $mediaTableBody = $('#smg-media-table-body');

        // Initialize the table state.
        $mediaTableBody.data({
            currentPage: 1,
            orderBy: 'coverage',
            order: 'ASC'
        });
        $mediaTable.find('th[data-sort-by="coverage"]').addClass('sorted asc');

        // Initial data load.
        window.smgLoadMedia();

        // --- INICIO MODIFICACIÓN: Handler para BÚSQUEDA ---
        var searchTimeout;
        $('body').on('keyup', '#smg-media-search-input', function() {
            if(queueBusy()) return;
            clearTimeout(searchTimeout);
            // Esperar 500ms después de que el usuario deja de escribir
            searchTimeout = setTimeout(function() {
                if(queueBusy()) return;
                $mediaTableBody.data('currentPage', 1); // Resetear a página 1 al buscar
                window.smgLoadMedia();
            }, 500);
        });
        // --- FIN MODIFICACIÓN ---

        // Handler for PAGINATION.
        $('#smg-media-pagination').on('click', 'a.page-numbers', function(e) {
            e.preventDefault();
            if(queueBusy()) return;
            $mediaTableBody.data('currentPage', $(this).data('page'));
            window.smgLoadMedia();
        });

        // Handler for column SORTING.
        $mediaTable.on('click', 'th.sortable a', function(e) {
            e.preventDefault();
            if(queueBusy()) return;
            var $th = $(this).closest('th');
            var newOrderBy = $th.data('sort-by');
            var currentOrderBy = $mediaTableBody.data('orderBy');
            var currentOrder = $mediaTableBody.data('order');

            if (newOrderBy === currentOrderBy) {
                $mediaTableBody.data('order', (currentOrder === 'ASC') ? 'DESC' : 'ASC');
            } else {
                $mediaTableBody.data('orderBy', newOrderBy);
                $mediaTableBody.data('order', 'ASC');
            }

            $mediaTable.find('th.sortable').removeClass('sorted asc desc');
            $th.addClass('sorted').addClass($mediaTableBody.data('order').toLowerCase());

            $mediaTableBody.data('currentPage', 1); // Resetear a página 1 al ordenar
            window.smgLoadMedia();
        });
    });

})(jQuery);
