<?php
/**
 * PIN de acceso para delegados, representantes y árbitros (login_delegado).
 * Por defecto: últimos 4 dígitos numéricos del DNI (si el DNI tiene menos de 4, se rellena con ceros a la izquierda).
 */

function acceso_dni_solo_digitos(string $dni): string {
    return preg_replace('/\D/', '', $dni);
}

function acceso_pin_ultimos4_desde_digitos(string $dni_digits): string {
    $d = $dni_digits;
    if ($d === '') {
        return '0000';
    }
    if (strlen($d) < 4) {
        return str_pad($d, 4, '0', STR_PAD_LEFT);
    }
    return substr($d, -4);
}

function acceso_pin_ultimos4_desde_dni(string $dni_raw): string {
    return acceso_pin_ultimos4_desde_digitos(acceso_dni_solo_digitos($dni_raw));
}

/**
 * Verifica el PIN ingresado contra el hash guardado, o contra el default (últimos 4) si aún no hay hash.
 */
function acceso_verificar_pin_externo(string $pin_ingresado, ?string $pin_hash_db, string $dni_digits_limpio): bool {
    $pin_ingresado = trim($pin_ingresado);
    if ($pin_ingresado === '') {
        return false;
    }
    $hash = $pin_hash_db !== null ? trim((string) $pin_hash_db) : '';
    if ($hash !== '') {
        return password_verify($pin_ingresado, $hash);
    }
    $esperado = acceso_pin_ultimos4_desde_digitos($dni_digits_limpio);
    return $pin_ingresado === $esperado;
}

function acceso_pin_hash_default_para_dni_digitos(string $dni_digits): string {
    return password_hash(acceso_pin_ultimos4_desde_digitos($dni_digits), PASSWORD_DEFAULT);
}
