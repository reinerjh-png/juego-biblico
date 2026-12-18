<?php
/**
 * api/estado_castigo.php — Retorna el estado del castigo para la pantalla de resultados
 *
 * Modos:
 *   - Jugador: ?partida_id=X
 *   - Admin:   ?partida_id=X&admin=1  (requiere sesión admin activa)
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

$partidaId = (int)($_GET['partida_id'] ?? 0);
$modoAdmin = isset($_GET['admin']) && $_GET['admin'] === '1';

if (!$partidaId) {
    respuestaJson(['error' => 'Parámetros inválidos'], 400);
}

if ($modoAdmin) {
    if (!adminEstaAutenticado()) {
        respuestaJson(['error' => 'No autorizado'], 403);
    }
    $jugadorId = 0;
} else {
    $sesion = obtenerSesionJugador();
    if (!$sesion || $sesion['partida_id'] !== $partidaId) {
        respuestaJson(['error' => 'No autorizado'], 403);
    }
    $jugadorId = $sesion['jugador_id'];
}

// Liberar lock de sesión — API de solo lectura (después de leer la sesión)
session_write_close();

$db = obtenerConexion();

// ── MODO ADMIN: respuesta simplificada ─────────────────────────────────────
if ($modoAdmin) {
    $stmtCAdmin = $db->prepare("
        SELECT c.descripcion, g.nombre AS nombre_perdedor
        FROM castigos_asignados ca
        JOIN castigos c ON c.id = ca.castigo_id
        JOIN grupos g ON g.id = ca.grupo_perdedor_id
        WHERE ca.partida_id = ?
        LIMIT 1
    ");
    $stmtCAdmin->execute([$partidaId]);
    $castigoAdmin = $stmtCAdmin->fetch();

    if ($castigoAdmin) {
        respuestaJson([
            'estado'          => 'asignado',
            'descripcion'     => $castigoAdmin['descripcion'],
            'nombre_perdedor' => $castigoAdmin['nombre_perdedor'],
        ]);
    }

    respuestaJson(['estado' => 'pendiente']);
}

// ── MODO JUGADOR ────────────────────────────────────────────────────────────

$stmtG = $db->prepare("SELECT grupo_id FROM jugadores WHERE id = ? AND partida_id = ?");
$stmtG->execute([$jugadorId, $partidaId]);
$gId = (int)$stmtG->fetchColumn();

$stmtP = $db->prepare("SELECT con_castigo FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
$conCastigo = (int)$stmtP->fetchColumn();

if (!$conCastigo) {
    respuestaJson(['con_castigo' => false]);
}

$puntajes = obtenerPuntajesPorPartida($partidaId);
if (count($puntajes) < 2) {
    respuestaJson(['con_castigo' => false]);
}

$empate = analizarEmpatePuntajes($puntajes);
$ganadorId = (int)$puntajes[0]['id'];
$perdedorId = (int)$puntajes[count($puntajes) - 1]['id'];

$esGanador = ($gId === $ganadorId);
$esPerdedor = ($gId === $perdedorId);

// 1. ¿Ya se asignó un castigo definitivo (por jugadores o manualmente por admin)?
$stmtC = $db->prepare("
    SELECT c.descripcion, g.nombre AS nombre_perdedor, ca.grupo_perdedor_id
    FROM castigos_asignados ca
    JOIN castigos c ON c.id = ca.castigo_id
    JOIN grupos g ON g.id = ca.grupo_perdedor_id
    WHERE ca.partida_id = ?
    LIMIT 1
");
$stmtC->execute([$partidaId]);
$castigoAsignado = $stmtC->fetch();

if ($castigoAsignado) {
    respuestaJson([
        'con_castigo'     => true,
        'estado'          => 'asignado',
        'descripcion'     => $castigoAsignado['descripcion'],
        'nombre_perdedor' => $castigoAsignado['nombre_perdedor'],
        'soy_perdedor'    => ($gId === (int)$castigoAsignado['grupo_perdedor_id']),
    ]);
}

// Si hubo empate en 1.º o último puesto, no se realiza votación automática
if ($empate['hay_empate']) {
    respuestaJson([
        'con_castigo' => true,
        'estado'      => 'empate',
    ]);
}

// 2. Fase de votación del equipo ganador
$stmtTotal = $db->prepare("SELECT COUNT(*) FROM jugadores WHERE grupo_id = ? AND activo = 1 AND partida_id = ?");
$stmtTotal->execute([$ganadorId, $partidaId]);
$totalGanadores = (int)$stmtTotal->fetchColumn();

$stmtVotos = $db->prepare("
    SELECT
        SUM(CASE WHEN voto = 1 THEN 1 ELSE 0 END) AS votos_si,
        SUM(CASE WHEN voto = 0 THEN 1 ELSE 0 END) AS votos_no,
        COUNT(*) AS total_votos
    FROM votos_castigo vc
    JOIN jugadores j ON j.id = vc.jugador_id
    WHERE vc.partida_id = ? AND j.grupo_id = ?
");
$stmtVotos->execute([$partidaId, $ganadorId]);
$votos = $stmtVotos->fetch();

$votosSi    = (int)($votos['votos_si'] ?? 0);
$votosNo    = (int)($votos['votos_no'] ?? 0);
$totalVotos = (int)($votos['total_votos'] ?? 0);

$yaVoto = false;
if ($esGanador) {
    $stmtMiVoto = $db->prepare("SELECT voto FROM votos_castigo WHERE partida_id = ? AND jugador_id = ?");
    $stmtMiVoto->execute([$partidaId, $jugadorId]);
    $yaVoto = $stmtMiVoto->fetchColumn() !== false;
}

$mayoriaRequerida = floor($totalGanadores / 2) + 1;
$decision = 'pendiente';

if ($totalGanadores > 0 && $votosSi >= $mayoriaRequerida) {
    $decision = 'aprobado';
} elseif ($totalGanadores > 0 && ($votosNo >= $mayoriaRequerida || ($totalVotos === $totalGanadores && $votosSi < $votosNo) || $votosNo >= ceil($totalGanadores / 2))) {
    $decision = 'rechazado';
}

$castigosDisponibles = [];
if ($decision === 'aprobado' && $esGanador) {
    $stmtLista = $db->query("SELECT id, descripcion FROM castigos WHERE activo = 1 ORDER BY id ASC");
    $castigosDisponibles = $stmtLista->fetchAll();
}

respuestaJson([
    'con_castigo'     => true,
    'estado'          => 'votacion',
    'decision'        => $decision,
    'es_ganador'      => $esGanador,
    'ya_voto'         => $yaVoto,
    'votos_si'        => $votosSi,
    'votos_no'        => $votosNo,
    'total_votos'     => $totalVotos,
    'total_ganadores' => $totalGanadores,
    'castigos'        => $castigosDisponibles
]);
