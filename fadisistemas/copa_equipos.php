<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

// Solo admin puede gestionar asignación de clubes a torneos de copa
requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Obtener torneos "de copa": cualquier torneo cuya cantidad de equipos_por_division
// NO sea 18 ni 20 (las ligas normales usan solo 18 o 20 equipos por división).
$torneos_copa = [];
$rt = $db->query("SELECT id, nombre, año FROM torneos WHERE equipos_por_division NOT IN (18,20) ORDER BY año DESC, id DESC");
if ($rt && $rt->num_rows > 0) {
    while ($row = $rt->fetch_assoc()) {
        $torneos_copa[] = $row;
    }
}

$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if (!$torneo_id && !empty($torneos_copa)) {
    $torneo_id = (int)$torneos_copa[0]['id'];
}

$torneo_sel = null;
$zonas = [];
$zona_id = isset($_GET['zona_id']) ? (int)$_GET['zona_id'] : 0;

if ($torneo_id) {
    $r = $db->query("SELECT * FROM torneos WHERE id = $torneo_id LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $torneo_sel = $r->fetch_assoc();
    }
    $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas[] = $z;
        }
    }
    if (!$zona_id && !empty($zonas)) {
        $zona_id = (int)$zonas[0]['id'];
    }
}

// Cantidad objetivo de clubes para esta copa (si ya se guardó en el torneo, usar ese valor)
$cantidad_copa = 0;
if ($torneo_sel && (int)$torneo_sel['equipos_por_division'] > 0) {
    $cantidad_copa = (int)$torneo_sel['equipos_por_division'];
}

// Categorías activas (para elegir cuáles juegan la copa)
$categorias_activas = [];
$res_cat = $db->query("SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento DESC");
if ($res_cat) {
    while ($row = $res_cat->fetch_assoc()) {
        $categorias_activas[] = [
            'id' => (int)$row['id'],
            'nombre' => $row['nombre'],
            'anio' => $row['año_nacimiento'],
        ];
    }
}
// Por defecto: se seleccionan todas las categorías activas
$categorias_seleccionadas = array_column($categorias_activas, 'id');

// Leer POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $torneo_id = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : $torneo_id;
    $zona_id = isset($_POST['zona_id']) ? (int)$_POST['zona_id'] : $zona_id;
    $cantidad_copa_post = isset($_POST['cantidad_copa']) ? (int)$_POST['cantidad_copa'] : 0;
    // Categorías seleccionadas explícitamente en el formulario
    if (isset($_POST['categorias']) && is_array($_POST['categorias'])) {
        $categorias_seleccionadas = array_map('intval', $_POST['categorias']);
        $categorias_seleccionadas = array_values(array_unique(array_filter($categorias_seleccionadas)));
    }

    if ($torneo_id > 0) {
        $r = $db->query("SELECT * FROM torneos WHERE id = $torneo_id LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $torneo_sel = $r->fetch_assoc();
        }
    }

    if ($accion === 'guardar_equipos' || $accion === 'guardar_generar') {
        if (!$torneo_sel) {
            $mensaje = 'Torneo no encontrado.';
            $tipo_mensaje = 'danger';
        } elseif ($zona_id <= 0) {
            $mensaje = 'Seleccioná una división/zona.';
            $tipo_mensaje = 'danger';
        } else {
            $cantidad_copa = $cantidad_copa_post > 0 ? $cantidad_copa_post : $cantidad_copa;
            if ($cantidad_copa <= 0) {
                $mensaje = 'Indicá la cantidad de clubes de la copa (ej. 64).';
                $tipo_mensaje = 'danger';
            } elseif (empty($categorias_seleccionadas)) {
                $mensaje = 'Seleccioná al menos una categoría que juegue esta copa.';
                $tipo_mensaje = 'danger';
            } else {
                // Leer clubes asignados 1..N
                $clubes_por_pos = [];
                $usados = [];
                $error = '';
                for ($i = 1; $i <= $cantidad_copa; $i++) {
                    $cid = isset($_POST['club_'.$i]) ? (int)$_POST['club_'.$i] : 0;
                    if ($cid > 0) {
                        if (isset($usados[$cid])) {
                            $error = 'No se pueden repetir clubes. Revisá la posición '.$i.'.';
                            break;
                        }
                        $usados[$cid] = true;
                        $clubes_por_pos[$i] = $cid;
                    }
                }
                if ($error !== '') {
                    $mensaje = $error;
                    $tipo_mensaje = 'danger';
                } elseif (count($clubes_por_pos) !== $cantidad_copa) {
                    $mensaje = 'Debés completar los '.$cantidad_copa.' clubes (no dejes posiciones vacías).';
                    $tipo_mensaje = 'danger';
                } else {
                    // Guardar en equipos_torneo: limpiar zona y recrear
                    $db->query("DELETE FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_id");
                    $stmt_eq = $db->prepare("INSERT INTO equipos_torneo (torneo_id, club_id, zona_id, numero_equipo, activo) VALUES (?, ?, ?, ?, 1)");
                    foreach ($clubes_por_pos as $pos => $cid) {
                        $stmt_eq->bind_param("iiii", $torneo_id, $cid, $zona_id, $pos);
                        $stmt_eq->execute();
                    }
                    // Guardar cantidad en torneos.equipos_por_division para referencia futura
                    $db->query("UPDATE torneos SET equipos_por_division = ".(int)$cantidad_copa." WHERE id = $torneo_id");

                    $mensaje = 'Clubes asignados correctamente a la copa.';
                    $tipo_mensaje = 'success';

                    // Opcional: generar 32avos (ronda 1) si se pidió y la cantidad es potencia de 2
                    if ($accion === 'guardar_generar') {
                        // Crear fecha 1 si no existe
                        $res_ff = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND numero_fecha = 1 LIMIT 1");
                        if ($res_ff && $res_ff->num_rows > 0) {
                            $ff_id = (int)$res_ff->fetch_assoc()['id'];
                        } else {
                            $stmt_ff = $db->prepare("INSERT INTO fechas_fixture (torneo_id, zona_id, numero_fecha) VALUES (?, ?, 1)");
                            $stmt_ff->bind_param("ii", $torneo_id, $zona_id);
                            $stmt_ff->execute();
                            $ff_id = (int)$db->getLastInsertId();
                        }
                        // Categorías que juegan esta copa (las seleccionadas en el formulario)
                        $cats = $categorias_seleccionadas;
                        // Mapear numero_equipo -> equipo_id
                        $equipos_map = [];
                        $req = $db->query("SELECT id, numero_equipo FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_id");
                        if ($req) {
                            while ($eq = $req->fetch_assoc()) {
                                $equipos_map[(int)$eq['numero_equipo']] = (int)$eq['id'];
                            }
                        }
                        // Generar partidos solo si no existen aún para esta fecha
                        $total_nuevos = 0;
                        $pares = $cantidad_copa / 2;
                        for ($i = 0; $i < $pares; $i++) {
                            $pos_local = $i * 2 + 1;
                            $pos_visit = $i * 2 + 2;
                            if (!isset($equipos_map[$pos_local]) || !isset($equipos_map[$pos_visit])) continue;
                            $equipo_local_id = $equipos_map[$pos_local];
                            $equipo_visitante_id = $equipos_map[$pos_visit];
                            foreach ($cats as $cat_id) {
                                $chk = $db->query("SELECT id FROM partidos WHERE torneo_id = $torneo_id AND fecha_fixture_id = $ff_id AND categoria_id = $cat_id AND equipo_local_id = $equipo_local_id AND equipo_visitante_id = $equipo_visitante_id LIMIT 1");
                                if ($chk && $chk->num_rows > 0) continue;
                                $stmt_p = $db->prepare("INSERT INTO partidos (torneo_id, fecha_fixture_id, zona_id, categoria_id, equipo_local_id, equipo_visitante_id) VALUES (?, ?, ?, ?, ?, ?)");
                                $stmt_p->bind_param("iiiiii", $torneo_id, $ff_id, $zona_id, $cat_id, $equipo_local_id, $equipo_visitante_id);
                                $stmt_p->execute();
                                $total_nuevos++;
                            }
                        }
                        $mensaje .= "<br>Se generaron automáticamente $total_nuevos partidos para la ronda inicial (32avos si son 64 clubes).";
                    }
                    auditLog('modificacion', 'copa_equipos', 'Torneo ID ' . $torneo_id . ' zona ' . $zona_id, strip_tags(str_replace('<br>', ' ', $mensaje)));
                }
            }
        }
    }
}

// Volver a cargar cantidad_copa desde torneo si no viene de POST
if ($torneo_sel && $cantidad_copa === 0 && (int)$torneo_sel['equipos_por_division'] > 0) {
    $cantidad_copa = (int)$torneo_sel['equipos_por_division'];
}

// Cargar clubes existentes para los selects
$clubes = [];
$res_clubes = $db->query("SELECT id, nombre FROM clubes WHERE activo = 1 ORDER BY nombre");
if ($res_clubes) while ($row = $res_clubes->fetch_assoc()) $clubes[] = $row;

// Cargar asignaciones actuales (si ya existen)
$asignados = [];
if ($torneo_id && $zona_id) {
    $req_asig = $db->query("SELECT club_id, numero_equipo FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_id ORDER BY numero_equipo");
    if ($req_asig) {
        while ($row = $req_asig->fetch_assoc()) {
            $asignados[(int)$row['numero_equipo']] = (int)$row['club_id'];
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
    <title>Asignar clubes a copa - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-3">Asignar clubes a torneo de copa</h1>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje ?: 'info'; ?>"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <?php if (empty($torneos_copa)): ?>
            <div class="alert alert-info">No hay torneos de copa creados (torneos con equipos_por_division = 0).</div>
        <?php else: ?>
            <form method="get" class="row g-2 mb-3">
                <div class="col-md-6">
                    <label class="form-label small">Torneo de copa</label>
                    <select name="torneo_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($torneos_copa as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php echo $torneo_id === (int)$t['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small">División / Zona</label>
                    <select name="zona_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($zonas as $z): ?>
                            <option value="<?php echo (int)$z['id']; ?>" <?php echo $zona_id === (int)$z['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($z['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>

            <?php if ($torneo_sel && $zona_id && !empty($clubes)): ?>
                <form method="post">
                    <input type="hidden" name="accion" id="accion_copa" value="guardar_equipos">
                    <input type="hidden" name="torneo_id" value="<?php echo (int)$torneo_id; ?>">
                    <input type="hidden" name="zona_id" value="<?php echo (int)$zona_id; ?>">
                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label small">Cantidad de clubes en la copa</label>
                            <input type="number" name="cantidad_copa" class="form-control form-control-sm" min="4" step="1" value="<?php echo $cantidad_copa ?: ''; ?>" placeholder="Ej: 64">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label small">Categorías que juegan esta copa</label>
                            <div class="border rounded p-2" style="max-height: 180px; overflow-y: auto;">
                                <?php if (empty($categorias_activas)): ?>
                                    <div class="text-muted small">No hay categorías activas configuradas.</div>
                                <?php else: ?>
                                    <div class="row g-1">
                                        <?php foreach ($categorias_activas as $cat): ?>
                                            <div class="col-sm-6 col-md-4">
                                                <div class="form-check form-check-sm">
                                                    <input class="form-check-input" type="checkbox" name="categorias[]" id="cat_<?php echo $cat['id']; ?>" value="<?php echo $cat['id']; ?>" <?php echo in_array($cat['id'], $categorias_seleccionadas, true) ? 'checked' : ''; ?>>
                                                    <label class="form-check-label small" for="cat_<?php echo $cat['id']; ?>">
                                                        <?php echo htmlspecialchars($cat['nombre'] . ' ' . $cat['anio']); ?>
                                                    </label>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex align-items-center gap-2 mt-2">
                                <button type="submit" class="btn btn-primary btn-sm" onclick="document.getElementById('accion_copa').value='guardar_equipos';">Guardar clubes</button>
                                <button type="submit" class="btn btn-success btn-sm" onclick="document.getElementById('accion_copa').value='guardar_generar';">Guardar y generar partidos iniciales</button>
                                <a href="torneos.php" class="btn btn-outline-secondary btn-sm">Volver a torneos</a>
                            </div>
                        </div>
                    </div>

                    <?php if ($cantidad_copa > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 80px;">N.º</th>
                                        <th>Club</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php for ($i = 1; $i <= $cantidad_copa; $i++): ?>
                                        <tr>
                                            <td><?php echo $i; ?></td>
                                            <td>
                                                <select name="club_<?php echo $i; ?>" class="form-select form-select-sm copa-asign-club">
                                                    <option value="">(Seleccionar club)</option>
                                                    <?php foreach ($clubes as $c): ?>
                                                        <option value="<?php echo (int)$c['id']; ?>" <?php echo (isset($asignados[$i]) && $asignados[$i] === (int)$c['id']) ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($c['nombre']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                        </tr>
                                    <?php endfor; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mt-2 mb-0">Cada número representa una posición en la llave (semilla). El sistema no permitirá repetir el mismo club al guardar.</p>
                    <?php endif; ?>
                </form>
            <?php elseif (empty($clubes)): ?>
                <div class="alert alert-warning mt-3">No hay clubes activos cargados en la base de datos.</div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

