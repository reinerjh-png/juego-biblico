<?php
/**
 * api/seleccionar_castigo.php — Recibe el castigo elegido por el equipo ganador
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
$castigoId = isset($data['castigo_id']) ? (int)$data['castigo_id'] : 0;

if (!$castigoId) {
    respuestaJson(['exito' => false, 'mensaje' => 'ID de castigo incompleto'], 400);
}

$db = obtenerConexion();

// Validar que la partida tenga castigos
$stmtP = $db->prepare("SELECT con_castigo, estado FROM partidas WHERE id = ?");
$stmtP->execute([$sesion['partida_id']]);
$partida = $stmtP->fetch();

if (!$partida || $partida['con_castigo'] == 0 || $partida['estado'] !== 'finalizada') {
    respuestaJson(['exito' => false, 'mensaje' => 'Acción no permitida'], 400);
}

// Validar equipo ganador y obtener equipo perdedor
$puntajes = obtenerPuntajesPorPartida($sesion['partida_id']);
if (empty($puntajes) || $puntajes[0]['id'] != $sesion['grupo_id']) {
    respuestaJson(['exito' => false, 'mensaje' => 'Solo el equipo ganador puede elegir el castigo'], 403);
}

$perdedorId = $puntajes[count($puntajes) - 1]['id'];

// Asignar en transacción atómica para evitar race condition
// (dos jugadores del equipo ganador haciendo click al mismo tiempo)
try {
    $db->beginTransaction();

    // Bloqueo pesimista: verificar si ya fue asignado (dentro de la transacción)
    $stmtC = $db->prepare("SELECT id FROM castigos_asignados WHERE partida_id = ? FOR UPDATE");
    $stmtC->execute([$sesion['partida_id']]);
    if ($stmtC->fetchColumn()) {
        $db->rollBack();
        respuestaJson(['exito' => true, 'mensaje' => 'Castigo ya fue seleccionado por otro miembro de tu equipo.']);
    }

    $stmtAsignar = $db->prepare("
        INSERT INTO castigos_asignados (partida_id, grupo_ganador_id, grupo_perdedor_id, castigo_id) 
        VALUES (?, ?, ?, ?)
    ");
    $stmtAsignar->execute([$sesion['partida_id'], $sesion['grupo_id'], $perdedorId, $castigoId]);

    $db->commit();
    respuestaJson(['exito' => true, 'mensaje' => 'Castigo asignado.']);

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    respuestaJson(['exito' => false, 'mensaje' => 'Error al asignar el castigo. Intenta de nuevo.']);
}
