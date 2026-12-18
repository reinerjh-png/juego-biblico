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
            // En producción no mostrar detalles técnicos del error
            http_response_code(500);
            $esApi = (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false)
                || (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
            if ($esApi) {
                header('Content-Type: application/json; charset=utf-8');
                die(json_encode([
                    'error' => true,
                    'exito' => false,
                    'mensaje' => 'Error de conexión a la base de datos. Contacte al administrador.'
                ], JSON_UNESCAPED_UNICODE));
            }
            die('<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error de servicio</title></head>'
              . '<body style="background:#0A0A0F;color:#EDE8DC;font-family:sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;text-align:center;padding:2rem">'
              . '<div><h2>Servicio temporalmente no disponible</h2><p>No fue posible conectar con la base de datos. Contacte al administrador.</p></div>'
              . '</body></html>');
        }
    }

    return $conexion;
}
