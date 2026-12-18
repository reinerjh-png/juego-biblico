<?php
/**
 * api/siguiente_pregunta.php — Admin avanza a la siguiente pregunta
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

$partidaId = (int)($data['partida_id'] ?? 0);

if (!$partidaId) {
    respuestaJson(['exito' => false, 'mensaje' => 'ID partida requerido'], 400);
}

$db = obtenerConexion();

try {
    $db->beginTransaction();

    $stmtP = $db->prepare("SELECT estado, pregunta_actual, total_preguntas FROM partidas WHERE id = ? FOR UPDATE");
    $stmtP->execute([$partidaId]);
    $partida = $stmtP->fetch();

    if (!$partida || $partida['estado'] !== 'en_juego') {
        $db->rollBack();
        respuestaJson(['exito' => false, 'mensaje' => 'Juego inactivo']);
    }

    // Cerrar cualquier pregunta activa previa
    $db->prepare("UPDATE preguntas SET estado = 'cerrada' WHERE partida_id = ? AND estado = 'activa'")
       ->execute([$partidaId]);

    // Buscar siguiente pregunta
    $stmtS = $db->prepare("SELECT id, orden FROM preguntas WHERE partida_id = ? AND orden > ? ORDER BY orden ASC LIMIT 1");
    $stmtS->execute([$partidaId, (int)$partida['pregunta_actual']]);
    $prox = $stmtS->fetch();

    if ($prox) {
        $siguiente = (int)$prox['orden'];
        $db->prepare("UPDATE preguntas SET estado = 'activa' WHERE id = ?")
           ->execute([(int)$prox['id']]);

        $db->prepare("UPDATE partidas SET pregunta_actual = ? WHERE id = ?")
           ->execute([$siguiente, $partidaId]);

        $db->commit();
        respuestaJson(['exito' => true, 'mensaje' => 'Pregunta avanzada', 'juego_finalizado' => false]);
    } else {
        $db->prepare("UPDATE partidas SET estado = 'finalizada' WHERE id = ?")
           ->execute([$partidaId]);

        $db->commit();
        respuestaJson(['exito' => true, 'mensaje' => 'Juego finalizado', 'juego_finalizado' => true]);
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    respuestaJson(['exito' => false, 'mensaje' => 'Error al avanzar de pregunta.'], 500);
}
