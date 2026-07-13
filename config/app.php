<?php
/**
 * ---------------------------------------------------------------------------
 * CONFIGURACIÓN GENERAL DE LA APLICACIÓN
 * ---------------------------------------------------------------------------
 * 
 * Parámetros globales de la aplicación Comunicación WA Grupo Flash.
 * 
 * @package ComunicacionWA
 * @version 1.0.0
 */

if (!defined('WA_ACCESS')) {
    header('HTTP/1.0 403 Forbidden');
    exit('Acceso denegado');
}

// ---------------------------------------------------------------------------
// INFORMACIÓN DE LA APLICACIÓN
// ---------------------------------------------------------------------------
define('APP_NAME', 'Comunicación WA Grupo Flash');
define('APP_VERSION', '1.0.0');
define('APP_DESCRIPTION', 'Plataforma de gestión de envíos WhatsApp vía OpenWA');

// ---------------------------------------------------------------------------
// RUTAS DEL SISTEMA (rutas absolutas)
// ---------------------------------------------------------------------------
define('BASE_PATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
define('CONFIG_PATH', BASE_PATH . 'config' . DIRECTORY_SEPARATOR);
define('LIB_PATH', BASE_PATH . 'lib' . DIRECTORY_SEPARATOR);
define('API_PATH', BASE_PATH . 'api' . DIRECTORY_SEPARATOR);
define('TEMPLATES_PATH', BASE_PATH . 'templates' . DIRECTORY_SEPARATOR);
define('ASSETS_PATH', BASE_PATH . 'assets' . DIRECTORY_SEPARATOR);
define('LOGS_PATH', BASE_PATH . 'logs' . DIRECTORY_SEPARATOR);

// ---------------------------------------------------------------------------
// URL BASE (para assets y redirecciones)
// ---------------------------------------------------------------------------
// Detectar automáticamente si no está definida
if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
    $baseUrl = $protocol . $host . ($scriptDir !== '/' ? $scriptDir : '');
    define('BASE_URL', rtrim($baseUrl, '/') . '/');
}

// ---------------------------------------------------------------------------
// SEGURIDAD
// ---------------------------------------------------------------------------
define('SESSION_LIFETIME', 7200);          // 2 horas
define('CSRF_TOKEN_NAME', 'wa_csrf_token');
define('PASSWORD_MIN_LENGTH', 8);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_TIMEOUT', 900);              // 15 minutos de bloqueo

// ---------------------------------------------------------------------------
// OPENWA API
// ---------------------------------------------------------------------------
define('OPENWA_API_URL', getenv('WA_OPENWA_URL') ?: 'https://api.openwa.io/v1');
define('OPENWA_API_KEY', getenv('WA_OPENWA_KEY') ?: '');
define('OPENWA_TIMEOUT', 30);              // Timeout en segundos

// ---------------------------------------------------------------------------
// CONFIGURACIÓN POR DEFECTO DEL MÓDULO ANTI-DETECCIÓN
// ---------------------------------------------------------------------------
define('DEFAULT_DELAY_MIN', 3);            // Segundos
define('DEFAULT_DELAY_MAX', 8);            // Segundos
define('DEFAULT_HUMANIZE', true);
define('DEFAULT_SYNONYM_REPLACE', true);
define('DEFAULT_WORD_REORDER', false);

// ---------------------------------------------------------------------------
// LOGGING
// ---------------------------------------------------------------------------
define('LOG_ENABLED', true);
define('LOG_LEVEL', 'INFO');               // DEBUG, INFO, WARNING, ERROR
define('LOG_MAX_SIZE', 10 * 1024 * 1024);  // 10MB por archivo
define('LOG_RETENTION_DAYS', 30);

// ---------------------------------------------------------------------------
// ZONA HORARIA
// ---------------------------------------------------------------------------
date_default_timezone_set('America/Argentina/Buenos_Aires');

// ---------------------------------------------------------------------------
// REPORTE DE ERRORES (desactivar en producción)
// ---------------------------------------------------------------------------
if (!defined('WA_INSTALLING')) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', LOGS_PATH . 'php_errors.log');
}