<?php
/**
 * sesion.php — Gestión centralizada de sesiones PHP
 */

if (session_status() === PHP_SESSION_NONE) {
    $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? null) == 443);

    session_set_cookie_params([
        'lifetime' => 86400,      // 24 horas
        'path'     => '/',
        'secure'   => $esHttps,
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

// ──────────────────────────────────────────────────────────────
// PROTECCIÓN CSRF Y RATE LIMIT DE LOGIN
// ──────────────────────────────────────────────────────────────

function obtenerTokenCsrf(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function campoCsrf(): string {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(obtenerTokenCsrf(), ENT_QUOTES, 'UTF-8') . '">';
}

function validarCsrf(?string $token = null): bool {
    $tokenRecibido = $token
        ?? ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($tokenRecibido) || $tokenRecibido === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $tokenRecibido);
}

function requerirCsrfHtml(): void {
    if (!validarCsrf()) {
        http_response_code(403);
        die('Solicitud inválida o sesión expirada (CSRF). Recarga la página e intenta de nuevo.');
    }
}

function loginBloqueado(): int {
    $bloqueadoHasta = (int)($_SESSION['admin_login_bloqueado_hasta'] ?? 0);
    if ($bloqueadoHasta > time()) {
        return $bloqueadoHasta - time();
    }
    return 0;
}

function registrarIntentoFallidoLogin(): void {
    $intentos = (int)($_SESSION['admin_login_intentos'] ?? 0) + 1;
    $_SESSION['admin_login_intentos'] = $intentos;
    if ($intentos >= 5) {
        $_SESSION['admin_login_bloqueado_hasta'] = time() + 60;
        $_SESSION['admin_login_intentos'] = 0;
    }
}

function limpiarIntentosLogin(): void {
    unset($_SESSION['admin_login_intentos'], $_SESSION['admin_login_bloqueado_hasta']);
}
