/* Welcome-only enhancements. No API call except an explicit connection test. */
(function () {
    'use strict';
    function init() {
        var root = document.querySelector('.smg-welcome');
        if (!root) return;
        var form = root.querySelector('.smg-key-form');
        if (form && typeof window.fetch === 'function' && typeof window.FormData === 'function') {
            var pending = false;
            form.addEventListener('submit', function (event) {
                event.preventDefault();
                if (pending) return;
                pending = true;
                var button = form.querySelector('button[type="submit"]');
                var key = form.querySelector('input[type="password"]');
                var feedback = form.querySelector('.smg-key-feedback');
                var state = form.querySelector('.smg-key-state');
                var navigation = root.querySelectorAll('.smg-welcome-actions button');
                button.disabled = true;
                navigation.forEach(function (item) { item.disabled = true; });
                feedback.hidden = false;
                feedback.className = 'smg-key-feedback';
                feedback.textContent = form.dataset.checking;
                window.fetch(form.dataset.ajaxUrl, { method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', body: new FormData(form) })
                    .then(function (response) { if (!response.ok) throw new Error('request'); return response.json(); })
                    .then(function (json) {
                        var result = json && json.success && json.data;
                        if (!result || typeof result.message !== 'string' || typeof result.key_label !== 'string' || ['valid','invalid','missing','unverified'].indexOf(result.key_status) < 0) throw new Error('response');
                        feedback.className = 'smg-key-feedback ' + ((result.code === 'connected' || result.code === 'connected_local') ? 'is-success' : 'is-error');
                        feedback.textContent = result.message;
                        state.textContent = result.key_label;
                        state.dataset.keyStatus = result.key_status;
                        key.placeholder = result.key_status === 'missing' ? key.dataset.emptyPlaceholder : '••••••••••••';
                        if ((result.code === 'connected' || result.code === 'connected_local')) key.value = '';
                    })
                    .catch(function () { feedback.className = 'smg-key-feedback is-error'; feedback.textContent = form.dataset.failed; })
                    .finally(function () { pending = false; button.disabled = false; navigation.forEach(function (item) { item.disabled = false; }); });
            });
        }
        var search = root.querySelector('#smg-help-search');
        if (search) {
            var questions = Array.from(root.querySelectorAll('.smg-help-questions details'));
            var empty = root.querySelector('.smg-help-empty');
            function normalize(text) { return text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^\p{L}\p{N}\s]/gu, ' ').trim(); }
            search.addEventListener('input', function () {
                var terms = normalize(search.value).split(/\s+/).filter(function (word) { return word.length >= 3; });
                var count = 0;
                questions.forEach(function (question) {
                    var content = normalize(question.textContent);
                    question.hidden = terms.length > 0 && !terms.some(function (word) { return content.indexOf(word) !== -1; });
                    if (!question.hidden) count++;
                });
                empty.hidden = count > 0;
            });
        }
        // WordPress can move admin notices after the first H1. Keep critical errors visible,
        // collect other existing notices without dismissing, deleting or hiding them globally.
        var drawer = root.querySelector('.smg-welcome-admin-notices');
        var list = root.querySelector('.smg-welcome-notice-list');
        var content = document.querySelector('#wpbody-content');
        if (drawer && list && content) {
            var notices = Array.from(content.querySelectorAll('.notice, .updated, .update-nag, .error'));
            notices.forEach(function (notice) {
                if (list.contains(notice) || notice.closest('.notice, .updated, .update-nag, .error') !== notice) return;
                if (notice.classList.contains('notice-error') || notice.classList.contains('error') || notice.getAttribute('role') === 'alert') return;
                if (root.contains(notice) && !notice.closest('.smg-welcome-hero')) return;
                // Only move top-level notices, or notices that WordPress inserted next to our heading.
                if (notice.parentElement !== content && !notice.closest('.smg-welcome-hero')) return;
                notice.classList.add('inline');
                list.appendChild(notice);
            });
            drawer.hidden = list.children.length === 0;
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
}());
