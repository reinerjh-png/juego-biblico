<?php
/**
 * admin/sala_control.php — Panel de control durante el juego en vivo
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

$db        = obtenerConexion();
$partidaId = (int)($_GET['partida_id'] ?? 0);

if (!$partidaId) redirigir('admin/dashboard.php');

// Manejar acción de cancelar partida
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'cancelar_partida') {
    $db->prepare("UPDATE partidas SET estado = 'cancelada' WHERE id = ?")->execute([$partidaId]);
    redirigir('admin/dashboard.php');
}

$stmtP = $db->prepare("SELECT * FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
$partida = $stmtP->fetch();
if (!$partida) redirigir('admin/dashboard.php');

// Si la partida está finalizada o cancelada, redirigir
if ($partida['estado'] === 'finalizada') {
    redirigir('admin/resultados.php?partida_id=' . $partidaId);
}
if ($partida['estado'] === 'cancelada') {
    redirigir('admin/dashboard.php');
}

// Obtener preguntas
$stmtPregs = $db->prepare("SELECT COUNT(*) FROM preguntas WHERE partida_id = ?");
$stmtPregs->execute([$partidaId]);
$totalPreguntas = (int)$stmtPregs->fetchColumn();

if ($totalPreguntas < MIN_PREGUNTAS) {
    redirigir('admin/crear_preguntas.php?partida_id=' . $partidaId);
}

// Iniciar el juego si está en "esperando"
if ($partida['estado'] === 'esperando') {
    // Activar primera pregunta
    $stmtPrim = $db->prepare("
        SELECT id, orden FROM preguntas WHERE partida_id = ? ORDER BY orden ASC LIMIT 1
    ");
    $stmtPrim->execute([$partidaId]);
    $primeraPregunta = $stmtPrim->fetch();

    if ($primeraPregunta) {
        $db->prepare("UPDATE preguntas SET estado='activa' WHERE id=?")->execute([$primeraPregunta['id']]);
        $db->prepare("UPDATE partidas SET estado='en_juego', pregunta_actual=? WHERE id=?")->execute([$primeraPregunta['orden'], $partidaId]);
        $partida['estado']          = 'en_juego';
        $partida['pregunta_actual'] = $primeraPregunta['orden'];
    }
}

$puntajes = obtenerPuntajesPorPartida($partidaId);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sala de Control — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css?v=<?= VERSION_APP ?>">
</head>
<body class="pagina-admin" data-partida-id="<?= $partidaId ?>">

<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <span class="icono">🎮</span>
        Sala de Control · <strong style="color:var(--dorado)"><?= htmlspecialchars($partida['codigo_sala']) ?></strong>
    </div>
    <nav class="admin-topbar-acciones" style="align-items:center;gap:1.25rem">
        <span style="color:var(--texto-secundario);font-size:0.85rem" id="estado-conexion">
            ● Conectado
        </span>
        <form method="POST" style="display:inline;margin:0" onsubmit="return confirm('¿Seguro que deseas cancelar esta partida en curso? Esto devolverá a todos los jugadores al lobby.')">
            <input type="hidden" name="accion" value="cancelar_partida">
            <button type="submit" class="btn btn-peligro" style="padding:0.4rem 0.8rem;font-size:0.85rem">
                ⛔ Cancelar Partida
            </button>
        </form>
        <button id="btn-siguiente-pregunta" class="btn btn-dorado" style="display:none">
            Siguiente Pregunta →
        </button>
        <button id="btn-ver-resultados" class="btn btn-exito" style="display:none">
            🏁 Ver Resultados
        </button>
    </nav>
</header>

<main style="padding:1rem 1.5rem;max-width:1500px;margin:0 auto">
    <div class="sala-control-layout">

        <!-- PANEL IZQUIERDO: Pregunta activa -->
        <section class="panel-pregunta-admin">
            <div id="enunciado-activo">
                <div class="cargando-centro">
                    <div class="spinner"></div>
                    <p>Cargando pregunta...</p>
                </div>
            </div>
        </section>

        <!-- PANEL DERECHO: Respuestas y puntajes -->
        <aside>
            <!-- Zona ganador declarado -->
            <div id="zona-ganador-admin" style="display:none;padding:1rem 1.5rem;border-radius:var(--radio-lg);border:2px solid;font-family:var(--fuente-titulo);font-size:1.1rem;margin-bottom:1rem;text-align:center;animation:brillar 2s ease-in-out infinite">
            </div>

            <!-- Respuestas en tiempo real -->
            <div class="panel-respuestas-admin">
                <h3 style="font-size:0.95rem;margin:0 0 0.75rem;color:var(--dorado)">
                    📨 Respuestas en tiempo real
                </h3>
                <div id="tabla-respuestas-vivo" class="tabla-respuestas-vivo">
                    <p style="color:var(--texto-tenue);text-align:center;padding:2rem">
                        Esperando respuestas de los jugadores...
                    </p>
                </div>
            </div>

            <!-- Puntajes -->
            <div class="panel-puntajes">
                <h3 style="font-size:0.95rem;margin:0 0 0.75rem;color:var(--dorado)">
                    🏆 Puntajes
                </h3>
                <div id="puntajes-live">
                    <?php foreach ($puntajes as $pg): ?>
                    <div class="puntaje-fila">
                        <div class="puntaje-grupo">
                            <div class="punto-color" style="background:<?= htmlspecialchars($pg['color_hex']) ?>"></div>
                            <span><?= htmlspecialchars($pg['nombre']) ?></span>
                        </div>
                        <span class="puntaje-numero"><?= $pg['total_puntos'] ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>
    </div>
</main>

<div id="contenedor-toasts"></div>

<script src="<?= RUTA_BASE ?>assets/js/polling.js?v=<?= VERSION_APP ?>"></script>
<script src="<?= RUTA_BASE ?>assets/js/admin_sala.js?v=<?= VERSION_APP ?>"></script>
</body>
</html>
