/**
 * Coordinates SEO Magic AI operations across browser tabs.
 * Server-side locks remain authoritative; this module only improves the UI.
 */
(function ($, window, document) {
    'use strict';

    var config = window.smgAiOps || {};
    var storageKey = 'smg_ai_operation_state_' + hashString(String(config.siteUrl || window.location.origin));
    var channelName = 'smg-ai-operations-' + hashString(String(config.siteUrl || window.location.origin));
    var tabId = getOrCreateTabId();
    var activeState = null;
    var jobState = null;
    var remoteState = null;
    var channel = null;
    var pendingButton = null;
    var pendingButtonTimer = null;
    var notifiedOperations = {};
    var lastBusyNoticeAt = 0;

    var aiActions = [
        'smg_generate_from_ui',
        'smg_generate_in_modal',
        'smg_generate_archive_from_ui',
        'smg_generate_archive_in_modal',
        'smg_generate_image_seo',
        'smg_generate_image_fields_for_modal',
        'smg_generate_single_image_field',
        'smg_assistant_optimize_content',
        'smg_assistant_generate_faq',
        'smg_assistant_generate_smart_schema',
        'smg_assistant_suggest_keyword',
        'smg_get_linking_suggestions',
        'smg_pro_schema_generate',
        'smg_woo_generate_title',
        'smg_woo_generate_description',
        'smg_woo_generate_short_desc',
        'smg_woo_suggest_tags',
        'smg_analyze_gsc_domains',
        'smg_test_api_connection'
    ];

    var aiButtonSelector = [
        '.smg-generate-button',
        '.smg-generate-image-seo-button',
        '.smg-generate-all-button',
        '.smg-regenerate-button',
        '.smg-generate-in-modal-button',
        '.smg-generate-image-in-modal-button',
        '.smg-regenerate-image-button',
        '.smg-generate-image-field-button',
        '#smg-assistant-optimize-button',
        '#smg-suggest-keyword-btn',
        '#smg-generate-schema-btn',
        '#smg-generate-faq-btn',
        '#smg-woo-generate-title',
        '#smg-woo-generate-description',
        '#smg-woo-generate-shortdesc',
        '#smg-woo-generate-metadata',
        '#smg-ai-title',
        '#smg-ai-desc',
        '#smg-ai-short',
        '#smg-ai-tags',
        '.smg-ai-btn',
        '.smg-la-analyze',
        '.smg-analyze-links-button',
        '.smg-test-api-btn',
        '#smg-test-api-btn',
        '.smg-woo-button',
        '[data-smg-ai-action]'
    ].join(',');

    function hashString(value) {
        var hash = 0;
        var index;
        for (index = 0; index < value.length; index += 1) {
            hash = ((hash << 5) - hash) + value.charCodeAt(index);
            hash |= 0;
        }
        return Math.abs(hash).toString(36);
    }

    function getOrCreateTabId() {
        var key = 'smg_ai_tab_id';
        var id = '';
        try {
            id = window.sessionStorage.getItem(key) || '';
            if (!id) {
                id = uniqueId('tab');
                window.sessionStorage.setItem(key, id);
            }
        } catch (ignore) {
            id = uniqueId('tab');
        }
        return id;
    }

    function uniqueId(prefix) {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return prefix + '-' + window.crypto.randomUUID();
        }
        return prefix + '-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
    }

    function parseData(data) {
        var result = {};
        var params;
        if (!data) {
            return result;
        }
        if (typeof data === 'string') {
            try {
                params = new window.URLSearchParams(data);
                params.forEach(function (value, key) {
                    result[key] = value;
                });
            } catch (ignore) {
                return result;
            }
            return result;
        }
        if (window.FormData && data instanceof window.FormData) {
            data.forEach(function (value, key) {
                if (typeof value === 'string') {
                    result[key] = value;
                }
            });
            return result;
        }
        if (typeof data === 'object') {
            return data;
        }
        return result;
    }

    function setDataValue(options, key, value) {
        if (window.FormData && options.data instanceof window.FormData) {
            options.data.set(key, value);
            return;
        }
        if (typeof options.data === 'string') {
            options.data += (options.data ? '&' : '') + encodeURIComponent(key) + '=' + encodeURIComponent(value);
            return;
        }
        if (!options.data || typeof options.data !== 'object') {
            options.data = {};
        }
        options.data[key] = value;
    }

    function isAiAction(action) {
        return aiActions.indexOf(String(action || '')) !== -1;
    }

    function actionLabel(action) {
        return String(action || 'ai_request').replace(/^smg_/, '').replace(/_/g, '-');
    }

    function writeState(state) {
        try {
            if (state) {
                window.localStorage.setItem(storageKey, JSON.stringify(state));
            }
        } catch (ignore) {
            // BroadcastChannel and the server lock still protect the request.
        }
    }

    function clearStoredState(operationId) {
        var stored;
        try {
            stored = readStoredState();
            if (!stored || !operationId || stored.operationId === operationId) {
                window.localStorage.removeItem(storageKey);
            }
        } catch (ignore) {
            // The state expires automatically and the server lock remains authoritative.
        }
    }

    function broadcast(type, state) {
        var message = { type: type, state: state || null, sender: tabId, sentAt: Date.now() };
        if (channel) {
            try {
                channel.postMessage(message);
            } catch (ignore) {}
        }
        if ('start' === type) {
            writeState(state);
        } else {
            clearStoredState(state && state.operationId);
        }
    }

    function readStoredState() {
        var raw;
        var parsed;
        try {
            raw = window.localStorage.getItem(storageKey);
            if (!raw) {
                return null;
            }
            parsed = JSON.parse(raw);
            return isValidState(parsed) ? parsed : null;
        } catch (ignore) {
            return null;
        }
    }

    function isValidState(state) {
        return !!(state && state.operationId && state.tabId && Number(state.expiresAt) > Date.now());
    }

    function setButtonsBusy(isBusy, state, isLocal) {
        var $buttons = $(aiButtonSelector);
        if (isBusy) {
            $buttons.each(function () {
                var $button = $(this);
                if (!$button.attr('data-smg-ai-original-disabled')) {
                    $button.attr('data-smg-ai-original-disabled', $button.prop('disabled') ? '1' : '0');
                }
                $button.prop('disabled', true).addClass('smg-ai-coordinated-busy').attr('aria-busy', 'true');
            });
            if (isLocal && pendingButton && pendingButton.length) {
                setProcessingLabel(pendingButton);
            }
            return;
        }

        $buttons.each(function () {
            var $button = $(this);
            // Never enable a control that this coordinator did not disable.
            if (typeof $button.attr('data-smg-ai-original-disabled') === 'undefined') return;
            var originallyDisabled = $button.attr('data-smg-ai-original-disabled') === '1';
            $button.prop('disabled', originallyDisabled || $button.attr('aria-disabled') === 'true')
                .removeClass('smg-ai-coordinated-busy')
                .removeAttr('aria-busy data-smg-ai-original-disabled');
            restoreButtonLabel($button);
        });
    }

    function setProcessingLabel($button) {
        if (!$button || !$button.length || $button.attr('data-smg-ai-original-html')) {
            return;
        }
        $button.attr('data-smg-ai-original-html', $button.html());
        $button.html('<span class="spinner is-active smg-ai-button-spinner" aria-hidden="true"></span>' + escapeHtml((config.i18n && config.i18n.processing) || 'Processing…'));
    }

    function restoreButtonLabel($button) {
        var original = $button.attr('data-smg-ai-original-html');
        var coordinatorLabelIsStillVisible;
        if (typeof original === 'undefined') {
            return;
        }

        coordinatorLabelIsStillVisible = $button.find('.smg-ai-button-spinner').length > 0;
        if (coordinatorLabelIsStillVisible) {
            $button.html(original);
        }
        $button.removeAttr('data-smg-ai-original-html');
    }

    function escapeHtml(value) {
        return $('<div>').text(String(value || '')).html();
    }

    function showBusyNotice(message) {
        var now = Date.now();
        if (now - lastBusyNoticeAt < 1500) {
            return;
        }
        lastBusyNoticeAt = now;
        if (typeof window.smgShowNotification === 'function') {
            window.smgShowNotification(message || (config.i18n && config.i18n.busy) || 'SEO Magic is already processing another request. Please wait for it to finish.', 'info');
        }
    }

    function notifyRemoteBusy(state) {
        if (!state || notifiedOperations[state.operationId]) {
            return;
        }
        notifiedOperations[state.operationId] = true;
        showBusyNotice((config.i18n && config.i18n.busy) || 'SEO Magic is processing another request in a different tab.');
    }

    function applyRemoteState(state) {
        if (!isValidState(state) || state.tabId === tabId) {
            return;
        }
        remoteState = state;
        if (!activeState) {
            setButtonsBusy(true, state, false);
            notifyRemoteBusy(state);
        }
    }

    function clearRemoteState(operationId) {
        if (!remoteState || (operationId && remoteState.operationId !== operationId)) {
            return;
        }
        remoteState = null;
        if (!activeState) {
            setButtonsBusy(false);
        }
    }

    function startLocal(action, operationId, requestId) {
        var ttl = Math.max(30000, Number(config.stateTtl || 190000));
        if (jobState) {
            setButtonsBusy(true, jobState, true);
            return jobState;
        }
        activeState = {
            tabId: tabId,
            action: action,
            operationId: operationId,
            requestId: requestId,
            startedAt: Date.now(),
            expiresAt: Date.now() + ttl
        };
        setButtonsBusy(true, activeState, true);
        broadcast('start', activeState);
        return activeState;
    }

    function beginJob(action, operationId) {
        var ttl = Math.max(30000, Number(config.stateTtl || 190000));
        if (jobState) {
            return jobState;
        }
        jobState = {
            tabId: tabId,
            action: action || 'bulk-ai-operation',
            operationId: operationId || uniqueId('bulk'),
            requestId: uniqueId('req'),
            startedAt: Date.now(),
            expiresAt: Date.now() + ttl,
            isJob: true
        };
        activeState = jobState;
        setButtonsBusy(true, jobState, true);
        broadcast('start', jobState);
        return jobState;
    }

    function finishLocal(operationId) {
        if (!activeState || (operationId && activeState.operationId !== operationId)) {
            return;
        }
        var completed = activeState;
        activeState = null;
        if (jobState && completed.operationId === jobState.operationId) {
            jobState = null;
        }
        pendingButton = null;
        broadcast('finish', completed);
        if (!remoteState || !isValidState(remoteState)) {
            remoteState = null;
            setButtonsBusy(false);
        }
    }

    function endJob(operationId) {
        if (!jobState || (operationId && jobState.operationId !== operationId)) {
            return;
        }
        finishLocal(jobState.operationId);
    }

    function extractError(xhr, response) {
        var json = response || (xhr && xhr.responseJSON) || {};
        var data = json && json.data ? json.data : json;
        if (Array.isArray(data) && data.length) {
            data = data[0];
        }
        return data && typeof data === 'object' ? data : {};
    }

    function getErrorMessage(xhr, response, fallback) {
        var data = extractError(xhr, response);
        var code = String(data.error_code || '');
        var messages = (config.i18n && config.i18n.errors) || {};
        if (messages[code]) return messages[code];
        if (xhr && Number(xhr.status) === 504) {
            var i18n = (window.smg_main_ajax && window.smg_main_ajax.i18n) || {};
            var retry = xhr.getResponseHeader && xhr.getResponseHeader('Retry-After');
            var seconds = /^\d{1,6}$/.test(String(retry || '')) ? Number(retry) : 0;
            return (i18n.gatewayTimeout || 'The web server timed out (HTTP 504). Check whether the result was saved before trying again.') + (seconds > 0 ? ' ' + (i18n.retryAfterSeconds || 'Wait at least {seconds} seconds before trying again.').replace('{seconds}', String(seconds)) : '');
        }
        if (data.message) return String(data.message);
        if (xhr && xhr.statusText === 'timeout') {
            return messages.ai_timeout || (config.i18n && config.i18n.timeout) || fallback;
        }
        return fallback || (config.i18n && config.i18n.internal) || 'SEO Magic could not complete the request.';
    }

    function formatMetadataQADiagnostics(data, wordpressHttpStatus) {
        var diagnostics = data && data.qa_diagnostics;
        var modelNames = Object.keys(window.smg_main_ajax && window.smg_main_ajax.ai_models || { 'gemini-3.8-flash': '', 'gemini-3.6-flash': '', 'gemini-3.5-flash-lite': '' });
        var code;
        var wordpressStatus = Number(wordpressHttpStatus);
        var vnextStatus;
        var configuredModel;
        var modelInRequest;
        var workerRequestedModel;
        var providerModel;
        var workerStage;
        var vnextStage;
        var requestId;
        var attempts = [];
        var providerSummary = 'not available';
        var retryAfter;
        var nextActions = {
            check_api_key: 'Check the Gemini API key in SEO Magic Settings; do not share it.',
            wait_then_retry: 'Wait for the rate-limit or quota interval before trying again.',
            check_service: 'Check Registry QA and the Metadata Worker, then retry only after service recovery.',
            check_model: 'Verify that the selected model is supported by this QA Worker.',
            review_qa_logs: 'Use the error code and request ID to inspect QA logs before retrying.'
        };
        var nextStep;

        if (!diagnostics || typeof diagnostics !== 'object' || diagnostics.service !== 'metadata') {
            return '';
        }

        function safeModel(value) {
            return typeof value === 'string' && modelNames.indexOf(value) !== -1 ? value : 'not available';
        }

        code = typeof data.error_code === 'string' && /^[a-z0-9_-]{2,64}$/.test(data.error_code) ? data.error_code : 'not_available';
        wordpressStatus = Number.isInteger(wordpressStatus) && wordpressStatus >= 100 && wordpressStatus <= 599 ? String(wordpressStatus) : 'not available';
        vnextStatus = Number(diagnostics.vnext_http_status);
        vnextStatus = Number.isInteger(vnextStatus) && vnextStatus >= 100 && vnextStatus <= 599 ? String(vnextStatus) : 'not available';
        configuredModel = safeModel(diagnostics.configured_model);
        modelInRequest = safeModel(diagnostics.model_in_request);
        workerRequestedModel = safeModel(diagnostics.model_requested_by_worker);
        providerModel = safeModel(diagnostics.model_used_by_provider);
        workerStage = typeof diagnostics.worker_stage === 'string' && /^[a-z0-9._-]{1,64}$/.test(diagnostics.worker_stage) ? diagnostics.worker_stage : 'not available';
        vnextStage = typeof diagnostics.vnext_stage === 'string' && ['transport', 'response'].indexOf(diagnostics.vnext_stage) !== -1 ? diagnostics.vnext_stage : 'not available';
        requestId = typeof diagnostics.request_id === 'string' && /^[a-f0-9-]{36}$/i.test(diagnostics.request_id) ? diagnostics.request_id : 'not available';
        retryAfter = Number(diagnostics.retry_after);
        retryAfter = Number.isInteger(retryAfter) && retryAfter > 0 && retryAfter <= 86400 ? retryAfter : 0;

        if (Array.isArray(diagnostics.provider_attempts)) {
            diagnostics.provider_attempts.slice(0, 2).forEach(function (attempt) {
                if (!attempt || typeof attempt !== 'object') return;
                var attemptStatus = Number(attempt.http_status);
                var safeStatus = Number.isInteger(attemptStatus) && attemptStatus >= 100 && attemptStatus <= 599 ? String(attemptStatus) : 'not available';
                var classification = typeof attempt.classification === 'string' && /^[a-z_]{2,40}$/.test(attempt.classification) ? attempt.classification : 'provider_error';
                attempts.push(safeModel(attempt.model) + ' HTTP ' + safeStatus + ' (' + classification + ')');
            });
        }

        if (diagnostics.provider_diagnostic && typeof diagnostics.provider_diagnostic === 'object' && !Array.isArray(diagnostics.provider_diagnostic)) {
            var p = diagnostics.provider_diagnostic;
            var statuses = ['unknown','INVALID_ARGUMENT','FAILED_PRECONDITION','UNAUTHENTICATED','PERMISSION_DENIED','NOT_FOUND','RESOURCE_EXHAUSTED','UNAVAILABLE','DEADLINE_EXCEEDED','INTERNAL','CANCELLED'];
            var reasons = ['unknown','api_key_invalid','api_key_expired','api_key_service_blocked','service_disabled','model_not_found','model_not_supported','field_violation','region_billing_precondition','invalid_argument','failed_precondition','unauthenticated','permission_denied','not_found','model_unavailable','generation_config_field_invalid','schema_rejected','unauthenticated_http_status','permission_denied_http_status'];
            var groups = ['unknown','multiple','model','output_schema','generation_config','request_body'];
            var fields = ['unknown','multiple','generationConfig.responseFormat.text.schema','generationConfig.responseFormat','generationConfig.responseSchema','generationConfig.responseMimeType','generationConfig.maxOutputTokens','generationConfig.thinkingConfig','contents.parts','contents','model'];
            var evidenceTypes = ['unparseable_response','insufficient_data','inconsistent_error_envelope','http_status','error_info_reason','bad_request_field_violation','allowlisted_message_pattern','provider_status'];
            var allowed = function (value, choices) { return typeof value === 'string' && choices.indexOf(value) !== -1 ? value : 'unknown'; };
            var http = Number(p.http_status);
            providerSummary = 'HTTP ' + (Number.isInteger(http) && http >= 400 && http <= 599 ? String(http) : 'not available')
                + ', status=' + allowed(p.status, statuses)
                + ', reason=' + allowed(p.reason_code, reasons)
                + ', field group=' + allowed(p.field_group, groups)
                + ', field=' + allowed(p.field_id, fields)
                + ', evidence=' + allowed(p.evidence, evidenceTypes);
        }

        nextStep = nextActions[diagnostics.next_action] || nextActions.review_qa_logs;
        if ('wait_then_retry' === diagnostics.next_action && retryAfter > 0) {
            nextStep = 'Wait at least ' + retryAfter + ' seconds before retrying.';
        }

        return ' (QA diagnostics: code=' + code
            + '; WordPress AJAX HTTP=' + wordpressStatus
            + '; VNext HTTP=' + vnextStatus
            + '; service=metadata'
            + '; VNext stage=' + vnextStage
            + '; Worker stage=' + workerStage
            + '; configured model=' + configuredModel
            + '; model in request=' + modelInRequest
            + '; Worker-requested model=' + workerRequestedModel
            + '; provider model used=' + providerModel
            + '; provider attempts=' + (attempts.length ? attempts.join(', ') : (diagnostics.provider_attempt_count === 0 ? '0' : 'not available'))
            + '; provider diagnostic=' + providerSummary
            + '; request ID=' + requestId
            + '; next step=' + nextStep + ')';
    }

    function cancel(operationId, jobId) {
        if ((!operationId && !jobId) || !config.ajaxUrl || !config.cancelNonce) {
            return null;
        }
        return $.ajax({
            url: config.ajaxUrl,
            method: 'POST',
            timeout: 10000,
            data: {
                action: 'smg_cancel_ai_operation',
                nonce: config.cancelNonce,
                operation_id: operationId || '',
                job_id: jobId || '',
                request_id: uniqueId('cancel')
            }
        });
    }

    $.ajaxPrefilter(function (options, originalOptions) {
        var data = parseData(options.data || (originalOptions && originalOptions.data));
        var action = data.action || '';
        var operationId;
        var requestId;
        if (!isAiAction(action)) {
            return;
        }

        operationId = data.operation_id || uniqueId('op');
        requestId = data.request_id || uniqueId('req');
        setDataValue(options, 'operation_id', operationId);
        setDataValue(options, 'request_id', requestId);
        setDataValue(options, 'smg_ai_operation', actionLabel(action));
        options.timeout = options.timeout || Math.max(10000, Number(config.clientTimeout || 140000));
        options.smgAiAction = action;
        options.smgOperationId = operationId;
        options.smgRequestId = requestId;
    });

    $(document).ajaxSend(function (event, jqXHR, settings) {
        if (!settings || !settings.smgAiAction) {
            return;
        }
        jqXHR.smgOperationId = settings.smgOperationId;
        jqXHR.smgRequestId = settings.smgRequestId;
        jqXHR.smgAiAction = settings.smgAiAction;
        startLocal(settings.smgAiAction, settings.smgOperationId, settings.smgRequestId);
    });

    $(document).ajaxComplete(function (event, jqXHR, settings) {
        if (!settings || !settings.smgAiAction) {
            return;
        }
        finishLocal(settings.smgOperationId);
    });

    // Capture the click before legacy/direct handlers run. We do not disable the
    // button in the capture phase because that could prevent its own handler from
    // receiving the same click. The AJAX prefilter disables it immediately after
    // the request starts; this pending flag blocks a second click in the meantime.
    document.addEventListener('click', function (event) {
        var $button = $(event.target).closest(aiButtonSelector);
        var hasRemote = remoteState && isValidState(remoteState);
        var hasPending = pendingButton && pendingButton.length;

        if (!$button.length) {
            return;
        }

        if (activeState || hasRemote || hasPending) {
            event.preventDefault();
            event.stopImmediatePropagation();
            showBusyNotice();
            return;
        }

        // Snapshot every AI control before the feature-specific click handler can
        // disable related controls. ajaxSend runs after those handlers begin, so
        // taking the snapshot there would treat temporary disabled states as the
        // original states and leave controls disabled after completion.
        $(aiButtonSelector).each(function () {
            var $control = $(this);
            if (!$control.attr('data-smg-ai-original-disabled')) {
                $control.attr('data-smg-ai-original-disabled', $control.prop('disabled') ? '1' : '0');
            }
        });

        pendingButton = $button;
        $button.addClass('smg-ai-coordinated-busy').attr('aria-busy', 'true');
        // Do not replace the button contents during capture. Some delegated
        // handlers receive a click whose original target is an icon or image
        // inside the button; removing that node here can prevent the event from
        // reaching the feature handler. ajaxSend applies the Processing label
        // only after the request has actually started.
        window.setTimeout(function () {
            if (!activeState && pendingButton && pendingButton.length) {
                pendingButton.prop('disabled', true);
            }
        }, 0);
        window.clearTimeout(pendingButtonTimer);
        pendingButtonTimer = window.setTimeout(function () {
            if (!activeState && pendingButton && pendingButton.length) {
                pendingButton = null;
                // Clear every captured snapshot after a rejected/no-op click.
                if (!remoteState || !isValidState(remoteState)) setButtonsBusy(false);
            }
        }, 2500);
    }, true);

    if (typeof window.BroadcastChannel === 'function') {
        try {
            channel = new window.BroadcastChannel(channelName);
            channel.onmessage = function (event) {
                var message = event && event.data ? event.data : {};
                if (message.sender === tabId) {
                    return;
                }
                if (message.type === 'start') {
                    applyRemoteState(message.state);
                } else if (message.type === 'finish') {
                    clearRemoteState(message.state && message.state.operationId);
                }
            };
        } catch (ignore) {
            channel = null;
        }
    }

    window.addEventListener('storage', function (event) {
        if (event.key !== storageKey) {
            return;
        }
        if (!event.newValue) {
            clearRemoteState();
            return;
        }
        try {
            applyRemoteState(JSON.parse(event.newValue));
        } catch (ignore) {}
    });

    window.setInterval(function () {
        var stored = readStoredState();
        if (remoteState && !isValidState(remoteState)) {
            clearRemoteState();
        }
        if (stored && stored.tabId !== tabId) {
            applyRemoteState(stored);
        } else if (!stored && remoteState) {
            clearRemoteState();
        }
        if (jobState && window.SMG_Queue && !window.SMG_Queue.isBulkMode && !window.SMG_Queue.isProcessing && !window.SMG_Queue.isPaused && !window.SMG_Queue.queue.length) {
            endJob(jobState.operationId);
        }
        if (jobState) {
            jobState.expiresAt = Date.now() + Math.max(30000, Number(config.stateTtl || 190000));
            activeState = jobState;
            writeState(jobState);
        } else if (activeState && !isValidState(activeState)) {
            finishLocal(activeState.operationId);
        } else if (activeState && (!stored || stored.operationId !== activeState.operationId)) {
            // Recover the localStorage fallback after a near-simultaneous tab race.
            writeState(activeState);
        }
    }, 2000);

    window.addEventListener('beforeunload', function () {
        if (activeState) {
            broadcast('finish', activeState);
        }
    });

    $(function () {
        var stored = readStoredState();
        if (stored && stored.tabId !== tabId) {
            applyRemoteState(stored);
        }
    });

    window.SMGAIOperations = {
        newId: uniqueId,
        isAiAction: isAiAction,
        getErrorData: extractError,
        getErrorMessage: getErrorMessage,
        formatMetadataQADiagnostics: formatMetadataQADiagnostics,
        cancel: cancel,
        beginJob: beginJob,
        endJob: endJob,
        getActiveOperation: function () { return activeState; },
        getRemoteOperation: function () { if (remoteState && !isValidState(remoteState)) clearRemoteState(); return remoteState; },
        finish: finishLocal,
        tabId: tabId
    };
}(jQuery, window, document));
