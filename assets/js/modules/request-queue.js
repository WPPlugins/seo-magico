/**
 * @file request-queue.js
 * @description Manages a global queue to process SEO generation requests sequentially.
 * This prevents UI blocking and handles API rate limiting in a controlled manner.
 */
(function($) {
    'use strict';

    /**
     * Global object for managing the request queue.
     * @namespace SMG_Queue
     */
    window.SMG_Queue = {
        /** @property {Array} queue - Stores pending items to be processed. Each item is an object {id, type}. */
        queue: [],
        /** @property {boolean} isProcessing - Indicates if an AJAX request is currently in progress. */
        isProcessing: false,
        /** @property {boolean} isPaused - Pauses the queue, usually due to hitting the API limit. */
        isPaused: false,
        /** @property {number} bulkTotal - The total number of items in a bulk action batch. */
        bulkTotal: 0,
        /** @property {boolean} isBulkMode - Indicates if a bulk action is running. */
        isBulkMode: false,
        /** @property {boolean} isCancelled - Becomes true if the user cancels the bulk action. */
        isCancelled: false,

        /**
         * Adds a new item to the processing queue.
         * @param {object} item - The item to process.
         * @param {number} item.id - The ID of the post or image.
         * @param {string} item.type - The type of item ('post' or 'image').
         */
        add: function(item) {
            this.queue.push(item);
            this.processNext();
        },

        /**
         * Processes the next item in the queue if not already processing, the queue is not empty, and it's not paused/cancelled.
         * This is the core of the queue system.
         */
        processNext: function() {
            if (this.isCancelled) {
                this.resetCancelledUI();
                return;
            }

            if (this.isProcessing || this.queue.length === 0 || this.isPaused) {
                if (!this.isProcessing && this.isBulkMode && !this.isPaused && this.queue.length === 0) {
                    $('.smg-bulk-status').text(smg_main_ajax.i18n.processCompleted);
                    setTimeout(() => {
                        this.disableBulkUI(false);
                        if (window.smgLoadPosts) window.smgLoadPosts();
                        if (window.smgLoadMedia) window.smgLoadMedia();
                    }, 1500);
                }
                return;
            }

            this.isProcessing = true;
            const currentItem = this.queue[0];
            
            this.updateBulkStatus();

            if (!currentItem || !currentItem.id || isNaN(currentItem.id)) {
                if (window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.invalidItemSkipped, 'warn');
                this.queue.shift();
                this.isProcessing = false;
                this.processNext();
                return;
            }

            this.generateSeo(currentItem);
        },

        
        /**
         * Makes the AJAX call to generate SEO for a specific item.
         */
        generateSeo: function(currentItem) {
            const itemId = currentItem.id;
            const itemType = currentItem.type;
            const rowSelector = currentItem.uid ? 'tr[data-uid="' + currentItem.uid + '"]' : 'tr[data-id="' + itemId + '"]';
            const $row = $(rowSelector);
            const $progressBar = $row.find('.smg-progress-bar');
            const $buttons = $row.find('button');
            
            $buttons.prop('disabled', true);
            $row.addClass('smg-processing').removeClass('smg-in-queue');
            // FIX: Removed inline styles, added class
            $progressBar.removeClass('is-on-hold is-error').addClass('is-generating').css('width', '100%').find('span').text(smg_main_ajax.i18n.generating);

            const ajaxAction = (itemType === 'image') ? 'smg_generate_image_seo' : (itemType === 'archive' ? 'smg_generate_archive_from_ui' : 'smg_generate_from_ui');
            const ajaxData = { action: ajaxAction, nonce: smg_main_ajax.nonce };
            if (itemType === 'image') {
                ajaxData.attachment_id = itemId;
            } else if (itemType === 'archive') {
                ajaxData.archive_id = itemId;
                ajaxData.archive_type = currentItem.archiveType || '';
            } else {
                ajaxData.post_id = itemId;
            }

            let wasRateLimited = false;
            // --- INICIO MODIFICACIÓN: Añadir flag de error ---
            let isError = false;
            // --- FIN MODIFICACIÓN ---

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: ajaxData,
                success: (response) => {
                    if (this.isCancelled) return;

                    if (response.success) {
                        if (response.data.status === 'rate_limited') {
                            wasRateLimited = true;
                            this.isPaused = true;
                            if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.rateLimitReached, 'warn');
                            // FIX: Removed inline styles, added class
                            $progressBar.removeClass('is-generating is-error').addClass('is-on-hold').css('width', '100%').find('span').text(smg_main_ajax.i18n.onHold);
                        
                        } else if (response.data.status === 'needs_content') {
                            isError = true;
                            const label = response.data.label || smg_main_ajax.i18n.needsContent || 'Needs content';
                            const message = response.data.message || smg_main_ajax.i18n.needsMoreContent || label;
                            $progressBar.removeClass('is-generating is-on-hold').addClass('is-error').css('width', '100%').find('span').text(label);
                            if(window.smgShowNotification) window.smgShowNotification(message, 'warn');

                        } else if (response.data.status === 'ok') {
                            if (itemType === 'image') {
                                $row.find('.smg-title-cell strong').text(response.data.title);
                            }
                            const newCoverage = response.data.new_coverage;
                            // FIX: Removed inline styles, added class
                            $progressBar.removeClass('is-generating is-on-hold is-error').css('width', newCoverage + '%').find('span').text(newCoverage + '%');
                        }
                    } else {
                        // --- INICIO MODIFICACIÓN: Marcar error ---
                        isError = true;
                        // --- FIN MODIFICACIÓN ---
                        // FIX: Removed inline styles, added class
                        $progressBar.removeClass('is-generating is-on-hold').addClass('is-error').find('span').text(smg_main_ajax.i18n.error);
                        if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.error + ': ' + (response.data ? response.data.message : smg_main_ajax.i18n.unknownError), 'error');
                    }
                },
                error: () => {
                     if (this.isCancelled) return;
                    // --- INICIO MODIFICACIÓN: Marcar error ---
                    isError = true;
                    // --- FIN MODIFICACIÓN ---
                    // FIX: Removed inline styles, added class
                    $progressBar.removeClass('is-generating is-on-hold').addClass('is-error').find('span').text(smg_main_ajax.i18n.error);
                    if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.communicationErrorGenerating, 'error');
                },
                complete: () => {
                    this.isProcessing = false;
                    $row.removeClass('smg-processing');

                    if (wasRateLimited) {
                        setTimeout(() => {
                            if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.resumingProcess, 'info');
                            this.isPaused = false;
                            this.processNext();
                        }, 65000);
                    } else {
                        this.queue.shift(); 
                        $buttons.prop('disabled', false).find('.dashicons').removeClass('dashicons-clock').addClass('dashicons-superhero-alt');
                        
                        // --- INICIO MODIFICACIÓN: Delay dinámico y "castigo" por error ---
                        // El valor RPM viene desde smg_main_ajax según el modelo activo.
                        const queueModelKey = (itemType === 'image') ? 'image' : 'meta';
                        const queueModel = (smg_main_ajax.current_models && smg_main_ajax.current_models[queueModelKey]) ? smg_main_ajax.current_models[queueModelKey] : smg_main_ajax.current_model;
                        const rpm = smg_main_ajax.rpm_limits[queueModel] || 5; // Fallback conservador
                        let delay = (60 / rpm) * 1000 + 300; // Delay base según RPM del modelo activo

                        if (isError) {
                            // Si la llamada falló (ej. 429), añadir un "castigo" de 5 segundos
                            // para darle tiempo a la API a recuperarse antes del siguiente intento.
                            delay += 5000; // 5.3s + 5s = 10.3s de espera después de un error
                        }
                        
                        setTimeout(() => this.processNext(), delay);
                        // --- FIN MODIFICACIÓN ---
                    }
                }
            });
        },
        
        cancel: function() {
            if (!this.isBulkMode) return;
            
            if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.bulkProcessCancelled, 'warn');
            
            this.isCancelled = true;
            this.queue = [];
            
            if (!this.isProcessing) {
                this.resetCancelledUI();
            }
        },

        resetCancelledUI: function() {
            this.disableBulkUI(false);

            $('.smg-in-queue').each(function() {
                var $row = $(this);
                $row.removeClass('smg-in-queue');
                $row.find('button').prop('disabled', false);
                $row.find('.dashicons').removeClass('dashicons-clock').addClass('dashicons-superhero-alt');
            });

            this.isCancelled = false;
        },

        updateBulkStatus: function() {
            if (!this.isBulkMode) return;
            const $status = $('.smg-bulk-status');
            const queueLength = this.queue.length;

            if (this.bulkTotal > 0) {
                let currentNumber = this.bulkTotal - queueLength + (this.isProcessing ? 1 : 0);
                if (currentNumber > this.bulkTotal) currentNumber = this.bulkTotal;
                $status.text(smg_main_ajax.i18n.processingOf.replace('{current}', currentNumber).replace('{total}', this.bulkTotal));
            }
        },

        disableBulkUI: function(disabled) {
            $('#smg-doaction, #smg-bulk-action-selector').prop('disabled', disabled);
            if (disabled) {
                // FIX: Removed inline style, added class
                var bulkControls = '<span class="spinner is-active smg-spinner-inline"></span>';
                bulkControls += '<span class="smg-bulk-status"></span>';
                bulkControls += '<button type="button" id="smg-cancel-bulk-action" class="button button-secondary">' + smg_main_ajax.i18n.cancel + '</button>';
                $('#smg-doaction').after(bulkControls);
            } else {
                $('.spinner, .smg-bulk-status, #smg-cancel-bulk-action').remove();
                this.isBulkMode = false;
                this.bulkTotal = 0;
            }
        }
    };

        $(document).ready(function() {
        $('body').on('click', '.smg-generate-button, .smg-generate-image-seo-button', function() {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var itemId = $row.data('id');
            var itemType = $btn.hasClass('smg-generate-image-seo-button') ? 'image' : ($row.data('itemType') || 'post');
            var archiveType = $row.data('archiveType') || '';
            var uid = $row.data('uid') || '';

            $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-clock');
            $btn.prop('disabled', true);
             
            window.SMG_Queue.add({ id: itemId, type: itemType, archiveType: archiveType, uid: uid });
        });

        $('#smg-doaction').on('click', function(e) {
            e.preventDefault();
            if (window.SMG_Queue.isBulkMode) return;
            
            window.SMG_Queue.isCancelled = false;

            var action = $('#smg-bulk-action-selector').val();
            if (action !== 'generate_seo') {
                if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.selectBulkAction, 'error');
                return;
            }

            var $checkedBoxes;
            var tableItemType = '';
             
            if ($('#smg-posts-table').is(':visible')) {
                $checkedBoxes = $('#smg-posts-table').find('tbody .check-column input[type="checkbox"]:checked');
                tableItemType = 'post';
            } else if ($('#smg-media-table').is(':visible')) {
                $checkedBoxes = $('#smg-media-table').find('tbody .check-column input[type="checkbox"]:checked');
                tableItemType = 'image';
            }

            if (!$checkedBoxes || $checkedBoxes.length === 0) {
                if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.selectOneItem, 'error');
                return;
            }

            window.SMG_Queue.isBulkMode = true;
            window.SMG_Queue.bulkTotal = $checkedBoxes.length;
            window.SMG_Queue.disableBulkUI(true);
            window.SMG_Queue.updateBulkStatus(); 

            $checkedBoxes.each(function() {
                var itemId = $(this).val();
                var $row = $(this).closest('tr');
                var $btn = $row.find('.smg-generate-button, .smg-generate-image-seo-button');
                var itemType = $row.data('itemType') || tableItemType;
                var archiveType = $row.data('archiveType') || '';
                var uid = $row.data('uid') || '';
                 
                $row.addClass('smg-in-queue');

                $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-clock');
                $btn.prop('disabled', true);
                window.SMG_Queue.add({ id: itemId, type: itemType, archiveType: archiveType, uid: uid });
            });
        });

        $('body').on('click', '#smg-cancel-bulk-action', function(e) {
            e.preventDefault();
            window.SMG_Queue.cancel();
        });
    });

})(jQuery);
