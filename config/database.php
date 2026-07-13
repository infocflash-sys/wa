<?php
/**
 * ---------------------------------------------------------------------------
 * CONFIGURACIÓN DE BASE DE DATOS LOCAL
 * ---------------------------------------------------------------------------
 * 
 * Este archivo contiene los parámetros de conexión a la base de datos MySQL
 * donde la aplicación almacena su propia información (dispositivos, mensajes,
 * configuración, etc.). NO es la base de datos del ERP.
 * 
 * @package ComunicacionWA
 * @version 1.0.0
 */

// Prevenir acceso directo
if (!defined('WA_ACCESS')) {
    header('HTTP/1.0 403 Forbidden');
    exit('Acceso denegado');
}

/**
 * Configuración de conexión a la base de datos local
 * 
 * Modificar estos valores según el entorno de despliegue.
 * En Inmotion, usar los datos proporcionados en cPanel > MySQL Databases.
 */
define('DB_HOST', getenv('WA_DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('WA_DB_PORT') ?: '3306');
define('DB_NAME', getenv('WA_DB_NAME') ?: 'comunicacion_wa');
define('DB_USER', getenv('WA_DB_USER') ?: 'root');
define('DB_PASS', getenv('WA_DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Prefijo de tablas para evitar conflictos con otras aplicaciones
 * en la misma base de datos.
 */
define('DB_PREFIX', 'wa_');

/**
 * Opciones de PDO
 */
define('DB_OPTIONS', [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
]);