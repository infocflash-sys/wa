<?php
// ---------------------------------------------------------------------------
// API DE AUTENTICACION - Inicio de sesion, cierre y verificacion
// ---------------------------------------------------------------------------

define('WA_ACCESS', true);
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once LIB_PATH . 'Session.php';
require_once LIB_PATH . 'Validator.php';
require_once LIB_PATH . 'Database.php';
require_once LIB_PATH . 'Logger.php';


// ---------------------------------------------------------------------------
// INICIALIZACION DE SERVICIOS
// ---------------------------------------------------------------------------

$session  = Session::obtenerInstancia();
$db       = Database::obtenerInstancia();
$logger   = Logger::obtenerInstancia();
$validate = new Validator();

// ---------------------------------------------------------------------------
// CABECERAS DE RESPUESTA
// ---------------------------------------------------------------------------

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// ---------------------------------------------------------------------------
// FUNCION AUXILIAR - Respuesta JSON unificada
// ---------------------------------------------------------------------------

/**
 * Genera y envia una respuesta JSON estandarizada al cliente.
 *
 * @param bool       $success Indica si la operacion fue exitosa
 * @param mixed      $data    Datos de respuesta
 * @param string|null $error   Mensaje de error
 * @param int        $status  Codigo HTTP
 * @return void
 */
function jsonResponse(bool $success, mixed $data = null, ?string $error = null, int $status = 200): void
{
    http_response_code($status);
    echo json_encode([
        'success' => $success,
        'data'    => $data,
        'error'   => $error
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------------------------------------------------------------------------
// ENRUTADOR DE ACCIONES
// ---------------------------------------------------------------------------

$action = $_GET['action'] ?? '';

switch ($action) {

    // ======================================================================
    // POST ?action=login  -  Iniciar sesion
    // ======================================================================
    case 'login':
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            jsonResponse(false, null, 'Metodo HTTP no permitido. Use POST.', 405);
        }

        $email = Validator::sanitize($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        $reglas = ['email' => 'requerido|email', 'password' => 'requerido'];
        $errores = $validate->validar($reglas, ['email' => $email, 'password' => $password]);

        if (!$validate->esValido()) {
            jsonResponse(false, null, reset($errores), 422);
        }

        if ($session->estaBloqueado()) {
            $logger->warning('Auth', 'Login bloqueado', 'Demasiados intentos fallidos. Espere 15 minutos.');
            jsonResponse(false, null, 'Demasiados intentos fallidos. Espere 15 minutos.', 429);
        }

        try {
            $stmt = $db->consulta(
                'SELECT id, nombre, email, password, rol, activo FROM ' . Database::tabla('usuarios') . ' WHERE email = :email LIMIT 1',
                [':email' => $email]
            );
            $usuario = $stmt->fetch();
        } catch (\PDOException $e) {
            $logger->error('Auth', 'Error BD', 'Error al consultar usuario: ' . $e->getMessage());
            jsonResponse(false, null, 'Error interno del servidor.', 500);
        }

        if (!$usuario) {
            $session->registrarIntentoFallido();
            $logger->warning('Auth', 'Login fallido', 'Email no registrado: ' . $email);
            jsonResponse(false, null, 'Credenciales invalidas.', 401);
        }

        if (!(bool)$usuario['activo']) {
            $logger->warning('Auth', 'Login bloqueado', 'Cuenta desactivada: ' . $email);
            jsonResponse(false, null, 'La cuenta esta desactivada. Contacte al administrador.', 403);
        }

        if (!password_verify($password, $usuario['password'])) {
            $session->registrarIntentoFallido();
            $logger->warning('Auth', 'Login fallido', 'Contrasena incorrecta para: ' . $email);
            jsonResponse(false, null, 'Credenciales invalidas.', 401);
        }

        $session->resetearIntentos();
        $session->iniciarSesion([
            'id'     => $usuario['id'],
            'nombre' => $usuario['nombre'],
            'email'  => $usuario['email'],
            'rol'    => $usuario['rol']
        ]);

        $logger->info('Auth', 'Login exitoso', 'Usuario ' . $usuario['email'] . ' inicio sesion.', [
            'usuario_id' => $usuario['id'],
            'rol'        => $usuario['rol']
        ]);

        unset($usuario['password']);
        jsonResponse(true, [
            'usuario' => [
                'id'     => (int)$usuario['id'],
                'nombre' => $usuario['nombre'],
                'email'  => $usuario['email'],
                'rol'    => $usuario['rol']
            ]
        ], null);
        break;

    // ======================================================================
    // GET ?action=logout  -  Cerrar sesion
    // ======================================================================
    case 'logout':
        $emailUsuario = $session->get('usuario_email', 'desconocido');
        $session->cerrarSesion();

        $logger->info('Auth', 'Logout', 'Sesion cerrada correctamente.');
        jsonResponse(true, ['mensaje' => 'Sesion cerrada correctamente.'], null);
        break;

    // ======================================================================
    // GET ?action=check  -  Verificar si hay sesion activa
    // ======================================================================
    case 'check':
        $autenticado = $session->estaAutenticado();

        if ($autenticado) {
            jsonResponse(true, [
                'autenticado' => true,
                'usuario'     => [
                    'id'     => $session->get('usuario_id'),
                    'nombre' => $session->get('usuario_nombre'),
                    'email'  => $session->get('usuario_email'),
                    'rol'    => $session->get('usuario_rol')
                ],
                'inicio_sesion' => date('Y-m-d H:i:s', $session->get('inicio_sesion', 0))
            ], null);
        } else {
            jsonResponse(true, [
                'autenticado' => false,
                'usuario'     => null
            ], null);
        }
        break;

    // ======================================================================
    // GET ?action=csrf  -  Obtener token CSRF
    // ======================================================================
    case 'csrf':
        $token = $session->getCsrfToken();
        jsonResponse(true, [
            'token' => $token,
            'name'  => CSRF_TOKEN_NAME
        ], null);
        break;

    // ======================================================================
    // DEFAULT  -  Accion no reconocida
    // ======================================================================
    default:
        jsonResponse(false, null, 'Accion no valida. Use: login, logout, check, csrf.', 400);
        break;
}
