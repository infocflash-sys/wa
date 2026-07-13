<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE LOGGER - Sistema de registro de actividades
 * ---------------------------------------------------------------------------
 * 
 * Registra eventos, errores y actividades del sistema en archivos de log
 * y en la base de datos. Soporta múltiples niveles de severidad.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class Logger
{
    /**
     * Niveles de log con su prioridad numérica
     */
    private const NIVELES = [
        'DEBUG'    => 0,
        'INFO'     => 1,
        'WARNING'  => 2,
        'ERROR'    => 3,
        'CRITICAL' => 4
    ];

    /**
     * @var string Ruta del archivo de log actual
     */
    private string $archivoLog;

    /**
     * @var int Nivel mínimo para registrar en archivo
     */
    private int $nivelMinimo;

    /**
     * @var Logger|null Instancia única
     */
    private static ?Logger $instancia = null;

    /**
     * Constructor privado
     */
    private function __construct()
    {
        $this->nivelMinimo = self::NIVELES[LOG_LEVEL] ?? 1;
        $this->archivoLog = LOGS_PATH . date('Y-m-d') . '.log';
        $this->rotarLogSiEsNecesario();
    }

    /**
     * Obtener instancia única
     *
     * @return Logger
     */
    public static function obtenerInstancia(): Logger
    {
        if (self::$instancia === null) {
            self::$instancia = new self();
        }
        return self::$instancia;
    }

    /**
     * Registra un mensaje de log
     *
     * @param string $nivel Nivel de severidad
     * @param string $modulo Módulo que genera el log
     * @param string $accion Acción realizada
     * @param string $mensaje Descripción del evento
     * @param array|null $datosExtra Datos adicionales (opcional)
     * @param int|null $idUsuario ID del usuario (opcional)
     * @return bool
     */
    public function log(
        string $nivel,
        string $modulo,
        string $accion,
        string $mensaje,
        ?array $datosExtra = null,
        ?int $idUsuario = null
    ): bool {
        $nivel = strtoupper($nivel);

        // Verificar si el nivel es válido
        if (!isset(self::NIVELES[$nivel])) {
            $nivel = 'INFO';
        }

        // Verificar si cumple el nivel mínimo
        if (self::NIVELES[$nivel] < $this->nivelMinimo) {
            return false;
        }

        $timestamp = date('Y-m-d H:i:s');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

        // Formatear para archivo de log
        $lineaLog = sprintf(
            "[%s] [%s] [%s] [%s] %s | IP: %s | UA: %s%s",
            $timestamp,
            $nivel,
            $modulo,
            $accion,
            $mensaje,
            $ip,
            $userAgent,
            $datosExtra ? ' | Datos: ' . json_encode($datosExtra, JSON_UNESCAPED_UNICODE) : ''
        );

        // Escribir en archivo
        $escrito = $this->escribirArchivo($lineaLog);

        // Escribir en BD (si está disponible)
        $this->escribirBD($nivel, $modulo, $accion, $mensaje, $datosExtra, $ip, $idUsuario, $userAgent);

        return $escrito;
    }

    /**
     * Métodos shorthand para cada nivel
     */
    public function debug(string $modulo, string $accion, string $mensaje, ?array $datos = null): void
    {
        $this->log('DEBUG', $modulo, $accion, $mensaje, $datos);
    }

    public function info(string $modulo, string $accion, string $mensaje, ?array $datos = null): void
    {
        $this->log('INFO', $modulo, $accion, $mensaje, $datos);
    }

    public function warning(string $modulo, string $accion, string $mensaje, ?array $datos = null): void
    {
        $this->log('WARNING', $modulo, $accion, $mensaje, $datos);
    }

    public function error(string $modulo, string $accion, string $mensaje, ?array $datos = null): void
    {
        $this->log('ERROR', $modulo, $accion, $mensaje, $datos);
    }

    public function critical(string $modulo, string $accion, string $mensaje, ?array $datos = null): void
    {
        $this->log('CRITICAL', $modulo, $accion, $mensaje, $datos);
    }

    /**
     * Escribe una línea en el archivo de log
     *
     * @param string $linea
     * @return bool
     */
    private function escribirArchivo(string $linea): bool
    {
        if (!LOG_ENABLED) {
            return false;
        }

        try {
            $escrito = file_put_contents(
                $this->archivoLog,
                $linea . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
            return $escrito !== false;
        } catch (\Exception $e) {
            error_log('[Logger] Error escribiendo archivo de log: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Escribe el log en la base de datos
     *
     * @param string $nivel
     * @param string $modulo
     * @param string $accion
     * @param string $mensaje
     * @param array|null $datosExtra
     * @param string $ip
     * @param int|null $idUsuario
     * @param string $userAgent
     * @return void
     */
    private function escribirBD(
        string $nivel,
        string $modulo,
        string $accion,
        string $mensaje,
        ?array $datosExtra,
        string $ip,
        ?int $idUsuario,
        string $userAgent
    ): void {
        try {
            $db = Database::obtenerInstancia();
            $db->consulta(
                "INSERT INTO " . Database::tabla('logs') . " 
                (nivel, modulo, accion, mensaje, datos_extra, ip_origen, id_usuario, user_agent, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $nivel,
                    $modulo,
                    $accion,
                    $mensaje,
                    $datosExtra ? json_encode($datosExtra, JSON_UNESCAPED_UNICODE) : null,
                    $ip,
                    $idUsuario,
                    $userAgent
                ]
            );
        } catch (\Exception $e) {
            // No podemos loguear el error de log, solo al archivo
            error_log('[Logger] Error escribiendo en BD: ' . $e->getMessage());
        }
    }

    /**
     * Rota el archivo de log si excede el tamaño máximo
     *
     * @return void
     */
    private function rotarLogSiEsNecesario(): void
    {
        if (!LOG_ENABLED) {
            return;
        }

        if (file_exists($this->archivoLog) && filesize($this->archivoLog) > LOG_MAX_SIZE) {
            $archivoRotado = $this->archivoLog . '.' . date('YmdHis') . '.old';
            rename($this->archivoLog, $archivoRotado);
        }
    }

    /**
     * Limpia logs antiguos (mayores a LOG_RETENTION_DAYS días)
     *
     * @return int Cantidad de archivos eliminados
     */
    public function limpiarLogsAntiguos(): int
    {
        $eliminados = 0;
        $archivos = glob(LOGS_PATH . '*.log.*.old');

        foreach ($archivos as $archivo) {
            $tiempoArchivo = filemtime($archivo);
            if ($tiempoArchivo && (time() - $tiempoArchivo) > (LOG_RETENTION_DAYS * 86400)) {
                if (unlink($archivo)) {
                    $eliminados++;
                }
            }
        }

        // También limpiar logs de BD
        try {
            $db = Database::obtenerInstancia();
            $db->consulta(
                "DELETE FROM " . Database::tabla('logs') . " 
                 WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
                [LOG_RETENTION_DAYS]
            );
        } catch (\Exception $e) {
            error_log('[Logger] Error limpiando logs de BD: ' . $e->getMessage());
        }

        return $eliminados;
    }
}