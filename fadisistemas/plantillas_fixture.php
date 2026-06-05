<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

// Solo admin puede gestionar plantillas de fixture
requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Plantilla seleccionada para editar (GET)
$plantilla_editar_id = isset($_GET['plantilla_id']) ? (int)$_GET['plantilla_id'] : 0;
$plantilla_editar = null;
if ($plantilla_editar_id > 0) {
    $r_pe = $db->query("SELECT * FROM plantillas_fixture WHERE id = $plantilla_editar_id LIMIT 1");
    if ($r_pe && $r_pe->num_rows > 0) {
        $plantilla_editar = $r_pe->fetch_assoc();
    }
}

// Guardar plantilla (formato: una línea por partido: numero_fecha,local,visitante)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_plantilla']) && isset($_POST['plantilla_id'])) {
    $plantilla_id_post = (int)$_POST['plantilla_id'];
    $plantilla_editar_id = $plantilla_id_post;
    $r_pl = $db->query("SELECT * FROM plantillas_fixture WHERE id = $plantilla_id_post LIMIT 1");
    if (!$r_pl || $r_pl->num_rows === 0) {
        $mensaje = "Plantilla no encontrada.";
        $tipo_mensaje = "danger";
    } else {
        $pl = $r_pl->fetch_assoc();
        $cant_equipos = (int)$pl['cantidad_equipos'];
        $cant_fechas = (int)$pl['cantidad_fechas'];
        $max_fecha = $cant_equipos == 18 ? 17 : 38;
        $esperado = $cant_equipos == 18 ? 153 : 380;

        $lineas = trim($_POST['datos_fixture'] ?? '');
        $lineas = array_filter(array_map('trim', explode("\n", str_replace("\r", '', $lineas))));

        $partidos = [];
        $errores = [];
        foreach ($lineas as $i => $linea) {
            if ($linea === '') continue;
            $linea_lower = strtolower(trim($linea));
            if (preg_match('/^(fecha|numero|local|visitante|header|encabezado)/i', $linea_lower) ||
                (preg_match('/^[a-z]/i', $linea_lower) && !preg_match('/^\d+/', $linea))) {
                continue;
            }
            $partes = preg_split('/[\s,;]+/', $linea, -1, PREG_SPLIT_NO_EMPTY);
            if (count($partes) < 3) {
                $errores[] = "Línea " . ($i + 1) . ": se necesitan al menos 3 valores (fecha, local, visitante).";
                continue;
            }
            $fecha = (int)$partes[0];
            $local = (int)$partes[1];
            $visitante = (int)$partes[2];
            if ($fecha < 1 || $fecha > $max_fecha) {
                $errores[] = "Línea " . ($i + 1) . ": fecha debe estar entre 1 y $max_fecha, recibido: $fecha";
                continue;
            }
            if ($local < 1 || $local > $cant_equipos) {
                $errores[] = "Línea " . ($i + 1) . ": equipo local debe estar entre 1 y $cant_equipos, recibido: $local";
                continue;
            }
            if ($visitante < 1 || $visitante > $cant_equipos) {
                $errores[] = "Línea " . ($i + 1) . ": equipo visitante debe estar entre 1 y $cant_equipos, recibido: $visitante";
                continue;
            }
            $partidos[] = ['fecha' => $fecha, 'local' => $local, 'visitante' => $visitante];
        }

        if (empty($errores) && count($partidos) !== $esperado) {
            $errores[] = "Se esperaban $esperado partidos. Recibidos: " . count($partidos);
        }

        if (!empty($errores)) {
            $mensaje = "<strong>Errores:</strong><br>" . implode("<br>", array_slice($errores, 0, 10)) . (count($errores) > 10 ? "<br>... (y " . (count($errores) - 10) . " más)" : "");
            $tipo_mensaje = "danger";
            $plantilla_editar = $pl;
        } else {
            try {
                $db->getConnection()->autocommit(FALSE);
                $db->query("DELETE FROM plantillas_fixture_detalle WHERE plantilla_id = $plantilla_id_post");
                $stmt = $db->prepare("INSERT INTO plantillas_fixture_detalle (plantilla_id, numero_fecha, local, visitante) VALUES (?, ?, ?, ?)");
                foreach ($partidos as $p) {
                    $stmt->bind_param("iiii", $plantilla_id_post, $p['fecha'], $p['local'], $p['visitante']);
                    $stmt->execute();
                }
                $db->getConnection()->commit();
                $mensaje = "Plantilla «" . htmlspecialchars($pl['nombre']) . "» guardada correctamente ($esperado partidos).";
                $tipo_mensaje = "success";
                auditLog('modificacion', 'plantillas_fixture', 'Plantilla ID ' . $plantilla_id_post . ' — ' . $pl['nombre'], $esperado . ' partidos');
                $plantilla_editar = $pl;
                $plantilla_editar_id = $plantilla_id_post;
            } catch (Exception $e) {
                $db->getConnection()->rollback();
                $mensaje = "Error al guardar: " . $e->getMessage();
                $tipo_mensaje = "danger";
            } finally {
                $db->getConnection()->autocommit(TRUE);
            }
        }
    }
}

// Listar plantillas
$plantillas = [];
$r = $db->query("SELECT p.*, (SELECT COUNT(*) FROM plantillas_fixture_detalle d WHERE d.plantilla_id = p.id) AS total_partidos FROM plantillas_fixture p ORDER BY p.cantidad_equipos");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        // Corregir cantidad_fechas si es incorrecta (20 equipos debe tener 38 fechas)
        if ($row['cantidad_equipos'] == 20 && $row['cantidad_fechas'] != 38) {
            $db->query("UPDATE plantillas_fixture SET cantidad_fechas = 38, nombre = '20 equipos (38 fechas)' WHERE id = " . (int)$row['id']);
            $row['cantidad_fechas'] = 38;
            $row['nombre'] = '20 equipos (38 fechas)';
        }
        $plantillas[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Plantillas de Fixture - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Plantillas de Fixture</h1>
        <p class="text-muted">Define el fixture por cantidad de equipos. Al crear un torneo eliges 18 o 20 equipos por división; al cargar el fixture se usa la plantilla correspondiente.</p>
        
        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                <?php echo $tipo_mensaje === 'danger' ? $mensaje : htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="mb-0">Plantillas disponibles</h5></div>
                    <div class="card-body">
                        <table class="table table-sm">
                            <thead><tr><th>Plantilla</th><th>Fechas</th><th>Partidos</th><th>Estado</th></tr></thead>
                            <tbody>
                                <?php 
                                $tiene18 = false;
                                $tiene20 = false;
                                foreach ($plantillas as $p): 
                                    if ($p['cantidad_equipos'] == 18) $tiene18 = true;
                                    if ($p['cantidad_equipos'] == 20) $tiene20 = true;
                                    $esperado = $p['cantidad_equipos'] == 18 ? 153 : 380;
                                    $ok = ((int)$p['total_partidos']) === $esperado;
                                    // Asegurar que 20 equipos muestre 38 fechas
                                    $fechas_mostrar = $p['cantidad_equipos'] == 20 ? 38 : $p['cantidad_fechas'];
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($p['nombre']); ?></td>
                                        <td><strong><?php echo $fechas_mostrar; ?></strong> fechas</td>
                                        <td><?php echo $p['total_partidos']; ?> / <?php echo $esperado; ?></td>
                                        <td><?php echo $ok ? '<span class="badge bg-success">OK</span>' : '<span class="badge bg-warning">Incompleta</span>'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$tiene18): ?>
                                    <tr><td colspan="3" class="text-muted">Ejecute <code>plantillas_fixture_seed.sql</code> para crear la plantilla de 18 equipos.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="mb-0">Editar plantilla</h5></div>
                    <div class="card-body">
                        <form method="get" action="plantillas_fixture.php" class="mb-4">
                            <label for="plantilla_id" class="form-label">Seleccionar plantilla para editar</label>
                            <div class="d-flex gap-2">
                                <select name="plantilla_id" id="plantilla_id" class="form-select" onchange="this.form.submit()">
                                    <option value="">-- Elegir plantilla --</option>
                                    <?php foreach ($plantillas as $p): ?>
                                        <option value="<?php echo (int)$p['id']; ?>" <?php echo ($plantilla_editar_id === (int)$p['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($p['nombre']); ?> (<?php echo $p['cantidad_equipos']; ?> eq., <?php echo $p['cantidad_fechas']; ?> fechas)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline-primary">Ir</button>
                            </div>
                        </form>

                        <?php if ($plantilla_editar): 
                            $esperado = $plantilla_editar['cantidad_equipos'] == 18 ? 153 : 380;
                            $max_fecha = $plantilla_editar['cantidad_equipos'] == 18 ? 17 : 38;
                        ?>
                        <div class="border-top pt-3">
                            <h6 class="mb-2">Cargar / Editar: <?php echo htmlspecialchars($plantilla_editar['nombre']); ?></h6>
                            <p class="small text-muted">Formato: una línea por partido con <strong>numero_fecha, local, visitante</strong>. Equipos del 1 al <?php echo $plantilla_editar['cantidad_equipos']; ?>, fechas del 1 al <?php echo $max_fecha; ?>. Total: <?php echo $esperado; ?> líneas.</p>
                            <p class="small text-muted">Ejemplo: <code>1,10,9</code> <code>1,2,6</code> …</p>
                            <form method="POST">
                                <input type="hidden" name="guardar_plantilla" value="1">
                                <input type="hidden" name="plantilla_id" value="<?php echo (int)$plantilla_editar['id']; ?>">
                                <div class="mb-3">
                                    <label for="datos_fixture" class="form-label">Datos del fixture (fecha, local, visitante)</label>
                                    <textarea class="form-control font-monospace small" id="datos_fixture" name="datos_fixture" rows="12" placeholder="1,1,20&#10;1,2,19&#10;..."><?php
                                    $det = $db->query("SELECT numero_fecha, local, visitante FROM plantillas_fixture_detalle WHERE plantilla_id = " . (int)$plantilla_editar['id'] . " ORDER BY numero_fecha, id");
                                    if ($det && $det->num_rows > 0) {
                                        $lineas = [];
                                        while ($row = $det->fetch_assoc()) {
                                            $lineas[] = $row['numero_fecha'] . ',' . $row['local'] . ',' . $row['visitante'];
                                        }
                                        echo htmlspecialchars(implode("\n", $lineas));
                                    }
                                    ?></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary">Guardar plantilla</button>
                            </form>
                        </div>
                        <?php else: ?>
                        <p class="text-muted small mb-0">Elegí una plantilla arriba para cargar o editar sus partidos.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
