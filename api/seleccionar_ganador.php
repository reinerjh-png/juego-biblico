<?php
/**
 * api/seleccionar_ganador.php — Admin selecciona ganador de una pregunta
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');

if (!adminEstaAutenticado() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    respuestaJson(['exito' => false, 'mensaje' => 'No autorizado'], 403);
}

// Leer JSON
$json = file_get_contents('php://input');
$data = json_decode($json, true);

$partidaId   = (int)($data['partida_id'] ?? 0);
$preguntaId  = (int)($data['pregunta_id'] ?? 0);
$respuestaId = (int)($data['respuesta_id'] ?? 0);
$jugadorId   = (int)($data['jugador_id'] ?? 0);
$grupoId     = (int)($data['grupo_id'] ?? 0);

if (!$respuestaId || !$preguntaId) {
    respuestaJson(['exito' => false, 'mensaje' => 'Datos incompletos']);
}

$db = obtenerConexion();

// Comprobar si ya hay un ganador declarado
$stmtGan = $db->prepare("SELECT id FROM respuestas WHERE pregunta_id = ? AND es_ganadora = 1");
$stmtGan->execute([$preguntaId]);
if ($stmtGan->fetchColumn()) {
    respuestaJson(['exito' => false, 'mensaje' => 'Ya se ha declarado un ganador para esta pregunta']);
}

// Declarar ganador en tabla respuestas
$stmtUpd = $db->prepare("UPDATE respuestas SET es_ganadora = 1 WHERE id = ?");
$stmtUpd->execute([$respuestaId]);

// Otorgar puntos (20 puntos por pregunta ganada)
$puntosBase = 20;

$stmtPuntos = $db->prepare("
    INSERT INTO puntuacion (partida_id, grupo_id, pregunta_id, puntos)
    VALUES (?, ?, ?, ?)
");
$stmtPuntos->execute([$partidaId, $grupoId, $preguntaId, $puntosBase]);

respuestaJson(['exito' => true, 'mensaje' => 'Ganador establecido']);
