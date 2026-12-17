/**
 * @file posts-table.js
 * @description Manages the "Metadata SEO" table.
 */
(function($) {
    'use strict';

    function escapeAttr(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }
    
    var tableRequest = null;
    var tableRequestVersion = 0;
    var lastQuery = '';
    function queueBusy() {
        var q = window.SMG_Queue;
        return !!(q && (q.isBulkMode || q.isProcessing || q.isPaused || q.queue.length));
    }
    window.smgLoadPosts = function() {
        if (queueBusy()) return;
        var $postsTableBody = $('#smg-posts-table-body');
        if (!$postsTableBody.length) return;

        var postsCurrentPage = $postsTableBody.data('currentPage') || 1;
        var postsOrderBy = $postsTableBody.data('orderBy') || 'coverage';
        var postsOrder = $postsTableBody.data('order') || 'ASC';
        var postsType = $postsTableBody.data('postType') || 'all';
        var searchTerm = $('#smg-metadata-search-input').val() || '';

        var query = JSON.stringify([postsCurrentPage, postsOrderBy, postsOrder, postsType, searchTerm]);
        var selected = new Set();
        if (query === lastQuery) $postsTableBody.find('input[type="checkbox"]:checked').each(function() { selected.add(String($(this).data('uid'))); });
        var version = ++tableRequestVersion;
        if (tableRequest && tableRequest.readyState !== 4) tableRequest.abort();
        var hasRows = $postsTableBody.find('tr[data-id]').length > 0;
        if (!hasRows) $postsTableBody.html('<tr><td colspan="5" class="smg-table-loading">' + smg_main_ajax.i18n.loadingContent + '</td></tr>');
        $('#smg-posts-reload-notice').remove();
        function loadFailed() {
            if (version !== tableRequestVersion) return;
            if (!hasRows) $postsTableBody.empty();
            var $notice=$('<div/>',{id:'smg-posts-reload-notice','class':'notice notice-info',role:'status'});
            $notice.append($('<p/>').text(smg_main_ajax.i18n.errorLoadingContent+' '),$('<button/>',{type:'button','class':'button'}).text(smg_main_ajax.i18n.retry||'Retry').on('click',window.smgLoadPosts));
            $notice.insertBefore('#smg-posts-table');
        }
        
        tableRequest = $.ajax({
            url: smg_main_ajax.ajax_url, 
            type: 'POST',
            timeout: 20000, 
            data: { 
                action: 'smg_get_posts', 
                nonce: smg_main_ajax.nonce, 
                post_type: postsType, 
                paged: postsCurrentPage,
                orderBy: postsOrderBy,
                order: postsOrder,
                search_term: searchTerm
            },
            success: function(response) {
                if (version !== tableRequestVersion || queueBusy()) return;
                if (response && response.success && response.data && Array.isArray(response.data.posts)) {
                    $('#smg-posts-pagination').empty();
                    lastQuery = query;
                    $postsTableBody.empty();
                    $('#smg-posts-table').find('#cb-select-all-1').prop('checked', false);
                    if (response.data.posts.length > 0) {
                        $.each(response.data.posts, function(index, post) {
                            var progressBar = `<div class="smg-progress-bar-container"><div class="smg-progress-bar" style="width:${post.coverage}%;"><span>${post.coverage}%</span></div></div>`;
                            var itemType = post.item_type || 'post';
                            var postType = post.post_type || '';
                            var uid = post.uid || (itemType + '-' + post.id);
                            var archiveType = post.archive_type || '';
                            var taxonomy = post.taxonomy || '';
                            var editClass = itemType === 'archive' ? 'smg-archive-edit-button' : 'smg-edit-button';
                            var titleAttr = escapeAttr(post.title);
                            var editUrl = post.edit_url || post.link || '';
                            var geminiReady = !(window.smg_main_ajax && smg_main_ajax.gemini_ready === false);
                            var generateTitle = geminiReady
                                ? ((smg_main_ajax.i18n && smg_main_ajax.i18n.generateWithAI) || 'Generate with AI')
                                : ((smg_main_ajax.i18n && smg_main_ajax.i18n.geminiRequiredForGeneration) || 'Connect Gemini to use AI generation.');
                            var generateAttrs = geminiReady ? '' : ' disabled aria-disabled="true"';
                            var editTitle = (smg_main_ajax.i18n && smg_main_ajax.i18n.editManually) || 'Edit manually';
                            var iconAlt = (smg_main_ajax.i18n && smg_main_ajax.i18n.icon) || '';
                            var titleCell = editUrl
                                ? `<a href="${escapeAttr(editUrl)}">${post.title}</a>`
                                : post.title;
                            var editControl = `<button type="button" class="button icon ${editClass} smg-action-button-neutral" title="${escapeAttr(editTitle)}" data-id="${post.id}" data-title="${titleAttr}" data-post-type="${escapeAttr(postType)}" data-archive-type="${escapeAttr(archiveType)}" data-uid="${escapeAttr(uid)}"><span class="dashicons dashicons-edit"></span></button>`;
                             
                        var row = `<tr data-id="${post.id}" data-uid="${escapeAttr(uid)}" data-item-type="${escapeAttr(itemType)}" data-post-type="${escapeAttr(postType)}" data-archive-type="${escapeAttr(archiveType)}" data-taxonomy="${escapeAttr(taxonomy)}" data-title="${titleAttr}">
                                <th class="check-column"><input type="checkbox" name="post[]" value="${post.id}" data-item-type="${escapeAttr(itemType)}" data-post-type="${escapeAttr(postType)}" data-archive-type="${escapeAttr(archiveType)}" data-uid="${escapeAttr(uid)}"></th>
                                <td>${post.id}</td>
                                <td>${titleCell}</td>
                                <td>${progressBar}</td>
                                <td class="smg-actions-cell">
                                    <div class="smg-row-actions"><button type="button" class="smg-action-button-gradient smg-generate-button" title="${escapeAttr(generateTitle)}"${generateAttrs} data-id="${post.id}" data-item-type="${escapeAttr(itemType)}" data-archive-type="${escapeAttr(archiveType)}" data-uid="${escapeAttr(uid)}">
                                        <img src="${smg_main_ajax.icon_urls.icon_white}" alt="${escapeAttr(iconAlt)}" class="smg-action-icon">
                                    </button>
                                    ${editControl}</div>
                                </td>
                            </tr>`;

                            var $newRow = $(row);
                            if (selected.has(String(uid))) $newRow.find('input[type="checkbox"]').prop('checked', true);
                            $postsTableBody.append($newRow);
                        });
                        if (window.smgRenderPagination) {
                            window.smgRenderPagination($('#smg-posts-pagination'), response.data.totalPages, response.data.currentPage, response.data.totalItems);
                        }
                    } else {
                        var noResultsText = searchTerm ? smg_main_ajax.i18n.noPostsFound : smg_main_ajax.i18n.noContentFound;
                        // FIX: Removed inline style, added class
                        $postsTableBody.append('<tr><td colspan="5" class="smg-table-no-results">' + noResultsText + '</td></tr>');
                    }
                    $(document).trigger('smg:posts-loaded');
                } else { 
                    loadFailed();
                }
            },
            error: function(xhr, status) {
                if (status === "abort" || version !== tableRequestVersion) return; 
                loadFailed();
            }
        });
    };

    $(document).ready(function() {
        var $postsTable = $('#smg-posts-table');
        if (!$postsTable.length) return;

        var $postsTableBody = $('#smg-posts-table-body');
        
        // Default to the lowest SEO coverage first so incomplete items are always visible at the top.
        $postsTableBody.data({ currentPage: 1, orderBy: 'coverage', order: 'ASC', postType: 'all' });
        $postsTable.find('th[data-sort-by="coverage"]').addClass('sorted asc');
        
        window.smgLoadPosts();
        
        var searchTimeout;
        $('body').on('keyup', '#smg-metadata-search-input', function() {
            if (queueBusy()) return;
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                if (queueBusy()) return;
                $postsTableBody.data('currentPage', 1);
                window.smgLoadPosts();
            }, 500);
        });

        $('#smg-posts-table').closest('.smg-card').find('.smg-filter-buttons').on('click', '.smg-filter-button', function() { 
            if (queueBusy()) return;
            var $button = $(this); 
            if ($button.hasClass('active')) return; 
            $button.siblings().removeClass('active'); 
            $button.addClass('active'); 
            $postsTableBody.data('postType', $button.data('post-type')); 
            $postsTableBody.data('currentPage', 1); 
            window.smgLoadPosts(); 
        });


        $('#smg-posts-pagination').on('click', 'a.page-numbers', function(e) { e.preventDefault(); if (queueBusy()) return; $postsTableBody.data('currentPage', $(this).data('page')); window.smgLoadPosts(); });
        
        $postsTable.on('click', 'th.sortable a', function(e) { 
            e.preventDefault(); 
            if (queueBusy()) return;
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

        // Never reload on a timer or when the browser regains focus. A refresh
        // replaces the table and could discard selections and per-item errors.
    });

})(jQuery);
