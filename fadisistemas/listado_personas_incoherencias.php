<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/TorneosHelper.php';
require_once 'includes/auth.php';

requireAuth();
if (!esAdmin() && !tienePermiso('fichaje') && !tienePermiso('listados') && !tienePermiso('listados_admin')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$tablas_ok = false;
$r1 = $db->query("SHOW TABLES LIKE 'personas'");
$r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
$r3 = $db->query("SHOW TABLES LIKE 'categorias'");
if ($r1 && $r1->num_rows > 0 && $r2 && $r2->num_rows > 0 && $r3 && $r3->num_rows > 0) {
    $tablas_ok = true;
}

$torneo_activo = null;
$incoherencias = [];
$anio_categoria_mas_chica = null;
$dni_max = isset($_GET['dni_max']) ? (int)$_GET['dni_max'] : 60000000;
$anio_min = isset($_GET['anio_min']) ? (int)$_GET['anio_min'] : 1910;
$puede_editar_personas = esAdmin() || tienePermiso('fichaje');

if ($dni_max <= 0) {
    $dni_max = 60000000;
}
if ($anio_min < 1800 || $anio_min > (int)date('Y')) {
    $anio_min = 1910;
}

if ($tablas_ok) {
    $torneo_activo = getTorneoPredeterminadoFichaje();
    if ($torneo_activo) {
        $tid = (int)$torneo_activo['id'];

        $sql_cat = "SELECT MAX(c.año_nacimiento) AS anio_cat_mas_chica
                    FROM fichajes_torneo ft
                    INNER JOIN categorias c ON c.id = ft.categoria_id
                    WHERE ft.torneo_id = $tid
                      AND ft.funcion = 'jugador'
                      AND ft.activo = 1";
        $res_cat = $db->query($sql_cat);
        if ($res_cat && ($row_cat = $res_cat->fetch_assoc())) {
            if (isset($row_cat['anio_cat_mas_chica']) && $row_cat['anio_cat_mas_chica'] !== null) {
                $anio_categoria_mas_chica = (int)$row_cat['anio_cat_mas_chica'];
            }
        }

        $sql = "SELECT
                    p.id,
                    p.apellido,
                    p.nombre,
                    p.dni,
                    p.fecha_nacimiento,
                    MAX(CASE WHEN ft.torneo_id = $tid AND ft.activo = 1 THEN 1 ELSE 0 END) AS fichada_en_torneo,
                    GROUP_CONCAT(DISTINCT CASE
                        WHEN ft.torneo_id = $tid AND ft.activo = 1
                        THEN COALESCE(cl.nombre, '(sin club)')
                        ELSE NULL
                    END ORDER BY cl.nombre SEPARATOR '; ') AS clubes,
                    GROUP_CONCAT(DISTINCT CASE
                        WHEN ft.torneo_id = $tid AND ft.activo = 1
                        THEN ft.funcion
                        ELSE NULL
                    END ORDER BY ft.funcion SEPARATOR '; ') AS funciones,
                    MAX(CASE
                        WHEN ft.torneo_id = $tid
                             AND ft.activo = 1
                             AND ft.funcion = 'jugador'
                             AND p.fecha_nacimiento IS NOT NULL
                             AND p.fecha_nacimiento <> '0000-00-00'
                             AND c.año_nacimiento IS NOT NULL
                             AND YEAR(p.fecha_nacimiento) > (c.año_nacimiento + 2)
                        THEN 1 ELSE 0
                    END) AS demasiado_chico_categoria
                FROM personas p
                LEFT JOIN fichajes_torneo ft ON ft.persona_id = p.id
                LEFT JOIN categorias c ON c.id = ft.categoria_id
                LEFT JOIN clubes cl ON cl.id = ft.club_id
                WHERE p.activo = 1
                GROUP BY p.id, p.apellido, p.nombre, p.dni, p.fecha_nacimiento
                ORDER BY p.apellido, p.nombre";

        $res = $db->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $flags = [];
                $dni_raw = trim((string)($row['dni'] ?? ''));
                $fecha = $row['fecha_nacimiento'] ?? null;

                if ($dni_raw !== '') {
                    if (!preg_match('/^[0-9]+$/', $dni_raw)) {
                        $flags[] = 'DNI no numérico';
                    } else {
                        $dni_num = (int)$dni_raw;
                        if ($dni_num > $dni_max) {
                            $flags[] = 'DNI mayor a ' . number_format($dni_max, 0, ',', '.');
                        }
                    }
                }

                if (!empty($fecha) && $fecha !== '0000-00-00') {
                    $anio_nac = (int)date('Y', strtotime($fecha));
                    $hoy = date('Y-m-d');
                    if ($fecha > $hoy) {
                        $flags[] = 'Fecha de nacimiento futura';
                    }
                    if ($anio_nac < $anio_min) {
                        $flags[] = 'Año de nacimiento menor a ' . $anio_min;
                    }
                    $edad = (int)date_diff(date_create($fecha), date_create($hoy))->y;
                    if ($edad > 110) {
                        $flags[] = 'Edad mayor a 110 años';
                    }
                    if ((int)$row['demasiado_chico_categoria'] === 1) {
                        $flags[] = 'Más de 2 años más chico que su categoría';
                    }
                    if ($anio_categoria_mas_chica !== null && $anio_nac > ($anio_categoria_mas_chica + 2)) {
                        $flags[] = 'Más de 2 años más chico que la categoría más chica del torneo';
                    }
                } else {
                    $flags[] = 'Sin fecha de nacimiento';
                }

                if (!empty($flags)) {
                    $incoherencias[] = [
                        'id' => (int)$row['id'],
                        'apellido' => (string)$row['apellido'],
                        'nombre' => (string)$row['nombre'],
                        'dni' => (string)($row['dni'] ?? ''),
                        'fecha_nacimiento' => (string)($row['fecha_nacimiento'] ?? ''),
                        'fichada_en_torneo' => (int)$row['fichada_en_torneo'] === 1,
                        'clubes' => (string)($row['clubes'] ?? ''),
                        'funciones' => (string)($row['funciones'] ?? ''),
                        'flags' => array_values(array_unique($flags))
                    ];
                }
            }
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
    <title>Personas con datos incoherentes - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="mb-0">Personas con datos incoherentes</h1>
        <a href="listados_admin.php" class="btn btn-secondary">Volver a listados</a>
    </div>
    <p class="text-muted mb-4">
        Control de DNI y fecha de nacimiento para detectar datos improbables. Incluye alertas por categoría del torneo activo.
    </p>

    <?php if (!$tablas_ok): ?>
        <div class="alert alert-warning">
            Faltan tablas requeridas (<code>personas</code>, <code>fichajes_torneo</code> o <code>categorias</code>).
        </div>
        <a href="listados_admin.php" class="btn btn-secondary">Volver a listados</a>
    <?php elseif (!$torneo_activo): ?>
        <div class="alert alert-warning">No hay torneo activo para auditar.</div>
        <a href="listados_admin.php" class="btn btn-secondary">Volver a listados</a>
    <?php else: ?>
        <div class="card mb-3">
            <div class="card-body">
                <form method="get" class="row g-2 align-items-end">
                    <div class="col-sm-6 col-md-3">
                        <label for="dni_max" class="form-label mb-1">DNI máximo</label>
                        <input id="dni_max" name="dni_max" type="number" min="1" step="1" class="form-control" value="<?php echo (int)$dni_max; ?>">
                    </div>
                    <div class="col-sm-6 col-md-3">
                        <label for="anio_min" class="form-label mb-1">Año mínimo razonable</label>
                        <input id="anio_min" name="anio_min" type="number" min="1800" max="<?php echo (int)date('Y'); ?>" step="1" class="form-control" value="<?php echo (int)$anio_min; ?>">
                    </div>
                    <div class="col-md-6">
                        <button type="submit" class="btn btn-primary">Aplicar</button>
                        <a href="listado_personas_incoherencias.php" class="btn btn-outline-secondary">Restablecer</a>
                    </div>
                </form>
                <hr>
                <div class="small text-muted">
                    <div><strong>Torneo:</strong> <?php echo htmlspecialchars((string)$torneo_activo['nombre']); ?></div>
                    <div><strong>Categoría más chica que participa:</strong>
                        <?php echo $anio_categoria_mas_chica !== null ? htmlspecialchars((string)$anio_categoria_mas_chica) : 'No detectada'; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Casos detectados</span>
                <span class="badge bg-secondary"><?php echo count($incoherencias); ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($incoherencias)): ?>
                    <p class="p-4 mb-0 text-muted">No se detectaron datos incoherentes con los parámetros actuales.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Apellido</th>
                                <th>Nombre</th>
                                <th>DNI</th>
                                <th>F. Naci</th>
                                <th>Incoherencias</th>
                                <th>Clubes (torneo activo)</th>
                                <th>Funciones</th>
                                <?php if ($puede_editar_personas): ?>
                                    <th>Acción</th>
                                <?php endif; ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($incoherencias as $p): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($p['apellido']); ?></td>
                                    <td><?php echo htmlspecialchars($p['nombre']); ?></td>
                                    <td><?php echo $p['dni'] !== '' ? htmlspecialchars($p['dni']) : '<span class="text-muted">—</span>'; ?></td>
                                    <td><?php echo (!empty($p['fecha_nacimiento']) && $p['fecha_nacimiento'] !== '0000-00-00') ? htmlspecialchars($p['fecha_nacimiento']) : '<span class="text-muted">—</span>'; ?></td>
                                    <td>
                                        <?php foreach ($p['flags'] as $idx => $flag): ?>
                                            <?php if ($idx > 0) echo '<br>'; ?>
                                            <span class="text-danger"><?php echo htmlspecialchars($flag); ?></span>
                                        <?php endforeach; ?>
                                    </td>
                                    <td><?php echo $p['clubes'] !== '' ? htmlspecialchars($p['clubes']) : '<span class="text-muted">—</span>'; ?></td>
                                    <td><?php echo $p['funciones'] !== '' ? htmlspecialchars($p['funciones']) : '<span class="text-muted">—</span>'; ?></td>
                                    <?php if ($puede_editar_personas): ?>
                                        <td>
                                            <a href="fichaje.php?torneo_id=<?php echo (int)$torneo_activo['id']; ?>&tab=personas&editar_persona=<?php echo (int)$p['id']; ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <p class="mt-3 mb-0">
            <a href="listados_admin.php" class="btn btn-secondary">Volver a listados</a>
            <a href="fichaje.php?torneo_id=<?php echo (int)$torneo_activo['id']; ?>" class="btn btn-outline-primary">Ir a Fichaje</a>
        </p>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
