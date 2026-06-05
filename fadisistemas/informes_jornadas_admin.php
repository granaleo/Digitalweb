<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';

// Solo admin o usuarios con permiso de informes / informes_delegados (no delegados)
requireAuth();
if (esDelegado() || (!esAdmin() && !tienePermiso('informes') && !tienePermiso('informes_delegados'))) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

$tabla_informes_arbitro = false;
$r_tab_arb = @$db->query("SHOW TABLES LIKE 'informes_jornadas_arbitro'");
if ($r_tab_arb && $r_tab_arb->num_rows > 0) {
    $tabla_informes_arbitro = true;
}
$col_tiene_informe_planilla = false;
$r_col_tiene_inf = @$db->query("SHOW COLUMNS FROM planilla_partido LIKE 'tiene_informe'");
if ($r_col_tiene_inf && $r_col_tiene_inf->num_rows > 0) {
    $col_tiene_informe_planilla = true;
}

// Torneos (activo primero)
$torneos = [];
$rt = $db->query("SELECT * FROM torneos ORDER BY activo DESC, `año` DESC, id DESC");
if ($rt) while ($t = $rt->fetch_assoc()) $torneos[] = $t;

$torneo_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($torneo_id > 0 && !empty($torneos)) {
    $torneo_ok = false;
    foreach ($torneos as $t) {
        if ((int) $t['id'] === $torneo_id) {
            $torneo_ok = true;
            break;
        }
    }
    if (!$torneo_ok) {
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

// Zonas del torneo
$zonas = [];
if ($torneo_id) {
    $rz = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
    if ($rz) while ($z = $rz->fetch_assoc()) $zonas[] = $z;
}

$zona_id = isset($_GET['zona_id']) && $_GET['zona_id'] !== '' ? $_GET['zona_id'] : 'todas'; // 'todas' o id
$numero_fecha = isset($_GET['numero_fecha']) ? (int)$_GET['numero_fecha'] : 0;
$club_id_filtro = isset($_GET['club_id']) ? (int)$_GET['club_id'] : 0;
$ver_informes = isset($_GET['ver']) ? (string) $_GET['ver'] : 'todos';
if (!in_array($ver_informes, ['todos', 'delegados', 'arbitros'], true)) {
    $ver_informes = 'todos';
}
if ($ver_informes === 'arbitros' && !$tabla_informes_arbitro) {
    $ver_informes = 'todos';
}

// Clubs que tienen informes en este torneo (para filtro)
$clubes = [];
if ($torneo_id) {
    $rc = $db->query("
        SELECT DISTINCT c.id, c.nombre
        FROM informes_jornadas ij
        INNER JOIN clubes c ON ij.club_id_informante = c.id
        WHERE ij.torneo_id = $torneo_id
        ORDER BY c.nombre
    ");
    if ($rc) while ($c = $rc->fetch_assoc()) $clubes[] = $c;
}

// Números de fecha disponibles
$fechas = [];
if ($torneo_id) {
    $where_z = ($zona_id === 'todas')
        ? ''
        : 'AND ij.zona_id = ' . (int)$zona_id;
    $where_z_pp = ($zona_id === 'todas')
        ? ''
        : 'AND p.zona_id = ' . (int)$zona_id;
    if ($tabla_informes_arbitro) {
        $where_z_ia = ($zona_id === 'todas')
            ? ''
            : 'AND ia.zona_id = ' . (int)$zona_id;
        if ($col_tiene_informe_planilla) {
            $rf = $db->query("
                SELECT DISTINCT n FROM (
                    SELECT ij.numero_fecha AS n FROM informes_jornadas ij
                    WHERE ij.torneo_id = $torneo_id $where_z
                    UNION
                    SELECT ia.numero_fecha AS n FROM informes_jornadas_arbitro ia
                    WHERE ia.torneo_id = $torneo_id $where_z_ia
                    UNION
                    SELECT ff.numero_fecha AS n
                    FROM planilla_partido pp
                    INNER JOIN partidos p ON p.id = pp.partido_id AND p.torneo_id = pp.torneo_id
                    INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id AND ff.torneo_id = p.torneo_id
                    WHERE pp.torneo_id = $torneo_id
                      AND pp.tiene_informe = 1
                      $where_z_pp
                ) u
                ORDER BY n ASC
            ");
        } else {
            $rf = $db->query("
                SELECT DISTINCT n FROM (
                    SELECT ij.numero_fecha AS n FROM informes_jornadas ij
                    WHERE ij.torneo_id = $torneo_id $where_z
                    UNION
                    SELECT ia.numero_fecha AS n FROM informes_jornadas_arbitro ia
                    WHERE ia.torneo_id = $torneo_id $where_z_ia
                ) u
                ORDER BY n ASC
            ");
        }
    } else {
        if ($col_tiene_informe_planilla) {
            $rf = $db->query("
                SELECT DISTINCT n FROM (
                    SELECT ij.numero_fecha AS n
                    FROM informes_jornadas ij
                    WHERE ij.torneo_id = $torneo_id
                    $where_z
                    UNION
                    SELECT ff.numero_fecha AS n
                    FROM planilla_partido pp
                    INNER JOIN partidos p ON p.id = pp.partido_id AND p.torneo_id = pp.torneo_id
                    INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id AND ff.torneo_id = p.torneo_id
                    WHERE pp.torneo_id = $torneo_id
                      AND pp.tiene_informe = 1
                      $where_z_pp
                ) u
                ORDER BY n ASC
            ");
        } else {
            $rf = $db->query("
                SELECT DISTINCT ij.numero_fecha AS n
                FROM informes_jornadas ij
                WHERE ij.torneo_id = $torneo_id
                $where_z
                ORDER BY ij.numero_fecha ASC
            ");
        }
    }
    if ($rf) {
        while ($f = $rf->fetch_assoc()) {
            $fechas[] = (int) $f['n'];
        }
    }
}

if (!empty($fechas)) {
    sort($fechas, SORT_NUMERIC);
}

$numero_fecha_en_query = isset($_GET['numero_fecha']);
if ($numero_fecha_en_query && $numero_fecha > 0 && !in_array($numero_fecha, $fechas, true)) {
    $numero_fecha = 0;
}
// Solo predeterminar si NO vino el filtro en query.
// Si vino numero_fecha=0, el usuario eligió "Todas" y se respeta.
if (!$numero_fecha_en_query) {
    // Predeterminar siempre la última fecha disponible para el filtro actual.
    $numero_fecha = !empty($fechas) ? (int) end($fechas) : 0;
}

// Consultar informes (delegados + árbitros)
$informes = [];
if ($torneo_id) {
    if ($ver_informes !== 'arbitros') {
        $conds = ["ij.torneo_id = $torneo_id"];
        if ($zona_id !== 'todas') {
            $conds[] = 'ij.zona_id = ' . (int)$zona_id;
        }
        if ($numero_fecha > 0) {
            $conds[] = 'ij.numero_fecha = ' . $numero_fecha;
        }
        if ($club_id_filtro > 0) {
            $conds[] = 'ij.club_id_informante = ' . $club_id_filtro;
        }
        $where = 'WHERE ' . implode(' AND ', $conds);

        $sql = "
            SELECT
                ij.*,
                t.nombre AS torneo_nombre, t.año,
                z.nombre AS zona_nombre,
                cl_inf.nombre AS club_informante_nombre,
                cl_local.nombre AS local_nombre,
                cl_visit.nombre AS visitante_nombre,
                'delegado' AS origen_informe
            FROM informes_jornadas ij
            INNER JOIN torneos t ON ij.torneo_id = t.id
            INNER JOIN zonas_torneo z ON ij.zona_id = z.id
            INNER JOIN equipos_torneo el ON ij.equipo_local_id = el.id
            INNER JOIN clubes cl_local ON el.club_id = cl_local.id
            INNER JOIN equipos_torneo ev ON ij.equipo_visitante_id = ev.id
            INNER JOIN clubes cl_visit ON ev.club_id = cl_visit.id
            INNER JOIN clubes cl_inf ON ij.club_id_informante = cl_inf.id
            $where
            ORDER BY (z.nombre + 0) ASC, ij.numero_fecha ASC, cl_local.nombre ASC, cl_visit.nombre ASC, ij.id ASC
        ";
        $ri = $db->query($sql);
        if ($ri) {
            while ($row = $ri->fetch_assoc()) {
                $informes[] = $row;
            }
        }
    }

    if ($ver_informes !== 'delegados' && $tabla_informes_arbitro) {
        $conds_a = ["ia.torneo_id = $torneo_id"];
        if ($zona_id !== 'todas') {
            $conds_a[] = 'ia.zona_id = ' . (int)$zona_id;
        }
        if ($numero_fecha > 0) {
            $conds_a[] = 'ia.numero_fecha = ' . $numero_fecha;
        }
        $where_a = 'WHERE ' . implode(' AND ', $conds_a);

        $sql_a = "
            SELECT
                ia.*,
                t.nombre AS torneo_nombre, t.año,
                z.nombre AS zona_nombre,
                cl_local.nombre AS local_nombre,
                cl_visit.nombre AS visitante_nombre,
                TRIM(CONCAT(IFNULL(per.apellido, ''), ' ', IFNULL(per.nombre, ''))) AS arbitro_nombre,
                'arbitro' AS origen_informe
            FROM informes_jornadas_arbitro ia
            INNER JOIN torneos t ON ia.torneo_id = t.id
            INNER JOIN zonas_torneo z ON ia.zona_id = z.id
            INNER JOIN equipos_torneo el ON ia.equipo_local_id = el.id
            INNER JOIN clubes cl_local ON el.club_id = cl_local.id
            INNER JOIN equipos_torneo ev ON ia.equipo_visitante_id = ev.id
            INNER JOIN clubes cl_visit ON ev.club_id = cl_visit.id
            LEFT JOIN personas per ON per.id = ia.arbitro_persona_id
            $where_a
            ORDER BY (z.nombre + 0) ASC, ia.numero_fecha ASC, cl_local.nombre ASC, cl_visit.nombre ASC, ia.id ASC
        ";
        $ria = $db->query($sql_a);
        if ($ria) {
            while ($row = $ria->fetch_assoc()) {
                $nom = trim((string) ($row['arbitro_nombre'] ?? ''));
                $row['club_informante_nombre'] = $nom !== '' ? $nom : ('Persona #' . (int) ($row['arbitro_persona_id'] ?? 0));
                $informes[] = $row;
            }
        }
    }

    if ($ver_informes === 'todos' && count($informes) > 1) {
        usort($informes, static function (array $a, array $b): int {
            $c = strcmp((string) ($a['zona_nombre'] ?? ''), (string) ($b['zona_nombre'] ?? ''));
            if ($c !== 0) {
                return $c;
            }
            $nf = ((int) ($a['numero_fecha'] ?? 0)) <=> ((int) ($b['numero_fecha'] ?? 0));
            if ($nf !== 0) {
                return $nf;
            }
            $c = strcmp((string) ($a['local_nombre'] ?? ''), (string) ($b['local_nombre'] ?? ''));
            if ($c !== 0) {
                return $c;
            }
            $c = strcmp((string) ($a['visitante_nombre'] ?? ''), (string) ($b['visitante_nombre'] ?? ''));
            if ($c !== 0) {
                return $c;
            }
            $oa = (string) ($a['origen_informe'] ?? '');
            $ob = (string) ($b['origen_informe'] ?? '');
            if ($oa !== $ob) {
                return $oa === 'delegado' ? -1 : 1;
            }

            return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
        });
    }

    // Agregar pendientes por tilde "lleva informe" en planillas, aunque no exista informe cargado todavía.
    if ($col_tiene_informe_planilla && $ver_informes !== 'arbitros') {
        $conds_pp = ["pp.torneo_id = $torneo_id", "pp.tiene_informe = 1"];
        if ($zona_id !== 'todas') {
            $conds_pp[] = 'p.zona_id = ' . (int)$zona_id;
        }
        if ($numero_fecha > 0) {
            $conds_pp[] = 'ff.numero_fecha = ' . (int)$numero_fecha;
        }
        if ($club_id_filtro > 0) {
            $conds_pp[] = '(' . (int)$club_id_filtro . ' IN (el.club_id, ev.club_id))';
        }
        $where_pp = 'WHERE ' . implode(' AND ', $conds_pp);
        $sql_pp = "
            SELECT
                p.zona_id,
                ff.numero_fecha,
                ff.fecha_partido,
                p.equipo_local_id,
                p.equipo_visitante_id,
                z.nombre AS zona_nombre,
                cl_local.id AS local_club_id,
                cl_local.nombre AS local_nombre,
                cl_visit.id AS visitante_club_id,
                cl_visit.nombre AS visitante_nombre
            FROM planilla_partido pp
            INNER JOIN partidos p ON p.id = pp.partido_id AND p.torneo_id = pp.torneo_id
            INNER JOIN fechas_fixture ff ON ff.id = p.fecha_fixture_id AND ff.torneo_id = p.torneo_id
            INNER JOIN zonas_torneo z ON z.id = p.zona_id
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN clubes cl_local ON el.club_id = cl_local.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            INNER JOIN clubes cl_visit ON ev.club_id = cl_visit.id
            $where_pp
            GROUP BY p.zona_id, ff.numero_fecha, ff.fecha_partido, p.equipo_local_id, p.equipo_visitante_id,
                     z.nombre, cl_local.id, cl_local.nombre, cl_visit.id, cl_visit.nombre
            ORDER BY (z.nombre + 0) ASC, ff.numero_fecha ASC, cl_local.nombre ASC, cl_visit.nombre ASC
        ";
        $rp = $db->query($sql_pp);
        if ($rp) {
            $existentes = [];
            foreach ($informes as $inf) {
                if (($inf['origen_informe'] ?? '') !== 'delegado') continue;
                $k_exist = (int)($inf['zona_id'] ?? 0) . '|'
                    . (int)($inf['numero_fecha'] ?? 0) . '|'
                    . (int)($inf['equipo_local_id'] ?? 0) . '|'
                    . (int)($inf['equipo_visitante_id'] ?? 0) . '|'
                    . (int)($inf['club_id_informante'] ?? 0);
                $existentes[$k_exist] = true;
            }
            $next_fake_id = -1;
            while ($pp = $rp->fetch_assoc()) {
                $informantes = [
                    ['club_id' => (int)$pp['local_club_id'], 'club_nombre' => (string)$pp['local_nombre']],
                    ['club_id' => (int)$pp['visitante_club_id'], 'club_nombre' => (string)$pp['visitante_nombre']],
                ];
                foreach ($informantes as $inf_club) {
                    if ($club_id_filtro > 0 && (int)$inf_club['club_id'] !== $club_id_filtro) {
                        continue;
                    }
                    $k = (int)$pp['zona_id'] . '|'
                        . (int)$pp['numero_fecha'] . '|'
                        . (int)$pp['equipo_local_id'] . '|'
                        . (int)$pp['equipo_visitante_id'] . '|'
                        . (int)$inf_club['club_id'];
                    if (isset($existentes[$k])) {
                        continue;
                    }
                    $informes[] = [
                        'id' => $next_fake_id--,
                        'torneo_id' => (int)$torneo_id,
                        'zona_id' => (int)$pp['zona_id'],
                        'numero_fecha' => (int)$pp['numero_fecha'],
                        'fecha_juego' => $pp['fecha_partido'],
                        'equipo_local_id' => (int)$pp['equipo_local_id'],
                        'equipo_visitante_id' => (int)$pp['equipo_visitante_id'],
                        'local_nombre' => (string)$pp['local_nombre'],
                        'visitante_nombre' => (string)$pp['visitante_nombre'],
                        'zona_nombre' => (string)$pp['zona_nombre'],
                        'club_id_informante' => (int)$inf_club['club_id'],
                        'club_informante_nombre' => (string)$inf_club['club_nombre'],
                        'origen_informe' => 'delegado',
                        'informe_resumen' => '',
                        'expulsados_jugadores' => '',
                        'expulsados_publico' => '',
                        'expulsados_delegados' => '',
                        'expulsados_representantes' => '',
                        'pendiente_planilla' => 1,
                    ];
                    $existentes[$k] = true;
                }
            }
        }
        if (count($informes) > 1) {
            usort($informes, static function (array $a, array $b): int {
                $c = strcmp((string) ($a['zona_nombre'] ?? ''), (string) ($b['zona_nombre'] ?? ''));
                if ($c !== 0) return $c;
                $nf = ((int) ($a['numero_fecha'] ?? 0)) <=> ((int) ($b['numero_fecha'] ?? 0));
                if ($nf !== 0) return $nf;
                $c = strcmp((string) ($a['local_nombre'] ?? ''), (string) ($b['local_nombre'] ?? ''));
                if ($c !== 0) return $c;
                $c = strcmp((string) ($a['visitante_nombre'] ?? ''), (string) ($b['visitante_nombre'] ?? ''));
                if ($c !== 0) return $c;
                $oa = (string) ($a['origen_informe'] ?? '');
                $ob = (string) ($b['origen_informe'] ?? '');
                if ($oa !== $ob) return $oa === 'delegado' ? -1 : 1;
                return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
            });
        }
    }
}

// Agrupar por cruce (misma zona, nº fecha, mismo par de equipos) para bloques visuales
$grupos_informes_orden = [];
$grupos_informes_map = [];
foreach ($informes as $inf) {
    $k = (int) ($inf['zona_id'] ?? 0) . '|' . (int) ($inf['numero_fecha'] ?? 0) . '|' . (int) ($inf['equipo_local_id'] ?? 0) . '|' . (int) ($inf['equipo_visitante_id'] ?? 0);
    if (!isset($grupos_informes_map[$k])) {
        $grupos_informes_map[$k] = [];
        $grupos_informes_orden[] = $k;
    }
    $grupos_informes_map[$k][] = $inf;
}

// Conteo de informes de árbitro por cruce (independiente del filtro "Mostrar"),
// para incluir árbitro en los badges de Cargados/Pendientes del encabezado.
$conteo_arbitros_por_cruce = [];
if ($torneo_id && $tabla_informes_arbitro) {
    $conds_ca = ["ia.torneo_id = $torneo_id"];
    if ($zona_id !== 'todas') {
        $conds_ca[] = 'ia.zona_id = ' . (int)$zona_id;
    }
    if ($numero_fecha > 0) {
        $conds_ca[] = 'ia.numero_fecha = ' . (int)$numero_fecha;
    }
    $where_ca = 'WHERE ' . implode(' AND ', $conds_ca);
    $r_ca = $db->query("
        SELECT ia.zona_id, ia.numero_fecha, ia.equipo_local_id, ia.equipo_visitante_id, COUNT(*) AS c
        FROM informes_jornadas_arbitro ia
        $where_ca
        GROUP BY ia.zona_id, ia.numero_fecha, ia.equipo_local_id, ia.equipo_visitante_id
    ");
    if ($r_ca) {
        while ($row_ca = $r_ca->fetch_assoc()) {
            $k_ca = (int)$row_ca['zona_id'] . '|' . (int)$row_ca['numero_fecha'] . '|' . (int)$row_ca['equipo_local_id'] . '|' . (int)$row_ca['equipo_visitante_id'];
            $conteo_arbitros_por_cruce[$k_ca] = (int)$row_ca['c'];
        }
    }
}

// Conteo de informes de delegados/representantes por cruce (independiente del filtro "Mostrar")
$conteo_delegados_por_cruce = [];
if ($torneo_id) {
    $conds_cd = ["ij.torneo_id = $torneo_id"];
    if ($zona_id !== 'todas') {
        $conds_cd[] = 'ij.zona_id = ' . (int)$zona_id;
    }
    if ($numero_fecha > 0) {
        $conds_cd[] = 'ij.numero_fecha = ' . (int)$numero_fecha;
    }
    if ($club_id_filtro > 0) {
        $conds_cd[] = 'ij.club_id_informante = ' . (int)$club_id_filtro;
    }
    $where_cd = 'WHERE ' . implode(' AND ', $conds_cd);
    $r_cd = $db->query("
        SELECT ij.zona_id, ij.numero_fecha, ij.equipo_local_id, ij.equipo_visitante_id,
               COUNT(DISTINCT ij.club_id_informante) AS c
        FROM informes_jornadas ij
        $where_cd
        GROUP BY ij.zona_id, ij.numero_fecha, ij.equipo_local_id, ij.equipo_visitante_id
    ");
    if ($r_cd) {
        while ($row_cd = $r_cd->fetch_assoc()) {
            $k_cd = (int)$row_cd['zona_id'] . '|' . (int)$row_cd['numero_fecha'] . '|' . (int)$row_cd['equipo_local_id'] . '|' . (int)$row_cd['equipo_visitante_id'];
            $conteo_delegados_por_cruce[$k_cd] = min(2, (int)$row_cd['c']);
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
    <title>Informes de jornadas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .informe-detail-row td {
            background: linear-gradient(to bottom, #f8f9fa 0%, #fff 100%);
            border-top: 1px solid #dee2e6;
            border-bottom: 1px solid #dee2e6;
            padding: 0.5rem 0.75rem;
            vertical-align: top;
            font-size: 0.875rem;
        }
        .informe-detail-content {
            width: 100%;
            max-width: 100%;
            display: grid;
            gap: 0.35rem 0;
            word-wrap: break-word;
        }
        .informe-detail-content .campo {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: 0 0.5rem;
            align-items: start;
            line-height: 1.25;
            padding-top: 0.35rem;
            border-top: 1px solid #dee2e6;
        }
        .informe-detail-content .campo:first-child {
            padding-top: 0;
            border-top: none;
        }
        .informe-detail-content .campo .etiqueta {
            min-width: 10ch;
            color: #1e3a5f;
            font-weight: 700;
            font-size: 0.8rem;
            background: #e8eef5;
            padding: 0.2rem 0.45rem;
            border-radius: 4px;
        }
        .informe-detail-content .campo .texto {
            margin: 0;
            white-space: pre-wrap;
            word-break: break-word;
            line-height: 1.15;
        }
        .informe-detail-row { display: none; }
        .informe-detail-row.open { display: table-row; }
        .informe-detail-row:hover td {
            background: linear-gradient(to bottom, #f8f9fa 0%, #fff 100%) !important;
        }
        /* Bloques por partido / cruce */
        .table-informes-jornada {
            border-collapse: separate;
            border-spacing: 0;
        }
        .informe-cruce-bloque + .informe-cruce-bloque .informe-cruce-barra td {
            border-top: 12px solid #fff;
            box-shadow: 0 -1px 0 #dee2e6;
        }
        .informe-cruce-barra td {
            background: linear-gradient(90deg, #1e3a5f 0%, #2d4a6f 100%);
            color: #fff;
            padding: 0.4rem 0.75rem;
            vertical-align: middle;
            border-bottom: 2px solid rgba(255,255,255,0.25);
        }
        .informe-cruce-barra__titulo {
            font-weight: 700;
            font-size: 0.82rem;
            letter-spacing: 0.02em;
        }
        .informe-cruce-barra__meta {
            font-weight: 400;
            opacity: 0.92;
            font-size: 0.78rem;
        }
        .informe-cruce-bloque tr:not(.informe-cruce-barra):not(.informe-detail-row) td {
            background-color: #f8fafc;
        }
        .informe-cruce-bloque--partes-completas tr:not(.informe-cruce-barra):not(.informe-detail-row) td {
            background-color: #f4fbf7;
        }
        .informe-cruce-bloque--partes-completas .informe-cruce-barra td {
            background: linear-gradient(90deg, #14532d 0%, #166534 45%, #1e3a5f 100%);
        }
        .informe-cruce-bloque .informe-detail-row td {
            background: #fff !important;
        }
        @media (max-width: 576px) {
            .informe-detail-content .campo { grid-template-columns: 1fr; gap: 0.15rem 0; }
            .informe-detail-content .campo .etiqueta { min-width: auto; }
        }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-3">Informes de jornadas</h1>
        <p class="text-muted mb-3">Listado de informes cargados por delegados/representantes y por árbitros designados. Cada <strong>partido</strong> (cruce) aparece en un bloque con barra de título: allí se ve cuántos informes hay por parte y si ya informaron delegación y árbitro.</p>

        <form method="get" class="row g-3 mb-4">
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">Torneo</label>
                <select name="torneo_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($torneos as $t): ?>
                    <option value="<?php echo (int)$t['id']; ?>" <?php echo (int)$t['id'] === (int)$torneo_id ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">División</label>
                <select name="zona_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="todas" <?php echo $zona_id === 'todas' ? 'selected' : ''; ?>>Todas</option>
                    <?php foreach ($zonas as $z): ?>
                    <option value="<?php echo (int)$z['id']; ?>" <?php echo (string)$zona_id === (string)$z['id'] ? 'selected' : ''; ?>>
                        Div. <?php echo htmlspecialchars($z['nombre']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-2">
                <label class="form-label small">Fecha</label>
                <select name="numero_fecha" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0"<?php echo $numero_fecha === 0 ? ' selected' : ''; ?>>Todas</option>
                    <?php foreach ($fechas as $f): ?>
                    <option value="<?php echo (int)$f; ?>" <?php echo (int)$f === (int)$numero_fecha ? 'selected' : ''; ?>>
                        Fecha <?php echo (int)$f; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">Mostrar</label>
                <select name="ver" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="todos" <?php echo $ver_informes === 'todos' ? 'selected' : ''; ?>>Todos los informes</option>
                    <option value="delegados" <?php echo $ver_informes === 'delegados' ? 'selected' : ''; ?>>Solo deleg./repres.</option>
                    <option value="arbitros" <?php echo $ver_informes === 'arbitros' ? 'selected' : ''; ?> <?php echo !$tabla_informes_arbitro ? 'disabled' : ''; ?>>Solo árbitros</option>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">Club informante</label>
                <select name="club_id" class="form-select form-select-sm" onchange="this.form.submit()" <?php echo $ver_informes === 'arbitros' ? 'disabled' : ''; ?>>
                    <option value="0">Todos</option>
                    <?php foreach ($clubes as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === (int)$club_id_filtro ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c['nombre']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($ver_informes === 'arbitros'): ?>
                <input type="hidden" name="club_id" value="<?php echo (int)$club_id_filtro; ?>">
                <?php endif; ?>
                <p class="small text-muted mb-0 mt-1">El filtro por club solo aplica a informes de delegados/representantes.</p>
            </div>
        </form>

        <?php if (empty($informes)): ?>
            <div class="alert alert-info">No hay informes para los filtros seleccionados.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle table-informes-jornada">
                <thead class="table-light">
                    <tr>
                        <th>Div</th>
                        <th>Fecha</th>
                        <th>Fecha juego</th>
                        <th>Local</th>
                        <th>Visitante</th>
                        <th>Tipo</th>
                        <th>Informante</th>
                        <th>Resumen</th>
                    </tr>
                </thead>
                    <?php foreach ($grupos_informes_orden as $gk):
                        $filas_grupo = $grupos_informes_map[$gk];
                        $cab = $filas_grupo[0];
                        $n_inf_del = isset($conteo_delegados_por_cruce[$gk]) ? (int)$conteo_delegados_por_cruce[$gk] : 0;
                        $n_inf_arb = ($tabla_informes_arbitro && isset($conteo_arbitros_por_cruce[$gk])) ? 1 : 0;
                        $n_cargados_total = min(3, $n_inf_del + $n_inf_arb);
                        $n_pend_total = max(0, 3 - $n_cargados_total);
                        $partes_completas = ($n_inf_del > 0 && $n_inf_arb > 0);
                        $cab_tiene_dia = !empty($cab['fecha_juego']);
                        $fj_cab_txt = $cab_tiene_dia ? date('d/m/Y', strtotime($cab['fecha_juego'])) : '';
                    ?>
                <tbody class="informe-cruce-bloque<?php echo $partes_completas ? ' informe-cruce-bloque--partes-completas' : ''; ?>">
                    <tr class="informe-cruce-barra">
                        <td colspan="8">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="informe-cruce-barra__titulo">
                                    <?php echo htmlspecialchars($cab['zona_nombre']); ?>
                                    · Fecha <?php echo (int) $cab['numero_fecha']; ?>
                                    <?php if ($cab_tiene_dia): ?>
                                    · Día <?php echo htmlspecialchars($fj_cab_txt); ?>
                                    <?php endif; ?>
                                    · <strong><?php echo htmlspecialchars($cab['local_nombre']); ?></strong>
                                    <span class="informe-cruce-barra__meta">vs</span>
                                    <strong><?php echo htmlspecialchars($cab['visitante_nombre']); ?></strong>
                                </span>
                                <span class="ms-md-auto d-flex flex-wrap align-items-center gap-1">
                                    <?php if ($n_cargados_total > 0): ?>
                                    <span class="badge rounded-pill bg-success bg-opacity-75">Cargados (<?php echo (int) $n_cargados_total; ?>)</span>
                                    <?php endif; ?>
                                    <?php if ($n_pend_total > 0): ?>
                                    <span class="badge rounded-pill bg-warning text-dark">Pendientes (<?php echo (int) $n_pend_total; ?>)</span>
                                    <?php endif; ?>
                                    <?php if ($partes_completas): ?>
                                    <span class="badge rounded-pill bg-light text-success border border-success">Partes informaron</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </td>
                    </tr>
                    <?php foreach ($filas_grupo as $inf):
                        $fj = !empty($inf['fecha_juego']) ? date('d/m/Y', strtotime($inf['fecha_juego'])) : '';
                        $es_inf_arb = (($inf['origen_informe'] ?? '') === 'arbitro');
                        $es_pendiente_planilla = !empty($inf['pendiente_planilla']);
                        $id_det = 'det-' . ($es_inf_arb ? 'a' : 'd') . '-' . (int) $inf['id'];
                        $tiene_contenido = !empty($inf['informe_resumen']) || !empty($inf['expulsados_jugadores']) || !empty($inf['expulsados_publico']) || !empty($inf['expulsados_delegados']) || !empty($inf['expulsados_representantes']);
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($inf['zona_nombre']); ?></td>
                        <td>F <?php echo (int) $inf['numero_fecha']; ?></td>
                        <td><?php echo $fj; ?></td>
                        <td><?php echo htmlspecialchars($inf['local_nombre']); ?></td>
                        <td><?php echo htmlspecialchars($inf['visitante_nombre']); ?></td>
                        <td>
                            <?php if ($es_inf_arb): ?>
                            <span class="badge bg-dark">Árbitro</span>
                            <?php elseif ($es_pendiente_planilla): ?>
                            <span class="badge bg-warning text-dark">Deleg./Rep. pendiente</span>
                            <?php else: ?>
                            <span class="badge bg-success">Deleg./Rep.</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($inf['club_informante_nombre'] ?? ''); ?></td>
                        <td>
                            <?php if ($tiene_contenido): ?>
                                <button type="button" class="btn btn-link btn-sm p-0 text-muted informe-ver-btn" data-target="<?php echo htmlspecialchars($id_det, ENT_QUOTES, 'UTF-8'); ?>" aria-expanded="false">Ver</button>
                            <?php elseif ($es_pendiente_planilla): ?>
                                <span class="text-warning small">Pendiente por tilde en planilla</span>
                            <?php else: ?>
                                <span class="text-muted small">Sin resumen</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($tiene_contenido): ?>
                    <tr class="informe-detail-row" id="<?php echo htmlspecialchars($id_det, ENT_QUOTES, 'UTF-8'); ?>">
                        <td colspan="8">
                            <div class="informe-detail-content">
                                <?php if (!empty($inf['informe_resumen'])): ?>
                                    <div class="campo">
                                        <span class="etiqueta">Resumen:</span>
                                        <span class="texto"><?php echo nl2br(htmlspecialchars($inf['informe_resumen'])); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($inf['expulsados_jugadores'])): ?>
                                    <div class="campo">
                                        <span class="etiqueta">Jugadores exp.:</span>
                                        <span class="texto"><?php echo nl2br(htmlspecialchars($inf['expulsados_jugadores'])); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($inf['expulsados_publico'])): ?>
                                    <div class="campo">
                                        <span class="etiqueta">Público exp.:</span>
                                        <span class="texto"><?php echo nl2br(htmlspecialchars($inf['expulsados_publico'])); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($inf['expulsados_delegados'])): ?>
                                    <div class="campo">
                                        <span class="etiqueta">Delegados exp.:</span>
                                        <span class="texto"><?php echo nl2br(htmlspecialchars($inf['expulsados_delegados'])); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($inf['expulsados_representantes'])): ?>
                                    <div class="campo">
                                        <span class="etiqueta">Repres. exp.:</span>
                                        <span class="texto"><?php echo nl2br(htmlspecialchars($inf['expulsados_representantes'])); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
                    <?php endforeach; ?>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.informe-ver-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var id = this.getAttribute('data-target');
                var row = id ? document.getElementById(id) : null;
                if (!row) return;
                var isOpen = row.classList.contains('open');
                if (isOpen) {
                    row.classList.remove('open');
                    this.textContent = 'Ver';
                    this.setAttribute('aria-expanded', 'false');
                } else {
                    row.classList.add('open');
                    this.textContent = 'Ocultar';
                    this.setAttribute('aria-expanded', 'true');
                }
            });
        });
    </script>
</body>
</html>

