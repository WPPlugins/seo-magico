jQuery(function ($) {
	'use strict';

	const cfg = window.smgDeactivationFeedback || {};
	if (!cfg.ajaxUrl || !cfg.pluginBasename) {
		return;
	}

	const $pluginRow = $('tr[data-plugin="' + cfg.pluginBasename + '"]');
	if (!$pluginRow.length) {
		return;
	}

	const $deactivateLink = $pluginRow.find('.deactivate a');
	if (!$deactivateLink.length) {
		return;
	}

	let deactivateHref = $deactivateLink.attr('href');

	const $modal = $('#smg-deactivation-modal');
	if (!$modal.length) {
		return;
	}

	const $overlay = $modal.find('.smg-deact-overlay');
	const $dialog = $modal.find('.smg-deact-dialog');
	const $details = $('#smg-deact-details');
	const $submit = $('#smg-deact-submit');
	const $skip = $('#smg-deact-skip');
	const $error = $('#smg-deact-error');
	const $reasons = $modal.find('input[name="smg_deact_reason"]');

	function openModal() {
		$modal.show();
		// reset
		$modal.find('input[name="smg_deact_reason"]').prop('checked', false);
		$details.val('').hide();
		$error.hide().text('');
		$submit.prop('disabled', true).text(cfg.i18n && cfg.i18n.submit ? cfg.i18n.submit : 'Submit & Deactivate');
		$dialog.attr('tabindex', '-1').focus();
	}

	function closeModal() {
		$modal.hide();
	}

	function proceedDeactivate() {
		window.location.href = deactivateHref;
	}

	$deactivateLink.on('click', function (e) {
		// allow bypass if another script wants it
		if ($(this).data('smg-bypass') === true) {
			return;
		}
		e.preventDefault();
		deactivateHref = $(this).attr('href');
		openModal();
	});

	$overlay.on('click', function () {
		closeModal();
	});

	$(document).on('keydown', function (e) {
		if (e.key === 'Escape' && $modal.is(':visible')) {
			closeModal();
		}
	});

	$skip.on('click', function (e) {
		e.preventDefault();
		proceedDeactivate();
	});

	function validate() {
		const reason = ($modal.find('input[name="smg_deact_reason"]:checked').val() || '').toString();
		if (!reason) {
			$submit.prop('disabled', true);
			return;
		}
		if (reason === 'other') {
			const details = ($details.val() || '').toString().trim();
			$submit.prop('disabled', details.length < 3);
			return;
		}
		$submit.prop('disabled', false);
	}

	$reasons.on('change', function () {
		const reason = ($modal.find('input[name="smg_deact_reason"]:checked').val() || '').toString();
		$error.hide().text('');
		if (reason === 'other') {
			$details.show().focus();
		} else {
			$details.hide();
		}
		validate();
	});

	$details.on('input', function () {
		validate();
	});

	$submit.on('click', function (e) {
		e.preventDefault();

		const reason = ($modal.find('input[name="smg_deact_reason"]:checked').val() || '').toString();
		const details = ($details.val() || '').toString();

		if (!reason) {
			$error.text((cfg.i18n && cfg.i18n.selectReason) ? cfg.i18n.selectReason : 'Please select a reason.').show();
			return;
		}
		if (reason === 'other' && details.trim().length < 3) {
			$error.text((cfg.i18n && cfg.i18n.shareReason) ? cfg.i18n.shareReason : 'Please share the reason.').show();
			$details.focus();
			return;
		}

		$submit.prop('disabled', true).text(cfg.i18n && cfg.i18n.sending ? cfg.i18n.sending : 'Sending...');

		$.post(cfg.ajaxUrl, {
			action: 'smg_submit_deactivation_feedback',
			nonce: cfg.nonce,
			reason: reason,
			details: details
		})
		.always(function () {
			proceedDeactivate();
		});
	});
});
