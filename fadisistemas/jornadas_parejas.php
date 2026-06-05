<?php
/**
 * Página suelta (sin enlaces en el sitio): próxima fecha por división, cruces “parejos”
 * por posición y puntos netos en la tabla general (no por categoría del partido).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TorneosHelper.php';
require_once __DIR__ . '/includes/fadi_partidazos.php';
require_once __DIR__ . '/includes/fadi_division_colores.php';
require_once __DIR__ . '/includes/fixture_comparativa_categorias.php';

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
$torneo_nombre = (string) ($torneo_activo['nombre'] ?? '');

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

$categorias_comparativa = [];
$r_catc = $db->query('SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC');
if ($r_catc) {
    while ($c = $r_catc->fetch_assoc()) {
        $categorias_comparativa[] = $c;
    }
}

$zona_sel = isset($_GET['zona_id']) ? (int) $_GET['zona_id'] : 0;
if ($zona_sel > 0 && !in_array($zona_sel, $zonas_ids_valid, true)) {
    $zona_sel = 0;
}
$cat_sel = isset($_GET['categoria_id']) ? (int) $_GET['categoria_id'] : 0;
if ($cat_sel > 0 && !in_array($cat_sel, $cat_ids_valid, true)) {
    $cat_sel = 0;
}
$puesto_desde = isset($_GET['puesto_desde']) ? (int) $_GET['puesto_desde'] : 1;
$puesto_hasta = isset($_GET['puesto_hasta']) ? (int) $_GET['puesto_hasta'] : 10;
$dif_pts = isset($_GET['dif_pts']) ? (int) $_GET['dif_pts'] : 8;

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
        'usar_tabla_general' => true,
    ]);
}
$filas = $calc['filas'];
$info_fechas = $calc['info_fechas'];

$escudos_por_equipo = [];
$eq_ids = [];
foreach ($filas as $fr) {
    $eq_ids[] = (int) ($fr['equipo_local_id'] ?? 0);
    $eq_ids[] = (int) ($fr['equipo_visitante_id'] ?? 0);
}
$eq_ids = array_values(array_unique(array_filter($eq_ids)));
if ($eq_ids !== []) {
    $in = implode(',', $eq_ids);
    $r_esc = $db->query("SELECT e.id, COALESCE(NULLIF(TRIM(c.escudo), ''), '') AS escudo
        FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id IN ($in)");
    if ($r_esc) {
        while ($er = $r_esc->fetch_assoc()) {
            $escudos_por_equipo[(int) $er['id']] = (string) ($er['escudo'] ?? '');
        }
    }
}

$filas_por_zona = [];
foreach ($filas as $f) {
    $zid = (int) ($f['zona_id'] ?? 0);
    if (!isset($filas_por_zona[$zid])) {
        $filas_por_zona[$zid] = [];
    }
    $filas_por_zona[$zid][] = $f;
}
$zona_ids_grupo = array_keys($filas_por_zona);
usort($zona_ids_grupo, static function ($a, $b) use ($filas_por_zona) {
    $fa = $filas_por_zona[$a][0];
    $fb = $filas_por_zona[$b][0];

    return fadi_partidazos_clave_orden_division(
        (string) ($fa['zona_nombre'] ?? ''),
        (string) ($fa['zona_corta'] ?? ''),
        $a
    ) <=> fadi_partidazos_clave_orden_division(
        (string) ($fb['zona_nombre'] ?? ''),
        (string) ($fb['zona_corta'] ?? ''),
        $b
    );
});
foreach ($filas_por_zona as $zid => &$lista) {
    usort($lista, static function ($x, $y) {
        $cx = (string) ($x['categoria_anio'] ?? '');
        $cy = (string) ($y['categoria_anio'] ?? '');
        if ($cx !== $cy) {
            if (ctype_digit($cx) && ctype_digit($cy)) {
                return (int) $cx <=> (int) $cy;
            }

            return strcmp($cx, $cy);
        }
        $d = ((int) ($x['dif_pts'] ?? 0)) <=> ((int) ($y['dif_pts'] ?? 0));
        if ($d !== 0) {
            return $d;
        }

        return strcmp((string) ($x['local_nombre'] ?? ''), (string) ($y['local_nombre'] ?? ''));
    });
}
unset($lista);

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
    <title>Jornadas parejas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .jp-hero { background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff; border-radius: 0.75rem; padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; box-shadow: 0 8px 32px rgba(30, 58, 95, 0.22); }
        .jp-hero h1 { font-size: 1.35rem; font-weight: 700; letter-spacing: 0.04em; margin: 0 0 0.35rem 0; }
        .jornada-pareja-card-wrap { max-width: 520px; }
        /* Filtros (misma base que partidazos) */
        .partidazos-filtros .form-label { display: block; font-size: 0.78rem; font-weight: 600; margin-bottom: 0.28rem; color: #495057; line-height: 1.25; }
        .partidazos-filtros .form-select { display: block; max-width: none !important; }
        .partidazos-filtros .partidazos-filtro-torneo-col .form-select,
        .partidazos-filtros .partidazos-filtro-select-cap .form-select { width: 100% !important; }
        .partidazos-filtros .partidazos-filtro-divcat .form-select { width: 100% !important; }
        .partidazos-filtros .partidazos-filtro-divcat { display: grid; grid-template-columns: max-content; justify-items: stretch; width: max-content; max-width: 100%; }
        @media (max-width: 991.98px) {
            .partidazos-filtros .partidazos-filtro-divcat { display: block; width: 100%; min-width: 0; }
        }
        @media (max-width: 991.98px) {
            .partidazos-filtros-main.row { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.38rem 0.32rem; margin-left: 0; margin-right: 0; align-items: end; }
            .partidazos-filtros-main.row > * { padding-left: 0; padding-right: 0; width: auto; max-width: none; }
            .partidazos-filtros-main .partidazos-filtro-torneo-col { grid-column: 1 / 3; grid-row: 1; }
            .partidazos-filtros-main .partidazos-filtros-line--top { display: contents; }
            .partidazos-filtros-main .partidazos-filtros-line--top .partidazos-filtro-slot:nth-child(1) { grid-column: 3; grid-row: 1; min-width: 0; }
            .partidazos-filtros-main .partidazos-filtros-line--top .partidazos-filtro-slot:nth-child(2) { grid-column: 4; grid-row: 1; min-width: 0; }
            .partidazos-filtros-main .partidazos-filtros-line--bot { display: contents; }
            .partidazos-filtros-main .partidazos-filtros-line--bot .partidazos-filtro-slot:nth-child(1) { grid-column: 1; grid-row: 2; min-width: 0; }
            .partidazos-filtros-main .partidazos-filtros-line--bot .partidazos-filtro-slot:nth-child(2) { grid-column: 2; grid-row: 2; min-width: 0; }
            .partidazos-filtros-main .partidazos-filtros-line--bot .partidazos-filtro-slot:nth-child(3) { grid-column: 3; grid-row: 2; min-width: 0; }
            .partidazos-filtros-main .partidazos-filtros-accion { grid-column: 4; grid-row: 2; align-self: end; padding-top: 0; }
            .partidazos-filtros-main .partidazos-filtros-accion .btn { width: 100%; min-width: 0; padding-left: 0.35rem; padding-right: 0.35rem; font-size: 0.78rem; }
            .partidazos-filtros-main .partidazos-filtro-torneo-col .form-label { font-size: 0.62rem; margin-bottom: 0.12rem; }
            .partidazos-filtros-main .partidazos-filtro-torneo-col .form-select,
            .partidazos-filtros-main .partidazos-filtro-slot .form-select { font-size: 0.72rem; padding: 0.18rem 0.24rem; min-height: 2rem; line-height: 1.2; }
            .partidazos-filtros-main .partidazos-filtro-slot .form-label { font-size: 0.62rem; margin-bottom: 0.12rem; }
            .partidazos-filtros-main .partidazos-filtro-select-cap,
            .partidazos-filtros-main .partidazos-filtro-select-cap--dif { max-width: none; width: 100%; }
        }
        @media (min-width: 992px) {
            .partidazos-filtros-line--top, .partidazos-filtros-line--bot { display: contents; }
            .partidazos-filtros-main.row { --bs-gutter-x: 1.35rem; --bs-gutter-y: 0.75rem; align-items: flex-end; row-gap: 0.5rem; }
            .partidazos-filtros-main .partidazos-filtro-slot--pc-ms,
            .partidazos-filtros-main .partidazos-filtros-accion--pc-ms { margin-left: 0.7rem; }
        }
        .partidazos-filtros .partidazos-filtros-accion { padding-top: 1.35rem; }
        @media (min-width: 576px) { .partidazos-filtros .partidazos-filtros-accion { padding-top: 1.45rem; } }
        @media (max-width: 991.98px) { .partidazos-filtros .partidazos-filtros-accion { padding-top: 0.35rem; } }
        @media (min-width: 992px) { .partidazos-filtros-main .partidazos-filtros-accion { padding-top: 0; } }
        .partidazos-filtros .partidazos-filtro-select-cap { max-width: 4.65rem; }
        .partidazos-filtros .partidazos-filtro-select-cap--dif { max-width: 5.35rem; }
        @media (min-width: 576px) {
            .partidazos-filtros .partidazos-filtro-select-cap { max-width: 5rem; }
            .partidazos-filtros .partidazos-filtro-select-cap--dif { max-width: 5.5rem; }
        }
        /* Fixture (como index — LA PRÓXIMA) */
        .fecha-card-index { transition: transform 0.2s, box-shadow 0.2s; }
        .fecha-card-index:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
        .fecha-header-index { background: #1e3a5f; color: #fff; padding: 0.5rem 0.75rem; border-radius: 0.375rem 0.375rem 0 0; font-size: 0.9rem; }
        .fixture-subtitulo-click { background: #1e3a5f; color: #fff; text-align: center; margin: -0.5rem -0.5rem 0.5rem -0.5rem; padding: 0.4rem 0.65rem; font-size: 0.8rem; font-weight: 600; line-height: 1.3; }
        .partidos-proxima-expandibles { display: flex; flex-direction: column; width: 100%; align-items: stretch; }
        .partido-wrap-proxima { width: 100%; border-bottom: 1px solid #e9ecef; }
        .partido-wrap-proxima:last-of-type { border-bottom: none; }
        .partido-fila-vs-expandible { display: grid; grid-template-columns: 1fr auto 1fr; width: 100%; align-items: center; cursor: pointer; user-select: none; background: #f2f5fa; border: none; padding: 0.2rem 0.35rem; margin: 0; font: inherit; box-sizing: border-box; border-radius: 0.35rem; transition: background-color 0.15s ease; }
        .partido-fila-vs-expandible:hover { background: #e6ecf4; }
        .partido-fila-vs-expandible:focus { outline: 2px solid rgba(13,110,253,0.5); outline-offset: -2px; }
        .partido-fila-vs-expandible .fixture-bloque-izq,
        .partido-fila-vs-expandible .fixture-bloque-der { display: flex; align-items: center; gap: 0.35rem; min-width: 0; flex: 1; padding: 0.3rem 0; }
        .partido-fila-vs-expandible .fixture-bloque-izq { justify-content: flex-end; padding-right: 0.15rem; }
        .partido-fila-vs-expandible .fixture-bloque-der { justify-content: flex-start; padding-left: 0.15rem; }
        .partido-fila-vs-expandible .fixture-nombre-club { flex: 1; min-width: 0; font-size: 0.7rem; font-weight: 600; line-height: 1.2; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: normal; overflow-wrap: break-word; }
        .partido-fila-vs-expandible .fixture-nombre-local { text-align: right; }
        .partido-fila-vs-expandible .fixture-nombre-visitante { text-align: left; }
        .partido-fila-vs-expandible .fixture-pts-general { flex-shrink: 0; font-size: 0.72rem; font-weight: 800; font-variant-numeric: tabular-nums; color: #212529; }
        .partido-fila-vs-expandible .vs-separator { padding: 0.35rem 0.25rem; border-bottom: none; font-size: 0.65rem; display: flex; align-items: center; justify-content: center; gap: 0.25rem; font-weight: bold; color: #6c757d; flex-shrink: 0; }
        .partido-fila-vs-expandible .vs-separator .escudo-partido { width: 20px; height: 20px; object-fit: contain; }
        .partido-comparativa-detalle { padding: 0.35rem 0.2rem 0.45rem; background: #f8f9fa; border-top: 1px dashed #dee2e6; }
        .partido-comparativa-sinoptico { width: 100%; table-layout: fixed; border-collapse: separate !important; border-spacing: 0; font-size: 0.65rem; margin-bottom: 0; }
        .partido-comparativa-sinoptico th, .partido-comparativa-sinoptico td { padding: 0.2rem 0.1rem; vertical-align: middle; line-height: 1.25; }
        .partido-comparativa-sinoptico tbody td { min-height: calc(2 * 1.25em + 0.15rem); }
        .partido-comparativa-sinoptico th:first-child, .partido-comparativa-sinoptico td:first-child { width: 28%; text-align: left; }
        .partido-comparativa-sinoptico th:not(:first-child), .partido-comparativa-sinoptico td:not(:first-child) { white-space: nowrap; font-variant-numeric: tabular-nums; text-align: center; }
        .comparativa-sinoptico-leyenda { font-size: 0.6rem; line-height: 1.2; margin-bottom: 0.25rem !important; text-align: center; }
        .partido-comparativa-sinoptico .comparativa-equipo-nombre { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: normal; overflow-wrap: break-word; line-height: 1.25; min-height: calc(2 * 1.25em); font-weight: 700; text-align: left; max-width: 100%; hyphens: manual; }
        .partido-comparativa-sinoptico th.col-pts { border-left: 1px solid #000 !important; border-right: 1px solid #000 !important; border-radius: 0; }
        .partido-comparativa-sinoptico td.col-pts-borde { border-left: 1px solid #000 !important; border-right: 1px solid #000 !important; border-radius: 0 !important; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2); }
        .partido-comparativa-sinoptico td.col-pts-borde.bg-success { background-color: #c5ebd4 !important; color: #0f5132 !important; font-weight: 700 !important; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.55); }
        .partido-comparativa-sinoptico td.col-pts-borde.bg-danger { background-color: #f8d0d8 !important; color: #8b2135 !important; font-weight: 700 !important; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.45); }
        .partido-comparativa-sinoptico td.col-pts-borde.bg-warning { background-color: #fff4cc !important; color: #6d5200 !important; font-weight: 700 !important; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.6); }
        .partido-comparativa-sinoptico tbody td.bg-success:not(.col-pts-borde),
        .partido-comparativa-sinoptico tbody td.bg-danger:not(.col-pts-borde),
        .partido-comparativa-sinoptico tbody td.bg-warning:not(.col-pts-borde) { border-radius: 0.3rem; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.22); }
        .fecha-en-vivo .fecha-header-index { border: 2px solid #28a745; box-shadow: 0 0 0 1px rgba(40,167,69,0.3); }
        .fecha-en-vivo.card { border-color: #28a745; border-width: 1px 1px 1px 1px; }
        .punto-en-vivo { display: inline-block; width: 12px; height: 12px; border-radius: 50%; background: #28a745; margin-left: 6px; vertical-align: middle; animation: jp-titilar 1s ease-in-out infinite; }
        .punto-en-vivo + .texto-en-vivo { margin-left: 2px; font-size: 0.75rem; font-weight: 600; }
        @keyframes jp-titilar { 0%, 100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.5; transform: scale(1.2); } }
        .fecha-header-index .proxima-fecha-badge { font-size: 0.75rem; font-weight: 700; letter-spacing: 0.04em; padding: 0.25em 0.5em; }
        .fecha-header-index .fixture-header-div-letra { font-size: 0.85rem; font-weight: 800; min-width: 1.5rem; text-align: center; padding: 0.15em 0.35em; border-radius: 0.25rem; background: rgba(255, 255, 255, 0.95); color: #1e3a5f; line-height: 1.2; border: 1px solid rgba(255, 255, 255, 0.5); }
        /* Cabecera tarjeta por división: título fijo + letra grande */
        .jp-card-header-inner { display: flex; align-items: center; justify-content: flex-start; gap: 0.85rem; flex-wrap: wrap; }
        .jp-card-header-titulo { font-size: 1.05rem; font-weight: 700; letter-spacing: 0.04em; margin: 0; line-height: 1.2; }
        .fecha-header-index .jp-div-letra-grande {
            font-size: 1.45rem;
            font-weight: 800;
            min-width: 2.65rem;
            line-height: 1.15;
            text-align: center;
            padding: 0.38em 0.55em;
            border-radius: 0.4rem;
            background: rgba(255, 255, 255, 0.95);
            color: #1e3a5f;
            border: 1px solid rgba(255, 255, 255, 0.55);
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.12);
        }
        .jp-card-header-fadi {
            font-size: 1.12rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            color: rgba(255, 255, 255, 0.92);
            line-height: 1.2;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-4">
        <div class="jp-hero">
            <h1>JORNADAS PAREJAS</h1>
            <p class="mb-0 small opacity-90">De la Próxima fecha:</p>
        </div>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">No hay torneo activo para mostrar.</div>
        <?php else: ?>

        <form method="get" action="jornadas_parejas.php" class="card shadow-sm mb-4">
            <div class="card-body row g-3 g-lg-4 partidazos-filtros partidazos-filtros-main">
                <div class="col-12 col-sm-6 col-md-4 col-xl-3 partidazos-filtro-torneo-col">
                    <label class="form-label" for="jp_torneo">Torneo</label>
                    <select id="jp_torneo" name="torneo_id" class="form-select form-select-sm w-100" onchange="this.form.submit()">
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
                            <label class="form-label" for="jp_div"><span class="d-lg-none">Div.</span><span class="d-none d-lg-inline">División</span></label>
                            <select id="jp_div" name="zona_id" class="form-select form-select-sm w-100">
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
                            <label class="form-label" for="jp_cat"><span class="d-lg-none">Cat.</span><span class="d-none d-lg-inline">Categoría</span></label>
                            <select id="jp_cat" name="categoria_id" class="form-select form-select-sm w-100">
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
                        <label class="form-label" for="jp_pdesde"><span class="d-lg-none">Desde</span><span class="d-none d-lg-inline">Puesto desde</span></label>
                        <div class="partidazos-filtro-select-cap">
                            <select id="jp_pdesde" name="puesto_desde" class="form-select form-select-sm w-100">
                                <?php for ($i = 1; $i <= 20; $i++): ?>
                                    <option value="<?php echo $i; ?>"<?php echo $puesto_desde === $i ? ' selected' : ''; ?>><?php echo $i; ?>º</option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="partidazos-filtro-slot partidazos-filtro-slot--pc-ms flex-shrink-0 col-lg-auto">
                        <label class="form-label" for="jp_phasta"><span class="d-lg-none">Hasta</span><span class="d-none d-lg-inline">Puesto hasta</span></label>
                        <div class="partidazos-filtro-select-cap">
                            <select id="jp_phasta" name="puesto_hasta" class="form-select form-select-sm w-100">
                                <?php for ($i = 1; $i <= 20; $i++): ?>
                                    <option value="<?php echo $i; ?>"<?php echo $puesto_hasta === $i ? ' selected' : ''; ?>><?php echo $i; ?>º</option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>
                    <div class="partidazos-filtro-slot partidazos-filtro-slot--pc-ms flex-shrink-0 col-lg-auto">
                        <label class="form-label" for="jp_dif"><span class="d-lg-none">Dif.</span><span class="d-none d-lg-inline">Dif. pts.</span></label>
                        <div class="partidazos-filtro-select-cap partidazos-filtro-select-cap--dif">
                            <select id="jp_dif" name="dif_pts" class="form-select form-select-sm w-100" title="Diferencia máxima en puntos">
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
            <div class="row g-4">
                <?php foreach ($zona_ids_grupo as $zid_grupo):
                    $grp = $filas_por_zona[$zid_grupo];
                    $f0 = $grp[0];
                    $zn = (string) ($f0['zona_nombre'] ?? '');
                    $nf = (int) ($f0['numero_fecha'] ?? 0);
                    $fp = $f0['fecha_partido'] ?? null;
                    $es_hoy_fixture = ($fp !== null && $fp !== '' && (string) $fp === $hoy);
                    /* Un solo renglón por cruce (mismo local/visitante), aunque el partido exista en varias categorías */
                    $agrupados_par = [];
                    foreach ($grp as $f) {
                        $e_loc = (int) ($f['equipo_local_id'] ?? 0);
                        $e_vis = (int) ($f['equipo_visitante_id'] ?? 0);
                        $k = $e_loc . '_' . $e_vis;
                        if (!isset($agrupados_par[$k])) {
                            $agrupados_par[$k] = $f;
                        }
                    }
                    $partidos_normales = [];
                    foreach ($agrupados_par as $f) {
                        $e_loc = (int) ($f['equipo_local_id'] ?? 0);
                        $e_vis = (int) ($f['equipo_visitante_id'] ?? 0);
                        $enf = [
                            'equipo_local_id' => $e_loc,
                            'equipo_visitante_id' => $e_vis,
                            'local_nombre' => (string) ($f['local_nombre'] ?? ''),
                            'visitante_nombre' => (string) ($f['visit_nombre'] ?? ''),
                            'local_escudo' => $escudos_por_equipo[$e_loc] ?? '',
                            'visitante_escudo' => $escudos_por_equipo[$e_vis] ?? '',
                        ];
                        $enf['comparativa_sinoptico'] = fadi_fixture_comparativa_sinoptico_standings(
                            $db,
                            $torneo_id,
                            $zid_grupo,
                            $e_loc,
                            $e_vis,
                            $categorias_comparativa,
                            $enf['local_nombre'],
                            $enf['visitante_nombre'],
                            $torneo_nombre
                        );
                        $partidos_normales[] = $enf;
                    }
                    usort($partidos_normales, static function ($a, $b) {
                        return strcmp((string) ($a['local_nombre'] ?? ''), (string) ($b['local_nombre'] ?? ''));
                    });
                    $lett = fadi_division_letra_para_color($zn);
                    if ($lett === null) {
                        $cmp = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $zn));
                        $ix_fixture_div_letra = $cmp !== '' ? substr($cmp, 0, 1) : '—';
                    } else {
                        $ix_fixture_div_letra = $lett;
                    }
                    $style_letra = fadi_division_style_attr_td($zn);
                    ?>
                <div class="col-12 col-lg-6">
                    <div class="jornada-pareja-card-wrap">
                        <div class="card fecha-card-index shadow-sm<?php echo $es_hoy_fixture ? ' fecha-en-vivo' : ''; ?>">
                            <div class="fecha-header-index px-3 py-2">
                                <div class="jp-card-header-inner">
                                    <span class="jp-card-header-titulo">Jornadas parejas de la fecha Nº <?php echo $nf > 0 ? (int) $nf : '—'; ?></span>
                                    <?php if ($ix_fixture_div_letra !== '' && $ix_fixture_div_letra !== '—'): ?>
                                        <span class="fixture-header-div-letra jp-div-letra-grande align-self-center" title="<?php echo htmlspecialchars($zn !== '' ? $zn : 'División'); ?>"<?php echo $style_letra; ?>><?php echo htmlspecialchars($ix_fixture_div_letra); ?></span>
                                    <?php endif; ?>
                                    <span class="jp-card-header-fadi align-self-center">F.A.D.I.</span>
                                </div>
                            </div>
                            <div class="card-body p-2">
                                <div class="partidos-container-index partidos-proxima-expandibles">
                                    <?php foreach ($partidos_normales as $enfrentamiento): ?>
                                        <div class="partido-wrap-proxima">
                                            <div class="partido-fila-vs-expandible" role="button" tabindex="0" aria-expanded="true">
                                                <?php
                                                $sinHdr = (!empty($enfrentamiento['comparativa_sinoptico']) && is_array($enfrentamiento['comparativa_sinoptico'])) ? $enfrentamiento['comparativa_sinoptico'] : null;
                                                $ptsPl = $sinHdr !== null ? (int) ($sinHdr['pts_primera_local'] ?? 0) : null;
                                                $ptsPv = $sinHdr !== null ? (int) ($sinHdr['pts_primera_visitante'] ?? 0) : null;
                                                ?>
                                                <div class="fixture-bloque-izq">
                                                    <span class="fixture-nombre-club fixture-nombre-local" title="<?php echo htmlspecialchars((string) ($enfrentamiento['local_nombre'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($enfrentamiento['local_nombre'] ?? '')); ?></span>
                                                    <span class="fixture-pts-general" aria-label="PTS generales local"><?php echo $ptsPl !== null ? '(' . (int) $ptsPl . ')' : '—'; ?></span>
                                                </div>
                                                <div class="vs-separator">
                                                    <?php if (!empty($enfrentamiento['local_escudo'])): ?><img src="<?php echo htmlspecialchars((string) $enfrentamiento['local_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                    <span>VS</span>
                                                    <?php if (!empty($enfrentamiento['visitante_escudo'])): ?><img src="<?php echo htmlspecialchars((string) $enfrentamiento['visitante_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                </div>
                                                <div class="fixture-bloque-der">
                                                    <span class="fixture-pts-general" aria-label="PTS generales visitante"><?php echo $ptsPv !== null ? '(' . (int) $ptsPv . ')' : '—'; ?></span>
                                                    <span class="fixture-nombre-club fixture-nombre-visitante" title="<?php echo htmlspecialchars((string) ($enfrentamiento['visitante_nombre'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($enfrentamiento['visitante_nombre'] ?? '')); ?></span>
                                                </div>
                                            </div>
                                            <?php if (!empty($enfrentamiento['comparativa_sinoptico']) && is_array($enfrentamiento['comparativa_sinoptico'])): ?>
                                                <?php $sin = $enfrentamiento['comparativa_sinoptico']; ?>
                                                <div class="partido-comparativa-detalle">
                                                    <p class="small text-muted mb-1 comparativa-sinoptico-leyenda">Puntos de tabla (posiciones netas) comparados por columna.</p>
                                                    <table class="table table-sm mb-0 resultado-sinoptico partido-comparativa-sinoptico">
                                                        <thead>
                                                            <tr>
                                                                <?php foreach ($sin['headers'] as $hi => $h): ?>
                                                                    <?php
                                                                    $thCls = $hi === 0
                                                                        ? 'text-start sinoptico-col-equipo'
                                                                        : (!empty($h['col_pts']) ? 'text-center col-pts sinoptico-col-num' : 'text-center sinoptico-col-num');
                                                                    ?>
                                                                    <th scope="col" class="<?php echo htmlspecialchars($thCls); ?>"<?php if (!empty($h['title'])): ?> title="<?php echo htmlspecialchars((string) $h['title']); ?>"<?php endif; ?>><?php echo htmlspecialchars((string) ($h['label'] ?? '')); ?></th>
                                                                <?php endforeach; ?>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <tr>
                                                                <?php foreach ($sin['local'] as $ci => $cell): ?>
                                                                    <td class="<?php $tdc = trim((string) ($cell['cls'] ?? ''));
                                                                        if ($ci > 0 && !empty($sin['headers'][$ci]['col_pts'])) {
                                                                            $tdc .= ' col-pts-borde';
                                                                        }
                                                                        echo htmlspecialchars(trim($tdc));
                                                                    ?>">
                                                                        <?php if ($ci === 0): ?>
                                                                            <span class="comparativa-equipo-nombre"><?php echo htmlspecialchars((string) ($cell['text'] ?? '')); ?></span>
                                                                        <?php else: ?>
                                                                            <?php echo htmlspecialchars((string) ($cell['text'] ?? '')); ?>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                <?php endforeach; ?>
                                                            </tr>
                                                            <tr>
                                                                <?php foreach ($sin['visitante'] as $ci => $cell): ?>
                                                                    <td class="<?php
                                                                        $tdc = trim((string) ($cell['cls'] ?? ''));
                                                                        if ($ci > 0 && !empty($sin['headers'][$ci]['col_pts'])) {
                                                                            $tdc .= ' col-pts-borde';
                                                                        }
                                                                        echo htmlspecialchars(trim($tdc));
                                                                    ?>">
                                                                        <?php if ($ci === 0): ?>
                                                                            <span class="comparativa-equipo-nombre"><?php echo htmlspecialchars((string) ($cell['text'] ?? '')); ?></span>
                                                                        <?php else: ?>
                                                                            <?php echo htmlspecialchars((string) ($cell['text'] ?? '')); ?>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                <?php endforeach; ?>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php endif; ?>
    </main>

    <footer class="border-top mt-4 py-3"><div class="container text-center text-muted small"><?php echo SITE_NAME; ?></div></footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
    <script>
        document.addEventListener('click', function(e) {
            var expRow = e.target && e.target.closest ? e.target.closest('.partido-fila-vs-expandible') : null;
            if (expRow) {
                var wrap = expRow.closest('.partido-wrap-proxima');
                if (!wrap) return;
                var det = wrap.querySelector('.partido-comparativa-detalle');
                if (!det) return;
                e.preventDefault();
                var abierto = !det.classList.contains('d-none');
                if (abierto) {
                    det.classList.add('d-none');
                    expRow.setAttribute('aria-expanded', 'false');
                } else {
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
    </script>
</body>
</html>
