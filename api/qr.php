<?php
/**
 * ---------------------------------------------------------------------------
 * API: QR - Generación y gestión de códigos QR para vincular WhatsApp
 * ---------------------------------------------------------------------------
 * 
 * Endpoints para generar QR de conexión, verificar estado de escaneo
 * y cancelar vinculación de dispositivos WhatsApp.
 * 
 * GET  ?action=generate&id_dispositivo=N  - Generar QR
 * GET  ?action=status&id_dispositivo=N    - Verificar si se escaneó
 * POST ?action=cancel&id_dispositivo=N    - Cancelar vinculación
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
require_once LIB_PATH . 'OpenWA.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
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
    $idDispositivo = (int)($_GET['id_dispositivo'] ?? $_POST['id_dispositivo'] ?? 0);

    if ($idDispositivo <= 0) {
        echo json_encode(['success' => false, 'error' => 'ID de dispositivo inválido']);
        exit;
    }

    // Obtener dispositivo
    $stmt = $db->consulta(
        "SELECT * FROM " . Database::tabla('dispositivos') . " WHERE id = ? AND activo = 1",
        [$idDispositivo]
    );
    $dispositivo = $stmt->fetch();

    if (!$dispositivo) {
        echo json_encode(['success' => false, 'error' => 'Dispositivo no encontrado']);
        exit;
    }

    switch ($action) {

        // ---- GENERAR QR ----
        case 'generate':
            // Generar sessionId único si no existe
            $sessionId = $dispositivo['openwa_session_id'];
            if (empty($sessionId)) {
                $sessionId = 'wa_' . $dispositivo['id'] . '_' . bin2hex(random_bytes(8));
            }

            $openwa = new OpenWA();
            $resultado = $openwa->generarQR($sessionId, $dispositivo['nombre']);

            // Guardar en BD
            $db->consulta(
                "UPDATE " . Database::tabla('dispositivos') . " 
                 SET openwa_session_id = ?, qr_code = ?, qr_expira = ?, estado = 'escaneando'
                 WHERE id = ?",
                [
                    $sessionId,
                    $resultado['qr'],
                    $resultado['expira'] ?? date('Y-m-d H:i:s', time() + 120),
                    $idDispositivo
                ]
            );

            $logger->info('QR', 'generate', "QR generado para dispositivo {$idDispositivo}");

            echo json_encode([
                'success' => true,
                'data'    => [
                    'qr_base64' => $resultado['qr'],
                    'expira'    => $resultado['expira'],
                    'session_id' => $sessionId
                ]
            ]);
            break;

        // ---- VERIFICAR ESTADO QR ----
        case 'status':
            if (empty($dispositivo['openwa_session_id'])) {
                echo json_encode([
                    'success' => true,
                    'data'    => ['estado' => 'pendiente', 'vinculado' => false]
                ]);
                break;
            }

            $openwa = new OpenWA();
            $estadoOpenWA = 'desconectado';
            $vinculado = false;

            try {
                $resp = $openwa->verificarEstado($dispositivo['openwa_session_id']);
                $estadoOpenWA = $resp['status'] ?? 'desconectado';
                $vinculado = ($estadoOpenWA === 'connected');

                if ($vinculado) {
                    $db->consulta(
                        "UPDATE " . Database::tabla('dispositivos') . " 
                         SET estado = 'conectado', fecha_vinculacion = COALESCE(fecha_vinculacion, NOW()),
                             ultima_conexion = NOW()
                         WHERE id = ?",
                        [$idDispositivo]
                    );
                    $logger->info('QR', 'status', "Dispositivo {$idDispositivo} vinculado exitosamente");
                }
            } catch (\Exception $e) {
                $estadoOpenWA = 'error';
            }

            echo json_encode([
                'success' => true,
                'data'    => [
                    'estado'    => $dispositivo['estado'],
                    'openwa'    => $estadoOpenWA,
                    'vinculado' => $vinculado
                ]
            ]);
            break;

        // ---- CANCELAR VINCULACIÓN ----
        case 'cancel':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            // Cerrar sesión en OpenWA si existe
            if (!empty($dispositivo['openwa_session_id'])) {
                try {
                    $openwa = new OpenWA();
                    $openwa->cerrarSesion($dispositivo['openwa_session_id']);
                } catch (\Exception $e) {
                    // No crítico
                }
            }

            // Limpiar datos de vinculación
            $db->consulta(
                "UPDATE " . Database::tabla('dispositivos') . " 
                 SET openwa_session_id = NULL, qr_code = NULL, qr_expira = NULL,
                     estado = 'pendiente', fecha_vinculacion = NULL
                 WHERE id = ?",
                [$idDispositivo]
            );

            $logger->info('QR', 'cancel', "Vinculación cancelada para dispositivo {$idDispositivo}");

            echo json_encode([
                'success' => true,
                'message' => 'Vinculación cancelada'
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Acción no válida: ' . $action]);
            break;
    }

} catch (\Exception $e) {
    $logger->error('QR', 'error', $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del servidor']);
}