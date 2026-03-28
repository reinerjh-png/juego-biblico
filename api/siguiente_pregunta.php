<?php
/**
 * api/siguiente_pregunta.php — Admin avanza a la siguiente pregunta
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
$partidaId = (int)($data['partida_id'] ?? 0);

if (!$partidaId) {
    respuestaJson(['exito' => false, 'mensaje' => 'ID partida requerido'], 400);
}

$db = obtenerConexion();

// Validar partida
$stmtP = $db->prepare("SELECT estado, pregunta_actual, total_preguntas FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
$partida = $stmtP->fetch();

if (!$partida || $partida['estado'] !== 'en_juego') {
    respuestaJson(['exito' => false, 'mensaje' => 'Juego inactivo']);
}

// Cerrar pregunta anterior
if ($partida['pregunta_actual'] > 0) {
    $db->prepare("UPDATE preguntas SET estado = 'cerrada' WHERE partida_id = ? AND orden = ?")
       ->execute([$partidaId, $partida['pregunta_actual']]);
}

// Buscar siguiente pregunta
$stmtS = $db->prepare("SELECT id, orden FROM preguntas WHERE partida_id = ? AND orden > ? ORDER BY orden ASC LIMIT 1");
$stmtS->execute([$partidaId, $partida['pregunta_actual']]);
$prox = $stmtS->fetch();

if ($prox) {
    $siguiente = $prox['orden'];
    // Activar siguiente
    $db->prepare("UPDATE preguntas SET estado = 'activa' WHERE id = ?")
       ->execute([$prox['id']]);
       
    // Actualizar partida
    $db->prepare("UPDATE partidas SET pregunta_actual = ? WHERE id = ?")
       ->execute([$siguiente, $partidaId]);
       
    respuestaJson(['exito' => true, 'mensaje' => 'Pregunta avanzada', 'juego_finalizado' => false]);
} else {
    // Terminar juego
    $db->prepare("UPDATE partidas SET estado = 'finalizada' WHERE id = ?")
       ->execute([$partidaId]);
       
    respuestaJson(['exito' => true, 'mensaje' => 'Juego finalizado', 'juego_finalizado' => true]);
}
