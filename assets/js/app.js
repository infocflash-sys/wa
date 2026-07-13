/**
 * ---------------------------------------------------------------------------
 * APP - Lógica principal de la aplicación
 * ---------------------------------------------------------------------------
 * 
 * @package ComunicacionWA
 * @version 1.0.0
 */

(function() {
    'use strict';

    // ---- SIDEBAR TOGGLE ----
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sidebar');

    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function() {
            sidebar.classList.toggle('open');
        });

        // Cerrar sidebar al hacer clic fuera en mobile
        document.addEventListener('click', function(e) {
            if (window.innerWidth <= 768 && 
                !sidebar.contains(e.target) && 
                !sidebarToggle.contains(e.target)) {
                sidebar.classList.remove('open');
            }
        });
    }

    // ---- USER MENU DROPDOWN ----
    const userMenuBtn = document.getElementById('userMenuBtn');
    const userDropdown = document.getElementById('userDropdown');

    if (userMenuBtn && userDropdown) {
        userMenuBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            userDropdown.classList.toggle('open');
        });

        document.addEventListener('click', function() {
            userDropdown.classList.remove('open');
        });
    }

    // ---- CARGAR DATOS DEL USUARIO ----
    async function cargarUsuario() {
        try {
            const res = await fetch('api/auth.php?action=check');
            const json = await res.json();
            if (json.success && json.data) {
                const u = json.data;
                document.getElementById('userName').textContent = u.nombre || 'Usuario';
                document.getElementById('userAvatar').textContent = (u.nombre || 'U')[0];
                document.getElementById('dropdownUserName').textContent = u.nombre || 'Usuario';
                document.getElementById('dropdownUserEmail').textContent = u.email || '';
            }
        } catch(e) { console.error('Error cargar usuario:', e); }
    }

    // ---- CERRAR SESIÓN ----
    window.cerrarSesion = async function() {
        try {
            await fetch('api/auth.php?action=logout');
            window.location.href = 'login.php';
        } catch(e) {
            window.location.href = 'login.php';
        }
    };

    // ---- INICIALIZAR ----
    document.addEventListener('DOMContentLoaded', function() {
        cargarUsuario();
    });

})();