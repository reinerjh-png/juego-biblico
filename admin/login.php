<?php
/**
 * admin/login.php — Pantalla de acceso del administrador
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/funciones.php';

// Si ya está autenticado, redirigir al dashboard
if (adminEstaAutenticado()) {
    redirigir('admin/dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requerirCsrfHtml();

    $espera = loginBloqueado();
    if ($espera > 0) {
        $error = "Demasiados intentos fallidos. Espera {$espera} segundos antes de intentar nuevamente.";
    } else {
        $usuario = trim($_POST['usuario'] ?? '');
        $clave   = $_POST['clave'] ?? '';

        if ($usuario === ADMIN_USUARIO && password_verify($clave, ADMIN_CLAVE_HASH)) {
            limpiarIntentosLogin();
            iniciarSesionAdmin();
            redirigir('admin/dashboard.php');
        } else {
            registrarIntentoFallidoLogin();
            $error = 'Usuario o contraseña incorrectos.';
            sleep(1);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Panel Admin — <?= NOMBRE_APP ?></title>
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/estilos.css">
    <link rel="stylesheet" href="<?= RUTA_BASE ?>assets/css/admin.css">
</head>
<body class="pagina-admin">
    <main style="min-height:100vh;display:flex;align-items:center;justify-content:center;padding:2rem">
        <div class="contenedor-angosto" style="width:100%;max-width:420px">
            <div class="tarjeta" style="animation: aparecer 0.5s ease">
                <!-- Logo -->
                <div style="text-align:center;margin-bottom:2rem">
                    <img src="<?= RUTA_BASE ?>assets/logo.png" alt="Logo Trivia Bíblica" style="width:80px;height:auto;display:block;margin:0 auto 0.75rem;filter:drop-shadow(0 0 12px rgba(201,168,76,0.5));">
                    <h1 class="logo-titulo">Panel de Control</h1>
                    <p style="color:var(--texto-secundario);margin-top:0.5rem;font-size:0.9rem">
                        Acceso exclusivo para administradores
                    </p>
                </div>

                <?php if ($error): ?>
                <div class="alerta alerta-error">
                    🔒 <?= htmlspecialchars($error) ?>
                </div>
                <?php endif; ?>

                <form method="POST" autocomplete="off">
                    <?= campoCsrf() ?>
                    <div class="grupo-campo">
                        <label for="usuario" class="etiqueta">Usuario</label>
                        <input 
                            type="text" 
                            id="usuario" 
                            name="usuario" 
                            class="campo-texto"
                            placeholder="Ingresa tu usuario"
                            autocomplete="username"
                            required
                        >
                    </div>
                    <div class="grupo-campo">
                        <label for="clave" class="etiqueta">Contraseña</label>
                        <input 
                            type="password" 
                            id="clave" 
                            name="clave" 
                            class="campo-texto"
                            placeholder="Ingresa tu contraseña"
                            autocomplete="current-password"
                            required
                        >
                    </div>
                    <button type="submit" class="btn btn-dorado btn-bloque btn-grande" style="margin-top:0.5rem">
                        🔑 Acceder al Panel
                    </button>
                </form>

                <div style="text-align:center;margin-top:1.5rem">
                    <a href="<?= RUTA_BASE ?>index.php" style="font-size:0.85rem;color:var(--texto-tenue)">
                        ← Volver a la pantalla de jugadores
                    </a>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
