<?php
/**
 * Contador de visitas: guarda el total en un archivo.
 * Si la misma IP entra dentro de 15 minutos, no suma como nueva visita.
 * Uso: $visitas = contadorVisitas(); // incrementa (o no) y devuelve el número actual
 */

define('CONTADOR_MINUTOS_IP', 15);

/**
 * Quita BOM UTF-8 y decodifica JSON del contador. Si el JSON está roto, intenta rescatar "total" del texto
 * para no volver a 0 y pisar el archivo (típico: BOM, corte al guardar, carrera entre peticiones).
 *
 * @return array{total: int, ips: array<string|int, mixed>, legible: bool} legible=false → no conviene guardar encima
 */
function contador_visitas_decodificar_estado(string $raw): array
{
    $raw_sin_bom = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    $raw_trim = trim($raw_sin_bom);
    $total = 0;
    $ips = [];
    $legible = true;

    if ($raw_trim === '') {
        return ['total' => 0, 'ips' => [], 'legible' => true];
    }

    $dec = json_decode($raw_sin_bom, true);
    if (is_array($dec)) {
        $total = isset($dec['total']) ? (int) $dec['total'] : 0;
        $ips = isset($dec['ips']) && is_array($dec['ips']) ? $dec['ips'] : [];
        if (!isset($dec['total']) && preg_match('/"total"\s*:\s*(\d+)/', $raw_trim, $m)) {
            $total = (int) $m[1];
        }
    } else {
        $legible = false;
        if (preg_match('/"total"\s*:\s*(\d+)/', $raw_trim, $m)) {
            $total = (int) $m[1];
            $legible = true;
        }
    }

    return ['total' => $total, 'ips' => $ips, 'legible' => $legible];
}

/** Escritura atómica del JSON (reduce archivos a medias si falla el servidor). */
function contador_visitas_guardar_json(string $file, array $data): bool
{
    $json = json_encode($data);
    if ($json === false) {
        return false;
    }
    $dir = dirname($file);
    $tmp = tempnam($dir, '_cv_');
    if ($tmp === false) {
        return @file_put_contents($file, $json, LOCK_EX) !== false;
    }
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) {
        @unlink($tmp);

        return false;
    }
    // En Windows rename() no pisa el destino: hay que reemplazar explícitamente.
    if (is_file($file)) {
        @unlink($file);
    }
    if (@rename($tmp, $file)) {
        return true;
    }
    $ok = @copy($tmp, $file);
    @unlink($tmp);

    return $ok || @file_put_contents($file, $json, LOCK_EX) !== false;
}

function contadorVisitas() {
    $dir = defined('CONTADOR_DIR') ? CONTADOR_DIR : (__DIR__ . '/../data');
    $file = $dir . '/contador_visitas.json';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $ip = obtenerIpCliente();
    $ahora = time();
    $limite_ts = $ahora - (CONTADOR_MINUTOS_IP * 60);

    $data = ['total' => 0, 'ips' => []];
    $tuvo_archivo = is_file($file);

    if ($tuvo_archivo) {
        $raw = @file_get_contents($file);
        if ($raw !== false && $raw !== '') {
            $parsed = contador_visitas_decodificar_estado($raw);
            $data['total'] = $parsed['total'];
            $data['ips'] = $parsed['ips'];
            if (!$parsed['legible']) {
                // Archivo existe pero no se interpretó bien: no incrementar ni sobrescribir (evita borrar el historial).
                return max(0, $parsed['total']);
            }
        }
    } else {
        // Migrar desde el archivo .txt antiguo si existía
        $fileTxt = $dir . '/contador_visitas.txt';
        if (is_file($fileTxt)) {
            $data['total'] = (int) trim((string) file_get_contents($fileTxt));
        }
    }

    // Quitar IPs con timestamp anterior a los 15 minutos
    $data['ips'] = array_filter($data['ips'], function ($ts) use ($limite_ts) {
        return is_numeric($ts) && (int) $ts > $limite_ts;
    });

    // Si esta IP ya visitó en los últimos 15 min, no sumar
    if (isset($data['ips'][$ip])) {
        return $data['total'];
    }

    $data['total']++;
    $data['ips'][$ip] = $ahora;

    contador_visitas_guardar_json($file, $data);
    return $data['total'];
}

/**
 * Solo obtiene el número actual sin incrementar (útil para mostrar en otras páginas).
 */
function obtenerVisitas() {
    $dir = defined('CONTADOR_DIR') ? CONTADOR_DIR : (__DIR__ . '/../data');
    $file = $dir . '/contador_visitas.json';
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        if ($raw !== false && $raw !== '') {
            $parsed = contador_visitas_decodificar_estado($raw);

            return max(0, (int) $parsed['total']);
        }
    }
    $fileTxt = $dir . '/contador_visitas.txt';
    if (is_file($fileTxt)) {
        return (int) trim(file_get_contents($fileTxt));
    }
    return 0;
}

/**
 * Establece el número total de visitas (solo para admin). Mantiene la estructura del archivo.
 */
function establecerVisitas($numero) {
    $numero = (int) $numero;
    if ($numero < 0) $numero = 0;
    $dir = defined('CONTADOR_DIR') ? CONTADOR_DIR : (__DIR__ . '/../data');
    $file = $dir . '/contador_visitas.json';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $data = ['total' => $numero, 'ips' => []];
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        if ($raw !== false && $raw !== '') {
            $parsed = contador_visitas_decodificar_estado($raw);
            if (is_array($parsed['ips'])) {
                $data['ips'] = $parsed['ips'];
                // Limitar cantidad de IPs para no hacer el JSON gigante (mantener solo las más recientes)
                if (count($data['ips']) > 5000) {
                    asort($data['ips']);
                    $data['ips'] = array_slice($data['ips'], -5000, null, true);
                }
            }
        }
    }

    return contador_visitas_guardar_json($file, $data);
}

/**
 * Obtiene la IP del cliente (considera proxy/cloud).
 */
function obtenerIpCliente() {
    $keys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($keys as $k) {
        if (!empty($_SERVER[$k])) {
            $v = $_SERVER[$k];
            if (strpos($v, ',') !== false) {
                $v = trim(explode(',', $v)[0]);
            }
            $v = trim($v);
            if ($v !== '') {
                return $v;
            }
        }
    }
    return '0.0.0.0';
}
