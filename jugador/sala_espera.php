<?php
/**
 * jugador/sala_espera.php — Sala de espera hasta que el admin inicie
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

// Obtener detalles del grupo y la partida
$stmtP = $db->prepare("
    SELECT p.estado, p.codigo_sala, g.nombre AS nombre_grupo, g.color_hex 
    FROM partidas p
    JOIN grupos g ON g.partida_id = p.id AND g.id = ?
    WHERE p.id = ?
");
$stmtP->execute([$grupoId, $partId]);
$info = $stmtP->fetch();

if (!$info || $info['estado'] === 'cancelada') {
    limpiarSesionJugador();
    redirigir('index.php');
}

// Si la partida ya empezó, redirigir
if ($info['estado'] === 'en_juego') {
    redirigir('jugador/pregunta.php');
} elseif ($info['estado'] === 'finalizada') {
    redirigir('jugador/resultados.php');
}

// Obtener compañeros
$stmtC = $db->prepare("SELECT nickname FROM jugadores WHERE grupo_id = ? AND activo = 1 ORDER BY joined_at");
$stmtC->execute([$grupoId]);
$companeros = $stmtC->fetchAll(PDO::FETCH_COLUMN);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Sala de Espera — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/jugador.css?v=<?= VERSION_APP ?>">
</head>
<body data-jugador-id="<?= $jugId ?>" data-partida-id="<?= $partId ?>">

<main class="sala-espera">
    <div class="contenedor-angosto">
        <span class="animacion-espera">⛪</span>
        <h1 class="logo-titulo" style="font-size:2rem;margin-bottom:0.5rem">Esperando al administrador...</h1>
        
        <p class="texto-espera">
            Sala <strong style="color:var(--dorado)"><?= htmlspecialchars($info['codigo_sala']) ?></strong>
        </p>

        <div class="tarjeta" style="margin-top:2rem;border-color:<?= htmlspecialchars($info['color_hex']) ?>;background:linear-gradient(145deg, rgba(26,26,46,0.9) 0%, rgba(15,15,26,0.9) 100%)">
            <h2 style="font-size:1.2rem;color:<?= htmlspecialchars($info['color_hex']) ?>;margin-bottom:1rem">
                Eres parte del <?= htmlspecialchars($info['nombre_grupo']) ?>
            </h2>
            
            <p style="font-size:0.9rem;color:var(--texto-secundario);margin-bottom:1rem">
                Tus compañeros de equipo:
            </p>

            <div class="lista-jugadores-espera" id="lista-companeros">
                <!-- Se actualiza por JS -->
                <?php foreach ($companeros as $c): ?>
                <span class="chip-jugador" style="border-color:<?= htmlspecialchars($info['color_hex']) ?>;color:<?= htmlspecialchars($info['color_hex']) ?>">
                    <?= htmlspecialchars($c) ?> <?= $c === $sesion['nickname'] ? '(Tú)' : '' ?>
                </span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</main>

<script src="<?= RUTA_BASE ?>assets/js/polling.js?v=<?= VERSION_APP ?>"></script>
<script>
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        const JUGADOR_ID = parseInt(document.body.dataset.jugadorId, 10);
        const PARTIDA_ID = parseInt(document.body.dataset.partidaId, 10);
        const BASE_URL = '<?= RUTA_BASE ?>';
        const URL_ESTADO = BASE_URL + 'api/estado_juego.php?partida_id=' + PARTIDA_ID + '&jugador_id=' + JUGADOR_ID;

        Polling.iniciar(URL_ESTADO, function(datos) {
            if (!datos) return;
            
            if (datos.estado === 'en_juego') {
                window.location.href = BASE_URL + 'jugador/pregunta.php';
            } else if (datos.estado === 'finalizada' || datos.estado === 'cancelada') {
                window.location.href = BASE_URL + 'index.php';
            }
        }, <?= POLLING_ESPERA_MS ?>);
    });
</script>
</body>
</html>
