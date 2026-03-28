<?php
/**
 * conexion.php — Singleton de conexión PDO a MySQL
 * Retorna una instancia de PDO lista para usar.
 */

require_once __DIR__ . '/config.php';

function obtenerConexion(): PDO {
    static $conexion = null;

    if ($conexion === null) {
        $dsn = 'mysql:host=' . DB_HOST
             . ';dbname=' . DB_NOMBRE
             . ';charset=' . DB_CHARSET;

        $opciones = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $conexion = new PDO($dsn, DB_USUARIO, DB_CLAVE, $opciones);
        } catch (PDOException $e) {
            // En producción no mostrar detalles del error
            http_response_code(500);
            die(json_encode([
                'error' => true,
                'mensaje' => 'Error de conexión a la base de datos. Contacte al administrador.'
            ]));
        }
    }

    return $conexion;
}
