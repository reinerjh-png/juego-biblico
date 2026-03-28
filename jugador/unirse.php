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

// Si ya está registrado, ir a sala de espera o pregunta
if (jugadorEstaRegistrado() && $_SESSION['partida_id'] == $partidaId) {
    if ($partida['estado'] === 'en_juego') {
        redirigir('jugador/pregunta.php');
    } else {
        redirigir('jugador/sala_espera.php');
    }
}

$error  = '';
$grupos = obtenerGruposConJugadores($partidaId);

// Procesar registro del jugador
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nickname = limpiarTexto($_POST['nickname'] ?? '');
    $grupoId  = (int)($_POST['grupo_id'] ?? 0);

    if (strlen($nickname) < 2) {
        $error = 'El nickname debe tener al menos 2 caracteres.';
    } elseif (strlen($nickname) > 20) {
        $error = 'El nickname no puede tener más de 20 caracteres.';
    } elseif (!nicknameDisponible($nickname, $partidaId)) {
        $error = 'Ese nickname ya está en uso en esta sala. Elige otro.';
    } elseif (!$grupoId) {
        $error = 'Por favor selecciona un equipo.';
    } else {
        // Verificar que el grupo existe y tiene espacio
        $stmtG = $db->prepare("
            SELECT g.*, COUNT(j.id) AS jugadores_actuales
            FROM grupos g
            LEFT JOIN jugadores j ON j.grupo_id = g.id AND j.activo = 1
            WHERE g.id = ? AND g.partida_id = ?
            GROUP BY g.id
        ");
        $stmtG->execute([$grupoId, $partidaId]);
        $grupo = $stmtG->fetch();

        if (!$grupo) {
            $error = 'El equipo seleccionado no es válido.';
        } elseif ($grupo['jugadores_actuales'] >= $grupo['maximo_jugadores']) {
            $error = 'El equipo seleccionado ya está lleno.';
        } else {
            // Registrar jugador
            $stmtIns = $db->prepare("
                INSERT INTO jugadores (partida_id, grupo_id, nickname, sesion_id, activo)
                VALUES (?, ?, ?, ?, 1)
            ");
            $stmtIns->execute([$partidaId, $grupoId, $nickname, session_id()]);
            $jugadorId = (int)$db->lastInsertId();

            registrarSesionJugador($jugadorId, $partidaId, $grupoId, $nickname);

            if ($partida['estado'] === 'en_juego') {
                redirigir('jugador/pregunta.php');
            } else {
                redirigir('jugador/sala_espera.php');
            }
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Unirse al Juego — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/jugador.css">
</head>
<body>

<main class="pagina-unirse">
    <!-- Encabezado -->
    <div style="text-align:center;margin-bottom:2rem">
        <a href="<?= RUTA_BASE ?>index.php" style="display:inline-block;margin-bottom:1rem;font-size:0.85rem;color:var(--texto-tenue)">← Cambiar código</a>
        <h1 class="logo-titulo">Unirse al Juego</h1>
        <p style="color:var(--texto-secundario);margin-top:0.5rem">
            Sala: <strong style="color:var(--dorado)"><?= htmlspecialchars($codigoSala) ?></strong>
        </p>
    </div>

    <?php if ($error): ?>
    <div class="alerta alerta-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" id="form-unirse">
        <!-- Nickname -->
        <div class="tarjeta" style="margin-bottom:1.5rem">
            <div class="grupo-campo" style="margin:0">
                <label for="nickname" class="etiqueta">Tu nombre de jugador (Nickname)</label>
                <input 
                    type="text" 
                    id="nickname" 
                    name="nickname" 
                    class="campo-texto"
                    style="font-size:1.1rem;text-align:center"
                    placeholder="Ej: ReyDavid22"
                    maxlength="20"
                    value="<?= htmlspecialchars($_POST['nickname'] ?? '') ?>"
                    required
                    autocomplete="off"
                >
                <small style="color:var(--texto-tenue);display:block;margin-top:0.35rem;text-align:center">
                    Máximo 20 caracteres · Debe ser único en esta sala
                </small>
            </div>
        </div>

        <!-- Selección de equipo -->
        <h2 style="font-size:1.2rem;margin-bottom:1rem;text-align:center">Elige tu equipo</h2>

        <div class="grid-grupos">
            <?php foreach ($grupos as $grupo): 
                $lleno    = $grupo['jugadores_actuales'] >= $grupo['maximo_jugadores'];
                $spaces   = max(0, $grupo['maximo_jugadores'] - $grupo['jugadores_actuales']);
                $selected = isset($_POST['grupo_id']) && (int)$_POST['grupo_id'] === (int)$grupo['id'];
            ?>
            <label 
                class="tarjeta-grupo <?= $lleno ? 'bloqueado' : '' ?>"
                style="border-color:<?= $lleno ? '#444' : htmlspecialchars($grupo['color_hex']) ?>;
                       box-shadow:<?= $lleno ? 'none' : '0 0 20px ' . htmlspecialchars($grupo['color_hex']) . '22' ?>;
                       cursor:<?= $lleno ? 'not-allowed' : 'pointer' ?>;
                       outline:<?= $selected ? '2px solid ' . htmlspecialchars($grupo['color_hex']) : 'none' ?>"
                for="grupo-<?= $grupo['id'] ?>">

                <input type="radio" 
                       name="grupo_id" 
                       id="grupo-<?= $grupo['id'] ?>"
                       value="<?= $grupo['id'] ?>"
                       <?= $lleno ? 'disabled' : '' ?>
                       <?= $selected ? 'checked' : '' ?>
                       style="position:absolute;opacity:0">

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

        <div style="margin-top:1.5rem">
            <button type="submit" class="btn btn-dorado btn-bloque btn-grande" id="btn-unirse">
                🎮 Unirme a este equipo
            </button>
        </div>
    </form>
</main>

<script>
// Selección visual de grupos
document.querySelectorAll('.tarjeta-grupo:not(.bloqueado)').forEach(label => {
    label.addEventListener('click', function() {
        document.querySelectorAll('.tarjeta-grupo').forEach(l => {
            l.style.outline = 'none';
        });
        const radio = this.querySelector('input[type="radio"]');
        const color = this.style.borderColor;
        this.style.outline = `3px solid ${color}`;
        if (radio) radio.checked = true;
    });
});

// Auto-seleccionar si ya estaba marcado
const checked = document.querySelector('input[type="radio"]:checked');
if (checked) {
    const label = checked.closest('.tarjeta-grupo');
    if (label) label.style.outline = `3px solid ${label.style.borderColor}`;
}
</script>
</body>
</html>
