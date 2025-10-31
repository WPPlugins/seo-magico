/**
 * @file dashboard-settings.js
 * @description Manages interactivity for the Dashboard and Settings pages.
 * Includes logic for score recalculation, API Key testing, and rule configuration.
 */
(function($) {
    'use strict';

    $(document).ready(function() {

        // =========================================================================
        // DASHBOARD: SCORE RECALCULATION LOGIC
        // =========================================================================
        var isRecalculating = false;

        /**
         * Updates the progress bar UI during recalculation.
         * @param {object} progressData - Progress data from the server.
         */
        function updateProgressUI(progressData) {
            if (!progressData || !$('#seom-recalculation-wrapper').length) return;

            var totalPosts = progressData.total_posts;
            var totalImages = progressData.total_images;
            var totalItems = totalPosts + totalImages;
            var processedPosts = progressData.processed_posts || 0;
            var processedImages = progressData.processed_images || 0;
            var processedItems = processedPosts + processedImages;
            var statusText = '';

            if (progressData.current_step === 'posts' && totalPosts > 0) {
                statusText = seom_main_ajax.i18n.processingContent.replace('{processed}', processedPosts).replace('{total}', totalPosts);
            } else if (totalImages > 0) {
                statusText = seom_main_ajax.i18n.processingImages.replace('{processed}', processedImages).replace('{total}', totalImages);
            }
            
            var percentage = totalItems > 0 ? (processedItems / totalItems) * 100 : 0;
            if (percentage > 100) percentage = 100;
            
            $('#seom-recalc-progress-bar').css('width', percentage + '%');
            $('#seom-recalc-progress-text').text(Math.round(percentage) + '%');
            $('#seom-recalc-status-log').text(statusText);
        }

        /**
         * Makes sequential AJAX calls to process recalculation batches until complete.
         */
        function processNextBatch() {
            if (!isRecalculating) return;

            $.ajax({
                url: seom_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'seom_process_recalc_batch',
                    nonce: seom_main_ajax.nonce
                },
                success: function(response) {
                    if (response.success) {
                        if (response.data.status === 'running') {
                            updateProgressUI(response.data.progress);
                            processNextBatch(); 
                        } else if (response.data.status === 'done') {
                            isRecalculating = false;
                            $('#seom-recalc-progress-bar').css('width', '100%');
                            $('#seom-recalc-progress-text').text('100%');
                            $('#seom-recalc-status-log').text(seom_main_ajax.i18n.processCompletedSuccess);
                            $('#seom-run-analysis').prop('disabled', false).find('.dashicons').removeClass('seom-spin');
                            if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.scoresRecalculated, 'success');
                            setTimeout(function() { window.location.reload(); }, 2000);
                        }
                    } else {
                        isRecalculating = false;
                        if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.errorDuringRecalc, 'error');
                        $('#seom-run-analysis').prop('disabled', false).find('.dashicons').removeClass('seom-spin');
                    }
                },
                error: function() {
                    isRecalculating = false;
                    if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.processStopped, 'error');
                    $('#seom-run-analysis').prop('disabled', false).find('.dashicons').removeClass('seom-spin');
                }
            });
        }

        // Handler for the "Analyze and Recalculate" button.
        $('#seom-run-analysis').on('click', function(e) {
            e.preventDefault();
            if (isRecalculating) return;

            var $btn = $(this);
            var $icon = $btn.find('.dashicons');
            
            $btn.prop('disabled', true);
            $icon.addClass('seom-spin');
            $('#seom-recalculation-wrapper').slideDown();

            $.ajax({
                url: seom_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'seom_start_recalculation', nonce: seom_main_ajax.nonce },
                success: function(response) {
                    if (response.success) {
                        isRecalculating = true;
                        if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.analysisBegun, 'info');
                        updateProgressUI(response.data.progress);
                        processNextBatch(); 
                    } else {
                        if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.errorStartingRecalc, 'error');
                        $btn.prop('disabled', false);
                        $icon.removeClass('seom-spin');
                    }
                },
                error: function() {
                    if(window.smgShowNotification) window.smgShowNotification(seom_main_ajax.i18n.errorStartingComm, 'error');
                    $btn.prop('disabled', false);
                    $icon.removeClass('seom-spin');
                }
            });
        });

        // =========================================================================
        // ADDITIONAL DASHBOARD LOGIC
        // =========================================================================

        // Trigger initial scan if it's the first time the plugin is activated.
        if (seom_main_ajax.needs_initial_scan && $('#seom-run-analysis').length) {
            if(window.smgShowNotification) window.smgShowNotification('Starting first site analysis. Please wait...', 'info');
            $('#seom-run-analysis').trigger('click');
            $.post(seom_main_ajax.ajax_url, { action: 'seom_dismiss_initial_scan', nonce: seom_main_ajax.nonce });
        }
        
        // Confirmation for forced reset.
        $('#seom-force-reset-link').on('click', function(e) {
            if (!confirm('Are you sure you want to force reset the analysis process?')) {
                e.preventDefault();
                return;
            }
            $(this).css({ 'pointer-events': 'none', 'opacity': '0.5' }).text('Resetting...');
        });

        /**
         * Renders the API quota gauges on the dashboard.
         */
        function renderQuotaDashboard() {
            if (!$('#seom-flash-quota-card').length) return; 
    
            function updateGauge(model) {
                var quotaInfo = seom_main_ajax.quota_info[model];
                var usage = quotaInfo.usage;
                var limit = quotaInfo.limit;
                
                var percentage = limit > 0 ? (usage / limit) * 100 : 0;
                var displayPercentage = Math.round(percentage);
                
                var rotationPercentage = Math.min(percentage, 100);
                var rotationDegrees = rotationPercentage * 1.8;
    
                $('#seom-' + model + '-usage').text(usage);
                $('#seom-' + model + '-limit').text(limit);
                $('#seom-' + model + '-percentage').text(displayPercentage + '%');
                $('#seom-' + model + '-gauge-fill').css('transform', 'rotate(' + rotationDegrees + 'deg)');
    
                if (percentage > 100) {
                    $('#seom-' + model + '-quota-card .seom-gauge').addClass('is-over-limit');
                } else {
                    $('#seom-' + model + '-quota-card .seom-gauge').removeClass('is-over-limit');
                }
            }
    
            updateGauge('flash');
            updateGauge('pro');
        }
        renderQuotaDashboard();


        // =========================================================================
        // SETTINGS PAGE: INTERACTIVITY LOGIC
        // =========================================================================
        
        // Hide "Settings saved" notice after a few seconds.
        $('#seom-settings-saved-notice').delay(3000).fadeOut(500);

        // Handler for the "Test API Connection" button.
        $('#seom-test-api-key').on('click', function() {
            var $btn = $(this);
            var $resultsContainer = $('#seom-api-test-results');
            var apiKey = $('#seom_gemini_api_key').val();

            $btn.prop('disabled', true).find('.dashicons').addClass('seom-spin');
            $resultsContainer.html('<p style="color:#555;"><em>' + seom_main_ajax.i18n.testing + '</em></p>').slideDown();

            $.ajax({
                url: seom_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'seom_test_api_connection', nonce: seom_main_ajax.nonce, api_key: apiKey },
                success: function(response) {
                    if (response.success) {
                        var html = '<div style="color: #4caf50; border-left: 3px solid #4caf50; padding-left: 10px;">' +
                            '<strong>' + response.data.message + '</strong><br>' +
                            '<small>Latency: ' + response.data.latency + 'ms | ' +
                            'Quota usage today (Flash/Pro): ' + response.data.quota.flash + '/' + response.data.quota.pro + '</small>' +
                            '</div>';
                        $resultsContainer.html(html);
                    } else {
                        var errorHtml = '<div style="color: #d63638; border-left: 3px solid #d63638; padding-left: 10px;">' +
                            '<strong>' + seom_main_ajax.i18n.connectionError + '</strong><br>' +
                            '<small>' + response.data.message + '</small>' +
                            '</div>';
                        $resultsContainer.html(errorHtml);
                    }
                },
                error: function() {
                    $resultsContainer.html('<div style="color: #d63638; border-left: 3px solid #d63638; padding-left: 10px;"><strong>' + seom_main_ajax.i18n.communicationError + '</strong></div>');
                },
                complete: function() {
                    $btn.prop('disabled', false).find('.dashicons').removeClass('seom-spin');
                }
            });
        });

        // Logic to enable/disable granular Autopilot options.
        if ($('#seom-settings-form').length) {
            var $masterSwitch = $('#seom-autopilot-master-switch');
            var $granularOptions = $('.seom-autopilot-granular-options input[type="checkbox"]');
            var $granularLabels = $granularOptions.closest('label');

            function toggleGranularOptions() {
                if ($masterSwitch.is(':checked')) {
                    $granularOptions.prop('disabled', false);
                    $granularLabels.css('opacity', 1);
                } else {
                    $granularOptions.prop('disabled', true);
                    $granularLabels.css('opacity', 0.5);
                }
            }
            toggleGranularOptions();
            $masterSwitch.on('change', toggleGranularOptions);
        }
        
        // --- CSP FIX START ---
        // Logic for the AI model rules UI (Advanced).
        // Rewritten to be CSP-compliant by avoiding wp.template().
        var $rulesWrapper = $('#seom-granular-controls-wrapper');
        if ($rulesWrapper.length) {
            var $rulesBody = $('#seom-rules-body');

            /**
             * Creates and returns the HTML for a new rule row.
             * @param {number} index - The index for the new row.
             * @returns {jQuery} A jQuery object representing the new table row.
             */
            function createRuleRow(index) {
                var rowHtml = `
                    <tr class="seom-rule-row">
                        <td class="seom-rule-sort-handle" style="cursor: move; text-align: center; vertical-align: middle;"><span class="dashicons dashicons-menu"></span></td>
                        <td>
                            <select name="seom_settings[granular_models][${index}][type]" class="seom-rule-type-select">
                                <option value="post_type">Tipo de Contenido</option>
                                <option value="category">seom_main_ajax.i18n.category</option>
                                <option value="post_tag">seom_main_ajax.i18n.tag</option>
                            </select>
                        </td>
                        <td>
                            <select name="seom_settings[granular_models][${index}][value]" class="seom-rule-value-select large-text"></select>
                        </td>
                        <td>
                            <select name="seom_settings[granular_models][${index}][model]">
                                <option value="gemini-2.0-flash">Gemini Flash</option>
                                <option value="gemini-2.5-pro">Gemini Pro</option>
                            </select>
                        </td>
                        <td style="text-align: right;">
                            <button type="button" class="button button-link-delete seom-remove-rule-button">
                                <span class="dashicons dashicons-trash"></span>
                            </button>
                        </td>
                    </tr>
                `;
                return $(rowHtml);
            }

            /**
             * Populates the "Value" select based on the selected "Condition".
             * @param {jQuery} $row - The table row of the rule.
             * @param {string} selectedType - The condition type (post_type, category, etc.).
             * @param {string} selectedValue - The saved value to pre-select.
             */
            function populateValueSelect($row, selectedType, selectedValue) {
                var $valueSelect = $row.find('.seom-rule-value-select');
                var options = seom_main_ajax.granular_options[selectedType] || [];
                $valueSelect.empty();
                $.each(options, function(i, option) {
                    $valueSelect.append($('<option>', { value: option.value, text: option.label }));
                });
                if (selectedValue) {
                    $valueSelect.val(selectedValue);
                }
            }

            /**
             * Re-indexes the rule field names for proper saving after sorting.
             */
            function reindexRows() {
                $rulesBody.find('.seom-rule-row').each(function(index) {
                    $(this).find('select, input').each(function() {
                        var name = $(this).attr('name');
                        if (name) {
                            $(this).attr('name', name.replace(/\[\d+\]/, '[' + index + ']'));
                        }
                    });
                });
            }
            
            $('#seom-add-rule-button').on('click', function() {
                var newIndex = $rulesBody.find('.seom-rule-row').length;
                var $newRow = createRuleRow(newIndex);
                $rulesBody.find('.seom-no-rules-row').remove();
                $rulesBody.append($newRow);
                populateValueSelect($newRow, 'post_type', '');
            });

            $rulesBody.on('click', '.seom-remove-rule-button', function() {
                $(this).closest('tr').remove();
                reindexRows();
                if ($rulesBody.find('.seom-rule-row').length === 0) {
                     $rulesBody.html('<tr class="seom-no-rules-row"><td colspan="5" style="text-align: center;">seom_main_ajax.i18n.noRules</td></tr>');
                }
            });

            $rulesBody.on('change', '.seom-rule-type-select', function() {
                var selectedType = $(this).val();
                var $row = $(this).closest('tr');
                populateValueSelect($row, selectedType, '');
            });

            // Populate saved values on page load.
            $rulesBody.find('.seom-rule-row').each(function() {
                var $row = $(this);
                var savedRuleType = $row.find('.seom-rule-type-select').val();
                var nameAttr = $row.find('.seom-rule-type-select').attr('name');
                if (nameAttr) {
                    var indexMatch = nameAttr.match(/\[(\d+)\]/);
                    if (indexMatch) {
                        var index = parseInt(indexMatch[1]);
                        var savedRules = seom_main_ajax.granular_options.saved_rules;
                        if(savedRules && savedRules[index]) {
                            var savedRuleValue = savedRules[index].value;
                            populateValueSelect($row, savedRuleType, savedRuleValue);
                        }
                    }
                }
            });
            
            // Enable drag and drop to reorder rules.
            $rulesBody.sortable({
                handle: '.seom-rule-sort-handle',
                axis: 'y',
                update: reindexRows
            }).disableSelection();
        }
        // --- CSP FIX END ---
    });

})(jQuery);