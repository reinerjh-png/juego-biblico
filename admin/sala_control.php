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
    redirigir('admin/editar_partida.php?partida_id=' . $partidaId . '&tab=preguntas');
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Sala de Control — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css?v=<?= VERSION_APP ?>">
</head>
<body class="pagina-admin has-bottom-bar" data-partida-id="<?= $partidaId ?>">

<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <span class="icono">🎮</span>
        <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
            Control · <strong style="color:var(--dorado)"><?= htmlspecialchars($partida['codigo_sala']) ?></strong>
        </span>
    </div>
    <nav class="admin-topbar-acciones">
        <span style="color:var(--texto-secundario);font-size:0.8rem;white-space:nowrap" id="estado-conexion">
            ● Conectado
        </span>
        <!-- Desktop-only cancel button (mobile uses bottom bar) -->
        <form method="POST" style="display:inline;margin:0" class="desktop-cancel-form" onsubmit="return confirm('¿Seguro que deseas cancelar esta partida en curso?')">
            <input type="hidden" name="accion" value="cancelar_partida">
            <button type="submit" class="btn btn-peligro" style="padding:0.35rem 0.7rem;font-size:0.8rem">
                ⛔ Cancelar
            </button>
        </form>
    </nav>
</header>

<main style="padding:var(--spacing-md);max-width:1500px;margin:0 auto">
    <div class="sala-control-layout">

        <!-- PANEL: Pregunta activa -->
        <section class="panel-pregunta-admin">
            <div id="enunciado-activo">
                <div class="cargando-centro">
                    <div class="spinner"></div>
                    <p>Cargando pregunta...</p>
                </div>
            </div>
        </section>

        <!-- PANEL: Respuestas y puntajes -->
        <aside>
            <!-- Zona ganador declarado -->
            <div id="zona-ganador-admin" style="display:none;padding:0.85rem 1rem;border-radius:var(--radio-lg);border:2px solid;font-family:var(--fuente-titulo);font-size:1rem;margin-bottom:0.85rem;text-align:center;animation:brillar 2s ease-in-out infinite">
            </div>

            <!-- Respuestas en tiempo real -->
            <div class="panel-respuestas-admin">
                <h3 style="font-size:0.9rem;margin:0 0 0.65rem;color:var(--dorado)">
                    📨 Respuestas en tiempo real
                </h3>
                <div id="tabla-respuestas-vivo" class="tabla-respuestas-vivo">
                    <p style="color:var(--texto-tenue);text-align:center;padding:1.5rem 0.5rem;font-size:0.9rem">
                        Esperando respuestas de los jugadores...
                    </p>
                </div>
            </div>

            <!-- Puntajes -->
            <div class="panel-puntajes">
                <h3 style="font-size:0.9rem;margin:0 0 0.65rem;color:var(--dorado)">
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

<!-- Mobile Bottom Action Bar -->
<div class="bottom-action-bar" id="bottom-bar">
    <form method="POST" style="display:contents" onsubmit="return confirm('¿Cancelar esta partida?')">
        <input type="hidden" name="accion" value="cancelar_partida">
        <button type="submit" class="btn btn-peligro" style="flex:0.7;font-size:0.85rem">
            ⛔ Cancelar
        </button>
    </form>
    <button id="btn-siguiente-pregunta-mobile" class="btn btn-dorado" style="display:none;flex:1;font-size:0.85rem">
        Siguiente →
    </button>
    <button id="btn-ver-resultados-mobile" class="btn btn-exito" style="display:none;flex:1;font-size:0.85rem">
        🏁 Resultados
    </button>
</div>

<!-- Desktop-only buttons (hidden on mobile, controlled by JS) -->
<div style="display:none">
    <button id="btn-siguiente-pregunta">Siguiente Pregunta →</button>
    <button id="btn-ver-resultados">🏁 Ver Resultados</button>
</div>

<div id="contenedor-toasts"></div>

<script src="<?= RUTA_BASE ?>assets/js/polling.js?v=<?= VERSION_APP ?>"></script>
<script src="<?= RUTA_BASE ?>assets/js/admin_sala.js?v=<?= VERSION_APP ?>"></script>
<script>
// Sync mobile bottom bar buttons with desktop buttons
const isMobile = window.innerWidth <= 768;

// Hide desktop cancel on mobile
if (isMobile) {
    const desktopCancel = document.querySelector('.desktop-cancel-form');
    if (desktopCancel) desktopCancel.style.display = 'none';
}

// Mirror desktop button visibility to mobile buttons
const observer = new MutationObserver(function() {
    const btnSig = document.getElementById('btn-siguiente-pregunta');
    const btnRes = document.getElementById('btn-ver-resultados');
    const btnSigM = document.getElementById('btn-siguiente-pregunta-mobile');
    const btnResM = document.getElementById('btn-ver-resultados-mobile');
    
    if (btnSig && btnSigM) {
        btnSigM.style.display = btnSig.style.display === 'none' ? 'none' : 'flex';
        btnSigM.disabled = btnSig.disabled;
        btnSigM.textContent = btnSig.textContent;
    }
    if (btnRes && btnResM) {
        btnResM.style.display = btnRes.style.display === 'none' ? 'none' : 'flex';
    }
});

// Observe both hidden buttons for style/attribute changes
['btn-siguiente-pregunta', 'btn-ver-resultados'].forEach(id => {
    const el = document.getElementById(id);
    if (el) {
        observer.observe(el, { attributes: true, attributeFilter: ['style', 'disabled'] });
    }
});

// Mobile button click handlers
const btnSigM = document.getElementById('btn-siguiente-pregunta-mobile');
if (btnSigM) {
    btnSigM.addEventListener('click', function() {
        const btnSig = document.getElementById('btn-siguiente-pregunta');
        if (btnSig) btnSig.click();
    });
}

const btnResM = document.getElementById('btn-ver-resultados-mobile');
if (btnResM) {
    btnResM.addEventListener('click', function() {
        const btnRes = document.getElementById('btn-ver-resultados');
        if (btnRes) btnRes.click();
    });
}
</script>
</body>
</html>
