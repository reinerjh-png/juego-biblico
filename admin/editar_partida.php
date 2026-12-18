<?php
/**
 * admin/editar_partida.php — Editar grupos y preguntas de una partida en espera
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

$db        = obtenerConexion();
$partidaId = (int)($_GET['partida_id'] ?? 0);
$tabRaw    = $_GET['tab'] ?? 'equipos';
$tabActiva = in_array($tabRaw, ['equipos', 'preguntas'], true) ? $tabRaw : 'equipos';

if (!$partidaId) redirigir('admin/dashboard.php');

$stmtP = $db->prepare("SELECT * FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
$partida = $stmtP->fetch();
if (!$partida) redirigir('admin/dashboard.php');

// Solo se puede editar si está en espera o cancelada
if (!in_array($partida['estado'], ['esperando', 'cancelada'])) {
    redirigir('admin/sala_control.php?partida_id=' . $partidaId);
}

$error   = '';
$mensaje = '';

// ══════════════════════════════════════════════════════
//  ACCIONES POST
// ══════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'reordenar') {
        if (!validarCsrf()) {
            respuestaJson(['exito' => false, 'mensaje' => 'CSRF inválido'], 403);
        }
        $orden = json_decode($_POST['orden_json'] ?? '[]', true);
        if (is_array($orden)) {
            $db->beginTransaction();
            foreach ($orden as $pos => $id) {
                $db->prepare("UPDATE preguntas SET orden = ? WHERE id = ? AND partida_id = ?")->execute([$pos + 1, (int)$id, $partidaId]);
            }
            $db->commit();
            respuestaJson(['exito' => true]);
        }
        respuestaJson(['exito' => false, 'mensaje' => 'Orden inválido'], 400);
    }

    requerirCsrfHtml();

    // ── EQUIPOS ─────────────────────────────────────
    if ($accion === 'actualizar_grupo') {
        $grupoId     = (int)($_POST['grupo_id'] ?? 0);
        $maxJugadores = max(1, min((int)($_POST['maximo_jugadores'] ?? 4), MAX_JUGADORES_GRUPO));
        if ($grupoId) {
            $db->prepare("UPDATE grupos SET maximo_jugadores = ? WHERE id = ? AND partida_id = ?")
               ->execute([$maxJugadores, $grupoId, $partidaId]);
            $mensaje = '✅ Equipo actualizado.';
            $tabActiva = 'equipos';
        }
    }

    if ($accion === 'agregar_grupo') {
        // Contar grupos actuales
        $stmt  = $db->prepare("SELECT COUNT(*) FROM grupos WHERE partida_id = ?");
        $stmt->execute([$partidaId]);
        $total = (int)$stmt->fetchColumn();

        if ($total >= MAX_GRUPOS) {
            $error = 'Ya tienes el máximo de ' . MAX_GRUPOS . ' equipos.';
        } else {
            $colores = COLORES_GRUPOS;
            $usados = $db->prepare("SELECT color_hex FROM grupos WHERE partida_id = ?");
            $usados->execute([$partidaId]);
            $hexUsados = $usados->fetchAll(PDO::FETCH_COLUMN);

            $colorElegido = null;
            foreach ($colores as $c) {
                if (!in_array($c['hex'], $hexUsados)) {
                    $colorElegido = $c;
                    break;
                }
            }
            if (!$colorElegido) {
                $colorElegido = $colores[$total % count($colores)];
            }

            $maxJug = max(1, min((int)($_POST['nuevo_maximo'] ?? 4), MAX_JUGADORES_GRUPO));
            $db->prepare("INSERT INTO grupos (partida_id, nombre, color_hex, maximo_jugadores) VALUES (?, ?, ?, ?)")
               ->execute([$partidaId, 'Equipo ' . $colorElegido['nombre'], $colorElegido['hex'], $maxJug]);
            $mensaje = '✅ Nuevo equipo "Equipo ' . $colorElegido['nombre'] . '" creado.';
        }
        $tabActiva = 'equipos';
    }

    if ($accion === 'eliminar_grupo') {
        $grupoId = (int)($_POST['grupo_id'] ?? 0);
        $stmtJ = $db->prepare("SELECT COUNT(*) FROM jugadores WHERE grupo_id = ? AND activo = 1");
        $stmtJ->execute([$grupoId]);
        if ((int)$stmtJ->fetchColumn() > 0) {
            $error = 'No puedes eliminar un equipo que ya tiene jugadores.';
        } else {
            $stmtCnt = $db->prepare("SELECT COUNT(*) FROM grupos WHERE partida_id = ?");
            $stmtCnt->execute([$partidaId]);
            if ((int)$stmtCnt->fetchColumn() <= MIN_GRUPOS) {
                $error = 'Necesitas al menos ' . MIN_GRUPOS . ' equipos.';
            } else {
                $db->prepare("DELETE FROM grupos WHERE id = ? AND partida_id = ?")->execute([$grupoId, $partidaId]);
                $mensaje = '✅ Equipo eliminado.';
            }
        }
        $tabActiva = 'equipos';
    }

    // ── PREGUNTAS ────────────────────────────────────
    if ($accion === 'agregar_pregunta') {
        $tipo      = $_POST['tipo'] ?? 'opcion_multiple';
        $enunciado = limpiarTexto($_POST['enunciado'] ?? '');
        $resena    = limpiarTexto($_POST['resena_biblica'] ?? '');
        $respCorr  = limpiarTexto($_POST['respuesta_correcta'] ?? '');

        $stmtCntP = $db->prepare("SELECT COUNT(*) FROM preguntas WHERE partida_id = ?");
        $stmtCntP->execute([$partidaId]);
        $cantidadActualPregs = (int)$stmtCntP->fetchColumn();

        if (!in_array($tipo, ['opcion_multiple', 'texto_libre', 'imagen'], true)) {
            $error = 'Tipo de pregunta inválido.';
        } elseif ($cantidadActualPregs >= MAX_PREGUNTAS) {
            $error = 'Has alcanzado el máximo de ' . MAX_PREGUNTAS . ' preguntas por partida.';
        } elseif (empty($enunciado)) {
            $error = 'El enunciado no puede estar vacío.';
        } else {
            $stmtOrd = $db->prepare("SELECT COALESCE(MAX(orden), 0) + 1 FROM preguntas WHERE partida_id = ?");
            $stmtOrd->execute([$partidaId]);
            $orden = (int)$stmtOrd->fetchColumn();

            $imagenUrl = null;
            if ($tipo === 'imagen' && isset($_FILES['imagen_pregunta']) && $_FILES['imagen_pregunta']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['imagen_pregunta']['error'] !== UPLOAD_ERR_OK) {
                    $error = 'No se pudo subir la imagen (supera el límite del servidor o falló la carga).';
                } else {
                    $imagenUrl = subirImagenPregunta($_FILES['imagen_pregunta']);
                    if (!$imagenUrl) {
                        $error = 'Error al subir la imagen. Verifica formato (JPG/PNG/WebP) y tamaño (máx 2MB).';
                    }
                }
            }

            if (!$error) {
                $stmtIns = $db->prepare("INSERT INTO preguntas (partida_id, orden, tipo, enunciado, resena_biblica, imagen_url, respuesta_correcta) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmtIns->execute([$partidaId, $orden, $tipo, $enunciado, $resena ?: null, $imagenUrl, $respCorr ?: null]);
                $pregId = (int)$db->lastInsertId();

                if ($tipo === 'opcion_multiple') {
                    $opciones = $_POST['opciones'] ?? [];
                    $correctaIdx = (int)($_POST['opcion_correcta'] ?? -1);
                    foreach ($opciones as $idx => $txt) {
                        $txt = limpiarTexto((string)$txt);
                        if ($txt !== '') {
                            $esC = ((int)$idx === $correctaIdx) ? 1 : 0;
                            $db->prepare("INSERT INTO opciones (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)")->execute([$pregId, $txt, $esC]);
                            if ($esC) $db->prepare("UPDATE preguntas SET respuesta_correcta = ? WHERE id = ?")->execute([$txt, $pregId]);
                        }
                    }
                }

                $db->prepare("UPDATE partidas SET total_preguntas = (SELECT COUNT(*) FROM preguntas WHERE partida_id = ?) WHERE id = ?")->execute([$partidaId, $partidaId]);
                $mensaje = '✅ Pregunta agregada.';
            }
        }
        $tabActiva = 'preguntas';
    }

    if ($accion === 'eliminar_pregunta') {
        $pregId = (int)($_POST['pregunta_id'] ?? 0);
        if ($pregId) {
            $stmtImg = $db->prepare("SELECT imagen_url FROM preguntas WHERE id = ? AND partida_id = ?");
            $stmtImg->execute([$pregId, $partidaId]);
            $imgUrlBorrar = $stmtImg->fetchColumn() ?: null;

            $db->prepare("DELETE FROM preguntas WHERE id = ? AND partida_id = ?")->execute([$pregId, $partidaId]);
            eliminarImagenSiNoSeUsa($imgUrlBorrar);

            $ids = $db->prepare("SELECT id FROM preguntas WHERE partida_id = ? ORDER BY orden ASC");
            $ids->execute([$partidaId]);
            foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $i => $id) {
                $db->prepare("UPDATE preguntas SET orden = ? WHERE id = ?")->execute([$i + 1, $id]);
            }
            $db->prepare("UPDATE partidas SET total_preguntas = (SELECT COUNT(*) FROM preguntas WHERE partida_id = ?) WHERE id = ?")->execute([$partidaId, $partidaId]);
            $mensaje = '✅ Pregunta eliminada.';
        }
        $tabActiva = 'preguntas';
    }

    if ($accion === 'editar_pregunta') {
        $pregId    = (int)($_POST['pregunta_id_editar'] ?? 0);
        $tipo      = $_POST['tipo'] ?? 'opcion_multiple';
        $enunciado = limpiarTexto($_POST['enunciado'] ?? '');
        $resena    = limpiarTexto($_POST['resena_biblica'] ?? '');
        $respCorr  = limpiarTexto($_POST['respuesta_correcta'] ?? '');

        if (!in_array($tipo, ['opcion_multiple', 'texto_libre', 'imagen'], true)) {
            $error = 'Tipo de pregunta inválido.';
        } elseif ($pregId && $enunciado !== '') {
            $stmtActual = $db->prepare("SELECT imagen_url FROM preguntas WHERE id = ? AND partida_id = ?");
            $stmtActual->execute([$pregId, $partidaId]);
            $imagenAnterior = $stmtActual->fetchColumn() ?: null;

            $nuevaImgUrl = $imagenAnterior;
            if ($tipo === 'imagen' && isset($_FILES['imagen_pregunta']) && $_FILES['imagen_pregunta']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['imagen_pregunta']['error'] !== UPLOAD_ERR_OK) {
                    $error = 'No se pudo subir la imagen (supera el límite del servidor o falló la carga).';
                } else {
                    $subida = subirImagenPregunta($_FILES['imagen_pregunta']);
                    if (!$subida) {
                        $error = 'Error al subir la imagen. Verifica formato (JPG/PNG/WebP) y tamaño (máx 2MB).';
                    } else {
                        $nuevaImgUrl = $subida;
                    }
                }
            } elseif ($tipo !== 'imagen') {
                $nuevaImgUrl = null;
            }

            if (!$error) {
                $db->prepare("UPDATE preguntas SET tipo=?, enunciado=?, resena_biblica=?, imagen_url=?, respuesta_correcta=? WHERE id=? AND partida_id=?")
                   ->execute([$tipo, $enunciado, $resena ?: null, $nuevaImgUrl, $respCorr ?: null, $pregId, $partidaId]);

                if ($imagenAnterior && $imagenAnterior !== $nuevaImgUrl) {
                    eliminarImagenSiNoSeUsa($imagenAnterior);
                }

                $db->prepare("DELETE FROM opciones WHERE pregunta_id = ?")->execute([$pregId]);
                if ($tipo === 'opcion_multiple') {
                    $opciones = $_POST['opciones'] ?? [];
                    $correctaIdx = (int)($_POST['opcion_correcta'] ?? -1);
                    foreach ($opciones as $idx => $txt) {
                        $txt = limpiarTexto((string)$txt);
                        if ($txt !== '') {
                            $esC = ((int)$idx === $correctaIdx) ? 1 : 0;
                            $db->prepare("INSERT INTO opciones (pregunta_id, texto, es_correcta) VALUES (?, ?, ?)")->execute([$pregId, $txt, $esC]);
                            if ($esC) $db->prepare("UPDATE preguntas SET respuesta_correcta = ? WHERE id = ?")->execute([$txt, $pregId]);
                        }
                    }
                }
                $mensaje = '✅ Pregunta actualizada.';
            }
        }
        $tabActiva = 'preguntas';
    }
}

// ── Cargar datos ──────────────────────────────────────
$grupos = obtenerGruposConJugadores($partidaId);

$stmtPregs = $db->prepare("SELECT * FROM preguntas WHERE partida_id = ? ORDER BY orden ASC");
$stmtPregs->execute([$partidaId]);
$preguntas = $stmtPregs->fetchAll();

foreach ($preguntas as &$preg) {
    if ($preg['tipo'] === 'opcion_multiple') {
        $stmtOps = $db->prepare("SELECT * FROM opciones WHERE pregunta_id = ?");
        $stmtOps->execute([$preg['id']]);
        $preg['opciones'] = $stmtOps->fetchAll();
    }
}
unset($preg);

$coloresLibres = array_filter(COLORES_GRUPOS, function($c) use ($grupos) {
    foreach ($grupos as $g) {
        if ($g['color_hex'] === $c['hex']) return false;
    }
    return true;
});
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Editar Partida — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css?v=<?= VERSION_APP ?>">
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    <style>
        .grupo-edit-card {
            background: var(--fondo-elevado);
            border: 1.5px solid var(--borde-sutil);
            border-radius: var(--radio-lg);
            padding: 1rem;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.85rem;
            flex-wrap: wrap;
        }
        .grupo-edit-color {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .grupo-edit-nombre {
            font-family: var(--fuente-titulo);
            font-weight: 700;
            font-size: 1rem;
            flex: 1;
        }
        .grupo-edit-badge {
            font-size: 0.75rem;
            color: var(--texto-tenue);
            background: rgba(255,255,255,0.05);
            padding: 0.2rem 0.5rem;
            border-radius: 20px;
        }
        .grupo-edit-acciones {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            flex-wrap: wrap;
            width: 100%;
        }
        .campo-numero-pequeno {
            width: 70px;
            padding: 0.4rem 0.5rem;
            font-size: 0.9rem;
            text-align: center;
            background: var(--fondo-input);
            border: 1.5px solid var(--borde-sutil);
            border-radius: var(--radio-md);
            color: var(--blanco-puro);
        }
    </style>
</head>
<body class="pagina-admin">

<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <img src="<?= RUTA_BASE ?>assets/logo.png" alt="Logo" class="icono" style="width:36px;height:auto;filter:drop-shadow(0 0 8px rgba(201,168,76,0.5));">
        <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
            Editar · <strong style="color:var(--dorado)"><?= htmlspecialchars($partida['codigo_sala']) ?></strong>
        </span>
    </div>
    <nav class="admin-topbar-acciones">
        <a href="<?= RUTA_BASE ?>admin/dashboard.php">← Dashboard</a>
        <?php if (count($preguntas) >= MIN_PREGUNTAS): ?>
        <a href="<?= RUTA_BASE ?>admin/sala_control.php?partida_id=<?= $partidaId ?>" class="btn btn-dorado" style="padding:0.4rem 0.85rem;font-size:0.85rem">
            ▶️ Iniciar
        </a>
        <?php endif; ?>
    </nav>
</header>

<!-- Mobile Tabs -->
<div class="mobile-tabs" id="mobile-tabs" style="position:sticky;top:60px;z-index:90">
    <button class="mobile-tab <?= $tabActiva === 'equipos' ? 'active' : '' ?>" onclick="switchTab('equipos')">
        👥 Equipos (<?= count($grupos) ?>)
    </button>
    <button class="mobile-tab <?= $tabActiva === 'preguntas' ? 'active' : '' ?>" onclick="switchTab('preguntas')">
        📝 Preguntas (<?= count($preguntas) ?>)
    </button>
</div>

<main class="admin-contenido preguntas-layout" style="padding-top:0.75rem">

    <?php if ($mensaje): ?>
    <div class="alerta alerta-exito" style="margin-bottom:0.85rem"><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alerta alerta-error" style="margin-bottom:0.85rem"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- ══════════════════════ TAB: EQUIPOS ══════════════════════ -->
    <section class="preguntas-panel-lista <?= $tabActiva === 'equipos' ? 'active' : '' ?>" id="panel-equipos">
        <h2 style="font-size:1.1rem;margin-bottom:0.85rem">👥 Equipos de la Partida</h2>

        <?php foreach ($grupos as $g): ?>
        <div class="grupo-edit-card" style="border-color:<?= htmlspecialchars($g['color_hex']) ?>22">
            <div class="grupo-edit-color" style="background:<?= htmlspecialchars($g['color_hex']) ?>"></div>
            <div class="grupo-edit-nombre" style="color:<?= htmlspecialchars($g['color_hex']) ?>">
                <?= htmlspecialchars($g['nombre']) ?>
            </div>
            <span class="grupo-edit-badge">
                <?= $g['jugadores_actuales'] ?>/<?= $g['maximo_jugadores'] ?> jugadores
            </span>

            <div class="grupo-edit-acciones">
                <!-- Editar max jugadores -->
                <form method="POST" style="display:flex;align-items:center;gap:0.5rem;flex:1">
                    <?= campoCsrf() ?>
                    <input type="hidden" name="accion" value="actualizar_grupo">
                    <input type="hidden" name="grupo_id" value="<?= $g['id'] ?>">
                    <label style="font-size:0.8rem;color:var(--texto-tenue);white-space:nowrap">Máx:</label>
                    <input type="number" name="maximo_jugadores" class="campo-numero-pequeno"
                           value="<?= $g['maximo_jugadores'] ?>" min="1" max="<?= MAX_JUGADORES_GRUPO ?>">
                    <button type="submit" class="btn btn-contorno" style="padding:0.35rem 0.6rem;font-size:0.8rem;min-height:36px;white-space:nowrap">
                        💾 Guardar
                    </button>
                </form>

                <!-- Eliminar grupo (solo si no tiene jugadores) -->
                <?php if ($g['jugadores_actuales'] == 0 && count($grupos) > MIN_GRUPOS): ?>
                <form method="POST" onsubmit="return confirm('¿Eliminar el equipo <?= htmlspecialchars(addslashes($g['nombre'])) ?>?')">
                    <?= campoCsrf() ?>
                    <input type="hidden" name="accion" value="eliminar_grupo">
                    <input type="hidden" name="grupo_id" value="<?= $g['id'] ?>">
                    <button type="submit" class="btn" style="padding:0.35rem 0.6rem;font-size:0.8rem;min-height:36px;background:var(--error-suave);color:var(--error);border:1px solid rgba(230,57,70,0.3)">
                        🗑️
                    </button>
                </form>
                <?php elseif ($g['jugadores_actuales'] > 0): ?>
                <span style="font-size:0.75rem;color:var(--texto-tenue)">👤 Con jugadores</span>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <!-- Agregar nuevo equipo -->
        <?php if (count($grupos) < MAX_GRUPOS): ?>
        <div class="tarjeta" style="margin-top:1rem;border:1.5px dashed var(--borde-sutil)">
            <h3 style="font-size:0.95rem;margin-bottom:0.75rem">➕ Agregar nuevo equipo</h3>
            <form method="POST" style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap">
                <?= campoCsrf() ?>
                <input type="hidden" name="accion" value="agregar_grupo">
                <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;width:100%">
                    <span style="font-size:0.85rem;color:var(--texto-secundario)">
                        Se asignará el siguiente color disponible:
                        <?php
                        $sig = array_values($coloresLibres)[0] ?? null;
                        if ($sig): ?>
                        <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:<?= $sig['hex'] ?>;vertical-align:middle;margin:0 3px"></span>
                        <strong style="color:<?= $sig['hex'] ?>"><?= htmlspecialchars($sig['nombre']) ?></strong>
                        <?php else: ?>
                        (ciclo de colores)
                        <?php endif; ?>
                    </span>
                </div>
                <label style="font-size:0.85rem;color:var(--texto-tenue)">Máx. jugadores:</label>
                <input type="number" name="nuevo_maximo" class="campo-numero-pequeno" value="4" min="1" max="<?= MAX_JUGADORES_GRUPO ?>">
                <button type="submit" class="btn btn-dorado" style="padding:0.45rem 1rem;white-space:nowrap">
                    ➕ Agregar Equipo
                </button>
            </form>
        </div>
        <?php else: ?>
        <div class="alerta alerta-info" style="margin-top:0.75rem;font-size:0.85rem">
            Máximo de <?= MAX_GRUPOS ?> equipos alcanzado.
        </div>
        <?php endif; ?>

        <!-- Iniciar desde aquí -->
        <?php if (count($preguntas) >= MIN_PREGUNTAS): ?>
        <div style="margin-top:1.25rem">
            <a href="<?= RUTA_BASE ?>admin/sala_control.php?partida_id=<?= $partidaId ?>" class="btn btn-dorado btn-grande btn-bloque">
                ▶️ Todo listo — Iniciar el Juego
            </a>
        </div>
        <?php endif; ?>
    </section>

    <!-- ══════════════════════ TAB: PREGUNTAS ══════════════════════ -->
    <section class="preguntas-panel-lista <?= $tabActiva === 'preguntas' ? 'active' : '' ?>" id="panel-preguntas" style="display:none">

        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.85rem">
            <h2 style="margin:0;font-size:1.1rem">📝 Preguntas (<?= count($preguntas) ?>)</h2>
            <span style="font-size:0.78rem;color:var(--texto-tenue)">Arrastra para reordenar</span>
        </div>

        <?php if (empty($preguntas)): ?>
        <div class="tarjeta" style="text-align:center;padding:2rem 1rem">
            <span style="font-size:2.5rem;display:block;margin-bottom:0.75rem">📝</span>
            <p>Aún no hay preguntas. Agrégalas a continuación.</p>
        </div>
        <?php else: ?>
        <div id="lista-preguntas">
            <?php foreach ($preguntas as $preg): ?>
            <div class="tarjeta-pregunta" data-id="<?= $preg['id'] ?>">
                <div class="pregunta-cabecera">
                    <span class="mango-arrastre">⠿</span>
                    <div class="numero-pregunta"><?= $preg['orden'] ?></div>
                    <span class="badge-tipo badge-<?= $preg['tipo'] ?>">
                        <?= ['opcion_multiple'=>'Múltiple','texto_libre'=>'Libre','imagen'=>'Imagen'][$preg['tipo']] ?>
                    </span>
                    <div style="flex:1"></div>
                    <button type="button" class="btn btn-contorno"
                            style="padding:0.3rem 0.5rem;font-size:0.8rem;min-height:36px;margin-right:0.25rem"
                            onclick="cargarEdicion(this)"
                            data-json="<?= htmlspecialchars(json_encode($preg), ENT_QUOTES) ?>">✏️</button>
                    <form method="POST" style="display:inline" onsubmit="return confirm('¿Eliminar esta pregunta?')">
                        <?= campoCsrf() ?>
                        <input type="hidden" name="accion" value="eliminar_pregunta">
                        <input type="hidden" name="pregunta_id" value="<?= $preg['id'] ?>">
                        <button type="submit" class="btn" style="padding:0.3rem 0.5rem;font-size:0.8rem;min-height:36px;background:var(--error-suave);color:var(--error);border:1px solid rgba(230,57,70,0.3)">🗑️</button>
                    </form>
                </div>
                <p style="color:var(--blanco-suave);font-weight:600;font-size:0.93rem;line-height:1.4;margin-bottom:0.3rem">
                    <?= htmlspecialchars($preg['enunciado']) ?>
                </p>
                <?php if ($preg['tipo'] === 'opcion_multiple' && !empty($preg['opciones'])): ?>
                <ul class="opciones-admin-lista">
                    <?php foreach ($preg['opciones'] as $op): ?>
                    <li style="color:<?= $op['es_correcta'] ? 'var(--exito)' : 'var(--texto-secundario)' ?>">
                        <?= $op['es_correcta'] ? '✓ ' : '○ ' ?><?= htmlspecialchars($op['texto']) ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <?php if ($preg['resena_biblica']): ?>
                <p style="font-size:0.78rem;color:var(--dorado);margin-top:0.3rem">📖 Reseña incluida</p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (count($preguntas) >= MIN_PREGUNTAS): ?>
        <div style="margin:1rem 0">
            <a href="<?= RUTA_BASE ?>admin/sala_control.php?partida_id=<?= $partidaId ?>" class="btn btn-dorado btn-grande btn-bloque">
                ▶️ Todo listo — Iniciar el Juego
            </a>
        </div>
        <?php endif; ?>

        <!-- ── Formulario Agregar/Editar Pregunta ── -->
        <div class="tarjeta" style="margin-top:1rem">
            <h3 id="form-pregunta-titulo" style="margin-bottom:1rem;font-size:1.05rem">➕ Agregar Pregunta</h3>

            <form method="POST" enctype="multipart/form-data" id="form-pregunta">
                <?= campoCsrf() ?>
                <input type="hidden" name="accion" id="form_accion" value="agregar_pregunta">
                <input type="hidden" name="pregunta_id_editar" id="pregunta_id_editar" value="">

                <div class="grupo-campo">
                    <label class="etiqueta" for="tipo">Tipo de pregunta</label>
                    <select name="tipo" id="tipo" class="campo-select" onchange="cambiarTipo(this.value)">
                        <option value="opcion_multiple">📝 Opción Múltiple</option>
                        <option value="texto_libre">✏️ Texto Libre</option>
                        <option value="imagen">🖼️ Con Imagen</option>
                    </select>
                </div>

                <div class="grupo-campo">
                    <label class="etiqueta" for="enunciado">Enunciado</label>
                    <textarea name="enunciado" id="enunciado" class="campo-area" rows="3" required placeholder="¿Cuántos años vivió Matusalén?"></textarea>
                </div>

                <div id="seccion-imagen" style="display:none" class="grupo-campo">
                    <label class="etiqueta" for="imagen_pregunta">Imagen</label>
                    <input type="file" name="imagen_pregunta" id="imagen_pregunta" class="campo-texto"
                           accept="image/*" capture="environment" style="padding:0.5rem"
                           onchange="previewImg(this)">
                    <img id="img-preview" style="display:none;max-width:100%;border-radius:8px;margin-top:0.5rem" alt="Vista previa">
                </div>

                <div id="seccion-opciones">
                    <label class="etiqueta" style="margin-bottom:0.5rem;display:block">Opciones (marca la correcta)</label>
                    <?php $letras = ['A','B','C','D']; for ($i=0; $i<4; $i++): ?>
                    <div class="opcion-item" style="margin-bottom:0.4rem">
                        <input type="radio" name="opcion_correcta" value="<?= $i ?>" id="radio_<?= $i ?>"
                               <?= $i===0 ? 'checked' : '' ?> style="accent-color:var(--exito);width:20px;height:20px;cursor:pointer">
                        <label for="radio_<?= $i ?>" style="font-weight:700;color:var(--dorado);min-width:22px;cursor:pointer"><?= $letras[$i] ?>)</label>
                        <input type="text" name="opciones[<?= $i ?>]" class="campo-texto" style="padding:0.5rem 0.65rem" placeholder="Opción <?= $letras[$i] ?>">
                    </div>
                    <?php endfor; ?>
                </div>

                <div id="seccion-respuesta" style="display:none" class="grupo-campo">
                    <label class="etiqueta" for="respuesta_correcta">Respuesta de referencia</label>
                    <input type="text" name="respuesta_correcta" id="respuesta_correcta" class="campo-texto" placeholder="Respuesta esperada...">
                </div>

                <div class="grupo-campo">
                    <label class="etiqueta" for="resena_biblica">Reseña Bíblica (opcional)</label>
                    <textarea name="resena_biblica" id="resena_biblica" class="campo-area" rows="2" placeholder="Génesis 5:27..."></textarea>
                </div>

                <div style="display:flex;gap:0.5rem;margin-top:0.85rem">
                    <button type="submit" id="btn-guardar-preg" class="btn btn-dorado btn-bloque">✅ Agregar</button>
                    <button type="button" id="btn-cancelar-edit" class="btn btn-contorno" style="display:none" onclick="cancelarEdicion()">❌</button>
                </div>
            </form>
        </div>
    </section>

</main>

<script>
// ── TABS ──────────────────────────────────────────────
const TABS = {
    equipos:   document.getElementById('panel-equipos'),
    preguntas: document.getElementById('panel-preguntas'),
};

function switchTab(tab) {
    Object.keys(TABS).forEach(k => {
        const el = TABS[k];
        const btn = document.querySelector(`.mobile-tab[onclick*="${k}"]`);
        if (k === tab) {
            el.style.display = 'block';
            el.classList.add('active');
            btn?.classList.add('active');
        } else {
            el.style.display = 'none';
            el.classList.remove('active');
            btn?.classList.remove('active');
        }
    });
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Inicializar tab activa
switchTab('<?= htmlspecialchars($tabActiva, ENT_QUOTES, 'UTF-8') ?>');
const CSRF_TOKEN = <?= json_encode(obtenerTokenCsrf()) ?>;

// ── TIPO DE PREGUNTA ──────────────────────────────────
function cambiarTipo(tipo) {
    document.getElementById('seccion-opciones').style.display  = tipo === 'opcion_multiple' ? 'block' : 'none';
    document.getElementById('seccion-respuesta').style.display = tipo !== 'opcion_multiple'  ? 'block' : 'none';
    document.getElementById('seccion-imagen').style.display    = tipo === 'imagen'            ? 'block' : 'none';
}
cambiarTipo('opcion_multiple');

// ── IMAGE PREVIEW ─────────────────────────────────────
function previewImg(input) {
    const prev = document.getElementById('img-preview');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = e => { prev.src = e.target.result; prev.style.display = 'block'; };
        reader.readAsDataURL(input.files[0]);
    }
}

// ── EDITAR PREGUNTA ───────────────────────────────────
function cargarEdicion(btn) {
    const data = JSON.parse(btn.getAttribute('data-json'));
    document.getElementById('form_accion').value = 'editar_pregunta';
    document.getElementById('pregunta_id_editar').value = data.id;
    document.getElementById('tipo').value = data.tipo;
    document.getElementById('enunciado').value = data.enunciado;
    document.getElementById('resena_biblica').value = data.resena_biblica || '';
    document.getElementById('respuesta_correcta').value = data.respuesta_correcta || '';
    cambiarTipo(data.tipo);

    // Limpiar opciones y radio previos
    for (let i = 0; i < 4; i++) {
        const inp = document.querySelector(`input[name="opciones[${i}]"]`);
        if (inp) inp.value = '';
    }
    const radio0 = document.getElementById('radio_0');
    if (radio0) radio0.checked = true;

    if (data.tipo === 'opcion_multiple' && data.opciones) {
        data.opciones.forEach((op, idx) => {
            if (idx < 4) {
                document.querySelector(`input[name="opciones[${idx}]"]`).value = op.texto;
                if (op.es_correcta == 1) document.getElementById(`radio_${idx}`).checked = true;
            }
        });
    }

    const prev = document.getElementById('img-preview');
    if (prev) {
        if (data.tipo === 'imagen' && data.imagen_url) {
            prev.src = data.imagen_url;
            prev.style.display = 'block';
        } else {
            prev.src = '';
            prev.style.display = 'none';
        }
    }

    document.getElementById('form-pregunta-titulo').textContent = '✏️ Editar Pregunta';
    document.getElementById('btn-guardar-preg').textContent = '💾 Guardar Cambios';
    document.getElementById('btn-cancelar-edit').style.display = 'inline-flex';

    document.getElementById('form-pregunta').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function cancelarEdicion() {
    document.getElementById('form-pregunta').reset();
    document.getElementById('form_accion').value = 'agregar_pregunta';
    document.getElementById('pregunta_id_editar').value = '';
    document.getElementById('form-pregunta-titulo').textContent = '➕ Agregar Pregunta';
    document.getElementById('btn-guardar-preg').textContent = '✅ Agregar';
    document.getElementById('btn-cancelar-edit').style.display = 'none';
    const prev = document.getElementById('img-preview');
    if (prev) { prev.src = ''; prev.style.display = 'none'; }
    cambiarTipo('opcion_multiple');
}

// ── SORTABLE (reordenar preguntas) ────────────────────
const listaPreg = document.getElementById('lista-preguntas');
if (listaPreg) {
    new Sortable(listaPreg, {
        animation: 200,
        handle: '.mango-arrastre',
        onEnd() {
            const ids = [...listaPreg.querySelectorAll('.tarjeta-pregunta')].map(el => el.dataset.id);
            listaPreg.querySelectorAll('.numero-pregunta').forEach((el, i) => el.textContent = i + 1);
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'accion=reordenar&csrf_token=' + encodeURIComponent(CSRF_TOKEN) + '&orden_json=' + encodeURIComponent(JSON.stringify(ids)),
            });
        }
    });
}
</script>
</body>
</html>
