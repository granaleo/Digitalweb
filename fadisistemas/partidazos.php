<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TorneosHelper.php';
require_once __DIR__ . '/includes/fadi_partidazos.php';
require_once __DIR__ . '/includes/fadi_division_colores.php';

$db = Database::getInstance();
$hoy = date('Y-m-d');

$torneo_activo = null;
$torneo_id_get = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($torneo_id_get > 0) {
    $r = $db->query("SELECT * FROM torneos WHERE id = $torneo_id_get AND activo = 1 LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $torneo_activo = $r->fetch_assoc();
    }
}
if (!$torneo_activo) {
    $torneo_activo = getTorneoPredeterminadoIndex($hoy);
}
$torneo_id = $torneo_activo ? (int) $torneo_activo['id'] : 0;

$torneos_activos = [];
$r_tor = $db->query("SELECT id, nombre, año, principal FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC, id DESC");
if ($r_tor) {
    while ($t = $r_tor->fetch_assoc()) {
        $torneos_activos[] = $t;
    }
}

$zonas = [];
if ($torneo_id > 0) {
    $rz = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = $torneo_id AND nombre != 'F' ORDER BY nombre");
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas[] = $z;
        }
    }
}
$zonas_ids_valid = array_map(static function ($z) {
    return (int) $z['id'];
}, $zonas);

[$categorias_all] = fadi_partidazos_categorias_y_contexto($db);
$cat_ids_valid = array_map(static function ($c) {
    return (int) $c['id'];
}, $categorias_all);

$zona_sel = isset($_GET['zona_id']) ? (int) $_GET['zona_id'] : 0;
if ($zona_sel > 0 && !in_array($zona_sel, $zonas_ids_valid, true)) {
    $zona_sel = 0;
}
$cat_sel = isset($_GET['categoria_id']) ? (int) $_GET['categoria_id'] : 0;
if ($cat_sel > 0 && !in_array($cat_sel, $cat_ids_valid, true)) {
    $cat_sel = 0;
}
$puesto_desde = isset($_GET['puesto_desde']) ? (int) $_GET['puesto_desde'] : 1;
$puesto_hasta = isset($_GET['puesto_hasta']) ? (int) $_GET['puesto_hasta'] : 6;
$dif_pts = isset($_GET['dif_pts']) ? (int) $_GET['dif_pts'] : 4;

$calc = ['filas' => [], 'info_fechas' => []];
if ($torneo_id > 0) {
    $calc = fadi_partidazos_calcular($db, [
        'torneo_id' => $torneo_id,
        'zona_id' => $zona_sel,
        'categoria_id' => $cat_sel,
        'puesto_desde' => $puesto_desde,
        'puesto_hasta' => $puesto_hasta,
        'dif_puntos_max' => $dif_pts,
        'hoy' => $hoy,
    ]);
}
$filas = $calc['filas'];
$info_fechas = $calc['info_fechas'];

if (!isset($visitas)) {
    require_once __DIR__ . '/includes/contador_visitas.php';
    $visitas = obtenerVisitas();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>PARTIDAZOS - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .partidazos-hero { background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff; border-radius: 0.75rem; padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; box-shadow: 0 8px 32px rgba(30, 58, 95, 0.22); }
        .partidazos-hero h1 { font-size: 1.35rem; font-weight: 700; letter-spacing: 0.04em; margin: 0 0 0.35rem 0; }
        /* Tabla al ancho mínimo del contenido, alineada a la izquierda de la página */
        .partidazos-table-outer {
            margin-left: 0;
            margin-right: auto;
            width: fit-content;
            max-width: 100%;
        }
        .partidazos-table-wrap.table-responsive {
            width: fit-content;
            max-width: 100%;
        }
        .partidazos-table-wrap {
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(30, 58, 95, 0.12);
            background: #fff;
            border: 1px solid rgba(30, 58, 95, 0.08);
        }
        .table-partidazos {
            font-size: 0.7rem;
            line-height: 1.32;
            margin-bottom: 0;
            width: max-content;
            max-width: 100%;
            table-layout: auto;
            --partidazos-navy: #1e3a5f;
            --partidazos-pts-bg1: #f0f5ff;
            --partidazos-pts-bg2: #e4edfc;
        }
        .table-partidazos thead th,
        .table-partidazos tbody tr.partidazos-subthead th {
            background: linear-gradient(180deg, #243d63 0%, var(--partidazos-navy) 100%);
            color: #fff !important;
            white-space: nowrap;
            font-size: 0.65rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            border: none;
            padding: 0.28rem 0.12rem;
            vertical-align: middle;
            --bs-table-color: #fff;
            box-shadow: none !important;
        }
        .table-partidazos tbody tr.partidazos-subthead {
            border-top: 2px solid rgba(30, 58, 95, 0.35);
        }
        .table-partidazos thead th.partidazos-th-div,
        .table-partidazos tbody tr.partidazos-subthead th.partidazos-th-div {
            width: 5ch;
            text-align: center;
            padding-left: 0.1rem;
            padding-right: 0.1rem;
        }
        .table-partidazos thead th.partidazos-th-cat,
        .table-partidazos tbody tr.partidazos-subthead th.partidazos-th-cat {
            width: 7ch;
            text-align: center;
            padding-left: 0.1rem;
            padding-right: 0.1rem;
        }
        .table-partidazos thead th.partidazos-th-club,
        .table-partidazos tbody tr.partidazos-subthead th.partidazos-th-club {
            width: auto;
            text-align: center;
            padding-left: 0.35rem;
            padding-right: 0.35rem;
        }
        .table-partidazos td { vertical-align: middle; padding: 0.22rem 0.1rem; border-color: #eef1f5; }
        /* Sin !important en fondo: la celda con color de división usa style inline (prioridad). */
        .table-partidazos .partidazos-col-div {
            width: 5ch;
            padding-left: 0.06rem !important;
            padding-right: 0.06rem !important;
            text-align: center;
            font-weight: 800;
            font-size: 0.72rem;
            letter-spacing: -0.02em;
            color: var(--partidazos-navy);
            background: linear-gradient(180deg, #f8fafc 0%, #f1f4f9 100%);
        }
        /* Celda sin pintar: el color va en .fadi-division-celda-tono (encima del inset de Bootstrap). */
        .table-partidazos tbody td.partidazos-col-div.partidazos-col-div--tono {
            font-weight: 800;
            background: transparent !important;
            background-image: none !important;
            box-shadow: none !important;
            --bs-table-accent-bg: transparent;
            --bs-table-bg-state: transparent;
            --bs-table-bg-type: transparent;
        }
        .table-partidazos .fadi-division-celda-tono {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 2.85rem;
            box-sizing: border-box;
            font-weight: 800;
            font-size: 0.72rem;
            letter-spacing: -0.02em;
            line-height: 1.2;
            border-radius: 4px;
            position: relative;
            z-index: 1;
        }
        /* Misma paleta que asignación de árbitros; el inline !important pisa el gradiente */
        .partidazos-div-cuadro {
            display: inline-block;
            border-radius: 0.25rem;
            padding: 0.12rem 0.45rem;
            font-weight: 700;
            font-size: 0.8rem;
            line-height: 1.2;
            vertical-align: middle;
        }
        .table-partidazos .partidazos-col-cat {
            width: 7ch;
            text-align: center;
            font-weight: 700;
            font-size: 0.68rem;
            font-variant-numeric: tabular-nums;
            color: #4a5b73;
            background: linear-gradient(180deg, #fafbfc 0%, #f3f6fa 100%) !important;
            padding-left: 0.06rem !important;
            padding-right: 0.06rem !important;
        }
        .table-partidazos tbody .partidazos-col-pts {
            width: 5.5ch;
            background: linear-gradient(180deg, var(--partidazos-pts-bg1) 0%, var(--partidazos-pts-bg2) 100%) !important;
            color: var(--partidazos-navy);
            font-weight: 800;
            font-size: 0.72rem;
            box-shadow: inset 1px 0 0 rgba(30, 58, 95, 0.08), inset -1px 0 0 rgba(30, 58, 95, 0.08);
            padding-left: 0.06rem !important;
            padding-right: 0.06rem !important;
        }
        .table-partidazos tbody .partidazos-col-pos {
            width: 6ch;
            background: linear-gradient(180deg, var(--partidazos-pts-bg1) 0%, var(--partidazos-pts-bg2) 100%) !important;
            color: var(--partidazos-navy);
            font-weight: 400;
            font-size: 0.72rem;
            box-shadow: inset 1px 0 0 rgba(30, 58, 95, 0.08), inset -1px 0 0 rgba(30, 58, 95, 0.08);
            padding-left: 0.06rem !important;
            padding-right: 0.06rem !important;
        }
        .table-partidazos thead th.partidazos-col-pos,
        .table-partidazos tbody tr.partidazos-subthead th.partidazos-col-pos {
            width: 6ch;
            padding-left: 0.06rem !important;
            padding-right: 0.06rem !important;
            font-weight: 700;
            background: linear-gradient(180deg, #243d63 0%, var(--partidazos-navy) 100%) !important;
            color: #fff !important;
            text-shadow: none;
            box-shadow: none;
        }
        .table-partidazos .partidazos-col-num {
            width: 4.8ch;
            padding-left: 0.05rem !important;
            padding-right: 0.05rem !important;
        }
        .table-partidazos thead th.partidazos-col-num,
        .table-partidazos tbody tr.partidazos-subthead th.partidazos-col-num { width: 4.8ch; }
        .table-partidazos .partidazos-col-dif {
            width: 5.5ch;
            padding-left: 0.05rem !important;
            padding-right: 0.05rem !important;
        }
        .table-partidazos thead th.partidazos-col-dif,
        .table-partidazos tbody tr.partidazos-subthead th.partidazos-col-dif { width: 5.5ch; }
        .table-partidazos thead th.partidazos-col-pts,
        .table-partidazos tbody tr.partidazos-subthead th.partidazos-col-pts {
            width: 5.5ch;
            padding-left: 0.06rem !important;
            padding-right: 0.06rem !important;
            font-weight: 700;
            background: linear-gradient(180deg, #243d63 0%, var(--partidazos-navy) 100%) !important;
            color: #fff !important;
            text-shadow: none;
            box-shadow: none;
        }
        .table-partidazos .partidazos-col-club {
            width: auto;
            max-width: none;
            font-weight: 600;
            font-size: 0.64rem;
            line-height: 1.28;
            color: #2c3747;
            padding-left: 0.35rem !important;
            padding-right: 0.35rem !important;
            white-space: nowrap;
            text-align: left;
        }
        .table-partidazos .partidazos-stat {
            text-align: center;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
            color: #495057;
        }
        .table-partidazos tbody tr.partidazos-fila-local td:not(.partidazos-col-div):not(.partidazos-col-cat) { background: rgba(30, 58, 95, 0.035); }
        .table-partidazos tbody tr.partidazos-fila-visit td:not(.partidazos-col-div):not(.partidazos-col-cat) { background: #fff; }
        .table-partidazos .partidazos-sep td { border: none !important; padding: 0 !important; height: 0; background: transparent !important; }
        .table-partidazos .partidazos-hr { margin: 0.45rem 0; border: 0; border-top: 2px solid rgba(30, 58, 95, 0.22); opacity: 1; }
        /* Filtros: título arriba, desplegable abajo, ancho útil de la celda */
        .partidazos-filtros .form-label {
            display: block;
            font-size: 0.78rem;
            font-weight: 600;
            margin-bottom: 0.28rem;
            color: #495057;
            line-height: 1.25;
        }
        .partidazos-filtros .form-select {
            display: block;
            max-width: none !important;
        }
        .partidazos-filtros .partidazos-filtro-torneo-col .form-select,
        .partidazos-filtros .partidazos-filtro-select-cap .form-select {
            width: 100% !important;
        }
        .partidazos-filtros .partidazos-filtro-divcat .form-select {
            width: 100% !important;
        }
        /* Div/cat: ancho al contenido en PC; en móvil ocupan celda de grilla */
        .partidazos-filtros .partidazos-filtro-divcat {
            display: grid;
            grid-template-columns: max-content;
            justify-items: stretch;
            width: max-content;
            max-width: 100%;
        }
        @media (max-width: 991.98px) {
            .partidazos-filtros .partidazos-filtro-divcat {
                display: block;
                width: 100%;
                min-width: 0;
            }
        }
        /* Móvil: grilla 4×2 — fila1 torneo(2 cols) | div | cat; fila2 desde | hasta | dif | Aplicar */
        @media (max-width: 991.98px) {
            .partidazos-filtros-main.row {
                display: grid;
                grid-template-columns: repeat(4, minmax(0, 1fr));
                gap: 0.38rem 0.32rem;
                margin-left: 0;
                margin-right: 0;
                /* Misma altura de fila y bases alineadas (Torneo vs Div./Cat.) */
                align-items: end;
            }
            .partidazos-filtros-main.row > * {
                padding-left: 0;
                padding-right: 0;
                width: auto;
                max-width: none;
            }
            .partidazos-filtros-main .partidazos-filtro-torneo-col {
                grid-column: 1 / 3;
                grid-row: 1;
            }
            .partidazos-filtros-main .partidazos-filtros-line--top {
                display: contents;
            }
            .partidazos-filtros-main .partidazos-filtros-line--top .partidazos-filtro-slot:nth-child(1) {
                grid-column: 3;
                grid-row: 1;
                min-width: 0;
            }
            .partidazos-filtros-main .partidazos-filtros-line--top .partidazos-filtro-slot:nth-child(2) {
                grid-column: 4;
                grid-row: 1;
                min-width: 0;
            }
            .partidazos-filtros-main .partidazos-filtros-line--bot {
                display: contents;
            }
            .partidazos-filtros-main .partidazos-filtros-line--bot .partidazos-filtro-slot:nth-child(1) {
                grid-column: 1;
                grid-row: 2;
                min-width: 0;
            }
            .partidazos-filtros-main .partidazos-filtros-line--bot .partidazos-filtro-slot:nth-child(2) {
                grid-column: 2;
                grid-row: 2;
                min-width: 0;
            }
            .partidazos-filtros-main .partidazos-filtros-line--bot .partidazos-filtro-slot:nth-child(3) {
                grid-column: 3;
                grid-row: 2;
                min-width: 0;
            }
            .partidazos-filtros-main .partidazos-filtros-accion {
                grid-column: 4;
                grid-row: 2;
                align-self: end;
                padding-top: 0;
            }
            .partidazos-filtros-main .partidazos-filtros-accion .btn {
                width: 100%;
                min-width: 0;
                padding-left: 0.35rem;
                padding-right: 0.35rem;
                font-size: 0.78rem;
            }
            .partidazos-filtros-main .partidazos-filtro-torneo-col .form-label {
                font-size: 0.62rem;
                margin-bottom: 0.12rem;
            }
            .partidazos-filtros-main .partidazos-filtro-torneo-col .form-select,
            .partidazos-filtros-main .partidazos-filtro-slot .form-select {
                font-size: 0.72rem;
                padding: 0.18rem 0.24rem;
                min-height: 2rem;
                line-height: 1.2;
            }
            .partidazos-filtros-main .partidazos-filtro-slot .form-label {
                font-size: 0.62rem;
                margin-bottom: 0.12rem;
            }
            .partidazos-filtros-main .partidazos-filtro-select-cap {
                max-width: none;
                width: 100%;
            }
            .partidazos-filtros-main .partidazos-filtro-select-cap--dif {
                max-width: none;
                width: 100%;
            }
        }
        @media (min-width: 992px) {
            .partidazos-filtros-line--top,
            .partidazos-filtros-line--bot {
                display: contents;
            }
            /* Misma línea de base de los selects; más aire entre columnas */
            .partidazos-filtros-main.row {
                --bs-gutter-x: 1.35rem;
                --bs-gutter-y: 0.75rem;
                align-items: flex-end;
                row-gap: 0.5rem;
            }
            /* Separación extra solo después de División (Torneo–División se deja igual) */
            .partidazos-filtros-main .partidazos-filtro-slot--pc-ms,
            .partidazos-filtros-main .partidazos-filtros-accion--pc-ms {
                margin-left: 0.7rem;
            }
        }
        .partidazos-filtros .partidazos-filtros-accion {
            padding-top: 1.35rem;
        }
        @media (min-width: 576px) {
            .partidazos-filtros .partidazos-filtros-accion { padding-top: 1.45rem; }
        }
        @media (max-width: 991.98px) {
            .partidazos-filtros .partidazos-filtros-accion { padding-top: 0.35rem; }
        }
        @media (min-width: 992px) {
            .partidazos-filtros-main .partidazos-filtros-accion {
                padding-top: 0;
            }
        }
        .partidazos-filtros .partidazos-filtro-select-cap {
            max-width: 4.65rem;
        }
        .partidazos-filtros .partidazos-filtro-select-cap--dif {
            max-width: 5.35rem;
        }
        @media (min-width: 576px) {
            .partidazos-filtros .partidazos-filtro-select-cap { max-width: 5rem; }
            .partidazos-filtros .partidazos-filtro-select-cap--dif { max-width: 5.5rem; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-4">
        <div class="partidazos-hero">
            <h1>PARTIDAZOS</h1>
            <p class="mb-0 small opacity-90">Partidos más parejos de la próxima fecha.</p>
        </div>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">No hay torneo activo para mostrar.</div>
        <?php else: ?>

        <form method="get" action="partidazos.php" class="card shadow-sm mb-4">
            <div class="card-body row g-3 g-lg-4 partidazos-filtros partidazos-filtros-main">
                <div class="col-12 col-sm-6 col-md-4 col-xl-3 partidazos-filtro-torneo-col">
                    <label class="form-label" for="pf_torneo">Torneo</label>
                    <select id="pf_torneo" name="torneo_id" class="form-select form-select-sm w-100" onchange="this.form.submit()">
                        <?php foreach ($torneos_activos as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo $torneo_id === (int) $t['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 partidazos-filtros-line partidazos-filtros-line--top">
                    <div class="partidazos-filtro-slot flex-shrink-0 col-lg-auto">
                        <div class="partidazos-filtro-divcat">
                            <label class="form-label" for="pf_div"><span class="d-lg-none">División</span><span class="d-none d-lg-inline">División</span></label>
                            <select id="pf_div" name="zona_id" class="form-select form-select-sm w-100">
                                <option value="0"<?php echo $zona_sel === 0 ? ' selected' : ''; ?>>Todas</option>
                                <?php foreach ($zonas as $z): ?>
                                    <option value="<?php echo (int) $z['id']; ?>"<?php echo $zona_sel === (int) $z['id'] ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars((string) $z['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="partidazos-filtro-slot partidazos-filtro-slot--pc-ms flex-shrink-0 col-lg-auto">
                        <div class="partidazos-filtro-divcat">
                            <label class="form-label" for="pf_cat"><span class="d-lg-none">Categoría</span><span class="d-none d-lg-inline">Categoría</span></label>
                            <select id="pf_cat" name="categoria_id" class="form-select form-select-sm w-100">
                                <option value="0"<?php echo $cat_sel === 0 ? ' selected' : ''; ?>>todas</option>
                                <?php foreach ($categorias_all as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>"<?php echo $cat_sel === (int) $c['id'] ? ' selected' : ''; ?>>
                                        <?php echo htmlspecialchars(fadi_partidazos_categoria_anio($c)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="col-12 partidazos-filtros-line partidazos-filtros-line--bot">
                    <div class="partidazos-filtro-slot partidazos-filtro-slot--pc-ms flex-shrink-0 col-lg-auto">
                        <label class="form-label" for="pf_pdesde"><span class="d-lg-none">Puesto Desde</span><span class="d-none d-lg-inline">Puesto desde</span></label>
                        <div class="partidazos-filtro-select-cap">
                            <select id="pf_pdesde" name="puesto_desde" class="form-select form-select-sm w-100">
                                <?php for ($i = 1; $i <= 20; $i++): ?>
                                    <option value="<?php echo $i; ?>"<?php echo $puesto_desde === $i ? ' selected' : ''; ?>><?php echo $i; ?>º</option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="partidazos-filtro-slot partidazos-filtro-slot--pc-ms flex-shrink-0 col-lg-auto">
                        <label class="form-label" for="pf_phasta"><span class="d-lg-none">Puesto Hasta</span><span class="d-none d-lg-inline">Puesto hasta</span></label>
                        <div class="partidazos-filtro-select-cap">
                            <select id="pf_phasta" name="puesto_hasta" class="form-select form-select-sm w-100">
                                <?php for ($i = 1; $i <= 20; $i++): ?>
                                    <option value="<?php echo $i; ?>"<?php echo $puesto_hasta === $i ? ' selected' : ''; ?>><?php echo $i; ?>º</option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="partidazos-filtro-slot partidazos-filtro-slot--pc-ms flex-shrink-0 col-lg-auto">
                        <label class="form-label" for="pf_dif"><span class="d-lg-none">Dif. Puntos</span><span class="d-none d-lg-inline">Dif. pts.</span></label>
                        <div class="partidazos-filtro-select-cap partidazos-filtro-select-cap--dif">
                            <select id="pf_dif" name="dif_pts" class="form-select form-select-sm w-100" title="Diferencia máxima en puntos">
                                <?php for ($i = 0; $i <= 10; $i++): ?>
                                    <option value="<?php echo $i; ?>"<?php echo $dif_pts === $i ? ' selected' : ''; ?>><?php echo $i; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-sm-6 col-md-4 col-xl-auto partidazos-filtros-accion partidazos-filtros-accion--pc-ms d-flex align-items-end">
                    <button type="submit" class="btn btn-primary btn-sm">Aplicar</button>
                </div>
            </div>
        </form>

        <?php if ($torneo_id > 0 && $info_fechas === []): ?>
            <div class="alert alert-info mb-3">No hay fecha con partidos pendientes en el ámbito elegido.</div>
        <?php endif; ?>

        <?php if ($filas === [] && $torneo_id > 0 && $info_fechas !== []): ?>
            <div class="alert alert-warning">No hay cruces que cumplan los filtros de puesto y diferencia de puntos.</div>
        <?php endif; ?>

        <?php if ($filas !== []): ?>
            <?php
            $partidazos_colspan = 12;
            ?>
            <div class="partidazos-table-outer">
            <div class="partidazos-table-wrap table-responsive">
                <table class="table table-partidazos mb-0">
                    <thead>
                        <tr>
                            <th class="partidazos-th-div">Div.</th>
                            <th class="partidazos-th-cat">Cat.</th>
                            <th class="partidazos-th-club">Club</th>
                            <th class="partidazos-stat partidazos-col-pts">Pts</th>
                            <th class="partidazos-stat partidazos-col-pos">Pos</th>
                            <th class="partidazos-stat partidazos-col-num">PJ</th>
                            <th class="partidazos-stat partidazos-col-num">PG</th>
                            <th class="partidazos-stat partidazos-col-num">PP</th>
                            <th class="partidazos-stat partidazos-col-num">PE</th>
                            <th class="partidazos-stat partidazos-col-num">GF</th>
                            <th class="partidazos-stat partidazos-col-num">GC</th>
                            <th class="partidazos-stat partidazos-col-dif">Dif</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $partidazos_prev_zona_id = null; ?>
                        <?php foreach ($filas as $row): ?>
                            <?php
                            $zid_cur = (int) ($row['zona_id'] ?? 0);
                            if ($partidazos_prev_zona_id !== null && $zid_cur !== $partidazos_prev_zona_id): ?>
                        <tr class="partidazos-subthead">
                            <th class="partidazos-th-div" scope="col">Div.</th>
                            <th class="partidazos-th-cat" scope="col">Cat.</th>
                            <th class="partidazos-th-club" scope="col">Club</th>
                            <th class="partidazos-stat partidazos-col-pts" scope="col">Pts</th>
                            <th class="partidazos-stat partidazos-col-pos" scope="col">Pos</th>
                            <th class="partidazos-stat partidazos-col-num" scope="col">PJ</th>
                            <th class="partidazos-stat partidazos-col-num" scope="col">PG</th>
                            <th class="partidazos-stat partidazos-col-num" scope="col">PP</th>
                            <th class="partidazos-stat partidazos-col-num" scope="col">PE</th>
                            <th class="partidazos-stat partidazos-col-num" scope="col">GF</th>
                            <th class="partidazos-stat partidazos-col-num" scope="col">GC</th>
                            <th class="partidazos-stat partidazos-col-dif" scope="col">Dif</th>
                        </tr>
                            <?php endif; ?>
                            <?php
                            $zn_row = (string) ($row['zona_nombre'] ?? '');
                            $zc_row = (string) ($row['zona_corta'] ?? '');
                            $texto_div = $zc_row !== '' ? $zc_row : substr($zn_row, 0, 2);
                            $div_tono = fadi_division_tiene_tono($zn_row, $zc_row);
                            $div_cls = 'align-middle partidazos-col-div' . ($div_tono ? ' partidazos-col-div--tono' : '');
                            ?>
                            <tr class="partidazos-fila-equipo partidazos-fila-local">
                                <td rowspan="2" class="<?php echo htmlspecialchars($div_cls); ?>" title="<?php echo htmlspecialchars($zn_row); ?>"><?php echo fadi_division_html_celda_div($zn_row, $zc_row, $texto_div); ?></td>
                                <td rowspan="2" class="align-middle partidazos-col-cat" title="<?php echo htmlspecialchars($row['categoria_etiqueta'] ?? ''); ?>"><?php echo htmlspecialchars($row['categoria_anio'] ?? ''); ?></td>
                                <td class="partidazos-col-club"><?php echo htmlspecialchars($row['local_nombre']); ?></td>
                                <td class="partidazos-stat partidazos-col-pts"><?php echo (int) $row['local_pts']; ?></td>
                                <td class="partidazos-stat partidazos-col-pos"><?php echo (int) $row['local_pos']; ?>º</td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['local_pj']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['local_pg']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['local_pp']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['local_pe']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['local_gf']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['local_gc']; ?></td>
                                <td class="partidazos-stat partidazos-col-dif"><?php echo (int) $row['local_dg']; ?></td>
                            </tr>
                            <tr class="partidazos-fila-equipo partidazos-fila-visit">
                                <td class="partidazos-col-club"><?php echo htmlspecialchars($row['visit_nombre']); ?></td>
                                <td class="partidazos-stat partidazos-col-pts"><?php echo (int) $row['visit_pts']; ?></td>
                                <td class="partidazos-stat partidazos-col-pos"><?php echo (int) $row['visit_pos']; ?>º</td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['visit_pj']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['visit_pg']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['visit_pp']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['visit_pe']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['visit_gf']; ?></td>
                                <td class="partidazos-stat partidazos-col-num"><?php echo (int) $row['visit_gc']; ?></td>
                                <td class="partidazos-stat partidazos-col-dif"><?php echo (int) $row['visit_dg']; ?></td>
                            </tr>
                            <tr class="partidazos-sep">
                                <td colspan="<?php echo (int) $partidazos_colspan; ?>"><hr class="partidazos-hr"></td>
                            </tr>
                        <?php $partidazos_prev_zona_id = $zid_cur; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            </div>
        <?php endif; ?>

        <?php if ($info_fechas !== []): ?>
            <div class="alert alert-secondary py-2 small mt-3 mb-0">
                <strong>Próxima fecha con pendientes</strong> (por división):
                <ul class="mb-0 mt-1 list-unstyled">
                    <?php foreach ($info_fechas as $inf): ?>
                        <?php
                        $zn = (string) ($inf['zona_nombre'] ?? '');
                        $st_div = fadi_division_style_attr_td($zn);
                        ?>
                        <li class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <?php if ($st_div !== ''): ?>
                                <span class="partidazos-div-cuadro"<?php echo $st_div; ?>>Div. <?php echo htmlspecialchars($zn); ?></span>
                            <?php else: ?>
                                <span class="partidazos-div-cuadro bg-secondary text-white">Div. <?php echo htmlspecialchars($zn); ?></span>
                            <?php endif; ?>
                            <span class="text-body">
                                fecha <strong><?php echo (int) $inf['numero_fecha']; ?></strong>
                                <?php if (!empty($inf['fecha_partido'])): ?>
                                    (<?php echo htmlspecialchars((string) $inf['fecha_partido']); ?>)
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <span class="text-muted">Se comparan posiciones y <strong>puntos netos.</strong> sin descuentos.</span>
                <?php if ($cat_sel === 0): ?>
                   
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php endif; ?>
    </main>

    <footer class="border-top mt-4 py-3"><div class="container text-center text-muted small"><?php echo SITE_NAME; ?></div></footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
