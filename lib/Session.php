<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE SESSION - Gestión segura de sesiones PHP
 * ---------------------------------------------------------------------------
 * 
 * Maneja la autenticación de usuarios, control de acceso y seguridad
 * de sesiones con regeneración de ID, CSRF tokens y protección
 * contra fuerza bruta.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class Session
{
    /**
     * @var Session|null Instancia única
     */
    private static ?Session $instancia = null;

    /**
     * Constructor privado - inicia la sesión si no está activa
     */
    private function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            // Configurar cookie de sesión segura
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path'     => '/',
                'domain'   => $_SERVER['HTTP_HOST'] ?? '',
                'secure'   => isset($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
            session_name('WA_SESSION');
            session_start();
        }

        // Regenerar ID periódicamente para prevenir session fixation
        if (!isset($_SESSION['_ultima_regeneracion']) || 
            (time() - $_SESSION['_ultima_regeneracion']) > 300) {
            $this->regenerarId();
        }
    }

    /**
     * Obtener instancia única
     *
     * @return Session
     */
    public static function obtenerInstancia(): Session
    {
        if (self::$instancia === null) {
            self::$instancia = new self();
        }
        return self::$instancia;
    }

    /**
     * Verifica si el usuario está autenticado
     *
     * @return bool
     */
    public function estaAutenticado(): bool
    {
        return isset($_SESSION['usuario_id']) && 
               isset($_SESSION['autenticado']) && 
               $_SESSION['autenticado'] === true;
    }

    /**
     * Inicia sesión para un usuario
     *
     * @param array $usuario Datos del usuario (id, nombre, email, rol)
     * @return void
     */
    public function iniciarSesion(array $usuario): void
    {
        $this->regenerarId();

        $_SESSION['usuario_id']    = (int)$usuario['id'];
        $_SESSION['usuario_nombre'] = $usuario['nombre'];
        $_SESSION['usuario_email']  = $usuario['email'];
        $_SESSION['usuario_rol']    = $usuario['rol'];
        $_SESSION['autenticado']    = true;
        $_SESSION['inicio_sesion']  = time();
        $_SESSION['ip']             = $this->getIp();
        $_SESSION['user_agent']     = $_SERVER['HTTP_USER_AGENT'] ?? '';
    }

    /**
     * Cierra la sesión del usuario
     *
     * @return void
     */
    public function cerrarSesion(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

    /**
     * Obtiene un valor de la sesión
     *
     * @param string $clave
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     */
    public function get(string $clave, mixed $default = null): mixed
    {
        return $_SESSION[$clave] ?? $default;
    }

    /**
     * Establece un valor en la sesión
     *
     * @param string $clave
     * @param mixed $valor
     * @return void
     */
    public function set(string $clave, mixed $valor): void
    {
        $_SESSION[$clave] = $valor;
    }

    /**
     * Elimina un valor de la sesión
     *
     * @param string $clave
     * @return void
     */
    public function eliminar(string $clave): void
    {
        unset($_SESSION[$clave]);
    }

    /**
     * Genera un token CSRF y lo almacena en sesión
     *
     * @return string Token generado
     */
    public function generarCsrfToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $_SESSION[CSRF_TOKEN_NAME] = $token;
        return $token;
    }

    /**
     * Obtiene el token CSRF actual o genera uno nuevo
     *
     * @return string
     */
    public function getCsrfToken(): string
    {
        if (!isset($_SESSION[CSRF_TOKEN_NAME])) {
            return $this->generarCsrfToken();
        }
        return $_SESSION[CSRF_TOKEN_NAME];
    }

    /**
     * Valida un token CSRF
     *
     * @param string $token Token a validar
     * @return bool
     */
    public function validarCsrfToken(string $token): bool
    {
        if (!isset($_SESSION[CSRF_TOKEN_NAME])) {
            return false;
        }
        return hash_equals($_SESSION[CSRF_TOKEN_NAME], $token);
    }

    /**
     * Verifica si el usuario tiene un rol específico
     *
     * @param string $rol Rol requerido
     * @return bool
     */
    public function tieneRol(string $rol): bool
    {
        return $this->estaAutenticado() && $_SESSION['usuario_rol'] === $rol;
    }

    /**
     * Verifica intentos de login fallidos (protección fuerza bruta)
     *
     * @return bool True si está bloqueado
     */
    public function estaBloqueado(): bool
    {
        $intentos = $_SESSION['_login_intentos'] ?? 0;
        $ultimoIntento = $_SESSION['_ultimo_intento'] ?? 0;

        if ($intentos >= MAX_LOGIN_ATTEMPTS) {
            if ((time() - $ultimoIntento) < LOGIN_TIMEOUT) {
                return true;
            }
            // Resetear después del timeout
            unset($_SESSION['_login_intentos']);
            unset($_SESSION['_ultimo_intento']);
        }
        return false;
    }

    /**
     * Registra un intento de login fallido
     *
     * @return void
     */
    public function registrarIntentoFallido(): void
    {
        $_SESSION['_login_intentos'] = ($_SESSION['_login_intentos'] ?? 0) + 1;
        $_SESSION['_ultimo_intento'] = time();
    }

    /**
     * Resetea los intentos de login fallidos
     *
     * @return void
     */
    public function resetearIntentos(): void
    {
        unset($_SESSION['_login_intentos']);
        unset($_SESSION['_ultimo_intento']);
    }

    /**
     * Regenera el ID de sesión de forma segura
     *
     * @return void
     */
    private function regenerarId(): void
    {
        session_regenerate_id(true);
        $_SESSION['_ultima_regeneracion'] = time();
    }

    /**
     * Obtiene la IP real del usuario considerando proxies
     *
     * @return string
     */
    private function getIp(): string
    {
        $headers = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR'
        ];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = $_SERVER[$header];
                // Si hay múltiples IPs (proxy chain), tomar la primera
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
    }

    /**
     * Mensaje flash: mensaje de una sola lectura (para notificaciones)
     *
     * @param string $tipo success|error|warning|info
     * @param string $mensaje Contenido del mensaje
     * @return void
     */
    public function flash(string $tipo, string $mensaje): void
    {
        $_SESSION['_flash'][] = [
            'tipo'    => $tipo,
            'mensaje' => $mensaje,
            'tiempo'  => time()
        ];
    }

    /**
     * Obtiene y limpia los mensajes flash
     *
     * @return array
     */
    public function getFlash(): array
    {
        $flash = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $flash;
    }
}