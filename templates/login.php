<?php
/**
 * ---------------------------------------------------------------------------
 * VISTA: LOGIN - Página de inicio de sesión
 * ---------------------------------------------------------------------------
 * 
 * Pantalla de autenticación con diseño moderno centrado.
 * Si ya hay sesión activa, redirige al dashboard.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

// Iniciar sesión para verificar si ya está autenticado
require_once dirname(__DIR__) . '/config/app.php';

// Auto-detección de sesión
if (session_status() === PHP_SESSION_NONE) {
    session_name('WA_SESSION');
    session_start();
}

// Si ya está autenticado, redirigir al dashboard
if (isset($_SESSION['autenticado']) && $_SESSION['autenticado'] === true) {
    header('Location: ' . BASE_URL . 'index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> - Iniciar Sesión</title>
    <style>
        /* ===== VARIABLES ===== */
        :root {
            --primary: #1a73e8;
            --primary-hover: #1557b0;
            --primary-light: #e8f0fe;
            --bg: #f0f2f5;
            --card-bg: #ffffff;
            --text: #1a1a2e;
            --text-secondary: #6b7280;
            --border: #e5e7eb;
            --error: #dc3545;
            --error-bg: #fef2f2;
            --success: #10b981;
            --success-bg: #f0fdf4;
            --shadow: 0 20px 60px rgba(0,0,0,0.1), 0 4px 12px rgba(0,0,0,0.05);
            --radius: 16px;
            --gradient: linear-gradient(135deg, #1a73e8 0%, #764ba2 100%);
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0f172a;
                --card-bg: #1e293b;
                --text: #f1f5f9;
                --text-secondary: #94a3b8;
                --border: #334155;
                --primary-light: #1e3a5f;
                --error-bg: #3b1a1a;
                --success-bg: #1a3b2a;
                --shadow: 0 20px 60px rgba(0,0,0,0.4);
            }
        }

        /* ===== RESET ===== */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }

        /* Fondo decorativo */
        body::before {
            content: '';
            position: fixed;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: var(--gradient);
            opacity: 0.08;
            z-index: 0;
            animation: gradientMove 15s ease infinite;
        }

        @keyframes gradientMove {
            0%, 100% { transform: translate(0, 0) rotate(0deg); }
            33% { transform: translate(5%, 5%) rotate(2deg); }
            66% { transform: translate(-5%, -5%) rotate(-2deg); }
        }

        /* ===== CARD ===== */
        .login-card {
            background: var(--card-bg);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 48px 40px 40px;
            width: 100%;
            max-width: 420px;
            position: relative;
            z-index: 1;
            animation: slideUp 0.6s ease-out;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .login-header {
            text-align: center;
            margin-bottom: 36px;
        }

        .login-icon {
            font-size: 56px;
            display: block;
            margin-bottom: 12px;
            animation: bounceIn 1s ease;
        }

        @keyframes bounceIn {
            0% { transform: scale(0); }
            50% { transform: scale(1.2); }
            70% { transform: scale(0.9); }
            100% { transform: scale(1); }
        }

        .login-title {
            font-size: 22px;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .login-subtitle {
            color: var(--text-secondary);
            font-size: 14px;
            margin-top: 6px;
        }

        /* ===== FORM ===== */
        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid var(--border);
            border-radius: 10px;
            font-size: 15px;
            background: var(--card-bg);
            color: var(--text);
            transition: all 0.2s;
            outline: none;
        }

        .form-input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
        }

        .form-input::placeholder { color: var(--text-secondary); opacity: 0.6; }

        /* ===== BUTTON ===== */
        .btn-login {
            width: 100%;
            padding: 14px;
            background: var(--gradient);
            color: #fff;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
            overflow: hidden;
        }

        .btn-login:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(26,115,232,0.3); }
        .btn-login:active { transform: translateY(0); }
        .btn-login:disabled { opacity: 0.7; cursor: not-allowed; transform: none; }

        /* ===== SPINNER ===== */
        .spinner {
            display: none;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
            margin: 0 auto;
        }

        @keyframes spin { to { transform: rotate(360deg); } }

        .btn-login.loading .btn-text { display: none; }
        .btn-login.loading .spinner { display: block; }

        /* ===== MESSAGES ===== */
        .message {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 14px;
            margin-bottom: 16px;
            display: none;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .message.error { background: var(--error-bg); color: var(--error); border: 1px solid var(--error); display: block; }
        .message.success { background: var(--success-bg); color: var(--success); border: 1px solid var(--success); display: block; }

        /* ===== FOOTER ===== */
        .login-footer {
            text-align: center;
            margin-top: 24px;
            color: var(--text-secondary);
            font-size: 12px;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 480px) {
            .login-card { padding: 32px 24px; }
            .login-icon { font-size: 44px; }
            .login-title { font-size: 19px; }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-header">
            <span class="login-icon">💬</span>
            <h1 class="login-title"><?= APP_NAME ?></h1>
            <p class="login-subtitle">Inicia sesión para gestionar tus comunicaciones</p>
        </div>

        <div id="messageContainer"></div>

        <form id="loginForm" autocomplete="off">
            <div class="form-group">
                <label for="email">Correo electrónico</label>
                <input type="email" id="email" name="email" class="form-input" 
                       placeholder="usuario@ejemplo.com" required autocomplete="email" autofocus>
            </div>
            <div class="form-group">
                <label for="password">Contraseña</label>
                <input type="password" id="password" name="password" class="form-input" 
                       placeholder="••••••••" required autocomplete="current-password" minlength="3">
            </div>

            <button type="submit" class="btn-login" id="loginBtn">
                <span class="btn-text">Iniciar Sesión</span>
                <div class="spinner"></div>
            </button>
        </form>

        <div class="login-footer">
            <?= APP_NAME ?> v<?= APP_VERSION ?>
        </div>
    </div>

    <script>
    (function() {
        'use strict';

        const form = document.getElementById('loginForm');
        const btn = document.getElementById('loginBtn');
        const msgContainer = document.getElementById('messageContainer');

        /**
         * Muestra un mensaje en el contenedor
         */
        function mostrarMensaje(tipo, texto) {
            msgContainer.innerHTML = `<div class="message ${tipo}">${texto}</div>`;
        }

        /**
         * Limpia los mensajes
         */
        function limpiarMensajes() {
            msgContainer.innerHTML = '';
        }

        /**
         * Maneja el envío del formulario
         */
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            limpiarMensajes();

            const email = document.getElementById('email').value.trim();
            const password = document.getElementById('password').value;

            // Validación básica
            if (!email) {
                mostrarMensaje('error', 'Ingresa tu correo electrónico.');
                return;
            }
            if (!password || password.length < 3) {
                mostrarMensaje('error', 'Ingresa tu contraseña.');
                return;
            }

            // Mostrar carga
            btn.classList.add('loading');
            btn.disabled = true;

            try {
                const formData = new FormData();
                formData.append('email', email);
                formData.append('password', password);

                const response = await fetch('api/auth.php?action=login', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    mostrarMensaje('success', 'Inicio de sesión exitoso. Redirigiendo...');
                    setTimeout(() => {
                        window.location.href = 'index.php';
                    }, 800);
                } else {
                    mostrarMensaje('error', data.error || 'Credenciales inválidas.');
                    btn.classList.remove('loading');
                    btn.disabled = false;
                }
            } catch (error) {
                mostrarMensaje('error', 'Error de conexión. Intenta nuevamente.');
                btn.classList.remove('loading');
                btn.disabled = false;
            }
        });
    })();
    </script>
</body>
</html>