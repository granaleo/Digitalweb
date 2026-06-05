<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/TorneosHelper.php';

$db = Database::getInstance();

// Lista de todos los torneos para el selector
$todos_torneos = [];
$r_torneos = $db->query("SELECT * FROM torneos ORDER BY año DESC, id DESC");
if ($r_torneos) {
    while ($t = $r_torneos->fetch_assoc()) $todos_torneos[] = $t;
}

// Torneo por defecto: el predeterminado (principal). Fallback: último activo.
$torneo_activo = getTorneoPrincipal();
if ($torneo_activo) {
    // Asegurar que sea el mismo array que en $todos_torneos (para que coincidan campos/orden)
    foreach ($todos_torneos as $t) {
        if ((int)$t['id'] === (int)$torneo_activo['id']) {
            $torneo_activo = $t;
            break;
        }
    }
}

// Torneo a mostrar: GET torneo_id si viene y existe, sino el activo
$torneo_mostrar = $torneo_activo;
$torneo_id_get = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if ($torneo_id_get > 0) {
    foreach ($todos_torneos as $t) {
        if ((int)$t['id'] === $torneo_id_get) {
            $torneo_mostrar = $t;
            break;
        }
    }
}

// Ordenar lista para el desplegable: torneo predeterminado/activo primero, luego el resto por año/id
$todos_torneos_orden = $todos_torneos;
if ($torneo_activo && count($todos_torneos_orden) > 1) {
    $id_act = (int)$torneo_activo['id'];
    $resto = array_filter($todos_torneos_orden, function($t) use ($id_act) { return (int)$t['id'] !== $id_act; });
    $todos_torneos_orden = array_merge([$torneo_activo], array_values($resto));
}

$zonas = [];
if ($torneo_mostrar) {
    $r = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_mostrar['id']} AND nombre != 'F' ORDER BY nombre");
    while ($z = $r->fetch_assoc()) $zonas[] = $z;
}

// Usar cookie fadi_division si no viene zona por GET (recordar última división visitada)
$zona_fixture_default = null;
if ($torneo_mostrar && !empty($zonas)) {
    if (isset($_GET['zona_fixture']) && $_GET['zona_fixture'] !== '') {
        $zona_fixture_default = (int)$_GET['zona_fixture'];
    } else {
        $zonas_ids = array_column($zonas, 'id');
        $cookie_div = isset($_COOKIE['fadi_division']) ? (int)$_COOKIE['fadi_division'] : 0;
        if ($cookie_div && in_array($cookie_div, $zonas_ids)) {
            $zona_fixture_default = $cookie_div;
        } else {
            $zona_fixture_default = (int)$zonas[0]['id'];
        }
    }
}

$fixture_completo = [];
$zona_fixture_completo = null;
$clubes_zona = [];
$fixture_por_club = [];
if ($torneo_mostrar && $zona_fixture_default) {
    $zona_fixture_id = $zona_fixture_default;
    $zona_fixture_completo = $db->query("SELECT * FROM zonas_torneo WHERE id = $zona_fixture_id AND torneo_id = {$torneo_mostrar['id']}")->fetch_assoc();

    if ($zona_fixture_completo) {
        $cat_ref = $db->query("SELECT id FROM categorias WHERE activa = 1 ORDER BY año_nacimiento DESC LIMIT 1");
        $cat_id_ref = ($cat_ref && $cat_ref->num_rows > 0) ? (int)$cat_ref->fetch_assoc()['id'] : null;

        if ($cat_id_ref) {
            $col_direccion = $db->query("SHOW COLUMNS FROM clubes LIKE 'direccion_sede_juego'");
            $tiene_direccion_sede = ($col_direccion && $col_direccion->num_rows > 0);
            $fechas_fixture = $db->query("SELECT DISTINCT numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_mostrar['id']} AND zona_id = $zona_fixture_id ORDER BY numero_fecha");
            while ($fecha_row = $fechas_fixture->fetch_assoc()) {
                $numero_fecha = $fecha_row['numero_fecha'];
                $sel_direccion = $tiene_direccion_sede ? ", COALESCE(cl.direccion_sede_juego, '') as local_direccion" : ", '' as local_direccion";
                $partidos_query = "SELECT DISTINCT p.equipo_local_id, p.equipo_visitante_id,
                                  el.numero_equipo as local_numero, ev.numero_equipo as visitante_numero,
                                  cl.nombre as local_nombre, cv.nombre as visitante_nombre,
                                  cl.escudo as local_escudo, cv.escudo as visitante_escudo" . $sel_direccion . "
                                  FROM partidos p
                                  INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                                  INNER JOIN clubes cl ON el.club_id = cl.id
                                  INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                                  INNER JOIN clubes cv ON ev.club_id = cv.id
                                  INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
                                  WHERE p.torneo_id = {$torneo_mostrar['id']} AND p.zona_id = $zona_fixture_id
                                  AND ff.numero_fecha = $numero_fecha AND p.categoria_id = $cat_id_ref
                                  ORDER BY el.numero_equipo, ev.numero_equipo";
                $partidos_result = $db->query($partidos_query);
                $partidos_fecha = [];
                if ($partidos_result) {
                    while ($partido = $partidos_result->fetch_assoc()) $partidos_fecha[] = $partido;
                }
                if (!empty($partidos_fecha)) {
                    $fixture_completo[$numero_fecha] = [
                        'fecha_partido' => $fecha_row['fecha_partido'],
                        'partidos' => $partidos_fecha
                    ];
                }
            }
        }
        // Clubes de esta división (para selector "ver fixture por club")
        $clubes_zona = [];
        $req = $db->query("SELECT DISTINCT c.id, c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = {$torneo_mostrar['id']} AND e.zona_id = $zona_fixture_id ORDER BY c.nombre");
        if ($req) while ($row = $req->fetch_assoc()) $clubes_zona[] = $row;
        // Si eligió un club: filtrar fixture solo para ese club
        $club_fixture_id = isset($_GET['club_fixture']) ? (int)$_GET['club_fixture'] : 0;
        $fixture_por_club = [];
        if ($club_fixture_id && !empty($clubes_zona)) {
            $eq_res = $db->query("SELECT id FROM equipos_torneo WHERE torneo_id = {$torneo_mostrar['id']} AND zona_id = $zona_fixture_id AND club_id = $club_fixture_id LIMIT 1");
            $equipo_id_club = ($eq_res && $eq_res->num_rows > 0) ? (int)$eq_res->fetch_assoc()['id'] : 0;
            if ($equipo_id_club && !empty($fixture_completo)) {
                foreach ($fixture_completo as $numero_fecha => $fecha_data) {
                    foreach ($fecha_data['partidos'] as $partido) {
                        if ((int)$partido['equipo_local_id'] === $equipo_id_club || (int)$partido['equipo_visitante_id'] === $equipo_id_club) {
                            $fixture_por_club[] = [
                                'numero_fecha' => $numero_fecha,
                                'fecha_partido' => $fecha_data['fecha_partido'],
                                'local_numero' => isset($partido['local_numero']) ? $partido['local_numero'] : 0,
                                'visitante_numero' => isset($partido['visitante_numero']) ? $partido['visitante_numero'] : 0,
                                'local_nombre' => $partido['local_nombre'],
                                'visitante_nombre' => $partido['visitante_nombre'],
                                'local_escudo' => isset($partido['local_escudo']) ? $partido['local_escudo'] : '',
                                'visitante_escudo' => isset($partido['visitante_escudo']) ? $partido['visitante_escudo'] : '',
                                'local_direccion' => isset($partido['local_direccion']) ? $partido['local_direccion'] : '',
                            ];
                            break;
                        }
                    }
                }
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
    <title>Fixture - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .fecha-card { height: 100%; transition: transform 0.2s, box-shadow 0.2s; }
        .fecha-card:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
        .fecha-header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 0.75rem 1rem; border-radius: 0.375rem 0.375rem 0 0; }
        .partidos-container { display: grid; grid-template-columns: 1fr auto 1fr; width: 100%; align-items: center; }
        .partido-item { display: contents; }
        .partidos-container { overflow: hidden; }
        .partido-item .equipo-nombre-local { padding: 0.5rem 0.5rem 0.5rem 0; border-bottom: 1px solid #e9ecef; font-size: 0.8rem; display: flex; align-items: center; justify-content: flex-start; font-weight: 600; color: #212529; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
        .partido-item .vs-separator { padding: 0.5rem 0.35rem; border-bottom: 1px solid #e9ecef; font-size: 0.75rem; display: flex; align-items: center; justify-content: center; gap: 0.35rem; font-weight: bold; color: #6c757d; flex-shrink: 0; }
        .partido-item .vs-separator .escudo-partido { width: 24px; height: 24px; object-fit: contain; }
        .partido-item .equipo-nombre-visitante { padding: 0.5rem 0 0.5rem 0.5rem; border-bottom: 1px solid #e9ecef; font-size: 0.8rem; display: flex; align-items: center; justify-content: flex-end; font-weight: 600; color: #212529; text-align: right; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
        .partido-item:last-child .equipo-nombre-local,
        .partido-item:last-child .vs-separator,
        .partido-item:last-child .equipo-nombre-visitante { border-bottom: none; }
        .table td { white-space: nowrap; font-size: 0.875rem; }
        .tabla-fixture-club td { white-space: nowrap; }
        .tabla-fixture-club .direccion-cell { white-space: nowrap; }
        .no-print { }
        .encabezado-pdf-club { display: none; }
        /* Partidos contra LIBRE en fixture: resaltar en rojo */
        .partido-vs-libre .equipo-nombre-local,
        .partido-vs-libre .equipo-nombre-visitante { color: #dc3545 !important; }
        @media print {
            @page { margin: 0.4in; }
            .site-header, .nav-public, footer, .no-print, #form-fixture { display: none !important; }
            body { padding: 0; margin: 0; }
            main { max-width: 100% !important; padding: 0 !important; }
            main .container { max-width: 100% !important; padding-left: 0 !important; padding-right: 0 !important; padding-top: 0 !important; padding-bottom: 0 !important; }
            .encabezado-pdf-club { display: flex !important; align-items: center; gap: 0.5rem; margin-bottom: 0.4rem; padding-bottom: 0.3rem; border-bottom: 2px solid #333; }
            .encabezado-pdf-club img { max-height: 50px; width: auto; }
            .encabezado-pdf-club h4 { font-size: 1rem; }
            .row-fixture-general { margin-left: 0.15in !important; margin-right: 0.15in !important; }
            .row-fixture-general .col-lg-4 { flex: 0 0 50% !important; max-width: 50% !important; box-sizing: border-box; }
            .row-fixture-general > [class*="col-"] { page-break-inside: avoid; }
            .row-fixture-general > [class*="col-"]:nth-child(6n) { page-break-after: unset; }
            .row-fixture-general > [class*="col-"]:nth-child(8n) { page-break-after: always; }
            .row-fixture-general .fecha-card { page-break-inside: avoid; break-inside: avoid; }
            .row-fixture-general .fecha-header { padding: 0.25rem 0.4rem !important; font-size: 0.7rem !important; }
            .row-fixture-general .fecha-header h6 { font-size: 0.7rem !important; margin: 0 !important; }
            .row-fixture-general .card-body { padding: 0.2rem 0.35rem !important; }
            .row-fixture-general .partidos-container { overflow: visible !important; grid-template-columns: 1fr auto 1fr !important; }
            .row-fixture-general .partido-item .equipo-nombre-local,
            .row-fixture-general .partido-item .equipo-nombre-visitante { white-space: normal !important; overflow: visible !important; text-overflow: unset !important; word-wrap: break-word; font-size: 0.6rem !important; line-height: 1.15; padding: 0.15rem 0.2rem !important; }
            .row-fixture-general .partido-item .escudo-partido { width: 14px !important; height: 14px !important; }
            .row-fixture-general .partido-item .vs-separator { font-size: 0.55rem !important; padding: 0.15rem 0.2rem !important; gap: 0.2rem !important; }
            .tabla-fixture-club { font-size: 0.8rem !important; }
            .tabla-fixture-club td { white-space: nowrap !important; overflow: visible !important; text-overflow: unset !important; max-width: none !important; padding: 0.25rem 0.4rem !important; }
            .tabla-fixture-club th { padding: 0.3rem 0.4rem !important; font-size: 0.8rem !important; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-4">
        <?php if (empty($todos_torneos)): ?>
            <div class="alert alert-warning">No hay torneos cargados.</div>
        <?php else: ?>
            <form method="get" class="mb-4" id="form-fixture">
                <div class="d-flex flex-wrap align-items-end gap-3">
                    <div>
                        <label class="form-label small mb-1">Torneo</label>
                        <select name="torneo_id" class="form-select form-select-sm" style="max-width: 220px;" onchange="this.form.submit()">
                            <?php foreach ($todos_torneos_orden as $t): ?>
                                <option value="<?php echo (int)$t['id']; ?>" <?php echo ($torneo_mostrar && (int)$torneo_mostrar['id'] === (int)$t['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($torneo_mostrar): ?>
                    <div>
                        <label class="form-label small mb-1">División</label>
                        <select name="zona_fixture" class="form-select form-select-sm" style="max-width: 200px;" id="sel_zona_fixture" onchange="document.cookie='fadi_division='+this.value+';path=/;max-age=31536000;SameSite=Lax'; this.form.submit();">
                            <option value="">Seleccionar división...</option>
                            <?php foreach ($zonas as $zona): ?>
                                <option value="<?php echo $zona['id']; ?>" <?php echo ($zona_fixture_default && (int)$zona['id'] === (int)$zona_fixture_default) ? 'selected' : ''; ?>>
                                    División <?php echo htmlspecialchars($zona['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($zona_fixture_completo && !empty($fixture_completo) && !empty($clubes_zona)): ?>
                    <div>
                        <label class="form-label small mb-1">Club</label>
                        <select name="club_fixture" class="form-select form-select-sm" style="max-width: 280px;" onchange="this.form.submit()">
                            <option value="">Todos los partidos (por fecha)</option>
                            <?php foreach ($clubes_zona as $c): ?>
                                <option value="<?php echo $c['id']; ?>" <?php echo (isset($_GET['club_fixture']) && (int)$_GET['club_fixture'] === (int)$c['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </form>

            <?php if (!$torneo_mostrar): ?>
            <div class="alert alert-info">Seleccioná un torneo para ver su fixture.</div>
            <?php elseif ($zona_fixture_completo && !empty($fixture_completo)): ?>
                <?php if (empty($fixture_por_club)): ?>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <h4 class="h5 mb-0 flex-grow-1 text-center">División <?php echo htmlspecialchars($zona_fixture_completo['nombre']); ?><?php if ($torneo_mostrar): ?> – <?php echo htmlspecialchars($torneo_mostrar['nombre'] ?? ''); ?><?php endif; ?></h4>
                    <button type="button" class="btn btn-outline-primary btn-sm no-print" onclick="window.print();" title="Abrir diálogo para imprimir o guardar como PDF">
                        📄 Exportar / Imprimir PDF
                    </button>
                </div>
                <?php endif; ?>

                <?php if (!empty($fixture_por_club)): ?>
                    <?php
                    $club_seleccionado = null;
                    if (isset($_GET['club_fixture']) && (int)$_GET['club_fixture'] > 0) {
                        foreach ($clubes_zona as $c) {
                            if ((int)$c['id'] === (int)$_GET['club_fixture']) {
                                $club_seleccionado = $c;
                                break;
                            }
                        }
                    }
                    $club_seleccionado_nombre = $club_seleccionado ? $club_seleccionado['nombre'] : '';
                    $club_seleccionado_escudo = $club_seleccionado && !empty($club_seleccionado['escudo']) ? $club_seleccionado['escudo'] : '';
                    ?>
                    <div class="d-flex flex-wrap align-items-center justify-content-end gap-2 mb-3">
                        <button type="button" class="btn btn-outline-primary btn-sm no-print" onclick="window.print();" title="Abrir diálogo para imprimir o guardar como PDF">
                            📄 Exportar / Imprimir PDF
                        </button>
                    </div>
                    <?php if ($club_seleccionado_nombre || $club_seleccionado_escudo): ?>
                    <div class="encabezado-pdf-club">
                        <?php if ($club_seleccionado_escudo): ?><img src="<?php echo htmlspecialchars($club_seleccionado_escudo); ?>" alt=""><?php endif; ?>
                        <h4 class="mb-0">Fixture – <?php echo htmlspecialchars($club_seleccionado_nombre); ?></h4>
                    </div>
                    <?php endif; ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover tabla-fixture-club">
                            <thead class="table-dark">
                                <tr>
                                    <th>Fecha</th>
                                    <th>Equipo local</th>
                                    <th>Equipo visitante</th>
                                    <th>Dirección de juego (local)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fixture_por_club as $row): ?>
                                    <tr>
                                        <td>
                                            <strong>Fecha <?php echo $row['numero_fecha']; ?></strong><?php if (!empty($row['fecha_partido'])): ?> <span class="text-muted small"><?php echo date('d/m/Y', strtotime($row['fecha_partido'])); ?></span><?php endif; ?>
                                        </td>
                                        <td title="<?php echo htmlspecialchars($row['local_nombre']); ?>">
                                            <?php if ($row['local_nombre'] === $club_seleccionado_nombre): ?>
                                                <strong><?php echo htmlspecialchars($row['local_nombre']); ?></strong>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($row['local_nombre']); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td title="<?php echo htmlspecialchars($row['visitante_nombre']); ?>">
                                            <?php if ($row['visitante_nombre'] === $club_seleccionado_nombre): ?>
                                                <strong><?php echo htmlspecialchars($row['visitante_nombre']); ?></strong>
                                            <?php else: ?>
                                                <?php echo htmlspecialchars($row['visitante_nombre']); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="direccion-cell" style="min-width: 180px;"><?php echo htmlspecialchars($row['local_direccion'] ?: '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif (isset($_GET['club_fixture']) && (int)$_GET['club_fixture'] > 0 && empty($fixture_por_club)): ?>
                    <div class="alert alert-info">No hay partidos para el club seleccionado.</div>
                <?php endif; ?>

                <?php if (empty($fixture_por_club)): ?>
                <div class="row g-3 row-fixture-general">
                    <?php foreach ($fixture_completo as $numero_fecha => $fecha_data): ?>
                        <div class="col-lg-4 col-md-6 col-sm-12">
                            <div class="card fecha-card shadow-sm">
                                <div class="fecha-header">
                                    <h6 class="mb-0"><strong>Fecha <?php echo $numero_fecha; ?></strong><?php if (!empty($fecha_data['fecha_partido'])): ?> <small class="opacity-75"><?php echo date('d/m/Y', strtotime($fecha_data['fecha_partido'])); ?></small><?php endif; ?></h6>
                                </div>
                                <div class="card-body p-2">
                                    <div class="partidos-container">
                                        <?php 
                                        $partidos_normales = [];
                                        $partidos_libre = [];
                                        foreach ($fecha_data['partidos'] as $partido) {
                                            $local_es_libre = isset($partido['local_nombre']) && strpos(strtoupper(trim($partido['local_nombre'])), 'LIBRE') === 0;
                                            $visitante_es_libre = isset($partido['visitante_nombre']) && strpos(strtoupper(trim($partido['visitante_nombre'])), 'LIBRE') === 0;
                                            if ($local_es_libre || $visitante_es_libre) {
                                                $partidos_libre[] = $partido;
                                            } else {
                                                $partidos_normales[] = $partido;
                                            }
                                        }
                                        foreach ($partidos_normales as $partido): ?>
                                            <div class="partido-item">
                                                <div class="equipo-nombre-local" title="<?php echo htmlspecialchars($partido['local_nombre']); ?>">
                                                    <span class="text-truncate"><?php echo htmlspecialchars($partido['local_nombre']); ?></span>
                                                </div>
                                                <div class="vs-separator">
                                                    <?php if (!empty($partido['local_escudo'])): ?><img src="<?php echo htmlspecialchars($partido['local_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                    <span>VS</span>
                                                    <?php if (!empty($partido['visitante_escudo'])): ?><img src="<?php echo htmlspecialchars($partido['visitante_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                </div>
                                                <div class="equipo-nombre-visitante" title="<?php echo htmlspecialchars($partido['visitante_nombre']); ?>">
                                                    <span class="text-truncate"><?php echo htmlspecialchars($partido['visitante_nombre']); ?></span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php foreach ($partidos_libre as $partido):
                                            $local_es_libre = strpos(strtoupper(trim($partido['local_nombre'])), 'LIBRE') === 0;
                                            $equipo_rival = $local_es_libre ? $partido['visitante_nombre'] : $partido['local_nombre'];
                                            $escudo_rival = $local_es_libre ? ($partido['visitante_escudo'] ?? '') : ($partido['local_escudo'] ?? '');
                                        ?>
                                            <div class="partido-item partido-vs-libre">
                                                <div class="equipo-libre-texto" style="grid-column: 1 / -1; text-align: center; padding: 0.35rem; border-bottom: 1px solid #e9ecef; color: #dc3545; font-weight: 600; font-size: 0.8rem;">
                                                    <?php if (!empty($escudo_rival)): ?><img src="<?php echo htmlspecialchars($escudo_rival); ?>" alt="" class="escudo-partido" style="width: 24px; height: 24px; object-fit: contain; margin-right: 6px;" loading="lazy"><?php endif; ?>
                                                    <?php echo htmlspecialchars($equipo_rival); ?> LIBRE
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php elseif ($zona_fixture_completo && empty($fixture_completo)): ?>
                <div class="alert alert-warning">
                    No hay partidos cargados para la División <?php echo htmlspecialchars($zona_fixture_completo['nombre']); ?>.
                </div>
            <?php else: ?>
                <div class="alert alert-info">Selecciona una división para ver su fixture.</div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer class="border-top mt-4 py-3"><div class="container text-center text-muted small"><?php echo SITE_NAME; ?></div></footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
