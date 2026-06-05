<?php
// =============================================================================
// COPIAR ESTE ARCHIVO A config.php Y COMPLETAR VALORES (no subir config.php)
// =============================================================================

$ENTORNO = (isset($_SERVER['HTTP_HOST']) && (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false || strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false))
    ? 'local' : 'produccion';

if ($ENTORNO === 'produccion') {
    define('DB_HOST', 'tu-servidor-mysql');
    define('DB_USER', 'usuario_bd');
    define('DB_PASS', 'contraseña_segura');
    define('DB_NAME', 'nombre_base');
    define('SITE_URL', 'https://tudominio.example/');
} else {
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'liga_futbol_infantil');
    define('SITE_URL', 'http://localhost/fadi/');
}

define('SITE_NAME', 'Federacion Argentina de Deportes Infantiles - FADI');
date_default_timezone_set('America/Argentina/Buenos_Aires');

$es_https = (!empty($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
    || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

if (session_status() === PHP_SESSION_NONE) {
    $un_dia = 86400;
    session_set_cookie_params($un_dia, '/', '', $es_https, true);
    ini_set('session.gc_maxlifetime', (string) $un_dia);
    session_start();
}

if ($ENTORNO === 'local') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}
