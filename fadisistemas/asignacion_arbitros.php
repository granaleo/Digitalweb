<?php
/**
 * Asignación de árbitros a partidos: fecha en juego (hoy) o la siguiente fecha programada.
 * Acceso: administrador o permiso 'asignacion_arbitros'.
 */
ob_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/TorneosHelper.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/fadi_division_colores.php';

requireAuth();
if (!esAdmin() && !tienePermiso('asignacion_arbitros')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$tab = 'asignar';
if (isset($_GET['tab']) && $_GET['tab'] === 'historial') {
    $tab = 'historial';
} elseif (isset($_GET['tab']) && $_GET['tab'] === 'listar') {
    $tab = 'listar';
}

$db = Database::getInstance();
$hoy = date('Y-m-d');
$hoy_esc = $db->escape($hoy);

$mensaje = '';
$tipo_mensaje = '';
/** @var array<string, string[]> fila_id DOM => nombres de clubes (error POST recusa) */
$recusa_observacion_por_fila = [];

$chk_arb = @$db->query("SHOW COLUMNS FROM partidos LIKE 'arbitro_persona_id'");
$tiene_col_arbitro = ($chk_arb && $chk_arb->num_rows > 0);

$chk_arb2 = @$db->query("SHOW COLUMNS FROM partidos LIKE 'arbitro_persona_id_2'");
$tiene_col_arbitro_2 = ($tiene_col_arbitro && $chk_arb2 && $chk_arb2->num_rows > 0);

$chk_recusas = @$db->query("SHOW TABLES LIKE 'club_recusas_arbitro'");
$tiene_tabla_recusas = ($chk_recusas && $chk_recusas->num_rows > 0);

$torneos = [];
$rt = $db->query("SELECT * FROM torneos ORDER BY activo DESC, `año` DESC, id DESC");
if ($rt) {
    while ($t = $rt->fetch_assoc()) {
        $torneos[] = $t;
    }
}

$torneo_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($torneo_id > 0 && !empty($torneos)) {
    $ok = false;
    foreach ($torneos as $t) {
        if ((int) $t['id'] === $torneo_id) {
            $ok = true;
            break;
        }
    }
    if (!$ok) {
        $torneo_id = 0;
    }
}
if (!$torneo_id && !empty($torneos)) {
    $tp = getTorneoPrincipal();
    if ($tp && (int) ($tp['activo'] ?? 0) === 1) {
        $pid = (int) $tp['id'];
        foreach ($torneos as $t) {
            if ((int) $t['id'] === $pid) {
                $torneo_id = $pid;
                break;
            }
        }
    }
    if (!$torneo_id) {
        foreach ($torneos as $t) {
            if ((int) $t['activo'] === 1) {
                $torneo_id = (int) $t['id'];
                break;
            }
        }
    }
    if (!$torneo_id) {
        $torneo_id = (int) $torneos[0]['id'];
    }
}

/**
 * IDs de fechas_fixture: hoy si hay; si no, todas las de la primera fecha_partido futura (mismo día).
 *
 * @return array{0: int[], 1: string}
 */
function asignacion_arbitros_fechas_activas(mysqli $conn, int $torneo_id, string $hoy_esc): array
{
    $torneo_id = (int) $torneo_id;
    $ids_hoy = [];
    $r = $conn->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND fecha_partido IS NOT NULL AND DATE(fecha_partido) = '$hoy_esc'");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $ids_hoy[] = (int) $row['id'];
        }
    }
    if (!empty($ids_hoy)) {
        $hoy_dmY = htmlspecialchars(asignacion_arbitros_formato_fecha_dmY($hoy_esc), ENT_QUOTES, 'UTF-8');
        return [$ids_hoy, 'Fecha en juego hoy (' . $hoy_dmY . ')'];
    }

    $r2 = $conn->query("SELECT MIN(fecha_partido) AS fp FROM fechas_fixture WHERE torneo_id = $torneo_id AND fecha_partido IS NOT NULL AND DATE(fecha_partido) > '$hoy_esc'");
    $fp = null;
    if ($r2 && $row = $r2->fetch_assoc()) {
        $fp = $row['fp'] ?? null;
    }
    if ($fp !== null && $fp !== '') {
        $fp_esc = $conn->real_escape_string((string) $fp);
        $ids_misma = [];
        $r3 = $conn->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND fecha_partido IS NOT NULL AND DATE(fecha_partido) = DATE('$fp_esc')");
        if ($r3) {
            while ($row = $r3->fetch_assoc()) {
                $ids_misma[] = (int) $row['id'];
            }
        }
        if (!empty($ids_misma)) {
            $fecha_txt = htmlspecialchars(asignacion_arbitros_formato_fecha_dmY($fp), ENT_QUOTES, 'UTF-8');
            return [$ids_misma, 'Siguiente fecha de juego (' . $fecha_txt . ')'];
        }
    }

    $r4 = $conn->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id ORDER BY numero_fecha ASC, zona_id ASC LIMIT 1");
    if ($r4 && $r4->num_rows > 0) {
        return [[(int) $r4->fetch_assoc()['id']], 'Primera fecha del fixture (sin día futuro en calendario)'];
    }

    return [[], 'Sin fechas en el fixture'];
}

/**
 * Identificador único del cruce (mismo partido en todas las categorías).
 */
function asignacion_arbitros_grupo_key($zona_id, $fecha_fixture_id, $equipo_local_id, $equipo_visitante_id)
{
    return (int) $zona_id . ':' . (int) $fecha_fixture_id . ':' . (int) $equipo_local_id . ':' . (int) $equipo_visitante_id;
}

/** Id HTML seguro para anclar la fila tras guardar (solo dígitos y guiones). */
function asignacion_arbitros_fila_dom_id($grupo_key)
{
    return 'cruce-' . str_replace(':', '-', preg_replace('/[^0-9:]/', '', (string) $grupo_key));
}

/** Fecha para pantalla DD-MM-AAAA (desde DATE/DATETIME MySQL o Y-m-d). */
function asignacion_arbitros_formato_fecha_dmY($fecha_raw)
{
    if ($fecha_raw === null || trim((string) $fecha_raw) === '') {
        return '';
    }
    $s = substr(trim((string) $fecha_raw), 0, 10);
    $ts = strtotime($s);
    if ($ts === false) {
        return $s;
    }
    return date('d-m-Y', $ts);
}

/**
 * Jornada en carga (IDs de fecha activa de asignación) y todas las anteriores del torneo: numero_fecha ≤ máximo de esos IDs.
 *
 * @return array<int, array{numero_fecha: int, dia: string|null, value: string, label: string}>
 */
function asignacion_arbitros_opciones_historicas(mysqli $conn, int $torneo_id, array $fecha_fixture_activa_ids, string $hoy_esc)
{
    $torneo_id = (int) $torneo_id;
    $out = [];
    if ($torneo_id < 1) {
        return $out;
    }

    $nmax = null;
    if (!empty($fecha_fixture_activa_ids)) {
        $ids = implode(',', array_map('intval', $fecha_fixture_activa_ids));
        $r = $conn->query("SELECT MAX(numero_fecha) AS nmax FROM fechas_fixture WHERE id IN ($ids)");
        if ($r && $row = $r->fetch_assoc()) {
            $nmax = isset($row['nmax']) ? (int) $row['nmax'] : null;
            if ($nmax < 1) {
                $nmax = null;
            }
        }
    }

    $seen = [];
    if ($nmax !== null) {
        $r2 = $conn->query("SELECT DISTINCT ff.numero_fecha, DATE(ff.fecha_partido) AS dia
            FROM fechas_fixture ff
            WHERE ff.torneo_id = $torneo_id AND ff.numero_fecha <= " . (int) $nmax . "
            ORDER BY ff.numero_fecha DESC, dia DESC");
        if ($r2) {
            while ($row = $r2->fetch_assoc()) {
                $dia = $row['dia'] !== null ? (string) $row['dia'] : null;
                $num = (int) $row['numero_fecha'];
                $k = $num . '|' . ($dia ?? '');
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $label_d = $dia !== null && $dia !== '' ? asignacion_arbitros_formato_fecha_dmY($dia) : '';
                $label = 'Jornada ' . $num . ($label_d !== '' ? ' — ' . $label_d : ' (sin día en calendario)');
                $out[] = [
                    'numero_fecha' => $num,
                    'dia' => $dia,
                    'value' => $num . '|' . ($dia ?? ''),
                    'label' => $label,
                ];
            }
        }
        return $out;
    }

    if (empty($fecha_fixture_activa_ids)) {
        $hoy_esc2 = $conn->real_escape_string(substr((string) $hoy_esc, 0, 10));
        $r4 = $conn->query("SELECT DISTINCT ff.numero_fecha, DATE(ff.fecha_partido) AS dia
            FROM fechas_fixture ff
            WHERE ff.torneo_id = $torneo_id AND ff.fecha_partido IS NOT NULL AND DATE(ff.fecha_partido) < '$hoy_esc2'
            ORDER BY dia DESC, ff.numero_fecha DESC");
        if ($r4) {
            while ($row = $r4->fetch_assoc()) {
                $dia = $row['dia'] !== null ? (string) $row['dia'] : null;
                $num = (int) $row['numero_fecha'];
                $k = $num . '|' . ($dia ?? '');
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $label_d = $dia !== null && $dia !== '' ? asignacion_arbitros_formato_fecha_dmY($dia) : '';
                $label = 'Jornada ' . $num . ($label_d !== '' ? ' — ' . $label_d : '');
                $out[] = [
                    'numero_fecha' => $num,
                    'dia' => $dia,
                    'value' => $num . '|' . ($dia ?? ''),
                    'label' => $label,
                ];
            }
        }
    }

    return $out;
}

/**
 * IDs fechas_fixture para una jornada histórica elegida (valor "numero|dia").
 *
 * @return int[]
 */
function asignacion_arbitros_ids_historial(mysqli $conn, int $torneo_id, $hist_value)
{
    $torneo_id = (int) $torneo_id;
    $out = [];
    if ($torneo_id < 1 || $hist_value === null || $hist_value === '') {
        return $out;
    }
    $parts = explode('|', (string) $hist_value, 2);
    $num = isset($parts[0]) ? (int) $parts[0] : 0;
    $dia = isset($parts[1]) ? trim((string) $parts[1]) : '';
    if ($num < 1) {
        return $out;
    }
    if ($dia !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia)) {
        return $out;
    }
    if ($dia !== '') {
        $d_esc = $conn->real_escape_string($dia);
        $r = $conn->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND numero_fecha = $num AND fecha_partido IS NOT NULL AND DATE(fecha_partido) = '$d_esc'");
    } else {
        $r = $conn->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND numero_fecha = $num AND fecha_partido IS NULL");
    }
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $out[] = (int) $row['id'];
        }
    }
    if ($out === [] && $dia === '') {
        $r2 = $conn->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND numero_fecha = $num");
        if ($r2) {
            while ($row = $r2->fetch_assoc()) {
                $out[] = (int) $row['id'];
            }
        }
    }
    return $out;
}

/**
 * Hasta 3 números de fecha estrictamente anteriores al mínimo de la jornada activa de asignación.
 *
 * @return int[]
 */
function asignacion_arbitros_numeros_previos(mysqli $conn, int $torneo_id, array $fecha_fixture_activa_ids): array
{
    $torneo_id = (int) $torneo_id;
    if ($torneo_id < 1 || empty($fecha_fixture_activa_ids)) {
        return [];
    }
    $ids = implode(',', array_map('intval', $fecha_fixture_activa_ids));
    $r = $conn->query("SELECT MIN(numero_fecha) AS n FROM fechas_fixture WHERE id IN ($ids)");
    if (!$r || !($row = $r->fetch_assoc())) {
        return [];
    }
    $nmin = (int) $row['n'];
    if ($nmin <= 1) {
        return [];
    }
    $out = [];
    for ($i = 1; $i <= 3; $i++) {
        $x = $nmin - $i;
        if ($x >= 1) {
            $out[] = $x;
        }
    }
    return $out;
}

/**
 * @param int[] $numeros
 * @return int[]
 */
function asignacion_arbitros_prev_ff_ids(mysqli $conn, int $torneo_id, array $numeros): array
{
    $torneo_id = (int) $torneo_id;
    $out = [];
    if ($torneo_id < 1 || $numeros === []) {
        return $out;
    }
    $nums = implode(',', array_map('intval', $numeros));
    $r = $conn->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND numero_fecha IN ($nums)");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $out[] = (int) $row['id'];
        }
    }
    return $out;
}

/**
 * Números de jornada estrictamente anteriores a $numero_fecha (hasta 3), para observaciones en historial.
 *
 * @return int[]
 */
function asignacion_arbitros_numeros_previos_desde_n(int $numero_fecha): array
{
    $numero_fecha = (int) $numero_fecha;
    if ($numero_fecha <= 1) {
        return [];
    }
    $out = [];
    for ($i = 1; $i <= 3; $i++) {
        $x = $numero_fecha - $i;
        if ($x >= 1) {
            $out[] = $x;
        }
    }
    return $out;
}

/**
 * Filas históricas (árbitro / club / n° fecha) para observación "Dirigió…" según jornadas previas a $numero_fecha.
 *
 * @return list<array<string, mixed>>
 */
function asignacion_arbitros_hist_rows_obs_para_numero(mysqli $conn, int $torneo_id, int $numero_fecha, bool $tiene_col_arbitro_2): array
{
    $torneo_id = (int) $torneo_id;
    $numero_fecha = (int) $numero_fecha;
    $hist_rows = [];
    if ($torneo_id < 1 || $numero_fecha <= 1) {
        return $hist_rows;
    }
    $prev_nums_h = [];
    for ($i = 1; $i <= 3; $i++) {
        $x = $numero_fecha - $i;
        if ($x >= 1) {
            $prev_nums_h[] = $x;
        }
    }
    if ($prev_nums_h === []) {
        return $hist_rows;
    }
    $prev_ff_h = asignacion_arbitros_prev_ff_ids($conn, $torneo_id, $prev_nums_h);
    if ($prev_ff_h === []) {
        return $hist_rows;
    }
    $ids_in_prev_h = implode(',', array_map('intval', $prev_ff_h));
    $sql_h_obs = "
        SELECT p.arbitro_persona_id, ff.numero_fecha,
               el.club_id AS local_cid, cl.nombre AS local_nom,
               ev.club_id AS visit_cid, cv.nombre AS visit_nom
        FROM partidos p
        INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
        INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
        INNER JOIN clubes cl ON cl.id = el.club_id
        INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
        INNER JOIN clubes cv ON cv.id = ev.club_id
        WHERE p.torneo_id = $torneo_id
          AND p.fecha_fixture_id IN ($ids_in_prev_h)
          AND p.arbitro_persona_id IS NOT NULL
          AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
          AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
    ";
    if ($tiene_col_arbitro_2) {
        $sql_h_obs .= "
        UNION ALL
        SELECT p.arbitro_persona_id_2 AS arbitro_persona_id, ff.numero_fecha,
               el.club_id AS local_cid, cl.nombre AS local_nom,
               ev.club_id AS visit_cid, cv.nombre AS visit_nom
        FROM partidos p
        INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
        INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
        INNER JOIN clubes cl ON cl.id = el.club_id
        INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
        INNER JOIN clubes cv ON cv.id = ev.club_id
        WHERE p.torneo_id = $torneo_id
          AND p.fecha_fixture_id IN ($ids_in_prev_h)
          AND p.arbitro_persona_id_2 IS NOT NULL
          AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
          AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
    ";
    }
    $qhobs = @$conn->query($sql_h_obs);
    if ($qhobs) {
        while ($row_ho = $qhobs->fetch_assoc()) {
            if ((int) ($row_ho['arbitro_persona_id'] ?? 0) > 0) {
                $hist_rows[] = $row_ho;
            }
        }
    }
    return $hist_rows;
}

/**
 * Cruces con árbitros (agrupados por zona/fecha/equipos), misma lógica que el listado historial.
 *
 * @param int[] $ff_ids
 * @return list<array<string, mixed>>
 */
function asignacion_arbitros_cruces_desde_ff_ids(mysqli $conn, int $torneo_id, array $ff_ids, bool $tiene_col_arbitro_2): array
{
    $torneo_id = (int) $torneo_id;
    $ff_ids = array_values(array_unique(array_filter(array_map('intval', $ff_ids), static function ($id) {
        return $id > 0;
    })));
    if ($torneo_id < 1 || $ff_ids === []) {
        return [];
    }
    $ids_in = implode(',', $ff_ids);
    $sel_h2 = '';
    $join_h2 = '';
    if ($tiene_col_arbitro_2) {
        $sel_h2 = ', p.arbitro_persona_id_2, arb2.apellido AS arb2_apellido, arb2.nombre AS arb2_nombre, la2.nombre AS arb2_liga_nombre, fta2.liga_arbitro_id AS arb2_liga_id';
        $join_h2 = "
                LEFT JOIN personas arb2 ON arb2.id = p.arbitro_persona_id_2
                LEFT JOIN fichajes_torneo fta2 ON fta2.torneo_id = p.torneo_id AND fta2.persona_id = p.arbitro_persona_id_2 AND fta2.funcion = 'arbitro' AND fta2.activo = 1
                LEFT JOIN ligas_arbitros la2 ON la2.id = fta2.liga_arbitro_id";
    }
    $sql_h = "
                SELECT p.id AS partido_id, p.arbitro_persona_id,
                       p.zona_id, p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id,
                       el.club_id AS club_local_id, ev.club_id AS club_visit_id,
                       z.nombre AS zona_nombre,
                       ff.numero_fecha, ff.fecha_partido,
                       cl.nombre AS local_nombre, cv.nombre AS visitante_nombre,
                       arb.apellido AS arb_apellido, arb.nombre AS arb_nombre,
                       la.nombre AS arb_liga_nombre, fta.liga_arbitro_id AS arb_liga_id
                       $sel_h2
                FROM partidos p
                INNER JOIN zonas_torneo z ON z.id = p.zona_id
                INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
                INNER JOIN categorias cat ON cat.id = p.categoria_id
                INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
                INNER JOIN clubes cl ON cl.id = el.club_id
                INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
                INNER JOIN clubes cv ON cv.id = ev.club_id
                LEFT JOIN personas arb ON arb.id = p.arbitro_persona_id
                LEFT JOIN fichajes_torneo fta ON fta.torneo_id = p.torneo_id AND fta.persona_id = p.arbitro_persona_id AND fta.funcion = 'arbitro' AND fta.activo = 1
                LEFT JOIN ligas_arbitros la ON la.id = fta.liga_arbitro_id
                $join_h2
                WHERE p.torneo_id = $torneo_id
                  AND p.fecha_fixture_id IN ($ids_in)
                  AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
                  AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
                ORDER BY ff.numero_fecha ASC, (z.nombre + 0) ASC, z.nombre ASC, cl.nombre ASC, cv.nombre ASC, cat.año_nacimiento ASC
            ";
    $rch = @$conn->query($sql_h);
    $ch = [];
    if ($rch) {
        while ($row = $rch->fetch_assoc()) {
            $gk = asignacion_arbitros_grupo_key(
                $row['zona_id'],
                $row['fecha_fixture_id'],
                $row['equipo_local_id'],
                $row['equipo_visitante_id']
            );
            if (!isset($ch[$gk])) {
                $ch[$gk] = [
                    'grupo_key' => $gk,
                    'zona_nombre' => $row['zona_nombre'],
                    'numero_fecha' => $row['numero_fecha'],
                    'fecha_partido' => $row['fecha_partido'],
                    'local_nombre' => $row['local_nombre'],
                    'visitante_nombre' => $row['visitante_nombre'],
                    'club_local_id' => (int) ($row['club_local_id'] ?? 0),
                    'club_visit_id' => (int) ($row['club_visit_id'] ?? 0),
                    'arbitro_persona_id' => null,
                    'arbitro_texto' => '',
                    'arbitro_liga_id' => null,
                    'arbitro_persona_id_2' => null,
                    'arbitro_texto_2' => '',
                    'arbitro_liga_id_2' => null,
                    'observacion' => '',
                ];
            }
            $ap = isset($row['arbitro_persona_id']) && $row['arbitro_persona_id'] !== null && (int) $row['arbitro_persona_id'] > 0
                ? (int) $row['arbitro_persona_id'] : 0;
            if ($ap > 0) {
                if ($ch[$gk]['arbitro_persona_id'] === null) {
                    $ch[$gk]['arbitro_persona_id'] = $ap;
                    $lid = isset($row['arb_liga_id']) && $row['arb_liga_id'] !== null && (int) $row['arb_liga_id'] > 0
                        ? (int) $row['arb_liga_id'] : null;
                    $ch[$gk]['arbitro_liga_id'] = $lid;
                    $liga_a = trim((string) ($row['arb_liga_nombre'] ?? ''));
                    $apa = trim((string) ($row['arb_apellido'] ?? ''));
                    $nma = trim((string) ($row['arb_nombre'] ?? ''));
                    $persona_a = trim($apa . ' ' . $nma);
                    if ($persona_a !== '') {
                        $ch[$gk]['arbitro_texto'] = $liga_a !== '' ? ($liga_a . ' - ' . $persona_a) : $persona_a;
                    }
                } elseif ((int) $ch[$gk]['arbitro_persona_id'] !== $ap) {
                    $ch[$gk]['arbitro_inconsistente'] = true;
                }
            }
            if ($tiene_col_arbitro_2) {
                $ap2 = isset($row['arbitro_persona_id_2']) && $row['arbitro_persona_id_2'] !== null && (int) $row['arbitro_persona_id_2'] > 0
                    ? (int) $row['arbitro_persona_id_2'] : 0;
                if ($ap2 > 0) {
                    if ($ch[$gk]['arbitro_persona_id_2'] === null) {
                        $ch[$gk]['arbitro_persona_id_2'] = $ap2;
                        $lid2 = isset($row['arb2_liga_id']) && $row['arb2_liga_id'] !== null && (int) $row['arb2_liga_id'] > 0
                            ? (int) $row['arb2_liga_id'] : null;
                        $ch[$gk]['arbitro_liga_id_2'] = $lid2;
                        $liga2 = trim((string) ($row['arb2_liga_nombre'] ?? ''));
                        $ap2n = trim((string) ($row['arb2_apellido'] ?? ''));
                        $nm2 = trim((string) ($row['arb2_nombre'] ?? ''));
                        $persona2 = trim($ap2n . ' ' . $nm2);
                        if ($persona2 !== '') {
                            $ch[$gk]['arbitro_texto_2'] = $liga2 !== '' ? ($liga2 . ' - ' . $persona2) : $persona2;
                        }
                    } elseif ((int) $ch[$gk]['arbitro_persona_id_2'] !== $ap2) {
                        $ch[$gk]['arbitro_inconsistente'] = true;
                    }
                }
            }
        }
    }
    return array_values($ch);
}

/**
 * Completa observaciones en cruces (misma regla que historial: hasta 3 jornadas previas).
 *
 * @param list<array<string, mixed>> $cruces
 * @return list<array<string, mixed>>
 */
function asignacion_arbitros_cruces_con_observaciones(mysqli $conn, int $torneo_id, array $cruces, bool $tiene_col_arbitro_2): array
{
    $nums = [];
    foreach ($cruces as $c) {
        $n = (int) ($c['numero_fecha'] ?? 0);
        if ($n > 0) {
            $nums[$n] = true;
        }
    }
    $cache = [];
    foreach (array_keys($nums) as $n) {
        $cache[$n] = asignacion_arbitros_hist_rows_obs_para_numero($conn, $torneo_id, $n, $tiene_col_arbitro_2);
    }
    foreach ($cruces as &$row) {
        $n = (int) ($row['numero_fecha'] ?? 0);
        $hist_rows_historial_obs = $cache[$n] ?? [];
        $oh1 = asignacion_arbitros_observacion_dirigio(
            (int) ($row['club_local_id'] ?? 0),
            (int) ($row['club_visit_id'] ?? 0),
            (int) ($row['arbitro_persona_id'] ?? 0),
            $hist_rows_historial_obs
        );
        $oh2 = '';
        if ($tiene_col_arbitro_2) {
            $oh2 = asignacion_arbitros_observacion_dirigio(
                (int) ($row['club_local_id'] ?? 0),
                (int) ($row['club_visit_id'] ?? 0),
                (int) ($row['arbitro_persona_id_2'] ?? 0),
                $hist_rows_historial_obs
            );
        }
        $row['observacion'] = implode("\n", array_filter([trim($oh1), trim($oh2)]));
    }
    unset($row);
    return $cruces;
}

/** Liga (texto antes de " - ") desde el campo mostrado del árbitro; vacío si no hay. */
function asignacion_arbitros_export_liga_desde_texto_arbitro(string $texto): string
{
    $texto = trim($texto);
    if ($texto === '') {
        return '';
    }
    $pos = strpos($texto, ' - ');
    if ($pos !== false) {
        return trim(substr($texto, 0, $pos));
    }
    return '';
}

/** Apellido y nombre sin prefijo de liga. */
function asignacion_arbitros_export_nombre_arbitro_sin_liga(string $texto): string
{
    $texto = trim($texto);
    if ($texto === '') {
        return '';
    }
    $pos = strpos($texto, ' - ');
    if ($pos !== false) {
        return trim(substr($texto, $pos + 3));
    }
    return $texto;
}

function asignacion_arbitros_colores_division_fondo_map(): array
{
    return fadi_division_colores_fondo_map();
}

function asignacion_arbitros_division_letra_para_color(string $zona_nombre): ?string
{
    return fadi_division_letra_para_color($zona_nombre);
}

function asignacion_arbitros_html_style_attr_div_td(string $zona_nombre): string
{
    return fadi_division_style_attr_td($zona_nombre);
}

/**
 * @param list<array<string, mixed>> $cruces_ex
 * @param list<string> $lista_vals valores jornada (num|dia)
 * @param list<array{value: string, label: string}> $opciones_listar_fechas
 * @return string contenido binario del .xlsx
 */
function asignacion_arbitros_export_xlsx_divisional(
    array $cruces_ex,
    array $lista_vals,
    array $opciones_listar_fechas,
    bool $tiene_col_arbitro_2
): string {
    $map_val_label = [];
    foreach ($opciones_listar_fechas as $o) {
        $map_val_label[(string) $o['value']] = (string) ($o['label'] ?? '');
    }
    $labels_fecha = [];
    foreach ($lista_vals as $v) {
        $v = (string) $v;
        if ($v !== '' && isset($map_val_label[$v]) && $map_val_label[$v] !== '') {
            $labels_fecha[] = $map_val_label[$v];
        }
    }
    $fecha_titulo = 'FECHA: ' . ($labels_fecha !== [] ? implode(' | ', $labels_fecha) : '—');

    $ordered_divs = [];
    $by_div = [];
    foreach ($cruces_ex as $ph) {
        $div = trim((string) ($ph['zona_nombre'] ?? '')) ?: '—';
        if (!isset($by_div[$div])) {
            $ordered_divs[] = $div;
            $by_div[$div] = [];
        }
        $by_div[$div][] = $ph;
    }

    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_readable($autoload)) {
        throw new RuntimeException('Falta PhpSpreadsheet. En la carpeta del proyecto ejecutá: composer install');
    }
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Activá la extensión PHP zip (extension=zip en php.ini) para generar archivos .xlsx.');
    }
    require_once $autoload;

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Designaciones');
    $pageSetup = $sheet->getPageSetup();
    $pageSetup->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
    $pageSetup->setScale(null);
    $pageSetup->setFitToPage(true);
    $pageSetup->setFitToWidth(1);
    $pageSetup->setFitToHeight(0);
    $pageSetup->setHorizontalCentered(true);
    $margins = $sheet->getPageMargins();
    $margins->setLeft(0.2);
    $margins->setRight(0.2);
    $margins->setTop(0.25);
    $margins->setBottom(0.25);
    $margins->setHeader(0.15);
    $margins->setFooter(0.15);

    $row = 1;
    $sheet->mergeCells('A1:F1');
    $sheet->setCellValue('A1', $fecha_titulo);
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
    $sheet->getStyle('A1')->getAlignment()
        ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
        ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

    $row = 2;
    $center = \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER;
    $fondo_por_letra = asignacion_arbitros_colores_division_fondo_map();
    $fondo_division_default = 'E0E0E0';

    foreach ($ordered_divs as $divIndex => $div) {
        if ($divIndex === 4 && $row > 3) {
            $sheet->setBreak('A' . ($row - 1), \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::BREAK_ROW);
        }
        $rangoTituloDiv = 'A' . $row . ':F' . $row;
        $sheet->mergeCells($rangoTituloDiv);
        $sheet->setCellValue('A' . $row, 'FADI DIVISIONAL: ' . $div);
        $letra_key = asignacion_arbitros_division_letra_para_color((string) $div);
        $rgb_fondo = $letra_key !== null ? $fondo_por_letra[$letra_key] : $fondo_division_default;
        $estiloTituloDiv = $sheet->getStyle($rangoTituloDiv);
        $estiloTituloDiv->getFont()->setBold(true)->setSize(14);
        if ($letra_key !== null) {
            $estiloTituloDiv->getFont()->getColor()->setRGB('FFFFFF');
        }
        $estiloTituloDiv->getAlignment()
            ->setHorizontal($center)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        $estiloTituloDiv->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB($rgb_fondo);
        $row++;

        $filaInicioGrilla = $row;
        $sheet->setCellValue('A' . $row, 'LOCAL');
        $sheet->setCellValue('B' . $row, '');
        $sheet->setCellValue('C' . $row, 'VISITANTE');
        $sheet->setCellValue('D' . $row, 'LIGA');
        $sheet->setCellValue('E' . $row, 'ARBITRO 1º');
        $sheet->setCellValue('F' . $row, 'ARBITRO 2º');
        $sheet->getStyle('A' . $row . ':F' . $row)->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle('A' . $row . ':F' . $row)->getAlignment()->setHorizontal($center);
        $row++;

        foreach ($by_div[$div] as $ph) {
            $t1 = trim((string) ($ph['arbitro_texto'] ?? ''));
            $t2 = trim((string) ($ph['arbitro_texto_2'] ?? ''));
            $liga = asignacion_arbitros_export_liga_desde_texto_arbitro($t1);
            if ($liga === '') {
                $liga = asignacion_arbitros_export_liga_desde_texto_arbitro($t2);
            }
            $a1 = asignacion_arbitros_export_nombre_arbitro_sin_liga($t1);
            $a2 = $tiene_col_arbitro_2 ? asignacion_arbitros_export_nombre_arbitro_sin_liga($t2) : '';

            $sheet->setCellValue('A' . $row, (string) ($ph['local_nombre'] ?? ''));
            $sheet->setCellValue('B' . $row, '');
            $sheet->setCellValue('C' . $row, (string) ($ph['visitante_nombre'] ?? ''));
            $sheet->setCellValue('D' . $row, $liga);
            $sheet->setCellValue('E' . $row, $a1);
            $sheet->setCellValue('F' . $row, $a2);
            $sheet->getStyle('A' . $row . ':F' . $row)->getFont()->setSize(12);
            $row++;
        }
        $filaFinGrilla = $row - 1;
        if ($filaFinGrilla >= $filaInicioGrilla) {
            $rangoGrilla = 'A' . $filaInicioGrilla . ':F' . $filaFinGrilla;
            $sheet->getStyle($rangoGrilla)->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => '000000'],
                    ],
                ],
            ]);
        }
        $row++;
    }

    $anchoLocalVisit = 24;
    $anchoLigaChars = 8;
    $sheet->getColumnDimension('A')->setWidth($anchoLocalVisit);
    $sheet->getColumnDimension('B')->setWidth(2);
    $sheet->getColumnDimension('C')->setWidth($anchoLocalVisit);
    $sheet->getColumnDimension('D')->setWidth($anchoLigaChars);
    $sheet->getColumnDimension('E')->setWidth($anchoLocalVisit);
    $sheet->getColumnDimension('F')->setWidth($anchoLocalVisit);
    $sheet->getRowDimension(1)->setRowHeight(24);

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $tmp = @tempnam(sys_get_temp_dir(), 'fadi_asig_xlsx_');
    if ($tmp === false) {
        $spreadsheet->disconnectWorksheets();
        throw new RuntimeException('No se pudo crear archivo temporal para el Excel.');
    }
    $bin = '';
    try {
        $writer->save($tmp);
        $read = file_get_contents($tmp);
        $bin = ($read !== false) ? $read : '';
    } finally {
        @unlink($tmp);
    }
    $spreadsheet->disconnectWorksheets();
    unset($spreadsheet, $writer, $sheet);
    if ($bin === '' || strlen($bin) < 64) {
        throw new RuntimeException('No se generó un archivo Excel válido.');
    }

    return $bin;
}

/**
 * Aviso si el árbitro asignado dirigió a alguno de los dos clubes en esas jornadas previas (solo datos en $hist_rows).
 */
function asignacion_arbitros_observacion_dirigio(int $club_local_id, int $club_visit_id, int $arbitro_persona_id, array $hist_rows): string
{
    if ($arbitro_persona_id <= 0 || ($club_local_id <= 0 && $club_visit_id <= 0)) {
        return '';
    }
    $parts = [];
    $seen = [];
    foreach ($hist_rows as $hr) {
        if ((int) $hr['arbitro_persona_id'] !== $arbitro_persona_id) {
            continue;
        }
        $n = (int) $hr['numero_fecha'];
        $pairs = [
            [(int) $hr['local_cid'], (string) ($hr['local_nom'] ?? '')],
            [(int) $hr['visit_cid'], (string) ($hr['visit_nom'] ?? '')],
        ];
        foreach ($pairs as $pair) {
            $cid = $pair[0];
            $nom = trim($pair[1]);
            if ($nom === '') {
                continue;
            }
            if ($cid === $club_local_id || $cid === $club_visit_id) {
                $dedupe = $cid . ':' . $n;
                if (isset($seen[$dedupe])) {
                    continue;
                }
                $seen[$dedupe] = true;
                $parts[] = 'Dirigió (' . $nom . ') — Fecha ' . $n;
            }
        }
    }
    return implode("\n", $parts);
}

/**
 * Todas las jornadas del torneo (para selector de administrador al asignar).
 *
 * @return array<int, array{numero_fecha: int, dia: string|null, value: string, label: string}>
 */
function asignacion_arbitros_opciones_todas_jornadas(mysqli $conn, int $torneo_id): array
{
    $torneo_id = (int) $torneo_id;
    $out = [];
    if ($torneo_id < 1) {
        return $out;
    }
    $seen = [];
    $r = $conn->query("SELECT DISTINCT ff.numero_fecha, DATE(ff.fecha_partido) AS dia
        FROM fechas_fixture ff
        WHERE ff.torneo_id = $torneo_id
        ORDER BY ff.numero_fecha ASC, dia ASC");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $dia = $row['dia'] !== null ? (string) $row['dia'] : null;
            $num = (int) $row['numero_fecha'];
            $k = $num . '|' . ($dia ?? '');
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $label_d = $dia !== null && $dia !== '' ? asignacion_arbitros_formato_fecha_dmY($dia) : '';
            $label = 'Jornada ' . $num . ($label_d !== '' ? ' — ' . $label_d : ' (sin día en calendario)');
            $out[] = [
                'numero_fecha' => $num,
                'dia' => $dia,
                'value' => $num . '|' . ($dia ?? ''),
                'label' => $label,
            ];
        }
    }
    return $out;
}

/**
 * Valores enviados como lista_jornada[] (varias) o lista_jornada (una sola).
 *
 * @return list<string>
 */
function asignacion_arbitros_normalizar_lista_jornada_post($lista_jornada_post): array
{
    if ($lista_jornada_post === null) {
        return [];
    }
    if (is_array($lista_jornada_post)) {
        $out = [];
        foreach ($lista_jornada_post as $vj) {
            $vj = trim((string) $vj);
            if ($vj !== '') {
                $out[] = $vj;
            }
        }

        return $out;
    }
    $s = trim((string) $lista_jornada_post);

    return $s === '' ? [] : [$s];
}

$fecha_fixture_ids = [];
$modo_fecha_txt = '';
if ($torneo_id > 0) {
    [$fecha_fixture_ids, $modo_fecha_txt] = asignacion_arbitros_fechas_activas($db->getConnection(), $torneo_id, $hoy_esc);
}

$es_admin_assign = esAdmin();
$opciones_asig_admin = [];
if ($es_admin_assign && $torneo_id > 0) {
    $opciones_asig_admin = asignacion_arbitros_opciones_todas_jornadas($db->getConnection(), $torneo_id);
}

$asig_input = '';
if ($es_admin_assign) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asig_jornada'])) {
        $asig_input = (string) $_POST['asig_jornada'];
    } elseif (isset($_GET['asig'])) {
        $asig_input = (string) $_GET['asig'];
    }
}

$fecha_fixture_ids_asignacion = $fecha_fixture_ids;
$asig_seleccion = '';
if ($es_admin_assign && $asig_input !== '' && $torneo_id > 0) {
    foreach ($opciones_asig_admin as $o_as) {
        if ($o_as['value'] !== $asig_input) {
            continue;
        }
        $ids_man = asignacion_arbitros_ids_historial($db->getConnection(), $torneo_id, $asig_input);
        if (!empty($ids_man)) {
            $fecha_fixture_ids_asignacion = $ids_man;
            $asig_seleccion = $asig_input;
        }
        break;
    }
}

$opciones_historicas = [];
if ($torneo_id > 0) {
    $opciones_historicas = asignacion_arbitros_opciones_historicas(
        $db->getConnection(),
        $torneo_id,
        $fecha_fixture_ids_asignacion,
        $hoy_esc
    );
}

$opciones_listar_fechas = [];
if ($torneo_id > 0) {
    $opciones_listar_fechas = asignacion_arbitros_opciones_todas_jornadas($db->getConnection(), $torneo_id);
}

/** Al guardar una asignación solo se modifica esa jornada: se libera al árbitro de otros cruces de la misma fecha(s) fixture en pantalla, sin tocar fechas anteriores. El mapa del desplegable usa el mismo alcance. */
$sql_ag_filter = '';
if (!empty($fecha_fixture_ids_asignacion)) {
    $sql_ag_filter = ' AND fecha_fixture_id IN (' . implode(',', array_map('intval', $fecha_fixture_ids_asignacion)) . ')';
}

$arbitros = [];
if ($torneo_id > 0) {
    $sel = "SELECT f.persona_id, p.apellido, p.nombre, l.nombre AS liga_nombre
        FROM fichajes_torneo f
        INNER JOIN personas p ON p.id = f.persona_id
        LEFT JOIN ligas_arbitros l ON l.id = f.liga_arbitro_id
        WHERE f.torneo_id = $torneo_id AND f.funcion = 'arbitro' AND f.activo = 1
        ORDER BY (l.id IS NULL OR TRIM(COALESCE(l.nombre, '')) = '') ASC,
            COALESCE(l.nombre, '') ASC, p.apellido ASC, p.nombre ASC";
    $ra = @$db->query($sel);
    if ($ra) {
        while ($row = $ra->fetch_assoc()) {
            $arbitros[] = $row;
        }
    }
}

/** persona_id => grupo_key ocupado en la misma fecha/jornada que se está cargando ($fecha_fixture_ids_asignacion); dos árbitros pueden compartir cruce */
$asignaciones_grupo = [];
if ($tiene_col_arbitro && $torneo_id > 0) {
    $sel_ag = 'SELECT zona_id, fecha_fixture_id, equipo_local_id, equipo_visitante_id, arbitro_persona_id';
    if ($tiene_col_arbitro_2) {
        $sel_ag .= ', arbitro_persona_id_2';
    }
    $sel_ag .= " FROM partidos WHERE torneo_id = $torneo_id AND (arbitro_persona_id IS NOT NULL";
    if ($tiene_col_arbitro_2) {
        $sel_ag .= ' OR arbitro_persona_id_2 IS NOT NULL';
    }
    $sel_ag .= ')' . $sql_ag_filter;
    $rq = $db->query($sel_ag);
    if ($rq) {
        while ($row = $rq->fetch_assoc()) {
            $gk = asignacion_arbitros_grupo_key(
                $row['zona_id'],
                $row['fecha_fixture_id'],
                $row['equipo_local_id'],
                $row['equipo_visitante_id']
            );
            $apid = (int) $row['arbitro_persona_id'];
            if ($apid > 0) {
                $asignaciones_grupo[$apid] = $gk;
            }
            if ($tiene_col_arbitro_2) {
                $apid2 = (int) ($row['arbitro_persona_id_2'] ?? 0);
                if ($apid2 > 0) {
                    $asignaciones_grupo[$apid2] = $gk;
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar_arbitro']) && $tiene_col_arbitro && $torneo_id > 0 && !empty($fecha_fixture_ids_asignacion)) {
    $torneo_post = (int) ($_POST['torneo_id'] ?? 0);
    if ($torneo_post !== $torneo_id) {
        $mensaje = 'Torneo no coincide con la sesión.';
        $tipo_mensaje = 'danger';
    } else {
        $zona_post = (int) ($_POST['zona_id'] ?? 0);
        $ff_post = (int) ($_POST['fecha_fixture_id'] ?? 0);
        $el_post = (int) ($_POST['equipo_local_id'] ?? 0);
        $ev_post = (int) ($_POST['equipo_visitante_id'] ?? 0);
        $p1 = isset($_POST['arbitro_persona_id']) ? (int) $_POST['arbitro_persona_id'] : 0;
        $p2 = ($tiene_col_arbitro_2 && isset($_POST['arbitro_persona_id_2'])) ? (int) $_POST['arbitro_persona_id_2'] : 0;

        $ids_in = implode(',', array_map('intval', $fecha_fixture_ids_asignacion));
        $ff_ok = in_array($ff_post, array_map('intval', $fecha_fixture_ids_asignacion), true);
        $sql_check = "SELECT COUNT(*) AS c FROM partidos WHERE torneo_id = $torneo_id
            AND zona_id = $zona_post AND fecha_fixture_id = $ff_post
            AND equipo_local_id = $el_post AND equipo_visitante_id = $ev_post
            AND fecha_fixture_id IN ($ids_in)";
        $rc = $db->query($sql_check);
        $cnt = ($rc && $rowc = $rc->fetch_assoc()) ? (int) $rowc['c'] : 0;

        if (!$ff_ok || $cnt < 1) {
            $mensaje = 'Cruce no válido para esta fecha o torneo.';
            $tipo_mensaje = 'danger';
        } elseif ($tiene_col_arbitro_2 && $p1 > 0 && $p1 === $p2) {
            $mensaje = 'No podés asignar al mismo árbitro como 1.º y 2.º en el mismo partido.';
            $tipo_mensaje = 'danger';
        } else {
            $slots_ok = true;
            foreach ([$p1, $p2] as $px) {
                if ($px <= 0) {
                    continue;
                }
                $found = false;
                foreach ($arbitros as $ar) {
                    if ((int) $ar['persona_id'] === $px) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    $slots_ok = false;
                    break;
                }
            }
            if (!$slots_ok) {
                $mensaje = 'Algún árbitro elegido no pertenece a este torneo.';
                $tipo_mensaje = 'danger';
            } else {
                $bloqueo_recusa = false;
                $tid_et = (int) $torneo_id;
                $el_b = (int) $el_post;
                $ev_b = (int) $ev_post;
                $stmt_et = $db->prepare('SELECT DISTINCT club_id FROM equipos_torneo WHERE torneo_id = ? AND id IN (?,?)');
                $stmt_et->bind_param('iii', $tid_et, $el_b, $ev_b);
                $stmt_et->execute();
                $res_et = $stmt_et->get_result();
                $club_ids_rec = [];
                if ($res_et) {
                    while ($row_et = $res_et->fetch_assoc()) {
                        $cid_r = (int) ($row_et['club_id'] ?? 0);
                        if ($cid_r > 0) {
                            $club_ids_rec[] = $cid_r;
                        }
                    }
                }
                $stmt_et->close();

                if ($tiene_tabla_recusas && $club_ids_rec !== []) {
                    foreach (array_unique(array_filter([$p1, $p2])) as $pe) {
                        if ($pe <= 0) {
                            continue;
                        }
                        $in_c = implode(',', array_map('intval', $club_ids_rec));
                        $rb = $db->query("SELECT c.nombre FROM club_recusas_arbitro r
                            INNER JOIN clubes c ON c.id = r.club_id
                            WHERE r.torneo_id = " . (int) $torneo_id . " AND r.activo = 1 AND r.persona_id = " . (int) $pe . "
                            AND r.club_id IN ($in_c)
                            ORDER BY c.nombre");
                        $nombres_recusa = [];
                        if ($rb) {
                            while ($rw = $rb->fetch_assoc()) {
                                $nombres_recusa[] = (string) ($rw['nombre'] ?? '');
                            }
                        }
                        $nombres_recusa = array_values(array_unique(array_filter($nombres_recusa)));
                        if ($nombres_recusa !== []) {
                            $lista_esc = array_map(static function ($n) {
                                return '«' . htmlspecialchars($n, ENT_QUOTES, 'UTF-8') . '»';
                            }, $nombres_recusa);
                            $clubs_txt = implode(', ', $lista_esc);
                            if (count($nombres_recusa) === 1) {
                                $mensaje = 'No se puede asignar: el club ' . $clubs_txt . ' tiene una recusa activa contra uno de los árbitros. Gestioná la recusa en Recusar árbitros.';
                            } else {
                                $mensaje = 'No se puede asignar: los clubes ' . $clubs_txt . ' tienen recusa activa contra uno de los árbitros. Gestioná la recusa en Recusar árbitros.';
                            }
                            $tipo_mensaje = 'danger';
                            $bloqueo_recusa = true;
                            $sa_rec = isset($_POST['scroll_anchor']) ? preg_replace('/[^a-zA-Z0-9\-_]/', '', (string) $_POST['scroll_anchor']) : '';
                            if ($sa_rec !== '' && preg_match('/^cruce-[0-9\-]+$/', $sa_rec)) {
                                $recusa_observacion_por_fila[$sa_rec] = $nombres_recusa;
                            }
                            break;
                        }
                    }
                }
                if (!$bloqueo_recusa) {
                    $gk_post = asignacion_arbitros_grupo_key($zona_post, $ff_post, $el_post, $ev_post);
                    $fecha_clear_sql = ' AND fecha_fixture_id IN (' . implode(',', array_map('intval', $fecha_fixture_ids_asignacion)) . ')';
                    foreach (array_unique(array_filter([$p1, $p2])) as $px) {
                        if ($px <= 0) {
                            continue;
                        }
                        $db->query('UPDATE partidos SET arbitro_persona_id = NULL WHERE torneo_id = ' . (int) $torneo_id
                            . ' AND arbitro_persona_id = ' . (int) $px . $fecha_clear_sql);
                        if ($tiene_col_arbitro_2) {
                            $db->query('UPDATE partidos SET arbitro_persona_id_2 = NULL WHERE torneo_id = ' . (int) $torneo_id
                                . ' AND arbitro_persona_id_2 = ' . (int) $px . $fecha_clear_sql);
                        }
                    }
                    $v1 = $p1 > 0 ? (string) (int) $p1 : 'NULL';
                    if ($tiene_col_arbitro_2) {
                        $v2 = $p2 > 0 ? (string) (int) $p2 : 'NULL';
                        $db->query("UPDATE partidos SET arbitro_persona_id = $v1, arbitro_persona_id_2 = $v2
                            WHERE torneo_id = " . (int) $torneo_id . " AND zona_id = " . (int) $zona_post
                            . " AND fecha_fixture_id = " . (int) $ff_post
                            . " AND equipo_local_id = " . (int) $el_post
                            . " AND equipo_visitante_id = " . (int) $ev_post);
                        $det = 'Árbitros persona_id=' . $v1 . ' y ' . $v2;
                    } else {
                        if ($p1 > 0) {
                            $db->query('UPDATE partidos SET arbitro_persona_id = ' . (int) $p1 . '
                                WHERE torneo_id = ' . (int) $torneo_id . ' AND zona_id = ' . (int) $zona_post
                                . ' AND fecha_fixture_id = ' . (int) $ff_post
                                . ' AND equipo_local_id = ' . (int) $el_post
                                . ' AND equipo_visitante_id = ' . (int) $ev_post);
                            $det = 'Árbitro persona_id=' . (int) $p1;
                        } else {
                            $db->query('UPDATE partidos SET arbitro_persona_id = NULL
                                WHERE torneo_id = ' . (int) $torneo_id . ' AND zona_id = ' . (int) $zona_post
                                . ' AND fecha_fixture_id = ' . (int) $ff_post
                                . ' AND equipo_local_id = ' . (int) $el_post
                                . ' AND equipo_visitante_id = ' . (int) $ev_post);
                            $det = 'Árbitro 1 desasignado';
                        }
                    }
                    auditLog('modificacion', 'partidos', "Cruce z=$zona_post ff=$ff_post L=$el_post V=$ev_post", $det . ' (todas las categorías)');
                    $frag = '';
                    $sa = isset($_POST['scroll_anchor']) ? (string) $_POST['scroll_anchor'] : '';
                    if ($sa !== '' && preg_match('/^cruce-[0-9\-]+$/', $sa)) {
                        $frag = '#' . rawurlencode($sa);
                    }
                    $q_asig = '';
                    if ($es_admin_assign) {
                        $aj_r = isset($_POST['asig_jornada']) ? (string) $_POST['asig_jornada'] : '';
                        if ($aj_r !== '') {
                            $q_asig = '&asig=' . rawurlencode($aj_r);
                        }
                    }
                    header('Location: asignacion_arbitros.php?torneo_id=' . $torneo_id . '&ok=1' . $q_asig . $frag);
                    exit;
                }
            }
        }
    }
}

if (isset($_GET['ok'])) {
    $mensaje = 'Asignación actualizada.';
    $tipo_mensaje = 'success';
}

$asig_recusas_json = '{}';
if ($tab === 'asignar' && $tiene_tabla_recusas && $torneo_id > 0) {
    $map_rec = [];
    $qr = $db->query('SELECT r.persona_id, r.club_id, c.nombre FROM club_recusas_arbitro r
        INNER JOIN clubes c ON c.id = r.club_id
        WHERE r.torneo_id = ' . (int) $torneo_id . ' AND r.activo = 1
        ORDER BY c.nombre');
    if ($qr) {
        while ($row = $qr->fetch_assoc()) {
            $pid = (int) ($row['persona_id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            if (!isset($map_rec[$pid])) {
                $map_rec[$pid] = [];
            }
            $map_rec[$pid][] = [
                'id' => (int) ($row['club_id'] ?? 0),
                'nombre' => (string) ($row['nombre'] ?? ''),
            ];
        }
    }
    $asig_recusas_json = json_encode($map_rec, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
    if ($asig_recusas_json === false) {
        $asig_recusas_json = '{}';
    }
}

/** Cruces agrupados (un renglón por club vs club, árbitro común a todas las categorías). */
$cruces = [];
if ($tiene_col_arbitro && $torneo_id > 0 && !empty($fecha_fixture_ids_asignacion)) {
    $ids_in = implode(',', array_map('intval', $fecha_fixture_ids_asignacion));
    $sel_arb2 = $tiene_col_arbitro_2 ? ', p.arbitro_persona_id_2' : '';
    $sql = "
        SELECT p.id AS partido_id, p.arbitro_persona_id $sel_arb2,
               p.zona_id, p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id,
               z.nombre AS zona_nombre,
               ff.numero_fecha, ff.fecha_partido,
               cl.id AS club_local_id, cv.id AS club_visit_id,
               cl.nombre AS local_nombre, cv.nombre AS visitante_nombre
        FROM partidos p
        INNER JOIN zonas_torneo z ON z.id = p.zona_id
        INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
        INNER JOIN categorias cat ON cat.id = p.categoria_id
        INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
        INNER JOIN clubes cl ON cl.id = el.club_id
        INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
        INNER JOIN clubes cv ON cv.id = ev.club_id
        WHERE p.torneo_id = $torneo_id
          AND p.fecha_fixture_id IN ($ids_in)
          AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
          AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
        ORDER BY (z.nombre + 0) ASC, z.nombre ASC, ff.numero_fecha ASC, cl.nombre ASC, cv.nombre ASC, cat.año_nacimiento ASC
    ";
    $rp2 = @$db->query($sql);
    if ($rp2) {
        while ($row = $rp2->fetch_assoc()) {
            $gk = asignacion_arbitros_grupo_key(
                $row['zona_id'],
                $row['fecha_fixture_id'],
                $row['equipo_local_id'],
                $row['equipo_visitante_id']
            );
            if (!isset($cruces[$gk])) {
                $cruces[$gk] = [
                    'grupo_key' => $gk,
                    'zona_id' => (int) $row['zona_id'],
                    'fecha_fixture_id' => (int) $row['fecha_fixture_id'],
                    'equipo_local_id' => (int) $row['equipo_local_id'],
                    'equipo_visitante_id' => (int) $row['equipo_visitante_id'],
                    'zona_nombre' => $row['zona_nombre'],
                    'numero_fecha' => $row['numero_fecha'],
                    'fecha_partido' => $row['fecha_partido'],
                    'local_nombre' => $row['local_nombre'],
                    'visitante_nombre' => $row['visitante_nombre'],
                    'club_local_id' => (int) $row['club_local_id'],
                    'club_visit_id' => (int) $row['club_visit_id'],
                    'arbitro_persona_id' => null,
                    'arbitro_persona_id_2' => null,
                ];
            }
            $ap = isset($row['arbitro_persona_id']) && $row['arbitro_persona_id'] !== null && (int) $row['arbitro_persona_id'] > 0
                ? (int) $row['arbitro_persona_id'] : 0;
            if ($ap > 0) {
                if ($cruces[$gk]['arbitro_persona_id'] === null) {
                    $cruces[$gk]['arbitro_persona_id'] = $ap;
                } elseif ((int) $cruces[$gk]['arbitro_persona_id'] !== $ap) {
                    $cruces[$gk]['arbitro_inconsistente'] = true;
                }
            }
            if ($tiene_col_arbitro_2) {
                $ap2 = isset($row['arbitro_persona_id_2']) && $row['arbitro_persona_id_2'] !== null && (int) $row['arbitro_persona_id_2'] > 0
                    ? (int) $row['arbitro_persona_id_2'] : 0;
                if ($ap2 > 0) {
                    if ($cruces[$gk]['arbitro_persona_id_2'] === null) {
                        $cruces[$gk]['arbitro_persona_id_2'] = $ap2;
                    } elseif ((int) $cruces[$gk]['arbitro_persona_id_2'] !== $ap2) {
                        $cruces[$gk]['arbitro_inconsistente'] = true;
                    }
                }
            }
        }
    }
}

$partidos = array_values($cruces);

$hist_rows_obs = [];
if ($tiene_col_arbitro && $torneo_id > 0 && !empty($fecha_fixture_ids_asignacion)) {
    $prev_nums_obs = asignacion_arbitros_numeros_previos($db->getConnection(), $torneo_id, $fecha_fixture_ids_asignacion);
    $prev_ff_obs = asignacion_arbitros_prev_ff_ids($db->getConnection(), $torneo_id, $prev_nums_obs);
    if (!empty($prev_ff_obs)) {
        $ids_in_prev_obs = implode(',', array_map('intval', $prev_ff_obs));
        $sql_obs = "
            SELECT p.arbitro_persona_id, ff.numero_fecha,
                   el.club_id AS local_cid, cl.nombre AS local_nom,
                   ev.club_id AS visit_cid, cv.nombre AS visit_nom
            FROM partidos p
            INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
            INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
            INNER JOIN clubes cl ON cl.id = el.club_id
            INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
            INNER JOIN clubes cv ON cv.id = ev.club_id
            WHERE p.torneo_id = $torneo_id
              AND p.fecha_fixture_id IN ($ids_in_prev_obs)
              AND p.arbitro_persona_id IS NOT NULL
              AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
              AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
        ";
        if ($tiene_col_arbitro_2) {
            $sql_obs .= "
            UNION ALL
            SELECT p.arbitro_persona_id_2 AS arbitro_persona_id, ff.numero_fecha,
                   el.club_id AS local_cid, cl.nombre AS local_nom,
                   ev.club_id AS visit_cid, cv.nombre AS visit_nom
            FROM partidos p
            INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
            INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
            INNER JOIN clubes cl ON cl.id = el.club_id
            INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
            INNER JOIN clubes cv ON cv.id = ev.club_id
            WHERE p.torneo_id = $torneo_id
              AND p.fecha_fixture_id IN ($ids_in_prev_obs)
              AND p.arbitro_persona_id_2 IS NOT NULL
              AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
              AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
        ";
        }
        $qobs = @$db->query($sql_obs);
        if ($qobs) {
            while ($row = $qobs->fetch_assoc()) {
                if ((int) ($row['arbitro_persona_id'] ?? 0) > 0) {
                    $hist_rows_obs[] = $row;
                }
            }
        }
    }
}

foreach ($partidos as &$p_obs) {
    $o1 = asignacion_arbitros_observacion_dirigio(
        (int) ($p_obs['club_local_id'] ?? 0),
        (int) ($p_obs['club_visit_id'] ?? 0),
        (int) ($p_obs['arbitro_persona_id'] ?? 0),
        $hist_rows_obs
    );
    $o2 = '';
    if ($tiene_col_arbitro_2) {
        $o2 = asignacion_arbitros_observacion_dirigio(
            (int) ($p_obs['club_local_id'] ?? 0),
            (int) ($p_obs['club_visit_id'] ?? 0),
            (int) ($p_obs['arbitro_persona_id_2'] ?? 0),
            $hist_rows_obs
        );
    }
    $parts_obs = array_filter([trim($o1), trim($o2)]);
    $p_obs['observacion'] = implode("\n", $parts_obs);
}
unset($p_obs);

$cruces_historial = [];
$cruces_listar = [];
$listar_jornadas_post = [];
$hist_seleccion = isset($_GET['hist']) ? (string) $_GET['hist'] : '';
$hist_liga_filtro = ($tab === 'historial' && isset($_GET['hist_liga'])) ? (int) $_GET['hist_liga'] : 0;
$listar_liga_filtro = ($tab === 'listar' && isset($_POST['listar_liga'])) ? (int) $_POST['listar_liga'] : 0;
$ligas_filtro_historial = [];
if (($tab === 'historial' || $tab === 'listar') && $torneo_id > 0) {
    $rLf = @$db->query(
        "SELECT DISTINCT l.id, l.nombre FROM ligas_arbitros l
        INNER JOIN fichajes_torneo f ON f.liga_arbitro_id = l.id
        WHERE f.torneo_id = " . (int) $torneo_id . " AND f.funcion = 'arbitro' AND f.activo = 1
        ORDER BY l.nombre ASC"
    );
    if ($rLf) {
        while ($lr = $rLf->fetch_assoc()) {
            $ligas_filtro_historial[] = $lr;
        }
    }
    if ($hist_liga_filtro > 0) {
        $liga_ok = false;
        foreach ($ligas_filtro_historial as $lf) {
            if ((int) $lf['id'] === $hist_liga_filtro) {
                $liga_ok = true;
                break;
            }
        }
        if (!$liga_ok) {
            $hist_liga_filtro = 0;
        }
    }
    if ($listar_liga_filtro > 0) {
        $liga_ok_l = false;
        foreach ($ligas_filtro_historial as $lf) {
            if ((int) $lf['id'] === $listar_liga_filtro) {
                $liga_ok_l = true;
                break;
            }
        }
        if (!$liga_ok_l) {
            $listar_liga_filtro = 0;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_listar_excel']) && (string) $_POST['export_listar_excel'] === '1'
    && $torneo_id > 0 && $tiene_col_arbitro && $opciones_listar_fechas !== []) {
    $allowed_listar = [];
    foreach ($opciones_listar_fechas as $o_as) {
        $allowed_listar[(string) $o_as['value']] = true;
    }
    $lista_j = asignacion_arbitros_normalizar_lista_jornada_post($_POST['lista_jornada'] ?? null);
    $lista_vals = [];
    foreach ($lista_j as $vj) {
        $vj = (string) $vj;
        if ($vj !== '' && isset($allowed_listar[$vj])) {
            $lista_vals[$vj] = true;
        }
    }
    $lista_vals = array_keys($lista_vals);
    $liga_ex = isset($_POST['listar_liga']) ? (int) $_POST['listar_liga'] : 0;
    if ($liga_ex > 0) {
        $ok_l = false;
        foreach ($ligas_filtro_historial as $lf) {
            if ((int) $lf['id'] === $liga_ex) {
                $ok_l = true;
                break;
            }
        }
        if (!$ok_l) {
            $liga_ex = 0;
        }
    }
    if ($lista_vals === []) {
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Seleccioná al menos una jornada.';
        exit;
    }
    $ff_merge = [];
    foreach ($lista_vals as $hv) {
        foreach (asignacion_arbitros_ids_historial($db->getConnection(), $torneo_id, $hv) as $fid) {
            $ff_merge[(int) $fid] = true;
        }
    }
    $ff_all = array_keys($ff_merge);
    $cruces_ex = asignacion_arbitros_cruces_desde_ff_ids($db->getConnection(), $torneo_id, $ff_all, $tiene_col_arbitro_2);
    if ($liga_ex > 0) {
        $cruces_ex = array_values(array_filter(
            $cruces_ex,
            static function ($row) use ($liga_ex) {
                $a = isset($row['arbitro_liga_id']) ? (int) $row['arbitro_liga_id'] : 0;
                $b = isset($row['arbitro_liga_id_2']) ? (int) $row['arbitro_liga_id_2'] : 0;

                return $a === $liga_ex || $b === $liga_ex;
            }
        ));
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $prev_reporting = error_reporting();
    $prev_display_errors = ini_get('display_errors');
    error_reporting($prev_reporting & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    @ini_set('display_errors', '0');
    try {
        $xlsx_bin = asignacion_arbitros_export_xlsx_divisional($cruces_ex, $lista_vals, $opciones_listar_fechas, $tiene_col_arbitro_2);
    } catch (Throwable $e) {
        error_reporting($prev_reporting);
        @ini_set('display_errors', (string)$prev_display_errors);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $e->getMessage();
        exit;
    }
    $nums_fn = [];
    foreach ($lista_vals as $v_fn) {
        $p_fn = explode('|', (string) $v_fn, 2);
        if (isset($p_fn[0]) && (int) $p_fn[0] > 0) {
            $nums_fn[(int) $p_fn[0]] = true;
        }
    }
    ksort($nums_fn);
    $fecha_fn = implode('-', array_keys($nums_fn));
    if ($fecha_fn === '') {
        $fecha_fn = 'export';
    }
    $torneo_fn = (string) (int) $torneo_id;
    foreach ($torneos as $t_fn) {
        if ((int) $t_fn['id'] === (int) $torneo_id) {
            $raw_fn = trim((string) ($t_fn['nombre'] ?? '')) . '_' . (string) (int) $torneo_id;
            $torneo_fn = preg_replace('/[^a-zA-Z0-9]+/', '_', $raw_fn);
            $torneo_fn = trim($torneo_fn, '_');
            if (strlen($torneo_fn) > 60) {
                $torneo_fn = substr($torneo_fn, 0, 60);
            }
            if ($torneo_fn === '') {
                $torneo_fn = (string) (int) $torneo_id;
            }
            break;
        }
    }
    $xlsx_filename = 'Designacion_Fecha_' . $fecha_fn . '_torneo_' . $torneo_fn . '.xlsx';
    if (ob_get_length()) {
        @ob_clean();
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $xlsx_filename) . '"');
    header('Cache-Control: max-age=0');
    header('Content-Length: ' . (string) strlen($xlsx_bin));
    echo $xlsx_bin;
    error_reporting($prev_reporting);
    @ini_set('display_errors', (string)$prev_display_errors);
    exit;
}

if ($tab === 'listar' && $_SERVER['REQUEST_METHOD'] === 'POST'
    && $torneo_id > 0 && $tiene_col_arbitro && $opciones_listar_fechas !== []) {
    $allowed_listar = [];
    foreach ($opciones_listar_fechas as $o_as) {
        $allowed_listar[(string) $o_as['value']] = true;
    }
    $lista_j = asignacion_arbitros_normalizar_lista_jornada_post($_POST['lista_jornada'] ?? null);
    $lista_vals = [];
    foreach ($lista_j as $vj) {
        $vj = (string) $vj;
        if ($vj !== '' && isset($allowed_listar[$vj])) {
            $lista_vals[$vj] = true;
        }
    }
    $listar_jornadas_post = array_keys($lista_vals);
    if ($listar_jornadas_post !== []) {
        $ff_merge = [];
        foreach ($listar_jornadas_post as $hv) {
            foreach (asignacion_arbitros_ids_historial($db->getConnection(), $torneo_id, $hv) as $fid) {
                $ff_merge[(int) $fid] = true;
            }
        }
        $cruces_listar = asignacion_arbitros_cruces_desde_ff_ids($db->getConnection(), $torneo_id, array_keys($ff_merge), $tiene_col_arbitro_2);
        $cruces_listar = asignacion_arbitros_cruces_con_observaciones($db->getConnection(), $torneo_id, $cruces_listar, $tiene_col_arbitro_2);
        if ($listar_liga_filtro > 0) {
            $cruces_listar = array_values(array_filter(
                $cruces_listar,
                static function ($row) use ($listar_liga_filtro) {
                    $a = isset($row['arbitro_liga_id']) ? (int) $row['arbitro_liga_id'] : 0;
                    $b = isset($row['arbitro_liga_id_2']) ? (int) $row['arbitro_liga_id_2'] : 0;

                    return $a === $listar_liga_filtro || $b === $listar_liga_filtro;
                }
            ));
        }
    }
}

if ($tab === 'historial' && $tiene_col_arbitro && $torneo_id > 0) {
    $hist_ok = false;
    foreach ($opciones_historicas as $oh) {
        if ($oh['value'] === $hist_seleccion) {
            $hist_ok = true;
            break;
        }
    }
    if (!$hist_ok && !empty($opciones_historicas)) {
        $hist_seleccion = (string) $opciones_historicas[0]['value'];
        $hist_ok = true;
    }
    if ($hist_ok) {
        $hist_ff_ids = asignacion_arbitros_ids_historial($db->getConnection(), $torneo_id, $hist_seleccion);
        if (!empty($hist_ff_ids)) {
            $ids_in = implode(',', array_map('intval', $hist_ff_ids));
            $sel_h2 = '';
            $join_h2 = '';
            if ($tiene_col_arbitro_2) {
                $sel_h2 = ', p.arbitro_persona_id_2, arb2.apellido AS arb2_apellido, arb2.nombre AS arb2_nombre, la2.nombre AS arb2_liga_nombre, fta2.liga_arbitro_id AS arb2_liga_id';
                $join_h2 = "
                LEFT JOIN personas arb2 ON arb2.id = p.arbitro_persona_id_2
                LEFT JOIN fichajes_torneo fta2 ON fta2.torneo_id = p.torneo_id AND fta2.persona_id = p.arbitro_persona_id_2 AND fta2.funcion = 'arbitro' AND fta2.activo = 1
                LEFT JOIN ligas_arbitros la2 ON la2.id = fta2.liga_arbitro_id";
            }
            $sql_h = "
                SELECT p.id AS partido_id, p.arbitro_persona_id,
                       p.zona_id, p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id,
                       el.club_id AS club_local_id, ev.club_id AS club_visit_id,
                       z.nombre AS zona_nombre,
                       ff.numero_fecha, ff.fecha_partido,
                       cl.nombre AS local_nombre, cv.nombre AS visitante_nombre,
                       arb.apellido AS arb_apellido, arb.nombre AS arb_nombre,
                       la.nombre AS arb_liga_nombre, fta.liga_arbitro_id AS arb_liga_id
                       $sel_h2
                FROM partidos p
                INNER JOIN zonas_torneo z ON z.id = p.zona_id
                INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
                INNER JOIN categorias cat ON cat.id = p.categoria_id
                INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
                INNER JOIN clubes cl ON cl.id = el.club_id
                INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
                INNER JOIN clubes cv ON cv.id = ev.club_id
                LEFT JOIN personas arb ON arb.id = p.arbitro_persona_id
                LEFT JOIN fichajes_torneo fta ON fta.torneo_id = p.torneo_id AND fta.persona_id = p.arbitro_persona_id AND fta.funcion = 'arbitro' AND fta.activo = 1
                LEFT JOIN ligas_arbitros la ON la.id = fta.liga_arbitro_id
                $join_h2
                WHERE p.torneo_id = $torneo_id
                  AND p.fecha_fixture_id IN ($ids_in)
                  AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
                  AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
                ORDER BY (z.nombre + 0) ASC, z.nombre ASC, ff.numero_fecha ASC, cl.nombre ASC, cv.nombre ASC, cat.año_nacimiento ASC
            ";
            $rch = @$db->query($sql_h);
            $ch = [];
            if ($rch) {
                while ($row = $rch->fetch_assoc()) {
                    $gk = asignacion_arbitros_grupo_key(
                        $row['zona_id'],
                        $row['fecha_fixture_id'],
                        $row['equipo_local_id'],
                        $row['equipo_visitante_id']
                    );
                    if (!isset($ch[$gk])) {
                        $ch[$gk] = [
                            'grupo_key' => $gk,
                            'zona_nombre' => $row['zona_nombre'],
                            'numero_fecha' => $row['numero_fecha'],
                            'fecha_partido' => $row['fecha_partido'],
                            'local_nombre' => $row['local_nombre'],
                            'visitante_nombre' => $row['visitante_nombre'],
                            'club_local_id' => (int) ($row['club_local_id'] ?? 0),
                            'club_visit_id' => (int) ($row['club_visit_id'] ?? 0),
                            'arbitro_persona_id' => null,
                            'arbitro_texto' => '',
                            'arbitro_liga_id' => null,
                            'arbitro_persona_id_2' => null,
                            'arbitro_texto_2' => '',
                            'arbitro_liga_id_2' => null,
                            'observacion' => '',
                        ];
                    }
                    $ap = isset($row['arbitro_persona_id']) && $row['arbitro_persona_id'] !== null && (int) $row['arbitro_persona_id'] > 0
                        ? (int) $row['arbitro_persona_id'] : 0;
                    if ($ap > 0) {
                        if ($ch[$gk]['arbitro_persona_id'] === null) {
                            $ch[$gk]['arbitro_persona_id'] = $ap;
                            $lid = isset($row['arb_liga_id']) && $row['arb_liga_id'] !== null && (int) $row['arb_liga_id'] > 0
                                ? (int) $row['arb_liga_id'] : null;
                            $ch[$gk]['arbitro_liga_id'] = $lid;
                            $liga_a = trim((string) ($row['arb_liga_nombre'] ?? ''));
                            $apa = trim((string) ($row['arb_apellido'] ?? ''));
                            $nma = trim((string) ($row['arb_nombre'] ?? ''));
                            $persona_a = trim($apa . ' ' . $nma);
                            if ($persona_a !== '') {
                                $ch[$gk]['arbitro_texto'] = $liga_a !== '' ? ($liga_a . ' - ' . $persona_a) : $persona_a;
                            }
                        } elseif ((int) $ch[$gk]['arbitro_persona_id'] !== $ap) {
                            $ch[$gk]['arbitro_inconsistente'] = true;
                        }
                    }
                    if ($tiene_col_arbitro_2) {
                        $ap2 = isset($row['arbitro_persona_id_2']) && $row['arbitro_persona_id_2'] !== null && (int) $row['arbitro_persona_id_2'] > 0
                            ? (int) $row['arbitro_persona_id_2'] : 0;
                        if ($ap2 > 0) {
                            if ($ch[$gk]['arbitro_persona_id_2'] === null) {
                                $ch[$gk]['arbitro_persona_id_2'] = $ap2;
                                $lid2 = isset($row['arb2_liga_id']) && $row['arb2_liga_id'] !== null && (int) $row['arb2_liga_id'] > 0
                                    ? (int) $row['arb2_liga_id'] : null;
                                $ch[$gk]['arbitro_liga_id_2'] = $lid2;
                                $liga2 = trim((string) ($row['arb2_liga_nombre'] ?? ''));
                                $ap2n = trim((string) ($row['arb2_apellido'] ?? ''));
                                $nm2 = trim((string) ($row['arb2_nombre'] ?? ''));
                                $persona2 = trim($ap2n . ' ' . $nm2);
                                if ($persona2 !== '') {
                                    $ch[$gk]['arbitro_texto_2'] = $liga2 !== '' ? ($liga2 . ' - ' . $persona2) : $persona2;
                                }
                            } elseif ((int) $ch[$gk]['arbitro_persona_id_2'] !== $ap2) {
                                $ch[$gk]['arbitro_inconsistente'] = true;
                            }
                        }
                    }
                }
            }
            $cruces_historial = array_values($ch);
            $hist_rows_historial_obs = [];
            $parts_hist_key = explode('|', $hist_seleccion, 2);
            $num_hist_key = isset($parts_hist_key[0]) ? (int) $parts_hist_key[0] : 0;
            if ($num_hist_key > 1) {
                $prev_nums_h = asignacion_arbitros_numeros_previos_desde_n($num_hist_key);
                $prev_ff_h = asignacion_arbitros_prev_ff_ids($db->getConnection(), $torneo_id, $prev_nums_h);
                if ($prev_ff_h !== []) {
                    $ids_in_prev_h = implode(',', array_map('intval', $prev_ff_h));
                    $sql_h_obs = "
                        SELECT p.arbitro_persona_id, ff.numero_fecha,
                               el.club_id AS local_cid, cl.nombre AS local_nom,
                               ev.club_id AS visit_cid, cv.nombre AS visit_nom
                        FROM partidos p
                        INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
                        INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
                        INNER JOIN clubes cl ON cl.id = el.club_id
                        INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
                        INNER JOIN clubes cv ON cv.id = ev.club_id
                        WHERE p.torneo_id = $torneo_id
                          AND p.fecha_fixture_id IN ($ids_in_prev_h)
                          AND p.arbitro_persona_id IS NOT NULL
                          AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
                          AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
                    ";
                    if ($tiene_col_arbitro_2) {
                        $sql_h_obs .= "
                        UNION ALL
                        SELECT p.arbitro_persona_id_2 AS arbitro_persona_id, ff.numero_fecha,
                               el.club_id AS local_cid, cl.nombre AS local_nom,
                               ev.club_id AS visit_cid, cv.nombre AS visit_nom
                        FROM partidos p
                        INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id
                        INNER JOIN equipos_torneo el ON el.id = p.equipo_local_id
                        INNER JOIN clubes cl ON cl.id = el.club_id
                        INNER JOIN equipos_torneo ev ON ev.id = p.equipo_visitante_id
                        INNER JOIN clubes cv ON cv.id = ev.club_id
                        WHERE p.torneo_id = $torneo_id
                          AND p.fecha_fixture_id IN ($ids_in_prev_h)
                          AND p.arbitro_persona_id_2 IS NOT NULL
                          AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
                          AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
                    ";
                    }
                    $qhobs = @$db->query($sql_h_obs);
                    if ($qhobs) {
                        while ($row_ho = $qhobs->fetch_assoc()) {
                            if ((int) ($row_ho['arbitro_persona_id'] ?? 0) > 0) {
                                $hist_rows_historial_obs[] = $row_ho;
                            }
                        }
                    }
                }
            }
            foreach ($cruces_historial as &$ph_hist_obs) {
                $oh1 = asignacion_arbitros_observacion_dirigio(
                    (int) ($ph_hist_obs['club_local_id'] ?? 0),
                    (int) ($ph_hist_obs['club_visit_id'] ?? 0),
                    (int) ($ph_hist_obs['arbitro_persona_id'] ?? 0),
                    $hist_rows_historial_obs
                );
                $oh2 = '';
                if ($tiene_col_arbitro_2) {
                    $oh2 = asignacion_arbitros_observacion_dirigio(
                        (int) ($ph_hist_obs['club_local_id'] ?? 0),
                        (int) ($ph_hist_obs['club_visit_id'] ?? 0),
                        (int) ($ph_hist_obs['arbitro_persona_id_2'] ?? 0),
                        $hist_rows_historial_obs
                    );
                }
                $ph_hist_obs['observacion'] = implode("\n", array_filter([trim($oh1), trim($oh2)]));
            }
            unset($ph_hist_obs);
        }
        if ($hist_liga_filtro > 0 && $cruces_historial !== []) {
            $cruces_historial = array_values(array_filter(
                $cruces_historial,
                static function ($row) use ($hist_liga_filtro) {
                    $a = isset($row['arbitro_liga_id']) ? (int) $row['arbitro_liga_id'] : 0;
                    $b = isset($row['arbitro_liga_id_2']) ? (int) $row['arbitro_liga_id_2'] : 0;

                    return $a === $hist_liga_filtro || $b === $hist_liga_filtro;
                }
            ));
        }
    }
}

$torneo_etiqueta_print = '';
foreach ($torneos as $t_pr) {
    if ((int) $t_pr['id'] === (int) $torneo_id) {
        $torneo_etiqueta_print = trim((string) ($t_pr['nombre'] ?? '')) . ' (' . (string) ($t_pr['año'] ?? '') . ')';
        break;
    }
}

$print_subtitulo_listado = '';
if ($tab === 'historial') {
    $print_subtitulo_listado = 'Fechas anteriores';
    foreach ($opciones_historicas as $oh_p) {
        if ($oh_p['value'] === $hist_seleccion) {
            $print_subtitulo_listado .= ' — ' . (string) ($oh_p['label'] ?? '');
            break;
        }
    }
} elseif ($tab === 'listar') {
    $print_subtitulo_listado = 'Listar fechas';
    if ($listar_jornadas_post !== []) {
        if (count($listar_jornadas_post) === 1) {
            $v0 = (string) $listar_jornadas_post[0];
            foreach ($opciones_listar_fechas as $ol_p) {
                if ((string) ($ol_p['value'] ?? '') === $v0) {
                    $print_subtitulo_listado .= ' — ' . (string) ($ol_p['label'] ?? '');
                    break;
                }
            }
        } else {
            $print_subtitulo_listado .= ' — ' . count($listar_jornadas_post) . ' jornada(s) seleccionada(s)';
        }
    }
} else {
    $print_subtitulo_listado = 'Fecha actual';
    if ($asig_seleccion !== '') {
        foreach ($opciones_asig_admin as $oa_p) {
            if ($oa_p['value'] === $asig_seleccion) {
                $print_subtitulo_listado .= ' — ' . (string) ($oa_p['label'] ?? '');
                break;
            }
        }
    } else {
        $print_subtitulo_listado .= ' — ' . (string) $modo_fecha_txt;
    }
}

$historial_etiq_fecha_actual = (string) $modo_fecha_txt;
if ($tab === 'historial' && $es_admin_assign && $asig_seleccion !== '') {
    foreach ($opciones_asig_admin as $oa_hist_f) {
        if ($oa_hist_f['value'] === $asig_seleccion) {
            $historial_etiq_fecha_actual = (string) ($oa_hist_f['label'] ?? $modo_fecha_txt);
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Asignación de árbitros - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .asig-tabla-asignar { table-layout: fixed; width: 100%; }
        /* Div. y Fecha: lo mínimo para pocas letras / fecha corta */
        .asig-tabla-asignar col.asig-col-div { width: 3.5rem; }
        .asig-tabla-asignar col.asig-col-fecha { width: 8.25rem; }
        /* Partido: ancho acotado (el sobrante de la tabla se reparte entre columnas); una sola línea */
        .asig-tabla-asignar col.asig-col-partido { width: 19.5rem; }
        .asig-tabla-asignar td.asig-td-partido,
        .asig-tabla-asignar th.asig-th-partido {
            white-space: nowrap;
            vertical-align: middle;
            overflow-x: auto;
        }
        .asig-tabla-asignar td.asig-td-div,
        .asig-tabla-asignar th.asig-th-div {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
            line-height: 1.2;
            text-align: center;
            font-weight: 700;
        }
        .asig-tabla-historial td.asig-td-div,
        .asig-tabla-historial th.asig-th-div {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
            line-height: 1.2;
        }
        .asig-tabla-historial td.asig-hist-obs,
        .asig-tabla-historial th.asig-th-hist-obs {
            vertical-align: top;
            overflow-wrap: anywhere;
            word-break: break-word;
            min-width: 10rem;
        }
        .asig-tabla-asignar td.asig-td-fecha,
        .asig-tabla-asignar th.asig-th-fecha {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            vertical-align: middle;
            line-height: 1.2;
        }
        /* Árbitros y Observación: mismo ancho aprox. */
        .asig-tabla-asignar col.asig-col-arb,
        .asig-tabla-asignar col.asig-col-obs { width: 16.5rem; }
        .asig-tabla-asignar td.asig-td-arb,
        .asig-tabla-asignar th.asig-th-arb,
        .asig-tabla-asignar td.asig-td-obs,
        .asig-tabla-asignar th.asig-th-obs {
            vertical-align: top;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .asig-tabla-asignar .asig-arbitros-form .form-select { min-width: 0; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .container { max-width: 100% !important; margin: 0 !important; padding: 0.5rem !important; }
            .table { font-size: 9pt; }
            .table th, .table td { padding: 0.35rem !important; vertical-align: middle !important; }
            .table-responsive { overflow: visible !important; }
            a { color: inherit !important; text-decoration: none !important; }
        }
    </style>
</head>
<body>
<div class="no-print"><?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?></div>
<div class="container mt-4 mb-5">
    <div class="d-none d-print-block border-bottom pb-2 mb-3">
        <h1 class="h5 mb-2">Asignación de árbitros</h1>
        <p class="mb-1"><strong>Torneo:</strong> <?php echo htmlspecialchars($torneo_etiqueta_print); ?></p>
        <p class="mb-1"><strong>Listado:</strong> <?php echo htmlspecialchars($print_subtitulo_listado); ?></p>
        <p class="small text-muted mb-0">Impreso <?php echo htmlspecialchars(asignacion_arbitros_formato_fecha_dmY($hoy) . ' ' . date('H:i')); ?></p>
    </div>
    <h1 class="h3 mb-3 no-print">Asignación de árbitros</h1>

    <?php if (!$tiene_col_arbitro): ?>
    <div class="alert alert-warning no-print">
        Falta la columna <code>partidos.arbitro_persona_id</code>. Ejecutá la migración en
        <strong>partidos_arbitro_persona_migracion.sql</strong> (o tu migración completa).
    </div>
    <?php elseif (!$tiene_col_arbitro_2): ?>
    <div class="alert alert-info no-print">
        Para designar <strong>dos árbitros</strong> por partido en esta pantalla, ejecutá en la base
        <strong>partidos_arbitro_persona_2_migracion.sql</strong> (o aplicá de nuevo <code>migracion_completa.sql</code> en un entorno que aún no tenga <code>arbitro_persona_id_2</code>).
    </div>
    <?php endif; ?>

    <?php
    $url_base = 'asignacion_arbitros.php';
    $q_t = (int) $torneo_id;
    ?>
    <ul class="nav nav-tabs mb-3 no-print">
        <li class="nav-item">
            <?php
            $href_asign = $url_base . '?torneo_id=' . $q_t;
            if ($es_admin_assign && $asig_seleccion !== '') {
                $href_asign .= '&asig=' . rawurlencode($asig_seleccion);
            }
            ?>
            <a class="nav-link <?php echo $tab === 'asignar' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($href_asign, ENT_QUOTES, 'UTF-8'); ?>">Asignar fecha actual</a>
        </li>
        <li class="nav-item">
            <?php
            $href_hist = $url_base . '?tab=historial&torneo_id=' . $q_t;
            if ($es_admin_assign && $asig_seleccion !== '') {
                $href_hist .= '&asig=' . rawurlencode($asig_seleccion);
            }
            ?>
            <a class="nav-link <?php echo $tab === 'historial' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($href_hist, ENT_QUOTES, 'UTF-8'); ?>">Fechas anteriores</a>
        </li>
        <li class="nav-item">
            <?php
            $href_listar = $url_base . '?tab=listar&torneo_id=' . $q_t;
            if ($es_admin_assign && $asig_seleccion !== '') {
                $href_listar .= '&asig=' . rawurlencode($asig_seleccion);
            }
            ?>
            <a class="nav-link <?php echo $tab === 'listar' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($href_listar, ENT_QUOTES, 'UTF-8'); ?>">Listar fechas</a>
        </li>
    </ul>

    <?php if ($tab === 'asignar'): ?>

    <p class="text-muted mb-3 no-print">
        Partidos de la fecha en juego <strong>hoy</strong> o, si no hay, de la <strong>próxima fecha</strong> programada.
        <?php if ($es_admin_assign): ?>
        Como <strong>administrador</strong> podés asignar también en jornadas anteriores o cualquier fecha del fixture con el selector <span class="badge bg-secondary">Admin</span>.
        <?php endif; ?>
        Cada fila es un <strong>cruce entre clubes</strong>; la designación se aplica a <strong>todas las categorías</strong> de ese cruce.
        <?php if ($tiene_col_arbitro_2): ?>
        Podés designar hasta <strong>dos árbitros</strong> por partido (1.º y 2.º); no puede repetirse la misma persona en ambos.
        <?php endif; ?>
        Cada árbitro puede estar en distintas <strong>fechas</strong> del torneo; dentro de la <strong>misma</strong> jornada que cargás solo puede estar en <strong>un</strong> cruce (en el desplegable solo ves quienes están libres ahí). Las designaciones de otras fechas no se modifican. Las observaciones por si dirigió a algún club y las recusas siguen igual.
    </p>

    <?php if (!empty($torneos)): ?>
    <form method="get" class="mb-4 no-print">
        <label class="form-label small">Torneo</label>
        <select name="torneo_id" class="form-select form-select-sm" style="max-width:28rem;" onchange="this.form.submit()">
            <?php foreach ($torneos as $t): ?>
            <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === (int) $torneo_id ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($t['nombre'] . ' (' . ($t['año'] ?? '') . ')'); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>

    <?php if ($es_admin_assign && !empty($opciones_asig_admin) && $torneo_id > 0): ?>
    <form method="get" class="mb-4 no-print">
        <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
        <label class="form-label small">Jornada a asignar <span class="badge bg-secondary">Admin</span></label>
        <select name="asig" class="form-select form-select-sm" style="max-width:28rem;" onchange="this.form.submit()">
            <option value=""<?php echo $asig_seleccion === '' ? ' selected' : ''; ?>>Automática (hoy / próxima fecha)</option>
            <?php foreach ($opciones_asig_admin as $oa): ?>
            <option value="<?php echo htmlspecialchars($oa['value'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo $asig_seleccion === $oa['value'] ? ' selected' : ''; ?>>
                <?php echo htmlspecialchars($oa['label']); ?>
            </option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>

    <?php if ($tiene_col_arbitro && empty($fecha_fixture_ids_asignacion)): ?>
    <div class="alert alert-info no-print">
        <?php if ($es_admin_assign && !empty($opciones_asig_admin)): ?>
        No hay fecha de asignación disponible para esta elección (automática vacía o jornada sin datos). Probá otra jornada o revisá el fixture.
        <?php else: ?>
        <?php echo htmlspecialchars($modo_fecha_txt); ?>
        <?php endif; ?>
    </div>
    <?php elseif ($tiene_col_arbitro): ?>
    <div class="alert alert-secondary py-2 small mb-3 no-print">
        <?php if ($asig_seleccion !== ''): ?>
        <strong>Modo administrador:</strong> jornada manual. Los desplegables muestran las designaciones <strong>de esta jornada</strong> y la exclusividad de árbitros aplica solo entre partidos de la misma (podés comparar con la fecha actual sin que otras jornadas bloqueen opciones).
        <?php else: ?>
        <?php echo htmlspecialchars($modo_fecha_txt); ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($mensaje !== ''): ?>
    <div class="alert alert-<?php echo $tipo_mensaje === 'success' ? 'success' : 'danger'; ?> no-print"><?php echo $mensaje; ?></div>
    <?php endif; ?>

    <?php if ($tiene_col_arbitro && !empty($arbitros) && empty($partidos) && !empty($fecha_fixture_ids_asignacion)): ?>
    <p class="text-muted no-print">No hay partidos (no LIBRE) cargados para esta fecha en el torneo seleccionado.</p>
    <?php endif; ?>

    <?php if ($tiene_col_arbitro && $torneo_id > 0 && empty($arbitros)): ?>
    <div class="alert alert-warning mb-3 no-print">
        No hay árbitros fichados en este torneo. Cargalos en <a href="arbitros.php?torneo_id=<?php echo (int) $torneo_id; ?>">Árbitros</a>.
    </div>
    <?php endif; ?>

    <?php if ($tiene_col_arbitro && !empty($partidos) && !empty($arbitros)): ?>
    <div class="no-print mb-2">
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print();">Imprimir / exportar PDF</button>
        <span class="text-muted small ms-2">En el diálogo del navegador elegí «Guardar como PDF».</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle asig-tabla-asignar">
            <colgroup>
                <col class="asig-col-div">
                <col class="asig-col-fecha">
                <col class="asig-col-partido">
                <col class="asig-col-arb">
                <col class="asig-col-obs">
            </colgroup>
            <thead>
                <tr>
                    <th class="asig-th-div">Div.</th>
                    <th class="asig-th-fecha">Fecha</th>
                    <th class="asig-th-partido">Partido</th>
                    <th class="text-nowrap asig-th-arb"><?php echo $tiene_col_arbitro_2 ? 'Árbitros' : 'Árbitro'; ?></th>
                    <th class="asig-th-obs">Observación</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($partidos as $p):
                    $gk_row = $p['grupo_key'];
                    $fila_id = asignacion_arbitros_fila_dom_id($gk_row);
                    $actual = isset($p['arbitro_persona_id']) && $p['arbitro_persona_id'] !== null ? (int) $p['arbitro_persona_id'] : 0;
                    $actual2 = ($tiene_col_arbitro_2 && isset($p['arbitro_persona_id_2']) && $p['arbitro_persona_id_2'] !== null) ? (int) $p['arbitro_persona_id_2'] : 0;
                    ?>
                <tr id="<?php echo htmlspecialchars($fila_id, ENT_QUOTES, 'UTF-8'); ?>">
                    <td class="asig-td-div small" title="<?php echo htmlspecialchars((string) $p['zona_nombre'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo asignacion_arbitros_html_style_attr_div_td((string) $p['zona_nombre']); ?>><?php echo htmlspecialchars((string) $p['zona_nombre']); ?></td>
                    <td class="asig-td-fecha small" title="<?php
                    $fp_title = asignacion_arbitros_formato_fecha_dmY($p['fecha_partido'] ?? '');
                    echo htmlspecialchars((int) $p['numero_fecha'] . ($fp_title !== '' ? ' · ' . $fp_title : ''), ENT_QUOTES, 'UTF-8');
                    ?>">
                        <?php echo (int) $p['numero_fecha']; ?>
                        <?php
                        $fp_show = asignacion_arbitros_formato_fecha_dmY($p['fecha_partido'] ?? '');
                        if ($fp_show !== '') {
                            echo ' · ' . htmlspecialchars($fp_show, ENT_QUOTES, 'UTF-8');
                        }
                        ?>
                    </td>
                    <td class="asig-td-partido small">
                        <strong><?php echo htmlspecialchars($p['local_nombre']); ?></strong>
                        vs
                        <strong><?php echo htmlspecialchars($p['visitante_nombre']); ?></strong>
                        <?php if (!empty($p['arbitro_inconsistente'])): ?>
                        <span class="badge text-bg-warning ms-1" title="Hay categorías con distinto árbitro; al guardar se unifica.">Revisar</span>
                        <?php endif; ?>
                    </td>
                    <td class="asig-td-arb">
                        <?php
                        $partes_print = [];
                        foreach ([$actual, $actual2] as $ax) {
                            if ($ax <= 0) {
                                continue;
                            }
                            foreach ($arbitros as $ar_p) {
                                if ((int) $ar_p['persona_id'] !== $ax) {
                                    continue;
                                }
                                $liga_p = trim((string) ($ar_p['liga_nombre'] ?? ''));
                                $ap_p = trim((string) ($ar_p['apellido'] ?? ''));
                                $nom_p = trim((string) ($ar_p['nombre'] ?? ''));
                                $persona_p = trim($ap_p . ' ' . $nom_p);
                                $partes_print[] = $liga_p !== '' ? ($liga_p . ' - ' . $persona_p) : $persona_p;
                                break;
                            }
                        }
                        $txt_arb_print = $partes_print === [] ? '— Sin asignar —' : implode(' / ', $partes_print);
                        ?>
                        <div class="d-none d-print-block small"><?php echo htmlspecialchars($txt_arb_print); ?></div>
                        <form method="post" class="asig-arbitros-form d-flex flex-column gap-1 no-print"
                            data-club-local="<?php echo (int) ($p['club_local_id'] ?? 0); ?>"
                            data-club-visit="<?php echo (int) ($p['club_visit_id'] ?? 0); ?>">
                            <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
                            <?php if ($es_admin_assign): ?>
                            <input type="hidden" name="asig_jornada" value="<?php echo htmlspecialchars($asig_seleccion, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php endif; ?>
                            <input type="hidden" name="zona_id" value="<?php echo (int) $p['zona_id']; ?>">
                            <input type="hidden" name="fecha_fixture_id" value="<?php echo (int) $p['fecha_fixture_id']; ?>">
                            <input type="hidden" name="equipo_local_id" value="<?php echo (int) $p['equipo_local_id']; ?>">
                            <input type="hidden" name="equipo_visitante_id" value="<?php echo (int) $p['equipo_visitante_id']; ?>">
                            <input type="hidden" name="asignar_arbitro" value="1">
                            <input type="hidden" name="scroll_anchor" value="<?php echo htmlspecialchars($fila_id, ENT_QUOTES, 'UTF-8'); ?>">
                            <?php if ($tiene_col_arbitro_2): ?>
                            <div class="d-flex align-items-center gap-2">
                                <span class="small text-muted flex-shrink-0" style="width:1.4rem;">1.º</span>
                                <select name="arbitro_persona_id" class="form-select form-select-sm flex-grow-1" onchange="asignacionArbitroFilaIntentarSubmit(this.form);">
                                    <option value="0"<?php echo $actual === 0 ? ' selected' : ''; ?>>— Sin asignar —</option>
                                    <?php foreach ($arbitros as $ar):
                                        $aid = (int) $ar['persona_id'];
                                        if ($actual2 > 0 && $aid === $actual2) {
                                            continue;
                                        }
                                        $ocup_gk = $asignaciones_grupo[$aid] ?? null;
                                        if ($ocup_gk !== null && $ocup_gk !== $gk_row) {
                                            continue;
                                        }
                                        $liga_txt = trim((string) ($ar['liga_nombre'] ?? ''));
                                        $ap = trim((string) ($ar['apellido'] ?? ''));
                                        $nom_p = trim((string) ($ar['nombre'] ?? ''));
                                        $persona_txt = trim($ap . ' ' . $nom_p);
                                        $etiqueta = $liga_txt !== '' ? ($liga_txt . ' - ' . $persona_txt) : $persona_txt;
                                        ?>
                                    <option value="<?php echo $aid; ?>"<?php echo $actual === $aid ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars($etiqueta); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <span class="small text-muted flex-shrink-0" style="width:1.4rem;">2.º</span>
                                <select name="arbitro_persona_id_2" class="form-select form-select-sm flex-grow-1" onchange="asignacionArbitroFilaIntentarSubmit(this.form);">
                                    <option value="0"<?php echo $actual2 === 0 ? ' selected' : ''; ?>>— Sin asignar —</option>
                                    <?php foreach ($arbitros as $ar):
                                        $aid = (int) $ar['persona_id'];
                                        if ($actual > 0 && $aid === $actual) {
                                            continue;
                                        }
                                        $ocup_gk = $asignaciones_grupo[$aid] ?? null;
                                        if ($ocup_gk !== null && $ocup_gk !== $gk_row) {
                                            continue;
                                        }
                                        $liga_txt = trim((string) ($ar['liga_nombre'] ?? ''));
                                        $ap = trim((string) ($ar['apellido'] ?? ''));
                                        $nom_p = trim((string) ($ar['nombre'] ?? ''));
                                        $persona_txt = trim($ap . ' ' . $nom_p);
                                        $etiqueta = $liga_txt !== '' ? ($liga_txt . ' - ' . $persona_txt) : $persona_txt;
                                        ?>
                                    <option value="<?php echo $aid; ?>"<?php echo $actual2 === $aid ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars($etiqueta); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php else: ?>
                            <select name="arbitro_persona_id" class="form-select form-select-sm" onchange="asignacionArbitroFilaIntentarSubmit(this.form);">
                                <option value="0"<?php echo $actual === 0 ? ' selected' : ''; ?>>— Sin asignar —</option>
                                <?php foreach ($arbitros as $ar):
                                    $aid = (int) $ar['persona_id'];
                                    $ocup_gk = $asignaciones_grupo[$aid] ?? null;
                                    if ($ocup_gk !== null && $ocup_gk !== $gk_row) {
                                        continue;
                                    }
                                    $liga_txt = trim((string) ($ar['liga_nombre'] ?? ''));
                                    $ap = trim((string) ($ar['apellido'] ?? ''));
                                    $nom_p = trim((string) ($ar['nombre'] ?? ''));
                                    $persona_txt = trim($ap . ' ' . $nom_p);
                                    $etiqueta = $liga_txt !== '' ? ($liga_txt . ' - ' . $persona_txt) : $persona_txt;
                                    ?>
                                <option value="<?php echo $aid; ?>"<?php echo $actual === $aid ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars($etiqueta); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <?php endif; ?>
                        </form>
                    </td>
                    <td class="small asig-td-obs">
                        <?php
                        $recusa_fila_err = $recusa_observacion_por_fila[$fila_id] ?? [];
                        ?>
                        <div class="asig-recusa-hint small mb-1 no-print<?php echo $recusa_fila_err === [] ? ' d-none' : ''; ?>">
                            <?php if ($recusa_fila_err !== []): ?>
                                <strong>Recusado por:</strong> <?php echo htmlspecialchars(implode(', ', $recusa_fila_err), ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                        </div>
                        <?php
                        $obs_txt = trim((string) ($p['observacion'] ?? ''));
                        if ($obs_txt !== ''):
                            foreach (explode("\n", $obs_txt) as $obs_line):
                                if (trim($obs_line) === '') {
                                    continue;
                                }
                                ?>
                        <div class="text-danger mb-1"><?php echo htmlspecialchars(trim($obs_line)); ?></div>
                                <?php
                            endforeach;
                        elseif ($recusa_fila_err === []):
                            ?><span class="text-muted asig-obs-solo-vacio">—</span><?php
                        endif;
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php elseif ($tab === 'listar'): ?>

    <p class="text-muted mb-3 no-print">
        Elegí <strong>una jornada</strong> de todo el fixture del torneo; el listado se actualiza al seleccionarla. Podés filtrar por <strong>liga de árbitros</strong> y exportar a <strong>Excel</strong> (<code>.xlsx</code>, agrupado por división con el formato FADI).
    </p>

    <?php if ($tiene_col_arbitro && !empty($torneos)): ?>
    <form method="get" class="row g-2 mb-3 no-print align-items-end">
        <input type="hidden" name="tab" value="listar">
        <?php if ($es_admin_assign && $asig_seleccion !== ''): ?>
        <input type="hidden" name="asig" value="<?php echo htmlspecialchars($asig_seleccion, ENT_QUOTES, 'UTF-8'); ?>">
        <?php endif; ?>
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label small">Torneo</label>
            <select name="torneo_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($torneos as $t): ?>
                <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === (int) $torneo_id ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($t['nombre'] . ' (' . ($t['año'] ?? '') . ')'); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
    <?php
    $listar_jornada_val_sel = $listar_jornadas_post[0] ?? '';
    ?>
    <form method="post" class="row g-3 mb-4 no-print" id="form-listar-fechas">
        <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
        <div class="col-12 col-md-6">
            <label class="form-label small">Jornada a listar</label>
            <select name="lista_jornada" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">— Elegí jornada —</option>
                <?php foreach ($opciones_listar_fechas as $ol): ?>
                <option value="<?php echo htmlspecialchars($ol['value'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo (string) $ol['value'] === (string) $listar_jornada_val_sel ? ' selected' : ''; ?>>
                    <?php echo htmlspecialchars($ol['label']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label small">Liga de árbitros</label>
            <select name="listar_liga" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0"<?php echo $listar_liga_filtro === 0 ? ' selected' : ''; ?>>Todas las ligas</option>
                <?php foreach ($ligas_filtro_historial as $lf): ?>
                <option value="<?php echo (int) $lf['id']; ?>"<?php echo $listar_liga_filtro === (int) $lf['id'] ? ' selected' : ''; ?>>
                    <?php echo htmlspecialchars((string) $lf['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 d-flex flex-wrap gap-2 align-items-end">
            <button type="submit" name="export_listar_excel" value="1" class="btn btn-success btn-sm">Exportar a Excel</button>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($tiene_col_arbitro && $torneo_id > 0 && empty($opciones_listar_fechas)): ?>
    <div class="alert alert-info mb-0 no-print">
        No hay fechas de fixture cargadas en este torneo.
    </div>
    <?php elseif ($tiene_col_arbitro && !empty($cruces_listar)): ?>
    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle asig-tabla-historial">
            <thead>
                <tr>
                    <th class="asig-th-div text-center fw-bold">Div.</th>
                    <th>Fecha</th>
                    <th>Partido</th>
                    <th>Árbitro asignado</th>
                    <th class="asig-th-hist-obs">Observación</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cruces_listar as $ph): ?>
                <tr>
                    <td class="asig-td-div small text-center fw-bold" title="<?php echo htmlspecialchars((string) $ph['zona_nombre'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo asignacion_arbitros_html_style_attr_div_td((string) $ph['zona_nombre']); ?>><?php echo htmlspecialchars((string) $ph['zona_nombre']); ?></td>
                    <td class="text-nowrap small">
                        <?php echo (int) $ph['numero_fecha']; ?>
                        <?php
                        $fp_l = asignacion_arbitros_formato_fecha_dmY($ph['fecha_partido'] ?? '');
                        if ($fp_l !== '') {
                            echo ' · ' . htmlspecialchars($fp_l, ENT_QUOTES, 'UTF-8');
                        }
                        ?>
                    </td>
                    <td>
                        <strong><?php echo htmlspecialchars($ph['local_nombre']); ?></strong>
                        vs
                        <strong><?php echo htmlspecialchars($ph['visitante_nombre']); ?></strong>
                    </td>
                    <td class="small">
                        <?php
                        $tx = trim((string) ($ph['arbitro_texto'] ?? ''));
                        $tx2 = trim((string) ($ph['arbitro_texto_2'] ?? ''));
                        if ($tx !== '' || $tx2 !== '') {
                            echo htmlspecialchars($tx . ($tx2 !== '' ? ($tx !== '' ? ' / ' : '') . $tx2 : ''));
                        } else {
                            ?><span class="text-muted">— Sin asignar —</span><?php
                        }
                        ?>
                    </td>
                    <td class="small asig-hist-obs">
                        <?php
                        $obs_l = trim((string) ($ph['observacion'] ?? ''));
                        if ($obs_l !== '') {
                            foreach (explode("\n", $obs_l) as $obs_line_l) {
                                if (trim($obs_line_l) === '') {
                                    continue;
                                }
                                ?>
                        <div class="text-danger mb-1"><?php echo htmlspecialchars(trim($obs_line_l)); ?></div>
                                <?php
                            }
                        } else {
                            ?><span class="text-muted">—</span><?php
                        }
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php elseif ($tiene_col_arbitro && $listar_jornadas_post !== []): ?>
    <p class="text-muted mb-0 no-print">
        <?php if ($listar_liga_filtro > 0): ?>
            No hay cruces con 1.º o 2.º árbitro de la liga elegida en las jornadas seleccionadas.
        <?php else: ?>
            No hay cruces (no LIBRE) en las jornadas seleccionadas.
        <?php endif; ?>
    </p>
    <?php endif; ?>

    <?php else: /* tab historial */ ?>

    <p class="text-muted mb-3 no-print">
        Consultá las designaciones de <strong>jornadas anteriores</strong> a la que estás asignando ahora (solo lectura).
        Si cambiás de torneo o de fecha, el listado se actualiza solo.
    </p>

    <?php if ($torneo_id > 0): ?>
    <div class="alert alert-light border py-2 small mb-3 no-print">
        <strong>Fecha de asignación actual</strong> (pestaña «Asignar fecha actual» —
        <?php if ($es_admin_assign): ?>la automática del sistema o la que elijas en <span class="badge bg-secondary">Admin</span><?php else: ?>según el calendario del torneo<?php endif; ?>):
        <span class="fw-medium"><?php echo htmlspecialchars($historial_etiq_fecha_actual); ?></span>
    </div>
    <?php endif; ?>

    <?php if ($tiene_col_arbitro && !empty($torneos)): ?>
    <form method="get" class="row g-3 mb-4 no-print" id="form-historial-filtros">
        <input type="hidden" name="tab" value="historial">
        <?php if ($es_admin_assign && $asig_seleccion !== ''): ?>
        <input type="hidden" name="asig" value="<?php echo htmlspecialchars($asig_seleccion, ENT_QUOTES, 'UTF-8'); ?>">
        <?php endif; ?>
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label small">Torneo</label>
            <select name="torneo_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($torneos as $t): ?>
                <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === (int) $torneo_id ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($t['nombre'] . ' (' . ($t['año'] ?? '') . ')'); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label small">Fecha / jornada a listar</label>
            <select name="hist" class="form-select form-select-sm" onchange="this.form.submit()" <?php echo empty($opciones_historicas) ? 'disabled' : ''; ?>>
                <?php foreach ($opciones_historicas as $oh): ?>
                <option value="<?php echo htmlspecialchars($oh['value'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo $oh['value'] === $hist_seleccion ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($oh['label']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <label class="form-label small">Liga de árbitros</label>
            <select name="hist_liga" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0"<?php echo $hist_liga_filtro === 0 ? ' selected' : ''; ?>>Todas las ligas</option>
                <?php foreach ($ligas_filtro_historial as $lf): ?>
                <option value="<?php echo (int) $lf['id']; ?>"<?php echo $hist_liga_filtro === (int) $lf['id'] ? ' selected' : ''; ?>>
                    <?php echo htmlspecialchars((string) $lf['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
    <?php endif; ?>

    <?php if ($tiene_col_arbitro && $torneo_id > 0 && empty($opciones_historicas)): ?>
    <div class="alert alert-info mb-0 no-print">
        No hay jornadas para listar según la fecha de asignación en este torneo, o todavía no hay fechas cargadas en el calendario.
    </div>
    <?php elseif ($tiene_col_arbitro && !empty($cruces_historial)): ?>
    <div class="no-print mb-2">
        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print();">Imprimir / exportar PDF</button>
        <span class="text-muted small ms-2">En el diálogo del navegador elegí «Guardar como PDF».</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle asig-tabla-historial">
            <thead>
                <tr>
                    <th class="asig-th-div text-center fw-bold">Div.</th>
                    <th>Fecha</th>
                    <th>Partido</th>
                    <th>Árbitro asignado</th>
                    <th class="asig-th-hist-obs">Observación</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cruces_historial as $ph): ?>
                <tr>
                    <td class="asig-td-div small text-center fw-bold" title="<?php echo htmlspecialchars((string) $ph['zona_nombre'], ENT_QUOTES, 'UTF-8'); ?>"<?php echo asignacion_arbitros_html_style_attr_div_td((string) $ph['zona_nombre']); ?>><?php echo htmlspecialchars((string) $ph['zona_nombre']); ?></td>
                    <td class="text-nowrap small">
                        <?php echo (int) $ph['numero_fecha']; ?>
                        <?php
                        $fp_h = asignacion_arbitros_formato_fecha_dmY($ph['fecha_partido'] ?? '');
                        if ($fp_h !== '') {
                            echo ' · ' . htmlspecialchars($fp_h, ENT_QUOTES, 'UTF-8');
                        }
                        ?>
                    </td>
                    <td>
                        <strong><?php echo htmlspecialchars($ph['local_nombre']); ?></strong>
                        vs
                        <strong><?php echo htmlspecialchars($ph['visitante_nombre']); ?></strong>
                    </td>
                    <td class="small">
                        <?php
                        $tx = trim((string) ($ph['arbitro_texto'] ?? ''));
                        $tx2 = trim((string) ($ph['arbitro_texto_2'] ?? ''));
                        if ($tx !== '' || $tx2 !== '') {
                            echo htmlspecialchars($tx . ($tx2 !== '' ? ($tx !== '' ? ' / ' : '') . $tx2 : ''));
                        } else {
                            ?><span class="text-muted">— Sin asignar —</span><?php
                        }
                        ?>
                    </td>
                    <td class="small asig-hist-obs">
                        <?php
                        $obs_hist = trim((string) ($ph['observacion'] ?? ''));
                        if ($obs_hist !== '') {
                            foreach (explode("\n", $obs_hist) as $obs_line_h) {
                                if (trim($obs_line_h) === '') {
                                    continue;
                                }
                                ?>
                        <div class="text-danger mb-1"><?php echo htmlspecialchars(trim($obs_line_h)); ?></div>
                                <?php
                            }
                        } else {
                            ?><span class="text-muted">—</span><?php
                        }
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php elseif ($tiene_col_arbitro && !empty($opciones_historicas)): ?>
    <p class="text-muted mb-0 no-print">
        <?php if ($hist_liga_filtro > 0): ?>
            No hay cruces en esta jornada con 1.º o 2.º árbitro de la liga elegida (o sin designación que cumpla el filtro).
        <?php else: ?>
            No hay cruces (no LIBRE) para la jornada elegida.
        <?php endif; ?>
    </p>
    <?php endif; ?>

    <?php endif; ?>

    <p class="mb-0 mt-4 no-print">
        <a href="admin.php" class="btn btn-secondary">Volver al panel</a>
    </p>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
window.ASIG_RECUSAS_MAP = <?php echo $tab === 'asignar' ? $asig_recusas_json : '{}'; ?>;
function asignacionArbitroEscapeHtml(s) {
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}
function asignacionArbitroFilaIntentarSubmit(form) {
    if (!form) {
        return;
    }
    var tr = form.closest('tr');
    if (!tr) {
        form.submit();
        return;
    }
    var hint = tr.querySelector('.asig-recusa-hint');
    var soloVacio = tr.querySelector('.asig-obs-solo-vacio');
    var loc = parseInt(form.getAttribute('data-club-local'), 10) || 0;
    var vis = parseInt(form.getAttribute('data-club-visit'), 10) || 0;
    var sel1 = form.querySelector('select[name=\"arbitro_persona_id\"]');
    var sel2 = form.querySelector('select[name=\"arbitro_persona_id_2\"]');
    var p1 = sel1 ? parseInt(sel1.value, 10) || 0 : 0;
    var p2 = sel2 ? parseInt(sel2.value, 10) || 0 : 0;
    if (hint) {
        hint.innerHTML = '';
        hint.classList.add('d-none');
    }
    if (soloVacio) {
        soloVacio.classList.remove('d-none');
    }
    if (p1 > 0 && p2 > 0 && p1 === p2) {
        if (hint) {
            hint.innerHTML = '<strong>No válido:</strong> el mismo árbitro no puede ser 1.º y 2.º.';
            hint.classList.remove('d-none');
        }
        if (soloVacio) {
            soloVacio.classList.add('d-none');
        }
        return;
    }
    var map = window.ASIG_RECUSAS_MAP || {};
    var nombresRec = [];
    [p1, p2].forEach(function (pid) {
        if (pid <= 0) {
            return;
        }
        var rec = map[String(pid)];
        if (!rec || !rec.length) {
            return;
        }
        for (var i = 0; i < rec.length; i++) {
            var cid = rec[i].id;
            if (cid === loc || cid === vis) {
                nombresRec.push(rec[i].nombre);
            }
        }
    });
    var seen = {};
    nombresRec = nombresRec.filter(function (n) {
        if (seen[n]) {
            return false;
        }
        seen[n] = true;
        return true;
    });
    if (nombresRec.length > 0) {
        if (hint) {
            hint.innerHTML = '<strong>Recusado por:</strong> ' + asignacionArbitroEscapeHtml(nombresRec.join(', '));
            hint.classList.remove('d-none');
        }
        if (soloVacio) {
            soloVacio.classList.add('d-none');
        }
        return;
    }
    form.submit();
}
(function () {
    var h = window.location.hash;
    if (!h || h.length < 2) return;
    var id = decodeURIComponent(h.slice(1));
    if (!/^cruce-[0-9\-]+$/.test(id)) return;
    var el = document.getElementById(id);
    if (!el) return;
    window.requestAnimationFrame(function () {
        el.scrollIntoView({ block: 'center', behavior: 'auto' });
    });
})();
</script>
</body>
</html>
