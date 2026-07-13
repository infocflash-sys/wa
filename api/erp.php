<?php
/**
 * ---------------------------------------------------------------------------
 * API: ERP - Configuración y sincronización con ERP externo
 * ---------------------------------------------------------------------------
 * 
 * Endpoints para gestionar la conexión con la base de datos del ERP,
 * definir condiciones de envío y ejecutar sincronizaciones.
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
require_once LIB_PATH . 'ERPSync.php';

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
    $validator = new Validator();

    if (!$session->estaAutenticado()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'No autenticado']);
        exit;
    }

    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

    switch ($action) {

        // ---- LISTAR CONFIGURACIONES ERP ----
        case 'list':
            $stmt = $db->consulta(
                "SELECT id, nombre_config, host, base_datos, tabla_envios, 
                        ultima_sincronizacion, activo, created_at
                 FROM " . Database::tabla('config_erp') . "
                 ORDER BY created_at DESC"
            );
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
            break;

        // ---- OBTENER CONFIGURACIÓN ERP ----
        case 'get':
            if ($id <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID inválido']);
                break;
            }
            $stmt = $db->consulta(
                "SELECT * FROM " . Database::tabla('config_erp') . " WHERE id = ?",
                [$id]
            );
            $config = $stmt->fetch();
            if (!$config) {
                echo json_encode(['success' => false, 'error' => 'Configuración no encontrada']);
                break;
            }
            // No mostrar password en texto plano
            $config['password'] = '********';
            echo json_encode(['success' => true, 'data' => $config]);
            break;

        // ---- GUARDAR CONFIGURACIÓN ERP ----
        case 'save':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $csrfToken = $_POST['csrf_token'] ?? '';
            if (!$session->validarCsrfToken($csrfToken)) {
                echo json_encode(['success' => false, 'error' => 'Token CSRF inválido']);
                break;
            }

            $errores = $validator->validar([
                'nombre_config' => 'requerido|min:3|max:100',
                'host'         => 'requerido',
                'base_datos'   => 'requerido',
                'usuario'      => 'requerido',
                'tabla_envios' => 'requerido',
                'columna_telefono' => 'requerido',
                'columna_estado'   => 'requerido'
            ], $_POST);

            if (!empty($errores)) {
                echo json_encode(['success' => false, 'error' => 'Datos inválidos', 'errores' => $errores]);
                break;
            }

            $data = Validator::sanitizeArray($_POST);
            $password = $data['password'] ?? '';

            // Cifrar password si se proporciona
            if (!empty($password) && $password !== '********') {
                $cipher = 'aes-256-gcm';
                $key = hash('sha256', APP_NAME . '|' . $_SERVER['SERVER_NAME'] ?? 'localhost', true);
                $iv = random_bytes(12);
                $tag = '';
                $cifrado = openssl_encrypt($password, $cipher, $key, 0, $iv, $tag);
                $passwordBD = base64_encode($iv . $tag . $cifrado);
            } else {
                // Mantener password existente
                if ($id > 0) {
                    $stmt = $db->consulta("SELECT password FROM " . Database::tabla('config_erp') . " WHERE id = ?", [$id]);
                    $existing = $stmt->fetch();
                    $passwordBD = $existing ? $existing['password'] : '';
                } else {
                    $passwordBD = '';
                }
            }

            $campos = [
                'nombre_config', 'host', 'base_datos', 'usuario',
                'tabla_envios', 'columna_telefono', 'columna_estado',
                'columna_pieza', 'columna_nombre', 'columna_fecha', 'where_extra'
            ];

            if ($id > 0) {
                // Actualizar
                $sets = [];
                $params = [];
                foreach ($campos as $c) {
                    if (isset($data[$c])) {
                        $sets[] = "{$c} = ?";
                        $params[] = $data[$c];
                    }
                }
                if (!empty($passwordBD)) {
                    $sets[] = "password = ?";
                    $params[] = $passwordBD;
                }
                if (!empty($data['puerto'])) {
                    $sets[] = "puerto = ?";
                    $params[] = (int)$data['puerto'];
                }
                $params[] = $id;

                $db->consulta(
                    "UPDATE " . Database::tabla('config_erp') . " 
                     SET " . implode(', ', $sets) . " WHERE id = ?",
                    $params
                );
                $logger->info('ERP', 'save', "Config ERP {$id} actualizada");
            } else {
                // Crear
                $db->consulta(
                    "INSERT INTO " . Database::tabla('config_erp') . " 
                    (nombre_config, host, puerto, base_datos, usuario, password,
                     tabla_envios, columna_telefono, columna_estado, columna_pieza,
                     columna_nombre, columna_fecha, where_extra, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [
                        $data['nombre_config'], $data['host'], (int)($data['puerto'] ?? 3306),
                        $data['base_datos'], $data['usuario'], $passwordBD,
                        $data['tabla_envios'], $data['columna_telefono'], $data['columna_estado'],
                        $data['columna_pieza'] ?? null, $data['columna_nombre'] ?? null,
                        $data['columna_fecha'] ?? null, $data['where_extra'] ?? null
                    ]
                );
                $id = (int)$db->ultimoId();
                $logger->info('ERP', 'save', "Nueva config ERP creada ID {$id}");
            }

            echo json_encode(['success' => true, 'data' => ['id' => $id], 'message' => 'Configuración guardada']);
            break;

        // ---- PROBAR CONEXIÓN ERP ----
        case 'test':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $data = $_POST;
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $data['host'] ?? 'localhost',
                $data['puerto'] ?? 3306,
                $data['base_datos'] ?? ''
            );

            try {
                $pdo = new PDO($dsn, $data['usuario'] ?? '', $data['password'] ?? '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5
                ]);
                echo json_encode(['success' => true, 'message' => 'Conexión exitosa']);
            } catch (\PDOException $e) {
                echo json_encode(['success' => false, 'error' => 'Error de conexión: ' . $e->getMessage()]);
            }
            break;

        // ---- CONDICIONES: LISTAR ----
        case 'conditions-list':
            $idERP = (int)($_GET['id_erp'] ?? 0);
            if ($idERP <= 0) {
                echo json_encode(['success' => false, 'error' => 'ID de ERP inválido']);
                break;
            }

            $stmt = $db->consulta(
                "SELECT c.*, d.nombre as dispositivo_nombre, d.numero_telefono
                 FROM " . Database::tabla('condiciones_envio') . " c
                 LEFT JOIN " . Database::tabla('dispositivos') . " d ON c.id_dispositivo = d.id
                 WHERE c.id_config_erp = ?
                 ORDER BY c.prioridad DESC, c.created_at ASC",
                [$idERP]
            );
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);
            break;

        // ---- CONDICIONES: GUARDAR ----
        case 'conditions-save':
            if ($method !== 'POST') {
                echo json_encode(['success' => false, 'error' => 'Método no permitido']);
                break;
            }

            $csrfToken = $_POST['csrf_token'] ?? '';
            if (!$session->validarCsrfToken($csrfToken)) {
                echo json_encode(['success' => false, 'error' => 'Token CSRF inválido']);
                break;
            }

            $data = Validator::sanitizeArray($_POST);
            $idCond = (int)($data['id'] ?? 0);

            if ($idCond > 0) {
                $db->consulta(
                    "UPDATE " . Database::tabla('condiciones_envio') . " 
                     SET nombre_condicion = ?, estado_erp = ?, operador_estado = ?,
                         plantilla_mensaje = ?, id_dispositivo = ?, incluir_historial = ?,
                         cooldown_horas = ?, prioridad = ?, activo = ?
                     WHERE id = ?",
                    [
                        $data['nombre_condicion'], $data['estado_erp'], $data['operador_estado'] ?? '=',
                        $data['plantilla_mensaje'], (int)$data['id_dispositivo'],
                        (int)($data['incluir_historial'] ?? 0), (int)($data['cooldown_horas'] ?? 0),
                        (int)($data['prioridad'] ?? 0), (int)($data['activo'] ?? 1), $idCond
                    ]
                );
            } else {
                $db->consulta(
                    "INSERT INTO " . Database::tabla('condiciones_envio') . " 
                    (id_config_erp, id_dispositivo, nombre_condicion, estado_erp, operador_estado,
                     plantilla_mensaje, incluir_historial, cooldown_horas, prioridad, activo, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())",
                    [
                        (int)$data['id_config_erp'], (int)$data['id_dispositivo'],
                        $data['nombre_condicion'], $data['estado_erp'],
                        $data['operador_estado'] ?? '=', $data['plantilla_mensaje'],
                        (int)($data['incluir_historial'] ?? 0), (int)($data['cooldown_horas'] ?? 0),
                        (int)($data['prioridad'] ?? 0)
                    ]
                );
                $idCond = (int)$db->ultimoId();
            }

            echo json_encode(['success' => true, 'data' => ['id' => $idCond], 'message' => 'Condición guardada']);
            break;

        // ---- CONDICIONES: ELIMINAR ----
        case 'conditions-delete':
            if ($method !== 'POST' || $id <= 0) {
                echo json_encode(['success' => false, 'error' => 'Solicitud inválida']);
                break;
            }
            $db->consulta(
                "DELETE FROM " . Database::tabla('condiciones_envio') . " WHERE id = ?",
                [$id]
            );
            echo json_encode(['success' => true, 'message' => 'Condición eliminada']);
            break;

        // ---- SINCRONIZAR ----
        case 'sync':
            $idERP = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
            $erpSync = new ERPSync();
            $notificaciones = $erpSync->sincronizar($idERP);

            echo json_encode([
                'success' => true,
                'data'    => $notificaciones,
                'total'   => count($notificaciones),
                'message' => count($notificaciones) . ' notificaciones generadas'
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Acción no válida: ' . $action]);
            break;
    }

} catch (\Exception $e) {
    $logger->error('ERP', 'error', $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Error interno del servidor']);
}