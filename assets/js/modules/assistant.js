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
        return $('<div>').text(smgStringValue(value)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;');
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
        const activeEditor = getActiveAssistantEditor();
        const editorContentHTML = getAssistantLinkContent();
        const editorContentText = activeEditor
            ? activeEditor.getContent({ format: 'text' })
            : editorContentHTML.replace(/<[^>]*>/g, ' ').replace(/&(?:nbsp|amp|quot|lt|gt|#\d+);/gi, ' ');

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

    function isAssistantCodeMode() {
        // The WordPress editor wrapper, not TinyMCE.isHidden(), is authoritative
        // while the Code tab is selected. A cached iframe can report itself as
        // ready even though the user is editing a different HTML textarea.
        var $wrap = $('#wp-smg-assistant-content-wrap');
        if ($wrap.hasClass('html-active')) return true;
        if ($wrap.hasClass('tmce-active')) return false;
        return $('#smg-assistant-content').is(':visible');
    }

    function getActiveAssistantEditor() {
        if (isAssistantCodeMode()) return null;
        var live = (typeof tinymce !== 'undefined') ? tinymce.get('smg-assistant-content') : null;
        if (live && typeof live.getContent === 'function' && !(typeof live.isHidden === 'function' && live.isHidden())) {
            contentEditor = live;
            return live;
        }
        return null;
    }

    function getAssistantLinkContent() {
        var editor = getActiveAssistantEditor();
        return editor ? editor.getContent() : ($('#smg-assistant-content').val() || '');
    }

    function setAssistantLinkContent(content) {
        var editor = getActiveAssistantEditor();
        if (editor && typeof editor.setContent === 'function') {
            editor.setContent(content);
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
        // Local single-flight protection for Optimize. The global AI coordinator
        // remains the cross-feature/tab authority, but this guard also protects
        // direct/programmatic triggers that can bypass its native click capture.
        var optimizeRequestInFlight = false;
        var optimizeRequestSequence = 0;

        function getOptimizeStatusBox() {
            var $status = $('#smg-assistant-optimize-status');
            if (!$status.length) {
                $status = $('<div id="smg-assistant-optimize-status" class="notice inline" role="status" aria-live="polite" style="display:none;margin:12px 0 0;"><p></p></div>');
                $('#smg-step-1-controls').after($status);
            }
            return $status;
        }

        function clearOptimizeStatus() {
            getOptimizeStatusBox().hide().removeClass('notice-error notice-warning notice-success notice-info').empty();
        }

        function normalizeOptimizeDiagnosticToken(value, pattern, maxLength) {
            var text = typeof value === 'string' ? value : String(value || '');
            text = text.replace(pattern, '');
            return text.slice(0, maxLength);
        }

        function sanitizeOptimizeBlueprintDiagnostics(data) {
            data = data && typeof data === 'object' ? data : {};
            var modelPattern = /^gemini-[a-z0-9._-]{1,56}$/i;
            var tokenPattern = /^[a-z0-9_-]{1,80}$/i;
            var classes = ['provider_response_received', 'network_error', 'timeout', 'transient_http_error', 'provider_http_error', 'truncated_output', 'invalid_provider_envelope', 'provider_response_rejected', 'provider_failure', 'contract_rejected_limits'];
            var fieldPattern = /^(?:article_goal|audience|tone|global_concepts|global_claims|examples|warnings|steps|qualifiers)(?:\[\d+\])?(?:\.(?:subject|relation|object|certainty|attribution))?$|^fact_ledger\[\d+\]\.(?:brief|certainty|negation|condition|attribution)$|^segments\[\d+\]\.(?:purpose|concepts|claims|required_terms|examples|warnings|steps|qualifiers)(?:\[\d+\])?(?:\.(?:subject|relation|object|certainty|attribution))?$/;
            function safeStatus(value) {
                value = Number(value);
                return Number.isInteger(value) && value >= 100 && value <= 599 ? value : null;
            }
            function safeAttempt(value) {
                if (!value || typeof value !== 'object' || !modelPattern.test(String(value.model || '')) || classes.indexOf(value.classification) === -1) { return null; }
                var code = value.error_code === '' ? '' : String(value.error_code || '');
                if (code && !tokenPattern.test(code)) { return null; }
                return {
                    model: String(value.model),
                    http_status: safeStatus(value.http_status),
                    worker_status: safeStatus(value.worker_status),
                    classification: value.classification,
                    error_code: code
                };
            }
            if (data.qa_worker_stage !== 'blueprint' || !modelPattern.test(String(data.qa_requested_model || '')) || !modelPattern.test(String(data.qa_model_used || '')) || !Array.isArray(data.qa_attempts) || data.qa_attempts.length !== 2) { return null; }
            var attempts = data.qa_attempts.map(safeAttempt);
            if (!attempts[0] || !attempts[1] || attempts[0].model !== data.qa_requested_model || attempts[1].model !== data.qa_model_used || attempts[1].classification !== 'contract_rejected_limits' || attempts[1].error_code !== 'blueprint_contract_limits_after_fallback') { return null; }
            var fallback = data.qa_fallback_reason;
            if (!fallback || typeof fallback !== 'object' || fallback.code !== 'primary_transient_failure' || fallback.classification !== attempts[0].classification || fallback.error_code !== attempts[0].error_code || safeStatus(fallback.http_status) !== attempts[0].http_status || safeStatus(fallback.worker_status) !== attempts[0].worker_status) { return null; }
            if (!Array.isArray(data.qa_limit_violations) || !data.qa_limit_violations.length) { return null; }
            var limits = [];
            data.qa_limit_violations.slice(0, 24).forEach(function(limit) {
                if (!limit || typeof limit !== 'object' || !fieldPattern.test(String(limit.field || ''))) { return; }
                var schemaField = String(limit.field).replace(/\[\d+\]/g, '[*]');
                if (['max_words', 'max_items', 'max_unique_items'].map(function(suffix) { return schemaField + '.' + suffix; }).indexOf(limit.id) === -1) { return; }
                var observed = Number(limit.observed);
                var maximum = Number(limit.maximum);
                if (!Number.isInteger(observed) || !Number.isInteger(maximum) || observed < 0 || observed > 100000 || maximum < 0 || maximum > 10000 || observed <= maximum) { return; }
                limits.push({id: limit.id, field: String(limit.field), observed: observed, maximum: maximum});
            });
            if (!limits.length) { return null; }
            return {requested_model: String(data.qa_requested_model), model_used: String(data.qa_model_used), attempts: attempts, fallback_reason: {
                code: 'primary_transient_failure', classification: attempts[0].classification, error_code: attempts[0].error_code,
                http_status: attempts[0].http_status, worker_status: attempts[0].worker_status
            }, limit_violations: limits};
        }

        function sanitizeOptimizeGutenbergDiagnostics(data) {
            data = data && typeof data === 'object' ? data : {};
            var allowedCodes = ['marker_missing', 'marker_duplicate', 'marker_order', 'marker_nesting', 'structural_html', 'segment_type', 'map', 'serialization'];
            var allowedTypes = ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li'];
            if (data.error_code !== 'provider_invalid_block_response' || data.qa_stage !== 'rewrite.validation' || allowedCodes.indexOf(data.qa_gutenberg_failure_code) === -1) { return null; }

            var index = data.qa_gutenberg_segment_index;
            if (index !== null && index !== undefined && index !== '') {
                index = Number(index);
                if (!Number.isInteger(index) || index < 1 || index > 10000) { return null; }
            } else {
                index = null;
            }
            var type = data.qa_gutenberg_segment_type;
            if (type !== null && type !== undefined && type !== '') {
                type = String(type).toLowerCase();
                if (allowedTypes.indexOf(type) === -1) { return null; }
            } else {
                type = null;
            }

            var needsSegment = ['marker_missing', 'marker_duplicate', 'marker_order', 'marker_nesting', 'structural_html', 'segment_type'].indexOf(data.qa_gutenberg_failure_code) !== -1;
            if ((needsSegment && (index === null || type === null)) || (index === null && type !== null)) { return null; }
            return {code: data.qa_gutenberg_failure_code, segment_index: index, segment_type: type};
        }

        function sanitizeOptimizeNumericDiagnostics(data) {
            data = data && typeof data === 'object' ? data : {};
            var diagnostic = data.qa_numeric_diagnostic;
            var allowedRules = ['editable_source_literal_preservation', 'reference_literal_set_equality', 'combined_literal_set_equality'];
            var literalPattern = /^\d+(?:[.,]\d+)*(?:%|°[CF])?$/;
            if (data.error_code !== 'provider_numeric_fact_changed' || data.qa_stage !== 'rewrite.validation'
                || !diagnostic || typeof diagnostic !== 'object' || allowedRules.indexOf(diagnostic.rule) === -1) { return null; }

            function safeLiterals(values) {
                if (!Array.isArray(values)) { return null; }
                var safe = [];
                for (var i = 0; i < values.length; i++) {
                    if (typeof values[i] !== 'string' || values[i].length > 64 || !literalPattern.test(values[i])) { return null; }
                    if (safe.indexOf(values[i]) === -1) {
                        if (safe.length >= 8) { return null; }
                        safe.push(values[i]);
                    }
                }
                return safe;
            }

            var sourceOnly = safeLiterals(diagnostic.source_only);
            var candidateOnly = safeLiterals(diagnostic.candidate_only);
            if (!sourceOnly || !candidateOnly || (!sourceOnly.length && !candidateOnly.length)) { return null; }
            return {rule: diagnostic.rule, source_only: sourceOnly, candidate_only: candidateOnly, truncated: diagnostic.truncated === true};
        }

        function getOptimizeAjaxErrorData(response) {
            var envelope = response && typeof response === 'object' ? response : {};
            var data = envelope.data && typeof envelope.data === 'object' ? envelope.data : envelope;
            var allowed = [
                'error_code',
                'message',
                'request_id',
                'qa_stage',
                'qa_http_status',
                'qa_model',
                'qa_ajax_status',
                'qa_response_kind',
                'qa_response_bytes',
                'overlap_percent',
                'overlap_diagnostics',
                'rejected_preview',
                'qa_worker_stage',
                'qa_requested_model',
                'qa_model_used',
                'qa_fallback_reason',
                'qa_attempts',
                'qa_limit_violations',
                'qa_gutenberg_failure_code',
                'qa_gutenberg_segment_index',
                'qa_gutenberg_segment_type',
                'qa_numeric_diagnostic'
            ];
            var result = {};

            allowed.forEach(function(key) {
                if (Object.prototype.hasOwnProperty.call(data, key)) {
                    result[key] = data[key];
                }
            });

            var blueprintDiagnostics = sanitizeOptimizeBlueprintDiagnostics(result);
            if (blueprintDiagnostics) {
                result.qa_worker_stage = 'blueprint';
                result.qa_requested_model = blueprintDiagnostics.requested_model;
                result.qa_model_used = blueprintDiagnostics.model_used;
                result.qa_fallback_reason = blueprintDiagnostics.fallback_reason;
                result.qa_attempts = blueprintDiagnostics.attempts;
                result.qa_limit_violations = blueprintDiagnostics.limit_violations;
            } else {
                ['qa_worker_stage', 'qa_requested_model', 'qa_model_used', 'qa_fallback_reason', 'qa_attempts', 'qa_limit_violations'].forEach(function(key) { delete result[key]; });
            }

            var gutenbergDiagnostics = sanitizeOptimizeGutenbergDiagnostics(result);
            if (gutenbergDiagnostics) {
                result.qa_gutenberg_failure_code = gutenbergDiagnostics.code;
                result.qa_gutenberg_segment_index = gutenbergDiagnostics.segment_index;
                result.qa_gutenberg_segment_type = gutenbergDiagnostics.segment_type;
            } else {
                ['qa_gutenberg_failure_code', 'qa_gutenberg_segment_index', 'qa_gutenberg_segment_type'].forEach(function(key) { delete result[key]; });
            }

            var numericDiagnostics = sanitizeOptimizeNumericDiagnostics(result);
            if (numericDiagnostics) {
                result.qa_numeric_diagnostic = numericDiagnostics;
            } else {
                delete result.qa_numeric_diagnostic;
            }

            return result;
        }

        function buildOptimizeDiagnosticsSummary(errorData, requestId) {
            errorData = errorData || {};
            var code = normalizeOptimizeDiagnosticToken(errorData.error_code, /[^a-z0-9_-]/gi, 80);
            var stage = normalizeOptimizeDiagnosticToken(errorData.qa_stage, /[^a-z0-9._-]/gi, 48).toLowerCase();
            var model = normalizeOptimizeDiagnosticToken(errorData.qa_model, /[^a-z0-9._-]/gi, 64);
            var safeRequestId = normalizeOptimizeDiagnosticToken(requestId || errorData.request_id, /[^a-z0-9._-]/gi, 80);
            var httpStatus = Number(errorData.qa_http_status);
            var ajaxStatus = /^(timeout|parsererror|abort|error)$/.test(String(errorData.qa_ajax_status || '')) ? String(errorData.qa_ajax_status) : '';
            var responseKind = /^(json|json-text|html|text|empty)$/.test(String(errorData.qa_response_kind || '')) ? String(errorData.qa_response_kind) : '';
            var responseBytes = Number(errorData.qa_response_bytes);
            var percentage = Number(errorData.overlap_percent);
            var blueprintDiagnostics = sanitizeOptimizeBlueprintDiagnostics(errorData);
            var gutenbergDiagnostics = sanitizeOptimizeGutenbergDiagnostics(errorData);
            var numericDiagnostics = sanitizeOptimizeNumericDiagnostics(errorData);
            var detailLines = [];
            if (blueprintDiagnostics) {
                detailLines.push('Worker stage: blueprint.');
                detailLines.push('Requested model: ' + blueprintDiagnostics.requested_model + '. Model used: ' + blueprintDiagnostics.model_used + '.');
                blueprintDiagnostics.attempts.forEach(function(attempt, index) {
                    var attemptLine = 'Attempt ' + (index + 1) + ': ' + attempt.model + ', classification ' + attempt.classification;
                    if (attempt.http_status !== null) { attemptLine += ', upstream HTTP ' + attempt.http_status; }
                    if (attempt.worker_status !== null) { attemptLine += ', mapped status ' + attempt.worker_status; }
                    if (attempt.error_code) { attemptLine += ', error ' + attempt.error_code; }
                    detailLines.push(attemptLine + '.');
                });
                var fallback = blueprintDiagnostics.fallback_reason;
                detailLines.push('Fallback reason: ' + fallback.code + ' (' + fallback.classification + (fallback.error_code ? ', ' + fallback.error_code : '') + (fallback.http_status !== null ? ', upstream HTTP ' + fallback.http_status : '') + ').');
                blueprintDiagnostics.limit_violations.forEach(function(limit) {
                    detailLines.push('Limit ' + limit.id + ': ' + limit.field + ', observed ' + limit.observed + ', maximum ' + limit.maximum + '.');
                });
            }
            if (gutenbergDiagnostics) {
                var blockLine = 'Gutenberg diagnostic: ' + gutenbergDiagnostics.code + '.';
                if (gutenbergDiagnostics.segment_index !== null) {
                    blockLine += ' Segment ' + gutenbergDiagnostics.segment_index
                        + (gutenbergDiagnostics.segment_type ? ' (' + gutenbergDiagnostics.segment_type + ')' : '') + '.';
                }
                detailLines.push(blockLine);
            }
            if (numericDiagnostics) {
                var numericRuleLabels = {
                    editable_source_literal_preservation: 'editable source literal preservation',
                    reference_literal_set_equality: 'reference literal set equality',
                    combined_literal_set_equality: 'combined literal set equality'
                };
                detailLines.push('Numeric validation: ' + numericRuleLabels[numericDiagnostics.rule] + '.');
                if (numericDiagnostics.source_only.length) { detailLines.push('Source-only numeric literals: ' + numericDiagnostics.source_only.join(', ') + '.'); }
                if (numericDiagnostics.candidate_only.length) { detailLines.push('Candidate-only numeric literals: ' + numericDiagnostics.candidate_only.join(', ') + '.'); }
                if (numericDiagnostics.truncated) { detailLines.push('Numeric diagnostic values were truncated.'); }
            }

            return (code === 'provider_rewrite_too_similar' && Number.isFinite(percentage) ? 'Overlap: ' + percentage.toFixed(1) + '%. ' : '') +
                (code ? 'Error code: ' + code + '. ' : '') +
                (stage ? 'Stage: ' + stage + '. ' : '') +
                (Number.isFinite(httpStatus) && httpStatus >= 100 && httpStatus <= 599 ? 'HTTP status: ' + Math.floor(httpStatus) + '. ' : '') +
                (model ? 'Model: ' + model + '. ' : '') +
                (ajaxStatus ? 'AJAX status: ' + ajaxStatus + '. ' : '') +
                (responseKind ? 'Response kind: ' + responseKind + '. ' : '') +
                (Number.isFinite(responseBytes) && responseBytes >= 0 ? 'Response bytes: ' + Math.floor(responseBytes) + '. ' : '') +
                (detailLines.length ? detailLines.join(' ') + ' ' : '') +
                (safeRequestId ? 'Request ID: ' + safeRequestId : '');
        }

        function showOptimizeError(message, requestId, errorData) {
            errorData = getOptimizeAjaxErrorData(errorData);
            var $status = getOptimizeStatusBox().empty().removeClass('notice-error notice-warning notice-success notice-info');
            var code = String(errorData.error_code || '');
            var showDiagnostics = smg_main_ajax.can_optimize_diagnostics === true && $('#smg-assistant-qa-diagnostics').is(':checked');
            var specificMessages = window.smgAiOps && window.smgAiOps.i18n && window.smgAiOps.i18n.errors || {};
            if (specificMessages[code] && ['provider_daily_quota_exhausted','gemini_quota_exceeded','provider_response_truncated','provider_unavailable','provider_timeout','vnext_transport_error','provider_rate_limited','elementor_content_protected'].indexOf(code) !== -1) {
                $status.addClass('notice-warning');
                $('<p></p>').text(specificMessages[code]).appendTo($status);
            } else if (['assistant_no_safe_edits','assistant_no_safe_segments','provider_numeric_fact_changed','provider_protected_content_changed'].indexOf(code)!==-1) {
                $status.addClass('notice-warning');
                $('<p/>').text(message || smg_main_ajax.i18n.optimizeRetryNotice).appendTo($status);
            } else if (Number(errorData.qa_http_status) === 504) {
                $status.addClass('notice-warning');
                $('<p></p>').text(message || smg_main_ajax.i18n.gatewayTimeout).appendTo($status);
            } else if (code === 'ai_resource_busy' || code === 'ai_user_busy' || code === 'ai_global_limit') {
                $status.addClass('notice-info');
                $('<p></p>').text(smg_main_ajax.i18n.optimizeBusyNotice || 'An optimization is still in progress. Please wait a moment before trying again.').appendTo($status);
            } else if (code === 'provider_rewrite_too_similar') {
                $status.addClass('notice-warning');
                $('<p></p>').text(smg_main_ajax.i18n.optimizeSimilarityNotice || 'We could not produce a sufficiently different version. Your original content is unchanged.').appendTo($status);
			} else if (showDiagnostics && errorData.qa_stage && (code === 'optimize_fact_ledger_incomplete' || code === 'optimize_blueprint_numeric_omission' || code === 'optimize_blueprint_unsupported_fact' || code === 'optimize_blueprint_incomplete' || code === 'optimize_blueprint_overflow' || code === 'optimize_source_context_unsupported' || code === 'optimize_source_context_overflow')) {
				$status.addClass('notice-warning');
				$('<p></p>').text(smg_main_ajax.i18n.optimizeFactualNotice || 'The generated factual brief could not be verified. Your original content was not changed.').appendTo($status);
            } else if (code === 'invalid_response' || code === 'provider_invalid_response' || code === 'optimize_blueprint_invalid' || code === 'optimize_blueprint_incomplete' || code === 'optimize_blueprint_unavailable' || code === 'gemini_empty_response' || code === 'provider_unavailable' || code === 'gemini_client_error') {
                $status.addClass('notice-warning');
                $('<p></p>').text(smg_main_ajax.i18n.optimizeServiceNotice || 'We could not prepare a new version right now. Your original content is safe. Please try again shortly.').appendTo($status);
            } else {
                $status.addClass('notice-warning');
                $('<p></p>').text(smg_main_ajax.i18n.optimizeRetryNotice || 'This optimization could not be completed. Your original content was not changed. Please try again.').appendTo($status);
            }
            if (['provider_daily_quota_exhausted','gemini_quota_exceeded'].indexOf(code)!==-1 && smg_main_ajax.assistant_settings_url) {
                $('<p/>').append($('<a/>',{href:smg_main_ajax.assistant_settings_url}).text(smg_main_ajax.i18n.assistantChangeModel || 'Change AI model')).appendTo($status);
            }
            if (!showDiagnostics && /^[a-z0-9_]{3,64}$/.test(code)) {
                var safeId = String(requestId || errorData.request_id || '');
                $('<p></p>').addClass('description').text(code + (/^[a-zA-Z0-9_-]{8,100}$/.test(safeId) ? ' · ' + safeId : '')).appendTo($status);
            }
            if (showDiagnostics) {
                var $details = $('<details open></details>').css('margin', '0 0 10px');
                $('<summary></summary>').text(smg_main_ajax.i18n.optimizeTechnicalDetails || 'Technical details').appendTo($details);
                var summary = buildOptimizeDiagnosticsSummary(errorData, requestId);
                $('<p></p>').text(summary).appendTo($details);
                if (errorData.overlap_diagnostics) {
                    $('<pre></pre>').css({whiteSpace: 'pre-wrap', overflowWrap: 'anywhere'}).text(JSON.stringify(errorData.overlap_diagnostics, null, 2)).appendTo($details);
                }
                $details.appendTo($status);
                if (typeof errorData.rejected_preview === 'string' && errorData.rejected_preview.length) {
                    var $preview = $('<details></details>').css('margin', '0 0 10px');
                    $('<summary></summary>').text(smg_main_ajax.i18n.optimizeRejectedPreview || 'View rejected draft (read-only)').appendTo($preview);
                    $('<p></p>').text(smg_main_ajax.i18n.optimizeNotSaved || 'This draft was not saved or published.').appendTo($preview);
                    $('<textarea readonly rows="12"></textarea>').css({width: '100%', boxSizing: 'border-box'}).val(errorData.rejected_preview).appendTo($preview);
                    $preview.appendTo($status);
                }
            }
            $status.show();
        }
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
        var originalTitle = '';
        var lastCheckedOptimizeSource = null;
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

        function setCurrentPostContext(postId, postStatus, postType) {
            window.currentPostId = parseInt(postId, 10) || 0;
            window.currentPostStatus = postStatus || window.currentPostStatus || '';
            var $type = $('#smg-assistant-post-type');
            if (window.currentPostId > 0 && postType) $type.val(postType);
            $type.prop('disabled', window.currentPostId > 0);
        }

        function getSelectedAssistantPostType() {
            var $selected = $('#smg-assistant-post-type option:selected');
            return $selected.length ? String($selected.val() || '') : '';
        }

        function getCurrentPostId() {
            return parseInt(window.currentPostId, 10) || 0;
        }

        function showElementorTextNotice() {
            $('#smg-elementor-text-notice').remove();
            if (!currentGutenbergBlockMap || currentGutenbergBlockMap.kind !== 'elementor') return;
            var hasText=Object.keys(currentGutenbergBlockMap.editable||{}).length>0;
            var $target=$('#wp-smg-assistant-content-wrap');
            if (!$target.length) $target=$('#smg-assistant-content');
            $('<p/>',{id:'smg-elementor-text-notice','class':hasText?'description':'notice notice-warning inline'}).text(hasText?smg_main_ajax.i18n.elementorTextNotice:smg_main_ajax.i18n.elementorNoText).insertBefore($target);
        }
        showElementorTextNotice();
        function getSerializedGutenbergBlockMap() {
            return currentGutenbergBlockMap ? JSON.stringify(currentGutenbergBlockMap) : '';
        }

        var assistantLoadSequence=0;
        function setLoadedAssistantContent(content, blockMap) {
            var sequence=++assistantLoadSequence;
            lastCheckedOptimizeSource = null;
            var nextContent = content || '';
            var $textarea = $('#smg-assistant-content');

            currentGutenbergBlockMap = blockMap && typeof blockMap === 'object' ? blockMap : null;
            showElementorTextNotice();

            // Always update the textarea first. When TinyMCE initializes later,
            // WordPress has the selected post content available instead of the
            // empty editor value rendered before the Site Health redirect.
            $textarea.val(nextContent).trigger('input').trigger('change');

            var attempts = 0;
            var maxAttempts = 40;

            function applyToTinyMce() {
                // Do not overwrite the Code textarea through a late TinyMCE init.
                // WordPress handles syncing when the user explicitly switches tabs.
                if (sequence!==assistantLoadSequence || isAssistantCodeMode()) return;
                var editor = (typeof tinymce !== 'undefined') ? tinymce.get('smg-assistant-content') : null;

                if (editor) {
                    var applyContent = function() {
                        if (sequence!==assistantLoadSequence || isAssistantCodeMode()) return;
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

        function getOptimizeAjaxResponseKind(jqXHR) {
            if (jqXHR && jqXHR.responseJSON && typeof jqXHR.responseJSON === 'object') {
                return 'json';
            }

            var responseText = jqXHR && typeof jqXHR.responseText === 'string' ? jqXHR.responseText : '';
            var trimmed = responseText.trim();
            if (!trimmed) {
                return 'empty';
            }

            try {
                JSON.parse(trimmed);
                return 'json-text';
            } catch (e) {}

            if (/^</.test(trimmed)) {
                return 'html';
            }

            return 'text';
        }

        function getOptimizeAjaxResponseBytes(jqXHR) {
            var responseText = jqXHR && typeof jqXHR.responseText === 'string' ? jqXHR.responseText : '';
            if (!responseText) {
                return 0;
            }

            if (typeof window.TextEncoder === 'function') {
                try {
                    return new window.TextEncoder().encode(responseText).length;
                } catch (e) {}
            }

            try {
                return unescape(encodeURIComponent(responseText)).length;
            } catch (e) {
                return responseText.length;
            }
        }

        function buildOptimizeAjaxTransportDiagnostics(jqXHR, textStatus) {
            var errorData = getOptimizeAjaxErrorData(jqXHR && jqXHR.responseJSON);
            if (!Object.keys(errorData).length && jqXHR && typeof jqXHR.responseText === 'string' && jqXHR.responseText.trim()) {
                try {
                    errorData = getOptimizeAjaxErrorData(JSON.parse(jqXHR.responseText));
                } catch (e) {}
            }

            var normalizedStatus = String(textStatus || '').toLowerCase();
            var allowedStatuses = ['timeout', 'parsererror', 'abort', 'error'];
            if (allowedStatuses.indexOf(normalizedStatus) === -1) {
                normalizedStatus = 'error';
            }

            var httpStatus = jqXHR && Number.isFinite(Number(jqXHR.status)) ? Number(jqXHR.status) : 0;
            var responseKind = getOptimizeAjaxResponseKind(jqXHR);

            if (!errorData.error_code) {
                if (normalizedStatus === 'timeout') {
                    errorData.error_code = 'ajax_timeout';
                } else if (normalizedStatus === 'parsererror') {
                    errorData.error_code = 'ajax_invalid_response';
                } else if (httpStatus === 0) {
                    errorData.error_code = 'ajax_network_error';
                } else {
                    errorData.error_code = 'ajax_http_error';
                }
            }

            if (!errorData.qa_stage) {
                errorData.qa_stage = 'ajax.transport';
            }
            if (!errorData.qa_http_status && httpStatus > 0) {
                errorData.qa_http_status = httpStatus;
            }

            errorData.qa_ajax_status = normalizedStatus;
            errorData.qa_response_kind = responseKind;
            errorData.qa_response_bytes = getOptimizeAjaxResponseBytes(jqXHR);

            return errorData;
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
                        setCurrentPostContext(postId, response.data.post_status, response.data.post_type);

                        var saveButtonText = getCurrentPostId() > 0
                            ? (smg_main_ajax.i18n.updatePostContinue || 'Update Post & Continue')
                            : (smg_main_ajax.i18n.saveDraftContinue || 'Save as Draft & Continue');
                        $('#smg-assistant-save-button').text(saveButtonText);

                        $('#smg-assistant-title').val(response.data.title);
                        $('#smg_focus_keyword').val(response.data.focus_keyword || '');
                        $('#smg-secondary-keywords-container').hide();
                        $('#smg-secondary-keywords-list').empty();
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

        // Delegated QA-only handler: the diagnostic control may be rendered after
        // the page initializer. Never silently abandon a visible QA control.
        $(document).off('click.smgSourceCheck', '#smg-assistant-inspect-source')
            .on('click.smgSourceCheck', '#smg-assistant-inspect-source', function(e) {
                e.preventDefault();
                var $button = $(this);
                var $out = $('#smg-assistant-source-check-result');
                var ajax = window.smg_main_ajax || {};
                // The button itself is server-rendered only in admin QA mode;
                // the PHP AJAX endpoint independently checks admin capability + nonce.
                $out.show().text('Checking source (no AI)…');
                if (!ajax.ajax_url || !ajax.nonce) {
                    $out.text('Source check unavailable: AJAX configuration is missing.');
                    return;
                }
                if ($button.prop('disabled')) return;

                var editor = getActiveAssistantEditor();
                var editorText = editor ? editor.getContent({format: 'text'}) : '';
                var editorVisibleWords = editorText.trim() ? editorText.trim().split(/\s+/).length : 0;
                var source = getAssistantLinkContent();
                var textarea = $('#smg-assistant-content').val() || '';
                $button.prop('disabled', true);
                $.ajax({
                    url: ajax.ajax_url,
                    type: 'POST',
                    dataType: 'json',
                    timeout: 15000,
                    data: {
                        action: 'smg_assistant_inspect_source',
                        nonce: ajax.nonce,
                        post_id: getCurrentPostId(),
                        content: source,
                        textarea_content: textarea,
                        block_map: getSerializedGutenbergBlockMap()
                    }
                }).done(function(resp) {
                    if (!resp || !resp.success) {
                        var message = resp && resp.data && resp.data.message ? String(resp.data.message) : 'No valid diagnostic response.';
                        $out.text('Source check failed: ' + message);
                        return;
                    }
                    var details = Object.assign({
                        tinyMce_visible: !!editor,
                        tinyMce_text_words: editorVisibleWords,
                        submitted_by: editor ? 'TinyMCE' : 'textarea'
                    }, resp.data || {});
                    if (details.source_parity_ok === false) {
                        lastCheckedOptimizeSource = null;
                    } else {
                        lastCheckedOptimizeSource = {
                            postId: getCurrentPostId(),
                            content: source,
                            hash: String(details.submitted_hash || '')
                        };
                    }
                    $out.text(JSON.stringify(details, null, 2));
                }).fail(function(xhr, status) {
                    var message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message
                        ? String(xhr.responseJSON.data.message)
                        : (status === 'timeout' ? 'Request timed out.' : 'AJAX request failed.');
                    var httpStatus = xhr && xhr.status ? ' HTTP ' + xhr.status + '.' : '';
                    $out.text('Source check unavailable:' + httpStatus + ' ' + message);
                }).always(function() {
                    $button.prop('disabled', false);
                });
            });

        function finishAsyncOptimizeRequest(requestId) {
            if (requestId !== optimizeRequestSequence) { return; }
            optimizeRequestInFlight = false;
            $assistantPage.removeClass('is-processing');
            $optimizeButton.removeAttr('aria-busy');
            var coordinatorBusy = $optimizeButton.hasClass('smg-ai-coordinated-busy') ||
                (window.SMGAIOperations && typeof window.SMGAIOperations.getActiveOperation === 'function' && window.SMGAIOperations.getActiveOperation()) ||
                (window.SMGAIOperations && typeof window.SMGAIOperations.getRemoteOperation === 'function' && window.SMGAIOperations.getRemoteOperation());
            if (!coordinatorBusy) {
                $optimizeButton.prop('disabled', false);
            }
        }

        function renderAsyncOptimizeSuccess(data) {
            data = data && typeof data === 'object' ? data : {};
            var postTitleValue = String(data.post_title || '').trim() || $('#smg-assistant-title').val();
            var urlSlug = smgEscapeHtml(data.url_slug || '');
            var seoTitle = smgEscapeHtml(data.seo_title || '');
            var metaDescription = smgEscapeHtml(data.meta_description || '');
            var ogTitle = smgEscapeHtml(data.og_title || '');
            var ogDescription = smgEscapeHtml(data.og_description || '');
            var imageAltText = smgEscapeHtml(data.image_alt_text || '');
            var suggestedTags = smgEscapeHtml(Array.isArray(data.suggested_tags) ? data.suggested_tags.join(', ') : '');
            var safePostTitleValue = smgEscapeHtml(postTitleValue);
            var siteDisplay = smgEscapeHtml(smg_main_ajax.site_url.replace(/https?:\/\//, ''));
            var reviewHtml = '<div class="smg-review-step-wrapper">' +
                '<h2 class="smg-review-step-title">' + smgEscapeHtml(smg_main_ajax.i18n.reviewOptimizationsTitle) + '</h2>' +
                '<p>' + smgEscapeHtml(smg_main_ajax.i18n.reviewOptimizationsDesc) + '</p>' +
                '<div class="smg-snippet-container"><div class="smg-snippet-preview-desktop"><div class="smg-snippet-text">' +
                '<div class="smg-snippet-url">' + siteDisplay + ' › ' + urlSlug + '</div><div class="smg-snippet-title">' + seoTitle + '</div><div class="smg-snippet-description">' + metaDescription + '</div></div></div></div>' +
                '<div class="smg-field-group"><label for="review-post-title"><strong>' + smgEscapeHtml(smg_main_ajax.i18n.postTitle) + '</strong></label><input type="text" id="review-post-title" class="large-text" value="' + safePostTitleValue + '"></div>' +
                '<input type="hidden" id="review-og-image-id" value="">' +
                '<div class="smg-field-group"><label for="review-seo-title"><strong>' + smgEscapeHtml(smg_main_ajax.i18n.seoTitle) + '</strong></label><input type="text" id="review-seo-title" class="large-text" value="' + seoTitle + '"></div>' +
                '<div class="smg-field-group"><label for="review-meta-description"><strong>' + smgEscapeHtml(smg_main_ajax.i18n.metaDescription) + '</strong></label><textarea id="review-meta-description" class="large-text" rows="3">' + metaDescription + '</textarea></div>' +
                '<div class="smg-field-group"><label for="review-og-title"><strong>' + smgEscapeHtml(smg_main_ajax.i18n.socialTitle) + '</strong></label><input type="text" id="review-og-title" class="large-text" value="' + ogTitle + '"></div>' +
                '<div class="smg-field-group"><label for="review-og-description"><strong>' + smgEscapeHtml(smg_main_ajax.i18n.socialDescription) + '</strong></label><textarea id="review-og-description" class="large-text" rows="3">' + ogDescription + '</textarea></div>' +
                '<div class="smg-field-group"><label for="review-url-slug">' + smgEscapeHtml(smg_main_ajax.i18n.friendlyURL) + '</label><input type="text" id="review-url-slug" class="large-text" value="' + urlSlug + '"></div>' +
                '<div class="smg-field-group"><label for="review-alt-text"><strong>' + smgEscapeHtml(smg_main_ajax.i18n.altText) + '</strong></label><input type="text" id="review-alt-text" class="large-text" value="' + imageAltText + '"></div>' +
                '<div class="smg-field-group"><label for="review-etiquetas">' + smgEscapeHtml(smg_main_ajax.i18n.suggestedTags) + '</label><input type="text" id="review-etiquetas" class="large-text" value="' + suggestedTags + '"></div>' +
                '<div class="smg-review-footer-actions"><button id="smg-back-to-edit" class="button">' + smgEscapeHtml(smg_main_ajax.i18n.backToEdit) + '</button><button id="smg-save-post-button" class="smg-button-gradient">' + smgEscapeHtml(getReviewSaveButtonText()) + '</button><button id="smg-publish-post-button" class="button smg-review-publish-button">' + smgEscapeHtml(smg_main_ajax.i18n.publishPost || 'Publish Post') + '</button></div></div>';
            $step1Controls.hide();
            $step2Fields.html(reviewHtml).show();
                        if (typeof data.edit_summary_message === 'string' && data.edit_summary_message) {
                            $('<div/>',{class:'notice notice-info inline'}).append($('<p/>').text(data.edit_summary_message)).prependTo($step2Fields);
                        }
            if (smg_main_ajax.can_optimize_diagnostics === true && data.qa_source_parity) {
                var $qaDetails = $('<details class="smg-optimize-qa-parity"></details>');
                $('<summary></summary>').text('QA source parity (successful Optimize)').appendTo($qaDetails);
                $('<pre></pre>').text(JSON.stringify(data.qa_source_parity, null, 2)).appendTo($qaDetails);
                $step2Fields.append($qaDetails);
            }
            $('#review-seo-title, #review-meta-description, #review-og-title, #review-og-description').each(function() { updateCharProgressBar($(this)); });
            // Preview title and body together; Back to edit restores both.
            $('#smg-assistant-title').val(postTitleValue);
            setAssistantLinkContent(data.improved_content || '');
            runAssistantAnalysis();
            $('html, body').animate({ scrollTop: 0 }, 'slow');
        }

        function getAsyncOptimizeAjaxUrl() {
            var ajaxUrl = String(smg_main_ajax.ajax_url || '');
            var explicitQaPage = smg_main_ajax.assistant_async_optimize_enabled === true &&
                smg_main_ajax.can_optimize_diagnostics === true;
            if (!explicitQaPage || !ajaxUrl) {
                return ajaxUrl;
            }

            try {
                var requestUrl = new URL(ajaxUrl, window.location.href);
                requestUrl.searchParams.set('smg_qa', '1');
                return requestUrl.toString();
            } catch (error) {
                var hashPosition = ajaxUrl.indexOf('#');
                var hash = hashPosition >= 0 ? ajaxUrl.substring(hashPosition) : '';
                var baseUrl = hashPosition >= 0 ? ajaxUrl.substring(0, hashPosition) : ajaxUrl;
                var qaParameter = /([?&])smg_qa=[^&#]*/;
                if (qaParameter.test(baseUrl)) {
                    return baseUrl.replace(qaParameter, '$1smg_qa=1') + hash;
                }
                return baseUrl + (baseUrl.indexOf('?') === -1 ? '?' : '&') + 'smg_qa=1' + hash;
            }
        }

        function runAsyncOptimize(requestId, requestData) {
            var pollTimer = null;
            var consecutivePollFailures = 0;
            var poll = function(jobId) {
                if (requestId !== optimizeRequestSequence) { return; }
                $.ajax({
                    url: getAsyncOptimizeAjaxUrl(),
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        action: 'smg_assistant_async_poll',
                        nonce: smg_main_ajax.nonce,
                        job_id: jobId,
                        smg_optimize_qa_diagnostics: requestData.smg_optimize_qa_diagnostics
                    },
                    success: function(response) {
                        if (requestId !== optimizeRequestSequence) { return; }
                        if (!response || response.success !== true || !response.data) {
                            showOptimizeError(smg_main_ajax.i18n.communicationError || 'Communication error.', '', { error_code: 'async_invalid_response', qa_stage: 'ajax.poll' });
                            finishAsyncOptimizeRequest(requestId);
                            return;
                        }
                        consecutivePollFailures = 0;
                        var state = response.data;
                        if (state.status === 'ready' && state.result) {
                            renderAsyncOptimizeSuccess(state.result);
                            finishAsyncOptimizeRequest(requestId);
                            return;
                        }
                        if (state.status === 'failed') {
                            var failed = { success: false, data: state.error || { error_code: 'async_job_failed', message: 'The asynchronous optimization failed.' } };
                            var failedData = getOptimizeAjaxErrorData(failed);
                            showOptimizeError(failedData.message || 'Optimization failed.', failedData.request_id || '', failedData);
                            finishAsyncOptimizeRequest(requestId);
                            return;
                        }
                        if (state.status === 'stalled' || state.status === 'expired') {
                            var stalled = { success: false, data: state.error || {
                                error_code: state.status === 'expired' ? 'async_job_expired' : 'async_job_stalled',
                                message: state.status === 'expired' ? 'The optimization job expired.' : 'The optimization runner did not execute the scheduled tick.'
                            } };
                            var stalledData = getOptimizeAjaxErrorData(stalled);
                            showOptimizeError(stalledData.message || 'Optimization did not start.', stalledData.request_id || '', stalledData);
                            finishAsyncOptimizeRequest(requestId);
                            return;
                        }
                        getOptimizeStatusBox().removeClass('notice-error notice-warning').addClass('notice-info').html('<p>' + smgEscapeHtml((smg_main_ajax.i18n.analyzing || 'Processing...')) + '</p>').show();
                        pollTimer = window.setTimeout(function() { poll(jobId); }, 2500);
                    },
                    error: function(jqXHR, textStatus) {
                        if (requestId !== optimizeRequestSequence) { return; }
                        // Status polling is read-only. Recover from a temporary gateway failure
                        // without starting another optimization or sending another AI request.
                        var http = Number(jqXHR && jqXHR.status || 0);
                        if ([0, 429, 500, 502, 503, 504].indexOf(http) !== -1 && consecutivePollFailures < 4) {
                            consecutivePollFailures++;
                            var delay = Math.min(12000, 1500 * Math.pow(2, consecutivePollFailures));
                            var retry = Number(jqXHR && jqXHR.getResponseHeader && jqXHR.getResponseHeader('Retry-After'));
                            if (Number.isFinite(retry) && retry > 0) delay = Math.max(delay, Math.min(60000, retry * 1000));
                            pollTimer = window.setTimeout(function() { poll(jobId); }, delay);
                            return;
                        }
                        var errorData = buildOptimizeAjaxTransportDiagnostics(jqXHR, textStatus);
                        showOptimizeError(extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError || 'Communication error.'), errorData.request_id || '', errorData);
                        finishAsyncOptimizeRequest(requestId);
                    }
                });
            };
            $.ajax({
                url: getAsyncOptimizeAjaxUrl(),
                type: 'POST',
                dataType: 'json',
                data: requestData,
                success: function(response) {
                    if (requestId !== optimizeRequestSequence) { return; }
                    if (!response || response.success !== true || !response.data || !response.data.job_id) {
                        var startData = getOptimizeAjaxErrorData(response || {});
                        showOptimizeError(startData.message || 'Could not start optimization.', startData.request_id || '', startData);
                        finishAsyncOptimizeRequest(requestId);
                        return;
                    }
                    poll(response.data.job_id);
                },
                error: function(jqXHR, textStatus) {
                    if (requestId !== optimizeRequestSequence) { return; }
                    var errorData = buildOptimizeAjaxTransportDiagnostics(jqXHR, textStatus);
                    showOptimizeError(extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError || 'Communication error.'), errorData.request_id || '', errorData);
                    finishAsyncOptimizeRequest(requestId);
                }
            });
        }

        $optimizeButton.off('click.smgOptimize').on('click.smgOptimize', function(e) {
            e.preventDefault();
            if (optimizeRequestInFlight) {
                if (typeof window.smgShowNotification === 'function') {
                    window.smgShowNotification(
                        smg_main_ajax.i18n.optimizeBusyNotice || 'An optimization is still in progress. Please wait a moment before trying again.',
                        'info'
                    );
                }
                return;
            }
            var $card = $assistantPage;
            var title = $('#smg-assistant-title').val();
            var content = getAssistantLinkContent();
            originalContent = content;
            originalTitle = title;
            var imageId = $imageIdInput.val();
            var focusKeyword = $('#smg_focus_keyword').val();
            var promptContext = $('#smg_prompt_context').val();

            if (!title.trim()) {
                window.smgShowNotification(smg_main_ajax.i18n.titleRequired || 'Title cannot be empty.', 'error');
                return;
            }

            if (!content.trim()) {
                window.smgShowNotification(currentGutenbergBlockMap && currentGutenbergBlockMap.kind === 'elementor' ? smg_main_ajax.i18n.elementorNoText : (smg_main_ajax.i18n.contentRequired || 'Content cannot be empty.'), 'error');
                return;
            }

            var qaSourceCheck = smg_main_ajax.can_optimize_diagnostics === true && $('#smg-assistant-qa-diagnostics').is(':checked');
            if (qaSourceCheck && (!lastCheckedOptimizeSource ||
                lastCheckedOptimizeSource.postId !== getCurrentPostId() ||
                content !== lastCheckedOptimizeSource.content)) {
                clearOptimizeStatus();
                getOptimizeStatusBox().addClass('notice-warning').append(
                    $('<p></p>').text('The editor content has changed or has not been checked. Run “Check source without AI” again before optimizing.')
                ).show();
                return; // No AI call on a changed or unchecked QA source.
            }

            var optimizeRequestId = ++optimizeRequestSequence;
            optimizeRequestInFlight = true;
            $optimizeButton.prop('disabled', true).attr('aria-busy', 'true');
            clearOptimizeStatus();
            $card.addClass('is-processing');

            var asyncRequestData = {
                action: 'smg_assistant_async_start',
                nonce: smg_main_ajax.nonce,
                post_id: getCurrentPostId(),
                title: title,
                content: content,
                block_map: getSerializedGutenbergBlockMap(),
                image_id: imageId,
                focus_keyword: focusKeyword,
                prompt_context: promptContext,
                smg_optimize_qa_diagnostics: qaSourceCheck ? '1' : '0',
                smg_optimize_expected_source_hash: qaSourceCheck ? lastCheckedOptimizeSource.hash : ''
            };
            if (smg_main_ajax.assistant_async_optimize_enabled === true) {
                runAsyncOptimize(optimizeRequestId, asyncRequestData);
                return;
            }

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'smg_assistant_optimize_content',
                    nonce: smg_main_ajax.nonce,
                    post_id: getCurrentPostId(),
                    title: title,
                    content: content,
                    block_map: getSerializedGutenbergBlockMap(),
                    image_id: imageId,
                    focus_keyword: focusKeyword,
                    prompt_context: promptContext,
                    smg_optimize_qa_diagnostics: qaSourceCheck ? '1' : '0',
                    smg_optimize_expected_source_hash: qaSourceCheck ? lastCheckedOptimizeSource.hash : ''
                },
                success: function(response, textStatus, jqXHR) {
                    if (optimizeRequestId !== optimizeRequestSequence) {
                        return;
                    }
                    if (!response || typeof response !== 'object' || typeof response.success !== 'boolean') {
                        var invalidResponseData = buildOptimizeAjaxTransportDiagnostics(jqXHR, 'parsererror');
                        invalidResponseData.error_code = 'ajax_invalid_response';
                        showOptimizeError(
                            smg_main_ajax.i18n.communicationError || 'Communication error.',
                            '',
                            invalidResponseData
                        );
                        return;
                    }

                    if (response.success) {
                        var data = response.data;
                        var saveButtonText = getReviewSaveButtonText();
                        // Present the provider title for explicit editor review before saving.
                        var postTitleValue = String(data.post_title || '').trim() || $('#smg-assistant-title').val();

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

                            <div class="smg-field-group"><label for="review-post-title"><strong>${smgEscapeHtml(smg_main_ajax.i18n.postTitle)}</strong></label><input type="text" id="review-post-title" class="large-text" value="${safePostTitleValue}"></div>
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
                        if (typeof data.edit_summary_message === 'string' && data.edit_summary_message) {
                            $('<div/>',{class:'notice notice-info inline'}).append($('<p/>').text(data.edit_summary_message)).prependTo($step2Fields);
                        }

                        // Never show internal telemetry in the normal interface.
                        // Only an authorized admin who explicitly enabled QA may see it.
                        if (qaSourceCheck && smg_main_ajax.can_optimize_diagnostics === true && data.qa_source_parity) {
                            var $qaDetails = $('<details class="smg-optimize-qa-parity"></details>');
                            $('<summary></summary>').text('QA source parity (successful Optimize)').appendTo($qaDetails);
                            $('<pre></pre>').text(JSON.stringify(data.qa_source_parity, null, 2)).appendTo($qaDetails);
                            $step2Fields.append($qaDetails);
                        }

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

                        // Preview title and body together; Back to edit restores both.
            $('#smg-assistant-title').val(postTitleValue);
                        setAssistantLinkContent(data.improved_content || '');
                        runAssistantAnalysis();

                        $('html, body').animate({ scrollTop: 0 }, 'slow');

                    } else {
                        var responseData = getOptimizeAjaxErrorData(response);
                        var responseMessage = responseData.message || 'Unknown error';
                        showOptimizeError(responseMessage, responseData.request_id || '', responseData);
                    }
                },
                error: function(jqXHR, textStatus) {
                    if (optimizeRequestId !== optimizeRequestSequence) {
                        return;
                    }
                    var message = extractAjaxErrorMessage(
                        jqXHR,
                        smg_main_ajax.i18n.communicationError || 'Communication error.'
                    );
                    var errorData = buildOptimizeAjaxTransportDiagnostics(jqXHR, textStatus);
                    showOptimizeError(message, errorData.request_id || '', errorData);

                    // The inline notice already explains the failure. Do not display
                    // a second toast with provider diagnostics or a raw Request ID.
                },
                complete: function() {
                    if (optimizeRequestId !== optimizeRequestSequence) {
                        return;
                    }
                    optimizeRequestInFlight = false;
                    $card.removeClass('is-processing');
                    $optimizeButton.removeAttr('aria-busy');
                    // If the global coordinator still owns a local/remote AI
                    // operation, let it restore the button. Otherwise restore it
                    // here so this guard is also self-contained when the
                    // coordinator is unavailable.
                    var coordinatorBusy = $optimizeButton.hasClass('smg-ai-coordinated-busy') ||
                        (window.SMGAIOperations && typeof window.SMGAIOperations.getActiveOperation === 'function' && window.SMGAIOperations.getActiveOperation()) ||
                        (window.SMGAIOperations && typeof window.SMGAIOperations.getRemoteOperation === 'function' && window.SMGAIOperations.getRemoteOperation());
                    if (!coordinatorBusy) {
                        $optimizeButton.prop('disabled', false);
                    }
                }
            });
        });

        // Bind the primary optimization action before the initial post-list request.
        // This keeps the Optimize button functional even if another plugin or an
        // unexpected admin AJAX prefilter breaks the auxiliary post-list request.
        loadPostsForEditing();

        $step2Fields.on('click', '#smg-back-to-edit', function() {
            setAssistantLinkContent(originalContent);
            $('#smg-assistant-title').val(originalTitle);
            runAssistantAnalysis();
            $step2Fields.hide().empty();
            $step1Controls.show();
        });

        $step2Fields.on('input', '#review-post-title', function() {
            $('#smg-assistant-title').val($(this).val());
        });
        $('#smg-assistant-title').on('input.smgReviewTitle', function() {
            if ($step2Fields.is(':visible')) $('#review-post-title').val($(this).val());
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
                    ...($('#smg_focus_keyword').is(':enabled') ? { focus_keyword: String($('#smg_focus_keyword').val() || '') } : {}),
                    post_id: currentId,
                    post_type: getSelectedAssistantPostType(),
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
                        setCurrentPostContext(response.data.post_id, response.data.post_status, response.data.post_type);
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
                    ...($('#smg_focus_keyword').is(':enabled') ? { focus_keyword: String($('#smg_focus_keyword').val() || '') } : {}),
                    post_id: getCurrentPostId(),
                    post_type: getSelectedAssistantPostType(),
                    post_title: title,
                    content: content,
                    block_map: getSerializedGutenbergBlockMap(),
                    image_id: imageId,
                    schema_data: JSON.stringify(schemaGraphs)
                },
                success: function(response) {
                    if (response.success) {
                        setCurrentPostContext(response.data.post_id, response.data.post_status, response.data.post_type);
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
            $('#smg-faq-inline-error').remove();

            function showFaqInlineError(message, requestId) {
                var safeMessage = smgStringValue(message || 'FAQ generation failed.');
                var safeRequestId = smgStringValue(requestId || '');
                if (safeRequestId && safeMessage.indexOf(safeRequestId) === -1) {
                    safeMessage += ' Request ID: ' + safeRequestId;
                }

                var $notice = $('<div>')
                    .attr('id', 'smg-faq-inline-error')
                    .addClass('notice notice-error inline smg-faq-inline-error')
                    .append($('<p>').text(safeMessage));
                $btn.after($notice);
            }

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
                        $('#smg-faq-inline-error').remove();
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
                            var requestId = response.data && response.data.request_id ? response.data.request_id : '';
                            showFaqInlineError(msg, requestId);
                            window.smgShowNotification('Error: ' + msg, 'error');
                            $btn.prop('disabled', false); // Reactivar en este caso
                            $icon.removeClass('smg-spin').addClass('dashicons-format-chat');
                        }
                    }
                },
                error: function(jqXHR) {
                    // Error de Comunicación (ej. 500)
                    var msg = extractAjaxErrorMessage(jqXHR, smg_main_ajax.i18n.communicationError);
                    var requestId = jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data ? smgStringValue(jqXHR.responseJSON.data.request_id || '') : '';
                    showFaqInlineError(msg, requestId);
                    window.smgShowNotification(msg, 'error');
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
                        setCurrentPostContext(postId, response.data.post_status, response.data.post_type);

                        var saveButtonText = getCurrentPostId() > 0
                            ? (smg_main_ajax.i18n.updatePostContinue || 'Update Post & Continue')
                            : (smg_main_ajax.i18n.saveDraftContinue || 'Save as Draft & Continue');
                        $('#smg-assistant-save-button').text(saveButtonText);

                        $('#smg-assistant-title').val(response.data.title);
                        $('#smg_focus_keyword').val(response.data.focus_keyword || '');
                        $('#smg-secondary-keywords-container').hide();
                        $('#smg-secondary-keywords-list').empty();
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
