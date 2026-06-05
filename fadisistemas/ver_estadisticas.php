<?php
/**
 * Estadísticas del torneo - Página pública (sin login)
 * Campaña por club, tabla por localía, etc.
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/fadi_format_tablas.php';
require_once 'includes/fadi_desempate.php';

$db = Database::getInstance();

$torneo_activo = null;
$r_t = $db->query("SELECT * FROM torneos WHERE activo = 1 LIMIT 1");
if ($r_t && $r_t->num_rows > 0) {
    $torneo_activo = $r_t->fetch_assoc();
}

$todos_torneos = [];
$r_todos = $db->query("SELECT * FROM torneos ORDER BY `año` DESC, id DESC");
if ($r_todos) while ($t = $r_todos->fetch_assoc()) $todos_torneos[] = $t;

$torneo_mostrar = $torneo_activo;
$torneo_id_get = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if ($torneo_id_get > 0) {
    foreach ($todos_torneos as $t) {
        if ((int)$t['id'] === $torneo_id_get) { $torneo_mostrar = $t; break; }
    }
}

$zonas = [];
if ($torneo_mostrar) {
    $r = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = " . (int)$torneo_mostrar['id'] . " AND nombre != 'F' ORDER BY nombre");
    if ($r) while ($z = $r->fetch_assoc()) $zonas[] = $z;
}

// Categorías activas (para tabla general = primeras 6, promocional = últimas 2)
$categorias = [];
$r_cat = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
if ($r_cat) while ($c = $r_cat->fetch_assoc()) $categorias[] = $c;
$total_cat = count($categorias);
$ids_general = [];
$ids_promocional = [];
for ($i = 0; $i < min(6, $total_cat); $i++) {
    $ids_general[] = (int)$categorias[$i]['id'];
}
for ($i = max(0, $total_cat - 2); $i < $total_cat; $i++) {
    $ids_promocional[] = (int)$categorias[$i]['id'];
}
$ids_general_str = !empty($ids_general) ? implode(',', $ids_general) : '';
$ids_promocional_str = !empty($ids_promocional) ? implode(',', $ids_promocional) : '';

// Tabla general y tabla promocional de TODAS las divisiones juntas (top 20 por club)
$tabla_general_todas = [];
$tabla_promocional_todas = [];
if ($torneo_mostrar && !empty($zonas) && $ids_general_str) {
    $torneo_id_est = (int)$torneo_mostrar['id'];
    $todas_zonas_ids = array_map('intval', array_column($zonas, 'id'));
    $zonas_in = implode(',', $todas_zonas_ids);

    // General: sumar posiciones por club en todas las zonas, categorías oficiales (primeras 6)
    $sql_gen = "SELECT e.club_id, c.nombre as club_nombre,
        GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') AS divisiones,
        SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados,
        SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos,
        SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra,
        SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos
        FROM posiciones p
        INNER JOIN equipos_torneo e ON p.equipo_id = e.id
        INNER JOIN clubes c ON e.club_id = c.id
        INNER JOIN zonas_torneo z ON p.zona_id = z.id
        WHERE p.torneo_id = $torneo_id_est AND p.zona_id IN ($zonas_in) AND p.categoria_id IN ($ids_general_str)
        AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
        GROUP BY e.club_id, c.nombre
        ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
    $res_gen = $db->query($sql_gen);
    if ($res_gen) {
        while ($row = $res_gen->fetch_assoc()) $tabla_general_todas[] = $row;
    }
    // Descuentos por club (suma de todos los equipos del club en el torneo, tipo oficiales o categoría general)
    $ids_general_dto = !empty($ids_general) ? implode(',', $ids_general) : '0';
    $rd_gen = $db->query("SELECT e.club_id, COALESCE(SUM(d.puntos_descuento),0) AS dto
        FROM descuentos d
        INNER JOIN equipos_torneo e ON d.equipo_id = e.id AND e.torneo_id = $torneo_id_est
        WHERE d.torneo_id = $torneo_id_est AND d.zona_id IN ($zonas_in)
        AND (d.tipo = 'oficiales' OR (d.tipo = 'categoria' AND d.categoria_id IN ($ids_general_dto)))
        GROUP BY e.club_id");
    $dto_por_club_gen = [];
    if ($rd_gen) while ($x = $rd_gen->fetch_assoc()) $dto_por_club_gen[(int)$x['club_id']] = (int)$x['dto'];
    foreach ($tabla_general_todas as $i => $row) {
        $tabla_general_todas[$i]['dto'] = isset($dto_por_club_gen[(int)$row['club_id']]) ? $dto_por_club_gen[(int)$row['club_id']] : 0;
        $tabla_general_todas[$i]['puntos_net'] = (int)$row['puntos'] - $tabla_general_todas[$i]['dto'];
    }
    fadi_desempate_ordenar_filas($tabla_general_todas, $db, $torneo_id_est, 0, [
        'zona_ids' => $todas_zonas_ids,
        'agrupar_por' => 'club',
        'contexto' => 'general',
        'ids_general' => $ids_general,
        'ids_promocional' => $ids_promocional,
    ]);
    // Lista completa; en la vista se muestran Top 20 y botón "Ver todas"
}
if ($torneo_mostrar && !empty($zonas) && $ids_promocional_str) {
    $torneo_id_est = (int)$torneo_mostrar['id'];
    $todas_zonas_ids = array_map('intval', array_column($zonas, 'id'));
    $zonas_in = implode(',', $todas_zonas_ids);

    $sql_prom = "SELECT e.club_id, c.nombre as club_nombre,
        GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') AS divisiones,
        SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados,
        SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos,
        SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra,
        SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos
        FROM posiciones p
        INNER JOIN equipos_torneo e ON p.equipo_id = e.id
        INNER JOIN clubes c ON e.club_id = c.id
        INNER JOIN zonas_torneo z ON p.zona_id = z.id
        WHERE p.torneo_id = $torneo_id_est AND p.zona_id IN ($zonas_in) AND p.categoria_id IN ($ids_promocional_str)
        AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
        GROUP BY e.club_id, c.nombre
        ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
    $res_prom = $db->query($sql_prom);
    if ($res_prom) {
        while ($row = $res_prom->fetch_assoc()) $tabla_promocional_todas[] = $row;
    }
    $ids_prom_dto = !empty($ids_promocional) ? implode(',', $ids_promocional) : '0';
    $rd_prom = $db->query("SELECT e.club_id, COALESCE(SUM(d.puntos_descuento),0) AS dto
        FROM descuentos d
        INNER JOIN equipos_torneo e ON d.equipo_id = e.id AND e.torneo_id = $torneo_id_est
        WHERE d.torneo_id = $torneo_id_est AND d.zona_id IN ($zonas_in)
        AND (d.tipo = 'promocional' OR (d.tipo = 'categoria' AND d.categoria_id IN ($ids_prom_dto)))
        GROUP BY e.club_id");
    $dto_por_club_prom = [];
    if ($rd_prom) while ($x = $rd_prom->fetch_assoc()) $dto_por_club_prom[(int)$x['club_id']] = (int)$x['dto'];
    foreach ($tabla_promocional_todas as $i => $row) {
        $tabla_promocional_todas[$i]['dto'] = isset($dto_por_club_prom[(int)$row['club_id']]) ? $dto_por_club_prom[(int)$row['club_id']] : 0;
        $tabla_promocional_todas[$i]['puntos_net'] = (int)$row['puntos'] - $tabla_promocional_todas[$i]['dto'];
    }
    fadi_desempate_ordenar_filas($tabla_promocional_todas, $db, $torneo_id_est, 0, [
        'zona_ids' => $todas_zonas_ids,
        'agrupar_por' => 'club',
        'contexto' => 'promocional',
        'ids_general' => $ids_general,
        'ids_promocional' => $ids_promocional,
    ]);
    // Lista completa; en la vista se muestran Top 20 y botón "Ver todas"
}

// Tabla por categoría (una sola) todas las divisiones juntas - para vista Tablas unificadas
$tabla_categoria_unificada = [];
$categoria_unificada_id = !empty($categorias) ? (int)$categorias[0]['id'] : 0;
if ($torneo_mostrar && !empty($zonas) && $categoria_unificada_id > 0) {
    $zonas_in_cat = implode(',', array_map('intval', array_column($zonas, 'id')));
    $torneo_id_cat = (int)$torneo_mostrar['id'];
    $sql_cat = "SELECT e.club_id, c.nombre as club_nombre,
        GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') AS divisiones,
        SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados,
        SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos,
        SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra,
        SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos
        FROM posiciones p
        INNER JOIN equipos_torneo e ON p.equipo_id = e.id
        INNER JOIN clubes c ON e.club_id = c.id
        INNER JOIN zonas_torneo z ON p.zona_id = z.id
        WHERE p.torneo_id = $torneo_id_cat AND p.zona_id IN ($zonas_in_cat) AND p.categoria_id = $categoria_unificada_id
        AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
        GROUP BY e.club_id, c.nombre
        ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
    $res_cat = $db->query($sql_cat);
    if ($res_cat) while ($row = $res_cat->fetch_assoc()) $tabla_categoria_unificada[] = $row;
    $rd_cat = $db->query("SELECT e.club_id, COALESCE(SUM(d.puntos_descuento),0) AS dto FROM descuentos d INNER JOIN equipos_torneo e ON d.equipo_id = e.id AND e.torneo_id = $torneo_id_cat WHERE d.torneo_id = $torneo_id_cat AND d.zona_id IN ($zonas_in_cat) AND d.tipo = 'categoria' AND d.categoria_id = $categoria_unificada_id GROUP BY e.club_id");
    $dto_cat = [];
    if ($rd_cat) while ($x = $rd_cat->fetch_assoc()) $dto_cat[(int)$x['club_id']] = (int)$x['dto'];
    foreach ($tabla_categoria_unificada as $i => $row) {
        $tabla_categoria_unificada[$i]['dto'] = isset($dto_cat[(int)$row['club_id']]) ? $dto_cat[(int)$row['club_id']] : 0;
        $tabla_categoria_unificada[$i]['puntos_net'] = (int)$row['puntos'] - $tabla_categoria_unificada[$i]['dto'];
    }
    $zonas_ids_cat = array_map('intval', array_column($zonas, 'id'));
    fadi_desempate_ordenar_filas($tabla_categoria_unificada, $db, $torneo_id_cat, 0, [
        'zona_ids' => $zonas_ids_cat,
        'agrupar_por' => 'club',
        'contexto' => 'categoria',
        'categoria_id' => $categoria_unificada_id,
        'ids_general' => $ids_general,
        'ids_promocional' => $ids_promocional,
    ]);
}

$zonas_ids = array_column($zonas, 'id');
$zona_default = !empty($zonas) ? (int)$zonas[0]['id'] : null;
$todas_juntas = false;
if (isset($_GET['zona_id']) && $_GET['zona_id'] !== '') {
    if ($_GET['zona_id'] === 'todas') {
        $zona_default = 'todas';
        $todas_juntas = true;
    } else {
    $zona_default = (int)$_GET['zona_id'];
    }
} elseif (!empty($zonas_ids)) {
    $cookie_div = isset($_COOKIE['fadi_division']) ? $_COOKIE['fadi_division'] : '';
    if ($cookie_div === 'todas') {
        $zona_default = 'todas';
        $todas_juntas = true;
    } elseif ($cookie_div && in_array((int)$cookie_div, $zonas_ids)) {
        $zona_default = (int)$cookie_div;
    }
}

$zona_seleccionada = null;
$campaña_por_club = [];
$tabla_local = [];
$tabla_visitante = [];
$tabla_local_oficial = [];
$tabla_local_promocional = [];
$tabla_visitante_oficial = [];
$tabla_visitante_promocional = [];
$club_seleccionado = null;
$campaña_fecha_x_fecha = [];
$promedio_gol_club_categoria = [];

if ($torneo_mostrar && $zona_default) {
    foreach ($zonas as $z) {
        if ((int)$z['id'] === (int)$zona_default) { $zona_seleccionada = $z; break; }
    }
    $club_id_get = isset($_GET['club_id']) ? (int)$_GET['club_id'] : 0;

    if ($zona_seleccionada) {
        $torneo_id = (int)$torneo_mostrar['id'];
        $zona_id = (int)$zona_seleccionada['id'];
        $total_partidos_jugados = 0;

        // Campaña por club: agregar posiciones por club_id (suma de todas las categorías)
        $sql_campaña = "SELECT e.club_id, c.nombre as club_nombre, c.escudo,
            SUM(p.partidos_jugados) as PJ, SUM(p.partidos_ganados) as PG, SUM(p.partidos_empatados) as PE, SUM(p.partidos_perdidos) as PP,
            SUM(p.goles_a_favor) as GF, SUM(p.goles_en_contra) as GC,
            SUM(p.goles_a_favor) - SUM(p.goles_en_contra) as DG, SUM(p.puntos) as puntos
            FROM posiciones p
            INNER JOIN equipos_torneo e ON p.equipo_id = e.id
            INNER JOIN clubes c ON e.club_id = c.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id
            AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, c.escudo
            ORDER BY puntos DESC, DG DESC, GF DESC";
        $res = $db->query($sql_campaña);
        if ($res) while ($row = $res->fetch_assoc()) $campaña_por_club[] = $row;
        usort($campaña_por_club, function($a, $b) { return strcasecmp($a['club_nombre'] ?? '', $b['club_nombre'] ?? ''); });

        // Tabla por localía: calcular desde partidos (solo jugados)
        // Por equipo: como local y como visitante
        $equipos_zona = [];
        $req_eq = $db->query("SELECT e.id, e.club_id, c.nombre FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'");
        if ($req_eq) while ($eq = $req_eq->fetch_assoc()) $equipos_zona[$eq['id']] = $eq;

        $stats_local_oficial = [];
        $stats_local_promocional = [];
        $stats_visitante_oficial = [];
        $stats_visitante_promocional = [];
        foreach ($equipos_zona as $eq_id => $eq) {
            $base = ['club_id'=>$eq['club_id'], 'nombre'=>$eq['nombre'], 'PJ'=>0, 'PG'=>0, 'PE'=>0, 'PP'=>0, 'GF'=>0, 'GC'=>0, 'puntos'=>0];
            $stats_local_oficial[$eq_id] = $base;
            $stats_local_promocional[$eq_id] = ['club_id'=>$eq['club_id'], 'nombre'=>$eq['nombre'], 'PJ'=>0, 'PG'=>0, 'PE'=>0, 'PP'=>0, 'GF'=>0, 'GC'=>0, 'puntos'=>0];
            $stats_visitante_oficial[$eq_id] = ['club_id'=>$eq['club_id'], 'nombre'=>$eq['nombre'], 'PJ'=>0, 'PG'=>0, 'PE'=>0, 'PP'=>0, 'GF'=>0, 'GC'=>0, 'puntos'=>0];
            $stats_visitante_promocional[$eq_id] = ['club_id'=>$eq['club_id'], 'nombre'=>$eq['nombre'], 'PJ'=>0, 'PG'=>0, 'PE'=>0, 'PP'=>0, 'GF'=>0, 'GC'=>0, 'puntos'=>0];
        }

        $ids_general_arr = $ids_general;
        $ids_promocional_arr = $ids_promocional;
        $total_partidos_jugados = 0;
        $partidos = $db->query("SELECT * FROM partidos WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND jugado = 1");
        if ($partidos) {
            while ($p = $partidos->fetch_assoc()) {
                $total_partidos_jugados++;
                $gl = (int)($p['goles_local'] ?? 0);
                $gv = (int)($p['goles_visitante'] ?? 0);
                $el = (int)$p['equipo_local_id'];
                $ev = (int)$p['equipo_visitante_id'];
                $cat_id = (int)($p['categoria_id'] ?? 0);
                $es_oficial = in_array($cat_id, $ids_general_arr);
                $es_promocional = in_array($cat_id, $ids_promocional_arr);

                if (!isset($stats_local_oficial[$el]) || !isset($stats_visitante_oficial[$ev])) continue;

                if ($es_oficial) {
                    $stats_local_oficial[$el]['PJ']++;
                    $stats_local_oficial[$el]['GF'] += $gl;
                    $stats_local_oficial[$el]['GC'] += $gv;
                    $stats_visitante_oficial[$ev]['PJ']++;
                    $stats_visitante_oficial[$ev]['GF'] += $gv;
                    $stats_visitante_oficial[$ev]['GC'] += $gl;
                if ($gl > $gv) {
                        $stats_local_oficial[$el]['PG']++; $stats_local_oficial[$el]['puntos'] += 2;
                        $stats_visitante_oficial[$ev]['PP']++;
                } elseif ($gl < $gv) {
                        $stats_local_oficial[$el]['PP']++;
                        $stats_visitante_oficial[$ev]['PG']++; $stats_visitante_oficial[$ev]['puntos'] += 2;
                } else {
                        $stats_local_oficial[$el]['PE']++; $stats_local_oficial[$el]['puntos']++;
                        $stats_visitante_oficial[$ev]['PE']++; $stats_visitante_oficial[$ev]['puntos']++;
                    }
                }
                if ($es_promocional) {
                    $stats_local_promocional[$el]['PJ']++;
                    $stats_local_promocional[$el]['GF'] += $gl;
                    $stats_local_promocional[$el]['GC'] += $gv;
                    $stats_visitante_promocional[$ev]['PJ']++;
                    $stats_visitante_promocional[$ev]['GF'] += $gv;
                    $stats_visitante_promocional[$ev]['GC'] += $gl;
                    if ($gl > $gv) {
                        $stats_local_promocional[$el]['PG']++; $stats_local_promocional[$el]['puntos'] += 2;
                        $stats_visitante_promocional[$ev]['PP']++;
                    } elseif ($gl < $gv) {
                        $stats_local_promocional[$el]['PP']++;
                        $stats_visitante_promocional[$ev]['PG']++; $stats_visitante_promocional[$ev]['puntos'] += 2;
                    } else {
                        $stats_local_promocional[$el]['PE']++; $stats_local_promocional[$el]['puntos']++;
                        $stats_visitante_promocional[$ev]['PE']++; $stats_visitante_promocional[$ev]['puntos']++;
                    }
                }
            }
        }

        $build_tabla = function ($stats, $ctx_des) use ($db, $torneo_id, $zona_id, $ids_general, $ids_promocional) {
            $tabla = [];
            foreach ($stats as $eq_id => $s) {
                $s['DG'] = $s['GF'] - $s['GC'];
                $s['equipo_id'] = (int) $eq_id;
                if (!isset($s['puntos_net'])) {
                    $s['puntos_net'] = (int) ($s['puntos'] ?? 0);
                }
                $tabla[] = $s;
            }
            fadi_desempate_ordenar_filas($tabla, $db, $torneo_id, $zona_id, array_merge([
                'zona_ids' => [$zona_id],
                'agrupar_por' => 'equipo',
                'ids_general' => $ids_general,
                'ids_promocional' => $ids_promocional,
            ], $ctx_des));

            return $tabla;
        };
        $tabla_local_oficial = $build_tabla($stats_local_oficial, ['contexto' => 'general']);
        $tabla_local_promocional = $build_tabla($stats_local_promocional, ['contexto' => 'promocional']);
        $tabla_visitante_oficial = $build_tabla($stats_visitante_oficial, ['contexto' => 'general']);
        $tabla_visitante_promocional = $build_tabla($stats_visitante_promocional, ['contexto' => 'promocional']);

        // Club seleccionado para campaña fecha x fecha
        $grid_campaña_por_categoria = [];
        $fechas_grilla_ordenadas = [];
        if ($club_id_get > 0) {
            foreach ($campaña_por_club as $r) {
                if ((int)$r['club_id'] === $club_id_get) {
                    $club_seleccionado = $r;
                    break;
                }
            }
            if ($club_seleccionado) {
                $eq = $db->query("SELECT id FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND club_id = $club_id_get LIMIT 1");
                $equipo_club = $eq && $eq->num_rows ? $eq->fetch_assoc()['id'] : null;
                if ($equipo_club) {
                    $sql_fxf = "SELECT p.id, p.equipo_local_id, p.equipo_visitante_id, p.goles_local, p.goles_visitante, p.categoria_id,
                        ff.numero_fecha, ff.fecha_partido
                        FROM partidos p
                        INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
                        WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.jugado = 1
                        AND (p.equipo_local_id = $equipo_club OR p.equipo_visitante_id = $equipo_club)
                        ORDER BY ff.numero_fecha ASC";
                    $res_fxf = $db->query($sql_fxf);
                    $pts_acum = 0;
                    $grid_campaña_por_categoria = [];
                    if ($res_fxf) {
                        while ($row = $res_fxf->fetch_assoc()) {
                            $es_local = (int)$row['equipo_local_id'] === (int)$equipo_club;
                            $gf = $es_local ? (int)$row['goles_local'] : (int)$row['goles_visitante'];
                            $gc = $es_local ? (int)$row['goles_visitante'] : (int)$row['goles_local'];
                            $rival_id = $es_local ? (int)$row['equipo_visitante_id'] : (int)$row['equipo_local_id'];
                            $rival_nombre = isset($equipos_zona[$rival_id]) ? $equipos_zona[$rival_id]['nombre'] : '?';
                            $condicion = $es_local ? 'L' : 'V';
                            if ($gf > $gc) { $resultado = 'G'; $pts = 2; }
                            elseif ($gf < $gc) { $resultado = 'P'; $pts = 0; }
                            else { $resultado = 'E'; $pts = 1; }
                            $pts_acum += $pts;
                            $campaña_fecha_x_fecha[] = [
                                'numero_fecha' => (int)$row['numero_fecha'],
                                'fecha_partido' => $row['fecha_partido'],
                                'rival' => $rival_nombre,
                                'condicion' => $condicion,
                                'GF' => $gf, 'GC' => $gc,
                                'resultado' => $resultado,
                                'pts_partido' => $pts,
                                'pts_acum' => $pts_acum
                            ];
                            // Grilla por categoría: L = ganó local, V = ganó visitante, E = empate
                            $gl = (int)$row['goles_local'];
                            $gv = (int)$row['goles_visitante'];
                            $letra = ($gl > $gv) ? 'L' : (($gv > $gl) ? 'V' : 'E');
                            $club_gano = ($resultado === 'G');
                            $empate = ($resultado === 'E');
                            $num_f = (int)$row['numero_fecha'];
                            $cat_id = (int)$row['categoria_id'];
                            if (!isset($grid_campaña_por_categoria[$num_f])) $grid_campaña_por_categoria[$num_f] = [];
                            $grid_campaña_por_categoria[$num_f][$cat_id] = [
                                'rival' => $rival_nombre,
                                'letra' => $letra,
                                'resultado' => $gl . '-' . $gv,
                                'club_gano' => $club_gano,
                                'empate' => $empate,
                                'es_local' => $es_local
                            ];
                        }
                    }
                    $fechas_grilla_ordenadas = array_keys($grid_campaña_por_categoria);
                    sort($fechas_grilla_ordenadas, SORT_NUMERIC);
                }
            }
        }

        // Promedio de gol a favor por club y categoría
        $sql_prom = "SELECT e.club_id, c.nombre as club_nombre, p.categoria_id, cat.nombre as cat_nombre,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN categorias cat ON p.categoria_id = cat.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.jugado = 1
            AND e.torneo_id = $torneo_id AND e.zona_id = $zona_id
            AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, p.categoria_id, cat.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
        $res_prom = $db->query($sql_prom);
        if ($res_prom) while ($r = $res_prom->fetch_assoc()) {
            $r['promedio'] = $r['PJ'] > 0 ? round($r['GF'] / $r['PJ'], 2) : 0;
            $promedio_gol_club_categoria[] = $r;
        }
    } elseif ($todas_juntas && !empty($zonas)) {
        // TODAS JUNTAS: Mejor promedio de gol y tablas local/visitante con todos los clubes de todas las divisiones
        $torneo_id = (int)$torneo_mostrar['id'];
        $zonas_in = implode(',', array_map('intval', array_column($zonas, 'id')));
        $ids_general_arr = $ids_general;
        $ids_promocional_arr = $ids_promocional;

        // Campaña por club (lista única de clubes para posible uso): desde posiciones todas las zonas
        $sql_campaña_todas = "SELECT e.club_id, c.nombre as club_nombre, c.escudo
            FROM posiciones p
            INNER JOIN equipos_torneo e ON p.equipo_id = e.id
            INNER JOIN clubes c ON e.club_id = c.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in)
            AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, c.escudo ORDER BY c.nombre";
        $res_c = $db->query($sql_campaña_todas);
        if ($res_c) while ($row = $res_c->fetch_assoc()) $campaña_por_club[] = $row;

        // Promedio de gol por club y categoría (todas las zonas) con letra de división
        $sql_prom_todas = "SELECT e.club_id, c.nombre as club_nombre, p.categoria_id, cat.nombre as cat_nombre,
            GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') as divisiones,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN categorias cat ON p.categoria_id = cat.id
            INNER JOIN zonas_torneo z ON p.zona_id = z.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in) AND p.jugado = 1
            AND e.torneo_id = $torneo_id
            AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, p.categoria_id, cat.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
        $res_prom = $db->query($sql_prom_todas);
        if ($res_prom) while ($r = $res_prom->fetch_assoc()) {
            $r['promedio'] = $r['PJ'] > 0 ? round($r['GF'] / $r['PJ'], 2) : 0;
            $promedio_gol_club_categoria[] = $r;
        }

        // Equipo -> club (todas las zonas). Divisiones por club para mostrar letra delante del nombre.
        $equipo_a_club = [];
        $req_eq_all = $db->query("SELECT e.id, e.club_id, c.nombre FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = $torneo_id AND e.zona_id IN ($zonas_in) AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'");
        if ($req_eq_all) while ($eq = $req_eq_all->fetch_assoc()) {
            $equipo_a_club[(int)$eq['id']] = ['club_id' => (int)$eq['club_id'], 'nombre' => $eq['nombre']];
        }
        $club_ids = array_unique(array_column($equipo_a_club, 'club_id'));
        $nombres_club = [];
        foreach ($equipo_a_club as $eq) { $nombres_club[$eq['club_id']] = $eq['nombre']; }
        $club_divisiones = [];
        $rd_div = $db->query("SELECT e.club_id, GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') as divisiones FROM equipos_torneo e INNER JOIN zonas_torneo z ON e.zona_id = z.id WHERE e.torneo_id = $torneo_id AND e.zona_id IN ($zonas_in) GROUP BY e.club_id");
        if ($rd_div) while ($xd = $rd_div->fetch_assoc()) { $club_divisiones[(int)$xd['club_id']] = $xd['divisiones'] ?? ''; }

        $stats_local_oficial = [];
        $stats_local_promocional = [];
        $stats_visitante_oficial = [];
        $stats_visitante_promocional = [];
        foreach ($club_ids as $cid) {
            $div_prefijo = isset($club_divisiones[$cid]) && $club_divisiones[$cid] !== '' ? trim($club_divisiones[$cid]) . ' - ' : '';
            $nombre_con_division = $div_prefijo . ($nombres_club[$cid] ?? '?');
            $base = ['club_id' => $cid, 'nombre' => $nombre_con_division, 'PJ' => 0, 'PG' => 0, 'PE' => 0, 'PP' => 0, 'GF' => 0, 'GC' => 0, 'puntos' => 0];
            $stats_local_oficial[$cid] = $base;
            $stats_local_promocional[$cid] = array_merge([], $base);
            $stats_visitante_oficial[$cid] = array_merge([], $base);
            $stats_visitante_promocional[$cid] = array_merge([], $base);
        }

        $partidos_todas = $db->query("SELECT * FROM partidos WHERE torneo_id = $torneo_id AND zona_id IN ($zonas_in) AND jugado = 1");
        if ($partidos_todas) {
            while ($p = $partidos_todas->fetch_assoc()) {
                $el = (int)$p['equipo_local_id'];
                $ev = (int)$p['equipo_visitante_id'];
                if (!isset($equipo_a_club[$el]) || !isset($equipo_a_club[$ev])) continue;
                $club_local = $equipo_a_club[$el]['club_id'];
                $club_vis = $equipo_a_club[$ev]['club_id'];
                $gl = (int)($p['goles_local'] ?? 0);
                $gv = (int)($p['goles_visitante'] ?? 0);
                $cat_id = (int)($p['categoria_id'] ?? 0);
                $es_oficial = in_array($cat_id, $ids_general_arr);
                $es_promocional = in_array($cat_id, $ids_promocional_arr);

                if ($es_oficial) {
                    $stats_local_oficial[$club_local]['PJ']++;
                    $stats_local_oficial[$club_local]['GF'] += $gl;
                    $stats_local_oficial[$club_local]['GC'] += $gv;
                    $stats_visitante_oficial[$club_vis]['PJ']++;
                    $stats_visitante_oficial[$club_vis]['GF'] += $gv;
                    $stats_visitante_oficial[$club_vis]['GC'] += $gl;
                    if ($gl > $gv) {
                        $stats_local_oficial[$club_local]['PG']++; $stats_local_oficial[$club_local]['puntos'] += 2;
                        $stats_visitante_oficial[$club_vis]['PP']++;
                    } elseif ($gl < $gv) {
                        $stats_local_oficial[$club_local]['PP']++;
                        $stats_visitante_oficial[$club_vis]['PG']++; $stats_visitante_oficial[$club_vis]['puntos'] += 2;
                    } else {
                        $stats_local_oficial[$club_local]['PE']++; $stats_local_oficial[$club_local]['puntos']++;
                        $stats_visitante_oficial[$club_vis]['PE']++; $stats_visitante_oficial[$club_vis]['puntos']++;
                    }
                }
                if ($es_promocional) {
                    $stats_local_promocional[$club_local]['PJ']++;
                    $stats_local_promocional[$club_local]['GF'] += $gl;
                    $stats_local_promocional[$club_local]['GC'] += $gv;
                    $stats_visitante_promocional[$club_vis]['PJ']++;
                    $stats_visitante_promocional[$club_vis]['GF'] += $gv;
                    $stats_visitante_promocional[$club_vis]['GC'] += $gl;
                    if ($gl > $gv) {
                        $stats_local_promocional[$club_local]['PG']++; $stats_local_promocional[$club_local]['puntos'] += 2;
                        $stats_visitante_promocional[$club_vis]['PP']++;
                    } elseif ($gl < $gv) {
                        $stats_local_promocional[$club_local]['PP']++;
                        $stats_visitante_promocional[$club_vis]['PG']++; $stats_visitante_promocional[$club_vis]['puntos'] += 2;
                    } else {
                        $stats_local_promocional[$club_local]['PE']++; $stats_local_promocional[$club_local]['puntos']++;
                        $stats_visitante_promocional[$club_vis]['PE']++; $stats_visitante_promocional[$club_vis]['puntos']++;
                    }
                }
            }
        }

        $zonas_ids_all_des = array_map('intval', array_column($zonas, 'id'));
        $build_tabla = function ($stats, $ctx_des) use ($db, $torneo_id, $zonas_ids_all_des, $ids_general, $ids_promocional) {
            $tabla = [];
            foreach ($stats as $cid => $s) {
                $s['DG'] = $s['GF'] - $s['GC'];
                $s['club_id'] = (int) $cid;
                if (!isset($s['puntos_net'])) {
                    $s['puntos_net'] = (int) ($s['puntos'] ?? 0);
                }
                $tabla[] = $s;
            }
            fadi_desempate_ordenar_filas($tabla, $db, $torneo_id, 0, array_merge([
                'zona_ids' => $zonas_ids_all_des,
                'agrupar_por' => 'club',
                'ids_general' => $ids_general,
                'ids_promocional' => $ids_promocional,
            ], $ctx_des));

            return $tabla;
        };
        $tabla_local_oficial = $build_tabla($stats_local_oficial, ['contexto' => 'general']);
        $tabla_local_promocional = $build_tabla($stats_local_promocional, ['contexto' => 'promocional']);
        $tabla_visitante_oficial = $build_tabla($stats_visitante_oficial, ['contexto' => 'general']);
        $tabla_visitante_promocional = $build_tabla($stats_visitante_promocional, ['contexto' => 'promocional']);
        $total_partidos_jugados = 0; // no usado en resumen cuando todas juntas, opcional

        // Campaña por categoría cuando hay club seleccionado (TODAS JUNTAS): partidos del club en todas las zonas
        if ($club_id_get > 0) {
            foreach ($campaña_por_club as $r) {
                if ((int)$r['club_id'] === $club_id_get) {
                    $club_seleccionado = $r;
                    break;
                }
            }
            if ($club_seleccionado) {
                $equipos_del_club = [];
                foreach ($equipo_a_club as $eid => $eq) {
                    if ((int)$eq['club_id'] === $club_id_get) $equipos_del_club[] = $eid;
                }
                $equipos_zona = [];
                foreach ($equipo_a_club as $eid => $eq) {
                    $equipos_zona[$eid] = ['nombre' => $eq['nombre']];
                }
                if (!empty($equipos_del_club)) {
                    $eq_in = implode(',', array_map('intval', $equipos_del_club));
                    $sql_fxf = "SELECT p.id, p.equipo_local_id, p.equipo_visitante_id, p.goles_local, p.goles_visitante, p.categoria_id,
                        ff.numero_fecha, ff.fecha_partido
                        FROM partidos p
                        INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
                        WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in) AND p.jugado = 1
                        AND (p.equipo_local_id IN ($eq_in) OR p.equipo_visitante_id IN ($eq_in))
                        ORDER BY p.zona_id, ff.numero_fecha ASC";
                    $res_fxf = $db->query($sql_fxf);
                    $grid_campaña_por_categoria = [];
                    if ($res_fxf) {
                        while ($row = $res_fxf->fetch_assoc()) {
                            $equipo_club_este = in_array((int)$row['equipo_local_id'], $equipos_del_club) ? (int)$row['equipo_local_id'] : (int)$row['equipo_visitante_id'];
                            $es_local = (int)$row['equipo_local_id'] === $equipo_club_este;
                            $gf = $es_local ? (int)$row['goles_local'] : (int)$row['goles_visitante'];
                            $gc = $es_local ? (int)$row['goles_visitante'] : (int)$row['goles_local'];
                            $rival_id = $es_local ? (int)$row['equipo_visitante_id'] : (int)$row['equipo_local_id'];
                            $rival_nombre = isset($equipos_zona[$rival_id]) ? $equipos_zona[$rival_id]['nombre'] : '?';
                            if ($gf > $gc) { $resultado = 'G'; $club_gano = true; $empate = false; }
                            elseif ($gf < $gc) { $resultado = 'P'; $club_gano = false; $empate = false; }
                            else { $resultado = 'E'; $club_gano = false; $empate = true; }
                            $gl = (int)$row['goles_local'];
                            $gv = (int)$row['goles_visitante'];
                            $num_f = (int)$row['numero_fecha'];
                            $cat_id = (int)$row['categoria_id'];
                            if (!isset($grid_campaña_por_categoria[$num_f])) $grid_campaña_por_categoria[$num_f] = [];
                            $grid_campaña_por_categoria[$num_f][$cat_id] = [
                                'rival' => $rival_nombre,
                                'letra' => ($gl > $gv) ? 'L' : (($gv > $gl) ? 'V' : 'E'),
                                'resultado' => $gl . '-' . $gv,
                                'club_gano' => $club_gano,
                                'empate' => $empate,
                                'es_local' => $es_local
                            ];
                        }
                    }
                    $fechas_grilla_ordenadas = array_keys($grid_campaña_por_categoria);
                    sort($fechas_grilla_ordenadas, SORT_NUMERIC);
                }
            }
        }
    }
}
$solo_campania = !empty($_GET['solo_campania']);
$solo_tablas_unificadas = !empty($_GET['solo_tablas_unificadas']);
$solo_tablas_jornada = !empty($_GET['solo_tablas_jornada']);
$solo_tablas_categoria = !empty($_GET['solo_tablas_categoria']);
$solo_promedio_gol = !empty($_GET['solo_promedio_gol']);
$solo_valla_menos_vencida = !empty($_GET['solo_valla_menos_vencida']);
$solo_invictos = !empty($_GET['solo_invictos']);

// Filtro de categoría para invictos: todas o una en particular
$categoria_inv = isset($_GET['categoria_inv']) ? trim((string)$_GET['categoria_inv']) : 'todas';
if ($categoria_inv !== '' && $categoria_inv !== 'todas') {
    $categoria_inv = (int)$categoria_inv;
} else {
    $categoria_inv = 'todas';
}
$categoria_inv_nombre = null;
if ($categoria_inv !== 'todas' && !empty($categorias)) {
    foreach ($categorias as $c) {
        if ((int)$c['id'] === (int)$categoria_inv) {
            $categoria_inv_nombre = $c['año_nacimiento'] ?? $c['nombre'] ?? (string)$categoria_inv;
            break;
        }
    }
}

// Invictos: equipos con partidos_perdidos = 0 y PJ > 0 (filtro por división y por categoría)
$invictos = [];
if ($solo_invictos && $torneo_mostrar && !empty($zonas)) {
    $torneo_id_inv = (int)$torneo_mostrar['id'];
    $zonas_in_inv = array_map('intval', array_column($zonas, 'id'));
    $where_zona = ($zona_default === 'todas') ? 'p.zona_id IN (' . implode(',', $zonas_in_inv) . ')' : 'p.zona_id = ' . (int)$zona_default;
    $where_cat_inv = ($categoria_inv === 'todas' || $categoria_inv === '') ? '' : (' AND p.categoria_id = ' . (int)$categoria_inv);
    $sql_inv = "SELECT p.zona_id, p.categoria_id, p.equipo_id, p.partidos_jugados, p.partidos_ganados, p.partidos_empatados, p.partidos_perdidos,
        p.goles_a_favor, p.goles_en_contra, (p.goles_a_favor - p.goles_en_contra) AS diferencia_goles, p.puntos,
        c.nombre AS club_nombre, z.nombre AS zona_nombre, cat.nombre AS cat_nombre, cat.año_nacimiento AS cat_anio
        FROM posiciones p
        INNER JOIN equipos_torneo e ON p.equipo_id = e.id
        INNER JOIN clubes c ON e.club_id = c.id
        INNER JOIN zonas_torneo z ON p.zona_id = z.id
        INNER JOIN categorias cat ON p.categoria_id = cat.id
        WHERE p.torneo_id = $torneo_id_inv AND $where_zona $where_cat_inv
        AND p.partidos_perdidos = 0 AND p.partidos_jugados > 0
        AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
        ORDER BY p.puntos DESC, (p.goles_a_favor - p.goles_en_contra) DESC, p.goles_a_favor DESC, p.goles_en_contra ASC, z.nombre, cat.año_nacimiento ASC";
    $res_inv = $db->query($sql_inv);
    if ($res_inv) {
        while ($row = $res_inv->fetch_assoc()) $invictos[] = $row;
        usort($invictos, function ($a, $b) {
            $cmp = ((int)($b['puntos'] ?? 0)) - ((int)($a['puntos'] ?? 0));
            if ($cmp !== 0) return $cmp;
            $dg_a = (int)($a['goles_a_favor'] ?? 0) - (int)($a['goles_en_contra'] ?? 0);
            $dg_b = (int)($b['goles_a_favor'] ?? 0) - (int)($b['goles_en_contra'] ?? 0);
            $cmp = $dg_b - $dg_a;
            if ($cmp !== 0) return $cmp;
            $cmp = ((int)($b['goles_a_favor'] ?? 0)) - ((int)($a['goles_a_favor'] ?? 0));
            if ($cmp !== 0) return $cmp;
            $cmp = ((int)($a['goles_en_contra'] ?? 0)) - ((int)($b['goles_en_contra'] ?? 0));
            if ($cmp !== 0) return $cmp;
            $cmp = strcmp($a['zona_nombre'] ?? '', $b['zona_nombre'] ?? '');
            if ($cmp !== 0) return $cmp;
            return ((int)($a['cat_anio'] ?? 0)) - ((int)($b['cat_anio'] ?? 0));
        });
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Estadísticas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        /* Evitar que en celular el scroll vuelva arriba al llegar al final (overscroll/bounce) */
        html, body { overscroll-behavior-y: contain; }
        .stat-card { transition: transform 0.2s, box-shadow 0.2s; border: 1px solid rgba(0,0,0,0.08); }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,0,0,0.1); }
        .tabla-estadistica { font-size: 0.7rem; width: 100%; table-layout: fixed; }
        .tabla-estadistica th { background: #1e3a5f; color: #fff; white-space: nowrap; padding: 0.35rem 0.3rem; }
        .tabla-estadistica td { padding: 0.35rem 0.3rem; vertical-align: middle; white-space: nowrap; }
        .tabla-estadistica th:nth-child(1),
        .tabla-estadistica td:nth-child(1) { width: 2.25rem; min-width: 2.25rem; max-width: 2.25rem; text-align: center; }
        .tabla-estadistica th:nth-child(2),
        .tabla-estadistica td:nth-child(2) { width: auto; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .tabla-estadistica th:nth-child(n+3),
        .tabla-estadistica td:nth-child(n+3) { width: 2.25rem; min-width: 2.25rem; max-width: 2.25rem; text-align: center; }
        .tabla-estadistica tbody tr:nth-child(even) { background-color: #cce5f0; }
        /* Tabla Invictos: #, Equipo (división - club + categoría), estadísticas sin GF/GC */
        .invictos-card { max-width: min(100%, 34rem); margin-left: auto; margin-right: auto; }
        .tabla-invictos { table-layout: fixed; font-size: 0.85rem; width: 100%; }
        /* Columna #: solo el ancho de 2 cifras (aprox. 2ch + padding mínimo) */
        .tabla-invictos th:nth-child(1), .tabla-invictos td:nth-child(1) {
            width: 2.5ch;
            min-width: 2.5ch;
            max-width: 3.25ch;
            padding-left: 0.15rem;
            padding-right: 0.15rem;
            text-align: center;
            font-variant-numeric: tabular-nums;
            box-sizing: border-box;
        }
        .tabla-invictos th:nth-child(2), .tabla-invictos td:nth-child(2) { width: auto; min-width: 0; text-align: left; vertical-align: middle; white-space: normal; word-break: break-word; }
        .tabla-invictos th:nth-child(n+3), .tabla-invictos td:nth-child(n+3) { width: 2rem; min-width: 1.75rem; max-width: 2.75rem; text-align: center; white-space: nowrap; padding-left: 0.2rem; padding-right: 0.2rem; }
        @media (max-width: 767.98px) {
            .tabla-estadistica { font-size: 0.55rem; }
            .tabla-invictos { font-size: 0.7rem; }
            .tabla-estadistica th,
            .tabla-estadistica td { padding: 0.2rem 0.15rem; }
        }
        .contenedor-tabla-estadistica { overflow: visible; background-color: #dceef5; border-radius: 6px; }
        /* Móvil / tablet angosta: que se vean los nombres de club (evitar columna colapsada con ellipsis) */
        @media (max-width: 991.98px) {
            .contenedor-tabla-estadistica {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
                max-width: 100%;
            }
            .tabla-estadistica {
                table-layout: auto;
                width: max-content;
                min-width: 100%;
                max-width: none;
            }
            .tabla-estadistica th:nth-child(1),
            .tabla-estadistica td:nth-child(1) {
                width: 2rem;
                min-width: 2rem;
                max-width: 2.5rem;
            }
            .tabla-estadistica th:nth-child(2),
            .tabla-estadistica td:nth-child(2) {
                min-width: 9rem;
                max-width: none;
                width: auto;
                white-space: normal;
                word-break: break-word;
                overflow: visible;
                text-overflow: unset;
                hyphens: auto;
            }
            .tabla-estadistica th:nth-child(n+3),
            .tabla-estadistica td:nth-child(n+3) {
                width: auto;
                min-width: 2rem;
                max-width: none;
                white-space: nowrap;
            }
            /* Invictos: columna Equipo es la 2.ª */
            .tabla-invictos {
                table-layout: auto;
                width: max-content;
                min-width: 100%;
            }
            .tabla-invictos th:nth-child(1), .tabla-invictos td:nth-child(1) {
                width: 2.5ch;
                min-width: 2.5ch;
                max-width: 3.25ch;
            }
            .tabla-invictos th:nth-child(n+3), .tabla-invictos td:nth-child(n+3) {
                width: auto;
                min-width: 1.5rem;
                max-width: none;
                white-space: nowrap;
            }
            .tabla-invictos th:nth-child(2), .tabla-invictos td:nth-child(2) {
                min-width: 10rem;
                max-width: min(85vw, 22rem);
                width: auto;
                white-space: normal;
                word-break: break-word;
                overflow: visible;
                text-overflow: unset;
            }
            /* Promedio de gol / valla (HTML por AJAX usa las mismas clases) */
            .tabla-promedio-gol,
            .tabla-valla-menos-vencida {
                table-layout: auto;
                width: max-content;
                min-width: 100%;
            }
            .tabla-promedio-gol .col-club-cat,
            .tabla-promedio-gol td:nth-child(2),
            .tabla-valla-menos-vencida .col-club-cat,
            .tabla-valla-menos-vencida td:nth-child(2) {
                min-width: 10rem;
                max-width: min(88vw, 24rem);
                white-space: normal;
                word-break: break-word;
            }
            .tabla-promedio-gol .col-num,
            .tabla-valla-menos-vencida .col-num {
                white-space: nowrap;
            }
        }
        .tabla-estadistica tbody tr { background-color: #e2f1f7; }
        .tabla-estadistica tbody tr:nth-child(even) { background-color: #cce5f0; }
        .pos-1 { background-color: #fff8e6 !important; }
        .pos-2 { background-color: #e9ecef !important; }
        .pos-3 { background-color: #fce4ec !important; }
        .filtros-estadisticas { background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 8px; padding: 1rem 1.25rem; }
        .resumen-estadisticas { background: linear-gradient(135deg, #e8eef4 0%, #f0f4f8 100%); border-radius: 8px; padding: 0.75rem 1rem; font-size: 0.95rem; }
        .leyenda-abrev { font-size: 0.8rem; color: #6c757d; margin-bottom: 0.5rem; }
        .tabla-campania-categoria { font-size: 0.8rem; table-layout: fixed; }
        .tabla-campania-categoria th { background: #1e3a5f; color: #fff; padding: 0.4rem 0.35rem; text-align: center; }
        .tabla-campania-categoria th:nth-child(n+3) { font-size: 0.7rem; font-weight: 600; width: 2.5rem; min-width: 2.5rem; max-width: 2.5rem; }
        .tabla-campania-categoria td { padding: 0.35rem 0.25rem; vertical-align: middle; }
        .tabla-campania-categoria td:nth-child(n+3) { width: 2.5rem; min-width: 2.5rem; max-width: 2.5rem; text-align: center; padding-left: 0.2rem; padding-right: 0.2rem; }
        .tabla-campania-categoria .celda-fecha { font-weight: 600; text-align: center; white-space: nowrap; width: 2rem; min-width: 2rem; max-width: 2rem; }
        .tabla-campania-categoria .celda-rival-resultado { text-align: center; }
        .tabla-campania-categoria th:nth-child(2),
        .tabla-campania-categoria td:nth-child(2) { white-space: nowrap; min-width: 4rem; width: auto; }
        .tabla-campania-categoria .letra-resultado { display: inline-block; font-weight: 700; min-width: 1em; font-size: 0.7rem; }
        .tabla-campania-categoria .cuadrado-color { display: inline-block; font-weight: 700; min-width: 1rem; min-height: 1rem; line-height: 1rem; text-align: center; border-radius: 2px; font-size: 0.6rem; }
        .tabla-campania-categoria .cuadrado-color.vacio { background: #e9ecef; color: #6c757d; }
        /* Verde = ganó, rojo = perdió, amarillo = empate */
        .tabla-categoria-gano { background-color: #28a745 !important; color: #fff !important; }
        .tabla-categoria-perdido { background-color: #dc3545 !important; color: #fff !important; }
        .tabla-categoria-empate { background-color: #ffc107 !important; color: #212529 !important; }
        .tabla-campania-categoria .partido-fila { line-height: 1.4; }
        .tabla-campania-categoria .partido-fila + .partido-fila { margin-top: 0.25rem; }
        .tabla-campania-categoria th:first-child { white-space: nowrap; }
        .card-body-campania-tabla { overflow: auto; }
        /* En celular: nombre del club debajo del título, sin leyenda de colores */
        @media (max-width: 991.98px) {
            .header-campania-categoria .nombre-club-campania { display: block !important; margin-top: 0.35rem; }
            .leyenda-colores-campania { display: none !important; }
            /* Escudo a la derecha del título y nombre (como antes), no abajo */
            .campania-categoria-card .header-campania-texto { flex: 1 1 auto; min-width: 0; }
            .campania-categoria-card .header-campania-texto .header-campania-categoria { word-wrap: break-word; overflow-wrap: break-word; white-space: normal; }
            /* Tabla campaña: que entre en pantalla, scroll interno, encabezados fijos */
            .campania-categoria-card .card-body-campania-tabla {
                max-height: min(70vh, calc(100dvh - 220px));
                overflow: auto;
                -webkit-overflow-scrolling: touch;
            }
            .campania-categoria-card .tabla-campania-categoria { font-size: 0.75rem; table-layout: auto; width: max-content; min-width: 100%; }
            .campania-categoria-card .tabla-campania-categoria th,
            .campania-categoria-card .tabla-campania-categoria td { padding: 0.3rem 0.25rem; }
            .campania-categoria-card .tabla-campania-categoria th:nth-child(n+3) { font-size: 0.65rem; }
            .campania-categoria-card .tabla-campania-categoria .celda-fecha { min-width: 1.5rem; width: 1.5rem; max-width: 1.5rem; padding-left: 0.15rem; padding-right: 0.15rem; }
            .campania-categoria-card .tabla-campania-categoria th:first-child,
            .campania-categoria-card .tabla-campania-categoria td.celda-fecha { width: 1.5rem; min-width: 1.5rem; max-width: 1.5rem; padding-left: 0.2rem; padding-right: 0.2rem; }
            .campania-categoria-card .tabla-campania-categoria th:nth-child(n+3),
            .campania-categoria-card .tabla-campania-categoria td:nth-child(n+3) { width: 2rem; min-width: 2rem; max-width: 2rem; }
            .campania-categoria-card .tabla-campania-categoria th:nth-child(2),
            .campania-categoria-card .tabla-campania-categoria td:nth-child(2) { min-width: 5.5rem; width: 5.5rem; max-width: 8rem; white-space: normal; word-break: break-word; }
            .campania-categoria-card .tabla-campania-categoria .cuadrado-color { min-width: 1rem; min-height: 1rem; line-height: 1rem; font-size: 0.55rem; }
            .campania-categoria-card .tabla-campania-categoria .partido-fila { font-size: 0.7rem; }
            /* Encabezados fijos al hacer scroll vertical */
            .campania-categoria-card .tabla-campania-categoria thead th {
                position: sticky;
                top: 0;
                z-index: 2;
                box-shadow: 0 1px 0 rgba(0,0,0,0.1);
            }
        }
        .escudo-header-campania { height: 40px; width: auto; max-width: 56px; object-fit: contain; }
        @media (min-width: 992px) { .escudo-header-campania { height: 48px; max-width: 64px; } }
        .escudo-filtro-club { height: 36px; width: auto; max-width: 48px; object-fit: contain; }
        .header-campania-texto .header-campania-categoria { word-wrap: break-word; overflow-wrap: break-word; }
        /* En PC: resultados más grandes y tabla con ancho mínimo; card al ancho de la tabla */
        @media (min-width: 992px) {
            .col-campania-card { flex: 0 0 auto; width: max-content; max-width: 100%; }
            .campania-categoria-card { width: max-content; max-width: 100%; align-self: flex-start; }
            .campania-categoria-card .card-header { width: 100%; box-sizing: border-box; }
            .tabla-campania-categoria { font-size: 0.9rem; width: max-content; max-width: 100%; }
            .tabla-campania-categoria th { padding: 0.45rem 0.3rem; }
            .tabla-campania-categoria th:nth-child(n+3) { font-size: 0.75rem; }
            .tabla-campania-categoria td { padding: 0.35rem 0.25rem; }
            .tabla-campania-categoria .celda-fecha { min-width: 2rem; width: 2rem; max-width: 2rem; }
            .tabla-campania-categoria th:nth-child(n+3),
            .tabla-campania-categoria td:nth-child(n+3) { width: 2.75rem; min-width: 2.75rem; max-width: 2.75rem; }
            .tabla-campania-categoria th:nth-child(2),
            .tabla-campania-categoria td:nth-child(2) { min-width: 5rem; max-width: none; }
            .tabla-campania-categoria .letra-resultado { font-size: 0.8rem; min-width: 1.1em; }
            .tabla-campania-categoria .cuadrado-color { min-width: 1.25rem; min-height: 1.25rem; line-height: 1.25rem; font-size: 0.7rem; }
        }
        .tabla-promedio-gol { font-size: 0.8rem; }
        .tabla-promedio-gol th { background: #1e3a5f; color: #fff; padding: 0.4rem 0.5rem; }
        .tabla-promedio-gol td { padding: 0.35rem 0.5rem; vertical-align: middle; }
        .tabla-promedio-gol .col-num { width: 2.5rem; text-align: center; }
        .tabla-promedio-gol .col-club-cat { min-width: 0; }
        .tabla-promedio-gol tbody tr { background-color: #e2f1f7; }
        .tabla-promedio-gol tbody tr:nth-child(even) { background-color: #cce5f0; }
        .tabla-valla-menos-vencida tbody tr { background-color: #e2f1f7; }
        .tabla-valla-menos-vencida tbody tr:nth-child(even) { background-color: #cce5f0; }
        .tabla-campania-categoria tbody tr td { background-color: #e2f1f7; }
        .tabla-campania-categoria tbody tr:nth-child(even) td { background-color: #cce5f0; }
        .fila-top20-oculta { display: none !important; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-4">
        <h2 class="mb-2"><?php
        if ($solo_tablas_unificadas) echo 'Tablas unificadas';
        elseif ($solo_tablas_jornada) echo 'Tablas x jornada';
        elseif ($solo_tablas_categoria) echo 'Tablas x categoría <span class="d-block d-md-inline">(local y visitante)</span>';
        elseif ($solo_promedio_gol) echo 'Promedio de gol';
        elseif ($solo_valla_menos_vencida) echo 'Valla menos vencida';
        elseif ($solo_invictos) echo 'Invictos';
        elseif ($solo_campania) echo 'Campaña por club';
        else echo 'Estadísticas del torneo';
        ?></h2>
        <?php if (!$solo_tablas_categoria): ?>
        <p class="text-muted mb-4"><?php
        if ($solo_tablas_unificadas) echo 'Tabla general y tabla promocional con todas las divisiones juntas (Top 20).';
        elseif ($solo_tablas_jornada) echo 'Tabla oficial y promo como local, tabla oficial y promo como visitante (Top 20, Ver más).';
        elseif ($solo_promedio_gol) echo 'Promedio de gol (GF/PJ) por club: categorías oficiales, promocionales o por categoría. División o TODAS (Top 20 y Ver más).';
        elseif ($solo_valla_menos_vencida) echo 'Valla menos vencida (GC/PJ) por club: categorías oficiales, promocionales o por categoría. División o TODAS (Top 20 y Ver más).';
        elseif ($solo_invictos) echo 'Equipos que no perdieron ningún partido, por categoría. Filtrá por división o elegí TODAS JUNTAS.';
        elseif ($solo_campania) echo 'Elegí torneo, división y club para ver solo la campaña por categoría.';
        else echo 'Campaña por club, tablas como local y visitante, promedios de gol y evolución fecha a fecha.';
        ?></p>
        <?php else: ?>
        <p class="mb-4"></p>
        <?php endif; ?>
        <?php if ($solo_campania || $solo_tablas_unificadas || $solo_tablas_jornada || $solo_promedio_gol || $solo_valla_menos_vencida || $solo_tablas_categoria || $solo_invictos): ?>
        <p class="mb-3"><a href="estadisticas.php" class="btn btn-outline-secondary btn-sm">&laquo; Volver a estadísticas</a></p>
        <?php endif; ?>

        <?php if (empty($todos_torneos)): ?>
        <div class="alert alert-warning">No hay torneos cargados.</div>
        <?php else: ?>
        <div class="filtros-estadisticas mb-4">
            <p class="mb-3 fw-semibold small text-uppercase text-secondary">Filtros</p>
        <form method="get" id="form_est" onsubmit="var z=document.getElementById('sel_zona_est'); if(z&&z.value){document.cookie='fadi_division='+z.value+';path=/;max-age=31536000;SameSite=Lax';}">
            <?php if ($solo_campania): ?><input type="hidden" name="solo_campania" value="1"><?php endif; ?>
            <?php if ($solo_tablas_unificadas): ?><input type="hidden" name="solo_tablas_unificadas" value="1"><?php endif; ?>
            <?php if ($solo_tablas_jornada): ?><input type="hidden" name="solo_tablas_jornada" value="1"><?php endif; ?>
            <?php if ($solo_tablas_categoria): ?><input type="hidden" name="solo_tablas_categoria" value="1"><?php endif; ?>
            <?php if ($solo_promedio_gol): ?><input type="hidden" name="solo_promedio_gol" value="1"><?php endif; ?>
            <?php if ($solo_valla_menos_vencida): ?><input type="hidden" name="solo_valla_menos_vencida" value="1"><?php endif; ?>
            <?php if ($solo_invictos): ?><input type="hidden" name="solo_invictos" value="1"><?php endif; ?>
            <div class="d-flex flex-wrap gap-3 align-items-end">
                <div>
                    <label class="form-label small">Torneo</label>
                    <select name="torneo_id" class="form-select form-select-sm" style="max-width: 220px;" onchange="document.getElementById('form_est').submit();">
                        <?php foreach ($todos_torneos as $t): ?>
                        <option value="<?php echo (int)$t['id']; ?>" <?php echo ($torneo_mostrar && (int)$torneo_mostrar['id']===(int)$t['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (!$solo_tablas_unificadas && $torneo_mostrar && !empty($zonas)): ?>
                <div>
                    <label class="form-label small">División</label>
                    <select name="zona_id" id="sel_zona_est" class="form-select form-select-sm" style="max-width: 180px;" onchange="document.getElementById('form_est').submit();">
                        <option value="todas" <?php echo ($zona_default === 'todas') ? 'selected' : ''; ?>>TODAS JUNTAS</option>
                        <?php foreach ($zonas as $z): ?>
                        <option value="<?php echo $z['id']; ?>" <?php echo $zona_seleccionada && (int)$z['id']===(int)$zona_seleccionada['id'] ? 'selected' : ''; ?>>
                            División <?php echo htmlspecialchars($z['nombre']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($solo_invictos && !empty($categorias)): ?>
                <div>
                    <label class="form-label small">Categoría</label>
                    <select name="categoria_inv" class="form-select form-select-sm" style="max-width: 180px;" onchange="document.getElementById('form_est').submit();">
                        <option value="todas" <?php echo ($categoria_inv === 'todas') ? 'selected' : ''; ?>>Todas</option>
                        <?php foreach ($categorias as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo ($categoria_inv !== 'todas' && (int)$categoria_inv === (int)$c['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre'] ?? 'Cat. ' . $c['id']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php elseif (!empty($campaña_por_club)): ?>
                <?php if (!$solo_tablas_jornada && !$solo_tablas_categoria && !$solo_promedio_gol && !$solo_valla_menos_vencida && !$solo_invictos): ?>
                <div>
                    <label class="form-label small">Club (campaña fecha a fecha)</label>
                    <select name="club_id" class="form-select form-select-sm" style="max-width: 200px;" onchange="document.getElementById('form_est').submit();">
                        <option value="">-- Todos --</option>
                        <?php foreach ($campaña_por_club as $r): ?>
                        <option value="<?php echo (int)$r['club_id']; ?>" <?php echo $club_seleccionado && (int)$club_seleccionado['club_id']===(int)$r['club_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($r['club_nombre']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($club_seleccionado && !empty($club_seleccionado['escudo'])): ?>
                <div class="d-none d-lg-flex align-items-center pb-1">
                    <img src="<?php echo htmlspecialchars($club_seleccionado['escudo']); ?>" alt="<?php echo htmlspecialchars($club_seleccionado['club_nombre']); ?>" class="escudo-filtro-club" loading="lazy">
                </div>
                <?php endif; ?>
                <?php endif; ?>
                <?php endif; ?>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-sm">Aplicar</button>
            </div>
        </form>
        </div>

        <?php if ($zona_seleccionada || $todas_juntas || $solo_tablas_unificadas || $solo_tablas_jornada || $solo_tablas_categoria || $solo_invictos): ?>

        <?php
        $zona_id_prom = $todas_juntas ? 'todas' : ($zona_seleccionada ? (int)$zona_seleccionada['id'] : 'todas');
        $primera_cat_id = !empty($categorias) ? (int)$categorias[0]['id'] : 0;
        ?>

        <!-- Invictos: equipos sin derrotas por categoría -->
        <?php if ($solo_invictos && $torneo_mostrar && !empty($zonas)): ?>
        <div class="row g-4 mb-4 justify-content-center">
            <div class="col-12 col-lg-6 col-xl-5 invictos-card">
                <div class="card stat-card shadow-sm">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Invictos</h5>
                        <small class="opacity-75">Top 20 · <?php echo $zona_default === 'todas' ? 'Todas las divisiones' : 'Div. ' . htmlspecialchars($zona_seleccionada['nombre'] ?? ''); ?><?php if ($categoria_inv !== 'todas'): ?> · Cat. <?php echo htmlspecialchars($categoria_inv_nombre ?? (string)$categoria_inv); ?><?php else: ?> · Todas las categorías<?php endif; ?></small>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($invictos)): ?>
                        <p class="text-muted p-4 mb-0">No hay equipos invictos con al menos un partido jugado en la división seleccionada.</p>
                        <?php else: ?>
                        <?php $top20_inv = 20; ?>
                        <div class="table-responsive">
                            <table class="table tabla-estadistica tabla-invictos table-hover mb-0" id="tabla-invictos">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Equipo</th>
                                        <th>Pts</th>
                                        <th>PJ</th>
                                        <th>PG</th>
                                        <th>PE</th>
                                        <th>PP</th>
                                        <th>DIF</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($invictos as $idx => $r): ?>
                                    <?php
                                    $inv_cat_txt = trim((string)($r['cat_anio'] ?? '')) !== '' ? (string)$r['cat_anio'] : (string)($r['cat_nombre'] ?? '');
                                    ?>
                                    <tr class="<?php echo $idx >= $top20_inv ? 'fila-top20-oculta' : ''; ?>">
                                        <td><?php echo $idx + 1; ?></td>
                                        <td class="invicto-col-equipo">
                                            <strong><?php echo htmlspecialchars($r['zona_nombre'] ?? ''); ?> - <?php echo htmlspecialchars($r['club_nombre'] ?? ''); ?></strong><br>
                                            <span class="text-muted small">(categoría <?php echo htmlspecialchars($inv_cat_txt); ?>)</span>
                                        </td>
                                        <td><strong><?php echo (int)$r['puntos']; ?></strong></td>
                                        <td><?php echo (int)$r['partidos_jugados']; ?></td>
                                        <td><?php echo (int)$r['partidos_ganados']; ?></td>
                                        <td><?php echo (int)$r['partidos_empatados']; ?></td>
                                        <td><?php echo (int)$r['partidos_perdidos']; ?></td>
                                        <td><?php echo (int)($r['diferencia_goles'] ?? 0); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (count($invictos) > $top20_inv): ?>
                        <div class="text-center py-2 border-top bg-light">
                            <button type="button" class="btn btn-sm btn-outline-primary ver-todas-top20" data-table-id="tabla-invictos">Ver más</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary volver-top20-btn" data-table-id="tabla-invictos" style="display:none">Ver solo Top 20</button>
                        </div>
                        <?php endif; ?>
                        <div class="p-2 bg-light border-top small text-muted">
                            <strong>Total: <?php echo count($invictos); ?></strong> equipo(s) invicto(s).
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($solo_promedio_gol && !$solo_invictos && ($zona_seleccionada || $todas_juntas) && $torneo_mostrar && !empty($zonas)): ?>
        <div class="row g-4 mb-4" id="contenedor-promedio-gol-vista" data-torneo-id="<?php echo (int)$torneo_mostrar['id']; ?>" data-zona-id="<?php echo htmlspecialchars($zona_id_prom); ?>">
            <div class="col-12 col-lg-4">
                <div id="contenedor-promedio-gol-oficial"><p class="text-muted p-3 mb-0">Cargando...</p></div>
            </div>
            <div class="col-12 col-lg-4">
                <div id="contenedor-promedio-gol-promocional"><p class="text-muted p-3 mb-0">Cargando...</p></div>
            </div>
            <div class="col-12 col-lg-4">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header bg-primary text-white d-flex flex-wrap align-items-center gap-2">
                        <h5 class="mb-0">Promedio de gol ·</h5>
                        <select id="select-categoria-promedio-gol" class="form-select form-select-sm d-inline-block" style="width: auto; max-width: 120px;">
                            <option value="todas">TODAS</option>
                            <?php foreach ($categorias as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo ($primera_cat_id && (int)$c['id'] === $primera_cat_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre'] ?? ''); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="opacity-75 w-100">Top 20 · GF / Partidos jugados.</small>
            </div>
            <div class="card-body p-0">
                        <div id="contenedor-promedio-gol-categoria"><p class="text-muted p-3 mb-0">Cargando...</p></div>
                    </div>
                </div>
            </div>
        </div>
        <script>
        (function() {
            var cont = document.getElementById('contenedor-promedio-gol-vista');
            var innerOf = document.getElementById('contenedor-promedio-gol-oficial');
            var innerProm = document.getElementById('contenedor-promedio-gol-promocional');
            var innerCat = document.getElementById('contenedor-promedio-gol-categoria');
            var selCat = document.getElementById('select-categoria-promedio-gol');
            if (!cont) return;
            var torneoId = cont.getAttribute('data-torneo-id') || '';
            var zonaId = cont.getAttribute('data-zona-id') || 'todas';
            function loadOne(container, tipo, categoriaId, tablaId, soloCuerpo) {
                if (!container) return;
                var url = 'ver_estadisticas_ajax_promedio_gol.php?torneo_id=' + encodeURIComponent(torneoId) + '&zona_id=' + encodeURIComponent(zonaId) + '&tipo=' + encodeURIComponent(tipo) + '&tabla_id=' + encodeURIComponent(tablaId);
                if (tipo === 'categoria' && categoriaId) url += '&categoria_id=' + encodeURIComponent(categoriaId);
                if (soloCuerpo) url += '&solo_cuerpo=1';
                container.innerHTML = '<p class="text-muted p-3 mb-0">Cargando...</p>';
                fetch(url).then(function(r) { return r.json(); }).then(function(data) {
                    if (data && data.html) container.innerHTML = data.html;
                }).catch(function() { container.innerHTML = '<p class="text-danger p-3 mb-0">Error al cargar.</p>'; });
            }
            function loadAll() {
                loadOne(innerOf, 'oficial', null, 'oficial', false);
                loadOne(innerProm, 'promocional', null, 'promocional', false);
                var catId = selCat ? selCat.value : '';
                loadOne(innerCat, 'categoria', catId, 'categoria', true);
            }
            cont.addEventListener('click', function(e) {
                var btn = e.target.closest('.js-ver-todas-prom');
                if (btn) {
                    var tid = btn.getAttribute('data-table-id');
                    var tbl = document.getElementById(tid);
                    if (tbl) { tbl.querySelectorAll('tbody tr.fila-top20-oculta').forEach(function(tr) { tr.style.display = ''; tr.classList.remove('fila-top20-oculta'); }); btn.style.display = 'none'; var par = btn.closest('.card'); if (par) { var bv = par.querySelector('.js-volver-top20-prom'); if (bv) bv.style.display = 'inline-block'; } }
                    return;
                }
                btn = e.target.closest('.js-volver-top20-prom');
                if (btn) {
                    var tid = btn.getAttribute('data-table-id');
                    var tbl = document.getElementById(tid);
                    if (tbl) { var rows = tbl.querySelectorAll('tbody tr'); for (var i = 20; i < rows.length; i++) { rows[i].style.display = 'none'; rows[i].classList.add('fila-top20-oculta'); } btn.style.display = 'none'; var par = btn.closest('.card'); if (par) { var v = par.querySelector('.js-ver-todas-prom'); if (v) v.style.display = 'inline-block'; } }
                }
            });
            if (selCat) selCat.addEventListener('change', function() {
                var catId = this.value;
                loadOne(innerCat, 'categoria', catId, 'categoria', true);
            });
            loadAll();
        })();
        </script>
        <?php endif; ?>

        <?php if ($solo_valla_menos_vencida && !$solo_invictos && ($zona_seleccionada || $todas_juntas) && $torneo_mostrar && !empty($zonas)): ?>
        <div class="row g-4 mb-4" id="contenedor-valla-menos-vencida-vista" data-torneo-id="<?php echo (int)$torneo_mostrar['id']; ?>" data-zona-id="<?php echo htmlspecialchars($zona_id_prom); ?>">
            <div class="col-12 col-lg-4">
                <div id="contenedor-valla-oficial"><p class="text-muted p-3 mb-0">Cargando...</p></div>
            </div>
            <div class="col-12 col-lg-4">
                <div id="contenedor-valla-promocional"><p class="text-muted p-3 mb-0">Cargando...</p></div>
            </div>
            <div class="col-12 col-lg-4">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header bg-primary text-white d-flex flex-wrap align-items-center gap-2">
                        <h5 class="mb-0">Valla menos vencida ·</h5>
                        <select id="select-categoria-valla" class="form-select form-select-sm d-inline-block" style="width: auto; max-width: 120px;">
                            <option value="todas">TODAS</option>
                            <?php foreach ($categorias as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo ($primera_cat_id && (int)$c['id'] === $primera_cat_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre'] ?? ''); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="opacity-75 w-100">Top 20 · GC / Partidos jugados.</small>
                    </div>
                    <div class="card-body p-0">
                        <div id="contenedor-valla-categoria"><p class="text-muted p-3 mb-0">Cargando...</p></div>
                    </div>
                </div>
            </div>
        </div>
        <script>
        (function() {
            var cont = document.getElementById('contenedor-valla-menos-vencida-vista');
            var innerOf = document.getElementById('contenedor-valla-oficial');
            var innerProm = document.getElementById('contenedor-valla-promocional');
            var innerCat = document.getElementById('contenedor-valla-categoria');
            var selCat = document.getElementById('select-categoria-valla');
            if (!cont) return;
            var torneoId = cont.getAttribute('data-torneo-id') || '';
            var zonaId = cont.getAttribute('data-zona-id') || 'todas';
            function loadOne(container, tipo, categoriaId, tablaId, soloCuerpo) {
                if (!container) return;
                var url = 'ver_estadisticas_ajax_valla_menos_vencida.php?torneo_id=' + encodeURIComponent(torneoId) + '&zona_id=' + encodeURIComponent(zonaId) + '&tipo=' + encodeURIComponent(tipo) + '&tabla_id=' + encodeURIComponent(tablaId);
                if (tipo === 'categoria' && categoriaId) url += '&categoria_id=' + encodeURIComponent(categoriaId);
                if (soloCuerpo) url += '&solo_cuerpo=1';
                container.innerHTML = '<p class="text-muted p-3 mb-0">Cargando...</p>';
                fetch(url).then(function(r) { return r.json(); }).then(function(data) {
                    if (data && data.html) container.innerHTML = data.html;
                }).catch(function() { container.innerHTML = '<p class="text-danger p-3 mb-0">Error al cargar.</p>'; });
            }
            function loadAll() {
                loadOne(innerOf, 'oficial', null, 'oficial', false);
                loadOne(innerProm, 'promocional', null, 'promocional', false);
                var catId = selCat ? selCat.value : '';
                loadOne(innerCat, 'categoria', catId, 'categoria', true);
            }
            cont.addEventListener('click', function(e) {
                var btn = e.target.closest('.js-ver-todas-prom');
                if (btn) {
                    var tid = btn.getAttribute('data-table-id');
                    var tbl = document.getElementById(tid);
                    if (tbl) { tbl.querySelectorAll('tbody tr.fila-top20-oculta').forEach(function(tr) { tr.style.display = ''; tr.classList.remove('fila-top20-oculta'); }); btn.style.display = 'none'; var par = btn.closest('.card'); if (par) { var bv = par.querySelector('.js-volver-top20-prom'); if (bv) bv.style.display = 'inline-block'; } }
                    return;
                }
                btn = e.target.closest('.js-volver-top20-prom');
                if (btn) {
                    var tid = btn.getAttribute('data-table-id');
                    var tbl = document.getElementById(tid);
                    if (tbl) { var rows = tbl.querySelectorAll('tbody tr'); for (var i = 20; i < rows.length; i++) { rows[i].style.display = 'none'; rows[i].classList.add('fila-top20-oculta'); } btn.style.display = 'none'; var par = btn.closest('.card'); if (par) { var v = par.querySelector('.js-ver-todas-prom'); if (v) v.style.display = 'inline-block'; } }
                }
            });
            if (selCat) selCat.addEventListener('change', function() {
                var catId = this.value;
                loadOne(innerCat, 'categoria', catId, 'categoria', true);
            });
            loadAll();
        })();
        </script>
        <?php endif; ?>

        <?php if (!$solo_promedio_gol && !$solo_valla_menos_vencida && !$solo_invictos): ?>
        <?php if (!$solo_campania && !$solo_tablas_unificadas && !$solo_tablas_categoria):
        $num_clubes = count($campaña_por_club);
        if ($num_clubes > 0 || $total_partidos_jugados > 0):
        ?>
        <div class="resumen-estadisticas mb-4">
            <strong><?php echo htmlspecialchars($torneo_mostrar['nombre']); ?></strong>
            <?php if ($todas_juntas): ?>
            · Todas las divisiones juntas
                <?php else: ?>
            · División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?>
            <?php endif; ?>
            <?php if (!$todas_juntas && $num_clubes > 0): ?> · <?php echo $num_clubes; ?> club<?php echo $num_clubes !== 1 ? 'es' : ''; ?><?php endif; ?>
            <?php if (!$todas_juntas && $total_partidos_jugados > 0): ?> · <?php echo $total_partidos_jugados; ?> partido<?php echo $total_partidos_jugados !== 1 ? 's' : ''; ?> jugado<?php echo $total_partidos_jugados !== 1 ? 's' : ''; ?><?php endif; ?>
        </div>
        <?php endif; endif; ?>

        <!-- Campaña por categoría (primera) y Mejor promedio de gol -->
        <?php if (!$solo_tablas_unificadas && !$solo_tablas_jornada && !$solo_tablas_categoria && !$solo_invictos): ?>
        <div class="row g-4 mb-4">
            <div class="<?php echo $solo_campania ? 'col-12 col-campania-card' : 'col-lg-6'; ?>">
                <?php if ($club_seleccionado && !empty($fechas_grilla_ordenadas) && !empty($categorias)): ?>
                <div class="card stat-card shadow-sm h-100 campania-categoria-card">
                    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="flex-grow-1 header-campania-texto">
                            <h5 class="mb-0 header-campania-categoria">
                                <span class="titulo-campania">Campaña por categoría</span><span class="d-none d-lg-inline">: </span><span class="nombre-club-campania"><?php echo htmlspecialchars($club_seleccionado['club_nombre']); ?></span>
                            </h5>
                            <small class="opacity-75 leyenda-colores-campania d-block">Verde = ganó el club, rojo = perdió, amarillo = empate.</small>
                        </div>
                        <?php if (!empty($club_seleccionado['escudo'])): ?>
                        <img src="<?php echo htmlspecialchars($club_seleccionado['escudo']); ?>" alt="<?php echo htmlspecialchars($club_seleccionado['club_nombre']); ?>" class="escudo-header-campania flex-shrink-0" loading="lazy">
                        <?php endif; ?>
                    </div>
                    <div class="card-body p-0 card-body-campania-tabla">
                        <table class="table table-bordered table-sm tabla-campania-categoria mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 3.5rem;"><span class="d-inline d-md-none">F</span><span class="d-none d-md-inline">Fecha</span></th>
                                    <th>Rival</th>
                                    <?php foreach ($categorias as $cat): ?>
                                    <th class="text-center" style="min-width: 2.5rem; width: 2.5rem;"><?php echo htmlspecialchars($cat['año_nacimiento'] ?? $cat['nombre'] ?? ''); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fechas_grilla_ordenadas as $num_fecha): ?>
                                <?php
                                $partidos_fila = [];
                                foreach ($categorias as $cat) {
                                    $celda = $grid_campaña_por_categoria[$num_fecha][(int)$cat['id']] ?? null;
                                    if ($celda) {
                                        $local = $celda['es_local'] ? $club_seleccionado['club_nombre'] : $celda['rival'];
                                        $vis = $celda['es_local'] ? $celda['rival'] : $club_seleccionado['club_nombre'];
                                        $partidos_fila[] = ['local' => $local, 'visitante' => $vis];
                                    }
                                }
                                $lineas_partido = [];
                                $vistos = [];
                                foreach ($partidos_fila as $p) {
                                    $key = $p['local'] . '|' . $p['visitante'];
                                    if (!isset($vistos[$key])) {
                                        $vistos[$key] = true;
                                        $lineas_partido[] = $p;
                                    }
                                }
                                if (empty($lineas_partido)) $lineas_partido[] = ['local' => '—', 'visitante' => ''];
                                ?>
                                <tr>
                                    <td class="celda-fecha align-middle"><?php echo (int)$num_fecha; ?></td>
                                    <td class="align-middle small">
                                        <?php foreach ($lineas_partido as $p): ?>
                                        <?php
                                        $es_local_sel = (strcasecmp(trim($p['local']), trim($club_seleccionado['club_nombre'])) === 0);
                                        $rival = $es_local_sel ? $p['visitante'] : $p['local'];
                                        $letra = $es_local_sel ? 'L' : 'V';
                                        ?>
                                        <div class="partido-fila">
                                            <?php echo htmlspecialchars($rival); ?> (<strong><?php echo $letra; ?></strong>)
                                        </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <?php foreach ($categorias as $cat): ?>
                                    <?php
                                    $cat_id = (int)$cat['id'];
                                    $celda = $grid_campaña_por_categoria[$num_fecha][$cat_id] ?? null;
                                    $clase = '';
                                    if ($celda) {
                                        if ($celda['club_gano']) $clase = 'tabla-categoria-gano';
                                        elseif ($celda['empate']) $clase = 'tabla-categoria-empate';
                                        else $clase = 'tabla-categoria-perdido';
                                    }
                                    ?>
                                    <td class="text-center align-middle p-1 <?php echo $clase; ?>" title="<?php echo $celda ? htmlspecialchars($celda['rival'] . ' - ' . $celda['resultado']) : ''; ?>">
                                        <?php if ($celda): ?>
                                        <span class="cuadrado-color letra-resultado"><?php echo htmlspecialchars($celda['resultado']); ?></span>
                                        <?php else: ?>
                                        <span class="cuadrado-color vacio">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php else: ?>
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header bg-dark text-white"><h5 class="mb-0">Campaña por categoría</h5></div>
                    <div class="card-body"><p class="text-muted mb-0">Seleccioná un club arriba para ver la campaña por categoría.</p></div>
                </div>
                <?php endif; ?>
            </div>
            <?php if (!$solo_campania): ?>
            <div class="col-lg-6">
                <?php if (!empty($promedio_gol_club_categoria)): ?>
                <?php $top20_val = 20; ?>
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header bg-warning text-dark">
                        <h5 class="mb-0">Mejor promedio de gol (Top 20)</h5>
                        <small class="opacity-75">Top 20 · GF / Partidos jugados.</small>
                    </div>
                    <div class="card-body p-0">
                        <div class="contenedor-tabla-estadistica">
                            <table class="table table-sm table-hover mb-0 tabla-promedio-gol" id="tabla-promedio-gol">
                                <thead>
                                    <tr>
                                        <th class="col-num">#</th>
                                        <th class="col-club-cat">Club (categoría)</th>
                                        <th class="col-num">GF</th>
                                        <th class="col-num">PJ</th>
                                        <th class="col-num">Prom.</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($promedio_gol_club_categoria as $i => $r): ?>
                                    <tr class="<?php echo $i===0?'pos-1':''; ?> <?php echo $i >= $top20_val ? 'fila-top20-oculta' : ''; ?>">
                                        <td><?php echo $i+1; ?></td>
                                        <td><strong><?php echo htmlspecialchars(trim((isset($r['divisiones']) && $r['divisiones'] !== '' ? $r['divisiones'] . ' - ' : '') . ($r['club_nombre'] ?? ''))); ?></strong> <span class="text-muted">(<?php echo htmlspecialchars($r['cat_nombre']); ?>)</span></td>
                                        <td><?php echo (int)$r['GF']; ?></td>
                                        <td><?php echo (int)$r['PJ']; ?></td>
                                        <td><strong><?php echo number_format($r['promedio'], 2, ',', '.'); ?></strong></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (count($promedio_gol_club_categoria) > $top20_val): ?>
                        <div class="text-center py-2 border-top bg-light">
                            <button type="button" class="btn btn-sm btn-outline-primary ver-todas-top20" data-table-id="tabla-promedio-gol">Ver todas</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary volver-top20-btn" data-table-id="tabla-promedio-gol" style="display:none">Ver solo Top 20</button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header bg-warning text-dark"><h5 class="mb-0">Mejor promedio de gol a favor</h5></div>
                    <div class="card-body"><p class="text-muted mb-0">No hay datos aún.</p></div>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Tabla general y promocional: todas las divisiones juntas (top 20) -->
        <?php if (($solo_tablas_unificadas || !$solo_campania) && !$solo_tablas_jornada && !$solo_tablas_categoria && !$solo_invictos && $torneo_mostrar && !empty($zonas)): ?>
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header text-white" style="background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%);">
                        <h5 class="mb-0"><?php echo $solo_tablas_unificadas ? 'Tabla oficiales' : 'Tabla general (categorías oficiales)'; ?></h5>
                        <small class="opacity-75">Todas las divisiones · Top 20</small>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($tabla_general_todas)): ?>
                        <p class="text-muted p-3 mb-0">No hay datos aún.</p>
                        <?php else: ?>
                        <?php $top20_g = 20; ?>
                        <div class="contenedor-tabla-estadistica">
                            <table class="table tabla-estadistica table-hover mb-0" id="tabla-general-todas">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Club</th>
                                <th>Pts</th>
                                <th>PJ</th>
                                <th>PG</th>
                                <th>PE</th>
                                <th>PP</th>
                                <th>GF</th>
                                <th>GC</th>
                                <th>DG</th>
                                        <th>Dto</th>
                            </tr>
                        </thead>
                        <tbody>
                                    <?php foreach ($tabla_general_todas as $i => $r): ?>
                                    <tr class="<?php echo $i===0?'pos-1':($i===1?'pos-2':($i===2?'pos-3':'')); ?> <?php echo $i >= $top20_g ? 'fila-top20-oculta' : ''; ?>">
                                <td><?php echo $i+1; ?></td>
                                        <td><strong><?php echo htmlspecialchars(trim(($r['divisiones'] ?? '') . ' - ' . $r['club_nombre'])); ?></strong></td>
                                        <td><strong><?php echo (int)($r['puntos_net'] ?? $r['puntos']); ?></strong></td>
                                        <td><?php echo (int)$r['partidos_jugados']; ?></td>
                                        <td><?php echo (int)$r['partidos_ganados']; ?></td>
                                        <td><?php echo (int)$r['partidos_empatados']; ?></td>
                                        <td><?php echo (int)$r['partidos_perdidos']; ?></td>
                                        <td><?php echo (int)$r['goles_a_favor']; ?></td>
                                        <td><?php echo (int)$r['goles_en_contra']; ?></td>
                                        <td><?php echo (int)($r['diferencia_goles'] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars(fadi_format_dto_tabla($r['dto'] ?? 0)); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                        <?php if (count($tabla_general_todas) > $top20_g): ?>
                        <div class="text-center py-2 border-top bg-light">
                            <button type="button" class="btn btn-sm btn-outline-primary ver-todas-top20" data-table-id="tabla-general-todas">Ver todas</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary volver-top20-btn" data-table-id="tabla-general-todas" style="display:none">Ver solo Top 20</button>
                        </div>
                        <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
            </div>
            <div class="col-lg-6">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><?php echo $solo_tablas_unificadas ? 'Tabla promocionales' : 'Tabla promocional'; ?></h5>
                        <small class="opacity-75">Todas las divisiones · Top 20</small>
            </div>
            <div class="card-body p-0">
                        <?php if (empty($tabla_promocional_todas)): ?>
                        <p class="text-muted p-3 mb-0">No hay datos aún.</p>
                        <?php else: ?>
                        <?php $top20_p = 20; ?>
                        <div class="contenedor-tabla-estadistica">
                            <table class="table tabla-estadistica table-hover mb-0" id="tabla-promocional-todas">
                        <thead>
                            <tr>
                                        <th>#</th>
                                        <th>Club</th>
                                        <th>Pts</th>
                                        <th>PJ</th>
                                        <th>PG</th>
                                        <th>PE</th>
                                        <th>PP</th>
                                <th>GF</th>
                                <th>GC</th>
                                        <th>DG</th>
                                        <th>Dto</th>
                            </tr>
                        </thead>
                        <tbody>
                                    <?php foreach ($tabla_promocional_todas as $i => $r): ?>
                                    <tr class="<?php echo $i===0?'pos-1':($i===1?'pos-2':($i===2?'pos-3':'')); ?> <?php echo $i >= $top20_p ? 'fila-top20-oculta' : ''; ?>">
                                        <td><?php echo $i+1; ?></td>
                                        <td><strong><?php echo htmlspecialchars(trim(($r['divisiones'] ?? '') . ' - ' . $r['club_nombre'])); ?></strong></td>
                                        <td><strong><?php echo (int)($r['puntos_net'] ?? $r['puntos']); ?></strong></td>
                                        <td><?php echo (int)$r['partidos_jugados']; ?></td>
                                        <td><?php echo (int)$r['partidos_ganados']; ?></td>
                                        <td><?php echo (int)$r['partidos_empatados']; ?></td>
                                        <td><?php echo (int)$r['partidos_perdidos']; ?></td>
                                        <td><?php echo (int)$r['goles_a_favor']; ?></td>
                                        <td><?php echo (int)$r['goles_en_contra']; ?></td>
                                        <td><?php echo (int)($r['diferencia_goles'] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars(fadi_format_dto_tabla($r['dto'] ?? 0)); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                        <?php if (count($tabla_promocional_todas) > $top20_p): ?>
                        <div class="text-center py-2 border-top bg-light">
                            <button type="button" class="btn btn-sm btn-outline-primary ver-todas-top20" data-table-id="tabla-promocional-todas">Ver todas</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary volver-top20-btn" data-table-id="tabla-promocional-todas" style="display:none">Ver solo Top 20</button>
            </div>
                        <?php endif; ?>
                        <?php endif; ?>
        </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tabla por categoría (todas las divisiones) - solo en Tablas unificadas -->
        <?php
        $cat_unificada_nombre = '';
        $cat_anterior_id = null;
        $cat_siguiente_id = null;
        if ($solo_tablas_unificadas && $torneo_mostrar && !empty($zonas) && !empty($categorias)) {
            $cat_ids = array_column($categorias, 'id');
            $idx_cat = array_search($categoria_unificada_id, $cat_ids);
            foreach ($categorias as $c) {
                if ((int)$c['id'] === $categoria_unificada_id) {
                    $cat_unificada_nombre = $c['año_nacimiento'] ?? $c['nombre'] ?? '';
                    break;
                }
            }
            $cat_anterior_id = ($idx_cat !== false && $idx_cat > 0) ? (int)$cat_ids[$idx_cat - 1] : null;
            $cat_siguiente_id = ($idx_cat !== false && $idx_cat < count($cat_ids) - 1) ? (int)$cat_ids[$idx_cat + 1] : null;
        }
        if ($solo_tablas_unificadas && !$solo_invictos && $torneo_mostrar && !empty($zonas) && !empty($categorias)): ?>
        <div class="row g-4 mb-4" id="contenedor-tabla-categoria-unificada" data-torneo-id="<?php echo (int)$torneo_mostrar['id']; ?>">
            <div class="col-lg-6">
                <div class="card stat-card shadow-sm">
                    <div class="card-header d-flex flex-wrap align-items-center gap-2" style="background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff;">
                        <span class="me-2">Tabla por categoría (todas las divisiones)</span>
                        <div class="d-flex align-items-center gap-1">
                            <?php if ($cat_anterior_id): ?>
                            <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-cat-nav" title="Categoría anterior" data-categoria-id="<?php echo $cat_anterior_id; ?>">&laquo;</a>
                            <?php else: ?>
                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled">&laquo;</span>
                            <?php endif; ?>
                            <select id="select-categoria-unificada" class="form-select form-select-sm js-cat-select" style="width: auto; min-width: 5rem;">
                                <?php foreach ($categorias as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === $categoria_unificada_id ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre'] ?? ''); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($cat_siguiente_id): ?>
                            <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-cat-nav" title="Categoría siguiente" data-categoria-id="<?php echo $cat_siguiente_id; ?>">&raquo;</a>
                            <?php else: ?>
                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled">&raquo;</span>
                            <?php endif; ?>
                        </div>
            </div>
            <div class="card-body p-0">
                        <?php if (empty($tabla_categoria_unificada)): ?>
                        <p class="text-muted p-3 mb-0">No hay datos para esta categoría.</p>
                        <?php else: ?>
                        <?php $top20_cat = 20; ?>
                        <div class="contenedor-tabla-estadistica">
                            <table class="table tabla-estadistica table-hover mb-0" id="tabla-categoria-unificada">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Club</th>
                                <th>Pts</th>
                                <th>PJ</th>
                                        <th>PG</th>
                                        <th>PE</th>
                                        <th>PP</th>
                                        <th>GF</th>
                                        <th>GC</th>
                                        <th>DG</th>
                                        <th>Dto</th>
                            </tr>
                        </thead>
                        <tbody>
                                    <?php foreach ($tabla_categoria_unificada as $i => $r): ?>
                                    <tr class="<?php echo $i===0?'pos-1':($i===1?'pos-2':($i===2?'pos-3':'')); ?> <?php echo $i >= $top20_cat ? 'fila-top20-oculta' : ''; ?>">
                                <td><?php echo $i+1; ?></td>
                                        <td><strong><?php echo htmlspecialchars(trim(($r['divisiones'] ?? '') . ' - ' . $r['club_nombre'])); ?></strong></td>
                                        <td><strong><?php echo (int)($r['puntos_net'] ?? $r['puntos']); ?></strong></td>
                                        <td><?php echo (int)$r['partidos_jugados']; ?></td>
                                        <td><?php echo (int)$r['partidos_ganados']; ?></td>
                                        <td><?php echo (int)$r['partidos_empatados']; ?></td>
                                        <td><?php echo (int)$r['partidos_perdidos']; ?></td>
                                        <td><?php echo (int)$r['goles_a_favor']; ?></td>
                                        <td><?php echo (int)$r['goles_en_contra']; ?></td>
                                        <td><?php echo (int)($r['diferencia_goles'] ?? 0); ?></td>
                                        <td><?php echo htmlspecialchars(fadi_format_dto_tabla($r['dto'] ?? 0)); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                        <?php if (count($tabla_categoria_unificada) > $top20_cat): ?>
                        <div class="text-center py-2 border-top bg-light">
                            <button type="button" class="btn btn-sm btn-outline-primary js-ver-todas-cat" data-table-id="tabla-categoria-unificada">Ver todas</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary js-volver-top20-cat" data-table-id="tabla-categoria-unificada" style="display:none">Ver solo Top 20</button>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Tabla por localía: oficial y promocional, como local y como visitante -->
        <?php if (($solo_tablas_jornada && ($zona_seleccionada || $todas_juntas)) || (!$solo_campania && !$solo_tablas_unificadas && !$solo_tablas_categoria && !$solo_invictos)): ?>
        <?php
        $tablas_localia = [
            ['titulo' => 'TABLA x JORNADA', 'subtitulo' => 'Jornadas de local - Oficiales', 'clase_header' => 'bg-success', 'datos' => $tabla_local_oficial],
            ['titulo' => 'TABLA x JORNADA', 'subtitulo' => 'Jornadas de local - Promocionales', 'clase_header' => 'bg-success', 'datos' => $tabla_local_promocional],
            ['titulo' => 'TABLA x JORNADA', 'subtitulo' => 'Jornadas de visitante - Oficiales', 'clase_header' => 'bg-info', 'datos' => $tabla_visitante_oficial],
            ['titulo' => 'TABLA x JORNADA', 'subtitulo' => 'Jornadas de visitante - Promocionales', 'clase_header' => 'bg-info', 'datos' => $tabla_visitante_promocional],
        ];
        $top20_localia = 20;
        ?>
        <div class="row g-4">
            <?php foreach ($tablas_localia as $idx_loc => $tl): ?>
            <div class="col-lg-6">
                <div class="card stat-card shadow-sm h-100">
                    <div class="card-header <?php echo $tl['clase_header']; ?> text-white">
                        <h5 class="mb-0"><?php echo htmlspecialchars($tl['titulo']); ?></h5>
                        <small class="opacity-75"><?php echo htmlspecialchars($tl['subtitulo'] ?? ''); ?></small>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($tl['datos'])): ?>
                        <p class="text-muted p-3 mb-0">No hay partidos jugados aún.</p>
                        <?php else: ?>
                        <div class="contenedor-tabla-estadistica">
                            <table class="table tabla-estadistica table-hover mb-0" id="tabla-localia-<?php echo $idx_loc; ?>">
                                <thead>
                                    <tr><th>#</th><th>Club</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>GF</th><th>GC</th><th>DG</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($tl['datos'] as $i => $r): ?>
                                    <tr class="<?php echo $i===0?'pos-1':($i===1?'pos-2':($i===2?'pos-3':'')); ?> <?php echo $i >= $top20_localia ? 'fila-top20-oculta' : ''; ?>">
                                        <td><?php echo $i+1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($r['nombre']); ?></strong></td>
                                        <td><strong><?php echo (int)$r['puntos']; ?></strong></td>
                                        <td><?php echo (int)$r['PJ']; ?></td>
                                        <td><?php echo (int)$r['PG']; ?></td>
                                        <td><?php echo (int)$r['PE']; ?></td>
                                        <td><?php echo (int)$r['PP']; ?></td>
                                        <td><?php echo (int)$r['GF']; ?></td>
                                        <td><?php echo (int)$r['GC']; ?></td>
                                        <td><?php echo (int)$r['DG']; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (count($tl['datos']) > $top20_localia): ?>
                        <div class="text-center py-2 border-top bg-light">
                            <button type="button" class="btn btn-sm btn-outline-primary ver-todas-localia" data-tabla="<?php echo $idx_loc; ?>">Ver todas</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary volver-top20-localia" data-tabla="<?php echo $idx_loc; ?>" style="display:none">Ver solo Top 20</button>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
                    </div>

        <?php endif; ?>

        <!-- Tablas x categoría (local y visitante) - solo en vista Tablas x categoría -->
        <?php
        $cat_localia_id = !empty($categorias) ? (int)$categorias[0]['id'] : 0;
        if ($solo_tablas_categoria && isset($_GET['categoria_id']) && (int)$_GET['categoria_id'] > 0) {
            foreach ($categorias as $c) {
                if ((int)$c['id'] === (int)$_GET['categoria_id']) { $cat_localia_id = (int)$c['id']; break; }
            }
        }
        $zona_id_ajax = $todas_juntas ? 'todas' : ($zona_seleccionada ? (int)$zona_seleccionada['id'] : '');
        $cat_ids_localia = array_column($categorias, 'id');
        $idx_cat_loc = array_search($cat_localia_id, $cat_ids_localia);
        $cat_anterior_localia = ($idx_cat_loc !== false && $idx_cat_loc > 0) ? (int)$cat_ids_localia[$idx_cat_loc - 1] : null;
        $cat_siguiente_localia = ($idx_cat_loc !== false && $idx_cat_loc < count($cat_ids_localia) - 1) ? (int)$cat_ids_localia[$idx_cat_loc + 1] : null;
        ?>
        <?php if ($solo_tablas_categoria && !$solo_invictos && ($zona_seleccionada || $todas_juntas) && $torneo_mostrar && !empty($zonas) && !empty($categorias)): ?>
        <div class="row g-4 mb-4" id="contenedor-tablas-localia-categoria" data-torneo-id="<?php echo (int)$torneo_mostrar['id']; ?>" data-zona-id="<?php echo htmlspecialchars($zona_id_ajax); ?>">
            <div class="col-12">
                <div class="card stat-card shadow-sm">
                    <div class="card-header d-flex flex-wrap align-items-center gap-2" style="background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff;">
                        <span class="me-2">Tablas x categoría (local y visitante)</span>
                        <div class="d-flex align-items-center gap-1">
                            <?php if ($cat_anterior_localia): ?>
                            <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-cat-nav-localia" title="Categoría anterior" data-categoria-id="<?php echo $cat_anterior_localia; ?>">&laquo;</a>
                        <?php else: ?>
                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled">&laquo;</span>
                            <?php endif; ?>
                            <select id="select-categoria-localia" class="form-select form-select-sm js-cat-select-localia" style="width: auto; min-width: 5rem;">
                                <?php foreach ($categorias as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === $cat_localia_id ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre'] ?? ''); ?></option>
                                    <?php endforeach; ?>
                            </select>
                            <?php if ($cat_siguiente_localia): ?>
                            <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-cat-nav-localia" title="Categoría siguiente" data-categoria-id="<?php echo $cat_siguiente_localia; ?>">&raquo;</a>
                            <?php else: ?>
                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled">&raquo;</span>
                        <?php endif; ?>
                    </div>
                </div>
                    <div class="card-body">
                        <div id="contenedor-tablas-localia-categoria-inner"><p class="text-muted mb-0">Cargando...</p></div>
            </div>
        </div>
            </div>
        </div>
        <?php endif; ?>

        <?php endif; ?>
        <?php else: ?>
        <div class="alert alert-info">Seleccioná torneo y división para ver las estadísticas.</div>
        <?php endif; ?>

        <?php endif; ?>
        <?php if ($solo_campania || $solo_tablas_unificadas || $solo_tablas_jornada || $solo_promedio_gol || $solo_valla_menos_vencida || $solo_tablas_categoria): ?>
        <p class="mt-4 mb-0"><a href="estadisticas.php" class="btn btn-outline-secondary btn-sm">&laquo; Volver a estadísticas</a></p>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function() {
        if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    })();
    </script>
    <script>
    (function() {
        var top20 = 20;
        function getTableById(id) { return document.getElementById(id); }
        document.querySelectorAll('.ver-todas-localia').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var idx = this.getAttribute('data-tabla');
                var table = getTableById('tabla-localia-' + idx);
                if (!table) return;
                table.querySelectorAll('tbody tr.fila-top20-oculta').forEach(function(tr) { tr.style.display = ''; tr.classList.remove('fila-top20-oculta'); });
                this.style.display = 'none';
                var volver = document.querySelector('.volver-top20-localia[data-tabla="' + idx + '"]');
                if (volver) volver.style.display = 'inline-block';
            });
        });
        document.querySelectorAll('.volver-top20-localia').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var idx = this.getAttribute('data-tabla');
                var table = getTableById('tabla-localia-' + idx);
                if (!table) return;
                var rows = table.querySelectorAll('tbody tr');
                for (var i = top20; i < rows.length; i++) { rows[i].style.display = 'none'; rows[i].classList.add('fila-top20-oculta'); }
                this.style.display = 'none';
                var verTodas = document.querySelector('.ver-todas-localia[data-tabla="' + idx + '"]');
                if (verTodas) verTodas.style.display = 'inline-block';
            });
        });
        document.querySelectorAll('.ver-todas-top20').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var tableId = this.getAttribute('data-table-id');
                var table = getTableById(tableId);
                if (!table) return;
                table.querySelectorAll('tbody tr.fila-top20-oculta').forEach(function(tr) { tr.style.display = ''; tr.classList.remove('fila-top20-oculta'); });
                this.style.display = 'none';
                var volver = document.querySelector('.volver-top20-btn[data-table-id="' + tableId + '"]');
                if (volver) volver.style.display = 'inline-block';
            });
        });
        document.querySelectorAll('.volver-top20-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var tableId = this.getAttribute('data-table-id');
                var table = getTableById(tableId);
                if (!table) return;
                var rows = table.querySelectorAll('tbody tr');
                for (var i = top20; i < rows.length; i++) { rows[i].style.display = 'none'; rows[i].classList.add('fila-top20-oculta'); }
                this.style.display = 'none';
                var verTodas = document.querySelector('.ver-todas-top20[data-table-id="' + tableId + '"]');
                if (verTodas) verTodas.style.display = 'inline-block';
            });
        });

        var contenedorCat = document.getElementById('contenedor-tabla-categoria-unificada');
        if (contenedorCat) {
            var torneoIdCat = contenedorCat.getAttribute('data-torneo-id') || '';
            function loadCategoria(categoriaId) {
                if (!torneoIdCat || !categoriaId) return;
                var url = 'ver_estadisticas_ajax_categoria.php?torneo_id=' + encodeURIComponent(torneoIdCat) + '&categoria_id=' + encodeURIComponent(categoriaId);
                fetch(url).then(function(r) { return r.json(); }).then(function(data) {
                    if (data && data.html) contenedorCat.innerHTML = data.html;
                }).catch(function() {});
            }
            contenedorCat.addEventListener('click', function(e) {
                var nav = e.target && e.target.closest ? e.target.closest('a.js-cat-nav') : null;
                if (nav) {
                    e.preventDefault();
                    loadCategoria(nav.getAttribute('data-categoria-id'));
                    return;
                }
                var btnVerTodas = e.target && e.target.closest ? e.target.closest('.js-ver-todas-cat') : null;
                if (btnVerTodas) {
                    var tid = btnVerTodas.getAttribute('data-table-id');
                    var tbl = getTableById(tid);
                    if (tbl) {
                        tbl.querySelectorAll('tbody tr.fila-top20-oculta').forEach(function(tr) { tr.style.display = ''; tr.classList.remove('fila-top20-oculta'); });
                        btnVerTodas.style.display = 'none';
                        var volver = contenedorCat.querySelector('.js-volver-top20-cat[data-table-id="' + tid + '"]');
                        if (volver) volver.style.display = 'inline-block';
                    }
                    return;
                }
                var btnVolver = e.target && e.target.closest ? e.target.closest('.js-volver-top20-cat') : null;
                if (btnVolver) {
                    var tid = btnVolver.getAttribute('data-table-id');
                    var tbl = getTableById(tid);
                    if (tbl) {
                        var rows = tbl.querySelectorAll('tbody tr');
                        for (var i = top20; i < rows.length; i++) { rows[i].style.display = 'none'; rows[i].classList.add('fila-top20-oculta'); }
                        btnVolver.style.display = 'none';
                        var verTodas = contenedorCat.querySelector('.js-ver-todas-cat[data-table-id="' + tid + '"]');
                        if (verTodas) verTodas.style.display = 'inline-block';
                    }
                }
            });
            contenedorCat.addEventListener('change', function(e) {
                if (e.target && e.target.classList && e.target.classList.contains('js-cat-select')) {
                    loadCategoria(e.target.value);
                }
            });
        }

        var contenedorLocaliaCat = document.getElementById('contenedor-tablas-localia-categoria');
        if (contenedorLocaliaCat) {
            var innerLocalia = document.getElementById('contenedor-tablas-localia-categoria-inner');
            var torneoIdLoc = contenedorLocaliaCat.getAttribute('data-torneo-id') || '';
            var zonaIdLoc = contenedorLocaliaCat.getAttribute('data-zona-id') || 'todas';
            function loadLocaliaCategoria(categoriaId) {
                if (!torneoIdLoc || !categoriaId) return;
                var url = 'ver_estadisticas_ajax_localia_categoria.php?torneo_id=' + encodeURIComponent(torneoIdLoc) + '&zona_id=' + encodeURIComponent(zonaIdLoc) + '&categoria_id=' + encodeURIComponent(categoriaId);
                if (innerLocalia) innerLocalia.innerHTML = '<p class="text-muted mb-0">Cargando...</p>';
                fetch(url).then(function(r) { return r.json(); }).then(function(data) {
                    if (data && data.html && innerLocalia) {
                        innerLocalia.innerHTML = data.html;
                        var sel = document.getElementById('select-categoria-localia');
                        if (sel) sel.value = categoriaId;
                    }
                }).catch(function() { if (innerLocalia) innerLocalia.innerHTML = '<p class="text-danger mb-0">Error al cargar.</p>'; });
            }
            contenedorLocaliaCat.addEventListener('click', function(e) {
                var nav = e.target && e.target.closest ? e.target.closest('a.js-cat-nav-localia') : null;
                if (nav) {
                    e.preventDefault();
                    loadLocaliaCategoria(nav.getAttribute('data-categoria-id'));
                    return;
                }
                var btnVer = e.target && e.target.closest ? e.target.closest('.js-ver-todas-localia-cat') : null;
                if (btnVer) {
                    var tid = btnVer.getAttribute('data-table-id');
                    var tbl = getTableById(tid);
                    if (tbl) {
                        tbl.querySelectorAll('tbody tr.fila-top20-oculta').forEach(function(tr) { tr.style.display = ''; tr.classList.remove('fila-top20-oculta'); });
                        btnVer.style.display = 'none';
                        var volver = contenedorLocaliaCat.querySelector('.js-volver-top20-localia-cat[data-table-id="' + tid + '"]');
                        if (volver) volver.style.display = 'inline-block';
                    }
                    return;
                }
                var btnVolver = e.target && e.target.closest ? e.target.closest('.js-volver-top20-localia-cat') : null;
                if (btnVolver) {
                    var tid = btnVolver.getAttribute('data-table-id');
                    var tbl = getTableById(tid);
                    if (tbl) {
                        var rows = tbl.querySelectorAll('tbody tr');
                        for (var i = top20; i < rows.length; i++) { rows[i].style.display = 'none'; rows[i].classList.add('fila-top20-oculta'); }
                        btnVolver.style.display = 'none';
                        var verTodas = contenedorLocaliaCat.querySelector('.js-ver-todas-localia-cat[data-table-id="' + tid + '"]');
                        if (verTodas) verTodas.style.display = 'inline-block';
                    }
                }
            });
            contenedorLocaliaCat.addEventListener('change', function(e) {
                if (e.target && e.target.classList && e.target.classList.contains('js-cat-select-localia')) {
                    loadLocaliaCategoria(e.target.value);
                }
            });
            var selLoc = document.getElementById('select-categoria-localia');
            if (selLoc && selLoc.value) loadLocaliaCategoria(selLoc.value);
        }
    })();
    </script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
