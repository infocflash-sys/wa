-- ============================================================================
-- ESQUEMA DE BASE DE DATOS - Comunicación WA Grupo Flash
-- ============================================================================
-- Versión: 1.0.0
-- Motor: MySQL / MariaDB
-- Juego de caracteres: utf8mb4
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `comunicacion_wa`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `comunicacion_wa`;

-- ----------------------------------------------------------------------------
-- 1. TABLA: wa_usuarios
-- Almacena los usuarios administradores del sistema
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_usuarios` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nombre` VARCHAR(100) NOT NULL COMMENT 'Nombre completo del usuario',
    `email` VARCHAR(255) NOT NULL UNIQUE COMMENT 'Email (usado como login)',
    `password_hash` VARCHAR(255) NOT NULL COMMENT 'Hash de password (password_hash de PHP)',
    `rol` ENUM('admin', 'operador') NOT NULL DEFAULT 'operador' COMMENT 'Rol del usuario',
    `activo` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=activo, 0=inactivo',
    `ultimo_login` DATETIME NULL COMMENT 'Fecha del último inicio de sesión',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_email` (`email`),
    INDEX `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. TABLA: wa_dispositivos
-- Dispositivos/números de WhatsApp vinculados a la cuenta
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_dispositivos` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nombre` VARCHAR(100) NOT NULL COMMENT 'Nombre descriptivo del dispositivo',
    `numero_telefono` VARCHAR(20) NOT NULL COMMENT 'Número de teléfono con código de país (ej: 5491123456789)',
    `openwa_session_id` VARCHAR(255) NULL COMMENT 'ID de sesión en OpenWA',
    `openwa_token` VARCHAR(255) NULL COMMENT 'Token de autenticación del dispositivo en OpenWA',
    `estado` ENUM('conectado', 'desconectado', 'escaneando', 'error', 'pendiente') NOT NULL DEFAULT 'pendiente' COMMENT 'Estado actual del dispositivo',
    `qr_code` TEXT NULL COMMENT 'Base64 o string del último QR generado',
    `qr_expira` DATETIME NULL COMMENT 'Fecha de expiración del QR',
    `fecha_vinculacion` DATETIME NULL COMMENT 'Cuándo se vinculó exitosamente',
    `ultima_conexion` DATETIME NULL COMMENT 'Última vez que se detectó conexión activa',
    `mensajes_hoy` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Mensajes enviados hoy',
    `mensajes_totales` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Mensajes desde la vinculación',
    `fecha_ultimo_mensaje` DATETIME NULL COMMENT 'Fecha del último mensaje enviado',
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_estado` (`estado`),
    INDEX `idx_numero` (`numero_telefono`),
    INDEX `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. TABLA: wa_mensajes
-- Historial de mensajes enviados por el sistema
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_mensajes` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_dispositivo` INT UNSIGNED NOT NULL COMMENT 'FK a wa_dispositivos',
    `telefono_destino` VARCHAR(20) NOT NULL COMMENT 'Número destino',
    `nombre_destino` VARCHAR(255) NULL COMMENT 'Nombre del contacto destino',
    `mensaje_original` TEXT NOT NULL COMMENT 'Mensaje antes de aplicar ofuscación',
    `mensaje_enviado` TEXT NOT NULL COMMENT 'Mensaje realmente enviado (con ofuscación)',
    `tipo` ENUM('notificacion', 'manual', 'automatico') NOT NULL DEFAULT 'manual' COMMENT 'Origen del envío',
    `referencia_pieza` VARCHAR(100) NULL COMMENT 'Número de pieza/rastreo asociado',
    `estado_envio_erp` VARCHAR(100) NULL COMMENT 'Estado del envío en el ERP al momento del mensaje',
    `estado` ENUM('enviado', 'entregado', 'leido', 'fallido', 'pendiente') NOT NULL DEFAULT 'pendiente' COMMENT 'Estado en WhatsApp',
    `openwa_message_id` VARCHAR(255) NULL COMMENT 'ID del mensaje en OpenWA',
    `error_log` TEXT NULL COMMENT 'Descripción del error si falló',
    `intento` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Número de intento',
    `delay_aplicado` INT UNSIGNED NULL COMMENT 'Delay en segundos antes del envío',
    `ofuscacion_aplicada` JSON NULL COMMENT 'JSON con las reglas de ofuscación aplicadas',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_dispositivo` (`id_dispositivo`),
    INDEX `idx_telefono` (`telefono_destino`),
    INDEX `idx_estado` (`estado`),
    INDEX `idx_referencia` (`referencia_pieza`),
    INDEX `idx_created` (`created_at`),
    FOREIGN KEY (`id_dispositivo`) REFERENCES `wa_dispositivos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. TABLA: wa_config_erp
-- Configuración de conexión a la base de datos del ERP externo
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_config_erp` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nombre_config` VARCHAR(100) NOT NULL COMMENT 'Nombre identificativo de esta configuración',
    `host` VARCHAR(255) NOT NULL COMMENT 'Host del servidor ERP',
    `puerto` INT UNSIGNED NOT NULL DEFAULT 3306 COMMENT 'Puerto de conexión',
    `base_datos` VARCHAR(255) NOT NULL COMMENT 'Nombre de la base de datos ERP',
    `usuario` VARCHAR(255) NOT NULL COMMENT 'Usuario BD ERP',
    `password` TEXT NOT NULL COMMENT 'Contraseña BD ERP (cifrada)',
    `tabla_envios` VARCHAR(255) NOT NULL COMMENT 'Nombre de la tabla de envíos',
    `columna_telefono` VARCHAR(100) NOT NULL COMMENT 'Columna con número de teléfono',
    `columna_estado` VARCHAR(100) NOT NULL COMMENT 'Columna con estado del envío',
    `columna_pieza` VARCHAR(100) NULL COMMENT 'Columna con número de pieza/rastreo',
    `columna_nombre` VARCHAR(100) NULL COMMENT 'Columna con nombre del cliente',
    `columna_fecha` VARCHAR(100) NULL COMMENT 'Columna con fecha del estado',
    `where_extra` TEXT NULL COMMENT 'Condiciones SQL adicionales para filtrar registros',
    `ultima_sincronizacion` DATETIME NULL COMMENT 'Última vez que se sincronizó',
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. TABLA: wa_condiciones_envio
-- Reglas condicionales para disparar mensajes según estado del ERP
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_condiciones_envio` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `id_config_erp` INT UNSIGNED NOT NULL COMMENT 'FK a wa_config_erp',
    `id_dispositivo` INT UNSIGNED NOT NULL COMMENT 'FK a wa_dispositivos (qué número usará)',
    `nombre_condicion` VARCHAR(100) NOT NULL COMMENT 'Nombre descriptivo',
    `estado_erp` VARCHAR(100) NOT NULL COMMENT 'Valor del estado que dispara esta regla',
    `operador_estado` ENUM('=', '!=', 'LIKE', 'IN', 'NOT IN') NOT NULL DEFAULT '=' COMMENT 'Operador de comparación',
    `plantilla_mensaje` TEXT NOT NULL COMMENT 'Plantilla del mensaje a enviar (usa {pieza}, {nombre}, {estado})',
    `incluir_historial` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Si incluye menú con historial de estados',
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `prioridad` INT NOT NULL DEFAULT 0 COMMENT 'Orden de evaluación (mayor = primero)',
    `cooldown_horas` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'No reenviar si ya se envió en estas horas',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_erp` (`id_config_erp`),
    INDEX `idx_activo` (`activo`),
    FOREIGN KEY (`id_config_erp`) REFERENCES `wa_config_erp`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`id_dispositivo`) REFERENCES `wa_dispositivos`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. TABLA: wa_sinonimos
-- Diccionario de sinónimos para el módulo anti-detección
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_sinonimos` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `palabra_original` VARCHAR(100) NOT NULL COMMENT 'Palabra a reemplazar',
    `sinonimo` VARCHAR(100) NOT NULL COMMENT 'Palabra de reemplazo',
    `categoria` VARCHAR(50) NULL COMMENT 'Categoría (envio, paquete, estado, saludo)',
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_palabra` (`palabra_original`),
    INDEX `idx_categoria` (`categoria`),
    INDEX `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. TABLA: wa_plantillas
-- Plantillas de mensajes para humanización (variedad de redacción)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_plantillas` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nombre` VARCHAR(100) NOT NULL COMMENT 'Nombre de la plantilla',
    `contenido` TEXT NOT NULL COMMENT 'Plantilla con marcadores {pieza}, {nombre}, {estado}',
    `categoria` VARCHAR(50) NULL COMMENT 'Categoría para agrupar',
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_categoria` (`categoria`),
    INDEX `idx_activo` (`activo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. TABLA: wa_configuracion
-- Configuración general de la aplicación (clave-valor)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_configuracion` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `clave` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Clave de configuración',
    `valor` TEXT NOT NULL COMMENT 'Valor de configuración',
    `tipo` ENUM('string', 'int', 'bool', 'json') NOT NULL DEFAULT 'string' COMMENT 'Tipo de dato',
    `descripcion` VARCHAR(255) NULL COMMENT 'Descripción de para qué sirve esta config',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_clave` (`clave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. TABLA: wa_logs
-- Registro de actividad del sistema
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wa_logs` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `nivel` ENUM('DEBUG', 'INFO', 'WARNING', 'ERROR', 'CRITICAL') NOT NULL DEFAULT 'INFO',
    `modulo` VARCHAR(50) NOT NULL COMMENT 'Módulo que generó el log',
    `accion` VARCHAR(100) NOT NULL COMMENT 'Acción realizada',
    `mensaje` TEXT NOT NULL COMMENT 'Descripción del evento',
    `datos_extra` JSON NULL COMMENT 'Datos adicionales en JSON',
    `ip_origen` VARCHAR(45) NULL COMMENT 'IP del usuario',
    `id_usuario` INT UNSIGNED NULL COMMENT 'ID del usuario que realizó la acción',
    `user_agent` TEXT NULL COMMENT 'User agent del navegador',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_nivel` (`nivel`),
    INDEX `idx_modulo` (`modulo`),
    INDEX `idx_created` (`created_at`),
    INDEX `idx_usuario` (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- DATOS INICIALES
-- ----------------------------------------------------------------------------

-- Insertar configuración por defecto
INSERT INTO `wa_configuracion` (`clave`, `valor`, `tipo`, `descripcion`) VALUES
    ('delay_min', '3', 'int', 'Delay mínimo entre envíos (segundos)'),
    ('delay_max', '8', 'int', 'Delay máximo entre envíos (segundos)'),
    ('humanizar_mensajes', '1', 'bool', 'Activar humanización de mensajes'),
    ('reemplazar_sinonimos', '1', 'bool', 'Activar reemplazo de sinónimos'),
    ('reordenar_palabras', '0', 'bool', 'Activar reordenamiento de palabras'),
    ('tema_oscuro', '0', 'bool', 'Tema oscuro por defecto'),
    ('openwa_api_url', 'https://api.openwa.io/v1', 'string', 'URL de la API de OpenWA'),
    ('openwa_api_key', '', 'string', 'API Key de OpenWA'),
    ('ultimo_mantenimiento', '', 'string', 'Fecha del último mantenimiento de logs');

-- Insertar sinónimos por defecto (español argentino)
INSERT INTO `wa_sinonimos` (`palabra_original`, `sinonimo`, `categoria`) VALUES
    ('envío', 'remesa', 'envio'),
    ('envío', 'despacho', 'envio'),
    ('paquete', 'bulto', 'paquete'),
    ('paquete', 'caja', 'paquete'),
    ('estado', 'situación', 'estado'),
    ('estado', 'condición', 'estado'),
    ('rastreo', 'seguimiento', 'rastreo'),
    ('rastreo', 'tracking', 'rastreo'),
    ('entregado', 'recibido', 'estado'),
    ('entregado', 'recepcionado', 'estado'),
    ('tránsito', 'camino', 'estado'),
    ('tránsito', 'ruta', 'estado'),
    ('salida', 'partida', 'estado'),
    ('salida', 'despachado', 'estado'),
    ('cliente', 'destinatario', 'cliente'),
    ('cliente', 'comprador', 'cliente'),
    ('pedido', 'solicitud', 'pedido'),
    ('pedido', 'orden', 'pedido'),
    ('notificación', 'alerta', 'notificacion'),
    ('notificación', 'aviso', 'notificacion');