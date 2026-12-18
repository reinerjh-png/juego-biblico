<?php
/**
 * funciones.php — Helpers reutilizables del sistema
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/conexion.php';

// ──────────────────────────────────────────────────────────────
// UTILIDADES GENERALES
// ──────────────────────────────────────────────────────────────

function limpiarTexto(string $texto): string {
    return trim(strip_tags($texto));
}

function respuestaJson(array $datos, int $httpCode = 200): void {
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function generarCodigoSala(): string {
    // Genera un código de 8 caracteres del tipo "BIB-4A2F" (compatible con VARCHAR(8))
    $hex = strtoupper(bin2hex(random_bytes(2)));
    return 'BIB-' . $hex;
}

function redirigir(string $ruta): void {
    header('Location: ' . RUTA_BASE . ltrim($ruta, '/'));
    exit;
}

function obtenerPartidaActiva(): ?array {
    $db = obtenerConexion();
    $stmt = $db->prepare("
        SELECT * FROM partidas 
        WHERE estado IN ('esperando', 'en_juego') 
        ORDER BY created_at DESC LIMIT 1
    ");
    $stmt->execute();
    return $stmt->fetch() ?: null;
}

// ──────────────────────────────────────────────────────────────
// VALIDACIÓN DE SALA
// ──────────────────────────────────────────────────────────────

function obtenerPartidaPorCodigo(string $codigo): ?array {
    $db = obtenerConexion();
    $stmt = $db->prepare("SELECT * FROM partidas WHERE codigo_sala = ? LIMIT 1");
    $stmt->execute([strtoupper(trim($codigo))]);
    return $stmt->fetch() ?: null;
}

function obtenerGruposConJugadores(int $partidaId): array {
    $db = obtenerConexion();
    $stmt = $db->prepare("
        SELECT g.*, 
               COUNT(j.id) AS jugadores_actuales
        FROM grupos g
        LEFT JOIN jugadores j ON j.grupo_id = g.id AND j.activo = 1
        WHERE g.partida_id = ?
        GROUP BY g.id
        ORDER BY g.id ASC
    ");
    $stmt->execute([$partidaId]);
    $grupos = $stmt->fetchAll();

    foreach ($grupos as &$grupo) {
        $stmt2 = $db->prepare("
            SELECT nickname FROM jugadores 
            WHERE grupo_id = ? AND activo = 1 
            ORDER BY joined_at ASC
        ");
        $stmt2->execute([$grupo['id']]);
        $grupo['miembros'] = $stmt2->fetchAll(PDO::FETCH_COLUMN);
    }

    return $grupos;
}

function nicknameDisponible(string $nickname, int $partidaId): bool {
    $db = obtenerConexion();
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM jugadores 
        WHERE nickname = ? AND partida_id = ? AND activo = 1
    ");
    $stmt->execute([$nickname, $partidaId]);
    return (int) $stmt->fetchColumn() === 0;
}

// ──────────────────────────────────────────────────────────────
// PUNTUACIÓN
// ──────────────────────────────────────────────────────────────

function obtenerPuntajesPorPartida(int $partidaId): array {
    $db = obtenerConexion();
    $stmt = $db->prepare("
        SELECT g.id, g.nombre, g.color_hex,
               COALESCE(SUM(p.puntos), 0) AS total_puntos
        FROM grupos g
        LEFT JOIN puntuacion p ON p.grupo_id = g.id AND p.partida_id = ?
        WHERE g.partida_id = ?
        GROUP BY g.id
        ORDER BY total_puntos DESC, g.nombre ASC
    ");
    $stmt->execute([$partidaId, $partidaId]);
    return $stmt->fetchAll();
}

/**
 * Analiza si hay empate en el primer o último lugar de la tabla de puntajes.
 */
function analizarEmpatePuntajes(array $puntajes): array {
    $total = count($puntajes);
    if ($total < 2) {
        return ['empate_primero' => false, 'empate_ultimo' => false, 'hay_empate' => false];
    }

    $maxPuntos = (int)$puntajes[0]['total_puntos'];
    $minPuntos = (int)$puntajes[$total - 1]['total_puntos'];

    $cantidadPrimeros = 0;
    $cantidadUltimos  = 0;
    foreach ($puntajes as $p) {
        $pts = (int)$p['total_puntos'];
        if ($pts === $maxPuntos) $cantidadPrimeros++;
        if ($pts === $minPuntos) $cantidadUltimos++;
    }

    $empatePrimero = $cantidadPrimeros > 1;
    $empateUltimo  = $cantidadUltimos > 1;

    return [
        'empate_primero' => $empatePrimero,
        'empate_ultimo'  => $empateUltimo,
        'hay_empate'     => ($empatePrimero || $empateUltimo),
    ];
}

// ──────────────────────────────────────────────────────────────
// GESTIÓN DE IMAGEN
// ──────────────────────────────────────────────────────────────

function subirImagenPregunta(array $archivo): string|false {
    if (!isset($archivo['tmp_name']) || !is_uploaded_file($archivo['tmp_name'])) {
        return false;
    }

    // Validar MIME type real
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeReal = finfo_file($finfo, $archivo['tmp_name']);
    finfo_close($finfo);

    $mimesPermitidos = ['image/jpeg', 'image/png', 'image/webp'];
    if (!in_array($mimeReal, $mimesPermitidos, true)) {
        return false;
    }

    // Validar extensión
    $extension = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, EXTENSIONES_VALIDAS, true)) {
        return false;
    }

    // Validar tamaño
    if ($archivo['size'] > MAX_TAMANO_IMAGEN) {
        return false;
    }

    // Nombre seguro único
    $nombreArchivo = uniqid('img_', true) . '.' . $extension;
    $rutaDestino   = RUTA_UPLOADS . $nombreArchivo;

    if (!is_dir(RUTA_UPLOADS)) {
        mkdir(RUTA_UPLOADS, 0755, true);
    }

    if (move_uploaded_file($archivo['tmp_name'], $rutaDestino)) {
        return URL_UPLOADS . $nombreArchivo;
    }

    return false;
}

/**
 * Elimina un archivo de imagen subida solo si ninguna otra pregunta lo referencia.
 */
function eliminarImagenSiNoSeUsa(?string $imagenUrl): void {
    if (!$imagenUrl) {
        return;
    }

    $db = obtenerConexion();
    $stmt = $db->prepare("SELECT COUNT(*) FROM preguntas WHERE imagen_url = ?");
    $stmt->execute([$imagenUrl]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }

    $nombreArchivo = basename($imagenUrl);
    if ($nombreArchivo === '' || $nombreArchivo === '.' || $nombreArchivo === '..') {
        return;
    }

    $rutaArchivo = RUTA_UPLOADS . $nombreArchivo;
    if (is_file($rutaArchivo)) {
        @unlink($rutaArchivo);
    }
}

// ──────────────────────────────────────────────────────────────
// ESTADO DEL JUEGO
// ──────────────────────────────────────────────────────────────

function obtenerEstadoJuego(int $partidaId, int $jugadorId): array {
    $db = obtenerConexion();

    // Obtener partida
    $stmt = $db->prepare("SELECT * FROM partidas WHERE id = ?");
    $stmt->execute([$partidaId]);
    $partida = $stmt->fetch();

    if (!$partida) {
        return ['estado' => 'no_encontrada'];
    }

    $respuesta = [
        'estado'           => $partida['estado'],
        'pregunta_actual'  => (int) $partida['pregunta_actual'],
        'total_preguntas'  => (int) $partida['total_preguntas'],
        'pregunta_id'      => null,
        'tipo'             => null,
        'enunciado'        => null,
        'opciones'         => [],
        'imagen_url'       => null,
        'resena'           => null,
        'ya_respondio'     => false,
        'ganador_declarado'=> false,
        'mensaje_ganador'  => null,
        'puntajes'         => obtenerPuntajesPorPartida($partidaId),
    ];

    if ($partida['estado'] === 'en_juego' && $partida['pregunta_actual'] > 0) {
        // Obtener pregunta activa
        $stmt2 = $db->prepare("
            SELECT * FROM preguntas 
            WHERE partida_id = ? AND estado = 'activa'
            LIMIT 1
        ");
        $stmt2->execute([$partidaId]);
        $pregunta = $stmt2->fetch();

        if ($pregunta) {
            $respuesta['pregunta_id'] = (int) $pregunta['id'];
            $respuesta['tipo']        = $pregunta['tipo'];
            $respuesta['enunciado']   = $pregunta['enunciado'];
            $respuesta['imagen_url']  = $pregunta['imagen_url'];
            $respuesta['resena']      = $pregunta['resena_biblica'];

            // Opciones para opción múltiple
            if ($pregunta['tipo'] === 'opcion_multiple') {
                $stmt3 = $db->prepare("
                    SELECT id, texto FROM opciones WHERE pregunta_id = ?
                ");
                $stmt3->execute([$pregunta['id']]);
                $respuesta['opciones'] = $stmt3->fetchAll();
            }

            // ¿Ya respondió este jugador?
            $stmt4 = $db->prepare("
                SELECT id, es_ganadora FROM respuestas 
                WHERE pregunta_id = ? AND jugador_id = ? LIMIT 1
            ");
            $stmt4->execute([$pregunta['id'], $jugadorId]);
            $miRespuesta = $stmt4->fetch();

            $respuesta['ya_respondio']      = (bool) $miRespuesta;
            $respuesta['ganador_declarado'] = $miRespuesta && $miRespuesta['es_ganadora'];

            // ¿Hubo ganador declarado en esta pregunta?
            $stmt5 = $db->prepare("
                SELECT g.id AS grupo_id, j.nickname, g.nombre AS nombre_grupo, g.color_hex
                FROM respuestas r
                JOIN jugadores j ON j.id = r.jugador_id
                JOIN grupos g ON g.id = r.grupo_id
                WHERE r.pregunta_id = ? AND r.es_ganadora = 1
                LIMIT 1
            ");
            $stmt5->execute([$pregunta['id']]);
            $ganador = $stmt5->fetch();

            if ($ganador) {
                $respuesta['ganador_declarado'] = true;
                $respuesta['color_ganador']      = $ganador['color_hex'];

                if ($jugadorId > 0) {
                    $stmtG = $db->prepare("SELECT grupo_id FROM jugadores WHERE id = ?");
                    $stmtG->execute([$jugadorId]);
                    $jugadorGrupoId = $stmtG->fetchColumn();

                    $nombreGrupo = str_replace('Equipo ', '', $ganador['nombre_grupo']);

                    if ($jugadorGrupoId == $ganador['grupo_id']) {
                        $respuesta['mensaje_ganador'] = "🏆 ¡Felicidades, su equipo {$nombreGrupo} ganó esta pregunta!";
                    } else {
                        $respuesta['mensaje_ganador'] = "😔 El equipo {$nombreGrupo} ganó esta pregunta. ¡Más suerte para la próxima!";
                    }
                } else {
                    $nombreGrupo = str_replace('Equipo ', '', $ganador['nombre_grupo']);
                    $respuesta['mensaje_ganador'] = "🏆 ¡{$ganador['nickname']} del equipo {$nombreGrupo} ganó esta pregunta!";
                }
            }
        }
    }

    return $respuesta;
}
