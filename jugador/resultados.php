<?php
/**
 * jugador/resultados.php — Pantalla de resultados finales para jugadores
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';

if (!jugadorEstaRegistrado()) {
    redirigir('index.php');
}

$db       = obtenerConexion();
$sesion   = obtenerSesionJugador();
$jugId    = $sesion['jugador_id'];
$partId   = $sesion['partida_id'];
$grupoId  = $sesion['grupo_id'];

// Obtener detalles de la partida
$stmtP = $db->prepare("SELECT estado, codigo_sala FROM partidas WHERE id = ?");
$stmtP->execute([$partId]);
$partida = $stmtP->fetch();

if (!$partida || $partida['estado'] === 'cancelada') {
    limpiarSesionJugador();
    redirigir('index.php');
}

// Si la partida sigue en juego, redirigir a la pregunta (el admin no ha finalizado)
if ($partida['estado'] === 'en_juego') {
    redirigir('jugador/pregunta.php');
}

$puntajes = obtenerPuntajesPorPartida($partId);
$posicionJugador = -1;
foreach ($puntajes as $idx => $p) {
    if ((int)$p['id'] === $grupoId) {
        $posicionJugador = $idx + 1;
        break;
    }
}

// Buscar castigo si aplica (si el equipo quedó de último y hay un castigo)
$castigoTexto = null;
if ($posicionJugador === count($puntajes) && count($puntajes) > 1) {
    // Si soy el último
    $stmtCastigo = $db->prepare("
        SELECT c.descripcion 
        FROM castigos_asignados ca
        JOIN castigos c ON c.id = ca.castigo_id
        WHERE ca.partida_id = ? AND ca.grupo_perdedor_id = ?
        LIMIT 1
    ");
    $stmtCastigo->execute([$partId, $grupoId]);
    $castigoTexto = $stmtCastigo->fetchColumn();
} elseif ($posicionJugador === 1 && count($puntajes) > 1) {
    // Si soy el primero, ver si asignaron castigo al último
    $stmtCastigo = $db->prepare("
        SELECT c.descripcion, g.nombre 
        FROM castigos_asignados ca
        JOIN castigos c ON c.id = ca.castigo_id
        JOIN grupos g ON g.id = ca.grupo_perdedor_id
        WHERE ca.partida_id = ? AND ca.grupo_ganador_id = ?
        LIMIT 1
    ");
    $stmtCastigo->execute([$partId, $grupoId]);
    $castigoInfo = $stmtCastigo->fetch();
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resultados Finales — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/jugador.css">
    <style>
        .confeti {
            position: fixed;
            width: 10px;
            height: 10px;
            background-color: #f00;
            z-index: 9999;
            pointer-events: none;
            top: -10px;
            animation: caer 3s linear infinite;
        }
        @keyframes caer {
            0% { transform: translateY(0) rotate(0deg); opacity: 1; }
            100% { transform: translateY(100vh) rotate(360deg); opacity: 0; }
        }
    </style>
</head>
<body class="pagina-admin" style="display:flex;align-items:center;">

<!-- Confeti si quedó primero -->
<?php if ($posicionJugador === 1): ?>
<div id="confeti-container"></div>
<script>
    function crearConfeti() {
        const colores = ['#F0C96E', '#C9A84C', '#2DC653', '#4CC9F0', '#F72585', '#E63946'];
        const container = document.getElementById('confeti-container');
        for (let i = 0; i < 50; i++) {
            const confeti = document.createElement('div');
            confeti.className = 'confeti';
            confeti.style.left = Math.random() * 100 + 'vw';
            confeti.style.backgroundColor = colores[Math.floor(Math.random() * colores.length)];
            confeti.style.animationDuration = Math.random() * 2 + 2 + 's';
            confeti.style.animationDelay = Math.random() * 2 + 's';
            container.appendChild(confeti);
        }
    }
    crearConfeti();
</script>
<?php endif; ?>

<main class="pagina-resultados-jugador animar-entrar">
    
    <?php if ($posicionJugador === 1): ?>
        <h1 style="font-size:3rem;margin-bottom:0.5rem">🏆</h1>
        <h2 style="color:var(--dorado-claro);font-size:2rem;margin-bottom:1rem">¡FELICIDADES!</h2>
        <p style="font-size:1.1rem;color:var(--blanco-suave)">Tu equipo es el Campeón</p>
    <?php else: ?>
        <h1 style="font-size:3rem;margin-bottom:0.5rem">🌟</h1>
        <h2 style="color:var(--dorado-claro);font-size:1.5rem;margin-bottom:1rem">Juego Terminado</h2>
        <p style="font-size:1.1rem;color:var(--blanco-suave)">
            ¡Gran esfuerzo! Quedaron en el <strong style="color:var(--dorado)">puesto #<?= $posicionJugador ?></strong>
        </p>
    <?php endif; ?>

    <div class="tarjeta" style="margin-top:2rem;padding:2rem 1.5rem">
        <h3 style="margin-bottom:1.5rem;font-size:1.1rem;color:var(--texto-secundario)">Tabla de Posiciones</h3>
        
        <div style="display:flex;flex-direction:column;gap:0.75rem">
            <?php foreach ($puntajes as $idx => $p): 
                $esMiGrupo = ((int)$p['id'] === $grupoId);
            ?>
            <div style="
                display:flex;align-items:center;justify-content:space-between;
                padding:1rem;border-radius:var(--radio-md);
                background:<?= $esMiGrupo ? 'rgba(201,168,76,0.1)' : 'var(--fondo-card)' ?>;
                border:1px solid <?= $esMiGrupo ? 'var(--dorado)' : 'var(--borde-sutil)' ?>;
            ">
                <div style="display:flex;align-items:center;gap:1rem">
                    <strong style="color:var(--dorado);font-family:var(--fuente-titulo);font-size:1.2rem">
                        <?= $idx + 1 ?>
                    </strong>
                    <div style="display:flex;align-items:center;gap:0.5rem">
                        <div style="width:12px;height:12px;border-radius:50%;background:<?= htmlspecialchars($p['color_hex']) ?>"></div>
                        <span style="font-weight:600;color:var(--blanco-suave)">
                            <?= htmlspecialchars($p['nombre']) ?> <?= $esMiGrupo ? '(Tú)' : '' ?>
                        </span>
                    </div>
                </div>
                <strong style="font-family:var(--fuente-titulo);color:var(--dorado-claro);font-size:1.2rem">
                    <?= $p['total_puntos'] ?>
                </strong>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Si le asignaron un castigo (solo si la página se recarga, ya que polling se detiene, 
         pero implementaremos long polling corto solo para chequear castigos si no hay uno) -->
    <div id="zona-castigo">
        <?php if ($castigoTexto): ?>
        <div class="sobre-castigo animar-entrar">
            <span class="sobre-icono">⚡</span>
            <h3 style="color:var(--error);margin-bottom:0.5rem">¡TIENEN UN CASTIGO!</h3>
            <p style="color:var(--blanco-suave)">El equipo ganador decidió que deben:</p>
            <div class="sobre-castigo-texto" style="margin-top:1rem;padding:1rem;border:1px dashed rgba(230,57,70,0.5);border-radius:var(--radio-md)">
                "<?= htmlspecialchars($castigoTexto) ?>"
            </div>
        </div>
        <?php elseif (!empty($castigoInfo)): ?>
        <div class="alerta alerta-exito animar-entrar" style="margin-top:2rem">
            Han aplicado el castigo <strong>"<?= htmlspecialchars($castigoInfo['descripcion']) ?>"</strong> 
            al equipo <strong><?= htmlspecialchars($castigoInfo['nombre']) ?></strong>.
        </div>
        <?php endif; ?>
    </div>

    <div style="margin-top:3rem;margin-bottom:2rem">
        <a href="<?= RUTA_BASE ?>index.php" class="btn btn-contorno btn-grande">
            🏠 Volver al Inicio
        </a>
    </div>

</main>

<script src="<?= RUTA_BASE ?>assets/js/polling.js"></script>
<script>
    // Un polling ligero solo para ver si el admin asigan castigo después de que cargo la página
    // (el admin lo hace en la página de resultados).
    <?php if (!$castigoTexto && empty($castigoInfo)): ?>
    const JUGADOR_ID = <?= $jugId ?>;
    const PARTIDA_ID = <?= $partId ?>;
    
    setInterval(async () => {
        try {
            const res = await fetch('/juego-biblico/api/estado_juego.php?partida_id=' + PARTIDA_ID + '&jugador_id=' + JUGADOR_ID + '&check_castigo=1');
            const data = await res.json();
            if (data.castigo_recibido) {
                location.reload(); // Recargar para mostrar el castigo completo
            }
        } catch(e){}
    }, 4000);
    <?php endif; ?>
</script>
</body>
</html>
