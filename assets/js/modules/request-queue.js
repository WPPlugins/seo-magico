/**
 * Sequential SEO generation queue with real cancellation of the active browser request.
 * The server-side lock and cancellation marker remain authoritative.
 */
(function ($) {
    'use strict';

    function newId(prefix) {
        if (window.SMGAIOperations && typeof window.SMGAIOperations.newId === 'function') {
            return window.SMGAIOperations.newId(prefix);
        }
        return prefix + '-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    function errorData(xhr, response) {
        if (window.SMGAIOperations && typeof window.SMGAIOperations.getErrorData === 'function') {
            return window.SMGAIOperations.getErrorData(xhr, response);
        }
        var payload = response || (xhr && xhr.responseJSON) || {};
        return payload.data || payload || {};
    }

    function errorMessage(xhr, response, fallback) {
        if (window.SMGAIOperations && typeof window.SMGAIOperations.getErrorMessage === 'function') {
            return window.SMGAIOperations.getErrorMessage(xhr, response, fallback);
        }
        var data = errorData(xhr, response);
        return data.message || fallback;
    }

    function notify(message, type) {
        if (window.smgShowNotification && message) {
            window.smgShowNotification(message, type || 'info');
        }
    }

    window.SMG_Queue = {
        queue: [],
        isProcessing: false,
        isPaused: false,
        bulkTotal: 0,
        isBulkMode: false,
        isCancelled: false,
        activeRequest: null,
        activeOperationId: '',
        activeRunToken: 0,
        runToken: 0,
        bulkJobId: '',

        add: function (item) {
            item = item || {};
            item.operationId = item.operationId || newId('op');
            item.requestId = item.requestId || newId('req');
            item.jobId = this.bulkJobId || '';
            this.queue.push(item);
            this.processNext();
        },

        processNext: function () {
            var currentItem;
            if (this.isCancelled) {
                this.resetCancelledUI();
                return;
            }
            if (this.isProcessing || this.isPaused) {
                return;
            }
            if (this.queue.length === 0) {
                this.finishQueue();
                return;
            }

            currentItem = this.queue[0];
            if (!currentItem || !currentItem.id || isNaN(currentItem.id)) {
                notify(smg_main_ajax.i18n.invalidItemSkipped, 'warn');
                this.queue.shift();
                this.processNext();
                return;
            }

            this.isProcessing = true;
            this.activeRunToken = ++this.runToken;
            this.updateBulkStatus();
            this.generateSeo(currentItem, this.activeRunToken);
        },

        generateSeo: function (currentItem, runToken) {
            var self = this;
            var itemId = currentItem.id;
            var itemType = currentItem.type;
            var rowSelector = currentItem.uid ? 'tr[data-uid="' + currentItem.uid + '"]' : 'tr[data-id="' + itemId + '"]';
            var $row = $(rowSelector);
            var $progressBar = $row.find('.smg-progress-bar');
            var $buttons = $row.find('button');
            var ajaxAction = itemType === 'image' ? 'smg_generate_image_seo' : (itemType === 'archive' ? 'smg_generate_archive_from_ui' : 'smg_generate_from_ui');
            var ajaxData = {
                action: ajaxAction,
                nonce: smg_main_ajax.nonce,
                operation_id: currentItem.operationId,
                request_id: currentItem.requestId,
                smg_ai_operation: this.isBulkMode ? 'bulk-' + ajaxAction : ajaxAction,
                bulk_job_id: currentItem.jobId || ''
            };
            var requestFailed = false;
            var stopQueue = false;
            var ignored = false;
        
            if (itemType === 'image') {
                ajaxData.attachment_id = itemId;
            } else if (itemType === 'archive') {
                ajaxData.archive_id = itemId;
                ajaxData.archive_type = currentItem.archiveType || '';
            } else {
                ajaxData.post_id = itemId;
            }

            $buttons.prop('disabled', true);
            $row.addClass('smg-processing').removeClass('smg-in-queue');
            $progressBar.removeClass('is-on-hold is-error').addClass('is-generating').css('width', '100%').find('span').text(smg_main_ajax.i18n.generating);

            this.activeOperationId = currentItem.operationId;
            this.activeRequest = $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: ajaxData,
                timeout: (window.smgAiOps && window.smgAiOps.clientTimeout) || 140000
            }).done(function (response) {
                var data;
                if (self.isCancelled || runToken !== self.activeRunToken) {
                    ignored = true;
                    return;
                }

                data = response && response.data ? response.data : {};
                if (response && response.success) {
                    if (data.status === 'needs_content') {
                        requestFailed = true;
                        $progressBar.removeClass('is-generating is-on-hold').addClass('is-error').css('width', '100%').find('span').text(data.label || smg_main_ajax.i18n.needsContent);
                        notify(data.message || smg_main_ajax.i18n.needsMoreContent, 'warn');
                        return;
                    }
                    if (data.status === 'ok') {
                        if (itemType === 'image' && data.title) {
                            $row.find('.smg-title-cell strong').text(data.title);
                        }
                        $progressBar.removeClass('is-generating is-on-hold is-error').css('width', Number(data.new_coverage || 0) + '%').find('span').text(Number(data.new_coverage || 0) + '%');
                        if (data.same_suggestion && data.message) {
                            notify(data.message, 'info');
                        }
                        return;
                    }
                }

                requestFailed = true;
                data = errorData(null, response);
                stopQueue = !!data.retryable || ['ai_resource_busy', 'ai_user_busy', 'ai_global_limit', 'provider_rate_limited', 'gemini_quota_exceeded', 'ai_timeout', 'provider_timeout', 'provider_unavailable', 'provider_invalid_response', 'empty_response'].indexOf(String(data.error_code || '')) !== -1;
                $progressBar.removeClass('is-generating is-on-hold').addClass('is-error').find('span').text(smg_main_ajax.i18n.error);
                notify(errorMessage(null, response, smg_main_ajax.i18n.unknownError), stopQueue ? 'warn' : 'error');
            }).fail(function (xhr, textStatus) {
                var data;
                if (self.isCancelled || runToken !== self.activeRunToken || textStatus === 'abort') {
                    ignored = true;
                    return;
                }
                requestFailed = true;
                data = errorData(xhr);
                stopQueue = !!data.retryable || xhr.status === 409 || xhr.status === 429 || xhr.status >= 500 || textStatus === 'timeout';
                $progressBar.removeClass('is-generating is-on-hold').addClass('is-error').find('span').text(smg_main_ajax.i18n.error);
                notify(errorMessage(xhr, null, smg_main_ajax.i18n.communicationErrorGenerating), stopQueue ? 'warn' : 'error');
            }).always(function () {
                var delay;
                var queueModelKey;
                var queueModel;
                var rpm;

                if (runToken !== self.activeRunToken) {
                    return;
                }

                self.activeRequest = null;
                self.activeOperationId = '';
                self.isProcessing = false;
                $row.removeClass('smg-processing');
                $buttons.prop('disabled', false);

                if (self.isCancelled || ignored) {
                    self.resetCancelledUI();
                    return;
                }

                self.queue.shift();
                if (stopQueue) {
                    self.stopBulkAfterControlledError();
                    return;
                }

                queueModelKey = itemType === 'image' ? 'image' : 'meta';
                queueModel = smg_main_ajax.current_models && smg_main_ajax.current_models[queueModelKey] ? smg_main_ajax.current_models[queueModelKey] : smg_main_ajax.current_model;
                rpm = Number((smg_main_ajax.rpm_limits && smg_main_ajax.rpm_limits[queueModel]) || 5);
                delay = Math.max(500, Math.round((60 / Math.max(1, rpm)) * 1000 + 300));

                // Continue to the next different item, but never retry the failed request automatically.
                window.setTimeout(function () {
                    if (!self.isCancelled && runToken === self.activeRunToken) {
                        self.processNext();
                    }
                }, requestFailed ? Math.max(delay, 1500) : delay);
            });
        },
        
        stopBulkAfterControlledError: function () {
            this.queue = [];
            this.isPaused = false;
            this.disableBulkUI(false);
            this.restoreRows();
            if (window.SMGAIOperations && typeof window.SMGAIOperations.endJob === 'function') {
                window.SMGAIOperations.endJob(this.bulkJobId);
            }
            this.bulkJobId = '';
        },
            
        cancel: function () {
            var request = this.activeRequest;
            var operationId = this.activeOperationId;
            if (!this.isBulkMode) {
                return;
            }
            
            notify(smg_main_ajax.i18n.bulkProcessCancelled, 'warn');
            this.isCancelled = true;
            this.queue = [];
            this.runToken += 1;
            
            if ((operationId || this.bulkJobId) && window.SMGAIOperations && typeof window.SMGAIOperations.cancel === 'function') {
                window.SMGAIOperations.cancel(operationId, this.bulkJobId);
            }

            if (request && request.readyState !== 4 && typeof request.abort === 'function') {
                request.abort('abort');
            }

            this.activeRequest = null;
            this.activeOperationId = '';
            this.isProcessing = false;
            this.resetCancelledUI();
        },

        restoreRows: function () {
            $('.smg-in-queue, .smg-processing').each(function () {
                var $row = $(this);
                $row.removeClass('smg-in-queue smg-processing');
                $row.find('button').prop('disabled', false);
                // Keep every row action icon unchanged; only restore button availability.
            });
        },

        resetCancelledUI: function () {
            this.disableBulkUI(false);
            this.restoreRows();
            this.isCancelled = false;
            this.isPaused = false;
            if (window.SMGAIOperations && typeof window.SMGAIOperations.endJob === 'function') {
                window.SMGAIOperations.endJob(this.bulkJobId);
            }
            this.bulkJobId = '';
        },

        finishQueue: function () {
            var self = this;
            if (!this.isBulkMode || this.isProcessing || this.isPaused || this.queue.length) {
                return;
            }
            $('.smg-bulk-status').text(smg_main_ajax.i18n.processCompleted);
            window.setTimeout(function () {
                self.disableBulkUI(false);
                if (window.SMGAIOperations && typeof window.SMGAIOperations.endJob === 'function') {
                    window.SMGAIOperations.endJob(self.bulkJobId);
                }
                self.bulkJobId = '';
                if (window.smgLoadPosts) {
                    window.smgLoadPosts();
                }
                if (window.smgLoadMedia) {
                    window.smgLoadMedia();
                }
            }, 1000);
        },

        updateBulkStatus: function () {
            var currentNumber;
            if (!this.isBulkMode || this.bulkTotal <= 0) {
                return;
            }
            currentNumber = this.bulkTotal - this.queue.length + (this.isProcessing ? 1 : 0);
            currentNumber = Math.max(1, Math.min(this.bulkTotal, currentNumber));
            $('.smg-bulk-status').text(smg_main_ajax.i18n.processingOf.replace('{current}', currentNumber).replace('{total}', this.bulkTotal));
        },

        disableBulkUI: function (disabled) {
            $('#smg-doaction, #smg-bulk-action-selector').prop('disabled', disabled);
            if (disabled) {
                $('.smg-bulk-status, #smg-cancel-bulk-action, .smg-bulk-spinner').remove();
                $('#smg-doaction').after('<span class="spinner is-active smg-spinner-inline smg-bulk-spinner"></span><span class="smg-bulk-status"></span><button type="button" id="smg-cancel-bulk-action" class="button button-secondary">' + smg_main_ajax.i18n.cancel + '</button>');
            } else {
                $('.smg-bulk-spinner, .smg-bulk-status, #smg-cancel-bulk-action').remove();
                this.isBulkMode = false;
                this.bulkTotal = 0;
            }
        }
    };

    $(function () {
        $('body').on('click', '.smg-generate-button, .smg-generate-image-seo-button', function (event) {
            var $button = $(this);
            var $row = $button.closest('tr');
            var itemId = $row.data('id');
            var itemType = $button.hasClass('smg-generate-image-seo-button') ? 'image' : ($row.data('itemType') || 'post');
            if (window.SMG_Queue.isProcessing || window.SMG_Queue.queue.length) {
                event.preventDefault();
                return;
            }
            $button.prop('disabled', true);
            window.SMG_Queue.add({
                id: itemId,
                type: itemType,
                archiveType: $row.data('archiveType') || '',
                uid: $row.data('uid') || ''
            });
        });

        $('#smg-doaction').on('click', function (event) {
            var action;
            var $checkedBoxes;
            var tableItemType = '';
            event.preventDefault();
            if (window.SMG_Queue.isBulkMode || window.SMG_Queue.isProcessing) {
                return;
            }

            action = $('#smg-bulk-action-selector').val();
            if (action !== 'generate_seo') {
                notify(smg_main_ajax.i18n.selectBulkAction, 'error');
                return;
            }
             
            if ($('#smg-posts-table').is(':visible')) {
                $checkedBoxes = $('#smg-posts-table').find('tbody .check-column input[type="checkbox"]:checked');
                tableItemType = 'post';
            } else if ($('#smg-media-table').is(':visible')) {
                $checkedBoxes = $('#smg-media-table').find('tbody .check-column input[type="checkbox"]:checked');
                tableItemType = 'image';
            }

            if (!$checkedBoxes || !$checkedBoxes.length) {
                notify(smg_main_ajax.i18n.selectOneItem, 'error');
                return;
            }

            window.SMG_Queue.isCancelled = false;
            window.SMG_Queue.isBulkMode = true;
            window.SMG_Queue.bulkJobId = newId('bulk');
            window.SMG_Queue.bulkTotal = $checkedBoxes.length;
            if (window.SMGAIOperations && typeof window.SMGAIOperations.beginJob === 'function') {
                window.SMGAIOperations.beginJob('bulk-metadata', window.SMG_Queue.bulkJobId);
            }
            window.SMG_Queue.disableBulkUI(true);

            $checkedBoxes.each(function () {
                var $row = $(this).closest('tr');
                var $button = $row.find('.smg-generate-button, .smg-generate-image-seo-button');
                $row.addClass('smg-in-queue');
                $button.prop('disabled', true);
                window.SMG_Queue.add({
                    id: $(this).val(),
                    type: $row.data('itemType') || tableItemType,
                    archiveType: $row.data('archiveType') || '',
                    uid: $row.data('uid') || ''
                });
            });
            window.SMG_Queue.updateBulkStatus(); 
        });

        $('body').on('click', '#smg-cancel-bulk-action', function (event) {
            event.preventDefault();
            window.SMG_Queue.cancel();
        });
    });
}(jQuery));
