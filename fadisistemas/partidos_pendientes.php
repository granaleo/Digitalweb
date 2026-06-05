<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';

requireAuth();
if (esDelegado()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}
// Permiso: resultados, o bien acceso a listados admin (para ver el reporte), o listados
if (!esAdmin() && !tienePermiso('resultados') && !tienePermiso('listados_admin') && !tienePermiso('listados')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

$torneo_activo = null;
$query_torneo = "SELECT * FROM torneos WHERE activo = 1 LIMIT 1";
$result_torneo = $db->query($query_torneo);
if ($result_torneo && $result_torneo->num_rows > 0) {
    $torneo_activo = $result_torneo->fetch_assoc();
}

// Partidos no cargados: jugado = 0 o goles_local IS NULL, en fechas con fecha_partido <= hoy
$pendientes_por_division = [];
if ($torneo_activo) {
    $torneo_id = (int)$torneo_activo['id'];
    $hoy = date('Y-m-d');
    $sql = "SELECT 
                ff.zona_id,
                ff.numero_fecha,
                ff.fecha_partido,
                z.nombre AS zona_nombre,
                p.equipo_local_id,
                p.equipo_visitante_id,
                cl.nombre AS local_nombre,
                cv.nombre AS visitante_nombre,
                c.id AS categoria_id,
                c.nombre AS categoria_nombre,
                c.año_nacimiento
            FROM partidos p
            INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND p.zona_id = ff.zona_id
            INNER JOIN zonas_torneo z ON ff.zona_id = z.id
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN clubes cl ON el.club_id = cl.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            INNER JOIN clubes cv ON ev.club_id = cv.id
            INNER JOIN categorias c ON p.categoria_id = c.id
            WHERE p.torneo_id = $torneo_id
            AND (p.jugado = 0 OR p.goles_local IS NULL)
            AND ff.fecha_partido IS NOT NULL
            AND DATE(ff.fecha_partido) <= '$hoy'
            AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
            AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
            ORDER BY z.nombre ASC, ff.numero_fecha ASC, el.numero_equipo ASC, ev.numero_equipo ASC, c.año_nacimiento ASC";
    $res = $db->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $zona_id = $row['zona_id'];
            $num_fecha = (int)$row['numero_fecha'];
            if (!isset($pendientes_por_division[$zona_id])) {
                $pendientes_por_division[$zona_id] = [
                    'nombre' => $row['zona_nombre'],
                    'fechas' => []
                ];
            }
            if (!isset($pendientes_por_division[$zona_id]['fechas'][$num_fecha])) {
                $pendientes_por_division[$zona_id]['fechas'][$num_fecha] = [
                    'fecha_partido' => $row['fecha_partido'],
                    'partidos' => []
                ];
            }
            $pendientes_por_division[$zona_id]['fechas'][$num_fecha]['partidos'][] = [
                'local_nombre' => $row['local_nombre'],
                'visitante_nombre' => $row['visitante_nombre'],
                'categoria_nombre' => $row['categoria_nombre'],
                'año_nacimiento' => $row['año_nacimiento'],
                'equipo_local_id' => $row['equipo_local_id'],
                'equipo_visitante_id' => $row['equipo_visitante_id'],
            ];
        }
    }
    // Ordenar fechas por número dentro de cada división
    foreach ($pendientes_por_division as $zid => &$div) {
        ksort($div['fechas'], SORT_NUMERIC);
    }
    unset($div);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Partidos pendientes - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Partidos pendientes de cargar</h1>
        <p class="text-muted">Solo se muestran partidos cuya <strong>fecha de juego</strong> es igual o anterior a hoy y que aún no tienen resultado cargado.</p>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">No hay torneo activo.</div>
        <?php elseif (empty($pendientes_por_division)): ?>
            <div class="alert alert-success">No hay partidos pendientes de cargar.</div>
        <?php else: ?>
            <?php foreach ($pendientes_por_division as $zona_id => $division): ?>
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">División <?php echo htmlspecialchars($division['nombre']); ?></h5>
                    </div>
                    <div class="card-body p-0">
                        <?php foreach ($division['fechas'] as $num_fecha => $datos_fecha): ?>
                            <?php
                            $fecha_str = !empty($datos_fecha['fecha_partido'])
                                ? date('d/m/Y', strtotime($datos_fecha['fecha_partido']))
                                : '';
                            ?>
                            <div class="border-bottom p-3">
                                <h6 class="text-secondary mb-2">
                                    <strong>Fecha <?php echo (int)$num_fecha; ?></strong>
                                    <?php if ($fecha_str): ?>
                                        <span class="ms-2">(<?php echo $fecha_str; ?>)</span>
                                    <?php endif; ?>
                                </h6>
                                <table class="table table-sm table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>Local</th>
                                            <th>Visitante</th>
                                            <th>Categoría</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($datos_fecha['partidos'] as $p): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($p['local_nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($p['visitante_nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($p['categoria_nombre']); ?></td>
                                                <td>
                                                    <a href="resultados.php?zona_id=<?php echo (int)$zona_id; ?>&fecha_id=<?php echo (int)$num_fecha; ?>" class="btn btn-sm btn-outline-primary">
                                                        Cargar
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
