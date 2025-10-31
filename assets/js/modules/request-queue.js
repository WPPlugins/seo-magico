/**
 * @file request-queue.js
 * @description Manages a global queue to process SEO generation requests sequentially.
 * This prevents UI blocking and handles API rate limiting in a controlled manner.
 */
(function($) {
    'use strict';

    /**
     * Global object for managing the request queue.
     * @namespace SEOM_Queue
     */
    window.SEOM_Queue = {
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
                    $('.seom-bulk-status').text(seom_main_ajax.i18n.processCompleted);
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
                if (window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.invalidItemSkipped, 'warn');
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
            const $row = $('tr[data-id="' + itemId + '"]');
            const $progressBar = $row.find('.seom-progress-bar');
            const $buttons = $row.find('button');
            
            $buttons.prop('disabled', true);
            $row.addClass('seom-processing').removeClass('seom-in-queue');
            $progressBar.css({ 'background-image': 'none', 'background-color': '#5b92e5', 'width': '100%' }).find('span').text(seom_main_ajax.i18n.generating);

            const ajaxAction = (itemType === 'image') ? 'seom_generate_image_seo' : 'seom_generate_from_ui';
            const ajaxData = { action: ajaxAction, nonce: seom_main_ajax.nonce };
            if (itemType === 'image') {
                ajaxData.attachment_id = itemId;
            } else {
                ajaxData.post_id = itemId;
            }

            let wasRateLimited = false;

            $.ajax({
                url: seom_main_ajax.ajax_url,
                type: 'POST',
                data: ajaxData,
                success: (response) => {
                    if (this.isCancelled) return;

                    if (response.success) {
                        if (response.data.status === 'rate_limited') {
                            wasRateLimited = true;
                            this.isPaused = true;
                            if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.rateLimitReached, 'warn');
                            $progressBar.css({'background-color': '#ffb900', 'width': '100%'}).find('span').text(seom_main_ajax.i18n.onHold);
                        
                        } else if (response.data.status === 'ok') {
                            if (itemType === 'image') {
                                $row.find('.seom-title-cell strong').text(response.data.title);
                            }
                            const newCoverage = response.data.new_coverage;
                            $progressBar.css({ 'background-image': '', 'background-color': '' }).css('width', newCoverage + '%').find('span').text(newCoverage + '%');
                        }
                    } else {
                        $progressBar.css('background-color', '#f44336').find('span').text(seom_main_ajax.i18n.error);
                        if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.error + ': ' + (response.data ? response.data.message : seom_main_ajax.i18n.unknownError), 'error');
                    }
                },
                error: () => {
                     if (this.isCancelled) return;
                    $progressBar.css('background-color', '#f44336').find('span').text(seom_main_ajax.i18n.error);
                    if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.communicationErrorGenerating, 'error');
                },
                complete: () => {
                    this.isProcessing = false;
                    $row.removeClass('seom-processing');

                    if (wasRateLimited) {
                        setTimeout(() => {
                            if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.resumingProcess, 'info');
                            this.isPaused = false;
                            this.processNext();
                        }, 65000);
                    } else {
                        this.queue.shift(); 
                        $buttons.prop('disabled', false).find('.dashicons').removeClass('dashicons-clock').addClass('dashicons-superhero-alt');
                        
                        const rpm = seom_main_ajax.rpm_limits[seom_main_ajax.current_model] || 15;
                        const delay = (60 / rpm) * 1000 + 300;
                        setTimeout(() => this.processNext(), delay);
                    }
                }
            });
        },
        
        cancel: function() {
            if (!this.isBulkMode) return;
            
            if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.bulkProcessCancelled, 'warn');
            
            this.isCancelled = true;
            this.queue = [];
            
            if (!this.isProcessing) {
                this.resetCancelledUI();
            }
        },

        resetCancelledUI: function() {
            this.disableBulkUI(false);

            $('.seom-in-queue').each(function() {
                var $row = $(this);
                $row.removeClass('seom-in-queue');
                $row.find('button').prop('disabled', false);
                $row.find('.dashicons').removeClass('dashicons-clock').addClass('dashicons-superhero-alt');
            });

            this.isCancelled = false;
        },

        updateBulkStatus: function() {
            if (!this.isBulkMode) return;
            const $status = $('.seom-bulk-status');
            const queueLength = this.queue.length;

            if (this.bulkTotal > 0) {
                let currentNumber = this.bulkTotal - queueLength + (this.isProcessing ? 1 : 0);
                if (currentNumber > this.bulkTotal) currentNumber = this.bulkTotal;
                $status.text(seom_main_ajax.i18n.processingOf.replace('{current}', currentNumber).replace('{total}', this.bulkTotal));
            }
        },

        disableBulkUI: function(disabled) {
            $('#seom-doaction, #seom-bulk-action-selector').prop('disabled', disabled);
            if (disabled) {
                var bulkControls = '<span class="spinner is-active" style="float:none; vertical-align: middle;"></span>';
                bulkControls += '<span class="seom-bulk-status"></span>';
                bulkControls += '<button type="button" id="seom-cancel-bulk-action" class="button button-secondary">' + seom_main_ajax.i18n.cancel + '</button>';
                $('#seom-doaction').after(bulkControls);
            } else {
                $('.spinner, .seom-bulk-status, #seom-cancel-bulk-action').remove();
                this.isBulkMode = false;
                this.bulkTotal = 0;
            }
        }
    };

    $(document).ready(function() {
        $('body').on('click', '.seom-generate-button, .seom-generate-image-seo-button', function() {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var itemId = $row.data('id');
            var itemType = $btn.hasClass('seom-generate-image-seo-button') ? 'image' : 'post';

            $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-clock');
            $btn.prop('disabled', true);
            
            window.SEOM_Queue.add({ id: itemId, type: itemType });
        });

        $('#seom-doaction').on('click', function(e) {
            e.preventDefault();
            if (window.SEOM_Queue.isBulkMode) return;
            
            window.SEOM_Queue.isCancelled = false;

            var action = $('#seom-bulk-action-selector').val();
            if (action !== 'generate_seo') {
                if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.selectBulkAction, 'error');
                return;
            }

            var $checkedBoxes;
            var itemType = '';
            
            if ($('#seom-posts-table').is(':visible')) {
                $checkedBoxes = $('#seom-posts-table').find('tbody .check-column input[type="checkbox"]:checked');
                itemType = 'post';
            } else if ($('#seom-media-table').is(':visible')) {
                $checkedBoxes = $('#seom-media-table').find('tbody .check-column input[type="checkbox"]:checked');
                itemType = 'image';
            }

            if (!$checkedBoxes || $checkedBoxes.length === 0) {
                if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.selectOneItem, 'error');
                return;
            }

            window.SEOM_Queue.isBulkMode = true;
            window.SEOM_Queue.bulkTotal = $checkedBoxes.length;
            window.SEOM_Queue.disableBulkUI(true);
            window.SEOM_Queue.updateBulkStatus(); 

            $checkedBoxes.each(function() {
                var itemId = $(this).val();
                var $row = $(this).closest('tr');
                var $btn = $row.find('.seom-generate-button, .seom-generate-image-seo-button');
                
                $row.addClass('seom-in-queue');

                $btn.find('.dashicons').removeClass('dashicons-superhero-alt').addClass('dashicons-clock');
                $btn.prop('disabled', true);
                window.SEOM_Queue.add({ id: itemId, type: itemType });
            });
        });

        $('body').on('click', '#seom-cancel-bulk-action', function(e) {
            e.preventDefault();
            window.SEOM_Queue.cancel();
        });
    });

})(jQuery);