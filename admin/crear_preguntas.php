<?php
/**
 * admin/crear_preguntas.php — Redirección heredada hacia el gestor unificado editar_partida.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/funciones.php';

requerirAutenticacionAdmin();

$partidaId = (int)($_GET['partida_id'] ?? 0);
if ($partidaId > 0) {
    redirigir('admin/editar_partida.php?partida_id=' . $partidaId . '&tab=preguntas');
}

redirigir('admin/dashboard.php');
