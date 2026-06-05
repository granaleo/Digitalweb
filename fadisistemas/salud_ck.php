<?php
/**
 * Comprobación mínima (sin config ni BD). Subir con el sitio; probar en el navegador y ELIMINAR después.
 * Si devuelve "PHP OK", PHP y Apache atienden bien; si sigue 500, el fallo es de configuración del hosting o de otra capa.
 */
header('Content-Type: text/plain; charset=UTF-8');
http_response_code(200);
echo 'PHP OK ' . PHP_VERSION;
