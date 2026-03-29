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

// Obtener castigos disponibles
$castigos = $db->query("SELECT * FROM castigos WHERE activo=1 ORDER BY id")->fetchAll();

// Procesar selección de castigo
$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion    = $_POST['accion'] ?? '';
    $castigoId = (int)($_POST['castigo_id'] ?? 0);

    if ($accion === 'aplicar_castigo' && $castigoId) {
        $grupoGanadorId  = (int)($puntajes[0]['id'] ?? 0);
        $grupoPerdedorId = (int)(end($puntajes)['id'] ?? 0);

        $stmtCa = $db->prepare("
            INSERT INTO castigos_asignados (partida_id, grupo_ganador_id, grupo_perdedor_id, castigo_id)
            VALUES (?, ?, ?, ?)
        ");
        $stmtCa->execute([$partidaId, $grupoGanadorId, $grupoPerdedorId, $castigoId]);
        $mensaje = 'Castigo asignado correctamente.';
    }

    if ($accion === 'revancha') {
        // Resetear estado de la partida
        $db->prepare("UPDATE partidas SET estado = 'esperando', pregunta_actual = 0 WHERE id = ?")->execute([$partidaId]);
        // Resetear preguntas al estado pendiente
        $db->prepare("UPDATE preguntas SET estado = 'pendiente' WHERE partida_id = ?")->execute([$partidaId]);
        // Limpiar respuestas
        $db->prepare("DELETE r FROM respuestas r JOIN preguntas p ON r.pregunta_id = p.id WHERE p.partida_id = ?")->execute([$partidaId]);
        // Limpiar puntuaciones
        $db->prepare("DELETE FROM puntuacion WHERE partida_id = ?")->execute([$partidaId]);
        // Limpiar castigos asignados
        $db->prepare("DELETE FROM castigos_asignados WHERE partida_id = ?")->execute([$partidaId]);
        // Limpiar votos de castigo
        $db->prepare("DELETE FROM votos_castigo WHERE partida_id = ?")->execute([$partidaId]);
        // Limpiar jugadores para que puedan unirse de nuevo
        $db->prepare("DELETE FROM jugadores WHERE partida_id = ?")->execute([$partidaId]);
        // Redirigir al control de sala
        header('Location: ' . RUTA_BASE . 'admin/sala_control.php?partida_id=' . $partidaId);
        exit;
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

    <!-- SECCIÓN DE CASTIGOS -->
    <?php if ($partida['con_castigo']): ?>
        <?php if (!$castigoAsignado): ?>
        <div class="seccion-castigo" style="text-align:left">
            <h2 style="text-align:center;margin-bottom:0.5rem">⚡ ¿Imponer Castigo?</h2>
            <div class="alerta alerta-info" style="margin-bottom:1.5rem;text-align:center">
                El equipo ganador (<strong style="color:<?= htmlspecialchars($puntajes[0]['color_hex'] ?? '#fff') ?>"><?= htmlspecialchars($puntajes[0]['nombre'] ?? '') ?></strong>) 
                está votando en sus dispositivos. Sin embargo, puedes sobreescribir su decisión y asignar uno manualmente a continuación si lo deseas.
            </div>

        <?php if (!empty($castigos)): ?>
        <form method="POST">
            <input type="hidden" name="accion" value="aplicar_castigo">
            
            <div class="grid-castigos">
                <?php foreach ($castigos as $c): ?>
                <label class="card-castigo" for="cast-<?= $c['id'] ?>">
                    <input type="radio" name="castigo_id" id="cast-<?= $c['id'] ?>" value="<?= $c['id'] ?>"
                           style="position:absolute;opacity:0" 
                           onclick="this.closest('.card-castigo').classList.toggle('seleccionado')">
                    <span style="font-size:1.5rem;display:block;margin-bottom:0.5rem">⚡</span>
                    <?= htmlspecialchars($c['descripcion']) ?>
                </label>
                <?php endforeach; ?>
            </div>

            <div style="display:flex;gap:1rem;justify-content:center;margin-top:1.5rem;flex-wrap:wrap">
                <button type="button" class="btn btn-contorno btn-grande" 
                        onclick="window.location.href='<?= RUTA_BASE ?>admin/dashboard.php'">
                    No, felicitar y terminar
                </button>
                <button type="submit" class="btn btn-peligro btn-grande"
                        onclick="return document.querySelector('input[name=castigo_id]:checked') || (alert('Selecciona un castigo primero'), false)">
                    ⚡ Aplicar Castigo
                </button>
            </div>
        </form>
        <?php else: ?>
        <div class="alerta alerta-info">No hay castigos disponibles. <a href="<?= RUTA_BASE ?>admin/gestionar_castigos.php">Agregar castigos</a>.</div>
        <?php endif; ?>
    </div>

    <?php else: ?>
    <!-- Castigo ya asignado -->
    <?php
        $stmtCDesc = $db->prepare("SELECT c.descripcion FROM castigos c JOIN castigos_asignados ca ON ca.castigo_id = c.id WHERE ca.partida_id = ? LIMIT 1");
        $stmtCDesc->execute([$partidaId]);
        $descCastigo = $stmtCDesc->fetchColumn();
    ?>
    <div class="seccion-castigo" style="text-align:center">
        <span style="font-size:3rem;display:block;margin-bottom:1rem">⚡</span>
        <h3 style="color:var(--error)">Castigo Asignado</h3>
        <p style="font-size:1.2rem;color:var(--blanco-suave);margin-top:0.75rem">
            "<?= htmlspecialchars($descCastigo) ?>"
        </p>
    </div>
    <?php endif; ?> <!-- Cierre de !$castigoAsignado -->
    <?php endif; ?> <!-- Cierre de $partida['con_castigo'] -->

    <!-- BOTÓN REVANCHA -->
    <div style="margin-top:2.5rem;padding:2rem;background:rgba(201,168,76,0.06);border:1px solid rgba(201,168,76,0.2);border-radius:16px;text-align:center">
        <div style="font-size:2.5rem;margin-bottom:0.75rem">🔁</div>
        <h3 style="margin:0 0 0.5rem;color:var(--dorado)">¿Quieren otra ronda?</h3>
        <p style="color:var(--texto-secundario);margin-bottom:1.25rem;font-size:0.95rem">
            Se mantienen las mismas preguntas y grupos. Se borran los puntajes y respuestas.
        </p>
        <form method="POST" onsubmit="return confirm('¿Iniciar revancha? Se borrarán los puntajes y respuestas anteriores. Los jugadores deberán unirse con el mismo código.');">
            <input type="hidden" name="accion" value="revancha">
            <button type="submit" class="btn btn-dorado btn-grande" style="font-size:1.1rem;padding:0.85rem 2.5rem">
                🔁 Jugar de Nuevo (Revancha)
            </button>
        </form>
    </div>

    <?php endif; ?> <!-- Cierre de !empty($puntajes) -->

</main>

<script>
// Selección visual de cards de castigo
document.querySelectorAll('.card-castigo').forEach(card => {
    card.addEventListener('click', function() {
        document.querySelectorAll('.card-castigo').forEach(c => c.classList.remove('seleccionado'));
        this.classList.add('seleccionado');
    });
});
</script>
</body>
</html>
