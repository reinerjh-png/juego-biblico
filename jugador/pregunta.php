<?php
/**
 * jugador/pregunta.php — Vista de la pregunta activa para el jugador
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

// Obtener detalles y verificar que el jugador siga activo
$stmtP = $db->prepare("
    SELECT p.estado, g.nombre AS nombre_grupo, g.color_hex 
    FROM partidas p
    JOIN grupos g ON g.partida_id = p.id AND g.id = ?
    JOIN jugadores j ON j.id = ? AND j.partida_id = p.id AND j.activo = 1
    WHERE p.id = ?
");
$stmtP->execute([$grupoId, $jugId, $partId]);
$info = $stmtP->fetch();

if (!$info || $info['estado'] === 'cancelada') {
    limpiarSesionJugador();
    redirigir('index.php');
}

if ($info['estado'] === 'esperando') {
    redirigir('jugador/sala_espera.php');
} elseif ($info['estado'] === 'finalizada') {
    redirigir('jugador/resultados.php');
}

$estado_inicial = obtenerEstadoJuego($partId, $jugId);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="<?= htmlspecialchars(obtenerTokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Juego en Vivo — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css?v=<?= VERSION_APP ?>">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/jugador.css?v=<?= VERSION_APP ?>">
</head>
<body class="pantalla-pregunta" data-jugador-id="<?= $jugId ?>" data-partida-id="<?= $partId ?>" data-base-url="<?= htmlspecialchars(RUTA_BASE, ENT_QUOTES, 'UTF-8') ?>">

<!-- Cabecera fija -->
<header class="cabecera-pregunta">
    <div class="info-jugador-top">
        <span style="font-size:1.2rem">👤</span>
        <div style="display:flex;flex-direction:column">
            <strong style="color:var(--blanco-suave)"><?= htmlspecialchars($sesion['nickname']) ?></strong>
            <span style="color:<?= htmlspecialchars($info['color_hex']) ?>;font-weight:700">
                <?= htmlspecialchars($info['nombre_grupo']) ?>
            </span>
        </div>
    </div>
    <div id="texto-progreso" class="progreso-top">
        Cargando...
    </div>
</header>

<!-- Zona donde se renderiza la pregunta vía JS -->
<main id="cuerpo-pregunta" class="cuerpo-pregunta">
    <div class="cargando-centro">
        <div class="spinner"></div>
        <p>Sincronizando con el administrador...</p>
    </div>
</main>

<div id="contenedor-toasts"></div>

<!-- Variables iniciales para el JS -->
<script>
    window.ESTADO_INICIAL = <?= json_encode($estado_inicial) ?>;
</script>
<script src="<?= RUTA_BASE ?>assets/js/polling.js?v=<?= VERSION_APP ?>"></script>
<script src="<?= RUTA_BASE ?>assets/js/jugador_sala.js?v=<?= VERSION_APP ?>"></script>
</body>
</html>
