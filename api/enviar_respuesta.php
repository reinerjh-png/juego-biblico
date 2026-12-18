<?php
/**
 * api/enviar_respuesta.php — Recibe respuesta enviada por un jugador
 * Solo acepta POST con JSON
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respuestaJson(['exito' => false, 'mensaje' => 'Método no permitido'], 405);
}

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (!$data || !is_array($data)) {
    respuestaJson(['exito' => false, 'mensaje' => 'JSON inválido'], 400);
}

if (!validarCsrf($data['csrf_token'] ?? null)) {
    respuestaJson(['exito' => false, 'mensaje' => 'Sesión inválida o expirada. Recarga la página.'], 403);
}

$jugadorId  = (int)($data['jugador_id'] ?? 0);
$partidaId  = (int)($data['partida_id'] ?? 0);
$preguntaId = (int)($data['pregunta_id'] ?? 0);
$opcionId   = isset($data['opcion_id']) ? (int)$data['opcion_id'] : 0;
$contenido  = trim((string)($data['contenido'] ?? ''));

// Validar que el jugador tenga sesión activa en esta partida
$sesion = obtenerSesionJugador();
if (!$sesion || $sesion['jugador_id'] !== $jugadorId || $sesion['partida_id'] !== $partidaId) {
    respuestaJson(['exito' => false, 'mensaje' => 'No autorizado'], 403);
}

$db = obtenerConexion();

// Verificar que el jugador sigue activo en BD
$stmtJug = $db->prepare("SELECT grupo_id FROM jugadores WHERE id = ? AND partida_id = ? AND activo = 1");
$stmtJug->execute([$jugadorId, $partidaId]);
$grupoRealId = $stmtJug->fetchColumn();
if (!$grupoRealId) {
    respuestaJson(['exito' => false, 'mensaje' => 'Tu registro de jugador ya no está activo.'], 403);
}

// Verificar estado de la partida y pregunta
$stmtP = $db->prepare("SELECT estado FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
if ($stmtP->fetchColumn() !== 'en_juego') {
    respuestaJson(['exito' => false, 'mensaje' => 'Juego no activo']);
}

$stmtPr = $db->prepare("SELECT estado, tipo FROM preguntas WHERE id = ? AND partida_id = ?");
$stmtPr->execute([$preguntaId, $partidaId]);
$preg = $stmtPr->fetch();

if (!$preg || $preg['estado'] !== 'activa') {
    respuestaJson(['exito' => false, 'mensaje' => 'La pregunta no está activa']);
}

// Verificar que no haya respondido ya
$stmtRespExiste = $db->prepare("SELECT id FROM respuestas WHERE pregunta_id = ? AND jugador_id = ?");
$stmtRespExiste->execute([$preguntaId, $jugadorId]);
if ($stmtRespExiste->fetchColumn()) {
    respuestaJson(['exito' => false, 'mensaje' => 'Ya enviaste tu respuesta']);
}

// Preparar el contenido a guardar
$contenidoFinal = null;
if ($preg['tipo'] === 'opcion_multiple') {
    if ($opcionId <= 0) {
        respuestaJson(['exito' => false, 'mensaje' => 'Debe elegir una opción']);
    }
    // Verificar que la opción pertenezca a esta pregunta
    $stmtOp = $db->prepare("SELECT id FROM opciones WHERE id = ? AND pregunta_id = ?");
    $stmtOp->execute([$opcionId, $preguntaId]);
    if (!$stmtOp->fetchColumn()) {
        respuestaJson(['exito' => false, 'mensaje' => 'Opción inválida para esta pregunta'], 400);
    }
    $contenidoFinal = (string)$opcionId;
} else {
    if ($contenido === '') {
        respuestaJson(['exito' => false, 'mensaje' => 'La respuesta no puede estar vacía']);
    }

    if ($preg['tipo'] === 'imagen' && str_starts_with($contenido, 'data:image/')) {
        if (strlen($contenido) > MAX_BASE64_IMAGEN) {
            respuestaJson(['exito' => false, 'mensaje' => 'La imagen excede el tamaño máximo permitido.']);
        }
        if (!preg_match('/^data:image\/(jpeg|png|webp);base64,([A-Za-z0-9+\/]+=*)$/', $contenido, $matches)) {
            respuestaJson(['exito' => false, 'mensaje' => 'Formato de imagen no válido']);
        }
        $binario = base64_decode($matches[2], true);
        if ($binario === false) {
            respuestaJson(['exito' => false, 'mensaje' => 'Datos de imagen corruptos']);
        }
        $infoImg = @getimagesizefromstring($binario);
        if (!$infoImg || !in_array($infoImg[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            respuestaJson(['exito' => false, 'mensaje' => 'El archivo no es una imagen válida']);
        }
        $contenidoFinal = $contenido;
    } else {
        $contenidoLimpio = mb_substr(limpiarTexto($contenido), 0, 200, 'UTF-8');
        if ($contenidoLimpio === '') {
            respuestaJson(['exito' => false, 'mensaje' => 'La respuesta no puede estar vacía']);
        }
        $contenidoFinal = $contenidoLimpio;
    }
}

$horaRealServidor = date('Y-m-d H:i:s.v');

try {
    $stmtIns = $db->prepare("
        INSERT INTO respuestas (pregunta_id, jugador_id, grupo_id, contenido, hora_envio)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmtIns->execute([
        $preguntaId,
        $jugadorId,
        (int)$grupoRealId,
        $contenidoFinal,
        $horaRealServidor
    ]);

    respuestaJson(['exito' => true, 'mensaje' => 'Respuesta registrada']);
} catch (PDOException $e) {
    if ($e->getCode() == 23000) {
        respuestaJson(['exito' => false, 'mensaje' => 'Ya registraste una respuesta o tu sesión expiró.']);
    }
    respuestaJson(['exito' => false, 'mensaje' => 'Error interno. Intenta de nuevo.'], 500);
}
