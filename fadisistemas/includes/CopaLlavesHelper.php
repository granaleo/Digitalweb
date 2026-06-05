<?php

require_once __DIR__ . '/Database.php';

/**
 * Devuelve las rondas y cantidad de equipos para un torneo de copa.
 *
 * @param int $torneo_id
 * @return array [ 'rondas' => [...], 'total_equipos' => int ]
 */
function obtenerRondasCopaPorClubes($torneo_id) {
    $db = Database::getInstance();

    $torneo_id = (int)$torneo_id;
    if ($torneo_id <= 0) {
        return ['rondas' => [], 'total_equipos' => 0];
    }

    // Detectar zona (en copas por clubes suele haber zona única)
    $zona_id = 0;
    $rz = $db->query("SELECT id FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY id ASC LIMIT 1");
    if ($rz && $rz->num_rows > 0) {
        $zona_id = (int)$rz->fetch_assoc()['id'];
    }
    if ($zona_id <= 0) {
        return ['rondas' => [], 'total_equipos' => 0];
    }

    // Cantidad total de equipos (para nombres de rondas)
    $total_equipos = 0;
    $re = $db->query("SELECT COUNT(*) AS n FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_id");
    if ($re && $re->num_rows > 0) {
        $row = $re->fetch_assoc();
        $total_equipos = (int)$row['n'];
    }

    // Obtener todas las rondas y partidos (agrupando puntos por club)
    $rondas = [];
    $sql = "
        SELECT 
            ff.numero_fecha,
            ff.fecha_partido,
            el.id AS equipo_local_id,
            ev.id AS equipo_visitante_id,
            el.numero_equipo AS local_num,
            ev.numero_equipo AS visitante_num,
            cl.nombre AS local_nombre,
            cv.nombre AS visitante_nombre,
            SUM(
                CASE 
                    WHEN p.jugado = 1 AND p.goles_local IS NOT NULL AND p.goles_visitante IS NOT NULL AND p.goles_local > p.goles_visitante THEN 2
                    WHEN p.jugado = 1 AND p.goles_local IS NOT NULL AND p.goles_visitante IS NOT NULL AND p.goles_local = p.goles_visitante THEN 1
                    ELSE 0
                END
            ) AS pts_local,
            SUM(
                CASE 
                    WHEN p.jugado = 1 AND p.goles_local IS NOT NULL AND p.goles_visitante IS NOT NULL AND p.goles_visitante > p.goles_local THEN 2
                    WHEN p.jugado = 1 AND p.goles_local IS NOT NULL AND p.goles_visitante IS NOT NULL AND p.goles_local = p.goles_visitante THEN 1
                    ELSE 0
                END
            ) AS pts_visitante,
            SUM(CASE WHEN p.jugado = 1 AND p.goles_local IS NOT NULL AND p.goles_visitante IS NOT NULL THEN 1 ELSE 0 END) AS partidos_jugados,
            MAX(cp.ganador_penales) AS ganador_penales
        FROM partidos p
        INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
        INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
        INNER JOIN clubes cl ON el.club_id = cl.id
        INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
        INNER JOIN clubes cv ON ev.club_id = cv.id
        LEFT JOIN copa_penales cp
            ON cp.torneo_id = p.torneo_id
           AND cp.zona_id = p.zona_id
           AND cp.numero_fecha = ff.numero_fecha
           AND cp.equipo_local_id = p.equipo_local_id
           AND cp.equipo_visitante_id = p.equipo_visitante_id
        WHERE p.torneo_id = $torneo_id
          AND p.zona_id = $zona_id
        GROUP BY ff.numero_fecha, ff.fecha_partido, el.numero_equipo, ev.numero_equipo, cl.nombre, cv.nombre
        ORDER BY ff.numero_fecha ASC, el.numero_equipo ASC, ev.numero_equipo ASC
    ";
    $rp = $db->query($sql);
    if ($rp) {
        while ($row = $rp->fetch_assoc()) {
            $nf = (int)$row['numero_fecha'];
            if (!isset($rondas[$nf])) {
                $rondas[$nf] = [
                    'fecha_partido' => $row['fecha_partido'],
                    'partidos' => [],
                ];
            }
            $rondas[$nf]['partidos'][] = $row;
        }
    }

    ksort($rondas);

    return ['rondas' => $rondas, 'total_equipos' => $total_equipos];
}

/**
 * Nombre de ronda human-readable (32avos, 16avos, Cuartos, Semi, Final).
 */
function nombreRondaCopa($indice, $total_equipos) {
    if ($total_equipos <= 0) return 'Ronda ' . ($indice + 1);
    $equipos_en_ronda = $total_equipos / (1 << $indice);
    if ($equipos_en_ronda == 2) return 'Final';
    if ($equipos_en_ronda == 4) return 'Semifinal';
    if ($equipos_en_ronda == 8) return 'Cuartos';
    if ($equipos_en_ronda == 16) return 'Octavos';
    if ($equipos_en_ronda == 32) return '32avos';
    if ($equipos_en_ronda == 64) return '64avos';
    return 'Ronda ' . ($indice + 1);
}

