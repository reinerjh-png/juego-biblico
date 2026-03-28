<?php
/**
 * api/estado_castigo.php — Retorna el estado del castigo para la pantalla de resultados
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');

// Liberar lock de sesión — API de solo lectura
session_write_close();

$partidaId = (int)($_GET['partida_id'] ?? 0);
$jugadorId = (int)($_GET['jugador_id'] ?? 0);

if (!$partidaId || !$jugadorId) {
    respuestaJson(['error' => 'Parámetros inválidos'], 400);
}

$db = obtenerConexion();

// Identificar grupo del jugador
$stmtG = $db->prepare("SELECT grupo_id FROM jugadores WHERE id = ?");
$stmtG->execute([$jugadorId]);
$gId = (int)$stmtG->fetchColumn();

// Verificar si la partida tiene castigo habilitado
$stmtP = $db->prepare("SELECT con_castigo FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
$conCastigo = (int)$stmtP->fetchColumn();

if (!$conCastigo) {
    respuestaJson(['con_castigo' => false]);
}

// Obtener puntajes para determinar ganador y perdedor
$puntajes = obtenerPuntajesPorPartida($partidaId);
if (count($puntajes) < 2) {
    respuestaJson(['con_castigo' => false]);
}

$ganadorId = (int)$puntajes[0]['id'];
$perdedorId = (int)$puntajes[count($puntajes) - 1]['id'];

$esGanador = ($gId === $ganadorId);
$esPerdedor = ($gId === $perdedorId);

// 1. ¿Ya se asignó un castigo definitivo?
$stmtC = $db->prepare("
    SELECT c.descripcion, g.nombre AS nombre_perdedor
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
        'con_castigo' => true,
        'estado' => 'asignado',
        'descripcion' => $castigoAsignado['descripcion'],
        'nombre_perdedor' => $castigoAsignado['nombre_perdedor'],
        'soy_perdedor' => $esPerdedor
    ]);
}

// 2. Si no se ha asignado, verificar votación
// Cuantos del grupo ganador han votado
$stmtTotal = $db->prepare("SELECT COUNT(*) FROM jugadores WHERE grupo_id = ? AND activo = 1 AND partida_id = ?");
$stmtTotal->execute([$ganadorId, $partidaId]);
$totalGanadores = (int)$stmtTotal->fetchColumn();

$stmtVotos = $db->prepare("
    SELECT 
        SUM(CASE WHEN voto = 1 THEN 1 ELSE 0 END) as votos_si,
        SUM(CASE WHEN voto = 0 THEN 1 ELSE 0 END) as votos_no,
        COUNT(*) as total_votos
    FROM votos_castigo vc
    JOIN jugadores j ON j.id = vc.jugador_id
    WHERE vc.partida_id = ? AND j.grupo_id = ?
");
$stmtVotos->execute([$partidaId, $ganadorId]);
$votos = $stmtVotos->fetch();

$votosSi = (int)$votos['votos_si'];
$votosNo = (int)$votos['votos_no'];
$totalVotos = (int)$votos['total_votos'];

// Chequear si el jugador actual (si es ganador) ya votó
$yaVoto = false;
if ($esGanador) {
    $stmtMiVoto = $db->prepare("SELECT voto FROM votos_castigo WHERE partida_id = ? AND jugador_id = ?");
    $stmtMiVoto->execute([$partidaId, $jugadorId]);
    $yaVoto = $stmtMiVoto->fetchColumn() !== false;
}

// Lógica de mayoría simple
// Si más de la mitad votó, o si ya votaron todos...
$mayoriaRequerida = floor($totalGanadores / 2) + 1;
$decision = 'pendiente';

if ($votosSi >= $mayoriaRequerida) {
    // Si la mayoría dijo que sí
    $decision = 'aprobado';
} elseif ($votosNo >= $mayoriaRequerida || ($totalVotos === $totalGanadores && $votosSi < $votosNo) || ($totalGanadores > 0 && $votosNo >= ceil($totalGanadores / 2))) {
    // Si la mayoría dijo que no
    $decision = 'rechazado';
}

$castigosDisponibles = [];
if ($decision === 'aprobado' && $esGanador) {
    $stmtLista = $db->query("SELECT id, descripcion FROM castigos");
    $castigosDisponibles = $stmtLista->fetchAll();
}

respuestaJson([
    'con_castigo' => true,
    'estado' => 'votacion',
    'decision' => $decision,
    'es_ganador' => $esGanador,
    'ya_voto' => $yaVoto,
    'votos_si' => $votosSi,
    'votos_no' => $votosNo,
    'total_votos' => $totalVotos,
    'total_ganadores' => $totalGanadores,
    'castigos' => $castigosDisponibles
]);
