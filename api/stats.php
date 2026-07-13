<?php
/**
 * ---------------------------------------------------------------------------
 * API: ESTADÍSTICAS - Dashboard de métricas del sistema
 * ---------------------------------------------------------------------------
 * 
 * Endpoints para obtener estadísticas y métricas del panel principal.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

define('WA_ACCESS', true);
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once LIB_PATH . 'Database.php';
require_once LIB_PATH . 'Session.php';
require_once LIB_PATH . 'Logger.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $session = Session::obtenerInstancia();
    $db = Database::obtenerInstancia();
    $logger = Logger::obtenerInstancia();

    if (!$session->estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autenticado']);
        exit;
    }

    $action = $_GET['action'] ?? '';

    switch ($action) {

        // ---- ESTADÍSTICAS DEL DASHBOARD ----
        case 'dashboard':
            $stats = [];

            // Total dispositivos
            $stmt = $db->consulta(
                "SELECT COUNT(*) as total FROM " . Database::tabla('dispositivos') . " WHERE activo = 1"
            );
            $stats['total_dispositivos'] = (int)$stmt->fetch()['total'];

            // Dispositivos conectados
            $stmt = $db->consulta(
                "SELECT COUNT(*) as total FROM " . Database::tabla('dispositivos') . " 
                 WHERE activo = 1 AND estado = 'conectado'"
            );
            $stats['dispositivos_conectados'] = (int)$stmt->fetch()['total'];

            // Mensajes hoy
            $stmt = $db->consulta(
                "SELECT SUM(mensajes_hoy) as total FROM " . Database::tabla('dispositivos') . " WHERE activo = 1"
            );
            $stats['mensajes_hoy'] = (int)($stmt->fetch()['total'] ?? 0);

            // Mensajes totales
            $stmt = $db->consulta(
                "SELECT SUM(mensajes_totales) as total FROM " . Database::tabla('dispositivos') . " WHERE activo = 1"
            );
            $stats['mensajes_totales'] = (int)($stmt->fetch()['total'] ?? 0);

            // Mensajes últimos 7 días
            $stmt = $db->consulta(
                "SELECT COUNT(*) as total FROM " . Database::tabla('mensajes') . " 
                 WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
            );
            $stats['mensajes_7dias'] = (int)$stmt->fetch()['total'];

            // Estados de mensajes
            $stmt = $db->consulta(
                "SELECT estado, COUNT(*) as total FROM " . Database::tabla('mensajes') . " 
                 GROUP BY estado"
            );
            $stats['estados_mensajes'] = $stmt->fetchAll();

            // Últimos mensajes
            $stmt = $db->consulta(
                "SELECT m.*, d.nombre as dispositivo_nombre 
                 FROM " . Database::tabla('mensajes') . " m
                 LEFT JOIN " . Database::tabla('dispositivos') . " d ON m.id_dispositivo = d.id
                 ORDER BY m.created_at DESC LIMIT 10"
            );
            $stats['ultimos_mensajes'] = $stmt->fetchAll();

            // Configuraciones ERP activas
            $stmt = $db->consulta(
                "SELECT COUNT(*) as total FROM " . Database::tabla('config_erp') . " WHERE activo = 1"
            );
            $stats['configs_erp_activas'] = (int)$stmt->fetch()['total'];

            // Condiciones activas
            $stmt = $db->consulta(
                "SELECT COUNT(*) as total FROM " . Database::tabla('condiciones_envio') . " WHERE activo = 1"
            );
            $stats['condiciones_activas'] = (int)$stmt->fetch()['total'];

            echo json_encode(['success' => true, 'data' => $stats]);
            break;

        // ---- MENSAJES POR DÍA (GRÁFICO) ----
        case 'mensajes-por-dia':
            $dias = (int)($_GET['dias'] ?? 30);

            $stmt = $db->consulta(
                "SELECT DATE(created_at) as fecha, COUNT(*) as total,
                        SUM(CASE WHEN estado = 'enviado' THEN 1 ELSE 0 END) as enviados,
                        SUM(CASE WHEN estado = 'entregado' THEN 1 ELSE 0 END) as entregados,
                        SUM(CASE WHEN estado = 'leido' THEN 1 ELSE 0 END) as leidos,
                        SUM(CASE WHEN estado = 'fallido' THEN 1 ELSE 0 END) as fallidos
                 FROM " . Database::tabla('mensajes') . "
                 WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 GROUP BY DATE(created_at)
                 ORDER BY fecha ASC",
                [$dias]
            );
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
            break;

        // ---- TOP DISPOSITIVOS ----
        case 'top-dispositivos':
            $stmt = $db->consulta(
                "SELECT id, nombre, numero_telefono, estado, mensajes_hoy, mensajes_totales
                 FROM " . Database::tabla('dispositivos') . "
                 WHERE activo = 1
                 ORDER BY mensajes_totales DESC
                 LIMIT 10"
            );
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Acción no válida: ' . $action]);
            break;
    }

} catch (\Exception $e) {
    $logger->error('Stats', 'error', $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del servidor']);
}