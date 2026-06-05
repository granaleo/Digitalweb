<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/TorneosHelper.php';

requireAuth();
if (!esAdmin() && !tienePermiso('clubes')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';
if (isset($_GET['msg']) && $_GET['msg'] === 'fichaje_baja') {
    $mensaje = 'Fichaje dado de baja.';
    $tipo_mensaje = 'success';
}

// Verificar tablas de fichaje
$tablas_fichaje_ok = false;
$r1 = $db->query("SHOW TABLES LIKE 'personas'");
$r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
if ($r1 && $r1->num_rows > 0 && $r2 && $r2->num_rows > 0) {
    $tablas_fichaje_ok = true;
}

// Torneos activos y torneo seleccionado (GET torneo_id o predeterminado entre activos)
$torneos_activos = [];
$torneo_activo = null;
if ($tablas_fichaje_ok) {
    $order_t = 'año DESC, id DESC';
    $chk_pr = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
    if ($chk_pr && $chk_pr->num_rows > 0) {
        $order_t = 'principal DESC, ' . $order_t;
    }
    $rt = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_t");
    if ($rt) {
        while ($row = $rt->fetch_assoc()) {
            $torneos_activos[] = $row;
        }
    }
    $torneo_id_get = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
    if ($torneo_id_get > 0) {
        foreach ($torneos_activos as $t) {
            if ((int)$t['id'] === $torneo_id_get) {
                $torneo_activo = $t;
                break;
            }
        }
    }
    if (!$torneo_activo && !empty($torneos_activos)) {
        $principal = getTorneoPrincipal();
        if ($principal) {
            $pid = (int)$principal['id'];
            foreach ($torneos_activos as $t) {
                if ((int)$t['id'] === $pid) {
                    $torneo_activo = $t;
                    break;
                }
            }
        }
        if (!$torneo_activo) {
            $torneo_activo = $torneos_activos[0];
        }
    }
}

$torneo_id_actual = $torneo_activo ? (int)$torneo_activo['id'] : 0;

/** Query string con torneo (y opcional club) para enlaces */
function clubes_fichados_qs($torneo_id, $club_id = 0) {
    $q = ['torneo_id' => (int)$torneo_id];
    if ($club_id > 0) {
        $q['club_id'] = (int)$club_id;
    }
    return '?' . http_build_query($q);
}

$club_id = isset($_GET['club_id']) ? (int)$_GET['club_id'] : 0;

// POST: Baja de fichaje (solo admin)
if (esAdmin() && $tablas_fichaje_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrar_fichaje'])) {
    $fichaje_id = (int)($_POST['fichaje_id'] ?? 0);
    $tid_post = (int)($_POST['torneo_id'] ?? 0);
    $torneo_baja = null;
    if ($tid_post > 0) {
        foreach ($torneos_activos as $t) {
            if ((int)$t['id'] === $tid_post) {
                $torneo_baja = $t;
                break;
            }
        }
    }
    if (!$torneo_baja && $torneo_activo) {
        $torneo_baja = $torneo_activo;
    }
    if ($fichaje_id > 0 && $torneo_baja) {
        $tid_b = (int)$torneo_baja['id'];
        $r_bf = $db->query("SELECT f.id, f.club_id, p.nombre, p.apellido, c.nombre as club_nom, f.funcion 
            FROM fichajes_torneo f 
            INNER JOIN personas p ON f.persona_id = p.id 
            LEFT JOIN clubes c ON f.club_id = c.id 
            WHERE f.id = $fichaje_id AND f.torneo_id = $tid_b AND f.activo = 1 LIMIT 1");
        if ($r_bf && $r_bf->num_rows > 0) {
            $row_bf = $r_bf->fetch_assoc();
            $ent_bf = $row_bf['nombre'] . ' ' . $row_bf['apellido'] . ' - ' . ($row_bf['club_nom'] ?? '') . ' (' . $row_bf['funcion'] . ')';
            if ($db->query("DELETE FROM fichajes_torneo WHERE id = $fichaje_id")) {
                auditLog('baja', 'fichaje', $ent_bf, "Torneo ID $tid_b");
                $club_redir = (int)$row_bf['club_id'];
                header('Location: clubes_fichados.php?torneo_id=' . $tid_b . '&club_id=' . $club_redir . '&msg=fichaje_baja');
                exit;
            }
        }
    }
}

// Vista detalle: listado de fichados de un club
$club_detalle = null;
$fichados_lista = [];
if ($club_id > 0 && $tablas_fichaje_ok && $torneo_activo) {
    $r = $db->query("SELECT id, nombre FROM clubes WHERE id = $club_id LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $club_detalle = $r->fetch_assoc();
        $tid = (int)$torneo_activo['id'];
        $sql = "SELECT f.id as fichaje_id, f.funcion, f.categoria_id, f.numero_camiseta,
                p.id as persona_id, p.nombre, p.apellido, p.dni, p.fecha_nacimiento,
                cat.nombre as categoria_nombre, cat.año_nacimiento as categoria_año
                FROM fichajes_torneo f
                INNER JOIN personas p ON f.persona_id = p.id
                LEFT JOIN categorias cat ON f.categoria_id = cat.id
                WHERE f.torneo_id = $tid AND f.club_id = $club_id AND f.activo = 1
                AND f.funcion IN ('jugador','delegado','representante')
                ORDER BY f.funcion, COALESCE(cat.año_nacimiento, 9999) ASC, p.apellido, p.nombre";
        $res = $db->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $fichados_lista[] = $row;
            }
        }
    }
}

// Vista principal: cuadros por división
$por_division = [];
if (!$club_detalle && $tablas_fichaje_ok && $torneo_activo) {
    $tid = (int)$torneo_activo['id'];
    $zonas = [];
    $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $tid AND activa = 1 ORDER BY nombre");
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas[] = $z;
        }
    }
    foreach ($zonas as $zona) {
        $zid = (int)$zona['id'];
        $clubes_zona = [];
        $sql = "SELECT c.id, c.nombre, c.escudo 
                FROM equipos_torneo et 
                INNER JOIN clubes c ON et.club_id = c.id 
                WHERE et.torneo_id = $tid AND et.zona_id = $zid AND et.activo = 1 AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
                ORDER BY c.nombre";
        $rc = $db->query($sql);
        if ($rc) {
            while ($c = $rc->fetch_assoc()) {
                $cid = (int)$c['id'];
                $rep = $db->query("SELECT COUNT(*) as n FROM fichajes_torneo WHERE torneo_id = $tid AND club_id = $cid AND funcion = 'representante' AND activo = 1");
                $del = $db->query("SELECT COUNT(*) as n FROM fichajes_torneo WHERE torneo_id = $tid AND club_id = $cid AND funcion = 'delegado' AND activo = 1");
                $jug = $db->query("SELECT COUNT(*) as n FROM fichajes_torneo WHERE torneo_id = $tid AND club_id = $cid AND funcion = 'jugador' AND activo = 1");
                $n_rep = ($rep && $row = $rep->fetch_assoc()) ? (int)$row['n'] : 0;
                $n_del = ($del && $row = $del->fetch_assoc()) ? (int)$row['n'] : 0;
                $n_jug = ($jug && $row = $jug->fetch_assoc()) ? (int)$row['n'] : 0;
                $clubes_zona[] = [
                    'id' => $cid,
                    'nombre' => $c['nombre'],
                    'escudo' => $c['escudo'] ?? '',
                    'representantes' => $n_rep,
                    'delegados' => $n_del,
                    'jugadores' => $n_jug,
                ];
            }
        }
        $por_division[] = [
            'zona_id' => $zid,
            'zona_nombre' => $zona['nombre'],
            'clubes' => $clubes_zona,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Fichados por club - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .card-club { transition: transform 0.2s, box-shadow 0.2s; cursor: pointer; }
        .card-club:hover { transform: translateY(-2px); box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.15) !important; }
        .card-club .badge { font-size: 0.85rem; }
        .card-club-logo { width: 40px; height: 40px; object-fit: contain; }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <?php if (!$tablas_fichaje_ok): ?>
            <div class="alert alert-warning">
                Ejecutá el archivo <strong>fichaje_migracion.sql</strong> en la base de datos para usar esta sección.
            </div>
            <a href="clubes.php" class="btn btn-secondary">Volver a Clubes</a>
        <?php elseif (!$torneo_activo): ?>
            <div class="alert alert-warning">
                No hay torneo activo. Activá un torneo desde <a href="torneos.php">Torneos</a>.
            </div>
            <a href="clubes.php" class="btn btn-secondary">Volver a Clubes</a>
        <?php else: ?>

            <?php if ($mensaje): ?>
                <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                    <?php echo htmlspecialchars($mensaje); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (count($torneos_activos) > 1): ?>
                <form method="get" class="row g-2 align-items-end mb-4">
                    <?php if ($club_id > 0): ?>
                        <input type="hidden" name="club_id" value="<?php echo (int)$club_id; ?>">
                    <?php endif; ?>
                    <div class="col-md-6 col-lg-4">
                        <label for="sel_torneo_fichados" class="form-label mb-0">Torneo</label>
                        <select name="torneo_id" id="sel_torneo_fichados" class="form-select" onchange="var f=this.form;var h=f.querySelector('input[name=club_id]');if(h)h.remove();f.submit();">
                            <?php foreach ($torneos_activos as $topt):
                                $es_pr = !empty($topt['principal']);
                            ?>
                                <option value="<?php echo (int)$topt['id']; ?>" <?php echo $torneo_id_actual === (int)$topt['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(trim(($topt['nombre'] ?? '') . ' (' . ($topt['año'] ?? '') . ')') . ($es_pr ? ' — predeterminado' : '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($club_detalle): ?>
                <!-- Vista detalle: listado de fichados del club -->
                <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                    <a href="clubes_fichados.php<?php echo htmlspecialchars(clubes_fichados_qs($torneo_id_actual)); ?>" class="btn btn-outline-secondary">← Volver a Fichados por división</a>
                </div>
                <h2 class="mb-4"><?php echo htmlspecialchars($club_detalle['nombre']); ?> – Fichados (<?php echo htmlspecialchars($torneo_activo['nombre'] ?? ''); ?>)</h2>

                <div class="card">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Apellido y nombre</th>
                                        <th>DNI</th>
                                        <th>Función</th>
                                        <th>Categoría</th>
                                        <?php if (esAdmin()): ?>
                                            <th style="width: 180px;">Acciones</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($fichados_lista as $f): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($f['apellido'] . ', ' . $f['nombre']); ?></td>
                                            <td><?php echo htmlspecialchars($f['dni'] ?? '-'); ?></td>
                                            <td>
                                                <?php
                                                $funciones_label = ['jugador' => 'Jugador', 'delegado' => 'Delegado', 'representante' => 'Representante'];
                                                echo htmlspecialchars($funciones_label[$f['funcion']] ?? $f['funcion']);
                                                ?>
                                            </td>
                                            <td><?php echo $f['funcion'] === 'jugador' ? htmlspecialchars($f['categoria_nombre'] ?? ($f['categoria_año'] ? 'Cat. ' . $f['categoria_año'] : '-')) : '-'; ?></td>
                                            <?php if (esAdmin()): ?>
                                                <td>
                                                    <a href="personas_admin.php?solapa=alta&amp;editar=<?php echo (int)$f['persona_id']; ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('¿Dar de baja este fichaje?');">
                                                        <input type="hidden" name="borrar_fichaje" value="1">
                                                        <input type="hidden" name="torneo_id" value="<?php echo (int)$torneo_id_actual; ?>">
                                                        <input type="hidden" name="fichaje_id" value="<?php echo (int)$f['fichaje_id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Baja</button>
                                                    </form>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php if (empty($fichados_lista)): ?>
                    <p class="text-muted mt-2">No hay fichados cargados para este club en este torneo.</p>
                <?php endif; ?>

            <?php else: ?>
                <!-- Vista principal: cuadros por división -->
                <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
                    <a href="clubes.php" class="btn btn-outline-secondary">← Volver a Clubes</a>
                </div>
                <h2 class="mb-4">Fichados por club – <?php echo htmlspecialchars($torneo_activo['nombre'] ?? ''); ?></h2>
                <p class="text-muted">Hacé clic en un club para ver el listado de fichados. Solo los usuarios con clave de admin pueden editar o dar de baja.</p>

                <?php foreach ($por_division as $div): ?>
                    <h5 class="mt-4 mb-3">División <?php echo htmlspecialchars($div['zona_nombre']); ?></h5>
                    <div class="row g-3">
                        <?php foreach ($div['clubes'] as $c): ?>
                            <div class="col-md-6 col-lg-4 col-xl-3">
                                <a href="clubes_fichados.php<?php echo htmlspecialchars(clubes_fichados_qs($torneo_id_actual, (int)$c['id'])); ?>" class="text-decoration-none text-dark">
                                    <div class="card card-club h-100 shadow-sm">
                                        <div class="card-body d-flex align-items-center justify-content-between gap-2">
                                            <div>
                                                <h6 class="card-title mb-2"><?php echo htmlspecialchars($c['nombre']); ?></h6>
                                                <div class="d-flex flex-nowrap gap-2">
                                                    <span class="badge bg-secondary">Rep. <?php echo $c['representantes']; ?></span>
                                                    <span class="badge bg-info">Del. <?php echo $c['delegados']; ?></span>
                                                    <span class="badge bg-success">Jug. <?php echo $c['jugadores']; ?></span>
                                                </div>
                                            </div>
                                            <?php if (!empty($c['escudo'])): ?>
                                                <img src="<?php echo htmlspecialchars($c['escudo']); ?>" alt="Escudo <?php echo htmlspecialchars($c['nombre']); ?>" class="card-club-logo ms-2">
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (empty($div['clubes'])): ?>
                        <p class="text-muted small">No hay clubes en esta división para el torneo seleccionado.</p>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if (empty($por_division)): ?>
                    <div class="alert alert-info">No hay divisiones con clubes en el torneo seleccionado.</div>
                <?php endif; ?>
            <?php endif; ?>

        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
