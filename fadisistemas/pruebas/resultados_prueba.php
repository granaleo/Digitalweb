<?php
/**
 * PRUEBAS: Cargar resultados con guardado optimizado (menos consultas).
 * No modifica los archivos originales. Misma base de datos que resultados.php.
 * Acceso: /pruebas/resultados_prueba.php
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/Database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/audit.php';

requireAuth();
if (!tienePermiso('resultados')) {
    header('Location: ../admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = $_GET['msg'] ?? $_SESSION['resultados_mensaje'] ?? '';
$tipo_mensaje = $_GET['tipo'] ?? $_SESSION['resultados_tipo'] ?? 'info';
if (isset($_SESSION['resultados_mensaje'])) {
    unset($_SESSION['resultados_mensaje'], $_SESSION['resultados_tipo']);
}
$msg_ok = ['guardado' => 'Resultados guardados y tablas actualizadas.', 'borrado' => 'Resultados borrados y tablas actualizadas.'];
$msg_err = ['error_guardar' => 'Error al guardar.', 'error_borrar' => 'Error al borrar.'];
$msg_info = ['nada' => 'No hay resultados para guardar. Completa al menos una categoría.'];
if (isset($msg_ok[$mensaje])) { $mensaje = $msg_ok[$mensaje]; $tipo_mensaje = 'success'; }
elseif (isset($msg_err[$mensaje])) { $mensaje = $msg_err[$mensaje]; $tipo_mensaje = 'danger'; }
elseif (isset($msg_info[$mensaje])) { $mensaje = $msg_info[$mensaje]; $tipo_mensaje = 'warning'; }

$torneo_activo = null;
$result_torneo = $db->query("SELECT * FROM torneos WHERE activo = 1 LIMIT 1");
if ($result_torneo && $result_torneo->num_rows > 0) {
    $torneo_activo = $result_torneo->fetch_assoc();
}

// ——— Guardar resultados (optimizado: solo actualizar partidos en el loop, posiciones una vez al final) ———
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_resultados'])) {
    if (!$torneo_activo) {
        $mensaje = "No hay torneo activo.";
        $tipo_mensaje = "danger";
    } else {
        $zona_id_update = intval($_POST['zona_id'] ?? 0);
        $fecha_id_update = intval($_POST['fecha_id'] ?? 0);
        $equipo_local_id = intval($_POST['equipo_local_id'] ?? 0);
        $equipo_visitante_id = intval($_POST['equipo_visitante_id'] ?? 0);

        if ($zona_id_update == 0 || $fecha_id_update == 0 || $equipo_local_id == 0 || $equipo_visitante_id == 0) {
            $mensaje = "Error: Faltan datos necesarios para actualizar.";
            $tipo_mensaje = "danger";
        } else {
            $ok_delegado = true;
            if (esDelegado()) {
                $delegado_club_id = getDelegadoClubId();
                $check = $db->query("SELECT 1 FROM equipos_torneo el, equipos_torneo ev WHERE el.id = $equipo_local_id AND ev.id = $equipo_visitante_id AND (el.club_id = $delegado_club_id OR ev.club_id = $delegado_club_id) LIMIT 1");
                $ok_delegado = ($check && $check->num_rows > 0);
                if (!$ok_delegado) {
                    $mensaje = "No tienes permiso para cargar resultados de este partido.";
                    $tipo_mensaje = "danger";
                }
            }
            if ($ok_delegado && esDelegado()) {
                $r_ff = $db->query("SELECT id, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id_update AND numero_fecha = $fecha_id_update LIMIT 1");
                if ($r_ff && $r_ff->num_rows > 0) {
                    $row_ff = $r_ff->fetch_assoc();
                    $fp = $row_ff['fecha_partido'] ?? '';
                    if (!$fp || date('Y-m-d', strtotime($fp)) !== date('Y-m-d')) {
                        $mensaje = 'Solo podés cargar resultados de la fecha que se juega hoy.';
                        $tipo_mensaje = 'danger';
                        $ok_delegado = false;
                    }
                }
            }
            if ($ok_delegado) {
                $fecha_fixture_result = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id_update AND numero_fecha = $fecha_id_update LIMIT 1");
                if (!$fecha_fixture_result || $fecha_fixture_result->num_rows == 0) {
                    $mensaje = "Error: No se encontró la fecha del fixture.";
                    $tipo_mensaje = "danger";
                } else {
                    $fecha_fixture_id = $fecha_fixture_result->fetch_assoc()['id'];
                    $db->getConnection()->autocommit(FALSE);
                    try {
                        require_once __DIR__ . '/includes/actualizar_posiciones_optimizado.php';
                        $categorias_result = $db->query("SELECT id FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
                        $categorias_ids = [];
                        while ($cat = $categorias_result->fetch_assoc()) {
                            $categorias_ids[] = $cat['id'];
                        }
                        $algo_guardado = false;
                        // Solo actualizar partidos (sin recalcular posiciones en cada categoría)
                        foreach ($categorias_ids as $categoria_id) {
                            $goles_local_key = 'goles_local_' . $categoria_id;
                            $goles_visitante_key = 'goles_visitante_' . $categoria_id;
                            $goles_local_raw = isset($_POST[$goles_local_key]) ? trim($_POST[$goles_local_key]) : '';
                            $goles_visitante_raw = isset($_POST[$goles_visitante_key]) ? trim($_POST[$goles_visitante_key]) : '';
                            $partido_result = $db->query("SELECT id FROM partidos WHERE torneo_id = {$torneo_activo['id']} AND fecha_fixture_id = $fecha_fixture_id AND zona_id = $zona_id_update AND categoria_id = $categoria_id AND equipo_local_id = $equipo_local_id AND equipo_visitante_id = $equipo_visitante_id LIMIT 1");
                            if ($partido_result && $partido_result->num_rows > 0) {
                                $partido_id = $partido_result->fetch_assoc()['id'];
                                if ($goles_local_raw !== '' && $goles_visitante_raw !== '') {
                                    $goles_local = intval($goles_local_raw);
                                    $goles_visitante = intval($goles_visitante_raw);
                                    if ($goles_local >= 0 && $goles_visitante >= 0) {
                                        $stmt = $db->prepare("UPDATE partidos SET goles_local = ?, goles_visitante = ?, jugado = 1, fecha_carga = NOW() WHERE id = ?");
                                        $stmt->bind_param("iii", $goles_local, $goles_visitante, $partido_id);
                                        if (!$stmt->execute()) throw new Exception("Error al guardar resultado para categoría $categoria_id: " . $stmt->error);
                                        $algo_guardado = true;
                                    }
                                } else {
                                    $stmt = $db->prepare("UPDATE partidos SET goles_local = NULL, goles_visitante = NULL, jugado = 0, fecha_carga = NULL WHERE id = ?");
                                    $stmt->bind_param("i", $partido_id);
                                    if (!$stmt->execute()) throw new Exception("Error al borrar resultado para categoría $categoria_id: " . $stmt->error);
                                    $algo_guardado = true;
                                }
                            }
                        }
                        // Recalcular posiciones UNA vez por categoría (función optimizada)
                        foreach ($categorias_ids as $categoria_id) {
                            actualizarPosicionesOptimizado($db, $torneo_activo['id'], $zona_id_update, $categoria_id);
                        }
                        $db->getConnection()->commit();
                        if ($algo_guardado) {
                            auditLog('modificacion', 'resultados', "Zona $zona_id_update Fecha $fecha_id_update - equipos $equipo_local_id vs $equipo_visitante_id (prueba)", null);
                        }
                        $msg = $algo_guardado ? 'guardado' : 'nada';
                        $url = esDelegado() ? "resultados_prueba.php?msg=" . $msg : "resultados_prueba.php?zona_id=" . $zona_id_update . "&fecha_id=" . $fecha_id_update . "&msg=" . $msg;
                        header("Location: " . $url);
                        exit;
                    } catch (Exception $e) {
                        $db->getConnection()->rollback();
                        $mensaje = "Error: " . $e->getMessage();
                        $tipo_mensaje = "danger";
                    } finally {
                        $db->getConnection()->autocommit(TRUE);
                    }
                }
            }
        }
    }
}

// ——— Borrar resultados (solo admin) ———
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrar_resultados']) && getUsuarioNivel() === 'admin') {
    if (!$torneo_activo) {
        $mensaje = "No hay torneo activo.";
        $tipo_mensaje = "danger";
    } else {
        $zona_id_update = intval($_POST['zona_id'] ?? 0);
        $fecha_id_update = intval($_POST['fecha_id'] ?? 0);
        $equipo_local_id = intval($_POST['equipo_local_id'] ?? 0);
        $equipo_visitante_id = intval($_POST['equipo_visitante_id'] ?? 0);
        if ($zona_id_update == 0 || $fecha_id_update == 0 || $equipo_local_id == 0 || $equipo_visitante_id == 0) {
            $mensaje = "Error: Faltan datos para borrar.";
            $tipo_mensaje = "danger";
        } else {
            $fecha_fixture_result = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id_update AND numero_fecha = $fecha_id_update LIMIT 1");
            if (!$fecha_fixture_result || $fecha_fixture_result->num_rows == 0) {
                $mensaje = "Error: No se encontró la fecha del fixture.";
                $tipo_mensaje = "danger";
            } else {
                $fecha_fixture_id = $fecha_fixture_result->fetch_assoc()['id'];
                $db->getConnection()->autocommit(FALSE);
                try {
                    require_once __DIR__ . '/includes/actualizar_posiciones_optimizado.php';
                    $categorias_result = $db->query("SELECT id FROM categorias WHERE activa = 1");
                    $stmt_clear = $db->prepare("UPDATE partidos SET goles_local = NULL, goles_visitante = NULL, jugado = 0, fecha_carga = NULL WHERE torneo_id = ? AND fecha_fixture_id = ? AND zona_id = ? AND equipo_local_id = ? AND equipo_visitante_id = ?");
                    $stmt_clear->bind_param("iiiii", $torneo_activo['id'], $fecha_fixture_id, $zona_id_update, $equipo_local_id, $equipo_visitante_id);
                    $stmt_clear->execute();
                    while ($cat = $categorias_result->fetch_assoc()) {
                        actualizarPosicionesOptimizado($db, $torneo_activo['id'], $zona_id_update, $cat['id']);
                    }
                    $db->getConnection()->commit();
                    auditLog('baja', 'resultados', "Partido zona $zona_id_update fecha $fecha_id_update (prueba)", "Local ID $equipo_local_id vs Visitante ID $equipo_visitante_id");
                    header("Location: resultados_prueba.php?zona_id=" . $zona_id_update . "&fecha_id=" . $fecha_id_update . "&msg=borrado");
                    exit;
                } catch (Exception $e) {
                    $db->getConnection()->rollback();
                    $mensaje = "Error al borrar: " . $e->getMessage();
                    $tipo_mensaje = "danger";
                } finally {
                    $db->getConnection()->autocommit(TRUE);
                }
            }
        }
    }
}

// ——— Resto igual que resultados.php (filtros, enfrentamientos, HTML) ———
$zona_id = $_GET['zona_id'] ?? null;
$fecha_id = $_GET['fecha_id'] ?? null;
$es_modo_delegado = esDelegado();
$fecha_hoy_delegado = null;
$zona_nombre_delegado = null;
$no_hay_fecha_hoy = false;

if ($es_modo_delegado && $torneo_activo) {
    $delegado_club_id = (int)getDelegadoClubId();
    $hoy = date('Y-m-d');
    $r_hoy = $db->query("SELECT DISTINCT ff.id, ff.zona_id, ff.numero_fecha, ff.fecha_partido FROM fechas_fixture ff INNER JOIN partidos p ON p.fecha_fixture_id = ff.id AND p.zona_id = ff.zona_id INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id WHERE ff.torneo_id = {$torneo_activo['id']} AND ff.fecha_partido IS NOT NULL AND DATE(ff.fecha_partido) = '$hoy' AND (el.club_id = $delegado_club_id OR ev.club_id = $delegado_club_id) ORDER BY ff.zona_id, ff.numero_fecha");
    if ($r_hoy && $r_hoy->num_rows > 0) {
        $row_hoy = $r_hoy->fetch_assoc();
        $zona_id = (int)$row_hoy['zona_id'];
        $fecha_id = (int)$row_hoy['numero_fecha'];
        $fecha_hoy_delegado = !empty($row_hoy['fecha_partido']) ? date('d/m/Y', strtotime($row_hoy['fecha_partido'])) : null;
        $rz = $db->query("SELECT nombre FROM zonas_torneo WHERE id = $zona_id LIMIT 1");
        $zona_nombre_delegado = ($rz && $rz->num_rows > 0) ? $rz->fetch_assoc()['nombre'] : '';
    } else {
        $no_hay_fecha_hoy = true;
        $zona_id = null;
        $fecha_id = null;
    }
}

$zonas = [];
if ($torneo_activo) {
    $result_zonas = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($zona = $result_zonas->fetch_assoc()) $zonas[] = $zona;
}

if (!$es_modo_delegado && $torneo_activo && !$zona_id && !empty($zonas)) {
    $zona_defecto_id = null;
    foreach ($zonas as $z) {
        if (strtoupper(trim($z['nombre'])) === 'A') { $zona_defecto_id = (int)$z['id']; break; }
    }
    if ($zona_defecto_id === null) $zona_defecto_id = (int)$zonas[0]['id'];
    $zona_id = $zona_defecto_id;
}

$categorias_raw = [];
$result_categorias = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
while ($cat = $result_categorias->fetch_assoc()) $categorias_raw[] = $cat;
$orden_carga = [4, 2, 6, 0, 7, 5, 3, 1];
$categorias = [];
foreach ($orden_carga as $idx) {
    if (isset($categorias_raw[$idx])) $categorias[] = $categorias_raw[$idx];
}
for ($i = count($orden_carga); $i < count($categorias_raw); $i++) {
    $categorias[] = $categorias_raw[$i];
}

$fechas = [];
if ($torneo_activo && $zona_id) {
    $result_fechas = $db->query("SELECT id, numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id ORDER BY numero_fecha");
    while ($fecha = $result_fechas->fetch_assoc()) $fechas[] = $fecha;
}

if ($torneo_activo && !$es_modo_delegado && $zona_id && !$fecha_id && !empty($fechas)) {
    $hoy = date('Y-m-d');
    $r_prox = $db->query("SELECT DISTINCT numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id AND fecha_partido IS NOT NULL AND DATE(fecha_partido) > '$hoy' ORDER BY fecha_partido ASC, numero_fecha ASC LIMIT 1");
    if ($r_prox && $r_prox->num_rows > 0) {
        $prox = $r_prox->fetch_assoc();
        $fecha_id = max(1, (int)$prox['numero_fecha'] - 1);
    } else {
        $ultima = end($fechas);
        if ($ultima && isset($ultima['numero_fecha'])) $fecha_id = (int)$ultima['numero_fecha'];
    }
}

$enfrentamientos = [];
if ($torneo_activo && $zona_id && $fecha_id) {
    $fecha_fixture_id = null;
    foreach ($fechas as $fecha) {
        if ($fecha['numero_fecha'] == $fecha_id) { $fecha_fixture_id = $fecha['id']; break; }
    }
    if ($fecha_fixture_id) {
        $filtro_delegado = '';
        if (esDelegado()) {
            $dcid = (int)getDelegadoClubId();
            $filtro_delegado = " AND (el.club_id = $dcid OR ev.club_id = $dcid)";
        }
        $query = "SELECT p.*, el.club_id as local_club_id, cl.nombre as local_nombre, ev.club_id as visitante_club_id, cv.nombre as visitante_nombre, c.nombre as categoria_nombre, c.año_nacimiento FROM partidos p INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id INNER JOIN clubes cl ON el.club_id = cl.id INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id INNER JOIN clubes cv ON ev.club_id = cv.id INNER JOIN categorias c ON p.categoria_id = c.id WHERE p.torneo_id = {$torneo_activo['id']} AND p.zona_id = $zona_id AND p.fecha_fixture_id = $fecha_fixture_id AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%' AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%' $filtro_delegado ORDER BY el.numero_equipo, ev.numero_equipo, c.año_nacimiento ASC";
        $result_partidos = $db->query($query);
        while ($partido = $result_partidos->fetch_assoc()) {
            $key = $partido['equipo_local_id'] . '_' . $partido['equipo_visitante_id'];
            if (!isset($enfrentamientos[$key])) {
                $enfrentamientos[$key] = ['equipo_local_id' => $partido['equipo_local_id'], 'equipo_local_nombre' => $partido['local_nombre'], 'equipo_visitante_id' => $partido['equipo_visitante_id'], 'equipo_visitante_nombre' => $partido['visitante_nombre'], 'partidos' => []];
            }
            $enfrentamientos[$key]['partidos'][$partido['categoria_id']] = $partido;
        }
    }
}
$script_base = 'resultados_prueba.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/../includes/favicon.php'; ?>
    <title>Cargar Resultados (prueba) - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .enfrentamiento-card { margin-bottom: 0.75rem; border: 1px solid #dee2e6; }
        .enfrentamiento-card > form { padding: 0.2rem 0.3rem; }
        .goles-tabla { width: 100%; padding: 0; margin: 0; }
        .goles-tabla thead th { font-size: 0.7rem; font-weight: 600; color: #495057; padding: 0.15rem 0.1rem; text-align: center; border-bottom: 1px solid #dee2e6; }
        .goles-tabla thead th.equipo-th { text-align: left; width: 1%; white-space: nowrap; padding-right: 0.5rem; }
        .categorias-fila { display: grid; grid-template-columns: repeat(var(--num-cat, 8), 1fr); gap: 0.2rem; width: 100%; }
        .categorias-fila .gol-celda { display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .categorias-fila .gol-celda .anio { font-size: 0.8rem; font-weight: 600; color: #495057; margin-bottom: 0.08rem; }
        .categorias-fila input { width: 34px; padding: 0.15rem 0.1rem; font-size: 0.82rem; font-weight: bold; text-align: center; }
        .equipo-row td.equipo-cell { font-weight: bold; font-size: 0.85rem; color: #0d6efd; padding-right: 0.5rem; vertical-align: middle; width: 1%; white-space: nowrap; }
        .equipo-row { padding: 0.08rem 0; border-bottom: 1px solid #eee; }
        .equipo-row:last-child { border-bottom: none; }
        .goles-tabla td { vertical-align: middle; padding: 0.1rem 0; }
        .enfrentamiento-card .card-footer { padding: 0.3rem 0.4rem; }
        .enfrentamiento-card .btn { font-size: 0.875rem; padding: 0.35rem 0.75rem; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="../admin.php"><?php echo SITE_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="../admin.php">Inicio</a>
                <a class="nav-link text-warning" href="resultados_prueba.php">Pruebas resultados</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="alert alert-info mb-3">
            <strong>Modo prueba</strong> — Guardado optimizado (menos consultas a la base). Misma pantalla y datos que <a href="../resultados.php" class="alert-link">resultados.php</a>. Usá esta página para probar; si todo va bien, se puede aplicar al original.
        </div>
        <h1 class="mb-4">Cargar Resultados <small class="text-muted">(prueba)</small></h1>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">No hay torneo activo. Por favor, activa un torneo primero.</div>
        <?php elseif ($es_modo_delegado && $no_hay_fecha_hoy): ?>
            <div class="alert alert-info">Hoy no hay partidos programados para tu club. Solo podés cargar resultados el día en que se juega la fecha.</div>
        <?php else: ?>
            <?php if ($es_modo_delegado && $fecha_hoy_delegado): ?>
            <div class="alert alert-success mb-3">
                <strong>Cargar resultados - Fecha del día <?php echo htmlspecialchars($fecha_hoy_delegado); ?></strong><br>
                <small class="opacity-75">Solo podés cargar los partidos de tu club que se juegan hoy.</small>
            </div>
            <?php elseif (!$es_modo_delegado): ?>
            <div class="card mb-4">
                <div class="card-header"><h5>Filtros</h5></div>
                <div class="card-body">
                    <form method="GET" action="resultados_prueba.php" class="row g-3">
                        <div class="col-md-4">
                            <label for="zona_id" class="form-label">División</label>
                            <select class="form-select" id="zona_id" name="zona_id" required onchange="this.form.submit()">
                                <option value="">Seleccionar...</option>
                                <?php foreach ($zonas as $zona): ?>
                                    <option value="<?php echo $zona['id']; ?>" <?php echo $zona_id == $zona['id'] ? 'selected' : ''; ?>>División <?php echo $zona['nombre']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($zona_id): ?>
                        <div class="col-md-4">
                            <label for="fecha_id" class="form-label">Fecha</label>
                            <select class="form-select" id="fecha_id" name="fecha_id" required onchange="this.form.submit()">
                                <option value="">Seleccionar...</option>
                                <?php if (empty($fechas)): ?>
                                    <option value="" disabled>No hay fechas disponibles</option>
                                <?php else: ?>
                                    <?php foreach ($fechas as $fecha): ?>
                                        <option value="<?php echo $fecha['numero_fecha']; ?>" <?php echo isset($fecha_id) && $fecha_id == $fecha['numero_fecha'] ? 'selected' : ''; ?>>Fecha <?php echo $fecha['numero_fecha']; ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                            <?php if (empty($fechas)): ?>
                                <small class="text-danger d-block mt-1"><strong>⚠ No hay fechas para esta división.</strong> Cargar fixture desde <a href="../cargar_fixture.php">Cargar fixture</a>.</small>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($enfrentamientos)): ?>
                <div class="mb-3">
                    <h4>Fecha <?php echo $fecha_id; ?> - División <?php
                    $zn = $es_modo_delegado ? $zona_nombre_delegado : '';
                    if (!$zn && $zona_id) { foreach ($zonas as $z) { if ((int)$z['id'] === (int)$zona_id) { $zn = $z['nombre']; break; } } }
                    echo htmlspecialchars($zn);
                    ?></h4>
                </div>
                <div class="row g-2">
                <?php
                $num_categorias = count($categorias);
                $tabbase = 0;
                foreach ($enfrentamientos as $enfrentamiento):
                    // Orden de tab: local cat1 → visitante cat1 → local cat2 → visitante cat2 → … → Guardar → Borrar
                    $tabbase_actual = $tabbase;
                    $tabbase += 2 * $num_categorias + 2;
                ?>
                    <div class="col-lg-6 col-xl-6">
                    <div class="card enfrentamiento-card h-100">
                        <form method="POST">
                            <input type="hidden" name="guardar_resultados" value="1">
                            <input type="hidden" name="zona_id" value="<?php echo $zona_id; ?>">
                            <input type="hidden" name="fecha_id" value="<?php echo $fecha_id; ?>">
                            <input type="hidden" name="equipo_local_id" value="<?php echo $enfrentamiento['equipo_local_id']; ?>">
                            <input type="hidden" name="equipo_visitante_id" value="<?php echo $enfrentamiento['equipo_visitante_id']; ?>">
                            <?php $num_cat = count($categorias); ?>
                            <table class="goles-tabla">
                                <thead>
                                    <tr>
                                        <th class="equipo-th">Equipo</th>
                                        <th><div class="categorias-fila" style="--num-cat: <?php echo $num_cat; ?>"><?php foreach ($categorias as $c): ?><div class="gol-celda"><span class="anio"><?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre']); ?></span></div><?php endforeach; ?></div></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="equipo-row">
                                        <td class="equipo-cell"><?php echo htmlspecialchars($enfrentamiento['equipo_local_nombre']); ?></td>
                                        <td><div class="categorias-fila" style="--num-cat: <?php echo $num_cat; ?>"><?php foreach ($categorias as $idx => $categoria): $partido = isset($enfrentamiento['partidos'][$categoria['id']]) ? $enfrentamiento['partidos'][$categoria['id']] : null; $goles_local = $partido ? $partido['goles_local'] : ''; $tab_local = $tabbase_actual + 1 + $idx * 2; ?><div class="gol-celda"><input type="number" name="goles_local_<?php echo $categoria['id']; ?>" class="form-control form-control-sm" min="0" value="<?php echo ($goles_local !== null && $goles_local !== '') || $goles_local === 0 ? $goles_local : ''; ?>" tabindex="<?php echo $tab_local; ?>"></div><?php endforeach; ?></div></td>
                                    </tr>
                                    <tr class="equipo-row">
                                        <td class="equipo-cell"><?php echo htmlspecialchars($enfrentamiento['equipo_visitante_nombre']); ?></td>
                                        <td><div class="categorias-fila" style="--num-cat: <?php echo $num_cat; ?>"><?php foreach ($categorias as $idx => $categoria): $partido = isset($enfrentamiento['partidos'][$categoria['id']]) ? $enfrentamiento['partidos'][$categoria['id']] : null; $goles_visitante = $partido ? $partido['goles_visitante'] : ''; $tab_visitante = $tabbase_actual + 2 + $idx * 2; ?><div class="gol-celda"><input type="number" name="goles_visitante_<?php echo $categoria['id']; ?>" class="form-control form-control-sm" min="0" value="<?php echo ($goles_visitante !== null && $goles_visitante !== '') || $goles_visitante === 0 ? $goles_visitante : ''; ?>" tabindex="<?php echo $tab_visitante; ?>"></div><?php endforeach; ?></div></td>
                                    </tr>
                                </tbody>
                            </table>
                            <div class="card-footer d-flex gap-2 align-items-center flex-wrap">
                                <button type="submit" class="btn btn-primary" tabindex="<?php echo $tabbase_actual + 2 * $num_categorias + 1; ?>">Guardar Resultados</button>
                        </form>
                        <?php if (getUsuarioNivel() === 'admin'): ?>
                        <form method="POST" class="d-inline ms-auto form-borrar-resultados">
                            <input type="hidden" name="borrar_resultados" value="1">
                            <input type="hidden" name="zona_id" value="<?php echo $zona_id; ?>">
                            <input type="hidden" name="fecha_id" value="<?php echo $fecha_id; ?>">
                            <input type="hidden" name="equipo_local_id" value="<?php echo $enfrentamiento['equipo_local_id']; ?>">
                            <input type="hidden" name="equipo_visitante_id" value="<?php echo $enfrentamiento['equipo_visitante_id']; ?>">
                            <button type="button" class="btn btn-outline-danger btn-confirmar-borrar" tabindex="<?php echo $tabbase_actual + 2 * $num_categorias + 2; ?>">Borrar</button>
                        </form>
                        <?php endif; ?>
                            </div>
                    </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php elseif ($zona_id && $fecha_id): ?>
                <div class="alert alert-info"><?php echo esDelegado() ? 'No hay partidos de tu club en esta zona/fecha.' : 'No hay partidos para esta fecha. Crear el fixture primero.'; ?></div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="modal fade" id="modalConfirmarBorrar" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Confirmar borrado</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">¿Borrar todos los resultados de este enfrentamiento? Las tablas se actualizarán.</div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" id="btnCancelarBorrar" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-danger" id="btnAceptarBorrar">Aceptar</button>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function(){
        var modal = document.getElementById('modalConfirmarBorrar');
        if (!modal) return;
        var formAPedir = null;
        document.querySelectorAll('.btn-confirmar-borrar').forEach(function(btn){
            btn.addEventListener('click', function(){ formAPedir = this.closest('form'); if (formAPedir) new bootstrap.Modal(modal).show(); });
        });
        document.getElementById('btnAceptarBorrar').addEventListener('click', function(){
            if (formAPedir) formAPedir.submit();
            formAPedir = null;
            var m = bootstrap.Modal.getInstance(modal); if (m) m.hide();
        });
    })();
    </script>
</body>
</html>
