<?php
/**
 * ---------------------------------------------------------------------------
 * CLASE DATABASE - Conexión PDO y consultas a base de datos
 * ---------------------------------------------------------------------------
 * 
 * Maneja la conexión a la base de datos local de la aplicación mediante PDO.
 * Implementa patrón Singleton para evitar múltiples conexiones.
 *
 * @package ComunicacionWA
 * @version 1.0.0
 */

class Database
{
    /**
     * @var Database|null Instancia única (Singleton)
     */
    private static ?Database $instancia = null;

    /**
     * @var PDO|null Objeto de conexión PDO
     */
    private ?PDO $conexion = null;

    /**
     * Constructor privado (Singleton)
     */
    private function __construct()
    {
        $this->conectar();
    }

    /**
     * Evitar clonación
     */
    private function __clone() {}

    /**
     * Obtener la instancia única de la base de datos
     *
     * @return Database
     */
    public static function obtenerInstancia(): Database
    {
        if (self::$instancia === null) {
            self::$instancia = new self();
        }
        return self::$instancia;
    }

    /**
     * Establece la conexión PDO con la base de datos
     *
     * @return void
     * @throws PDOException si no se puede conectar
     */
    private function conectar(): void
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        try {
            $this->conexion = new PDO($dsn, DB_USER, DB_PASS, DB_OPTIONS);
        } catch (PDOException $e) {
            // Loggear el error sin exponer credenciales
            error_log('[Database] Error de conexión: ' . $e->getMessage());
            throw new PDOException('Error de conexión a la base de datos.');
        }
    }

    /**
     * Obtiene la conexión PDO activa
     *
     * @return PDO
     */
    public function getConexion(): PDO
    {
        // Verificar si la conexión sigue activa
        try {
            $this->conexion->query('SELECT 1');
        } catch (PDOException $e) {
            $this->conectar();
        }
        return $this->conexion;
    }

    /**
     * Prepara y ejecuta una consulta con parámetros
     *
     * @param string $sql Consulta SQL con placeholders (:nombre o ?)
     * @param array $params Parámetros para la consulta
     * @return PDOStatement
     */
    public function consulta(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->getConexion()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Obtiene el nombre completo de una tabla con el prefijo
     *
     * @param string $tabla Nombre de la tabla sin prefijo
     * @return string Nombre completo con prefijo
     */
    public static function tabla(string $tabla): string
    {
        return DB_PREFIX . $tabla;
    }

    /**
     * Inicia una transacción
     *
     * @return bool
     */
    public function beginTransaction(): bool
    {
        return $this->getConexion()->beginTransaction();
    }

    /**
     * Confirma una transacción
     *
     * @return bool
     */
    public function commit(): bool
    {
        return $this->getConexion()->commit();
    }

    /**
     * Revierte una transacción
     *
     * @return bool
     */
    public function rollback(): bool
    {
        return $this->getConexion()->rollBack();
    }

    /**
     * Obtiene el último ID insertado
     *
     * @return string
     */
    public function ultimoId(): string
    {
        return $this->getConexion()->lastInsertId();
    }

    /**
     * Cierra la conexión
     */
    public function __destruct()
    {
        $this->conexion = null;
    }
}