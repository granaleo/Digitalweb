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
if ($r1 && $r1->num_rows > 0 && $r2 && $r2->num_rows > 0) {
    $tablas_ok = true;
}

$torneo_activo = null;
$listado = [];
if ($tablas_ok) {
    $torneo_activo = getTorneoPredeterminadoFichaje();
    if ($torneo_activo) {
        $tid = (int)$torneo_activo['id'];
        $sql = "SELECT p.id, p.nombre, p.apellido, p.dni, p.fecha_nacimiento
                FROM personas p
                WHERE p.activo = 1
                AND (
                    TRIM(COALESCE(p.dni,'')) = ''
                    OR p.dni LIKE 'SIN-DNI-%'
                    OR p.fecha_nacimiento IS NULL
                    OR p.nombre = 'Sin nombre'
                    OR p.apellido = 'Sin apellido'
                )
                ORDER BY p.apellido, p.nombre";
        $res = $db->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $faltantes = [];
                if (trim((string)($row['dni'] ?? '')) === '' || (strpos((string)$row['dni'], 'SIN-DNI-') === 0)) {
                    $faltantes[] = 'DNI';
                }
                if (empty($row['fecha_nacimiento']) || $row['fecha_nacimiento'] === '0000-00-00') {
                    $faltantes[] = 'Fecha de nacimiento';
                }
                if (($row['nombre'] ?? '') === 'Sin nombre') {
                    $faltantes[] = 'Nombre';
                }
                if (($row['apellido'] ?? '') === 'Sin apellido') {
                    $faltantes[] = 'Apellido';
                }
                $fichajes = [];
                $r_f = $db->query("SELECT f.funcion, c.nombre as club_nombre, cat.año_nacimiento as categoria_año
                    FROM fichajes_torneo f
                    LEFT JOIN clubes c ON f.club_id = c.id
                    LEFT JOIN categorias cat ON f.categoria_id = cat.id
                    WHERE f.persona_id = " . (int)$row['id'] . " AND f.torneo_id = $tid AND f.activo = 1
                    ORDER BY f.funcion, c.nombre");
                if ($r_f) {
                    while ($f = $r_f->fetch_assoc()) {
                        $fichajes[] = [
                            'club' => $f['club_nombre'] ?? '(sin club)',
                            'funcion' => $f['funcion'],
                            'categoria_año' => ($f['funcion'] === 'jugador' && isset($f['categoria_año']) && $f['categoria_año'] !== null && $f['categoria_año'] !== '') ? (int)$f['categoria_año'] : null
                        ];
                    }
                }
                $listado[] = [
                    'id' => (int)$row['id'],
                    'nombre' => $row['nombre'],
                    'apellido' => $row['apellido'],
                    'dni' => $row['dni'],
                    'fecha_nacimiento' => $row['fecha_nacimiento'],
                    'faltantes' => $faltantes,
                    'fichajes' => $fichajes
                ];
            }
        }
        // Ordenar según parámetro (apellido | club | funcion)
        $orden = isset($_GET['orden']) ? $_GET['orden'] : 'club';
        if (!in_array($orden, ['apellido', 'club', 'funcion'], true)) {
            $orden = 'club';
        }
        usort($listado, function ($a, $b) use ($orden) {
            $primero_a = '';
            $primero_b = '';
            if ($orden === 'club') {
                $primero_a = !empty($a['fichajes']) ? (string)($a['fichajes'][0]['club'] ?? '') : '';
                $primero_b = !empty($b['fichajes']) ? (string)($b['fichajes'][0]['club'] ?? '') : '';
            } elseif ($orden === 'funcion') {
                $primero_a = !empty($a['fichajes']) ? (string)($a['fichajes'][0]['funcion'] ?? '') : '';
                $primero_b = !empty($b['fichajes']) ? (string)($b['fichajes'][0]['funcion'] ?? '') : '';
            }
            if ($orden !== 'apellido') {
                $cmp = strcasecmp($primero_a, $primero_b);
                if ($cmp !== 0) return $cmp;
            }
            $cmp = strcasecmp((string)$a['apellido'], (string)$b['apellido']);
            if ($cmp !== 0) return $cmp;
            return strcasecmp((string)$a['nombre'], (string)$b['nombre']);
        });
    }
}

$funciones_label = ['jugador' => 'Jugador', 'delegado' => 'Delegado', 'representante' => 'Representante', 'arbitro' => 'Árbitro', 'presidente' => 'Presidente', 'secretario' => 'Secretario'];

/**
 * Nombre de club para agrupar (primer club fichado o "(Sin club)").
 */
function listadoFaltantesClubGrupo($p) {
    $clubes = !empty($p['fichajes']) ? array_values(array_unique(array_column($p['fichajes'], 'club'))) : [];
    return !empty($clubes) ? (string)$clubes[0] : '(Sin club)';
}

/**
 * Copia del listado ordenada por club y luego apellido/nombre.
 */
function listadoFaltantesOrdenadoPorClub($listado) {
    $out = $listado;
    usort($out, function ($a, $b) {
        $ca = listadoFaltantesClubGrupo($a);
        $cb = listadoFaltantesClubGrupo($b);
        $cmpc = strcasecmp($ca, $cb);
        if ($cmpc !== 0) return $cmpc;
        $cmpa = strcasecmp((string)$a['apellido'], (string)$b['apellido']);
        if ($cmpa !== 0) return $cmpa;
        return strcasecmp((string)$a['nombre'], (string)$b['nombre']);
    });
    return $out;
}

// Exportar a Excel (.xlsx) este listado, agrupado por club
if ($tablas_ok && $torneo_activo && isset($_GET['export']) && $_GET['export'] === '1') {
    $prev_reporting = error_reporting();
    $prev_display_errors = ini_get('display_errors');
    error_reporting($prev_reporting & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    @ini_set('display_errors', '0');
    try {
        $autoload = __DIR__ . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new RuntimeException('Falta PhpSpreadsheet. En la carpeta del proyecto ejecutá: composer install');
        }
        require_once $autoload;
        if (!class_exists('\\PhpOffice\\PhpSpreadsheet\\Spreadsheet')) {
            throw new RuntimeException('No se encontró PhpSpreadsheet luego de cargar vendor/autoload.php');
        }
        if (!extension_loaded('zip')) {
            throw new RuntimeException('Activá la extensión PHP zip (extension=zip en php.ini) para generar archivos .xlsx.');
        }

        $listado_export = listadoFaltantesOrdenadoPorClub($listado);
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Datos faltantes');
        $sheet->fromArray(['Apellido', 'Nombre', 'DNI', 'F. Naci', 'Datos faltantes', 'Fichada en (club)', 'Cat.', 'Función'], null, 'A1');
        $sheet->getStyle('A1:H1')->getFont()->setBold(true);
        $sheet->getStyle('A1:H1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFEFEFEF');

        $row = 2;
        $club_actual = null;
        foreach ($listado_export as $p) {
            $club_grupo = listadoFaltantesClubGrupo($p);
            if ($club_grupo !== $club_actual) {
                $club_actual = $club_grupo;
                $sheet->setCellValue('A' . $row, 'Club: ' . $club_actual);
                $sheet->mergeCells("A{$row}:H{$row}");
                $sheet->getStyle("A{$row}:H{$row}")->getFont()->setBold(true);
                $sheet->getStyle("A{$row}:H{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFD9E1F2');
                $row++;
            }
            $clubes = !empty($p['fichajes']) ? implode('; ', array_unique(array_column($p['fichajes'], 'club'))) : '—';
            $cat_jugador = [];
            foreach ($p['fichajes'] as $f) {
                if ($f['funcion'] === 'jugador' && isset($f['categoria_año']) && $f['categoria_año'] !== null) $cat_jugador[] = $f['categoria_año'];
            }
            $cat_str = !empty($cat_jugador) ? implode('; ', array_unique($cat_jugador)) : '—';
            if (!empty($p['fichajes'])) {
                $parts = array_map(function($f) use ($funciones_label) {
                    return $funciones_label[$f['funcion']] ?? $f['funcion'];
                }, $p['fichajes']);
                $funcs = implode('; ', array_unique($parts));
            } else {
                $funcs = '—';
            }

            $sheet->fromArray([
                (($p['apellido'] ?? '') === 'Sin apellido') ? '—' : (string)$p['apellido'],
                (string)$p['nombre'],
                (trim((string)($p['dni'] ?? '')) === '' || strpos((string)($p['dni'] ?? ''), 'SIN-DNI-') === 0) ? '—' : (string)$p['dni'],
                (!empty($p['fecha_nacimiento']) && $p['fecha_nacimiento'] !== '0000-00-00') ? (string)$p['fecha_nacimiento'] : '-',
                implode(', ', $p['faltantes']),
                $clubes,
                $cat_str,
                $funcs
            ], null, 'A' . $row);
            $row++;
        }
        foreach (range('A', 'H') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        $xlsx_filename = 'personas_datos_faltantes_torneo_' . (int)$torneo_activo['id'] . '_' . date('Ymd_His') . '.xlsx';
        if (ob_get_length()) {
            @ob_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $xlsx_filename) . '"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
    } catch (Throwable $e) {
        if (ob_get_length()) {
            @ob_clean();
        }
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'No se pudo generar el Excel (.xlsx): ' . $e->getMessage();
    }
    error_reporting($prev_reporting);
    @ini_set('display_errors', (string)$prev_display_errors);
    exit;
}

// Exportar a PDF (HTML para imprimir / Guardar como PDF)
if ($tablas_ok && $torneo_activo && isset($_GET['export_faltantes_pdf'])) {
    $torneo_nombre = htmlspecialchars($torneo_activo['nombre'] . ' (' . ($torneo_activo['año'] ?? '') . ')');
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Personas con datos faltantes - <?php echo $torneo_nombre; ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; margin: 1rem; color: #333; display: flex; flex-direction: column; align-items: center; }
        .contenido { width: 100%; max-width: 100%; display: flex; flex-direction: column; align-items: center; }
        h1 { font-size: 1.25rem; margin-bottom: 0.5rem; text-align: center; }
        .subtitulo { color: #666; margin-bottom: 1rem; font-size: 0.9rem; text-align: center; }
        table { border-collapse: collapse; margin-top: 0.5rem; width: auto; max-width: 100%; }
        th, td { border: 1px solid #ddd; padding: 0.35rem 0.6rem; text-align: left; }
        th { background: #f5f5f5; font-weight: bold; white-space: nowrap; }
        td { white-space: nowrap; }
        @media print { body { margin: 0.5rem; } .no-print { display: none !important; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 1rem;">
        <p style="color: #666; font-size: 0.9rem;">Para guardar como PDF: <strong>Archivo → Imprimir</strong> (o Ctrl+P) y elegí <strong>Guardar como PDF</strong> como destino.</p>
        <button type="button" onclick="window.print();">Imprimir / Guardar como PDF</button>
    </div>
    <div class="contenido">
    <h1>Personas con datos faltantes</h1>
    <p class="subtitulo"><?php echo $torneo_nombre; ?> — <?php echo date('d/m/Y H:i'); ?></p>
    <table>
        <thead>
            <tr>
                <th>Apellido</th>
                <th>Nombre</th>
                <th>DNI</th>
                <th style="min-width:6rem;">F. Naci</th>
                <th>Datos faltantes</th>
                <th>Fichada en (club)</th>
                <th>Cat.</th>
                <th>Función</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $listado_pdf = listadoFaltantesOrdenadoPorClub($listado);
            $club_pdf_actual = null;
            foreach ($listado_pdf as $p):
                $club_pdf = listadoFaltantesClubGrupo($p);
                if ($club_pdf !== $club_pdf_actual):
                    $club_pdf_actual = $club_pdf;
            ?>
            <tr>
                <td colspan="8" style="background:#e9ecef;font-weight:bold;">Club: <?php echo htmlspecialchars($club_pdf_actual); ?></td>
            </tr>
            <?php
                endif;
                $clubes = !empty($p['fichajes']) ? implode('; ', array_unique(array_column($p['fichajes'], 'club'))) : '—';
                $cat_jugador = [];
                foreach ($p['fichajes'] as $f) {
                    if ($f['funcion'] === 'jugador' && isset($f['categoria_año']) && $f['categoria_año'] !== null) $cat_jugador[] = $f['categoria_año'];
                }
                $cat_str = !empty($cat_jugador) ? implode('; ', array_unique($cat_jugador)) : '—';
                $funcs = '';
                if (!empty($p['fichajes'])) {
                    $parts = array_map(function($f) use ($funciones_label) {
                        return $funciones_label[$f['funcion']] ?? $f['funcion'];
                    }, $p['fichajes']);
                    $funcs = implode('; ', array_unique($parts));
                } else {
                    $funcs = '—';
                }
            ?>
            <tr>
                <td><?php echo (($p['apellido'] ?? '') === 'Sin apellido') ? '—' : htmlspecialchars($p['apellido']); ?></td>
                <td><?php echo htmlspecialchars($p['nombre']); ?></td>
                <td><?php echo (trim((string)($p['dni'] ?? '')) === '' || strpos((string)($p['dni'] ?? ''), 'SIN-DNI-') === 0) ? '—' : htmlspecialchars($p['dni']); ?></td>
                <td style="white-space:nowrap;"><?php echo !empty($p['fecha_nacimiento']) && $p['fecha_nacimiento'] !== '0000-00-00' ? htmlspecialchars($p['fecha_nacimiento']) : '-'; ?></td>
                <td><?php echo htmlspecialchars(implode(', ', $p['faltantes'])); ?></td>
                <td><?php echo htmlspecialchars($clubes); ?></td>
                <td><?php echo htmlspecialchars($cat_str); ?></td>
                <td><?php echo htmlspecialchars($funcs); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</body>
</html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Personas con datos faltantes - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Personas con datos faltantes</h1>
        <p class="text-muted">Listado de personas a las que les falta DNI, fecha de nacimiento, nombre o apellido. Si están fichadas en el torneo activo, se indica club y función.</p>

        <?php if (!$tablas_ok): ?>
            <div class="alert alert-warning">
                Ejecutá el archivo <strong>fichaje_migracion.sql</strong> en la base de datos para usar esta sección.
            </div>
            <a href="admin.php" class="btn btn-secondary">Volver al admin</a>
        <?php elseif (!$torneo_activo): ?>
            <div class="alert alert-warning">No hay torneo activo.</div>
            <a href="admin.php" class="btn btn-secondary">Volver al admin</a>
        <?php else: ?>
            <p class="text-muted mb-2"><strong>Torneo:</strong> <?php echo htmlspecialchars($torneo_activo['nombre']); ?></p>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Personas con datos faltantes</span>
                    <span class="d-flex gap-1">
                        <?php if (tienePermiso('fichaje')): ?>
                        <a href="fichaje.php?torneo_id=<?php echo (int)$torneo_activo['id']; ?>" class="btn btn-sm btn-outline-primary">Ir a Fichaje</a>
                        <?php elseif (esAdmin() || tienePermiso('listados_admin') || tienePermiso('listados')): ?>
                        <a href="listados_admin.php" class="btn btn-sm btn-outline-primary">Ir a Listados</a>
                        <?php endif; ?>
                        <?php if (!empty($listado)): ?>
                        <a href="listado_datos_faltantes.php?export=1<?php echo $orden !== 'club' ? '&orden=' . urlencode($orden) : ''; ?>" class="btn btn-sm btn-outline-success">Exportar a Excel</a>
                        <a href="listado_datos_faltantes.php?export_faltantes_pdf=1<?php echo $orden !== 'club' ? '&orden=' . urlencode($orden) : ''; ?>" class="btn btn-sm btn-outline-success" target="_blank">Exportar a PDF</a>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="card-body p-0">
                    <?php if (empty($listado)): ?>
                        <p class="p-4 mb-0 text-muted">No hay personas con datos faltantes.</p>
                    <?php else: ?>
                        <p class="px-3 pt-2 mb-0 text-muted small d-flex align-items-center flex-wrap gap-2">
                            <span class="me-1">Ordenar por:</span>
                            <a href="listado_datos_faltantes.php?orden=apellido" class="<?php echo $orden === 'apellido' ? 'fw-bold' : ''; ?>">Apellido</a>
                            <span>|</span>
                            <a href="listado_datos_faltantes.php?orden=club" class="<?php echo $orden === 'club' ? 'fw-bold' : ''; ?>">Club</a>
                            <span>|</span>
                            <a href="listado_datos_faltantes.php?orden=funcion" class="<?php echo $orden === 'funcion' ? 'fw-bold' : ''; ?>">Función</a>
                        </p>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Apellido</th>
                                        <th>Nombre</th>
                                        <th>DNI</th>
                                        <th style="min-width:6rem;">F. Naci</th>
                                        <th>Datos faltantes</th>
                                        <th>Fichada en (club)</th>
                                        <th>Cat.</th>
                                        <th>Función</th>
                                        <?php if (esAdmin()): ?>
                                            <th>Acción</th>
                                        <?php endif; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $club_grupo_actual = null;
                                    $cols_total = esAdmin() ? 9 : 8;
                                    foreach ($listado as $p):
                                        $clubes_row = !empty($p['fichajes']) ? array_values(array_unique(array_column($p['fichajes'], 'club'))) : [];
                                        $club_grupo = !empty($clubes_row) ? (string)$clubes_row[0] : '(Sin club)';
                                        if ($orden === 'club' && $club_grupo !== $club_grupo_actual):
                                            $club_grupo_actual = $club_grupo;
                                    ?>
                                        <tr class="table-secondary">
                                            <td colspan="<?php echo $cols_total; ?>" class="fw-semibold">
                                                Club: <?php echo htmlspecialchars($club_grupo_actual); ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                        <tr>
                                            <td><?php echo (($p['apellido'] ?? '') === 'Sin apellido') ? '—' : htmlspecialchars($p['apellido']); ?></td>
                                            <td><?php echo htmlspecialchars($p['nombre']); ?></td>
                                            <td><?php echo (trim((string)($p['dni'] ?? '')) === '' || strpos((string)($p['dni'] ?? ''), 'SIN-DNI-') === 0) ? '—' : htmlspecialchars($p['dni']); ?></td>
                                            <td style="white-space:nowrap;"><?php echo !empty($p['fecha_nacimiento']) && $p['fecha_nacimiento'] !== '0000-00-00' ? htmlspecialchars($p['fecha_nacimiento']) : '-'; ?></td>
                                            <td><?php echo htmlspecialchars(implode(', ', $p['faltantes'])); ?></td>
                                            <td>
                                                <?php if (!empty($p['fichajes'])): ?>
                                                    <?php
                                                    echo htmlspecialchars(implode('; ', $clubes_row));
                                                    ?>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $cat_jugador = [];
                                                foreach ($p['fichajes'] as $f) {
                                                    if ($f['funcion'] === 'jugador' && isset($f['categoria_año']) && $f['categoria_año'] !== null) $cat_jugador[] = $f['categoria_año'];
                                                }
                                                echo !empty($cat_jugador) ? htmlspecialchars(implode('; ', array_unique($cat_jugador))) : '<span class="text-muted">—</span>';
                                                ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($p['fichajes'])): ?>
                                                    <?php
                                                    $parts = array_map(function($f) use ($funciones_label) {
                                                        return $funciones_label[$f['funcion']] ?? $f['funcion'];
                                                    }, $p['fichajes']);
                                                    echo htmlspecialchars(implode('; ', array_unique($parts)));
                                                    ?>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <?php if (esAdmin()): ?>
                                                <td>
                                                    <a href="personas_admin.php?solapa=alta&amp;editar=<?php echo (int)$p['id']; ?>&amp;retorno=listado_datos_faltantes" class="btn btn-sm btn-outline-primary">Editar</a>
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
                <a href="admin.php" class="btn btn-secondary">Volver al admin</a>
                <a href="fichaje.php?torneo_id=<?php echo (int)$torneo_activo['id']; ?>" class="btn btn-outline-primary">Ir a Fichaje</a>
            </p>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
