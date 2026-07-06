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

    function renderTable(data) {
        var $tableBody = $('#smg-backlinks-table-body');
        $tableBody.empty();
        $('#smg-export-disavow-button').prop('disabled', true); // Deshabilitar exportación por defecto

        if (!data || data.length === 0) {
            // FIX: Removed inline style, added class
            $tableBody.html('<tr><td colspan="6" class="smg-table-no-results">' + smg_main_ajax.i18n.noContentFound + '</td></tr>');
            return;
        }

        $.each(data, function(i, item) {
            var safeDomain = $('<div/>').text(item.domain || '').html();
            var safeReason = $('<div/>').text(item.reason || 'N/A').html();
            var safeRecommendation = $('<div/>').text(item.recommendation || 'Review manually').html();
            var confidence = $('<div/>').text(item.confidence || 'low').html();
            var evidence = Array.isArray(item.evidence) ? item.evidence : [];
            var evidenceHtml = evidence.length
                ? '<ul class="smg-backlink-evidence"><li>' + evidence.map(function(signal) { return $('<div/>').text(signal).html(); }).join('</li><li>') + '</li></ul>'
                : '';
            var riskClass = 'smg-risk-' + (item.risk || 'unknown').toLowerCase().replace(/\s+/g, '-');
            var riskHtml = '<span class="smg-risk-label ' + riskClass + '">' + $('<div/>').text(item.risk || 'N/A').html() + '</span>';
            var titleAttr = item.title ? ' title="' + $('<div/>').text(item.title).html() + '"' : ''; // Escape title for attribute

            var row = '<tr>' +
                      '<th class="check-column"><input type="checkbox" name="domain[]" value="' + safeDomain + '"></th>' +
                      '<td><a href="https://' + safeDomain + '" target="_blank" rel="noopener noreferrer"' + titleAttr + '><strong>' + safeDomain + '</strong></a></td>' +
                      '<td>' + item.link_count + '</td>' +
                      '<td>' + riskHtml + '</td>' +
                      '<td><small>' + safeReason + '</small><br><small><strong>Confidence:</strong> ' + confidence + '</small>' + evidenceHtml + '</td>' +
                      '<td>' + safeRecommendation + '</td>' +
                      '</tr>';
            $tableBody.append(row);
        });

        // Habilitar exportación solo si hay datos en la tabla
        if (data.length > 0) {
            $('#smg-export-disavow-button').prop('disabled', true);
        }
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
    function analyzeDomains(domainsList) {
        if (!domainsList || domainsList.length === 0) {
            window.smgShowNotification('No domains to analyze.', 'warn');
            renderTable([]); // Limpiar tabla
            return;
        }

        renderTable(null); // Limpiar tabla y mostrar spinner
        // FIX: Removed inline style, added class
        $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-loading"><span class="spinner is-active smg-spinner-inline"></span> Reviewing backlink risk signals with AI, this may take a few moments...</td></tr>');
        $('#smg-export-disavow-button').prop('disabled', true);

        $.ajax({
            url: smg_main_ajax.ajax_url,
            type: 'POST',
            data: {
                action: 'smg_analyze_gsc_domains', // Usamos la nueva acción para análisis
                nonce: smg_main_ajax.nonce,
                domains: domainsList // Pasamos el array de dominios
            },
            success: function(response) {
                if (response.success && response.data.domains) {
                    backlinkData = response.data.domains;
                    sortData(currentSort.column); // Ordenar por la columna actual
                    window.smgShowNotification('Backlink risk review complete. ' + response.data.domains.length + ' domains checked.', 'success');
                } else {
                    var msg = response.data.message || 'Error during AI analysis.';
                    renderTable(null);
                    // FIX: Removed inline style, added class
                    $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-no-results smg-error-text">' + msg + '</td></tr>');
                    window.smgShowNotification(msg, 'error');
                }
            },
            error: function() {
                renderTable(null);
                // FIX: Removed inline style, added class
                $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-no-results smg-error-text">' + smg_main_ajax.i18n.communicationError + '</td></tr>');
                window.smgShowNotification(smg_main_ajax.i18n.communicationError, 'error');
            },
            complete: function() {
                // Habilitar exportación si hay datos, ya se hace en renderTable
            }
        });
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

        // Estado inicial basado en la conexión
        if (smg_main_ajax.is_gsc_connected) {
            $connectCard.hide();
            $mainAuditSection.show();
            loadGscSites(); // Cargar sitios en el desplegable
        } else {
            $connectCard.show();
            $mainAuditSection.hide();
        }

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
            $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-loading"><span class="spinner is-active smg-spinner-inline"></span> Fetching domains from GSC API...</td></tr>');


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
                         $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-no-results">' + msg + '</td></tr>');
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
                    $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-no-results smg-error-text">' + errorMsg + '</td></tr>');
                },
                complete: function() {
                    $btn.prop('disabled', false);
                    $loadingSpinner.removeClass('is-active');
                    // El spinner de análisis se maneja dentro de analyzeDomains
                }
            });
        });


        // --- Manejador para Analyze CSV File ---
        $('#smg-backlink-uploader-form').on('submit', function(e) {
            e.preventDefault();
            var $fileInput = $('#smg-backlink-file-input');
            var $submitButton = $(this).find('button[type="submit"]');

            if (!$fileInput[0].files.length) {
                window.smgShowNotification('Please select a CSV file to analyze.', 'warn');
                return;
            }

            $submitButton.prop('disabled', true).text('Analyzing...');
            $apiErrorMessage.hide(); // Ocultar errores API si se usa CSV
            renderTable(null); // Limpiar tabla y mostrar spinner
            // FIX: Removed inline style, added class
            $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-loading"><span class="spinner is-active smg-spinner-inline"></span> Reviewing backlink risk signals from CSV with AI...</td></tr>');
            $('#smg-export-disavow-button').prop('disabled', true);


            var formData = new FormData();
            formData.append('backlink_file', $fileInput[0].files[0]);
            formData.append('action', 'smg_process_backlink_file'); // Acción original para CSV
            formData.append('nonce', smg_main_ajax.nonce);

            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: formData,
                processData: false, contentType: false,
                success: function(response) {
                    if (response.success && response.data.domains) {
                        backlinkData = response.data.domains;
                        sortData(currentSort.column); // Sort and render
                        window.smgShowNotification('Backlink risk review complete. ' + response.data.domains.length + ' domains checked from CSV.', 'success');
                    } else {
                        var msg = response.data.message || 'Could not process the CSV file or no domains were found.';
                        renderTable(null);
                        // FIX: Removed inline style, added class
                        $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-no-results smg-error-text">' + msg + '</td></tr>');
                         window.smgShowNotification(msg, 'error');
                    }
                },
                error: function() {
                    renderTable(null);
                    // FIX: Removed inline style, added class
                    $('#smg-backlinks-table-body').html('<tr><td colspan="6" class="smg-table-no-results smg-error-text">' + smg_main_ajax.i18n.communicationError + '</td></tr>');
                    window.smgShowNotification(smg_main_ajax.i18n.communicationError, 'error');
                },
                complete: function() {
                    $submitButton.prop('disabled', false).text('Analyze CSV File');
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
                        $('#smg-backlink-audit-main').hide();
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
             loadGscSites();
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
