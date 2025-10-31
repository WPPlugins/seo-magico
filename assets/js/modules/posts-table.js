/**
 * @file posts-table.js
 * @description Manages the Content table, including asynchronous data loading, pagination,
 * filtering, and sorting via AJAX.
 */
(function($) {
    'use strict';
    
    /**
     * Loads and renders posts in the content table.
     * This function is global (window.smgLoadPosts) to be callable from other modules
     * (e.g., to refresh the table after editing in the modal).
     */
    window.smgLoadPosts = function() {
        var $postsTableBody = $('#seom-posts-table-body');
        if (!$postsTableBody.length) return;

        // Get the current state of the table (page, order, filter) from the element's data.
        var postsCurrentPage = $postsTableBody.data('currentPage') || 1;
        var postsOrderBy = $postsTableBody.data('orderBy') || 'coverage';
        var postsOrder = $postsTableBody.data('order') || 'ASC';
        var postsType = $postsTableBody.data('postType') || 'all';

        $postsTableBody.html('<tr><td colspan="5" style="text-align:center;">' + seom_main_ajax.i18n.loadingContent + '</td></tr>');
        $('#seom-posts-pagination').empty();
        
        $.ajax({
            url: seom_main_ajax.ajax_url, 
            type: 'POST', 
            data: { 
                action: 'seom_get_posts', 
                nonce: seom_main_ajax.nonce, 
                post_type: postsType, 
                paged: postsCurrentPage,
                orderBy: postsOrderBy,
                order: postsOrder
            },
            success: function(response) {
                if (response.success) {
                    $postsTableBody.empty();
                    $('#seom-posts-table').find('#cb-select-all-1').prop('checked', false);
                    if (response.data.posts.length > 0) {
                        $.each(response.data.posts, function(index, post) {
                            var progressBar = `<div class="seom-progress-bar-container"><div class="seom-progress-bar" style="width:${post.coverage}%;"><span>${post.coverage}%</span></div></div>`;
                            var row = `<tr data-id="${post.id}" data-title="${post.title}">
                                <th class="check-column"><input type="checkbox" name="post[]" value="${post.id}"></th>
                                <td>${post.id}</td>
                                <td><a href="${post.link}" target="_blank">${post.title}</a></td>
                                <td>${progressBar}</td>
                                <td class="seom-actions-cell">
                                    <button class="seom-action-button-gradient seom-generate-button" title="Generate SEO with AI" data-id="${post.id}"><span class="dashicons dashicons-superhero-alt"></span></button>
                                    <button class="button icon seom-edit-button seom-action-button-neutral" title="Edit Manually" data-id="${post.id}" data-title="${post.title}"><span class="dashicons dashicons-edit"></span></button>
                                </td>
                            </tr>`;
                            $postsTableBody.append(row);
                        });
                        if (window.smgRenderPagination) {
                            window.smgRenderPagination($('#seom-posts-pagination'), response.data.totalPages, response.data.currentPage, response.data.totalItems);
                        }
                    } else {
                        $postsTableBody.append('<tr><td colspan="5" style="text-align:center;">' + seom_main_ajax.i18n.noContentFound + '</td></tr>');
                    }
                } else { 
                    $postsTableBody.html('<tr><td colspan="5" style="text-align:center; color: red;">' + seom_main_ajax.i18n.errorLoadingContent + '</td></tr>'); 
                }
            },
            error: function() { 
                $postsTableBody.html('<tr><td colspan="5" style="text-align:center; color: red;">' + seom_main_ajax.i18n.communicationError + '</td></tr>'); 
            }
        });
    };

    $(document).ready(function() {
        var $postsTable = $('#seom-posts-table');
        if (!$postsTable.length) return;

        var $postsTableBody = $('#seom-posts-table-body');
        
        // Initialize the table state on the first render.
        $postsTableBody.data({
            currentPage: 1,
            orderBy: 'coverage',
            order: 'ASC',
            postType: 'all'
        });
        $postsTable.find('th[data-sort-by="coverage"]').addClass('sorted asc');
        
        // Initial data load.
        window.smgLoadPosts();

        // Handler for post type FILTER buttons.
        $('.seom-filter-button').on('click', function() {
            var $button = $(this);
            if ($button.hasClass('active')) return;

            $('.seom-filter-button').removeClass('active');
            $button.addClass('active');

            $postsTableBody.data('postType', $button.data('post-type'));
            $postsTableBody.data('currentPage', 1);
            window.smgLoadPosts();
        });

        // Handler for PAGINATION.
        $('#seom-posts-pagination').on('click', 'a.page-numbers', function(e) {
            e.preventDefault();
            $postsTableBody.data('currentPage', $(this).data('page'));
            window.smgLoadPosts();
        });

        // Handler for column SORTING.
        $postsTable.on('click', 'th.sortable a', function(e) {
            e.preventDefault();
            var $th = $(this).closest('th');
            var newOrderBy = $th.data('sort-by');
            var currentOrderBy = $postsTableBody.data('orderBy');
            var currentOrder = $postsTableBody.data('order');

            if (currentOrderBy === newOrderBy) {
                $postsTableBody.data('order', (currentOrder === 'ASC') ? 'DESC' : 'ASC');
            } else {
                $postsTableBody.data('orderBy', newOrderBy);
                $postsTableBody.data('order', 'ASC');
            }
            
            $postsTable.find('th.sortable').removeClass('sorted asc desc');
            $th.addClass('sorted').addClass($postsTableBody.data('order').toLowerCase());

            $postsTableBody.data('currentPage', 1);
            window.smgLoadPosts();
        });
    });

})(jQuery);