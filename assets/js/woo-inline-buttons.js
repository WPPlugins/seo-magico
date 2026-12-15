(function($){
  'use strict';

  function getI18n(key, fallback){
    return (window.smgWooInline && smgWooInline.i18n && smgWooInline.i18n[key]) || fallback;
  }

  function notify(msg, type){
    if (typeof window.smgShowNotification === 'function') {
      window.smgShowNotification(msg, type || 'info');
      return;
    }

    if (type === 'error') {
      window.alert(msg);
    }
  }

  function createBtn(label, id, extraClass){
    return $('<button>', {
      id: id,
      type: 'button',
      class: 'smg-ai-btn' + (extraClass ? ' ' + extraClass : ''),
      title: label,
      'aria-label': label
    }).html('<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5m-7 0 2-2m2 6 2-2m-6 2 2 2m-6 2 2 2"/></svg>');
  }

  function addBtn($where, label, id){
    if ($('#' + id).length) return $('#' + id);

    var $btn = createBtn(label, id, '');
    $where.append($btn);
    return $btn;
  }

  function addEditorBtn($tabs, label, id){
    if ($('#' + id).length) return $('#' + id);
    if (!$tabs || !$tabs.length) return $();

    var $btn = createBtn(label, id, 'smg-ai-editor-btn');

    // Keep the AI action inside the editor toolbar but outside the Visual/Code
    // tabs container. Appending it to .wp-editor-tabs makes the round button
    // overflow and get clipped on WooCommerce product editors.
    $tabs.after($btn);
    return $btn;
  }

  function setEditorContent(id, val){
    if (typeof tinymce !== 'undefined' && tinymce.get(id) && !tinymce.get(id).isHidden()) {
      tinymce.get(id).setContent(val || '');
    } else {
      $('#' + id).val(val || '').trigger('input').trigger('change');
    }
  }

  function getEditorContent(id){
    if (typeof tinymce !== 'undefined' && tinymce.get(id) && !tinymce.get(id).isHidden()) {
      return tinymce.get(id).getContent({format: 'html'}) || '';
    }
    return $('#' + id).val() || '';
  }

  function collectProductContext(){
    return {
      product_id: $('#post_ID').val(),
      current_title: $('#title').val() || '',
      current_sku: $('#_sku').val() || '',
      regular_price: $('#_regular_price').val() || '',
      sale_price: $('#_sale_price').val() || '',
      current_long_description: getEditorContent('content'),
      current_short_description: getEditorContent('excerpt')
    };
  }

  function post(action, data){
    var ajaxUrl = (window.smgWooInline && smgWooInline.ajaxUrl) || window.ajaxurl;
    var nonce = (window.smgWooInline && smgWooInline.nonce) || '';
    return $.post(ajaxUrl, $.extend({action: action, nonce: nonce}, data || {}));
  }

  function getErrorMessage(res, fallback){
    if (window.SMGAIOperations && typeof window.SMGAIOperations.getErrorMessage === 'function') {
      return window.SMGAIOperations.getErrorMessage(res, null, fallback || getI18n('apiError', 'API Error'));
    }
    if (res && res.data && res.data.message) return res.data.message;
    if (res && res.responseJSON && res.responseJSON.data && res.responseJSON.data.message) return res.responseJSON.data.message;
    return fallback || getI18n('apiError', 'API Error');
  }

  function addTagsButton(){
    var $box = $('#tagsdiv-product_tag').length ? $('#tagsdiv-product_tag') : ($('.tagsdiv.product_tag').length ? $('.tagsdiv.product_tag') : null);
    if (!$box || !$box.length) return false;
    if ($box.find('#smg-ai-tags').length) return true;

    var $input = $('#new-tag-product_tag');
    if (!$input.length) {
      $input = $box.find('input.newtag, input[type="text"]').first();
    }
    if (!$input.length) return false;

    var label = getI18n('genTags', 'AI Tags');
    var $btn = $('<button>', {
      id: 'smg-ai-tags',
      type: 'button',
      class: 'smg-ai-btn',
      title: label,
      'aria-label': label
    }).html('<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5m-7 0 2-2m2 6 2-2m-6 2 2 2m-6 2 2 2"/></svg>');

    $input.after($btn);
    return true;
  }

  function setLoading($btn, loading){
    $btn.toggleClass('is-loading', !!loading).prop('disabled', !!loading);
  }

  function clearInlineError($btn){
    if (!$btn || !$btn.length) return;
    $('[data-smg-ai-error-for="' + $btn.attr('id') + '"]').remove();
  }

  function showInlineError($btn, message){
    if (!$btn || !$btn.length) return;
    clearInlineError($btn);
    $('<div>', {
      class: 'notice notice-error inline smg-ai-inline-error',
      'data-smg-ai-error-for': $btn.attr('id')
    }).append($('<p>').text(message || getI18n('apiError', 'API Error'))).insertAfter($btn);
  }

  function reportActionError($btn, response, fallback){
    var message = getErrorMessage(response, fallback || getI18n('apiError', 'API Error'));
    showInlineError($btn, message);
    notify(message, 'error');
  }

  $(function(){
    if (!window.smgWooInline) return;

    var $titleWrap = $('#titlewrap');
    if ($titleWrap.length) {
      addBtn($titleWrap, getI18n('genTitle', 'AI Title'), 'smg-ai-title');
    }

    var $contentTabs = $('#wp-content-wrap .wp-editor-tabs').first();
    if ($contentTabs.length) {
      addEditorBtn($contentTabs, getI18n('genDesc', 'AI Long Description'), 'smg-ai-desc');
    }

    var $excerptTabs = $('#wp-excerpt-wrap .wp-editor-tabs').first();
    if ($excerptTabs.length) {
      addEditorBtn($excerptTabs, getI18n('genShort', 'AI Short Description'), 'smg-ai-short');
    }

    if (!addTagsButton()) {
      var tries = 0;
      var iv = setInterval(function(){
        tries++;
        if (addTagsButton() || tries > 20) clearInterval(iv);
      }, 500);
    }

    $(document).on('click', '#smg-ai-title', function(){
      var $btn = $(this);
      clearInlineError($btn);
      setLoading($btn, true);

      post('smg_woo_generate_title', collectProductContext())
        .done(function(res){
          if (res && res.success && res.data) {
            var title = res.data.best || res.data.title || '';
            if (title) {
              $('#title').val(title).trigger('input').trigger('change');
              notify(getI18n('applied', 'Applied'), 'success');
              return;
            }
            reportActionError($btn, null, getI18n('noTitle', 'No title returned'));
            return;
          }
          reportActionError($btn, res);
        })
        .fail(function(xhr){ reportActionError($btn, xhr, getI18n('ajaxError', 'AJAX Communication Error')); })
        .always(function(){ setLoading($btn, false); });
    });

    $(document).on('click', '#smg-ai-desc', function(){
      var $btn = $(this);
      clearInlineError($btn);
      setLoading($btn, true);

      post('smg_woo_generate_description', collectProductContext())
        .done(function(res){
          if (res && res.success && res.data) {
            setEditorContent('content', res.data.description || '');
            notify(getI18n('applied', 'Applied'), 'success');
            return;
          }
          reportActionError($btn, res);
        })
        .fail(function(xhr){ reportActionError($btn, xhr, getI18n('ajaxError', 'AJAX Communication Error')); })
        .always(function(){ setLoading($btn, false); });
    });

    $(document).on('click', '#smg-ai-short', function(){
      var $btn = $(this);
      clearInlineError($btn);
      setLoading($btn, true);

      post('smg_woo_generate_short_desc', collectProductContext())
        .done(function(res){
          if (res && res.success && res.data) {
            setEditorContent('excerpt', res.data.short_description || '');
            notify(getI18n('applied', 'Applied'), 'success');
            return;
          }
          reportActionError($btn, res);
        })
        .fail(function(xhr){ reportActionError($btn, xhr, getI18n('ajaxError', 'AJAX Communication Error')); })
        .always(function(){ setLoading($btn, false); });
    });

    $(document).on('click', '#smg-ai-tags', function(){
      var $btn = $(this);
      clearInlineError($btn);
      setLoading($btn, true);

      post('smg_woo_suggest_tags', collectProductContext())
        .done(function(res){
          if (res && res.success && res.data) {
            var raw = res.data.tags || '';
            var list = Array.isArray(raw) ? raw : (typeof raw === 'string' ? raw.split(',').map(function(x){ return x.trim(); }).filter(Boolean) : []);

            if (list.length) {
              var $input = $('#new-tag-product_tag');
              $input.val(list.join(', '));
              var $add = $input.closest('.tagsdiv').find('.tagadd');
              if ($add.length) $add.trigger('click');
              notify(getI18n('applied', 'Applied'), 'success');
              return;
            }
            reportActionError($btn, null, getI18n('noTags', 'No tags were generated'));
            return;
          }
          reportActionError($btn, res);
        })
        .fail(function(xhr){ reportActionError($btn, xhr, getI18n('ajaxError', 'AJAX Communication Error')); })
        .always(function(){ setLoading($btn, false); });
    });
  });
})(jQuery);
