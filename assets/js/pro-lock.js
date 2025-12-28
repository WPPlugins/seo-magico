document.addEventListener('DOMContentLoaded', function() {
    
    // Función maestra de bloqueo
    function blockProFeature(e) {
        // Buscamos si el clic ocurrió dentro de uno de nuestros elementos PRO
        // AÑADIDO: .smg-ai-btn (Las varitas mágicas)
        var target = e.target.closest('.smg-woo-button, .smg-ai-btn, #smg-woo-assistant-wrapper button');
        
        if (target) {
            // 1. MATAR EL EVENTO: Que nadie más se entere del clic
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            
            // 2. ALERTA DE VENTA
            // Usamos las variables que pasamos desde PHP
            if (confirm(smg_lock_vars.alert_message)) {
                window.open(smg_lock_vars.license_url, '_blank');
            }
            return false;
        }
    }

    // FASE DE CAPTURA (true):
    // Esto es lo más importante. Intercepta el clic bajando desde "window" hacia el botón,
    // ANTES de que llegue al botón y dispare el AJAX original.
    window.addEventListener('click', blockProFeature, true);
});