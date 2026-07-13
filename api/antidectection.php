<?php
/**
 * ---------------------------------------------------------------------------
 * API: ANTI-DETECCIÓN - Configuración del módulo de ofuscación
 * ---------------------------------------------------------------------------
 * 
 * Endpoints para gestionar la configuración anti-detección: delays,
 * sinónimos, plantillas y parámetros de humanización.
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
require_once LIB_PATH . 'Validator.php';
require_once LIB_PATH . 'AntiDetection.php';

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
    $anti = new AntiDetection($db);
    $validator = new Validator();

    if (!$session->estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autenticado']);
        exit;
    }

    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];

    switch ($action) {

        // ---- OBTENER CONFIGURACIÓN ----
        case 'config':
            $config = $anti->cargarConfiguracion();
            echo json_encode(['success' => true, 'data' => $config]);
            break;

        // ---- GUARDAR CONFIGURACIÓN ----
        case 'config-save':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $csrfToken = $_POST['csrf_token'] ?? '';
            if (!$session->validarCsrfToken($csrfToken)) {
                echo json_encode(['success' => false, 'error' => 'Token CSRF inválido']);
                break;
            }

            // Mapa de configuración a guardar
            $configMap = [
                'delay_min'            => ['int', 'Delay mínimo entre envíos (segundos)'],
                'delay_max'            => ['int', 'Delay máximo entre envíos (segundos)'],
                'humanizar_mensajes'   => ['bool', 'Activar humanización de mensajes'],
                'reemplazar_sinonimos' => ['bool', 'Activar reemplazo de sinónimos'],
                'reordenar_palabras'   => ['bool', 'Activar reordenamiento de palabras'],
                'intensidad_reordenar' => ['string', 'Intensidad del reordenamiento (0.0-1.0)']
            ];

            foreach ($configMap as $clave => [$tipo, $desc]) {
                if (isset($_POST[$clave])) {
                    $valor = $_POST[$clave];
                    
                    // Verificar si ya existe
                    $stmt = $db->consulta(
                        "SELECT id FROM " . Database::tabla('configuracion') . " WHERE clave = ?",
                        [$clave]
                    );

                    if ($stmt->fetch()) {
                        $db->consulta(
                            "UPDATE " . Database::tabla('configuracion') . " 
                             SET valor = ?, updated_at = NOW() WHERE clave = ?",
                            [$valor, $clave]
                        );
                    } else {
                        $db->consulta(
                            "INSERT INTO " . Database::tabla('configuracion') . " 
                            (clave, valor, tipo, descripcion, created_at) VALUES (?, ?, ?, ?, NOW())",
                            [$clave, $valor, $tipo, $desc]
                        );
                    }
                }
            }

            $anti->limpiarCache();
            $logger->info('AntiDetection', 'config-save', 'Configuración anti-detección actualizada');

            echo json_encode(['success' => true, 'message' => 'Configuración guardada']);
            break;

        // ---- LISTAR SINÓNIMOS ----
        case 'sinonimos-list':
            $categoria = $_GET['categoria'] ?? null;
            $sql = "SELECT * FROM " . Database::tabla('sinonimos');
            $params = [];

            if ($categoria) {
                $sql .= " WHERE categoria = ?";
                $params[] = $categoria;
            }

            $sql .= " ORDER BY categoria, palabra_original";
            $stmt = $db->consulta($sql, $params);

            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
            break;

        // ---- GUARDAR SINÓNIMO ----
        case 'sinonimos-save':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $id = (int)($_POST['id'] ?? 0);
            $data = Validator::sanitizeArray($_POST);

            if ($id > 0) {
                $db->consulta(
                    "UPDATE " . Database::tabla('sinonimos') . " 
                     SET palabra_original = ?, sinonimo = ?, categoria = ?, activo = ?
                     WHERE id = ?",
                    [$data['palabra_original'], $data['sinonimo'], $data['categoria'] ?? null,
                     (int)($data['activo'] ?? 1), $id]
                );
            } else {
                $db->consulta(
                    "INSERT INTO " . Database::tabla('sinonimos') . " 
                    (palabra_original, sinonimo, categoria, activo, created_at) 
                    VALUES (?, ?, ?, 1, NOW())",
                    [$data['palabra_original'], $data['sinonimo'], $data['categoria'] ?? null]
                );
            }

            $anti->limpiarCache();
            echo json_encode(['success' => true, 'message' => 'Sinónimo guardado']);
            break;

        // ---- ELIMINAR SINÓNIMO ----
        case 'sinonimos-delete':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                break;
            }
            $db->consulta("DELETE FROM " . Database::tabla('sinonimos') . " WHERE id = ?", [$id]);
            $anti->limpiarCache();
            echo json_encode(['success' => true, 'message' => 'Sinónimo eliminado']);
            break;

        // ---- LISTAR PLANTILLAS ----
        case 'plantillas-list':
            $categoria = $_GET['categoria'] ?? null;
            $sql = "SELECT * FROM " . Database::tabla('plantillas');
            $params = [];

            if ($categoria) {
                $sql .= " WHERE categoria = ?";
                $params[] = $categoria;
            }

            $sql .= " ORDER BY categoria, nombre";
            $stmt = $db->consulta($sql, $params);

            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
            break;

        // ---- GUARDAR PLANTILLA ----
        case 'plantillas-save':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $id = (int)($_POST['id'] ?? 0);
            $data = Validator::sanitizeArray($_POST);

            if ($id > 0) {
                $db->consulta(
                    "UPDATE " . Database::tabla('plantillas') . " 
                     SET nombre = ?, contenido = ?, categoria = ?, activo = ?
                     WHERE id = ?",
                    [$data['nombre'], $data['contenido'], $data['categoria'] ?? null,
                     (int)($data['activo'] ?? 1), $id]
                );
            } else {
                $db->consulta(
                    "INSERT INTO " . Database::tabla('plantillas') . " 
                    (nombre, contenido, categoria, activo, created_at) 
                    VALUES (?, ?, ?, 1, NOW())",
                    [$data['nombre'], $data['contenido'], $data['categoria'] ?? null]
                );
            }

            $anti->limpiarCache();
            echo json_encode(['success' => true, 'message' => 'Plantilla guardada']);
            break;

        // ---- ELIMINAR PLANTILLA ----
        case 'plantillas-delete':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                break;
            }
            $db->consulta("DELETE FROM " . Database::tabla('plantillas') . " WHERE id = ?", [$id]);
            echo json_encode(['success' => true, 'message' => 'Plantilla eliminada']);
            break;

        // ---- TEST: PREVISUALIZAR OFUSCACIÓN ----
        case 'preview':
            $mensaje = $_POST['mensaje'] ?? 'Hola {nombre}, tu envío {pieza} está en {estado}.';
            $datos = [
                'nombre' => $_POST['nombre'] ?? 'Cliente',
                'pieza'  => $_POST['pieza'] ?? 'ABC-123',
                'estado' => $_POST['estado'] ?? 'en tránsito'
            ];

            $resultado = $anti->ofuscar($mensaje, $datos);
            echo json_encode([
                'success' => true,
                'data'    => $resultado
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Acción no válida: ' . $action]);
            break;
    }

} catch (\Exception $e) {
    $logger->error('AntiDetection', 'error', $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del servidor']);
}