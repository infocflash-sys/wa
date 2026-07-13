/**
 * ---------------------------------------------------------------------------
 * THEME - Cambio de tema claro/oscuro
 * ---------------------------------------------------------------------------
 * 
 * @package ComunicacionWA
 * @version 1.0.0
 */

(function() {
    'use strict';

    const html = document.documentElement;
    const toggle = document.getElementById('themeToggle');

    /**
     * Aplica el tema y lo guarda en cookie
     */
    function setTema(tema) {
        html.setAttribute('data-tema', tema);
        document.cookie = 'wa_tema=' + tema + '; path=/; max-age=' + (365 * 86400);
    }

    /**
     * Obtiene el tema actual
     */
    function getTema() {
        // 1. Cookie
        const match = document.cookie.match(/(?:^|;\s*)wa_tema=([^;]*)/);
        if (match) return match[1];
        // 2. Preferencia del sistema
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            return 'oscuro';
        }
        return 'claro';
    }

    // Inicializar tema
    setTema(getTema());

    // Toggle manual
    if (toggle) {
        toggle.addEventListener('click', function() {
            const actual = html.getAttribute('data-tema');
            setTema(actual === 'oscuro' ? 'claro' : 'oscuro');
        });
    }

    // Escuchar cambios del sistema
    if (window.matchMedia) {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function(e) {
            // Solo cambiar si no hay cookie manual
            if (!document.cookie.includes('wa_tema=')) {
                setTema(e.matches ? 'oscuro' : 'claro');
            }
        });
    }
})();