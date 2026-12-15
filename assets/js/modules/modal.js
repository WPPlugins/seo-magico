/**
 * @file modal.js
 * @description Manages all functionality of the editing modal for posts and images.
 */
(function($) {
    'use strict';

    function smgModalAjaxError(jqXHR, fallback, response) {
        if (window.SMGAIOperations && typeof window.SMGAIOperations.getErrorMessage === 'function') {
            return window.SMGAIOperations.getErrorMessage(jqXHR, response || null, fallback);
        }
        if (response && response.data && response.data.message) {
            return response.data.message;
        }
        if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
            return jqXHR.responseJSON.data.message;
        }
        return fallback;
    }

    function smgMetadataRequestError(jqXHR, response, fallback) {
        var errorData = response && response.data ? response.data : null;
        var message = smgModalAjaxError(jqXHR, fallback, response);
        var details = '';

        if (!errorData && jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data) {
            errorData = jqXHR.responseJSON.data;
        }
        if (window.SMGAIOperations && typeof window.SMGAIOperations.formatMetadataQADiagnostics === 'function') {
            details = window.SMGAIOperations.formatMetadataQADiagnostics(errorData, jqXHR && jqXHR.status);
        }

        return message + details;
    }

    $(document).ready(function() {
        var $modal = $('#smg-modal-editor');
        if (!$modal.length) return;

        var currentPostId = 0;
        var currentArchiveId = 0;
        var currentArchiveType = '';
        var currentAttachmentId = 0;
        // --- INICIO DE LA MODIFICACIÓN (E-commerce) ---
        var currentProductId = 0;

        function notifyProductModalUnavailable() {
            if (window.smgShowNotification) {
                window.smgShowNotification('Product metadata modal is not available in this version.', 'error');
            }
        }

        function smgI18n(key, fallback) {
            return (smg_main_ajax && smg_main_ajax.i18n && smg_main_ajax.i18n[key]) ? smg_main_ajax.i18n[key] : fallback;
        }

        function isGeminiReady() {
            return !(window.smg_main_ajax && smg_main_ajax.gemini_ready === false);
        }

        function notifyGeminiRequired() {
            if (window.smgShowNotification) {
                window.smgShowNotification(smgI18n('geminiRequiredForGeneration', 'Connect Gemini in SEO Magic Settings to use AI generation. Manual editing remains available.'), 'info');
            }
        }

        function gateAiGenerationControls($container) {
            if (isGeminiReady()) {
                return;
            }

            var message = smgI18n('geminiRequiredForGeneration', 'Connect Gemini in SEO Magic Settings to use AI generation. Manual editing remains available.');
            $container.find('.smg-generate-in-modal-button, .smg-generate-all-button, .smg-generate-image-in-modal-button, .smg-generate-image-field-button')
                .prop('disabled', true)
                .attr('aria-disabled', 'true')
                .attr('title', message);

            if (!$container.find('.smg-gemini-required-notice').length) {
                $('<p/>', { 'class': 'notice notice-info smg-gemini-required-notice', text: message }).prependTo($container);
            }
        }

        function normalizeMetaValue(value) {
            return $('<div/>').html(value === undefined || value === null ? '' : String(value)).text().replace(/\s+/g, ' ').trim().toLowerCase();
        }

        function escapeMetaValue(value) {
            return $('<div/>').text(value === undefined || value === null ? '' : String(value)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        function prepareMetadataForForm(meta, fields) {
            var prepared = {};
            meta = meta && typeof meta === 'object' ? meta : {};
            fields.forEach(function(field) {
                prepared[field] = escapeMetaValue(meta[field]);
            });
            return prepared;
        }

        function hasAllMetadata(meta, fields) {
            meta = meta || {};
            for (var i = 0; i < fields.length; i++) {
                if (normalizeMetaValue(meta[fields[i]] || '') === '') {
                    return false;
                }
            }
            return true;
        }

        function metadataIsSame(newMeta, oldMeta, fields) {
            newMeta = newMeta || {};
            oldMeta = oldMeta || {};
            for (var i = 0; i < fields.length; i++) {
                if (normalizeMetaValue(newMeta[fields[i]] || '') !== normalizeMetaValue(oldMeta[fields[i]] || '')) {
                    return false;
                }
            }
            return true;
        }

        function buildContextualAllButton(meta, fields, cssClass) {
            var mode = hasAllMetadata(meta, fields) ? 'regenerate' : 'generate';
            var label = mode === 'regenerate' ? smgI18n('regenerateAll', 'Regenerate All with AI') : smg_main_ajax.i18n.generateAll;
            return '<button class="smg-button-gradient ' + cssClass + '" data-field="all" data-generation-mode="' + mode + '">' + label + '</button>';
        }

        function updateContextualAllButton() {
            var context = $modal.data('context');
            var meta;
            var fields;
            var $button;
            if (context === 'image') {
                fields = ['title', 'alt_text', 'caption', 'description'];
                meta = getCurrentImageMetadata();
                $button = $modal.find('.smg-generate-image-in-modal-button');
            } else if (context === 'archive') {
                fields = ['meta_description'];
                meta = getCurrentArchiveMetadata();
                $button = $modal.find('.smg-generate-all-button');
            } else if (context === 'post') {
                fields = getPostMetadataFields();
                meta = getCurrentPostMetadata();
                $button = $modal.find('.smg-generate-all-button');
            } else {
                return;
            }
            if (!$button.length) {
                return;
            }
            var mode = hasAllMetadata(meta, fields) ? 'regenerate' : 'generate';
            $button.attr('data-generation-mode', mode).text(mode === 'regenerate' ? smgI18n('regenerateAll', 'Regenerate All with AI') : smg_main_ajax.i18n.generateAll);
        }

        function triggerMetadataFieldChange($field) {
            $field.trigger('input').trigger('change').trigger('keyup');
            $modal.find('.smg-modal-save').prop('disabled', false);
            updateContextualAllButton();
        }

        function getPostMetadataFields() {
            return ['meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description'];
        }

        function getCurrentPostMetadata() {
            return {
                meta_title: $('#smg-meta-title').val() || '',
                meta_description: $('#smg-meta-description').val() || '',
                og_title: $('#smg-og-title').val() || '',
                og_description: $('#smg-og-description').val() || '',
                twitter_title: $('#smg-twitter-title').val() || '',
                twitter_description: $('#smg-twitter-description').val() || ''
            };
        }

        function getCurrentArchiveMetadata() {
            return { meta_description: $('#smg-meta-description').val() || '' };
        }

        function getCurrentImageMetadata() {
            return {
                title: $('#smg-image-title').val() || '',
                alt_text: $('#smg-image-alt-text').val() || '',
                caption: $('#smg-image-caption').val() || '',
                description: $('#smg-image-description').val() || ''
            };
        }

        function notifySameSuggestion() {
            if (window.smgShowNotification) {
                window.smgShowNotification(smgI18n('sameSuggestion', 'The AI returned the same suggestion. You can try again or edit the fields manually.'), 'info');
            }
        }
        // --- FIN DE LA MODIFICACIÓN ---

        $modal.on('click', '.smg-modal-close, .smg-modal-cancel', function(e) {
            e.preventDefault();
            $modal.hide();
        });

        $modal.on('click', '.smg-modal-save', function() {
            var $saveButton = $(this);
            $saveButton.text(smg_main_ajax.i18n.saving).prop('disabled', true);
            var context = $modal.data('context');
            var data;


            if (context === 'post') {
                if ($modal.find('#smg-modal-body .smg-modal-form-fields :input.large-text').length !== 6) {
                    $saveButton.text(smg_main_ajax.i18n.saveChanges).prop('disabled', false);
                    return;
                }
                data = {
                    action: 'smg_save_post_meta', nonce: smg_main_ajax.nonce, post_id: currentPostId,
                    metadata: getCurrentPostMetadata()
                };
            } else if (context === 'archive') {
                data = {
                    action: 'smg_save_archive_meta', nonce: smg_main_ajax.nonce, archive_id: currentArchiveId, archive_type: currentArchiveType,
                    metadata: { 'meta_description': $('#smg-meta-description').val() }
                };
            // --- INICIO DE LA MODIFICACIÓN (E-commerce) ---
            } else if (context === 'product') {
                notifyProductModalUnavailable();
                $saveButton.text(smg_main_ajax.i18n.saveChanges).prop('disabled', false);
                return;
            // --- FIN DE LA MODIFICACIÓN ---
            } else if (context === 'image') {
                data = {
                    action: 'smg_save_image_meta', nonce: smg_main_ajax.nonce, attachment_id: currentAttachmentId,
                    metadata: { 'title': $('#smg-image-title').val(), 'alt_text': $('#smg-image-alt-text').val(), 'caption': $('#smg-image-caption').val(), 'description': $('#smg-image-description').val() }
                };
            } else { 
                $saveButton.text(smg_main_ajax.i18n.saveChanges).prop('disabled', false); 
                return; 
            }

            $.ajax({
                url: smg_main_ajax.ajax_url, type: 'POST', data: data,
                success: function(response) {
                    if (response.success) {
                        $modal.hide();
                        if (window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.dataSavedSuccess, 'success');
                        
                        // Recargar la tabla correspondiente
                        if ((context === 'post' || context === 'archive') && window.smgLoadPosts) { 
                            window.smgLoadPosts(); 
                        } else if (context === 'image' && window.smgLoadMedia) {
                            window.smgLoadMedia();
                        // --- INICIO DE LA MODIFICACIÓN (E-commerce) ---
                        } else if (context === 'product' && window.smgLoadWooProducts) {
                            window.smgLoadWooProducts();
                        // --- FIN DE LA MODIFICACIÓN ---
                        }
                        
                    } else { 
                        if (window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.errorSavingData.replace('{message}', response.data.message), 'error'); 
                    }
                },
                error: function(jqXHR) {
                    if (window.smgShowNotification) window.smgShowNotification(smgModalAjaxError(jqXHR, smg_main_ajax.i18n.communicationError), 'error');
                },
                complete: function() { 
                    $saveButton.text(smg_main_ajax.i18n.saveChanges).prop('disabled', false); 
                }
            });
        });

        function updateCharCounter($field, rules) {
            // ... (Esta función no cambia) ...
            if (!$field.length || !rules) return;
            var $counter = $field.closest('.smg-field-group').find('.char-counter');
            if (!$counter.length) return;
            var length = $field.val().length;
            var message = '';
            var status = 'neutral';
            var min = parseInt(rules.min, 10);
            var max = parseInt(rules.max, 10);
            if (length === 0) { message = 'Empty'; status = 'neutral'; } 
            else if (length > max) { message = 'Too long (' + length + '/' + max + ')'; status = 'warn'; } 
            else if (length < min) { message = 'Too short (' + length + '/' + min + ')'; status = 'warn'; } 
            else { message = 'Ideal (' + length + ')'; status = 'good'; }
            $counter.removeClass('warn good neutral').addClass(status).text(message);
        }

        $('body').on('keyup input change', '#smg-modal-body input.large-text, #smg-modal-body textarea.large-text', function() {
            var context = $modal.data('context');
            if (context === 'post' || context === 'product' || context === 'archive') {
                var rules = { min: $(this).data('min'), max: $(this).data('max') };
                updateCharCounter($(this), rules);
            }
            updateContextualAllButton();
        });

        // --- Función reutilizable para el formulario de metadatos (para Posts y Products) ---
        function getPostFieldsHtml(meta) {
            meta = prepareMetadataForForm(meta, getPostMetadataFields());
            var formHtml = '<div class="smg-modal-generate-all">' +
                buildContextualAllButton(meta, getPostMetadataFields(), 'smg-generate-all-button') +
                '</div>' +
                '<div class="smg-modal-form-fields">' +
                
                
             '<div class="smg-field-group"><label for="smg-meta-title">Meta Title</label><div class="smg-input-wrapper"><input type="text" id="smg-meta-title" value="' + meta.meta_title + '" class="large-text" data-min="50" data-max="60"><button class="button icon smg-generate-in-modal-button" title="Generate" data-field="meta_title"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div><div class="char-counter"></div></div>' +
                '<div class="smg-field-group"><label for="smg-meta-description">Meta Description</label><div class="smg-input-wrapper"><textarea id="smg-meta-description" rows="3" class="large-text" data-min="120" data-max="160">' + meta.meta_description + '</textarea><button class="button icon smg-generate-in-modal-button" title="Generate" data-field="meta_description"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div><div class="char-counter"></div></div>' +
                '<div class="smg-field-group"><label for="smg-og-title">Facebook Title</label><div class="smg-input-wrapper"><input type="text" id="smg-og-title" value="' + meta.og_title + '" class="large-text" data-min="60" data-max="70"><button class="button icon smg-generate-in-modal-button" title="Generate" data-field="og_title"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div><div class="char-counter"></div></div>' +
                '<div class="smg-field-group"><label for="smg-og-description">Facebook Description</label><div class="smg-input-wrapper"><textarea id="smg-og-description" rows="3" class="large-text" data-min="110" data-max="140">' + meta.og_description + '</textarea><button class="button icon smg-generate-in-modal-button" title="Generate" data-field="og_description"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div><div class="char-counter"></div></div>' +
                '<div class="smg-field-group"><label for="smg-twitter-title">Twitter Title</label><div class="smg-input-wrapper"><input type="text" id="smg-twitter-title" value="' + meta.twitter_title + '" class="large-text" data-min="1" data-max="70"><button class="button icon smg-generate-in-modal-button" title="Generate" data-field="twitter_title"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div><div class="char-counter"></div></div>' +
                '<div class="smg-field-group"><label for="smg-twitter-description">Twitter Description</label><div class="smg-input-wrapper"><textarea id="smg-twitter-description" rows="3" class="large-text" data-min="110" data-max="120">' + meta.twitter_description + '</textarea><button class="button icon smg-generate-in-modal-button" title="Generate" data-field="twitter_description"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div><div class="char-counter"></div></div>' +
                
                
                '</div>';
            return formHtml;
        }

        function getArchiveFieldsHtml(meta) {
            meta = prepareMetadataForForm(meta, ['meta_description']);
            return '<div class="smg-modal-generate-all">' +
                buildContextualAllButton(meta, ['meta_description'], 'smg-generate-all-button') +
                '</div>' +
                '<div class="smg-modal-form-fields">' +
                '<div class="smg-field-group"><label for="smg-meta-description">Meta Description</label><div class="smg-input-wrapper"><textarea id="smg-meta-description" rows="3" class="large-text" data-min="120" data-max="160">' + (meta.meta_description || '') + '</textarea><button class="button icon smg-generate-in-modal-button" title="Generate" data-field="meta_description"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div><div class="char-counter"></div></div>' +
                '</div>';
        }
        
        // --- Función para abrir el modal de POSTS ---
        function openAndPopulatePostModal(postId, postTitle) {
            currentPostId = postId;
            $modal.data('context', 'post');
            $('#smg-modal-title').text(smg_main_ajax.i18n.editing.replace('{title}', postTitle));
            $modal.show();
            $('#smg-modal-body').html('<p class="smg-loading-indicator">' + smg_main_ajax.i18n.loadingData + '</p>');
            $.ajax({
                url: smg_main_ajax.ajax_url, type: 'POST', data: { action: 'smg_get_post_meta', nonce: smg_main_ajax.nonce, post_id: currentPostId },
                success: function(response) {
                    if(response.success) {
                        var formHtml = getPostFieldsHtml(response.data); // Usar la función reutilizable
                        $('#smg-modal-body').html(formHtml);
                        gateAiGenerationControls($('#smg-modal-body'));
                        $('#smg-modal-body').find('input.large-text, textarea.large-text').each(function() {
                            var rules = { min: $(this).data('min'), max: $(this).data('max') };
                            updateCharCounter($(this), rules);
                        });
                    } else { 
                        var message = response.data && response.data.message ? response.data.message : smg_main_ajax.i18n.errorLoadingMetadata;
                        $('#smg-modal-body').empty().append($('<p/>', { 'class': 'smg-error-text', text: message }));
                    }
                },
                error: function(jqXHR) {
                    var message = smgModalAjaxError(jqXHR, smg_main_ajax.i18n.communicationError);
                    $('#smg-modal-body').empty().append($('<p/>', { 'class': 'smg-error-text', text: message }));
                }
            });
        }
        $('body').on('click', '.smg-edit-button', function(e) { e.preventDefault(); openAndPopulatePostModal($(this).data('id'), $(this).data('title')); });

        function openAndPopulateArchiveModal(archiveId, archiveType, archiveTitle) {
            currentArchiveId = archiveId;
            currentArchiveType = archiveType;
            $modal.data('context', 'archive');
            $('#smg-modal-title').text(smg_main_ajax.i18n.editing.replace('{title}', archiveTitle));
            $modal.show();
            $('#smg-modal-body').html('<p class="smg-loading-indicator">' + smg_main_ajax.i18n.loadingData + '</p>');
            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'smg_get_archive_meta', nonce: smg_main_ajax.nonce, archive_id: currentArchiveId, archive_type: currentArchiveType },
                success: function(response) {
                    if(response.success) {
                        $('#smg-modal-body').html(getArchiveFieldsHtml(response.data));
                        gateAiGenerationControls($('#smg-modal-body'));
                        $('#smg-modal-body').find('textarea.large-text').each(function() {
                            var rules = { min: $(this).data('min'), max: $(this).data('max') };
                            updateCharCounter($(this), rules);
                        });
                    } else {
                        $('#smg-modal-body').html('<p class="smg-error-text">' + smg_main_ajax.i18n.errorLoadingMetadata + '</p>');
                    }
                },
                error: function() {
                    $('#smg-modal-body').html('<p class="smg-error-text">' + smg_main_ajax.i18n.communicationError + '</p>');
                }
            });
        }
        $('body').on('click', '.smg-archive-edit-button', function(e) {
            e.preventDefault();
            openAndPopulateArchiveModal($(this).data('id'), $(this).data('archiveType'), $(this).data('title'));
        });
        
        // --- INICIO DE LA MODIFICACIÓN (E-commerce) ---
        // --- Función para abrir el modal de PRODUCTOS ---
        function openAndPopulateProductModal(productId, productTitle) {
            currentProductId = productId;
            notifyProductModalUnavailable();
        }
        // Registrar el clic para el botón de editar de Woo
        $('body').on('click', '.smg-woo-edit-button', function(e) { 
            e.preventDefault(); 
            openAndPopulateProductModal($(this).data('id'), $(this).data('title')); 
        });
        // --- FIN DE LA MODIFICACIÓN ---

        $modal.on('click', '.smg-generate-in-modal-button, .smg-generate-all-button', function(e) {
            if (!isGeminiReady()) {
                e.preventDefault();
                notifyGeminiRequired();
                return;
            }
            var context = $modal.data('context');
            if (context !== 'post' && context !== 'product' && context !== 'archive') return;
            if (context === 'product') {
                notifyProductModalUnavailable();
                return;
            }
            var id_to_send = (context === 'archive') ? currentArchiveId : currentPostId;
            var ajax_action = (context === 'archive') ? 'smg_generate_archive_in_modal' : 'smg_generate_in_modal';
            var currentMeta = (context === 'archive') ? getCurrentArchiveMetadata() : getCurrentPostMetadata();
            
            var $btn = $(this),
                fieldId = $btn.data('field'),
                originalHtml = $btn.html(),
                generationMode = fieldId === 'all' ? ($btn.attr('data-generation-mode') || 'generate') : 'generate',
                beforeMeta = $.extend({}, currentMeta),
                compareFields = (context === 'archive') ? ['meta_description'] : getPostMetadataFields(),
                $allBtns = $modal.find('.smg-generate-in-modal-button, .smg-modal-save, .smg-generate-all-button');
            
            $allBtns.prop('disabled', true);
            if (fieldId === 'all') {
                $btn.text(smgI18n('processing', 'Processing...'));
            } else {
                $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-update smg-spin');
            }
            
            $.ajax({
                url: smg_main_ajax.ajax_url, 
                type: 'POST', 
                data: { 
                    action: ajax_action,
                    nonce: smg_main_ajax.nonce, 
                    post_id: id_to_send,
                    archive_id: id_to_send,
                    archive_type: currentArchiveType,
                    field_id: fieldId,
                    generation_mode: generationMode,
                    current_metadata: currentMeta
                },
               success: function(response) {
                    if (response.success) {
                        if (fieldId === 'all') {
                            var meta = response.data.metadata;
                            if (response.data.same_suggestion || (generationMode === 'regenerate' && metadataIsSame(meta, beforeMeta, compareFields))) {
                                notifySameSuggestion();
                                return;
                            }
                            if (meta) {
                                if(meta.meta_title !== undefined) triggerMetadataFieldChange($('#smg-meta-title').val(meta.meta_title));
                                if(meta.meta_description !== undefined) triggerMetadataFieldChange($('#smg-meta-description').val(meta.meta_description));
                                if(meta.og_title !== undefined) triggerMetadataFieldChange($('#smg-og-title').val(meta.og_title));
                                if(meta.og_description !== undefined) triggerMetadataFieldChange($('#smg-og-description').val(meta.og_description));
                                if(meta.twitter_title !== undefined) triggerMetadataFieldChange($('#smg-twitter-title').val(meta.twitter_title));
                                if(meta.twitter_description !== undefined) triggerMetadataFieldChange($('#smg-twitter-description').val(meta.twitter_description));
                            }
                        } else {
                            var $targetInput = $btn.closest('.smg-input-wrapper').find('input, textarea');
                            if (response.data.new_value !== undefined) {
                                triggerMetadataFieldChange($targetInput.val(response.data.new_value));
                            }
                        }

                        if (context === 'post' && window.smgLoadPosts) {
                            window.smgLoadPosts();
                        } else if (context === 'archive' && window.smgLoadPosts) {
                            // Archive generation is persisted server-side immediately.
                            window.smgLoadPosts();
                            if (response.data.saved && window.smgShowNotification) {
                                window.smgShowNotification(smg_main_ajax.i18n.dataSavedSuccess, 'success');
                            }
                        }
                    } else { 
                        if (window.smgShowNotification) window.smgShowNotification(smgMetadataRequestError(null, response, smg_main_ajax.i18n.unknownError), 'error'); 
                    }
                },
                error: function(jqXHR) {
                    if (window.smgShowNotification) window.smgShowNotification(smgMetadataRequestError(jqXHR, null, smg_main_ajax.i18n.communicationErrorGenerating), 'error');
                },
                complete: function() {
                    $allBtns.prop('disabled', false);
                    if (fieldId === 'all') {
                        $btn.html(originalHtml);
                    } else {
                        $btn.find('.dashicons').removeClass('dashicons-update smg-spin').addClass('dashicons-superhero-alt');
                    }
                    updateContextualAllButton();
                }
            });
        });

        // --- (Todo el código para IMÁGENES sigue igual) ---
        function openAndPopulateImageModal(attachmentId, attachmentTitle) {
            currentAttachmentId = attachmentId;
            $modal.data('context', 'image');
            $('#smg-modal-title').text(smg_main_ajax.i18n.editingImage.replace('{title}', attachmentTitle));            $modal.show();
            $('#smg-modal-body').html('<p class="smg-loading-indicator">' + smg_main_ajax.i18n.loadingData + '</p>');
            $.ajax({
                url: smg_main_ajax.ajax_url, type: 'POST', data: { action: 'smg_get_image_meta', nonce: smg_main_ajax.nonce, attachment_id: currentAttachmentId },
                success: function(response) {
                    if(response.success) {
                        var meta = response.data;
                        Object.keys(meta).forEach(function(key) { 
                            if (typeof meta[key] === 'string') {
                                meta[key] = $('<div/>').text(meta[key]).html(); 
                            }
                        });
                        var formHtml = 
                        '<div class="smg-image-modal-layout">' +
                            '<div class="smg-image-modal-thumbnail">' +
                                '<img src="' + meta.thumbnail_url + '" alt="Thumbnail of the image being edited">' +
                            '</div>' +
                            '<div class="smg-image-modal-fields">' +
                                '<div class="smg-modal-generate-all">' +
                                    buildContextualAllButton(meta, ['title', 'alt_text', 'caption', 'description'], 'smg-generate-image-in-modal-button') +
                                '</div>' +
                                '<div class="smg-modal-form-fields">' +
                                
                                 '<div class="smg-field-group"><label for="smg-image-title">Title</label><div class="smg-input-wrapper"><input type="text" id="smg-image-title" value="' + meta.title + '" class="large-text"><button class="button icon smg-generate-image-field-button" title="Generate Title" data-field="title"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div></div>' +
                                    '<div class="smg-field-group"><label for="smg-image-alt-text">Alt Text</label><div class="smg-input-wrapper"><input type="text" id="smg-image-alt-text" value="' + meta.alt_text + '" class="large-text"><button class="button icon smg-generate-image-field-button" title="Generate Alt Text" data-field="alt_text"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div></div>' +
                                    '<div class="smg-field-group"><label for="smg-image-caption">Caption</label><div class="smg-input-wrapper"><textarea id="smg-image-caption" rows="2" class="large-text">' + meta.caption + '</textarea><button class="button icon smg-generate-image-field-button" title="Generate Caption" data-field="caption"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div></div>' +
                                    '<div class="smg-field-group"><label for="smg-image-description">Description</label><div class="smg-input-wrapper"><textarea id="smg-image-description" rows="4" class="large-text">' + meta.description + '</textarea><button class="button icon smg-generate-image-field-button" title="Generate Description" data-field="description"><img src="' + smg_main_ajax.icon_urls.icon_white + '" style="width:16px; height:16px; vertical-align:middle;"></button></div></div>' +
                                    
                                '</div>' +
                            '</div>' +
                        '</div>';
                        $('#smg-modal-body').html(formHtml);
                        gateAiGenerationControls($('#smg-modal-body'));
                    } else { 
                        // FIX: Removed inline style, added class
                        $('#smg-modal-body').html('<p class="smg-error-text">' + smg_main_ajax.i18n.errorLoadingMetadata + '</p>'); 
                    }
                },
                error: function() { 
                    // FIX: Removed inline style, added class
                    $('#smg-modal-body').html('<p class="smg-error-text">' + smg_main_ajax.i18n.communicationError + '</p>'); 
                }
            });
        }
        $('body').on('click', '.smg-edit-button-media', function(e) { e.preventDefault(); openAndPopulateImageModal($(this).data('id'), $(this).data('title')); });
        
        $modal.on('click', '.smg-generate-image-in-modal-button', function(e) {
            if (!isGeminiReady()) {
                e.preventDefault();
                notifyGeminiRequired();
                return;
            }
            if ($modal.data('context') !== 'image') return;
            var $btn = $(this);
            var originalHtml = $btn.html();
            var currentMeta = getCurrentImageMetadata();
            var beforeMeta = $.extend({}, currentMeta);
            var fields = ['title', 'alt_text', 'caption', 'description'];
            var generationMode = $btn.attr('data-generation-mode') || 'generate';
            var $allBtns = $modal.find('.smg-generate-image-in-modal-button, .smg-generate-image-field-button, .smg-modal-save');
            $allBtns.prop('disabled', true);
            $btn.text(smgI18n('processing', 'Processing...'));
            
            $.ajax({
                url: smg_main_ajax.ajax_url, type: 'POST',
                data: { action: 'smg_generate_image_fields_for_modal', nonce: smg_main_ajax.nonce, attachment_id: currentAttachmentId, generation_mode: generationMode, current_metadata: currentMeta },
                success: function(response) {
                    if (response.success) {
                        if (response.data.same_suggestion || (generationMode === 'regenerate' && metadataIsSame(response.data, beforeMeta, fields))) {
                            notifySameSuggestion();
                            return;
                        }
                        triggerMetadataFieldChange($('#smg-image-title').val(response.data.title || ''));
                        triggerMetadataFieldChange($('#smg-image-alt-text').val(response.data.alt_text || ''));
                        triggerMetadataFieldChange($('#smg-image-caption').val(response.data.caption || ''));
                        triggerMetadataFieldChange($('#smg-image-description').val(response.data.description || ''));
                    } else {
                        if (window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.errorGenerating.replace('{message}', (response.data.message || smg_main_ajax.i18n.unknownError)), 'error');
                    }
                },
                error: function(jqXHR) { if (window.smgShowNotification) window.smgShowNotification(smgModalAjaxError(jqXHR, smg_main_ajax.i18n.communicationErrorGenerating), 'error'); },
                complete: function() {
                    $allBtns.prop('disabled', false);
                    $btn.html(originalHtml);
                    updateContextualAllButton();
                }
            });
        });

        $modal.on('click', '.smg-generate-image-field-button', function(e) {
            // ... (código del generador de campos de imagen no cambia) ...
            if (!isGeminiReady()) {
                e.preventDefault();
                notifyGeminiRequired();
                return;
            }
            if ($modal.data('context') !== 'image') return;
            var $btn = $(this);
            var fieldId = $btn.data('field');
            var $input = $btn.closest('.smg-input-wrapper').find('input, textarea');
            $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-update smg-spin');
            $btn.prop('disabled', true);
            $.ajax({
                url: smg_main_ajax.ajax_url, type: 'POST',
                data: { action: 'smg_generate_single_image_field', nonce: smg_main_ajax.nonce, attachment_id: currentAttachmentId, field_id: fieldId },
                success: function(response) {
                    if (response.success) {
                        triggerMetadataFieldChange($input.val(response.data.new_value));
                    } else {
                        if (window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.errorGenerating.replace('{message}', (response.data.message || smg_main_ajax.i18n.unknownError)), 'error');
                    }
                },
                error: function(jqXHR) { if (window.smgShowNotification) window.smgShowNotification(smgModalAjaxError(jqXHR, smg_main_ajax.i18n.communicationErrorGenerating), 'error'); },
                complete: function() {
                    $btn.find('.dashicons').removeClass('dashicons-update smg-spin').addClass('dashicons-superhero-alt');
                    $btn.prop('disabled', false);
                }
            });
        });
    });

})(jQuery);
