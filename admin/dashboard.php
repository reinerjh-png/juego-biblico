<?php
/**
 * admin/dashboard.php — Panel principal del administrador
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

// Manejar acciones POST (eliminar partida, nueva partida)
$mensaje = '';
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'eliminar_partida') {
        $idEliminar = (int)($_POST['partida_id'] ?? 0);
        if ($idEliminar > 0) {
            $db = obtenerConexion();
            $stmt = $db->prepare("DELETE FROM partidas WHERE id = ?");
            $stmt->execute([$idEliminar]);
            $mensaje = 'Partida eliminada correctamente.';
        }
    }

    if ($accion === 'cancelar_partida') {
        $idCancelar = (int)($_POST['partida_id'] ?? 0);
        if ($idCancelar > 0) {
            $db = obtenerConexion();
            $stmt = $db->prepare("UPDATE partidas SET estado = 'cancelada' WHERE id = ?");
            $stmt->execute([$idCancelar]);
            $mensaje = 'Partida cancelada.';
        }
    }

    if ($accion === 'reiniciar_partida') {
        $idRe = (int)($_POST['partida_id'] ?? 0);
        if ($idRe > 0) {
            $db = obtenerConexion();
            $db->prepare("UPDATE partidas SET estado = 'esperando', pregunta_actual = 0 WHERE id = ?")->execute([$idRe]);
            $db->prepare("UPDATE preguntas SET estado = 'inactiva' WHERE partida_id = ?")->execute([$idRe]);
            $mensaje = 'Partida reiniciada. Lista en sala de espera.';
        }
    }

    if ($accion === 'revancha') {
        $idRev = (int)($_POST['partida_id'] ?? 0);
        if ($idRev > 0) {
            $db = obtenerConexion();
            // Resetear estado de la partida
            $db->prepare("UPDATE partidas SET estado = 'esperando', pregunta_actual = 0 WHERE id = ?")->execute([$idRev]);
            // Resetear preguntas al estado pendiente
            $db->prepare("UPDATE preguntas SET estado = 'pendiente' WHERE partida_id = ?")->execute([$idRev]);
            // Limpiar respuestas (CASCADE limpia puntuacion también si hay FK, sino manual)
            $db->prepare("DELETE r FROM respuestas r JOIN preguntas p ON r.pregunta_id = p.id WHERE p.partida_id = ?")->execute([$idRev]);
            // Limpiar puntuaciones
            $db->prepare("DELETE FROM puntuacion WHERE partida_id = ?")->execute([$idRev]);
            // Limpiar castigos asignados
            $db->prepare("DELETE FROM castigos_asignados WHERE partida_id = ?")->execute([$idRev]);
            // Limpiar votos de castigo
            $db->prepare("DELETE FROM votos_castigo WHERE partida_id = ?")->execute([$idRev]);
            // Limpiar jugadores para que puedan unirse de nuevo
            $db->prepare("DELETE FROM jugadores WHERE partida_id = ?")->execute([$idRev]);
            $mensaje = '¡Revancha lista! Los jugadores pueden unirse de nuevo con el mismo código.';
        }
    }
}

$db = obtenerConexion();

// Estadísticas generales
$totalPartidas  = $db->query("SELECT COUNT(*) FROM partidas")->fetchColumn();
$totalJugadores = $db->query("SELECT COUNT(*) FROM jugadores")->fetchColumn();
$totalCastigos  = $db->query("SELECT COUNT(*) FROM castigos WHERE activo=1")->fetchColumn();
$partidas = $db->query("
    SELECT p.*, 
           COUNT(DISTINCT g.id) AS total_grupos,
           COUNT(DISTINCT j.id) AS total_jugadores_unidos
    FROM partidas p
    LEFT JOIN grupos g ON g.partida_id = p.id
    LEFT JOIN jugadores j ON j.partida_id = p.id AND j.activo = 1
    GROUP BY p.id
    ORDER BY p.created_at DESC
    LIMIT 20
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Dashboard — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css">
</head>
<body class="pagina-admin">

<!-- Barra superior -->
<header class="admin-topbar">
    <div class="admin-topbar-logo">
        <img src="<?= RUTA_BASE ?>assets/logo.png" alt="Logo" class="icono" style="width:36px;height:auto;filter:drop-shadow(0 0 8px rgba(201,168,76,0.5));">
        <span style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
            <?= NOMBRE_APP ?>
            <span style="color:var(--texto-tenue);font-size:0.75rem;font-family:var(--fuente-cuerpo)">· Admin</span>
        </span>
    </div>
    <nav class="admin-topbar-acciones">
        <a href="<?= RUTA_BASE ?>admin/gestionar_castigos.php">⚡ Castigos</a>
        <a href="<?= RUTA_BASE ?>admin/login.php?salir=1" 
           onclick="return confirm('¿Cerrar sesión?')"
           id="btn-cerrar-sesion">🚪 Salir</a>
    </nav>
</header>

<main class="admin-contenido">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.5rem;flex-wrap:wrap;gap:1rem">
        <div>
            <h1 style="margin:0;font-size:1.8rem">Panel de Control</h1>
            <p style="margin:0;color:var(--texto-secundario)">Gestiona tus partidas de trivia bíblica</p>
        </div>
        <a href="<?= RUTA_BASE ?>admin/crear_grupos.php" class="btn btn-dorado" style="white-space:nowrap">
            ➕ Nueva Partida
        </a>
    </div>

    <?php if ($mensaje): ?>
    <div class="alerta alerta-exito">✅ <?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alerta alerta-error">⚠️ <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Stats rápidas -->
    <div class="grid-stats">
        <div class="stat-card">
            <span class="stat-numero"><?= $totalPartidas ?></span>
            <div class="stat-etiqueta">Partidas Totales</div>
        </div>
        <div class="stat-card">
            <span class="stat-numero"><?= $totalJugadores ?></span>
            <div class="stat-etiqueta">Jugadores Registrados</div>
        </div>
        <div class="stat-card">
            <span class="stat-numero"><?= $totalCastigos ?></span>
            <div class="stat-etiqueta">Castigos Activos</div>
        </div>
    </div>

    <!-- Tabla de partidas -->
    <div class="contenedor-tabla">
        <div class="tabla-cabecera">
            <h3>📋 Historial de Partidas</h3>
        </div>

        <?php if (empty($partidas)): ?>
        <div style="padding:3rem;text-align:center;color:var(--texto-secundario)">
            <span style="font-size:3rem;display:block;margin-bottom:1rem">📭</span>
            <p>Aún no hay partidas creadas.</p>
            <a href="<?= RUTA_BASE ?>admin/crear_grupos.php" class="btn btn-dorado" style="margin-top:1rem">
                Crear primera partida
            </a>
        </div>
        <?php else: ?>
        <div style="overflow-x:auto">
        <table class="tabla-datos">
            <thead>
                <tr>
                    <th>Código</th>
                    <th>Estado</th>
                    <th>Grupos</th>
                    <th>Jugadores</th>
                    <th>Preguntas</th>
                    <th>Creada</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($partidas as $p): ?>
                <tr>
                    <td>
                        <code class="codigo-sala-small" style="font-family:monospace;font-weight:700;color:var(--dorado-claro)">
                            <?= htmlspecialchars($p['codigo_sala']) ?>
                        </code>
                    </td>
                    <td>
                        <span class="chip-estado chip-<?= $p['estado'] ?>">
                            <?= ucfirst(str_replace('_', ' ', $p['estado'])) ?>
                        </span>
                    </td>
                    <td style="text-align:center"><?= $p['total_grupos'] ?></td>
                    <td style="text-align:center"><?= $p['total_jugadores_unidos'] ?></td>
                    <td style="text-align:center"><?= $p['total_preguntas'] ?></td>
                    <td style="color:var(--texto-secundario);font-size:0.85rem">
                        <?= date('d/m/Y H:i', strtotime($p['created_at'])) ?>
                    </td>
                    <td>
                        <div style="display:flex;gap:0.5rem;flex-wrap:wrap">
                            <?php if ($p['estado'] === 'esperando'): ?>
                                <a href="<?= RUTA_BASE ?>admin/editar_partida.php?partida_id=<?= $p['id'] ?>"
                                   class="btn btn-contorno" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                    ✏️ Editar
                                </a>
                                <a href="<?= RUTA_BASE ?>admin/sala_control.php?partida_id=<?= $p['id'] ?>"
                                   class="btn btn-dorado" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                    ▶️ Iniciar
                                </a>
                            <?php elseif ($p['estado'] === 'en_juego'): ?>
                                <a href="<?= RUTA_BASE ?>admin/sala_control.php?partida_id=<?= $p['id'] ?>"
                                   class="btn btn-exito" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                    🎮 En Vivo
                                </a>
                            <?php elseif ($p['estado'] === 'finalizada'): ?>
                                <a href="<?= RUTA_BASE ?>admin/resultados.php?partida_id=<?= $p['id'] ?>"
                                   class="btn btn-contorno" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                    🏆 Resultados
                                </a>
                                <form method="POST" style="display:inline"
                                      onsubmit="return confirm('¿Iniciar revancha? Se borrarán los puntajes y respuestas. Las preguntas y grupos se mantienen.')">
                                    <input type="hidden" name="accion" value="revancha">
                                    <input type="hidden" name="partida_id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn btn-dorado" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                        🔁 Revancha
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if ($p['estado'] === 'en_juego'): ?>
                                <form method="POST" style="display:inline"
                                      onsubmit="return confirm('¿Cancelar esta partida en curso?')">
                                    <input type="hidden" name="accion" value="cancelar_partida">
                                    <input type="hidden" name="partida_id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn btn-peligro" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                        ⛔ Cancelar
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if ($p['estado'] === 'cancelada'): ?>
                                <form method="POST" style="display:inline" onsubmit="return confirm('¿Reiniciar esta partida? Volverá al estado de espera.')">
                                    <input type="hidden" name="accion" value="reiniciar_partida">
                                    <input type="hidden" name="partida_id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn btn-exito" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                        🔄 Reiniciar
                                    </button>
                                </form>
                                <a href="<?= RUTA_BASE ?>admin/editar_partida.php?partida_id=<?= $p['id'] ?>" class="btn btn-contorno" style="padding:0.35rem 0.75rem;font-size:0.8rem">
                                    ✏️ Editar
                                </a>
                            <?php endif; ?>

                            <?php if (in_array($p['estado'], ['finalizada', 'cancelada', 'esperando'])): ?>
                                <form method="POST" style="display:inline"
                                      onsubmit="return confirm('¿Eliminar esta partida? Esta acción no puede deshacerse.')">
                                    <input type="hidden" name="accion" value="eliminar_partida">
                                    <input type="hidden" name="partida_id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="btn" style="padding:0.35rem 0.75rem;font-size:0.8rem;background:var(--error-suave);color:var(--error);border:1px solid rgba(230,57,70,0.3)">
                                        🗑️ Eliminar
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
</main>

<script>
// Manejar cierre de sesión
document.getElementById('btn-cerrar-sesion')?.addEventListener('click', function(e) {
    e.preventDefault();
    if (confirm('¿Deseas cerrar sesión?')) {
        window.location.href = '<?= RUTA_BASE ?>admin/cerrar_sesion.php';
    }
});
</script>
</body>
</html>
