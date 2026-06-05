<?php
/**
 * Límite de intentos fallidos de login (archivo por clave, con flock).
 */

const LOGIN_RATE_MAX_FAILS = 4;
const LOGIN_RATE_LOCK_SECONDS = 900; // 15 minutos

function login_rate_limit_dir(): string {
    return dirname(__DIR__) . '/data/login_throttle';
}

function login_rate_limit_ip(): string {
    return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

/** Admin: IP + usuario normalizado (minúsculas). */
function login_rate_limit_key_admin(string $usuario): string {
    $u = strtolower(trim($usuario));
    return 'login|v1|' . login_rate_limit_ip() . '|' . $u;
}

/** Delegados/árbitros: IP + DNI solo dígitos. */
function login_rate_limit_key_delegado(string $dni_digitos): string {
    return 'login_delegado|v1|' . login_rate_limit_ip() . '|' . $dni_digitos;
}

function login_rate_limit_file(string $key): string {
    $dir = login_rate_limit_dir();
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir . '/' . hash('sha256', $key) . '.json';
}

/**
 * @return array{locked: bool, retry_after: int} retry_after en segundos si locked
 */
function login_rate_limit_status(string $key): array {
    $path = login_rate_limit_file($key);
    if (!is_file($path)) {
        return ['locked' => false, 'retry_after' => 0];
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return ['locked' => false, 'retry_after' => 0];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['locked' => false, 'retry_after' => 0];
    }
    $until = isset($data['locked_until']) ? (int) $data['locked_until'] : 0;
    $now = time();
    if ($until > $now) {
        return ['locked' => true, 'retry_after' => $until - $now];
    }
    return ['locked' => false, 'retry_after' => 0];
}

function login_rate_limit_clear(string $key) {
    $path = login_rate_limit_file($key);
    if (is_file($path)) {
        @unlink($path);
    }
}

function login_rate_limit_register_failure(string $key) {
    $path = login_rate_limit_file($key);
    $fp = @fopen($path, 'c+');
    if ($fp === false) {
        return;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return;
    }
    rewind($fp);
    $raw = stream_get_contents($fp);
    $fails = 0;
    $locked_until = 0;
    if ($raw !== false && $raw !== '') {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            $locked_until = isset($data['locked_until']) ? (int) $data['locked_until'] : 0;
            $fails = isset($data['fails']) ? (int) $data['fails'] : 0;
        }
    }
    $now = time();
    if ($locked_until > $now) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return;
    }
    if ($locked_until > 0 && $locked_until <= $now) {
        $fails = 0;
        $locked_until = 0;
    }
    $fails++;
    if ($fails >= LOGIN_RATE_MAX_FAILS) {
        $locked_until = $now + LOGIN_RATE_LOCK_SECONDS;
        $fails = 0;
    }
    $out = json_encode(['fails' => $fails, 'locked_until' => $locked_until], JSON_UNESCAPED_UNICODE);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, $out !== false ? $out : '{"fails":0,"locked_until":0}');
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function login_rate_limit_mensaje_bloqueo(int $retry_after): string {
    $m = (int) ceil($retry_after / 60);
    if ($m <= 1) {
        return 'Demasiados intentos fallidos. Probá de nuevo en aproximadamente un minuto.';
    }
    return 'Demasiados intentos fallidos. Probá de nuevo en unos ' . $m . ' minutos.';
}
