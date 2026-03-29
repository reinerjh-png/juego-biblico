<?php
/**
 * api/estado_juego.php — Retorna el estado actual del juego en formato JSON.
 * Utilizado por el long polling tanto del admin como de los jugadores.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

// Liberar el lock de sesión inmediatamente — esta API es solo lectura.
// Esto permite múltiples polls simultáneos sin serialización por el lock de sesión.
session_write_close();

$partidaId      = (int)($_GET['partida_id'] ?? 0);
$jugadorId      = (int)($_GET['jugador_id'] ?? 0);
$esAdmin        = isset($_GET['admin']);
$checkCastigo   = isset($_GET['check_castigo']);

if (!$partidaId) {
    respuestaJson(['error' => 'ID de partida requerido'], 400);
}

// Si la vista del jugador checkea si recibió castigo al final
if ($checkCastigo && $jugadorId) {
    $db = obtenerConexion();
    // Identificar mi grupo
    $stmtG = $db->prepare("SELECT grupo_id FROM jugadores WHERE id = ?");
    $stmtG->execute([$jugadorId]);
    $gId = $stmtG->fetchColumn();
    
    // Ver si soy el perdedor en un castigo
    $stmtC = $db->prepare("SELECT COUNT(*) FROM castigos_asignados WHERE partida_id = ? AND grupo_perdedor_id = ?");
    $stmtC->execute([$partidaId, $gId]);
    
    respuestaJson(['castigo_recibido' => $stmtC->fetchColumn() > 0]);
}

// Obtener estado base
$estado = obtenerEstadoJuego($partidaId, $jugadorId);

// Si es admin, agregar las respuestas enviadas para la tabla en vivo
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

    // Formatear respuestas para la vista admin
    $respuestasData = [];
    foreach ($respuestasBase as $r) {
        // Recortar la precisión de la hora para visualización (solo 3 digitos de milisegundos)
        $hora = substr($r['hora_full'], 0, 12); 
        
        $contenidoTipo = 'texto'; // 'texto' | 'imagen'
        $contenido = '';
        
        // Si es imagen base64, enviar sin escapar (base64 no tiene chars HTML peligrosos)
        if (str_starts_with($r['contenido'] ?? '', 'data:image/')) {
            $contenido     = $r['contenido'];
            $contenidoTipo = 'imagen';
        } elseif ($estado['tipo'] === 'opcion_multiple' && is_numeric($r['contenido'])) {
            // Si es opción múltiple, buscar texto
            $stmtOp = $db->prepare("SELECT texto, es_correcta FROM opciones WHERE id = ?");
            $stmtOp->execute([$r['contenido']]);
            $op = $stmtOp->fetch();
            if ($op) {
                $marca = $op['es_correcta'] ? ' <span style="color:var(--exito)">[✓ Correcta]</span>' : '';
                $contenido = htmlspecialchars($op['texto']) . $marca;
            }
        } else {
            $contenido = htmlspecialchars($r['contenido']);
        }
        
        $respuestasData[] = [
            'id'                => (int)$r['id'],
            'jugador_id'        => (int)$r['jugador_id'],
            'grupo_id'          => (int)$r['grupo_id'],
            'nickname'          => htmlspecialchars($r['nickname']),
            'nombre_grupo'      => htmlspecialchars($r['nombre_grupo']),
            'color_hex'         => $r['color_hex'],
            'hora_envio'        => $hora,
            'contenido_display' => $contenido,
            'contenido_tipo'    => $contenidoTipo,
            'es_ganadora'       => (bool)$r['es_ganadora']
        ];
    }
    
    $estado['respuestas'] = $respuestasData;
    
    // Al admin también le mandamos la respuesta correcta en todo tipo de preguntas
    // para que valide los textos libres/imagen
    $stmtPC = $db->prepare("SELECT respuesta_correcta FROM preguntas WHERE id = ?");
    $stmtPC->execute([$estado['pregunta_id']]);
    $estado['respuesta_correcta'] = $stmtPC->fetchColumn() ?: '';
}

// Quitar campos ocultos para el jugador (si es opción múltiple, 
// no enviar respuesta al jugador para evitar trampa sacando el json)
// Las opciones enviadas no tienen el flag es_correcta.
if (!$esAdmin) {
    if (isset($estado['respuesta_correcta'])) unset($estado['respuesta_correcta']);
}

echo json_encode($estado, JSON_UNESCAPED_UNICODE);
exit;
