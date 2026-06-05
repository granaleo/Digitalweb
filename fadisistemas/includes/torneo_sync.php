<?php
/**
 * Análisis y aplicación incremental de exports SQL de torneo (Exportar torneo).
 */

/** @var list<string> */
const TORNEO_SYNC_TABLAS = [
    'torneos',
    'zonas_torneo',
    'equipos_torneo',
    'fechas_fixture',
    'partidos',
    'descuentos',
    'posiciones',
    'torneos_desempate_criterios',
];

/** @var list<string> */
const TORNEO_SYNC_IGNORAR_CMP = ['updated_at', 'created_at'];

/**
 * @return array<string, list<array<string, mixed>>>
 */
function torneo_sync_parse_export_sql(string $sql): array
{
    $out = [];
    $pattern = '/INSERT\s+INTO\s+`?(\w+)`?\s*\(([^)]+)\)\s*VALUES\s*\((.*)\)\s*;/isU';
    if (!preg_match_all($pattern, $sql, $matches, PREG_SET_ORDER)) {
        return $out;
    }
    foreach ($matches as $m) {
        $table = $m[1];
        if (!in_array($table, TORNEO_SYNC_TABLAS, true)) {
            continue;
        }
        $colsRaw = $m[2];
        $valsRaw = $m[3];
        $columns = [];
        foreach (explode(',', $colsRaw) as $c) {
            $columns[] = trim(trim($c), '` ');
        }
        $values = torneo_sync_split_sql_values($valsRaw);
        if (count($columns) !== count($values)) {
            continue;
        }
        $row = [];
        foreach ($columns as $i => $col) {
            $row[$col] = $values[$i];
        }
        if (!isset($out[$table])) {
            $out[$table] = [];
        }
        $out[$table][] = $row;
    }

    return $out;
}

/**
 * @return list<mixed>
 */
function torneo_sync_split_sql_values(string $inner): array
{
    $out = [];
    $buf = '';
    $inStr = false;
    $len = strlen($inner);
    for ($i = 0; $i < $len; $i++) {
        $c = $inner[$i];
        if (!$inStr) {
            if ($c === "'") {
                $inStr = true;
                $buf .= $c;
            } elseif ($c === ',') {
                $out[] = torneo_sync_parse_atomic(trim($buf));
                $buf = '';
            } else {
                $buf .= $c;
            }
        } else {
            $buf .= $c;
            if ($c === "'") {
                if ($i + 1 < $len && $inner[$i + 1] === "'") {
                    $buf .= $inner[$i + 1];
                    ++$i;
                } else {
                    $inStr = false;
                }
            }
        }
    }
    if ($buf !== '') {
        $out[] = torneo_sync_parse_atomic(trim($buf));
    }

    return $out;
}

/** @return mixed */
function torneo_sync_parse_atomic(string $v)
{
    if ($v === '') {
        return '';
    }
    if (strtoupper($v) === 'NULL') {
        return null;
    }
    if (preg_match("/^'(.*)'$/s", $v, $m)) {
        return str_replace("''", "'", $m[1]);
    }
    if (preg_match('/^-?\d+$/', $v)) {
        return (int) $v;
    }
    if (preg_match('/^-?\d+\.\d+$/', $v)) {
        return (float) $v;
    }

    return $v;
}

function torneo_sync_val_eq($a, $b): bool
{
    if ($a === null && $b === null) {
        return true;
    }
    if ($a === null || $b === null) {
        return false;
    }
    if (is_numeric($a) && is_numeric($b)) {
        return (string) $a === (string) $b || (float) $a == (float) $b;
    }

    return trim((string) $a) === trim((string) $b);
}

/**
 * @param array<string, list<array<string, mixed>>> $parsed
 * @param (callable(int,int,string):void)|null $onProgress paso actual, total de pasos, nombre de tabla
 * @return array{
 *   torneo_id:int,
 *   torneo_nombre:string,
 *   inserts: array<string, list<array<string, mixed>>>,
 *   updates: array<string, list<array{id:int, cambios:array<string, array{0:mixed,1:mixed}>}>>,
 *   deletes: array<string, list<int>>
 * }
 */
function torneo_sync_build_plan(mysqli $conn, array $parsed, int $torneo_id, ?callable $onProgress = null): array
{
    $plan = [
        'torneo_id' => $torneo_id,
        'torneo_nombre' => '',
        'inserts' => [],
        'updates' => [],
        'deletes' => [],
    ];

    if (!empty($parsed['torneos'][0])) {
        $plan['torneo_nombre'] = (string) ($parsed['torneos'][0]['nombre'] ?? '');
    }

    $tablasSinTorneo = array_values(array_filter(TORNEO_SYNC_TABLAS, static function (string $t): bool {
        return $t !== 'torneos';
    }));
    $totalPasos = count($tablasSinTorneo) + 1;
    $pasoActual = 0;

    foreach (TORNEO_SYNC_TABLAS as $table) {
        if ($table === 'torneos') {
            continue;
        }
        if (empty($parsed[$table])) {
            $parsed[$table] = [];
        }
        $impById = [];
        foreach ($parsed[$table] as $row) {
            if (!isset($row['id'])) {
                continue;
            }
            $impById[(int) $row['id']] = $row;
        }

        if (!torneo_sync_tabla_existe_conn($conn, $table)) {
            if ($impById !== []) {
                $plan['inserts'][$table] = array_values($impById);
            }
            if ($onProgress) {
                ++$pasoActual;
                $onProgress($pasoActual, $totalPasos, $table);
            }

            continue;
        }

        $res = $conn->query("SELECT * FROM `$table` WHERE torneo_id = $torneo_id");
        $dbById = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $dbById[(int) $row['id']] = $row;
            }
        }

        $allIds = array_unique(array_merge(array_keys($impById), array_keys($dbById)));
        sort($allIds);

        foreach ($allIds as $id) {
            if (!isset($impById[$id])) {
                if (!isset($plan['deletes'][$table])) {
                    $plan['deletes'][$table] = [];
                }
                $plan['deletes'][$table][] = $id;

                continue;
            }
            if (!isset($dbById[$id])) {
                if (!isset($plan['inserts'][$table])) {
                    $plan['inserts'][$table] = [];
                }
                $plan['inserts'][$table][] = $impById[$id];

                continue;
            }
            $cambios = [];
            foreach ($impById[$id] as $col => $newVal) {
                if (in_array($col, TORNEO_SYNC_IGNORAR_CMP, true)) {
                    continue;
                }
                $oldVal = $dbById[$id][$col] ?? null;
                if (!torneo_sync_val_eq($oldVal, $newVal)) {
                    $cambios[$col] = [$oldVal, $newVal];
                }
            }
            if ($cambios !== []) {
                if (!isset($plan['updates'][$table])) {
                    $plan['updates'][$table] = [];
                }
                $plan['updates'][$table][] = ['id' => $id, 'cambios' => $cambios];
            }
        }

        if ($onProgress) {
            ++$pasoActual;
            $onProgress($pasoActual, $totalPasos, $table);
        }
    }

    if (!empty($parsed['torneos'][0])) {
        $impT = $parsed['torneos'][0];
        $res = $conn->query("SELECT * FROM torneos WHERE id = $torneo_id LIMIT 1");
        $dbT = $res && $res->num_rows ? $res->fetch_assoc() : null;
        if (!$dbT) {
            if (!isset($plan['inserts']['torneos'])) {
                $plan['inserts']['torneos'] = [];
            }
            $plan['inserts']['torneos'][] = $impT;
        } else {
            $cambios = [];
            foreach ($impT as $col => $newVal) {
                if (in_array($col, TORNEO_SYNC_IGNORAR_CMP, true)) {
                    continue;
                }
                $oldVal = $dbT[$col] ?? null;
                if (!torneo_sync_val_eq($oldVal, $newVal)) {
                    $cambios[$col] = [$oldVal, $newVal];
                }
            }
            if ($cambios !== []) {
                $plan['updates']['torneos'][] = ['id' => $torneo_id, 'cambios' => $cambios];
            }
        }
    }

    if ($onProgress) {
        ++$pasoActual;
        $onProgress($pasoActual, $totalPasos, 'torneos');
    }

    foreach (['inserts', 'updates', 'deletes'] as $k) {
        ksort($plan[$k]);
    }

    return $plan;
}

function torneo_sync_tabla_existe_conn(mysqli $conn, string $tabla): bool
{
    $t = $conn->real_escape_string($tabla);
    $r = $conn->query("SHOW TABLES LIKE '$t'");

    return $r && $r->num_rows > 0;
}

/** @param array<string, mixed> $plan */
function torneo_sync_plan_totales(array $plan): array
{
    $nIns = $nUpd = $nDel = 0;
    foreach ($plan['inserts'] ?? [] as $rows) {
        $nIns += count($rows);
    }
    foreach ($plan['updates'] ?? [] as $rows) {
        $nUpd += count($rows);
    }
    foreach ($plan['deletes'] ?? [] as $ids) {
        $nDel += count($ids);
    }

    return ['inserts' => $nIns, 'updates' => $nUpd, 'deletes' => $nDel];
}

function torneo_sync_sql_val(mysqli $c, $v): string
{
    if ($v === null) {
        return 'NULL';
    }
    if (is_bool($v)) {
        return $v ? '1' : '0';
    }
    if (is_int($v) || is_float($v)) {
        return (string) $v;
    }
    if (is_string($v) && ctype_digit($v)) {
        return $v;
    }

    return "'" . $c->real_escape_string((string) $v) . "'";
}

/**
 * @param array<string, mixed> $row
 */
function torneo_sync_col_valida(string $col): bool
{
    return (bool) preg_match('/^[a-zA-Z0-9_]+$/', $col);
}

function torneo_sync_apply_insert(mysqli $c, string $table, array $row): ?string
{
    if (!in_array($table, TORNEO_SYNC_TABLAS, true)) {
        return 'Tabla no permitida.';
    }
    $cols = [];
    $vals = [];
    foreach ($row as $col => $v) {
        if (!torneo_sync_col_valida($col)) {
            continue;
        }
        $cols[] = $col;
        $vals[] = torneo_sync_sql_val($c, $v);
    }
    if ($cols === []) {
        return 'Sin columnas válidas para INSERT.';
    }
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . implode(',', $vals) . ')';
    if (!$c->query($sql)) {
        return $c->error;
    }

    return null;
}

/**
 * @param array<string, mixed> $plan
 * @return array{ok: bool, error: string, log: list<string>}
 */
function torneo_sync_apply_plan(mysqli $c, array $plan, bool $doIns, bool $doUpd, bool $doDel): array
{
    $log = [];
    if (!$c->query('SET FOREIGN_KEY_CHECKS=0')) {
        return ['ok' => false, 'error' => $c->error, 'log' => $log];
    }

    if ($doDel) {
        $ordenDel = ['partidos', 'posiciones', 'descuentos', 'torneos_desempate_criterios', 'fechas_fixture', 'equipos_torneo', 'zonas_torneo'];
        foreach ($ordenDel as $t) {
            if (empty($plan['deletes'][$t]) || !torneo_sync_tabla_existe_conn($c, $t)) {
                continue;
            }
            foreach (array_chunk($plan['deletes'][$t], 400) as $chunk) {
                $in = implode(',', array_map('intval', $chunk));
                if ($in === '') {
                    continue;
                }
                if (!$c->query("DELETE FROM `$t` WHERE id IN ($in)")) {
                    $c->query('SET FOREIGN_KEY_CHECKS=1');

                    return ['ok' => false, 'error' => $c->error, 'log' => $log];
                }
                $log[] = 'Bajas ' . $t . ': ' . count($chunk) . ' filas';
            }
        }
    }

    if ($doUpd) {
        $ordenUp = ['torneos', 'zonas_torneo', 'equipos_torneo', 'fechas_fixture', 'partidos', 'descuentos', 'posiciones', 'torneos_desempate_criterios'];
        foreach ($ordenUp as $t) {
            if (empty($plan['updates'][$t]) || !torneo_sync_tabla_existe_conn($c, $t)) {
                continue;
            }
            foreach ($plan['updates'][$t] as $item) {
                $id = (int) $item['id'];
                $sets = [];
                foreach ($item['cambios'] as $col => $pair) {
                    if (!torneo_sync_col_valida($col)) {
                        continue;
                    }
                    $sets[] = '`' . $col . '` = ' . torneo_sync_sql_val($c, $pair[1]);
                }
                if ($sets === []) {
                    continue;
                }
                $sql = 'UPDATE `' . $t . '` SET ' . implode(',', $sets) . " WHERE id = $id LIMIT 1";
                if (!$c->query($sql)) {
                    $c->query('SET FOREIGN_KEY_CHECKS=1');

                    return ['ok' => false, 'error' => $c->error . ' | ' . $sql, 'log' => $log];
                }
            }
            $log[] = 'Actualizaciones ' . $t . ': ' . count($plan['updates'][$t]) . ' filas';
        }
    }

    if ($doIns) {
        $ordenIn = ['torneos', 'zonas_torneo', 'fechas_fixture', 'equipos_torneo', 'partidos', 'descuentos', 'posiciones', 'torneos_desempate_criterios'];
        foreach ($ordenIn as $t) {
            if (empty($plan['inserts'][$t])) {
                continue;
            }
            if (!torneo_sync_tabla_existe_conn($c, $t)) {
                $log[] = 'Omitido INSERT en ' . $t . ' (tabla inexistente)';

                continue;
            }
            foreach ($plan['inserts'][$t] as $row) {
                $err = torneo_sync_apply_insert($c, $t, $row);
                if ($err !== null) {
                    $c->query('SET FOREIGN_KEY_CHECKS=1');

                    return ['ok' => false, 'error' => $err, 'log' => $log];
                }
            }
            $log[] = 'Altas ' . $t . ': ' . count($plan['inserts'][$t]) . ' filas';
        }
    }

    $c->query('SET FOREIGN_KEY_CHECKS=1');

    return ['ok' => true, 'error' => '', 'log' => $log];
}

