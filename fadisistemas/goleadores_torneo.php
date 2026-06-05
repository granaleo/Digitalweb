<?php
/**
 * Tabla de goleadores (prueba): agrega goles de campo desde planilla_incidencia_detalle.
 * Filtros: torneo, división, categoría, club.
 * Requiere migración + backfill de incidencias (mismos pasos que incidencias_torneo.php).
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

$tabla_ok = false;
$rchk = $db->query("SHOW TABLES LIKE 'planilla_incidencia_detalle'");
if ($rchk && $rchk->num_rows > 0) {
    $tabla_ok = true;
}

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

$zona_filtro = isset($_GET['zona_id']) ? (int) $_GET['zona_id'] : 0;
$categoria_filtro = isset($_GET['categoria_id']) ? (int) $_GET['categoria_id'] : 0;
$club_filtro = isset($_GET['club_id']) ? (int) $_GET['club_id'] : 0;

$zonas_opciones = [];
if ($torneo_id > 0) {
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

/**
 * Filtro por división: no alcanza con i.zona_id (puede quedar mal si partido_id apunta a otro cruce).
 * Exigimos que el club del gol sea local o visitante de un partido del torneo en esa zona.
 */
function goleadores_torneo_sql_zona_division(int $torneo_id, int $zona_filtro, string $alias = 'i'): string
{
    if ($zona_filtro <= 0 || $torneo_id <= 0) {
        return '1';
    }
    $p = $alias !== '' ? $alias . '.' : '';
    $tid = (int) $torneo_id;
    $zid = (int) $zona_filtro;

    return '('
        . "({$p}partido_id IS NOT NULL AND {$p}partido_id > 0 AND EXISTS ("
        . 'SELECT 1 FROM partidos px '
        . 'INNER JOIN equipos_torneo el ON px.equipo_local_id = el.id '
        . 'INNER JOIN equipos_torneo ev ON px.equipo_visitante_id = ev.id '
        . "WHERE px.id = {$p}partido_id AND px.torneo_id = {$tid} AND px.zona_id = {$zid} "
        . "AND (el.club_id = {$p}club_id OR ev.club_id = {$p}club_id)"
        . ')) OR (('
        . "{$p}partido_id IS NULL OR {$p}partido_id = 0) AND {$p}zona_id = {$zid} "
        . 'AND EXISTS ('
        . 'SELECT 1 FROM partidos px '
        . 'INNER JOIN equipos_torneo el ON px.equipo_local_id = el.id '
        . 'INNER JOIN equipos_torneo ev ON px.equipo_visitante_id = ev.id '
        . "WHERE px.torneo_id = {$tid} AND px.zona_id = {$zid} AND px.categoria_id = {$p}categoria_id "
        . "AND (el.club_id = {$p}club_id OR ev.club_id = {$p}club_id)"
        . ')))';
}

$zona_sql_extra = $zona_filtro > 0 ? ' AND ' . goleadores_torneo_sql_zona_division($torneo_id, $zona_filtro, 'i') : '';

$categorias_opciones = [];
$clubes_opciones = [];
if ($tabla_ok && $torneo_id > 0) {
    $rc = $db->query(
        'SELECT DISTINCT c.id, c.nombre, c.año_nacimiento FROM planilla_incidencia_detalle i '
        . 'INNER JOIN categorias c ON c.id = i.categoria_id WHERE i.torneo_id = ' . (int) $torneo_id
        . " AND i.tipo = 'gol'" . $zona_sql_extra . ' ORDER BY c.año_nacimiento DESC'
    );
    if ($rc) {
        while ($row = $rc->fetch_assoc()) {
            $categorias_opciones[] = $row;
        }
    }
    $rcl = $db->query(
        'SELECT DISTINCT c.id, c.nombre FROM planilla_incidencia_detalle i '
        . 'INNER JOIN clubes c ON c.id = i.club_id WHERE i.torneo_id = ' . (int) $torneo_id
        . " AND i.tipo = 'gol'" . $zona_sql_extra
        . ' AND i.club_id IS NOT NULL ORDER BY c.nombre'
    );
    if ($rcl) {
        while ($row = $rcl->fetch_assoc()) {
            $clubes_opciones[] = $row;
        }
    }
}

$cat_filtro_ok = false;
foreach ($categorias_opciones as $cc) {
    if ((int) $cc['id'] === $categoria_filtro) {
        $cat_filtro_ok = true;
        break;
    }
}
if (!$cat_filtro_ok) {
    $categoria_filtro = 0;
}

$club_filtro_ok = false;
foreach ($clubes_opciones as $cb) {
    if ((int) $cb['id'] === $club_filtro) {
        $club_filtro_ok = true;
        break;
    }
}
if (!$club_filtro_ok) {
    $club_filtro = 0;
}

$filas = [];
if ($tabla_ok && $torneo_id > 0) {
    $where = ['i.torneo_id = ' . (int) $torneo_id, "i.tipo = 'gol'", "i.origen = 'planilla'"];
    if ($zona_filtro > 0) {
        $where[] = goleadores_torneo_sql_zona_division($torneo_id, $zona_filtro, 'i');
    }
    if ($categoria_filtro > 0) {
        $where[] = 'i.categoria_id = ' . (int) $categoria_filtro;
    }
    if ($club_filtro > 0) {
        $where[] = 'i.club_id = ' . (int) $club_filtro;
    }
    $where_sql = implode(' AND ', $where);

    $sql = '
        SELECT z.persona_id, z.club_id, z.categoria_id, z.zona_id, z.goles,
               per.apellido, per.nombre,
               cl.nombre AS club_nombre,
               zt.nombre AS zona_nombre,
               cat.nombre AS categoria_nombre, cat.año_nacimiento AS cat_año
        FROM (
            SELECT i.persona_id, i.club_id, i.categoria_id, i.zona_id, SUM(i.cantidad) AS goles
            FROM planilla_incidencia_detalle i
            WHERE ' . $where_sql . '
            GROUP BY i.persona_id, i.club_id, i.categoria_id, i.zona_id
            HAVING goles > 0
        ) z
        INNER JOIN personas per ON per.id = z.persona_id
        LEFT JOIN clubes cl ON cl.id = z.club_id
        LEFT JOIN categorias cat ON cat.id = z.categoria_id
        LEFT JOIN zonas_torneo zt ON zt.id = z.zona_id AND zt.torneo_id = ' . (int) $torneo_id . '
        ORDER BY z.goles DESC, per.apellido ASC, per.nombre ASC, zt.nombre ASC, z.categoria_id ASC
        LIMIT 400';

    $r = $db->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $filas[] = $row;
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
    <title>Goleadores por torneo - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        /* Misma base que index.php → .resultado-sinoptico (fixture / resultados) */
        .goleadores-bloque-tabla table.resultado-sinoptico {
            font-size: 0.65rem;
            margin-bottom: 0;
            table-layout: fixed;
            width: 100%;
        }
        .goleadores-bloque-tabla table.resultado-sinoptico th {
            background: #1e3a5f;
            color: #fff;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
            padding: 0.15rem 0.1rem;
            font-weight: 600;
        }
        .goleadores-bloque-tabla table.resultado-sinoptico td {
            padding: 0.2rem 0.1rem;
            vertical-align: middle;
            border-bottom: 1px solid #f0f0f0;
        }
        .goleadores-bloque-tabla table.resultado-sinoptico tbody tr:last-child td {
            border-bottom: none;
        }
        .goleadores-tabla-card .card-body {
            padding: 0.5rem;
        }
        .goleadores-btn-mas {
            font-size: 0.8rem;
        }
        @media (max-width: 767.98px) {
            .goleadores-bloque-tabla table.resultado-sinoptico {
                font-size: 0.58rem;
            }
            .goleadores-bloque-tabla table.resultado-sinoptico th.sinoptico-col-equipo,
            .goleadores-bloque-tabla table.resultado-sinoptico td.sinoptico-col-equipo {
                width: 28% !important;
                max-width: 28%;
                padding-left: 0.1rem !important;
                padding-right: 0.1rem !important;
            }
            .goleadores-bloque-tabla table.resultado-sinoptico th.sinoptico-col-num,
            .goleadores-bloque-tabla table.resultado-sinoptico td.sinoptico-col-num {
                min-width: 0 !important;
                padding-left: 0.05rem !important;
                padding-right: 0.05rem !important;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
    <div class="container mt-4 mb-5">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h1 class="h3 mb-0">Goleadores (prueba)</h1>
            <div class="d-flex flex-wrap gap-2">
                <a href="incidencias_torneo.php?torneo_id=<?php echo (int) $torneo_id; ?>" class="btn btn-outline-secondary btn-sm">Incidencias</a>
                <a href="admin.php" class="btn btn-outline-secondary btn-sm">← Panel</a>
            </div>
        </div>
        <p class="text-muted small mb-4">
            Suma de goles de campo (<code>tipo = gol</code>, origen planilla) en <code>planilla_incidencia_detalle</code>.
            Un mismo jugador puede aparecer más de una vez si anotó en distintas categorías o clubes en el torneo.
            <?php if ($zona_filtro > 0): ?>
                <strong>División:</strong> solo se listan goles cuyo club figura como local o visitante en algún partido del torneo en esa división (y categoría del registro, si no hay <code>partido_id</code>).
            <?php endif; ?>
        </p>

        <?php if (!$tabla_ok): ?>
            <div class="alert alert-warning">La tabla de incidencias no existe. Ejecutá <code>planilla_incidencias_migracion.sql</code> y <code>planilla_incidencias_backfill_desde_guardadas.sql</code>.</div>
        <?php elseif (empty($torneos)): ?>
            <div class="alert alert-warning">No hay torneos en la base.</div>
        <?php else: ?>
        <form method="get" class="card shadow-sm mb-4">
            <div class="card-body row g-3 align-items-end">
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1" for="torneo_id">Torneo</label>
                    <select name="torneo_id" id="torneo_id" class="form-select form-select-sm" required>
                        <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>"<?php echo $torneo_id === (int) $t['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars(($t['nombre'] ?? '') . ' (' . (int) ($t['año'] ?? 0) . ')'); ?>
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
                                <?php echo htmlspecialchars($z['nombre'] ?? ''); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-2">
                    <label class="form-label small mb-1" for="categoria_id">Categoría</label>
                    <select name="categoria_id" id="categoria_id" class="form-select form-select-sm">
                        <option value="0">Todas</option>
                        <?php foreach ($categorias_opciones as $c): ?>
                            <?php
                            $lab = trim(($c['nombre'] ?? '') !== '' ? (string) $c['nombre'] : '');
                            if ($lab === '' && isset($c['año_nacimiento'])) {
                                $lab = 'Año ' . (int) $c['año_nacimiento'];
                            } elseif (isset($c['año_nacimiento']) && $lab !== '') {
                                $lab .= ' (' . (int) $c['año_nacimiento'] . ')';
                            }
                            ?>
                            <option value="<?php echo (int) $c['id']; ?>"<?php echo $categoria_filtro === (int) $c['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars($lab !== '' ? $lab : 'Cat. #' . (int) $c['id']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-3">
                    <label class="form-label small mb-1" for="club_id">Club</label>
                    <select name="club_id" id="club_id" class="form-select form-select-sm">
                        <option value="0">Todos</option>
                        <?php foreach ($clubes_opciones as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"<?php echo $club_filtro === (int) $c['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['nombre'] ?? ''); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-12 col-lg-3">
                    <button type="submit" class="btn btn-primary btn-sm">Aplicar</button>
                    <a href="goleadores_torneo.php" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                </div>
            </div>
        </form>

        <?php if ($torneo_id > 0): ?>
            <div class="row">
                <div class="col-12 col-lg-4">
                    <p class="small text-muted mb-2">
                        Torneo: <strong><?php echo htmlspecialchars($torneo_nombre); ?></strong>
                    </p>
                    <div class="card shadow-sm goleadores-tabla-card">
                        <div class="card-body">
                            <div class="goleadores-bloque-tabla table-responsive">
                                <table class="table table-sm mb-0 resultado-sinoptico align-middle">
                            <thead>
                                <tr>
                                    <th class="text-center sinoptico-col-num" style="width: 11%; font-size: 0.6rem; padding: 0.15rem 0.1rem;">Goles</th>
                                    <th class="text-start sinoptico-col-equipo" style="width: 36%; font-size: 0.65rem; padding: 0.15rem 0.2rem;">Jugador</th>
                                    <th class="text-start sinoptico-col-equipo" style="width: 36%; font-size: 0.65rem; padding: 0.15rem 0.2rem;">División — club</th>
                                    <th class="text-center sinoptico-col-num" style="width: 12%; font-size: 0.6rem; padding: 0.15rem 0.1rem;" title="Año de nacimiento (categoría)">Cat.</th>
                                </tr>
                            </thead>
                            <tbody id="goleadoresTbody">
                                <?php
                                $goleadores_limite_preview = 20;
                                $idx_gol = 0;
                                foreach ($filas as $row):
                                    $idx_gol++;
                                    $g = (int) ($row['goles'] ?? 0);
                                    $nom = trim(($row['apellido'] ?? '') . ', ' . ($row['nombre'] ?? ''));
                                    $anio_nac = isset($row['cat_año']) && $row['cat_año'] !== null && $row['cat_año'] !== ''
                                        ? (int) $row['cat_año'] : 0;
                                    $cat_anio_txt = $anio_nac > 0 ? (string) $anio_nac : '—';
                                    $zona_lab = trim((string) ($row['zona_nombre'] ?? ''));
                                    $club_lab = trim((string) ($row['club_nombre'] ?? ''));
                                    $div_club = $zona_lab !== ''
                                        ? $zona_lab . ($club_lab !== '' ? ' - ' . $club_lab : '')
                                        : $club_lab;
                                    ?>
                                    <tr<?php echo $idx_gol > $goleadores_limite_preview ? ' class="d-none goleadores-row-extra"' : ''; ?>>
                                        <td class="text-center fw-bold sinoptico-col-num" style="font-size: 0.65rem;"><?php echo $g; ?></td>
                                        <td class="text-start sinoptico-col-equipo fw-bold text-dark" style="font-size: 0.65rem; padding: 0.2rem 0.2rem;"><?php echo htmlspecialchars($nom); ?></td>
                                        <td class="text-start sinoptico-col-equipo fw-bold text-dark" style="font-size: 0.65rem; padding: 0.2rem 0.2rem;"><?php echo htmlspecialchars($div_club); ?></td>
                                        <td class="text-center sinoptico-col-num fw-bold" style="font-size: 0.65rem;"><?php echo htmlspecialchars($cat_anio_txt); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($filas === []): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-3" style="font-size: 0.65rem;">Sin goles con los filtros elegidos (o aún sin datos en incidencias).</td></tr>
                                <?php endif; ?>
                            </tbody>
                                </table>
                            </div>
                            <?php if (count($filas) > $goleadores_limite_preview): ?>
                                <button type="button" class="btn btn-outline-primary btn-sm goleadores-btn-mas mt-2" id="goleadoresMostrarMas">
                                    Mostrar más (<?php echo count($filas) - $goleadores_limite_preview; ?> más)
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function () {
        var btn = document.getElementById('goleadoresMostrarMas');
        if (!btn) return;
        btn.addEventListener('click', function () {
            document.querySelectorAll('#goleadoresTbody tr.goleadores-row-extra').forEach(function (tr) {
                tr.classList.remove('d-none');
            });
            btn.remove();
        });
    })();
    </script>
</body>
</html>
