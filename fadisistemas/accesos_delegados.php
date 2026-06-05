<?php
/**
 * Gestión de accesos: delegados, representantes y árbitros (DNI + PIN; PIN por defecto = últimos 4 del DNI).
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/acceso_externo_pin.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/TorneosHelper.php';

requireAuth();
if (!esAdmin() && !tienePermiso('accesos_delegados')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';
$puede_editar = esAdmin() || (getUsuarioNivel() && strtolower(getUsuarioNivel()) === 'manager');
$puede_baja = esAdmin();

// Verificar que exista la tabla
$tabla_accesos_existe = true;
$r = $db->query("SHOW TABLES LIKE 'accesos_delegados'");
if (!$r || $r->num_rows === 0) {
    $tabla_accesos_existe = false;
    $mensaje = 'Ejecutá el archivo <strong>accesos_delegados_migracion.sql</strong> en la base de datos.';
    $tipo_mensaje = 'warning';
}

// Acciones POST
if ($tabla_accesos_existe && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['regenerar_todos_pins_dni'])) {
        if (!esAdmin()) {
            $mensaje = 'No tenés permiso para regenerar PINs masivamente.';
            $tipo_mensaje = 'danger';
        } else {
        $res_all = $db->query("
            SELECT a.fichaje_id,
                   REPLACE(REPLACE(REPLACE(COALESCE(p.dni,''),'.',''),' ',''),'-','') AS dni_d
            FROM accesos_delegados a
            INNER JOIN fichajes_torneo f ON f.id = a.fichaje_id AND f.activo = 1
            INNER JOIN personas p ON p.id = f.persona_id
            WHERE a.activo = 1
        ");
        $cuenta = 0;
        if ($res_all) {
            $stmt_up = $db->prepare('UPDATE accesos_delegados SET pin_hash = ? WHERE fichaje_id = ?');
            while ($rw = $res_all->fetch_assoc()) {
                $fid = (int) $rw['fichaje_id'];
                $digits = (string) ($rw['dni_d'] ?? '');
                $hash = acceso_pin_hash_default_para_dni_digitos($digits);
                $stmt_up->bind_param('si', $hash, $fid);
                if ($stmt_up->execute()) {
                    $cuenta++;
                }
            }
        }
        auditLog('modificacion', 'accesos_delegados', 'Masivo', "PIN regenerado (últimos 4 DNI) en $cuenta accesos");
        $mensaje = "Se actualizó el PIN al valor por defecto (últimos 4 dígitos del DNI) en <strong>$cuenta</strong> acceso(s) activo(s).";
        $tipo_mensaje = 'success';
        }
    }

    $fichaje_id = (int)($_POST['fichaje_id'] ?? 0);
    if ($fichaje_id <= 0 && !isset($_POST['regenerar_todos_pins_dni'])) {
        $mensaje = $mensaje ?: 'Datos inválidos.';
        $tipo_mensaje = $tipo_mensaje ?: 'danger';
    } elseif ($fichaje_id > 0) {
        if (isset($_POST['habilitar'])) {
            $rdu = $db->query("
                SELECT REPLACE(REPLACE(REPLACE(COALESCE(p.dni,''),'.',''),' ',''),'-','') AS d
                FROM fichajes_torneo f
                INNER JOIN personas p ON p.id = f.persona_id
                WHERE f.id = $fichaje_id
                LIMIT 1
            ");
            if (!$rdu || $rdu->num_rows === 0) {
                $mensaje = 'No se encontró el DNI de la persona del fichaje.';
                $tipo_mensaje = 'danger';
            } else {
                $d_digits = (string) ($rdu->fetch_assoc()['d'] ?? '');
                $hash = acceso_pin_hash_default_para_dni_digitos($d_digits);
                $existe = $db->query("SELECT id FROM accesos_delegados WHERE fichaje_id = $fichaje_id LIMIT 1");
                if ($existe && $existe->num_rows > 0) {
                    $stmt_h = $db->prepare('UPDATE accesos_delegados SET activo = 1, pin_hash = ? WHERE fichaje_id = ?');
                    $stmt_h->bind_param('si', $hash, $fichaje_id);
                    $stmt_h->execute();
                    auditLog('modificacion', 'accesos_delegados', "Fichaje ID $fichaje_id", 'Acceso habilitado + PIN últimos 4 DNI');
                    $mensaje = 'Acceso habilitado. PIN por defecto: últimos 4 dígitos del DNI.';
                } else {
                    $stmt_h = $db->prepare('INSERT INTO accesos_delegados (fichaje_id, pin_hash, activo) VALUES (?, ?, 1)');
                    $stmt_h->bind_param('is', $fichaje_id, $hash);
                    $stmt_h->execute();
                    auditLog('alta', 'accesos_delegados', "Fichaje ID $fichaje_id", 'Acceso creado con PIN últimos 4 DNI');
                    $mensaje = 'Acceso habilitado. PIN por defecto: últimos 4 dígitos del DNI.';
                }
                $tipo_mensaje = 'success';
            }
        } elseif (isset($_POST['deshabilitar'])) {
            $db->query("UPDATE accesos_delegados SET activo = 0 WHERE fichaje_id = $fichaje_id");
            auditLog('modificacion', 'accesos_delegados', "Fichaje ID $fichaje_id", 'Acceso deshabilitado');
            $mensaje = 'Acceso deshabilitado.';
            $tipo_mensaje = 'success';
        } elseif (isset($_POST['guardar_pin'])) {
            $pin = trim($_POST['pin'] ?? '');
            $rdu = $db->query("
                SELECT REPLACE(REPLACE(REPLACE(COALESCE(p.dni,''),'.',''),' ',''),'-','') AS d
                FROM fichajes_torneo f
                INNER JOIN personas p ON p.id = f.persona_id
                WHERE f.id = $fichaje_id
                LIMIT 1
            ");
            $d_digits = '';
            if ($rdu && $rdu->num_rows > 0) {
                $d_digits = (string) ($rdu->fetch_assoc()['d'] ?? '');
            }
            $existe = $db->query("SELECT id FROM accesos_delegados WHERE fichaje_id = $fichaje_id LIMIT 1");
            if ($existe && $existe->num_rows > 0) {
                if ($pin === '') {
                    $hash = acceso_pin_hash_default_para_dni_digitos($d_digits);
                    $stmt = $db->prepare('UPDATE accesos_delegados SET pin_hash = ? WHERE fichaje_id = ?');
                    $stmt->bind_param('si', $hash, $fichaje_id);
                    $stmt->execute();
                    auditLog('modificacion', 'accesos_delegados', "Fichaje ID $fichaje_id", 'PIN restablecido a últimos 4 DNI');
                    $mensaje = 'PIN restablecido a los últimos 4 dígitos del DNI.';
                } else {
                    $hash = password_hash($pin, PASSWORD_DEFAULT);
                    $stmt = $db->prepare('UPDATE accesos_delegados SET pin_hash = ? WHERE fichaje_id = ?');
                    $stmt->bind_param('si', $hash, $fichaje_id);
                    $stmt->execute();
                    auditLog('modificacion', 'accesos_delegados', "Fichaje ID $fichaje_id", 'PIN personalizado asignado');
                    $mensaje = 'PIN personalizado guardado.';
                }
                $tipo_mensaje = 'success';
            } else {
                if ($pin !== '') {
                    $hash = password_hash($pin, PASSWORD_DEFAULT);
                    $stmt = $db->prepare('INSERT INTO accesos_delegados (fichaje_id, pin_hash, activo) VALUES (?, ?, 1)');
                    $stmt->bind_param('is', $fichaje_id, $hash);
                    if ($stmt->execute()) {
                        auditLog('alta', 'accesos_delegados', "Fichaje ID $fichaje_id", 'Acceso creado con PIN');
                        $mensaje = 'Acceso creado con PIN.';
                        $tipo_mensaje = 'success';
                    } else {
                        $mensaje = 'Error al guardar.';
                        $tipo_mensaje = 'danger';
                    }
                } else {
                    $hash = acceso_pin_hash_default_para_dni_digitos($d_digits);
                    $stmt = $db->prepare('INSERT INTO accesos_delegados (fichaje_id, pin_hash, activo) VALUES (?, ?, 1)');
                    $stmt->bind_param('is', $fichaje_id, $hash);
                    if ($stmt->execute()) {
                        auditLog('alta', 'accesos_delegados', "Fichaje ID $fichaje_id", 'Acceso creado PIN últimos 4 DNI');
                        $mensaje = 'Acceso creado con PIN por defecto (últimos 4 del DNI).';
                        $tipo_mensaje = 'success';
                    } else {
                        $mensaje = 'Error al guardar.';
                        $tipo_mensaje = 'danger';
                    }
                }
            }
        } elseif (isset($_POST['baja']) && $puede_baja) {
            $db->query("UPDATE fichajes_torneo SET activo = 0 WHERE id = $fichaje_id");
            $db->query("UPDATE accesos_delegados SET activo = 0 WHERE fichaje_id = $fichaje_id");
            auditLog('baja', 'fichaje', "Fichaje ID $fichaje_id (delegado/representante/árbitro)", 'Baja desde accesos_delegados');
            $mensaje = 'Fichaje dado de baja. Ya no aparece en el listado y su acceso quedó deshabilitado.';
            $tipo_mensaje = 'success';
        }
    }
}

// Torneos activos y torneo seleccionado (predeterminado: principal)
$torneos_activos = [];
$torneo_id = 0;
$chk_principal_col = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
$tiene_col_principal = ($chk_principal_col && $chk_principal_col->num_rows > 0);
$order_torneos = $tiene_col_principal ? 'principal DESC, año DESC, id DESC' : 'año DESC, id DESC';
$cols_torneos = $tiene_col_principal ? 'id, nombre, año, principal' : 'id, nombre, año, 0 AS principal';
$rt_list = $db->query("SELECT $cols_torneos FROM torneos WHERE activo = 1 ORDER BY $order_torneos");
if ($rt_list) {
    while ($row = $rt_list->fetch_assoc()) {
        $torneos_activos[] = $row;
    }
}
if (!empty($torneos_activos)) {
    $tid_get = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
    if ($tid_get > 0) {
        foreach ($torneos_activos as $ta) {
            if ((int) $ta['id'] === $tid_get) {
                $torneo_id = $tid_get;
                break;
            }
        }
    }
    if ($torneo_id <= 0) {
        $tp = getTorneoPrincipal();
        if ($tp && (int) ($tp['activo'] ?? 0) === 1) {
            $pid = (int) $tp['id'];
            foreach ($torneos_activos as $ta) {
                if ((int) $ta['id'] === $pid) {
                    $torneo_id = $pid;
                    break;
                }
            }
        }
        if ($torneo_id <= 0) {
            $torneo_id = (int) $torneos_activos[0]['id'];
        }
    }
}

// Listar delegados/representantes con estado de acceso (siempre que la tabla exista)
$delegados = [];
$filtro = '';
$filtro_funcion = 'representante';
$filtro_division = 0;
$filtro_club = 0;
$divisiones_filtro = [];
$clubes_filtro = [];
if ($tabla_accesos_existe) {
    $filtro = trim($_GET['filtro'] ?? '');
    $filtro_funcion = $_GET['funcion'] ?? 'representante'; // todos | delegado | representante | arbitro
    $filtro_division = (int)($_GET['division_id'] ?? 0);
    $filtro_club = (int)($_GET['club_id'] ?? 0);
    $where_extra = '';
    if ($filtro !== '') {
        $f = $db->escape($filtro);
        $like = "'%" . $f . "%'";
        $where_extra = " AND (c.nombre LIKE $like OR p.apellido LIKE $like OR p.nombre LIKE $like OR p.dni LIKE $like)";
    }
    $where_funcion = "((f.funcion IN ('delegado', 'representante') AND f.club_id IS NOT NULL) OR f.funcion = 'arbitro')";
    if ($filtro_funcion === 'delegado') {
        $where_funcion = "f.funcion = 'delegado' AND f.club_id IS NOT NULL";
    } elseif ($filtro_funcion === 'representante') {
        $where_funcion = "f.funcion = 'representante' AND f.club_id IS NOT NULL";
    } elseif ($filtro_funcion === 'arbitro') {
        $where_funcion = "f.funcion = 'arbitro'";
    }
    $where_torneo = $torneo_id > 0 ? " AND f.torneo_id = " . (int) $torneo_id : ' AND 1=0';
    $where_division = $filtro_division > 0 ? " AND z.id = " . (int)$filtro_division : '';
    $where_club = $filtro_club > 0 ? " AND f.club_id = " . (int)$filtro_club : '';

    if ($torneo_id > 0) {
        $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = " . (int)$torneo_id . " AND activa = 1 ORDER BY nombre");
        if ($rz) {
            while ($z = $rz->fetch_assoc()) {
                $divisiones_filtro[] = $z;
            }
        }
        $rc = $db->query("SELECT DISTINCT c.id, c.nombre
            FROM equipos_torneo et
            INNER JOIN clubes c ON c.id = et.club_id
            WHERE et.torneo_id = " . (int)$torneo_id . " AND et.activo = 1
            ORDER BY c.nombre");
        if ($rc) {
            while ($c = $rc->fetch_assoc()) {
                $clubes_filtro[] = $c;
            }
        }
    }

    $q = "
        SELECT f.id AS fichaje_id, f.persona_id, f.club_id, f.torneo_id, f.funcion,
               p.nombre, p.apellido, p.dni, p.fecha_nacimiento,
               c.nombre AS club_nombre, t.nombre AS torneo_nombre,
               z.nombre AS zona_nombre,
               a.id AS acceso_id, a.activo AS acceso_activo, a.pin_hash IS NOT NULL AS tiene_pin
        FROM fichajes_torneo f
        INNER JOIN personas p ON p.id = f.persona_id
        LEFT JOIN clubes c ON c.id = f.club_id
        LEFT JOIN torneos t ON t.id = f.torneo_id
        LEFT JOIN equipos_torneo et ON et.torneo_id = f.torneo_id AND et.club_id = f.club_id
        LEFT JOIN zonas_torneo z ON z.id = et.zona_id
        LEFT JOIN accesos_delegados a ON a.fichaje_id = f.id
        WHERE $where_funcion
        AND f.activo = 1
        $where_torneo
        $where_division
        $where_club
        $where_extra
        ORDER BY f.funcion, COALESCE(z.nombre, ''), c.nombre, p.apellido, p.nombre
    ";
    $res = @$db->query($q);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $delegados[] = $row;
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
    <title>Accesos delegados y árbitros - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .table-accesos-delegados {
            width: 100%;
            font-size: 0.875rem; /* fuente un poco más chica para que entren más columnas */
        }
        .table-accesos-delegados th,
        .table-accesos-delegados td {
            white-space: nowrap;
            vertical-align: middle;
            padding-top: 0.25rem;
            padding-bottom: 0.25rem;
        }
        .table-accesos-delegados .td-acciones { white-space: nowrap; }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container-fluid mt-4">
    <h1>Accesos de delegados, representantes y árbitros</h1>
    <p class="text-muted">Ingreso con <strong>DNI</strong> y <strong>PIN</strong>. Por defecto el PIN son los <strong>últimos 4 dígitos del DNI</strong> (sin puntos). Al <strong>Habilitar</strong> se guarda ese PIN; podés cambiarlo con el botón PIN o regenerar todos a la vez.</p>

    <?php if ($tabla_accesos_existe && esAdmin()): ?>
    <form method="post" class="mb-3" onsubmit="return confirm('Se actualizará el PIN de todos los accesos activos a los últimos 4 dígitos del DNI de cada persona. ¿Continuar?');">
        <input type="hidden" name="regenerar_todos_pins_dni" value="1">
        <button type="submit" class="btn btn-warning btn-sm">Regenerar PIN (últimos 4 DNI) en todos los accesos activos</button>
    </form>
    <?php endif; ?>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>">
            <?php echo $mensaje; ?>
        </div>
    <?php endif; ?>

    <?php if ($mensaje && $tipo_mensaje === 'warning' && !$tabla_accesos_existe): ?>
        <p><a href="admin.php" class="btn btn-secondary">Volver al panel</a></p>
    <?php endif; ?>

    <?php if ($tabla_accesos_existe): ?>
        <div class="card mb-3">
            <div class="card-body py-2">
                <form method="GET" class="row g-2 align-items-end flex-wrap" id="formFiltro">
                    <div class="col-12 col-sm-auto">
                        <label for="torneo_id_accesos" class="form-label small mb-0">Torneo activo</label>
                        <select name="torneo_id" id="torneo_id_accesos" class="form-select form-select-sm" style="min-width: 12rem;"<?php echo empty($torneos_activos) ? ' disabled' : ''; ?> onchange="this.form.submit()">
                            <?php if (empty($torneos_activos)): ?>
                            <option value="">— Sin torneos activos —</option>
                            <?php else: ?>
                                <?php foreach ($torneos_activos as $ta): ?>
                            <option value="<?php echo (int) $ta['id']; ?>" <?php echo $torneo_id === (int) $ta['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(($ta['nombre'] ?? '') . ' (' . ($ta['año'] ?? '') . ')'); ?><?php echo !empty($ta['principal']) ? ' *' : ''; ?>
                            </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-auto">
                        <label for="filtro" class="form-label small mb-0">Buscar por club, apellido o DNI</label>
                        <input type="text" id="filtro" name="filtro" class="form-control form-control-sm" placeholder="Escribí para filtrar..."
                            value="<?php echo htmlspecialchars($filtro); ?>"
                            style="min-width: 220px;">
                    </div>
                    <div class="col-12 col-sm-auto">
                        <label for="funcion" class="form-label small mb-0">Función</label>
                        <select name="funcion" id="funcion" class="form-select form-select-sm" style="min-width: 140px;">
                            <option value="todos" <?php echo $filtro_funcion === 'todos' ? 'selected' : ''; ?>>Todos</option>
                            <option value="delegado" <?php echo $filtro_funcion === 'delegado' ? 'selected' : ''; ?>>Solo delegados</option>
                            <option value="representante" <?php echo $filtro_funcion === 'representante' ? 'selected' : ''; ?>>Solo representantes</option>
                            <option value="arbitro" <?php echo $filtro_funcion === 'arbitro' ? 'selected' : ''; ?>>Solo árbitros</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-auto">
                        <label for="division_id" class="form-label small mb-0">División</label>
                        <select name="division_id" id="division_id" class="form-select form-select-sm" style="min-width: 120px;">
                            <option value="0">Todas</option>
                            <?php foreach ($divisiones_filtro as $df): ?>
                            <option value="<?php echo (int)$df['id']; ?>" <?php echo $filtro_division === (int)$df['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string)$df['nombre']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-auto">
                        <label for="club_id" class="form-label small mb-0">Club</label>
                        <select name="club_id" id="club_id" class="form-select form-select-sm" style="min-width: 180px;">
                            <option value="0">Todos</option>
                            <?php foreach ($clubes_filtro as $cf): ?>
                            <option value="<?php echo (int)$cf['id']; ?>" <?php echo $filtro_club === (int)$cf['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string)$cf['nombre']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-auto">
                        <button type="submit" class="btn btn-sm btn-primary" <?php echo empty($torneos_activos) ? 'disabled' : ''; ?>>Filtrar</button>
                        <?php
                        $limpiar_qs = $torneo_id > 0 ? ('?torneo_id=' . (int) $torneo_id) : '';
                        if ($filtro !== '' || $filtro_funcion !== 'representante' || $filtro_division > 0 || $filtro_club > 0): ?>
                        <a href="accesos_delegados.php<?php echo htmlspecialchars($limpiar_qs, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-secondary">Limpiar búsqueda</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <?php if (empty($torneos_activos)): ?>
        <div class="alert alert-warning">No hay torneos activos. Activá al menos uno en <a href="torneos.php">Torneos</a>.</div>
        <?php elseif (empty($delegados)): ?>
        <div class="alert alert-info">
            No hay delegados, representantes ni árbitros fichados en <strong>este torneo</strong> con los filtros actuales. Elegí otro torneo arriba o cargá fichajes en <a href="fichaje.php?torneo_id=<?php echo (int) $torneo_id; ?>">Fichaje</a> o en <a href="arbitros.php">Árbitros</a>.
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-accesos-delegados">
                <thead class="table-light">
                    <tr>
                        <th>Div</th>
                        <th>Persona</th>
                        <th>DNI</th>
                        <th>Club</th>
                        <th>Torneo</th>
                        <th>Función</th>
                        <th>Acceso</th>
                        <th>PIN guardado</th>
                        <th>Últimos 4 DNI</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($delegados as $d): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($d['zona_nombre'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($d['apellido'] . ', ' . $d['nombre']); ?></td>
                        <td><?php echo htmlspecialchars($d['dni'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($d['club_nombre'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($d['torneo_nombre'] ?? '-'); ?></td>
                        <td><span class="badge bg-secondary"><?php echo ucfirst($d['funcion']); ?></span></td>
                        <td>
                            <?php if ($d['acceso_id'] && $d['acceso_activo']): ?>
                                <span class="badge bg-success">Habilitado</span>
                            <?php elseif ($d['acceso_id'] && !$d['acceso_activo']): ?>
                                <span class="badge bg-danger">Deshabilitado</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Sin acceso</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php echo $d['tiene_pin'] ? '<span class="badge bg-info">Sí</span>' : '<span class="text-muted">No</span>'; ?>
                        </td>
                        <td><code class="small"><?php echo htmlspecialchars(acceso_pin_ultimos4_desde_dni((string)($d['dni'] ?? ''))); ?></code></td>
                        <td class="td-acciones">
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="fichaje_id" value="<?php echo (int)$d['fichaje_id']; ?>">
                                <?php if ($d['acceso_id'] && $d['acceso_activo']): ?>
                                    <button type="submit" name="deshabilitar" class="btn btn-sm btn-outline-danger" onclick="return confirm('¿Deshabilitar acceso?');">Deshabilitar</button>
                                <?php else: ?>
                                    <button type="submit" name="habilitar" class="btn btn-sm btn-outline-success">Habilitar</button>
                                <?php endif; ?>
                            </form>
                            <?php if ($d['acceso_id']): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalPin<?php echo $d['fichaje_id']; ?>">PIN</button>
                            <?php endif; ?>
                            <?php if ($puede_editar || $puede_baja): ?>
                                <?php if ($puede_editar): ?>
                                <a href="fichaje.php?torneo_id=<?php echo (int)($d['torneo_id'] ?? 0); ?>&tab=personas&editar_persona=<?php echo (int)$d['persona_id']; ?>" class="btn btn-sm btn-outline-secondary" title="Editar persona">Editar</a>
                                <?php endif; ?>
                                <?php if ($puede_baja): ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('¿Dar de baja a esta persona? Se deshabilitará su acceso y dejará de aparecer en el listado.');">
                                    <input type="hidden" name="fichaje_id" value="<?php echo (int)$d['fichaje_id']; ?>">
                                    <button type="submit" name="baja" class="btn btn-sm btn-outline-danger" title="Dar de baja">Baja</button>
                                </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <?php if ($d['acceso_id']): ?>
                    <div class="modal fade" id="modalPin<?php echo $d['fichaje_id']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form method="POST">
                                    <input type="hidden" name="fichaje_id" value="<?php echo (int)$d['fichaje_id']; ?>">
                                    <div class="modal-header">
                                        <h5 class="modal-title">PIN para <?php echo htmlspecialchars($d['apellido'] . ', ' . $d['nombre']); ?></h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="text-muted small">Dejá <strong>vacío</strong> para volver al PIN por defecto: últimos 4 del DNI (<code><?php echo htmlspecialchars(acceso_pin_ultimos4_desde_dni((string)($d['dni'] ?? ''))); ?></code>). O ingresá otro PIN personalizado (4–8 dígitos).</p>
                                        <label class="form-label">PIN personalizado (opcional)</label>
                                        <input type="text" name="pin" class="form-control" placeholder="Vacío = restablecer a últimos 4 del DNI" maxlength="8" pattern="[0-9]*" autocomplete="off">
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                        <button type="submit" name="guardar_pin" class="btn btn-primary">Guardar</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <p class="mt-3 mb-0">
            <a href="admin.php" class="btn btn-secondary">Volver al panel</a>
            <a href="index.php" class="btn btn-outline-secondary" target="_blank">Ver sitio público</a>
        </p>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    var input = document.getElementById('filtro');
    if (!input) return;
    var tbody = document.querySelector('.table-responsive tbody');
    if (!tbody) return;
    var rows = tbody.querySelectorAll('tr');
    function filtrar() {
        var q = (input.value || '').toLowerCase().trim();
        var hideCount = 0;
        rows.forEach(function(tr) {
            var texto = tr.textContent.toLowerCase();
            var show = !q || texto.indexOf(q) !== -1;
            tr.style.display = show ? '' : 'none';
            if (!show) hideCount++;
        });
    }
    input.addEventListener('input', filtrar);
    input.addEventListener('keyup', filtrar);
})();
</script>
</body>
</html>
