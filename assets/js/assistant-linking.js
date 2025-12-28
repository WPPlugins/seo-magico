/**
 * @file assistant-linking.js
 * @description Manages the Link Assistant WIDGET inside the Content Assistant page.
 * Fetches suggestions and inserts links directly into the TinyMCE editor.
 */
(function($) {
    'use strict';

    // Función para validar una URL (http:// o https://)
    function isValidHttpUrl(string) {
        try {
            const url = new URL(string);
            return url.protocol === "http:" || url.protocol === "https:";
        } catch (_) {
            return false;
        }
    }

    $(document).ready(function() {
        var $assistantWidget = $('#smg-link-assistant');
        if (!$assistantWidget.length) {
            // No estamos en la página del Asistente de Contenido
            return;
        }

        var $analyzeButton = $assistantWidget.find('.smg-la-analyze');
        var $loader = $assistantWidget.find('.smg-la-loader');
        var $resultsContainer = $assistantWidget.find('.smg-la-results');
        
        // Tratar de obtener smg_link_assistant, si no, usar smg_main_ajax como fallback
        var ajaxData = (typeof smg_link_assistant !== 'undefined') ? smg_link_assistant : smg_main_ajax;
        var i18n = (ajaxData && ajaxData.i18n) ? ajaxData.i18n : {};
        var nonce = (typeof smg_main_ajax !== 'undefined') ? smg_main_ajax.nonce : $assistantWidget.data('nonce');

        // 1. ANÁLISIS DE ENLACES
        $analyzeButton.on('click', function() {
            var $btn = $(this);
            var editorContent = '';

            if (typeof tinymce !== 'undefined' && tinymce.get('smg-assistant-content')) {
                editorContent = tinymce.get('smg-assistant-content').getContent();
            } else {
                window.smgShowNotification('Error: Editor not found.', 'error');
                return;
            }
            
            var postId = 0;
            if (typeof window.currentPostId !== 'undefined') {
                postId = window.currentPostId;
            } else {
                postId = $assistantWidget.data('post-id') || 0;
            }

            $btn.prop('disabled', true).text(i18n.analyzing || 'Analyzing...');
            $loader.show();
            $resultsContainer.empty().hide();

            $.ajax({
                url: ajaxData.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_get_linking_suggestions',
                    nonce: nonce,
                    post_id: postId,
                    content: editorContent
                },
                success: function(response) {
                    if (response.success) {
                        if (response.data.suggestions && response.data.suggestions.length > 0) {
                            renderSuggestions(response.data.suggestions);
                        } else {
                            // FIX: Removed inline style, added class
                            $resultsContainer.html('<p class="smg-la-no-results">' + (i18n.no_sug || 'No suggestions found.') + '</p>');
                        }
                    } else {
                        var msg = (response.data && response.data.message) ? response.data.message : (i18n.error || 'Error');
                        window.smgShowNotification(msg, 'error');
                        // FIX: Removed inline style, added class
                        $resultsContainer.html('<p class="smg-error-text smg-la-no-results">' + msg + '</p>');
                    }
                },
                error: function() {
                    window.smgShowNotification('Communication error.', 'error');
                    // FIX: Removed inline style, added class
                    $resultsContainer.html('<p class="smg-error-text smg-la-no-results">Communication error.</p>');
                },
                complete: function() {
                    $btn.prop('disabled', false).text('Analyze Links');
                    $loader.hide();
                    $resultsContainer.show();
                }
            });
        });

        // 2. RENDERIZAR SUGERENCIAS (con el campo personalizado)
        function renderSuggestions(suggestions) {
            $resultsContainer.empty();
            
            $.each(suggestions, function(i, suggestion) {
                var anchor = suggestion.anchor;
                var $group = $('<div class="smg-la-group"></div>');
                // Usar i18n de smg_main_ajax si el de smg_link_assistant no tiene 'linkPhrase'
                var linkPhraseText = (i18n.linkPhrase || (smg_main_ajax.i18n && smg_main_ajax.i18n.linkPhrase) || 'Link phrase:');
                $group.append('<div class="smg-la-title">' + linkPhraseText + ' "' + anchor + '"</div>');
                
                var $list = $('<div class="smg-la-list"></div>');

                $.each(suggestion.targets, function(j, target) {
                    var linkIcon = target.type === 'external' ? '<span class="dashicons dashicons-external" title="External"></span>' : '';
                    var $item = $(`
                        <div class="smg-item">
                            <a href="${target.link}" target="_blank">${linkIcon}${target.title}</a>
                            <button class="smg-insert-btn smg-insert-suggestion-btn" 
                                    data-anchor="${escape(anchor)}" 
                                    data-url="${target.link}"
                                    data-is-external="${target.type === 'external'}">
                                ${i18n.insert || 'Insert'}
                            </button>
                        </div>
                    `);
                    $list.append($item);
                });

                // --- AÑADIR CAMPO PERSONALIZADO (FIX: Removed inline styles) ---
                var $customItem = $(`
                    <div class="smg-item smg-target-item--custom smg-la-custom-item">
                        <input type="url" class="smg-custom-link-input large-text" placeholder="Pegá una URL personalizada (https://...)" >
                        <button class="smg-insert-btn smg-insert-custom-link-button" 
                                data-anchor="${escape(anchor)}" 
                                data-is-external="true"
                                disabled>
                            ${i18n.insert || 'Insert'}
                        </button>
                    </div>
                `);
                $list.append($customItem);
                // --- FIN ---

                $group.append($list);
                $resultsContainer.append($group);
            });
        }

        // 3. VALIDAR URL PERSONALIZADA
        $resultsContainer.on('input keyup', '.smg-custom-link-input', function() {
            var $input = $(this);
            var $button = $input.next('.smg-insert-custom-link-button');
            var url = $input.val();
            
            if (isValidHttpUrl(url.trim())) {
                $button.prop('disabled', false);
            } else {
                $button.prop('disabled', true);
            }
        });

        // 4. MANEJADOR DE INSERCIÓN
        $resultsContainer.on('click', '.smg-insert-suggestion-btn, .smg-insert-custom-link-button', function() {
            var $btn = $(this);
            var anchor = unescape($btn.data('anchor'));
            var url, isExternal, rel;

            if ($btn.hasClass('smg-insert-custom-link-button')) {
                url = $btn.prev('.smg-custom-link-input').val();
            } else {
                url = $btn.data('url');
            }
            
            isExternal = $btn.data('is-external') === true;
            rel = isExternal ? ' rel="noopener noreferrer nofollow"' : '';

            var editor = tinymce.get('smg-assistant-content');
            if (!editor) {
                window.smgShowNotification('Error: Editor not found.', 'error');
                return;
            }

            var content = editor.getContent();
            var linkHtml = `<a href="${url}"${rel}>${anchor}</a>`;

            // Reemplazar solo la primera instancia
            var newContent = content.replace(anchor, linkHtml);

            var i18n_main = (smg_main_ajax && smg_main_ajax.i18n) ? smg_main_ajax.i18n : {};

            if (newContent === content) {
                window.smgShowNotification(i18n_main.linkError || 'Could not insert link. Phrase not found or already linked.', 'error');
                $btn.text(i18n_main.retry || 'Retry');
            } else {
                editor.setContent(newContent);
                window.smgShowNotification(i18n_main.linkSuccess || 'Link inserted!', 'success');
                
                $btn.closest('.smg-la-list').find('.smg-insert-btn').text(i18n.inserted || 'Inserted').prop('disabled', true);
                
                if(window.runAssistantAnalysis) {
                    window.runAssistantAnalysis();
                }
            }
        });

    });

})(jQuery);