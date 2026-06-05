<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';

// Página pública: cualquiera puede ver las llaves. La auto-generación de siguiente ronda la ejecutan admin y usuarios con permiso «resultados» (misma lógica que carga de resultados, sin delegados).
$db = Database::getInstance();

// Torneos de copa para llaves: cualquier torneo cuya cantidad de equipos_por_division
// NO sea 18 ni 20 (las ligas normales usan solo 18 o 20 equipos por división).
$torneos_copa = [];
$rt = $db->query("SELECT id, nombre, año FROM torneos WHERE equipos_por_division NOT IN (18,20) ORDER BY año DESC, id DESC");
if ($rt) {
    while ($row = $rt->fetch_assoc()) {
        $torneos_copa[] = $row;
    }
}

$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if (!$torneo_id && !empty($torneos_copa)) {
    $torneo_id = (int)$torneos_copa[0]['id'];
}

$zonas = [];
$zona_id = isset($_GET['zona_id']) ? (int)$_GET['zona_id'] : 0;
$zona_unica = false;

// Zonas del torneo
if ($torneo_id) {
    $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas[] = $z;
        }
    }
    if (!empty($zonas)) {
        if (!$zona_id) {
            // Si no vino zona seleccionada, usar la única (o la primera)
            $zona_id = (int)$zonas[0]['id'];
        }
        // Marcar si el torneo tiene una sola zona (copa por clubes)
        if (count($zonas) === 1) {
            $zona_unica = true;
        }
    }
}

// Cantidad total de equipos de la copa (para calcular nombres de rondas)
$total_equipos = 0;
if ($torneo_id && $zona_id) {
    $re = $db->query("SELECT COUNT(*) AS n FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_id");
    if ($re) {
        $row = $re->fetch_assoc();
        $total_equipos = (int)$row['n'];
    }
}

// Obtener todas las rondas (numero_fecha) y partidos de esta copa (agrupando por clubes, sumando puntos de todas las categorías)
$rondas = []; // numero_fecha => ['partidos' => [...], 'fecha_partido' => ...]
if ($torneo_id && $zona_id) {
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
            MAX(cl.escudo) AS local_escudo,
            MAX(cv.escudo) AS visitante_escudo,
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
}

// Ordenar por numero_fecha
ksort($rondas);
$numeros_ronda = array_keys($rondas);

// -------------------------------------------------------------------
// Auto-generar siguiente ronda (fecha siguiente) cuando:
// - Es torneo de copa (no liga 18/20 equipos)
// - Hay una ronda con TODOS los enfrentamientos definidos (por puntos o penales)
// - Y para la fecha siguiente aún no existen partidos cargados.
// Admin o usuario de carga (permiso «resultados» en BD); visitantes y delegados no generan.
// -------------------------------------------------------------------
if (estaAutenticado() && (esAdmin() || usuarioTienePermisoEnDB('resultados')) && $torneo_id && $zona_id && !empty($numeros_ronda)) {
    // Detectar si este torneo es de copa (mismo criterio que en resultados)
    $es_torneo_copa = false;
    $rt_info = $db->query("SELECT equipos_por_division FROM torneos WHERE id = $torneo_id LIMIT 1");
    if ($rt_info && $rt_info->num_rows > 0) {
        $row_info = $rt_info->fetch_assoc();
        $epd = isset($row_info['equipos_por_division']) ? (int)$row_info['equipos_por_division'] : 0;
        $es_torneo_copa = !in_array($epd, [18, 20], true);
    }

    if ($es_torneo_copa) {
        // Este proyecto maneja los "pasos" de copa hasta la final en fecha 6.
        // Nos aseguramos de auto-generar solo hasta allí.
        $max_fecha_autogenerar = 6;

        foreach ($numeros_ronda as $idx_r => $nf) {
            $cambio_partidos_siguiente = false;
            $nf_siguiente = $nf + 1;

            // Si ya superamos el tope (final), no generamos más.
            if ($nf_siguiente > $max_fecha_autogenerar) {
                continue;
            }

            // Cantidad total de categorías que juegan en esta ronda (para saber cuándo la jornada está completa)
            $cats_ronda = [];
            $rc_cats_ronda = $db->query("
                SELECT DISTINCT p.categoria_id
                FROM partidos p
                INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
                WHERE p.torneo_id = $torneo_id
                  AND p.zona_id = $zona_id
                  AND ff.numero_fecha = $nf
            ");
            if ($rc_cats_ronda) {
                while ($rowc = $rc_cats_ronda->fetch_assoc()) {
                    $cats_ronda[] = (int)$rowc['categoria_id'];
                }
            }
            $total_cats_ronda = count($cats_ronda);

            // Calcular ganadores de esta ronda (puede haber cruces todavía sin definir)
            // Usamos 0 como "aún sin ganador" para conservar la posición.
            $ganadores = []; // lista de equipo_id (o 0) en orden
            foreach ($rondas[$nf]['partidos'] as $p) {
                $pl = (int)$p['pts_local'];
                $pv = (int)$p['pts_visitante'];
                $pj = (int)$p['partidos_jugados'];
                $winner_id = 0;
                if ($pj > 0) {
                    // Condiciones para considerar definida la jornada de este cruce:
                    // 1) Se jugaron todas las categorías de la ronda, o
                    // 2) Algún club ya tiene más de 6 puntos (ya no lo pueden alcanzar).
                    $jornada_completa = ($total_cats_ronda > 0 && $pj >= $total_cats_ronda);
                    $ventaja_decisiva = ($pl > 6 || $pv > 6);

                    if ($pl > $pv && ($jornada_completa || $ventaja_decisiva)) {
                        $winner_id = (int)$p['equipo_local_id'];
                    } elseif ($pv > $pl && ($jornada_completa || $ventaja_decisiva)) {
                        $winner_id = (int)$p['equipo_visitante_id'];
                    } elseif ($pl === $pv && $jornada_completa && !empty($p['ganador_penales'])) {
                        if ($p['ganador_penales'] === 'L') {
                            $winner_id = (int)$p['equipo_local_id'];
                        } elseif ($p['ganador_penales'] === 'V') {
                            $winner_id = (int)$p['equipo_visitante_id'];
                        }
                    }
                }
                $ganadores[] = $winner_id;
            }

            if (count($ganadores) < 2) {
                continue;
            }

            // Crear fecha siguiente si no existe
            $ff_id_siguiente = null;
            $r_ff = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND numero_fecha = $nf_siguiente LIMIT 1");
            if ($r_ff && $r_ff->num_rows > 0) {
                $ff_id_siguiente = (int)$r_ff->fetch_assoc()['id'];
            } else {
                $stmt_ff = $db->prepare("INSERT INTO fechas_fixture (torneo_id, zona_id, numero_fecha) VALUES (?, ?, ?)");
                $stmt_ff->bind_param("iii", $torneo_id, $zona_id, $nf_siguiente);
                $stmt_ff->execute();
                $ff_id_siguiente = (int)$db->getLastInsertId();
            }

            // Categorías que juegan esta copa (tomadas de esta ronda)
            $cats_copa = [];
            $rc_cats = $db->query("
                SELECT DISTINCT p.categoria_id
                FROM partidos p
                INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
                WHERE p.torneo_id = $torneo_id
                  AND p.zona_id = $zona_id
                  AND ff.numero_fecha = $nf
            ");
            if ($rc_cats) {
                while ($rowc = $rc_cats->fetch_assoc()) {
                    $cats_copa[] = (int)$rowc['categoria_id'];
                }
            }
            if (empty($cats_copa)) {
                continue;
            }

            // Esperado para la siguiente ronda según los ganadores ACTUALES de esta ronda.
            // Si más tarde se borran resultados, este set se reduce y permite limpiar partidos stale.
            $esperados = []; // key => [local, visitante, categoria]
            for ($i = 0; $i + 1 < count($ganadores); $i += 2) {
                $equipo_local_id = (int)$ganadores[$i];
                $equipo_visitante_id = (int)$ganadores[$i + 1];
                if ($equipo_local_id === 0 || $equipo_visitante_id === 0) {
                    continue;
                }
                foreach ($cats_copa as $cat_id) {
                    $k = $cat_id . ':' . $equipo_local_id . ':' . $equipo_visitante_id;
                    $esperados[$k] = [
                        'local' => $equipo_local_id,
                        'visitante' => $equipo_visitante_id,
                        'cat' => (int)$cat_id,
                    ];
                }
            }

            // Limpiar partidos existentes de la fecha siguiente que ya no corresponden
            // al estado actual de ganadores de esta ronda.
            $cats_in = implode(',', array_map('intval', $cats_copa));
            $existentes = $db->query("
                SELECT id, categoria_id, equipo_local_id, equipo_visitante_id
                FROM partidos
                WHERE torneo_id = $torneo_id
                  AND zona_id = $zona_id
                  AND fecha_fixture_id = $ff_id_siguiente
                  AND categoria_id IN ($cats_in)
            ");
            if ($existentes) {
                while ($ex = $existentes->fetch_assoc()) {
                    $kex = (int)$ex['categoria_id'] . ':' . (int)$ex['equipo_local_id'] . ':' . (int)$ex['equipo_visitante_id'];
                    if (!isset($esperados[$kex])) {
                        $id_del = (int)$ex['id'];
                        $db->query("DELETE FROM partidos WHERE id = $id_del LIMIT 1");
                        if ($db->getAffectedRows() > 0) {
                            $cambio_partidos_siguiente = true;
                        }
                    }
                }
            }

            // Generar partidos de la siguiente ronda: ganador1 vs ganador2, ganador3 vs ganador4, etc.
            // Solo generamos el cruce cuando AMBOS ganadores ya están definidos (>0),
            // aunque otros partidos de la ronda todavía no se hayan jugado.
            foreach ($esperados as $esp) {
                $equipo_local_id = (int)$esp['local'];
                $equipo_visitante_id = (int)$esp['visitante'];
                $cat_id = (int)$esp['cat'];
                // Evitar duplicados si por algún motivo ya existen
                    $chk = $db->query("
                        SELECT id
                        FROM partidos
                        WHERE torneo_id = $torneo_id
                          AND zona_id = $zona_id
                          AND fecha_fixture_id = $ff_id_siguiente
                          AND categoria_id = $cat_id
                          AND equipo_local_id = $equipo_local_id
                          AND equipo_visitante_id = $equipo_visitante_id
                        LIMIT 1
                    ");
                    if ($chk && $chk->num_rows > 0) {
                        continue;
                    }
                $stmt_p = $db->prepare("INSERT INTO partidos (torneo_id, fecha_fixture_id, zona_id, categoria_id, equipo_local_id, equipo_visitante_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt_p->bind_param("iiiiii", $torneo_id, $ff_id_siguiente, $zona_id, $cat_id, $equipo_local_id, $equipo_visitante_id);
                $stmt_p->execute();
                if ($stmt_p->affected_rows > 0) {
                    $cambio_partidos_siguiente = true;
                }
            }

            // Solo cortamos si en esta vuelta realmente hubo cambios (altas o bajas).
            if ($cambio_partidos_siguiente) {
                break;
            }
        }
    }
}

// Calcula nombre "humano" de la ronda según cantidad de equipos iniciales
function nombreRonda($indice, $total_equipos) {
    if ($total_equipos <= 0) return 'Ronda '.($indice+1);
    $equipos_en_ronda = $total_equipos / (1 << $indice); // N / 2^indice
    if ($equipos_en_ronda >= 64) return '32avos de final';
    if ($equipos_en_ronda == 32) return '16avos de final';
    if ($equipos_en_ronda == 16) return 'Octavos de final';
    if ($equipos_en_ronda == 8) return 'Cuartos de final';
    if ($equipos_en_ronda == 4) return 'Semifinal';
    if ($equipos_en_ronda == 2) return 'Final';
    if ($equipos_en_ronda == 1) return 'Campeón';
    return 'Ronda '.($indice+1);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Llaves de copa - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .no-print { }

        /* Fondo moderno tipo "glass" suave */
        body {
            background:
                radial-gradient(900px 500px at 10% 0%, rgba(13,110,253,0.18), transparent 55%),
                radial-gradient(900px 500px at 95% 15%, rgba(25,135,84,0.14), transparent 50%),
                radial-gradient(800px 500px at 40% 100%, rgba(220,53,69,0.10), transparent 55%),
                #f6f8ff;
        }

        .copa-llaves-page .no-print .btn {
            border-radius: 0.9rem;
        }

        /* Fondo del área del bracket: celeste oscuro → azul pastel (no las tarjetas de partidos) */
        .bracket-wrapper {
            overflow-x: auto;
            padding: 1rem;
            border-radius: 1rem;
            background:
                linear-gradient(180deg, rgba(255,255,255,0.14) 0%, rgba(255,255,255,0.04) 100%),
                linear-gradient(165deg, #2f5f7a 0%, #3d7a9c 28%, #5599b8 55%, #7eb8d4 82%, #9ed0e8 100%);
            border: 1px solid rgba(255, 255, 255, 0.28);
            box-shadow:
                0 20px 50px rgba(12, 40, 60, 0.28),
                inset 0 1px 0 rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            padding-bottom: 0.75rem;
            position: relative;
        }
        .bracket-connectors {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            overflow: visible;
        }
        .bracket {
            display: flex;
            gap: 1.1rem;
            align-items: stretch;
            justify-content: flex-start;
            padding-bottom: 0.75rem;
            position: relative;
        }
        .bracket-round {
            min-width: 190px;
            flex: 0 0 auto;
            position: relative;
        }
        .bracket-round-title {
            font-weight: 600;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.02em;
            margin-bottom: 0.3rem;
            text-align: center;
            background: rgba(255, 255, 255, 0.22);
            color: #f0f7fc;
            border: 1px solid rgba(255, 255, 255, 0.35);
            border-radius: 999px;
            padding: 0.25rem 0.65rem;
            text-shadow: 0 1px 1px rgba(0, 30, 50, 0.25);
        }
        .bracket-match {
            border-radius: 0.5rem;
            border: 1px solid rgba(20, 25, 40, 0.08);
            padding: 0.35rem 0.4rem;
            margin-bottom: 0.5rem;
            background: linear-gradient(180deg, rgba(255,255,255,0.98), rgba(255,255,255,0.93));
            box-shadow: 0 10px 25px rgba(0,0,0,0.06);
            font-size: 0.72rem;
            position: relative;
            will-change: transform;
        }
        /* Conectores desactivados: a veces no coinciden con la altura/orden real
           de los partidos (se ven "cruzados" o corridos). */
        .bracket-round:not(:last-child) .bracket-match::after { content: none !important; }
        .bracket-round + .bracket-round .bracket-match::before { content: none !important; }
        .bracket-team {
            display: grid;
            grid-template-columns: 1.8rem 1fr auto 2rem; /* seed | nombre | badge | pts */
            gap: 0.35rem;
            align-items: center;
            padding: 0.12rem 0.15rem;
            border-radius: 0.4rem;
            border: 1px solid rgba(20, 25, 40, 0.08);
            background: rgba(248,249,250,0.9);
        }
        .bracket-team-name {
            flex: 1 1 auto;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: inline-flex;
            align-items: center;
            gap: 0.28rem;
            min-width: 0;
        }
        .bracket-lv-prefix {
            flex-shrink: 0;
            font-weight: 700;
            font-size: 0.62rem;
            opacity: 0.95;
        }
        .bracket-escudo {
            width: 1.05rem;
            height: 1.05rem;
            object-fit: contain;
            flex-shrink: 0;
            vertical-align: middle;
        }
        .bracket-club-nombre {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            min-width: 0;
        }
        .bracket-team-seed {
            font-size: 0.65rem;
            color: #6c757d;
            margin-right: 0.3rem;
            flex-shrink: 0;
            text-align: center;
        }
        .bracket-score {
            width: 2rem;
            text-align: center;
            font-weight: 600;
            flex-shrink: 0;
        }
        .bracket-badge {
            flex-shrink: 0;
            margin-left: 0.35rem;
            font-size: 0.58rem;
            font-weight: 800;
            letter-spacing: 0.03em;
            padding: 0.1rem 0.35rem;
            border-radius: 999px;
            border: 1px solid rgba(0,0,0,0.08);
            background: rgba(0,0,0,0.04);
            color: #212529;
        }
        .bracket-team.winner {
            background-color: #c9f7c5; /* verde claro */
            color: #000;
            border-radius: 0.25rem;
            box-shadow: inset 0 0 0 1px rgba(25,135,84,0.25);
        }
        .bracket-team.winner .bracket-team-name,
        .bracket-team.winner .bracket-score,
        .bracket-team.winner .bracket-team-seed {
            color: #000;
            font-weight: 700;
        }
        .bracket-team.loser {
            background-color: #ffd1dc; /* rosa claro */
            color: #000;
            border-radius: 0.25rem;
            opacity: 0.92;
            box-shadow: inset 0 0 0 1px rgba(220,53,69,0.20);
        }
        .bracket-team.loser .bracket-team-name {
            text-decoration: line-through;
            text-decoration-thickness: 1px;
            text-decoration-color: rgba(0,0,0,0.35);
        }
        .bracket-team.loser .bracket-team-name,
        .bracket-team.loser .bracket-score,
        .bracket-team.loser .bracket-team-seed {
            color: #000;
        }
        .bracket-date {
            font-size: 0.65rem;
            color: rgba(240, 247, 252, 0.85);
            text-align: center;
            margin-bottom: 0.25rem;
        }

        /* Ajustes responsive para celular */
        @media (max-width: 576px) {
            .bracket-wrapper {
                padding: 0.75rem;
                border-radius: 0.9rem;
            }
            .bracket {
                gap: 0.85rem;
                padding-bottom: 0.55rem;
            }
            .bracket-round {
                min-width: 160px;
            }
            .bracket-round-title {
                font-size: 0.72rem;
                padding: 0.22rem 0.55rem;
            }
            .bracket-match {
                padding: 0.28rem 0.32rem;
                margin-bottom: 0.35rem;
                box-shadow: 0 8px 20px rgba(0,0,0,0.05);
            }
            .bracket-team {
                grid-template-columns: 1.45rem 1fr auto 1.65rem;
                gap: 0.25rem;
                padding: 0.10rem 0.12rem;
            }
            .bracket-team-seed {
                font-size: 0.6rem;
                margin-right: 0;
            }
            .bracket-team-name {
                font-size: 0.68rem;
            }
            .bracket-score {
                width: 1.65rem;
                font-size: 0.72rem;
            }
            .bracket-badge {
                font-size: 0.52rem;
                padding: 0.08rem 0.3rem;
            }
        }

        @media print {
            @page { margin: 10mm; }
            body { padding: 0; margin: 0; }
            body { background: #fff !important; }
            .site-header, .nav-public, footer, .no-print { display: none !important; }
            main { padding: 0 !important; }
            main .container { max-width: 100% !important; padding: 0 !important; }
            .bracket-wrapper { overflow: visible !important; background: transparent !important; border: none !important; box-shadow: none !important; padding: 0 !important; backdrop-filter: none !important; -webkit-backdrop-filter: none !important; }
            .bracket-connectors { display: none !important; }
            .bracket { gap: 0.8rem; }
            .bracket-round { min-width: 0; }
            .bracket-match { margin-bottom: 0.25rem; padding: 0.2rem 0.25rem; }
            .bracket-team-name { font-size: 0.6rem; }
            .bracket-score { font-size: 0.6rem; }
            .bracket-round-title { font-size: 0.75rem; margin-bottom: 0.2rem; }
            h1 { font-size: 1rem; margin-bottom: 0.3rem; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-4 copa-llaves-page">
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <h1 class="h4 mb-0">Llaves de copa</h1>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print();">Imprimir / Guardar PDF</button>
        </div>

        <?php if (empty($torneos_copa)): ?>
            <div class="alert alert-info">No hay torneos de copa configurados.</div>
        <?php else: ?>
            <form method="get" class="row g-2 align-items-end mb-3 no-print">
                <div class="col-md-5">
                    <label class="form-label small mb-1">Torneo</label>
                    <select name="torneo_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($torneos_copa as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php echo $torneo_id === (int)$t['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <?php if ($zona_unica): ?>
                        <input type="hidden" name="zona_id" value="<?php echo (int)$zona_id; ?>">
                    <?php else: ?>
                        <label class="form-label small mb-1">División / Zona</label>
                        <select name="zona_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($zonas as $z): ?>
                                <option value="<?php echo (int)$z['id']; ?>" <?php echo $zona_id === (int)$z['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($z['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="col-md-2 d-flex justify-content-end">
                    <a href="index.php<?php echo $torneo_id ? '?torneo_id=' . (int)$torneo_id : ''; ?>" class="btn btn-outline-secondary btn-sm">Volver</a>
                </div>
            </form>

            <?php if (empty($rondas)): ?>
                <div class="alert alert-warning">No se encontraron partidos para este torneo y división.</div>
            <?php else: ?>
                <div class="mb-3">
                    <?php
                    $nombre_torneo = '';
                    foreach ($torneos_copa as $t) {
                        if ((int)$t['id'] === $torneo_id) {
                            $nombre_torneo = $t['nombre'] . ' (' . $t['año'] . ')';
                            break;
                        }
                    }
                    $zona_nombre = '';
                    foreach ($zonas as $z) {
                        if ((int)$z['id'] === $zona_id) {
                            $zona_nombre = $z['nombre'];
                            break;
                        }
                    }
                    ?>
                    <div class="small text-muted">
                        Torneo: <strong><?php echo htmlspecialchars($nombre_torneo); ?></strong>
                        <?php if (!$zona_unica && $zona_nombre !== ''): ?>
                            — División: <strong><?php echo htmlspecialchars($zona_nombre); ?></strong>
                        <?php endif; ?>
                        <?php if ($total_equipos): ?>
                            — Clubes en la copa: <strong><?php echo $total_equipos; ?></strong>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="bracket-wrapper">
                    <div class="bracket">
                        <?php
                        $idx = 0;
                        foreach ($rondas as $nf => $info):
                            $titulo_ronda = nombreRonda($idx, $total_equipos);
                            $fecha_txt = '';
                            if (!empty($info['fecha_partido'])) {
                                $ts = strtotime($info['fecha_partido']);
                                if ($ts) $fecha_txt = date('d/m/Y', $ts);
                            }
                        ?>
                            <div class="bracket-round">
                                <div class="bracket-round-title"><?php echo htmlspecialchars($titulo_ronda); ?></div>
                                <?php if ($fecha_txt): ?>
                                    <div class="bracket-date"><?php echo $fecha_txt; ?></div>
                                <?php endif; ?>
                                <?php foreach ($info['partidos'] as $p):
                                    $pl = (int)$p['pts_local'];
                                    $pv = (int)$p['pts_visitante'];
                                    $pj = (int)$p['partidos_jugados'];
                                    $winner_local = false;
                                    $winner_visit = false;
                                    // Prioridad: puntos; si están empatados y existe definición por penales, usarla
                                    if ($pj > 0) {
                                        if ($pl > $pv) {
                                            $winner_local = true;
                                        } elseif ($pv > $pl) {
                                            $winner_visit = true;
                                        } elseif (!empty($p['ganador_penales'])) {
                                            if ($p['ganador_penales'] === 'L') $winner_local = true;
                                            if ($p['ganador_penales'] === 'V') $winner_visit = true;
                                        }
                                    }
                                    // 32avos: prefijo por número de equipo — impar (V), par (L); escudo entre prefijo y nombre
                                    $es_32avos = ($titulo_ronda === '32avos de final');
                                    $lv_local = '';
                                    $lv_visit = '';
                                    if ($es_32avos) {
                                        $lv_local = (((int)$p['local_num']) % 2 === 1) ? '(V)' : '(L)';
                                        $lv_visit = (((int)$p['visitante_num']) % 2 === 1) ? '(V)' : '(L)';
                                    }
                                    $esc_local = isset($p['local_escudo']) ? trim((string) $p['local_escudo']) : '';
                                    $esc_visit = isset($p['visitante_escudo']) ? trim((string) $p['visitante_escudo']) : '';
                                ?>
                                    <div class="bracket-match">
                                        <div class="bracket-team <?php echo $winner_local ? 'winner' : ($pj > 0 ? 'loser' : ''); ?>">
                                            <span class="bracket-team-seed"><?php echo (int)$p['local_num']; ?></span>
                                            <span class="bracket-team-name">
                                                <?php if ($lv_local !== ''): ?><span class="bracket-lv-prefix"><?php echo htmlspecialchars($lv_local); ?></span><?php endif; ?>
                                                <?php if ($esc_local !== ''): ?><img src="<?php echo htmlspecialchars($esc_local); ?>" alt="" class="bracket-escudo" loading="lazy"><?php endif; ?>
                                                <span class="bracket-club-nombre"><?php echo htmlspecialchars($p['local_nombre']); ?></span>
                                            </span>
                                            <?php if ($winner_local): ?>
                                                <span class="bracket-badge">PASA</span>
                                            <?php elseif ($pj > 0): ?>
                                                <span class="bracket-badge">&nbsp;</span>
                                            <?php else: ?>
                                                <span class="bracket-badge" style="visibility:hidden;">PASA</span>
                                            <?php endif; ?>
                                            <span class="bracket-score"><?php echo $pj > 0 ? $pl : '-'; ?></span>
                                        </div>
                                        <div class="bracket-team <?php echo $winner_visit ? 'winner' : ($pj > 0 ? 'loser' : ''); ?>">
                                            <span class="bracket-team-seed"><?php echo (int)$p['visitante_num']; ?></span>
                                            <span class="bracket-team-name">
                                                <?php if ($lv_visit !== ''): ?><span class="bracket-lv-prefix"><?php echo htmlspecialchars($lv_visit); ?></span><?php endif; ?>
                                                <?php if ($esc_visit !== ''): ?><img src="<?php echo htmlspecialchars($esc_visit); ?>" alt="" class="bracket-escudo" loading="lazy"><?php endif; ?>
                                                <span class="bracket-club-nombre"><?php echo htmlspecialchars($p['visitante_nombre']); ?></span>
                                            </span>
                                            <?php if ($winner_visit): ?>
                                                <span class="bracket-badge">PASA</span>
                                            <?php elseif ($pj > 0): ?>
                                                <span class="bracket-badge">&nbsp;</span>
                                            <?php else: ?>
                                                <span class="bracket-badge" style="visibility:hidden;">PASA</span>
                                            <?php endif; ?>
                                            <span class="bracket-score"><?php echo $pj > 0 ? $pv : '-'; ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php
                            $idx++;
                        endforeach;
                        ?>
                    </div>
                    <svg class="bracket-connectors" aria-hidden="true"></svg>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
    <script>
        (function () {
            const clamp = (n, min, max) => Math.max(min, Math.min(max, n));
            let debounceT = null;

            function drawBracketPairConnectors(rounds) {
                const wrapper = document.querySelector('.bracket-wrapper');
                const svg = wrapper ? wrapper.querySelector('svg.bracket-connectors') : null;
                if (!wrapper || !svg || !rounds || rounds.length < 2) return;

                const wrapperRect = wrapper.getBoundingClientRect();
                const w = Math.max(1, wrapper.scrollWidth);
                const h = Math.max(1, wrapper.scrollHeight);

                svg.setAttribute('width', String(w));
                svg.setAttribute('height', String(h));
                svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);

                // Limpiar
                while (svg.firstChild) svg.removeChild(svg.firstChild);

                const svgNS = 'http://www.w3.org/2000/svg';
                const stroke = 'rgba(255, 255, 255, 0.42)';
                const strokeWidth = 1;

                const mkLine = (x1, y1, x2, y2) => {
                    const ln = document.createElementNS(svgNS, 'line');
                    ln.setAttribute('x1', x1);
                    ln.setAttribute('y1', y1);
                    ln.setAttribute('x2', x2);
                    ln.setAttribute('y2', y2);
                    ln.setAttribute('stroke', stroke);
                    ln.setAttribute('stroke-width', String(strokeWidth));
                    ln.setAttribute('stroke-linecap', 'round');
                    return ln;
                };

                const centerY = (el) => {
                    const r = el.getBoundingClientRect();
                    return (r.top + r.height / 2) - wrapperRect.top;
                };

                const relX = (el, side) => {
                    const r = el.getBoundingClientRect();
                    return (side === 'left' ? r.left : r.right) - wrapperRect.left;
                };

                const pairMatches = (matchesFrom, matchesTo) => {
                    const fromArr = Array.from(matchesFrom).sort((a, b) => centerY(a) - centerY(b));
                    const toArr = Array.from(matchesTo).sort((a, b) => centerY(a) - centerY(b));
                    // Patron pedido:
                    // 1-2 con primer match destino
                    // 3-4 con segundo match destino
                    // 5-6 con tercero, etc.
                    // Siempre que haya suficientes matches fuente.
                    const canPairExact = fromArr.length >= toArr.length * 2;
                    if (canPairExact) {
                        return toArr.map((tEl, j) => [fromArr[2 * j] || null, fromArr[2 * j + 1] || null, tEl]);
                    }

                    // Fallback por segmento (menos preciso, pero evita que se rompa en casos raros).
                    return toArr.map((tEl, j) => {
                        const segStart = Math.floor((j * fromArr.length) / toArr.length);
                        const segMid = Math.floor(((j * fromArr.length) / toArr.length) + (fromArr.length / toArr.length) / 2);
                        const segEnd = Math.min(fromArr.length - 1, segMid + 1);
                        return [fromArr[segStart] || null, fromArr[segEnd] || null, tEl];
                    });
                };

                for (let i = 0; i < rounds.length - 1; i++) {
                    const fromRound = rounds[i];
                    const toRound = rounds[i + 1];

                    const matchesFrom = fromRound.querySelectorAll('.bracket-match');
                    const matchesTo = toRound.querySelectorAll('.bracket-match');
                    if (!matchesFrom.length || !matchesTo.length) continue;

                    const pairs = pairMatches(matchesFrom, matchesTo);
                    pairs.forEach(([a, b, tEl]) => {
                        if (!a || !b || !tEl) return;

                        const yA = centerY(a);
                        const yB = centerY(b);
                        const yT = centerY(tEl);

                        const xA = relX(a, 'right');
                        const xB = relX(tEl, 'left');
                        const xMid = xA + (xB - xA) * 0.45;

                        const yTop = Math.min(yA, yB, yT);
                        const yBot = Math.max(yA, yB, yT);

                        // Vertical entre los dos partidos fuente
                        svg.appendChild(mkLine(xMid, yTop, xMid, yBot));
                        // Conexiones horizontales a la vertical
                        svg.appendChild(mkLine(xA, yA, xMid, yA));
                        svg.appendChild(mkLine(xA, yB, xMid, yB));
                        // Conexión a la izquierda/derecha hacia el partido destino
                        svg.appendChild(mkLine(xMid, yT, xB, yT));
                    });
                }
            }

            function alignBracketRounds() {
                const rounds = document.querySelectorAll('.bracket-round');
                if (!rounds || rounds.length < 2) return;

                // Reset de transforms para evitar acumulación por resize.
                rounds.forEach(r => {
                    r.querySelectorAll('.bracket-match').forEach(m => {
                        m.style.transform = 'none';
                    });
                });

                for (let i = 1; i < rounds.length; i++) {
                    const prevMatches = rounds[i - 1].querySelectorAll('.bracket-match');
                    const currMatches = rounds[i].querySelectorAll('.bracket-match');

                    const prevN = prevMatches.length;
                    const currN = currMatches.length;
                    if (!prevN || !currN) continue;

                    const getSeed = (teamEl) => {
                        if (!teamEl) return null;
                        const sEl = teamEl.querySelector('.bracket-team-seed');
                        if (!sEl) return null;
                        const n = parseInt(String(sEl.textContent || '').trim(), 10);
                        return Number.isFinite(n) ? n : null;
                    };

                    const centerOf = (el) => {
                        const r = el.getBoundingClientRect();
                        return r.top + r.height / 2;
                    };

                    // Orden vertical real (por top) para no depender del ORDER BY / orden en el DOM.
                    const prevMatchesArr = Array.from(prevMatches);
                    const currMatchesArr = Array.from(currMatches);
                    const sortedPrev = prevMatchesArr.slice().sort((a, b) => centerOf(a) - centerOf(b));
                    const sortedCurr = currMatchesArr.slice().sort((a, b) => centerOf(a) - centerOf(b));

                    // Mapa seed => partido fuente (ronda anterior).
                    // Esto es robusto incluso si en la fecha 1 no se marcó correctamente la clase `.winner`.
                    const seedToPrevAny = new Map();
                    prevMatchesArr.forEach(pm => {
                        const teams = pm.querySelectorAll('.bracket-team');
                        const localSeed = getSeed(teams[0]);
                        const visitSeed = getSeed(teams[1]);
                        if (localSeed != null && !seedToPrevAny.has(localSeed)) seedToPrevAny.set(localSeed, pm);
                        if (visitSeed != null && !seedToPrevAny.has(visitSeed)) seedToPrevAny.set(visitSeed, pm);
                    });

                    for (let j = 0; j < sortedCurr.length; j++) {
                        const m = sortedCurr[j];
                        let targetCenter = null;

                        const teams = m.querySelectorAll('.bracket-team');
                        const currLocalSeed = getSeed(teams[0]);
                        const currVisitSeed = getSeed(teams[1]);

                        const prevA = (currLocalSeed != null) ? seedToPrevAny.get(currLocalSeed) || null : null;
                        const prevB = (currVisitSeed != null) ? seedToPrevAny.get(currVisitSeed) || null : null;

                        if (prevA && prevB && prevA !== prevB) {
                            targetCenter = (centerOf(prevA) + centerOf(prevB)) / 2;
                        } else if (prevA) {
                            targetCenter = centerOf(prevA);
                        } else if (prevB) {
                            targetCenter = centerOf(prevB);
                        }

                        if (targetCenter == null) continue;

                        const cM = centerOf(m);
                        const delta = targetCenter - cM;
                        const safeDelta = clamp(delta, -2000, 2000);
                        if (Math.abs(safeDelta) > 0.5) {
                            m.style.transform = 'translateY(' + safeDelta + 'px)';
                        }
                    }
                }

                // Dibujar "bracket finito" (conectores) entre pares 1-2, 3-4, etc.
                // Con SVG medimos posiciones reales, evitando desalineaciones.
                drawBracketPairConnectors(Array.from(rounds));
            }

            window.addEventListener('resize', function () {
                if (debounceT) clearTimeout(debounceT);
                debounceT = setTimeout(alignBracketRounds, 120);
            });

            const scheduleAlign = () => {
                if (debounceT) clearTimeout(debounceT);
                debounceT = setTimeout(alignBracketRounds, 120);
            };

            // Re-alinear cuando el servidor agregue/regenere partidos
            // (por ejemplo al cargar resultados y que aparezca la siguiente ronda).
            const wrapper = document.querySelector('.bracket-wrapper');
            if (wrapper && window.MutationObserver) {
                const obs = new MutationObserver(function () {
                    scheduleAlign();
                });
                obs.observe(wrapper, { childList: true, subtree: true });
            }

            window.addEventListener('load', scheduleAlign);
            document.addEventListener('DOMContentLoaded', scheduleAlign);
        })();
    </script>
</body>
</html>

