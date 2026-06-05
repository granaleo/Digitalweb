<?php
/**
 * Actualiza las posiciones de una zona y categoría.
 * Versión optimizada: una consulta para todos los partidos, estadísticas en PHP,
 * un solo UPDATE con CASE para el número de posición.
 */
function actualizarPosiciones($db, $torneo_id, $zona_id, $categoria_id) {
    $torneo_id = (int) $torneo_id;
    $zona_id = (int) $zona_id;
    $categoria_id = (int) $categoria_id;

    // 1) Traer todos los partidos jugados de esta zona/categoría en una sola consulta
    $sql_partidos = "SELECT equipo_local_id, equipo_visitante_id, goles_local, goles_visitante
                     FROM partidos
                     WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND categoria_id = $categoria_id
                       AND jugado = 1 AND goles_local IS NOT NULL AND goles_visitante IS NOT NULL";
    $res = $db->query($sql_partidos);
    if (!$res) return false;

    $stats = [];

    while ($row = $res->fetch_assoc()) {
        $gl = (int) $row['goles_local'];
        $gv = (int) $row['goles_visitante'];
        $local_id = (int) $row['equipo_local_id'];
        $visitante_id = (int) $row['equipo_visitante_id'];

        if (!isset($stats[$local_id])) {
            $stats[$local_id] = ['pj' => 0, 'pg' => 0, 'pe' => 0, 'pp' => 0, 'gf' => 0, 'gc' => 0, 'pts' => 0];
        }
        if (!isset($stats[$visitante_id])) {
            $stats[$visitante_id] = ['pj' => 0, 'pg' => 0, 'pe' => 0, 'pp' => 0, 'gf' => 0, 'gc' => 0, 'pts' => 0];
        }

        $stats[$local_id]['pj']++;
        $stats[$local_id]['gf'] += $gl;
        $stats[$local_id]['gc'] += $gv;
        $stats[$visitante_id]['pj']++;
        $stats[$visitante_id]['gf'] += $gv;
        $stats[$visitante_id]['gc'] += $gl;

        if ($gl > $gv) {
            $stats[$local_id]['pg']++;
            $stats[$local_id]['pts'] += 2;
            $stats[$visitante_id]['pp']++;
        } elseif ($gl < $gv) {
            $stats[$visitante_id]['pg']++;
            $stats[$visitante_id]['pts'] += 2;
            $stats[$local_id]['pp']++;
        } else {
            $stats[$local_id]['pe']++;
            $stats[$local_id]['pts'] += 1;
            $stats[$visitante_id]['pe']++;
            $stats[$visitante_id]['pts'] += 1;
        }
    }

    // 2) Todos los equipos de la zona
    $equipos_result = $db->query("SELECT id FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_id");
    if (!$equipos_result) return false;

    $equipos = [];
    while ($e = $equipos_result->fetch_assoc()) {
        $equipos[] = (int) $e['id'];
    }

    $stmt = $db->prepare("INSERT INTO posiciones
                          (torneo_id, zona_id, categoria_id, equipo_id, partidos_jugados, partidos_ganados,
                           partidos_empatados, partidos_perdidos, goles_a_favor, goles_en_contra,
                           diferencia_goles, puntos)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE
                          partidos_jugados = VALUES(partidos_jugados),
                          partidos_ganados = VALUES(partidos_ganados),
                          partidos_empatados = VALUES(partidos_empatados),
                          partidos_perdidos = VALUES(partidos_perdidos),
                          goles_a_favor = VALUES(goles_a_favor),
                          goles_en_contra = VALUES(goles_en_contra),
                          diferencia_goles = VALUES(diferencia_goles),
                          puntos = VALUES(puntos),
                          updated_at = NOW()");

    foreach ($equipos as $equipo_id) {
        $s = $stats[$equipo_id] ?? ['pj' => 0, 'pg' => 0, 'pe' => 0, 'pp' => 0, 'gf' => 0, 'gc' => 0, 'pts' => 0];
        $dg = $s['gf'] - $s['gc'];
        $stmt->bind_param("iiiiiiiiiiii",
            $torneo_id, $zona_id, $categoria_id, $equipo_id,
            $s['pj'], $s['pg'], $s['pe'], $s['pp'],
            $s['gf'], $s['gc'], $dg, $s['pts']
        );
        if (!$stmt->execute()) {
            error_log("Error actualizando posiciones equipo $equipo_id: " . $stmt->error);
        }
    }

    // 3) Ordenar y actualizar número de posición (criterios por torneo)
    require_once __DIR__ . '/fadi_desempate.php';
    $res_pos = $db->query("SELECT id, equipo_id, puntos, diferencia_goles, goles_a_favor, partidos_ganados
                           FROM posiciones
                           WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND categoria_id = $categoria_id");
    if (!$res_pos || $res_pos->num_rows === 0) {
        return true;
    }
    $dto_map = [];
    $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos
        WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND tipo = 'categoria' AND categoria_id = $categoria_id
        GROUP BY equipo_id");
    if ($rd) {
        while ($x = $rd->fetch_assoc()) {
            $dto_map[(int) $x['equipo_id']] = (int) $x['dto'];
        }
    }
    [$ids_gen, $ids_promo] = fadi_desempate_ids_general_promo_desde_db($db);
    $rows = [];
    while ($p = $res_pos->fetch_assoc()) {
        $eid = (int) $p['equipo_id'];
        $dto = $dto_map[$eid] ?? 0;
        $rows[] = [
            'id' => (int) $p['id'],
            'equipo_id' => $eid,
            'puntos' => (int) $p['puntos'],
            'diferencia_goles' => (int) $p['diferencia_goles'],
            'goles_a_favor' => (int) $p['goles_a_favor'],
            'partidos_ganados' => (int) $p['partidos_ganados'],
            'dto' => $dto,
            'puntos_net' => (int) $p['puntos'] - $dto,
        ];
    }
    fadi_desempate_ordenar_filas($rows, $db, $torneo_id, $zona_id, [
        'contexto' => 'categoria',
        'categoria_id' => $categoria_id,
        'ids_general' => $ids_gen,
        'ids_promocional' => $ids_promo,
    ]);
    $updates = [];
    $posicion = 1;
    foreach ($rows as $p) {
        $updates[] = 'WHEN ' . (int) $p['id'] . ' THEN ' . $posicion;
        $posicion++;
    }
    $sql_update = 'UPDATE posiciones SET posicion = CASE id ' . implode(' ', $updates) . " END WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND categoria_id = $categoria_id";
    $db->query($sql_update);

    return true;
}
