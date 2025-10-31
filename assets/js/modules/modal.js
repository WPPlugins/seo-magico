/**
 * @file modal.js
 * @description Manages all functionality of the editing modal for posts and images.
 * Includes opening, loading data via AJAX, saving changes, and generating metadata within the modal.
 */
(function($) {
    'use strict';

    $(document).ready(function() {
        var $modal = $('#seom-modal-editor');
        if (!$modal.length) return;

        var currentPostId = 0;
        var currentAttachmentId = 0;

        // =========================================================================
        // BASIC MODAL EVENTS (CLOSE, CANCEL, SAVE)
        // =========================================================================
        $modal.on('click', '.seom-modal-close, .seom-modal-cancel', function(e) {
            e.preventDefault();
            $modal.hide();
        });

        $modal.on('click', '.seom-modal-save', function() {
            var $saveButton = $(this);
            $saveButton.text(seom_main_ajax.i18n.saving).prop('disabled', true);
            var context = $modal.data('context');
            var data;

            if (context === 'post') {
                data = {
                    action: 'seom_save_post_meta', nonce: seom_main_ajax.nonce, post_id: currentPostId,
                    metadata: { 'meta_title': $('#seom-meta-title').val(), 'meta_description': $('#seom-meta-description').val(), 'og_title': $('#seom-og-title').val(), 'og_description': $('#seom-og-description').val(), 'twitter_title': $('#seom-twitter-title').val(), 'twitter_description': $('#seom-twitter-description').val() }
                };
            } else if (context === 'image') {
                data = {
                    action: 'seom_save_image_meta', nonce: seom_main_ajax.nonce, attachment_id: currentAttachmentId,
                    metadata: { 'title': $('#seom-image-title').val(), 'alt_text': $('#seom-image-alt-text').val(), 'caption': $('#seom-image-caption').val(), 'description': $('#seom-image-description').val() }
                };
            } else { 
                $saveButton.text(seom_main_ajax.i18n.saveChanges).prop('disabled', false); 
                return; 
            }

            $.ajax({
                url: seom_main_ajax.ajax_url, type: 'POST', data: data,
                success: function(response) {
                    if (response.success) {
                        $modal.hide();
                        if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.dataSavedSuccess, 'success');
                        if (context === 'post' && window.smgLoadPosts) { 
                            window.smgLoadPosts(); 
                        } else if (context === 'image' && window.smgLoadMedia) {
                            window.smgLoadMedia();
                        }
                    } else { 
                        if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.errorSavingData.replace('{message}', response.data.message), 'error'); 
                    }
                },
                error: function() { 
                    if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.communicationError, 'error'); 
                },
                complete: function() { 
                    $saveButton.text(seom_main_ajax.i18n.saveChanges).prop('disabled', false); 
                }
            });
        });


        // =========================================================================
        // CHARACTER COUNTER LOGIC
        // =========================================================================
        /**
         * Updates the character counter for a text field, showing a status (good, warn, neutral).
         * @param {jQuery} $field - The input or textarea field.
         * @param {object} rules - The validation rules.
         * @param {number} rules.min - The minimum number of characters.
         * @param {number} rules.max - The maximum number of characters.
         */
        function updateCharCounter($field, rules) {
            if (!$field.length || !rules) return;
            var $counter = $field.closest('.seom-field-group').find('.char-counter');
            if (!$counter.length) return;
            var length = $field.val().length;
            var message = '';
            var status = 'neutral';
            var min = parseInt(rules.min, 10);
            var max = parseInt(rules.max, 10);
            // This logic can be translated if needed, but for now, it's dev-facing.
            if (length === 0) { message = 'Empty'; status = 'neutral'; } 
            else if (length > max) { message = 'Too long (' + length + '/' + max + ')'; status = 'warn'; } 
            else if (length < min) { message = 'Too short (' + length + '/' + min + ')'; status = 'warn'; } 
            else { message = 'Ideal (' + length + ')'; status = 'good'; }
            $counter.removeClass('warn good neutral').addClass(status).text(message);
        }

        $('body').on('keyup', '#seom-modal-body input.large-text, #seom-modal-body textarea.large-text', function() {
            if ($modal.data('context') === 'post') {
                var rules = { min: $(this).data('min'), max: $(this).data('max') };
                updateCharCounter($(this), rules);
            }
        });


        // =========================================================================
        // MODAL LOGIC FOR CONTENT (POSTS)
        // =========================================================================
        /**
         * Opens and populates the modal for editing a post's metadata.
         * @param {number} postId - The ID of the post to edit.
         * @param {string} postTitle - The title of the post.
         */
        function openAndPopulatePostModal(postId, postTitle) {
            currentPostId = postId;
            $modal.data('context', 'post');
            $('#seom-modal-title').text(seom_main_ajax.i18n.editing.replace('{title}', postTitle));
            $modal.show();
            $('#seom-modal-body').html('<p class="seom-loading-indicator">' + seom_main_ajax.i18n.loadingData + '</p>');
            $.ajax({
                url: seom_main_ajax.ajax_url, type: 'POST', data: { action: 'seom_get_post_meta', nonce: seom_main_ajax.nonce, post_id: currentPostId },
                success: function(response) {
                    if(response.success) {
                        var meta = response.data;
                        Object.keys(meta).forEach(function(key) { meta[key] = $('<div/>').text(meta[key]).html(); });
                        // Using i18n variables for button texts
                        var formHtml = '<div class="seom-modal-generate-all">' +
                            '<button class="seom-button-gradient seom-generate-all-button" data-field="all">' + seom_main_ajax.i18n.generateAll + '</button>' +
                            '<button class="button seom-regenerate-button" data-field="all"><span class="dashicons dashicons-update"></span> ' + seom_main_ajax.i18n.regenerate + '</button>' +
                            '</div>' +
                            // Field labels are set in PHP, so they are already translated. This is just an example if they were in JS.
                            '<div class="seom-modal-form-fields">' +
                            '<div class="seom-field-group"><label for="seom-meta-title">Meta Title</label><div class="seom-input-wrapper"><input type="text" id="seom-meta-title" value="' + meta.meta_title + '" class="large-text" data-min="50" data-max="60"><button class="button icon seom-generate-in-modal-button" title="Generate" data-field="meta_title"><span class="dashicons dashicons-superhero-alt"></span></button></div><div class="char-counter"></div></div>' +
                            '<div class="seom-field-group"><label for="seom-meta-description">Meta Description</label><div class="seom-input-wrapper"><textarea id="seom-meta-description" rows="3" class="large-text" data-min="120" data-max="160">' + meta.meta_description + '</textarea><button class="button icon seom-generate-in-modal-button" title="Generate" data-field="meta_description"><span class="dashicons dashicons-superhero-alt"></span></button></div><div class="char-counter"></div></div>' +
                            '<div class="seom-field-group"><label for="seom-og-title">Facebook Title</label><div class="seom-input-wrapper"><input type="text" id="seom-og-title" value="' + meta.og_title + '" class="large-text" data-min="60" data-max="70"><button class="button icon seom-generate-in-modal-button" title="Generate" data-field="og_title"><span class="dashicons dashicons-superhero-alt"></span></button></div><div class="char-counter"></div></div>' +
                            '<div class="seom-field-group"><label for="seom-og-description">Facebook Description</label><div class="seom-input-wrapper"><textarea id="seom-og-description" rows="3" class="large-text" data-min="110" data-max="140">' + meta.og_description + '</textarea><button class="button icon seom-generate-in-modal-button" title="Generate" data-field="og_description"><span class="dashicons dashicons-superhero-alt"></span></button></div><div class="char-counter"></div></div>' +
                            '<div class="seom-field-group"><label for="seom-twitter-title">Twitter Title</label><div class="seom-input-wrapper"><input type="text" id="seom-twitter-title" value="' + meta.twitter_title + '" class="large-text" data-min="1" data-max="70"><button class="button icon seom-generate-in-modal-button" title="Generate" data-field="twitter_title"><span class="dashicons dashicons-superhero-alt"></span></button></div><div class="char-counter"></div></div>' +
                            '<div class="seom-field-group"><label for="seom-twitter-description">Twitter Description</label><div class="seom-input-wrapper"><textarea id="seom-twitter-description" rows="3" class="large-text" data-min="110" data-max="120">' + meta.twitter_description + '</textarea><button class="button icon seom-generate-in-modal-button" title="Generate" data-field="twitter_description"><span class="dashicons dashicons-superhero-alt"></span></button></div><div class="char-counter"></div></div>' +
                            '</div>';
                        $('#seom-modal-body').html(formHtml);
                        $('#seom-modal-body').find('input.large-text, textarea.large-text').each(function() {
                            var rules = { min: $(this).data('min'), max: $(this).data('max') };
                            updateCharCounter($(this), rules);
                        });
                    } else { $('#seom-modal-body').html('<p style="color:red;">' + seom_main_ajax.i18n.errorLoadingMetadata + '</p>'); }
                },
                error: function() { $('#seom-modal-body').html('<p style="color:red;">' + seom_main_ajax.i18n.communicationError + '</p>'); }
            });
        }
        $('body').on('click', '.seom-edit-button', function(e) { e.preventDefault(); openAndPopulatePostModal($(this).data('id'), $(this).data('title')); });
        
        $modal.on('click', '.seom-generate-in-modal-button, .seom-generate-all-button, .seom-regenerate-button', function() {
            if ($modal.data('context') !== 'post') return; 
            var $btn = $(this),
                fieldId = $btn.data('field'),
                originalHtml = $btn.html(),
                $allBtns = $modal.find('.seom-generate-in-modal-button, .seom-modal-save, .seom-generate-all-button, .seom-regenerate-button');
            $allBtns.prop('disabled', true);
            if (fieldId === 'all') {
                $btn.text(seom_main_ajax.i18n.generating);
            } else {
                $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-update seom-spin');
            }
            $.ajax({
                url: seom_main_ajax.ajax_url, type: 'POST', data: { action: 'seom_generate_in_modal', nonce: seom_main_ajax.nonce, post_id: currentPostId, field_id: fieldId },
                success: function(response) {
                    if (response.success) {
                        var meta = response.data.metadata;
                        $('#seom-meta-title').val(meta.meta_title).trigger('keyup');
                        $('#seom-meta-description').val(meta.meta_description).trigger('keyup');
                        $('#seom-og-title').val(meta.og_title).trigger('keyup');
                        $('#seom-og-description').val(meta.og_description).trigger('keyup');
                        $('#seom-twitter-title').val(meta.twitter_title).trigger('keyup');
                        $('#seom-twitter-description').val(meta.twitter_description).trigger('keyup');
                        if (window.smgLoadPosts) window.smgLoadPosts();
                    } else { if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.errorGenerating.replace('{message}', response.data.message), 'error'); }
                },
                error: function() { if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.communicationErrorGenerating, 'error'); },
                complete: function() {
                    $allBtns.prop('disabled', false);
                    if (fieldId === 'all') {
                        $btn.html(originalHtml);
                    } else {
                        $btn.find('.dashicons').removeClass('dashicons-update seom-spin').addClass('dashicons-superhero-alt');
                    }
                }
            });
        });

        // =========================================================================
        // MODAL LOGIC FOR MEDIA (IMAGES)
        // =========================================================================
        /**
         * Opens and populates the modal for editing an image's metadata.
         * @param {number} attachmentId - The ID of the attachment (image) to edit.
         * @param {string} attachmentTitle - The title of the attachment.
         */
        function openAndPopulateImageModal(attachmentId, attachmentTitle) {
            currentAttachmentId = attachmentId;
            $modal.data('context', 'image');
            $('#seom-modal-title').text(seom_main_ajax.i18n.editingImage.replace('{title}', attachmentTitle));
            $modal.show();
            $('#seom-modal-body').html('<p class="seom-loading-indicator">' + seom_main_ajax.i18n.loadingData + '</p>');
            $.ajax({
                url: seom_main_ajax.ajax_url, type: 'POST', data: { action: 'seom_get_image_meta', nonce: seom_main_ajax.nonce, attachment_id: currentAttachmentId },
                success: function(response) {
                    if(response.success) {
                        var meta = response.data;
                        Object.keys(meta).forEach(function(key) { 
                            if (typeof meta[key] === 'string') {
                                meta[key] = $('<div/>').text(meta[key]).html(); 
                            }
                        });
                        var formHtml = 
                        '<div class="seom-image-modal-layout">' +
                            '<div class="seom-image-modal-thumbnail">' +
                                '<img src="' + meta.thumbnail_url + '" alt="Thumbnail of the image being edited">' +
                            '</div>' +
                            '<div class="seom-image-modal-fields">' +
                                '<div class="seom-modal-generate-all">' +
                                    '<button class="seom-button-gradient seom-generate-image-in-modal-button">' + seom_main_ajax.i18n.generateAll + '</button>' +
                                    '<button class="button seom-regenerate-image-button"><span class="dashicons dashicons-update"></span> ' + seom_main_ajax.i18n.regenerate + '</button>' +
                                '</div>' +
                                '<div class="seom-modal-form-fields">' +
                                    '<div class="seom-field-group"><label for="seom-image-title">Title</label><div class="seom-input-wrapper"><input type="text" id="seom-image-title" value="' + meta.title + '" class="large-text"><button class="button icon seom-generate-image-field-button" title="Generate Title" data-field="title"><span class="dashicons dashicons-superhero-alt"></span></button></div></div>' +
                                    '<div class="seom-field-group"><label for="seom-image-alt-text">Alt Text</label><div class="seom-input-wrapper"><input type="text" id="seom-image-alt-text" value="' + meta.alt_text + '" class="large-text"><button class="button icon seom-generate-image-field-button" title="Generate Alt Text" data-field="alt_text"><span class="dashicons dashicons-superhero-alt"></span></button></div></div>' +
                                    '<div class="seom-field-group"><label for="seom-image-caption">Caption</label><div class="seom-input-wrapper"><textarea id="seom-image-caption" rows="2" class="large-text">' + meta.caption + '</textarea><button class="button icon seom-generate-image-field-button" title="Generate Caption" data-field="caption"><span class="dashicons dashicons-superhero-alt"></span></button></div></div>' +
                                    '<div class="seom-field-group"><label for="seom-image-description">Description</label><div class="seom-input-wrapper"><textarea id="seom-image-description" rows="4" class="large-text">' + meta.description + '</textarea><button class="button icon seom-generate-image-field-button" title="Generate Description" data-field="description"><span class="dashicons dashicons-superhero-alt"></span></button></div></div>' +
                                '</div>' +
                            '</div>' +
                        '</div>';
                        $('#seom-modal-body').html(formHtml);
                    } else { $('#seom-modal-body').html('<p style="color:red;">' + seom_main_ajax.i18n.errorLoadingMetadata + '</p>'); }
                },
                error: function() { $('#seom-modal-body').html('<p style="color:red;">' + seom_main_ajax.i18n.communicationError + '</p>'); }
            });
        }
        $('body').on('click', '.seom-edit-button-media', function(e) { e.preventDefault(); openAndPopulateImageModal($(this).data('id'), $(this).data('title')); });
        
        $modal.on('click', '.seom-generate-image-in-modal-button, .seom-regenerate-image-button', function() {
            if ($modal.data('context') !== 'image') return;
            var $generateBtn = $modal.find('.seom-generate-image-in-modal-button');
            var $regenerateBtn = $modal.find('.seom-regenerate-image-button');
            var $allBtns = $modal.find('.seom-generate-image-in-modal-button, .seom-regenerate-image-button, .seom-modal-save');
            $allBtns.prop('disabled', true);
            $generateBtn.text(seom_main_ajax.i18n.generating);
            $regenerateBtn.find('.dashicons').addClass('seom-spin');
            
            $.ajax({
                url: seom_main_ajax.ajax_url, type: 'POST',
                data: { action: 'seom_generate_image_fields_for_modal', nonce: seom_main_ajax.nonce, attachment_id: currentAttachmentId },
                success: function(response) {
                    if (response.success) {
                        $('#seom-image-title').val(response.data.title);
                        $('#seom-image-alt-text').val(response.data.alt_text);
                        $('#seom-image-caption').val(response.data.caption);
                        $('#seom-image-description').val(response.data.description);
                    } else {
                        if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.errorGenerating.replace('{message}', (response.data.message || seom_main_ajax.i18n.unknownError)), 'error');
                    }
                },
                error: function() { if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.communicationErrorGenerating, 'error'); },
                complete: function() {
                    $allBtns.prop('disabled', false);
                    $generateBtn.text(seom_main_ajax.i18n.generateAll);
                    $regenerateBtn.find('.dashicons').removeClass('seom-spin');
                }
            });
        });

        $modal.on('click', '.seom-generate-image-field-button', function() {
            if ($modal.data('context') !== 'image') return;
            var $btn = $(this);
            var fieldId = $btn.data('field');
            var $input = $btn.closest('.seom-input-wrapper').find('input, textarea');
            $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-update seom-spin');
            $btn.prop('disabled', true);
            $.ajax({
                url: seom_main_ajax.ajax_url, type: 'POST',
                data: { action: 'seom_generate_single_image_field', nonce: seom_main_ajax.nonce, attachment_id: currentAttachmentId, field_id: fieldId },
                success: function(response) {
                    if (response.success) {
                        $input.val(response.data.new_value);
                    } else {
                        if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.errorGenerating.replace('{message}', (response.data.message || seom_main_ajax.i18n.unknownError)), 'error');
                    }
                },
                error: function() { if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.communicationErrorGenerating, 'error'); },
                complete: function() {
                    $btn.find('.dashicons').removeClass('dashicons-update seom-spin').addClass('dashicons-superhero-alt');
                    $btn.prop('disabled', false);
                }
            });
        });
    });

})(jQuery);