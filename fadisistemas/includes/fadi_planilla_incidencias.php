<?php
/**
 * Planilla de juego: detalle de incidencias (gol, mano, amarilla, roja) y resolución por partido_id.
 * Requiere migración planilla_incidencias_migracion.sql.
 */

/**
 * @param object $db Database (mysqli wrapper con query, prepare, escape)
 */
function fadi_planilla_col_partido_id($db): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $r = @$db->query("SHOW COLUMNS FROM planilla_partido LIKE 'partido_id'");
    $cache = ($r && $r->num_rows > 0);

    return $cache;
}

function fadi_planilla_tabla_incidencias_detalle($db): bool
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $r = $db->query("SHOW TABLES LIKE 'planilla_incidencia_detalle'");
    $cache = ($r && $r->num_rows > 0);

    return $cache;
}

/**
 * Busca planilla_partido.id priorizando partido_id; enlaza fila legada sin partido_id.
 *
 * @return int 0 si no existe
 */
function fadi_planilla_obtener_id($db, int $torneo_id, int $categoria_id, int $club_local_id, int $club_visitante_id, int $partido_id): int
{
    if (!fadi_planilla_col_partido_id($db)) {
        $st = $db->prepare('SELECT id FROM planilla_partido WHERE torneo_id = ? AND categoria_id = ? AND club_local_id = ? AND club_visitante_id = ? LIMIT 1');
        if (!$st) {
            return 0;
        }
        $st->bind_param('iiii', $torneo_id, $categoria_id, $club_local_id, $club_visitante_id);
        $st->execute();
        $res = $st->get_result();
        if ($res && $row = $res->fetch_assoc()) {
            return (int) $row['id'];
        }

        return 0;
    }

    if ($partido_id > 0) {
        $st = $db->prepare('SELECT id FROM planilla_partido WHERE partido_id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('i', $partido_id);
            $st->execute();
            $res = $st->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                return (int) $row['id'];
            }
        }
        $st2 = $db->prepare('SELECT id FROM planilla_partido WHERE torneo_id = ? AND categoria_id = ? AND club_local_id = ? AND club_visitante_id = ? AND (partido_id IS NULL OR partido_id = 0) LIMIT 1');
        if ($st2) {
            $st2->bind_param('iiii', $torneo_id, $categoria_id, $club_local_id, $club_visitante_id);
            $st2->execute();
            $res2 = $st2->get_result();
            if ($res2 && $row2 = $res2->fetch_assoc()) {
                $pid = (int) $row2['id'];
                $db->query('UPDATE planilla_partido SET partido_id = ' . (int) $partido_id . ' WHERE id = ' . $pid);

                return $pid;
            }
        }

        return 0;
    }

    $st3 = $db->prepare('SELECT id FROM planilla_partido WHERE torneo_id = ? AND categoria_id = ? AND club_local_id = ? AND club_visitante_id = ? AND (partido_id IS NULL OR partido_id = 0) LIMIT 1');
    if (!$st3) {
        return 0;
    }
    $st3->bind_param('iiii', $torneo_id, $categoria_id, $club_local_id, $club_visitante_id);
    $st3->execute();
    $res3 = $st3->get_result();
    if ($res3 && $row3 = $res3->fetch_assoc()) {
        return (int) $row3['id'];
    }

    return 0;
}

/**
 * OLIMPIA y SOL DE ORO compiten en división B: si el partido enlazado a la planilla es otro cruce
 * (zona mal tomada desde partidos.zona_id), las incidencias deben quedar con la zona B del torneo.
 *
 * @return int|null zona_id a grabar (null = sin zona)
 */
function fadi_planilla_zona_id_para_incidencia($db, int $torneo_id, ?int $club_id, ?int $zona_desde_partido): ?int
{
    static $clubes_division_b = null;
    static $zona_b_por_torneo = [];

    if ($clubes_division_b === null) {
        $clubes_division_b = [];
        $r = $db->query("SELECT id FROM clubes WHERE UPPER(TRIM(nombre)) IN ('OLIMPIA', 'SOL DE ORO')");
        if ($r) {
            while ($rw = $r->fetch_assoc()) {
                $clubes_division_b[(int) $rw['id']] = true;
            }
        }
    }

    if ($club_id === null || $club_id <= 0 || !isset($clubes_division_b[$club_id])) {
        return $zona_desde_partido;
    }

    if (!array_key_exists($torneo_id, $zona_b_por_torneo)) {
        $st = $db->prepare(
            'SELECT id FROM zonas_torneo WHERE torneo_id = ? AND UPPER(TRIM(nombre)) IN (\'B\', \'DIVISION B\', \'DIVISIÓN B\') ORDER BY id LIMIT 1'
        );
        $zona_b_por_torneo[$torneo_id] = null;
        if ($st) {
            $st->bind_param('i', $torneo_id);
            $st->execute();
            $res = $st->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                $zona_b_por_torneo[$torneo_id] = (int) $row['id'];
            }
        }
    }

    $zb = $zona_b_por_torneo[$torneo_id];

    return ($zb !== null && $zb > 0) ? $zb : $zona_desde_partido;
}

/**
 * Regenera filas origen=planilla en planilla_incidencia_detalle desde planilla_linea.
 */
function fadi_planilla_sincronizar_incidencias_detalle($db, int $planilla_partido_id): void
{
    if (!fadi_planilla_tabla_incidencias_detalle($db) || $planilla_partido_id <= 0) {
        return;
    }

    $db->query('DELETE FROM planilla_incidencia_detalle WHERE planilla_partido_id = ' . (int) $planilla_partido_id . " AND origen = 'planilla'");

    $rmeta = $db->query(
        'SELECT pp.torneo_id, pp.partido_id, pp.categoria_id, pp.fecha_partido AS pp_fecha,
                DATE(ff.fecha_partido) AS ff_fecha, ff.numero_fecha, p.zona_id
         FROM planilla_partido pp
         LEFT JOIN partidos p ON p.id = pp.partido_id
         LEFT JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
         WHERE pp.id = ' . (int) $planilla_partido_id . ' LIMIT 1'
    );
    if (!$rmeta || $rmeta->num_rows === 0) {
        return;
    }
    $meta = $rmeta->fetch_assoc();
    $torneo_id = (int) ($meta['torneo_id'] ?? 0);
    $partido_id = isset($meta['partido_id']) && $meta['partido_id'] !== null && (int) $meta['partido_id'] > 0 ? (int) $meta['partido_id'] : null;
    $categoria_id = (int) ($meta['categoria_id'] ?? 0);
    $fecha_sql = 'NULL';
    $ff = $meta['ff_fecha'] ?? null;
    if ($ff !== null && $ff !== '' && $ff !== '0000-00-00') {
        $fecha_sql = "'" . $db->escape(substr((string) $ff, 0, 10)) . "'";
    } else {
        $ppf = $meta['pp_fecha'] ?? null;
        if ($ppf !== null && $ppf !== '' && $ppf !== '0000-00-00') {
            $fecha_sql = "'" . $db->escape(substr((string) $ppf, 0, 10)) . "'";
        }
    }
    $num_fecha = isset($meta['numero_fecha']) && $meta['numero_fecha'] !== null && $meta['numero_fecha'] !== ''
        ? (int) $meta['numero_fecha'] : null;
    $num_sql = $num_fecha !== null ? (string) $num_fecha : 'NULL';
    $zona_id_partido = isset($meta['zona_id']) && $meta['zona_id'] !== null && (int) $meta['zona_id'] > 0 ? (int) $meta['zona_id'] : null;
    $partido_sql = $partido_id !== null ? (string) $partido_id : 'NULL';

    $rline = $db->query(
        'SELECT pl.fichaje_id, pl.goles, pl.mano, pl.amarillas, pl.roja, f.persona_id, f.club_id
         FROM planilla_linea pl
         INNER JOIN fichajes_torneo f ON f.id = pl.fichaje_id
         WHERE pl.planilla_partido_id = ' . (int) $planilla_partido_id
    );
    if (!$rline) {
        return;
    }

    while ($row = $rline->fetch_assoc()) {
        $fid = (int) $row['fichaje_id'];
        $persona_id = (int) ($row['persona_id'] ?? 0);
        if ($persona_id <= 0) {
            continue;
        }
        $club_id = isset($row['club_id']) && $row['club_id'] !== null ? (int) $row['club_id'] : null;
        $club_sql = $club_id !== null && $club_id > 0 ? (string) $club_id : 'NULL';

        $zona_eff = fadi_planilla_zona_id_para_incidencia($db, $torneo_id, $club_id, $zona_id_partido);
        $zona_sql = $zona_eff !== null && $zona_eff > 0 ? (string) $zona_eff : 'NULL';

        $goles = max(0, (int) ($row['goles'] ?? 0));
        $mano = max(0, (int) ($row['mano'] ?? 0));
        $amarillas = max(0, (int) ($row['amarillas'] ?? 0));
        $roja = (int) ($row['roja'] ?? 0) > 0 ? 1 : 0;

        $push = function ($tipo, $cant) use ($db, $torneo_id, $partido_sql, $planilla_partido_id, $fecha_sql, $num_sql, $zona_sql, $categoria_id, $fid, $persona_id, $club_sql) {
            if ($cant <= 0) {
                return;
            }
            $tipo_esc = $db->escape($tipo);
            $sql = "INSERT INTO planilla_incidencia_detalle (torneo_id, partido_id, planilla_partido_id, fecha_partido, numero_fecha, zona_id, categoria_id, fichaje_id, persona_id, club_id, tipo, cantidad, origen) VALUES ("
                . (int) $torneo_id . ", {$partido_sql}, " . (int) $planilla_partido_id . ", {$fecha_sql}, {$num_sql}, {$zona_sql}, "
                . (int) $categoria_id . ', ' . (int) $fid . ', ' . (int) $persona_id . ", {$club_sql}, '{$tipo_esc}', " . (int) $cant . ", 'planilla')";
            $db->query($sql);
        };

        $push('gol', $goles);
        $push('gol_mano', $mano);
        $push('amarilla', $amarillas);
        $push('roja', $roja);
    }
}
