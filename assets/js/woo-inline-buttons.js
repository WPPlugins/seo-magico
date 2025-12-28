(function($){
  'use strict';

  // El bloque <style> que estaba aquí fue movido a un archivo .css
function notify(msg, type){
    // DEBUG: Ver si la función de notificar es llamada
    console.log('[SMG WOO DEBUG] notify() called with:', msg, type);
    
    // --- INICIO DE LA MODIFICACIÓN ---
    // Revisar si la función global de notificaciones existe
    if (typeof window.smgShowNotification === 'function') {
      // Si existe, usarla (como hicimos en Paso 1)
      window.smgShowNotification(msg, type || 'info');
    } else {
      // Si NO existe (el error de tu captura), usar la consola como fallback
      if (type === 'error') {
        console.error('[SMG WOO DEBUG] smgShowNotification no existe! Fallback (error):', msg);
        alert('Error: ' + msg); // Un alert solo para errores graves
      } else if (type === 'warn') {
         console.warn('[SMG WOO DEBUG] smgShowNotification no existe! Fallback (warn):', msg);
      } else {
         console.log('[SMG WOO DEBUG] smgShowNotification no existe! Fallback (success/info):', msg);
      }
    }
    // --- FIN DE LA MODIFICACIÓN ---
  }
  // (El resto de tus funciones auxiliares: addBtn, setEditorContent, etc., van aquí)
  // ... (copiadas de tu archivo original) ...

  function addBtn($where, label, id){
    var $btn = $('<button>', {
      id: id,
      type: 'button',
      class: 'smg-ai-btn',
      title: label
    }).html('<svg viewBox="0 0 24 24"><path d="M5 19 19 5m-7 0 2-2m2 6 2-2m-6 2 2 2m-6 2 2 2"/></svg>');
    $where.append($btn);
    return $btn;
  }

  function setEditorContent(id, val){
    if (typeof tinymce !== 'undefined' && tinymce.get(id)) {
      tinymce.get(id).setContent(val || '');
    } else {
      $('#'+id).val(val || '');
    }
  }

  function getEditorContent(id){
    if (typeof tinymce !== 'undefined' && tinymce.get(id)) {
      return tinymce.get(id).getContent({format:'html'}) || '';
    }
    return $('#'+id).val() || '';
  }

  function post(action, data){
    var ajaxUrl = (window.smgWooInline && smgWooInline.ajaxUrl) || window.ajaxurl;
    var nonce   = (window.smgWooInline && smgWooInline.nonce) || '';
    
    // DEBUG: Ver qué estamos enviando
    console.log('DEBUG: Sending AJAX request...', {
        action: action,
        url: ajaxUrl
    });
    
    return $.post(ajaxUrl, $.extend({action:action, nonce:nonce}, data || {}));
  }

  // (Función addTagsButton copiada de tu archivo original)
  function addTagsButton() {
    var $box =
      $('#tagsdiv-product_tag').length ? $('#tagsdiv-product_tag') :
      $('.tagsdiv.product_tag').length ? $('.tagsdiv.product_tag') :
      null;

    if (!$box || !$box.length) return false;
    if ($box.find('#smg-ai-tags').length) return true;

    var $input = $('#new-tag-product_tag');
    if (!$input.length) {
      $input = $box.find('input.newtag, input[type="text"]').first();
    }
    if (!$input.length) return false;

    var label = (window.smgWooInline && smgWooInline.i18n && smgWooInline.i18n.genTags) || 'AI Tags';
    var $btn  = $('<button>', {
      id: 'smg-ai-tags',
      type: 'button',
      class: 'smg-ai-btn',
      title: label
    }).html('<svg viewBox="0 0 24 24"><path d="M5 19 19 5m-7 0 2-2m2 6 2-2m-6 2 2 2m-6 2 2 2"/></svg>');

    $input.after($btn);
    return true;
  }
  // ... (Fin de funciones auxiliares) ...


  $(function(){

    // DEBUG: Confirmar que el script se inicializa
    console.log('[SMG WOO DEBUG] woo-inline-buttons.js inicializado.');

    if (!window.smgWooInline) {
      // DEBUG: Error grave
      console.error('[SMG WOO DEBUG] ERROR: El objeto `smgWooInline` (de wp_localize_script) no existe.');
      return;
    }
    
    console.log('[SMG WOO DEBUG] Objeto smgWooInline cargado:', window.smgWooInline);

    /* ====== TÍTULO ====== */
    var $titleWrap = $('#titlewrap');
    if ($titleWrap.length) {
      addBtn(
        $titleWrap,
        (smgWooInline.i18n && smgWooInline.i18n.genTitle) || 'AI Title',
        'smg-ai-title'
      );
    }

    /* ====== DESCRIPCIÓN LARGA ====== */
    var $contentTabs = $('#wp-content-wrap .wp-editor-tabs');
    if ($contentTabs.length) {
      addBtn(
        $contentTabs,
        (smgWooInline.i1en && smgWooInline.i18n.genDesc) || 'AI Description',
        'smg-ai-desc'
      );
    }

    /* ====== DESCRIPCIÓN CORTA ====== */
    var $excerptTabs = $('#wp-excerpt-wrap .wp-editor-tabs');
    if ($excerptTabs.length) {
      addBtn(
        $excerptTabs,
        (smgWooInline.i18n && smgWooInline.i18n.genShort) || 'AI Short Description',
        'smg-ai-short'
      );
    }

    /* ====== TAGS ====== */
    if (!addTagsButton()) {
      var tries = 0;
      var iv = setInterval(function(){
        tries++;
        if (addTagsButton() || tries > 20) clearInterval(iv);
      }, 500);
    }

    /* ====== CLICKS ====== */

    // Título
    $(document).on('click', '#smg-ai-title', function(){
      console.log('[SMG WOO DEBUG] Clic en #smg-ai-title'); // DEBUG
      var $btn = $(this).addClass('is-loading').prop('disabled', true);
      
      var postData = {
        product_id: $('#post_ID').val(),
        current_title: $('#title').val() || ''
      };
      console.log('[SMG WOO DEBUG] Enviando datos para Título:', postData); // DEBUG

      post('smg_woo_generate_title', postData)
      .done(function(res){
        console.log('[SMG WOO DEBUG] Respuesta (done) para Título:', res); // DEBUG
        if (res && res.success && res.data) {
          var t = res.data.best || res.data.title || '';
          if (t) {
            $('#title').val(t).trigger('input');
            notify('Aplicado', 'success');
          } else {
            notify('No vino título', 'error');
          }
        } else {
          notify('Error en respuesta (done)', 'error');
        }
      })
      .fail(function(xhr, textStatus, errorThrown){
        // ESTE ES EL DEBUG MÁS IMPORTANTE
        console.error('[SMG WOO DEBUG] AJAX .fail() para Título:', {
            status: textStatus,
            error: errorThrown,
            response: xhr.responseText 
        });
        notify('Error de AJAX', 'error');
      })
      .always(function(){ $btn.removeClass('is-loading').prop('disabled', false); });
    });

    // Descripción larga
    $(document).on('click', '#smg-ai-desc', function(){
      console.log('[SMG WOO DEBUG] Clic en #smg-ai-desc'); // DEBUG
      var $btn = $(this).addClass('is-loading').prop('disabled', true);
      post('smg_woo_generate_description', {
        product_id: $('#post_ID').val(),
        context_html: getEditorContent('content')
      })
      .done(function(res){
        console.log('[SMG WOO DEBUG] Respuesta (done) para Desc:', res); // DEBUG
        if (res && res.success && res.data) {
          setEditorContent('content', res.data.description || '');
          notify('Aplicado', 'success');
        } else {
          notify('Error en respuesta (done)', 'error');
        }
      })
      .fail(function(xhr, textStatus, errorThrown){
        console.error('[SMG WOO DEBUG] AJAX .fail() para Desc:', {
            status: textStatus,
            error: errorThrown,
            response: xhr.responseText 
        });
        notify('Error de AJAX', 'error');
      })
      .always(function(){ $btn.removeClass('is-loading').prop('disabled', false); });
    });

    // Descripción corta
    $(document).on('click', '#smg-ai-short', function(){
      console.log('[SMG WOO DEBUG] Clic en #smg-ai-short'); // DEBUG
      var $btn = $(this).addClass('is-loading').prop('disabled', true);
      post('smg_woo_generate_short_desc', {
        product_id: $('#post_ID').val(),
        context_html: getEditorContent('excerpt')
      })
      .done(function(res){
        console.log('[SMG WOO DEBUG] Respuesta (done) para ShortDesc:', res); // DEBUG
        if (res && res.success && res.data) {
          setEditorContent('excerpt', res.data.short_description || '');
          notify('Aplicado', 'success');
        } else {
          notify('Error en respuesta (done)', 'error');
        }
      })
      .fail(function(xhr, textStatus, errorThrown){
        console.error('[SMG WOO DEBUG] AJAX .fail() para ShortDesc:', {
            status: textStatus,
            error: errorThrown,
            response: xhr.responseText 
        });
        notify('Error de AJAX', 'error');
      })
      .always(function(){ $btn.removeClass('is-loading').prop('disabled', false); });
    });

    // Tags
    $(document).on('click', '#smg-ai-tags', function(){
      console.log('[SMG WOO DEBUG] Clic en #smg-ai-tags'); // DEBUG
      var $btn = $(this).addClass('is-loading').prop('disabled', true);
      post('smg_woo_suggest_tags', {
        product_id: $('#post_ID').val()
      })
      .done(function(res){
        console.log('[SMG WOO DEBUG] Respuesta (done) para Tags:', res); // DEBUG
        if (res && res.success && res.data) {
          var raw = res.data.tags || '';
          var list = Array.isArray(raw)
            ? raw
            : (typeof raw === 'string'
                ? raw.split(',').map(function(x){return x.trim();}).filter(Boolean)
                : []);

          if (list.length) {
            var $input = $('#new-tag-product_tag');
            $input.val(list.join(', '));
            var $add = $input.closest('.tagsdiv').find('.tagadd');
            if ($add.length) $add.trigger('click');
            notify('Aplicado', 'success');
          } else {
            notify('No se generaron etiquetas', 'error');
          }
        } else {
          notify('Error en respuesta (done)', 'error');
        }
      })
      .fail(function(xhr, textStatus, errorThrown){
        console.error('[SMG WOO DEBUG] AJAX .fail() para Tags:', {
            status: textStatus,
            error: errorThrown,
            response: xhr.responseText 
        });
        notify('Error de AJAX', 'error');
      })
      .always(function(){ $btn.removeClass('is-loading').prop('disabled', false); });
    });

  });

})(jQuery);