/**
 * @file assistant-linking.js
 * @description Manages the Link Assistant widget in the Content Assistant page
 * and in the post editor metabox.
 */
(function($) {
    'use strict';

    function findAssistantWidget($element) {
        return $element.closest('[data-smg-link-assistant], #smg-link-assistant');
    }

    function getDefaultI18n() {
        return {
            error: 'Error',
            communicationError: 'Communication error.',
            errorLoadingContent: 'Error loading content.',
            editorNotFound: 'Editor not found.',
            analyze: 'Analyze Links',
            analyzingLinks: 'Analyzing...',
            insert: 'Insert',
            inserting: 'Inserting...',
            inserted: 'Inserted',
            retry: 'Retry',
            linkPhrase: 'Link phrase:',
            suggestions: 'Suggestions',
            noLinkOpportunities: 'No suggestions found.',
            linkSuccess: 'Link inserted!',
            linkError: 'Could not insert link. Phrase not found or already linked.',
            customUrlPlaceholder: 'Paste a custom URL (https://...)',
            externalLabel: 'External'
        };
    }

    function isValidHttpUrl(string) {
        try {
            var url = new URL(string);
            return url.protocol === 'http:' || url.protocol === 'https:';
        } catch (error) {
            return false;
        }
    }

    function escapeHtml(value) {
        return $('<div>').text(value === undefined || value === null ? '' : String(value)).html();
    }

    function showNotification(message, type) {
        if (window.smgShowNotification) {
            window.smgShowNotification(message, type);
        }
    }

    function getAjaxData($assistantWidget) {
        var localizedLinkAssistant = typeof window.smg_link_assistant !== 'undefined' ? window.smg_link_assistant : {};
        var localizedMainAjax = typeof window.smg_main_ajax !== 'undefined' ? window.smg_main_ajax : {};
        var mergedI18n = $.extend(
            {},
            getDefaultI18n(),
            localizedMainAjax.i18n || {},
            localizedLinkAssistant.i18n || {}
        );

        return {
            ajax_url: localizedLinkAssistant.ajax_url || localizedMainAjax.ajax_url || window.ajaxurl || '',
            nonce: $assistantWidget.data('nonce') || localizedLinkAssistant.nonce || localizedMainAjax.nonce || '',
            i18n: mergedI18n
        };
    }

    function getEditorContext($assistantWidget) {
        if (typeof tinymce !== 'undefined' && typeof tinymce.triggerSave === 'function') {
            tinymce.triggerSave();
        }

        if (typeof tinymce !== 'undefined') {
            var assistantEditor = tinymce.get('smg-assistant-content');
            if (assistantEditor) {
                return {
                    getContent: function() {
                        return assistantEditor.getContent();
                    },
                    setContent: function(content) {
                        assistantEditor.setContent(content);
                    },
                    getPostId: function() {
                        return window.currentPostId || parseInt($assistantWidget.data('post-id'), 10) || 0;
                    }
                };
            }

            var classicEditor = tinymce.get('content');
            if (classicEditor) {
                return {
                    getContent: function() {
                        return classicEditor.getContent();
                    },
                    setContent: function(content) {
                        classicEditor.setContent(content);
                        $('#content').val(content);
                    },
                    getPostId: function() {
                        return parseInt($assistantWidget.data('post-id'), 10) || 0;
                    }
                };
            }
        }

        if (
            typeof window.wp !== 'undefined' &&
            window.wp.data &&
            window.wp.data.select &&
            window.wp.data.dispatch &&
            window.wp.data.select('core/editor')
        ) {
            return {
                getContent: function() {
                    return window.wp.data.select('core/editor').getEditedPostContent() || '';
                },
                setContent: function(content) {
                    window.wp.data.dispatch('core/editor').editPost({ content: content });
                },
                getPostId: function() {
                    return window.wp.data.select('core/editor').getCurrentPostId() || parseInt($assistantWidget.data('post-id'), 10) || 0;
                }
            };
        }

        if ($('#smg-assistant-content').length) {
            return {
                getContent: function() {
                    return $('#smg-assistant-content').val() || '';
                },
                setContent: function(content) {
                    $('#smg-assistant-content').val(content);
                },
                getPostId: function() {
                    return window.currentPostId || parseInt($assistantWidget.data('post-id'), 10) || 0;
                }
            };
        }

        if ($('#content').length) {
            return {
                getContent: function() {
                    return $('#content').val() || '';
                },
                setContent: function(content) {
                    $('#content').val(content);
                },
                getPostId: function() {
                    return parseInt($assistantWidget.data('post-id'), 10) || 0;
                }
            };
        }

        return null;
    }

    function replaceFirstPlainTextOccurrence(content, anchor, linkHtml) {
        var tokens = content.split(/(<a\b[^>]*>[\s\S]*?<\/a>|<[^>]+>)/i);
        var escapedAnchor = anchor.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        var wordPattern = new RegExp('\\b' + escapedAnchor + '\\b');
        var loosePattern = new RegExp(escapedAnchor);
        var replaced = false;

        tokens = $.map(tokens, function(token) {
            if (typeof token === 'undefined' || token === null) {
                return '';
            }
            return token;
        });

        $.each(tokens, function(index, token) {
            if (replaced || !token || token.charAt(0) === '<') {
                return;
            }

            if (wordPattern.test(token)) {
                tokens[index] = token.replace(wordPattern, linkHtml);
                replaced = true;
                return false;
            }

            if (loosePattern.test(token)) {
                tokens[index] = token.replace(loosePattern, linkHtml);
                replaced = true;
                return false;
            }
        });

        return replaced ? tokens.join('') : content;
    }

    function renderSuggestions($assistantWidget, suggestions, i18n) {
        var $resultsContainer = $assistantWidget.find('.smg-la-results');

        $resultsContainer.empty();

        $.each(suggestions, function(index, suggestion) {
            var anchor = suggestion.anchor;
            var $group = $('<div class="smg-la-group"></div>');
            var $title = $('<div class="smg-la-title"></div>');
            var $list = $('<div class="smg-la-list"></div>');

            $title.text((i18n.linkPhrase || 'Link phrase:') + ' "' + anchor + '"');
            $group.append($title);

            $.each(suggestion.targets, function(targetIndex, target) {
                var itemClass = target.type === 'external' ? 'smg-item smg-item--external' : 'smg-item smg-item--internal';
                var $item = $('<div></div>').addClass(itemClass);
                var $link = $('<a></a>', {
                    href: target.link,
                    target: '_blank',
                    rel: 'noopener noreferrer'
                });
                var $button = $('<button type="button" class="smg-insert-btn smg-insert-suggestion-btn"></button>');

                if (target.type === 'external') {
                    $link.append($('<span class="dashicons dashicons-external smg-link-icon"></span>').attr('title', i18n.externalLabel || 'External'));
                }

                $link.append(document.createTextNode(target.title));
                $button
                    .data('anchor', anchor)
                    .data('url', target.link)
                    .data('isExternal', target.type === 'external')
                    .text(i18n.insert || 'Insert');

                $item.append($link).append($button);
                $list.append($item);
            });

            var $customItem = $('<div class="smg-item smg-target-item--custom smg-la-custom-item"></div>');
            var $customInput = $('<input type="url" class="smg-custom-link-input large-text">').attr('placeholder', i18n.customUrlPlaceholder || 'Paste a custom URL (https://...)');
            var $customButton = $('<button type="button" class="smg-insert-btn smg-insert-custom-link-button" disabled></button>');

            $customButton
                .data('anchor', anchor)
                .data('isExternal', true)
                .text(i18n.insert || 'Insert');

            $customItem.append($customInput).append($customButton);
            $list.append($customItem);

            $group.append($list);
            $resultsContainer.append($group);
        });
    }

    function prependWarning($resultsContainer, message) {
        if (!message) {
            return;
        }

        $resultsContainer.prepend(
            $('<p class="smg-warning-text smg-la-warning"></p>').text(message)
        );
    }

    function analyzeAssistantWidget(button) {
        var $btn = $(button);
        var $assistantWidget = findAssistantWidget($btn);

        if (!$assistantWidget.length || $btn.is(':disabled')) {
            return false;
        }

        var ajaxData = getAjaxData($assistantWidget);
        var i18n = ajaxData.i18n || getDefaultI18n();
        var nonce = ajaxData.nonce || '';
        var $loader = $assistantWidget.find('.smg-la-loader');
        var $resultsContainer = $assistantWidget.find('.smg-la-results');
        var editorContext = getEditorContext($assistantWidget);

        if (!editorContext) {
            showNotification(i18n.editorNotFound || i18n.errorLoadingContent || 'Editor not found.', 'error');
            return false;
        }

        if (!ajaxData.ajax_url || !nonce) {
            showNotification(i18n.communicationError || 'Communication error.', 'error');
            return false;
        }

        $btn.prop('disabled', true).text(i18n.analyzingLinks || i18n.analyzing || 'Analyzing...');
        $loader.show();
        $resultsContainer.empty().hide();

        $.ajax({
            url: ajaxData.ajax_url,
            type: 'POST',
            data: {
                action: 'smg_get_linking_suggestions',
                nonce: nonce,
                post_id: editorContext.getPostId(),
                content: editorContext.getContent(),
                prefer_local: parseInt($assistantWidget.data('prefer-local'), 10) || 0
            },
            success: function(response) {
                var warningMessage = response && response.data && response.data.warning ? response.data.warning : '';

                if (response && response.success) {
                    if (response.data && response.data.suggestions && response.data.suggestions.length > 0) {
                        renderSuggestions($assistantWidget, response.data.suggestions, i18n);
                        prependWarning($resultsContainer, warningMessage);
                    } else {
                        var emptyHtml = '';
                        if (warningMessage) {
                            emptyHtml += '<p class="smg-warning-text smg-la-warning">' + escapeHtml(warningMessage) + '</p>';
                        }
                        emptyHtml += '<p class="smg-la-no-results">' + escapeHtml(i18n.noLinkOpportunities || 'No suggestions found.') + '</p>';
                        $resultsContainer.html(emptyHtml);
                    }
                } else {
                    var message = response && response.data && response.data.message ? response.data.message : (i18n.error || 'Error');
                    showNotification(message, 'error');
                    $resultsContainer.html('<p class="smg-error-text smg-la-no-results">' + escapeHtml(message) + '</p>');
                }
            },
            error: function(jqXHR) {
                var message = i18n.communicationError || 'Communication error.';
                if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
                    message = jqXHR.responseJSON.data.message;
                }
                showNotification(message, 'error');
                $resultsContainer.html('<p class="smg-error-text smg-la-no-results">' + escapeHtml(message) + '</p>');
            },
            complete: function() {
                $btn.prop('disabled', false).text(i18n.analyze || 'Analyze Links');
                $loader.hide();
                $resultsContainer.show();
            }
        });

        return false;
    }

    window.smgAnalyzeLinkAssistant = function(button) {
        return analyzeAssistantWidget(button);
    };

    $(document).on('click', '.smg-la-analyze', function(e) {
        e.preventDefault();
        analyzeAssistantWidget(this);
    });

    $(document).on('input keyup', '.smg-custom-link-input', function() {
        var $input = $(this);
        var $button = $input.next('.smg-insert-custom-link-button');

        $button.prop('disabled', !isValidHttpUrl(($input.val() || '').trim()));
    });

    $(document).on('click', '.smg-insert-suggestion-btn, .smg-insert-custom-link-button', function() {
        var $btn = $(this);
        var $assistantWidget = findAssistantWidget($btn);
        var ajaxData = getAjaxData($assistantWidget);
        var i18n = ajaxData.i18n || getDefaultI18n();
        var editorContext = getEditorContext($assistantWidget);

        if (!editorContext) {
            showNotification(i18n.editorNotFound || i18n.errorLoadingContent || 'Editor not found.', 'error');
            return;
        }

        var anchor = $btn.data('anchor');
        var url = $btn.hasClass('smg-insert-custom-link-button')
            ? ($btn.prev('.smg-custom-link-input').val() || '').trim()
            : ($btn.data('url') || '');

        if (!isValidHttpUrl(url)) {
            showNotification(i18n.linkError || 'Could not insert link. Phrase not found or already linked.', 'error');
            $btn.text(i18n.retry || 'Retry').prop('disabled', false);
            return;
        }

        var isExternal = !!$btn.data('isExternal');
        var rel = isExternal ? ' rel="noopener noreferrer nofollow"' : '';
        var content = editorContext.getContent();
        var linkHtml = '<a href="' + url + '"' + rel + '>' + anchor + '</a>';
        var newContent;

        $btn.text(i18n.inserting || 'Inserting...').prop('disabled', true);
        newContent = replaceFirstPlainTextOccurrence(content, anchor, linkHtml);

        if (newContent === content) {
            showNotification(i18n.linkError || 'Could not insert link. Phrase not found or already linked.', 'error');
            $btn.text(i18n.retry || 'Retry').prop('disabled', false);
            return;
        }

        editorContext.setContent(newContent);
        showNotification(i18n.linkSuccess || 'Link inserted!', 'success');

        $btn
            .closest('.smg-la-list')
            .find('.smg-insert-btn')
            .text(i18n.inserted || 'Inserted')
            .prop('disabled', true);

        if (window.runAssistantAnalysis) {
            window.runAssistantAnalysis();
        }
    });
})(jQuery);
