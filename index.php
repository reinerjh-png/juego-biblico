<?php
/**
 * index.php — Pantalla de bienvenida del sistema de Trivia Bíblica
 * Punto de entrada para los jugadores.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/sesion.php';
require_once __DIR__ . '/includes/conexion.php';
require_once __DIR__ . '/includes/funciones.php';

$error = '';

// Procesar envío del código de sala (usando GET para evitar pérdida de datos por redirecciones Anti-Bot en hostings)
if (!empty($_GET['codigo_sala']) || isset($_GET['codigo_sala'])) {
    $codigo = strtoupper(trim($_GET['codigo_sala'] ?? ''));

    if (empty($codigo)) {
        $error = 'Por favor ingresa el código de sala.';
    } else {
        $partida = obtenerPartidaPorCodigo($codigo);
        if (!$partida) {
            $error = 'Código de sala no encontrado. Verifica e intenta nuevamente.';
        } elseif ($partida['estado'] === 'finalizada' || $partida['estado'] === 'cancelada') {
            $error = 'Esta partida ya ha finalizado. Solicita un nuevo código al administrador.';
        } else {
            // Redirigir con el código en la URL (evita el bug de cookie de sesión en primera visita)
            $codigoSeguro = urlencode($partida['codigo_sala']);
            header('Location: ' . RUTA_BASE . 'jugador/unirse.php?sala=' . $codigoSeguro);
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= NOMBRE_APP ?></title>
    <meta name="description"
        content="Sistema de trivia bíblica multijugador en tiempo real. ¡Pon a prueba tu conocimiento bíblico!">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/jugador.css">
</head>

<body>
    <!-- Enlace al panel del administrador (discreto) -->
    <a href="<?= RUTA_BASE ?>admin/login.php" class="enlace-admin" title="Acceso al panel de administrador">
        ⚙️ Admin
    </a>

    <main class="bienvenida-hero">
        <div class="contenedor-angosto" style="text-align:center">
            <!-- Cruz/Icono animado -->
            <img src="<?= RUTA_BASE ?>assets/logo.png" alt="Logo ¿Cuánto Sabes de la Biblia?" class="Cruz-decorativa"
                style="width:clamp(180px, 25vw, 200px);height:auto;filter:drop-shadow(0 0 18px rgba(201,168,76,0.55));">

            <!-- Título principal -->
            <h1 class="logo-principal">
                ¿Cuánto Sabes<br>de la Biblia?
            </h1>

            <p class="subtitulo-hero">
                Ingresa el código de sala que te dio el administrador
            </p>

            <!-- Mensajes de error -->
            <?php if ($error): ?>
                <div class="alerta alerta-error animar-entrar" role="alert">
                    ⚠️ <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <!-- Formulario de ingreso -->
            <form method="GET" action="index.php" class="formulario-codigo">
                <label for="codigo_sala" class="sr-only" style="display:none">Código de sala</label>
                <input type="text" id="codigo_sala" name="codigo_sala" class="input-codigo" placeholder="BIB-XXXX"
                    maxlength="8" autocomplete="off" autocapitalize="characters" spellcheck="false" inputmode="text"
                    enterkeyhint="go" value="<?= htmlspecialchars($_GET['codigo_sala'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    required>
                <button type="submit" class="btn btn-dorado btn-bloque btn-grande">
                    🎮 Unirme al Juego
                </button>
            </form>

            <!-- Footer -->
            <footer style="margin-top:2.5rem;padding-top:1.5rem;border-top:1px solid rgba(201,168,76,0.15);width:100%">
                <p
                    style="font-style:italic;font-size:0.82rem;color:var(--dorado-oscuro);margin-bottom:0.85rem;line-height:1.5;padding:0 0.5rem">
                    📖 <em>"Lámpara es a mis pies tu palabra, y lumbrera a mi camino."</em>
                    <span style="display:block;font-size:0.75rem;margin-top:0.2rem;color:var(--texto-tenue)">Salmos
                        119:105</span>
                </p>
                <p
                    style="font-size:0.78rem;color:var(--texto-tenue);display:flex;align-items:center;justify-content:center;gap:0.5rem;flex-wrap:wrap">
                    <span>Desarrollado por <strong style="color:var(--texto-secundario)">Reiner Jiménez</strong></span>
                    <span style="color:var(--borde-sutil)">.</span>
                    <span style="color:var(--dorado-oscuro)">Casa de Dios TM</span>
                    <span><?= date('Y') ?></span>
                </p>
            </footer>
        </div>
    </main>

    <script>
        // Auto-formatear el código a mayúsculas mientras se escribe
        document.getElementById('codigo_sala').addEventListener('input', function () {
            this.value = this.value.toUpperCase();
        });
    </script>
</body>

</html>