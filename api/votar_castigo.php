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

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}

if (!validarCsrf($data['csrf_token'] ?? null)) {
    respuestaJson(['exito' => false, 'mensaje' => 'Sesión CSRF inválida. Recarga la página.'], 403);
}

$votoRaw = $data['voto'] ?? null;
if ($votoRaw !== 0 && $votoRaw !== 1 && $votoRaw !== '0' && $votoRaw !== '1') {
    respuestaJson(['exito' => false, 'mensaje' => 'Voto inválido'], 400);
}
$voto = (int)$votoRaw;

$db = obtenerConexion();

$stmtP = $db->prepare("SELECT con_castigo, estado FROM partidas WHERE id = ?");
$stmtP->execute([$sesion['partida_id']]);
$partida = $stmtP->fetch();

if (!$partida || (int)$partida['con_castigo'] === 0 || $partida['estado'] !== 'finalizada') {
    respuestaJson(['exito' => false, 'mensaje' => 'Acción no permitida'], 400);
}

$puntajes = obtenerPuntajesPorPartida($sesion['partida_id']);
$empate = analizarEmpatePuntajes($puntajes);
if ($empate['hay_empate']) {
    respuestaJson(['exito' => false, 'mensaje' => 'No hay votación por empate en el marcador'], 400);
}

if (empty($puntajes) || (int)$puntajes[0]['id'] !== $sesion['grupo_id']) {
    respuestaJson(['exito' => false, 'mensaje' => 'Solo el equipo ganador puede votar'], 403);
}

try {
    $stmtV = $db->prepare("
        INSERT INTO votos_castigo (partida_id, jugador_id, voto)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE voto = ?
    ");
    $stmtV->execute([$sesion['partida_id'], $sesion['jugador_id'], $voto, $voto]);

    respuestaJson(['exito' => true, 'mensaje' => 'Voto registrado.']);
} catch (Throwable $e) {
    respuestaJson(['exito' => false, 'mensaje' => 'Error al guardar el voto.'], 500);
}
