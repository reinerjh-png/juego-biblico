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

// Leer JSON
$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (!$data) {
    respuestaJson(['exito' => false, 'mensaje' => 'JSON inválido'], 400);
}

$jugadorId   = (int)($data['jugador_id'] ?? 0);
$partidaId   = (int)($data['partida_id'] ?? 0);
$preguntaId  = (int)($data['pregunta_id'] ?? 0);
$opcionId    = $data['opcion_id'] ?? null;
$contenido   = trim($data['contenido'] ?? '');
$horaEnvio   = $data['hora_envio'] ?? date('Y-m-d H:i:s.v'); // usar v de PHP 7.3+ para milisegundos

// Validar que el jugador tenga sesión en esta partida
$sesion = obtenerSesionJugador();
if (!$sesion || $sesion['jugador_id'] !== $jugadorId || $sesion['partida_id'] !== $partidaId) {
    respuestaJson(['exito' => false, 'mensaje' => 'No autorizado'], 403);
}

$db = obtenerConexion();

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
    respuestaJson(['exito' => false, 'mensaje' => 'Pregunta no está activa']);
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
    if (!$opcionId) {
        respuestaJson(['exito' => false, 'mensaje' => 'Debe elegir una opción']);
    }
    $contenidoFinal = (string)$opcionId;
} else {
    // texto libre o imagen
    if (empty($contenido)) {
        respuestaJson(['exito' => false, 'mensaje' => 'La respuesta no puede estar vacía']);
    }
    // Si es imagen en base64, guardar directamente (no pasar por limpiarTexto)
    if ($preg['tipo'] === 'imagen' && str_starts_with($contenido, 'data:image/')) {
        // Validar que sea realmente un base64 de imagen (jpeg/png/webp) y nada más
        if (!preg_match('/^data:image\/(jpeg|png|webp);base64,[A-Za-z0-9+\/]+=*$/', $contenido)) {
            respuestaJson(['exito' => false, 'mensaje' => 'Formato de imagen no válido']);
        }
        $contenidoFinal = $contenido; // guardar base64 tal cual
    } else {
        $contenidoFinal = limpiarTexto($contenido);
    }
}

// Usar el tiempo exacto del SERVIDOR para prevenir formato inválido y fraudes.
// Reemplazamos lo que pudiera enviar el JS para garantizar integridad.
$horaRealServidor = date('Y-m-d H:i:s.v');

// Guardar
try {
    $stmtIns = $db->prepare("
        INSERT INTO respuestas (pregunta_id, jugador_id, grupo_id, contenido, hora_envio)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmtIns->execute([
        $preguntaId, 
        $jugadorId, 
        $sesion['grupo_id'], 
        $contenidoFinal, 
        $horaRealServidor
    ]);
    
    respuestaJson(['exito' => true, 'mensaje' => 'Respuesta registrada']);
} catch (PDOException $e) {
    if ($e->getCode() == 23000) { // Constraint violation
        // Por lo general ocurre si la sesión guarda un jugador_id que fue borrado de la BD.
        respuestaJson(['exito' => false, 'mensaje' => 'Error de integridad: Posiblemente tu sesión ya expiró y necesitas iniciar de nuevo.']);
    }
    // Para otros errores de BD, no exponer detalles internos al cliente
    respuestaJson(['exito' => false, 'mensaje' => 'Error interno. Intenta de nuevo.']);
}
