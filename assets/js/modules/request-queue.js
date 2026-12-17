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

    function isGeminiReady() {
        return !(window.smg_main_ajax && smg_main_ajax.gemini_ready === false);
    }

    function notifyGeminiRequired() {
        var i18n = window.smg_main_ajax && smg_main_ajax.i18n ? smg_main_ajax.i18n : {};
        notify(i18n.geminiRequiredForGeneration || 'Connect Gemini in SEO Magic Settings to use AI generation. Manual editing remains available.', 'info');
    }

    var mediaRecovery = null;
    var mediaJobCoordinatorActive = false;
    var mediaResumeTimer = null;
    var mediaLastStatus = '';
    var mediaNotified = {};
    var mediaLastJob = '';
    var mediaActiveJob = '';
    var mediaRefreshedJob = '';
    var mediaDismissedJob = '';

    // Reload only the relevant table after its batch has fully stopped.
    function refreshCompletedTable(type) {
        var isMedia = type === 'image';
        var $table = $(isMedia ? '#smg-media-table' : '#smg-posts-table');
        if (!$table.length) return;
        $table.find('input[type=checkbox]').prop('checked', false);
        $table.find('tbody').data({currentPage:1,orderBy:'coverage',order:'ASC'});
        $table.find('th.sortable').removeClass('sorted asc desc');
        $table.find('th[data-sort-by=coverage]').addClass('sorted asc');
        var load = isMedia ? window.smgLoadMedia : window.smgLoadPosts;
        if (typeof load === 'function') load();
    }

    function addSummaryDismiss($panel, onClose) {
        if ($panel.find('.smg-batch-dismiss').length) return;
        $panel.addClass('smg-batch-dismissible').append($('<button/>',{type:'button','class':'smg-batch-dismiss notice-dismiss','aria-label':mediaText('close','Close'),title:mediaText('close','Close')}).on('click',onClose));
    }

    function mediaText(key, fallback) {
        var i18n = window.smg_main_ajax && window.smg_main_ajax.i18n ? window.smg_main_ajax.i18n : {};
        return i18n[key] || fallback;
    }

    function mediaErrorText(code) {
        var messages = window.smgAiOps && window.smgAiOps.i18n ? (window.smgAiOps.i18n.errors || {}) : {};
        var localMessages = {
            provider_daily_quota_exhausted: mediaText('rowQuota','Daily quota exhausted.'),
            gemini_quota_exceeded: mediaText('mediaBatchRateLimited','Gemini rate-limited this image request.'),
            daily_quota_exceeded: mediaText('rowQuota','Daily quota exhausted.'),
            quota_exceeded: mediaText('mediaBatchRateLimited','Gemini rate-limited this image request.'),
            provider_unavailable: mediaText('mediaBatchUnavailable','Gemini is temporarily unavailable. This image was skipped.'),
            provider_response_truncated: mediaText('mediaBatchTruncated','Gemini returned an incomplete response. This image was skipped.'),
            provider_rate_limited: mediaText('mediaBatchRateLimited','Gemini rate-limited this image request.'),
            bulk_outcome_unknown: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            bulk_metadata_changed: mediaText('mediaBatchChanged','This image changed during processing. Its manual edits were kept.'),
            bulk_retry_exhausted: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            bulk_operation_expired: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            bulk_save_incomplete: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            bulk_receipt_incomplete: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            provider_timeout: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            vnext_transport_error: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            network_error: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.'),
            bulk_state_storage_failed: mediaText('mediaBatchUnconfirmed','WordPress could not confirm the saved result. Review the image before retrying.')
        };
        if (['ai_resource_busy','ai_user_busy','ai_global_limit','async_job_busy'].indexOf(code)!==-1) return mediaText('mediaBatchNotProcessed','Not processed');
        if (localMessages[String(code || '')]) return localMessages[String(code)];
        if (code === 'batch_cancelled') return mediaText('mediaBatchSkippedCancel','Not processed because the batch was cancelled.');
        return messages[String(code || '')] || mediaText('mediaBatchGenericError','The image could not be processed.');
    }


    var outcomeMemory = Object.create(null);
    function outcomeKey(item) {
        var uid = String(item.uid || (item.type === 'archive' ? 'archive-'+item.archiveType+'-'+item.id : item.type+'-'+item.id));
        return 'smg-outcome-v1:' + String(smg_main_ajax.site_url || '') + ':' + String(smg_main_ajax.current_user_id || 0) + ':' + uid;
    }
    function readOutcome(item) {
        var key=outcomeKey(item);
        return outcomeMemory[key]||null;
    }
    function writeOutcome(item,status,code,stamp,message,diagnostic) {
        var key=outcomeKey(item), prior=readOutcome(item), at=Number(stamp)||Date.now();
        if(prior && (Number(prior.at)>=at || (status==='pending'&&['failed','uncertain'].indexOf(prior.status)!==-1))) return;
        var safeCode=/^[a-z0-9_-]{2,64}$/.test(String(code||''))?String(code):'request_failed';
        diagnostic=diagnostic||{};
        var model=String(diagnostic.model_used||diagnostic.model_requested||'');
        var provider=model.indexOf('/')!==-1?'OpenRouter':(/^gemini-/i.test(model)?'Gemini':'');
        var data={status:status,code:safeCode,at:at,message:String(message||'').slice(0,500),model:/^[a-zA-Z0-9._:/-]{1,180}$/.test(model)?model:'',provider:provider,issue:/^[a-z0-9_]{1,100}$/.test(String(diagnostic.validation_issue||''))?String(diagnostic.validation_issue):''};
        outcomeMemory[key]=data;

    }
    function clearRowOutcomes() {
        outcomeMemory=Object.create(null);
        $('#smg-posts-table tr[data-id], #smg-media-table tr[data-id]').each(function(){
            var $row=$(this),$bar=$row.find('.smg-progress-bar');
            if($row.attr('data-smg-outcome')) restoreMediaBar($bar);
            $row.removeAttr('data-smg-outcome').find('.smg-row-outcome').remove();
        });
    }
    function clearOldBrowserOutcomes() {
        try {
            var prefix='smg-outcome-v1:'+String(smg_main_ajax.site_url||'')+':'+String(smg_main_ajax.current_user_id||0)+':';
            for(var i=window.localStorage.length-1;i>=0;i--){var key=window.localStorage.key(i);if(key&&key.indexOf(prefix)===0)window.localStorage.removeItem(key);}
        }catch(ignore){}
    }
    function rowItem($row,media) { return {id:$row.data('id'),type:media?'image':($row.data('itemType')||'post'),uid:$row.data('uid')||'',archiveType:$row.data('archiveType')||''}; }
    function outcomeReason(code,message) {
        var keys={provider_contract_violation:'rowInvalidResponse',provider_invalid_json:'rowInvalidResponse',provider_invalid_response:'rowInvalidResponse',provider_response_incomplete:'rowIncomplete',provider_response_truncated:'rowIncomplete',provider_model_unavailable:'rowModelUnavailable',provider_model_not_allowed:'rowModelUnavailable',unsupported_model:'rowModelUnavailable',provider_unavailable:'rowUnavailable',provider_rate_limited:'rowRateLimit',gemini_quota_exceeded:'rowRateLimit',quota_exceeded:'rowRateLimit',rate_limit_exceeded:'rowRateLimit',provider_daily_quota_exhausted:'rowQuota',daily_quota_exceeded:'rowQuota',service_daily_quota_exhausted:'rowQuota',rate_limited:'rowRateLimit',provider_timeout:'rowTimeout',ai_timeout:'rowTimeout',bulk_outcome_unknown:'mediaBatchUnconfirmed',network_error:'communicationErrorGenerating',vnext_transport_error:'rowTimeout',batch_cancelled:'mediaBatchSkippedCancel',missing_content:'needsMoreContent',no_content:'needsMoreContent',provider_insufficient_credits:'rowCredits'};
        var key=keys[code];
        if(key) return mediaText(key,message||code);
        return message || mediaErrorText(code);
    }
    function renderOutcome($row,item) {
        var state=readOutcome(item),$container=$row.find('.smg-progress-bar-container');
        $row.find('.smg-row-outcome').remove();
        if($row.attr('data-smg-outcome')) restoreMediaBar($row.find('.smg-progress-bar'));
        $row.removeAttr('data-smg-outcome');
        if(!$container.length||!state||state.status==='completed'||$row.hasClass('smg-processing'))return;
        var label=state.status==='failed'?mediaText('error','Error'):state.status==='uncertain'?mediaText('mediaBatchUnconfirmedLabel','Unconfirmed'):mediaText('mediaBatchNotProcessed','Not processed');
        var reason=outcomeReason(state.code,state.message);
        var $status=$('<div/>',{'class':'smg-row-outcome smg-row-outcome-'+state.status,role:'status'}).append($('<strong/>').text(label+': '),$('<span/>').text(reason));
        if(['provider_contract_violation','provider_invalid_json','provider_invalid_response','provider_response_incomplete','provider_response_truncated','provider_model_unavailable','provider_model_not_allowed','unsupported_model','provider_unavailable','provider_rate_limited','provider_timeout','provider_daily_quota_exhausted','daily_quota_exceeded','provider_insufficient_credits'].indexOf(state.code)!==-1){
            var url=item.type==='image'?smg_main_ajax.settings_url:smg_main_ajax.metadata_settings_url;
            if(url)$status.append(' ', $('<a/>',{href:url}).text(mediaText('assistantChangeModel','Change AI model')));
        }
        if(state.issue)$status.append($('<small/>',{'class':'smg-row-outcome-model'}).text(state.issue));
        if(state.model && state.status!=='pending')$status.append($('<small/>',{'class':'smg-row-outcome-model'}).text((state.provider?state.provider+' · ':'')+state.model));
        if(state.status==='failed'||state.status==='uncertain'){
            var $bar=$row.find('.smg-progress-bar');
            if($bar.length){
                if(!$bar.data('smgBulkOriginal'))$bar.data('smgBulkOriginal',{width:$bar[0].style.width,label:$bar.find('span').text()});
                $bar.removeClass('is-generating is-on-hold').addClass('is-error').css('width','100%').attr('title',reason).find('span').text(label);
            }
        }
        $container.after($status);$row.attr('data-smg-outcome',state.status);
    }
    function renderAllOutcomes() {
        $('#smg-posts-table tr[data-id], #smg-media-table tr[data-id]').each(function(){var $row=$(this);renderOutcome($row,rowItem($row,$row.closest('#smg-media-table').length>0));});

    }
    function markPending(items,code){items.forEach(function(item){writeOutcome(item,'pending',code);});}

    function mediaPanel() {
        var $panel = $('#smg-media-bulk-recovery');
        if ($panel.length) return $panel;
        $panel = $('<div/>', { id: 'smg-media-bulk-recovery', 'class': 'notice notice-info', role: 'status', 'aria-live': 'polite' });
        $panel.append($('<p/>', { 'class': 'smg-media-bulk-summary' }));
        $panel.append($('<p/>', { 'class': 'smg-media-bulk-detail' }));
        var $actions = $('<p/>', { 'class': 'smg-media-bulk-actions' });
        $panel.append($actions).insertBefore('#smg-media-table');
        return $panel;
    }

    function restoreMediaBar($bar) {
        var previous=$bar.data('smgBulkOriginal');
        $bar.removeClass('is-generating is-on-hold is-error').removeAttr('title');
        if (previous) { $bar.css('width',previous.width).find('span').text(previous.label); $bar.removeData('smgBulkOriginal'); }
    }

    function renderMediaRecovery(state, summary, storageAvailable) {
        if (!state || state.job_id === mediaDismissedJob) return;
        var terminal = ['completed','completed_with_errors'].indexOf(state.status) !== -1;
        if(terminal && mediaActiveJob!==state.job_id){$('#smg-media-bulk-recovery').remove();clearRowOutcomes();return;}
        var $panel = mediaPanel();
        if (mediaLastJob!==state.job_id) {
            mediaNotified={}; mediaLastJob=state.job_id;
            $('#smg-media-table .smg-progress-bar').each(function(){
                var $bar=$(this), previous=$bar.data('smgBulkOriginal');
                if(previous) { $bar.removeClass('is-error is-generating').removeAttr('title').css('width',previous.width).find('span').text(previous.label); $bar.removeData('smgBulkOriginal'); }
            });
        }
        var active = !terminal && mediaRecovery && mediaRecovery.running;
        if (active) mediaActiveJob = state.job_id;
        if(terminal)clearRowOutcomes();
        summary = summary || window.SMGMediaBulkRecovery.summarize(state);
        var template = mediaText('mediaBatchTotals', 'Images: {completed} optimized, {failed} failed, {skipped} not processed, {uncertain} unconfirmed, {pending} pending, of {total}.');
        Object.keys(summary).forEach(function(key){template=template.replace('{'+key+'}',String(summary[key]));});
        $panel.find('.smg-media-bulk-summary').text(template);
        var detail = terminal ? mediaText('mediaBulkComplete','Image processing finished.') : (active ? mediaText('mediaBatchRunning','Processing images sequentially.') : mediaText('mediaBatchInterrupted','An unfinished batch was found. Cancel it before starting a new selection.'));
        if (active) detail=mediaText('processingOf','Processing {current} of {total}...').replace('{current}',Math.min(summary.total,Math.max(1,summary.completed+summary.failed+summary.skipped+summary.uncertain+1))).replace('{total}',summary.total);
        if (state.pause_reason === 'daily_quota') detail=mediaText('rowQuota','Daily quota exhausted. Choose another model or provider with available quota.');
        if (state.pause_reason === 'rate_limited') detail=mediaText('rowRateLimit','The provider temporarily limited requests. Try again later or change model.');
        if (state.pause_reason === 'configuration_error') detail=mediaText('mediaBatchConfig','The batch ended because a configuration or permission error prevents further processing. Review Settings before starting again.');
        if (state.pause_reason === 'cancelled') detail=mediaText('mediaBatchCancelled','Batch cancelled. Confirm any unconfirmed image before trying again.');
        if (storageAvailable === false) detail += ' ' + mediaText('mediaBulkStorageWarning','Browser storage is unavailable. This batch can run, but its progress may not survive closing this tab.');
        var $detail=$panel.find('.smg-media-bulk-detail').text(detail);
        if (['daily_quota','configuration_error','rate_limited'].indexOf(state.pause_reason)!==-1 && smg_main_ajax.settings_url) $detail.append(' ', $('<a/>',{href:smg_main_ajax.settings_url}).text(mediaText('mediaBatchSettings','Open Settings')));
        var fatal = ['daily_quota','configuration_error','rate_limited'].indexOf(state.pause_reason)!==-1;
        // Temporary provider/network failures are information, not a fatal UI state.
        $panel.removeClass('notice-error notice-warning notice-info').addClass(fatal?'notice-warning':'notice-info');
        var $errors=$panel.find('.smg-media-bulk-errors');
        if (!$errors.length) $errors=$('<ul/>',{'class':'smg-media-bulk-errors'}).insertAfter($detail);
        $errors.empty();
        state.items.forEach(function(item){
            var $row=$('tr[data-id="'+item.id+'"]'), $bar=$row.find('.smg-progress-bar');
            var reason=outcomeReason(item.error_code,mediaErrorText(item.error_code));
            if (active && ['completed','failed','uncertain','skipped'].indexOf(item.status)!==-1) writeOutcome({type:'image',id:item.id},item.status==='skipped'?'pending':item.status,item.error_code,item.finished_at||state.created_at,reason,item);
            // Raw HTTP codes and diagnostics remain in the request history, not the batch notice.
            if ($bar.length && active && ['processing','failed','uncertain'].indexOf(item.status)!==-1 && !$bar.data('smgBulkOriginal')) $bar.data('smgBulkOriginal',{width:$bar[0].style.width,label:$bar.find('span').text()});
            if (!active) { if($bar.data('smgBulkOriginal'))restoreMediaBar($bar); $row.removeClass('smg-processing'); return; }
            if (item.status==='uncertain' && state.pause_reason==='cancelled') {
                restoreMediaBar($bar); $bar.attr('title',reason);
            } else if (item.status==='failed'||item.status==='uncertain') {
                var name=$row.find('.smg-title-cell small').text();
                var key=state.job_id+':'+item.id;
                // One quiet summary, no repeated red toasts and no fabricated 100% coverage.
                // Per-row live diagnostic only; no old error list in the final summary.
                restoreMediaBar($bar); $bar.attr('title',reason);
            } else if (item.status==='skipped') {
                restoreMediaBar($bar);

            } else if (item.status==='completed' && active) {
                $bar.removeData('smgBulkOriginal').removeClass('is-generating is-error is-on-hold').removeAttr('title').css('width',item.coverage+'%').find('span').text(item.coverage+'%');
            } else if (item.status==='processing') {
                $bar.removeClass('is-error is-on-hold').addClass('is-generating').css('width','100%').find('span').text(smg_main_ajax.i18n.generating||'Generating...');
            }
            $row.toggleClass('smg-processing',!!active&&item.status==='processing');
            renderOutcome($row,{type:'image',id:item.id});
        });
        var $cancel=$panel.find('#smg-media-bulk-cancel');
        if (terminal) {
            $cancel.remove();
            if (!mediaRecovery || !mediaRecovery.running) addSummaryDismiss($panel,function(){
                mediaDismissedJob=state.job_id;
                $panel.remove();
                if(mediaRecovery) mediaRecovery.dismissCompleted(state.job_id);
            });
        } else {
            $panel.removeClass('smg-batch-dismissible').find('.smg-batch-dismiss').remove();
            if (!$cancel.length) $cancel=$('<button/>',{type:'button',id:'smg-media-bulk-cancel','class':'button button-secondary'}).text(mediaText('cancel','Cancel')).appendTo($panel.find('.smg-media-bulk-actions'));
            $cancel.prop('disabled',!!(mediaRecovery&&mediaRecovery.cancelRequested));
        }
        // Snapshot ready controls BEFORE applying a batch lock. Release the coordinator
        // BEFORE restoring them, otherwise it restores the temporary disabled state.
        if (active && !mediaJobCoordinatorActive && window.SMGAIOperations) { window.SMGAIOperations.beginJob('bulk-media-metadata',state.job_id); mediaJobCoordinatorActive=true; }
        if ((!active || terminal) && mediaJobCoordinatorActive) { if(window.SMGAIOperations) window.SMGAIOperations.endJob(state.job_id); mediaJobCoordinatorActive=false; }
        var remoteBusy=!!(window.SMGAIOperations && (window.SMGAIOperations.getRemoteOperation() || window.SMGAIOperations.getActiveOperation()));
        $('#smg-doaction, #smg-bulk-action-selector, #smg-media-table input[type=checkbox]').prop('disabled',!!active);
        $('#smg-media-table .smg-edit-button-media').prop('disabled',!!active);
        $('#smg-media-table .smg-generate-image-seo-button').prop('disabled',!!active || remoteBusy || !isGeminiReady());
        window.SMG_Queue.isBulkMode=!!active;
        window.SMG_Queue.activeBulkType=active?'image':'';
        window.SMG_Queue.bulkJobId=active?state.job_id:'';
        mediaLastStatus=state.status;
        if(active)renderAllOutcomes();else clearRowOutcomes();
        if (terminal && mediaActiveJob===state.job_id && mediaRefreshedJob!==state.job_id && mediaRecovery && !mediaRecovery.running) {
            mediaRefreshedJob=state.job_id;
            refreshCompletedTable('image');
        }
    }

    // Read-only polling: no generation, no quota use, no external calls.
    function queueLockStatus() {
        var cfg=window.smgAiOps||{};
        if (!cfg.ajaxUrl || !cfg.cancelNonce) return Promise.resolve(0);
        return new Promise(function(resolve) {
            $.ajax({url:cfg.ajaxUrl,type:'POST',timeout:5000,data:{action:'smg_ai_queue_status',nonce:cfg.cancelNonce}})
                .done(function(r){resolve(r&&r.success&&r.data&&r.data.busy===true?Math.max(1,Math.min(600,Number(r.data.remaining)||1)):0);})
                .fail(function(){resolve(0);});
        }).catch(function(){return 0;});
    }

    function mediaRetryAfter(xhr) {
        var value=xhr&&xhr.getResponseHeader?String(xhr.getResponseHeader('Retry-After')||''):'';
        if (/^\d{1,6}$/.test(value)) return Number(value);
        var time=Date.parse(value); return Number.isFinite(time)?Math.max(0,Math.ceil((time-Date.now())/1000)):0;
    }
    function mediaAjaxRequest(item) {
        return new Promise(function (resolve) {
            var $row = $('tr[data-id="' + item.id + '"]');
            var request = $.ajax({
                url: smg_main_ajax.ajax_url,
                type: 'POST',
                timeout: (window.smgAiOps && window.smgAiOps.clientTimeout) || 140000,
                data: {
                    action: 'smg_generate_image_seo', nonce: smg_main_ajax.nonce, attachment_id: item.id,
                    operation_id: item.operation_id, request_id: item.request_id,
                    bulk_job_id: mediaRecovery.state.job_id, smg_ai_operation: 'bulk-smg_generate_image_seo'
                }
            });
            window.SMG_Queue.activeRequest = request;
            window.SMG_Queue.activeOperationId = item.operation_id;
            request.done(function (response) {
                var data = response && response.data ? response.data : {};
                if (response && response.success && (data.status === 'ok' || data.status === 'already_processed')) {
                    if (data.title) $row.find('.smg-title-cell strong').text(data.title);
                    resolve(orMediaResult({ success: true, coverage: Number(data.new_coverage || 0) }));
                    return;
                }
                var details = errorData(null, response);
                resolve(orMediaResult({ success: false, status: Number(details.status || 400), error_code: details.error_code || details.code || 'request_failed', retryable: !!details.retryable, retry_after: details.retry_after, message: details.message || '', cause_code: details.cause_code || '', cause_http: details.cause_http || 0, model_requested:details.model_requested||'',model_used:details.model_used||'',validation_issue:details.validation_issue||'' }));
            }).fail(function (xhr, textStatus) {
                var details = errorData(xhr);
                resolve(orMediaResult({ success: false, status: Number(xhr && xhr.status || 0), error_code: details.error_code || details.code || ((xhr && xhr.status === 504) || textStatus === 'timeout' ? 'bulk_outcome_unknown' : (xhr && xhr.status === 503 ? 'provider_unavailable' : (xhr && xhr.status === 429 ? 'provider_rate_limited' : 'network_error'))), retryable: !!details.retryable, retry_after: Math.max(Number(details.retry_after||0),mediaRetryAfter(xhr)), message: details.message || '', cause_code: details.cause_code || '', cause_http: details.cause_http || 0, model_requested:details.model_requested||'',model_used:details.model_used||'',validation_issue:details.validation_issue||'' }));
            }).always(function () {
                if (window.SMG_Queue.activeRequest === request) window.SMG_Queue.activeRequest = null;
                window.SMG_Queue.activeOperationId = '';
            });
        });
    }

    // The current request's real Retry-After is handled by the active queue only.
    // Never carry a previous model's cooldown into a new selection.
    function orRemaining(){return 0;}
    function orRecord(){return 0;}
    function orGuard(){return false;}
    function orMediaResult(result){return result;}
    function mediaInterval() {
        return 0; // sequential processing; only actual provider Retry-After is authoritative
    }

    function initializeMediaRecovery() {
        var api = window.SMGMediaBulkRecovery;
        var storage = null;
        var key;
        if (!api || !window.smg_main_ajax || !$('#smg-media-table').length) return;
        try { storage = window.localStorage; } catch (ignore) { storage = null; }
        key = api.makeStorageKey(smg_main_ajax.site_url, smg_main_ajax.current_user_id);
        mediaRecovery = new api.Runner({
            storage: storage, storageKey: key, lock: api.createBrowserLock(storage, key), minimumIntervalMs: mediaInterval(),
            request: mediaAjaxRequest, onChange: renderMediaRecovery, lockStatus: queueLockStatus
        });
        var existing = mediaRecovery.load();
        if (existing) renderMediaRecovery(existing, mediaRecovery.summary(), mediaRecovery.storageAvailable);
        $('body').on('click', '#smg-media-bulk-cancel', cancelMediaBatch);
        $(document).on('smg:media-loaded',function(){ if(mediaRecovery.state) renderMediaRecovery(mediaRecovery.state,mediaRecovery.summary(),mediaRecovery.storageAvailable); });
        window.addEventListener('storage',function(event){ if(event.key===key && !mediaRecovery.running) { mediaRecovery.cancelRequested=false; mediaRecovery.load(); } });
    }

    async function cancelMediaBatch() {
        if (!mediaRecovery || !mediaRecovery.state || mediaRecovery.cancelRequested) return;
        if (mediaResumeTimer) { window.clearTimeout(mediaResumeTimer); mediaResumeTimer = null; }
        var request = window.SMG_Queue.activeRequest;
        var operationId = window.SMG_Queue.activeOperationId;
        var jobId = mediaRecovery.state.job_id;
        var wasRunning = mediaRecovery.running;
        mediaActiveJob = jobId;
        $('#smg-media-bulk-cancel').prop('disabled', true).text(mediaText('mediaBulkCancelling', 'Cancelling…'));
        var result = await mediaRecovery.cancel();
        if (!result || !result.acquired || !result.value || !result.value.ok) {
            mediaRecovery.cancelRequested = false;
            $('#smg-media-bulk-cancel').prop('disabled', false).text(mediaText('cancel', 'Cancel'));
            notify(mediaText('mediaBulkOtherTab', 'Another tab is processing this batch. Cancel it from that tab.'), 'warn');
            return;
        }
        // Send the server cancellation marker before aborting the local HTTP request.
        if (window.SMGAIOperations && typeof window.SMGAIOperations.cancel === 'function') window.SMGAIOperations.cancel(operationId, jobId);
        if (wasRunning && request && request.readyState !== 4 && typeof request.abort === 'function') request.abort('abort');
        clearRowOutcomes();
        
    }

    function runMediaRecovery() {
        if (!mediaRecovery) return Promise.resolve({ reason: 'not_ready' });
        return mediaRecovery.resume().then(function (result) {
            if (result && result.reason === 'busy') notify(mediaText('mediaBulkOtherTab', 'Another tab is processing this batch. Cancel it from that tab.'), 'warn');
            if (mediaRecovery.state) renderMediaRecovery(mediaRecovery.state, mediaRecovery.summary(), mediaRecovery.storageAvailable);
            return result;
        }).catch(function () {
            // Never write batch state outside its exclusive browser lock.
            mediaRecovery.running=false;
            if (mediaRecovery.state) renderMediaRecovery(mediaRecovery.state,mediaRecovery.summary(),mediaRecovery.storageAvailable);
            return {reason:'interrupted'};
        });
    }

    function startMediaBatch(ids) {
        if (!mediaRecovery) return;
        clearRowOutcomes();$('#smg-media-bulk-recovery').remove();
        mediaRecovery.create(ids).then(function (result) {
            if (!result || !result.ok) {
                if (result && result.state) renderMediaRecovery(result.state, mediaRecovery.summary(), mediaRecovery.storageAvailable);
                notify(mediaText('mediaBatchInterrupted','An unfinished batch was found. Cancel it before starting a new selection.'), 'warn');
                return;
            }
            mediaActiveJob = result.state.job_id;
            renderMediaRecovery(result.state, mediaRecovery.summary(), mediaRecovery.storageAvailable);
            runMediaRecovery();
        }).catch(function () {
            if (mediaRecovery.state && !mediaRecovery.running) renderMediaRecovery(mediaRecovery.state,mediaRecovery.summary(),mediaRecovery.storageAvailable);
            notify(mediaText('mediaBatchInterrupted','An unfinished batch was found. Cancel it before starting a new selection.'),'info');
        });
    }

    function metadataFailure(data, xhr, textStatus) {
        data = data || {};
        var code = String(data.error_code || data.code || '');
        var status = Number((xhr && xhr.status) || data.status || 0);
        var daily = [502,503,504].indexOf(status) === -1 && ['provider_daily_quota_exhausted','daily_quota_exceeded','service_daily_quota_exhausted'].indexOf(code) !== -1;
        var config = ['missing_api_key','invalid_api_key','provider_key_rejected','provider_api_key_invalid','provider_permission_denied','provider_credential_required','installation_unauthorized','installation_origin_mismatch','provider_openrouter_not_enabled','provider_model_not_allowed','provider_insufficient_credits'].indexOf(code) !== -1;
        var uncertain = (xhr && (status === 0 || status === 504 || textStatus === 'timeout') && !code) || ['bulk_outcome_unknown','vnext_transport_error','ai_timeout','provider_timeout'].indexOf(code) !== -1;
        var header = xhr && xhr.getResponseHeader && xhr.getResponseHeader('Retry-After');
        var headerSeconds = /^\d+$/.test(String(header || '')) ? Number(header) : Math.max(0, Math.ceil((Date.parse(header || '') - Date.now())/1000)) || 0;
        var retryAfter = Math.max(0, Math.min(86400, Math.max(Number(data.retry_after || 0) || 0, headerSeconds)));
        var wait = retryAfter * 1000; // only the provider/lock's real wait
        var busy=['ai_resource_busy','ai_user_busy','ai_global_limit','async_job_busy'].indexOf(code)!==-1;
        var temporary=busy || uncertain || [0,408,425,429,502,503,504].indexOf(status)!==-1;
        return {code:code||'request_failed',model_requested:data.model_requested||'',model_used:data.model_used||'',validation_issue:data.validation_issue||'',stop:daily || config || (status===429 && !busy && retryAfter===0), reason:daily ? 'quota' : (config ? 'config' : (status===429&&!busy&&retryAfter===0?'rate':'')), uncertain:!!uncertain, busy:busy, temporary:temporary, delay:wait, rateLimited:!busy && (status === 429 || code === 'provider_rate_limited')};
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
        activeBulkType: '',
        nextTimer: null,
        bulkResults: null,

        showMetadataSummary: function(reason) {
            if (!this.bulkResults) return;
            var r = this.bulkResults;
            var $panel = $('#smg-metadata-batch-summary');
            if (!$panel.length) $panel = $('<div/>',{id:'smg-metadata-batch-summary','class':'notice inline'}).insertBefore($('#smg-posts-table'));
            var totals = mediaText('metadataBatchTotals','Items: {completed} optimized, {failed} failed, {skipped} not processed, {uncertain} unconfirmed, of {total}.');
            var skipped = Math.max(0,this.bulkTotal-r.completed-r.failed-r.uncertain);
            $panel.empty().removeClass('notice-info notice-error notice-warning notice-success').addClass(reason === 'quota' || reason === 'config' ? 'notice-warning' : 'notice-info');
            $panel.append($('<p/>').text(totals.replace('{completed}',r.completed).replace('{failed}',r.failed).replace('{skipped}',skipped).replace('{uncertain}',r.uncertain).replace('{total}',this.bulkTotal)));

            if (reason === 'quota' || reason === 'config' || reason === 'rate') {
                var message = reason === 'quota' ? mediaText('rowQuota','Daily quota exhausted. Choose another model or provider with available quota.') : reason==='rate'?mediaText('rowRateLimit','The provider temporarily limited requests. Try again later or change model.'):mediaText('mediaBatchConfig','The batch stopped due to a configuration error.');
                var $message = $('<p/>').text(message+' ');
                if (smg_main_ajax.metadata_settings_url) $message.append($('<a/>',{href:smg_main_ajax.metadata_settings_url}).text(mediaText('mediaBatchSettings','Open Settings')));
                $panel.append($message);
            }
            addSummaryDismiss($panel,function(){ $panel.remove(); });
            this.bulkResults = null;
        },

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
            try { this.generateSeo(currentItem, this.activeRunToken); } catch (error) {
                this.queue.shift();
                writeOutcome(currentItem,'uncertain','network_error');
                if (this.bulkResults) { this.bulkResults.uncertain++; this.bulkResults.errors.push('#'+currentItem.id+' — '+mediaText('communicationErrorGenerating','Communication error while generating.')); }
                this.isProcessing=false; this.activeRequest=null; this.activeOperationId='';
                this.restoreRows();
                if (this.queue.length) { var self=this; this.isPaused=true; this.nextTimer=window.setTimeout(function(){self.nextTimer=null;self.isPaused=false;self.processNext();},0); }
                else this.finishQueue();
            }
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
            var failure = null;
            var failureMessage = '';
            var requestSucceeded = false;
            var ignored = false;
            var originalCoverage={width:$progressBar.length?$progressBar[0].style.width:'',label:$progressBar.find('span').text()};
            function showFailure(failure,message) {
                $progressBar.removeData('smgBulkOriginal').removeClass('is-generating is-on-hold is-error').css('width',originalCoverage.width).find('span').text(originalCoverage.label);
                $progressBar.attr('title',message);
                writeOutcome(currentItem,failure&&failure.uncertain?'uncertain':failure&&failure.busy?'pending':'failed',failure&&failure.code||'no_content',0,message,failure);
                $row.removeClass('smg-processing');renderOutcome($row,currentItem);
                // No technical toast for individual failures inside a batch.
                if (!self.isBulkMode) notify(message,failure && (failure.temporary||failure.stop)?'info':'warn');
            }
        
            if (itemType === 'image') {
                ajaxData.attachment_id = itemId;
            } else if (itemType === 'archive') {
                ajaxData.archive_id = itemId;
                ajaxData.archive_type = currentItem.archiveType || '';
            } else {
                ajaxData.post_id = itemId;
            }

            $buttons.prop('disabled', true);
            $row.addClass('smg-processing').removeClass('smg-in-queue').find('.smg-row-outcome').remove();
            $progressBar.data('smgBulkOriginal',originalCoverage).removeClass('is-on-hold is-error').addClass('is-generating').css('width', '100%').find('span').text(smg_main_ajax.i18n.generating);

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
                        failureMessage = data.message || smg_main_ajax.i18n.needsMoreContent;
                        showFailure({temporary:false},failureMessage);
                        return;
                    }
                    if (data.status === 'ok') {
                        requestSucceeded = true;
                        writeOutcome(currentItem,'completed','success');$row.find('.smg-row-outcome').remove();$row.removeAttr('data-smg-outcome');
                        if (itemType === 'image' && data.title) {
                            $row.find('.smg-title-cell strong').text(data.title);
                        }
                        $progressBar.removeData('smgBulkOriginal').removeAttr('title').removeClass('is-generating is-on-hold is-error').css('width', Number(data.new_coverage || 0) + '%').find('span').text(Number(data.new_coverage || 0) + '%');
                        if (data.same_suggestion && data.message) {
                            notify(data.message, 'info');
                        }
                        return;
                    }
                }

                requestFailed = true;
                data = errorData(null, response);
                failure = metadataFailure(data, null, '');
                stopQueue = failure.stop;
                failureMessage = errorMessage(null, response, smg_main_ajax.i18n.unknownError);
                showFailure(failure,failureMessage);
            }).fail(function (xhr, textStatus) {
                var data;
                if (self.isCancelled || runToken !== self.activeRunToken || textStatus === 'abort') {
                    ignored = true;
                    return;
                }
                requestFailed = true;
                data = errorData(xhr);
                failure = metadataFailure(data, xhr, textStatus);
                stopQueue = failure.stop;
                failureMessage = errorMessage(xhr, null, smg_main_ajax.i18n.communicationErrorGenerating);
                showFailure(failure,failureMessage);
            }).always(function () {
                var delay;
                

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

                if (requestSucceeded) orRecord(200,'',0,true);
                if (requestFailed && failure && failure.rateLimited && !failure.stop) {
                    failure.delay=Math.max(failure.delay,orRecord(429,'provider_rate_limited',failure.delay/1000,false));
                }
                self.queue.shift();
                if (self.bulkResults) {
                    if (requestSucceeded) self.bulkResults.completed++;
                    else if (requestFailed) {
                        if (failure && failure.uncertain) self.bulkResults.uncertain++;
                        else if (!(failure && failure.busy)) self.bulkResults.failed++;
                        self.bulkResults.errors.push('#' + itemId + ' — ' + (failureMessage || smg_main_ajax.i18n.unknownError));
                    }
                }
                if (stopQueue) {
                    self.stopBulkAfterControlledError(failure && failure.reason);
                    return;
                }
                if (!self.queue.length) { self.finishQueue(); renderAllOutcomes(); return; }

                delay = 0; // requests are sequential; no artificial post-success interval

                // Continue to a different item, never retry a failed one automatically.
                self.isPaused = true;
                var until=Date.now()+Math.max(delay,requestFailed && failure ? failure.delay : 0,orRemaining());
                function nextTick() {
                    self.nextTimer=null;
                    if (self.isCancelled || runToken!==self.activeRunToken) return;
                    var remaining=Math.max(until-Date.now(),orRemaining());
                    if (remaining>0) {
                        self.updateBulkStatus();
                        self.nextTimer=window.setTimeout(nextTick,Math.min(remaining,1000));
                        return;
                    }
                    if (failure && (failure.busy || failure.uncertain) && Date.now()<lockDeadline) {
                        queueLockStatus().then(function(seconds){
                            if (self.isCancelled || runToken!==self.activeRunToken) return;
                            if (seconds>0 && Date.now()<lockDeadline) {
                                until=Date.now()+Math.min(5000,seconds*1000);
                                nextTick();
                            } else { self.isPaused=false; self.processNext(); }
                        });
                        return;
                    }
                    self.isPaused=false;
                    self.processNext();
                }
                var lockDeadline=Date.now()+Math.max(190000,until-Date.now());
                nextTick();
            });
        },
        
        stopBulkAfterControlledError: function (reason) {
            markPending(this.queue,reason==='quota'?'provider_daily_quota_exhausted':'request_failed');
            try { this.showMetadataSummary(reason); }
            finally { this.queue=[]; this.resetCancelledUI(); refreshCompletedTable('post'); }
        },

        cancel: function () {
            var request = this.activeRequest;
            var operationId = this.activeOperationId;
            if (!this.isBulkMode) {
                return;
            }

            if ('image' === this.activeBulkType && mediaRecovery) {
                cancelMediaBatch();
                return;
            }
            
            $('#smg-metadata-batch-summary').remove();
            this.isCancelled = true;
            if (this.bulkResults && request && this.isProcessing) {
                this.bulkResults.uncertain++;
            }
            var activeItem=request&&this.isProcessing?this.queue[0]:null;
            if(activeItem)writeOutcome(activeItem,'uncertain','bulk_outcome_unknown');
            markPending(activeItem?this.queue.slice(1):this.queue,'batch_cancelled');
            this.bulkResults=null;
            this.queue = [];
            if (this.nextTimer !== null) { window.clearTimeout(this.nextTimer); this.nextTimer = null; }
            this.activeRunToken = ++this.runToken;
            
            if ((operationId || this.bulkJobId) && window.SMGAIOperations && typeof window.SMGAIOperations.cancel === 'function') {
                window.SMGAIOperations.cancel(operationId, this.bulkJobId);
            }

            if (request && request.readyState !== 4 && typeof request.abort === 'function') {
                request.abort('abort');
            }

            this.activeRequest = null;
            this.activeOperationId = '';
            this.isProcessing = false;
            $('.smg-processing .smg-progress-bar').each(function(){restoreMediaBar($(this));});
            this.resetCancelledUI();
            refreshCompletedTable('post');
        },

        restoreRows: function () {
            $('.smg-in-queue, .smg-processing').each(function () {
                var $row = $(this);
                $row.removeClass('smg-in-queue smg-processing');
                var $bar=$row.find('.smg-progress-bar');if($bar.data('smgBulkOriginal'))restoreMediaBar($bar);
                $row.find('button').each(function () { if ($(this).attr('aria-disabled') !== 'true' && !$(this).hasClass('smg-ai-coordinated-busy')) $(this).prop('disabled', false); });
                // Keep every row action icon unchanged; only restore button availability.
            });
        },

        resetCancelledUI: function () {
            var jobId=this.bulkJobId;
            if (this.nextTimer !== null) { window.clearTimeout(this.nextTimer); this.nextTimer=null; }
            if (jobId && window.SMGAIOperations && typeof window.SMGAIOperations.endJob === 'function') window.SMGAIOperations.endJob(jobId);
            this.bulkJobId=''; this.activeBulkType=''; this.activeRequest=null; this.activeOperationId='';
            this.isProcessing=false; this.isCancelled=false; this.isPaused=false;
            this.disableBulkUI(false);
            this.restoreRows();clearRowOutcomes();
        },

        finishQueue: function () {
            if (!this.isBulkMode || this.isProcessing || this.isPaused || this.queue.length) return;
            try { this.showMetadataSummary('completed'); }
            finally { this.resetCancelledUI(); refreshCompletedTable('post'); }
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
            $('#smg-doaction, #smg-bulk-action-selector, #smg-posts-table input[type=checkbox]').prop('disabled', disabled);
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
        clearOldBrowserOutcomes();clearRowOutcomes();initializeMediaRecovery();
        $(document).on('smg:posts-loaded smg:media-loaded',renderAllOutcomes);
        renderAllOutcomes();

        $('body').on('click', '.smg-generate-button, .smg-generate-image-seo-button', function (event) {
            var $button = $(this);
            if (!isGeminiReady()) {
                event.preventDefault();
                notifyGeminiRequired();
                return;
            }
            var $row = $button.closest('tr');
            var itemId = $row.data('id');
            var itemType = $button.hasClass('smg-generate-image-seo-button') ? 'image' : ($row.data('itemType') || 'post');
            if (window.SMG_Queue.isBulkMode || window.SMG_Queue.isPaused || window.SMG_Queue.isProcessing || window.SMG_Queue.queue.length) {
                event.preventDefault();
                return;
            }
            if (orGuard()) { event.preventDefault(); return; }
            clearRowOutcomes();$('#smg-metadata-batch-summary,#smg-media-bulk-recovery').remove();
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
            if (window.SMG_Queue.isBulkMode || window.SMG_Queue.isPaused || window.SMG_Queue.isProcessing || window.SMG_Queue.queue.length) {
                return;
            }

            if (!isGeminiReady()) {
                notifyGeminiRequired();
                return;
            }

            if (window.SMGAIOperations && (window.SMGAIOperations.getRemoteOperation() || window.SMGAIOperations.getActiveOperation())) {
                notify(mediaText('mediaBatchCooling','Waiting before processing the next image.'),'info');
                return;
            }
            action = $('#smg-bulk-action-selector').val();
            if (action !== 'generate_seo') {
                notify(smg_main_ajax.i18n.selectBulkAction, 'error');
                return;
            }
             
            if ($('#smg-media-table').length) {
                $checkedBoxes = $('#smg-media-table').find('tbody .check-column input[type="checkbox"]:checked');
                tableItemType = 'image';
            } else if ($('#smg-posts-table').length) {
                $checkedBoxes = $('#smg-posts-table').find('tbody .check-column input[type="checkbox"]:checked');
                tableItemType = 'post';
            }

            if (!$checkedBoxes || !$checkedBoxes.length) {
                notify(smg_main_ajax.i18n.selectOneItem, 'error');
                return;
            }

            if (orGuard()) return;
            if ('image' === tableItemType) {
                var selectedImageIds = [];
                $checkedBoxes.each(function () { selectedImageIds.push($(this).val()); });
                startMediaBatch(selectedImageIds);
                return;
            }

            clearRowOutcomes();
            window.SMG_Queue.isCancelled = false;
            window.SMG_Queue.isBulkMode = true;
            window.SMG_Queue.bulkJobId = newId('bulk');
            window.SMG_Queue.bulkTotal = $checkedBoxes.length;
            window.SMG_Queue.activeBulkType = 'post';
            window.SMG_Queue.bulkResults = {completed:0,failed:0,uncertain:0,errors:[]};
            $('#smg-metadata-batch-summary').remove();
            if (window.SMGAIOperations && typeof window.SMGAIOperations.beginJob === 'function') {
                window.SMGAIOperations.beginJob('bulk-metadata', window.SMG_Queue.bulkJobId);
            }
            window.SMG_Queue.disableBulkUI(true);

            window.SMG_Queue.isPaused = true;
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
            window.SMG_Queue.isPaused = false;
            window.SMG_Queue.processNext();
            window.SMG_Queue.updateBulkStatus(); 
        });

        $('body').on('click', '#smg-cancel-bulk-action', function (event) {
            event.preventDefault();
            window.SMG_Queue.cancel();
        });
    });
}(jQuery));
