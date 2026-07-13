<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE VALIDATOR - Validación y sanitización de datos
 * ---------------------------------------------------------------------------
 * 
 * Proporciona métodos para validar y sanitizar datos de entrada,
 * protección contra XSS, validación de CSRF, emails, teléfonos, etc.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class Validator
{
    /**
     * @var array Errores de validación acumulados
     */
    private array $errores = [];

    /**
     * @var Session|null Instancia de sesión para validar CSRF
     */
    private ?Session $session;

    /**
     * Constructor
     */
    public function __construct()
    {
        try {
            $this->session = Session::obtenerInstancia();
        } catch (\Exception $e) {
            $this->session = null;
        }
    }

    /**
     * Sanitiza un string de entrada (XSS prevention)
     *
     * @param string $input String a sanitizar
     * @return string String sanitizado
     */
    public static function sanitize(string $input): string
    {
        // Eliminar caracteres nulos
        $input = str_replace("\0", '', $input);
        
        // Convertir caracteres especiales HTML
        $input = htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
        
        // Eliminar etiquetas HTML y PHP
        $input = strip_tags($input);
        
        // Normalizar espacios
        $input = preg_replace('/\s+/u', ' ', $input);
        
        return trim($input);
    }

    /**
     * Sanitiza un array completo recursivamente
     *
     * @param array $datos Array a sanitizar
     * @return array Array sanitizado
     */
    public static function sanitizeArray(array $datos): array
    {
        $limpio = [];
        foreach ($datos as $key => $value) {
            $key = self::sanitize((string)$key);
            if (is_array($value)) {
                $limpio[$key] = self::sanitizeArray($value);
            } elseif (is_string($value)) {
                $limpio[$key] = self::sanitize($value);
            } else {
                $limpio[$key] = $value;
            }
        }
        return $limpio;
    }

    /**
     * Valida datos contra un conjunto de reglas
     *
     * @param array $reglas Array de reglas: ['campo' => 'regla1|regla2:param']
     * @param array $datos Array de datos a validar
     * @return array Array de errores (vacío si todo ok)
     */
    public function validar(array $reglas, array $datos): array
    {
        $this->errores = [];

        foreach ($reglas as $campo => $reglasStr) {
            $reglasLista = explode('|', $reglasStr);
            $valor = $datos[$campo] ?? null;

            foreach ($reglasLista as $regla) {
                $parametros = explode(':', $regla, 2);
                $nombreRegla = $parametros[0];
                $parametro = $parametros[1] ?? null;

                $this->aplicarRegla($campo, $nombreRegla, $valor, $parametro, $datos);

                // Si ya hay error en este campo, pasar al siguiente
                if (isset($this->errores[$campo])) {
                    break;
                }
            }
        }

        return $this->errores;
    }

    /**
     * Aplica una regla de validación específica
     *
     * @param string $campo Nombre del campo
     * @param string $regla Nombre de la regla
     * @param mixed $valor Valor a validar
     * @param string|null $param Parámetro de la regla
     * @param array $datos Todos los datos (para reglas que comparan)
     * @return void
     */
    private function aplicarRegla(string $campo, string $regla, mixed $valor, ?string $param, array $datos): void
    {
        switch ($regla) {
            case 'requerido':
                if ($valor === null || $valor === '' || (is_array($valor) && empty($valor))) {
                    $this->errores[$campo] = 'Este campo es obligatorio.';
                }
                break;

            case 'email':
                if (!empty($valor) && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
                    $this->errores[$campo] = 'Debe ser un email válido.';
                }
                break;

            case 'telefono':
                if (!empty($valor)) {
                    $telefono = preg_replace('/[^0-9]/', '', $valor);
                    if (strlen($telefono) < 7 || strlen($telefono) > 15) {
                        $this->errores[$campo] = 'Debe ser un teléfono válido (7-15 dígitos).';
                    }
                }
                break;

            case 'url':
                if (!empty($valor) && !filter_var($valor, FILTER_VALIDATE_URL)) {
                    $this->errores[$campo] = 'Debe ser una URL válida.';
                }
                break;

            case 'numero':
                if (!empty($valor)) {
                    if ($param === 'entero') {
                        if (!filter_var($valor, FILTER_VALIDATE_INT) && $valor !== 0) {
                            $this->errores[$campo] = 'Debe ser un número entero.';
                        }
                    } elseif ($param === 'decimal') {
                        if (!is_numeric($valor)) {
                            $this->errores[$campo] = 'Debe ser un número decimal.';
                        }
                    } else {
                        if (!is_numeric($valor)) {
                            $this->errores[$campo] = 'Debe ser un número.';
                        }
                    }
                }
                break;

            case 'min':
                $min = (int)$param;
                if (is_string($valor) && mb_strlen($valor, 'UTF-8') < $min) {
                    $this->errores[$campo] = "Debe tener al menos {$min} caracteres.";
                } elseif (is_numeric($valor) && (float)$valor < $min) {
                    $this->errores[$campo] = "Debe ser mayor o igual a {$min}.";
                } elseif (is_array($valor) && count($valor) < $min) {
                    $this->errores[$campo] = "Debe seleccionar al menos {$min} opción(es).";
                }
                break;

            case 'max':
                $max = (int)$param;
                if (is_string($valor) && mb_strlen($valor, 'UTF-8') > $max) {
                    $this->errores[$campo] = "No debe exceder {$max} caracteres.";
                } elseif (is_numeric($valor) && (float)$valor > $max) {
                    $this->errores[$campo] = "Debe ser menor o igual a {$max}.";
                } elseif (is_array($valor) && count($valor) > $max) {
                    $this->errores[$campo] = "No debe seleccionar más de {$max} opción(es).";
                }
                break;

            case 'igual':
                if ($valor !== ($datos[$param] ?? null)) {
                    $this->errores[$campo] = "Debe coincidir con {$param}.";
                }
                break;

            case 'csrf':
                if ($this->session && !$this->session->validarCsrfToken((string)$valor)) {
                    $this->errores[$campo] = 'Token de seguridad inválido. Intente nuevamente.';
                }
                break;

            case 'boolean':
                if (!in_array($valor, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
                    $this->errores[$campo] = 'Debe ser un valor booleano.';
                }
                break;

            case 'alpha':
                if (!empty($valor) && !preg_match('/^[a-zA-ZáéíóúüñÁÉÍÓÚÜÑ\s]+$/u', $valor)) {
                    $this->errores[$campo] = 'Solo se permiten letras.';
                }
                break;

            case 'alphanum':
                if (!empty($valor) && !preg_match('/^[a-zA-Z0-9áéíóúüñÁÉÍÓÚÜÑ\s]+$/u', $valor)) {
                    $this->errores[$campo] = 'Solo se permiten letras y números.';
                }
                break;

            case 'sqlsafe':
                if (!empty($valor) && preg_match('/[\'";\\\\]|(--)|(\/\*)|(\b(UNION|SELECT|INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE)\b)/i', $valor)) {
                    $this->errores[$campo] = 'El campo contiene caracteres no permitidos.';
                }
                break;

            case 'in':
                if ($param !== null) {
                    $opciones = array_map('trim', explode(',', $param));
                    if (!empty($valor) && !in_array((string)$valor, $opciones, true)) {
                        $this->errores[$campo] = 'Valor no válido.';
                    }
                }
                break;
        }
    }

    /**
     * Obtiene los errores de validación
     *
     * @return array
     */
    public function getErrores(): array
    {
        return $this->errores;
    }

    /**
     * Verifica si la validación pasó
     *
     * @return bool
     */
    public function esValido(): bool
    {
        return empty($this->errores);
    }

    /**
     * Valida un número de teléfono con formato internacional
     *
     * @param string $telefono
     * @return bool
     */
    public static function validarTelefono(string $telefono): bool
    {
        $limpio = preg_replace('/[^0-9]/', '', $telefono);
        // Código de país (1-3 dígitos) + número (7-12 dígitos)
        return (bool)preg_match('/^\d{7,15}$/', $limpio);
    }

    /**
     * Valida una contraseña segura
     *
     * @param string $password
     * @return array [bool, string] Éxito y mensaje de error
     */
    public static function validarPassword(string $password): array
    {
        if (strlen($password) < PASSWORD_MIN_LENGTH) {
            return [false, "La contraseña debe tener al menos " . PASSWORD_MIN_LENGTH . " caracteres."];
        }
        if (!preg_match('/[A-Z]/', $password)) {
            return [false, "La contraseña debe contener al menos una mayúscula."];
        }
        if (!preg_match('/[a-z]/', $password)) {
            return [false, "La contraseña debe contener al menos una minúscula."];
        }
        if (!preg_match('/[0-9]/', $password)) {
            return [false, "La contraseña debe contener al menos un número."];
        }
        return [true, ''];
    }

    /**
     * Limpia un array de datos para usar en consultas SQL (escape adicional)
     *
     * @param array $datos
     * @return array
     */
    public static function limpiarParaSQL(array $datos): array
    {
        $limpio = [];
        foreach ($datos as $key => $value) {
            if (is_string($value)) {
                // Eliminar caracteres de control
                $limpio[$key] = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
            } else {
                $limpio[$key] = $value;
            }
        }
        return $limpio;
    }
}