/**
 * @file auto-linking.js
 * @description Manages the Auto-Linking Assistant page, including analysis and link insertion.
 */
(function($) {
    'use strict';

    function html(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function(ch) { return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[ch]; });
    }
    function httpUrl(value) {
        var url = String(value || '');
        return /^https?:\/\//i.test(url) ? html(url) : '#';
    }

    function getLinkI18n() {
        var localized = (window.smg_main_ajax && smg_main_ajax.i18n) ? smg_main_ajax.i18n : {};

        return $.extend({}, {
            analyze: 'Analyze Links',
            analyzingLinks: 'Analyzing...',
            insert: 'Insert',
            inserting: 'Inserting...',
            inserted: 'Inserted',
            retry: 'Retry',
            linkPhrase: 'Link phrase:',
            suggestions: 'Suggestions',
            noLinkOpportunities: 'No suggestions found.',
            customUrlPlaceholder: 'Paste a custom URL (https://...)',
            noPostsFound: 'No posts found.',
            noContentFound: 'No content of this type found.',
            errorLoadingContent: 'Error loading content.',
            loadingContent: 'Loading content...',
            communicationError: 'Communication error.'
        }, localized);
    }

    function loadAutoLinkingPosts() {
        var linkI18n = getLinkI18n();
        var $tableBody = $('#smg-autolinking-table-body');
        if (!$tableBody.length) return;

        var currentPage = $tableBody.data('currentPage') || 1;
        var orderBy = $tableBody.data('orderBy') || 'internal_link_count';
        var order = $tableBody.data('order') || 'ASC';
        var postType = $tableBody.data('postType') || 'all';
        var searchTerm = $('#smg-autolinking-search-input').val() || '';

        // FIX: Replaced inline style with class
        $tableBody.html('<tr><td colspan="5" class="smg-table-loading">' + linkI18n.loadingContent + '</td></tr>');
        $('#smg-autolinking-pagination').empty();

        $.ajax({
            url: smg_main_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'smg_get_posts',
                nonce: smg_main_ajax.nonce,
                paged: currentPage,
                orderBy: orderBy,
                order: order,
                post_type: postType,
                context: 'linking',
                search_term: searchTerm
            },
            success: function(response) {
                if (response.success) {
                    $tableBody.empty();
                    if (response.data.posts.length > 0) {
                        $.each(response.data.posts, function(index, post) {
                            var row = `<tr data-id="${html(post.id)}" class="smg-link-row">
                                <td><a href="${httpUrl(post.link)}" target="_blank" rel="noopener noreferrer"><strong>${html(post.title)}</strong></a></td>
                                <td class="smg-cell-center">${html(post.word_count)} words</td>
                                <td class="smg-cell-center">${html(post.internal_link_count)}</td>
                                <td class="smg-cell-center">${html(post.external_link_count)}</td>
                                <td class="smg-actions-cell">
                                    <button class="button button-primary smg-analyze-links-button" data-id="${html(post.id)}">${html(linkI18n.analyze)}</button>
                                </td>
                            </tr>`;
                            $tableBody.append(row);
                        });
                        if (window.smgRenderPagination) {
                            window.smgRenderPagination($('#smg-autolinking-pagination'), response.data.totalPages, response.data.currentPage, response.data.totalItems);
                        }
                    } else {
                         var noResultsText = searchTerm ? linkI18n.noPostsFound : linkI18n.noContentFound;
                        // FIX: Replaced inline style with class
                        $tableBody.html('<tr><td colspan="5" class="smg-table-no-results">' + noResultsText + '</td></tr>');
                    }
                } else {
                    // FIX: Replaced inline style with class
                    $tableBody.html('<tr><td colspan="5" class="smg-table-no-results smg-error-text">' + linkI18n.errorLoadingContent + '</td></tr>');
                }
            },
            error: function() {
                // FIX: Replaced inline style with class
                $tableBody.html('<tr><td colspan="5" class="smg-table-no-results smg-error-text">' + linkI18n.communicationError + '</td></tr>');
            }
        });
    }

    $(document).ready(function() {
        var $table = $('#smg-autolinking-table');
        if (!$table.length) return;

        var $tableBody = $('#smg-autolinking-table-body');

        $tableBody.data({ currentPage: 1, orderBy: 'internal_link_count', order: 'ASC', postType: 'all' });
        $table.find('th.sortable').removeClass('sorted asc desc');
        $table.find('th[data-sort-by="internal_link_count"]').addClass('sorted asc');

        loadAutoLinkingPosts();

        var searchTimeout;
        $('body').on('keyup', '#smg-autolinking-search-input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                $tableBody.data('currentPage', 1);
                loadAutoLinkingPosts();
            }, 500);
        });

        $table.closest('.smg-card').find('.smg-filter-buttons').on('click', '.smg-filter-button', function() {
            var $button = $(this);
            if ($button.hasClass('active')) return;
            $button.siblings().removeClass('active');
            $button.addClass('active');
            $tableBody.data('postType', $button.data('post-type'));
            $tableBody.data('currentPage', 1);
            loadAutoLinkingPosts();
        });

        $('#smg-autolinking-pagination').on('click', 'a.page-numbers', function(e) {
            e.preventDefault();
            $tableBody.data('currentPage', $(this).data('page'));
            loadAutoLinkingPosts();
        });

        $table.on('click', 'th.sortable a', function(e) {
            e.preventDefault();
            var $th = $(this).closest('th');
            var newOrderBy = $th.data('sort-by');
            if ($tableBody.data('orderBy') === newOrderBy) {
                $tableBody.data('order', $tableBody.data('order') === 'ASC' ? 'DESC' : 'ASC');
            } else {
                $tableBody.data('orderBy', newOrderBy);
                if (newOrderBy === 'internal_link_count' || newOrderBy === 'external_link_count') {
                    $tableBody.data('order', 'ASC');
                } else {
                    $tableBody.data('order', 'ASC');
                }
            }
            $table.find('th.sortable').removeClass('sorted asc desc');
            $th.addClass('sorted').addClass($tableBody.data('order').toLowerCase());
            $tableBody.data('currentPage', 1);
            loadAutoLinkingPosts();
        });

        $tableBody.on('click', '.smg-analyze-links-button', function() {
            var linkI18n = getLinkI18n();
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var postId = $btn.data('id');

            if ($btn.hasClass('is-analyzing')) return;
            $('.smg-suggestions-row').remove();
            $('.smg-analyze-links-button').text(linkI18n.analyze).prop('disabled', false).removeClass('is-analyzing');

            $btn.addClass('is-analyzing').text(linkI18n.analyzingLinks).prop('disabled', true);

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'smg_get_linking_suggestions', nonce: smg_main_ajax.nonce, post_id: postId, mode: $('#smg-linking-mode').val() === 'ai' ? 'ai' : 'local' },
                success: function(response) {
                    var colspanValue = 5;
                    var warningMessage = response && response.data && response.data.warning ? response.data.warning : '';

                    if (response.success) {
                        if (response.data.suggestions.length > 0) {
                            var suggestionsHtml = '';
                            if (warningMessage) {
                                suggestionsHtml += '<p class="smg-warning-text smg-la-warning">' + $('<div>').text(warningMessage).html() + '</p>';
                            }
                            suggestionsHtml += '<ul class="smg-suggestions-list">';
                            $.each(response.data.suggestions, function(i, suggestion) {
                                suggestionsHtml += '<li>';
                                suggestionsHtml += '<div class="smg-suggestion-anchor">' + linkI18n.linkPhrase + ' <strong>"' + html(suggestion.anchor) + '"</strong></div>';
                                suggestionsHtml += '<div class="smg-suggestion-targets"><span>' + linkI18n.suggestions + '</span>';

                                $.each(suggestion.targets, function(j, target) {
                                    var buttonData = `data-original-post-id="${html(postId)}" data-anchor="${html(suggestion.anchor)}"`;
                                    var linkIcon = '';
                                    var itemClass = '';

                                    if (target.type === 'external') {
                                        buttonData += ` data-target-url="${httpUrl(target.link)}"`;
                                        // FIX: Removed inline style, added class
                                        linkIcon = '<span class="dashicons dashicons-external smg-link-icon" title="External Link"></span>';
                                        itemClass = 'smg-target-item--external';
                                    } else {
                                        buttonData += ` data-target-post-id="${html(target.id)}"`;
                                        itemClass = 'smg-target-item--internal';
                                    }

                                    suggestionsHtml += `<div class="smg-target-item ${itemClass}">
                                        <a href="${httpUrl(target.link)}" target="_blank" rel="noopener noreferrer">${linkIcon}${html(target.title)}</a>
                                        <button class="button button-small smg-insert-link-button" ${buttonData}>${html(linkI18n.insert)}</button>
                                    </div>`;
                                });

                                suggestionsHtml += '</div>'; // Cierra .smg-suggestion-targets
                                
                                // --- AÑADIR CAMPO PERSONALIZADO (FIX: Removed inline styles) ---
                                suggestionsHtml += `
                                    <div class="smg-target-item smg-target-item--custom smg-la-custom-item">
                                        <input type="url" class="smg-custom-link-input" placeholder="${html(linkI18n.customUrlPlaceholder)}">
                                        <button class="button button-small smg-insert-custom-link-button" 
                                                data-original-post-id="${html(postId)}" 
                                                data-anchor="${html(suggestion.anchor)}" 
                                                disabled>
                                            ${html(linkI18n.insert)}
                                        </button>
                                    </div>
                                `;
                                // --- FIN ---

                                suggestionsHtml += '</li>';
                            });
                            suggestionsHtml += '</ul>';
                            $row.after(`<tr class="smg-suggestions-row"><td colspan="${colspanValue}">` + suggestionsHtml + '</td></tr>');
                        } else {
                            // FIX: Removed inline style, added class
                            var emptyHtml = '';
                            if (warningMessage) {
                                emptyHtml += '<p class="smg-warning-text smg-la-warning">' + $('<div>').text(warningMessage).html() + '</p>';
                            }
                            emptyHtml += linkI18n.noLinkOpportunities;
                            $row.after(`<tr class="smg-suggestions-row"><td colspan="${colspanValue}" class="smg-table-no-results smg-table-no-results--padded">` + emptyHtml + '</td></tr>');
                        }

                        if (warningMessage) {
                            window.smgShowNotification(warningMessage, 'warn');
                        }
                    } else {
                         window.smgShowNotification('Error: ' + response.data.message, 'error');
                    }
                },
                error: function(jqXHR) {
                    var errorMessage = linkI18n.communicationError;
                    if (jqXHR.responseJSON && jqXHR.responseJSON.data) {
                        if (jqXHR.responseJSON.data.reason === 'quota_exceeded') {
                            errorMessage = 'API Quota Exceeded: ' + jqXHR.responseJSON.data.message;
                            window.smgShowNotification(errorMessage, 'error');
                        } else {
                            errorMessage = 'Error: ' + jqXHR.responseJSON.data.message;
                            window.smgShowNotification(errorMessage, 'error');
                        }
                    } else {
                        window.smgShowNotification(errorMessage, 'error');
                    }
                    // FIX: Moved the line below to the complete() block
                    // $btn.removeClass('is-analyzing').text(smg_main_ajax.i18n.analyze).prop('disabled', false);
                },
                // FIX: Added a complete() block to re-enable the button on success OR error
                complete: function() {
                    $btn.removeClass('is-analyzing').text(linkI18n.analyze).prop('disabled', false);
                }
            });
        });
        
        // --- VALIDAR Y MANEJAR CAMPO PERSONALIZADO ---
        $tableBody.on('input keyup', '.smg-custom-link-input', function() {
            var $input = $(this);
            var $button = $input.next('.smg-insert-custom-link-button');
            var url = $input.val();
            
            if (url.trim() !== '' && (url.trim().startsWith('http://') || url.trim().startsWith('https://'))) {
                $button.prop('disabled', false);
            } else {
                $button.prop('disabled', true);
            }
        });

        $tableBody.on('click', '.smg-insert-custom-link-button', function() {
            var linkI18n = getLinkI18n();
            var $btn = $(this);
            var $input = $btn.prev('.smg-custom-link-input');
            
            var sourcePostId = $btn.data('original-post-id');
            var targetUrl = $input.val();
            var anchor = $btn.data('anchor');

            $btn.text(linkI18n.inserting).prop('disabled', true);
            $input.prop('disabled', true);

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_insert_link',
                    nonce: smg_main_ajax.nonce,
                    source_post_id: sourcePostId,
                    target_post_id: 0,
                    target_url: targetUrl,
                    anchor: anchor
                },
                success: function(response) {
                    if (response.success) {
                        window.smgShowNotification(response.data.message, 'success');
                        // FIX: Removed inline .css(), added class
                        $btn.text(linkI18n.inserted).addClass('is-inserted');
                        
                        var $dataRow = $btn.closest('tr.smg-suggestions-row').prev('tr.smg-link-row');
                        function updateCountInCell($cell) {
                             var currentCount = parseInt($cell.text().trim(), 10);
                             if (!isNaN(currentCount)) {
                                 $cell.text(currentCount + 1);
                             }
                        }
                        updateCountInCell($dataRow.find('td:nth-child(4)'));
                    } else {
                        window.smgShowNotification('Error: ' + response.data.message, 'error');
                        $btn.text(linkI18n.retry).prop('disabled', false);
                        $input.prop('disabled', false);
                    }
                },
                error: function() {
                    window.smgShowNotification(linkI18n.communicationError, 'error');
                    $btn.text(linkI18n.retry).prop('disabled', false);
                    $input.prop('disabled', false);
                }
            });
        });
        // --- FIN ---

        $tableBody.on('click', '.smg-insert-link-button', function() {
            var linkI18n = getLinkI18n();
            var $btn = $(this);
            var sourcePostId = $btn.data('original-post-id');
            var targetPostId = $btn.data('target-post-id') || 0;
            var targetUrl = $btn.data('target-url') || '';
            var anchor = $btn.data('anchor');

            $btn.text(linkI18n.inserting).prop('disabled', true);

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_insert_link',
                    nonce: smg_main_ajax.nonce,
                    source_post_id: sourcePostId,
                    target_post_id: targetPostId,
                    target_url: targetUrl,
                    anchor: anchor
                },
                success: function(response) {
                    if (response.success) {
                        window.smgShowNotification(response.data.message, 'success');
                        // FIX: Removed inline .css(), added class
                        $btn.text(linkI18n.inserted).addClass('is-inserted').prop('disabled', true);

                        var $dataRow = $btn.closest('tr.smg-suggestions-row').prev('tr.smg-link-row');
                        function updateCountInCell($cell) {
                             var currentCount = parseInt($cell.text().trim(), 10);
                             if (!isNaN(currentCount)) {
                                 $cell.text(currentCount + 1);
                             }
                        }

                        if (targetUrl) {
                            updateCountInCell($dataRow.find('td:nth-child(4)'));
                        } else {
                             updateCountInCell($dataRow.find('td:nth-child(3)'));
                        }
                    } else {
                        window.smgShowNotification('Error: ' + response.data.message, 'error');
                        $btn.text(linkI18n.retry).prop('disabled', false);
                    }
                },
                error: function() {
                    window.smgShowNotification(linkI18n.communicationError, 'error');
                    $btn.text(linkI18n.retry).prop('disabled', false);
                }
            });
        });
    });

})(jQuery);
