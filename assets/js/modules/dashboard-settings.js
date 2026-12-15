/**
 * @file dashboard-settings.js
 * @description Manages interactivity for the Dashboard and Settings pages.
 * Includes logic for score recalculation, API Key testing, rule configuration, and Site Health Audit (with pagination).
 */
 
let shIsRunning = false;
let shJobId = null;
let smgInitialPsData = null; // NUEVO
let smgInitialTechData = null; // NUEVO


(function($) {
    'use strict';

    $(document).ready(function() {

        // =========================================================================
        // DASHBOARD: SCORE RECALCULATION LOGIC
        // =========================================================================
        var isRecalculating = false;

        function updateProgressUI(progressData) {
            if (!progressData || !$('#smg-recalculation-wrapper').length) return;
            var totalPosts = progressData.total_posts || 0;
            var totalArchives = progressData.total_archives || 0;
            var totalImages = progressData.total_images || 0;
            var totalItems = totalPosts + totalArchives + totalImages;
            var processedPosts = progressData.processed_posts || 0;
            var processedArchives = progressData.processed_archives || 0;
            var processedImages = progressData.processed_images || 0;
            var processedItems = processedPosts + processedArchives + processedImages;
            var statusText = '';
            if (progressData.current_step === 'posts' && totalPosts > 0) {
                statusText = (smg_main_ajax.i18n.processingContent || 'Processing content... ({processed} of {total})').replace('{processed}', processedPosts).replace('{total}', totalPosts);
            } else if (progressData.current_step === 'archives' && totalArchives > 0) {
                statusText = (smg_main_ajax.i18n.processingArchives || 'Processing taxonomies and archives... ({processed} of {total})').replace('{processed}', processedArchives).replace('{total}', totalArchives);
            } else if (totalImages > 0) {
                statusText = (smg_main_ajax.i18n.processingImages || 'Processing images... ({processed} of {total})').replace('{processed}', processedImages).replace('{total}', totalImages);
            }
            var percentage = totalItems > 0 ? (processedItems / totalItems) * 100 : 0;
            if (percentage > 100) percentage = 100;
            $('#smg-recalc-progress-bar').css('width', percentage + '%');
            $('#smg-recalc-progress-text').text(Math.round(percentage) + '%');
            $('#smg-recalc-status-log').text(statusText);
        }

        function processNextBatch() {
            if (!isRecalculating) return;
            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'smg_process_recalc_batch', nonce: smg_main_ajax.nonce },
                success: function(response) {
                    if (response.success) {
                        if (response.data.status === 'running') {
                            updateProgressUI(response.data.progress);
                            setTimeout(processNextBatch, 80); // Small delay
                        } else if (response.data.status === 'done') {
                            isRecalculating = false;
                            // FIX: Use class for static 100% width
                            $('#smg-recalc-progress-bar').addClass('is-complete');
                            $('#smg-recalc-progress-text').text('100%');
                            $('#smg-recalc-status-log').text(smg_main_ajax.i18n.processCompletedSuccess);
                            $('#smg-run-analysis').prop('disabled', false).find('.dashicons').removeClass('smg-spin');
                            if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.scoresRecalculated, 'success');
                            setTimeout(function() { window.location.reload(); }, 2000);
                        }
                    } else {
                        isRecalculating = false;
                        if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.errorDuringRecalc + ': ' + (response.data.message || ''), 'error');
                        $('#smg-run-analysis').prop('disabled', false).find('.dashicons').removeClass('smg-spin');
                    }
                },
                error: function() {
                    isRecalculating = false;
                    if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.processStopped, 'error');
                    $('#smg-run-analysis').prop('disabled', false).find('.dashicons').removeClass('smg-spin');
                }
            });
        }

        $('#smg-run-analysis').on('click', function(e) {
            e.preventDefault();
            if (isRecalculating) return;
            var $btn = $(this);
            var $icon = $btn.find('.dashicons');
            $btn.prop('disabled', true);
            $icon.addClass('smg-spin');
            $('#smg-recalculation-wrapper').slideDown();
            // FIX: Reset class and width
            $('#smg-recalc-progress-bar').removeClass('is-complete').css('width', '0%');
            $('#smg-recalc-progress-text').text('0%');
            $('#smg-recalc-status-log').text(smg_main_ajax.i18n.loading);
            $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                data: { action: 'smg_start_recalculation', nonce: smg_main_ajax.nonce },
                success: function(response) {
                    if (response.success) {
                        isRecalculating = true;
                        if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.analysisBegun, 'info');
                        updateProgressUI(response.data.progress);
                        processNextBatch();
                    } else {
                        if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.errorStartingRecalc + ': ' + (response.data.message || ''), 'error');
                        $btn.prop('disabled', false);
                        $icon.removeClass('smg-spin');
                         $('#smg-recalculation-wrapper').slideUp();
                    }
                },
                error: function() {
                    if(window.smgShowNotification) window.smgShowNotification(smg_main_ajax.i18n.errorStartingComm, 'error');
                    $btn.prop('disabled', false);
                    $icon.removeClass('smg-spin');
                     $('#smg-recalculation-wrapper').slideUp();
                }
            });
        });
        
        
        
        
// =========================================================================
    // SITE HEALTH AUDIT LOGIC (V-POLLING - NUEVO)
    // =========================================================================
    var $siteHealthResultsContainer = $('#smg-site-health-results');
    var $runAuditButton = $('#smg-run-site-health-audit');

    // --- Variables para paginación ---
    let fullPrioritizedList = [];
    let priorityItemsPerPage = 20;

    // Solo ejecutar si estamos en la página correcta (si el botón existe)
    if ($runAuditButton.length) {

        // -----------------------------------------------------------------
        // --- INICIO FUNCIONES HELPER (ÁMBITO COMPARTIDO) ---
        // Estas funciones ahora son visibles para todos los handlers
        // -----------------------------------------------------------------

        function getScoreClass(score) {
             score = parseInt(score, 10);
             if (isNaN(score)) return 'smg-score-na';
             if (score >= 90) return 'smg-score-good';
             if (score >= 50) return 'smg-score-ok';
             return 'smg-score-poor';
        }

        function getCWVClass(metric, value) {
             if (value === null || value === 'N/A') return 'smg-score-na';
             value = parseFloat(value);
             switch(metric) {
                 case 'LCP': return value <= 2.5 ? 'smg-score-good' : (value <= 4.0 ? 'smg-score-ok' : 'smg-score-poor');
                 case 'INP': return value <= 200 ? 'smg-score-good' : (value <= 500 ? 'smg-score-ok' : 'smg-score-poor');
                 case 'FID': return value <= 100 ? 'smg-score-good' : (value <= 300 ? 'smg-score-ok' : 'smg-score-poor');
                 case 'CLS': return value <= 0.1 ? 'smg-score-good' : (value <= 0.25 ? 'smg-score-ok' : 'smg-score-poor');
                 default: return 'smg-score-na';
             }
        }

        function renderOverallScoreCard(overallScore, avgInternalScore, psMobileData) {
             var scoreDisplay = overallScore !== null ? overallScore : 'N/A';
             var internalScoreDisplay = avgInternalScore !== null ? avgInternalScore : 'N/A';
             var psScore = 'N/A';
             if (psMobileData && !psMobileData.error && psMobileData.scores && psMobileData.scores.PERFORMANCE !== undefined && psMobileData.scores.PERFORMANCE !== null) {
                 psScore = psMobileData.scores.PERFORMANCE;
             } else if (psMobileData && psMobileData.error) {
                 psScore = 'Error';
             }
             var overallScoreClass = getScoreClass(scoreDisplay);
             // FIX: Removed inline styles
             var cardHtml = `
                <div class="smg-card smg-health-card smg-overall-score-card ${overallScoreClass}">
                     <h3>Local SEO Checklist <small>(Heuristic, stored content)</small></h3>
                     <div class="smg-health-score-main ${overallScoreClass}">
                         ${scoreDisplay}
                         <span class="smg-health-score-label">Local Score</span>
                     </div>
                     <p>
                         Average for items with complete local checks (${internalScoreDisplay}/100). PageSpeed is separate; this is not a Google ranking score.
                     </p>
                </div>`;
             $siteHealthResultsContainer.append(cardHtml);
        }

        function renderPageSpeedCard(psData, strategy) {
             if (!psData || psData.error) {
                 var errorMsg = psData && psData.error ? psData.error : 'Could not retrieve data for this strategy.';
                 if (errorMsg === 'Pending...') {
                     // No mostrar "Could not retrieve" si solo está pendiente
                 } else {
                     errorMsg = 'Could not retrieve data for this strategy.';
                 }
                 $siteHealthResultsContainer.append(`<div class="smg-card smg-health-card smg-error-card"><h4><span class="dashicons dashicons-${strategy.toLowerCase()}"></span> PageSpeed Insights (${strategy})</h4><p>${errorMsg}</p></div>`);
                return;
            }
             var performanceScore = psData.scores && psData.scores.PERFORMANCE !== undefined && psData.scores.PERFORMANCE !== null ? psData.scores.PERFORMANCE : 'N/A';
             var seoScore = psData.scores && psData.scores.SEO !== undefined && psData.scores.SEO !== null ? psData.scores.SEO : 'N/A';
             var accessibilityScore = psData.scores && psData.scores.ACCESSIBILITY !== undefined && psData.scores.ACCESSIBILITY !== null ? psData.scores.ACCESSIBILITY : 'N/A';
             var bestPracticesScore = 'N/A';
             if (psData.scores) {
                 bestPracticesScore = psData.scores['BEST_PRACTICES'] ?? psData.scores.BEST_PRACTICES ?? 'N/A';
             }

            var lcpField = 'N/A', inpField = 'N/A', clsField = 'N/A';
            if (psData.core_web_vitals) { 
                lcpField = psData.core_web_vitals.LCP !== null ? (psData.core_web_vitals.LCP / 1000).toFixed(2) + ' s' : 'N/A';
                inpField = psData.core_web_vitals.INP !== null ? psData.core_web_vitals.INP + ' ms' : (psData.core_web_vitals.FID_fallback !== null ? psData.core_web_vitals.FID_fallback + ' ms (FID)' : 'N/A');
                clsField = psData.core_web_vitals.CLS !== null ? psData.core_web_vitals.CLS.toFixed(3) : 'N/A';
            }

            var cardHtml = `
                <div class="smg-card smg-health-card">
                    <h4><span class="dashicons dashicons-${strategy.toLowerCase()}"></span> PageSpeed Insights (${strategy})</h4>
                    <div class="smg-health-score-main ${getScoreClass(performanceScore)}">
                        ${performanceScore}
                        <span class="smg-health-score-label">Performance</span>
                    </div>
                    <ul class="smg-health-metric-list">
                        <li>Core Web Vitals (Field/Lab Data):</li>
                        <li><span>LCP:</span> <strong class="${getCWVClass('LCP', lcpField)}">${lcpField}</strong></li>
                        <li><span>${inpField.includes('(FID)') ? 'FID:' : 'INP:'}</span> <strong class="${getCWVClass(inpField.includes('(FID)') ? 'FID' : 'INP', inpField)}">${inpField.replace(' (FID)', '')}</strong></li>
                        <li><span>CLS:</span> <strong class="${getCWVClass('CLS', clsField)}">${clsField}</strong></li>
                        <hr class="smg-health-separator">
                        <li>Other Lighthouse Scores:</li>
                         <li><span>SEO:</span> <strong class="${getScoreClass(seoScore)}">${seoScore}</strong></li>
                         <li><span>Accessibility:</span> <strong class="${getScoreClass(accessibilityScore)}">${accessibilityScore}</strong></li>
                         <li><span>Best Practices:</span> <strong class="${getScoreClass(bestPracticesScore)}">${bestPracticesScore}</strong></li>
                    </ul>
                     <p class="smg-health-card-footer"><a href="https://pagespeed.web.dev/analysis?url=${encodeURIComponent(smg_main_ajax.site_url)}" target="_blank">View Full Report &rarr;</a></p>
                </div>`;
            $siteHealthResultsContainer.append(cardHtml);
        }

        function renderTechSeoCard(internalDataSummary) {
             var robotsHtml = '<strong class="smg-score-na">N/A</strong>', 
                 indexableHtml = '<strong class="smg-score-na">N/A</strong>',
                 phpHtml = '<strong class="smg-score-na">N/A</strong>',
                 sslHtml = '<strong class="smg-score-na">N/A</strong>',
                 objectCacheHtml = '<strong class="smg-score-na">N/A</strong>',
                 memoryHtml = '<strong class="smg-score-na">N/A</strong>';

             if (internalDataSummary && internalDataSummary.technical_seo) {
                 var tech = internalDataSummary.technical_seo; 

                 var robotsStatus = tech.robots_txt_exists;
                 var indexableStatus = tech.is_indexable;

                 if (robotsStatus === true) robotsHtml = '<strong class="smg-score-good">Exists</strong>';
                 else if (robotsStatus === false) robotsHtml = '<strong class="smg-score-poor">Missing</strong>';

                 if (indexableStatus === true) indexableHtml = '<strong class="smg-score-good">Yes</strong> (Public)';
                 else if (indexableStatus === false) indexableHtml = '<strong class="smg-score-poor">No</strong> (Discouraged)';

                 if (tech.php_version) {
                     var phpVersionNum = parseFloat(tech.php_version);
                     var phpClass = 'smg-score-na';
                     if (!isNaN(phpVersionNum)) {
                         phpClass = (phpVersionNum >= 8.0) ? 'smg-score-good' : (phpVersionNum >= 7.4 ? 'smg-score-ok' : 'smg-score-poor');
                     }
                     phpHtml = `<strong class="${phpClass}">${tech.php_version}</strong>`;
                 }
				                  if (tech.is_ssl === true) sslHtml = '<strong class="smg-score-good">Yes (Active)</strong>';
                 else if (tech.is_ssl === false) sslHtml = '<strong class="smg-score-poor">No (Not Secure)</strong>';

                 if (tech.object_cache_status === true) objectCacheHtml = '<strong class="smg-score-good">Active</strong>';
                 else if (tech.object_cache_status === false) objectCacheHtml = '<strong class="smg-score-na">Not Active</strong>';

                 if (tech.php_memory_limit) {
                     var memLimit = parseInt(tech.php_memory_limit); 
                     var memClass = 'smg-score-na';
                     if (!isNaN(memLimit)) {
                        memClass = (memLimit >= 256) ? 'smg-score-good' : (memLimit >= 128 ? 'smg-score-ok' : 'smg-score-poor');
                     }
                     memoryHtml = `<strong class="${memClass}">${tech.php_memory_limit}</strong>`;
                 }
             }

             var techCardHtml = `
                 <div class="smg-card smg-health-card">
                     <h4><span class="dashicons dashicons-hammer"></span> Basic Technical SEO</h4>
                     <ul class="smg-health-metric-list">
                          <li><span>robots.txt (not checked locally):</span> ${robotsHtml}</li>
                          <li><span>Search Engine Visibility Setting:</span> ${indexableHtml}</li>
                          <hr class="smg-health-separator">
                          <li><span>Site URL Uses HTTPS:</span> ${sslHtml}</li>
                          <li><span>PHP Version:</span> ${phpHtml}</li>
                          <li><span>Object Cache:</span> ${objectCacheHtml}</li>
                          <li><span>PHP Memory Limit:</span> ${memoryHtml}</li>
                     </ul>
                       <p class="smg-health-card-footer"><a href="${smg_main_ajax.ajax_url.replace('admin-ajax.php', 'options-reading.php')}" target="_blank">Check Reading Settings &rarr;</a></p>
                 </div>`;

             $siteHealthResultsContainer.append(techCardHtml);
        }

        function renderPrioritizedListContainer() {
            // FIX: Removed inline styles
            var containerHtml = `
                <div class="smg-card smg-health-card" id="smg-prioritized-list-card">
                    <h4><span class="dashicons dashicons-list-view"></span> Local Content Findings <small>(Sorted by lowest checklist score)</small></h4>
                    <div class="tablenav top smg-health-filter-bar">
                        <div class="alignleft actions">
                            <label for="smg-health-posttype-filter" class="screen-reader-text">Content Type</label>
                            <select id="smg-health-posttype-filter" class="smg-health-posttype-filter"></select>
                        </div>
                        <br class="clear" />
                    </div>

                    <table class="wp-list-table widefat striped smg-prioritized-list-table">
                        <thead>
                            <tr>
                                <th class="smg-priority-col-title">Title</th>
                                <th class="smg-priority-col-score">Local Score</th>
                                <th class="smg-priority-col-actions">Quick Actions</th>
                            </tr>
                        </thead>
                        <tbody id="smg-health-priority-tbody">
                        </tbody>
                    </table>
                    <div id="smg-health-pagination" class="tablenav bottom smg-health-pagination-bar">
                    </div>
                </div>`;
            
            if ($('#smg-prioritized-list-card').length === 0) {
                $siteHealthResultsContainer.append(containerHtml);
            }
        
            populateHealthPostTypeFilter();
}

       
        function populateHealthPostTypeFilter() {
            var $sel = $('#smg-health-posttype-filter');
            if (!$sel.length) return;

            // Avoid re-populating
            if ($sel.data('populated')) return;

            var opts = (window.smg_main_ajax && smg_main_ajax.granular_options && Array.isArray(smg_main_ajax.granular_options.post_type))
                ? smg_main_ajax.granular_options.post_type
                : [];

            $sel.empty();
            $sel.append($('<option/>', { value: 'all', text: 'All content types' }));

            opts.forEach(function(o) {
                if (!o || !o.value) return;
                // Skip attachments just in case
                if (String(o.value).toLowerCase() === 'attachment') return;
                $sel.append($('<option/>', { value: o.value, text: o.label || o.value }));
            });

            $sel.data('populated', true);
        }
function displayPriorityPage(page) {
    var $tbody = $('#smg-health-priority-tbody');
    if (!window.smgRenderPagination || !$tbody.length) {
        return;
    }

    // PROBLEMA POTENCIAL: Asegúrate de que la línea 130 del archivo
    // sea "window.fullPrioritizedList = [];" y NO "let fullPrioritizedList = [];"
    var selectedType = ($('#smg-health-posttype-filter').val() || 'all').toString();
    var list = Array.isArray(window.fullPrioritizedList) ? window.fullPrioritizedList : [];
    if (selectedType !== 'all') {
        list = list.filter(function(it) {
            return it && it.post_type && it.post_type.toString() === selectedType;
        });
    }

    var totalItems = list.length;
    if (!totalItems) {
        $tbody.empty();
        $tbody.append(
            $('<tr/>').append(
                $('<td/>', { colspan: 3 }).append($('<em/>', { text: 'No items found for the selected content type.' }))
            )
        );
        window.smgRenderPagination($('#smg-health-pagination'), 1, 1, 0);
        $('#smg-health-pagination').data('total-pages', 1);
        return;
    }

    var totalPages = Math.ceil(totalItems / priorityItemsPerPage);
    $('#smg-health-pagination').data('total-pages', totalPages);

    if (page < 1) page = 1;
    if (page > totalPages) page = totalPages;

    var startIndex = (page - 1) * priorityItemsPerPage;
    var endIndex   = startIndex + priorityItemsPerPage;
    var pageData   = list.slice(startIndex, endIndex);

    $tbody.empty();

    $.each(pageData, function (_i, item) {
        // Detectar producto de forma robusta
        var pt        = (item.post_type || '').toString().toLowerCase();
        var isProduct = (pt === 'product' || pt.indexOf('product') !== -1);

        // URL de edición según tipo (ESTA LÓGICA ES CORRECTA)
        var editUrl;
        if (isProduct) {
            editUrl = smg_main_ajax.ajax_url.replace(
                'admin-ajax.php',
                'post.php?post=' + item.id + '&action=edit'
            );
        } else {
            editUrl = smg_main_ajax.ajax_url.replace(
                'admin-ajax.php',
                'admin.php?page=smg-assistant&load_post_id=' + item.id
            );
        }

        var title      = item.title ? item.title : 'No Title';
        var score      = (typeof item.score === 'number') ? item.score : null;
        var scoreClass = (typeof getScoreClass === 'function') ? getScoreClass(score) : '';
        var linkTitle  = isProduct ? 'Edit Product' : 'Edit in SEO Magic Assistant';
        var btnLabel   = isProduct ? 'Edit Product' : 'Edit';

        // ----- Construcción del <tr> sin strings -----
        var $tr = $('<tr/>');

        var $tdTitle = $('<td/>');
        var $a = $('<a/>', { href: editUrl, title: linkTitle, text: title });
        $tdTitle.append($('<strong/>').append($a));
        if (Array.isArray(item.issues) && item.issues.length) {
            var $issues = $('<ul/>');
            item.issues.forEach(function(issue) { $issues.append($('<li/>').text(String(issue))); });
            $tdTitle.append($issues);
        }

        var $tdScore = $('<td/>', { 'class': 'smg-priority-cell-score' })
            .append($('<span/>', { 'class': 'smg-score-badge ' + scoreClass, text: score === null ? 'N/A' : score + '/100' }));

        var $tdActions = $('<td/>', { 'class': 'smg-priority-cell-actions' })
            .append($('<a/>', { 'class': 'button button-small button-secondary', href: editUrl, text: btnLabel }));

        $tr.append($tdTitle, $tdScore, $tdActions);
        $tbody.append($tr);
    });

    // ----- AQUÍ ESTABA EL ERROR -----
    // Se debe pasar 'totalItems' (un número), no 'displayPriorityPage' (la función)
    window.smgRenderPagination($('#smg-health-pagination'), totalPages, page, totalItems);
}
    

        // ---------------------------------------------------------------
        // --- HANDLER 1: Clic en "Analyze Site Health" ---
        // ---------------------------------------------------------------
        $runAuditButton.on('click', function() {
          if (shIsRunning) return;
          shIsRunning = true;
          const $btn = $(this);
          const $icon = $btn.find('.dashicons');
          let shContentDone = false;
          const includePageSpeed = $('#smg-sh-include-pagespeed').is(':checked');
          $('#smg-sh-include-pagespeed').data('available', !$('#smg-sh-include-pagespeed').prop('disabled'));
          let shPageSpeedDone = !includePageSpeed;
          let shAvailable = 0;
          let shChecked = 0;
          let shLatestOverallScore = null;
          let shLatestInternalScore = null;

          $btn.prop('disabled', true);
          $('#smg-sh-include-pagespeed').prop('disabled', true);
          $icon.removeClass('dashicons-update').addClass('dashicons-update smg-spin');
          $siteHealthResultsContainer
            .html('<div class="smg-card smg-loading-card"><p><span class="spinner is-active smg-spinner-inline"></span>Starting Site Health…</p></div>');

          function renderProgressBar(processed, total) {
                var percentage = total > 0 ? (processed / total) * 100 : 0;
                var text = (smg_main_ajax.i18n.processingContent || 'Processing content... ({processed} of {total})')
                    .replace('{processed}', processed)
                    .replace('{total}', total);

                var barHtml = `
                    <div class="smg-card" id="smg-sh-progress-card">
                        <div class="smg-sh-progress-header">
                            <strong id="smg-sh-progress-text">${text}</strong>
                            <span id="smg-sh-progress-percent">${Math.round(percentage)}%</span>
                        </div>
                        <div class="smg-progress-track">
                            <div class="smg-progress-bar" id="smg-sh-progress-bar" style="width: ${percentage}%;"></div>
                        </div>
                    </div>`;
                if ($siteHealthResultsContainer.find('#smg-sh-progress-card').length === 0) {
                     $siteHealthResultsContainer.prepend(barHtml);
                }
            }

            function updateProgressBar(processed, total) {
                var $card = $('#smg-sh-progress-card');
                if ($card.length === 0) {
                    renderProgressBar(processed, total);
                    return;
                }
                var percentage = total > 0 ? (processed / total) * 100 : 0;
                if (percentage > 100) percentage = 100;
                var text = (smg_main_ajax.i18n.processingContent || 'Processing content... ({processed} of {total})')
                    .replace('{processed}', processed)
                    .replace('{total}', total);

                $('#smg-sh-progress-text').text(text);
                $('#smg-sh-progress-percent').text(Math.round(percentage) + '%');
                $('#smg-sh-progress-bar').css('width', percentage + '%');
            }

            function renderCurrentResults() {
                $siteHealthResultsContainer.find('.smg-card:not(#smg-sh-progress-card)').remove();
                renderOverallScoreCard(shLatestOverallScore, shLatestInternalScore, window.smgInitialPsData);
                if (includePageSpeed && shPageSpeedDone) renderPageSpeedCard(window.smgInitialPsData, 'Mobile');
                $siteHealthResultsContainer.append($('<div/>', {'class':'smg-card'}).append($('<p/>').text('Stored content checked: ' + shChecked + ' / ' + shAvailable + ' candidates. Maximum 500 per run. No public HTML crawl; missing saved metadata may have provider defaults.')));
                renderTechSeoCard(window.smgInitialTechData || {});
                renderPrioritizedListContainer();
                if (window.fullPrioritizedList && window.fullPrioritizedList.length) {
                    displayPriorityPage(1);
                }
            }

            function finishIfReady() {
                if (!shContentDone || !shPageSpeedDone) return;
                shIsRunning = false;
                $btn.prop('disabled', false);
                if (includePageSpeed || $('#smg-sh-include-pagespeed').data('available')) $('#smg-sh-include-pagespeed').prop('disabled', false);
                $icon.removeClass('smg-spin');
                if (window.smgShowNotification) smgShowNotification('Site Health complete!', 'success');
            }

            function fail(msg){
                shIsRunning = false;
                $btn.prop('disabled', false);
                if (includePageSpeed || $('#smg-sh-include-pagespeed').data('available')) $('#smg-sh-include-pagespeed').prop('disabled', false);
                $icon.removeClass('smg-spin');
                var safeMsg = msg || 'Unknown';
                $siteHealthResultsContainer.empty().append(
                    $('<div/>', {'class':'smg-card smg-error-card'}).append(
                        $('<p/>').append($('<strong/>').text('Error: '), document.createTextNode(safeMsg))
                    )
                );
                if (window.smgShowNotification) smgShowNotification('Error: ' + safeMsg, 'error');
            }

            function runPageSpeed() {
                $.post(smg_main_ajax.ajax_url, { action:'smg_sh_pagespeed', nonce: smg_main_ajax.nonce, job_id: shJobId }, function(resp){
                    if (!resp || !resp.success) {
                        var msg = resp && resp.data && resp.data.message ? resp.data.message : 'PageSpeed request failed.';
                        window.smgInitialPsData = {error: msg};
                    } else {
                        window.smgInitialPsData = resp.data.pagespeed_mobile || {error:'PageSpeed unavailable.'};
                        if (resp.data.overall_site_score !== undefined && resp.data.overall_site_score !== null) {
                            shLatestOverallScore = resp.data.overall_site_score;
                        }
                        if (resp.data.average_internal_score !== undefined && resp.data.average_internal_score !== null) {
                            shLatestInternalScore = resp.data.average_internal_score;
                        }
                    }
                    shPageSpeedDone = true;
                    renderCurrentResults();
                    finishIfReady();
                }).fail(function(){
                    window.smgInitialPsData = {error:'Communication error while running PageSpeed.'};
                    shPageSpeedDone = true;
                    renderCurrentResults();
                    finishIfReady();
                });
            }

            function pollNextBatch() {
                $.post(smg_main_ajax.ajax_url, { action:'smg_sh_next_batch', nonce: smg_main_ajax.nonce, job_id: shJobId }, function(resp){
                  if (!resp || !resp.success) { fail(resp && resp.data && resp.data.message); return; }
                  const d = resp.data;

                  if (d.progress) {
                      updateProgressBar(d.progress.processed, d.progress.total);
                  }

                  if (d.partial) {
                    shChecked = Number(d.partial.posts_checked) || 0;
                    if (d.partial.overall_site_score !== undefined && d.partial.overall_site_score !== null) {
                        shLatestOverallScore = d.partial.overall_site_score;
                    }
                    if (d.partial.average_internal_score !== undefined && d.partial.average_internal_score !== null) {
                        shLatestInternalScore = d.partial.average_internal_score;
                    }

                    if (Array.isArray(d.partial.prioritized_list_delta) && d.partial.prioritized_list_delta.length) {
                      window.fullPrioritizedList = (window.fullPrioritizedList || []).concat(d.partial.prioritized_list_delta);
                      window.fullPrioritizedList.sort((a, b) => (a.score ?? 101) - (b.score ?? 101));
                    }
                    renderCurrentResults();
                  }

                  if (d.status === 'running') {
                    setTimeout(pollNextBatch, 800);
                  } else {
                    shContentDone = true;
                    if (includePageSpeed) runPageSpeed();
                    else finishIfReady();
                  }
                }).fail(function(){ fail('Comm error on next batch'); });
            }

          $.post(smg_main_ajax.ajax_url, { action:'smg_sh_start', nonce: smg_main_ajax.nonce, include_pagespeed: includePageSpeed ? '1' : '0' }, function(resp){
            if (!resp || !resp.success) { fail(resp && resp.data && resp.data.message); return; }
            shJobId = resp.data.job_id;
            shAvailable = Number(resp.data.available_content) || 0;

            $siteHealthResultsContainer.empty();
            renderProgressBar(resp.data.progress.processed, resp.data.progress.total);

            window.smgInitialPsData = null;
            window.smgInitialTechData = resp.data.initial_data ? resp.data.initial_data.internal_data_summary : null;
            window.fullPrioritizedList = [];

            renderCurrentResults();
            pollNextBatch();

          }).fail(function(){ fail('Comm error on start'); });
        });

        // ---------------------------------------------------------------
        // ---------------------------------------------------------------
        // --- HANDLER: Filtro por tipo de contenido (dropdown) ---
        // ---------------------------------------------------------------
        $siteHealthResultsContainer.on('change', '#smg-health-posttype-filter', function() {
            displayPriorityPage(1);
        });

        // --- HANDLER 2: Clic en la Paginación ---
        // ---------------------------------------------------------------
        $siteHealthResultsContainer.on('click', '#smg-health-pagination a.page-numbers', function(e) {
            e.preventDefault();
            
            var $link = $(this);
            var page;

            var currentPage = parseInt($('#smg-health-pagination .page-numbers.current').text(), 10);
            var totalPages = parseInt($('#smg-health-pagination').data('total-pages'), 10) || 1;

            if ($link.hasClass('next')) {
                page = currentPage + 1;
            } else if ($link.hasClass('prev')) {
                page = currentPage - 1;
            } else if ($link.hasClass('first')) {
                page = 1;
            } else if ($link.hasClass('last')) {
                page = totalPages;
            } else {
                if ($link.hasClass('dots')) {
                    return;
                }
                page = parseInt($link.text(), 10);
            }

            if (!isNaN(page) && page > 0 && page <= totalPages && page !== currentPage) {
                displayPriorityPage(page); // Llama a la función que ahora es global
                
                $('html, body').animate({
                    scrollTop: $('#smg-prioritized-list-card').offset().top - 50
                }, 500);
            }
        });

    } // Fin if($runAuditButton.length)
        
        
        
        
        

        // =========================================================================
        // SETTINGS PAGE: API KEY TEST LOGIC
        // =========================================================================
         var $testApiKeyButtons = $('.smg-test-api-btn, #smg-test-api-btn');

         function getApiKeyTestHint(errorData, statusCode) {
            var code = errorData ? String(errorData.error_code || errorData.code || '') : '';
            var i18n = (window.smg_main_ajax && smg_main_ajax.i18n) ? smg_main_ajax.i18n : {};
            var rateLimitCodes = ['provider_rate_limited', 'gemini_quota_exceeded', 'rate_limit_exceeded'];
            var connectionCodes = ['provider_timeout', 'provider_unavailable', 'proxy_connection_error', 'provider_invalid_response'];

            if (code === 'permission_denied') {
                return i18n.apiPermissionHint || '';
            }
            if (code === 'api_key_missing') {
                return i18n.apiKeyRequired || '';
            }
            if (rateLimitCodes.indexOf(code) !== -1 || parseInt(statusCode, 10) === 429) {
                return i18n.apiRateLimitHint || '';
            }
            if (code === 'api_test_failed' || parseInt(statusCode, 10) === 400 || parseInt(statusCode, 10) === 401 || parseInt(statusCode, 10) === 403) {
                return i18n.apiKeyRejectedHint || '';
            }
            if (connectionCodes.indexOf(code) !== -1 || parseInt(statusCode, 10) === 0 || parseInt(statusCode, 10) >= 500) {
                return i18n.apiConnectionHint || '';
            }
            return i18n.apiTestGenericHint || '';
         }

         function renderApiKeyTestError($container, message, hint) {
            var i18n = (window.smg_main_ajax && smg_main_ajax.i18n) ? smg_main_ajax.i18n : {};
            var $error = $('<div>').addClass('smg-api-test-error');
            $('<strong>').text(i18n.connectionError || 'Connection Error:').appendTo($error);
            $('<br>').appendTo($error);
            $('<small>').text(message || i18n.error || 'Error').appendTo($error);
            if (hint) {
                $('<p>').text(hint).appendTo($error);
            }
            $container.empty().append($error);
         }

         if ($testApiKeyButtons.length) {
             $('body').on('click', '.smg-test-api-btn, #smg-test-api-btn', function() {
                var $btn = $(this);
                var $scope = $btn.closest('.smg-gemini-api-form-scope');
                var $apiInput = $scope.length ? $scope.find('.smg-gemini-api-input').first() : $('#smg_gemini_api_key');
                var $apiKeyResultContainer = $scope.length ? $scope.find('.smg-api-test-result').first() : $('#smg-api-test-result');
                if (!$apiInput.length) {
                    $apiInput = $('#smg_gemini_api_key');
                }
                if (!$apiKeyResultContainer.length) {
                    $apiKeyResultContainer = $('#smg-api-test-result');
                }
                var apiKey = $.trim(String($apiInput.val() || ''));
                var i18n = (window.smg_main_ajax && smg_main_ajax.i18n) ? smg_main_ajax.i18n : {};
                var hasSavedKey = '1' === String($apiInput.attr('data-has-saved-key') || '0');

                if (!apiKey && !hasSavedKey) {
                    renderApiKeyTestError($apiKeyResultContainer, i18n.apiKeyRequired || 'Paste a Gemini API key before testing access.', '');
                    return;
                }

                var testPayload = { action: 'smg_test_api_connection', nonce: smg_main_ajax.nonce };
                if (apiKey) {
                    testPayload.api_key = apiKey;
                }

                $btn.prop('disabled', true);
                $apiKeyResultContainer.attr('aria-busy', 'true');
                // FIX: Removed inline style, added class
                $apiKeyResultContainer.html('<p class="smg-api-test-testing"><em>' + (smg_main_ajax.i18n.testing || 'Testing...') + '</em></p>').slideDown();
                $.ajax({
                    url: smg_main_ajax.ajax_url,
                    type: 'POST',
                    data: testPayload,
                    success: function(response) {
                        if (response.success) {
                            var $success = $('<div>').addClass('smg-api-test-success');
                            $('<strong>').text((response.data && response.data.message) ? response.data.message : '').appendTo($success);
                            $('<p>').text(i18n.apiTestSuccessNextStep || 'If this is a new key, save it to store it and enable AI tasks.').appendTo($success);

                            if (response.data && response.data.latency !== undefined && response.data.latency !== null) {
                                var latency = parseInt(response.data.latency, 10);
                                if (!isNaN(latency)) {
                                    $('<small>').text((i18n.responseTime || 'Response time') + ': ' + latency + 'ms').appendTo($success);
                                }
                            }

                            $apiKeyResultContainer.empty().append($success);
                        } else {
                            var responseData = response.data || {};
                            renderApiKeyTestError($apiKeyResultContainer, responseData.message || i18n.error || 'Error', getApiKeyTestHint(responseData, responseData.status));
                        }
                    },
                    error: function(jqXHR) {
                        var fallback = smg_main_ajax.i18n.communicationError || 'Communication error.';
                        var message = window.SMGAIOperations && typeof window.SMGAIOperations.getErrorMessage === 'function'
                            ? window.SMGAIOperations.getErrorMessage(jqXHR, null, fallback)
                            : fallback;
                        var responseData = jqXHR.responseJSON && jqXHR.responseJSON.data ? jqXHR.responseJSON.data : {};
                        renderApiKeyTestError($apiKeyResultContainer, message, getApiKeyTestHint(responseData, jqXHR.status));
                    },
                    complete: function() {
                        $btn.prop('disabled', false);
                        $apiKeyResultContainer.attr('aria-busy', 'false');
                    }
                });
            });
         }

        // =========================================================================
        // SETTINGS PAGE: AUTOPILOT TOGGLE LOGIC
        // =========================================================================
        if ($('#smg-settings-form').length) {
            var $masterSwitch = $('#smg-autopilot-master-switch');
            var $granularOptions = $('.smg-autopilot-granular-options input[type="checkbox"]');
            var $granularLabels = $granularOptions.closest('label');
            var $frequencySelect = $('#smg_autopilot_frequency');
            function toggleGranularOptions() {
                var isEnabled = $masterSwitch.is(':checked');
                $granularOptions.prop('disabled', !isEnabled);
                // FIX: Removed .css(), added .toggleClass()
                $granularLabels.toggleClass('is-disabled', !isEnabled);
                $frequencySelect.prop('disabled', !isEnabled);
            }
            toggleGranularOptions();
            $masterSwitch.on('change', toggleGranularOptions);
        }

        // =========================================================================
        // SETTINGS PAGE: GRANULAR AI MODEL RULES LOGIC (CSP Compliant)
        // =========================================================================
        var $rulesWrapper = $('#smg-granular-controls-wrapper');
        if ($rulesWrapper.length) {
             var $rulesBody = $('#smg-rules-body');
            function getModelOptionsHtml() {
                var select = document.createElement('select');
                (smg_main_ajax.ai_model_groups || []).forEach(function(group) {
                    var optgroup = document.createElement('optgroup');
                    optgroup.label = group.label;
                    Object.keys(group.options || {}).forEach(function(id) {
                        var option = document.createElement('option');
                        option.value = id;
                        option.textContent = group.options[id][0];
                        option.disabled = !!group.options[id][1];
                        optgroup.appendChild(option);
                    });
                    select.appendChild(optgroup);
                });
                return select.innerHTML;
            }
            function createRuleRow(index) {
                // Model options are supplied by PHP so Free/Pro use one canonical model registry.
                var rowHtml = `
                    <tr class="smg-rule-row">
                        <td class="smg-rule-sort-handle">
                            <span class="dashicons dashicons-menu"></span>
                        </td>
                        <td>
                            <select name="smg_settings[granular_models][${index}][type]" class="smg-rule-type-select">
                                <option value="post_type">${smg_main_ajax.i18n.contentType || 'Content Type'}</option>
                                <option value="category">${smg_main_ajax.i18n.category || 'Category'}</option>
                                <option value="post_tag">${smg_main_ajax.i18n.tag || 'Tag'}</option>
                            </select>
                        </td>
                        <td>
                            <select name="smg_settings[granular_models][${index}][value]" class="smg-rule-value-select large-text smg-rule-value-select-full"></select>
                        </td>
                        <td>
                            <select name="smg_settings[granular_models][${index}][model]">
                                ${getModelOptionsHtml()}
                            </select>
                        </td>
                        <td class="smg-rule-actions">
                            <button type="button" class="button button-link-delete smg-remove-rule-button" title="Remove Rule">
                                <span class="dashicons dashicons-trash"></span>
                            </button>
                        </td>
                    </tr>
                `;
                return $(rowHtml);
            }
            function populateValueSelect($row, selectedType, selectedValue) {
                var $valueSelect = $row.find('.smg-rule-value-select');
                var options = (smg_main_ajax.granular_options && smg_main_ajax.granular_options[selectedType]) ? smg_main_ajax.granular_options[selectedType] : [];
                $valueSelect.empty().append($('<option>', { value: '', text: smg_main_ajax.i18n.selectValue || 'Select a value...' }));
                if(options.length > 0) {
                     $.each(options, function(i, option) {
                         var label = option.label || option.value;
                        $valueSelect.append($('<option>', { value: option.value, text: label }));
                    });
                     if (selectedValue !== undefined && selectedValue !== null) {
                         $valueSelect.val(selectedValue);
                     }
                 } else {
                     $valueSelect.append($('<option>', { value: '', text: 'No options available for ' + selectedType, disabled: true }));
                 }
            }
            function reindexRows() {
                $rulesBody.find('.smg-rule-row').each(function(index) {
                    $(this).find('select, input').each(function() {
                        var name = $(this).attr('name');
                        if (name) {
                            var newName = name.replace(/\[\d+\]/, '[' + index + ']');
                            $(this).attr('name', newName);
                        }
                    });
                });
            }
            $('#smg-add-rule-button').on('click', function() {
                var newIndex = $rulesBody.find('.smg-rule-row').length;
                var $newRow = createRuleRow(newIndex);
                $rulesBody.find('.smg-no-rules-row').remove();
                $rulesBody.append($newRow);
                populateValueSelect($newRow, 'post_type', '');
            });
            $rulesBody.on('click', '.smg-remove-rule-button', function() {
                $(this).closest('tr').remove();
                reindexRows();
                if ($rulesBody.find('.smg-rule-row').length === 0) {
                    // FIX: Removed inline style, added class
                     $rulesBody.html('<tr class="smg-no-rules-row"><td colspan="5" class="smg-table-no-results">' + (smg_main_ajax.i18n.noRulesDefined || 'No rules defined.') + '</td></tr>');
                }
            });
            $rulesBody.on('change', '.smg-rule-type-select', function() {
                var selectedType = $(this).val();
                var $row = $(this).closest('tr');
                populateValueSelect($row, selectedType, '');
            });
            $rulesBody.find('.smg-rule-row').each(function(index) {
                var $row = $(this);
                var savedRuleType = $row.find('.smg-rule-type-select').val();
                var savedRules = (smg_main_ajax.granular_options && smg_main_ajax.granular_options.saved_rules) ? smg_main_ajax.granular_options.saved_rules : [];
                 if(savedRules && savedRules[index]) {
                     var savedRuleValue = savedRules[index].value;
                     setTimeout(function() {
                         populateValueSelect($row, savedRuleType, savedRuleValue);
                     }, 100);
                 } else {
                      setTimeout(function() {
                          populateValueSelect($row, savedRuleType, '');
                      }, 100);
                 }
            });
            if ($.fn.sortable) {
                $rulesBody.sortable({
                    handle: '.smg-rule-sort-handle',
                    axis: 'y',
                    opacity: 0.8,
                    cursor: 'move',
                    update: function(event, ui) {
                        reindexRows();
                    }
                }).disableSelection();
            } else {
                console.warn('jQuery UI Sortable not loaded. Rule reordering disabled.');
            }
        } // Fin if ($rulesWrapper.length)

        // =========================================================================
        // OTHER INITIALIZATIONS
        // =========================================================================
        $('#smg-settings-saved-notice').delay(3000).fadeOut(500);

        if (smg_main_ajax && smg_main_ajax.needs_initial_scan && $('#smg-run-analysis').length) {
            if (!isRecalculating) {
                if(window.smgShowNotification) window.smgShowNotification('Starting first site analysis. Please wait...', 'info');
                $('#smg-run-analysis').trigger('click');
                $.post(smg_main_ajax.ajax_url, { action: 'smg_dismiss_initial_scan', nonce: smg_main_ajax.nonce });
            }
        }

        $('#smg-force-reset-link').on('click', function(e) {
            if (!confirm('Are you sure you want to force reset the analysis process? This cannot be undone.')) {
                e.preventDefault();
                return;
            }
            // FIX: Removed .css(), added class
            $(this).addClass('is-disabled').text('Resetting...');
        });

    }); // Fin $(document).ready()

})(jQuery);
				 
