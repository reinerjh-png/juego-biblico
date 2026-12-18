<?php
/**
 * config.php — Configuración central del sistema de Trivia Bíblica
 * Contiene credenciales de base de datos y constantes globales.
 */

// ──────────────────────────────────────────────────────────────
// CREDENCIALES DE BASE DE DATOS
// Cambiar estas variables para InfinityFree u otro hosting
// ──────────────────────────────────────────────────────────────
define('DB_HOST',     'localhost');
define('DB_NOMBRE',   'trivia_biblica');
define('DB_USUARIO',  'root');
define('DB_CLAVE',    '');          // En producción usar contraseña segura
define('DB_CHARSET',  'utf8mb4');

// ──────────────────────────────────────────────────────────────
// CREDENCIALES DEL ADMINISTRADOR
// Cambiar antes de desplegar en producción
// ──────────────────────────────────────────────────────────────
define('ADMIN_USUARIO', 'admin');
// Hash generado con: password_hash('CASADEDIOS', PASSWORD_DEFAULT)
define('ADMIN_CLAVE_HASH', '$2y$10$A.TKKEW55DAk5kCI8MbO4OVtmCU9U6Fk8JKMZiF1813WHAh64EtTa');
// Contraseña por defecto: "CASADEDIOS" — CAMBIAR EN PRODUCCIÓN

// ──────────────────────────────────────────────────────────────
// CONFIGURACIÓN GENERAL
// ──────────────────────────────────────────────────────────────
define('NOMBRE_APP',        '¿Cuánto Sabes de la Biblia?');
define('VERSION_APP',       '1.0.3'); // Caché buster para estáticos.
// Detectar ruta base dinámicamente (funciona en raíz o cualquier subcarpeta)
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim(realpath($_SERVER['DOCUMENT_ROOT']) ?: $_SERVER['DOCUMENT_ROOT'], '/\\')) : '';
$appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: dirname(__DIR__));
if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
    $rel = trim(substr($appRoot, strlen($docRoot)), '/');
    $rutaBase = $rel === '' ? '/' : '/' . $rel . '/';
} else {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $rutaBase = (strpos($uri, '/juego-biblico') === 0) ? '/juego-biblico/' : '/';
}

define('RUTA_BASE',         $rutaBase);
define('RUTA_UPLOADS',      __DIR__ . '/../uploads/imagenes_preguntas/');
define('URL_UPLOADS',       RUTA_BASE . 'uploads/imagenes_preguntas/');

// Configuración de preguntas
define('MIN_PREGUNTAS',     1);
define('MAX_PREGUNTAS',     20);
define('MIN_GRUPOS',        2);
define('MAX_GRUPOS',        8);
define('MAX_JUGADORES_GRUPO', 10);
define('MAX_TAMANO_IMAGEN',   2 * 1024 * 1024); // 2MB
define('MAX_BASE64_IMAGEN',   280000);          // ~200KB comprimidos en base64
define('EXTENSIONES_VALIDAS', ['jpg', 'jpeg', 'png', 'webp']);

// Colores y nombres de grupos (en orden)
define('COLORES_GRUPOS', [
    ['nombre' => 'Rojo',     'hex' => '#E63946'],
    ['nombre' => 'Azul',     'hex' => '#457B9D'],
    ['nombre' => 'Verde',    'hex' => '#2D6A4F'],
    ['nombre' => 'Amarillo', 'hex' => '#F4A261'],
    ['nombre' => 'Morado',   'hex' => '#7B2D8B'],
    ['nombre' => 'Naranja',  'hex' => '#E76F51'],
    ['nombre' => 'Rosado',   'hex' => '#F72585'],
    ['nombre' => 'Celeste',  'hex' => '#4CC9F0'],
]);

// Tiempo de polling en milisegundos (para referencia)
define('POLLING_JUEGO_MS',   1500);
define('POLLING_ESPERA_MS',  2000);

// Zona horaria
date_default_timezone_set('America/Guatemala');
