/**
 * @file backlink-audit.js
 * @description Manages the Backlink Risk Signals page, including GSC authentication, API/file analysis, and manual review guidance.
 */
(function($) {
    'use strict';

    let backlinkData = [];
    let currentSort = {
        column: 'risk',
        order: 'desc'
    };
    const riskOrder = { 'High': 4, 'Manual review required': 3, 'Medium': 2, 'Review': 2, 'Low': 1, 'Error': 0, 'Unknown': 0 };

    function smgBacklinkShortText(value, limit) {
        var text = (value || '').toString().replace(/\s+/g, ' ').trim();
        limit = limit || 180;
        return text.length > limit ? text.substring(0, limit - 1) + '…' : text;
    }

    // Only use a bounded JSON message; never render arbitrary response HTML.
    function smgBacklinkImportError(response, fallback) {
        var data = response && response.data;
        var message = data && typeof data.message === 'string' ? data.message : '';
        return smgBacklinkShortText(message, 300) || fallback;
    }

    function smgRenderBacklinkImportError(message) {
        renderTable(null);
        var $cell = $('<td/>', {colspan: 7, class: 'smg-table-no-results smg-error-text', text: message});
        $('#smg-backlinks-table-body').empty().append($('<tr/>').append($cell));
        window.smgShowNotification(message, 'error');
    }

    function smgEnsureBacklinkProgress() {
        var $progress = $('#smg-backlink-analysis-progress');

        if (!$progress.length) {
            var html = '' +
                '<div id="smg-backlink-analysis-progress" class="smg-backlink-progress" style="display:none;">' +
                    '<div class="smg-backlink-progress__head">' +
                        '<div class="smg-backlink-progress__label-wrap">' +
                            '<span class="smg-backlink-progress__pulse" aria-hidden="true"></span>' +
                            '<div>' +
                                '<strong class="smg-backlink-progress__title">Backlink risk analysis</strong>' +
                                '<p class="smg-backlink-progress__status">Preparing analysis...</p>' +
                            '</div>' +
                        '</div>' +
                        '<div class="smg-backlink-progress__meta">' +
                            '<span class="smg-backlink-progress__percent">0%</span>' +
                            '<span class="smg-backlink-progress__count">0 / 0</span>' +
                        '</div>' +
                    '</div>' +
                    '<div class="smg-backlink-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">' +
                        '<span class="smg-backlink-progress__fill" style="width:0%"></span>' +
                    '</div>' +
                '</div>';

            var $target = $('#smg-backlink-results-area');
            if ($target.length) {
                $target.before(html);
            } else {
                $('#smg-backlink-uploader-form').after(html);
            }

            $progress = $('#smg-backlink-analysis-progress');
        }

        return $progress;
    }

    function smgUpdateBacklinkProgress(done, total, status) {
        var $progress = smgEnsureBacklinkProgress();
        var percent = total > 0 ? Math.round((done / total) * 100) : 0;
        percent = Math.max(0, Math.min(100, percent));

        $progress.show().removeClass('is-complete').addClass('is-running');
        $progress.find('.smg-backlink-progress__count').text(done + ' / ' + total + ' domains');
        $progress.find('.smg-backlink-progress__percent').text(percent + '%');
        $progress.find('.smg-backlink-progress__fill').css('width', percent + '%');
        $progress.find('.smg-backlink-progress__track').attr('aria-valuenow', percent);
        $progress.find('.smg-backlink-progress__status').text(status || 'Analyzing...');
    }

    function smgHideBacklinkProgress() {
        var $progress = $('#smg-backlink-analysis-progress');
        if ($progress.length) {
            $progress.removeClass('is-running').addClass('is-complete');
            window.setTimeout(function() {
                $progress.fadeOut(250);
            }, 2600);
        }
    }

    function renderTable(data) {
        var $tableBody = $('#smg-backlinks-table-body');
        $tableBody.empty();
        $('#smg-export-disavow-button').prop('disabled', true);

        if (!data || data.length === 0) {
            $tableBody.html('<tr><td colspan="7" class="smg-table-no-results">' + smg_main_ajax.i18n.noContentFound + '</td></tr>');
            return;
        }

        $.each(data, function(i, item) {
            var safeDomain = $('<div/>').text(item.domain || '').html();
            var safeReason = $('<div/>').text(smgBacklinkShortText(item.reason || 'N/A', 180)).html();
            var safeRecommendation = $('<div/>').text(smgBacklinkShortText(item.recommendation || 'Review manually', 90)).html();
            var riskClass = 'smg-risk-' + (Object.prototype.hasOwnProperty.call(riskOrder, item.risk) ? item.risk : 'Unknown').toLowerCase().replace(/\s+/g, '-');
            var riskHtml = '<span class="smg-risk-label ' + riskClass + '">' + $('<div/>').text(item.risk || 'N/A').html() + '</span>';
            var safeBrowsingStatus = String(item.safe_browsing_status || 'unknown').toLowerCase();
            if (['safe', 'threat', 'unknown'].indexOf(safeBrowsingStatus) === -1) {
                safeBrowsingStatus = 'unknown';
            }
            var safeBrowsingLabel = safeBrowsingStatus === 'safe' ? 'No threat match' : (safeBrowsingStatus === 'threat' ? 'Threat' : (item.safe_browsing_error === 'not_requested' ? 'Not checked' : 'Unknown'));
            var safeBrowsingClass = safeBrowsingStatus === 'safe' ? 'smg-risk-low' : (safeBrowsingStatus === 'threat' ? 'smg-risk-high' : 'smg-risk-medium');
            var safeBrowsingTitle = safeBrowsingStatus === 'safe'
                ? 'Google Safe Browsing checked this domain and did not return a threat match.'
                : (safeBrowsingStatus === 'threat'
                    ? ('Google Safe Browsing returned a threat match' + (item.safe_browsing_type ? ': ' + item.safe_browsing_type : '.') )
                    : ('Safe Browsing could not be confirmed' + (item.safe_browsing_error ? ': ' + item.safe_browsing_error : '.')));
            var safeBrowsingHtml = $('<span/>', {class: 'smg-risk-label ' + safeBrowsingClass, title: safeBrowsingTitle, text: safeBrowsingLabel})[0].outerHTML;
            var rowsGrouped = parseInt(item.rows_grouped || 0, 10);
            var rowsText = rowsGrouped > 1 ? '<br><small>Rows grouped: ' + rowsGrouped + '</small>' : '';

            var row = '<tr>' +
                      '<th class="check-column"></th>' +
                      '<td><strong>' + safeDomain + '</strong>' + rowsText + '</td>' +
                      '<td>' + (parseInt(item.link_count, 10) || 0) + (typeof item.metric_share === 'number' && Number.isFinite(item.metric_share) ? '<br><small>' + item.metric_share.toFixed(2) + '% of imported total</small>' : '') + '</td>' +
                      '<td>' + riskHtml + '</td>' +
                      '<td>' + safeBrowsingHtml + '</td>' +
                      '<td><small>' + safeReason + '</small></td>' +
                      '<td>' + safeRecommendation + '</td>' +
                      '</tr>';
            $tableBody.append(row);
        });
    }

    function sortData(column) {
        // ... (La función sortData existente permanece igual) ...
         if (currentSort.column === column) {
            currentSort.order = currentSort.order === 'asc' ? 'desc' : 'asc';
        } else {
            currentSort.column = column;
            currentSort.order = 'asc'; // Default a ASC al cambiar columna
        }

        backlinkData.sort(function(a, b) {
            let valA = a[column];
            let valB = b[column];

            // Ordenamiento especial para 'risk'
            if (column === 'risk') {
                valA = riskOrder[valA] || 0;
                valB = riskOrder[valB] || 0;
            }
            // Ordenamiento numérico para 'link_count'
            else if (column === 'link_count') {
                valA = parseInt(valA, 10) || 0;
                valB = parseInt(valB, 10) || 0;
            }
            // Ordenamiento de strings (case-insensitive)
            else if (typeof valA === 'string') {
                valA = valA.toLowerCase();
                valB = valB.toLowerCase();
            }

            if (valA < valB) {
                return currentSort.order === 'asc' ? -1 : 1;
            }
            if (valA > valB) {
                return currentSort.order === 'asc' ? 1 : -1;
            }
            return 0; // Son iguales
        });

        renderTable(backlinkData);

        // Actualizar clases CSS en las cabeceras
        $('#smg-backlinks-table thead th.sortable').removeClass('sorted asc desc');
        var $activeTh = $('#smg-backlinks-table thead th[data-sort-by="' + column + '"]');
        $activeTh.addClass('sorted').addClass(currentSort.order);
    }

    // NUEVO: Función para cargar los sitios GSC
    function loadGscSites() {
        var $select = $('#smg-gsc-site-select');
        $select.prop('disabled', true).html('<option value="">' + smg_main_ajax.i18n.loading + '</option>');

        $.ajax({
            url: smg_main_ajax.ajax_url,
            type: 'POST',
            data: { action: 'smg_get_gsc_sites', nonce: smg_main_ajax.nonce },
            success: function(response) {
                if (response.success && response.data.sites.length > 0) {
                    $select.empty();
                    $.each(response.data.sites, function(i, siteUrl) {
                        $select.append($('<option>', { value: siteUrl, text: siteUrl }));
                    });
                    $select.prop('disabled', false);
                } else {
                    var errorMsg = response.data.message || 'No sites found or error loading sites.';
                    $select.html('<option value="">' + errorMsg + '</option>');
                     $('#smg-fetch-gsc-domains-btn').prop('disabled', true); // Deshabilitar fetch si no hay sitios
                     $('#smg-gsc-api-error-message').text(errorMsg).show();
                }
            },
            error: function() {
                $select.html('<option value="">' + smg_main_ajax.i18n.communicationError + '</option>');
                $('#smg-fetch-gsc-domains-btn').prop('disabled', true);
                $('#smg-gsc-api-error-message').text(smg_main_ajax.i18n.communicationError).show();
            }
        });
    }

    // NUEVO: Función para manejar el proceso de análisis (API o CSV)
    function smgMakeFallbackBacklinkResult(item, reason) {
        return {
            domain: item.domain || '',
            link_count: parseInt(item.link_count || item.occurrences || 0, 10) || 0,
            risk: 'Unknown',
            reason: reason || 'This batch could not be analyzed automatically. Review a sample before taking action.',
            recommendation: 'Review a sample before taking action.',
            confidence: 'low',
            evidence: [],
            safe_browsing_status: 'unknown',
            safe_browsing_error: 'batch_analysis_failed',
            safe_browsing_type: '',
            rows_grouped: parseInt(item.rows_grouped || item.occurrences || item.link_count || 0, 10) || 0
        };
    }

    function smgAnalyzeBacklinkBatch(batch) {
        return $.ajax({
            url: smg_main_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'smg_analyze_gsc_domains',
                nonce: smg_main_ajax.nonce,
                domains: batch,
                backlink_mode: 'remote'
            }
        });
    }

    function analyzeDomains(domainsList) {
        if (!domainsList || domainsList.length === 0) {
            window.smgShowNotification('No domains to analyze.', 'warn');
            renderTable([]);
            return;
        }

        backlinkData = [];
        $('#smg-backlink-uploader-form button[type=submit]').prop('disabled', true);
        var batchSize = 1;
        var activeModel = smg_main_ajax.current_models && smg_main_ajax.current_models.default ? smg_main_ajax.current_models.default : smg_main_ajax.current_model;
        var modelRpm = Number((smg_main_ajax.rpm_limits && smg_main_ajax.rpm_limits[activeModel]) || 5);
        var delayMs = Math.max(1200, Math.ceil(60000 / Math.max(1, modelRpm)) + 300);
        var total = domainsList.length;
        var index = 0;
        var failedBatches = 0;

        $('#smg-export-disavow-button').prop('disabled', true);
        $('#smg-backlinks-table-body').html('<tr><td colspan="7" class="smg-table-loading"><span class="spinner is-active smg-spinner-inline"></span> Preparing backlink risk analysis in small batches...</td></tr>');
        smgUpdateBacklinkProgress(0, total, 'Preparing the domain list…');

        function updateProgress() {
            var done = Math.min(index, total);
            var status = 'Working in small batches so the server does not timeout…';
            smgUpdateBacklinkProgress(done, total, status);

            if ($('#smg-backlinks-table-body').find('.smg-table-loading').length) {
                $('#smg-backlinks-table-body').find('.smg-table-loading').html('<span class="spinner is-active smg-spinner-inline"></span> Analyzing backlink risk in batches: ' + done + ' / ' + total + ' domains...');
            }
        }

        function finish() {
            if (backlinkData.length > 0) {
                sortData(currentSort.column);
            } else {
                renderTable([]);
            }

            var msg = 'External review complete. ' + backlinkData.length + ' domain results (including any incomplete checks).';
            if (failedBatches > 0) {
                msg += ' Some batches used a safe fallback instead of stopping the whole analysis.';
            }
            smgUpdateBacklinkProgress(total, total, 'Analysis complete. Results are shown below.');
            smgHideBacklinkProgress();
            $('#smg-backlink-uploader-form button[type=submit]').prop('disabled', false).text('Analyze File');
            window.smgShowNotification(msg, failedBatches > 0 ? 'warn' : 'success');
        }

        function runNextBatch() {
            if (index >= total) {
                finish();
                return;
            }

            var batch = domainsList.slice(index, index + batchSize);
            index += batch.length;
            updateProgress();

            smgAnalyzeBacklinkBatch(batch)
                .done(function(response) {
                    if (response.success && response.data && response.data.domains) {
                        backlinkData = backlinkData.concat(response.data.domains);
                    } else {
                        failedBatches++;
                        var reason = (response.data && response.data.message) ? response.data.message : 'The analyzer could not complete this batch.';
                        backlinkData = backlinkData.concat(batch.map(function(item) {
                            return smgMakeFallbackBacklinkResult(item, reason);
                        }));
                    }

                    sortData(currentSort.column);
                    smgUpdateBacklinkProgress(Math.min(backlinkData.length, total), total, 'Analyzed ' + Math.min(backlinkData.length, total) + ' of ' + total + ' domains.');
                })
                .fail(function(jqXHR) {
                    var fallback = 'Communication error while analyzing this small batch.';
                    var reason = window.SMGAIOperations && typeof window.SMGAIOperations.getErrorMessage === 'function'
                        ? window.SMGAIOperations.getErrorMessage(jqXHR, null, fallback)
                        : fallback;
                    failedBatches++;
                    backlinkData = backlinkData.concat(batch.map(function(item) {
                        return smgMakeFallbackBacklinkResult(item, reason);
                    }));
                    sortData(currentSort.column);
                    smgUpdateBacklinkProgress(Math.min(backlinkData.length, total), total, 'Analyzed ' + Math.min(backlinkData.length, total) + ' of ' + total + ' domains.');
                })
                .always(function() {
                    window.setTimeout(runNextBatch, delayMs);
                });
        }

        runNextBatch();
    }

    $(document).ready(function() {
        if (!$('#smg-backlink-audit-main').length && !$('#smg-backlink-connect-card').length) { return; }

        var $connectCard = $('#smg-backlink-connect-card');
        var $mainAuditSection = $('#smg-backlink-audit-main');
        var $siteSelectContainer = $('#smg-gsc-site-selector-container');
        var $csvUploaderContainer = $('#smg-gsc-uploader-container');
        var $resultsArea = $('#smg-backlink-results-area');
        var $loadingSpinner = $('#smg-gsc-loading-spinner');
        var $apiErrorMessage = $('#smg-gsc-api-error-message');

        // CSV/TXT upload is the primary backlink audit flow. Google Search Console
        // does not expose the full Links export through the Search Analytics API.
        $connectCard.hide();
        $mainAuditSection.show();
        $siteSelectContainer.hide();

        // --- Manejador para Fetch & Analyze API ---
        $('#smg-fetch-gsc-domains-btn').on('click', function() {
            var $btn = $(this);
            var selectedSite = $('#smg-gsc-site-select').val();

            if (!selectedSite) {
                window.smgShowNotification('Please select a site from the list.', 'warn');
                return;
            }

            $btn.prop('disabled', true);
            $loadingSpinner.addClass('is-active');
            $apiErrorMessage.hide();
            renderTable(null); // Limpiar tabla
            // FIX: Removed inline style, added class
            $('#smg-backlinks-table-body').html('<tr><td colspan="7" class="smg-table-loading"><span class="spinner is-active smg-spinner-inline"></span> Fetching domains from GSC API...</td></tr>');


            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'smg_fetch_gsc_linking_domains',
                    nonce: smg_main_ajax.nonce,
                    site_url: selectedSite
                },
                success: function(response) {
                    if (response.success && response.data.domains && response.data.domains.length > 0) {
                        window.smgShowNotification('Domains fetched via API. Starting AI analysis...', 'info');
                        analyzeDomains(response.data.domains); // Llamar a la función de análisis
                    } else {
                        // Error o no dominios
                        var msg = response.data.message || 'Could not fetch domains via API. Try the CSV method.';
                        $apiErrorMessage.text(msg).show();
                        window.smgShowNotification(msg, 'error');
                         renderTable([]); // Mostrar tabla vacía con mensaje
                         // FIX: Removed inline style, added class
                         $('#smg-backlinks-table-body').html('<tr><td colspan="7" class="smg-table-no-results">' + msg + '</td></tr>');
                    }
                },
                error: function(jqXHR) {
                     var errorMsg = smg_main_ajax.i18n.communicationError;
                     if (jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
                         errorMsg = jqXHR.responseJSON.data.message;
                     }
                    $apiErrorMessage.text('Error: ' + errorMsg).show();
                    window.smgShowNotification('Error fetching domains: ' + errorMsg, 'error');
                    renderTable([]);
                    // FIX: Removed inline style, added class
                    $('#smg-backlinks-table-body').html('<tr><td colspan="7" class="smg-table-no-results smg-error-text">' + errorMsg + '</td></tr>');
                },
                complete: function() {
                    $btn.prop('disabled', false);
                    $loadingSpinner.removeClass('is-active');
                    // El spinner de análisis se maneja dentro de analyzeDomains
                }
            });
        });


        // --- Manejador para Analyze File ---
        $('#smg-backlink-uploader-form').on('submit', function(e) {
            e.preventDefault();
            var $fileInput = $('#smg-backlink-file-input');
            var $submitButton = $(this).find('button[type="submit"]');

            if (!$fileInput[0].files.length) {
                window.smgShowNotification('Please select a CSV or TXT file to analyze.', 'warn');
                return;
            }

            $submitButton.prop('disabled', true).text('Analyzing...');
            $apiErrorMessage.hide(); // Ocultar errores API si se usa CSV
            renderTable(null); // Limpiar tabla y mostrar spinner
            // FIX: Removed inline style, added class
            $('#smg-backlinks-table-body').html('<tr><td colspan="7" class="smg-table-loading"><span class="spinner is-active smg-spinner-inline"></span> Reading CSV/TXT and grouping domains...</td></tr>');
            $('#smg-export-disavow-button').prop('disabled', true);


            var analyzingRemotely = false;
            var formData = new FormData();
            formData.append('backlink_file', $fileInput[0].files[0]);
            formData.append('action', 'smg_process_backlink_file'); // Acción original para CSV
            formData.append('nonce', smg_main_ajax.nonce);
            formData.append('backlink_mode', $('#smg-backlink-remote-mode').is(':checked') ? 'remote' : 'local');
            $('#smg-backlink-import-summary').text('');

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: formData,
                processData: false, contentType: false,
                success: function(response) {
                    if (response && response.success && response.data && Array.isArray(response.data.domains)) {
                        var parsedDomains = response.data.domains || [];
                        var metric = response.data.metric === 'reported_links' ? 'Reported links (sum of file counts)' : (response.data.metric === 'reported_linking_pages' ? 'Reported linking pages (not link counts)' : 'Imported rows (not link counts)');
                        $('#smg-backlink-import-summary').text(metric + '. ' + parsedDomains.length + ' / ' + response.data.total_hosts + ' hosts shown; ' + response.data.valid_rows + ' valid external rows, ' + response.data.invalid_rows + ' invalid rows, ' + response.data.own_rows + ' own-host rows excluded. Link existence is not verified by import.');
                        parsedDomains.forEach(function(item) { item.metric = response.data.metric; });
                        if (response.data.requires_analysis || response.data.parse_only) {
                            window.smgShowNotification(response.data.message || ('Parsed ' + parsedDomains.length + ' domains. Starting batch analysis...'), 'info');
                            analyzingRemotely = true;
                            analyzeDomains(parsedDomains);
                        } else {
                            backlinkData = parsedDomains;
                            sortData(currentSort.column);
                            window.smgShowNotification(response.data.message || ('Local import complete. ' + parsedDomains.length + ' hosts grouped; risk not assessed.'), 'success');
                        }
                    } else {
                        smgRenderBacklinkImportError(smgBacklinkImportError(response, smg_main_ajax.i18n.communicationError));
                    }
                },
                error: function(jqXHR) {
                    // Expected upload validation errors return HTTP 400 with a JSON message.
                    var response = jqXHR && jqXHR.status === 400 ? jqXHR.responseJSON : null;
                    smgRenderBacklinkImportError(smgBacklinkImportError(response, smg_main_ajax.i18n.communicationError));
                },
                complete: function() {
                    if (!analyzingRemotely) $submitButton.prop('disabled', false).text('Analyze File');
                    $fileInput.val(''); // Limpiar el input de archivo
                }
            });
        });

        // --- Manejador para Ordenar Tabla ---
        $('#smg-backlinks-table').on('click', 'th.sortable', function() {
            var column = $(this).data('sort-by');
            sortData(column);
        });

        // --- Manejador para Exportar Disavow ---
        $('body').on('click', '#smg-export-disavow-button', function() {
            window.smgShowNotification('Disavow export is disabled. Review domains manually and use disavow only with clear evidence.', 'warn');
            return false;
           // ... (La lógica de exportación existente permanece igual) ...
            var $checkedBoxes = $('#smg-backlinks-table-body').find('input[type="checkbox"]:checked');
            if ($checkedBoxes.length === 0) { window.smgShowNotification('Please select at least one domain to disavow.', 'warn'); return; }
            var fileContent = '# SEO Magic Disavow File - Generated on ' + new Date().toISOString() + '\n';
            fileContent += '# This file lists domains you have chosen to disavow. Upload it to the Google Disavow Tool.\n';
            fileContent += '# https://search.google.com/search-console/disavow-links\n\n';
            $checkedBoxes.each(function() { fileContent += 'domain:' + $(this).val() + '\n'; });
            var blob = new Blob([fileContent], { type: 'text/plain;charset=utf-8' });
            var link = document.createElement("a");
            var url = URL.createObjectURL(blob);
            link.setAttribute("href", url);
            link.setAttribute("download", "disavow_" + new Date().toISOString().split('T')[0] + ".txt"); // Nombre de archivo con fecha
            link.style.visibility = 'hidden';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            window.smgShowNotification('Disavow file generated successfully!', 'success');
        });

         // --- Manejador para Botón de Conexión GSC ---
        $('#smg-connect-gsc-button').on('click', function(e) {
           // ... (La lógica de conexión existente permanece igual) ...
            e.preventDefault();
            var $btn = $(this);
            $btn.prop('disabled', true).text(smg_main_ajax.i18n.loading);
            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'smg_get_google_auth_url', nonce: smg_main_ajax.nonce },
                success: function(response) { if (response.success) { window.location.href = response.data.auth_url; } else { window.smgShowNotification(response.data.message || smg_main_ajax.i18n.communicationError, 'error'); $btn.prop('disabled', false).text('Connect with Google'); } },
                error: function() { window.smgShowNotification(smg_main_ajax.i18n.communicationError, 'error'); $btn.prop('disabled', false).text('Connect with Google'); }
            });
        });

         // --- Manejador para Botón de Desconexión GSC ---
         $('#smg-disconnect-gsc-button').on('click', function(e) {
            e.preventDefault();
            if (!confirm('Are you sure you want to disconnect your Google Account?')) {
                return;
            }
            var $btn = $(this);
            $btn.prop('disabled', true).text('Disconnecting...');
            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'smg_disconnect_google_account', nonce: smg_main_ajax.nonce },
                success: function(response) {
                    if (response.success) {
                        window.smgShowNotification(response.data.message, 'success');
                        // Actualizar UI al estado desconectado
                        $('#smg-backlink-connect-card').show();
                        $('#smg-backlink-audit-main').show();
                        smg_main_ajax.is_gsc_connected = false; // Actualizar estado global
                        renderTable([]); // Limpiar tabla
                    } else {
                         window.smgShowNotification(response.data.message || 'Error disconnecting.', 'error');
                         $btn.prop('disabled', false).text('Disconnect Google Account');
                    }
                },
                error: function() {
                    window.smgShowNotification(smg_main_ajax.i18n.communicationError, 'error');
                     $btn.prop('disabled', false).text('Disconnect Google Account');
                }
            });
        });

        // --- Manejo de parámetros URL de autenticación ---
        var urlParams = new URLSearchParams(window.location.search);
        var cleanUrl = window.location.protocol + "//" + window.location.host + window.location.pathname + '?page=smg-backlink-audit';
        if (urlParams.has('smg_auth_success')) {
            window.smgShowNotification('Successfully connected to Google Search Console!', 'success');
             // Actualizar UI al estado conectado sin recargar (opcional, recargar es más simple)
             $('#smg-backlink-connect-card').hide();
             $('#smg-backlink-audit-main').show();
             smg_main_ajax.is_gsc_connected = true;
             // Local import is independent of Google authentication.
            window.history.replaceState({}, '', cleanUrl); // Limpiar URL
        } else if (urlParams.has('smg_auth_error')) {
            window.smgShowNotification('Authentication failed: ' + urlParams.get('smg_auth_error'), 'error');
            window.history.replaceState({}, '', cleanUrl); // Limpiar URL
        }

        // --- Filtro de búsqueda en la tabla ---
         var searchTimeout;
         $('#smg-backlink-search-input').on('keyup', function() {
             clearTimeout(searchTimeout);
             var searchTerm = $(this).val().toLowerCase();
             searchTimeout = setTimeout(function() {
                 if (!backlinkData || backlinkData.length === 0) return;

                 if (searchTerm === '') {
                     renderTable(backlinkData); // Mostrar todos si la búsqueda está vacía
                     return;
                 }

                 var filteredData = backlinkData.filter(function(item) {
                     return item.domain.toLowerCase().includes(searchTerm);
                 });
                 renderTable(filteredData);
             }, 300); // Esperar 300ms antes de filtrar
         });

         // --- Checkbox "Select All" ---
         $('#smg-backlinks-table').on('change', '#cb-select-all-1', function() {
             var isChecked = $(this).prop('checked');
             $('#smg-backlinks-table-body').find('input[type="checkbox"]').prop('checked', isChecked);
         });

    });

})(jQuery);
