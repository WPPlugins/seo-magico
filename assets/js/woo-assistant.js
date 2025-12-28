
/**
 * SEO Magic — Woo inline AI actions (PROD)
 * Listeners para: Título, Descripción larga, Descripción corta, Etiquetas.
 * Requiere: smgWooL10n (ajaxUrl, nonce). Encolado en enqueue.php dentro de la pantalla 'product'.
 */
(function($){
  'use strict';

  function setEditorContent(id, val){
    if (typeof tinymce !== 'undefined' && tinymce.get(id)) {
      tinymce.get(id).setContent(val || '');
    } else { $('#'+id).val(val || ''); }
  }

  function getEditorContent(id){
    if (typeof tinymce !== 'undefined' && tinymce.get(id)) {
      return tinymce.get(id).getContent({ format:'html' }) || '';
    }
    return $('#'+id).val() || '';
  }

  function post(action, data){
    var payload = $.extend({ action: action, nonce: (window.smgWooL10n && smgWooInline.nonce) }, data || {});
    return $.post((window.smgWooL10n && smgWooL10n.ajaxUrl) || (typeof ajaxurl!=='undefined'?ajaxurl:''), payload);
  }

  function disable(btn){ return $(btn).prop('disabled', true).addClass('is-busy'); }
  function enable(btn){  return $(btn).prop('disabled', false).removeClass('is-busy'); }

  $(function(){

    // ====== TÍTULO ======
    $(document).on('click', '#smg-ai-title', function(){
      var $b = disable(this);
      post('smg_woo_generate_title', {
        product_id: $('#post_ID').val(),
        current_title: $('#title').val() || ''
      })
      .done(function(res){
        if(res && res.success && res.data){
          var best = res.data.best || res.data.title || '';
          if (best) $('#title').val(best).trigger('input');
        } else if (res && res.data && res.data.message) {
          console.error('[SMG WOO] Title:', res.data.message);
        }
      })
      .fail(function(){ console.error('[SMG WOO] Title: AJAX fail'); })
      .always(function(){ enable($b); });
    });

    // ====== DESCRIPCIÓN LARGA ======
    $(document).on('click', '#smg-ai-desc', function(){
      var $b = disable(this);
      post('smg_woo_generate_description', {
        product_id: $('#post_ID').val(),
        context_html: getEditorContent('content')
      })
      .done(function(res){
        if(res && res.success && res.data){
          setEditorContent('content', res.data.description || '');
        } else if (res && res.data && res.data.message) {
          console.error('[SMG WOO] Desc:', res.data.message);
        }
      })
      .fail(function(){ console.error('[SMG WOO] Desc: AJAX fail'); })
      .always(function(){ enable($b); });
    });

    // ====== DESCRIPCIÓN CORTA ======
    $(document).on('click', '#smg-ai-short', function(){
      var $b = disable(this);
      post('smg_woo_generate_short_desc', {
        product_id: $('#post_ID').val(),
        context_html: getEditorContent('excerpt')
      })
      .done(function(res){
        if(res && res.success && res.data){
          setEditorContent('excerpt', res.data.short_description || '');
        } else if (res && res.data && res.data.message) {
          console.error('[SMG WOO] Short:', res.data.message);
        }
      })
      .fail(function(){ console.error('[SMG WOO] Short: AJAX fail'); })
      .always(function(){ enable($b); });
    });

    // ====== ETIQUETAS ======
    $(document).on('click', '#smg-ai-tags', function(){
      var $b = disable(this);
      post('smg_woo_suggest_tags', {
        product_id: $('#post_ID').val()
      })
      .done(function(res){
        if (res && res.success && res.data) {
          var tags = res.data.tags || [];
          if (tags.length) {
            var $input = $('.tagsdiv-product_tag input.newtag');
            $input.val(tags.join(', ')).trigger('change');
            $('.tagadd', $input.closest('.tagsdiv')).trigger('click');
          }
        } else if (res && res.data && res.data.message) {
          console.error('[SMG WOO] Tags:', res.data.message);
        }
      })
      .fail(function(){ console.error('[SMG WOO] Tags: AJAX fail'); })
      .always(function(){ enable($b); });
    });

    console.log('[SMG WOO] woo-assistant.js (prod) listo');
  });
})(jQuery);
