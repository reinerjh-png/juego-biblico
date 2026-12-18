<?php
/**
 * jugador/unirse.php — Formulario para nickname y selección de grupo
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

// Determinar código de sala: viene por GET (primera vez) o ya está en la sesión
$codigoSala = '';
$partidaId  = 0;

if (!empty($_GET['sala'])) {
    // Flujo normal: viene desde index.php con el código en la URL
    $codigoSala = strtoupper(trim($_GET['sala']));

    $db      = obtenerConexion();
    $stmtC   = $db->prepare("SELECT * FROM partidas WHERE codigo_sala = ? LIMIT 1");
    $stmtC->execute([$codigoSala]);
    $partida = $stmtC->fetch();

    if (!$partida || !in_array($partida['estado'], ['esperando', 'en_juego'])) {
        redirigir('index.php');
    }

    $partidaId = (int)$partida['id'];
    // Si venía de otra partida distinta, limpiar el registro anterior antes de guardar la nueva sala
    if (jugadorEstaRegistrado() && (int)$_SESSION['partida_id'] !== $partidaId) {
        limpiarSesionJugador();
    }
    // Guardar en sesión para los POST siguientes dentro de esta página
    $_SESSION['partida_id']  = $partidaId;
    $_SESSION['codigo_sala'] = $codigoSala;

} elseif (!empty($_SESSION['partida_id'])) {
    // Flujo de retorno: el jugador ya tenía la sesión (p.ej. recargó la página)
    $db        = obtenerConexion();
    $partidaId = (int)$_SESSION['partida_id'];
    $codigoSala = $_SESSION['codigo_sala'] ?? '';

    $stmtP = $db->prepare("SELECT * FROM partidas WHERE id = ?");
    $stmtP->execute([$partidaId]);
    $partida = $stmtP->fetch();

    if (!$partida || !in_array($partida['estado'], ['esperando', 'en_juego'])) {
        unset($_SESSION['partida_id'], $_SESSION['codigo_sala']);
        redirigir('index.php');
    }

} else {
    // Sin código ni sesión: volver al inicio
    redirigir('index.php');
}

if (!isset($db)) {
    $db = obtenerConexion();
}

// Si ya está registrado en esta misma partida, verificar en BD que siga activo
if (jugadorEstaRegistrado() && (int)$_SESSION['partida_id'] === $partidaId) {
    $stmtChkJug = $db->prepare("SELECT id FROM jugadores WHERE id = ? AND partida_id = ? AND activo = 1");
    $stmtChkJug->execute([(int)$_SESSION['jugador_id'], $partidaId]);
    if ($stmtChkJug->fetchColumn()) {
        if ($partida['estado'] === 'en_juego') {
            redirigir('jugador/pregunta.php');
        } else {
            redirigir('jugador/sala_espera.php');
        }
    } else {
        limpiarSesionJugador();
    }
}

$error  = '';
$grupos = obtenerGruposConJugadores($partidaId);

// Procesar registro del jugador
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requerirCsrfHtml();
    $nickname = limpiarTexto($_POST['nickname'] ?? '');
    $grupoId  = (int)($_POST['grupo_id'] ?? 0);
    $largoNick = mb_strlen($nickname, 'UTF-8');

    if ($largoNick < 2) {
        $error = 'El nickname debe tener al menos 2 caracteres.';
    } elseif ($largoNick > 20) {
        $error = 'El nickname no puede tener más de 20 caracteres.';
    } elseif (!$grupoId) {
        $error = 'Por favor selecciona un equipo.';
    } else {
        try {
            $db->beginTransaction();

            // Bloquear la fila del grupo para evitar condición de carrera en el último cupo
            $stmtG = $db->prepare("
                SELECT id, maximo_jugadores FROM grupos
                WHERE id = ? AND partida_id = ?
                FOR UPDATE
            ");
            $stmtG->execute([$grupoId, $partidaId]);
            $grupo = $stmtG->fetch();

            if (!$grupo) {
                $db->rollBack();
                $error = 'El equipo seleccionado no es válido.';
            } else {
                $stmtCnt = $db->prepare("SELECT COUNT(*) FROM jugadores WHERE grupo_id = ? AND activo = 1");
                $stmtCnt->execute([$grupoId]);
                $jugadoresActuales = (int)$stmtCnt->fetchColumn();

                $stmtNick = $db->prepare("SELECT COUNT(*) FROM jugadores WHERE nickname = ? AND partida_id = ? AND activo = 1 FOR UPDATE");
                $stmtNick->execute([$nickname, $partidaId]);
                $nickOcupado = (int)$stmtNick->fetchColumn() > 0;

                if ($nickOcupado) {
                    $db->rollBack();
                    $error = 'Ese nickname ya está en uso en esta sala. Elige otro.';
                } elseif ($jugadoresActuales >= (int)$grupo['maximo_jugadores']) {
                    $db->rollBack();
                    $error = 'El equipo seleccionado ya está lleno.';
                } else {
                    $stmtIns = $db->prepare("
                        INSERT INTO jugadores (partida_id, grupo_id, nickname, sesion_id, activo)
                        VALUES (?, ?, ?, ?, 1)
                    ");
                    $stmtIns->execute([$partidaId, $grupoId, $nickname, session_id()]);
                    $jugadorId = (int)$db->lastInsertId();
                    $db->commit();

                    registrarSesionJugador($jugadorId, $partidaId, $grupoId, $nickname);

                    if ($partida['estado'] === 'en_juego') {
                        redirigir('jugador/pregunta.php');
                    } else {
                        redirigir('jugador/sala_espera.php');
                    }
                }
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $error = 'No se pudo completar el registro. Intenta de nuevo.';
        }
    }

    // Recargar grupos después del error
    $grupos = obtenerGruposConJugadores($partidaId);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Unirse al Juego — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/jugador.css?v=<?= VERSION_APP ?>">
</head>
<body>

<main class="pagina-unirse">
    <!-- Encabezado compacto -->
    <div style="text-align:center;margin-bottom:1.5rem">
        <a href="<?= RUTA_BASE ?>index.php" 
           style="display:inline-flex;align-items:center;gap:0.35rem;margin-bottom:0.75rem;font-size:0.85rem;color:var(--texto-tenue);min-height:44px">
            ← Cambiar código
        </a>
        <h1 class="logo-titulo" style="font-size:clamp(1.3rem, 5vw, 2rem)">Unirse al Juego</h1>
        <p style="color:var(--texto-secundario);margin-top:0.35rem;font-size:0.95rem">
            Sala: <strong style="color:var(--dorado)"><?= htmlspecialchars($codigoSala) ?></strong>
        </p>
    </div>

    <?php if ($error): ?>
    <div class="alerta alerta-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="form-unirse">
        <?= campoCsrf() ?>
        <!-- Nickname -->
        <div class="tarjeta" style="margin-bottom:1.25rem">
            <div class="grupo-campo" style="margin:0">
                <label for="nickname" class="etiqueta">Tu nombre de jugador</label>
                <input 
                    type="text" 
                    id="nickname" 
                    name="nickname" 
                    class="campo-texto"
                    style="font-size:16px;text-align:center;min-height:var(--touch-lg)"
                    placeholder="Ej: ReyDavid22"
                    maxlength="20"
                    value="<?= htmlspecialchars($_POST['nickname'] ?? '') ?>"
                    required
                    autocomplete="off"
                    enterkeyhint="next"
                >
                <small style="color:var(--texto-tenue);display:block;margin-top:0.35rem;text-align:center;font-size:0.8rem">
                    Máximo 20 caracteres · Único en esta sala
                </small>
            </div>
        </div>

        <!-- Selección de equipo -->
        <h2 style="font-size:1.1rem;margin-bottom:0.85rem;text-align:center">Elige tu equipo</h2>

        <div class="grid-grupos">
            <?php foreach ($grupos as $grupo): 
                $lleno    = $grupo['jugadores_actuales'] >= $grupo['maximo_jugadores'];
                $spaces   = max(0, $grupo['maximo_jugadores'] - $grupo['jugadores_actuales']);
                $selected = isset($_POST['grupo_id']) && (int)$_POST['grupo_id'] === (int)$grupo['id'];
            ?>
            <label 
                class="tarjeta-grupo <?= $lleno ? 'bloqueado' : '' ?> <?= $selected ? 'seleccionado-visual' : '' ?>"
                style="border-color:<?= $lleno ? '#444' : htmlspecialchars($grupo['color_hex']) ?>;
                       color:<?= htmlspecialchars($grupo['color_hex']) ?>"
                for="grupo-<?= $grupo['id'] ?>">

                <input type="radio" 
                       name="grupo_id" 
                       id="grupo-<?= $grupo['id'] ?>"
                       value="<?= $grupo['id'] ?>"
                       <?= $lleno ? 'disabled' : '' ?>
                       <?= $selected ? 'checked' : '' ?>
                       class="hidden-file-input">

                <?php if ($lleno): ?>
                <span class="icono-candado">🔒</span>
                <?php endif; ?>

                <div class="nombre-grupo-card" style="color:<?= $lleno ? '#999' : htmlspecialchars($grupo['color_hex']) ?>">
                    <?= htmlspecialchars($grupo['nombre']) ?>
                </div>

                <div class="espacios-grupo">
                    <?php if ($lleno): ?>
                        ❌ Equipo completo
                    <?php else: ?>
                        <?= $spaces ?> de <?= $grupo['maximo_jugadores'] ?> lugar<?= $spaces !== 1 ? 'es' : '' ?> libre<?= $spaces !== 1 ? 's' : '' ?>
                    <?php endif; ?>
                </div>

                <?php if (!empty($grupo['miembros'])): ?>
                <ul class="miembros-grupo">
                    <?php foreach ($grupo['miembros'] as $miembro): ?>
                    <li>👤 <?= htmlspecialchars($miembro) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </label>
            <?php endforeach; ?>
        </div>

        <div style="margin-top:1.25rem;padding-bottom:var(--spacing-md)">
            <button type="submit" class="btn btn-dorado btn-bloque btn-grande" id="btn-unirse">
                🎮 Unirme a este equipo
            </button>
        </div>
    </form>
</main>

<script>
// Enhanced group selection with visual feedback
document.querySelectorAll('.tarjeta-grupo:not(.bloqueado)').forEach(label => {
    label.addEventListener('click', function() {
        // Remove visual selection from all groups
        document.querySelectorAll('.tarjeta-grupo').forEach(l => {
            l.classList.remove('seleccionado-visual');
        });
        // Add visual selection to clicked group
        this.classList.add('seleccionado-visual');
        const radio = this.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;
    });
});

// Auto-select if already checked (on page reload with error)
const checked = document.querySelector('input[type="radio"]:checked');
if (checked) {
    const label = checked.closest('.tarjeta-grupo');
    if (label) label.classList.add('seleccionado-visual');
}

// Focus nickname on page load for quick entry
const nicknameInput = document.getElementById('nickname');
if (nicknameInput && !nicknameInput.value) {
    // Small delay to avoid iOS keyboard issues
    setTimeout(() => nicknameInput.focus(), 300);
}
</script>
</body>
</html>
