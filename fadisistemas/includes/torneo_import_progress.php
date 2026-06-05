<?php
declare(strict_types=1);

/**
 * Progreso en tiempo real (archivo JSON + sesión) para import / informe en torneo_import.
 */

function torneo_import_tmp_dir(): string
{
    $localTmp = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'tmp';
    if (!is_dir($localTmp)) {
        @mkdir($localTmp, 0775, true);
    }
    if (is_dir($localTmp) && is_writable($localTmp)) {
        return $localTmp;
    }

    return sys_get_temp_dir();
}

function torneo_import_progress_valid_token(?string $token): bool
{
    return is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token) === 1;
}

function torneo_import_progress_path(string $token): string
{
    return torneo_import_tmp_dir() . DIRECTORY_SEPARATOR . 'fadi_tiprog_' . $token . '.json';
}

function torneo_import_sync_plan_path(string $token): string
{
    return torneo_import_tmp_dir() . DIRECTORY_SEPARATOR . 'fadi_timport_' . $token . '.json';
}

/**
 * @param array{pct:int, step:string, done:bool, error:?string} $data
 */
function torneo_import_progress_write(string $token, int $pct, string $step, bool $done, ?string $error = null): void
{
    if (!torneo_import_progress_valid_token($token)) {
        return;
    }
    $pct = max(0, min(100, $pct));
    $payload = [
        'pct' => $pct,
        'step' => $step,
        'done' => $done,
        'error' => $error,
    ];
    @file_put_contents(torneo_import_progress_path($token), json_encode($payload, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function torneo_import_progress_begin(?string $token): ?string
{
    if (!torneo_import_progress_valid_token($token)) {
        return null;
    }
    $_SESSION['torneo_import_prog_token'] = $token;
    torneo_import_progress_write($token, 0, 'Iniciando…', false, null);

    return $token;
}

function torneo_import_progress_finish(string $token, bool $success, ?string $errorMsg = null): void
{
    if (!torneo_import_progress_valid_token($token)) {
        return;
    }
    if ($success) {
        torneo_import_progress_write($token, 100, 'Listo.', true, null);
    } else {
        torneo_import_progress_write($token, 0, $errorMsg ?? 'Error.', true, $errorMsg);
    }
}

function torneo_import_progress_delete(string $token): void
{
    if (!torneo_import_progress_valid_token($token)) {
        return;
    }
    @unlink(torneo_import_progress_path($token));
    if (!empty($_SESSION['torneo_import_prog_token']) && hash_equals((string) $_SESSION['torneo_import_prog_token'], $token)) {
        unset($_SESSION['torneo_import_prog_token']);
    }
}

/**
 * Divide SQL en sentencias por `;` fuera de strings con comillas simples (export FADI).
 *
 * @return list<string>
 */
function torneo_import_split_sql_statements(string $sql): array
{
    $sql = str_replace(["\r\n", "\r"], "\n", $sql);
    $len = strlen($sql);
    $out = [];
    $buf = '';
    $inStr = false;
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if (!$inStr) {
            if ($c === "'") {
                $inStr = true;
                $buf .= $c;
            } elseif ($c === ';') {
                $t = trim($buf);
                if ($t !== '' && !preg_match('/^\s*--/', $t)) {
                    $out[] = $t;
                }
                $buf = '';
            } else {
                $buf .= $c;
            }
        } else {
            $buf .= $c;
            if ($c === "'") {
                if ($i + 1 < $len && $sql[$i + 1] === "'") {
                    $buf .= $sql[++$i];
                } else {
                    $inStr = false;
                }
            }
        }
    }
    $t = trim($buf);
    if ($t !== '' && !preg_match('/^\s*--/', $t)) {
        $out[] = $t;
    }

    return $out;
}
