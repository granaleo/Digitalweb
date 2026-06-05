<?php
/**
 * Lectura de incidencias registradas (planilla_incidencia_detalle).
 * Filtros: torneo, división, jornada/fecha, club. Base para tablas de goleadores y estadísticas.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TorneosHelper.php';
require_once __DIR__ . '/includes/auth.php';

requireAuth();
if (!esAdmin() && !tienePermiso('fichaje')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

/**
 * @return list<string> fragmentos SQL con alias de tabla (ej. i.)
 */
function incidencias_torneo_sql_fecha_filtro(string $fecha_sel, $db, string $alias = 'i'): array
{
    if ($fecha_sel === '') {
        return [];
    }
    $p = $alias !== '' ? $alias . '.' : '';
    if (preg_match('/^(\d+)\|(\d{4}-\d{2}-\d{2})$/', $fecha_sel, $m)) {
        $d = $db->escape($m[2]);

        return ["{$p}numero_fecha = " . (int) $m[1], "{$p}fecha_partido = '" . $d . "'"];
    }
    if (preg_match('/^(\d+)\|$/', $fecha_sel, $m)) {
        return ["{$p}numero_fecha = " . (int) $m[1], "({$p}fecha_partido IS NULL OR {$p}fecha_partido = '0000-00-00')"];
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_sel)) {
        $d = $db->escape($fecha_sel);

        return ["{$p}fecha_partido = '" . $d . "'"];
    }

    return [];
}

$tabla_ok = false;
$rchk = $db->query("SHOW TABLES LIKE 'planilla_incidencia_detalle'");
if ($rchk && $rchk->num_rows > 0) {
    $tabla_ok = true;
}

$tipos_etiqueta = [
    'gol' => 'Gol',
    'gol_mano' => 'Mano',
    'amarilla' => 'Amarilla',
    'roja' => 'Roja',
];

$torneos = [];
$r_torneos = $db->query('SELECT id, nombre, año, activo FROM torneos ORDER BY año DESC, id DESC');
if ($r_torneos) {
    while ($row = $r_torneos->fetch_assoc()) {
        $torneos[] = $row;
    }
}

$torneo_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($torneo_id <= 0) {
    $tp = getTorneoPrincipal();
    $torneo_id = $tp ? (int) $tp['id'] : 0;
}
$torneo_valido = false;
$torneo_nombre = '';
foreach ($torneos as $t) {
    if ((int) $t['id'] === $torneo_id) {
        $torneo_valido = true;
        $torneo_nombre = trim(($t['nombre'] ?? '') . ' (' . (int) ($t['año'] ?? 0) . ')');
        break;
    }
}
if (!$torneo_valido && !empty($torneos)) {
    $torneo_id = (int) $torneos[0]['id'];
    $torneo_valido = true;
    $torneo_nombre = trim(($torneos[0]['nombre'] ?? '') . ' (' . (int) ($torneos[0]['año'] ?? 0) . ')');
}
if (!$torneo_valido) {
    $torneo_id = 0;
    $torneo_nombre = '';
}

$fecha_filtro = isset($_GET['fecha']) ? trim((string) $_GET['fecha']) : '';
if ($fecha_filtro !== '' && incidencias_torneo_sql_fecha_filtro($fecha_filtro, $db) === []) {
    $fecha_filtro = '';
}

$club_filtro = isset($_GET['club_id']) ? (int) $_GET['club_id'] : 0;
$zona_filtro = isset($_GET['zona_id']) ? (int) $_GET['zona_id'] : 0;

$zonas_opciones = [];
if ($tabla_ok && $torneo_id > 0) {
    $rz = $db->query('SELECT id, nombre FROM zonas_torneo WHERE torneo_id = ' . (int) $torneo_id . ' ORDER BY nombre');
    if ($rz) {
        while ($row = $rz->fetch_assoc()) {
            $zonas_opciones[] = $row;
        }
    }
}
$zona_filtro_ok = false;
foreach ($zonas_opciones as $zz) {
    if ((int) $zz['id'] === $zona_filtro) {
        $zona_filtro_ok = true;
        break;
    }
}
if (!$zona_filtro_ok) {
    $zona_filtro = 0;
}

$zona_sql_extra = $zona_filtro > 0 ? ' AND i.zona_id = ' . (int) $zona_filtro : '';

$fechas_opciones = [];
$clubes_opciones = [];
if ($tabla_ok && $torneo_id > 0) {
    $rf = $db->query(
        'SELECT DISTINCT i.numero_fecha, DATE(i.fecha_partido) AS fecha_d FROM planilla_incidencia_detalle i WHERE i.torneo_id = ' . (int) $torneo_id
        . $zona_sql_extra
        . ' AND (i.fecha_partido IS NOT NULL OR (i.numero_fecha IS NOT NULL AND i.numero_fecha > 0))'
        . ' ORDER BY i.fecha_partido IS NULL, i.fecha_partido DESC, i.numero_fecha DESC'
    );
    if ($rf) {
        while ($row = $rf->fetch_assoc()) {
            $fechas_opciones[] = $row;
        }
    }
    $rc = $db->query(
        'SELECT DISTINCT c.id, c.nombre FROM planilla_incidencia_detalle i INNER JOIN clubes c ON c.id = i.club_id WHERE i.torneo_id = ' . (int) $torneo_id
        . $zona_sql_extra
        . ' AND i.club_id IS NOT NULL ORDER BY c.nombre'
    );
    if ($rc) {
        while ($row = $rc->fetch_assoc()) {
            $clubes_opciones[] = $row;
        }
    }
}

$filas = [];
$total_registros = 0;
$por_pagina = 150;

if ($tabla_ok && $torneo_id > 0) {
    $where = ['i.torneo_id = ' . (int) $torneo_id];
    foreach (incidencias_torneo_sql_fecha_filtro($fecha_filtro, $db, 'i') as $frag) {
        $where[] = $frag;
    }
    if ($club_filtro > 0) {
        $where[] = 'i.club_id = ' . (int) $club_filtro;
    }
    if ($zona_filtro > 0) {
        $where[] = 'i.zona_id = ' . (int) $zona_filtro;
    }
    $where_sql = implode(' AND ', $where);

    $rcount = $db->query('SELECT COUNT(*) AS n FROM planilla_incidencia_detalle i WHERE ' . $where_sql);
    if ($rcount && $rowc = $rcount->fetch_assoc()) {
        $total_registros = (int) $rowc['n'];
    }

    $total_paginas_calc = max(1, (int) ceil($total_registros / $por_pagina));
    $pagina = max(1, min((int) ($_GET['page'] ?? 1), $total_paginas_calc));
    $offset = ($pagina - 1) * $por_pagina;
    $sql = '
        SELECT i.id, i.fecha_partido, i.numero_fecha, i.zona_id, i.categoria_id, i.tipo, i.cantidad, i.origen,
               i.partido_id, i.planilla_partido_id, i.fichaje_id, i.persona_id, i.club_id,
               per.apellido, per.nombre, per.dni,
               c.nombre AS club_nombre,
               cat.año_nacimiento AS cat_año,
               zt.nombre AS zona_nombre
        FROM planilla_incidencia_detalle i
        LEFT JOIN personas per ON per.id = i.persona_id
        LEFT JOIN clubes c ON c.id = i.club_id
        LEFT JOIN categorias cat ON cat.id = i.categoria_id
        LEFT JOIN zonas_torneo zt ON zt.id = i.zona_id AND zt.torneo_id = i.torneo_id
        WHERE ' . $where_sql . '
        ORDER BY i.fecha_partido IS NULL, i.fecha_partido DESC, i.numero_fecha DESC, i.id DESC
        LIMIT ' . (int) $por_pagina . ' OFFSET ' . (int) $offset;
    $r = $db->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $filas[] = $row;
        }
    }
}

$total_paginas = $por_pagina > 0 ? max(1, (int) ceil($total_registros / $por_pagina)) : 1;
if (!isset($pagina)) {
    $pagina = 1;
}

$resumen_tipos = ['gol' => 0, 'gol_mano' => 0, 'amarilla' => 0, 'roja' => 0];
if ($tabla_ok && $torneo_id > 0) {
    $where2 = ['torneo_id = ' . (int) $torneo_id];
    foreach (incidencias_torneo_sql_fecha_filtro($fecha_filtro, $db, '') as $frag) {
        $where2[] = $frag;
    }
    if ($club_filtro > 0) {
        $where2[] = 'club_id = ' . (int) $club_filtro;
    }
    if ($zona_filtro > 0) {
        $where2[] = 'zona_id = ' . (int) $zona_filtro;
    }
    $rs = $db->query(
        'SELECT tipo, SUM(cantidad) AS u FROM planilla_incidencia_detalle WHERE ' . implode(' AND ', $where2)
        . ' GROUP BY tipo'
    );
    if ($rs) {
        while ($row = $rs->fetch_assoc()) {
            $t = (string) ($row['tipo'] ?? '');
            if (isset($resumen_tipos[$t])) {
                $resumen_tipos[$t] = (int) $row['u'];
            }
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
    <title>Incidencias por torneo - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
    <div class="container mt-4 mb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h1 class="h3 mb-0">Incidencias del torneo</h1>
            <a href="admin.php" class="btn btn-outline-secondary btn-sm">← Panel</a>
        </div>
        <p class="text-muted small mb-4">Datos tomados de <code>planilla_incidencia_detalle</code> (planillas guardadas y backfill). Sirve para control y, más adelante, goleadores y estadísticas.</p>

        <?php if (!$tabla_ok): ?>
            <div class="alert alert-warning">La tabla de incidencias no existe. Ejecutá <code>planilla_incidencias_migracion.sql</code> y, si ya tenías planillas, <code>planilla_incidencias_backfill_desde_guardadas.sql</code>.</div>
        <?php endif; ?>

        <?php if ($tabla_ok): ?>
        <?php if (empty($torneos)): ?>
            <div class="alert alert-warning">No hay torneos en la base. Creá uno desde <a href="torneos.php">Torneos</a>.</div>
        <?php else: ?>
        <form method="get" class="card shadow-sm mb-4">
            <div class="card-body row g-3 align-items-end">
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1" for="torneo_id">Torneo</label>
                    <select name="torneo_id" id="torneo_id" class="form-select form-select-sm" required>
                        <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>"<?php echo $torneo_id === (int) $t['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars(($t['nombre'] ?? '') . ' (' . (int) ($t['año'] ?? 0) . ')' . ((int) ($t['activo'] ?? 0) ? '' : ' — inactivo')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1" for="zona_id">División</label>
                    <select name="zona_id" id="zona_id" class="form-select form-select-sm">
                        <option value="0">Todas</option>
                        <?php foreach ($zonas_opciones as $z): ?>
                            <option value="<?php echo (int) $z['id']; ?>"<?php echo $zona_filtro === (int) $z['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars('Div. ' . ($z['nombre'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1" for="fecha">Jornada y fecha</label>
                    <select name="fecha" id="fecha" class="form-select form-select-sm">
                        <option value="">Todas las fechas</option>
                        <?php foreach ($fechas_opciones as $fopt):
                            $nf = isset($fopt['numero_fecha']) && $fopt['numero_fecha'] !== null && $fopt['numero_fecha'] !== '' ? (int) $fopt['numero_fecha'] : 0;
                            $fd = isset($fopt['fecha_d']) && $fopt['fecha_d'] !== null && $fopt['fecha_d'] !== '' ? substr((string) $fopt['fecha_d'], 0, 10) : '';
                            if ($fd === '0000-00-00') {
                                $fd = '';
                            }
                            if ($nf <= 0 && $fd === '') {
                                continue;
                            }
                            if ($nf > 0 && $fd !== '') {
                                $val_f = $nf . '|' . $fd;
                                $lab_f = $nf . ' - ' . $fd;
                            } elseif ($fd !== '') {
                                $val_f = $fd;
                                $lab_f = $fd;
                            } else {
                                $val_f = $nf . '|';
                                $lab_f = $nf . ' — (sin fecha en calendario)';
                            }
                            $sel = ($fecha_filtro !== '' && $fecha_filtro === $val_f);
                            ?>
                            <option value="<?php echo htmlspecialchars($val_f, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $sel ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars($lab_f, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1" for="club_id">Club</label>
                    <select name="club_id" id="club_id" class="form-select form-select-sm">
                        <option value="0">Todos los clubes</option>
                        <?php foreach ($clubes_opciones as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"<?php echo $club_filtro === (int) $c['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['nombre'] ?? ''); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-12 col-lg-4">
                    <button type="submit" class="btn btn-primary btn-sm">Aplicar filtros</button>
                    <a href="incidencias_torneo.php" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                </div>
            </div>
        </form>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($tabla_ok && $torneo_valido): ?>
            <div class="row g-3 mb-4">
                <div class="col-sm-6 col-lg-3">
                    <div class="border rounded p-3 bg-light">
                        <div class="small text-muted">Goles</div>
                        <div class="fs-4 fw-semibold"><?php echo (int) $resumen_tipos['gol']; ?></div>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="border rounded p-3 bg-light">
                        <div class="small text-muted">Mano</div>
                        <div class="fs-4 fw-semibold"><?php echo (int) $resumen_tipos['gol_mano']; ?></div>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="border rounded p-3 bg-light">
                        <div class="small text-muted">Amarillas (unidades)</div>
                        <div class="fs-4 fw-semibold"><?php echo (int) $resumen_tipos['amarilla']; ?></div>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="border rounded p-3 bg-light">
                        <div class="small text-muted">Rojas (unidades)</div>
                        <div class="fs-4 fw-semibold"><?php echo (int) $resumen_tipos['roja']; ?></div>
                    </div>
                </div>
            </div>
            <p class="small text-muted mb-2">
                Mostrando <?php echo count($filas); ?> de <?php echo (int) $total_registros; ?> filas (con los filtros actuales). <?php echo (int) $por_pagina; ?> por página — página <?php echo (int) $pagina; ?> de <?php echo (int) $total_paginas; ?>.
            </p>
            <?php
            $qnav = ['torneo_id' => $torneo_id];
            if ($zona_filtro > 0) {
                $qnav['zona_id'] = $zona_filtro;
            }
            if ($fecha_filtro !== '') {
                $qnav['fecha'] = $fecha_filtro;
            }
            if ($club_filtro > 0) {
                $qnav['club_id'] = $club_filtro;
            }
            ?>
            <?php if ($total_paginas > 1): ?>
                <nav class="mb-3 d-flex flex-wrap align-items-center gap-2" aria-label="Páginas">
                    <?php
                    if ($pagina > 1) {
                        $qprev = $qnav + ['page' => $pagina - 1];
                        echo '<a class="btn btn-outline-secondary btn-sm" href="incidencias_torneo.php?' . htmlspecialchars(http_build_query($qprev), ENT_QUOTES, 'UTF-8') . '">← Anterior</a>';
                    }
                    if ($pagina < $total_paginas) {
                        $qnext = $qnav + ['page' => $pagina + 1];
                        echo '<a class="btn btn-outline-secondary btn-sm" href="incidencias_torneo.php?' . htmlspecialchars(http_build_query($qnext), ENT_QUOTES, 'UTF-8') . '">Siguiente →</a>';
                    }
                    ?>
                </nav>
            <?php endif; ?>

            <div class="table-responsive shadow-sm border rounded">
                <table class="table table-sm table-striped table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Fecha</th>
                            <th>Fecha n.º</th>
                            <th>Div.</th>
                            <th>Cat.</th>
                            <th>Club</th>
                            <th>Jugador</th>
                            <th>DNI</th>
                            <th>Tipo</th>
                            <th class="text-center">Cant.</th>
                            <th>Origen</th>
                            <th class="text-muted small">Partido</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($filas)): ?>
                            <tr><td colspan="11" class="text-center text-muted py-4">No hay incidencias con estos filtros.</td></tr>
                        <?php else: ?>
                            <?php foreach ($filas as $f):
                                $tipo = (string) ($f['tipo'] ?? '');
                                $tipo_txt = $tipos_etiqueta[$tipo] ?? $tipo;
                                $nom = trim(($f['apellido'] ?? '') . ', ' . ($f['nombre'] ?? ''));
                                $fp = $f['fecha_partido'] ?? '';
                                $fp = $fp ? substr((string) $fp, 0, 10) : '—';
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($fp); ?></td>
                                    <td><?php echo isset($f['numero_fecha']) && $f['numero_fecha'] !== null && $f['numero_fecha'] !== '' ? (int) $f['numero_fecha'] : '—'; ?></td>
                                    <td><?php echo htmlspecialchars($f['zona_nombre'] ? 'Div. ' . $f['zona_nombre'] : '—'); ?></td>
                                    <td><?php echo isset($f['cat_año']) && $f['cat_año'] !== null && $f['cat_año'] !== '' ? 'Cat. ' . (int) $f['cat_año'] : '—'; ?></td>
                                    <td><?php echo htmlspecialchars($f['club_nombre'] ?? '—'); ?></td>
                                    <td><?php echo htmlspecialchars($nom !== ',' ? $nom : '—'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($f['dni'] ?? '')); ?></td>
                                    <td><span class="badge bg-<?php
                                        echo $tipo === 'roja' ? 'danger' : ($tipo === 'amarilla' ? 'warning text-dark' : ($tipo === 'gol_mano' ? 'info text-dark' : 'success'));
                                        ?>"><?php echo htmlspecialchars($tipo_txt); ?></span></td>
                                    <td class="text-center"><?php echo (int) ($f['cantidad'] ?? 0); ?></td>
                                    <td><span class="text-muted small"><?php echo htmlspecialchars((string) ($f['origen'] ?? '')); ?></span></td>
                                    <td class="small text-muted"><?php echo (int) ($f['partido_id'] ?? 0) ?: '—'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
