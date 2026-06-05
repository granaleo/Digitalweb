<?php
/**
 * Listado de planillas guardadas (planilla_partido).
 * Permite ver y abrir cualquier planilla guardada.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TorneosHelper.php';
require_once __DIR__ . '/includes/auth.php';

requireAuth();
if (!esAdmin() && !tienePermiso('planillas')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$es_delegado_o_repre = esDelegado();
$club_id_sesion = $es_delegado_o_repre ? (int)(getDelegadoClubId() ?? 0) : 0;

$torneos = [];
$r_torneos = $db->query("SELECT id, nombre, año FROM torneos ORDER BY año DESC, id DESC");
if ($r_torneos) {
    while ($row = $r_torneos->fetch_assoc()) {
        $torneos[] = $row;
    }
}

if (isset($_GET['torneo_id'])) {
    $torneo_filtro = (int) $_GET['torneo_id'];
} else {
    $tp_def = getTorneoPrincipal();
    $torneo_filtro = $tp_def ? (int) $tp_def['id'] : 0;
}
$torneo_filtro_valido = false;
if ($torneo_filtro > 0) {
    foreach ($torneos as $t) {
        if ((int) $t['id'] === $torneo_filtro) {
            $torneo_filtro_valido = true;
            break;
        }
    }
    if (!$torneo_filtro_valido) {
        $torneo_filtro = 0;
    }
}

$zona_filtro = isset($_GET['zona_id']) ? (int) $_GET['zona_id'] : 0;
$fecha_num_filtro = isset($_GET['fecha_num']) ? (int) $_GET['fecha_num'] : 0;
$partido_filtro = isset($_GET['partido_id']) ? (int) $_GET['partido_id'] : 0;

$zonas_opciones = [];
$fechas_opciones = [];
$partidos_opciones = [];

if ($torneo_filtro <= 0) {
    $zona_filtro = 0;
    $fecha_num_filtro = 0;
    $partido_filtro = 0;
} else {
    $rz = $db->query('SELECT id, nombre FROM zonas_torneo WHERE torneo_id = ' . (int) $torneo_filtro . ' ORDER BY nombre');
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas_opciones[] = $z;
        }
    }

    if ($partido_filtro > 0) {
        $where_club_chk = '';
        if ($es_delegado_o_repre && $club_id_sesion > 0) {
            $where_club_chk = ' AND (el.club_id = ' . $club_id_sesion . ' OR ev.club_id = ' . $club_id_sesion . ')';
        }
        $rp_chk = $db->query(
            'SELECT p.id, p.torneo_id, p.zona_id, ff.numero_fecha AS fecha_num FROM partidos p '
            . 'INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id '
            . 'INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id '
            . 'INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id '
            . 'WHERE p.id = ' . (int) $partido_filtro . $where_club_chk . ' LIMIT 1'
        );
        $prow = ($rp_chk && $rp_chk->num_rows) ? $rp_chk->fetch_assoc() : null;
        if (!$prow || (int) $prow['torneo_id'] !== $torneo_filtro) {
            $partido_filtro = 0;
        } elseif ($zona_filtro > 0 && (int) $prow['zona_id'] !== $zona_filtro) {
            $partido_filtro = 0;
        } elseif ($fecha_num_filtro > 0 && (int) $prow['fecha_num'] !== $fecha_num_filtro) {
            $partido_filtro = 0;
        } else {
            if ($zona_filtro === 0) {
                $zona_filtro = (int) $prow['zona_id'];
                $fecha_num_filtro = (int) $prow['fecha_num'];
            } elseif ($fecha_num_filtro === 0) {
                $fecha_num_filtro = (int) $prow['fecha_num'];
            }
        }
    }

    $zona_ok = false;
    foreach ($zonas_opciones as $z) {
        if ((int) $z['id'] === $zona_filtro) {
            $zona_ok = true;
            break;
        }
    }
    if (!$zona_ok) {
        $zona_filtro = 0;
        $fecha_num_filtro = 0;
        $partido_filtro = 0;
    }

    if ($zona_filtro > 0) {
        $where_club_fechas = '';
        if ($es_delegado_o_repre && $club_id_sesion > 0) {
            $where_club_fechas = ' AND EXISTS ('
                . 'SELECT 1 FROM partidos p '
                . 'INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id '
                . 'INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id '
                . 'WHERE p.fecha_fixture_id = fechas_fixture.id '
                . 'AND (el.club_id = ' . $club_id_sesion . ' OR ev.club_id = ' . $club_id_sesion . ')'
                . ')';
        }
        $rf = $db->query(
            'SELECT DISTINCT numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = ' . (int) $torneo_filtro
            . ' AND zona_id = ' . (int) $zona_filtro . $where_club_fechas . ' ORDER BY numero_fecha'
        );
        if ($rf) {
            while ($f = $rf->fetch_assoc()) {
                $fechas_opciones[] = $f;
            }
        }
        $fecha_ok = false;
        foreach ($fechas_opciones as $f) {
            if ((int) $f['numero_fecha'] === $fecha_num_filtro) {
                $fecha_ok = true;
                break;
            }
        }
        if (!$fecha_ok) {
            $fecha_num_filtro = 0;
            $partido_filtro = 0;
        }
    } else {
        $fecha_num_filtro = 0;
        $partido_filtro = 0;
    }

    if ($zona_filtro > 0 && $fecha_num_filtro > 0) {
        $where_club_partidos = '';
        if ($es_delegado_o_repre && $club_id_sesion > 0) {
            $where_club_partidos = ' AND (el.club_id = ' . $club_id_sesion . ' OR ev.club_id = ' . $club_id_sesion . ')';
        }
        $sql_part = '
            SELECT p.id, p.categoria_id, c.año_nacimiento, cl.nombre AS local_nom, cv.nombre AS visit_nom
            FROM partidos p
            INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND ff.torneo_id = p.torneo_id
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            INNER JOIN clubes cl ON el.club_id = cl.id
            INNER JOIN clubes cv ON ev.club_id = cv.id
            INNER JOIN categorias c ON p.categoria_id = c.id
            WHERE p.torneo_id = ' . (int) $torneo_filtro . '
              AND p.zona_id = ' . (int) $zona_filtro . '
              AND ff.numero_fecha = ' . (int) $fecha_num_filtro . '
              ' . $where_club_partidos . '
            ORDER BY c.año_nacimiento DESC, cl.nombre, cv.nombre, p.id
        ';
        $rpar = $db->query($sql_part);
        if ($rpar) {
            while ($pr = $rpar->fetch_assoc()) {
                $partidos_opciones[] = $pr;
            }
        }
        if ($partido_filtro > 0) {
            $p_ok = false;
            foreach ($partidos_opciones as $po) {
                if ((int) $po['id'] === $partido_filtro) {
                    $p_ok = true;
                    break;
                }
            }
            if (!$p_ok) {
                $partido_filtro = 0;
            }
        }
    }
}

$tablas_planilla_ok = false;
$r = $db->query("SHOW TABLES LIKE 'planilla_partido'");
if ($r && $r->num_rows > 0) {
    $r2 = $db->query("SHOW TABLES LIKE 'planilla_linea'");
    $tablas_planilla_ok = ($r2 && $r2->num_rows > 0);
}
$planilla_pp_tiene_partido_id = false;
if ($tablas_planilla_ok) {
    $rcp = @$db->query("SHOW COLUMNS FROM planilla_partido LIKE 'partido_id'");
    if ($rcp && $rcp->num_rows > 0) {
        $planilla_pp_tiene_partido_id = true;
    }
}

$planillas_guardadas = [];

if ($tablas_planilla_ok) {
    $where = [];
    if ($torneo_filtro > 0) {
        $where[] = 'pp.torneo_id = ' . (int) $torneo_filtro;
    }
    if ($zona_filtro > 0) {
        $where[] = 'p.zona_id = ' . (int) $zona_filtro;
    }
    if ($fecha_num_filtro > 0) {
        $where[] = 'ff.numero_fecha = ' . (int) $fecha_num_filtro;
    }
    if ($partido_filtro > 0) {
        $where[] = 'p.id = ' . (int) $partido_filtro;
    }
    if ($es_delegado_o_repre) {
        if ($club_id_sesion > 0) {
            $where[] = '(pp.club_local_id = ' . $club_id_sesion . ' OR pp.club_visitante_id = ' . $club_id_sesion . ')';
        } else {
            $where[] = '1 = 0';
        }
    }
    $where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $join_partidos_on = $planilla_pp_tiene_partido_id
        ? 'LEFT JOIN partidos p ON p.id = COALESCE(NULLIF(pp.partido_id, 0), pbest.partido_id)'
        : 'LEFT JOIN partidos p ON p.id = pbest.partido_id';
    $q_planillas = "
        SELECT pp.id AS planilla_id, pp.torneo_id, pp.categoria_id, pp.club_local_id, pp.club_visitante_id, pp.estado,
               t.nombre AS torneo_nombre, c.nombre AS categoria_nombre, c.año_nacimiento,
               cl.nombre AS club_local_nombre, cv.nombre AS club_visitante_nombre,
               p.id AS partido_id,
               p.zona_id,
               zt.nombre AS zona_nombre,
               ff.numero_fecha AS fecha_numero,
               ff.fecha_partido AS fecha_calendario
        FROM planilla_partido pp
        LEFT JOIN (
            SELECT MAX(p2.id) AS partido_id, p2.torneo_id, p2.categoria_id,
                   el2.club_id AS club_local_id, ev2.club_id AS club_visitante_id
            FROM partidos p2
            INNER JOIN equipos_torneo el2 ON p2.equipo_local_id = el2.id
            INNER JOIN equipos_torneo ev2 ON p2.equipo_visitante_id = ev2.id
            GROUP BY p2.torneo_id, p2.categoria_id, el2.club_id, ev2.club_id
        ) pbest ON pbest.torneo_id = pp.torneo_id AND pbest.categoria_id = pp.categoria_id
            AND pbest.club_local_id = pp.club_local_id AND pbest.club_visitante_id = pp.club_visitante_id
        $join_partidos_on
        LEFT JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
        LEFT JOIN zonas_torneo zt ON p.zona_id = zt.id
        LEFT JOIN torneos t ON pp.torneo_id = t.id
        LEFT JOIN categorias c ON pp.categoria_id = c.id
        LEFT JOIN clubes cl ON pp.club_local_id = cl.id
        LEFT JOIN clubes cv ON pp.club_visitante_id = cv.id
        $where_sql
        ORDER BY (p.id IS NULL),
                 COALESCE(ff.fecha_partido, '1970-01-01') DESC,
                 IFNULL(ff.numero_fecha, 0) DESC,
                 IFNULL(p.id, 0) DESC,
                 IFNULL(c.año_nacimiento, 0) DESC
    ";
    $r_plan = $db->query($q_planillas);
    if ($r_plan && $r_plan->num_rows > 0) {
        while ($row = $r_plan->fetch_assoc()) {
            $planillas_guardadas[] = $row;
        }
    }
}

$filtros_activos = ($torneo_filtro > 0 || $zona_filtro > 0 || $fecha_num_filtro > 0 || $partido_filtro > 0);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Planillas guardadas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-4">Planillas guardadas</h1>

        <?php if (!$tablas_planilla_ok): ?>
            <div class="alert alert-info">
                Las tablas de planilla no están creadas. Ejecutá las migraciones de planilla de juego en la base de datos.
            </div>
        <?php else: ?>
            <?php if (!empty($torneos)): ?>
            <form method="get" class="mb-3" id="form_filtros_planillas">
                <div class="row g-3 align-items-end">
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label small mb-1" for="sel_torneo_planillas">Torneo</label>
                        <select name="torneo_id" id="sel_torneo_planillas" class="form-select form-select-sm">
                            <option value="0"<?php echo $torneo_filtro === 0 ? ' selected' : ''; ?>>Todos los torneos</option>
                            <?php foreach ($torneos as $t): ?>
                                <option value="<?php echo (int) $t['id']; ?>"<?php echo $torneo_filtro === (int) $t['id'] ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars(($t['nombre'] ?? '') . ' (' . (int) ($t['año'] ?? 0) . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label small mb-1" for="sel_zona_planillas">División</label>
                        <select name="zona_id" id="sel_zona_planillas" class="form-select form-select-sm"<?php echo $torneo_filtro <= 0 ? ' disabled' : ''; ?>>
                            <option value="0">Todas</option>
                            <?php foreach ($zonas_opciones as $z): ?>
                                <option value="<?php echo (int) $z['id']; ?>"<?php echo $zona_filtro === (int) $z['id'] ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars('División ' . ($z['nombre'] ?? '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label small mb-1" for="sel_fecha_planillas">Fecha (jornada)</label>
                        <select name="fecha_num" id="sel_fecha_planillas" class="form-select form-select-sm"<?php echo ($torneo_filtro <= 0 || $zona_filtro <= 0) ? ' disabled' : ''; ?>>
                            <option value="0">Todas</option>
                            <?php foreach ($fechas_opciones as $f): ?>
                                <?php
                                $nf = (int) $f['numero_fecha'];
                                $fp = !empty($f['fecha_partido']) ? $f['fecha_partido'] : '';
                                $lab = 'Fecha ' . $nf . ($fp ? ' — ' . $fp : '');
                                ?>
                                <option value="<?php echo $nf; ?>"<?php echo $fecha_num_filtro === $nf ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars($lab); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-lg-8">
                        <label class="form-label small mb-1" for="sel_partido_planillas">Partido</label>
                        <select name="partido_id" id="sel_partido_planillas" class="form-select form-select-sm"<?php echo ($torneo_filtro <= 0 || $zona_filtro <= 0 || $fecha_num_filtro <= 0) ? ' disabled' : ''; ?>>
                            <option value="0">Todos los partidos de la jornada</option>
                            <?php foreach ($partidos_opciones as $po): ?>
                                <?php
                                $lbl = 'Cat. ' . (int) ($po['año_nacimiento'] ?? 0) . ': '
                                    . ($po['local_nom'] ?? '') . ' vs ' . ($po['visit_nom'] ?? '');
                                ?>
                                <option value="<?php echo (int) $po['id']; ?>"<?php echo $partido_filtro === (int) $po['id'] ? ' selected' : ''; ?>>
                                    <?php echo htmlspecialchars($lbl); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-lg-4 d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">Aplicar filtros</button>
                        <a href="planillas_guardadas.php" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                    </div>
                </div>
            </form>
            <script>
            (function () {
                var form = document.getElementById('form_filtros_planillas');
                if (!form) return;
                var torneo = document.getElementById('sel_torneo_planillas');
                var zona = document.getElementById('sel_zona_planillas');
                var fecha = document.getElementById('sel_fecha_planillas');
                var partido = document.getElementById('sel_partido_planillas');
                function enableForSubmit(el, on) {
                    if (!el) return;
                    if (on) el.removeAttribute('disabled'); else el.setAttribute('disabled', 'disabled');
                }
                torneo.addEventListener('change', function () {
                    if (torneo.value === '0') {
                        zona.value = '0';
                        fecha.value = '0';
                        partido.value = '0';
                    } else {
                        zona.value = '0';
                        fecha.value = '0';
                        partido.value = '0';
                    }
                    form.submit();
                });
                zona.addEventListener('change', function () {
                    fecha.value = '0';
                    partido.value = '0';
                    form.submit();
                });
                fecha.addEventListener('change', function () {
                    partido.value = '0';
                    form.submit();
                });
                partido.addEventListener('change', function () { form.submit(); });
                form.addEventListener('submit', function () {
                    enableForSubmit(zona, torneo.value !== '0');
                    enableForSubmit(fecha, torneo.value !== '0' && zona.value !== '0');
                    enableForSubmit(partido, torneo.value !== '0' && zona.value !== '0' && fecha.value !== '0');
                });
            })();
            </script>
            <?php endif; ?>
            <?php if (empty($planillas_guardadas)): ?>
            <div class="alert alert-secondary">
                <?php if ($filtros_activos): ?>
                    No hay planillas que coincidan con los filtros. Probá ampliar criterios o <a href="planillas_guardadas.php">limpiar filtros</a>.
                <?php else: ?>
                    No hay planillas guardadas. Podés cargar y guardar planillas desde <a href="planilla_juego.php">Planilla de juego</a>.
                <?php endif; ?>
            </div>
            <?php else: ?>
            <p class="text-muted mb-3 small">
                Orden: primero las <strong>fechas de juego más recientes</strong>, luego <strong>jornada</strong> (más alta primero), <strong>partido</strong> y <strong>categoría</strong> (año de nacimiento descendente). Sin partido en fixture: al final.
                Hacé clic en <strong>Ver</strong> para abrir la planilla.
            </p>
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Torneo</th>
                            <th>División</th>
                            <th>Fecha</th>
                            <th>Partido</th>
                            <th>Categoría</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($planillas_guardadas as $pl):
                            $pid = isset($pl['partido_id']) ? (int) $pl['partido_id'] : 0;
                            $enlace = '';
                            if ($pid && !empty($pl['zona_id'])) {
                                $enlace = 'planilla_juego.php?zona_id=' . (int) $pl['zona_id']
                                    . '&fecha_id=' . (int) ($pl['fecha_numero'] ?? 0)
                                    . '&partido_id=' . $pid
                                    . '&categoria_id=' . (int) $pl['categoria_id']
                                    . '&club_local_id=' . (int) $pl['club_local_id']
                                    . '&club_visitante_id=' . (int) $pl['club_visitante_id'];
                                if (!empty($pl['torneo_id'])) {
                                    $enlace .= '&torneo_id=' . (int) $pl['torneo_id'];
                                }
                            }
                            $estado = isset($pl['estado']) && $pl['estado'] === 'cerrada' ? 'Cerrada' : 'Abierta';
                            $fn = (int) ($pl['fecha_numero'] ?? 0);
                            $fc = $pl['fecha_calendario'] ?? '';
                            $fecha_txt = $fn > 0 ? ('Jornada ' . $fn . ($fc ? ' · ' . $fc : '')) : '—';
                            ?>
                        <tr>
                            <td><?php echo htmlspecialchars($pl['torneo_nombre'] ?? '—'); ?></td>
                            <td><?php echo htmlspecialchars($pl['zona_nombre'] ? 'Div. ' . $pl['zona_nombre'] : '—'); ?></td>
                            <td><?php echo htmlspecialchars($fecha_txt); ?></td>
                            <td><?php echo htmlspecialchars(($pl['club_local_nombre'] ?? '') . ' vs ' . ($pl['club_visitante_nombre'] ?? '')); ?></td>
                            <td><?php echo htmlspecialchars(isset($pl['año_nacimiento']) ? 'Cat. ' . (int) $pl['año_nacimiento'] : ($pl['categoria_nombre'] ?? '—')); ?></td>
                            <td><span class="badge <?php echo $estado === 'Cerrada' ? 'bg-success' : 'bg-warning text-dark'; ?>"><?php echo htmlspecialchars($estado); ?></span></td>
                            <td><?php if ($enlace): ?><a href="<?php echo htmlspecialchars($enlace); ?>" class="btn btn-outline-primary btn-sm">Ver</a><?php else: ?><span class="text-muted small">Sin partido asociado</span><?php endif; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="mt-4">
            <a href="planilla_juego.php" class="btn btn-outline-secondary">Ir a Planilla de juego</a>
            <a href="admin.php" class="btn btn-outline-secondary">Volver al inicio</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
