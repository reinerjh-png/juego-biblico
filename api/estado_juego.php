<?php
/**
 * api/estado_juego.php — Retorna el estado actual del juego en formato JSON.
 * Utilizado por el polling tanto del admin como de los jugadores.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

$partidaId    = (int)($_GET['partida_id'] ?? 0);
$esAdmin      = isset($_GET['admin']) && $_GET['admin'] === '1';
$checkCastigo = isset($_GET['check_castigo']);

if (!$partidaId) {
    respuestaJson(['error' => 'ID de partida requerido'], 400);
}

// Validar autorización antes de liberar el lock de sesión
if ($esAdmin) {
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
    $grupoJugadorId = $sesion['grupo_id'];
}

// Liberar el lock de sesión inmediatamente — esta API es solo lectura.
session_write_close();

// Si la vista del jugador checkea si recibió castigo al final
if ($checkCastigo && $jugadorId > 0) {
    $db = obtenerConexion();
    $stmtG = $db->prepare("SELECT grupo_id FROM jugadores WHERE id = ? AND partida_id = ?");
    $stmtG->execute([$jugadorId, $partidaId]);
    $gId = (int)$stmtG->fetchColumn();

    $stmtC = $db->prepare("SELECT COUNT(*) FROM castigos_asignados WHERE partida_id = ? AND grupo_perdedor_id = ?");
    $stmtC->execute([$partidaId, $gId]);

    respuestaJson(['castigo_recibido' => $stmtC->fetchColumn() > 0]);
}

// Obtener estado base
$estado = obtenerEstadoJuego($partidaId, $jugadorId);

// En sala de espera, incluir lista actualizada de compañeros del grupo
if (!$esAdmin && $estado['estado'] === 'esperando') {
    $db = obtenerConexion();
    $stmtC = $db->prepare("
        SELECT nickname FROM jugadores
        WHERE grupo_id = ? AND partida_id = ? AND activo = 1
        ORDER BY joined_at ASC
    ");
    $stmtC->execute([$grupoJugadorId, $partidaId]);
    $estado['companeros'] = $stmtC->fetchAll(PDO::FETCH_COLUMN);
    $estado['mi_nickname'] = $sesion['nickname'] ?? '';
}

// Si es admin autenticado, agregar las respuestas enviadas para la tabla en vivo
if ($esAdmin && $estado['estado'] === 'en_juego' && $estado['pregunta_id']) {
    $db = obtenerConexion();

    $stmtR = $db->prepare("
        SELECT r.id, r.jugador_id, r.grupo_id, r.contenido,
               DATE_FORMAT(r.hora_envio, '%H:%i:%s.%f') AS hora_full,
               r.es_ganadora,
               j.nickname,
               g.nombre AS nombre_grupo, g.color_hex
        FROM respuestas r
        JOIN jugadores j ON j.id = r.jugador_id
        JOIN grupos g ON g.id = r.grupo_id
        WHERE r.pregunta_id = ?
        ORDER BY r.hora_envio DESC
    ");
    $stmtR->execute([$estado['pregunta_id']]);
    $respuestasBase = $stmtR->fetchAll();

    // Formatear respuestas como texto plano (el frontend escapa/renderiza con textContent)
    $respuestasData = [];
    foreach ($respuestasBase as $r) {
        $hora = substr($r['hora_full'] ?? '', 0, 12);

        $contenidoTipo = 'texto';
        $contenido = '';
        $esOpcionCorrecta = false;

        if (str_starts_with($r['contenido'] ?? '', 'data:image/')) {
            $contenido     = $r['contenido'];
            $contenidoTipo = 'imagen';
        } elseif ($estado['tipo'] === 'opcion_multiple' && is_numeric($r['contenido'])) {
            $stmtOp = $db->prepare("SELECT texto, es_correcta FROM opciones WHERE id = ? AND pregunta_id = ?");
            $stmtOp->execute([(int)$r['contenido'], $estado['pregunta_id']]);
            $op = $stmtOp->fetch();
            if ($op) {
                $contenido        = $op['texto'];
                $esOpcionCorrecta = (bool)$op['es_correcta'];
            }
        } else {
            $contenido = (string)($r['contenido'] ?? '');
        }

        $respuestasData[] = [
            'id'                 => (int)$r['id'],
            'jugador_id'         => (int)$r['jugador_id'],
            'grupo_id'           => (int)$r['grupo_id'],
            'nickname'           => $r['nickname'],
            'nombre_grupo'       => $r['nombre_grupo'],
            'color_hex'          => $r['color_hex'],
            'hora_envio'         => $hora,
            'contenido_display'  => $contenido,
            'contenido_tipo'     => $contenidoTipo,
            'es_opcion_correcta' => $esOpcionCorrecta,
            'es_ganadora'        => (bool)$r['es_ganadora']
        ];
    }

    $estado['respuestas'] = $respuestasData;

    $stmtPC = $db->prepare("SELECT respuesta_correcta FROM preguntas WHERE id = ?");
    $stmtPC->execute([$estado['pregunta_id']]);
    $estado['respuesta_correcta'] = $stmtPC->fetchColumn() ?: '';
}

if (!$esAdmin && isset($estado['respuesta_correcta'])) {
    unset($estado['respuesta_correcta']);
}

echo json_encode($estado, JSON_UNESCAPED_UNICODE);
exit;
