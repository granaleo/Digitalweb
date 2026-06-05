<?php
/**
 * Recusar árbitros: un club registra que no acepta a un árbitro para el resto del torneo.
 * Acceso: administrador o permiso asignacion_arbitros.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/TorneosHelper.php';
require_once __DIR__ . '/includes/audit.php';

requireAuth();
if (!esAdmin() && !tienePermiso('asignacion_arbitros')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

$tiene_tabla = false;
$rt = @$db->query("SHOW TABLES LIKE 'club_recusas_arbitro'");
if ($rt && $rt->num_rows > 0) {
    $tiene_tabla = true;
}

$torneos = [];
$r = $db->query('SELECT * FROM torneos ORDER BY activo DESC, `año` DESC, id DESC');
if ($r) {
    while ($t = $r->fetch_assoc()) {
        $torneos[] = $t;
    }
}

$torneo_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($torneo_id > 0 && !empty($torneos)) {
    $ok = false;
    foreach ($torneos as $t) {
        if ((int) $t['id'] === $torneo_id) {
            $ok = true;
            break;
        }
    }
    if (!$ok) {
        $torneo_id = 0;
    }
}
if (!$torneo_id && !empty($torneos)) {
    $tp = getTorneoPrincipal();
    if ($tp) {
        $pid = (int) $tp['id'];
        foreach ($torneos as $t) {
            if ((int) $t['id'] === $pid) {
                $torneo_id = $pid;
                break;
            }
        }
    }
    if (!$torneo_id) {
        foreach ($torneos as $t) {
            if ((int) ($t['activo'] ?? 0) === 1) {
                $torneo_id = (int) $t['id'];
                break;
            }
        }
    }
    if (!$torneo_id) {
        $torneo_id = (int) $torneos[0]['id'];
    }
}

/** @return array<int, array{id:int,nombre:string}> */
function recusas_clubes_torneo(mysqli $conn, int $torneo_id): array
{
    $tid = (int) $torneo_id;
    $out = [];
    $sql = "SELECT DISTINCT c.id, c.nombre
        FROM equipos_torneo et
        INNER JOIN clubes c ON c.id = et.club_id
        WHERE et.torneo_id = $tid AND et.activo = 1 AND c.activo = 1
        ORDER BY c.nombre";
    $r = $conn->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $out[] = ['id' => (int) $row['id'], 'nombre' => (string) $row['nombre']];
        }
    }
    return $out;
}

/** @return array<int, array{persona_id:int,apellido:string,nombre:string}> */
function recusas_arbitros_torneo(mysqli $conn, int $torneo_id): array
{
    $tid = (int) $torneo_id;
    $out = [];
    $sql = "SELECT DISTINCT f.persona_id, p.apellido, p.nombre, l.nombre AS liga_nombre
        FROM fichajes_torneo f
        INNER JOIN personas p ON p.id = f.persona_id
        LEFT JOIN ligas_arbitros l ON l.id = f.liga_arbitro_id
        WHERE f.torneo_id = $tid AND f.funcion = 'arbitro' AND f.activo = 1 AND p.activo = 1
        ORDER BY (l.id IS NULL OR TRIM(COALESCE(l.nombre, '')) = '') ASC,
            COALESCE(l.nombre, '') ASC, p.apellido ASC, p.nombre ASC";
    $r = $conn->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $out[] = [
                'persona_id' => (int) $row['persona_id'],
                'apellido' => (string) $row['apellido'],
                'nombre' => (string) $row['nombre'],
            ];
        }
    }
    return $out;
}

function recusas_ids_set(array $items, string $key): array
{
    $s = [];
    foreach ($items as $it) {
        $s[(int) ($it[$key] ?? 0)] = true;
    }
    return $s;
}

$clubes_torneo = $torneo_id > 0 ? recusas_clubes_torneo($db->getConnection(), $torneo_id) : [];
$arbitros_torneo = $torneo_id > 0 ? recusas_arbitros_torneo($db->getConnection(), $torneo_id) : [];
$ids_club_ok = recusas_ids_set($clubes_torneo, 'id');
$ids_arbitro_ok = recusas_ids_set($arbitros_torneo, 'persona_id');

// --- POST alta
if ($tiene_tabla && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nueva_recusa'])) {
    $tid = (int) ($_POST['torneo_id'] ?? 0);
    $cid = (int) ($_POST['club_id'] ?? 0);
    $pid = (int) ($_POST['persona_id'] ?? 0);
    $motivo = trim((string) ($_POST['motivo'] ?? ''));
    $motivo_db = $motivo === '' ? null : mb_substr($motivo, 0, 500);
    if ($tid <= 0 || $cid <= 0 || $pid <= 0) {
        $mensaje = 'Seleccioná torneo, club y árbitro.';
        $tipo_mensaje = 'danger';
    } elseif ($tid !== $torneo_id) {
        $mensaje = 'Torneo inconsistente. Volvé a cargar la página.';
        $tipo_mensaje = 'danger';
    } elseif (!isset($ids_club_ok[$cid]) || !isset($ids_arbitro_ok[$pid])) {
        $mensaje = 'El club o el árbitro no pertenecen a este torneo.';
        $tipo_mensaje = 'danger';
    } else {
        $stmt = $db->prepare('INSERT INTO club_recusas_arbitro (torneo_id, club_id, persona_id, motivo, activo) VALUES (?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), activo = 1, updated_at = CURRENT_TIMESTAMP');
        $stmt->bind_param('iiis', $tid, $cid, $pid, $motivo_db);
        if ($stmt->execute()) {
            auditLog('alta', 'club_recusas_arbitro', "Torneo $tid club $cid árbitro persona $pid", $motivo_db);
            header('Location: recusas_arbitros.php?torneo_id=' . $torneo_id . '&msg=ok_alta');
            exit;
        }
        $mensaje = 'No se pudo guardar: ' . htmlspecialchars($stmt->error, ENT_QUOTES, 'UTF-8');
        $tipo_mensaje = 'danger';
    }
}

// --- POST editar motivo
if ($tiene_tabla && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_recusa'])) {
    $rid = (int) ($_POST['recusa_id'] ?? 0);
    $motivo = trim((string) ($_POST['motivo_edit'] ?? ''));
    $motivo_db = $motivo === '' ? null : mb_substr($motivo, 0, 500);
    $tid = (int) ($_POST['torneo_id'] ?? 0);
    if ($rid <= 0 || $tid !== $torneo_id) {
        $mensaje = 'Datos inválidos.';
        $tipo_mensaje = 'danger';
    } else {
        $stmt = $db->prepare('UPDATE club_recusas_arbitro SET motivo = ? WHERE id = ? AND torneo_id = ?');
        $stmt->bind_param('sii', $motivo_db, $rid, $torneo_id);
        if ($stmt->execute()) {
            auditLog('modificacion', 'club_recusas_arbitro', "Recusa id $rid", (string) $motivo_db);
            header('Location: recusas_arbitros.php?torneo_id=' . $torneo_id . '&msg=ok_edit');
            exit;
        }
        $mensaje = 'No se pudo actualizar.';
        $tipo_mensaje = 'danger';
    }
}

// --- POST desactivar / reactivar
if ($tiene_tabla && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_recusa'])) {
    $rid = (int) ($_POST['recusa_id'] ?? 0);
    $activar = isset($_POST['activar']) && (int) $_POST['activar'] === 1;
    if ($rid <= 0) {
        $mensaje = 'Registro inválido.';
        $tipo_mensaje = 'danger';
    } else {
        $nuevo = $activar ? 1 : 0;
        $stmt = $db->prepare('UPDATE club_recusas_arbitro SET activo = ? WHERE id = ? AND torneo_id = ?');
        $stmt->bind_param('iii', $nuevo, $rid, $torneo_id);
        if ($stmt->execute()) {
            auditLog('modificacion', 'club_recusas_arbitro', ($activar ? 'Reactivada' : 'Desactivada') . " id $rid", "Torneo $torneo_id");
            $q = $activar ? 'ok_react' : 'ok_baja';
            header('Location: recusas_arbitros.php?torneo_id=' . $torneo_id . '&msg=' . $q);
            exit;
        }
        $mensaje = 'No se pudo cambiar el estado.';
        $tipo_mensaje = 'danger';
    }
}

if (isset($_GET['msg'])) {
    switch ($_GET['msg']) {
        case 'ok_alta':
            $mensaje = 'Recusa registrada.';
            $tipo_mensaje = 'success';
            break;
        case 'ok_edit':
            $mensaje = 'Recusa actualizada.';
            $tipo_mensaje = 'success';
            break;
        case 'ok_baja':
            $mensaje = 'Recusa desactivada (no bloquea asignaciones hasta que la reactives).';
            $tipo_mensaje = 'success';
            break;
        case 'ok_react':
            $mensaje = 'Recusa reactivada.';
            $tipo_mensaje = 'success';
            break;
        default:
            break;
    }
}

$recusas_lista = [];
if ($tiene_tabla && $torneo_id > 0) {
    $tid = (int) $torneo_id;
    $sql = "SELECT r.id, r.club_id, r.persona_id, r.motivo, r.activo,
            c.nombre AS club_nombre, p.apellido, p.nombre AS persona_nombre
        FROM club_recusas_arbitro r
        INNER JOIN clubes c ON c.id = r.club_id
        INNER JOIN personas p ON p.id = r.persona_id
        WHERE r.torneo_id = $tid
        ORDER BY r.activo DESC, c.nombre, p.apellido, p.nombre, r.id DESC";
    $r = $db->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $recusas_lista[] = $row;
        }
    }
}

$torneo_nombre = '';
foreach ($torneos as $t) {
    if ((int) $t['id'] === $torneo_id) {
        $torneo_nombre = (string) ($t['nombre'] ?? '');
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Recusar árbitros - <?php echo htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
    <div class="container mt-4">
        <h1 class="h3 mb-2">Recusar árbitros</h1>
        <p class="text-muted">Un club puede registrar que <strong>no acepta</strong> que un árbitro determinado dirija sus partidos en el torneo. En <strong>Asignación de árbitros</strong> no podrás designar a ese árbitro en cruces donde participe ese club (local o visitante), mientras la recusa esté <strong>activa</strong>.</p>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <?php if (!$tiene_tabla): ?>
            <div class="alert alert-warning">
                Falta la tabla <code>club_recusas_arbitro</code>. Ejecutá en MySQL el archivo
                <strong>club_recusas_arbitro_migracion.sql</strong>.
            </div>
        <?php elseif (empty($torneos)): ?>
            <div class="alert alert-info">No hay torneos cargados.</div>
        <?php else: ?>
            <form method="get" class="mb-4">
                <label class="form-label">Torneo</label>
                <div class="d-flex gap-2 flex-wrap align-items-end">
                    <select name="torneo_id" class="form-select" style="max-width: 360px;">
                        <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === $torneo_id ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] . ' (' . (int) $t['año'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                <?php echo empty($t['activo']) ? ' — inactivo' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary">Ver</button>
                </div>
            </form>

            <?php if ($torneo_id > 0): ?>
                <div class="card mb-4">
                    <div class="card-header">Nueva recusación</div>
                    <div class="card-body">
                        <?php if (empty($clubes_torneo)): ?>
                            <p class="text-muted mb-0">No hay clubes en este torneo (equipos_torneo). Cargá el fixture o los equipos primero.</p>
                        <?php elseif (empty($arbitros_torneo)): ?>
                            <p class="text-muted mb-0">No hay árbitros fichados en este torneo. Usá la pantalla <a href="arbitros.php?torneo_id=<?php echo (int) $torneo_id; ?>">Árbitros</a>.</p>
                        <?php else: ?>
                            <form method="post" class="row g-3">
                                <input type="hidden" name="nueva_recusa" value="1">
                                <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
                                <div class="col-md-4">
                                    <label class="form-label">Club que recusa</label>
                                    <select name="club_id" class="form-select" required>
                                        <option value="">— Elegir —</option>
                                        <?php foreach ($clubes_torneo as $c): ?>
                                            <option value="<?php echo (int) $c['id']; ?>"><?php echo htmlspecialchars($c['nombre'], ENT_QUOTES, 'UTF-8'); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Árbitro recusado</label>
                                    <select name="persona_id" class="form-select" required>
                                        <option value="">— Elegir —</option>
                                        <?php foreach ($arbitros_torneo as $a): ?>
                                            <option value="<?php echo (int) $a['persona_id']; ?>">
                        <?php echo htmlspecialchars($a['apellido'] . ', ' . $a['nombre'], ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Motivo (opcional)</label>
                                    <input type="text" name="motivo" class="form-control" maxlength="500" placeholder="Breve detalle interno">
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary">Registrar recusa</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">Recusaciones del torneo: <?php echo htmlspecialchars($torneo_nombre, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="card-body p-0">
                        <?php if (empty($recusas_lista)): ?>
                            <p class="text-muted p-3 mb-0">No hay registros. Las recusas inactivas se listan abajo para historial.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Club</th>
                                            <th>Árbitro</th>
                                            <th>Estado</th>
                                            <th>Motivo</th>
                                            <th class="text-end" style="width: 200px;">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recusas_lista as $rec): ?>
                                            <tr class="<?php echo empty($rec['activo']) ? 'table-secondary' : ''; ?>">
                                                <td><?php echo htmlspecialchars($rec['club_nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td><?php echo htmlspecialchars($rec['apellido'] . ', ' . $rec['persona_nombre'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td>
                                                    <?php if (!empty($rec['activo'])): ?>
                                                        <span class="badge bg-danger">Activa</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Inactiva</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <form method="post" class="d-flex gap-1 align-items-start">
                                                        <input type="hidden" name="guardar_recusa" value="1">
                                                        <input type="hidden" name="recusa_id" value="<?php echo (int) $rec['id']; ?>">
                                                        <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
                                                        <input type="text" name="motivo_edit" class="form-control form-control-sm" maxlength="500"
                                                               value="<?php echo htmlspecialchars((string) ($rec['motivo'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                                               placeholder="Motivo">
                                                        <button type="submit" class="btn btn-sm btn-outline-primary flex-shrink-0">Guardar</button>
                                                    </form>
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    <?php if (!empty($rec['activo'])): ?>
                                                        <form method="post" class="d-inline" onsubmit="return confirm('¿Desactivar esta recusa? Podrás volver a asignar ese árbitro a partidos de ese club.');">
                                                            <input type="hidden" name="toggle_recusa" value="1">
                                                            <input type="hidden" name="recusa_id" value="<?php echo (int) $rec['id']; ?>">
                                                            <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
                                                            <input type="hidden" name="activar" value="0">
                                                            <button type="submit" class="btn btn-sm btn-outline-warning">Desactivar</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="post" class="d-inline">
                                                            <input type="hidden" name="toggle_recusa" value="1">
                                                            <input type="hidden" name="recusa_id" value="<?php echo (int) $rec['id']; ?>">
                                                            <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
                                                            <input type="hidden" name="activar" value="1">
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
            <?php endif; ?>

            <a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
