<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/contador_visitas.php';
require_once 'includes/TorneosHelper.php';
require_once 'includes/fadi_format_tablas.php';
require_once 'includes/fadi_desempate.php';

$db = Database::getInstance();
require_once __DIR__ . '/includes/fadi_sitio_opciones.php';
$fadi_index_proteccion_copia = fadi_index_proteccion_copia_leer($db);
$visitas = contadorVisitas();
$hoy = date('Y-m-d');

$torneo_activo = null;
$torneo_id_seleccionado = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if ($torneo_id_seleccionado > 0) {
    $r_sel = $db->query("SELECT * FROM torneos WHERE id = $torneo_id_seleccionado LIMIT 1");
    if ($r_sel && $r_sel->num_rows > 0) {
        $torneo_activo = $r_sel->fetch_assoc();
    }
}
if (!$torneo_activo) {
    $torneo_activo = getTorneoPredeterminadoIndex($hoy);
}

// Torneos tipo copa (no liga 18/20 equipos)
$es_torneo_copa = false;
if ($torneo_activo && isset($torneo_activo['equipos_por_division'])) {
    $epd = (int)$torneo_activo['equipos_por_division'];
    $es_torneo_copa = !in_array($epd, [18, 20], true);
}

require_once __DIR__ . '/includes/fadi_publicidad_bloques.php';
$pub_bloques_por_slot = $torneo_activo
    ? fadi_publicidad_bloques_por_slot($db, (int) $torneo_activo['id'])
    : [];

// Torneos activos para selector en header
$torneos_activos = [];
$r_tor_act = $db->query("SELECT id, nombre, año, principal FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC, id DESC");
if ($r_tor_act) {
    while ($t = $r_tor_act->fetch_assoc()) {
        $torneos_activos[] = $t;
    }
}

$zonas = [];
if ($torneo_activo) {
    $r = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($z = $r->fetch_assoc()) $zonas[] = $z;
}

$categorias = [];
$result_cat = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
while ($c = $result_cat->fetch_assoc()) $categorias[] = $c;
// Orden de juego para resultados (igual que carga de resultados): 1→+4, 2→+2, 3→+6, 4→más grande, 5→+7, 6→+5, 7→+3, 8→+1
$orden_carga = [4, 2, 6, 0, 7, 5, 3, 1];
$categorias_orden_juego = [];
foreach ($orden_carga as $idx) {
    if (isset($categorias[$idx])) $categorias_orden_juego[] = $categorias[$idx];
}
for ($i = count($orden_carga); $i < count($categorias); $i++) {
    $categorias_orden_juego[] = $categorias[$i];
}

require_once __DIR__ . '/includes/index_bloques_data.php';

$ids_general = [];
$total_cat = count($categorias);
for ($i = 0; $i < min(6, $total_cat); $i++) {
    $ids_general[] = $categorias[$i]['id'];
}
$ids_general_str = !empty($ids_general) ? implode(',', array_map('intval', $ids_general)) : '';

// PTS en resultados: solo las 6 categorías más grandes (años 2013 a 2018). Triunfo: 2 pts, empate: 1, derrota: 0.
$ids_pts_categorias = [];
$anios_pts = [2013, 2014, 2015, 2016, 2017, 2018];
foreach ($categorias as $c) {
    if (in_array((int)$c['año_nacimiento'], $anios_pts)) {
        $ids_pts_categorias[] = $c['id'];
    }
}

// Orden de mostrar en tabla de resultados: PTS (6 cat) | 2017, 2015, 2013, 2018, 2016, 2014 | PTS (2 cat) | 2019, 2020
$anios_orden_resultados = [2017, 2015, 2013, 2018, 2016, 2014, 2019, 2020];
$categorias_orden_resultados = [];
foreach ($anios_orden_resultados as $anio) {
    foreach ($categorias as $c) {
        if ((int)$c['año_nacimiento'] === $anio) {
            $categorias_orden_resultados[] = ['id' => $c['id'], 'nombre' => (string)$c['año_nacimiento']];
            break;
        }
    }
}
// PTS primera columna = suma 2013 a 2018; PTS segunda columna = suma 2019 y 2020
$ids_pts_primera = [];
$ids_pts_segunda = [];
foreach ($categorias as $c) {
    $anio = (int)$c['año_nacimiento'];
    if (in_array($anio, [2013, 2014, 2015, 2016, 2017, 2018])) $ids_pts_primera[] = $c['id'];
    if (in_array($anio, [2019, 2020])) $ids_pts_segunda[] = $c['id'];
}

// Copa "Municipios del Sur": sin columnas 2019/2020 ni PTS de esas categorías; columna "PASÓ:" y carrusel sin 2019/2020
$es_copa_municipios_del_sur = !empty($torneo_activo) && stripos((string)($torneo_activo['nombre'] ?? ''), 'municipios del sur') !== false;
if ($es_copa_municipios_del_sur) {
    $ids_pts_segunda = [];
    $categorias_orden_resultados = array_values(array_filter($categorias_orden_resultados, function ($row) {
        return !in_array((int)$row['nombre'], [2019, 2020], true);
    }));
}

$ids_promocional = [];
for ($i = max(0, $total_cat - 2); $i < $total_cat; $i++) {
    $ids_promocional[] = $categorias[$i]['id'];
}
$ids_promocional_str = !empty($ids_promocional) ? implode(',', array_map('intval', $ids_promocional)) : '';

if ($torneo_activo) {
    $torneo_id = $torneo_activo['id'];
    // Bloque 1: tabla general (suma primeras 6 categorías) - solo para ligas (no copas)
    if ($ids_general_str && !$es_torneo_copa) {
        $zona_id = $division_ids[1];
        if ($zona_id) {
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
                WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id
                AND p.categoria_id IN ($ids_general_str)
                GROUP BY p.equipo_id
                ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
            $res = $db->query($sql);
            $tabla = [];
            if ($res) while ($row = $res->fetch_assoc()) $tabla[] = $row;
            
            // Si no hay datos en posiciones, cargar equipos de la zona con todo en cero
            if (empty($tabla)) {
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
                $tablas_index[1] = $tabla;
            } else {
                $dto = [];
                // Sumar descuentos tipo 'oficiales' y también los tipo 'categoria' de las categorías generales
                $ids_general_str_descuentos = !empty($ids_general) ? implode(',', array_map('intval', $ids_general)) : '0';
                $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto 
                    FROM descuentos 
                    WHERE torneo_id=$torneo_id AND zona_id=$zona_id 
                    AND (
                        tipo='oficiales' 
                        OR (tipo='categoria' AND categoria_id IN ($ids_general_str_descuentos))
                    )
                    GROUP BY equipo_id");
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
                $tablas_index[1] = $tabla;
            }
        }
    }
    // Tabla promocional (últimas 2 categorías, como ver_tablas)
    if ($ids_promocional_str && $division_ids[1]) {
        $zona_id = $division_ids[1];
        $sql_prom = "SELECT p.equipo_id, SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados, SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos, SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra, SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos FROM posiciones p WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id IN ($ids_promocional_str) GROUP BY p.equipo_id ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
        $res_prom = $db->query($sql_prom);
        $tabla_prom = [];
        if ($res_prom) while ($row = $res_prom->fetch_assoc()) $tabla_prom[] = $row;
        if (empty($tabla_prom)) {
            $res_eq = $db->query("SELECT e.id as equipo_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND e.activo = 1 AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%' ORDER BY c.nombre");
            if ($res_eq) while ($eq = $res_eq->fetch_assoc()) {
                $tabla_prom[] = ['equipo_id' => $eq['equipo_id'], 'equipo_nombre' => $eq['equipo_nombre'], 'equipo_escudo' => $eq['equipo_escudo'] ?? null, 'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0, 'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0, 'dto' => 0, 'puntos_net' => 0];
            }
            foreach ($tabla_prom as $i => $row) { $tabla_prom[$i]['posicion'] = $i + 1; }
        } else {
            $dto_prom = [];
            $ids_prom_str_dto = !empty($ids_promocional) ? implode(',', array_map('intval', $ids_promocional)) : '0';
            $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND (tipo='promocional' OR (tipo='categoria' AND categoria_id IN ($ids_prom_str_dto))) GROUP BY equipo_id");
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
    // Bloque 3: tabla por zona y categoría (una sola categoría) - solo para ligas (no copas)
    if ($division_ids[3] && $categoria_3_id && !$es_torneo_copa) {
        $zona_id = $division_ids[3];
        $sql3 = "SELECT p.equipo_id, p.partidos_jugados, p.partidos_ganados, p.partidos_empatados, p.partidos_perdidos,
            p.goles_a_favor, p.goles_en_contra, p.diferencia_goles, p.puntos
            FROM posiciones p
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id = $categoria_3_id
            ORDER BY p.puntos DESC, p.diferencia_goles DESC, p.goles_a_favor DESC";
        $res3 = $db->query($sql3);
        $tabla3 = [];
        if ($res3) while ($row = $res3->fetch_assoc()) $tabla3[] = $row;
        
        // Si no hay datos en posiciones, cargar equipos de la zona con todo en cero
        if (empty($tabla3)) {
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
            $dto3 = [];
            $rd3 = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND tipo='categoria' AND categoria_id=$categoria_3_id GROUP BY equipo_id");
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
    
    // Bloque 2: resultados por fecha (navegable) y próximas fechas (sincronizado con zona del bloque 1)
    $ultima_fecha = null;
    $fecha_resultados_info = null; // Fecha que se muestra (numero_fecha, zona_nombre)
    $max_fecha_zona = 0;
    $todas_fechas_zona = []; // Array con todas las fechas disponibles de la zona
    $proximas_fechas = [];
    $ultima_fecha_partidos = [];
    $proximas_fechas_partidos = [];
    $fecha_en_juego_hoy = null; // Número de fecha que se juega hoy en la zona actual (si hay)
    $numero_fecha_proxima_a_jugar = null; // Próxima fecha con partido pendiente (mismo criterio que el fixture)
    $movil_fixture_primero = false;
    $fecha_partido_proxima_a_jugar = null;
    
    if (!empty($zonas) && $division_ids[1]) {
        $zona_id_resultados = $division_ids[1];
        // Número de fecha que se juega hoy en esta zona (si hay)
        $fecha_en_juego_hoy = null;
        $r_hoy = $db->query("SELECT numero_fecha FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_id_resultados AND fecha_partido = '" . $db->escape($hoy) . "' LIMIT 1");
        if ($r_hoy && $r_hoy->num_rows > 0) {
            $fecha_en_juego_hoy = (int)$r_hoy->fetch_assoc()['numero_fecha'];
        }
        // Referencia: última fecha con al menos un resultado (para valor por defecto)
        $sql_ultima = "SELECT DISTINCT ff.numero_fecha, ff.fecha_partido, ff.zona_id, z.nombre as zona_nombre
            FROM fechas_fixture ff
            INNER JOIN zonas_torneo z ON ff.zona_id = z.id
            INNER JOIN partidos p ON ff.id = p.fecha_fixture_id
            WHERE ff.torneo_id = $torneo_id 
            AND ff.zona_id = $zona_id_resultados
            AND p.jugado = 1 
            AND p.goles_local IS NOT NULL 
            AND p.goles_visitante IS NOT NULL
            ORDER BY ff.numero_fecha DESC
            LIMIT 1";
        $res_ultima = $db->query($sql_ultima);
        if ($res_ultima && $res_ultima->num_rows > 0) {
            $ultima_fecha = $res_ultima->fetch_assoc();
        }
        // Obtener todas las fechas disponibles en la zona (para flechas y lógica; el menú desplegable se oculta)
        $r_fechas = $db->query("SELECT DISTINCT numero_fecha FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_id_resultados ORDER BY numero_fecha ASC");
        if ($r_fechas) {
            while ($f = $r_fechas->fetch_assoc()) {
                $todas_fechas_zona[] = (int)$f['numero_fecha'];
            }
        }
        $max_fecha_zona = !empty($todas_fechas_zona) ? max($todas_fechas_zona) : 0;
        $filtro_zona_idx_ff = $es_torneo_copa ? '' : " AND ff.zona_id = $zona_id_resultados";
        $numero_fecha_proxima_a_jugar = fadi_index_resolver_numero_fecha_proxima_pendiente($db, (int) $torneo_id, $filtro_zona_idx_ff, $hoy);
        // Número de fecha a mostrar: lo define index_bloques_data (hoy si hay, si no última fecha de juego < hoy). No sobrescribir.
        if ($numero_fecha_mostrada === null || $numero_fecha_mostrada < 1) {
            if ($fecha_en_juego_hoy !== null) {
                $numero_fecha_mostrada = $fecha_en_juego_hoy;
            } elseif ($ultima_fecha) {
                $numero_fecha_mostrada = (int)$ultima_fecha['numero_fecha'];
            } else {
                $numero_fecha_mostrada = 1;
            }
        }
        if ($numero_fecha_mostrada > $max_fecha_zona) {
            $numero_fecha_mostrada = $max_fecha_zona;
        }
        if ($numero_fecha_mostrada < 1) {
            $numero_fecha_mostrada = 1;
        }
        $fecha_resultados_info = [
            'numero_fecha' => $numero_fecha_mostrada,
            'zona_nombre' => null,
            'fecha_partido' => null,
        ];
        // En copas (por clubes) no usamos división/zona; en ligas sí.
        $filtro_zona_idx_sf = $es_torneo_copa ? '' : " AND zona_id = $zona_id_resultados";

        $rz = $db->query("
            SELECT z.nombre, ff.fecha_partido
            FROM fechas_fixture ff
            INNER JOIN zonas_torneo z ON ff.zona_id = z.id
            WHERE ff.torneo_id = $torneo_id
              $filtro_zona_idx_ff
              AND ff.numero_fecha = $numero_fecha_mostrada
            LIMIT 1
        ");
        if ($rz && $rz->num_rows > 0) {
            $row_rz = $rz->fetch_assoc();
            $fecha_resultados_info['zona_nombre'] = $row_rz['nombre'];
            $fecha_resultados_info['fecha_partido'] = isset($row_rz['fecha_partido']) ? $row_rz['fecha_partido'] : null;
        }
        if (!$fecha_resultados_info['zona_nombre'] && !$es_torneo_copa) {
            $zn = $db->query("SELECT nombre FROM zonas_torneo WHERE id = $zona_id_resultados LIMIT 1");
            $fecha_resultados_info['zona_nombre'] = $zn && $zn->num_rows ? $zn->fetch_assoc()['nombre'] : '';
        }
        // Cargar partidos de la fecha seleccionada
        $fecha_fixture_id_sel = null;
        $zona_id_fixture_sel = (int)$zona_id_resultados;
        $ff_id_res = $db->query("
            SELECT id, zona_id
            FROM fechas_fixture
            WHERE torneo_id = $torneo_id
              $filtro_zona_idx_sf
              AND numero_fecha = $numero_fecha_mostrada
            LIMIT 1
        ");
        if ($ff_id_res && $ff_id_res->num_rows > 0) {
            $ffrow_ix = $ff_id_res->fetch_assoc();
            $fecha_fixture_id_sel = (int)$ffrow_ix['id'];
            $zona_id_fixture_sel = (int)$ffrow_ix['zona_id'];
            // Traer TODOS los cruces (club vs club) de la fecha seleccionada (sin límite).
            $partidos_ultima = $db->query("
                SELECT DISTINCT
                    p.equipo_local_id,
                    p.equipo_visitante_id,
                    el.club_id  AS local_club_id,
                    cl.nombre   AS local_nombre,
                    cl.escudo   AS local_escudo,
                    ev.club_id  AS visitante_club_id,
                    cv.nombre   AS visitante_nombre,
                    cv.escudo   AS visitante_escudo
                FROM partidos p
                INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                INNER JOIN clubes cl ON el.club_id = cl.id
                INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                INNER JOIN clubes cv ON ev.club_id = cv.id
                WHERE p.torneo_id = $torneo_id
                  AND p.fecha_fixture_id = $fecha_fixture_id_sel
                GROUP BY p.equipo_local_id, p.equipo_visitante_id
                ORDER BY el.numero_equipo, ev.numero_equipo
            ");
            if ($partidos_ultima) {
                while ($enf = $partidos_ultima->fetch_assoc()) {
                    $key = $enf['equipo_local_id'] . '_' . $enf['equipo_visitante_id'];
                    $ultima_fecha_partidos[$key] = [
                        'local_nombre' => $enf['local_nombre'],
                        'visitante_nombre' => $enf['visitante_nombre'],
                        'local_escudo' => $enf['local_escudo'] ?? '',
                        'visitante_escudo' => $enf['visitante_escudo'] ?? '',
                        'categorias' => []
                    ];
                    foreach ($categorias as $cat) {
                        $partido_cat = $db->query("SELECT p.goles_local, p.goles_visitante FROM partidos p 
                            WHERE p.torneo_id = $torneo_id AND p.fecha_fixture_id = $fecha_fixture_id_sel 
                            AND p.equipo_local_id = {$enf['equipo_local_id']} AND p.equipo_visitante_id = {$enf['equipo_visitante_id']} 
                            AND p.categoria_id = {$cat['id']} LIMIT 1");
                        if ($partido_cat && $partido_cat->num_rows > 0) {
                            $pcat = $partido_cat->fetch_assoc();
                            $ultima_fecha_partidos[$key]['categorias'][$cat['id']] = [
                                'nombre' => (string)$cat['año_nacimiento'],
                                'goles_local' => $pcat['goles_local'] !== null ? (int)$pcat['goles_local'] : '-',
                                'goles_visitante' => $pcat['goles_visitante'] !== null ? (int)$pcat['goles_visitante'] : '-',
                                'orden' => (int)$cat['año_nacimiento']
                            ];
                        } else {
                            $ultima_fecha_partidos[$key]['categorias'][$cat['id']] = [
                                'nombre' => (string)$cat['año_nacimiento'],
                                'goles_local' => '-',
                                'goles_visitante' => '-',
                                'orden' => (int)$cat['año_nacimiento']
                            ];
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
        
        // Fixture navegable: mostrar una fecha específica con flechas para navegar
        $numero_proxima_default = $ultima_fecha ? (int)$ultima_fecha['numero_fecha'] + 1 : 1;
        if ($numero_proxima_default > $max_fecha_zona) $numero_proxima_default = $max_fecha_zona;
        if ($numero_proxima_default < 1) $numero_proxima_default = 1;
        
        $fecha_fixture_mostrar = $fecha_fixture_nav !== null ? $fecha_fixture_nav : $numero_proxima_default;
        if ($fecha_fixture_mostrar > $max_fecha_zona) $fecha_fixture_mostrar = $max_fecha_zona;
        if ($fecha_fixture_mostrar < 1) $fecha_fixture_mostrar = 1;
        $fixture_vista_es_proxima = ($numero_fecha_proxima_a_jugar !== null && (int) $fecha_fixture_mostrar === (int) $numero_fecha_proxima_a_jugar);

        $sql_proximas = "SELECT DISTINCT ff.numero_fecha, ff.fecha_partido, ff.zona_id, z.nombre as zona_nombre
            FROM fechas_fixture ff
            INNER JOIN zonas_torneo z ON ff.zona_id = z.id
            INNER JOIN partidos p ON ff.id = p.fecha_fixture_id
            WHERE ff.torneo_id = $torneo_id 
            AND ff.zona_id = $zona_id_resultados
            AND ff.numero_fecha = $fecha_fixture_mostrar
            ORDER BY ff.numero_fecha ASC
            LIMIT 1";
        $res_proximas = $db->query($sql_proximas);
        if ($res_proximas && $res_proximas->num_rows > 0) {
            while ($fecha_data = $res_proximas->fetch_assoc()) {
                $proximas_fechas[] = $fecha_data;
                $fecha_fixture_id_proxima = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = {$fecha_data['zona_id']} AND numero_fecha = {$fecha_data['numero_fecha']} LIMIT 1")->fetch_assoc()['id'];
                $partidos_proxima = $db->query("SELECT p.*, el.club_id as local_club_id, cl.nombre as local_nombre, cl.escudo as local_escudo, ev.club_id as visitante_club_id, cv.nombre as visitante_nombre, cv.escudo as visitante_escudo, c.nombre as categoria_nombre, c.id as categoria_id
                    FROM partidos p
                    INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                    INNER JOIN clubes cl ON el.club_id = cl.id
                    INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                    INNER JOIN clubes cv ON ev.club_id = cv.id
                    INNER JOIN categorias c ON p.categoria_id = c.id
                    WHERE p.torneo_id = $torneo_id AND p.fecha_fixture_id = $fecha_fixture_id_proxima
                    ORDER BY el.numero_equipo, ev.numero_equipo, c.año_nacimiento ASC");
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
                                'local_escudo' => isset($p['local_escudo']) ? $p['local_escudo'] : '',
                                'visitante_escudo' => isset($p['visitante_escudo']) ? $p['visitante_escudo'] : '',
                            ];
                        }
                    }
                }
                if (!empty($fixture_vista_es_proxima) && $partidos_fecha !== []) {
                    foreach ($partidos_fecha as &$enfProxIx) {
                        $enfProxIx['comparativa_sinoptico'] = fadi_fixture_comparativa_sinoptico_standings(
                            $db,
                            (int) $torneo_id,
                            (int) $zona_id_resultados,
                            (int) $enfProxIx['equipo_local_id'],
                            (int) $enfProxIx['equipo_visitante_id'],
                            $categorias,
                            (string) ($enfProxIx['local_nombre'] ?? ''),
                            (string) ($enfProxIx['visitante_nombre'] ?? ''),
                            (string) ($torneo_activo['nombre'] ?? '')
                        );
                    }
                    unset($enfProxIx);
                }
                $proximas_fechas_partidos[$fecha_data['numero_fecha']] = $partidos_fecha;
            }
        }
        $fecha_partido_proxima_a_jugar = null;
        if ($numero_fecha_proxima_a_jugar !== null) {
            $nfpx = (int) $numero_fecha_proxima_a_jugar;
            $r_fpjx = $db->query("SELECT fecha_partido FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = " . (int) $zona_id_resultados . " AND numero_fecha = $nfpx LIMIT 1");
            if ($r_fpjx && $r_fpjx->num_rows > 0) {
                $fecha_partido_proxima_a_jugar = $r_fpjx->fetch_assoc()['fecha_partido'] ?? null;
            }
        }
        $movil_fixture_primero = !empty($fecha_partido_proxima_a_jugar)
            && !$es_torneo_copa
            && strcmp($hoy, (string) $fecha_partido_proxima_a_jugar) < 0;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title><?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .site-header { background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff; padding: 1.5rem 0; }
        .header-logo { height: 70px; width: auto; object-fit: contain; }
        .nav-header-wrapper { position: relative; }
        .nav-public { display: flex; gap: 0.5rem; transition: all 0.3s ease; align-items: center; }
        .nav-public .nav-link { color: #fff; padding: 0.55rem 1rem; border-radius: 10px; font-size: 0.9rem; font-weight: 500; border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.08); backdrop-filter: blur(4px); transition: all 0.25s ease; white-space: nowrap; display: inline-flex; align-items: center; }
        .nav-public .nav-link:hover, .nav-public .nav-link:focus { color: #fff; background: rgba(255,255,255,0.2); border-color: rgba(255,255,255,0.5); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
        .nav-public .nav-link.active { background: rgba(255,255,255,0.25); border-color: rgba(255,255,255,0.6); }
        .nav-public .nav-link.nav-link-destacado { background: linear-gradient(135deg, #ff6b35 0%, #f7931e 100%); border-color: #ff6b35; color: #fff; position: relative; animation: pulso-suave 2s ease-in-out infinite; box-shadow: 0 2px 8px rgba(255,107,53,0.4); }
        .nav-public .nav-link.nav-link-destacado:hover { background: linear-gradient(135deg, #ff8555 0%, #ffaa3e 100%); transform: translateY(-2px); box-shadow: 0 4px 15px rgba(255,107,53,0.5); }
        .nav-public .nav-link.nav-link-destacado .badge-nuevo { position: absolute; top: -8px; right: -8px; background: #dc3545; color: #fff; font-size: 0.55rem; padding: 2px 5px; border-radius: 8px; font-weight: 700; text-transform: uppercase; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
        .nav-public .btn-ingresar-header { background: #fff; color: #1e3a5f !important; font-weight: 600; font-size: 0.85rem; border: 1px solid rgba(255,255,255,0.4); border-radius: 10px; padding: 0.55rem 1rem !important; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; line-height: 1; min-height: 2.5rem; box-sizing: border-box; }
        .nav-public .btn-ingresar-header:hover { background: rgba(255,255,255,0.95); color: #1e3a5f !important; box-shadow: 0 2px 8px rgba(0,0,0,0.15); }
        @keyframes pulso-suave { 0%, 100% { box-shadow: 0 2px 8px rgba(255,107,53,0.4); } 50% { box-shadow: 0 2px 15px rgba(255,107,53,0.6); } }
        .nav-public .nav-link.nav-link-partidazos-nuevo { position: relative; overflow: visible; padding-right: 0.85rem; }
        .nav-public .nav-link.nav-link-partidazos-nuevo .partidazos-menu-nuevo {
            position: absolute; right: -6px; top: -7px; display: inline-block; font-size: 0.58rem; font-weight: 800;
            letter-spacing: 0.06em; text-transform: uppercase; line-height: 1;
            background: linear-gradient(135deg, #e53935 0%, #ff6b35 100%); color: #fff; padding: 0.2rem 0.4rem 0.18rem;
            border-radius: 5px; border: 1px solid rgba(255,255,255,0.65); box-shadow: 0 2px 10px rgba(229,57,53,0.55);
            pointer-events: none; animation: partidazos-menu-nuevo-pulso 2.2s ease-in-out infinite; z-index: 2; white-space: nowrap;
        }
        @keyframes partidazos-menu-nuevo-pulso {
            0%, 100% { transform: scale(1) rotate(-2deg); box-shadow: 0 2px 10px rgba(229,57,53,0.5); }
            50% { transform: scale(1.08) rotate(2deg); box-shadow: 0 4px 14px rgba(255,107,53,0.65); }
        }
        @media (max-width: 991.98px) {
            .nav-public .nav-link.nav-link-partidazos-nuevo .partidazos-menu-nuevo { right: 4px; top: 4px; }
        }
        .menu-buttons-mobile { display: none; gap: 0.5rem; }
        .menu-toggle { background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); border-radius: 10px; padding: 0.5rem 0.75rem; cursor: pointer; transition: all 0.2s ease; color: #fff; font-size: 0.9rem; font-weight: 500; text-decoration: none; display: flex; align-items: center; gap: 0.5rem; }
        .menu-toggle:hover { background: rgba(255,255,255,0.25); color: #fff; }
        .menu-toggle .hamburger { width: 22px; height: 18px; position: relative; display: flex; flex-direction: column; justify-content: space-between; }
        .menu-toggle .hamburger span { display: block; height: 2px; width: 100%; background: #fff; border-radius: 2px; transition: all 0.3s ease; }
        .menu-toggle.active .hamburger span:nth-child(1) { transform: rotate(45deg) translate(5px, 5px); }
        .menu-toggle.active .hamburger span:nth-child(2) { opacity: 0; }
        .menu-toggle.active .hamburger span:nth-child(3) { transform: rotate(-45deg) translate(6px, -6px); }
        @media (max-width: 991.98px) {
            .menu-buttons-mobile { display: flex; }
            .nav-public { display: none; width: 100%; flex-direction: row; flex-wrap: wrap; gap: 0.4rem; padding: 0.75rem 0 0.5rem 0; margin-top: 0.75rem; border-top: 1px solid rgba(255,255,255,0.2); }
            .nav-public.show { display: flex; }
            .nav-public .nav-link { width: calc(50% - 0.2rem); text-align: center; padding: 0.65rem 0.5rem; font-size: 0.9rem; display: flex; justify-content: center; align-items: center; }
        }
        @media (min-width: 992px) { .nav-public { display: flex !important; } }
        .info-box, .ad-box { min-height: 120px; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #666; font-size: 0.9rem; }
        .info-box { background: #e8f4fd; border: 1px dashed #0d6efd; }
        .info-box-digitalweb { padding: 0 !important; height: 100%; min-height: 120px; overflow: hidden; background: transparent !important; border: none !important; box-shadow: none !important; }
        .info-box-digitalweb.same-size { height: 150px; min-height: 150px; }
        .info-box-digitalweb.same-size a { height: 150px; min-height: 150px; }
        .info-box-digitalweb.same-size img { height: 150px; min-height: 150px; object-fit: contain; object-position: center; }
        .info-box-digitalweb a { display: block; width: 100%; height: 100%; min-height: 120px; }
        .info-box-digitalweb img { width: 100%; height: 100%; min-height: 120px; object-fit: cover; object-position: center; display: block; }
        /* Banner Digital Web debajo de la ficha de fixture: mismo ancho que la card */
        .digitalweb-debajo-fixture { width: 100%; max-width: 100%; box-sizing: border-box; }
        .digitalweb-debajo-fixture .info-box-digitalweb { width: 100%; }
        .ad-box { background: #f8f9fa; border: 1px dashed #adb5bd; }
        .tabla-mini { font-size: 0.7rem; }
        .tabla-mini th { background: #1e3a5f; color: #fff; padding: 0.25rem 0.35rem; }
        .tabla-mini td { padding: 0.2rem 0.35rem; }
        .tabla-mini .equipo-cell { white-space: normal; word-break: break-word; min-width: 80px; }
        .tabla-mini .pos-1 { background-color: #fff3cd !important; }
        .tabla-mini .pos-2 { background-color: #e9ecef !important; }
        .tabla-mini .pos-3 { background-color: #f8d7da !important; }
        .tabla-mini td:nth-child(8) { color: #dc3545 !important; font-weight: 600; }
        .tabla-card { height: 100%; }
        .tabla-card .card-body { padding: 0.5rem; }
        .resultado-fecha { font-size: 0.7rem; }
        .resultado-fecha .badge { font-size: 0.65rem; padding: 0.15rem 0.4rem; }
        .resultado-fecha .equipos { font-size: 0.75rem; }
        .resultado-sinoptico { font-size: 0.65rem; margin-bottom: 0; }
        .resultado-sinoptico th { background: #1e3a5f; color: #fff; border-bottom: 1px solid rgba(255,255,255,0.2); padding: 0.15rem 0.1rem; font-weight: 600; }
        .resultado-sinoptico td { padding: 0.2rem 0.1rem; vertical-align: middle; border-bottom: 1px solid #f0f0f0; }
        .resultado-sinoptico th.col-pts { background: #1e3a5f; color: #fff; font-weight: 600; }
        .resultado-sinoptico td.col-pts { background-color: #e9ecef; font-weight: 600; }
        .resultado-sinoptico tbody tr:last-child td { border-bottom: none; }
        .resultado-fecha .card-body { padding: 0.4rem 0.4rem 0.3rem 0.4rem; }
        <?php if ($fadi_index_proteccion_copia !== 'off'): ?>
        /* Resultados completos de la fecha: dificultar copiar (no es seguridad real). */
        .resultados-fecha-completos-protegidos {
            -webkit-user-select: none;
            user-select: none;
            -webkit-touch-callout: none;
        }
        <?php if ($fadi_index_proteccion_copia === 'pagina_completa'): ?>
        body.index-proteccion-copia-pagina main,
        body.index-proteccion-copia-pagina .site-header,
        body.index-proteccion-copia-pagina .border-top {
            -webkit-user-select: none;
            user-select: none;
            -webkit-touch-callout: none;
        }
        body.index-proteccion-copia-pagina input,
        body.index-proteccion-copia-pagina select,
        body.index-proteccion-copia-pagina textarea,
        body.index-proteccion-copia-pagina [contenteditable="true"] {
            -webkit-user-select: text;
            user-select: text;
        }
        <?php endif; ?>
        <?php endif; ?>
        .tabla-card { height: auto; min-height: fit-content; }
        .fecha-card-index { transition: transform 0.2s, box-shadow 0.2s; }
        .fecha-card-index:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
        .fecha-header-index { background: #1e3a5f; color: #fff; padding: 0.5rem 0.75rem; border-radius: 0.375rem 0.375rem 0 0; font-size: 0.9rem; }
        /* Franja bajo el título del fixture (misma paleta, incentivo a abrir comparativa) */
        .fixture-subtitulo-click {
            background: #1e3a5f;
            color: #fff;
            text-align: center;
            margin: -0.5rem -0.5rem 0.5rem -0.5rem;
            padding: 0.4rem 0.65rem;
            font-size: 0.8rem;
            font-weight: 600;
            line-height: 1.3;
        }
        .partidos-container-index { display: grid; grid-template-columns: 1fr auto 1fr; width: 100%; align-items: center; }
        .partido-item-index { display: contents; }
        .partido-item-index .equipo-nombre-local { padding: 0.35rem 0.35rem 0.35rem 0; border-bottom: 1px solid #e9ecef; font-size: 0.7rem; display: flex; align-items: center; justify-content: flex-start; font-weight: 600; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
        .partido-item-index .vs-separator { padding: 0.35rem 0.25rem; border-bottom: 1px solid #e9ecef; font-size: 0.65rem; display: flex; align-items: center; justify-content: center; gap: 0.25rem; font-weight: bold; color: #6c757d; flex-shrink: 0; }
        .partido-item-index .vs-separator .escudo-partido { width: 20px; height: 20px; object-fit: contain; }
        .partido-item-index .equipo-nombre-visitante { padding: 0.35rem 0 0.35rem 0.35rem; border-bottom: 1px solid #e9ecef; font-size: 0.7rem; display: flex; align-items: center; justify-content: flex-end; font-weight: 600; text-align: right; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
        .partido-item-index:last-child .equipo-nombre-local, .partido-item-index:last-child .vs-separator, .partido-item-index:last-child .equipo-nombre-visitante { border-bottom: none; }
        .partidos-proxima-expandibles { display: flex; flex-direction: column; width: 100%; align-items: stretch; }
        .partido-wrap-proxima { width: 100%; border-bottom: 1px solid #e9ecef; }
        .partido-wrap-proxima:last-of-type { border-bottom: none; }
        .partido-fila-vs-expandible { display: grid; grid-template-columns: 1fr auto 1fr; width: 100%; align-items: center; cursor: pointer; user-select: none; background: transparent; border: none; padding: 0; margin: 0; font: inherit; box-sizing: border-box; }
        .partido-fila-vs-expandible:hover { background: rgba(0,0,0,0.04); }
        .partido-fila-vs-expandible:focus { outline: 2px solid rgba(13,110,253,0.5); outline-offset: -2px; }
        .partido-fila-vs-expandible .fixture-bloque-izq,
        .partido-fila-vs-expandible .fixture-bloque-der { display: flex; align-items: center; gap: 0.35rem; min-width: 0; flex: 1; padding: 0.3rem 0; }
        /* Local: nombre y (PTS) agrupados hacia la derecha, nombre alineado al PTS */
        .partido-fila-vs-expandible .fixture-bloque-izq { justify-content: flex-end; padding-right: 0.15rem; }
        /* Visitante: (PTS) junto al VS, nombre pegado a la izquierda del bloque */
        .partido-fila-vs-expandible .fixture-bloque-der { justify-content: flex-start; padding-left: 0.15rem; }
        .partido-fila-vs-expandible .fixture-nombre-club { flex: 1; min-width: 0; font-size: 0.7rem; font-weight: 600; line-height: 1.2; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: normal; overflow-wrap: break-word; }
        .partido-fila-vs-expandible .fixture-nombre-local { text-align: right; }
        .partido-fila-vs-expandible .fixture-nombre-visitante { text-align: left; }
        .partido-fila-vs-expandible .fixture-pts-general { flex-shrink: 0; font-size: 0.72rem; font-weight: 800; font-variant-numeric: tabular-nums; color: #212529; }
        .partido-fila-vs-expandible .vs-separator { padding: 0.35rem 0.25rem; border-bottom: none; font-size: 0.65rem; display: flex; align-items: center; justify-content: center; gap: 0.25rem; font-weight: bold; color: #6c757d; flex-shrink: 0; }
        .partido-fila-vs-expandible .vs-separator .escudo-partido { width: 20px; height: 20px; object-fit: contain; }
        .partido-comparativa-detalle { padding: 0.35rem 0.2rem 0.45rem; background: #f8f9fa; border-top: 1px dashed #dee2e6; }
        /* Comparativa LA PRÓXIMA: mismo cuerpo tipográfico que .resultado-sinoptico, cabe en el ancho de la card (sin scroll) */
        .partido-comparativa-sinoptico {
            width: 100%;
            table-layout: fixed;
            border-collapse: separate !important;
            border-spacing: 0;
            font-size: 0.65rem;
            margin-bottom: 0;
        }
        .partido-comparativa-sinoptico th,
        .partido-comparativa-sinoptico td {
            padding: 0.2rem 0.1rem;
            vertical-align: middle;
            line-height: 1.25;
        }
        /* Cada fila reserva alto de 2 renglones para que local/visit queden parejos si un club desdobla el nombre */
        .partido-comparativa-sinoptico tbody td {
            min-height: calc(2 * 1.25em + 0.15rem);
        }
        .partido-comparativa-sinoptico th:first-child,
        .partido-comparativa-sinoptico td:first-child {
            width: 28%;
            text-align: left;
        }
        .partido-comparativa-sinoptico th:not(:first-child),
        .partido-comparativa-sinoptico td:not(:first-child) {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
            text-align: center;
        }
        .comparativa-sinoptico-leyenda { font-size: 0.6rem; line-height: 1.2; margin-bottom: 0.25rem !important; }
        .partido-comparativa-sinoptico .comparativa-equipo-nombre {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: normal;
            overflow-wrap: break-word;
            line-height: 1.25;
            min-height: calc(2 * 1.25em);
            font-weight: 700;
            text-align: left;
            max-width: 100%;
            hyphens: manual;
        }
        /* Columnas PTS: franjas verticales negras a izquierda y derecha (toda la columna, cabecera + cuerpo) */
        .partido-comparativa-sinoptico th.col-pts {
            border-left: 1px solid #000 !important;
            border-right: 1px solid #000 !important;
            border-radius: 0;
        }
        .partido-comparativa-sinoptico td.col-pts-borde {
            border-left: 1px solid #000 !important;
            border-right: 1px solid #000 !important;
            border-radius: 0 !important;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2);
        }
        /* PTS: tonos pastel (solo estas celdas; categorías siguen colores vivos de Bootstrap) */
        .partido-comparativa-sinoptico td.col-pts-borde.bg-success {
            background-color: #c5ebd4 !important;
            color: #0f5132 !important;
            font-weight: 700 !important;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.55);
        }
        .partido-comparativa-sinoptico td.col-pts-borde.bg-danger {
            background-color: #f8d0d8 !important;
            color: #8b2135 !important;
            font-weight: 700 !important;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.45);
        }
        .partido-comparativa-sinoptico td.col-pts-borde.bg-warning {
            background-color: #fff4cc !important;
            color: #6d5200 !important;
            font-weight: 700 !important;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.6);
        }
        /* Por categoría (no PTS): mismo color Bootstrap + bordes redondeados */
        .partido-comparativa-sinoptico tbody td.bg-success:not(.col-pts-borde),
        .partido-comparativa-sinoptico tbody td.bg-danger:not(.col-pts-borde),
        .partido-comparativa-sinoptico tbody td.bg-warning:not(.col-pts-borde) {
            border-radius: 0.3rem;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.22);
        }
        .resultados-categoria-fixture .partidos-container-index { grid-template-columns: 1fr auto auto auto 1fr; }
        .partido-resultado-cat { display: contents; }
        .partido-resultado-cat .celda-local { padding: 0.35rem 0.25rem 0.35rem 0.35rem; border-bottom: 1px solid #e9ecef; font-size: 0.7rem; display: flex; align-items: center; justify-content: flex-end; gap: 0.25rem; font-weight: 600; min-width: 0; }
        .partido-resultado-cat .celda-local .equipo-nombre { text-align: right; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .partido-resultado-cat .celda-local .escudo-partido { width: 20px; height: 20px; object-fit: contain; flex-shrink: 0; }
        .partido-resultado-cat .goles-local { padding: 0.35rem 0.2rem; border-bottom: 1px solid #e9ecef; font-size: 0.75rem; font-weight: 700; text-align: center; min-width: 1.5rem; }
        .partido-resultado-cat .vs-celda { padding: 0.35rem 0.25rem; border-bottom: 1px solid #e9ecef; font-size: 0.65rem; font-weight: bold; color: #6c757d; display: flex; align-items: center; justify-content: center; }
        .partido-resultado-cat .goles-visitante { padding: 0.35rem 0.2rem; border-bottom: 1px solid #e9ecef; font-size: 0.75rem; font-weight: 700; text-align: center; min-width: 1.5rem; }
        .partido-resultado-cat .celda-visitante { padding: 0.35rem 0.35rem 0.35rem 0.25rem; border-bottom: 1px solid #e9ecef; font-size: 0.7rem; display: flex; align-items: center; justify-content: flex-start; gap: 0.25rem; font-weight: 600; min-width: 0; }
        .partido-resultado-cat .celda-visitante .escudo-partido { width: 20px; height: 20px; object-fit: contain; flex-shrink: 0; }
        .partido-resultado-cat .celda-visitante .equipo-nombre { text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .resultados-categoria-fixture .partidos-container-index > *:nth-last-child(-n+5) { border-bottom: none; }
        .partido-resultado-cat.partido-libre-cat { display: contents; }
        .partido-resultado-cat.partido-libre-cat .partido-libre-cat-texto { grid-column: 1 / -1; text-align: center; padding: 0.35rem; border-bottom: 1px solid #e9ecef; color: #dc3545; font-weight: 600; font-size: 0.75rem; display: flex; align-items: center; justify-content: center; gap: 0.25rem; }
        .resultados-categoria-fixture .partidos-container-index > .partido-libre-cat-texto:last-child { border-bottom: none; }
        #bloque-resultados-por-categoria .card-header .cat-res-prev { margin-right: 0.5rem; }
        #bloque-resultados-por-categoria .card-header .cat-res-next { margin-left: 0.5rem; }
        #bloque-resultados-por-categoria .partido-resultado-cat .goles-local,
        #bloque-resultados-por-categoria .partido-resultado-cat .vs-celda,
        #bloque-resultados-por-categoria .partido-resultado-cat .goles-visitante {
            background-color: #e9ecef;
        }
        .escudo-tabla { width: 20px; height: 20px; object-fit: contain; vertical-align: middle; margin-right: 4px; }
        /* Cuadros de información y publicidad vacíos: no mostrarlos */
        .cuadro-vacio { display: none !important; }
        /* Liga: móvil — orden por bloque; los .index-liga-col usan display:contents para que cuenten los 6 ítems. PC — 3 columnas apiladas (sin hueco por altura del vecino). */
        .index-liga-grid-wrapper {
            display: flex;
            flex-direction: column;
            gap: 1rem;
            width: 100%;
        }
        .index-liga-grid-wrapper > .index-liga-item { width: 100%; min-width: 0; }
        .index-liga-item.index-liga-general { order: 1; }
        .index-liga-item.index-liga-resfecha { order: 2; }
        .index-liga-item.index-liga-fixture { order: 3; }
        .index-liga-item.index-liga-promo { order: 4; }
        .index-liga-item.index-liga-tabla-cat { order: 5; }
        .index-liga-item.index-liga-res-cat { order: 6; }
        @media (max-width: 991.98px) {
            .index-liga-col { display: contents; }
        }
        @media (min-width: 992px) {
            .index-liga-grid-wrapper {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 1rem;
                align-items: start;
            }
            .index-liga-col {
                display: flex;
                flex-direction: column;
                gap: 0.75rem;
                min-width: 0;
            }
            .index-liga-col > .index-liga-item { width: 100%; }
            .index-liga-item.index-liga-general,
            .index-liga-item.index-liga-promo,
            .index-liga-item.index-liga-resfecha,
            .index-liga-item.index-liga-tabla-cat,
            .index-liga-item.index-liga-fixture,
            .index-liga-item.index-liga-res-cat { order: unset; }
            .index-liga-col .index-liga-fixture > .fecha-card-index.shadow-sm { margin-top: 0 !important; }
            .index-liga-col .index-liga-tabla-cat .tabla-card { margin-top: 0 !important; }
            .index-liga-col .index-liga-res-cat .tabla-card.mt-3 { margin-top: 0 !important; }
        }
        /* Partidos contra LIBRE en resultado de la fecha: resaltar en rojo */
        .partido-vs-libre-index td { color: #dc3545 !important; }
        /* Fecha que se juega hoy: borde distinto + punto titilante */
        .fecha-en-vivo .fecha-header-index { border: 2px solid #28a745; box-shadow: 0 0 0 1px rgba(40,167,69,0.3); }
        .fecha-en-vivo.card { border-color: #28a745; border-width: 1px 1px 1px 1px; }
        .fecha-en-vivo .card-header { border-bottom-color: #28a745; }
        .punto-en-vivo { display: inline-block; width: 12px; height: 12px; border-radius: 50%; background: #28a745; margin-left: 6px; vertical-align: middle; animation: titilar 1s ease-in-out infinite; }
        .punto-en-vivo + .texto-en-vivo { margin-left: 2px; font-size: 0.75rem; font-weight: 600; }
        @keyframes titilar { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.5; transform: scale(1.2); } }
        /* Cuadro "En juego hoy la fecha: N" (mismo ancho que tabla de posiciones) */
        .cuadro-en-juego-hoy { background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%); border: 1px solid #28a745; color: #155724; font-size: 0.9rem; }
        /* Estilos cards del index */
        .tabla-card .card-header {
            background: #1e3a5f;
            color: #fff;
            border-bottom: 1px solid rgba(255,255,255,0.2);
            padding: 0.6rem 0.75rem;
            border-radius: 0.375rem 0.375rem 0 0;
        }
        .tabla-card .card-header .d-flex.justify-content-between {
            flex-wrap: nowrap;
            gap: 0.4rem;
            align-items: center;
        }
        .tabla-card .card-header .js-ajax-nav,
        .tabla-card .card-header .btn.btn-sm.btn-outline-secondary {
            min-width: 1.5rem;
            min-height: 1.5rem;
            padding: 0.15rem 0.35rem;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background 0.2s, color 0.2s, border-color 0.2s;
            font-size: 0.75rem;
            border-color: rgba(255,255,255,0.7);
            color: #fff;
        }
        .tabla-card .card-header .js-ajax-nav:hover {
            background: rgba(255,255,255,0.2);
            border-color: #fff;
            color: #fff;
        }
        .tabla-card .card-header .form-select.form-select-sm.js-ajax-select {
            border-radius: 4px;
            padding: 0.2rem 0.4rem;
            font-size: 0.7rem;
            border: 1px solid rgba(255,255,255,0.5);
            background: rgba(255,255,255,0.15);
            color: #fff;
            min-width: auto;
            width: auto;
            max-width: 75px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .tabla-card .card-header .form-select:focus {
            border-color: #fff;
            box-shadow: 0 0 0 2px rgba(255,255,255,0.25);
        }
        .tabla-card .card-header .fw-bold.small,
        .tabla-card .card-header span.small.fw-bold {
            color: #fff;
            font-size: 0.75rem;
            flex: 1;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .tabla-card .card-header .d-flex.align-items-center.gap-1 {
            flex: 1;
            min-width: 0;
        }
        .fecha-header-index {
            padding: 0.6rem 0.75rem;
            border-radius: 0.5rem 0.5rem 0 0;
        }
        .fecha-header-index .proxima-fecha-badge {
            font-size: 0.75rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            padding: 0.25em 0.5em;
        }
        .fecha-header-index .fixture-header-div-letra {
            font-size: 0.85rem;
            font-weight: 800;
            min-width: 1.5rem;
            text-align: center;
            padding: 0.15em 0.35em;
            border-radius: 0.25rem;
            background: rgba(255, 255, 255, 0.95);
            color: #1e3a5f;
            line-height: 1.2;
            border: 1px solid rgba(255, 255, 255, 0.5);
        }
        .fecha-header-index .js-ajax-nav,
        .fecha-header-index .btn.btn-sm.btn-outline-light {
            min-width: 2rem;
            min-height: 2rem;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: opacity 0.2s, background 0.2s;
        }
        .fecha-header-index .js-ajax-nav:hover {
            background: rgba(255,255,255,0.25);
        }
        @media (max-width: 767.98px) {
            .fecha-header-index .js-ajax-nav,
            .fecha-header-index .btn.btn-sm.btn-outline-light {
                min-width: 2.5rem;
                min-height: 2.5rem;
            }
            /* Sinóptico (resultados + comparativa fixture): menos ancho Equipo, columnas numéricas más compactas */
            .resultado-fecha .resultado-sinoptico {
                table-layout: fixed;
                width: 100%;
                font-size: 0.58rem;
            }
            .resultado-fecha .resultado-sinoptico th.sinoptico-col-equipo,
            .resultado-fecha .resultado-sinoptico td:first-child {
                width: 22% !important;
                max-width: 22%;
                padding-left: 0.1rem !important;
                padding-right: 0.1rem !important;
            }
            .resultado-fecha .resultado-sinoptico th.sinoptico-col-num,
            .resultado-fecha .resultado-sinoptico td:not(:first-child) {
                min-width: 0 !important;
                padding-left: 0.05rem !important;
                padding-right: 0.05rem !important;
            }
            .partido-comparativa-sinoptico {
                font-size: 0.58rem;
            }
            .partido-comparativa-sinoptico th:first-child,
            .partido-comparativa-sinoptico td:first-child {
                width: 22%;
            }
            .partido-comparativa-sinoptico th,
            .partido-comparativa-sinoptico td {
                padding: 0.12rem 0.04rem;
            }
        }
        <?php fadi_publicidad_index_css(); ?>
    </style>
</head>
<body class="<?php echo $fadi_index_proteccion_copia === 'pagina_completa' ? 'index-proteccion-copia-pagina' : ''; ?>">
    <header class="site-header">
        <div class="container">
            <div class="d-flex flex-column gap-2">
                <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center justify-content-between gap-2">
                    <div class="d-flex align-items-center justify-content-between justify-content-lg-start gap-3 flex-grow-1">
                        <a href="index.php" class="d-flex align-items-center gap-3 text-decoration-none text-white">
                            <img src="assets/images/logo-fadi.png" alt="F.A.D.I." class="header-logo" title="F.A.D.I. - Federación Argentina de Deportes Infantiles">
                            <div class="d-none d-lg-flex flex-column">
                                <h1 class="h4 mb-1"><?php echo SITE_NAME; ?></h1>
                                <?php if ($torneo_activo): ?>
                                    <p class="mb-0 small opacity-75">Visitas: <?php echo number_format($visitas); ?></p>
                                <?php else: ?>
                                    <p class="mb-0 small opacity-75">Visitas: <?php echo number_format($visitas); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="d-lg-none d-flex flex-column">
                                <?php if ($torneo_activo): ?>
                                    <span class="text-white small opacity-90"><?php echo htmlspecialchars($torneo_activo['nombre']); ?></span>
                                <?php endif; ?>
                                <span class="text-white small opacity-90">Visitas: <?php echo number_format($visitas); ?></span>
                            </div>
                        </a>
                        <?php if (!empty($torneos_activos)): ?>
                        <div class="d-none d-lg-flex align-items-center ms-3">
                            <form method="get" action="index.php" class="d-flex align-items-center gap-1">
                                <label for="sel_torneo_header" class="small mb-0 text-white-50">Torneo:</label>
                                <select id="sel_torneo_header" name="torneo_id" class="form-select form-select-sm bg-dark text-white border-secondary py-0" style="width:auto;" onchange="this.form.submit()">
                                    <?php foreach ($torneos_activos as $t): ?>
                                        <option value="<?php echo (int)$t['id']; ?>" <?php echo ($torneo_activo && (int)$torneo_activo['id'] === (int)$t['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?><?php echo ((int)$t['principal'] === 1) ? ' *' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                        <?php endif; ?>
                        <?php if (estaAutenticado()): ?>
                        <div class="d-flex flex-column align-items-center d-lg-none text-white text-center" style="line-height:1.2;">
                            <a href="admin.php" class="text-decoration-none text-white"><span class="nav-link py-0 small"><?php echo htmlspecialchars(getUsuarioNombre()); ?></span></a>
                            <a href="mis_datos.php" class="text-decoration-underline small text-white-50" style="font-size:0.72rem;">Mis datos</a>
                        </div>
                        <?php else: ?>
                        <a href="ingreso.php" class="d-lg-none btn btn-light btn-sm px-3 py-1 rounded-pill text-nowrap fw-medium" style="font-size:0.85rem;">INGRESAR</a>
                        <?php endif; ?>
                    </div>
                        <?php if (estaAutenticado()): ?>
                    <div class="d-none d-lg-flex flex-column align-items-center ms-lg-auto text-white text-center" style="line-height:1.2;">
                        <a href="admin.php" class="text-decoration-none text-white"><span class="nav-link py-0"><?php echo htmlspecialchars(getUsuarioNombre()); ?></span></a>
                        <a href="mis_datos.php" class="text-decoration-underline small text-white-50 mt-1" style="font-size:0.8rem;">Mis datos</a>
                    </div>
                        <?php else: ?>
                    <a href="ingreso.php" class="d-none d-lg-inline-block btn btn-light btn-sm px-3 py-1 rounded-pill text-nowrap fw-medium ms-lg-auto" style="font-size:0.85rem;">INGRESAR</a>
                        <?php endif; ?>
                </div>
                <div class="nav-header-wrapper">
                    <div class="menu-buttons-mobile d-flex d-lg-none align-items-center justify-content-between gap-2">
                        <button type="button" class="menu-toggle" id="menuToggle" aria-label="Abrir menú">
                            <div class="hamburger"><span></span><span></span><span></span></div>
                            <span>Menú</span>
                        </button>
                        <?php if (!empty($torneos_activos)): ?>
                        <form method="get" action="index.php" class="d-flex align-items-center gap-1">
                            <label for="sel_torneo_header_mobile" class="small mb-0 text-white-50">Torneo:</label>
                            <select id="sel_torneo_header_mobile" name="torneo_id" class="form-select form-select-sm bg-dark text-white border-secondary py-0" style="width:auto;" onchange="this.form.submit()">
                                <?php foreach ($torneos_activos as $t): ?>
                                    <option value="<?php echo (int)$t['id']; ?>" <?php echo ($torneo_activo && (int)$torneo_activo['id'] === (int)$t['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($t['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                        <?php endif; ?>
                    </div>
                    <nav class="nav nav-public flex-wrap" id="navPublic">
                        <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'index.php' ? ' active' : ''; ?>" href="index.php">Inicio</a>
                        <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'ver_tablas.php' ? ' active' : ''; ?>" href="ver_tablas.php">Tablas</a>
                        <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'ver_fixture.php' ? ' active' : ''; ?>" href="ver_fixture.php">Fixture</a>
                        <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'comollegar.php' ? ' active' : ''; ?>" href="comollegar.php">Cómo llegar</a>
                        <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'ver_boletines.php' ? ' active' : ''; ?>" href="ver_boletines.php">Boletines</a>
                        <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'notascompleta.php' ? ' active' : ''; ?>" href="notascompleta.php">Notas</a>
                        <a class="nav-link<?php echo basename($_SERVER['PHP_SELF']) === 'ver_descargas.php' ? ' active' : ''; ?>" href="ver_descargas.php">Descargas</a>
                        <a class="nav-link<?php echo (basename($_SERVER['PHP_SELF']) === 'estadisticas.php' || basename($_SERVER['PHP_SELF']) === 'ver_estadisticas.php') ? ' active' : ''; ?>" href="estadisticas.php">Estadísticas</a>
                        <a class="nav-link nav-link-partidazos-nuevo<?php echo basename($_SERVER['PHP_SELF']) === 'partidazos.php' ? ' active' : ''; ?>" href="partidazos.php">Partidazos<span class="partidazos-menu-nuevo">Nuevo</span></a>
                        <?php if (estaAutenticado()): ?>
                        <a class="nav-link" href="mis_datos.php">Mis datos</a>
                        <a class="nav-link" href="admin.php">Panel</a>
                        <?php else: ?>
                        <a href="ingreso.php" class="nav-link">INGRESAR</a>
                        <?php endif; ?>
                    </nav>
                </div>
            </div>
        </div>
    </header>

    <main class="container py-4">
        <!-- Segunda fila: 3 columnas (tabla principal, categorías, resultados) -->
        <form method="get" id="form-tablas-index" action="index.php">
            <?php 
            $num_mostrada = $fecha_resultados_info ? (int)$fecha_resultados_info['numero_fecha'] : 0; 
            $fixture_num = isset($fecha_fixture_mostrar) ? (int)$fecha_fixture_mostrar : 1; 
            $fecha_anterior = $num_mostrada > 1 ? $num_mostrada - 1 : null;
            $fecha_siguiente = (isset($max_fecha_zona) && $num_mostrada < $max_fecha_zona) ? $num_mostrada + 1 : null;
            $fixture_anterior = $fixture_num > 1 ? $fixture_num - 1 : null;
            $fixture_siguiente = (isset($max_fecha_zona) && $fixture_num < $max_fecha_zona) ? $fixture_num + 1 : null;
            ?>
            <input type="hidden" name="scroll_to" id="scroll_to_input" value="">
            <input type="hidden" name="fecha_fixture" id="input_fecha_fixture" value="<?php echo $fixture_num; ?>">
            <input type="hidden" name="fecha_resultados" id="input_fecha_resultados" value="<?php echo $num_mostrada; ?>">
            <input type="hidden" name="torneo_id" id="input_torneo_id" value="<?php echo $torneo_activo ? (int)$torneo_activo['id'] : 0; ?>">
            <?php if ($fecha_en_juego_hoy !== null): ?>
            <div class="row g-3 mb-2">
                <div class="col-12">
                    <div class="cuadro-en-juego-hoy py-2 px-3 rounded d-flex align-items-center justify-content-center gap-2">
                        <span class="punto-en-vivo" title="Se juega hoy"></span>
                        En juego hoy la fecha: <strong><?php echo $fecha_en_juego_hoy; ?></strong>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <div class="row g-3" id="ajax-row-contenedor">
                <?php include __DIR__ . '/includes/partials/index_index_row_inner.php'; ?>
            </div>
        </form>
    </main>

    <footer class="border-top mt-4 py-3">
        <div class="container text-center text-muted small">
            <?php echo SITE_NAME; ?>
            <div class="mt-1"><a href="https://www.digitalweb.com.ar" target="_blank" rel="noopener" class="text-muted text-decoration-none">© <?php echo date('Y'); ?> Digital Web - Soluciones Digitales</a></div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php if ($fadi_index_proteccion_copia !== 'off'): ?>
    <script>
        (function () {
            var modo = <?php echo json_encode($fadi_index_proteccion_copia, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            function fadiProtIgnorarNodo(el) {
                return el && el.closest && el.closest('input, textarea, select, [contenteditable="true"]');
            }
            function fadiProtTabla(el) {
                return el && el.closest && el.closest('.resultados-fecha-completos-protegidos');
            }
            function fadiProtEventoBloqueado(e) {
                if (fadiProtIgnorarNodo(e.target)) return false;
                if (modo === 'pagina_completa') return true;
                return fadiProtTabla(e.target);
            }
            document.addEventListener('contextmenu', function (e) {
                if (fadiProtEventoBloqueado(e)) e.preventDefault();
            }, true);
            document.addEventListener('copy', function (e) {
                if (fadiProtEventoBloqueado(e)) e.preventDefault();
            }, true);
            document.addEventListener('cut', function (e) {
                if (fadiProtEventoBloqueado(e)) e.preventDefault();
            }, true);
            document.addEventListener('keydown', function (e) {
                if (fadiProtIgnorarNodo(e.target)) return;
                if (!(e.ctrlKey || e.metaKey)) return;
                if (['c', 'C', 'x', 'X', 'a', 'A'].indexOf(e.key) === -1) return;
                var bloquear = false;
                if (modo === 'pagina_completa') bloquear = true;
                else if (fadiProtTabla(e.target)) bloquear = true;
                else {
                    var sel = window.getSelection && window.getSelection();
                    if (sel && sel.rangeCount > 0) {
                        var n = sel.getRangeAt(0).commonAncestorContainer;
                        var elNode = n.nodeType === 3 ? n.parentElement : n;
                        if (fadiProtTabla(elNode)) bloquear = true;
                    }
                }
                if (bloquear) e.preventDefault();
            }, true);
        })();
    </script>
    <?php endif; ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var menuToggle = document.getElementById('menuToggle');
            var navPublic = document.getElementById('navPublic');
            if (menuToggle && navPublic) {
                menuToggle.addEventListener('click', function() {
                    this.classList.toggle('active');
                    navPublic.classList.toggle('show');
                });
                navPublic.querySelectorAll('.nav-link').forEach(function(link) {
                    link.addEventListener('click', function() {
                        menuToggle.classList.remove('active');
                        navPublic.classList.remove('show');
                    });
                });
            }

            // Resultados por categoría: flechas anterior/siguiente (índice activo en data para evitar mezcla de categorías)
            document.addEventListener('click', function(e) {
                var prevBtn = e.target.closest('.cat-res-prev');
                var nextBtn = e.target.closest('.cat-res-next');
                if (!prevBtn && !nextBtn) return;
                var card = (prevBtn || nextBtn).closest('#bloque-resultados-por-categoria');
                if (!card) return;
                var body = card.querySelector('.card-body[data-cat-res-activo]');
                if (!body) return;
                var blocks = Array.prototype.slice.call(card.querySelectorAll('.resultados-categoria-fixture'));
                if (blocks.length === 0) return;
                var currentIndex = parseInt(body.getAttribute('data-cat-res-activo'), 10);
                if (isNaN(currentIndex) || currentIndex < 0) currentIndex = 0;
                var newIndex = prevBtn ? currentIndex - 1 : currentIndex + 1;
                if (newIndex < 0 || newIndex >= blocks.length) return;
                body.setAttribute('data-cat-res-activo', String(newIndex));
                blocks.forEach(function(blk, i) {
                    blk.style.display = (i === newIndex) ? 'block' : 'none';
                });
                var span = card.querySelector('.cat-res-nombre-actual');
                if (span) span.textContent = 'Categoría ' + (blocks[newIndex].getAttribute('data-cat-nombre') || '');
                var prevBtnEl = card.querySelector('.cat-res-prev');
                var nextBtnEl = card.querySelector('.cat-res-next');
                if (prevBtnEl) prevBtnEl.disabled = newIndex <= 0;
                if (nextBtnEl) nextBtnEl.disabled = newIndex >= blocks.length - 1;
            });
            var form = document.getElementById('form-tablas-index');
            var contenedor = document.getElementById('ajax-row-contenedor');
            var loading = false;

            // Guardar división actual al cargar (por si entró con URL o cookie)
            var sd0 = document.getElementById('select_division_1');
            if (sd0 && sd0.value) {
                document.cookie = 'fadi_division=' + sd0.value + '; path=/; max-age=31536000; SameSite=Lax';
            }

            function getParams() {
                var fd = new FormData(form);
                return {
                    division_1: fd.get('division_1') || '',
                    categoria_3: fd.get('categoria_3') || '',
                    fecha_resultados: fd.get('fecha_resultados') || '',
                    fecha_fixture: fd.get('fecha_fixture') || '',
                    torneo_id: fd.get('torneo_id') || ''
                };
            }

            function aplicarParams(p) {
                var sd = document.getElementById('select_division_1');
                if (sd && p.division_1) sd.value = p.division_1;
                var sdProm = form.querySelector('select[name="division_1"][data-sync-division]');
                if (sdProm && p.division_1) sdProm.value = p.division_1;
                var sc = form.querySelector('select[name="categoria_3"]');
                if (sc && p.categoria_3) sc.value = p.categoria_3;
                var sf = form.querySelector('select[name="fecha_resultados"]');
                if (sf && p.fecha_resultados) sf.value = p.fecha_resultados;
                var hfr = document.getElementById('input_fecha_resultados');
                if (hfr && p.fecha_resultados !== undefined) hfr.value = p.fecha_resultados;
                var hf = document.getElementById('input_fecha_fixture');
                if (hf && p.fecha_fixture) hf.value = p.fecha_fixture;
            }

            function guardarDivisionCookie(divisionId) {
                if (divisionId) {
                    document.cookie = 'fadi_division=' + divisionId + '; path=/; max-age=31536000; SameSite=Lax';
                }
            }

            function cargaAjax() {
                if (loading || !contenedor) return;
                loading = true;
                var p = getParams();
                guardarDivisionCookie(p.division_1);
                var qs = 'division_1=' + encodeURIComponent(p.division_1) + '&categoria_3=' + encodeURIComponent(p.categoria_3);
                if (p.fecha_resultados) qs += '&fecha_resultados=' + encodeURIComponent(p.fecha_resultados);
                if (p.fecha_fixture) qs += '&fecha_fixture=' + encodeURIComponent(p.fecha_fixture);
                if (p.torneo_id) qs += '&torneo_id=' + encodeURIComponent(p.torneo_id);
                fetch('index_ajax.php?' + qs)
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        if (data.ok && data.html) {
                            contenedor.innerHTML = data.html;
                            var url = window.location.pathname + '?' + qs;
                            history.replaceState(null, '', url);
                        }
                    })
                    .catch(function() {})
                    .finally(function() { loading = false; });
            }

            form.addEventListener('submit', function(e) { e.preventDefault(); cargaAjax(); return false; });
            form.addEventListener('change', function(e) {
                if (e.target && e.target.name === 'division_1') {
                    var sd1 = document.getElementById('select_division_1');
                    var other = form.querySelector('select[name="division_1"][data-sync-division]');
                    if (e.target === sd1 && other) other.value = e.target.value;
                    else if (e.target.getAttribute('data-sync-division') && sd1) sd1.value = e.target.value;
                }
                if (e.target && e.target.classList && e.target.classList.contains('js-ajax-select')) {
                    cargaAjax();
                }
            });
            document.addEventListener('click', function(e) {
                var a = e.target && e.target.closest ? e.target.closest('a.js-ajax-nav') : null;
                if (a && a.getAttribute('data-params')) {
                    e.preventDefault();
                    try {
                        var p = JSON.parse(a.getAttribute('data-params'));
                        aplicarParams(p);
                        cargaAjax();
                    } catch (err) {}
                    return false;
                }
                var expRow = e.target && e.target.closest ? e.target.closest('.partido-fila-vs-expandible') : null;
                if (expRow) {
                    var wrap = expRow.closest('.partido-wrap-proxima');
                    if (!wrap) return;
                    var det = wrap.querySelector('.partido-comparativa-detalle');
                    if (!det) return;
                    e.preventDefault();
                    var willOpen = det.classList.contains('d-none');
                    var par = wrap.parentElement;
                    if (par) {
                        par.querySelectorAll('.partido-comparativa-detalle').forEach(function(x) { x.classList.add('d-none'); });
                        par.querySelectorAll('.partido-fila-vs-expandible').forEach(function(x) { x.setAttribute('aria-expanded', 'false'); });
                    }
                    if (willOpen) {
                        det.classList.remove('d-none');
                        expRow.setAttribute('aria-expanded', 'true');
                    }
                }
            });
            document.addEventListener('keydown', function(e) {
                if (e.key !== 'Enter' && e.key !== ' ') return;
                var row = e.target && e.target.classList && e.target.classList.contains('partido-fila-vs-expandible') ? e.target : null;
                if (!row) return;
                e.preventDefault();
                row.click();
            });

            var hiddenDivision3 = document.getElementById('hidden_division_3');
            if (document.getElementById('select_division_1') && hiddenDivision3) {
                form.addEventListener('change', function(e) {
                    if (e.target && e.target.name === 'division_1') hiddenDivision3.value = e.target.value;
                });
            }
        });
    </script>
</body>
</html>
