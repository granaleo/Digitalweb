<?php
/**
 * Listas de Buena Fe — listado filtrable por torneo, club, función y categoría (jugadores).
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';

requireAuth();
if (!esAdmin() && !esDelegado() && !tienePermiso('listas_buena_fe')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$labels_funcion = [
    'jugador' => 'Jugador',
    'delegado' => 'Delegado',
    'representante' => 'Representante',
    'presidente' => 'Presidente',
    'secretario' => 'Secretario',
    'arbitro' => 'Árbitro',
];
/** Opciones del filtro por función (delegado + representante agrupados). */
$filtros_funcion_opciones = [
    'jugador' => 'Jugador',
    'delegado_representante' => 'Del/Repre',
    'presidente' => 'Presidente',
    'secretario' => 'Secretario',
    'arbitro' => 'Árbitro',
];

/** Fecha de nacimiento para listados (entrada típica YYYY-MM-DD). */
function lb_fmt_fecha_nacimiento($fecha): string {
    if ($fecha === null || $fecha === '') {
        return '—';
    }
    $s = trim((string)$fecha);
    if ($s === '') {
        return '—';
    }
    $ts = strtotime($s);
    if ($ts !== false) {
        return date('d-m-Y', $ts);
    }

    return $s;
}

/**
 * Nombre de categoría para títulos: añade (año) solo si el año no aparece ya en el texto del nombre.
 */
function lb_categoria_label_sin_anio_redundante(?string $nombre, $anio): string {
    $nombre = trim((string)$nombre);
    $y = (int)$anio;
    if ($nombre === '') {
        return $y > 0 ? (string)$y : '';
    }
    if ($y <= 0) {
        return $nombre;
    }
    $ys = (string)$y;
    if (preg_match('/\b' . preg_quote($ys, '/') . '\b/u', $nombre)) {
        return $nombre;
    }

    return $nombre . ' (' . $y . ')';
}

$tablas_ok = false;
$r1 = $db->query("SHOW TABLES LIKE 'personas'");
$r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
if ($r1 && $r1->num_rows > 0 && $r2 && $r2->num_rows > 0) {
    $tablas_ok = true;
}

$torneos = [];
$order_t = 'año DESC, id DESC';
$chk_pr = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($chk_pr && $chk_pr->num_rows > 0) {
    $order_t = 'principal DESC, ' . $order_t;
}
if ($tablas_ok) {
    $rt = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_t");
    if ($rt) {
        while ($row = $rt->fetch_assoc()) {
            $torneos[] = $row;
        }
    }
}

$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
$club_id = isset($_GET['club_id']) ? (int)$_GET['club_id'] : 0;
$funcion = isset($_GET['funcion']) ? trim((string)$_GET['funcion']) : '';
$categoria_id = isset($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0;
$es_delegado_o_repre = esDelegado();
$club_id_fijo_sesion = $es_delegado_o_repre ? (int)(getDelegadoClubId() ?? 0) : 0;
$club_fijo_habilitado = false;

if ($funcion === 'delegado' || $funcion === 'representante') {
    $funcion = 'delegado_representante';
}

if ($funcion !== '' && !isset($filtros_funcion_opciones[$funcion])) {
    $funcion = '';
}

$ejecutar_export = isset($_GET['export']) && in_array($_GET['export'], ['xlsx', 'pdf'], true);
$ejecutar_listado = (isset($_GET['ver']) && $_GET['ver'] === '1') || $ejecutar_export;

$torneo_sel = null;
if ($torneo_id > 0 && !empty($torneos)) {
    foreach ($torneos as $t) {
        if ((int)$t['id'] === $torneo_id) {
            $torneo_sel = $t;
            break;
        }
    }
}
if (!$torneo_sel && !empty($torneos)) {
    $tp = getTorneoPrincipal();
    if ($tp) {
        foreach ($torneos as $t) {
            if ((int)$t['id'] === (int)$tp['id']) {
                $torneo_sel = $t;
                $torneo_id = (int)$t['id'];
                break;
            }
        }
    }
    if (!$torneo_sel) {
        $torneo_sel = $torneos[0];
        $torneo_id = (int)$torneo_sel['id'];
    }
}

$clubes_en_torneo = [];
$categorias_ops = [];
$has_liga_arbitro = false;
$rcol = $db->query("SHOW COLUMNS FROM fichajes_torneo LIKE 'liga_arbitro_id'");
if ($rcol && $rcol->num_rows > 0) {
    $has_liga_arbitro = true;
}

if ($tablas_ok && $torneo_sel) {
    $tid = (int)$torneo_sel['id'];
    $rq = $db->query(
        "SELECT DISTINCT c.id, c.nombre, c.escudo FROM fichajes_torneo f
        INNER JOIN clubes c ON f.club_id = c.id
        WHERE f.torneo_id = $tid AND f.club_id IS NOT NULL AND f.activo = 1
        ORDER BY c.nombre"
    );
    if ($rq) {
        while ($c = $rq->fetch_assoc()) {
            $clubes_en_torneo[] = $c;
        }
    }
    $rcat = $db->query("SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento DESC");
    if ($rcat) {
        while ($c = $rcat->fetch_assoc()) {
            $categorias_ops[] = $c;
        }
    }
}

if ($es_delegado_o_repre) {
    $clubes_filtrados = [];
    foreach ($clubes_en_torneo as $c) {
        if ((int)($c['id'] ?? 0) === $club_id_fijo_sesion) {
            $clubes_filtrados[] = $c;
            $club_fijo_habilitado = true;
            break;
        }
    }
    $clubes_en_torneo = $clubes_filtrados;
    $club_id = $club_fijo_habilitado ? $club_id_fijo_sesion : 0;
}

$club_header = null;
if ($ejecutar_listado && $club_id > 0) {
    $rc = $db->query('SELECT id, nombre, escudo FROM clubes WHERE id = ' . $club_id . ' LIMIT 1');
    if ($rc && $rc->num_rows > 0) {
        $club_header = $rc->fetch_assoc();
    }
}

$filas = [];
if ($ejecutar_listado && $tablas_ok && $torneo_sel) {
    $where = ['f.torneo_id = ?', 'f.activo = 1'];
    $params = [(int)$torneo_sel['id']];
    $types = 'i';

    if ($es_delegado_o_repre) {
        if (!$club_fijo_habilitado || $club_id <= 0) {
            $where[] = '1 = 0';
        } else {
            $where[] = 'f.club_id = ?';
            $params[] = $club_id;
            $types .= 'i';
        }
    } elseif ($club_id > 0) {
        $where[] = 'f.club_id = ?';
        $params[] = $club_id;
        $types .= 'i';
    }

    if ($funcion !== '') {
        if ($funcion === 'delegado_representante') {
            $where[] = "f.funcion IN ('delegado','representante')";
        } else {
            $where[] = 'f.funcion = ?';
            $params[] = $funcion;
            $types .= 's';
        }
    }

    if ($categoria_id > 0) {
        if ($funcion === 'jugador') {
            $where[] = 'f.categoria_id = ?';
            $params[] = $categoria_id;
            $types .= 'i';
        } elseif ($funcion === '') {
            $where[] = '(f.funcion != ? OR f.categoria_id = ?)';
            $params[] = 'jugador';
            $params[] = $categoria_id;
            $types .= 'si';
        }
    }

    $sql_sel = 'f.id AS fichaje_id, f.funcion, f.categoria_id, f.numero_camiseta, f.observaciones AS fichaje_observaciones, f.activo AS fichaje_activo,
        p.id AS persona_id, p.nombre, p.apellido, p.dni, p.fecha_nacimiento, p.telefono, p.observaciones AS persona_observaciones,
        p.activo AS persona_activo, p.foto AS persona_foto,
        c.nombre AS club_nombre,
        cat.nombre AS categoria_nombre, cat.año_nacimiento AS categoria_año';
    if ($has_liga_arbitro) {
        $sql_sel .= ', la.nombre AS liga_arbitro_nombre';
    } else {
        $sql_sel .= ', NULL AS liga_arbitro_nombre';
    }

    $sql = "SELECT $sql_sel
        FROM fichajes_torneo f
        INNER JOIN personas p ON f.persona_id = p.id
        LEFT JOIN clubes c ON f.club_id = c.id
        LEFT JOIN categorias cat ON f.categoria_id = cat.id";
    if ($has_liga_arbitro) {
        $sql .= ' LEFT JOIN ligas_arbitros la ON f.liga_arbitro_id = la.id';
    }
    $sql .= ' WHERE ' . implode(' AND ', $where) . '
        ORDER BY c.nombre IS NULL, c.nombre,
          CASE WHEN f.funcion IN (\'delegado\',\'representante\') THEN
            CASE WHEN f.funcion = \'representante\' THEN 0 ELSE 1 END
          ELSE 2 END,
          f.funcion,
          COALESCE(cat.año_nacimiento, 9999) ASC, p.apellido, p.nombre';

    $stmt = $db->prepare($sql);
    if ($stmt) {
        $refs = [$types];
        foreach ($params as $i => $_v) {
            $refs[] = &$params[$i];
        }
        call_user_func_array([$stmt, 'bind_param'], $refs);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $filas[] = $row;
            }
        }
    }
}

$categoria_sin_efecto = $categoria_id > 0 && $funcion !== '' && $funcion !== 'jugador';
/** Mostrar columna categoría solo si el filtro incluye jugadores (todas las funciones o solo jugador). */
$mostrar_col_cat = ($funcion === '' || $funcion === 'jugador');
/** Mostrar columna club/liga cuando no se filtra por un solo club. */
$mostrar_col_club = ($club_id <= 0);

$titulo_listado_partes = [];
if ($ejecutar_listado && $torneo_sel) {
    $titulo_listado_partes[] = htmlspecialchars($torneo_sel['nombre'] ?? '') . ' (' . (int)($torneo_sel['año'] ?? 0) . ')';
    if ($club_header) {
        $titulo_listado_partes[] = htmlspecialchars($club_header['nombre'] ?? '');
    } elseif ($club_id > 0) {
        $titulo_listado_partes[] = 'Club #' . $club_id;
    } else {
        $titulo_listado_partes[] = 'Todos los clubes';
    }
    if ($funcion !== '' && $funcion !== 'jugador') {
        $titulo_listado_partes[] = htmlspecialchars($filtros_funcion_opciones[$funcion] ?? $funcion);
    } elseif ($funcion === '') {
        $titulo_listado_partes[] = 'Todas las funciones';
    }
    if ($categoria_id > 0 && ($funcion === '' || $funcion === 'jugador')) {
        $nom_cat = '';
        foreach ($categorias_ops as $co) {
            if ((int)$co['id'] === $categoria_id) {
                $nom_cat = lb_categoria_label_sin_anio_redundante($co['nombre'] ?? '', $co['año_nacimiento'] ?? 0);
                break;
            }
        }
        $titulo_listado_partes[] = $nom_cat !== '' ? htmlspecialchars($nom_cat) : 'Categoría #' . $categoria_id;
    } elseif ($categoria_sin_efecto) {
        $titulo_listado_partes[] = '(categoría no aplicada al filtro)';
    } else {
        $titulo_listado_partes[] = 'Todas las categorías';
    }
}

/** Texto entre paréntesis tras «Listas de Buena Fe» en export PDF/Excel. Si el filtro es solo jugadores, solo categoría (sin «Jugador»). */
$lb_paren_export = '';
if ($ejecutar_listado && $torneo_sel) {
    $paren = [];
    if ($funcion === 'jugador') {
        if ($categoria_id > 0) {
            $nom_cat = '';
            foreach ($categorias_ops as $co) {
                if ((int)$co['id'] === $categoria_id) {
                    $nom_cat = lb_categoria_label_sin_anio_redundante($co['nombre'] ?? '', $co['año_nacimiento'] ?? 0);
                    break;
                }
            }
            $paren[] = $nom_cat !== '' ? $nom_cat : ('Categoría #' . $categoria_id);
        } else {
            $paren[] = 'Todas las categorías';
        }
    } else {
        $paren[] = $funcion !== ''
            ? ($filtros_funcion_opciones[$funcion] ?? $funcion)
            : 'Todas las funciones';
        if ($funcion === '' && $categoria_id > 0) {
            $nom_cat = '';
            foreach ($categorias_ops as $co) {
                if ((int)$co['id'] === $categoria_id) {
                    $nom_cat = lb_categoria_label_sin_anio_redundante($co['nombre'] ?? '', $co['año_nacimiento'] ?? 0);
                    break;
                }
            }
            $paren[] = $nom_cat !== '' ? $nom_cat : ('Categoría #' . $categoria_id);
        }
    }
    $lb_paren_export = '(' . implode(', ', $paren) . ')';
}

// Exportar Excel / vista imprimible (PDF desde el navegador: Imprimir → Guardar como PDF)
if ($ejecutar_export && $tablas_ok && $torneo_sel) {
    $escudo_pdf_header = '';
    if ($club_header && !empty($club_header['escudo'])) {
        $ep = __DIR__ . '/' . $club_header['escudo'];
        if (is_file($ep)) {
            $escudo_pdf_header = $club_header['escudo'];
        }
    }
    $titulo_export = '';
    if (!empty($titulo_listado_partes)) {
        $titulo_export = html_entity_decode(implode(' · ', $titulo_listado_partes), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    $titulo_export_h1 = 'Listas de Buena Fe ' . $lb_paren_export;

    if ($_GET['export'] === 'pdf') {
        header('Content-Type: text/html; charset=UTF-8');
        ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($titulo_export_h1); ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; margin: 1rem; color: #333; }
        h1 { font-size: 1.15rem; margin-bottom: 0.35rem; text-align: center; }
        .subtitulo { color: #666; margin-bottom: 0.75rem; font-size: 0.85rem; text-align: center; }
        table { border-collapse: collapse; margin-top: 0.5rem; width: 100%; }
        th, td { border: 1px solid #ccc; padding: 0.3rem 0.45rem; text-align: left; vertical-align: top; }
        th { background: #f0f0f0; font-weight: bold; }
        tr.inactivo { background: #eee; }
        .no-print { margin-bottom: 0.75rem; }
        @media print { body { margin: 0.4rem; } .no-print { display: none !important; } }
    </style>
</head>
<body>
    <div class="no-print">
        <p style="color:#666;font-size:0.9rem;">Para guardar como PDF: <strong>Archivo → Imprimir</strong> (Ctrl+P) y elegí <strong>Guardar como PDF</strong>.</p>
        <button type="button" onclick="window.print();">Imprimir / Guardar como PDF</button>
    </div>
    <h1><?php echo htmlspecialchars($titulo_export_h1); ?></h1>
    <?php if ($escudo_pdf_header !== ''): ?>
    <div style="text-align:center;margin-bottom:0.75rem;">
        <img src="<?php echo htmlspecialchars($escudo_pdf_header); ?>" alt="" style="max-height:56px;max-width:160px;object-fit:contain;">
    </div>
    <?php endif; ?>
    <p class="subtitulo"><?php echo implode(' · ', $titulo_listado_partes); ?> — <?php echo date('d/m/Y H:i'); ?></p>
    <?php $pdf_ncols = 7 + ($mostrar_col_club ? 1 : 0) + ($mostrar_col_cat ? 1 : 0); ?>
    <table>
        <thead>
            <tr>
                <th>Apellido</th>
                <th>Nombre</th>
                <th>DNI</th>
                <th>F. nac.</th>
                <th>Estado persona</th>
                <?php if ($mostrar_col_club): ?><th>Club / Liga</th><?php endif; ?>
                <th>Función</th>
                <?php if ($mostrar_col_cat): ?><th>Cat.</th><?php endif; ?>
                <th>Estado fichaje</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($filas as $r): ?>
            <?php
            $fun = $labels_funcion[$r['funcion']] ?? $r['funcion'];
            if (($r['funcion'] ?? '') === 'arbitro') {
                $liga_nom = trim((string)($r['liga_arbitro_nombre'] ?? ''));
                $club_o_liga = $liga_nom !== '' ? 'Árbitro — ' . $liga_nom : 'Árbitro';
            } else {
                $club_o_liga = $r['club_nombre'] ?? '—';
            }
            $cat_txt = '—';
            if (($r['funcion'] ?? '') === 'jugador') {
                if (isset($r['categoria_año']) && $r['categoria_año'] !== null && $r['categoria_año'] !== '') {
                    $cat_txt = (string)(int)$r['categoria_año'];
                }
            }
            $tr_cls = empty($r['persona_activo']) ? ' class="inactivo"' : '';
            ?>
            <tr<?php echo $tr_cls; ?>>
                <td><?php echo htmlspecialchars($r['apellido'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($r['nombre'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($r['dni'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars(lb_fmt_fecha_nacimiento($r['fecha_nacimiento'] ?? '')); ?></td>
                <td><?php echo !empty($r['persona_activo']) ? 'Activo' : 'Inactivo'; ?></td>
                <?php if ($mostrar_col_club): ?><td><?php echo htmlspecialchars($club_o_liga); ?></td><?php endif; ?>
                <td><?php echo htmlspecialchars($fun); ?></td>
                <?php if ($mostrar_col_cat): ?><td><?php echo htmlspecialchars($cat_txt); ?></td><?php endif; ?>
                <td><?php echo !empty($r['fichaje_activo']) ? 'Activo' : 'Inactivo'; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($filas)): ?>
            <tr><td colspan="<?php echo (int)$pdf_ncols; ?>" style="text-align:center;color:#666;">Sin registros para estos filtros.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
        <?php
        exit;
    }

    if ($_GET['export'] === 'xlsx') {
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

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Lista Buena Fe');

            $headers = ['Apellido', 'Nombre', 'DNI', 'F. nac.', 'Estado persona'];
            if ($mostrar_col_club) {
                $headers[] = 'Club / Liga';
            }
            $headers[] = 'Función';
            if ($mostrar_col_cat) {
                $headers[] = 'Cat.';
            }
            $headers[] = 'Estado fichaje';

            $nCols = count($headers);
            $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($nCols);
            $sheet->setCellValue('A1', $titulo_export_h1);
            $sheet->mergeCells('A1:' . $lastCol . '1');
            $sheet->getStyle('A1')->getFont()->setBold(true);
            if ($titulo_export !== '') {
                $sheet->setCellValue('A2', $titulo_export);
                $sheet->mergeCells('A2:' . $lastCol . '2');
            }
            $sheet->fromArray($headers, null, 'A4');
            $sheet->getStyle('A4:' . $lastCol . '4')->getFont()->setBold(true);

            $row = 5;
            foreach ($filas as $r) {
                $fun = $labels_funcion[$r['funcion']] ?? $r['funcion'];
                if (($r['funcion'] ?? '') === 'arbitro') {
                    $liga_nom = trim((string)($r['liga_arbitro_nombre'] ?? ''));
                    $club_o_liga = $liga_nom !== '' ? 'Árbitro — ' . $liga_nom : 'Árbitro';
                } else {
                    $club_o_liga = $r['club_nombre'] ?? '—';
                }
                $cat_txt = '—';
                if (($r['funcion'] ?? '') === 'jugador') {
                    if (isset($r['categoria_año']) && $r['categoria_año'] !== null && $r['categoria_año'] !== '') {
                        $cat_txt = (string)(int)$r['categoria_año'];
                    }
                }
                $line = [
                    $r['apellido'] ?? '',
                    $r['nombre'] ?? '',
                    $r['dni'] ?? '',
                    lb_fmt_fecha_nacimiento($r['fecha_nacimiento'] ?? ''),
                    !empty($r['persona_activo']) ? 'Activo' : 'Inactivo',
                ];
                if ($mostrar_col_club) {
                    $line[] = $club_o_liga;
                }
                $line[] = $fun;
                if ($mostrar_col_cat) {
                    $line[] = $cat_txt;
                }
                $line[] = !empty($r['fichaje_activo']) ? 'Activo' : 'Inactivo';
                $sheet->fromArray($line, null, 'A' . $row);
                $row++;
            }

            foreach (range(1, $nCols) as $ci) {
                $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci))->setAutoSize(true);
            }

            $filename = 'lista_buena_fe_torneo_' . (int)$torneo_sel['id'] . '_' . date('Ymd_His') . '.xlsx';
            if (ob_get_length()) {
                @ob_clean();
            }
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"');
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
}

$escudo_src = '';
if ($club_header && !empty($club_header['escudo'])) {
    $ep = __DIR__ . '/' . $club_header['escudo'];
    if (is_file($ep)) {
        $escudo_src = $club_header['escudo'];
    }
}

// Columnas: Foto + datos personales + [Club/Liga] + Función + [Cat.] + Estado fichaje (sin email ni dirección)
$num_cols_tabla = 8 + ($mostrar_col_club ? 1 : 0) + ($mostrar_col_cat ? 1 : 0);

$lb_export_q = [
    'torneo_id' => $torneo_id,
    'club_id' => $club_id,
    'categoria_id' => $categoria_id,
    'ver' => '1',
];
if ($funcion !== '') {
    $lb_export_q['funcion'] = $funcion;
}
$url_lb_xlsx = 'listas_buena_fe.php?' . http_build_query(array_merge($lb_export_q, ['export' => 'xlsx']));
$url_lb_pdf = 'listas_buena_fe.php?' . http_build_query(array_merge($lb_export_q, ['export' => 'pdf']));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Listas de Buena Fe - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-5">
    <h1 class="mb-3">Listas de Buena Fe</h1>
    <p class="text-muted small mb-4">Elegí torneo y filtros y pulsá <strong>Ver listado</strong> para cargar los fichajes (no se consulta el listado hasta entonces). El cuadro gris muestra una vista previa del encabezado según los filtros.</p>

    <?php if (!$tablas_ok): ?>
        <div class="alert alert-warning">Faltan tablas de personas o fichajes en la base de datos.</div>
    <?php elseif (empty($torneos)): ?>
        <div class="alert alert-warning">No hay torneos activos.</div>
    <?php else: ?>

    <form method="get" id="lb_form" class="card mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Torneo</label>
                    <select name="torneo_id" id="lb_torneo" class="form-select">
                        <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php echo $torneo_sel && (int)$torneo_sel['id'] === (int)$t['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] ?? ''); ?> (<?php echo (int)($t['año'] ?? 0); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Club</label>
                    <select name="club_id" id="lb_club" class="form-select lb-filtro" <?php echo $es_delegado_o_repre ? 'disabled' : ''; ?>>
                        <?php if (!$es_delegado_o_repre): ?>
                            <option value="0" data-escudo="">Todos los clubes</option>
                            <?php foreach ($clubes_en_torneo as $c): ?>
                                <option value="<?php echo (int)$c['id']; ?>" data-escudo="<?php echo htmlspecialchars($c['escudo'] ?? ''); ?>" <?php echo $club_id === (int)$c['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($c['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php if ($club_fijo_habilitado && !empty($clubes_en_torneo)): ?>
                                <?php $club_fijo = $clubes_en_torneo[0]; ?>
                                <option value="<?php echo (int)$club_fijo['id']; ?>" data-escudo="<?php echo htmlspecialchars($club_fijo['escudo'] ?? ''); ?>" selected>
                                    <?php echo htmlspecialchars($club_fijo['nombre']); ?>
                                </option>
                            <?php else: ?>
                                <option value="0" data-escudo="" selected>Sin club habilitado en este torneo</option>
                            <?php endif; ?>
                        <?php endif; ?>
                    </select>
                    <?php if ($es_delegado_o_repre): ?>
                        <input type="hidden" name="club_id" value="<?php echo (int)$club_id; ?>">
                        <div class="form-text">Filtro de club fijo según tu fichaje en el torneo seleccionado.</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Función</label>
                    <select name="funcion" id="lb_funcion" class="form-select lb-filtro">
                        <option value="">Todas</option>
                        <?php foreach ($filtros_funcion_opciones as $k => $lab): ?>
                            <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $funcion === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Categoría (jugadores)</label>
                    <select name="categoria_id" id="lb_categoria" class="form-select lb-filtro">
                        <option value="0">Todas</option>
                        <?php foreach ($categorias_ops as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>" <?php echo $categoria_id === (int)$cat['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(lb_categoria_label_sin_anio_redundante($cat['nombre'] ?? '', $cat['año_nacimiento'] ?? 0)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Si elegís categoría con “Todas” las funciones, se muestran quienes no son jugadores y los jugadores de esa categoría. Con otra función (no jugador), la categoría no aplica.</div>
                </div>
                <div class="col-12">
                    <button type="submit" name="ver" value="1" class="btn btn-primary">Ver listado</button>
                    <a href="listas_buena_fe.php<?php echo $es_delegado_o_repre ? ('?club_id=' . (int)$club_id) : ''; ?>" class="btn btn-outline-secondary">Restablecer filtros</a>
                </div>
            </div>
        </div>
    </form>

    <?php if ($es_delegado_o_repre && !$club_fijo_habilitado): ?>
        <div class="alert alert-warning">Tu club no figura con fichajes activos en el torneo seleccionado. No se puede listar Buena Fe para este torneo.</div>
    <?php endif; ?>

    <?php if (!$ejecutar_listado): ?>
    <div id="lb_resumen_live_wrap" class="card mb-4 border-secondary bg-light">
        <div class="card-body py-3">
            <div class="d-flex flex-wrap align-items-center gap-3">
                <div id="lb_resumen_escudo_live" class="flex-shrink-0 d-flex align-items-center justify-content-center" style="min-width:56px;min-height:56px"></div>
                <div>
                    <div class="text-uppercase small text-muted mb-1">Vista previa del encabezado del listado</div>
                    <p id="lb_resumen_linea" class="mb-0 fw-medium"></p>
                    <p class="small text-muted mb-0 mt-1">Pulsá <strong>Ver listado</strong> para cargar datos desde el servidor.</p>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($categoria_sin_efecto): ?>
        <div class="alert alert-info py-2">La categoría seleccionada no filtra porque la función no es “Jugador”. Cambiá función o categoría.</div>
    <?php endif; ?>

    <?php if ($ejecutar_listado && $torneo_sel && !empty($titulo_listado_partes)): ?>
        <div class="card mb-3 border-primary shadow-sm">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <?php if ($escudo_src !== ''): ?>
                        <div class="flex-shrink-0">
                            <img src="<?php echo htmlspecialchars($escudo_src); ?>" alt="" class="rounded border bg-white" style="height:56px;width:auto;max-width:140px;object-fit:contain">
                        </div>
                    <?php endif; ?>
                    <div class="flex-grow-1">
                        <h2 class="h5 mb-1"><?php echo implode(' <span class="text-muted">·</span> ', $titulo_listado_partes); ?></h2>
                        <p class="small text-muted mb-2">Registros cargados: <strong><?php echo count($filas); ?></strong></p>
                        <div class="d-flex flex-wrap gap-2">
                            <a href="<?php echo htmlspecialchars($url_lb_xlsx); ?>" class="btn btn-sm btn-outline-success">Exportar Excel (.xlsx)</a>
                            <a href="<?php echo htmlspecialchars($url_lb_pdf); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">Imprimir / PDF</a>
                        </div>
                        <p class="small text-muted mb-0 mt-2">La vista <strong>Imprimir / PDF</strong> permite imprimir o elegir “Guardar como PDF” en el cuadro de impresión del navegador.</p>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($ejecutar_listado && $torneo_sel): ?>
        <div class="table-responsive">
            <table class="table table-sm table-striped table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Foto</th>
                        <th>Apellido</th>
                        <th>Nombre</th>
                        <th>DNI</th>
                        <th>F. nac.</th>
                        <th>Estado persona</th>
                        <?php if ($mostrar_col_club): ?>
                        <th>Club / Liga</th>
                        <?php endif; ?>
                        <th>Función</th>
                        <?php if ($mostrar_col_cat): ?>
                        <th>Cat.</th>
                        <?php endif; ?>
                        <th>Estado fichaje</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($filas)): ?>
                        <tr><td colspan="<?php echo (int)$num_cols_tabla; ?>" class="text-muted text-center py-4">No hay fichajes que coincidan con los filtros.</td></tr>
                    <?php else: ?>
                        <?php foreach ($filas as $r): ?>
                            <?php
                            $fun = $labels_funcion[$r['funcion']] ?? $r['funcion'];
                            if (($r['funcion'] ?? '') === 'arbitro') {
                                $liga_nom = trim((string)($r['liga_arbitro_nombre'] ?? ''));
                                $club_o_liga = $liga_nom !== '' ? 'Árbitro — ' . $liga_nom : 'Árbitro';
                            } else {
                                $club_o_liga = $r['club_nombre'] ?? '—';
                            }
                            $cat_txt = '—';
                            if (($r['funcion'] ?? '') === 'jugador') {
                                if (isset($r['categoria_año']) && $r['categoria_año'] !== null && $r['categoria_año'] !== '') {
                                    $cat_txt = (string)(int)$r['categoria_año'];
                                }
                            }
                            $foto_ok = !empty($r['persona_foto']) && is_file(__DIR__ . '/' . $r['persona_foto']);
                            ?>
                            <tr class="<?php echo empty($r['persona_activo']) ? 'table-secondary' : ''; ?>">
                                <td class="text-center">
                                    <?php if ($foto_ok): ?>
                                        <img src="<?php echo htmlspecialchars($r['persona_foto']); ?>" alt="" width="40" height="40" class="rounded object-fit-cover" style="object-fit:cover">
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($r['apellido'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($r['nombre'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($r['dni'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars(lb_fmt_fecha_nacimiento($r['fecha_nacimiento'] ?? '')); ?></td>
                                <td><?php echo !empty($r['persona_activo']) ? 'Activo' : 'Inactivo'; ?></td>
                                <?php if ($mostrar_col_club): ?>
                                <td><?php echo htmlspecialchars($club_o_liga); ?></td>
                                <?php endif; ?>
                                <td><?php echo htmlspecialchars($fun); ?></td>
                                <?php if ($mostrar_col_cat): ?>
                                <td><?php echo htmlspecialchars($cat_txt); ?></td>
                                <?php endif; ?>
                                <td><?php echo !empty($r['fichaje_activo']) ? 'Activo' : 'Inactivo'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($torneo_sel): ?>
        <div class="alert alert-secondary mb-0">
            Los filtros están listos; pulsá <strong>Ver listado</strong> para cargar los fichajes sin esperar una consulta grande al entrar en la página.
        </div>
    <?php endif; ?>

    <?php endif; ?>

    <p class="mt-3 mb-0"><a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a></p>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    var LB_LABELS_FUNCION = <?php echo json_encode($filtros_funcion_opciones, JSON_UNESCAPED_UNICODE); ?>;
    function lb_actualizarResumen() {
        var form = document.getElementById('lb_form');
        if (!form) return;
        var torneoSel = document.getElementById('lb_torneo');
        var clubSel = document.getElementById('lb_club');
        var funcSel = document.getElementById('lb_funcion');
        var catSel = document.getElementById('lb_categoria');
        var linea = document.getElementById('lb_resumen_linea');
        var escudoWrap = document.getElementById('lb_resumen_escudo_live');
        if (!torneoSel || !clubSel || !funcSel || !catSel || !linea || !escudoWrap) return;

        var torneoTxt = torneoSel.selectedOptions[0] ? torneoSel.selectedOptions[0].textContent.trim() : '';
        var clubOpt = clubSel.selectedOptions[0];
        var clubTxt = clubOpt ? clubOpt.textContent.trim() : '';
        var escudo = clubOpt ? clubOpt.getAttribute('data-escudo') || '' : '';
        var funcVal = funcSel.value;
        var catVal = parseInt(catSel.value, 10) || 0;
        var catTxtFull = catSel.selectedOptions[0] ? catSel.selectedOptions[0].textContent.trim() : '';

        var partes = [torneoTxt];
        partes.push(clubOpt && clubOpt.value === '0' ? 'Todos los clubes' : clubTxt);
        if (funcVal && funcVal !== 'jugador') {
            partes.push(LB_LABELS_FUNCION[funcVal] || funcVal);
        } else if (!funcVal) {
            partes.push('Todas las funciones');
        }
        if (catVal > 0 && (!funcVal || funcVal === 'jugador')) {
            partes.push(catTxtFull);
        } else if (catVal > 0 && funcVal && funcVal !== 'jugador') {
            partes.push('(categoría no aplicada al filtro)');
        } else {
            partes.push('Todas las categorías');
        }
        linea.textContent = partes.join(' · ');

        escudoWrap.innerHTML = '';
        if (escudo && clubOpt && clubOpt.value !== '0') {
            var img = document.createElement('img');
            img.src = escudo;
            img.alt = '';
            img.className = 'rounded border bg-white';
            img.style.height = '56px';
            img.style.maxWidth = '140px';
            img.style.objectFit = 'contain';
            escudoWrap.appendChild(img);
        }
    }
    var torneoEl = document.getElementById('lb_torneo');
    if (torneoEl) {
        torneoEl.addEventListener('change', function() {
            var u = new URL(window.location.href);
            u.searchParams.set('torneo_id', torneoEl.value);
            u.searchParams.set('club_id', '0');
            u.searchParams.delete('ver');
            window.location.href = u.pathname + '?' + u.searchParams.toString();
        });
    }
    document.querySelectorAll('.lb-filtro').forEach(function(el) {
        el.addEventListener('change', lb_actualizarResumen);
    });
    lb_actualizarResumen();
})();
</script>
</body>
</html>
