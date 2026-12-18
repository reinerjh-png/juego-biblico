<?php
/**
 * admin/resultados.php — Pantalla de resultados finales para el administrador
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

$db        = obtenerConexion();
$partidaId = (int)($_GET['partida_id'] ?? 0);

// Si no se pasa ID, buscar la última finalizada
if (!$partidaId) {
    $stmt = $db->query("SELECT id FROM partidas WHERE estado='finalizada' ORDER BY created_at DESC LIMIT 1");
    $ult  = $stmt->fetch();
    if ($ult) $partidaId = $ult['id'];
}

if (!$partidaId) redirigir('admin/dashboard.php');

$stmtP = $db->prepare("SELECT * FROM partidas WHERE id = ?");
$stmtP->execute([$partidaId]);
$partida = $stmtP->fetch();
if (!$partida) redirigir('admin/dashboard.php');

// Finalizar la partida si está en juego
if ($partida['estado'] === 'en_juego') {
    $db->prepare("UPDATE partidas SET estado='finalizada' WHERE id=?")->execute([$partidaId]);
    $partida['estado'] = 'finalizada';
}

$puntajes = obtenerPuntajesPorPartida($partidaId);
$empate   = analizarEmpatePuntajes($puntajes);

// Obtener castigos disponibles
$castigos = $db->query("SELECT * FROM castigos WHERE activo=1 ORDER BY id")->fetchAll();

// Procesar selección de castigo
$mensaje = '';
$error   = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requerirCsrfHtml();
    $accion    = $_POST['accion'] ?? '';
    $castigoId = (int)($_POST['castigo_id'] ?? 0);

    if ($accion === 'aplicar_castigo' && $castigoId) {
        if ($empate['hay_empate']) {
            $error = 'Hay un empate en el marcador; no se asignó castigo automático.';
        } elseif (count($puntajes) < 2) {
            $error = 'Se necesitan al menos 2 equipos para asignar un castigo.';
        } else {
            $stmtCat = $db->prepare("SELECT id FROM castigos WHERE id = ? AND activo = 1");
            $stmtCat->execute([$castigoId]);
            if (!$stmtCat->fetchColumn()) {
                $error = 'El castigo seleccionado no está activo o no existe.';
            } else {
                $grupoGanadorId  = (int)($puntajes[0]['id'] ?? 0);
                $grupoPerdedorId = (int)($puntajes[count($puntajes) - 1]['id'] ?? 0);

                try {
                    $db->beginTransaction();
                    $stmtChk = $db->prepare("SELECT id FROM castigos_asignados WHERE partida_id = ? FOR UPDATE");
                    $stmtChk->execute([$partidaId]);
                    if ($stmtChk->fetchColumn()) {
                        $db->rollBack();
                        $mensaje = 'El castigo ya había sido asignado (posiblemente por el equipo ganador).';
                    } else {
                        $stmtCa = $db->prepare("
                            INSERT INTO castigos_asignados (partida_id, grupo_ganador_id, grupo_perdedor_id, castigo_id)
                            VALUES (?, ?, ?, ?)
                        ");
                        $stmtCa->execute([$partidaId, $grupoGanadorId, $grupoPerdedorId, $castigoId]);
                        $db->commit();
                        $mensaje = 'Castigo asignado correctamente.';
                    }
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    $error = 'No se pudo asignar el castigo. Intenta nuevamente.';
                }
            }
        }
    }
}

// Verificar si ya hay castigo asignado
$stmtCaExiste = $db->prepare("SELECT * FROM castigos_asignados WHERE partida_id = ? LIMIT 1");
$stmtCaExiste->execute([$partidaId]);
$castigoAsignado = $stmtCaExiste->fetch();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Resultados Finales — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css">
    <style>
        .podio-entrada-1 { animation: aparecer 0.5s ease 0.2s both; }
        .podio-entrada-2 { animation: aparecer 0.5s ease 0.0s both; }
        .podio-entrada-3 { animation: aparecer 0.5s ease 0.4s both; }
    </style>
</head>
<body class="pagina-admin">
<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <span class="icono">🏆</span>
        Resultados Finales · <?= htmlspecialchars($partida['codigo_sala']) ?>
    </div>
    <nav class="admin-topbar-acciones">
        <a href="<?= RUTA_BASE ?>admin/dashboard.php" class="btn btn-contorno" style="padding:0.4rem 1rem;font-size:0.9rem">
            ← Dashboard
        </a>
    </nav>
</header>

<main class="admin-contenido" style="max-width:900px;text-align:center">
    <h1 style="margin-bottom:0.5rem">🎉 ¡Fin del Juego!</h1>
    <p style="color:var(--texto-secundario);margin-bottom:2rem">Sala: <?= htmlspecialchars($partida['codigo_sala']) ?></p>

    <?php if ($mensaje): ?>
    <div class="alerta alerta-exito"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alerta alerta-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!empty($puntajes)): ?>
    <!-- PODIO -->
    <div class="tarjeta" style="margin-bottom:2rem;overflow:visible">
        <h2 style="margin-bottom:1.5rem">🥇 Podio de Campeones</h2>
        
        <div class="podio-contenedor">
            <?php 
            // Reordenar: 2do, 1ro, 3ro
            $orden = [1, 0, 2]; // índices a mostrar
            $clases = ['segundo-lugar', 'primer-lugar', 'tercer-lugar'];
            $medallas = ['🥈', '🥇', '🥉'];
            $entradas = ['podio-entrada-2', 'podio-entrada-1', 'podio-entrada-3'];
            
            foreach ($orden as $pos => $idx):
                if (!isset($puntajes[$idx])) continue;
                $pg = $puntajes[$idx];
            ?>
            <div class="podio-lugar <?= $clases[$pos] ?> <?= $entradas[$pos] ?>"
                 style="border-color:<?= htmlspecialchars($pg['color_hex']) ?>">
                <div class="podio-medalla"><?= $medallas[$pos] ?></div>
                <div class="podio-nombre" style="color:<?= htmlspecialchars($pg['color_hex']) ?>">
                    <?= htmlspecialchars($pg['nombre']) ?>
                </div>
                <div class="podio-puntos"><?= $pg['total_puntos'] ?> pts</div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Tabla completa -->
    <div class="contenedor-tabla" style="margin-bottom:2rem;text-align:left">
        <div class="tabla-cabecera">
            <h3>📊 Clasificación completa</h3>
        </div>
        <table class="tabla-datos">
            <thead>
                <tr>
                    <th style="text-align:center">#</th>
                    <th>Equipo</th>
                    <th style="text-align:center">Puntos</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($puntajes as $pos => $pg): ?>
                <tr>
                    <td style="text-align:center;font-family:var(--fuente-titulo);color:var(--dorado)"><?= $pos + 1 ?></td>
                    <td>
                        <div style="display:flex;align-items:center;gap:0.75rem">
                            <div style="width:16px;height:16px;border-radius:50%;background:<?= htmlspecialchars($pg['color_hex']) ?>;flex-shrink:0"></div>
                            <?= htmlspecialchars($pg['nombre']) ?>
                        </div>
                    </td>
                    <td style="text-align:center;font-weight:700;font-size:1.2rem;color:var(--dorado-claro)">
                        <?= $pg['total_puntos'] ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- SECCIÓN DE CASTIGOS — el admin siempre puede aplicar/ver castigos independiente de con_castigo -->
    <?php if (!$castigoAsignado && $empate['hay_empate']): ?>
    <div class="seccion-castigo" style="text-align:center">
        <h2 style="margin-bottom:0.5rem">🤝 Empate en el Marcador</h2>
        <p style="color:var(--texto-secundario)">
            Dos o más equipos empataron en el primer o último puesto, por lo que no se asignará castigo automático.
        </p>
        <a href="<?= RUTA_BASE ?>admin/dashboard.php" class="btn btn-contorno" style="margin-top:1rem">← Volver al Dashboard</a>
    </div>
    <?php elseif (!$castigoAsignado): ?>
    <div class="seccion-castigo" id="seccion-castigo-form" style="text-align:left">
        <h2 style="text-align:center;margin-bottom:0.5rem">⚡ ¿Imponer Castigo?</h2>
        <?php if ($partida['con_castigo']): ?>
        <div class="alerta alerta-info" style="margin-bottom:1.5rem;text-align:center">
            El equipo ganador (<strong style="color:<?= htmlspecialchars($puntajes[0]['color_hex'] ?? '#fff') ?>"><?= htmlspecialchars($puntajes[0]['nombre'] ?? '') ?></strong>)
            puede estar votando en sus dispositivos. Puedes asignar el castigo directamente a continuación, o esperar su decisión.
        </div>
        <?php else: ?>
        <div class="alerta alerta-info" style="margin-bottom:1.5rem;text-align:center">
            La opción de castigo para jugadores está desactivada en esta partida. Como administrador siempre puedes aplicar un castigo manualmente.
        </div>
        <?php endif; ?>

        <!-- Aviso que aparece cuando los jugadores ya eligieron (oculto inicialmente) -->
        <div id="aviso-jugadores-eligieron" class="alerta alerta-advertencia"
             style="display:none;margin-bottom:1.5rem;text-align:center">
            ⚡ <strong>¡El equipo ganador ya eligió un castigo!</strong><br>
            La selección de castigos ha sido bloqueada. Haz clic en <strong>Actualizar resultado</strong> para ver el castigo elegido.
        </div>

        <?php if (!empty($castigos)): ?>
        <form method="POST" id="form-castigo">
            <?= campoCsrf() ?>
            <input type="hidden" name="accion" value="aplicar_castigo">

            <div class="grid-castigos" id="grid-castigos">
                <?php foreach ($castigos as $c): ?>
                <label class="card-castigo" for="cast-<?= $c['id'] ?>">
                    <input type="radio" name="castigo_id" id="cast-<?= $c['id'] ?>" value="<?= $c['id'] ?>"
                           style="position:absolute;opacity:0">
                    <span style="font-size:1.5rem;display:block;margin-bottom:0.5rem">⚡</span>
                    <?= htmlspecialchars($c['descripcion']) ?>
                </label>
                <?php endforeach; ?>
            </div>

            <div style="display:flex;gap:1rem;justify-content:center;margin-top:1.5rem;flex-wrap:wrap">
                <button type="button" class="btn btn-contorno btn-grande"
                        id="btn-no-castigo"
                        onclick="window.location.href='<?= RUTA_BASE ?>admin/dashboard.php'">
                    No, felicitar y terminar
                </button>
                <button type="submit" class="btn btn-peligro btn-grande"
                        id="btn-aplicar-castigo"
                        onclick="return document.querySelector('input[name=castigo_id]:checked') || (alert('Selecciona un castigo primero'), false)">
                    ⚡ Aplicar Castigo
                </button>
            </div>
        </form>
        <?php else: ?>
        <div class="alerta alerta-info">No hay castigos disponibles. <a href="<?= RUTA_BASE ?>admin/gestionar_castigos.php">Agregar castigos</a>.</div>
        <?php endif; ?>

        <!-- Botón actualizar: deshabilitado hasta que los jugadores elijan -->
        <div style="margin-top:1.5rem;text-align:center">
            <button type="button"
                    id="btn-actualizar-castigo"
                    class="btn btn-dorado btn-grande"
                    disabled
                    title="Se habilitará cuando el equipo ganador elija un castigo"
                    onclick="window.location.reload()">
                🔄 Actualizar resultado
            </button>
            <p id="txt-btn-actualizar" style="font-size:0.82rem;color:var(--texto-secundario);margin-top:0.5rem">
                Se habilitará si el equipo ganador elige un castigo antes que tú.
            </p>
        </div>
    </div>

    <?php else: ?>
    <!-- Castigo ya asignado al cargar la página -->
    <?php
        $stmtCDesc = $db->prepare("SELECT c.descripcion, g.nombre AS nombre_perdedor FROM castigos c JOIN castigos_asignados ca ON ca.castigo_id = c.id JOIN grupos g ON g.id = ca.grupo_perdedor_id WHERE ca.partida_id = ? LIMIT 1");
        $stmtCDesc->execute([$partidaId]);
        $rowCastigo = $stmtCDesc->fetch();
    ?>
    <div class="seccion-castigo" style="text-align:center">
        <span style="font-size:3rem;display:block;margin-bottom:1rem">⚡</span>
        <h3 style="color:var(--error)">Castigo Asignado</h3>
        <p style="font-size:1.2rem;color:var(--blanco-suave);margin-top:0.75rem">
            "<?= htmlspecialchars($rowCastigo['descripcion'] ?? '') ?>"
        </p>
        <?php if (!empty($rowCastigo['nombre_perdedor'])): ?>
        <p style="color:var(--texto-secundario);margin-top:0.5rem;font-size:0.95rem">
            Para el equipo: <strong style="color:var(--blanco-suave)"><?= htmlspecialchars($rowCastigo['nombre_perdedor']) ?></strong>
        </p>
        <?php endif; ?>
    </div>
    <?php endif; ?> <!-- Cierre de !$castigoAsignado -->

    <!-- BOTÓN REVANCHA -->
    <div style="margin-top:2.5rem;padding:2rem;background:rgba(201,168,76,0.06);border:1px solid rgba(201,168,76,0.2);border-radius:16px;text-align:center">
        <div style="font-size:2.5rem;margin-bottom:0.75rem">🔁</div>
        <h3 style="margin:0 0 0.5rem;color:var(--dorado)">¿Quieren otra ronda?</h3>
        <p style="color:var(--texto-secundario);margin-bottom:1.25rem;font-size:0.95rem">
            Se guardará la configuración y las preguntas, dándote un nuevo código de sala para que otros jueguen o para guardar para después.
        </p>
        <a href="<?= RUTA_BASE ?>admin/crear_grupos.php?clonar_de=<?= $partidaId ?>" class="btn btn-dorado btn-grande" style="font-size:1.1rem;padding:0.85rem 2.5rem;display:inline-block">
            🔁 Reutilizar Preguntas (Otra Partida)
        </a>
    </div>

    <?php endif; ?> <!-- Cierre de !empty($puntajes) -->

</main>

<script>
// ─── Selección visual de cards de castigo ─────────────────────────────────
document.querySelectorAll('.card-castigo').forEach(card => {
    card.addEventListener('click', function() {
        document.querySelectorAll('.card-castigo').forEach(c => c.classList.remove('seleccionado'));
        this.classList.add('seleccionado');
    });
});

// ─── Polling: detectar si los jugadores eligen castigo antes que el admin ──
<?php if (!$castigoAsignado): ?>
(function () {
    const PARTIDA_ID    = <?= $partidaId ?>;
    const BASE_URL      = '<?= RUTA_BASE ?>';
    let   intervalo     = null;
    let   bloqueado     = false;

    function bloquearFormulario() {
        if (bloqueado) return;
        bloqueado = true;

        // Deshabilitar todas las opciones de castigo
        document.querySelectorAll('#grid-castigos input[type=radio]').forEach(r => r.disabled = true);
        document.querySelectorAll('#grid-castigos .card-castigo').forEach(c => {
            c.style.opacity = '0.45';
            c.style.pointerEvents = 'none';
        });

        // Deshabilitar botones del formulario
        const btnAplicar = document.getElementById('btn-aplicar-castigo');
        const btnNo      = document.getElementById('btn-no-castigo');
        if (btnAplicar) { btnAplicar.disabled = true; btnAplicar.style.opacity = '0.45'; }
        if (btnNo)      { btnNo.disabled = true; btnNo.style.opacity = '0.45'; }

        // Mostrar aviso
        const aviso = document.getElementById('aviso-jugadores-eligieron');
        if (aviso) aviso.style.display = 'block';

        // Habilitar botón de actualizar
        const btnActualizar = document.getElementById('btn-actualizar-castigo');
        const txtActualizar = document.getElementById('txt-btn-actualizar');
        if (btnActualizar) {
            btnActualizar.disabled = false;
            btnActualizar.style.animation = 'parpadeo-dorado 1.2s ease-in-out infinite';
        }
        if (txtActualizar) {
            txtActualizar.textContent = '¡El equipo ganador ya eligió! Haz clic para ver el resultado.';
            txtActualizar.style.color = 'var(--dorado)';
        }
    }

    async function verificarCastigo() {
        try {
            const res  = await fetch(BASE_URL + 'api/estado_castigo.php?admin=1&partida_id=' + PARTIDA_ID);
            const data = await res.json();
            if (data.estado === 'asignado') {
                clearInterval(intervalo);
                bloquearFormulario();
            }
        } catch (e) { /* silenciar errores de red */ }
    }

    // Iniciar polling cada 3 segundos
    intervalo = setInterval(verificarCastigo, 3000);
})();
<?php endif; ?>
</script>

<style>
@keyframes parpadeo-dorado {
    0%, 100% { box-shadow: 0 0 0 0 rgba(201, 168, 76, 0); }
    50%       { box-shadow: 0 0 0 6px rgba(201, 168, 76, 0.45); }
}
</style>
</body>
</html>
