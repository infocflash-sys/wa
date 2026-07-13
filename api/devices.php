<?php
/**
 * ---------------------------------------------------------------------------
 * API: DISPOSITIVOS - CRUD y gestión de dispositivos WhatsApp
 * ---------------------------------------------------------------------------
 * 
 * Endpoints para administrar los dispositivos/números WhatsApp vinculados.
 * 
 * GET  ?action=list        - Listar todos los dispositivos
 * GET  ?action=get&id=N    - Obtener un dispositivo específico
 * POST ?action=create      - Crear nuevo dispositivo
 * POST ?action=update      - Actualizar dispositivo
 * POST ?action=delete      - Desactivar dispositivo
 * POST ?action=check-status - Verificar estado en OpenWA
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

// Bootstrap
define('WA_ACCESS', true);
require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once LIB_PATH . 'Database.php';
require_once LIB_PATH . 'Session.php';
require_once LIB_PATH . 'Logger.php';
require_once LIB_PATH . 'Validator.php';
require_once LIB_PATH . 'OpenWA.php';

// Headers JSON
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    $session = Session::obtenerInstancia();
    $db = Database::obtenerInstancia();
    $logger = Logger::obtenerInstancia();
    $validator = new Validator();

    // Verificar autenticación
    if (!$session->estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autenticado']);
        exit;
    }

    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];

    switch ($action) {
        // ---- LISTAR DISPOSITIVOS ----
        case 'list':
            $stmt = $db->consulta(
                "SELECT id, nombre, numero_telefono, estado, fecha_vinculacion,
                        ultima_conexion, mensajes_hoy, mensajes_totales,
                        fecha_ultimo_mensaje, created_at
                 FROM " . Database::tabla('dispositivos') . "
                 WHERE activo = 1
                 ORDER BY created_at DESC"
            );
            $dispositivos = $stmt->fetchAll();

            echo json_encode([
                'success' => true,
                'data'    => $dispositivos,
                'total'   => count($dispositivos)
            ]);
            break;

        // ---- OBTENER DISPOSITIVO ----
        case 'get':
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                break;
            }

            $stmt = $db->consulta(
                "SELECT * FROM " . Database::tabla('dispositivos') . " WHERE id = ? AND activo = 1",
                [$id]
            );
            $dispositivo = $stmt->fetch();

            if (!$dispositivo) {
                echo json_encode(['success' => false, 'error' => 'Dispositivo no encontrado']);
                break;
            }

            echo json_encode(['success' => true, 'data' => $dispositivo]);
            break;

        // ---- CREAR DISPOSITIVO ----
        case 'create':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            // Validar CSRF
            $csrfToken = $_POST['csrf_token'] ?? '';
            if (!$session->validarCsrfToken($csrfToken)) {
                echo json_encode(['success' => false, 'error' => 'Token CSRF inválido']);
                break;
            }

            // Validar datos
            $errores = $validator->validar([
                'nombre'          => 'requerido|min:3|max:100|alphanum',
                'numero_telefono' => 'requerido|telefono'
            ], $_POST);

            if (!empty($errores)) {
                echo json_encode(['success' => false, 'error' => 'Datos inválidos', 'errores' => $errores]);
                break;
            }

            $nombre = Validator::sanitize($_POST['nombre']);
            $telefono = preg_replace('/[^0-9]/', '', $_POST['numero_telefono']);

            // Verificar si ya existe el número
            $stmt = $db->consulta(
                "SELECT id FROM " . Database::tabla('dispositivos') . " WHERE numero_telefono = ? AND activo = 1",
                [$telefono]
            );
            if ($stmt->fetch()) {
                echo json_encode(['success' => false, 'error' => 'Este número ya está registrado']);
                break;
            }

            // Crear dispositivo
            $db->consulta(
                "INSERT INTO " . Database::tabla('dispositivos') . " 
                (nombre, numero_telefono, estado, created_at) VALUES (?, ?, 'pendiente', NOW())",
                [$nombre, $telefono]
            );

            $id = $db->ultimoId();
            $logger->info('Devices', 'create', "Dispositivo '{$nombre}' creado", ['id' => $id]);

            echo json_encode([
                'success' => true,
                'data'    => ['id' => (int)$id, 'nombre' => $nombre, 'numero' => $telefono],
                'message' => 'Dispositivo creado correctamente'
            ]);
            break;

        // ---- ACTUALIZAR DISPOSITIVO ----
        case 'update':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $csrfToken = $_POST['csrf_token'] ?? '';
            if (!$session->validarCsrfToken($csrfToken)) {
                echo json_encode(['success' => false, 'error' => 'Token CSRF inválido']);
                break;
            }

            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                break;
            }

            $nombre = isset($_POST['nombre']) ? Validator::sanitize($_POST['nombre']) : null;
            $telefono = isset($_POST['numero_telefono']) ? preg_replace('/[^0-9]/', '', $_POST['numero_telefono']) : null;

            $updates = [];
            $params = [];

            if ($nombre !== null) {
                $updates[] = "nombre = ?";
                $params[] = $nombre;
            }
            if ($telefono !== null) {
                $updates[] = "numero_telefono = ?";
                $params[] = $telefono;
            }

            if (empty($updates)) {
                echo json_encode(['success' => false, 'error' => 'No hay datos para actualizar']);
                break;
            }

            $params[] = $id;
            $db->consulta(
                "UPDATE " . Database::tabla('dispositivos') . " 
                 SET " . implode(', ', $updates) . " WHERE id = ?",
                $params
            );

            $logger->info('Devices', 'update', "Dispositivo {$id} actualizado");
            echo json_encode(['success' => true, 'message' => 'Dispositivo actualizado']);
            break;

        // ---- ELIMINAR (DESACTIVAR) DISPOSITIVO ----
        case 'delete':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $csrfToken = $_POST['csrf_token'] ?? '';
            if (!$session->validarCsrfToken($csrfToken)) {
                echo json_encode(['success' => false, 'error' => 'Token CSRF inválido']);
                break;
            }

            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                break;
            }

            // Obtener dispositivo para cerrar sesión en OpenWA
            $stmt = $db->consulta(
                "SELECT openwa_session_id FROM " . Database::tabla('dispositivos') . " WHERE id = ?",
                [$id]
            );
            $disp = $stmt->fetch();

            if ($disp && !empty($disp['openwa_session_id'])) {
                try {
                    $openwa = new OpenWA();
                    $openwa->cerrarSesion($disp['openwa_session_id']);
                } catch (\Exception $e) {
                    // No crítico
                }
            }

            $db->consulta(
                "UPDATE " . Database::tabla('dispositivos') . " 
                 SET activo = 0, estado = 'desconectado' WHERE id = ?",
                [$id]
            );

            $logger->info('Devices', 'delete', "Dispositivo {$id} desactivado");
            echo json_encode(['success' => true, 'message' => 'Dispositivo eliminado']);
            break;

        // ---- VERIFICAR ESTADO EN OPENWA ----
        case 'check-status':
            $id = (int)($_REQUEST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                break;
            }

            $stmt = $db->consulta(
                "SELECT * FROM " . Database::tabla('dispositivos') . " WHERE id = ? AND activo = 1",
                [$id]
            );
            $dispositivo = $stmt->fetch();

            if (!$dispositivo) {
                echo json_encode(['success' => false, 'error' => 'Dispositivo no encontrado']);
                break;
            }

            $estadoOpenWA = 'desconectado';
            if (!empty($dispositivo['openwa_session_id'])) {
                try {
                    $openwa = new OpenWA();
                    $resp = $openwa->verificarEstado($dispositivo['openwa_session_id']);
                    $estadoOpenWA = $resp['status'] ?? 'desconectado';
                    
                    // Actualizar en BD
                    $nuevoEstado = ($estadoOpenWA === 'connected') ? 'conectado' : 'desconectado';
                    $db->consulta(
                        "UPDATE " . Database::tabla('dispositivos') . " 
                         SET estado = ?, ultima_conexion = IF(? = 'conectado', NOW(), ultima_conexion)
                         WHERE id = ?",
                        [$nuevoEstado, $nuevoEstado, $id]
                    );
                } catch (\Exception $e) {
                    $estadoOpenWA = 'error';
                }
            }

            echo json_encode([
                'success' => true,
                'data'    => [
                    'id'         => $id,
                    'estado'     => $dispositivo['estado'],
                    'openwa'     => $estadoOpenWA,
                    'session_id' => $dispositivo['openwa_session_id']
                ]
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Acción no válida: ' . $action]);
            break;
    }

} catch (\Exception $e) {
    $logger->error('Devices', 'error', $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del servidor']);
}