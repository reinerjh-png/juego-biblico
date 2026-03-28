<?php
/**
 * admin/cerrar_sesion.php — Endpoint para cerrar sesión
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';

cerrarSesionAdmin();
header('Location: ' . RUTA_BASE . 'admin/login.php');
exit;
