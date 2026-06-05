<?php
/**
 * ABM Fichaje de Árbitros por torneo.
 * Admin o permiso 'arbitros'. Los árbitros se fichan en personas (misma tabla) con funcion=arbitro y liga_arbitro_id (liga de árbitros).
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/TorneosHelper.php';

requireAuth();
if (!esAdmin() && !tienePermiso('arbitros')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Verificar tablas y columna
$tablas_ok = false;
$tiene_liga_col = false;
$r = $db->query("SHOW TABLES LIKE 'personas'");
if ($r && $r->num_rows > 0) {
    $r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
    $r3 = $db->query("SHOW TABLES LIKE 'ligas_arbitros'");
    $tablas_ok = ($r2 && $r2->num_rows > 0 && $r3 && $r3->num_rows > 0);
    if ($tablas_ok) {
        $rc = $db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fichajes_torneo' AND COLUMN_NAME = 'liga_arbitro_id' LIMIT 1");
        $tiene_liga_col = ($rc && $rc->num_rows > 0);
    }
}

if (!$tablas_ok) {
    $mensaje = 'Ejecutá <strong>arbitros_migracion.sql</strong> para crear la tabla ligas_arbitros.';
    $tipo_mensaje = 'warning';
} elseif (!$tiene_liga_col) {
    $mensaje = 'En <strong>arbitros_migracion.sql</strong> ejecutá también el ALTER que agrega la columna liga_arbitro_id a fichajes_torneo.';
    $tipo_mensaje = 'warning';
}

// Listado de torneos (desplegable) y predeterminado: principal entre activos, no “el primero que aparezca”
$torneos = [];
$r = $db->query("SELECT * FROM torneos ORDER BY año DESC, id DESC");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $torneos[] = $row;
    }
}

$torneos_activos = [];
foreach ($torneos as $t) {
    if (!empty($t['activo'])) {
        $torneos_activos[] = $t;
    }
}
usort($torneos_activos, static function ($a, $b) {
    $pa = isset($a['principal']) ? (int)$a['principal'] : 0;
    $pb = isset($b['principal']) ? (int)$b['principal'] : 0;
    if ($pa !== $pb) {
        return $pb <=> $pa;
    }
    $ya = (int)($a['año'] ?? 0);
    $yb = (int)($b['año'] ?? 0);
    if ($ya !== $yb) {
        return $yb <=> $ya;
    }
    return ((int)$b['id']) <=> ((int)$a['id']);
});

$torneo_activo = null;
if ($torneos_activos !== []) {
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
    if ($torneo_activo === null) {
        $torneo_activo = $torneos_activos[0];
    }
}

// Prioridad: GET > torneo predeterminado (principal entre activos) > primer torneo de la lista completa
$torneo_id = 0;
if (isset($_GET['torneo_id'])) {
    $torneo_id = (int)$_GET['torneo_id'];
} elseif ($torneo_activo) {
    $torneo_id = (int)$torneo_activo['id'];
} elseif (!empty($torneos)) {
    $torneo_id = (int)$torneos[0]['id'];
}

$torneo_sel = null;
foreach ($torneos as $t) {
    if ((int)$t['id'] === $torneo_id) { $torneo_sel = $t; break; }
}
if (!$torneo_sel && !empty($torneos)) {
    $torneo_sel = $torneos[0];
    $torneo_id = (int)$torneo_sel['id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['context_torneo_id'])) {
    $ct = (int)$_POST['context_torneo_id'];
    if ($ct > 0) {
        $torneo_id = $ct;
        $torneo_sel = null;
        foreach ($torneos as $t) {
            if ((int)$t['id'] === $torneo_id) {
                $torneo_sel = $t;
                break;
            }
        }
        if (!$torneo_sel && !empty($torneos)) {
            $torneo_sel = $torneos[0];
            $torneo_id = (int)$torneo_sel['id'];
        }
    }
}

$tab_activa = (isset($_GET['tab']) && $_GET['tab'] === 'ligas') ? 'ligas' : 'fichaje';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['context_tab']) && $_POST['context_tab'] === 'ligas') {
    $tab_activa = 'ligas';
}

$ligas = [];
$ligas_todas = [];

// --- POST: Nueva liga
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nueva_liga'])) {
    $nombre_liga = trim($_POST['nombre_liga'] ?? '');
    if ($nombre_liga === '') {
        $mensaje = 'El nombre de la liga es obligatorio.';
        $tipo_mensaje = 'danger';
    } else {
        $stmt = $db->prepare("INSERT INTO ligas_arbitros (nombre, activo) VALUES (?, 1)");
        $stmt->bind_param("s", $nombre_liga);
        if ($stmt->execute()) {
            auditLog('alta', 'ligas_arbitros', $nombre_liga, null);
            header('Location: arbitros.php?torneo_id=' . $torneo_id . '&tab=ligas&msg=liga_creada');
            exit;
        } else {
            $mensaje = 'Error al guardar: ' . $stmt->error;
            $tipo_mensaje = 'danger';
        }
    }
}

// --- POST: Editar nombre de liga
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_liga_arbitro'])) {
    $liga_edit_id = (int)($_POST['liga_id_editar'] ?? 0);
    $nombre_edit_liga = trim($_POST['nombre_liga_editar'] ?? '');
    if ($liga_edit_id <= 0 || $nombre_edit_liga === '') {
        $mensaje = 'Indicá un nombre válido para la liga.';
        $tipo_mensaje = 'danger';
    } else {
        $stmt = $db->prepare("UPDATE ligas_arbitros SET nombre = ? WHERE id = ?");
        $stmt->bind_param("si", $nombre_edit_liga, $liga_edit_id);
        if ($stmt->execute()) {
            auditLog('modificacion', 'ligas_arbitros', $nombre_edit_liga, 'ID ' . $liga_edit_id);
            header('Location: arbitros.php?torneo_id=' . $torneo_id . '&tab=ligas&msg=liga_actualizada');
            exit;
        }
        $mensaje = 'Error al guardar: ' . $stmt->error;
        $tipo_mensaje = 'danger';
    }
}

// --- POST: Desactivar liga (baja lógica)
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['desactivar_liga_arbitro'])) {
    $liga_baja_id = (int)($_POST['liga_id'] ?? 0);
    if ($liga_baja_id > 0) {
        $stmt = $db->prepare("UPDATE ligas_arbitros SET activo = 0 WHERE id = ? AND activo = 1");
        $stmt->bind_param("i", $liga_baja_id);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                auditLog('modificacion', 'ligas_arbitros', 'Desactivada', 'ID ' . $liga_baja_id);
                header('Location: arbitros.php?torneo_id=' . $torneo_id . '&tab=ligas&msg=liga_desactivada');
                exit;
            }
            header('Location: arbitros.php?torneo_id=' . $torneo_id . '&tab=ligas&msg=liga_sin_cambio');
            exit;
        }
    }
}

// --- POST: Reactivar liga
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reactivar_liga_arbitro'])) {
    $liga_ok_id = (int)($_POST['liga_id'] ?? 0);
    if ($liga_ok_id > 0) {
        $stmt = $db->prepare("UPDATE ligas_arbitros SET activo = 1 WHERE id = ? AND activo = 0");
        $stmt->bind_param("i", $liga_ok_id);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                auditLog('modificacion', 'ligas_arbitros', 'Reactivada', 'ID ' . $liga_ok_id);
                header('Location: arbitros.php?torneo_id=' . $torneo_id . '&tab=ligas&msg=liga_reactivada');
                exit;
            }
            header('Location: arbitros.php?torneo_id=' . $torneo_id . '&tab=ligas&msg=liga_sin_cambio');
            exit;
        }
    }
}

// --- POST: Agregar árbitro
if ($tablas_ok && $tiene_liga_col && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar_arbitro'])) {
    $persona_id = (int)($_POST['persona_id'] ?? 0);
    $liga_id = isset($_POST['liga_arbitro_id']) && $_POST['liga_arbitro_id'] !== '' ? (int)$_POST['liga_arbitro_id'] : null;
    $dni_buscar = trim($_POST['dni_buscar'] ?? '');
    $nombre_nuevo = trim($_POST['nombre_nuevo'] ?? '');
    $apellido_nuevo = trim($_POST['apellido_nuevo'] ?? '');
    $fecha_nac_nuevo = !empty($_POST['fecha_nacimiento_nuevo']) ? trim($_POST['fecha_nacimiento_nuevo']) : null;

    if ($persona_id <= 0 && $dni_buscar !== '') {
        $dni_limpio = preg_replace('/\D/', '', $dni_buscar);
        $stmt = $db->prepare("SELECT id FROM personas WHERE activo = 1 AND REPLACE(REPLACE(COALESCE(dni,''), ' ', ''), '.', '') = ? LIMIT 1");
        $stmt->bind_param("s", $dni_limpio);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $persona_id = (int)$res->fetch_assoc()['id'];
        }
    }
    if ($persona_id <= 0 && $nombre_nuevo !== '' && $apellido_nuevo !== '' && $fecha_nac_nuevo !== '') {
        $dni_nuevo = $dni_buscar !== '' ? preg_replace('/\D/', '', $dni_buscar) : '';
        $stmt = $db->prepare("INSERT INTO personas (nombre, apellido, dni, fecha_nacimiento, activo) VALUES (?, ?, ?, ?, 1)");
        $stmt->bind_param("ssss", $nombre_nuevo, $apellido_nuevo, $dni_nuevo, $fecha_nac_nuevo);
        if ($stmt->execute()) {
            $persona_id = (int)$db->getLastInsertId();
            auditLog('alta', 'personas', $apellido_nuevo . ' ' . $nombre_nuevo . ' (árbitro)', null);
        }
    }

    if ($persona_id <= 0) {
        $mensaje = 'Indicá una persona existente (DNI) o cargá nombre, apellido y fecha de nacimiento para crear una nueva.';
        $tipo_mensaje = 'danger';
    } elseif ($liga_id <= 0) {
        $mensaje = 'Seleccioná una liga de árbitros.';
        $tipo_mensaje = 'danger';
    } else {
        $existe = $db->prepare("SELECT id FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND funcion = 'arbitro' AND activo = 1 LIMIT 1");
        $existe->bind_param("ii", $torneo_id, $persona_id);
        $existe->execute();
        $re = $existe->get_result();
        if ($re && $re->num_rows > 0) {
            $mensaje = 'Esa persona ya está fichada como árbitro en este torneo.';
            $tipo_mensaje = 'danger';
        } else {
            $stmt = $db->prepare("INSERT INTO fichajes_torneo (torneo_id, persona_id, club_id, funcion, liga_arbitro_id) VALUES (?, ?, NULL, 'arbitro', ?)");
            $stmt->bind_param("iii", $torneo_id, $persona_id, $liga_id);
            if ($stmt->execute()) {
                auditLog('alta', 'fichaje', "Persona ID $persona_id como árbitro - Liga ID $liga_id", "Torneo ID $torneo_id");
                $mensaje = 'Árbitro agregado al torneo.';
                $tipo_mensaje = 'success';
                header('Location: arbitros.php?torneo_id=' . $torneo_id . '&msg=agregado');
                exit;
            } else {
                $mensaje = 'Error al guardar: ' . $stmt->error;
                $tipo_mensaje = 'danger';
            }
        }
    }
}

// --- POST: Dar de baja
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dar_baja'])) {
    $fichaje_id = (int)($_POST['fichaje_id'] ?? 0);
    if ($fichaje_id > 0) {
        $db->query("UPDATE fichajes_torneo SET activo = 0 WHERE id = $fichaje_id AND funcion = 'arbitro'");
        auditLog('baja', 'fichaje', "Fichaje árbitro ID $fichaje_id", "Torneo ID $torneo_id");
        $mensaje = 'Árbitro dado de baja en este torneo.';
        $tipo_mensaje = 'success';
        header('Location: arbitros.php?torneo_id=' . $torneo_id . '&msg=baja');
        exit;
    }
}

// --- POST: Editar árbitro (persona + liga + observaciones del fichaje)
if ($tablas_ok && $tiene_liga_col && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_edicion_arbitro'])) {
    $fichaje_edit = (int)($_POST['fichaje_id'] ?? 0);
    $liga_edit = isset($_POST['liga_arbitro_id_edit']) && $_POST['liga_arbitro_id_edit'] !== '' ? (int)$_POST['liga_arbitro_id_edit'] : 0;
    $apellido_e = trim($_POST['apellido_edit'] ?? '');
    $nombre_e = trim($_POST['nombre_edit'] ?? '');
    $dni_e = trim($_POST['dni_edit'] ?? '');
    $fecha_nac_e = trim($_POST['fecha_nacimiento_edit'] ?? '');
    $email_e = trim($_POST['email_edit'] ?? '');
    $tel_e = trim($_POST['telefono_edit'] ?? '');
    $dir_e = trim($_POST['direccion_edit'] ?? '');
    $obs_p_e = trim($_POST['persona_observaciones_edit'] ?? '');
    $obs_f_e = mb_substr(trim($_POST['fichaje_observaciones_edit'] ?? ''), 0, 255);

    if ($fichaje_edit <= 0) {
        $mensaje = 'Fichaje inválido.';
        $tipo_mensaje = 'danger';
    } elseif ($liga_edit <= 0) {
        $mensaje = 'Seleccioná una liga válida.';
        $tipo_mensaje = 'danger';
    } elseif ($apellido_e === '' || $nombre_e === '') {
        $mensaje = 'Apellido y nombre son obligatorios.';
        $tipo_mensaje = 'danger';
    } else {
        $stmt = $db->prepare("SELECT persona_id FROM fichajes_torneo WHERE id = ? AND torneo_id = ? AND funcion = 'arbitro' AND activo = 1 LIMIT 1");
        $stmt->bind_param("ii", $fichaje_edit, $torneo_id);
        $stmt->execute();
        $okf = $stmt->get_result();
        if (!$okf || $okf->num_rows === 0) {
            $mensaje = 'No se encontró el fichaje o no pertenece a este torneo.';
            $tipo_mensaje = 'danger';
        } else {
            $persona_edit_id = (int)$okf->fetch_assoc()['persona_id'];
            $dni_duplicado = false;
            $dni_limpio = preg_replace('/\D/', '', $dni_e);
            if ($dni_limpio !== '') {
                $dup = $db->prepare("SELECT id FROM personas WHERE activo = 1 AND REPLACE(REPLACE(COALESCE(dni,''), ' ', ''), '.', '') = ? AND id <> ? LIMIT 1");
                $dup->bind_param("si", $dni_limpio, $persona_edit_id);
                $dup->execute();
                $rd = $dup->get_result();
                if ($rd && $rd->num_rows > 0) {
                    $mensaje = 'Ya existe otra persona activa con ese DNI.';
                    $tipo_mensaje = 'danger';
                    $dni_duplicado = true;
                }
            }
            if (!$dni_duplicado) {
                $dni_guardar = $dni_e === '' ? null : $dni_e;
                $fecha_guardar = $fecha_nac_e === '' ? null : $fecha_nac_e;
                $email_guardar = $email_e === '' ? null : $email_e;
                $tel_guardar = $tel_e === '' ? null : $tel_e;
                $dir_guardar = $dir_e === '' ? null : $dir_e;
                $obs_p_guardar = $obs_p_e === '' ? null : $obs_p_e;
                $obs_f_guardar = $obs_f_e === '' ? null : $obs_f_e;

                $conn = $db->getConnection();
                $conn->begin_transaction();
                try {
                    $up_p = $db->prepare("UPDATE personas SET apellido = ?, nombre = ?, dni = ?, fecha_nacimiento = ?, email = ?, telefono = ?, direccion = ?, observaciones = ? WHERE id = ?");
                    $up_p->bind_param(
                        "ssssssssi",
                        $apellido_e,
                        $nombre_e,
                        $dni_guardar,
                        $fecha_guardar,
                        $email_guardar,
                        $tel_guardar,
                        $dir_guardar,
                        $obs_p_guardar,
                        $persona_edit_id
                    );
                    if (!$up_p->execute()) {
                        throw new Exception($up_p->error);
                    }
                    $up_f = $db->prepare("UPDATE fichajes_torneo SET liga_arbitro_id = ?, observaciones = ? WHERE id = ? AND torneo_id = ? AND funcion = 'arbitro'");
                    $up_f->bind_param("isii", $liga_edit, $obs_f_guardar, $fichaje_edit, $torneo_id);
                    if (!$up_f->execute()) {
                        throw new Exception($up_f->error);
                    }
                    $conn->commit();
                    auditLog('modificacion', 'personas', "Persona ID $persona_edit_id (árbitro) y fichaje ID $fichaje_edit", "Torneo ID $torneo_id");
                    header('Location: arbitros.php?torneo_id=' . $torneo_id . '&msg=editado');
                    exit;
                } catch (Exception $ex) {
                    $conn->rollback();
                    $mensaje = 'Error al guardar: ' . $ex->getMessage();
                    $tipo_mensaje = 'danger';
                }
            }
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'agregado') $mensaje = 'Árbitro agregado al torneo.';
if (isset($_GET['msg']) && $_GET['msg'] === 'baja') $mensaje = 'Árbitro dado de baja.';
if (isset($_GET['msg']) && $_GET['msg'] === 'editado') {
    $mensaje = 'Datos del árbitro actualizados.';
    $tipo_mensaje = 'success';
}
if (isset($_GET['msg']) && $_GET['msg'] === 'liga_creada') {
    $mensaje = 'Liga de árbitros creada.';
    $tipo_mensaje = 'success';
    $tab_activa = 'ligas';
}
if (isset($_GET['msg']) && $_GET['msg'] === 'liga_actualizada') {
    $mensaje = 'Liga actualizada.';
    $tipo_mensaje = 'success';
    $tab_activa = 'ligas';
}
if (isset($_GET['msg']) && $_GET['msg'] === 'liga_desactivada') {
    $mensaje = 'Liga marcada como inactiva (se conserva el historial).';
    $tipo_mensaje = 'success';
    $tab_activa = 'ligas';
}
if (isset($_GET['msg']) && $_GET['msg'] === 'liga_reactivada') {
    $mensaje = 'Liga reactivada.';
    $tipo_mensaje = 'success';
    $tab_activa = 'ligas';
}
if (isset($_GET['msg']) && $_GET['msg'] === 'liga_sin_cambio') {
    $mensaje = 'La liga ya estaba en el estado indicado.';
    $tipo_mensaje = 'info';
    $tab_activa = 'ligas';
}
if ($mensaje === '' && isset($_GET['msg'])) $tipo_mensaje = 'success';

// Ligas de árbitros (activas para fichaje + todas para administración)
if ($tablas_ok) {
    $r = $db->query("SELECT id, nombre, activo FROM ligas_arbitros ORDER BY activo DESC, nombre");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $ligas_todas[] = $row;
            if (!empty($row['activo'])) {
                $ligas[] = ['id' => $row['id'], 'nombre' => $row['nombre']];
            }
        }
    }
}

// Listado de árbitros del torneo
$arbitros = [];
if ($tablas_ok && $torneo_id > 0) {
    if ($tiene_liga_col) {
        $sel = "SELECT f.id AS fichaje_id, f.persona_id, f.liga_arbitro_id, f.observaciones AS fichaje_observaciones,
            p.apellido, p.nombre, p.dni, p.fecha_nacimiento, p.email, p.telefono, p.direccion, p.observaciones AS persona_observaciones,
            l.nombre AS liga_nombre
            FROM fichajes_torneo f
            INNER JOIN personas p ON p.id = f.persona_id
            LEFT JOIN ligas_arbitros l ON l.id = f.liga_arbitro_id
            WHERE f.torneo_id = $torneo_id AND f.funcion = 'arbitro' AND f.activo = 1
            ORDER BY COALESCE(l.nombre,''), p.apellido, p.nombre";
    } else {
        $sel = "SELECT f.id AS fichaje_id, f.persona_id, p.apellido, p.nombre, p.dni, p.fecha_nacimiento
            FROM fichajes_torneo f
            INNER JOIN personas p ON p.id = f.persona_id
            WHERE f.torneo_id = $torneo_id AND f.funcion = 'arbitro' AND f.activo = 1
            ORDER BY p.apellido, p.nombre";
    }
    $res = @$db->query($sel);
    if ($res) while ($row = $res->fetch_assoc()) {
        if (!$tiene_liga_col) {
            $row['liga_nombre'] = null;
        } else {
            $row['email'] = $row['email'] ?? '';
            $row['telefono'] = $row['telefono'] ?? '';
            $row['direccion'] = $row['direccion'] ?? '';
            $row['persona_observaciones'] = $row['persona_observaciones'] ?? '';
            $row['fichaje_observaciones'] = $row['fichaje_observaciones'] ?? '';
        }
        $arbitros[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Árbitros - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* Un solo cuadro blanco sólido, sin zonas transparentes */
        #modalEditarArbitro .modal-dialog {
            max-width: 640px;
            margin: 1rem auto;
        }
        #modalEditarArbitro .modal-content {
            background: #fff !important;
            border: 1px solid #dee2e6;
            box-shadow: 0 0.5rem 1.5rem rgba(0, 0, 0, 0.2);
            overflow: hidden;
        }
        #modalEditarArbitro .modal-header {
            background: #fff;
            border-bottom: 1px solid #dee2e6;
        }
        #modalEditarArbitro .modal-body {
            background: #fff !important;
            max-height: calc(100vh - 200px);
            overflow-y: auto;
            padding: 1rem 1.25rem;
        }
        #modalEditarArbitro .modal-footer {
            background: #fff !important;
            border-top: 1px solid #dee2e6;
        }
        #modalEditarArbitro .arbitro-edit-cuadro {
            background: #fff;
            border: 1px solid #ced4da;
            border-radius: 0.375rem;
            padding: 1rem 1.1rem;
        }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Fichaje de Árbitros</h1>
        <p class="text-muted">Asigná árbitros al torneo seleccionado. Cada árbitro pertenece a una <strong>liga de árbitros</strong> (similar al club en el fichaje de jugadores).</p>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <?php if (!$tablas_ok || !$tiene_liga_col): ?>
            <div class="alert alert-warning">
                <a href="admin.php" class="btn btn-secondary">Volver al panel</a>
            </div>
        <?php else: ?>
            <form method="get" class="mb-3">
                <input type="hidden" name="tab" value="<?php echo $tab_activa === 'ligas' ? 'ligas' : 'fichaje'; ?>">
                <label class="form-label">Torneo</label>
                <div class="d-flex gap-2 flex-wrap align-items-end">
                    <select name="torneo_id" class="form-select" style="max-width: 320px;">
                        <?php foreach ($torneos as $t):
                            $marcar_pr = !empty($t['activo']) && !empty($t['principal']);
                        ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php echo (int)$t['id'] === $torneo_id ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['nombre']); ?> (<?php echo (int)$t['año']; ?>)<?php echo $marcar_pr ? ' — predeterminado' : ''; ?><?php echo empty($t['activo']) ? ' (inactivo)' : ''; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary">Aplicar</button>
                </div>
            </form>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link <?php echo $tab_activa === 'fichaje' ? 'active' : ''; ?>" href="arbitros.php?torneo_id=<?php echo (int)$torneo_id; ?>&tab=fichaje">Fichaje</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $tab_activa === 'ligas' ? 'active' : ''; ?>" href="arbitros.php?torneo_id=<?php echo (int)$torneo_id; ?>&tab=ligas">Ligas de árbitros</a>
                </li>
            </ul>

            <?php if ($tab_activa === 'ligas'): ?>
            <div class="card mb-4">
                <div class="card-header">Nueva liga</div>
                <div class="card-body">
                    <form method="post" class="row g-2 align-items-end">
                        <input type="hidden" name="nueva_liga" value="1">
                        <input type="hidden" name="context_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                        <input type="hidden" name="context_tab" value="ligas">
                        <div class="col-auto">
                            <label class="form-label small mb-0">Nombre</label>
                            <input type="text" name="nombre_liga" class="form-control form-control-sm" placeholder="Nombre de la liga" style="min-width: 220px;" required>
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-sm btn-primary">Crear liga</button>
                        </div>
                    </form>
                    <p class="small text-muted mb-0 mt-2">Las ligas inactivas no aparecen al fichar árbitros nuevos, pero el historial y las ediciones de fichajes siguen viendo el nombre.</p>
                </div>
            </div>
            <div class="card mb-4">
                <div class="card-header">Ligas cargadas</div>
                <div class="card-body p-0">
                    <?php if (empty($ligas_todas)): ?>
                        <p class="text-muted p-3 mb-0">Aún no hay ligas. Creá la primera arriba.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover mb-0 align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Nombre</th>
                                        <th style="width:110px;">Estado</th>
                                        <th style="width:200px;" class="text-end">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ligas_todas as $lt): ?>
                                        <tr>
                                            <td>
                                                <form method="post" class="row g-1 align-items-center">
                                                    <input type="hidden" name="guardar_liga_arbitro" value="1">
                                                    <input type="hidden" name="context_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                                                    <input type="hidden" name="context_tab" value="ligas">
                                                    <input type="hidden" name="liga_id_editar" value="<?php echo (int)$lt['id']; ?>">
                                                    <div class="col">
                                                        <input type="text" name="nombre_liga_editar" class="form-control form-control-sm" value="<?php echo htmlspecialchars($lt['nombre']); ?>" maxlength="100" required>
                                                    </div>
                                                    <div class="col-auto">
                                                        <button type="submit" class="btn btn-sm btn-outline-primary">Guardar nombre</button>
                                                    </div>
                                                </form>
                                            </td>
                                            <td>
                                                <?php if (!empty($lt['activo'])): ?>
                                                    <span class="badge bg-success">Activa</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Inactiva</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <?php if (!empty($lt['activo'])): ?>
                                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Marcar esta liga como inactiva? Los fichajes actuales conservan la referencia.');">
                                                        <input type="hidden" name="desactivar_liga_arbitro" value="1">
                                                        <input type="hidden" name="context_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                                                        <input type="hidden" name="context_tab" value="ligas">
                                                        <input type="hidden" name="liga_id" value="<?php echo (int)$lt['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning">Desactivar</button>
                                                    </form>
                                                <?php else: ?>
                                                    <form method="post" class="d-inline">
                                                        <input type="hidden" name="reactivar_liga_arbitro" value="1">
                                                        <input type="hidden" name="context_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                                                        <input type="hidden" name="context_tab" value="ligas">
                                                        <input type="hidden" name="liga_id" value="<?php echo (int)$lt['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-success">Reactivar</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php else: ?>

            <!-- Agregar árbitro -->
            <div class="card mb-4">
                <div class="card-header">Agregar árbitro al torneo</div>
                <div class="card-body">
                    <form method="post">
                        <input type="hidden" name="agregar_arbitro" value="1">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">DNI (persona existente)</label>
                                <input type="text" name="dni_buscar" class="form-control" placeholder="Buscar por DNI" value="<?php echo htmlspecialchars($_POST['dni_buscar'] ?? ''); ?>">
                                <small class="text-muted">Si la persona ya está cargada, ingresá el DNI.</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Liga de árbitros</label>
                                <select name="liga_arbitro_id" class="form-select" required>
                                    <option value="">-- Seleccionar liga --</option>
                                    <?php foreach ($ligas as $l): ?>
                                        <option value="<?php echo (int)$l['id']; ?>"><?php echo htmlspecialchars($l['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (empty($ligas)): ?>
                                    <small class="text-warning d-block mt-1">No hay ligas activas. Gestioná ligas en la solapa <a href="arbitros.php?torneo_id=<?php echo (int)$torneo_id; ?>&tab=ligas">Ligas de árbitros</a>.</small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <hr>
                        <p class="small text-muted">O cargar una persona nueva (nombre, apellido, fecha nacimiento y opcionalmente DNI):</p>
                        <div class="row g-3">
                            <div class="col-md-2">
                                <label class="form-label">Apellido</label>
                                <input type="text" name="apellido_nuevo" class="form-control" value="<?php echo htmlspecialchars($_POST['apellido_nuevo'] ?? ''); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Nombre</label>
                                <input type="text" name="nombre_nuevo" class="form-control" value="<?php echo htmlspecialchars($_POST['nombre_nuevo'] ?? ''); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Fecha nac.</label>
                                <input type="date" name="fecha_nacimiento_nuevo" class="form-control" value="<?php echo htmlspecialchars($_POST['fecha_nacimiento_nuevo'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary">Agregar árbitro</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Listado -->
            <div class="card">
                <div class="card-header">Árbitros del torneo <?php echo $torneo_sel ? htmlspecialchars($torneo_sel['nombre']) : ''; ?></div>
                <div class="card-body p-0">
                    <?php if (empty($arbitros)): ?>
                        <div class="p-3 text-muted">No hay árbitros fichados en este torneo.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Apellido</th>
                                        <th>Nombre</th>
                                        <th>DNI</th>
                                        <?php if ($tiene_liga_col): ?><th>Liga</th><?php endif; ?>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($arbitros as $a): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($a['apellido']); ?></td>
                                            <td><?php echo htmlspecialchars($a['nombre']); ?></td>
                                            <td><?php echo htmlspecialchars($a['dni'] ?? ''); ?></td>
                                            <?php if ($tiene_liga_col): ?><td><?php echo htmlspecialchars($a['liga_nombre'] ?? '—'); ?></td><?php endif; ?>
                                            <td class="text-nowrap">
                                                <?php if ($tiene_liga_col): ?>
                                                    <?php
                                                    $editPayload = [
                                                        'fichaje_id' => (int)$a['fichaje_id'],
                                                        'liga_id' => (int)($a['liga_arbitro_id'] ?? 0),
                                                        'apellido' => (string)$a['apellido'],
                                                        'nombre' => (string)$a['nombre'],
                                                        'dni' => (string)($a['dni'] ?? ''),
                                                        'fecha_nacimiento' => (string)($a['fecha_nacimiento'] ?? ''),
                                                        'email' => (string)($a['email'] ?? ''),
                                                        'telefono' => (string)($a['telefono'] ?? ''),
                                                        'direccion' => (string)($a['direccion'] ?? ''),
                                                        'persona_observaciones' => (string)($a['persona_observaciones'] ?? ''),
                                                        'fichaje_observaciones' => (string)($a['fichaje_observaciones'] ?? ''),
                                                    ];
                                                    $editJson = htmlspecialchars(json_encode($editPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                                    ?>
                                                    <button type="button" class="btn btn-sm btn-outline-secondary me-1"
                                                        data-bs-toggle="modal" data-bs-target="#modalEditarArbitro"
                                                        data-edit="<?php echo $editJson; ?>">
                                                        Editar
                                                    </button>
                                                <?php endif; ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('¿Dar de baja a este árbitro en el torneo?');">
                                                    <input type="hidden" name="dar_baja" value="1">
                                                    <input type="hidden" name="fichaje_id" value="<?php echo (int)$a['fichaje_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Baja</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="mt-3">
                <a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($tablas_ok && $tiene_liga_col): ?>
    <div class="modal fade" id="modalEditarArbitro" tabindex="-1" aria-labelledby="modalEditarArbitroLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="post">
                    <input type="hidden" name="guardar_edicion_arbitro" value="1">
                    <input type="hidden" name="fichaje_id" id="edit_fichaje_id" value="">
                    <div class="modal-header py-2">
                        <h5 class="modal-title fs-6" id="modalEditarArbitroLabel">Editar árbitro</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="arbitro-edit-cuadro">
                            <p class="small fw-semibold text-secondary mb-2 mb-md-3">Datos personales</p>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small mb-0">Apellido <span class="text-danger">*</span></label>
                                    <input type="text" name="apellido_edit" id="edit_apellido" class="form-control form-control-sm" required maxlength="100">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small mb-0">Nombre <span class="text-danger">*</span></label>
                                    <input type="text" name="nombre_edit" id="edit_nombre" class="form-control form-control-sm" required maxlength="100">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small mb-0">DNI</label>
                                    <input type="text" name="dni_edit" id="edit_dni" class="form-control form-control-sm" maxlength="20">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small mb-0">Fecha nac.</label>
                                    <input type="date" name="fecha_nacimiento_edit" id="edit_fecha_nac" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small mb-0">Teléfono</label>
                                    <input type="text" name="telefono_edit" id="edit_telefono" class="form-control form-control-sm" maxlength="50">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small mb-0">Email</label>
                                    <input type="email" name="email_edit" id="edit_email" class="form-control form-control-sm" maxlength="100">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small mb-0">Dirección</label>
                                    <input type="text" name="direccion_edit" id="edit_direccion" class="form-control form-control-sm" maxlength="255">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small mb-0">Observaciones (persona)</label>
                                    <textarea name="persona_observaciones_edit" id="edit_persona_obs" class="form-control form-control-sm" rows="2" maxlength="65535"></textarea>
                                </div>
                            </div>
                            <hr class="my-3 text-secondary opacity-25">
                            <p class="small fw-semibold text-secondary mb-2">Fichaje en este torneo</p>
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label small mb-0">Liga de árbitros <span class="text-danger">*</span></label>
                                    <select name="liga_arbitro_id_edit" id="edit_liga_select" class="form-select form-select-sm" required>
                                        <option value="">-- Seleccionar liga --</option>
                                        <?php foreach ($ligas_todas as $l): ?>
                                            <option value="<?php echo (int)$l['id']; ?>"><?php echo htmlspecialchars($l['nombre']); ?><?php echo empty($l['activo']) ? ' (inactiva)' : ''; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label small mb-0">Observaciones del fichaje</label>
                                    <textarea name="fichaje_observaciones_edit" id="edit_fichaje_obs" class="form-control form-control-sm" rows="2" maxlength="255" placeholder="Solo este torneo (máx. 255 caracteres)"></textarea>
                                </div>
                            </div>
                            <p class="small text-muted mt-3 mb-0">Los datos personales se actualizan en toda la base (todos los torneos donde esté fichado).</p>
                        </div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-sm btn-primary">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php if ($tiene_liga_col && $tablas_ok): ?>
    <script>
    (function () {
        var modal = document.getElementById('modalEditarArbitro');
        if (!modal) return;
        function val(id, v) {
            var el = document.getElementById(id);
            if (el) el.value = v != null ? String(v) : '';
        }
        modal.addEventListener('show.bs.modal', function (ev) {
            var btn = ev.relatedTarget;
            if (!btn || !btn.getAttribute) return;
            var raw = btn.getAttribute('data-edit');
            if (!raw) return;
            var d;
            try { d = JSON.parse(raw); } catch (e) { return; }
            document.getElementById('edit_fichaje_id').value = d.fichaje_id || '';
            val('edit_apellido', d.apellido);
            val('edit_nombre', d.nombre);
            val('edit_dni', d.dni);
            val('edit_fecha_nac', d.fecha_nacimiento && d.fecha_nacimiento.indexOf(' ') !== -1 ? d.fecha_nacimiento.split(' ')[0] : d.fecha_nacimiento);
            val('edit_email', d.email);
            val('edit_telefono', d.telefono);
            val('edit_direccion', d.direccion);
            val('edit_persona_obs', d.persona_observaciones);
            val('edit_fichaje_obs', d.fichaje_observaciones);
            var sel = document.getElementById('edit_liga_select');
            if (sel) {
                var lid = d.liga_id;
                sel.value = lid && String(lid) !== '0' ? String(lid) : '';
            }
        });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
