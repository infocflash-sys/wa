<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE ERPSYNC - Sincronización con base de datos del ERP externo
 * ---------------------------------------------------------------------------
 * 
 * Se conecta a la base de datos del ERP, lee registros de envíos según
 * condiciones configuradas, evalúa reglas de negocio y genera notificaciones
 * a enviar por WhatsApp.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class ERPSync
{
    /**
     * @var Database Instancia de BD local
     */
    private Database $db;

    /**
     * @var Logger|null
     */
    private ?Logger $logger;

    /**
     * @var PDO|null Conexión a BD del ERP
     */
    private ?PDO $erpConexion = null;

    /**
     * Constructor
     *
     * @param Database|null $db
     */
    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::obtenerInstancia();
        try {
            $this->logger = Logger::obtenerInstancia();
        } catch (\Exception $e) {
            $this->logger = null;
        }
    }

    /**
     * Conecta a la base de datos del ERP con los datos de configuración
     *
     * @param array $config Configuración ERP (host, puerto, base_datos, usuario, password)
     * @return PDO
     * @throws PDOException
     */
    private function conectarERP(array $config): PDO
    {
        if ($this->erpConexion !== null) {
            return $this->erpConexion;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['puerto'] ?? 3306,
            $config['base_datos']
        );

        try {
            $this->erpConexion = new PDO($dsn, $config['usuario'], $config['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false
            ]);
            return $this->erpConexion;
        } catch (\PDOException $e) {
            if ($this->logger) {
                $this->logger->error('ERPSync', 'conectarERP', 'Error conectando al ERP: ' . $e->getMessage());
            }
            throw $e;
        }
    }

    /**
     * Carga la configuración ERP desde la base de datos local
     *
     * @param int $idConfig ID de configuración (opcional, usa la activa si no se especifica)
     * @return array|null
     */
    public function cargarConfiguracion(int $idConfig = 0): ?array
    {
        try {
            if ($idConfig > 0) {
                $stmt = $this->db->consulta(
                    "SELECT * FROM " . Database::tabla('config_erp') . " WHERE id = ? AND activo = 1",
                    [$idConfig]
                );
            } else {
                $stmt = $this->db->consulta(
                    "SELECT * FROM " . Database::tabla('config_erp') . " WHERE activo = 1 ORDER BY id DESC LIMIT 1"
                );
            }

            $config = $stmt->fetch();
            return $config ?: null;
        } catch (\Exception $e) {
            if ($this->logger) {
                $this->logger->error('ERPSync', 'cargarConfiguracion', $e->getMessage());
            }
            return null;
        }
    }

    /**
     * Carga las condiciones de envío activas para una configuración ERP
     *
     * @param int $idConfigERP ID de configuración ERP
     * @return array
     */
    public function cargarCondiciones(int $idConfigERP): array
    {
        try {
            $stmt = $this->db->consulta(
                "SELECT c.*, d.numero_telefono, d.openwa_session_id 
                 FROM " . Database::tabla('condiciones_envio') . " c
                 JOIN " . Database::tabla('dispositivos') . " d ON c.id_dispositivo = d.id
                 WHERE c.id_config_erp = ? AND c.activo = 1 AND d.activo = 1 AND d.estado = 'conectado'
                 ORDER BY c.prioridad DESC",
                [$idConfigERP]
            );
            return $stmt->fetchAll();
        } catch (\Exception $e) {
            if ($this->logger) {
                $this->logger->error('ERPSync', 'cargarCondiciones', $e->getMessage());
            }
            return [];
        }
    }

    /**
     * Lee registros de envíos desde la tabla del ERP
     *
     * @param PDO $erp Conexión al ERP
     * @param array $config Configuración con nombres de columnas
     * @param int $limite Máximo de registros a leer
     * @return array
     */
    private function leerRegistrosERP(PDO $erp, array $config, int $limite = 500): array
    {
        $columnas = array_filter([
            $config['columna_telefono'],
            $config['columna_estado'],
            $config['columna_pieza'],
            $config['columna_nombre'],
            $config['columna_fecha']
        ]);

        $sql = "SELECT " . implode(', ', $columnas) . " 
                FROM {$config['tabla_envios']}";

        // Condiciones adicionales
        if (!empty($config['where_extra'])) {
            $sql .= " WHERE {$config['where_extra']}";
        }

        $sql .= " LIMIT " . (int)$limite;

        try {
            $stmt = $erp->query($sql);
            return $stmt->fetchAll();
        } catch (\PDOException $e) {
            if ($this->logger) {
                $this->logger->error('ERPSync', 'leerRegistrosERP', $e->getMessage());
            }
            return [];
        }
    }

    /**
     * Verifica si ya se envió un mensaje para una pieza+estado dentro del cooldown
     *
     * @param string $pieza Número de pieza
     * @param string $estado Estado del envío
     * @param int $cooldownHoras Horas de cooldown
     * @return bool True si ya se envió (está en cooldown)
     */
    private function verificarCooldown(string $pieza, string $estado, int $cooldownHoras): bool
    {
        if ($cooldownHoras <= 0) {
            return false;
        }

        try {
            $stmt = $this->db->consulta(
                "SELECT COUNT(*) as total FROM " . Database::tabla('mensajes') . "
                 WHERE referencia_pieza = ? AND estado_envio_erp = ?
                   AND created_at > DATE_SUB(NOW(), INTERVAL ? HOUR)",
                [$pieza, $estado, $cooldownHoras]
            );
            return $stmt->fetch()['total'] > 0;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Evalúa si un registro del ERP coincide con una condición
     *
     * @param array $registro Datos del registro ERP
     * @param array $condicion Condición a evaluar
     * @return bool
     */
    private function evaluarCondicion(array $registro, array $condicion): bool
    {
        $valorReal = $registro[$condicion['columna_estado']] ?? '';
        $valorEsperado = $condicion['estado_erp'];

        return match ($condicion['operador_estado']) {
            '='      => $valorReal === $valorEsperado,
            '!='     => $valorReal !== $valorEsperado,
            'LIKE'   => stripos($valorReal, $valorEsperado) !== false,
            'IN'     => in_array($valorReal, array_map('trim', explode(',', $valorEsperado))),
            'NOT IN' => !in_array($valorReal, array_map('trim', explode(',', $valorEsperado))),
            default  => false
        };
    }

    /**
     * Renderiza una plantilla reemplazando los marcadores con datos del registro
     *
     * @param string $plantilla Plantilla con {marcadores}
     * @param array $registro Datos del registro ERP
     * @param array $config Configuración con nombres de columnas
     * @return string
     */
    private function renderizarPlantilla(string $plantilla, array $registro, array $config): string
    {
        $buscar = [];
        $reemplazar = [];

        // Mapear columnas del ERP a marcadores
        $mapa = [
            '{telefono}' => $config['columna_telefono'],
            '{estado}'   => $config['columna_estado'],
            '{pieza}'    => $config['columna_pieza'],
            '{nombre}'   => $config['columna_nombre'],
            '{fecha}'    => $config['columna_fecha']
        ];

        foreach ($mapa as $marcador => $columna) {
            if ($columna && isset($registro[$columna])) {
                $buscar[] = $marcador;
                $reemplazar[] = $registro[$columna];
            }
        }

        return str_replace($buscar, $reemplazar, $plantilla);
    }

    /**
     * Genera el texto del menú con historial de estados (opcional)
     *
     * @param string $pieza Número de pieza
     * @return string
     */
    private function generarHistorialEstados(string $pieza): string
    {
        try {
            $stmt = $this->db->consulta(
                "SELECT estado_envio_erp, created_at 
                 FROM " . Database::tabla('mensajes') . "
                 WHERE referencia_pieza = ? AND estado = 'enviado'
                 ORDER BY created_at DESC LIMIT 10",
                [$pieza]
            );

            $historial = $stmt->fetchAll();
            if (empty($historial)) {
                return '';
            }

            $texto = "\n\n📦 *Historial de estados:*\n";
            foreach ($historial as $h) {
                $fecha = date('d/m H:i', strtotime($h['created_at']));
                $texto .= "▸ {$fecha} - {$h['estado_envio_erp']}\n";
            }

            return $texto;
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Registra un mensaje en la base de datos local
     *
     * @param int $idDispositivo ID del dispositivo
     * @param string $telefono Número destino
     * @param string $nombre Nombre del destino
     * @param string $mensajeOriginal Mensaje antes de ofuscar
     * @param string $mensajeEnviado Mensaje con ofuscación
     * @param string $pieza Número de pieza
     * @param string $estadoERP Estado del ERP
     * @param string $tipo Tipo de mensaje
     * @return int ID del mensaje insertado
     */
    public function registrarMensaje(
        int $idDispositivo,
        string $telefono,
        string $nombre,
        string $mensajeOriginal,
        string $mensajeEnviado,
        string $pieza,
        string $estadoERP,
        string $tipo = 'automatico'
    ): int {
        $this->db->consulta(
            "INSERT INTO " . Database::tabla('mensajes') . " 
            (id_dispositivo, telefono_destino, nombre_destino, mensaje_original, mensaje_enviado,
             tipo, referencia_pieza, estado_envio_erp, estado, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', NOW())",
            [$idDispositivo, $telefono, $nombre, $mensajeOriginal, $mensajeEnviado,
             $tipo, $pieza, $estadoERP]
        );

        return (int)$this->db->ultimoId();
    }

    /**
     * Actualiza el contador de mensajes del dispositivo
     *
     * @param int $idDispositivo
     * @return void
     */
    public function actualizarContadoresDispositivo(int $idDispositivo): void
    {
        $this->db->consulta(
            "UPDATE " . Database::tabla('dispositivos') . " 
             SET mensajes_hoy = mensajes_hoy + 1,
                 mensajes_totales = mensajes_totales + 1,
                 fecha_ultimo_mensaje = NOW()
             WHERE id = ?",
            [$idDispositivo]
        );
    }

    /**
     * Método principal: ejecuta el ciclo completo de sincronización
     *
     * @param int $idConfig ID de configuración ERP (opcional)
     * @return array Notificaciones generadas para enviar
     */
    public function sincronizar(int $idConfig = 0): array
    {
        $notificaciones = [];

        // 1. Cargar configuración ERP
        $config = $this->cargarConfiguracion($idConfig);
        if ($config === null) {
            if ($this->logger) {
                $this->logger->warning('ERPSync', 'sincronizar', 'No hay configuración ERP activa');
            }
            return $notificaciones;
        }

        // 2. Cargar condiciones de envío
        $condiciones = $this->cargarCondiciones((int)$config['id']);
        if (empty($condiciones)) {
            if ($this->logger) {
                $this->logger->info('ERPSync', 'sincronizar', 'No hay condiciones activas para esta configuración');
            }
            return $notificaciones;
        }

        // 3. Conectar al ERP
        try {
            $erp = $this->conectarERP($config);
        } catch (\Exception $e) {
            if ($this->logger) {
                $this->logger->error('ERPSync', 'sincronizar', 'No se pudo conectar al ERP: ' . $e->getMessage());
            }
            return $notificaciones;
        }

        // 4. Leer registros del ERP
        $registros = $this->leerRegistrosERP($erp, $config);
        if (empty($registros)) {
            if ($this->logger) {
                $this->logger->info('ERPSync', 'sincronizar', 'No se encontraron registros en el ERP');
            }
            return $notificaciones;
        }

        // 5. Evaluar cada registro contra las condiciones
        foreach ($registros as $registro) {
            $telefono = $registro[$config['columna_telefono']] ?? '';
            $pieza    = $registro[$config['columna_pieza']] ?? '';
            $nombre   = $registro[$config['columna_nombre']] ?? '';

            if (empty($telefono) || empty($pieza)) {
                continue;
            }

            foreach ($condiciones as $condicion) {
                // Evaluar si el estado coincide
                if (!$this->evaluarCondicion($registro, $condicion)) {
                    continue;
                }

                // Verificar cooldown
                if ($this->verificarCooldown($pieza, $condicion['estado_erp'], (int)$condicion['cooldown_horas'])) {
                    continue;
                }

                // Renderizar plantilla
                $mensaje = $this->renderizarPlantilla($condicion['plantilla_mensaje'], $registro, $config);

                // Agregar historial si está configurado
                if (!empty($condicion['incluir_historial'])) {
                    $mensaje .= $this->generarHistorialEstados($pieza);
                }

                // Agregar a la cola de notificaciones
                $notificaciones[] = [
                    'id_dispositivo'    => (int)$condicion['id_dispositivo'],
                    'session_id'        => $condicion['openwa_session_id'],
                    'telefono'          => $telefono,
                    'nombre'            => $nombre,
                    'pieza'             => $pieza,
                    'estado_erp'        => $condicion['estado_erp'],
                    'mensaje_original'  => $mensaje,
                    'id_condicion'      => (int)$condicion['id'],
                    'id_config_erp'     => (int)$config['id']
                ];

                // Solo la primera condición que coincida por registro
                break;
            }
        }

        // 6. Actualizar fecha de última sincronización
        try {
            $this->db->consulta(
                "UPDATE " . Database::tabla('config_erp') . " 
                 SET ultima_sincronizacion = NOW() WHERE id = ?",
                [(int)$config['id']]
            );
        } catch (\Exception $e) {
            // No crítico
        }

        if ($this->logger) {
            $this->logger->info('ERPSync', 'sincronizar', 
                "Sincronización completada: " . count($notificaciones) . " notificaciones generadas",
                ['total_registros' => count($registros)]
            );
        }

        return $notificaciones;
    }

    /**
     * Cierra la conexión al ERP
     */
    public function __destruct()
    {
        $this->erpConexion = null;
    }
}