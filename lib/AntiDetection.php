<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE ANTIDETECTION - Ofuscación y humanización de mensajes
 * ---------------------------------------------------------------------------
 * 
 * Aplica técnicas para evitar la detección por parte de Meta:
 * - Delay variable entre envíos
 * - Humanización: selección aleatoria de plantillas
 * - Reemplazo de palabras con sinónimos
 * - Reordenamiento de palabras
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class AntiDetection
{
    /**
     * @var Database Instancia de base de datos
     */
    private Database $db;

    /**
     * @var array Cache de configuración
     */
    private array $config = [];

    /**
     * @var array Cache de sinónimos
     */
    private array $sinonimosCache = [];

    /**
     * @var array Cache de plantillas
     */
    private array $plantillasCache = [];

    /**
     * Constructor
     *
     * @param Database|null $db
     */
    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::obtenerInstancia();
    }

    /**
     * Carga la configuración desde la base de datos
     *
     * @return array
     */
    public function cargarConfiguracion(): array
    {
        if (!empty($this->config)) {
            return $this->config;
        }

        try {
            $stmt = $this->db->consulta(
                "SELECT clave, valor, tipo FROM " . Database::tabla('configuracion')
            );

            while ($fila = $stmt->fetch()) {
                $this->config[$fila['clave']] = match ($fila['tipo']) {
                    'int'  => (int) $fila['valor'],
                    'bool' => in_array($fila['valor'], ['1', 1, 'true', true], true),
                    'json' => json_decode($fila['valor'], true) ?? $fila['valor'],
                    default => $fila['valor']
                };
            }
        } catch (\Exception $e) {
            // Valores por defecto si no hay BD
            $this->config = [
                'delay_min'           => DEFAULT_DELAY_MIN,
                'delay_max'           => DEFAULT_DELAY_MAX,
                'humanizar_mensajes'  => DEFAULT_HUMANIZE,
                'reemplazar_sinonimos' => DEFAULT_SYNONYM_REPLACE,
                'reordenar_palabras'   => DEFAULT_WORD_REORDER
            ];
        }

        return $this->config;
    }

    /**
     * Calcula un delay aleatorio entre el mínimo y máximo configurado
     *
     * @param array|null $c Configuración (opcional)
     * @return int Segundos de delay
     */
    public function calcularDelay(?array $c = null): int
    {
        $c = $c ?? $this->cargarConfiguracion();
        $min = max(1, (int)($c['delay_min'] ?? DEFAULT_DELAY_MIN));
        $max = max($min, (int)($c['delay_max'] ?? DEFAULT_DELAY_MAX));
        return random_int($min, $max);
    }

    /**
     * Aplica el delay durmiendo el script
     *
     * @return int Segundos dormidos
     */
    public function aplicarDelay(): int
    {
        $segundos = $this->calcularDelay();
        sleep($segundos);
        return $segundos;
    }

    /**
     * Obtiene plantillas de mensajes desde la base de datos
     *
     * @param string|null $categoria Filtrar por categoría (opcional)
     * @return array
     */
    public function obtenerPlantillas(?string $categoria = null): array
    {
        $key = $categoria ?? '__todas__';
        if (isset($this->plantillasCache[$key])) {
            return $this->plantillasCache[$key];
        }

        $sql = "SELECT contenido FROM " . Database::tabla('plantillas') . " WHERE activo = 1";
        $params = [];

        if ($categoria !== null) {
            $sql .= " AND categoria = ?";
            $params[] = $categoria;
        }

        $sql .= " ORDER BY RAND() LIMIT 500";

        try {
            $stmt = $this->db->consulta($sql, $params);
            $this->plantillasCache[$key] = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Exception $e) {
            $this->plantillasCache[$key] = [];
        }

        return $this->plantillasCache[$key];
    }

    /**
     * Selecciona una plantilla aleatoria
     *
     * @param string|null $categoria
     * @return string
     */
    public function seleccionarPlantilla(?string $categoria = null): string
    {
        $plantillas = $this->obtenerPlantillas($categoria);

        if (empty($plantillas)) {
            // Plantilla por defecto
            return 'Hola {nombre}, te informamos sobre tu envío {pieza}. Estado actual: {estado}.';
        }

        return $plantillas[array_rand($plantillas)];
    }

    /**
     * Reemplaza los marcadores {nombre}, {pieza}, {estado} en una plantilla
     *
     * @param string $plantilla Plantilla con marcadores
     * @param array $data Datos para reemplazar
     * @return string
     */
    public function reemplazarMarcadores(string $plantilla, array $data): string
    {
        $buscar = [];
        $reemplazar = [];

        foreach ($data as $key => $value) {
            $buscar[] = '{' . $key . '}';
            $reemplazar[] = $value;
        }

        return str_replace($buscar, $reemplazar, $plantilla);
    }

    /**
     * Carga los sinónimos desde la base de datos
     *
     * @return array [palabra_original => [sinonimo1, sinonimo2, ...]]
     */
    public function cargarSinonimos(): array
    {
        if (!empty($this->sinonimosCache)) {
            return $this->sinonimosCache;
        }

        try {
            $stmt = $this->db->consulta(
                "SELECT palabra_original, sinonimo FROM " . Database::tabla('sinonimos') . " WHERE activo = 1"
            );

            while ($fila = $stmt->fetch()) {
                $p = mb_strtolower($fila['palabra_original'], 'UTF-8');
                $this->sinonimosCache[$p][] = $fila['sinonimo'];
            }
        } catch (\Exception $e) {
            $this->sinonimosCache = [];
        }

        return $this->sinonimosCache;
    }

    /**
     * Aplica reemplazo de sinónimos al mensaje
     *
     * @param string $msg Mensaje original
     * @param array|null $sin Sinónimos (opcional, carga automática)
     * @return array [cantidad_reemplazos, mensaje_modificado]
     */
    public function aplicarSinonimos(string $msg, ?array $sin = null): array
    {
        $sin = $sin ?? $this->cargarSinonimos();
        if (empty($sin)) {
            return [0, $msg];
        }

        $reemplazos = 0;

        // Dividir en palabras respetando signos de puntuación
        $palabras = preg_split('/(\s+|[.,;:!?()\'\-]+)/u', $msg, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($palabras as $i => $pal) {
            $palLower = mb_strtolower(trim($pal), 'UTF-8');
            if ($palLower === '' || !isset($sin[$palLower]) || random_int(1, 100) > 60) {
                continue; // 60% de probabilidad de aplicar
            }

            $sinonimo = $sin[$palLower][array_rand($sin[$palLower])];

            // Preservar mayúsculas
            if (mb_strtoupper($pal, 'UTF-8') === $pal) {
                $sinonimo = mb_strtoupper($sinonimo, 'UTF-8');
            } elseif (mb_ucfirst($pal, 'UTF-8') === $pal) {
                $sinonimo = mb_ucfirst($sinonimo, 'UTF-8');
            }

            $palabras[$i] = $sinonimo;
            $reemplazos++;
        }

        return [$reemplazos, implode('', $palabras)];
    }

    /**
     * Reordena palabras dentro de cada oración (opcional)
     *
     * @param string $msg Mensaje original
     * @param float $intensidad 0.0 a 1.0 (probabilidad de reordenar cada oración)
     * @return array [cantidad_oraciones_reordenadas, mensaje_modificado]
     */
    public function reordenarPalabras(string $msg, float $intensidad = 0.3): array
    {
        $modificadas = 0;

        // Dividir en oraciones
        $oraciones = preg_split('/([.!?]+)/u', $msg, -1, PREG_SPLIT_DELIM_CAPTURE);

        for ($i = 0; $i < count($oraciones); $i += 2) {
            if (!isset($oraciones[$i]) || trim($oraciones[$i]) === '') {
                continue;
            }

            // Probabilidad de reordenar según intensidad
            if (mt_rand() / mt_getrandmax() > $intensidad) {
                continue;
            }

            $palabras = preg_split('/\s+/u', trim($oraciones[$i]));
            if (count($palabras) < 4) {
                continue; // No reordenar oraciones muy cortas
            }

            // Mezclar palabras intermedias (no la primera ni última)
            $intermedias = array_slice($palabras, 1, -1);
            if (count($intermedias) < 2) {
                continue;
            }

            shuffle($intermedias);
            $palabras = [$palabras[0], ...$intermedias, $palabras[count($palabras) - 1]];
            $oraciones[$i] = implode(' ', $palabras);
            $modificadas++;
        }

        return [$modificadas, implode('', $oraciones)];
    }

    /**
     * Método principal: aplica todas las reglas de ofuscación al mensaje
     *
     * @param string $mensaje Mensaje original
     * @param array $datos Datos para marcadores {nombre}, {pieza}, {estado}
     * @param array $cfg Configuración override (opcional)
     * @return array Mensaje ofuscado con metadatos
     * @throws InvalidArgumentException
     */
    public function ofuscar(string $mensaje, array $datos = [], array $cfg = []): array
    {
        if (trim($mensaje) === '') {
            throw new \InvalidArgumentException('El mensaje no puede estar vacío.');
        }

        $cfg = array_merge($this->cargarConfiguracion(), $cfg);
        $reglasAplicadas = [];
        $stats = [
            'original_len' => mb_strlen($mensaje, 'UTF-8'),
            'final_len'    => 0,
            'humanizado'   => false,
            'sinonimos'    => 0,
            'reordenado'   => 0
        ];

        // 1. HUMANIZACIÓN: reemplazar con plantilla si está activado
        if (!empty($cfg['humanizar_mensajes'])) {
            $plantilla = $this->seleccionarPlantilla($cfg['categoria'] ?? null);
            $mensaje = $this->reemplazarMarcadores($plantilla, $datos);
            $reglasAplicadas[] = 'humanizado';
            $stats['humanizado'] = true;
        }

        // 2. REEMPLAZO DE SINÓNIMOS
        if (!empty($cfg['reemplazar_sinonimos'])) {
            [$r, $mensaje] = $this->aplicarSinonimos($mensaje);
            if ($r > 0) {
                $reglasAplicadas[] = "sinonimos:{$r}";
                $stats['sinonimos'] = $r;
            }
        }

        // 3. REORDENAMIENTO DE PALABRAS
        if (!empty($cfg['reordenar_palabras'])) {
            $intensidad = (float)($cfg['intensidad_reordenar'] ?? 0.3);
            [$r, $mensaje] = $this->reordenarPalabras($mensaje, $intensidad);
            if ($r > 0) {
                $reglasAplicadas[] = "reordenado:{$r}";
                $stats['reordenado'] = $r;
            }
        }

        $stats['final_len'] = mb_strlen($mensaje, 'UTF-8');

        return [
            'mensaje_ofuscado'  => $mensaje,
            'delay_sugerido'    => $this->calcularDelay($cfg),
            'reglas_aplicadas'  => $reglasAplicadas,
            'estadisticas'      => $stats
        ];
    }

    /**
     * Versión simplificada que solo devuelve el mensaje ofuscado
     *
     * @param string $mensaje
     * @param array $datos
     * @param array $cfg
     * @return string
     */
    public function ofuscarSimple(string $mensaje, array $datos = [], array $cfg = []): string
    {
        return $this->ofuscar($mensaje, $datos, $cfg)['mensaje_ofuscado'];
    }

    /**
     * Limpia las caches internas
     *
     * @return void
     */
    public function limpiarCache(): void
    {
        $this->config = [];
        $this->sinonimosCache = [];
        $this->plantillasCache = [];
    }
}