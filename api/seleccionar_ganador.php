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

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (!$data || !is_array($data)) {
    respuestaJson(['exito' => false, 'mensaje' => 'JSON inválido'], 400);
}

if (!validarCsrf($data['csrf_token'] ?? null)) {
    respuestaJson(['exito' => false, 'mensaje' => 'Sesión CSRF inválida. Recarga la página.'], 403);
}

$partidaId   = (int)($data['partida_id'] ?? 0);
$preguntaId  = (int)($data['pregunta_id'] ?? 0);
$respuestaId = (int)($data['respuesta_id'] ?? 0);

if (!$respuestaId || !$preguntaId || !$partidaId) {
    respuestaJson(['exito' => false, 'mensaje' => 'Datos incompletos'], 400);
}

$db = obtenerConexion();

try {
    $db->beginTransaction();

    // Validar que la respuesta pertenezca a la pregunta activa y partida en juego
    $stmtResp = $db->prepare("
        SELECT r.id, r.grupo_id
        FROM respuestas r
        JOIN preguntas pr ON pr.id = r.pregunta_id
        JOIN partidas p ON p.id = pr.partida_id
        WHERE r.id = ? AND r.pregunta_id = ? AND pr.partida_id = ?
          AND pr.estado = 'activa' AND p.estado = 'en_juego'
        FOR UPDATE
    ");
    $stmtResp->execute([$respuestaId, $preguntaId, $partidaId]);
    $resp = $stmtResp->fetch();

    if (!$resp) {
        $db->rollBack();
        respuestaJson(['exito' => false, 'mensaje' => 'La respuesta o pregunta ya no está activa'], 400);
    }

    // Bloqueo pesimista: comprobar si ya hay un ganador declarado
    $stmtGan = $db->prepare("SELECT id FROM respuestas WHERE pregunta_id = ? AND es_ganadora = 1 FOR UPDATE");
    $stmtGan->execute([$preguntaId]);
    if ($stmtGan->fetchColumn()) {
        $db->rollBack();
        respuestaJson(['exito' => false, 'mensaje' => 'Ya se ha declarado un ganador para esta pregunta']);
    }

    $stmtUpd = $db->prepare("UPDATE respuestas SET es_ganadora = 1 WHERE id = ?");
    $stmtUpd->execute([$respuestaId]);

    // Otorgar puntos usando el grupo_id real de la respuesta en BD
    $puntosBase = 20;
    $stmtPuntos = $db->prepare("
        INSERT INTO puntuacion (partida_id, grupo_id, pregunta_id, puntos)
        VALUES (?, ?, ?, ?)
    ");
    $stmtPuntos->execute([$partidaId, (int)$resp['grupo_id'], $preguntaId, $puntosBase]);

    $db->commit();
    respuestaJson(['exito' => true, 'mensaje' => 'Ganador establecido']);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    respuestaJson(['exito' => false, 'mensaje' => 'Error al establecer el ganador. Intenta de nuevo.'], 500);
}
