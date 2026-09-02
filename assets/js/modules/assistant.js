/**
 * @file assistant.js
 * @description Manages all functionality of the unified Content Assistant page,
 * including the real-time SEO analyzer and AI content tools.
 */
(function($) {
    'use strict';

    // Array to hold multiple generated schema graphs
    let schemaGraphs = [];

    /**
     * Convert dynamic values to strings before placing them in the admin DOM.
     * jQuery's text/attr APIs are used below so response data never becomes HTML.
     */
    function smgStringValue(value) {
        return value === null || typeof value === 'undefined' ? '' : String(value);
    }

    function smgEscapeHtml(value) {
        return $('<div>').text(smgStringValue(value)).html();
    }

    function smgSetSafeImage($container, imageUrl, className, altText) {
        var url = smgStringValue(imageUrl);
        $container.empty();

        if (!url) {
            return;
        }

        var $image = $('<img>');
        $image.attr('src', url);

        if (className) {
            $image.addClass(className);
        }

        if (typeof altText !== 'undefined') {
            $image.attr('alt', smgStringValue(altText));
        }

        $container.append($image);
    }

    function smgSetTableMessage($tableBody, message, className) {
        var $cell = $('<td>')
            .attr('colspan', 3)
            .addClass(className)
            .text(smgStringValue(message));

        $tableBody.empty().append($('<tr>').append($cell));
    }

    // =========================================================================
    // SEO ANALYZER LOGIC
    // =========================================================================
    let contentEditor = null;
    let analysisTimeout;

    // --- Estas funciones se quedan por si las re-activamos, pero no se llaman ---
    function checkParagraphLength(contentHTML) {
        const $content = $('<div>').html(contentHTML);
        let longParagraphs = 0;
        $content.find('p').each(function() {
            const paragraphText = $(this).text();
            const wordCount = paragraphText.trim().split(/\s+/).filter(Boolean).length;
            if (wordCount > 150) {
                longParagraphs++;
            }
        });
        updateChecklistItem('#check-paragraph-length', longParagraphs === 0);
    }

    function checkSentenceLength(contentText) {
        const sentences = contentText.match(/[^.!?]+[.!?]+/g) || [];
        if (sentences.length === 0) {
            updateChecklistItem('#check-sentence-length', true);
            return;
        }
        let longSentences = 0;
        sentences.forEach(sentence => {
            const wordCount = sentence.trim().split(/\s+/).filter(Boolean).length;
            if (wordCount > 20) {
                longSentences++;
            }
        });
        const percentage = (longSentences / sentences.length) * 100;
        updateChecklistItem('#check-sentence-length', percentage <= 25);
    }

    function checkPassiveVoice(contentText) {
        // Patrones de voz pasiva en español: (ser/estar conjugado) + (participio)
        const passivePatterns = [
            /\b(es|son|fue|fueron|ha sido|han sido|será|serán)\s+\w+d[oa](s)?\b/gi,
            /\b(está|están)\s+siendo\s+\w+d[oa](s)?\b/gi
        ];
        const sentences = contentText.match(/[^.!?]+[.!?]+/g) || [];
        if (sentences.length === 0) {
            updateChecklistItem('#check-passive-voice', true);
            return;
        }
        let passiveSentences = 0;
        sentences.forEach(sentence => {
            for (const pattern of passivePatterns) {
                if (pattern.test(sentence)) {
                    passiveSentences++;
                    break; // Contar la oración solo una vez
                }
            }
        });
        const percentage = (passiveSentences / sentences.length) * 100;
        updateChecklistItem('#check-passive-voice', percentage <= 10);
    }
    // --- Fin funciones de legibilidad ---


    function attachEditorListener() {
        if (contentEditor) {
            contentEditor.on('keyup NodeChange', function() {
                clearTimeout(analysisTimeout);
                analysisTimeout = setTimeout(runAssistantAnalysis, 300);
            });
        }
    }

    function initializeAnalyzer(retries = 10) {
        if (typeof tinymce !== 'undefined' && tinymce.get('smg-assistant-content')) {
            contentEditor = tinymce.get('smg-assistant-content');
            attachEditorListener();
            runAssistantAnalysis();
        } else if (retries > 0) {
            setTimeout(() => initializeAnalyzer(retries - 1), 500);
        }
    }

    function updateChecklistItem(selector, isValid) {
        const $item = $(selector);
        if (isValid) {
            $item.removeClass('invalid').addClass('valid');
        } else {
            $item.removeClass('valid').addClass('invalid');
        }
    }

    function updateWordCount(contentText) {
        const wordCount = contentText.trim().split(/\s+/).filter(Boolean).length;
        const target = 300;
        const $counter = $('#smg-assistant-word-count');
        const $successMessage = $('#smg-word-count-success');
        const wordLabel = wordCount === 1
            ? ((smg_main_ajax.i18n && smg_main_ajax.i18n.word) || 'word')
            : ((smg_main_ajax.i18n && smg_main_ajax.i18n.words) || 'words');

        $counter.text(wordCount + ' ' + wordLabel);

        if (wordCount >= target) {
            $successMessage.text(smg_main_ajax.i18n.wordCountSuccess).show();
        } else {
            $successMessage.hide();
        }
    }

    function checkContentLength(contentText) {
        const wordCount = contentText.trim().split(/\s+/).filter(Boolean).length;
        updateChecklistItem('#check-content-length', wordCount >= 300);
    }

    function checkInternalLinks(contentHTML) {
        const siteUrl = smg_main_ajax.site_url.replace(/https?:\/\//, '');
        const internalLinkPattern = new RegExp('href=[\'"](https?:\/\/' + siteUrl + '|/)[^\'"]+[\'"]', 'g');
        updateChecklistItem('#check-internal-links', internalLinkPattern.test(contentHTML));
    }

    function checkExternalLinks(contentHTML) {
        const siteUrl = smg_main_ajax.site_url.replace(/https?:\/\//, '');
        const $content = $('<div>').html(contentHTML);
        let hasExternalLink = false;
        $content.find('a[href]').each(function() {
            const href = $(this).attr('href');
            if (href && (href.startsWith('http')) && !href.includes(siteUrl)) {
                hasExternalLink = true;
                return false;
            }
        });
        updateChecklistItem('#check-external-links', hasExternalLink);
    }

    function checkSubheadingDistribution(contentHTML) {
        const sections = contentHTML.split(/<h[2-6][^>]*>/i);
        let isTooLong = false;
        if (sections.length <= 1 && contentHTML.length > 0) {
            const wordCount = contentHTML.replace(/<\/?[^>]+(>|$)/g, "").trim().split(/\s+/).filter(Boolean).length;
            if (wordCount > 300) isTooLong = true;
        } else {
            for (let i = 1; i < sections.length; i++) {
                const sectionText = sections[i].replace(/<\/?[^>]+(>|$)/g, "");
                const wordCount = sectionText.trim().split(/\s+/).filter(Boolean).length;
                if (wordCount > 300) {
                    isTooLong = true;
                    break;
                }
            }
        }
        updateChecklistItem('#check-subheading-dist', !isTooLong);
    }

    function checkTitleContentCoherence(title, contentText) {
        // Usar stopwords globales
        const stopwords = (smg_main_ajax && smg_main_ajax.stopwords)
            ? smg_main_ajax.stopwords
            : ['a', 'un', 'una', 'el', 'la', 'los', 'las', 'de', 'del', 'en', 'y', 'o', 'con', 'por', 'para', 'su', 'sus', 'que', 'se', 'es', 'no', 'al', 'lo', 'como', 'más', 'pero', 'le', 'ya', 'este', 'esta', 'estos', 'estas', 'and', 'the', 'is', 'in', 'of', 'to', 'for', 'on', 'with', 'an', 'at', 'it', 'my', 'me', 'what', 'who', 'when', 'where', 'why', 'how', 'are', 'was']; // Fallback

        if (!title.trim() || !contentText.trim()) {
            updateChecklistItem('#check-title-content-coherence', false);
            return;
        }

        const titleWords = title.toLowerCase().split(/\s+/)
            .map(word => word.replace(/[^\w]/g, ''))
            .filter(word => word.length > 2 && !stopwords.includes(word));

        if (titleWords.length === 0) {
            updateChecklistItem('#check-title-content-coherence', true);
            return;
        }

        const contentLower = contentText.toLowerCase();
        let matches = 0;
        titleWords.forEach(word => {
            if (contentLower.includes(word)) {
                matches++;
            }
        });

        const matchRatio = matches / titleWords.length;
        updateChecklistItem('#check-title-content-coherence', matchRatio >= 0.5); // Umbral en 50%
    }

    window.runAssistantAnalysis = function() {
        const $focusKeywordInput = $('#smg_focus_keyword');
        const keyword = $focusKeywordInput.val().trim().toLowerCase();
        const titleText = $('#smg-assistant-title').val();
        const editorContentHTML = contentEditor ? contentEditor.getContent() : '';
        const editorContentText = contentEditor ? contentEditor.getContent({ format: 'text' }) : '';

        updateWordCount(editorContentText);
        checkContentLength(editorContentText);
        checkInternalLinks(editorContentHTML);

        // --- LLAMADAS DE LEGIBILIDAD ELIMINADAS ---
        // checkParagraphLength(editorContentHTML);
        // checkSentenceLength(editorContentText);
        // checkPassiveVoice(editorContentText);

        checkExternalLinks(editorContentHTML);
        checkSubheadingDistribution(editorContentHTML);
        checkTitleContentCoherence(titleText, editorContentText);


        if (!keyword) {
            $('#check-title, #check-content-start, #check-headings').removeClass('valid invalid');
            return;
        }

        checkPresence(keyword, titleText, '#check-title');
        checkFirstParagraph(keyword, editorContentText, '#check-content-start');
        checkHeadings(keyword, editorContentHTML, '#check-headings');
    };

    function checkFirstParagraph(keyword, contentText, targetId) {
        // Aumentar el rango de búsqueda a los primeros 300 caracteres
        const firstPart = contentText.trim().substring(0, 300);
        checkPresence(keyword, firstPart, targetId);
    }

    function checkHeadings(keyword, contentHTML, targetId) {
        const $content = $('<div>').html(contentHTML);
        let found = false;

        const keywords = keyword.toLowerCase().split(/[\s-]+/); // Divide por espacio o guion

        $content.find('h2, h3, h4, h5, h6').each(function() {
            const headingText = $(this).text().toLowerCase();

            // --- INICIO DE la MODIFICACIÓN: Chequeo flexible ---
            // 1. Chequear si la frase exacta está
            if (headingText.includes(keyword)) {
                found = true;
                return false; // Salir del bucle .each()
            }

            // 2. Si no, chequear si TODAS las palabras individuales están
            let allWordsFound = true;
            for (const word of keywords) {
                if (word.length > 1 && !headingText.includes(word)) {
                    allWordsFound = false;
                    break;
                }
            }

            if (allWordsFound && keywords.length > 0) {
                found = true;
                return false; // Salir del bucle .each()
            }
            // --- FIN DE la MODIFICACIÓN ---
        });
        updateChecklistItem(targetId, found);
    }

    function checkPresence(keyword, text, targetId) {
        const $target = $(targetId);
        if (!text || !keyword) {
            $target.removeClass('valid').addClass('invalid');
            return;
        }

        const textToCheck = text.toLowerCase();

        // --- INICIO DE LA MODIFICACIÓN: Chequeo flexible ---
        // Dividir la palabra clave en palabras individuales
        const keywords = keyword.toLowerCase().split(/[\s-]+/); // Divide por espacio o guion
        let allWordsFound = true;

        // Verificar si TODAS las palabras de la keyword están en el texto
        for (const word of keywords) {
            if (word.length > 1 && !textToCheck.includes(word)) { // Ignorar palabras muy cortas
                allWordsFound = false;
                break;
            }
        }

        // Damos por bueno si la frase exacta está, O si todas las palabras individuales están
        updateChecklistItem(targetId, textToCheck.includes(keyword) || allWordsFound);
        // --- FIN DE LA MODIFICACIÓN ---
    }

    window.updateImageFeedback = function(width) {
        var $feedback = $('#smg-assistant-image-feedback');
        var $checklist = $('#smg-image-checklist');
        var $checkItem = $('#check-image-size');

        if (width === 0) {
            $feedback.text('').hide();
            $checklist.hide();
            $checkItem.removeClass('valid invalid');
            return;
        }

        $checklist.show();
        var targetWidth = 1200;

        if (width >= targetWidth) {
            $feedback.text(smg_main_ajax.i18n.imageFeedbackGood).addClass('smg-success-text').removeClass('smg-warning-text').show();
            $checkItem.removeClass('invalid').addClass('valid');
        } else {
            var message = smg_main_ajax.i18n.imageFeedbackWarn.replace('{width}', width);
            $feedback.text(message).addClass('smg-warning-text').removeClass('smg-success-text').show();
            $checkItem.removeClass('valid').addClass('invalid');
        }
    };

    function getAssistantLinkContent() {
        var editor = contentEditor || ((typeof tinymce !== 'undefined') ? tinymce.get('smg-assistant-content') : null);
        if (editor && typeof editor.getContent === 'function' && !(typeof editor.isHidden === 'function' && editor.isHidden())) {
            return editor.getContent();
        }

        return $('#smg-assistant-content').val() || '';
    }

    function setAssistantLinkContent(content) {
        if (contentEditor && typeof contentEditor.setContent === 'function') {
            contentEditor.setContent(content);
            return;
        }

        if (typeof tinymce !== 'undefined' && tinymce.get('smg-assistant-content')) {
            tinymce.get('smg-assistant-content').setContent(content);
            return;
        }

        $('#smg-assistant-content').val(content);
    }

    function replaceFirstAssistantPlainTextOccurrence(content, anchor, linkHtml) {
        var tokens = String(content || '').split(/(<a\b[^>]*>[\s\S]*?<\/a>|<[^>]+>)/i);
        var escapedAnchor = String(anchor || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        var wordPattern = new RegExp('\\b' + escapedAnchor + '\\b');
        var loosePattern = new RegExp(escapedAnchor);
        var replaced = false;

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

    function isValidAssistantHttpUrl(url) {
        try {
            var parsedUrl = new URL(url);
            return parsedUrl.protocol === 'http:' || parsedUrl.protocol === 'https:';
        } catch (error) {
            return false;
        }
    }

    function renderAssistantLinkSuggestions($widget, suggestions, warningMessage) {
        var $results = $widget.find('.smg-la-results');

        $results.empty();

        if (warningMessage) {
            $results.append(
                $('<p class="smg-warning-text smg-la-warning"></p>').text(warningMessage)
            );
        }

        if (!suggestions || !suggestions.length) {
            $results.append(
                $('<p class="smg-la-no-results"></p>').text(smg_main_ajax.i18n.noLinkOpportunities || 'No suggestions found.')
            );
            return;
        }

        $.each(suggestions, function(index, suggestion) {
            var anchor = suggestion.anchor || '';
            var $group = $('<div class="smg-la-group"></div>');
            var $title = $('<div class="smg-la-title"></div>').text((smg_main_ajax.i18n.linkPhrase || 'Link phrase:') + ' "' + anchor + '"');
            var $list = $('<div class="smg-la-list"></div>');

            $group.append($title);

            $.each(suggestion.targets || [], function(targetIndex, target) {
                var isExternal = target.type === 'external';
                var itemClass = isExternal ? 'smg-item smg-item--external' : 'smg-item smg-item--internal';
                var $item = $('<div></div>').addClass(itemClass);
                var $link = $('<a></a>', {
                    href: target.link || '#',
                    target: '_blank',
                    rel: 'noopener noreferrer'
                });
                var $button = $('<button type="button" class="smg-insert-btn smg-insert-suggestion-btn"></button>');

                if (isExternal) {
                    $link.append(
                        $('<span class="dashicons dashicons-external smg-link-icon"></span>').attr('title', smg_main_ajax.i18n.externalLabel || 'External')
                    );
                }

                $link.append(document.createTextNode(target.title || target.link || ''));

                $button
                    .attr('data-anchor', anchor)
                    .attr('data-url', target.link || '')
                    .attr('data-is-external', isExternal ? '1' : '0')
                    .text(smg_main_ajax.i18n.insert || 'Insert');

                $item.append($link).append($button);
                $list.append($item);
            });

            var $customItem = $('<div class="smg-item smg-target-item--custom smg-la-custom-item"></div>');
            var $customInput = $('<input type="url" class="smg-custom-link-input large-text">').attr('placeholder', smg_main_ajax.i18n.customUrlPlaceholder || 'Paste a custom URL (https://...)');
            var $customButton = $('<button type="button" class="smg-insert-btn smg-insert-custom-link-button" disabled></button>')
                .attr('data-anchor', anchor)
                .attr('data-is-external', '1')
                .text(smg_main_ajax.i18n.insert || 'Insert');

            $customItem.append($customInput).append($customButton);
            $list.append($customItem);

            $group.append($list);
            $results.append($group);
        });
    }

    // =========================================================================
    // DOCUMENT READY INITIALIZATION
    // =========================================================================
    $(document).ready(function() {
        var $assistantPage = $('#smg-assistant-main-card');
        if (!$assistantPage.length) return;

        var $step1Controls = $('#smg-step-1-controls');
        var $step2Fields = $('#smg-step-2-fields');
        var $optimizeButton = $('#smg-assistant-optimize-button');
        var $table = $('#smg-posts-table-assistant');
        var $tableBody = $('#smg-posts-table-body-assistant');
        var $pagination = $('#smg-posts-pagination-assistant');
        var $searchInput = $('#smg-assistant-search-input');

        var $imagePreviewWrapper = $('#smg-assistant-image-preview-wrapper');
        var $imagePreview = $('#smg-assistant-image-preview');
        var $selectImageButton = $('#smg-assistant-select-image');
        var $removeImageButton = $('#smg-assistant-remove-image');
        var $imageIdInput = $('#smg-assistant-image-id');

        var mediaFrame;
        var originalContent = '';
        var initialPostId = parseInt($assistantPage.data('initial-post-id') || 0, 10) || 0;
        var currentGutenbergBlockMap = null;
        var initialBlockMapText = $('#smg-initial-gutenberg-block-map').text();
        if (initialBlockMapText) {
            try {
                currentGutenbergBlockMap = JSON.parse(initialBlockMapText);
            } catch (ignore) {
                currentGutenbergBlockMap = null;
            }
        }
        window.currentPostId = initialPostId || parseInt((smg_main_ajax && smg_main_ajax.load_post_id) || 0, 10) || 0;
        window.currentPostStatus = '';

        function setCurrentPostContext(postId, postStatus) {
            window.currentPostId = parseInt(postId, 10) || 0;
            window.currentPostStatus = postStatus || window.currentPostStatus || '';
        }

        function getCurrentPostId() {
            return parseInt(window.currentPostId, 10) || 0;
        }

        function getSerializedGutenbergBlockMap() {
            return currentGutenbergBlockMap ? JSON.stringify(currentGutenbergBlockMap) : '';
        }

        function setLoadedAssistantContent(content, blockMap) {
            var nextContent = content || '';
            var $textarea = $('#smg-assistant-content');

            currentGutenbergBlockMap = blockMap && typeof blockMap === 'object' ? blockMap : null;

            // Always update the textarea first. When TinyMCE initializes later,
            // WordPress has the selected post content available instead of the
            // empty editor value rendered before the Site Health redirect.
            $textarea.val(nextContent).trigger('input').trigger('change');

            var attempts = 0;
            var maxAttempts = 40;

            function applyToTinyMce() {
                var editor = (typeof tinymce !== 'undefined') ? tinymce.get('smg-assistant-content') : null;

                if (editor) {
                    var applyContent = function() {
                        editor.setContent(nextContent);
                        contentEditor = editor;
                        window.runAssistantAnalysis();
                    };

                    var editorReady = !!editor.initialized || (typeof editor.getBody === 'function' && !!editor.getBody());
                    if (editorReady) {
                        applyContent();
                    } else if (typeof editor.once === 'function') {
                        editor.once('init', applyContent);
                    } else {
                        editor.on('init', applyContent);
                    }
                    return;
                }

                attempts++;
                if (attempts < maxAttempts) {
                    window.setTimeout(applyToTinyMce, 250);
                }
            }

            applyToTinyMce();
        }

        function getReviewSaveButtonText() {
            return getCurrentPostId() > 0
                ? (smg_main_ajax.i18n.updatePost || 'Update Post')
                : smg_main_ajax.i18n.saveAsDraft;
        }

        function extractAjaxErrorMessage(jqXHR, fallbackMessage) {
            if (window.SMGAIOperations && typeof window.SMGAIOperations.getErrorMessage === 'function') {
                return window.SMGAIOperations.getErrorMessage(jqXHR, null, fallbackMessage);
            }
            if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
                return jqXHR.responseJSON.data.message;
            }

            if (jqXHR && jqXHR.responseText) {
                try {
                    var parsed = JSON.parse(jqXHR.responseText);
                    if (parsed && parsed.data && parsed.data.message) {
                        return parsed.data.message;
                    }
                } catch (e) {}
            }

            return fallbackMessage;
        }

        function isRateLimitMessage(message) {
            var normalizedMessage = String(message || '').toLowerCase();

            return normalizedMessage.includes('rate limit') ||
                normalizedMessage.includes('requests per minute') ||
                normalizedMessage.includes('rpm') ||
                normalizedMessage.includes('quota') ||
                normalizedMessage.includes('resource_exhausted') ||
                normalizedMessage.includes('too many requests') ||
                normalizedMessage.includes('429');
        }

        function resetAssistantActionButton($btn, $icon, defaultIconClass) {
            $btn.prop('disabled', false);
            $icon.removeClass('smg-spin dashicons-clock dashicons-yes-alt').addClass(defaultIconClass);
        }

        function handleAssistantRateLimit($btn, $icon, defaultIconClass, message) {
            window.smgShowNotification(
                message || 'Rate limit reached. Please wait a few seconds and try again.',
                'warn'
            );
            resetAssistantActionButton($btn, $icon, defaultIconClass);
        }

        var tableState = {
            currentPage: 1,
            orderBy: 'title',
            order: 'ASC',
            searchTerm: '',
            postType: 'all',
            postStatus: 'all'
        };

        $assistantPage.on('click', '.smg-la-analyze', function(e) {
            var $btn = $(this);
            var $widget = $btn.closest('#smg-link-assistant');
            var $loader = $widget.find('.smg-la-loader');
            var $results = $widget.find('.smg-la-results');
            var content = getAssistantLinkContent();
            var currentAssistantPostId = getCurrentPostId() || parseInt($widget.data('post-id'), 10) || 0;
            var requestData;

            e.preventDefault();
            e.stopImmediatePropagation();

            if (!$widget.length || $btn.is(':disabled')) {
                return false;
            }

            if (!currentAssistantPostId && !String(content || '').trim()) {
                window.smgShowNotification(smg_main_ajax.i18n.errorLoadingContent || 'Error loading content.', 'error');
                return false;
            }

            requestData = {
                action: 'smg_get_linking_suggestions',
                nonce: smg_main_ajax.nonce,
                post_id: currentAssistantPostId
            };

            // Match Auto-Linking behavior when a saved post is loaded.
            // Only fall back to live editor content for brand new drafts.
            if (!currentAssistantPostId) {
                requestData.content = content;
            }

            $btn.prop('disabled', true).text(smg_main_ajax.i18n.analyzingLinks || 'Analyzing...');
            $loader.show();
            $results.empty().hide();

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: requestData,
                success: function(response) {
                    if (response && response.success) {
                        renderAssistantLinkSuggestions($widget, response.data && response.data.suggestions ? response.data.suggestions : [], response.data && response.data.warning ? response.data.warning : '');
                    } else {
                        var message = response && response.data && response.data.message ? response.data.message : (smg_main_ajax.i18n.error || 'Error');
                        window.smgShowNotification(message, 'error');
                        $results.html('<p class="smg-error-text smg-la-no-results">' + $('<div>').text(message).html() + '</p>');
                    }
                },
                error: function(jqXHR) {
                    var message = smg_main_ajax.i18n.communicationError || 'Communication error.';
                    if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
                        message = jqXHR.responseJSON.data.message;
                    }
                    window.smgShowNotification(message, 'error');
                    $results.html('<p class="smg-error-text smg-la-no-results">' + $('<div>').text(message).html() + '</p>');
                },
                complete: function() {
                    $btn.prop('disabled', false).text(smg_main_ajax.i18n.analyze || 'Analyze Links');
                    $loader.hide();
                    $results.show();
                }
            });

            return false;
        });

        $assistantPage.on('input keyup', '.smg-custom-link-input', function() {
            var $input = $(this);
            var $button = $input.next('.smg-insert-custom-link-button');

            $button.prop('disabled', !isValidAssistantHttpUrl(($input.val() || '').trim()));
        });

        $assistantPage.on('click', '.smg-insert-suggestion-btn, .smg-insert-custom-link-button', function(e) {
            var $btn = $(this);
            var anchor = $btn.attr('data-anchor') || '';
            var url = $btn.hasClass('smg-insert-custom-link-button')
                ? (($btn.prev('.smg-custom-link-input').val() || '').trim())
                : ($btn.attr('data-url') || '');
            var isExternal = $btn.attr('data-is-external') === '1';
            var content = getAssistantLinkContent();
            var rel = isExternal ? ' rel="noopener noreferrer nofollow"' : '';
            var linkHtml = '<a href="' + url + '"' + rel + '>' + anchor + '</a>';
            var updatedContent;

            e.preventDefault();
            e.stopImmediatePropagation();

            if (!isValidAssistantHttpUrl(url)) {
                window.smgShowNotification(smg_main_ajax.i18n.linkError || 'Could not insert link. Phrase not found or already linked.', 'error');
                $btn.text(smg_main_ajax.i18n.retry || 'Retry').prop('disabled', false);
                return false;
            }

            updatedContent = replaceFirstAssistantPlainTextOccurrence(content, anchor, linkHtml);

            if (updatedContent === content) {
                window.smgShowNotification(smg_main_ajax.i18n.linkError || 'Could not insert link. Phrase not found or already linked.', 'error');
                $btn.text(smg_main_ajax.i18n.retry || 'Retry').prop('disabled', false);
                return false;
            }

            setAssistantLinkContent(updatedContent);
            window.smgShowNotification(smg_main_ajax.i18n.linkSuccess || 'Link inserted!', 'success');

            $btn.closest('.smg-la-list').find('.smg-insert-btn').text(smg_main_ajax.i18n.inserted || 'Inserted').prop('disabled', true);

            if (window.runAssistantAnalysis) {
                window.runAssistantAnalysis();
            }

            return false;
        });

        function updateCharProgressBar($field) {
            var length = $field.val().length;
            var min = parseInt($field.data('min'), 10);
            var max = parseInt($field.data('max'), 10);
            var $progressBar = $field.next('.smg-char-progress').find('.smg-char-progress-bar');

            var status = 'bad';
            var progress = 0;

            if (length > max) {
                status = 'bad';
                progress = 100;
            } else if (length >= min) {
                status = 'good';
                progress = (length / max) * 100;
            } else if (length > 0) {
                status = 'warn';
                progress = (length / max) * 100;
            }

            $progressBar.removeClass('good warn bad').addClass(status).css('width', progress + '%');
        }

        function loadPostsForEditing() {
            if (!$tableBody.length) return;

            tableState.searchTerm = $searchInput.val();
            smgSetTableMessage($tableBody, smg_main_ajax.i18n.loadingContent, 'smg-table-loading');
            $pagination.empty();

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_get_posts',
                    nonce: smg_main_ajax.nonce,
                    paged: tableState.currentPage,
                    orderBy: tableState.orderBy,
                    order: tableState.order,
                    search_term: tableState.searchTerm,
                    post_type: tableState.postType,
                    post_status: tableState.postStatus,
                    context: 'assistant'
                },
                success: function(response) {
                    if (response.success && response.data.posts.length > 0) {
                        $tableBody.empty();
                        $.each(response.data.posts, function(index, post) {
                            var postId = parseInt(post.id, 10) || 0;
                            var wordCount = parseInt(post.word_count, 10) || 0;
                            var wordLabel = wordCount === 1
                                ? (smg_main_ajax.i18n.word || 'word')
                                : (smg_main_ajax.i18n.words || 'words');
                            var $row = $('<tr>').attr('data-id', postId);
                            var $link = $('<a>')
                                .attr('href', smgStringValue(post.link))
                                .attr('target', '_blank')
                                .attr('rel', 'noopener noreferrer')
                                .append($('<strong>').text(smgStringValue(post.title)));
                            var $loadButton = $('<button>')
                                .addClass('button button-primary smg-load-post-for-editing')
                                .attr('data-id', postId)
                                .text(smgStringValue(smg_main_ajax.i18n.loadForEditing));

                            $row.append($('<td>').append($link));
                            $row.append($('<td>').append(
                                $('<span>').addClass('smg-table-sub-text').text(wordCount + ' ' + wordLabel)
                            ));
                            $row.append($('<td>').addClass('smg-actions-cell').append($loadButton));
                            $tableBody.append($row);
                        });

                        if (window.smgRenderPagination) {
                            window.smgRenderPagination($pagination, response.data.totalPages, response.data.currentPage, response.data.totalItems);
                        }
                    } else {
                        var noResultsText = tableState.searchTerm ? smg_main_ajax.i18n.noPostsFound : smg_main_ajax.i18n.noContentFound;
                        smgSetTableMessage($tableBody, noResultsText, 'smg-table-no-results');
                    }
                },
                error: function() {
                    smgSetTableMessage($tableBody, smg_main_ajax.i18n.communicationError, 'smg-table-no-results smg-error-text');
                }
            });
        }

        $pagination.on('click', 'a.page-numbers', function(e) {
            e.preventDefault();
            tableState.currentPage = $(this).data('page');
            loadPostsForEditing();
        });

        var searchTimeout;
        $searchInput.on('keyup', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                tableState.currentPage = 1;
                loadPostsForEditing();
            }, 500);
        });

        $('#smg-assistant-toolbar').on('click', '.smg-filter-button[data-post-type]', function() {
            var $button = $(this);
            if ($button.hasClass('active')) return;

            $button.closest('.smg-filter-buttons').find('.smg-filter-button[data-post-type]').removeClass('active');
            $button.addClass('active');

            tableState.postType = $button.data('post-type') || 'all';
            tableState.currentPage = 1;
            loadPostsForEditing();
        });

        $('#smg-assistant-toolbar').on('click', '.smg-filter-button[data-post-status]', function() {
            var $button = $(this);
            if ($button.hasClass('active')) return;

            $button.closest('.smg-filter-buttons').find('.smg-filter-button[data-post-status]').removeClass('active');
            $button.addClass('active');

            tableState.postStatus = $button.data('post-status') || 'all';
            tableState.currentPage = 1;
            loadPostsForEditing();
        });

        $table.on('click', 'th.sortable a', function(e) {
            e.preventDefault();
            var $th = $(this).closest('th');
            var newOrderBy = $th.data('sort-by');
            if (tableState.orderBy === newOrderBy) {
                tableState.order = (tableState.order === 'ASC') ? 'DESC' : 'ASC';
            } else {
                tableState.orderBy = newOrderBy;
                tableState.order = 'ASC';
            }
            $table.find('th.sortable').removeClass('sorted asc desc');
            $th.addClass('sorted').addClass(tableState.order.toLowerCase());
            tableState.currentPage = 1;
            loadPostsForEditing();
        });

        $tableBody.on('click', '.smg-load-post-for-editing', function() {
            var $btn = $(this);
            var postId = $btn.data('id');
            $btn.text(smg_main_ajax.i18n.loading).prop('disabled', true);

            schemaGraphs = [];
            $('#smg-ai-tools-results').empty();

            // --- Resetear botones al cargar post ---
            $('#smg-generate-schema-btn').prop('disabled', false).find('.dashicons').removeClass('dashicons-yes-alt dashicons-clock smg-spin').addClass('dashicons-media-text');
            $('#smg-generate-faq-btn').prop('disabled', false).find('.dashicons').removeClass('dashicons-yes-alt dashicons-clock smg-spin').addClass('dashicons-format-chat');
            // Resetear texto
            var schemaTextNode = $('#smg-generate-schema-btn').contents().filter(function() { return this.nodeType === 3; }).last();
            if (schemaTextNode) schemaTextNode.replaceWith(' Generate Smart Schema');
            var faqTextNode = $('#smg-generate-faq-btn').contents().filter(function() { return this.nodeType === 3; }).last();
            if (faqTextNode) faqTextNode.replaceWith(' Generate FAQs');
            // Ocultar keywords secundarias
            $('#smg-secondary-keywords-container').hide();
            $('#smg-secondary-keywords-list').empty();
            // --- Fin Resetear botones ---


            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'smg_get_full_post_content', nonce: smg_main_ajax.nonce, post_id: postId },
                success: function(response) {
                    if (response.success) {
                        setCurrentPostContext(postId, response.data.post_status);

                        var saveButtonText = getCurrentPostId() > 0
                            ? (smg_main_ajax.i18n.updatePostContinue || 'Update Post & Continue')
                            : (smg_main_ajax.i18n.saveDraftContinue || 'Save as Draft & Continue');
                        $('#smg-assistant-save-button').text(saveButtonText);

                        $('#smg-assistant-title').val(response.data.title);
                        setLoadedAssistantContent(response.data.content, response.data.block_map);

                        if (response.data.image_id) {
                            $imageIdInput.val(response.data.image_id);
                            smgSetSafeImage($imagePreview, response.data.image_url, 'smg-assistant-preview-image', 'Preview');
                            updateImageFeedback(response.data.image_width);
                            $selectImageButton.hide();
                            $removeImageButton.show();
                        } else {
                            $imageIdInput.val('');
                            $imagePreview.empty();
                            updateImageFeedback(0);
                            $selectImageButton.show();
                            $removeImageButton.hide();
                        }

                        $('html, body').animate({ scrollTop: 0 }, 'slow');
                        runAssistantAnalysis();
                    } else {
                        window.smgShowNotification(smg_main_ajax.i18n.error + ': ' + response.data.message, 'error');
                    }
                },
                complete: function() {
                    $btn.text(smg_main_ajax.i18n.loadForEditing).prop('disabled', false);
                }
            });
        });

        $imagePreviewWrapper.on('click', '#smg-assistant-select-image', function(e) {
            e.preventDefault();
            if (mediaFrame) {
                mediaFrame.open();
                return;
            }
            mediaFrame = wp.media({ title: 'Select Featured Image', button: { text: 'Use this image' }, multiple: false, library: { type: 'image' } });
            mediaFrame.on('select', function() {
                var attachment = mediaFrame.state().get('selection').first().toJSON();
                $imageIdInput.val(attachment.id);
                smgSetSafeImage($imagePreview, attachment.sizes.thumbnail.url, 'smg-assistant-preview-image', 'Preview');
                updateImageFeedback(attachment.width);
                $selectImageButton.hide();
                $removeImageButton.show();
            });
            mediaFrame.open();
        });

        $imagePreviewWrapper.on('click', '#smg-assistant-remove-image', function(e) {
            e.preventDefault();
            $imageIdInput.val('');
            $imagePreview.empty();
            updateImageFeedback(0);
            $selectImageButton.show();
            $removeImageButton.hide();
        });

        $optimizeButton.off('click.smgOptimize').on('click.smgOptimize', function(e) {
            e.preventDefault();
            var $card = $assistantPage;
            var title = $('#smg-assistant-title').val();
            var content = getAssistantLinkContent();
            originalContent = content;
            var imageId = $imageIdInput.val();
            var focusKeyword = $('#smg_focus_keyword').val();
            var promptContext = $('#smg_prompt_context').val();

            if (!title.trim()) {
                window.smgShowNotification(smg_main_ajax.i18n.titleRequired || 'Title cannot be empty.', 'error');
                return;
            }

            if (!content.trim()) {
                window.smgShowNotification(smg_main_ajax.i18n.contentRequired || 'Content cannot be empty.', 'error');
                return;
            }

            $card.addClass('is-processing');

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_assistant_optimize_content',
                    nonce: smg_main_ajax.nonce,
                    post_id: getCurrentPostId(),
                    title: title,
                    content: content,
                    block_map: getSerializedGutenbergBlockMap(),
                    image_id: imageId,
                    focus_keyword: focusKeyword,
                    prompt_context: promptContext
                },
                success: function(response) {
                    if (response.success) {
                        var data = response.data;
                        var saveButtonText = getReviewSaveButtonText();
                        var postTitleValue = data.post_title || $('#smg-assistant-title').val();

                        // --- HTML para la Vista Previa de Google ---
                        var imageThumbnailUrl = smgStringValue(data.image_thumbnail_url);
                        var siteDisplay = smgEscapeHtml(smg_main_ajax.site_url.replace(/https?:\/\//, ''));
                        var socialDomain = smgEscapeHtml(smg_main_ajax.site_url.replace(/https?:\/\//, '').replace(/\/$/, ''));
                        var urlSlug = smgEscapeHtml(data.url_slug || '');
                        var seoTitle = smgEscapeHtml(data.seo_title || '');
                        var metaDescription = smgEscapeHtml(data.meta_description || '');
                        var ogTitle = smgEscapeHtml(data.og_title || '');
                        var ogDescription = smgEscapeHtml(data.og_description || '');
                        var imageAltText = smgEscapeHtml(data.image_alt_text || '');
                        var suggestedTags = smgEscapeHtml(Array.isArray(data.suggested_tags) ? data.suggested_tags.join(', ') : '');
                        var safePostTitleValue = smgEscapeHtml(postTitleValue);

                        var googleSnippetHtml = `
                        <div class="smg-snippet-container">
                            <div class="smg-snippet-toggles">
                                <button class="smg-snippet-toggle-btn active" data-view="mobile">${smgEscapeHtml(smg_main_ajax.i18n.previewMobile)}</button>
                                <button class="smg-snippet-toggle-btn" data-view="desktop">${smgEscapeHtml(smg_main_ajax.i18n.previewDesktop)}</button>
                            </div>
                            <div class="smg-snippet-previews">
                                <div class="smg-snippet-preview-mobile active">
                                    <div class="smg-snippet-mobile-header">
                                        <img src="https://www.google.com/favicon.ico" alt="Favicon">
                                        <div>
                                            <span class="smg-snippet-url">${siteDisplay}</span>
                                            <span class="smg-snippet-url-path"> › ${urlSlug}</span>
                                        </div>
                                    </div>
                                    <div class="smg-snippet-title">${seoTitle}</div>
                                    <div class="smg-snippet-mobile-content">
                                        <p class="smg-snippet-description">${metaDescription}</p>
                                        <span class="smg-snippet-mobile-image-slot"></span>
                                    </div>
                                </div>
                                <div class="smg-snippet-preview-desktop">
                                    <div class="smg-snippet-text">
                                        <div class="smg-snippet-url">${siteDisplay} › ${urlSlug}</div>
                                        <div class="smg-snippet-title">${seoTitle}</div>
                                        <div class="smg-snippet-description">${metaDescription}</div>
                                    </div>
                                    <div class="smg-snippet-image"></div>
                                </div>
                            </div>
                        </div>`;

                        // --- HTML ESTRUCTURAL CON PESTAÑAS ---
                        var reviewHtml = `
                        <div class="smg-review-step-wrapper">
                            <h2 class="smg-review-step-title">${smgEscapeHtml(smg_main_ajax.i18n.reviewOptimizationsTitle)}</h2>
                            <p>${smgEscapeHtml(smg_main_ajax.i18n.reviewOptimizationsDesc)}</p>

                            <div class="smg-review-toggles">
                                <button class="smg-review-toggle-btn active" data-panel="google">Google Preview</button>
                                <button class="smg-review-toggle-btn" data-panel="social">Social Preview</button>
                            </div>

                            <div id="smg-review-panel-google" class="smg-review-panel active">
                                ${googleSnippetHtml}
                            </div>

                            <div id="smg-review-panel-social" class="smg-review-panel">
                                <div class="smg-social-preview-card">
                                    <div class="smg-social-preview-image"></div>
                                    <div class="smg-social-preview-text">
                                        <div class="smg-social-preview-domain">${socialDomain}</div>
                                        <div class="smg-social-preview-title">${ogTitle}</div>
                                        <div class="smg-social-preview-desc">${ogDescription}</div>
                                    </div>
                                </div>
                                <div class="smg-field-group smg-field-group-og-image">
                                    <label><strong>Custom Social Image</strong></label>
                                    <button class="button" id="smg-og-select-image">Upload Image</button>
                                    <button class="button button-link-delete" id="smg-og-remove-image">Remove Image</button>
                                    <p class="description">Recommended: 1200x630px. If not set, the featured image will be used.</p>
                                </div>
                            </div>

                            <input type="hidden" id="review-post-title" value="${safePostTitleValue}">
                            <input type="hidden" id="review-og-image-id" value="">
                            <hr class="smg-review-divider">
                            <h3 class="smg-review-heading">SEO Metadata</h3>
                            <div class="smg-field-group">
                                <label for="review-seo-title"><strong>${smgEscapeHtml(smg_main_ajax.i18n.seoTitle)}</strong></label>
                                <input type="text" id="review-seo-title" class="large-text" value="${seoTitle}" data-min="50" data-max="60">
                                <div class="smg-char-progress"><div class="smg-char-progress-bar"></div></div>
                            </div>
                            <div class="smg-field-group">
                                <label for="review-meta-description"><strong>${smgEscapeHtml(smg_main_ajax.i18n.metaDescription)}</strong></label>
                                <textarea id="review-meta-description" class="large-text" rows="3" data-min="120" data-max="160">${metaDescription}</textarea>
                                <div class="smg-char-progress"><div class="smg-char-progress-bar"></div></div>
                            </div>
                            <hr class="smg-review-divider">
                            <h3 class="smg-review-heading">Social Metadata (Facebook, X, etc.)</h3>
                            <div class="smg-field-group">
                                <label for="review-og-title"><strong>${smgEscapeHtml(smg_main_ajax.i18n.socialTitle)}</strong></label>
                                <input type="text" id="review-og-title" class="large-text" value="${ogTitle}" data-min="40" data-max="70">
                                <div class="smg-char-progress"><div class="smg-char-progress-bar"></div></div>
                            </div>
                            <div class="smg-field-group">
                                <label for="review-og-description"><strong>${smgEscapeHtml(smg_main_ajax.i18n.socialDescription)}</strong></label>
                                <textarea id="review-og-description" class="large-text" rows="3" data-min="110" data-max="140">${ogDescription}</textarea>
                                <div class="smg-char-progress"><div class="smg-char-progress-bar"></div></div>
                            </div>
                            <hr class="smg-review-divider">
                            <div class="smg-field-group">
                                <label for="review-url-slug">${smgEscapeHtml(smg_main_ajax.i18n.friendlyURL)}</label>
                                <input type="text" id="review-url-slug" class="large-text" value="${urlSlug}">
                            </div>
                            <div class="smg-field-group smg-alt-text-field">
                                <span class="smg-alt-text-thumbnail-slot"></span>
                                <div class="smg-alt-text-input">
                                    <label for="review-alt-text"><strong>${smgEscapeHtml(smg_main_ajax.i18n.altText)}</strong></label>
                                    <input type="text" id="review-alt-text" class="large-text" value="${imageAltText}">
                                </div>
                            </div>
                            <div class="smg-field-group">
                                <label for="review-etiquetas">${smgEscapeHtml(smg_main_ajax.i18n.suggestedTags)}</label>
                                <input type="text" id="review-etiquetas" class="large-text" value="${suggestedTags}">
                            </div>
                            <div class="smg-review-footer-actions">
                                <button id="smg-back-to-edit" class="button">${smgEscapeHtml(smg_main_ajax.i18n.backToEdit)}</button>
                                <button id="smg-save-post-button" class="smg-button-gradient">${smgEscapeHtml(saveButtonText)}</button>
                                <button id="smg-publish-post-button" class="button smg-review-publish-button">${smgEscapeHtml(smg_main_ajax.i18n.publishPost || 'Publish Post')}</button>
                            </div>
                        </div>`;

                        $step1Controls.hide();
                        $step2Fields.html(reviewHtml).show();

                        if (imageThumbnailUrl) {
                            smgSetSafeImage($step2Fields.find('.smg-snippet-mobile-image-slot'), imageThumbnailUrl, 'smg-snippet-mobile-image', 'Featured image preview');
                            smgSetSafeImage($step2Fields.find('.smg-snippet-image'), imageThumbnailUrl, '', 'Featured image preview');
                            smgSetSafeImage($step2Fields.find('.smg-social-preview-image'), imageThumbnailUrl, 'smg-social-preview-img-tag', 'Social preview');
                            smgSetSafeImage($step2Fields.find('.smg-alt-text-thumbnail-slot'), imageThumbnailUrl, 'smg-alt-text-thumbnail', 'Thumbnail');
                        } else {
                            $step2Fields.find('.smg-snippet-mobile-image-slot, .smg-snippet-image, .smg-alt-text-thumbnail-slot').empty();
                        }

                        $('#review-seo-title, #review-meta-description, #review-og-title, #review-og-description').each(function() {
                            updateCharProgressBar($(this));
                        });

                        if (tinymce.get('smg-assistant-content')) {
                            $('#smg-assistant-title').val(postTitleValue);
                            tinymce.get('smg-assistant-content').setContent(data.improved_content);
                            runAssistantAnalysis();
                        }

                        $('html, body').animate({ scrollTop: 0 }, 'slow');

                    } else {
                        window.smgShowNotification(smg_main_ajax.i18n.error + ': ' + (response.data ? response.data.message : 'Unknown error'), 'error');
                    }
                },
                error: function(jqXHR) {
                    var message = extractAjaxErrorMessage(
                        jqXHR,
                        smg_main_ajax.i18n.communicationError || 'Communication error.'
                    );

                    if (typeof window.smgShowNotification === 'function') {
                        window.smgShowNotification(message, 'error');
                    } else if (window.console && typeof window.console.error === 'function') {
                        window.console.error('SEO Magic Content Assistant:', message);
                    }
                },
                complete: function() {
                    $card.removeClass('is-processing');
                }
            });
        });

        // Bind the primary optimization action before the initial post-list request.
        // This keeps the Optimize button functional even if another plugin or an
        // unexpected admin AJAX prefilter breaks the auxiliary post-list request.
        loadPostsForEditing();

        $step2Fields.on('click', '#smg-back-to-edit', function() {
            if (tinymce.get('smg-assistant-content')) {
                tinymce.get('smg-assistant-content').setContent(originalContent);
            }
            $step2Fields.hide().empty();
            $step1Controls.show();
        });

        $step2Fields.on('keyup', '#review-seo-title', function() {
            $step2Fields.find('.smg-snippet-title').text($(this).val());
            updateCharProgressBar($(this));
        });

        $step2Fields.on('keyup', '#review-meta-description', function() {
            $step2Fields.find('.smg-snippet-description').text($(this).val());
            updateCharProgressBar($(this));
        });

        $step2Fields.on('click', '.smg-snippet-toggle-btn', function() {
            var view = $(this).data('view');
            $step2Fields.find('.smg-snippet-toggle-btn').removeClass('active');
            $(this).addClass('active');
            $step2Fields.find('.smg-snippet-preview-mobile, .smg-snippet-preview-desktop').removeClass('active');
            $step2Fields.find('.smg-snippet-preview-' + view).addClass('active');
        });

        // Manejador para las pestañas de Google/Social
        $step2Fields.on('click', '.smg-review-toggle-btn', function() {
            var $btn = $(this);
            var panelId = $btn.data('panel');

            $('.smg-review-toggle-btn').removeClass('active'); // CSS se encarga del borde
            $btn.addClass('active');

            $('.smg-review-panel').hide();
            $('#smg-review-panel-' + panelId).show();
        });

        // Manejadores para la subida de imagen OG
        var ogMediaFrame;
        $step2Fields.on('click', '#smg-og-select-image', function(e) {
            e.preventDefault();
            if (ogMediaFrame) {
                ogMediaFrame.open();
                return;
            }
            ogMediaFrame = wp.media({
                title: 'Select Social Image',
                button: { text: 'Use this image' },
                multiple: false,
                library: { type: 'image' }
            });
            ogMediaFrame.on('select', function() {
                var attachment = ogMediaFrame.state().get('selection').first().toJSON();
                $('#review-og-image-id').val(attachment.id);
                var imageUrl = attachment.sizes.large ? attachment.sizes.large.url : attachment.url;
                smgSetSafeImage($('.smg-social-preview-image'), imageUrl, 'smg-social-preview-img-tag', 'Social preview');
                $('#smg-og-select-image').hide();
                $('#smg-og-remove-image').show();
            });
            ogMediaFrame.open();
        });

        $step2Fields.on('click', '#smg-og-remove-image', function(e) {
            e.preventDefault();
            $('#review-og-image-id').val('');
            var defaultImageUrl = $('#smg-assistant-image-preview img').attr('src');
            if (defaultImageUrl) {
                smgSetSafeImage($('.smg-social-preview-image'), defaultImageUrl.replace('-150x150', ''), 'smg-social-preview-img-tag', 'Social preview');
            } else {
                $('.smg-social-preview-image').empty();
            }
            $('#smg-og-select-image').show();
            $('#smg-og-remove-image').hide();
        });

        // Actualizar la vista previa social al escribir
        $step2Fields.on('keyup', '#review-og-title', function() {
            $('.smg-social-preview-title').text($(this).val());
            updateCharProgressBar($(this));
        });

        $step2Fields.on('keyup', '#review-og-description', function() {
            $('.smg-social-preview-desc').text($(this).val());
            updateCharProgressBar($(this));
        });

        function submitReviewedPost($button, targetStatus) {
            var isPublishing = targetStatus === 'publish';
            var editorContent = getAssistantLinkContent();
            var currentId = getCurrentPostId();
            var reviewTitle = $('#review-post-title').val();
            var buttonText = isPublishing
                ? (smg_main_ajax.i18n.publishingPost || 'Publishing post...')
                : (currentId > 0 ? (smg_main_ajax.i18n.updatingPost || 'Updating post...') : smg_main_ajax.i18n.creatingDraft);
            var finalButtonText = isPublishing
                ? (smg_main_ajax.i18n.publishPost || 'Publish Post')
                : getReviewSaveButtonText();

            if (!String(reviewTitle || '').trim()) {
                window.smgShowNotification(smg_main_ajax.i18n.titleRequired || 'Title cannot be empty.', 'error');
                return;
            }

            $('#smg-save-post-button, #smg-publish-post-button').prop('disabled', true);
            $button.text(buttonText);

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_assistant_save_post',
                    nonce: smg_main_ajax.nonce,
                    post_id: currentId,
                    post_title: reviewTitle,
                    content: editorContent,
                    block_map: getSerializedGutenbergBlockMap(),
                    image_id: $imageIdInput.val(),
                    seo_title: $('#review-seo-title').val(),
                    url_slug: $('#review-url-slug').val(),
                    meta_description: $('#review-meta-description').val(),
                    og_title: $('#review-og-title').val(),
                    og_description: $('#review-og-description').val(),
                    og_image_id: $('#review-og-image-id').val(),
                    alt_text: $('#review-alt-text').val(),
                    tags: $('#review-etiquetas').val(),
                    schema_data: JSON.stringify(schemaGraphs),
                    target_status: targetStatus || ''
                },
                success: function(response) {
                    if (response.success) {
                        setCurrentPostContext(response.data.post_id, response.data.post_status);
                        window.smgShowNotification(
                            isPublishing
                                ? (smg_main_ajax.i18n.postPublished || 'Post published! Redirecting...')
                                : (currentId > 0 ? (smg_main_ajax.i18n.postUpdated || 'Post updated! Redirecting...') : smg_main_ajax.i18n.draftCreated),
                            'success'
                        );
                        window.location.href = response.data.edit_url;
                    } else {
                        var saveErrorMessage = response.data && response.data.message ? response.data.message : (smg_main_ajax.i18n.unknownError || 'Unknown error');
                        window.smgShowNotification(
                            isPublishing
                                ? ('Error publishing post: ' + saveErrorMessage)
                                : smg_main_ajax.i18n.errorCreatingDraft.replace('{message}', saveErrorMessage),
                            'error'
                        );
                        $('#smg-save-post-button').prop('disabled', false).text(getReviewSaveButtonText());
                        $('#smg-publish-post-button').prop('disabled', false).text(smg_main_ajax.i18n.publishPost || 'Publish Post');
                    }
                },
                error: function(jqXHR) {
                    window.smgShowNotification(
                        extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError),
                        'error'
                    );
                    $('#smg-save-post-button').prop('disabled', false).text(getReviewSaveButtonText());
                    $('#smg-publish-post-button').prop('disabled', false).text(smg_main_ajax.i18n.publishPost || 'Publish Post');
                    $button.text(finalButtonText);
                }
            });
        }

        $step2Fields.on('click', '#smg-save-post-button', function() {
            submitReviewedPost($(this), getCurrentPostId() > 0 ? '' : 'draft');
        });

        $step2Fields.on('click', '#smg-publish-post-button', function() {
            submitReviewedPost($(this), 'publish');
        });

        $('body').on('click', '#smg-assistant-save-button', function() {
            var $btn = $(this);
            var originalText = $btn.text();

            var title = $('#smg-assistant-title').val();
            var content = getAssistantLinkContent();
            var imageId = $imageIdInput.val();

            if (!title.trim()) {
                window.smgShowNotification(smg_main_ajax.i18n.titleRequired || 'Title cannot be empty.', 'error');
                return;
            }

            $btn.prop('disabled', true).text('Saving...');

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_assistant_direct_save_post',
                    nonce: smg_main_ajax.nonce,
                    post_id: getCurrentPostId(),
                    post_title: title,
                    content: content,
                    block_map: getSerializedGutenbergBlockMap(),
                    image_id: imageId,
                    schema_data: JSON.stringify(schemaGraphs)
                },
                success: function(response) {
                    if (response.success) {
                        setCurrentPostContext(response.data.post_id, response.data.post_status);
                        window.smgShowNotification('Post saved! Redirecting to the editor...', 'success');
                        window.location.href = response.data.edit_url;
                    } else {
                        window.smgShowNotification('Error saving post: ' + response.data.message, 'error');
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function(jqXHR) {
                    window.smgShowNotification(
                        extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError),
                        'error'
                    );
                    $btn.prop('disabled', false).text(originalText);
                }
            });
        });

        var $aiToolsContainer = $('#smg-ai-tools-results');

        // --- INICIO MODIFICACIÓN: Botón Schema ---
        $('#smg-generate-schema-btn').off('click.smgSchema').on('click.smgSchema', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $icon = $btn.find('.dashicons'); // Cachear el ícono
            var editorContent = contentEditor ? contentEditor.getContent() : '';
            var selectedSchemaType = $('#smg-schema-type-selector').val();

            if (!editorContent.trim()) {
                window.smgShowNotification('Content is needed to generate a schema.', 'warn');
                return;
            }

            $btn.prop('disabled', true);
            $icon.removeClass('dashicons-media-text dashicons-clock').addClass('smg-spin');

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_assistant_generate_smart_schema',
                    nonce: smg_main_ajax.nonce,
                    post_id: getCurrentPostId(),
                    content: editorContent,
                    schema_type: selectedSchemaType
                },
                success: function(response) {
                    if (response.success) {
                        const schemaObject = JSON.parse(response.data.schema);
                        schemaGraphs.push(schemaObject);
                        var schemaWarnings = [];
                        if (response.data.warnings && response.data.warnings.length) {
                            schemaWarnings = schemaWarnings.concat(response.data.warnings);
                        }
                        if (response.data.errors && response.data.errors.length) {
                            schemaWarnings = schemaWarnings.concat(response.data.errors);
                        }
                        var $schemaResult = $('<div>').addClass('smg-schema-result');
                        var $detectedType = $('<p>').addClass('smg-schema-detected-type');
                        $detectedType
                            .append($('<strong>').text('Detected Type:'))
                            .append(document.createTextNode(' '))
                            .append($('<span>').addClass('smg-detected-type').text(smgStringValue(response.data.detected_type)));
                        $schemaResult.append($detectedType);

                        if (schemaWarnings.length) {
                            $schemaResult.append(
                                $('<p>').addClass('smg-warning-text').text(schemaWarnings.join(' '))
                            );
                        } else {
                            $schemaResult.append(
                                $('<p>').addClass('description').text('Draft generated. Review and approve it in SEO Magic Pro Schema before public output.')
                            );
                        }

                        $schemaResult.append(
                            $('<label>').append($('<strong>').text('Schema JSON-LD Code:'))
                        );
                        $schemaResult.append(
                            $('<pre>').addClass('smg-schema-code').text(smgStringValue(response.data.schema))
                        );
                        $aiToolsContainer.append($schemaResult);
                        window.smgShowNotification('Smart Schema draft generated. Review before publishing.', 'success');

                        // Éxito: Deshabilitar botón y mostrar check
                        $btn.prop('disabled', true);
                        $icon.removeClass('smg-spin').addClass('dashicons-yes-alt'); // Ícono de check
                        $btn.contents().filter(function() { return this.nodeType === 3; }).last().replaceWith(' Schema Draft Generated');

                    } else {
                        // Error de API (ej. Límite de RPM)
                        var msg = (response.data && response.data.message) || 'Unknown error';
                        if (isRateLimitMessage(msg)) {
                            handleAssistantRateLimit($btn, $icon, 'dashicons-media-text', msg);
                            return;
                            $icon.removeClass('smg-spin').addClass('dashicons-clock'); // Ícono de reloj
                            $btn.prop('disabled', true); // Mantener deshabilitado
                            setTimeout(function() {
                                $btn.trigger('click'); // Reintentar
                            }, 65000); // 65 segundos
                        } else {
                            // Otro error de API
                            window.smgShowNotification('Error: ' + msg, 'error');
                            $btn.prop('disabled', false); // Reactivar en este caso
                            $icon.removeClass('smg-spin').addClass('dashicons-media-text');
                        }
                    }
                },
                error: function(jqXHR) {
                    // Error de Comunicación (ej. 500)
                    window.smgShowNotification(extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError), 'error');
                    $btn.prop('disabled', false); // Reactivar en este caso
                    $icon.removeClass('smg-spin').addClass('dashicons-media-text');
                }
            });
        });
        // --- FIN MODIFICACIÓN ---

        // --- INICIO MODIFICACIÓN: Botón FAQs ---
        $('#smg-generate-faq-btn').off('click.smgFaq').on('click.smgFaq', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $icon = $btn.find('.dashicons'); // Cachear el ícono
            var editorContent = contentEditor ? contentEditor.getContent({ format: 'text' }) : '';

            if (!editorContent.trim()) {
                window.smgShowNotification('Content is needed to generate FAQs.', 'warn');
                return;
            }

            $btn.prop('disabled', true);
            $icon.removeClass('dashicons-format-chat dashicons-clock').addClass('smg-spin');

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_assistant_generate_faq',
                    nonce: smg_main_ajax.nonce,
                    post_id: getCurrentPostId(),
                    content: editorContent
                },
                success: function(response) {
                    if (response.success) {
                        const faqSchemaObject = JSON.parse(response.data.schema);
                        schemaGraphs.push(faqSchemaObject);
                        var faqs = Array.isArray(response.data.faqs) ? response.data.faqs : [];
                        var aiTitle = response.data.title || smg_main_ajax.i18n.suggestedFAQs;
                        var $faqResult = $('<div>').addClass('smg-schema-result smg-faq-result');
                        var $faqAccordion = $('<div>').addClass('smg-faq-accordion');

                        $faqResult.append($('<h4>').text(smgStringValue(aiTitle)));
                        faqs.forEach(function(faq) {
                            var $details = $('<details>').addClass('smg-faq-accordion-item');
                            $details.append($('<summary>').text(smgStringValue(faq.question)));
                            $details.append(
                                $('<div>').addClass('smg-faq-accordion-content').append(
                                    $('<p>').text(smgStringValue(faq.answer))
                                )
                            );
                            $faqAccordion.append($details);
                        });

                        var $addFaqButton = $('<button>')
                            .attr('id', 'smg-add-faq-to-post-btn')
                            .addClass('button button-secondary')
                            .append($('<span>').addClass('dashicons dashicons-plus-alt'))
                            .append(document.createTextNode(' ' + smgStringValue(smg_main_ajax.i18n.addFaqsToPost)));

                        $faqResult.append($faqAccordion).append($addFaqButton);
                        $aiToolsContainer.append($faqResult);
                        window.smgShowNotification('FAQ Schema added to the collection!', 'success');

                        // Éxito: Deshabilitar botón y mostrar check
                        $btn.prop('disabled', true);
                        $icon.removeClass('smg-spin').addClass('dashicons-yes-alt'); // Ícono de check
                        $btn.contents().filter(function() { return this.nodeType === 3; }).last().replaceWith(' FAQs Generated');

                    } else {
                        // Error de API (ej. Límite de RPM)
                        var msg = (response.data && response.data.message) || 'Unknown error';
                        if (isRateLimitMessage(msg)) {
                            handleAssistantRateLimit($btn, $icon, 'dashicons-format-chat', msg);
                            return;
                            $icon.removeClass('smg-spin').addClass('dashicons-clock'); // Ícono de reloj
                            $btn.prop('disabled', true); // Mantener deshabilitado
                            setTimeout(function() {
                                $btn.trigger('click'); // Reintentar
                            }, 65000); // 65 segundos
                        } else {
                            // Otro error de API
                            window.smgShowNotification('Error: ' + msg, 'error');
                            $btn.prop('disabled', false); // Reactivar en este caso
                            $icon.removeClass('smg-spin').addClass('dashicons-format-chat');
                        }
                    }
                },
                error: function(jqXHR) {
                    // Error de Comunicación (ej. 500)
                    window.smgShowNotification(extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError), 'error');
                    $btn.prop('disabled', false); // Reactivar en este caso
                    $icon.removeClass('smg-spin').addClass('dashicons-format-chat');
                }
            });
        });
        // --- FIN MODIFICACIÓN ---

        $('body').on('click', '#smg-add-faq-to-post-btn', function() {
            var $container = $(this).closest('.smg-schema-result');
            var faqsHtml = '';
            $container.find('.smg-faq-accordion-item').each(function() {
                var question = $(this).find('summary').text();
                var answer = $(this).find('.smg-faq-accordion-content p').text();
                faqsHtml += '<details class="wp-block-details"><summary>' + smgEscapeHtml(question) + '</summary><p>' + smgEscapeHtml(answer) + '</p></details>';
            });

            if (faqsHtml) {
                var titleToUse = $container.find('h4').text();
                if (!titleToUse) {
                    titleToUse = smg_main_ajax.i18n.faqTitle;
                }
                var contentToAdd = '<hr class="wp-block-separator has-alpha-channel-opacity"/><h2>' + smgEscapeHtml(titleToUse) + '</h2>' + faqsHtml;
                if (contentEditor) {
                    contentEditor.setContent(contentEditor.getContent() + contentToAdd);
                    window.smgShowNotification(smg_main_ajax.i18n.faqsAddedToContent, 'success');
                }
                $(this).text(smg_main_ajax.i18n.faqsAdded).prop('disabled', true);
            } else {
                window.smgShowNotification(smg_main_ajax.i18n.noFaqDataToAdd, 'error');
            }
        });

        const analysisTriggers = '#smg_focus_keyword, #smg-assistant-title';
        $('body').on('keyup', analysisTriggers, function() {
            clearTimeout(analysisTimeout);
            analysisTimeout = setTimeout(runAssistantAnalysis, 300);
        });

        // --- INICIO MODIFICACIÓN: Botón Suggest Keyword ---
        $('#smg-suggest-keyword-btn').off('click.smgKeyword').on('click.smgKeyword', function(e) {
            e.preventDefault();
            const $btn = $(this);
            const $icon = $btn.find('.dashicons');
            const editorContent = contentEditor ? contentEditor.getContent({ format: 'text' }) : '';

            if (editorContent.trim().length < 50) {
                window.smgShowNotification(smg_main_ajax.i18n.keywordSuggestionInfo, 'warn');
                return;
            }

            $btn.prop('disabled', true);
            $icon.removeClass('dashicons-superhero-alt dashicons-clock').addClass('smg-spin');

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_assistant_suggest_keyword',
                    nonce: smg_main_ajax.nonce,
                    post_id: getCurrentPostId(),
                    content: editorContent
                },
                success: function(response) {
                    if (response.success) {

                        $('#smg_focus_keyword').val(response.data.primary_keyword).trigger('keyup');
                        window.smgShowNotification(smg_main_ajax.i18n.keywordSuggested, 'success');

                        var $container = $('#smg-secondary-keywords-container');
                        var $list = $('#smg-secondary-keywords-list');
                        $list.empty();

                        if (response.data.secondary_keywords && response.data.secondary_keywords.length > 0) {
                            $.each(response.data.secondary_keywords, function(i, keyword) {
                                var $pill = $('<span class="smg-keyword-pill"></span>').text(keyword);
                                $pill.on('click', function() {
                                    $('#smg_focus_keyword').val($(this).text()).trigger('keyup');
                                });
                                $list.append($pill);
                            });
                            $container.show();
                        } else {
                            $container.hide();
                        }

                        // Éxito: Reactivar botón (este SÍ lo reactivamos)
                        $btn.prop('disabled', false);
                        $icon.removeClass('smg-spin').addClass('dashicons-superhero-alt');

                    } else {
                        // Lógica de error (incluyendo reintento por límite de RPM)
                        var msg = (response.data && response.data.message) || 'Unknown error';
                        if (isRateLimitMessage(msg)) {
                            handleAssistantRateLimit($btn, $icon, 'dashicons-superhero-alt', msg);
                            return;
                            $icon.removeClass('smg-spin').addClass('dashicons-clock');
                            $btn.prop('disabled', true);
                            setTimeout(function() {
                                $btn.trigger('click'); // Reintentar
                            }, 65000); // 65 segundos
                        } else {
                            window.smgShowNotification('Error: ' + msg, 'error');
                            $btn.prop('disabled', false);
                            $icon.removeClass('smg-spin').addClass('dashicons-superhero-alt');
                        }
                    }
                },
                error: function(jqXHR) {
                    // Error de Comunicación (ej. 500)
                    window.smgShowNotification(extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError), 'error');
                    $btn.prop('disabled', false);
                    $icon.removeClass('smg-spin').addClass('dashicons-superhero-alt');
                }
            });
        });
        // --- FIN MODIFICACIÓN ---

        // --- INICIO DE LA MODIFICACIÓN: Carga directa del post si hay ID en la URL ---

        function loadPostIntoAssistant(postId) {
            schemaGraphs = [];
            $('#smg-ai-tools-results').empty();

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_get_full_post_content',
                    nonce: smg_main_ajax.nonce,
                    post_id: postId
                },
                success: function(response) {
                    if (response.success) {
                        setCurrentPostContext(postId, response.data.post_status);

                        var saveButtonText = getCurrentPostId() > 0
                            ? (smg_main_ajax.i18n.updatePostContinue || 'Update Post & Continue')
                            : (smg_main_ajax.i18n.saveDraftContinue || 'Save as Draft & Continue');
                        $('#smg-assistant-save-button').text(saveButtonText);

                        $('#smg-assistant-title').val(response.data.title);
                        setLoadedAssistantContent(response.data.content, response.data.block_map);

                        if (response.data.image_id) {
                            $imageIdInput.val(response.data.image_id);
                            smgSetSafeImage($imagePreview, response.data.image_url, 'smg-assistant-preview-image', 'Preview');
                            if (window.updateImageFeedback) updateImageFeedback(response.data.image_width);
                            $selectImageButton.hide();
                            $removeImageButton.show();
                        } else {
                            $imageIdInput.val('');
                            $imagePreview.empty();
                            if (window.updateImageFeedback) updateImageFeedback(0);
                            $selectImageButton.show();
                            $removeImageButton.hide();
                        }

                        $('html, body').animate({ scrollTop: 0 }, 'slow');
                        if (window.runAssistantAnalysis) runAssistantAnalysis();

                    } else {
                        window.smgShowNotification(smg_main_ajax.i18n.error + ': ' + response.data.message, 'error');
                    }
                },
                error: function(jqXHR) {
                    window.smgShowNotification(extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError), 'error');
                }
            });
        }

        var initialImageWidth = parseInt($imagePreviewWrapper.data('initial-image-width') || 0, 10) || 0;
        if (initialImageWidth > 0) {
            window.updateImageFeedback(initialImageWidth);
        }

        var requestedPostId = getCurrentPostId();
        if (requestedPostId > 0) {
            // The PHP render already preloads the selected post. The AJAX pass
            // re-syncs normalized content and media after the editor is ready.
            window.setTimeout(function() {
                loadPostIntoAssistant(requestedPostId);
            }, 250);
        }

        initializeAnalyzer();

    });

})(jQuery);
