<?php
/**
 * Lógica compartida para index.php e index_ajax.php
 * Espera: $db, $torneo_activo, $zonas, $categorias ya cargados
 * Recibe: division_1, categoria_3, fecha_resultados, fecha_fixture vía $_GET
 * Define: $division_ids, $categoria_3_id, $fecha_resultados_get, $fecha_fixture_nav,
 *         $tablas_index, $titulo_tabla_3, $fecha_resultados_info, $max_fecha_zona, $todas_fechas_zona,
 *         $ultima_fecha_partidos, $proximas_fechas, $proximas_fechas_partidos, $fecha_fixture_mostrar,
 *         $numero_fecha_proxima_a_jugar (nº de fecha con pendientes más próxima en calendario: hoy/futuro; si no hay, la atrasada más reciente),
 *         $zona_nombre_actual, $nombres_promocional, $categorias_orden_juego,
 *         $movil_index_reorden_bloques (solo ligas: hoy en [fecha_próxima-2d, fecha_próxima) → orden “fixture cerca” en móvil)
 *         $movil_index_reorden_dia_partido (solo ligas: hoy = día de juego de la próxima fecha pendiente → resultados de fecha primero; la fecha mostrada se fuerza a esa jornada solo si no viene fecha_resultados en GET)
 *         $fecha_en_juego_hoy (nº de fecha con fecha_partido = hoy en la división actual, o null)
 */
if (!isset($hoy)) $hoy = date('Y-m-d');
require_once __DIR__ . '/index_paso_municipios_sur_helper.php';
require_once __DIR__ . '/fadi_desempate.php';
require_once __DIR__ . '/fixture_comparativa_categorias.php';

/**
 * Número de fecha del fixture con partidos pendientes más próximo en el tiempo:
 * prioriza fecha_partido >= hoy (la más cercana); si solo hay atrasadas, la más reciente en el pasado;
 * si solo falta fecha_partido, la de menor número.
 *
 * @param object $db instancia Database (método query)
 */
if (!function_exists('fadi_index_resolver_numero_fecha_proxima_pendiente')) {
    function fadi_index_resolver_numero_fecha_proxima_pendiente($db, int $torneo_id, string $filtro_zona_ff_sql_fragment, string $hoy): ?int
    {
        $sql = "
            SELECT DISTINCT ff.numero_fecha AS numero_fecha, ff.fecha_partido AS fecha_partido
            FROM fechas_fixture ff
            INNER JOIN partidos p ON p.fecha_fixture_id = ff.id
            WHERE ff.torneo_id = $torneo_id
              $filtro_zona_ff_sql_fragment
              AND NOT (p.jugado = 1 AND p.goles_local IS NOT NULL AND p.goles_visitante IS NOT NULL)
        ";
        $r = $db->query($sql);
        if (!$r || $r->num_rows === 0) {
            return null;
        }
        $hoy_ts = strtotime($hoy . ' 00:00:00');
        $futuro_hoy = [];
        $pasado = [];
        $sin_fecha = [];
        while ($row = $r->fetch_assoc()) {
            $n = (int) $row['numero_fecha'];
            $fp = $row['fecha_partido'] ?? null;
            if ($fp === null || $fp === '') {
                $sin_fecha[] = ['n' => $n, 'fp' => null];
                continue;
            }
            $ts = strtotime($fp . ' 00:00:00');
            if ($ts >= $hoy_ts) {
                $futuro_hoy[] = ['n' => $n, 'fp' => (string) $fp];
            } else {
                $pasado[] = ['n' => $n, 'fp' => (string) $fp];
            }
        }
        if ($futuro_hoy !== []) {
            usort($futuro_hoy, function ($a, $b) {
                $cmp = strcmp($a['fp'], $b['fp']);
                if ($cmp !== 0) {
                    return $cmp;
                }

                return $a['n'] <=> $b['n'];
            });

            return (int) $futuro_hoy[0]['n'];
        }
        if ($pasado !== []) {
            usort($pasado, function ($a, $b) {
                $cmp = strcmp($b['fp'], $a['fp']);
                if ($cmp !== 0) {
                    return $cmp;
                }

                return $a['n'] <=> $b['n'];
            });

            return (int) $pasado[0]['n'];
        }
        if ($sin_fecha !== []) {
            usort($sin_fecha, function ($a, $b) {
                return $a['n'] <=> $b['n'];
            });

            return (int) $sin_fecha[0]['n'];
        }

        return null;
    }
}

/**
 * Primera fecha de la zona con día de partido estrictamente posterior a $hoy (orden de calendario).
 */
if (!function_exists('fadi_index_numero_fecha_siguiente_por_calendario')) {
    function fadi_index_numero_fecha_siguiente_por_calendario($db, int $torneo_id, int $zona_id, string $hoy): ?int
    {
        $hoy_e = $db->escape($hoy);
        $r = $db->query("SELECT numero_fecha FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND fecha_partido IS NOT NULL AND fecha_partido != '' AND fecha_partido > '$hoy_e' ORDER BY fecha_partido ASC, numero_fecha ASC LIMIT 1");
        if ($r && $r->num_rows > 0) {
            return (int) $r->fetch_assoc()['numero_fecha'];
        }

        return null;
    }
}

$primera_zona_id = !empty($zonas) ? (int)$zonas[0]['id'] : null;
$primera_categoria_id = !empty($categorias) ? (int)$categorias[0]['id'] : null;

// Usar división guardada en cookie si no viene por GET (recordar última división visitada)
$zonas_ids = array_column($zonas, 'id');
$default_division = $primera_zona_id;
if (!isset($_GET['division_1']) || $_GET['division_1'] === '') {
    $cookie_div = isset($_COOKIE['fadi_division']) ? (int)$_COOKIE['fadi_division'] : 0;
    if ($cookie_div && in_array($cookie_div, $zonas_ids)) {
        $default_division = $cookie_div;
    }
}
$division_ids = [
    1 => isset($_GET['division_1']) && $_GET['division_1'] !== '' ? (int)$_GET['division_1'] : $default_division,
    3 => null,
];
$division_ids[3] = $division_ids[1];
$categoria_3_id = isset($_GET['categoria_3']) ? (int)$_GET['categoria_3'] : $primera_categoria_id;
$fecha_resultados_get = isset($_GET['fecha_resultados']) ? (int)$_GET['fecha_resultados'] : null;
$fecha_fixture_nav = isset($_GET['fecha_fixture']) ? (int)$_GET['fecha_fixture'] : null;

$orden_carga = [4, 2, 6, 0, 7, 5, 3, 1];
$categorias_orden_juego = [];
foreach ($orden_carga as $idx) {
    if (isset($categorias[$idx])) $categorias_orden_juego[] = $categorias[$idx];
}
for ($i = count($orden_carga); $i < count($categorias); $i++) {
    $categorias_orden_juego[] = $categorias[$i];
}

$ids_general = [];
$total_cat = count($categorias);
for ($i = 0; $i < min(6, $total_cat); $i++) {
    $ids_general[] = $categorias[$i]['id'];
}
$ids_general_str = !empty($ids_general) ? implode(',', array_map('intval', $ids_general)) : '';

$ids_promocional = [];
$nombres_promocional = [];
for ($i = max(0, $total_cat - 2); $i < $total_cat; $i++) {
    $ids_promocional[] = $categorias[$i]['id'];
    $nombres_promocional[] = $categorias[$i]['año_nacimiento'];
}
$ids_promocional_str = !empty($ids_promocional) ? implode(',', array_map('intval', $ids_promocional)) : '';

$tablas_index = [1 => [], 2 => [], 3 => [], 4 => [], 'promocional' => []];
$titulo_tabla_3 = '';
$fecha_resultados_info = null;
$max_fecha_zona = 0;
$todas_fechas_zona = [];
$proximas_fechas = [];
$ultima_fecha_partidos = [];
$proximas_fechas_partidos = [];
/** @var bool En móvil, mostrar el fixture “LA PRÓXIMA” antes del resto (hoy estrictamente anterior al día de juego de esa fecha). */
$movil_fixture_primero = false;
/** @var bool En vista celular (max-width 991.98px), reordenar bloques cerca del día de juego próximo. */
$movil_index_reorden_bloques = false;
/** @var bool En vista celular, el día de la próxima fecha pendiente: priorizar resultados de esa fecha. */
$movil_index_reorden_dia_partido = false;
/** @var string|null Y-m-d */
$fecha_partido_proxima_a_jugar = null;
$fecha_fixture_mostrar = 1;
$numero_fecha_proxima_a_jugar = null;
$zona_nombre_actual = '';
/** @var int|null Número de fecha cuyo día de partido es hoy en la zona de resultados (banner “En juego hoy”). */
$fecha_en_juego_hoy = null;

if ($torneo_activo) {
    $torneo_id = $torneo_activo['id'];
    foreach ($zonas as $z) {
        if ((int)$z['id'] === (int)$division_ids[1]) { $zona_nombre_actual = $z['nombre']; break; }
    }

    if ($ids_general_str && $division_ids[1] && empty($es_torneo_copa)) {
        $zona_id = $division_ids[1];
        $sql = "SELECT p.equipo_id, SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados, SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos, SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra, SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos FROM posiciones p INNER JOIN equipos_torneo et ON p.equipo_id = et.id INNER JOIN clubes cl ON et.club_id = cl.id WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id IN ($ids_general_str) AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%' GROUP BY p.equipo_id ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
        $res = $db->query($sql);
        $tabla = [];
        if ($res) while ($row = $res->fetch_assoc()) $tabla[] = $row;
        if (empty($tabla)) {
            // Sin datos en posiciones: cargar equipos activos de la zona, excluyendo LIBRE
            $res_equipos = $db->query("SELECT e.id as equipo_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo
                FROM equipos_torneo e
                INNER JOIN clubes c ON e.club_id = c.id
                WHERE e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND e.activo = 1 AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
                ORDER BY c.nombre");
            if ($res_equipos) {
                while ($eq = $res_equipos->fetch_assoc()) {
                    $tabla[] = [
                        'equipo_id' => $eq['equipo_id'],
                        'equipo_nombre' => $eq['equipo_nombre'],
                        'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                        'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                        'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0,
                        'dto' => 0, 'puntos_net' => 0
                    ];
                }
            }
            foreach ($tabla as $i => $row) { $tabla[$i]['posicion'] = $i + 1; }
        } else {
            // Hay datos en posiciones: completar nombres/escudos y filtrar LIBRE
            $ids_general_str_descuentos = !empty($ids_general) ? implode(',', array_map('intval', $ids_general)) : '0';
            $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND (tipo='oficiales' OR (tipo='categoria' AND categoria_id IN ($ids_general_str_descuentos))) GROUP BY equipo_id");
            $dto = [];
            if ($rd) while ($x = $rd->fetch_assoc()) $dto[$x['equipo_id']] = (int)$x['dto'];
            foreach ($tabla as $i => $row) {
                $eq = $db->query("SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = " . (int)$row['equipo_id']);
                $eqr = $eq && $eq->num_rows ? $eq->fetch_assoc() : null;
                if ($eqr && strpos(strtoupper(trim($eqr['nombre'])), 'LIBRE') === 0) {
                    unset($tabla[$i]);
                    continue;
                }
                $tabla[$i]['equipo_nombre'] = $eqr ? $eqr['nombre'] : '-';
                $tabla[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
                if (isset($tabla[$i])) {
                    $tabla[$i]['dto'] = isset($dto[$row['equipo_id']]) ? $dto[$row['equipo_id']] : 0;
                    $tabla[$i]['puntos_net'] = $row['puntos'] - $tabla[$i]['dto'];
                }
            }
            $tabla = array_values($tabla);
            fadi_desempate_ordenar_filas($tabla, $db, $torneo_id, $zona_id, [
                'contexto' => 'general',
                'ids_general' => $ids_general,
                'ids_promocional' => $ids_promocional,
            ]);
            foreach ($tabla as $i => $row) { $tabla[$i]['posicion'] = $i + 1; }
        }
        $tablas_index[1] = $tabla;
    }

    if ($ids_promocional_str && $division_ids[1]) {
        $zona_id = $division_ids[1];
        $sql_prom = "SELECT p.equipo_id, SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados, SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos, SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra, SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos FROM posiciones p INNER JOIN equipos_torneo et ON p.equipo_id = et.id INNER JOIN clubes cl ON et.club_id = cl.id WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id IN ($ids_promocional_str) AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%' GROUP BY p.equipo_id ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
        $res_prom = $db->query($sql_prom);
        $tabla_prom = [];
        if ($res_prom) while ($row = $res_prom->fetch_assoc()) $tabla_prom[] = $row;
        if (empty($tabla_prom)) {
            // Sin datos en posiciones: cargar equipos activos de la zona, excluyendo LIBRE
            $res_eq = $db->query("SELECT e.id as equipo_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo
                FROM equipos_torneo e
                INNER JOIN clubes c ON e.club_id = c.id
                WHERE e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND e.activo = 1 AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
                ORDER BY c.nombre");
            if ($res_eq) while ($eq = $res_eq->fetch_assoc()) {
                $tabla_prom[] = [
                    'equipo_id' => $eq['equipo_id'],
                    'equipo_nombre' => $eq['equipo_nombre'],
                    'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                    'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                    'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0,
                    'dto' => 0, 'puntos_net' => 0
                ];
            }
            foreach ($tabla_prom as $i => $row) { $tabla_prom[$i]['posicion'] = $i + 1; }
        } else {
            // Hay datos en posiciones: completar nombres/escudos y filtrar LIBRE
            $ids_prom_str_dto = !empty($ids_promocional) ? implode(',', array_map('intval', $ids_promocional)) : '0';
            $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND (tipo='promocional' OR (tipo='categoria' AND categoria_id IN ($ids_prom_str_dto))) GROUP BY equipo_id");
            $dto_prom = [];
            if ($rd) while ($x = $rd->fetch_assoc()) $dto_prom[$x['equipo_id']] = (int)$x['dto'];
            foreach ($tabla_prom as $i => $row) {
                $eq = $db->query("SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = " . (int)$row['equipo_id']);
                $eqr = $eq && $eq->num_rows ? $eq->fetch_assoc() : null;
                if ($eqr && strpos(strtoupper(trim($eqr['nombre'])), 'LIBRE') === 0) {
                    unset($tabla_prom[$i]);
                    continue;
                }
                $tabla_prom[$i]['equipo_nombre'] = $eqr ? $eqr['nombre'] : '-';
                $tabla_prom[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
                if (isset($tabla_prom[$i])) {
                    $tabla_prom[$i]['dto'] = isset($dto_prom[$row['equipo_id']]) ? $dto_prom[$row['equipo_id']] : 0;
                    $tabla_prom[$i]['puntos_net'] = $row['puntos'] - $tabla_prom[$i]['dto'];
                }
            }
            $tabla_prom = array_values($tabla_prom);
            fadi_desempate_ordenar_filas($tabla_prom, $db, $torneo_id, $zona_id, [
                'contexto' => 'promocional',
                'ids_general' => $ids_general,
                'ids_promocional' => $ids_promocional,
            ]);
            foreach ($tabla_prom as $i => $row) { $tabla_prom[$i]['posicion'] = $i + 1; }
        }
        $tablas_index['promocional'] = $tabla_prom;
    }

    if ($division_ids[3] && $categoria_3_id && empty($es_torneo_copa)) {
        $zona_id = $division_ids[3];
        $sql3 = "SELECT p.equipo_id, p.partidos_jugados, p.partidos_ganados, p.partidos_empatados, p.partidos_perdidos, p.goles_a_favor, p.goles_en_contra, p.diferencia_goles, p.puntos FROM posiciones p INNER JOIN equipos_torneo et ON p.equipo_id = et.id INNER JOIN clubes cl ON et.club_id = cl.id WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id = $categoria_3_id AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%' ORDER BY p.puntos DESC, p.diferencia_goles DESC, p.goles_a_favor DESC";
        $res3 = $db->query($sql3);
        $tabla3 = [];
        if ($res3) while ($row = $res3->fetch_assoc()) $tabla3[] = $row;
        if (empty($tabla3)) {
            // Sin datos en posiciones: cargar equipos activos de la zona, excluyendo LIBRE
            $res_equipos3 = $db->query("SELECT e.id as equipo_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo
                FROM equipos_torneo e
                INNER JOIN clubes c ON e.club_id = c.id
                WHERE e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND e.activo = 1 AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
                ORDER BY c.nombre");
            if ($res_equipos3) {
                while ($eq = $res_equipos3->fetch_assoc()) {
                    $tabla3[] = [
                        'equipo_id' => $eq['equipo_id'],
                        'equipo_nombre' => $eq['equipo_nombre'],
                        'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                        'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                        'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0,
                        'dto' => 0, 'puntos_net' => 0
                    ];
                }
            }
            foreach ($tabla3 as $i => $row) { $tabla3[$i]['posicion'] = $i + 1; }
        } else {
            // Hay datos en posiciones: completar nombres/escudos y filtrar LIBRE
            $rd3 = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND tipo='categoria' AND categoria_id=$categoria_3_id GROUP BY equipo_id");
            $dto3 = [];
            if ($rd3) while ($x = $rd3->fetch_assoc()) $dto3[$x['equipo_id']] = (int)$x['dto'];
            foreach ($tabla3 as $i => $row) {
                $eq = $db->query("SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = " . (int)$row['equipo_id']);
                $eqr = $eq && $eq->num_rows ? $eq->fetch_assoc() : null;
                if ($eqr && strpos(strtoupper(trim($eqr['nombre'])), 'LIBRE') === 0) {
                    unset($tabla3[$i]);
                    continue;
                }
                $tabla3[$i]['equipo_nombre'] = $eqr ? $eqr['nombre'] : '-';
                $tabla3[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
                if (isset($tabla3[$i])) {
                    $tabla3[$i]['dto'] = isset($dto3[$row['equipo_id']]) ? $dto3[$row['equipo_id']] : 0;
                    $tabla3[$i]['puntos_net'] = $row['puntos'] - $tabla3[$i]['dto'];
                }
            }
            $tabla3 = array_values($tabla3);
            fadi_desempate_ordenar_filas($tabla3, $db, $torneo_id, $zona_id, [
                'contexto' => 'categoria',
                'categoria_id' => $categoria_3_id,
                'ids_general' => $ids_general,
                'ids_promocional' => $ids_promocional,
            ]);
            foreach ($tabla3 as $i => $row) { $tabla3[$i]['posicion'] = $i + 1; }
        }
        $tablas_index[3] = $tabla3;
        foreach ($categorias as $c) {
            if ((int)$c['id'] === $categoria_3_id) { $titulo_tabla_3 = (string)$c['año_nacimiento']; break; }
        }
        if (!$titulo_tabla_3 && $categoria_3_id) $titulo_tabla_3 = '';
    }

    $ultima_fecha = null;
    if (!empty($zonas) && $division_ids[1]) {
        $zona_id_resultados = $division_ids[1];
        $hoy_e = $db->escape($hoy);
        $r_hoy_ix = $db->query("SELECT numero_fecha FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = " . (int) $zona_id_resultados . " AND fecha_partido = '$hoy_e' LIMIT 1");
        if ($r_hoy_ix && $r_hoy_ix->num_rows > 0) {
            $fecha_en_juego_hoy = (int) $r_hoy_ix->fetch_assoc()['numero_fecha'];
        }
        // En torneos de copa (por clubes) queremos considerar TODOS los cruces del torneo,
        // sin filtrar por zona/división. En ligas sí se filtra por zona.
        $filtro_zona_ff = (isset($es_torneo_copa) && $es_torneo_copa) ? '' : " AND ff.zona_id = $zona_id_resultados";
        $filtro_zona_sf = (isset($es_torneo_copa) && $es_torneo_copa) ? '' : " AND zona_id = $zona_id_resultados";

        $sql_ultima = "SELECT DISTINCT ff.numero_fecha, ff.fecha_partido
                       FROM fechas_fixture ff
                       INNER JOIN partidos p ON ff.id = p.fecha_fixture_id
                       WHERE ff.torneo_id = $torneo_id
                         $filtro_zona_ff
                         AND p.jugado = 1
                         AND p.goles_local IS NOT NULL
                         AND p.goles_visitante IS NOT NULL
                       ORDER BY ff.numero_fecha DESC
                       LIMIT 1";
        $res_ultima = $db->query($sql_ultima);
        if ($res_ultima && $res_ultima->num_rows > 0) $ultima_fecha = $res_ultima->fetch_assoc();
        $sql_fechas = "SELECT DISTINCT numero_fecha FROM fechas_fixture WHERE torneo_id = $torneo_id" . $filtro_zona_sf . " ORDER BY numero_fecha ASC";
        $r_fechas = $db->query($sql_fechas);
        if ($r_fechas) while ($f = $r_fechas->fetch_assoc()) $todas_fechas_zona[] = (int)$f['numero_fecha'];
        $max_fecha_zona = !empty($todas_fechas_zona) ? max($todas_fechas_zona) : 0;
        $numero_fecha_proxima_a_jugar = fadi_index_resolver_numero_fecha_proxima_pendiente($db, (int) $torneo_id, $filtro_zona_ff, $hoy);
        $fecha_partido_proxima_a_jugar = null;
        if ($numero_fecha_proxima_a_jugar !== null) {
            $nfpx = (int) $numero_fecha_proxima_a_jugar;
            $r_fpjx = $db->query("SELECT fecha_partido FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = " . (int) $zona_id_resultados . " AND numero_fecha = $nfpx LIMIT 1");
            if ($r_fpjx && $r_fpjx->num_rows > 0) {
                $fecha_partido_proxima_a_jugar = $r_fpjx->fetch_assoc()['fecha_partido'] ?? null;
            }
        }
        $numero_fecha_mostrada = $fecha_resultados_get;
        if ($numero_fecha_mostrada === null || $numero_fecha_mostrada < 1) {
            // Si la fecha de hoy es igual a la fecha de juego de una fecha del torneo, mostrar esa
            $sql_fecha_hoy = "SELECT numero_fecha FROM fechas_fixture WHERE torneo_id = $torneo_id" . $filtro_zona_sf . " AND fecha_partido = '$hoy' LIMIT 1";
            $fecha_hoy = $db->query($sql_fecha_hoy);
            if ($fecha_hoy && $fecha_hoy->num_rows > 0) {
                $numero_fecha_mostrada = (int)$fecha_hoy->fetch_assoc()['numero_fecha'];
            } else {
                // Si no: mostrar la fecha cuya fecha de juego es la más reciente menor a hoy
                $sql_fecha_antes = "SELECT numero_fecha FROM fechas_fixture WHERE torneo_id = $torneo_id" . $filtro_zona_sf . " AND fecha_partido < '$hoy' ORDER BY fecha_partido DESC LIMIT 1";
                $fecha_antes_hoy = $db->query($sql_fecha_antes);
                if ($fecha_antes_hoy && $fecha_antes_hoy->num_rows > 0) {
                    $numero_fecha_mostrada = (int)$fecha_antes_hoy->fetch_assoc()['numero_fecha'];
                } else {
                    $numero_fecha_mostrada = $ultima_fecha ? (int)$ultima_fecha['numero_fecha'] : 1;
                }
            }
        }
        // Día de juego de la próxima pendiente: priorizar esa fecha solo si el usuario no eligió otra (flechas / GET).
        if (
            empty($es_torneo_copa)
            && !empty($fecha_partido_proxima_a_jugar)
            && (string) $hoy === (string) $fecha_partido_proxima_a_jugar
            && $numero_fecha_proxima_a_jugar !== null
            && ($fecha_resultados_get === null || $fecha_resultados_get < 1)
        ) {
            $numero_fecha_mostrada = (int) $numero_fecha_proxima_a_jugar;
        }
        if ($numero_fecha_mostrada > $max_fecha_zona) $numero_fecha_mostrada = $max_fecha_zona;
        if ($numero_fecha_mostrada < 1) $numero_fecha_mostrada = 1;
        $fecha_resultados_info = ['numero_fecha' => $numero_fecha_mostrada, 'zona_nombre' => $zona_nombre_actual, 'fecha_partido' => null];
        $rz = $db->query("
            SELECT z.nombre AS nombre_zona_ff, ff.fecha_partido
            FROM fechas_fixture ff
            INNER JOIN zonas_torneo z ON ff.zona_id = z.id
            WHERE ff.torneo_id = $torneo_id
              $filtro_zona_ff
              AND ff.numero_fecha = $numero_fecha_mostrada
            LIMIT 1
        ");
        if ($rz && $rz->num_rows > 0) {
            $row_rz = $rz->fetch_assoc();
            if (!empty($row_rz['nombre_zona_ff'])) {
                $fecha_resultados_info['zona_nombre'] = $row_rz['nombre_zona_ff'];
            }
            $fecha_resultados_info['fecha_partido'] = isset($row_rz['fecha_partido']) ? $row_rz['fecha_partido'] : null;
        }
        if (empty($fecha_resultados_info['zona_nombre']) && empty($es_torneo_copa)) {
            $zn_ix = $db->query("SELECT nombre FROM zonas_torneo WHERE id = " . (int) $zona_id_resultados . " LIMIT 1");
            $fecha_resultados_info['zona_nombre'] = $zn_ix && $zn_ix->num_rows ? $zn_ix->fetch_assoc()['nombre'] : '';
        }
        $fecha_fixture_id_sel = null;
        $zona_id_fixture_sel = isset($zona_id_resultados) ? (int)$zona_id_resultados : 0;
        $sql_ff_id = "SELECT id, zona_id FROM fechas_fixture WHERE torneo_id = $torneo_id" . $filtro_zona_sf . " AND numero_fecha = $numero_fecha_mostrada LIMIT 1";
        $ff_id_res = $db->query($sql_ff_id);
        if ($ff_id_res && $ff_id_res->num_rows > 0) {
            $ffrow_ff = $ff_id_res->fetch_assoc();
            $fecha_fixture_id_sel = (int)$ffrow_ff['id'];
            $zona_id_fixture_sel = (int)$ffrow_ff['zona_id'];
            // Traer TODOS los cruces (club vs club) de la fecha seleccionada.
            $partidos_ultima = $db->query("
                SELECT DISTINCT
                    p.equipo_local_id,
                    p.equipo_visitante_id,
                    cl.nombre  AS local_nombre,
                    cl.escudo  AS local_escudo,
                    cv.nombre  AS visitante_nombre,
                    cv.escudo  AS visitante_escudo
                FROM partidos p
                INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                INNER JOIN clubes cl ON el.club_id = cl.id
                INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                INNER JOIN clubes cv ON ev.club_id = cv.id
                WHERE p.torneo_id = $torneo_id
                  AND p.fecha_fixture_id = $fecha_fixture_id_sel
                ORDER BY el.numero_equipo, ev.numero_equipo
            ");
            if ($partidos_ultima) {
                while ($enf = $partidos_ultima->fetch_assoc()) {
                    $key = $enf['equipo_local_id'] . '_' . $enf['equipo_visitante_id'];
                    $ultima_fecha_partidos[$key] = ['local_nombre' => $enf['local_nombre'], 'visitante_nombre' => $enf['visitante_nombre'], 'local_escudo' => $enf['local_escudo'] ?? '', 'visitante_escudo' => $enf['visitante_escudo'] ?? '', 'categorias' => []];
                    foreach ($categorias as $cat) {
                        $partido_cat = $db->query("SELECT p.goles_local, p.goles_visitante FROM partidos p WHERE p.torneo_id = $torneo_id AND p.fecha_fixture_id = $fecha_fixture_id_sel AND p.equipo_local_id = {$enf['equipo_local_id']} AND p.equipo_visitante_id = {$enf['equipo_visitante_id']} AND p.categoria_id = {$cat['id']} LIMIT 1");
                        if ($partido_cat && $partido_cat->num_rows > 0) {
                            $pcat = $partido_cat->fetch_assoc();
                            $ultima_fecha_partidos[$key]['categorias'][$cat['id']] = ['nombre' => (string)$cat['año_nacimiento'], 'goles_local' => $pcat['goles_local'] !== null ? (int)$pcat['goles_local'] : '-', 'goles_visitante' => $pcat['goles_visitante'] !== null ? (int)$pcat['goles_visitante'] : '-', 'orden' => (int)$cat['año_nacimiento']];
                        } else {
                            $ultima_fecha_partidos[$key]['categorias'][$cat['id']] = ['nombre' => (string)$cat['año_nacimiento'], 'goles_local' => '-', 'goles_visitante' => '-', 'orden' => (int)$cat['año_nacimiento']];
                        }
                    }
                    $elid_pen = (int)$enf['equipo_local_id'];
                    $e_vid_pen = (int)$enf['equipo_visitante_id'];
                    $nf_pen = (int)$numero_fecha_mostrada;
                    $zpen = (int)$zona_id_fixture_sel;
                    $rpen = $db->query("SELECT ganador_penales FROM copa_penales WHERE torneo_id = " . (int)$torneo_id . " AND zona_id = $zpen AND numero_fecha = $nf_pen AND equipo_local_id = $elid_pen AND equipo_visitante_id = $e_vid_pen LIMIT 1");
                    $gp = '';
                    if ($rpen && $rpen->num_rows > 0) {
                        $g = $rpen->fetch_assoc()['ganador_penales'] ?? '';
                        $gp = ($g === 'L' || $g === 'V') ? $g : '';
                    }
                    if ($gp === '') {
                        $rpen2 = $db->query("SELECT ganador_penales FROM copa_penales WHERE torneo_id = " . (int)$torneo_id . " AND numero_fecha = $nf_pen AND equipo_local_id = $elid_pen AND equipo_visitante_id = $e_vid_pen LIMIT 1");
                        if ($rpen2 && $rpen2->num_rows > 0) {
                            $g2 = $rpen2->fetch_assoc()['ganador_penales'] ?? '';
                            $gp = ($g2 === 'L' || $g2 === 'V') ? $g2 : '';
                        }
                    }
                    $ultima_fecha_partidos[$key]['ganador_penales'] = $gp;
                }
                // Reordenar: partidos vs LIBRE al final
                $no_libre = [];
                $con_libre = [];
                foreach ($ultima_fecha_partidos as $k => $enf) {
                    $tiene_libre = (isset($enf['local_nombre']) && strpos(strtoupper(trim($enf['local_nombre'])), 'LIBRE') === 0)
                        || (isset($enf['visitante_nombre']) && strpos(strtoupper(trim($enf['visitante_nombre'])), 'LIBRE') === 0);
                    if ($tiene_libre) {
                        $con_libre[$k] = $enf;
                    } else {
                        $no_libre[$k] = $enf;
                    }
                }
                $ultima_fecha_partidos = array_merge($no_libre, $con_libre);
        }
        }
        $numero_proxima_default = $numero_fecha_mostrada + 1;
        $es_dia_partido_resultados = !empty($fecha_resultados_info['fecha_partido'])
            && (string) $fecha_resultados_info['fecha_partido'] === (string) $hoy;
        $sig_fecha_calendario = null;
        $fixture_post_1345_siguiente_jornada = empty($es_torneo_copa)
            && $es_dia_partido_resultados
            && date('H:i') >= '13:45'
            && $fecha_fixture_nav === null;
        if ($fixture_post_1345_siguiente_jornada) {
            $sig_fecha_calendario = fadi_index_numero_fecha_siguiente_por_calendario($db, (int) $torneo_id, (int) $zona_id_resultados, $hoy);
            if ($sig_fecha_calendario !== null) {
                $numero_proxima_default = $sig_fecha_calendario;
            }
        }
        if ($numero_proxima_default > $max_fecha_zona) $numero_proxima_default = $max_fecha_zona;
        if ($numero_proxima_default < 1) $numero_proxima_default = 1;
        $fecha_fixture_mostrar = $fecha_fixture_nav !== null ? $fecha_fixture_nav : $numero_proxima_default;
        if ($fecha_fixture_mostrar > $max_fecha_zona) $fecha_fixture_mostrar = $max_fecha_zona;
        if ($fecha_fixture_mostrar < 1) $fecha_fixture_mostrar = 1;
        $fixture_vista_es_proxima = ($numero_fecha_proxima_a_jugar !== null && (int) $fecha_fixture_mostrar === (int) $numero_fecha_proxima_a_jugar)
            || ($fixture_post_1345_siguiente_jornada && $sig_fecha_calendario !== null && (int) $fecha_fixture_mostrar === (int) $sig_fecha_calendario);
        $sql_proximas = "SELECT DISTINCT ff.numero_fecha, ff.fecha_partido, ff.zona_id FROM fechas_fixture ff INNER JOIN partidos p ON ff.id = p.fecha_fixture_id WHERE ff.torneo_id = $torneo_id AND ff.zona_id = $zona_id_resultados AND ff.numero_fecha = $fecha_fixture_mostrar ORDER BY ff.numero_fecha ASC LIMIT 1";
        $res_proximas = $db->query($sql_proximas);
        if ($res_proximas && $res_proximas->num_rows > 0) {
            while ($fecha_data = $res_proximas->fetch_assoc()) {
                $proximas_fechas[] = $fecha_data;
                $fecha_fixture_id_proxima = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = {$fecha_data['zona_id']} AND numero_fecha = {$fecha_data['numero_fecha']} LIMIT 1")->fetch_assoc()['id'];
                $partidos_proxima = $db->query("SELECT DISTINCT p.equipo_local_id, p.equipo_visitante_id, cl.nombre as local_nombre, cl.escudo as local_escudo, cv.nombre as visitante_nombre, cv.escudo as visitante_escudo FROM partidos p INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id INNER JOIN clubes cl ON el.club_id = cl.id INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id INNER JOIN clubes cv ON ev.club_id = cv.id WHERE p.torneo_id = $torneo_id AND p.fecha_fixture_id = $fecha_fixture_id_proxima ORDER BY el.numero_equipo, ev.numero_equipo");
                $partidos_fecha = [];
                if ($partidos_proxima) {
                    while ($p = $partidos_proxima->fetch_assoc()) {
                        $key = $p['equipo_local_id'] . '_' . $p['equipo_visitante_id'];
                        if (!isset($partidos_fecha[$key])) {
                            $partidos_fecha[$key] = [
                                'equipo_local_id' => (int) $p['equipo_local_id'],
                                'equipo_visitante_id' => (int) $p['equipo_visitante_id'],
                                'local_nombre' => $p['local_nombre'],
                                'visitante_nombre' => $p['visitante_nombre'],
                                'local_escudo' => $p['local_escudo'] ?? '',
                                'visitante_escudo' => $p['visitante_escudo'] ?? '',
                            ];
                        }
                    }
                }
                if (!empty($fixture_vista_es_proxima) && $partidos_fecha !== []) {
                    foreach ($partidos_fecha as $pk => &$enfProx) {
                        $enfProx['comparativa_sinoptico'] = fadi_fixture_comparativa_sinoptico_standings(
                            $db,
                            (int) $torneo_id,
                            (int) $zona_id_resultados,
                            (int) $enfProx['equipo_local_id'],
                            (int) $enfProx['equipo_visitante_id'],
                            $categorias,
                            (string) ($enfProx['local_nombre'] ?? ''),
                            (string) ($enfProx['visitante_nombre'] ?? ''),
                            (string) ($torneo_activo['nombre'] ?? '')
                        );
                    }
                    unset($enfProx);
                }
                $proximas_fechas_partidos[$fecha_data['numero_fecha']] = $partidos_fecha;
            }
        }
        $movil_fixture_primero = !empty($fecha_partido_proxima_a_jugar)
            && empty($es_torneo_copa)
            && strcmp($hoy, (string) $fecha_partido_proxima_a_jugar) < 0;
        $movil_index_reorden_dia_partido = !empty($fecha_partido_proxima_a_jugar)
            && empty($es_torneo_copa)
            && (string) $hoy === (string) $fecha_partido_proxima_a_jugar;
        if (!empty($fecha_partido_proxima_a_jugar) && empty($es_torneo_copa)) {
            $fp_ts = strtotime((string) $fecha_partido_proxima_a_jugar . ' 00:00:00');
            $hoy_ts = strtotime($hoy . ' 00:00:00');
            if ($fp_ts !== false && $hoy_ts !== false) {
                $inicio_ventana = $fp_ts - 2 * 86400;
                $movil_index_reorden_bloques = ($hoy_ts >= $inicio_ventana && $hoy_ts < $fp_ts);
            }
        }
    }
}
