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

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    $data = $_POST;
}

if (!validarCsrf($data['csrf_token'] ?? null)) {
    respuestaJson(['exito' => false, 'mensaje' => 'Sesión CSRF inválida. Recarga la página.'], 403);
}

$castigoId = isset($data['castigo_id']) ? (int)$data['castigo_id'] : 0;

if ($castigoId <= 0) {
    respuestaJson(['exito' => false, 'mensaje' => 'ID de castigo incompleto'], 400);
}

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
    respuestaJson(['exito' => false, 'mensaje' => 'No se puede asignar castigo automático por empate'], 400);
}

if (count($puntajes) < 2 || (int)$puntajes[0]['id'] !== $sesion['grupo_id']) {
    respuestaJson(['exito' => false, 'mensaje' => 'Solo el equipo ganador puede elegir el castigo'], 403);
}

$ganadorId  = (int)$puntajes[0]['id'];
$perdedorId = (int)$puntajes[count($puntajes) - 1]['id'];

// Verificar que el castigo exista y esté activo
$stmtCat = $db->prepare("SELECT id FROM castigos WHERE id = ? AND activo = 1");
$stmtCat->execute([$castigoId]);
if (!$stmtCat->fetchColumn()) {
    respuestaJson(['exito' => false, 'mensaje' => 'El castigo seleccionado no está disponible'], 400);
}

// Verificar que la votación del equipo ganador haya sido aprobada
$stmtTotal = $db->prepare("SELECT COUNT(*) FROM jugadores WHERE grupo_id = ? AND activo = 1 AND partida_id = ?");
$stmtTotal->execute([$ganadorId, $sesion['partida_id']]);
$totalGanadores = (int)$stmtTotal->fetchColumn();

$stmtSi = $db->prepare("
    SELECT SUM(CASE WHEN vc.voto = 1 THEN 1 ELSE 0 END) AS votos_si
    FROM votos_castigo vc
    JOIN jugadores j ON j.id = vc.jugador_id
    WHERE vc.partida_id = ? AND j.grupo_id = ?
");
$stmtSi->execute([$sesion['partida_id'], $ganadorId]);
$votosSi = (int)$stmtSi->fetchColumn();

$mayoriaRequerida = floor($totalGanadores / 2) + 1;
if ($totalGanadores <= 0 || $votosSi < $mayoriaRequerida) {
    respuestaJson(['exito' => false, 'mensaje' => 'La votación aún no ha sido aprobada por la mayoría'], 403);
}

try {
    $db->beginTransaction();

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
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    respuestaJson(['exito' => false, 'mensaje' => 'Error al asignar el castigo. Intenta de nuevo.'], 500);
}
