<?php
/**
 * Criterios de desempate configurables por torneo (tabla torneos_desempate_criterios).
 * Incluye enfrentamiento directo (mini-liga 2+ equipos): solo puntos de mini-liga;
 * si empatan en puntos, no se usa DG/GF ahí — sigue el siguiente criterio del torneo.
 */

/** @return array<string, string> código => etiqueta */
function fadi_desempate_catalogo_criterios(): array
{
    return [
        'PUNTOS_NETOS' => 'Puntos netos (puntos − descuentos del ámbito de la tabla)',
        'PUNTOS_BRUTOS' => 'Puntos brutos (solo posiciones, sin restar descuentos)',
        'DIFERENCIA_GOLES' => 'Diferencia de goles',
        'GOLES_FAVOR' => 'Goles a favor',
        'PARTIDOS_GANADOS' => 'Partidos ganados',
        'MENOS_PARTIDOS_PERDIDOS' => 'Menos partidos perdidos',
        'ENFRENTAMIENTO_DIRECTO' => 'Enfrentamiento entre empatados (puntos en partidos entre ellos)',
        'MENOS_DESCUENTO_CATEGORIA' => 'Menos puntos de descuento en la categoría (esta tabla)',
        'MENOS_DESCUENTO_GENERAL' => 'Menos descuentos de tabla general (oficiales + cat. de las 6)',
        'MENOS_DESCUENTO_PROMOCIONAL' => 'Menos descuentos de tabla promocional',
    ];
}

/** @return list<string> */
function fadi_desempate_criterios_default(): array
{
    return ['PUNTOS_NETOS', 'DIFERENCIA_GOLES', 'GOLES_FAVOR'];
}

/**
 * IDs categorías general / promocional (misma regla que index/tablas).
 *
 * @param mixed $db Database|\mysqli
 * @return array{0: list<int>, 1: list<int>}
 */
function fadi_desempate_ids_general_promo_desde_db($db): array
{
    $categorias = [];
    $r = $db->query('SELECT id FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC');
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $categorias[] = (int) $row['id'];
        }
    }
    $total = count($categorias);
    $ids_general = [];
    for ($i = 0; $i < min(6, $total); $i++) {
        $ids_general[] = $categorias[$i];
    }
    $ids_promo = [];
    for ($i = max(0, $total - 2); $i < $total; $i++) {
        $ids_promo[] = $categorias[$i];
    }

    return [$ids_general, $ids_promo];
}

/**
 * @param mixed $db
 * @return list<string>
 */
function fadi_desempate_criterios_torneo($db, int $torneo_id): array
{
    $torneo_id = (int) $torneo_id;
    $chk = $db->query("SHOW TABLES LIKE 'torneos_desempate_criterios'");
    if (!$chk || $chk->num_rows === 0) {
        return fadi_desempate_criterios_default();
    }
    $r = $db->query("SELECT criterio FROM torneos_desempate_criterios WHERE torneo_id = $torneo_id ORDER BY orden ASC");
    if (!$r || $r->num_rows === 0) {
        return fadi_desempate_criterios_default();
    }
    $out = [];
    while ($row = $r->fetch_assoc()) {
        $c = (string) $row['criterio'];
        if ($c !== '') {
            $out[] = $c;
        }
    }

    return $out !== [] ? $out : fadi_desempate_criterios_default();
}

/**
 * @return list<int>
 */
function fadi_desempate_normalizar_zona_ids(array $ctx, int $zona_id_param): array
{
    $zids = [];
    if (!empty($ctx['zona_ids']) && is_array($ctx['zona_ids'])) {
        $zids = array_values(array_unique(array_map('intval', array_filter($ctx['zona_ids'], static function ($z) {
            return (int) $z > 0;
        }))));
    }
    if ($zids === [] && $zona_id_param > 0) {
        $zids = [$zona_id_param];
    }

    return $zids;
}

/**
 * $ctx: contexto (categoria|general|promocional), categoria_id?, ids_general, ids_promocional
 * Opcional: zona_ids (varias divisiones), agrupar_por club|equipo (por defecto equipo).
 *
 * @param array<int, array<string, mixed>> $filas
 * @param mixed $db
 */
function fadi_desempate_ordenar_filas(array &$filas, $db, int $torneo_id, int $zona_id, array $ctx): void
{
    if ($filas === []) {
        return;
    }
    $criterios = fadi_desempate_criterios_torneo($db, $torneo_id);
    $torneo_id = (int) $torneo_id;
    $zona_id = (int) $zona_id;
    $ctx['torneo_id'] = $torneo_id;
    $zona_ids = fadi_desempate_normalizar_zona_ids($ctx, $zona_id);
    $ctx['zona_ids'] = $zona_ids;
    if ($zona_ids !== []) {
        $ctx['zona_id'] = $zona_ids[0];
    } else {
        $ctx['zona_id'] = $zona_id;
    }
    if ($zona_ids === []) {
        return;
    }
    fadi_desempate_enriquecer_descuentos_extra($filas, $db, $ctx, $criterios);
    $groups = [array_values($filas)];
    foreach ($criterios as $crit) {
        if (!isset(fadi_desempate_catalogo_criterios()[$crit])) {
            continue;
        }
        $new_groups = [];
        foreach ($groups as $g) {
            if (count($g) <= 1) {
                $new_groups[] = $g;
                continue;
            }
            $sorted = fadi_desempate_sort_group_one_criterion($g, $crit, $db, $ctx);
            $chunks = fadi_desempate_split_runs_equal($sorted, $crit, $ctx, $db);
            foreach ($chunks as $ch) {
                $new_groups[] = $ch;
            }
        }
        $groups = $new_groups;
    }
    $filas = [];
    foreach ($groups as $g) {
        foreach ($g as $row) {
            $filas[] = $row;
        }
    }
}

/**
 * @param array<int, array<string, mixed>> $filas
 * @param mixed $db
 */
function fadi_desempate_enriquecer_descuentos_extra(array &$filas, $db, array $ctx, array $criterios): void
{
    $need_gen = in_array('MENOS_DESCUENTO_GENERAL', $criterios, true);
    $need_promo = in_array('MENOS_DESCUENTO_PROMOCIONAL', $criterios, true);
    $torneo_id = (int) $ctx['torneo_id'];
    $zona_ids = $ctx['zona_ids'] ?? [];
    if ($zona_ids === []) {
        return;
    }
    $zin = implode(',', array_map('intval', $zona_ids));
    $ids_general = $ctx['ids_general'] ?? [];
    $ids_promo = $ctx['ids_promocional'] ?? [];
    $agrupar = $ctx['agrupar_por'] ?? 'equipo';

    $map_gen = [];
    if ($need_gen && $ids_general !== []) {
        $in = implode(',', array_map('intval', $ids_general));
        if ($agrupar === 'club') {
            $sql = "SELECT e.club_id, COALESCE(SUM(d.puntos_descuento),0) AS dto FROM descuentos d
                INNER JOIN equipos_torneo e ON d.equipo_id = e.id AND e.torneo_id = $torneo_id
                WHERE d.torneo_id = $torneo_id AND d.zona_id IN ($zin)
                AND (d.tipo = 'oficiales' OR (d.tipo = 'categoria' AND d.categoria_id IN ($in)))
                GROUP BY e.club_id";
            $r = $db->query($sql);
            if ($r) {
                while ($row = $r->fetch_assoc()) {
                    $map_gen[(int) $row['club_id']] = (int) $row['dto'];
                }
            }
        } else {
            $sql = "SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos
                WHERE torneo_id = $torneo_id AND zona_id IN ($zin)
                AND (tipo = 'oficiales' OR (tipo = 'categoria' AND categoria_id IN ($in)))
                GROUP BY equipo_id";
            $r = $db->query($sql);
            if ($r) {
                while ($row = $r->fetch_assoc()) {
                    $map_gen[(int) $row['equipo_id']] = (int) $row['dto'];
                }
            }
        }
    }
    $map_promo = [];
    if ($need_promo && $ids_promo !== []) {
        $in = implode(',', array_map('intval', $ids_promo));
        if ($agrupar === 'club') {
            $sql = "SELECT e.club_id, COALESCE(SUM(d.puntos_descuento),0) AS dto FROM descuentos d
                INNER JOIN equipos_torneo e ON d.equipo_id = e.id AND e.torneo_id = $torneo_id
                WHERE d.torneo_id = $torneo_id AND d.zona_id IN ($zin)
                AND (d.tipo = 'promocional' OR (d.tipo = 'categoria' AND d.categoria_id IN ($in)))
                GROUP BY e.club_id";
            $r = $db->query($sql);
            if ($r) {
                while ($row = $r->fetch_assoc()) {
                    $map_promo[(int) $row['club_id']] = (int) $row['dto'];
                }
            }
        } else {
            $sql = "SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos
                WHERE torneo_id = $torneo_id AND zona_id IN ($zin)
                AND (tipo = 'promocional' OR (tipo = 'categoria' AND categoria_id IN ($in)))
                GROUP BY equipo_id";
            $r = $db->query($sql);
            if ($r) {
                while ($row = $r->fetch_assoc()) {
                    $map_promo[(int) $row['equipo_id']] = (int) $row['dto'];
                }
            }
        }
    }
    foreach ($filas as $i => $row) {
        if ($need_gen) {
            if ($agrupar === 'club') {
                $cid = (int) ($row['club_id'] ?? 0);
                $filas[$i]['_dto_general'] = $map_gen[$cid] ?? 0;
            } else {
                $eid = (int) ($row['equipo_id'] ?? 0);
                $filas[$i]['_dto_general'] = $map_gen[$eid] ?? 0;
            }
        }
        if ($need_promo) {
            if ($agrupar === 'club') {
                $cid = (int) ($row['club_id'] ?? 0);
                $filas[$i]['_dto_promo'] = $map_promo[$cid] ?? 0;
            } else {
                $eid = (int) ($row['equipo_id'] ?? 0);
                $filas[$i]['_dto_promo'] = $map_promo[$eid] ?? 0;
            }
        }
    }
}

/** @return list<int> */
function fadi_desempate_categorias_para_mini(array $ctx): array
{
    $ctxn = $ctx['contexto'] ?? 'categoria';
    if ($ctxn === 'general') {
        return $ctx['ids_general'] ?? [];
    }
    if ($ctxn === 'promocional') {
        return $ctx['ids_promocional'] ?? [];
    }
    $cid = (int) ($ctx['categoria_id'] ?? 0);

    return $cid > 0 ? [$cid] : [];
}

/**
 * Mini-liga: solo partidos entre equipos del conjunto, categorías según contexto.
 * Puntos: victoria 2, empate 1 (igual que actualizar_posiciones).
 *
 * @param mixed $db
 * @param list<int> $zona_ids
 * @param list<int> $equipo_ids
 * @param list<int> $categoria_ids
 * @return array<int, array{pts: int, gf: int, gc: int, dg: int}>
 */
function fadi_desempate_mini_liga_entre_equipos($db, int $torneo_id, array $zona_ids, array $equipo_ids, array $categoria_ids): array
{
    $equipo_ids = array_values(array_unique(array_map('intval', array_filter($equipo_ids))));
    $categoria_ids = array_values(array_unique(array_map('intval', array_filter($categoria_ids))));
    $zona_ids = array_values(array_unique(array_map('intval', array_filter($zona_ids))));
    if (count($equipo_ids) < 2 || $categoria_ids === [] || $zona_ids === []) {
        $empty = [];
        foreach ($equipo_ids as $e) {
            $empty[$e] = ['pts' => 0, 'gf' => 0, 'gc' => 0, 'dg' => 0];
        }

        return $empty;
    }
    $torneo_id = (int) $torneo_id;
    $in_z = implode(',', $zona_ids);
    $in_eq = implode(',', $equipo_ids);
    $in_cat = implode(',', $categoria_ids);

    $sql = "SELECT equipo_local_id, equipo_visitante_id, goles_local, goles_visitante
        FROM partidos
        WHERE torneo_id = $torneo_id AND zona_id IN ($in_z)
        AND categoria_id IN ($in_cat)
        AND jugado = 1 AND goles_local IS NOT NULL AND goles_visitante IS NOT NULL
        AND equipo_local_id IN ($in_eq) AND equipo_visitante_id IN ($in_eq)";

    $stats = [];
    foreach ($equipo_ids as $e) {
        $stats[$e] = ['pts' => 0, 'gf' => 0, 'gc' => 0, 'dg' => 0];
    }
    $res = $db->query($sql);
    if (!$res) {
        return $stats;
    }
    while ($row = $res->fetch_assoc()) {
        $gl = (int) $row['goles_local'];
        $gv = (int) $row['goles_visitante'];
        $lid = (int) $row['equipo_local_id'];
        $vid = (int) $row['equipo_visitante_id'];
        $stats[$lid]['gf'] += $gl;
        $stats[$lid]['gc'] += $gv;
        $stats[$vid]['gf'] += $gv;
        $stats[$vid]['gc'] += $gl;
        if ($gl > $gv) {
            $stats[$lid]['pts'] += 2;
        } elseif ($gl < $gv) {
            $stats[$vid]['pts'] += 2;
        } else {
            $stats[$lid]['pts'] += 1;
            $stats[$vid]['pts'] += 1;
        }
    }
    foreach ($stats as $eid => $s) {
        $stats[$eid]['dg'] = $s['gf'] - $s['gc'];
    }

    return $stats;
}

/**
 * Suma la mini-liga por club (todos los equipos del club en las zonas indicadas).
 *
 * @param list<int> $zona_ids
 * @param list<int> $club_ids
 * @param list<int> $categoria_ids
 * @return array<int, array{pts: int, gf: int, gc: int, dg: int}>
 */
function fadi_desempate_mini_liga_entre_clubes($db, int $torneo_id, array $zona_ids, array $club_ids, array $categoria_ids): array
{
    $club_ids = array_values(array_unique(array_map('intval', array_filter($club_ids))));
    $zona_ids = array_values(array_unique(array_map('intval', array_filter($zona_ids))));
    $categoria_ids = array_values(array_unique(array_map('intval', array_filter($categoria_ids))));
    $by_club = [];
    foreach ($club_ids as $cid) {
        $by_club[$cid] = ['pts' => 0, 'gf' => 0, 'gc' => 0, 'dg' => 0];
    }
    if (count($club_ids) < 2 || $categoria_ids === [] || $zona_ids === []) {
        return $by_club;
    }
    $torneo_id = (int) $torneo_id;
    $zin = implode(',', $zona_ids);
    $cin = implode(',', $club_ids);
    $sql = "SELECT e.id AS equipo_id, e.club_id FROM equipos_torneo e
        WHERE e.torneo_id = $torneo_id AND e.zona_id IN ($zin) AND e.club_id IN ($cin)";
    $res = $db->query($sql);
    $equipo_ids = [];
    $eq_club = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $eid = (int) $row['equipo_id'];
            $equipo_ids[] = $eid;
            $eq_club[$eid] = (int) $row['club_id'];
        }
    }
    $per_eq = fadi_desempate_mini_liga_entre_equipos($db, $torneo_id, $zona_ids, $equipo_ids, $categoria_ids);
    foreach ($per_eq as $eid => $s) {
        $cid = $eq_club[$eid] ?? 0;
        if ($cid < 1 || !isset($by_club[$cid])) {
            continue;
        }
        $by_club[$cid]['pts'] += $s['pts'];
        $by_club[$cid]['gf'] += $s['gf'];
        $by_club[$cid]['gc'] += $s['gc'];
    }
    foreach ($by_club as $cid => $s) {
        $by_club[$cid]['dg'] = $s['gf'] - $s['gc'];
    }

    return $by_club;
}

/**
 * @param array<int, array<string, mixed>> $g
 * @param mixed $db
 * @return array<int, array<string, mixed>>
 */
function fadi_desempate_sort_group_one_criterion(array $g, string $crit, $db, array $ctx): array
{
    if ($crit === 'ENFRENTAMIENTO_DIRECTO') {
        $zona_ids = $ctx['zona_ids'] ?? [];
        if ($zona_ids === []) {
            return $g;
        }
        $cats = fadi_desempate_categorias_para_mini($ctx);
        $agrupar = $ctx['agrupar_por'] ?? 'equipo';
        if ($agrupar === 'club') {
            $club_ids = [];
            foreach ($g as $row) {
                $club_ids[] = (int) ($row['club_id'] ?? 0);
            }
            $club_ids = array_values(array_unique(array_filter($club_ids)));
            $mini = fadi_desempate_mini_liga_entre_clubes($db, (int) $ctx['torneo_id'], $zona_ids, $club_ids, $cats);
            usort($g, static function ($a, $b) use ($mini) {
                $ca = (int) ($a['club_id'] ?? 0);
                $cb = (int) ($b['club_id'] ?? 0);
                $ma = $mini[$ca] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];
                $mb = $mini[$cb] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];

                return $mb['pts'] <=> $ma['pts'];
            });
        } else {
            $ids = [];
            foreach ($g as $row) {
                $ids[] = (int) ($row['equipo_id'] ?? 0);
            }
            $mini = fadi_desempate_mini_liga_entre_equipos($db, (int) $ctx['torneo_id'], $zona_ids, $ids, $cats);
            usort($g, static function ($a, $b) use ($mini) {
                $ea = (int) ($a['equipo_id'] ?? 0);
                $eb = (int) ($b['equipo_id'] ?? 0);
                $ma = $mini[$ea] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];
                $mb = $mini[$eb] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];

                return $mb['pts'] <=> $ma['pts'];
            });
        }

        return $g;
    }

    usort($g, static function ($a, $b) use ($crit) {
        return fadi_desempate_cmp_scalar_crit($a, $b, $crit);
    });

    return $g;
}

/**
 * Para usort($a,$b): retorno negativo implica que $a va antes (mejor posición).
 * Criterios “mayor mejor”: puntos, DG, etc.
 * “Menor mejor”: descuentos, partidos perdidos.
 */
function fadi_desempate_cmp_scalar_crit(array $a, array $b, string $crit): int
{
    $va = fadi_desempate_valor_scalar($a, $crit);
    $vb = fadi_desempate_valor_scalar($b, $crit);
    $menor_mejor = strpos($crit, 'MENOS_DESCUENTO') === 0 || $crit === 'MENOS_PARTIDOS_PERDIDOS';
    if ($menor_mejor) {
        return $va <=> $vb;
    }

    return $vb <=> $va;
}

function fadi_desempate_valor_scalar(array $row, string $crit): int
{
    switch ($crit) {
        case 'PUNTOS_NETOS':
            return (int) ($row['puntos_net'] ?? $row['puntos'] ?? 0);
        case 'PUNTOS_BRUTOS':
            return (int) ($row['puntos'] ?? 0);
        case 'DIFERENCIA_GOLES':
            return (int) ($row['diferencia_goles'] ?? $row['DG'] ?? 0);
        case 'GOLES_FAVOR':
            return (int) ($row['goles_a_favor'] ?? $row['GF'] ?? 0);
        case 'PARTIDOS_GANADOS':
            return (int) ($row['partidos_ganados'] ?? $row['PG'] ?? 0);
        case 'MENOS_PARTIDOS_PERDIDOS':
            return (int) ($row['partidos_perdidos'] ?? $row['PP'] ?? 0);
        case 'MENOS_DESCUENTO_CATEGORIA':
            return (int) ($row['dto'] ?? 0);
        case 'MENOS_DESCUENTO_GENERAL':
            return (int) ($row['_dto_general'] ?? 0);
        case 'MENOS_DESCUENTO_PROMOCIONAL':
            return (int) ($row['_dto_promo'] ?? 0);
        default:
            return 0;
    }
}

/**
 * @param array<int, array<string, mixed>> $sorted
 * @param mixed $db
 * @return list<array<int, array<string, mixed>>>
 */
function fadi_desempate_split_runs_equal(array $sorted, string $crit, array $ctx, $db): array
{
    if ($sorted === []) {
        return [];
    }
    if ($crit === 'ENFRENTAMIENTO_DIRECTO') {
        $zona_ids = $ctx['zona_ids'] ?? [];
        $cats = fadi_desempate_categorias_para_mini($ctx);
        $agrupar = $ctx['agrupar_por'] ?? 'equipo';
        if ($zona_ids === []) {
            $mini = null;
        } elseif ($agrupar === 'club') {
            $club_ids = array_map(static function ($row) {
                return (int) ($row['club_id'] ?? 0);
            }, $sorted);
            $club_ids = array_values(array_unique(array_filter($club_ids)));
            $mini = fadi_desempate_mini_liga_entre_clubes(
                $db,
                (int) ($ctx['torneo_id'] ?? 0),
                $zona_ids,
                $club_ids,
                $cats
            );
        } else {
            $ids = array_map(static function ($row) {
                return (int) ($row['equipo_id'] ?? 0);
            }, $sorted);
            $mini = fadi_desempate_mini_liga_entre_equipos(
                $db,
                (int) ($ctx['torneo_id'] ?? 0),
                $zona_ids,
                $ids,
                $cats
            );
        }
    } else {
        $mini = null;
    }
    $out = [];
    $cur = [$sorted[0]];
    for ($i = 1, $n = count($sorted); $i < $n; $i++) {
        $eq = fadi_desempate_fila_igual_criterio($sorted[$i - 1], $sorted[$i], $crit, $mini, $ctx['agrupar_por'] ?? 'equipo');
        if ($eq) {
            $cur[] = $sorted[$i];
        } else {
            $out[] = $cur;
            $cur = [$sorted[$i]];
        }
    }
    $out[] = $cur;

    return $out;
}

function fadi_desempate_fila_igual_criterio(array $a, array $b, string $crit, ?array $mini, string $agrupar = 'equipo'): bool
{
    if ($crit === 'ENFRENTAMIENTO_DIRECTO' && $mini !== null) {
        if ($agrupar === 'club') {
            $ca = (int) ($a['club_id'] ?? 0);
            $cb = (int) ($b['club_id'] ?? 0);
            $ma = $mini[$ca] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];
            $mb = $mini[$cb] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];

            return $ma['pts'] === $mb['pts'];
        }
        $ea = (int) ($a['equipo_id'] ?? 0);
        $eb = (int) ($b['equipo_id'] ?? 0);
        $ma = $mini[$ea] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];
        $mb = $mini[$eb] ?? ['pts' => 0, 'dg' => 0, 'gf' => 0];

        return $ma['pts'] === $mb['pts'];
    }

    return fadi_desempate_valor_scalar($a, $crit) === fadi_desempate_valor_scalar($b, $crit);
}
