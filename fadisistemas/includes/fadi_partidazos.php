<?php
/**
 * PARTIDAZOS: cruces de la próxima fecha donde ambos equipos están bien arriba en la tabla
 * y con poca diferencia de puntos (misma lógica de tablas que ver_tablas por categoría).
 */
declare(strict_types=1);

require_once __DIR__ . '/fadi_desempate.php';
require_once __DIR__ . '/fadi_division_colores.php';

if (!function_exists('fadi_partidazos_resolver_proxima_fecha')) {
    /**
     * Misma lógica que fadi_index_resolver_numero_fecha_proxima_pendiente (solo esta zona).
     *
     * @param object $db
     */
    function fadi_partidazos_resolver_proxima_fecha($db, int $torneo_id, int $zona_id, string $hoy): ?int
    {
        $tid = (int) $torneo_id;
        $zid = (int) $zona_id;
        $sql = "
            SELECT DISTINCT ff.numero_fecha AS numero_fecha, ff.fecha_partido AS fecha_partido
            FROM fechas_fixture ff
            INNER JOIN partidos p ON p.fecha_fixture_id = ff.id
            WHERE ff.torneo_id = $tid
              AND ff.zona_id = $zid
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
 * @return array{0: list<array<string,mixed>>, 1: list<int>, 2: list<int>}
 */
function fadi_partidazos_categorias_y_contexto($db): array
{
    $categorias = [];
    $r = $db->query('SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC');
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $categorias[] = $row;
        }
    }
    $total = count($categorias);
    $ids_general = [];
    for ($i = 0; $i < min(6, $total); $i++) {
        $ids_general[] = (int) $categorias[$i]['id'];
    }
    $ids_promocional = [];
    for ($i = max(0, $total - 2); $i < $total; $i++) {
        $ids_promocional[] = (int) $categorias[$i]['id'];
    }

    return [$categorias, $ids_general, $ids_promocional];
}

/**
 * @return list<array<string,mixed>>
 */
function fadi_partidazos_equipos_zona($db, int $torneo_id, int $zona_id): array
{
    $out = [];
    $r = $db->query("SELECT e.id as equipo_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo
        FROM equipos_torneo e
        INNER JOIN clubes c ON e.club_id = c.id
        WHERE e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND e.activo = 1
          AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
        ORDER BY e.numero_equipo");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * Tabla de una categoría con posición y puntos_net (después de desempates).
 *
 * @return list<array<string,mixed>>
 */
function fadi_partidazos_tabla_categoria_ordenada(
    $db,
    int $torneo_id,
    int $zona_id,
    array $categoria,
    array $ids_general,
    array $ids_promocional,
    array $equipos_zona
): array {
    $categoria_id = (int) $categoria['id'];
    $query = "SELECT p.*, e.club_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo
        FROM posiciones p
        INNER JOIN equipos_torneo e ON p.equipo_id = e.id
        INNER JOIN clubes c ON e.club_id = c.id
        WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id = $categoria_id
          AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
        ORDER BY p.puntos DESC, p.diferencia_goles DESC, p.goles_a_favor DESC";
    $result_posiciones = $db->query($query);
    $posiciones = [];
    if ($result_posiciones) {
        while ($pos = $result_posiciones->fetch_assoc()) {
            $posiciones[] = $pos;
        }
    }
    if ($posiciones === [] && $equipos_zona !== []) {
        foreach ($equipos_zona as $i => $eq) {
            $posiciones[] = [
                'equipo_id' => $eq['equipo_id'],
                'equipo_nombre' => $eq['equipo_nombre'],
                'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0,
            ];
        }
    }
    $dto_por_cat = [];
    $r2 = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos
        WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND tipo='categoria' AND categoria_id=$categoria_id
        GROUP BY equipo_id");
    if ($r2) {
        while ($x = $r2->fetch_assoc()) {
            $dto_por_cat[(int) $x['equipo_id']] = (int) $x['dto'];
        }
    }
    foreach ($posiciones as $i => $pos) {
        $dto = isset($dto_por_cat[(int) $pos['equipo_id']]) ? $dto_por_cat[(int) $pos['equipo_id']] : 0;
        $posiciones[$i]['dto'] = $dto;
        $posiciones[$i]['puntos_net'] = (int) $pos['puntos'] - $dto;
    }
    fadi_desempate_ordenar_filas($posiciones, $db, $torneo_id, $zona_id, [
        'contexto' => 'categoria',
        'categoria_id' => $categoria_id,
        'ids_general' => $ids_general,
        'ids_promocional' => $ids_promocional,
    ]);
    foreach ($posiciones as $i => $p) {
        $posiciones[$i]['posicion'] = $i + 1;
    }

    return $posiciones;
}

/**
 * Tabla general (suma de las 6 categorías más grandes): mismos criterios que ver_tablas.php.
 *
 * @param list<int> $ids_general
 * @param list<int> $ids_promocional
 * @param list<array<string,mixed>> $equipos_zona
 *
 * @return list<array<string,mixed>>
 */
function fadi_partidazos_tabla_general_ordenada(
    $db,
    int $torneo_id,
    int $zona_id,
    array $ids_general,
    array $ids_promocional,
    array $equipos_zona
): array {
    $tabla_general = [];
    if ($ids_general === []) {
        return [];
    }
    $ids_str = implode(',', array_map('intval', $ids_general));
    $sql = "SELECT p.equipo_id,
        SUM(p.partidos_jugados) AS partidos_jugados,
        SUM(p.partidos_ganados) AS partidos_ganados,
        SUM(p.partidos_empatados) AS partidos_empatados,
        SUM(p.partidos_perdidos) AS partidos_perdidos,
        SUM(p.goles_a_favor) AS goles_a_favor,
        SUM(p.goles_en_contra) AS goles_en_contra,
        SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles,
        SUM(p.puntos) AS puntos
        FROM posiciones p
        WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id IN ($ids_str)
        GROUP BY p.equipo_id
        ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
    $res = $db->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $tabla_general[] = $row;
        }
    }
    if ($tabla_general === [] && $equipos_zona !== []) {
        foreach ($equipos_zona as $eq) {
            $tabla_general[] = [
                'equipo_id' => $eq['equipo_id'],
                'equipo_nombre' => $eq['equipo_nombre'],
                'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0,
            ];
        }
    }
    $dto = [];
    $ids_general_str_descuentos = implode(',', array_map('intval', $ids_general));
    $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto
        FROM descuentos
        WHERE torneo_id=$torneo_id AND zona_id=$zona_id
        AND (
            tipo='oficiales'
            OR (tipo='categoria' AND categoria_id IN ($ids_general_str_descuentos))
        )
        GROUP BY equipo_id");
    if ($rd) {
        while ($x = $rd->fetch_assoc()) {
            $dto[(int) $x['equipo_id']] = (int) $x['dto'];
        }
    }
    foreach ($tabla_general as $i => $row) {
        if (!isset($tabla_general[$i]['equipo_nombre'])) {
            $eq = $db->query('SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = ' . (int) $row['equipo_id']);
            $eqr = $eq && $eq->num_rows > 0 ? $eq->fetch_assoc() : null;
            if ($eqr && strpos(strtoupper(trim((string) ($eqr['nombre'] ?? ''))), 'LIBRE') === 0) {
                unset($tabla_general[$i]);
                continue;
            }
            $tabla_general[$i]['equipo_nombre'] = $eqr ? (string) $eqr['nombre'] : '-';
            $tabla_general[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
        }
        if (isset($tabla_general[$i])) {
            $eid = (int) $row['equipo_id'];
            $tabla_general[$i]['dto'] = $dto[$eid] ?? 0;
            $tabla_general[$i]['puntos_net'] = (int) ($row['puntos'] ?? 0) - $tabla_general[$i]['dto'];
        }
    }
    $tabla_general = array_values($tabla_general);
    fadi_desempate_ordenar_filas($tabla_general, $db, $torneo_id, $zona_id, [
        'contexto' => 'general',
        'ids_general' => $ids_general,
        'ids_promocional' => $ids_promocional,
    ]);
    foreach ($tabla_general as $i => $row) {
        $tabla_general[$i]['posicion'] = $i + 1;
    }

    return $tabla_general;
}

/**
 * @param list<array<string,mixed>> $tabla
 */
function fadi_partidazos_fila_equipo(array $tabla, int $equipo_id): ?array
{
    foreach ($tabla as $row) {
        if ((int) $row['equipo_id'] === $equipo_id) {
            return $row;
        }
    }

    return null;
}

/**
 * Estadísticas de tabla de posiciones para una fila de equipo.
 *
 * @param array<string,mixed>|null $f
 *
 * @return array{pj:int,pg:int,pp:int,pe:int,gf:int,gc:int,dg:int}
 */
function fadi_partidazos_stats_tabla(?array $f): array
{
    if ($f === null) {
        return ['pj' => 0, 'pg' => 0, 'pp' => 0, 'pe' => 0, 'gf' => 0, 'gc' => 0, 'dg' => 0];
    }

    return [
        'pj' => (int) ($f['partidos_jugados'] ?? 0),
        'pg' => (int) ($f['partidos_ganados'] ?? 0),
        'pp' => (int) ($f['partidos_perdidos'] ?? 0),
        'pe' => (int) ($f['partidos_empatados'] ?? 0),
        'gf' => (int) ($f['goles_a_favor'] ?? 0),
        'gc' => (int) ($f['goles_en_contra'] ?? 0),
        'dg' => (int) ($f['diferencia_goles'] ?? 0),
    ];
}

/** Etiqueta muy corta para división (2 caracteres típicamente). */
function fadi_partidazos_zona_corta(string $nombre): string
{
    $n = trim($nombre);
    if ($n === '') {
        return '–';
    }
    $compact = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $n));
    if ($compact !== '') {
        return substr($compact, 0, 2);
    }

    return strtoupper(substr($n, 0, 2));
}

/** Año de categoría para columna compacta (4 cifras). */
function fadi_partidazos_categoria_anio(array $cat): string
{
    if (isset($cat['año_nacimiento']) && $cat['año_nacimiento'] !== '' && $cat['año_nacimiento'] !== null) {
        return (string) (int) $cat['año_nacimiento'];
    }
    $nom = trim((string) ($cat['nombre'] ?? ''));
    if ($nom !== '' && preg_match('/(\d{4})/', $nom, $mm)) {
        return $mm[1];
    }

    return $nom !== '' ? substr($nom, 0, 4) : '–';
}

/**
 * Clave numérica para ordenar por división: A=0 … E=4; resto 100+zona_id.
 */
function fadi_partidazos_clave_orden_division(string $zona_nombre, string $zona_corta, int $zona_id): int
{
    $letra = fadi_division_letra_para_color(trim($zona_nombre));
    if ($letra === null && $zona_corta !== '' && $zona_corta !== '–') {
        $letra = fadi_division_letra_para_color(trim($zona_corta));
    }
    if ($letra !== null) {
        return ord($letra) - 65;
    }

    return 100 + max(0, $zona_id);
}

/**
 * @param array<string,mixed> $opts torneo_id, zona_id (0=todas), categoria_id (0=todas), puesto_desde, puesto_hasta, dif_puntos_max, hoy,
 *   usar_tabla_general (bool, default false): si true, posición y puntos netos según tabla general (suma 6 categorías más grandes), como ver_tablas;
 *   si false, se usa la tabla de la categoría del partido (comportamiento Partidazos clásico).
 *
 * @return array{filas: list<array<string,mixed>>, info_fechas: list<array<string,mixed>>}
 */
function fadi_partidazos_calcular($db, array $opts): array
{
    $torneo_id = (int) ($opts['torneo_id'] ?? 0);
    $zona_f = (int) ($opts['zona_id'] ?? 0);
    $cat_f = (int) ($opts['categoria_id'] ?? 0);
    $puesto_desde = max(1, min(20, (int) ($opts['puesto_desde'] ?? 1)));
    $puesto_hasta = max(1, min(20, (int) ($opts['puesto_hasta'] ?? 6)));
    if ($puesto_hasta < $puesto_desde) {
        $tmp = $puesto_desde;
        $puesto_desde = $puesto_hasta;
        $puesto_hasta = $tmp;
    }
    $dif_max = max(0, min(10, (int) ($opts['dif_puntos_max'] ?? 4)));
    $hoy = (string) ($opts['hoy'] ?? date('Y-m-d'));
    $usar_tabla_general = !empty($opts['usar_tabla_general']);

    [$categorias, $ids_general, $ids_promocional] = fadi_partidazos_categorias_y_contexto($db);
    $cats_scan = $categorias;
    if ($cat_f > 0) {
        $cats_scan = [];
        foreach ($categorias as $c) {
            if ((int) $c['id'] === $cat_f) {
                $cats_scan[] = $c;
                break;
            }
        }
    }

    $zonas = [];
    $rz = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = $torneo_id AND nombre != 'F' ORDER BY nombre");
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas[] = $z;
        }
    }
    $zonas_scan = $zonas;
    if ($zona_f > 0) {
        $zonas_scan = [];
        foreach ($zonas as $z) {
            if ((int) $z['id'] === $zona_f) {
                $zonas_scan[] = $z;
                break;
            }
        }
    }

    $filas = [];
    $info_fechas = [];
    foreach ($zonas_scan as $zona) {
        $zid = (int) $zona['id'];
        $nf = fadi_partidazos_resolver_proxima_fecha($db, $torneo_id, $zid, $hoy);
        if ($nf === null) {
            continue;
        }
        $rff = $db->query("SELECT id, fecha_partido FROM fechas_fixture
            WHERE torneo_id = $torneo_id AND zona_id = $zid AND numero_fecha = $nf LIMIT 1");
        if (!$rff || $rff->num_rows === 0) {
            continue;
        }
        $ffrow = $rff->fetch_assoc();
        $ffid = (int) $ffrow['id'];
        $fp = $ffrow['fecha_partido'] ?? null;
        $info_fechas[] = [
            'zona_nombre' => (string) ($zona['nombre'] ?? ''),
            'zona_id' => $zid,
            'numero_fecha' => $nf,
            'fecha_partido' => $fp,
        ];

        $equipos_zona = fadi_partidazos_equipos_zona($db, $torneo_id, $zid);
        $tabla_general_zona = [];
        if ($usar_tabla_general) {
            $tabla_general_zona = fadi_partidazos_tabla_general_ordenada(
                $db,
                $torneo_id,
                $zid,
                $ids_general,
                $ids_promocional,
                $equipos_zona
            );
        }
        $cache_tablas = [];
        if (!$usar_tabla_general) {
            foreach ($cats_scan as $cat) {
                $cid = (int) $cat['id'];
                $cache_tablas[$cid] = fadi_partidazos_tabla_categoria_ordenada(
                    $db,
                    $torneo_id,
                    $zid,
                    $cat,
                    $ids_general,
                    $ids_promocional,
                    $equipos_zona
                );
            }
        }

        // Cada fila en `partidos` es un cruce para UNA categoría (p.categoria_id). No repetir cats_scan
        // por cada partido: eso multiplicaba filas (mismos equipos en N categorías → N × M filas).
        $sql = "SELECT p.equipo_local_id, p.equipo_visitante_id, p.categoria_id
            FROM partidos p
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            INNER JOIN clubes cl ON el.club_id = cl.id
            INNER JOIN clubes cv ON ev.club_id = cv.id
            WHERE p.fecha_fixture_id = $ffid
              AND NOT (p.jugado = 1 AND p.goles_local IS NOT NULL AND p.goles_visitante IS NOT NULL)
              AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
              AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'";
        $rp = $db->query($sql);
        if (!$rp) {
            continue;
        }
        while ($part = $rp->fetch_assoc()) {
            $cid_partido = (int) $part['categoria_id'];
            $cat = null;
            foreach ($cats_scan as $c) {
                if ((int) $c['id'] === $cid_partido) {
                    $cat = $c;
                    break;
                }
            }
            if ($cat === null) {
                continue;
            }
            $cid = $cid_partido;
            $e_loc = (int) $part['equipo_local_id'];
            $e_vis = (int) $part['equipo_visitante_id'];
            if ($usar_tabla_general) {
                $loc = fadi_partidazos_fila_equipo($tabla_general_zona, $e_loc);
                $vis = fadi_partidazos_fila_equipo($tabla_general_zona, $e_vis);
            } else {
                $tabla = $cache_tablas[$cid] ?? [];
                $loc = fadi_partidazos_fila_equipo($tabla, $e_loc);
                $vis = fadi_partidazos_fila_equipo($tabla, $e_vis);
            }
            if (!$loc || !$vis) {
                continue;
            }
            $pl = (int) $loc['posicion'];
            $pv = (int) $vis['posicion'];
            if ($pl < $puesto_desde || $pl > $puesto_hasta || $pv < $puesto_desde || $pv > $puesto_hasta) {
                continue;
            }
            $nl = (int) $loc['puntos_net'];
            $nv = (int) $vis['puntos_net'];
            if (abs($nl - $nv) > $dif_max) {
                continue;
            }
            $cat_lab = trim((string) ($cat['nombre'] ?? ''));
            if ($cat_lab === '') {
                $cat_lab = 'Cat. ' . (string) ($cat['año_nacimiento'] ?? '');
            }
            $cat_anio = fadi_partidazos_categoria_anio($cat);
            $zona_corta = fadi_partidazos_zona_corta((string) ($zona['nombre'] ?? ''));
            $sl = fadi_partidazos_stats_tabla($loc);
            $sv = fadi_partidazos_stats_tabla($vis);
            $filas[] = [
                'zona_id' => $zid,
                'equipo_local_id' => $e_loc,
                'equipo_visitante_id' => $e_vis,
                'zona_nombre' => (string) ($zona['nombre'] ?? ''),
                'zona_corta' => $zona_corta,
                'categoria_anio' => $cat_anio,
                'categoria_etiqueta' => $cat_lab,
                'local_nombre' => (string) ($loc['equipo_nombre'] ?? ''),
                'local_pts' => $nl,
                'local_pos' => $pl,
                'local_pj' => $sl['pj'],
                'local_pg' => $sl['pg'],
                'local_pp' => $sl['pp'],
                'local_pe' => $sl['pe'],
                'local_gf' => $sl['gf'],
                'local_gc' => $sl['gc'],
                'local_dg' => $sl['dg'],
                'visit_nombre' => (string) ($vis['equipo_nombre'] ?? ''),
                'visit_pts' => $nv,
                'visit_pos' => $pv,
                'visit_pj' => $sv['pj'],
                'visit_pg' => $sv['pg'],
                'visit_pp' => $sv['pp'],
                'visit_pe' => $sv['pe'],
                'visit_gf' => $sv['gf'],
                'visit_gc' => $sv['gc'],
                'visit_dg' => $sv['dg'],
                'dif_pts' => abs($nl - $nv),
                'numero_fecha' => $nf,
                'fecha_partido' => $fp,
            ];
        }
    }

    usort($filas, function ($a, $b) {
        $za = fadi_partidazos_clave_orden_division(
            (string) ($a['zona_nombre'] ?? ''),
            (string) ($a['zona_corta'] ?? ''),
            (int) ($a['zona_id'] ?? 0)
        );
        $zb = fadi_partidazos_clave_orden_division(
            (string) ($b['zona_nombre'] ?? ''),
            (string) ($b['zona_corta'] ?? ''),
            (int) ($b['zona_id'] ?? 0)
        );
        if ($za !== $zb) {
            return $za <=> $zb;
        }
        $ca = (string) ($a['categoria_anio'] ?? '');
        $cb = (string) ($b['categoria_anio'] ?? '');
        if ($ca !== $cb) {
            if (ctype_digit($ca) && ctype_digit($cb)) {
                return (int) $ca <=> (int) $cb;
            }

            return strcmp($ca, $cb);
        }
        $c = ($a['dif_pts'] ?? 0) <=> ($b['dif_pts'] ?? 0);
        if ($c !== 0) {
            return $c;
        }

        return strcmp((string) ($a['local_nombre'] ?? ''), (string) ($b['local_nombre'] ?? ''));
    });

    usort($info_fechas, function ($a, $b) {
        $za = fadi_partidazos_clave_orden_division(
            (string) ($a['zona_nombre'] ?? ''),
            '',
            (int) ($a['zona_id'] ?? 0)
        );
        $zb = fadi_partidazos_clave_orden_division(
            (string) ($b['zona_nombre'] ?? ''),
            '',
            (int) ($b['zona_id'] ?? 0)
        );

        return $za <=> $zb;
    });

    return [
        'filas' => $filas,
        'info_fechas' => $info_fechas,
    ];
}
