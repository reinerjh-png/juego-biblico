<?php
/**
 * api/votar_castigo.php — Recibe el voto de un integrante del equipo ganador
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respuestaJson(['exito' => false, 'mensaje' => 'Método no permitido'], 405);
}

$sesion = obtenerSesionJugador();
if (!$sesion) {
    respuestaJson(['exito' => false, 'mensaje' => 'No autorizado'], 403);
}

$data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$voto = isset($data['voto']) ? (int)$data['voto'] : -1;

if ($voto === -1) {
    respuestaJson(['exito' => false, 'mensaje' => 'Voto inválido'], 400);
}

$db = obtenerConexion();

// Validar que la partida tenga castigos
$stmtP = $db->prepare("SELECT con_castigo, estado FROM partidas WHERE id = ?");
$stmtP->execute([$sesion['partida_id']]);
$partida = $stmtP->fetch();

if (!$partida || $partida['con_castigo'] == 0 || $partida['estado'] !== 'finalizada') {
    respuestaJson(['exito' => false, 'mensaje' => 'Acción no permitida'], 400);
}

// Validar que el jugador pertenezca al equipo ganador
$puntajes = obtenerPuntajesPorPartida($sesion['partida_id']);
if (empty($puntajes) || $puntajes[0]['id'] != $sesion['grupo_id']) {
    respuestaJson(['exito' => false, 'mensaje' => 'Solo el equipo ganador puede votar'], 403);
}

// Insertar o actualizar voto
try {
    $stmtV = $db->prepare("
        INSERT INTO votos_castigo (partida_id, jugador_id, voto) 
        VALUES (?, ?, ?) 
        ON DUPLICATE KEY UPDATE voto = ?
    ");
    $stmtV->execute([$sesion['partida_id'], $sesion['jugador_id'], $voto, $voto]);
    
    // Check if majority reached? Just return success, polling will handle interface updates.
    respuestaJson(['exito' => true, 'mensaje' => 'Voto registrado.']);
    
} catch (Exception $e) {
    respuestaJson(['exito' => false, 'mensaje' => 'Error al guardar el voto.']);
}
