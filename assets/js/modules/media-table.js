/**
 * @file media-table.js
 * @description Manages the Media table, including asynchronous data loading, pagination,
 * and sorting via AJAX.
 */
(function($) {
    'use strict';

    /**
     * Loads and renders images in the media table.
     * This function is global (window.smgLoadMedia) to be callable from other modules.
     */
    window.smgLoadMedia = function() {
        var $mediaTableBody = $('#seom-media-table-body');
        if (!$mediaTableBody.length) return;

        // Get the current state of the table.
        var mediaCurrentPage = $mediaTableBody.data('currentPage') || 1;
        var mediaOrderBy = $mediaTableBody.data('orderBy') || 'coverage';
        var mediaOrder = $mediaTableBody.data('order') || 'ASC';

        $mediaTableBody.html('<tr><td colspan="5" style="text-align:center;">' + seom_main_ajax.i18n.loadingImages + '</td></tr>');
        $('#seom-media-pagination').empty();
        
        $.ajax({
            url: seom_main_ajax.ajax_url, 
            type: 'POST', 
            data: { 
                action: 'seom_get_media', 
                nonce: seom_main_ajax.nonce, 
                paged: mediaCurrentPage,
                orderBy: mediaOrderBy,
                order: mediaOrder
            },
            success: function(response) {
                if (response.success) {
                    $mediaTableBody.empty();
                    $('#seom-media-table').find('#cb-select-all-1').prop('checked', false);
                    if (response.data.images.length > 0) {
                        $.each(response.data.images, function(index, image) {
                            var progressBar = `<div class="seom-progress-bar-container"><div class="seom-progress-bar" style="width:${image.coverage}%;"><span>${image.coverage}%</span></div></div>`;
                            var row = `<tr data-id="${image.id}">
                                <th class="check-column"><input type="checkbox" name="media[]" value="${image.id}"></th>
                                <td>${image.thumbnail_html}</td>
                                <td class="seom-title-cell"><strong>${image.title}</strong><br><small>${image.filename}</small></td>
                                <td>${progressBar}</td>
                                <td class="seom-actions-cell">
                                    <button class="seom-action-button-gradient seom-generate-image-seo-button" title="Generate SEO with AI" data-id="${image.id}"><span class="dashicons dashicons-superhero-alt"></span></button>
                                    <button class="button icon seom-edit-button-media seom-action-button-neutral" title="Edit Manually" data-id="${image.id}" data-title="${image.title}"><span class="dashicons dashicons-edit"></span></button>
                                </td>
                            </tr>`;
                            $mediaTableBody.append(row);
                        });
                        if (window.smgRenderPagination) {
                            window.smgRenderPagination($('#seom-media-pagination'), response.data.totalPages, response.data.currentPage, response.data.totalItems);
                        }
                    } else {
                        $mediaTableBody.append('<tr><td colspan="5" style="text-align:center;">' + seom_main_ajax.i18n.noImagesFound + '</td></tr>');
                    }
                } else { 
                    $mediaTableBody.html('<tr><td colspan="5" style="text-align:center; color: red;">' + seom_main_ajax.i18n.errorLoadingImages + '</td></tr>'); 
                }
            },
            error: function() { 
                $mediaTableBody.html('<tr><td colspan="5" style="text-align:center; color: red;">' + seom_main_ajax.i18n.communicationError + '</td></tr>'); 
            }
        });
    };

    $(document).ready(function() {
        var $mediaTable = $('#seom-media-table');
        if (!$mediaTable.length) return;

        var $mediaTableBody = $('#seom-media-table-body');
        
        // Initialize the table state.
        $mediaTableBody.data({
            currentPage: 1,
            orderBy: 'coverage',
            order: 'ASC'
        });
        $mediaTable.find('th[data-sort-by="coverage"]').addClass('sorted asc');
        
        // Initial data load.
        window.smgLoadMedia();

        // Handler for PAGINATION.
        $('#seom-media-pagination').on('click', 'a.page-numbers', function(e) {
            e.preventDefault();
            $mediaTableBody.data('currentPage', $(this).data('page'));
            window.smgLoadMedia();
        });

        // Handler for column SORTING.
        $mediaTable.on('click', 'th.sortable a', function(e) {
            e.preventDefault();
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

            $mediaTableBody.data('currentPage', 1);
            window.smgLoadMedia();
        });
    });

})(jQuery);