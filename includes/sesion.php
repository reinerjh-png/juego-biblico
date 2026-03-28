<?php
/**
 * sesion.php — Gestión centralizada de sesiones PHP
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400,      // 24 horas
        'path'     => '/',
        'secure'   => false,      // Cambiar a true con HTTPS en producción
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ──────────────────────────────────────────────────────────────
// FUNCIONES DE SESIÓN DEL ADMINISTRADOR
// ──────────────────────────────────────────────────────────────

function adminEstaAutenticado(): bool {
    return isset($_SESSION['admin_autenticado']) && $_SESSION['admin_autenticado'] === true;
}

function requerirAutenticacionAdmin(): void {
    if (!adminEstaAutenticado()) {
        header('Location: ' . RUTA_BASE . 'admin/login.php');
        exit;
    }
}

function iniciarSesionAdmin(): void {
    $_SESSION['admin_autenticado'] = true;
    $_SESSION['admin_inicio']      = time();
    session_regenerate_id(true);
}

function cerrarSesionAdmin(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
}

// ──────────────────────────────────────────────────────────────
// FUNCIONES DE SESIÓN DEL JUGADOR
// ──────────────────────────────────────────────────────────────

function jugadorEstaRegistrado(): bool {
    return isset($_SESSION['jugador_id'])
        && isset($_SESSION['partida_id'])
        && isset($_SESSION['grupo_id']);
}

function obtenerSesionJugador(): array {
    if (!jugadorEstaRegistrado()) {
        return [];
    }
    return [
        'jugador_id' => (int) $_SESSION['jugador_id'],
        'partida_id' => (int) $_SESSION['partida_id'],
        'grupo_id'   => (int) $_SESSION['grupo_id'],
        'nickname'   => $_SESSION['nickname'] ?? 'Desconocido',
    ];
}

function registrarSesionJugador(int $jugadorId, int $partidaId, int $grupoId, string $nickname): void {
    $_SESSION['jugador_id'] = $jugadorId;
    $_SESSION['partida_id'] = $partidaId;
    $_SESSION['grupo_id']   = $grupoId;
    $_SESSION['nickname']   = $nickname;
}

function limpiarSesionJugador(): void {
    unset($_SESSION['jugador_id'], $_SESSION['partida_id'],
          $_SESSION['grupo_id'], $_SESSION['nickname']);
}
