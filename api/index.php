<?php
/**
 * Índice vacío por seguridad para evitar el listado de directorios
 * en servidores que tengan "Options +Indexes" activado sin htaccess superior.
 */
header('HTTP/1.0 403 Forbidden');
echo '<h1>403 Forbidden</h1>';
exit;
