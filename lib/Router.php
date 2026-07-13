<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE ROUTER - Enrutador simple para la aplicación
 * ---------------------------------------------------------------------------
 * 
 * Registra rutas GET/POST, resuelve la URL actual, extrae parámetros
 * y carga el controlador/vista correspondiente.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class Router
{
    /**
     * @var array Rutas registradas [método][patrón] => callable
     */
    private array $rutas = [];

    /**
     * @var string Prefijo base de URL (para subdirectorios)
     */
    private string $basePath = '';

    /**
     * Constructor
     *
     * @param string $basePath Prefijo de URL (ej: /comunicacion-wa)
     */
    public function __construct(string $basePath = '')
    {
        $this->basePath = rtrim($basePath, '/');
    }

    /**
     * Registra una ruta GET
     *
     * @param string $patron Patrón de URL (ej: /dispositivos/{id})
     * @param callable|string $accion Función o "Controlador@metodo"
     * @return void
     */
    public function get(string $patron, callable|string $accion): void
    {
        $this->rutas['GET'][$patron] = $accion;
    }

    /**
     * Registra una ruta POST
     *
     * @param string $patron Patrón de URL
     * @param callable|string $accion Función o "Controlador@metodo"
     * @return void
     */
    public function post(string $patron, callable|string $accion): void
    {
        $this->rutas['POST'][$patron] = $accion;
    }

    /**
     * Resuelve la ruta actual y ejecuta la acción correspondiente
     *
     * @return mixed Resultado de la acción ejecutada
     */
    public function resolver(): mixed
    {
        $metodo = $_SERVER['REQUEST_METHOD'];
        $uri = $this->obtenerUri();

        // Soporte para método override via POST
        if ($metodo === 'POST' && isset($_POST['_method'])) {
            $metodo = strtoupper($_POST['_method']);
        }

        // Buscar en rutas registradas
        if (isset($this->rutas[$metodo])) {
            foreach ($this->rutas[$metodo] as $patron => $accion) {
                $params = $this->coincidePatron($patron, $uri);
                if ($params !== false) {
                    return $this->ejecutarAccion($accion, $params);
                }
            }
        }

        // No encontrada -> 404
        return $this->manejar404($uri);
    }

    /**
     * Obtiene la URI limpia (sin query string ni base path)
     *
     * @return string
     */
    private function obtenerUri(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        
        // Eliminar query string
        if (($pos = strpos($uri, '?')) !== false) {
            $uri = substr($uri, 0, $pos);
        }

        // Eliminar base path
        if ($this->basePath && strpos($uri, $this->basePath) === 0) {
            $uri = substr($uri, strlen($this->basePath));
        }

        // Normalizar: asegurar que empiece con /
        $uri = '/' . ltrim($uri, '/');
        
        return $uri;
    }

    /**
     * Verifica si un patrón coincide con la URI y extrae parámetros
     *
     * @param string $patron Patrón con {parametros}
     * @param string $uri URI a comparar
     * @return array|false Array con parámetros o false si no coincide
     */
    private function coincidePatron(string $patron, string $uri): array|false
    {
        // Convertir {param} a grupos nombrados en regex
        $regex = preg_replace(
            '/\{([a-zA-Z_]+)\}/',
            '(?P<$1>[^/]+)',
            $patron
        );

        // Escapar barras y crear patrón completo
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $uri, $matches)) {
            // Filtrar solo los grupos nombrados
            $params = array_filter($matches, function ($key) {
                return is_string($key);
            }, ARRAY_FILTER_USE_KEY);
            return $params;
        }

        return false;
    }

    /**
     * Ejecuta la acción asociada a una ruta
     *
     * @param callable|string $accion Acción a ejecutar
     * @param array $params Parámetros extraídos de la URL
     * @return mixed
     */
    private function ejecutarAccion(callable|string $accion, array $params): mixed
    {
        // Si es un callable, ejecutarlo directamente
        if (is_callable($accion)) {
            return call_user_func_array($accion, $params);
        }

        // Si es string "Controlador@metodo"
        if (is_string($accion) && strpos($accion, '@') !== false) {
            [$clase, $metodo] = explode('@', $accion, 2);
            
            // Buscar en namespaces comunes
            $namespaces = ['', 'App\\', 'App\\Controladores\\'];
            foreach ($namespaces as $ns) {
                $claseCompleta = $ns . $clase;
                if (class_exists($claseCompleta)) {
                    $instancia = new $claseCompleta();
                    if (method_exists($instancia, $metodo)) {
                        return call_user_func_array([$instancia, $metodo], $params);
                    }
                }
            }

            throw new RuntimeException("Controlador '{$clase}@{$metodo}' no encontrado");
        }

        // Si es string, asumir que es una vista
        if (is_string($accion)) {
            $vista = TEMPLATES_PATH . $accion . '.php';
            if (file_exists($vista)) {
                extract($params);
                ob_start();
                include $vista;
                return ob_get_clean();
            }
            throw new RuntimeException("Vista '{$accion}' no encontrada");
        }

        return null;
    }

    /**
     * Maneja error 404 - Ruta no encontrada
     *
     * @param string $uri URI solicitada
     * @return string
     */
    private function manejar404(string $uri): string
    {
        http_response_code(404);

        // Intentar cargar vista 404 personalizada
        $vista404 = TEMPLATES_PATH . '404.php';
        if (file_exists($vista404)) {
            ob_start();
            include $vista404;
            return ob_get_clean();
        }

        // Vista 404 por defecto
        return '<!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>404 - Página no encontrada</title>
            <style>
                body { font-family: Arial, sans-serif; text-align: center; padding: 50px; background: #f5f5f5; }
                h1 { color: #e74c3c; font-size: 72px; margin: 0; }
                p { color: #666; font-size: 18px; }
                a { color: #3498db; text-decoration: none; }
                a:hover { text-decoration: underline; }
            </style>
        </head>
        <body>
            <h1>404</h1>
            <p>La página solicitada no fue encontrada.</p>
            <p><a href="' . BASE_URL . '">Volver al inicio</a></p>
        </body>
        </html>';
    }

    /**
     * Obtiene todas las rutas registradas (para depuración)
     *
     * @return array
     */
    public function obtenerRutas(): array
    {
        return $this->rutas;
    }
}