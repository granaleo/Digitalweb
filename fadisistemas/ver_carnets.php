<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';

requireAuth();
// Acceso:
// - Admin o usuarios con permiso 'planillas': ven todo.
// - Delegados / representantes (esDelegado()): solo pueden ver carnets de su club.
$es_delegado = esDelegado();
if (!esAdmin() && !$es_delegado && !tienePermiso('planillas')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

// Verificar existencia de tabla personas
$tabla_personas_ok = false;
$r = $db->query("SHOW TABLES LIKE 'personas'");
if ($r && $r->num_rows > 0) {
    $tabla_personas_ok = true;
}

$personas = [];
$busqueda = trim($_GET['busqueda'] ?? '');
$club_id = isset($_GET['club_id']) ? (int)$_GET['club_id'] : 0;
$categoria_id = isset($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0;
$funcion_filtro = isset($_GET['funcion']) ? trim($_GET['funcion']) : '';
$funciones_permitidas = ['jugador', 'jugadora', 'delegado', 'representante', 'presidente', 'secretario', 'arbitro'];
if ($funcion_filtro !== '' && !in_array(strtolower($funcion_filtro), $funciones_permitidas)) {
    $funcion_filtro = '';
}
$pagina = max(1, (int)($_GET['p'] ?? 1));
$por_pagina = 24;
$total_personas = 0;
$total_paginas = 0;

// Torneo activo (por defecto) y lista de torneos
$torneo_activo = null;
$torneo_id_activo = 0;
$delegado_torneo_id = ($es_delegado && function_exists('getDelegadoTorneoId')) ? (int)getDelegadoTorneoId() : 0;

// Para delegados/representantes, usar siempre su torneo asignado.
// Para admin/usuarios, usar el torneo principal (o último activo) por defecto.
if ($delegado_torneo_id > 0) {
    $r = $db->query("SELECT * FROM torneos WHERE id = $delegado_torneo_id LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $torneo_activo = $r->fetch_assoc();
        $torneo_id_activo = (int)$torneo_activo['id'];
    }
} else {
    $torneo_principal = getTorneoPrincipal();
    if ($torneo_principal) {
        $torneo_activo = $torneo_principal;
        $torneo_id_activo = (int)$torneo_activo['id'];
    }
}
$todos_torneos = [];
$rt = $db->query("SELECT id, nombre FROM torneos ORDER BY id DESC");
if ($rt) while ($row = $rt->fetch_assoc()) $todos_torneos[] = $row;

// Torneo seleccionado (GET o activo por defecto)
$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if ($torneo_id <= 0) {
    if ($delegado_torneo_id > 0) {
        $torneo_id = $delegado_torneo_id;
    } elseif ($torneo_id_activo > 0) {
        $torneo_id = $torneo_id_activo;
    }
}
if ($torneo_id > 0 && !$torneo_activo) {
    $r = $db->query("SELECT * FROM torneos WHERE id = $torneo_id LIMIT 1");
    if ($r && $r->num_rows > 0) $torneo_activo = $r->fetch_assoc();
}

// Opciones para filtros según torneo seleccionado
$filtro_clubs = [];
$filtro_categorias = [];
$filtro_funciones = [];
if ($torneo_id > 0) {
    $r = $db->query("SELECT DISTINCT c.id, c.nombre FROM fichajes_torneo f INNER JOIN clubes c ON f.club_id = c.id WHERE f.torneo_id = $torneo_id AND f.activo = 1 ORDER BY c.nombre");
    if ($r) while ($row = $r->fetch_assoc()) $filtro_clubs[] = $row;
    $r = $db->query("SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
    if ($r) while ($row = $r->fetch_assoc()) $filtro_categorias[] = $row;
    $r = $db->query("SELECT DISTINCT funcion FROM fichajes_torneo WHERE torneo_id = $torneo_id AND activo = 1 ORDER BY funcion");
    if ($r) while ($row = $r->fetch_assoc()) $filtro_funciones[] = $row['funcion'];
}

if ($tabla_personas_ok) {
    $where = "p.activo = 1";
    $params = [];
    $join_fichaje = '';
    // Siempre unir con fichajes cuando hay torneo seleccionado:
    // solo queremos mostrar personas fichadas en ese torneo.
    $usa_fichaje = $torneo_id > 0;
    if ($usa_fichaje) {
        $join_fichaje = " INNER JOIN fichajes_torneo f ON f.persona_id = p.id AND f.torneo_id = $torneo_id AND f.activo = 1";
        // Filtro por club:
        // - Si es delegado, siempre su propio club.
        // - Si es admin/usuario con planillas, puede filtrar por cualquier club.
        if ($es_delegado && function_exists('getDelegadoClubId')) {
            $dcid = (int)getDelegadoClubId();
            $where .= " AND f.club_id = $dcid";
            $club_id = $dcid; // reflejar en filtros
        } elseif ($club_id > 0) {
            $where .= " AND f.club_id = $club_id";
        }
        if ($funcion_filtro !== '') {
            $funcion_esc = $db->escape(strtolower($funcion_filtro));
            $where .= " AND f.funcion = '$funcion_esc'";
        }
        if ($categoria_id > 0 && in_array(strtolower($funcion_filtro), ['jugador', 'jugadora'])) {
            $where .= " AND f.categoria_id = $categoria_id";
        }
    }
    if ($busqueda !== '') {
        $where .= " AND (p.nombre LIKE ? OR p.apellido LIKE ? OR p.dni LIKE ?)";
        $q = "%$busqueda%";
        $params = [$q, $q, $q];
    }
    $count_sql = "SELECT COUNT(DISTINCT p.id) FROM personas p $join_fichaje WHERE $where";
    if (!empty($params)) {
        $stmt = $db->prepare($count_sql);
        $stmt->bind_param("sss", $params[0], $params[1], $params[2]);
        $stmt->execute();
        $total_personas = (int)$stmt->get_result()->fetch_row()[0];
    } else {
        $cr = $db->query($count_sql);
        $total_personas = $cr && $cr->num_rows > 0 ? (int)$cr->fetch_row()[0] : 0;
    }
    $total_paginas = $total_personas > 0 ? (int)ceil($total_personas / $por_pagina) : 0;
    $offset = ($pagina - 1) * $por_pagina;
    $limit = $por_pagina;
    $sql = "SELECT p.* FROM personas p $join_fichaje WHERE $where GROUP BY p.id ORDER BY p.apellido, p.nombre LIMIT $limit OFFSET $offset";
    if (!empty($params)) {
        $stmt = $db->prepare($sql);
        $stmt->bind_param("sss", $params[0], $params[1], $params[2]);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $db->query($sql);
    }
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['fichajes'] = [];
            $personas[] = $row;
        }
    }
}

// Un solo query para todos los fichajes del torneo de las personas cargadas
$ids_personas = array_map(function ($p) { return (int)$p['id']; }, $personas);
$fichajes_por_persona = [];
if ($torneo_id && !empty($ids_personas)) {
    $ids_list = implode(',', $ids_personas);
    $sql_f = "SELECT f.persona_id, f.funcion, c.nombre AS club_nombre, c.escudo AS club_escudo, cat.año_nacimiento
              FROM fichajes_torneo f
              LEFT JOIN clubes c ON f.club_id = c.id
              LEFT JOIN categorias cat ON f.categoria_id = cat.id
              WHERE f.torneo_id = $torneo_id AND f.persona_id IN ($ids_list) AND f.activo = 1
              ORDER BY f.persona_id, f.funcion";
    $rf = $db->query($sql_f);
    if ($rf) {
        while ($row = $rf->fetch_assoc()) {
            $pid = (int)$row['persona_id'];
            if (!isset($fichajes_por_persona[$pid])) {
                $fichajes_por_persona[$pid] = [
                    'funcion' => $row['funcion'],
                    'club_nombre' => $row['club_nombre'],
                    'club_escudo' => $row['club_escudo'],
                    'año_nacimiento' => $row['año_nacimiento'],
                ];
            }
        }
    }
}
foreach ($personas as &$p) {
    $p['fichajes'] = $fichajes_por_persona[(int)$p['id']] ?? [];
}
unset($p);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Ver carnets - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-4">Ver carnets</h1>

        <?php if (!$tabla_personas_ok): ?>
            <div class="alert alert-warning">
                La tabla <code>personas</code> no existe. Ejecutá la migración de fichaje para crearla.
            </div>
        <?php else: ?>
            <form method="get" class="mb-4">
                <div class="row g-2 mb-2">
                    <div class="col-12 col-md-6 col-lg-4">
                        <label class="form-label">Buscar persona</label>
                        <input type="text" name="busqueda" class="form-control" placeholder="Apellido, nombre o DNI (busca en el total)" value="<?php echo htmlspecialchars($busqueda); ?>">
                    </div>
                    <input type="hidden" name="p" value="1">
                    <div class="col-12 col-md-3 d-flex align-items-end gap-2">
                        <button type="submit" class="btn btn-primary">Buscar</button>
                        <a href="ver_carnets.php" class="btn btn-outline-secondary">Limpiar</a>
                        <a href="admin.php" class="btn btn-outline-secondary d-md-none btn-volver-admin">Volver</a>
                    </div>
                </div>
                <?php if (count($todos_torneos) > 0): ?>
                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label">Torneo</label>
                        <select name="torneo_id" class="form-select form-select-sm" id="filtroTorneo">
                            <?php foreach ($todos_torneos as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php echo $torneo_id === (int)$t['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label">Club</label>
                        <select name="club_id" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <?php foreach ($filtro_clubs as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo $club_id === (int)$c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['nombre']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label">Función</label>
                        <select name="funcion" class="form-select form-select-sm" id="filtroFuncion">
                            <option value="">Todas</option>
                            <?php foreach ($filtro_funciones as $fn): ?>
                            <option value="<?php echo htmlspecialchars($fn); ?>" <?php echo $funcion_filtro === $fn ? 'selected' : ''; ?>><?php echo htmlspecialchars(ucfirst($fn)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label class="form-label">Categoría</label>
                        <select name="categoria_id" class="form-select form-select-sm" id="filtroCategoria" <?php echo in_array(strtolower($funcion_filtro), ['jugador', 'jugadora']) ? '' : 'disabled'; ?>>
                            <option value="">Todas</option>
                            <?php foreach ($filtro_categorias as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>" <?php echo $categoria_id === (int)$cat['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat['nombre'] ?? $cat['año_nacimiento']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <?php endif; ?>
            </form>

            <?php if (empty($personas)): ?>
                <div class="alert alert-info">
                    No se encontraron personas con ese criterio.
                </div>
            <?php else: ?>
                <?php
                $chunks_carnets = array_chunk($personas, 8);
                $carnet_logo_bcof = '';
                foreach (['logo_bcof.png', 'logo_bcof.jpg', 'logo_bcof.jpeg', 'logo_bcof.webp'] as $_lb) {
                    if (is_file(__DIR__ . '/assets/images/' . $_lb)) {
                        $carnet_logo_bcof = 'assets/images/' . $_lb;
                        break;
                    }
                }
                ?>
                <!-- En móvil: opción de vista planilla de juego -->
                <div class="d-md-none no-print mb-3 p-3 border rounded bg-light" id="boxVistaPlanilla">
                    <div class="form-check mb-2">
                        <input type="checkbox" class="form-check-input" id="vistaPlanilla" autocomplete="off">
                        <label class="form-check-label fw-medium" for="vistaPlanilla">Mostrar carnet para planilla de juego</label>
                    </div>
                    <p class="small text-muted mb-0">Con esta vista podés imprimir un carnet por hoja con foto y QR grandes.</p>
                    <p class="small mb-0 d-none" id="linkVolverVista"><a href="#" class="text-primary" id="btnVolverVista">← Volver a la vista normal</a></p>
                </div>
                <!-- Barra vista planilla: solo visible cuando está activa (sin header, con Volver a admin) -->
                <div class="d-md-none no-print d-none mb-2 p-2 bg-light border rounded" id="barraPlanilla">
                    <a href="admin.php" class="btn btn-outline-primary btn-sm">Volver</a>
                    <a href="#" class="btn btn-link btn-sm" id="btnVolverVistaBarra">← Vista normal</a>
                </div>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print">
                    <p class="mb-0 text-muted">Mostrando <?php echo count($personas); ?> de <?php echo $total_personas; ?> persona(s)</p>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-success" id="btnImprimirFrentes" title="Solo frentes, 8 carnets por hoja"><span class="d-none d-sm-inline">Imprimir </span>Carnets</button>
                        <button type="button" class="btn btn-outline-secondary" id="btnImprimirReversos" title="Una hoja: primeros 8 reversos (2x4); fondo blanco y logo en negro">Imprimir reversos</button>
                    </div>
                </div>
                <style>
                    .carnet-card { 
                        border: 2px solid #1e3a5f; 
                        border-radius: 10px; 
                        background: linear-gradient(135deg, rgba(240,250,255,0.85) 0%, rgba(220,245,255,0.85) 100%), url('uploads/logofondo.png') center center no-repeat;
                        background-size: auto, 60% auto;
                        position: relative;
                    }
                    .carnet-foto { width: 90px; height: 90px; object-fit: cover; border: 2px solid #1e3a5f; border-radius: 6px; }
                    .carnet-foto-placeholder { width: 90px; height: 90px; background: #dee2e6; border: 2px solid #1e3a5f; border-radius: 6px; display: flex; align-items: center; justify-content: center; color: #6c757d; font-size: 0.75rem; }
                    .carnet-qr { width: 120px; height: 120px; border: 2px solid #1e3a5f; border-radius: 6px; }
                    .carnet-nombre { font-weight: 700; color: #1e3a5f; font-size: 1rem; }
                    .carnet-dni { font-size: 0.9rem; color: #333; }
                    .carnet-fecha { font-size: 0.85rem; color: #555; }
                    .carnet-club { font-size: 1.1rem; font-weight: 700; color: #1e3a5f; }
                    .carnet-funcion { font-size: 0.9rem; color: #333; font-weight: 700; }
                    /* Reverso: oculto salvo modo “solo reversos” (misma grilla 2×4 que el frente) */
                    .carnet-bloque-reverso { display: none !important; }
                    .reverso-hoja-fija { display: none !important; }
                    body.impresion-solo-reversos .carnet-bloque-frente { display: none !important; }
                    body.impresion-solo-reversos .carnet-bloque-reverso {
                        display: flex !important;
                        flex-wrap: wrap !important;
                        align-items: stretch !important;
                    }
                    body.impresion-solo-reversos .carnet-bloque-reverso > .carnet-col {
                        display: flex !important;
                        flex-direction: column !important;
                    }
                    body.impresion-solo-reversos .carnet-reverso-card {
                        flex: 1 1 auto !important;
                        width: 100% !important;
                    }
                    /* Una sola hoja de reversos: solo el primer bloque impreso */
                    body.impresion-solo-reversos .carnet-bloque-impresion {
                        display: none !important;
                    }
                    body.impresion-solo-reversos .carnet-bloque-impresion:first-of-type {
                        display: block !important;
                    }
                    .carnet-reverso-card {
                        border: 2px solid #1e3a5f;
                        border-radius: 10px;
                        background: #fff;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        /* Alto acorde al frente: foto + fila club (min 120px) + QR + paddings */
                        min-height: 15.75rem;
                        box-sizing: border-box;
                        position: relative;
                    }
                    .carnet-reverso-logo-centro {
                        display: flex;
                        align-items: flex-start;
                        justify-content: center;
                        width: 100%;
                        flex: 1 1 auto;
                        min-height: 12.5rem;
                        padding: 0.12rem 0.25rem 0.25rem;
                        position: relative;
                    }
                    .carnet-reverso-titulo {
                        width: 100%;
                        text-align: center;
                        font-weight: 700;
                        color: #111;
                        font-size: 0.95rem;
                        line-height: 1.1;
                        white-space: nowrap;
                        overflow: hidden;
                        text-overflow: ellipsis;
                        letter-spacing: 0.01em;
                        margin-bottom: 0.2rem;
                    }
                    .carnet-reverso-logo-bcof {
                        max-width: 50%;
                        max-height: 7.2rem;
                        width: auto;
                        height: auto;
                        object-fit: contain;
                        opacity: 0.22;
                        filter: grayscale(1) brightness(0);
                        -webkit-print-color-adjust: exact;
                        print-color-adjust: exact;
                    }
                    .carnet-reverso-club-box {
                        position: absolute;
                        inset: 0;
                        display: flex;
                        flex-direction: column;
                        align-items: center;
                        justify-content: flex-end;
                        text-align: center;
                        z-index: 2;
                        padding: 0.3rem 0.3rem 0.55rem;
                    }
                    .carnet-reverso-club-label {
                        font-weight: 700;
                        color: #111;
                        font-size: 0.9rem;
                        line-height: 1.1;
                        margin-bottom: 0.2rem;
                    }
                    .carnet-reverso-club-nombre {
                        font-weight: 700;
                        color: #111;
                        font-size: 2rem;
                        line-height: 1.15;
                        max-width: 95%;
                        word-break: break-word;
                    }
                    .carnet-reverso-funcion {
                        margin-top: 0.35rem;
                        font-weight: 700;
                        color: #111;
                        font-size: 1.2rem;
                        line-height: 1.1;
                    }
                    /* Tablet / PC: carnet y QR más grandes; 2 por fila desde lg (ver columna col-lg-6) */
                    @media (min-width: 768px) {
                        .carnet-card { padding: 0.85rem !important; }
                        .carnet-reverso-card { padding: 0.85rem !important; min-height: 17.5rem; }
                        .carnet-reverso-logo-centro { min-height: 14.5rem; }
                        .carnet-reverso-logo-bcof { max-height: 14.25rem; }
                        .carnet-foto, .carnet-foto-placeholder { width: 102px; height: 102px; }
                        .carnet-qr { width: 148px; height: 148px; }
                        .carnet-nombre { font-size: 1.08rem; }
                        .carnet-dni { font-size: 0.95rem; }
                        .carnet-club { font-size: 1.22rem; }
                        .carnet-funcion { font-size: 0.95rem; }
                    }
                    @media (min-width: 992px) {
                        .carnet-foto, .carnet-foto-placeholder { width: 110px; height: 110px; }
                        .carnet-qr { width: 160px; height: 160px; }
                        .carnet-nombre { font-size: 1.12rem; }
                        .carnet-reverso-card { min-height: 19.5rem; }
                        .carnet-reverso-logo-centro { min-height: 16.5rem; }
                        .carnet-reverso-logo-bcof { max-height: 15.5rem; }
                    }
                    /* Vista planilla de juego (móvil): 1 carnet por página, foto = QR, orden: club+escudo → foto → nombre → DNI → QR */
                    .carnet-vista-planilla { display: none; }
                    body.vista-planilla-activa .carnet-vista-normal { display: none !important; }
                    body.vista-planilla-activa .carnet-vista-planilla { display: flex !important; flex-direction: column; align-items: center; padding: 1rem; }
                    body.vista-planilla-activa .navbar { display: none !important; }
                    body.vista-planilla-activa #boxVistaPlanilla { display: none !important; }
                    body.vista-planilla-activa .d-flex.flex-wrap.align-items-center.no-print { display: none !important; }
                    body.vista-planilla-activa form.mb-4 { display: none !important; }
                    body.vista-planilla-activa h1.mb-4 { display: none !important; }
                    #barraPlanilla.d-flex { display: flex !important; align-items: center; gap: 0.5rem; }
                    .carnet-vista-planilla .carnet-planilla-club { display: flex; flex-direction: column; align-items: center; margin-bottom: 0.5rem; }
                    .carnet-vista-planilla .carnet-planilla-escudo { width: 48px; height: 48px; object-fit: contain; margin-bottom: 0.25rem; }
                    .carnet-vista-planilla .carnet-planilla-club-nombre { font-weight: 700; color: #1e3a5f; font-size: 1rem; text-align: center; }
                    .carnet-vista-planilla .carnet-planilla-foto { width: 200px; height: 200px; object-fit: cover; border: 2px solid #1e3a5f; border-radius: 8px; margin-bottom: 0.5rem; }
                    .carnet-vista-planilla .carnet-planilla-foto-placeholder { width: 200px; height: 200px; background: #dee2e6; border: 2px solid #1e3a5f; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #6c757d; font-size: 0.8rem; margin-bottom: 0.5rem; }
                    .carnet-vista-planilla .carnet-planilla-nombre { font-weight: 700; color: #1e3a5f; font-size: 1.1rem; text-align: center; margin-bottom: 0.25rem; }
                    .carnet-vista-planilla .carnet-planilla-dni { font-size: 0.95rem; color: #333; text-align: center; margin-bottom: 0.5rem; }
                    .carnet-vista-planilla .carnet-planilla-funcion { font-weight: 700; font-size: 0.95rem; color: #333; text-align: center; margin-bottom: 0.25rem; }
                    .carnet-vista-planilla .carnet-planilla-categoria { font-size: 0.9rem; color: #555; text-align: center; margin-bottom: 0.75rem; }
                    .carnet-vista-planilla .carnet-planilla-qr { width: 220px; height: 220px; border: 2px solid #1e3a5f; border-radius: 8px; }
                    .carnet-vista-planilla .carnet-planilla-qr-placeholder { width: 220px; height: 220px; background: #dee2e6; border: 2px solid #1e3a5f; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #6c757d; font-size: 0.75rem; }
                    @media (min-width: 768px) {
                        .carnet-vista-planilla { display: none !important; }
                    }
                    @page {
                        size: A4 portrait;
                        margin: 7mm;
                    }
                    @media print {
                        body * { visibility: hidden; }
                        .container, .container * { visibility: visible; }
                        .no-print, .navbar, .alert, .pagination, .btn, form, h1, .d-flex.flex-wrap.no-print { display: none !important; }
                        .container {
                            max-width: none !important;
                            width: 100% !important;
                            margin-top: 0 !important;
                            margin-bottom: 0 !important;
                            padding: 0 !important;
                        }

                        /* Misma geometria fija para frente y reverso */
                        body:not(.vista-planilla-activa):not(.impresion-solo-reversos) .carnet-bloque-frente.row-carnets,
                        body.impresion-solo-reversos .reverso-hoja-fija {
                            display: grid !important;
                            grid-template-columns: repeat(2, 1fr);
                            grid-template-rows: repeat(4, minmax(0, 1fr));
                            gap: 2mm !important;
                            width: 100% !important;
                            height: 268mm !important;
                            max-height: 268mm !important;
                            margin: 0 !important;
                            --bs-gutter-x: 0;
                            --bs-gutter-y: 0;
                            page-break-inside: avoid;
                            break-inside: avoid;
                        }

                        body:not(.vista-planilla-activa):not(.impresion-solo-reversos) .carnet-bloque-frente.row-carnets > .carnet-col,
                        body.impresion-solo-reversos .reverso-hoja-fija > .carnet-col {
                            width: auto !important;
                            max-width: none !important;
                            flex: none !important;
                            padding: 0 !important;
                            margin: 0 !important;
                            display: flex !important;
                            min-height: 0 !important;
                        }

                        /* Frente */
                        .carnet-card {
                            position: relative;
                            break-inside: avoid;
                            box-shadow: none;
                            -webkit-print-color-adjust: exact;
                            print-color-adjust: exact;
                            background: linear-gradient(135deg, rgba(240,250,255,0.55) 0%, rgba(220,245,255,0.55) 100%), url('uploads/logofondo.png') center center no-repeat;
                            background-size: auto, 68% auto;
                            width: 100% !important;
                            height: 100% !important;
                            min-height: 0 !important;
                            max-height: 100% !important;
                            overflow: hidden !important;
                            padding: 1.5mm !important;
                        }
                        body:not(.vista-planilla-activa):not(.impresion-solo-reversos) .carnet-foto,
                        body:not(.vista-planilla-activa):not(.impresion-solo-reversos) .carnet-foto-placeholder { width: 88px !important; height: 88px !important; }
                        body:not(.vista-planilla-activa):not(.impresion-solo-reversos) .carnet-qr { width: 112px !important; height: 112px !important; }
                        body:not(.vista-planilla-activa):not(.impresion-solo-reversos) .carnet-nombre { font-size: 0.95rem !important; }
                        body:not(.vista-planilla-activa):not(.impresion-solo-reversos) .carnet-club { font-size: 1.05rem !important; }
                        body:not(.impresion-solo-reversos) .reverso-hoja-fija,
                        body:not(.impresion-solo-reversos) .carnet-bloque-reverso { display: none !important; }
                        body:not(.impresion-solo-reversos):not(.vista-planilla-activa) .carnet-bloque-impresion {
                            page-break-after: always;
                            break-after: page;
                        }
                        body:not(.impresion-solo-reversos):not(.vista-planilla-activa) .carnet-bloque-impresion:last-child {
                            page-break-after: auto;
                            break-after: auto;
                        }

                        /* Vista planilla movil */
                        body.vista-planilla-activa .carnet-card { break-after: page; min-height: 0; }
                        body.vista-planilla-activa .carnet-card:last-child { break-after: auto; }
                        body.vista-planilla-activa .carnet-bloque-reverso,
                        body.vista-planilla-activa .reverso-hoja-fija { display: none !important; }
                        body.vista-planilla-activa .carnet-bloque-frente {
                            page-break-after: auto !important;
                            break-after: auto !important;
                        }

                        /* Reverso independiente: siempre una hoja fija de 8 */
                        body.impresion-solo-reversos .carnet-bloque-impresion,
                        body.impresion-solo-reversos .carnet-bloque-reverso,
                        body.impresion-solo-reversos .carnet-bloque-frente {
                            display: none !important;
                            visibility: hidden !important;
                        }
                        body.impresion-solo-reversos .reverso-hoja-fija,
                        body.impresion-solo-reversos .reverso-hoja-fija *,
                        body.impresion-solo-reversos .carnet-reverso-card,
                        body.impresion-solo-reversos .carnet-reverso-card * {
                            visibility: visible !important;
                        }
                        body.impresion-solo-reversos .carnet-reverso-card {
                            -webkit-print-color-adjust: exact;
                            print-color-adjust: exact;
                            background: #fff !important;
                            width: 100% !important;
                            height: 100% !important;
                            min-height: 0 !important;
                            max-height: 100% !important;
                            overflow: hidden !important;
                            padding: 1.5mm !important;
                            display: flex !important;
                            flex-direction: column !important;
                            align-items: center !important;
                            justify-content: center !important;
                            border: 2px solid #1e3a5f !important;
                            border-radius: 10px !important;
                        }
                        body.impresion-solo-reversos .carnet-reverso-titulo {
                            font-size: 0.95rem !important;
                            margin-bottom: 0.2rem !important;
                            color: #111 !important;
                            white-space: nowrap !important;
                        }
                        body.impresion-solo-reversos .carnet-reverso-logo-centro {
                            width: 100% !important;
                            height: 100% !important;
                            display: flex !important;
                            align-items: flex-start !important;
                            justify-content: center !important;
                            padding: 0.3mm 1mm 1mm !important;
                        }
                        body.impresion-solo-reversos .carnet-reverso-club-label {
                            font-size: 0.95rem !important;
                            margin-bottom: 0.2rem !important;
                        }
                        body.impresion-solo-reversos .carnet-reverso-club-nombre {
                            font-size: 2.1rem !important;
                            max-width: 95% !important;
                        }
                        body.impresion-solo-reversos .carnet-reverso-funcion {
                            font-size: 1.3rem !important;
                            margin-top: 0.35rem !important;
                        }
                        body.impresion-solo-reversos .carnet-reverso-logo-bcof {
                            max-width: 48% !important;
                            max-height: 31mm !important;
                            width: auto !important;
                            height: auto !important;
                            object-fit: contain !important;
                            opacity: 0.22 !important;
                            filter: grayscale(1) brightness(0) !important;
                            -webkit-print-color-adjust: exact;
                            print-color-adjust: exact;
                        }
                    }
                </style>
                <div class="row g-3 row-carnets reverso-hoja-fija">
                    <?php for ($i = 0; $i < 8; $i++): ?>
                    <?php
                    $slot_persona = $personas[$i] ?? null;
                    $slot_fichaje = is_array($slot_persona) ? ($slot_persona['fichajes'] ?? []) : [];
                    $slot_club = trim((string)($slot_fichaje['club_nombre'] ?? ''));
                    $slot_funcion = trim((string)($slot_fichaje['funcion'] ?? ''));
                    $slot_anio = trim((string)($slot_fichaje['año_nacimiento'] ?? ''));
                    $slot_funcion_up = strtoupper($slot_funcion);
                    $slot_mostrar_anio = ($slot_funcion_up === 'JUGADOR' || $slot_funcion_up === 'JUGADORA') && $slot_anio !== '';
                    ?>
                    <div class="col-12 col-md-6 col-lg-6 carnet-col">
                        <div class="carnet-reverso-card p-2">
                            <?php if ($carnet_logo_bcof !== ''): ?>
                            <div class="carnet-reverso-titulo">Federación Argentina de Deportes Infantiles</div>
                            <div class="carnet-reverso-logo-centro">
                                <img src="<?php echo htmlspecialchars($carnet_logo_bcof); ?>" alt="" class="carnet-reverso-logo-bcof">
                                <div class="carnet-reverso-club-box">
                                    <div class="carnet-reverso-club-label">CLUB:</div>
                                    <div class="carnet-reverso-club-nombre"><?php echo htmlspecialchars($slot_club !== '' ? $slot_club : ''); ?></div>
                                    <?php if ($slot_funcion !== ''): ?>
                                    <div class="carnet-reverso-funcion">
                                        <?php echo htmlspecialchars($slot_funcion_up); ?><?php if ($slot_mostrar_anio): ?> <?php echo htmlspecialchars($slot_anio); ?><?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>
                <?php foreach ($chunks_carnets as $chunk): ?>
                <div class="carnet-bloque-impresion">
                <div class="row g-3 row-carnets carnet-bloque-frente">
                    <?php foreach ($chunk as $p): ?>
                        <?php
                        $dni = trim((string)($p['dni'] ?? ''));
                        $nombre_completo = trim(($p['apellido'] ?? '') . ' ' . ($p['nombre'] ?? ''));
                        $foto_ruta = !empty($p['foto']) ? $p['foto'] : null;
                        $fecha_nac_raw = $p['fecha_nacimiento'] ?? '';
                        $fecha_nac = '';
                        if ($fecha_nac_raw) {
                            $dt = DateTime::createFromFormat('Y-m-d', $fecha_nac_raw);
                            if ($dt) {
                                $fecha_nac = $dt->format('m/d/Y');
                            } else {
                                $fecha_nac = $fecha_nac_raw;
                            }
                        }
                        $fichaje = $p['fichajes'] ?? [];
                        $club = $fichaje['club_nombre'] ?? '';
                        $funcion = $fichaje['funcion'] ?? '';
                        $categoria = '';
                        if (strtoupper($funcion) === 'JUGADOR' || strtoupper($funcion) === 'JUGADORA') {
                            $cat_anio = $fichaje['año_nacimiento'] ?? '';
                            if ($cat_anio) $categoria = 'Categoría ' . $cat_anio;
                        }
                        ?>
                        <div class="col-12 col-md-6 col-lg-6 carnet-col">
                            <div class="carnet-card p-2">
                                <!-- Vista normal (escritorio y móvil por defecto) -->
                                <div class="carnet-vista-normal">
                                    <div class="d-flex gap-2 mb-2">
                                        <div class="flex-shrink-0">
                                            <?php if ($foto_ruta && is_file(__DIR__ . '/' . $foto_ruta)): ?>
                                                <img src="<?php echo htmlspecialchars($foto_ruta); ?>" alt="Foto" class="carnet-foto">
                                            <?php else: ?>
                                                <div class="carnet-foto-placeholder">Sin foto</div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="carnet-nombre"><?php echo htmlspecialchars($nombre_completo); ?></div>
                                            <div class="carnet-dni">DNI: <?php echo htmlspecialchars($dni); ?></div>
                                            <?php if ($fecha_nac): ?>
                                                <div class="carnet-fecha">Nac: <?php echo htmlspecialchars($fecha_nac); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-stretch">
                                        <div class="flex-grow-1 d-flex align-items-center justify-content-center text-center" style="min-height: 120px;">
                                            <div>
                                                <?php if ($club): ?>
                                                    <div class="carnet-club"><?php echo htmlspecialchars($club); ?></div>
                                                <?php endif; ?>
                                                <?php if ($funcion): ?>
                                                    <div class="carnet-funcion">
                                                        <strong><?php echo htmlspecialchars(strtoupper($funcion)); ?></strong>
                                                        <?php if ($categoria): ?> - <?php echo htmlspecialchars($categoria); ?><?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <?php if ($dni !== ''): ?>
                                                <?php
                                                $es_https = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
                                                $url_base = ($es_https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']);
                                                /* URL corta en el QR (menos módulos = más fácil de leer con la cámara). d=DNI, t=torneo */
                                                $q_ver_corta = 'd=' . rawurlencode($dni);
                                                if ($torneo_id > 0) {
                                                    $q_ver_corta .= '&t=' . (int) $torneo_id;
                                                }
                                                $url_verificacion = rtrim($url_base, '/') . '/verificar_carnet.php?' . $q_ver_corta;
                                                /* ecc=L: QR menos denso (sigue sirviendo bien en carnet impreso) */
                                                $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=160x160&ecc=L&margin=8&data=' . rawurlencode($url_verificacion);
                                                ?>
                                                <img src="<?php echo htmlspecialchars($qr_url); ?>" alt="QR" class="carnet-qr">
                                            <?php else: ?>
                                                <div class="carnet-foto-placeholder text-center" style="width:160px;height:160px;font-size:0.65rem;">Sin QR</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <!-- Vista planilla de juego (solo móvil, cuando se activa el checkbox) -->
                                <div class="carnet-vista-planilla">
                                    <?php
                                    $club_escudo = $fichaje['club_escudo'] ?? '';
                                    ?>
                                    <?php if ($club): ?>
                                    <div class="carnet-planilla-club">
                                        <?php if ($club_escudo && is_file(__DIR__ . '/' . $club_escudo)): ?>
                                            <img src="<?php echo htmlspecialchars($club_escudo); ?>" alt="" class="carnet-planilla-escudo">
                                        <?php endif; ?>
                                        <span class="carnet-planilla-club-nombre"><?php echo htmlspecialchars($club); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($foto_ruta && is_file(__DIR__ . '/' . $foto_ruta)): ?>
                                        <img src="<?php echo htmlspecialchars($foto_ruta); ?>" alt="Foto" class="carnet-planilla-foto">
                                    <?php else: ?>
                                        <div class="carnet-planilla-foto-placeholder">Sin foto</div>
                                    <?php endif; ?>
                                    <div class="carnet-planilla-nombre"><?php echo htmlspecialchars($nombre_completo); ?></div>
                                    <div class="carnet-planilla-dni">DNI: <?php echo htmlspecialchars($dni); ?></div>
                                    <?php if ($funcion): ?>
                                        <div class="carnet-planilla-funcion"><?php echo htmlspecialchars(strtoupper($funcion)); ?></div>
                                    <?php endif; ?>
                                    <?php if ($categoria): ?>
                                        <div class="carnet-planilla-categoria"><?php echo htmlspecialchars($categoria); ?></div>
                                    <?php endif; ?>
                                    <?php if ($dni !== ''): ?>
                                        <?php $qr_url_planilla = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&ecc=L&margin=10&data=' . rawurlencode($url_verificacion); ?>
                                        <img src="<?php echo htmlspecialchars($qr_url_planilla); ?>" alt="QR" class="carnet-planilla-qr">
                                    <?php else: ?>
                                        <div class="carnet-planilla-qr-placeholder">Sin QR</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="row g-3 row-carnets carnet-bloque-reverso">
                    <?php foreach ($chunk as $_rev_slot): ?>
                        <div class="col-12 col-md-6 col-lg-6 carnet-col">
                            <div class="carnet-reverso-card p-2">
                                <?php if ($carnet_logo_bcof !== ''): ?>
                                <div class="carnet-reverso-logo-centro">
                                    <img src="<?php echo htmlspecialchars($carnet_logo_bcof); ?>" alt="" class="carnet-reverso-logo-bcof">
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                </div>
                <?php endforeach; ?>
                <?php if ($total_paginas > 1): ?>
                <nav class="mt-4 no-print" aria-label="Paginación">
                    <ul class="pagination justify-content-center flex-wrap">
                        <?php
                        $query_params = [];
                        if ($busqueda !== '') $query_params['busqueda'] = $busqueda;
                        if ($torneo_id > 0) $query_params['torneo_id'] = $torneo_id;
                        if ($club_id > 0) $query_params['club_id'] = $club_id;
                        if ($categoria_id > 0) $query_params['categoria_id'] = $categoria_id;
                        if ($funcion_filtro !== '') $query_params['funcion'] = $funcion_filtro;
                        $base_url = 'ver_carnets.php' . (empty($query_params) ? '' : '?' . http_build_query($query_params));
                        $sep = strpos($base_url, '?') !== false ? '&' : '?';
                        ?>
                        <li class="page-item <?php echo $pagina <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo $pagina <= 1 ? '#' : $base_url . $sep . 'p=' . ($pagina - 1); ?>">Anterior</a>
                        </li>
                        <?php for ($i = max(1, $pagina - 2); $i <= min($total_paginas, $pagina + 2); $i++): ?>
                        <li class="page-item <?php echo $i === $pagina ? 'active' : ''; ?>">
                            <a class="page-link" href="<?php echo $base_url . $sep . 'p=' . $i; ?>"><?php echo $i; ?></a>
                        </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $pagina >= $total_paginas ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?php echo $pagina >= $total_paginas ? '#' : $base_url . $sep . 'p=' . ($pagina + 1); ?>">Siguiente</a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function() {
        var form = document.querySelector('form[method="get"]');
        if (!form) return;
        var filtroFuncion = document.getElementById('filtroFuncion');
        var filtroCategoria = document.getElementById('filtroCategoria');
        var filtroTorneo = document.getElementById('filtroTorneo');
        var filtroClub = form.querySelector('select[name="club_id"]');
        function enviarForm() {
            var p = form.querySelector('input[name="p"]');
            if (p) p.value = '1';
            form.submit();
        }
        if (filtroFuncion && filtroCategoria) {
            filtroFuncion.addEventListener('change', function() {
                var v = (this.value || '').toLowerCase();
                if (v === 'jugador' || v === 'jugadora') {
                    filtroCategoria.disabled = false;
                } else {
                    filtroCategoria.disabled = true;
                    filtroCategoria.value = '';
                }
                enviarForm();
            });
        }
        if (filtroCategoria) {
            filtroCategoria.addEventListener('change', enviarForm);
        }
        if (filtroTorneo) filtroTorneo.addEventListener('change', enviarForm);
        if (filtroClub) filtroClub.addEventListener('change', enviarForm);

        var vistaPlanilla = document.getElementById('vistaPlanilla');
        var linkVolverVista = document.getElementById('linkVolverVista');
        var btnVolverVista = document.getElementById('btnVolverVista');
        var barraPlanilla = document.getElementById('barraPlanilla');
        var btnVolverVistaBarra = document.getElementById('btnVolverVistaBarra');
        if (vistaPlanilla) {
            vistaPlanilla.addEventListener('change', function() {
                document.body.classList.remove('impresion-solo-reversos');
                document.body.classList.toggle('vista-planilla-activa', this.checked);
                if (linkVolverVista) linkVolverVista.classList.toggle('d-none', !this.checked);
                if (barraPlanilla) { barraPlanilla.classList.toggle('d-none', !this.checked); barraPlanilla.classList.toggle('d-flex', this.checked); }
            });
        }
        if (btnVolverVista && vistaPlanilla) {
            btnVolverVista.addEventListener('click', function(e) {
                e.preventDefault();
                vistaPlanilla.checked = false;
                document.body.classList.remove('vista-planilla-activa');
                document.body.classList.remove('impresion-solo-reversos');
                if (linkVolverVista) linkVolverVista.classList.add('d-none');
                if (barraPlanilla) { barraPlanilla.classList.add('d-none'); barraPlanilla.classList.remove('d-flex'); }
            });
        }
        if (btnVolverVistaBarra && vistaPlanilla) {
            btnVolverVistaBarra.addEventListener('click', function(e) {
                e.preventDefault();
                vistaPlanilla.checked = false;
                document.body.classList.remove('vista-planilla-activa');
                document.body.classList.remove('impresion-solo-reversos');
                if (linkVolverVista) linkVolverVista.classList.add('d-none');
                if (barraPlanilla) { barraPlanilla.classList.add('d-none'); barraPlanilla.classList.remove('d-flex'); }
            });
        }
    })();
    (function() {
        var btnFrentes = document.getElementById('btnImprimirFrentes');
        var btnReversos = document.getElementById('btnImprimirReversos');
        if (!btnFrentes && !btnReversos) return;
        if (btnFrentes) {
            btnFrentes.addEventListener('click', function() {
                document.body.classList.remove('impresion-solo-reversos');
                window.print();
            });
        }
        if (btnReversos) {
            btnReversos.addEventListener('click', function() {
                document.body.classList.add('impresion-solo-reversos');
                function limpiarModoReverso() {
                    document.body.classList.remove('impresion-solo-reversos');
                    window.removeEventListener('afterprint', limpiarModoReverso);
                }
                window.addEventListener('afterprint', limpiarModoReverso);
                window.print();
            });
        }
    })();
    </script>
</body>
</html>

