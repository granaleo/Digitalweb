<?php
/**
 * Solo diagnóstico local: límites PHP vistos por Apache al atender esta petición.
 * Podés borrar este archivo cuando no lo necesites.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';

requireNivel('admin');

header('Content-Type: text/plain; charset=utf-8');

echo "Límites efectivos en ESTA petición HTTP (no es la CLI):\n\n";
echo 'upload_max_filesize = ' . ini_get('upload_max_filesize') . "\n";
echo 'post_max_size       = ' . ini_get('post_max_size') . "\n";
echo 'max_file_uploads    = ' . ini_get('max_file_uploads') . "\n";
echo 'memory_limit        = ' . ini_get('memory_limit') . "\n";
echo 'Loaded php.ini      = ' . (php_ini_loaded_file() ?: '(ninguno)') . "\n";
