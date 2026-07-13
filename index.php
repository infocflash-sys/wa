<?php
/**
 * ---------------------------------------------------------------------------
 * FRONT CONTROLLER - Punto de entrada principal
 * ---------------------------------------------------------------------------
 * 
 * Enruta las peticiones a los módulos correspondientes.
 * Verifica autenticación y carga la vista adecuada según ?mod=
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

// ===== BOOTSTRAP =====
define('WA_ACCESS', true);
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/lib/Database.php';
require_once __DIR__ . '/lib/Session.php';
require_once __DIR__ . '/lib/Logger.php';

// ===== INICIAR SESIÓN =====
try {
    $session = Session::obtenerInstancia();
    $logger = Logger::obtenerInstancia();
    $db = Database::obtenerInstancia();
} catch (Exception $e) {
    die('Error interno del sistema. Verifique la configuración.');
}

// ===== VERIFICAR AUTENTICACIÓN =====
if (!$session->estaAutenticado()) {
    header('Location: ' . BASE_URL . 'templates/login.php');
    exit;
}

// ===== MÓDULO ACTUAL =====
$modulo = $_GET['mod'] ?? 'dashboard';
$modulo = preg_replace('/[^a-zA-Z0-9_-]/', '', $modulo); // Sanitize

// ===== MAPA DE MÓDULOS A ARCHIVOS DE VISTA =====
$modulos = [
    'dashboard'     => TEMPLATES_PATH . 'dashboard.php',
    'devices'        => TEMPLATES_PATH . 'devices.php',
    'device-connect' => TEMPLATES_PATH . 'device-connect.php',
    'messages'       => TEMPLATES_PATH . 'messages.php',
    'erp'           => TEMPLATES_PATH . 'erp-config.php',
    'antidetection' => TEMPLATES_PATH . 'anti-detection.php',
];

// ===== VARIABLE DE SEGURIDAD PARA TEMPLATES =====
$wa_router = true;

// ===== CARGAR VISTA =====
if (isset($modulos[$modulo]) && file_exists($modulos[$modulo])) {
    include $modulos[$modulo];
} else {
    // Módulo no encontrado, cargar dashboard por defecto
    include $modulos['dashboard'];
}