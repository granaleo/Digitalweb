<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/fadi_format_tablas.php';
require_once 'includes/fadi_descuentos_copa_fecha.php';
require_once 'includes/TorneosHelper.php';

// Requerir autenticación y nivel manager o superior
requireAuth();
if (!esAdmin() && !tienePermiso('descuentos')) { header('Location: admin.php?error=sin_permisos'); exit; }

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'actualizado') {
        $mensaje = 'Descuento actualizado.';
        $tipo_mensaje = 'success';
    } elseif ($_GET['msg'] === 'cargado') {
        $mensaje = 'Descuento cargado correctamente.';
        $tipo_mensaje = 'success';
    } elseif ($_GET['msg'] === 'borrado') {
        $mensaje = 'Descuento eliminado.';
        $tipo_mensaje = 'success';
    }
}

$torneos_activos = [];
$r_ta = $db->query("SELECT id, nombre, año, principal FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC, id DESC");
if ($r_ta) {
    while ($t = $r_ta->fetch_assoc()) {
        $torneos_activos[] = $t;
    }
}

$torneo_id_ctx = 0;
if (isset($_POST['torneo_id']) && (int) $_POST['torneo_id'] > 0) {
    $torneo_id_ctx = (int) $_POST['torneo_id'];
} elseif (isset($_GET['torneo_id']) && (int) $_GET['torneo_id'] > 0) {
    $torneo_id_ctx = (int) $_GET['torneo_id'];
}

$torneo_activo = null;
if ($torneo_id_ctx > 0) {
    $r = $db->query("SELECT * FROM torneos WHERE id = " . (int) $torneo_id_ctx . " AND activo = 1 LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $torneo_activo = $r->fetch_assoc();
    }
}
if (!$torneo_activo) {
    $torneo_activo = getTorneoPrincipal();
}

/** Arma query string para la pestaña Ver con filtros actuales */
function descuentos_query_ver(array $p): string {
    $q = ['tab' => 'ver'];
    if (!empty($p['torneo_id'])) {
        $q['torneo_id'] = (int) $p['torneo_id'];
    }
    foreach (['fil_zona', 'fil_club', 'fil_num_fecha', 'fil_dia'] as $k) {
        if (!empty($p[$k])) {
            $q[$k] = $p[$k];
        }
    }
    return http_build_query($q);
}

// Borrar descuento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrar_descuento'])) {
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $r = $db->query("SELECT zona_id FROM descuentos WHERE id = $id LIMIT 1");
        $zona_borrar = null;
        if ($r && $r->num_rows > 0) {
            $zona_borrar = $r->fetch_assoc()['zona_id'];
        }
        if ($db->query("DELETE FROM descuentos WHERE id = $id")) {
            auditLog('baja', 'descuentos', "Descuento ID $id", "Zona ID " . ($zona_borrar ?? '?'));
            $redirect = 'descuentos.php?' . descuentos_query_ver([
                'torneo_id' => (int) ($_POST['torneo_id'] ?? 0),
                'fil_zona' => (int) ($_POST['fil_zona'] ?? 0),
                'fil_club' => (int) ($_POST['fil_club'] ?? 0),
                'fil_num_fecha' => (int) ($_POST['fil_num_fecha'] ?? 0),
                'fil_dia' => trim($_POST['fil_dia'] ?? ''),
            ]);
            $sep = strpos($redirect, '?') !== false ? '&' : '?';
            header('Location: ' . $redirect . $sep . 'msg=borrado');
            exit;
        } else {
            $mensaje = 'No se pudo eliminar: ' . $db->getConnection()->error;
            $tipo_mensaje = 'danger';
        }
    } else {
        $mensaje = 'ID inválido.';
        $tipo_mensaje = 'danger';
    }
}

// Actualizar descuento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_descuento'])) {
    $id = (int)($_POST['id'] ?? 0);
    if (!$id) {
        $mensaje = 'ID inválido.';
        $tipo_mensaje = 'danger';
    } else {
        $zona_id = (int)($_POST['zona_id'] ?? 0);
        $equipo_id = (int)($_POST['equipo_id'] ?? 0);
        $tipo = $_POST['tipo'] ?? '';
        $categoria_id = !empty($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : null;
        $fecha_fixture_id = (int) ($_POST['fecha_fixture_id'] ?? 0);
        $puntos = (int) ($_POST['puntos_descuento'] ?? 0);
        $obs = trim($_POST['observaciones'] ?? '');
        if ($zona_id && $equipo_id && in_array($tipo, ['oficiales', 'promocional', 'categoria'], true) && $fecha_fixture_id && $puntos > 0) {
            if ($tipo === 'categoria' && !$categoria_id) {
                $mensaje = 'Seleccioná la categoría.';
                $tipo_mensaje = 'danger';
            } else {
                $stmt = $db->prepare('UPDATE descuentos SET zona_id = ?, equipo_id = ?, tipo = ?, categoria_id = ?, fecha_fixture_id = ?, puntos_descuento = ?, observaciones = ? WHERE id = ?');
                $stmt->bind_param('iisiiisi', $zona_id, $equipo_id, $tipo, $categoria_id, $fecha_fixture_id, $puntos, $obs, $id);
                if ($stmt->execute()) {
                    auditLog('modificacion', 'descuentos', "Descuento ID $id", "Zona $zona_id - $puntos puntos $tipo");
                    $redir = 'descuentos.php?' . descuentos_query_ver([
                        'torneo_id' => (int) ($_POST['return_torneo_id'] ?? 0),
                        'fil_zona' => (int) ($_POST['return_fil_zona'] ?? 0),
                        'fil_club' => (int) ($_POST['return_fil_club'] ?? 0),
                        'fil_num_fecha' => (int) ($_POST['return_fil_num_fecha'] ?? 0),
                        'fil_dia' => trim($_POST['return_fil_dia'] ?? ''),
                    ]);
                    $sep = strpos($redir, '?') !== false ? '&' : '?';
                    header('Location: ' . $redir . $sep . 'msg=actualizado');
                    exit;
                } else {
                    $mensaje = 'Error al actualizar.';
                    $tipo_mensaje = 'danger';
                }
            }
        } else {
            $mensaje = 'Completá todos los datos y puntos mayor a 0.';
            $tipo_mensaje = 'danger';
        }
    }
}

// Alta de descuento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar_descuento'])) {
    if (!$torneo_activo) {
        $mensaje = 'No hay torneo activo.';
        $tipo_mensaje = 'danger';
    } else {
        $zona_id = (int)($_POST['zona_id'] ?? 0);
        $equipo_id = (int)($_POST['equipo_id'] ?? 0);
        $tipo = $_POST['tipo'] ?? '';
        $categoria_id = !empty($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : null;
        $fecha_fixture_id = (int) ($_POST['fecha_fixture_id'] ?? 0);
        $puntos = (int) ($_POST['puntos_descuento'] ?? 0);
        $obs = trim($_POST['observaciones'] ?? '');

        if ($zona_id && $equipo_id && in_array($tipo, ['oficiales', 'promocional', 'categoria'], true) && $fecha_fixture_id && $puntos > 0) {
            if ($tipo === 'categoria' && !$categoria_id) {
                $mensaje = 'Seleccioná la categoría.';
                $tipo_mensaje = 'danger';
            } else {
                $st = $db->prepare('INSERT INTO descuentos (torneo_id, zona_id, equipo_id, tipo, categoria_id, fecha_fixture_id, puntos_descuento, observaciones) VALUES (?,?,?,?,?,?,?,?)');
                $st->bind_param('iiisiiis', $torneo_activo['id'], $zona_id, $equipo_id, $tipo, $categoria_id, $fecha_fixture_id, $puntos, $obs);
                if ($st->execute()) {
                    auditLog('alta', 'descuentos', "Zona $zona_id Equipo $equipo_id", "$puntos puntos $tipo");
                    $loc_cargado = 'descuentos.php?tab=ver&msg=cargado';
                    if (!empty($torneo_activo['id'])) {
                        $loc_cargado .= '&torneo_id=' . (int) $torneo_activo['id'];
                    }
                    header('Location: ' . $loc_cargado);
                    exit;
                }
                $mensaje = 'Error al guardar: ' . $st->error;
                $tipo_mensaje = 'danger';
            }
        } else {
            $mensaje = 'Completá todos los datos y puntos mayor a 0.';
            $tipo_mensaje = 'danger';
        }
    }
}

// Pestaña activa: cargar | ver
$tab = $_GET['tab'] ?? '';
if ($tab !== 'cargar' && $tab !== 'ver') {
    $tab = 'ver';
}

$zona_sel = (int)($_GET['zona_id'] ?? 0);
$fil_zona = isset($_GET['fil_zona']) ? (int)$_GET['fil_zona'] : 0;
$fil_club = isset($_GET['fil_club']) ? (int)$_GET['fil_club'] : 0;
$fil_num_fecha = isset($_GET['fil_num_fecha']) ? (int) $_GET['fil_num_fecha'] : 0;
$fil_dia = trim($_GET['fil_dia'] ?? '');
// Compatibilidad: ?zona_id=X sin tab ni fil_zona → filtrar lista por esa división
if ($fil_zona === 0 && $zona_sel > 0 && !isset($_GET['fil_zona']) && !isset($_GET['tab'])) {
    $fil_zona = $zona_sel;
}

/** Query string solo con filtros de listado (para enlaces editar / volver) */
function descuentos_query_solo_filtros(array $p): string {
    $parts = [];
    if (!empty($p['torneo_id'])) {
        $parts[] = 'torneo_id=' . (int) $p['torneo_id'];
    }
    if (!empty($p['fil_zona'])) {
        $parts[] = 'fil_zona=' . (int)$p['fil_zona'];
    }
    if (!empty($p['fil_club'])) {
        $parts[] = 'fil_club=' . (int)$p['fil_club'];
    }
    if (isset($p['fil_num_fecha']) && $p['fil_num_fecha'] !== '' && (int) $p['fil_num_fecha'] !== 0) {
        $parts[] = 'fil_num_fecha=' . (int) $p['fil_num_fecha'];
    }
    if (!empty($p['fil_dia'])) {
        $parts[] = 'fil_dia=' . rawurlencode($p['fil_dia']);
    }
    return implode('&', $parts);
}

// Si editar, ir a pestaña carga
$editar_id = isset($_GET['editar']) ? (int)$_GET['editar'] : 0;
if ($editar_id) {
    $tab = 'cargar';
}

// Listar zonas y fechas del torneo activo
$zonas = [];
$fechas_por_zona = [];
$equipos_por_zona = [];
$categorias = [];
$clubes_torneo = [];
$numeros_fecha_torneo = [];

$descuento_editar = null;
if ($editar_id && $torneo_activo) {
    $r = $db->query("SELECT * FROM descuentos WHERE id = $editar_id AND torneo_id = {$torneo_activo['id']} LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $descuento_editar = $r->fetch_assoc();
        if (!$zona_sel) $zona_sel = (int)$descuento_editar['zona_id'];
    }
}
if ($torneo_activo) {
    $r = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($z = $r->fetch_assoc()) $zonas[] = $z;
    $r = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
    while ($c = $r->fetch_assoc()) $categorias[] = $c;
    foreach ($zonas as $z) {
        $fechas_por_zona[$z['id']] = [];
        $eq = $db->query("SELECT e.id, c.nombre FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = {$torneo_activo['id']} AND e.zona_id = {$z['id']} ORDER BY e.numero_equipo");
        $equipos_por_zona[$z['id']] = [];
        while ($row = $eq->fetch_assoc()) $equipos_por_zona[$z['id']][] = $row;
        fadi_descuentos_ensure_fila_copa($db, (int) $torneo_activo['id'], (int) $z['id']);
        $f = $db->query("SELECT id, numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = {$z['id']} ORDER BY numero_fecha");
        while ($row = $f->fetch_assoc()) {
            $fechas_por_zona[$z['id']][] = $row;
        }
        $copa_n = fadi_descuentos_numero_fecha_copa();
        usort($fechas_por_zona[$z['id']], static function ($a, $b) use ($copa_n) {
            $na = (int) $a['numero_fecha'];
            $nb = (int) $b['numero_fecha'];
            $oa = $na === $copa_n ? 0 : 1;
            $ob = $nb === $copa_n ? 0 : 1;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }
            return $na <=> $nb;
        });
    }
    $r = $db->query("SELECT DISTINCT c.id, c.nombre FROM clubes c INNER JOIN equipos_torneo e ON e.club_id = c.id WHERE e.torneo_id = {$torneo_activo['id']} ORDER BY c.nombre");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $clubes_torneo[] = $row;
        }
    }
    $r = $db->query("SELECT DISTINCT numero_fecha FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} ORDER BY numero_fecha");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $numeros_fecha_torneo[] = (int) $row['numero_fecha'];
        }
    }
    $copa_n = fadi_descuentos_numero_fecha_copa();
    usort($numeros_fecha_torneo, static function ($a, $b) use ($copa_n) {
        $oa = (int) $a === $copa_n ? 0 : 1;
        $ob = (int) $b === $copa_n ? 0 : 1;
        if ($oa !== $ob) {
            return $oa <=> $ob;
        }
        return (int) $a <=> (int) $b;
    });
}

// Listar descuentos con filtros
$lista_descuentos = [];
$fil_dia_sql = '';
if ($fil_dia !== '') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fil_dia)) {
        $fil_dia_sql = $fil_dia;
    } else {
        $fil_dia = '';
    }
}

if ($torneo_activo) {
    try {
        $check_table = $db->query("SHOW TABLES LIKE 'descuentos'");
        if (!$check_table || $check_table->num_rows == 0) {
            $mensaje = 'La tabla descuentos no existe. Ejecutá el archivo descuentos.sql en tu base de datos.';
            $tipo_mensaje = 'warning';
        } else {
            $where = "d.torneo_id = {$torneo_activo['id']}";
            if ($fil_zona > 0) {
                $where .= " AND d.zona_id = " . (int)$fil_zona;
            }
            if ($fil_club > 0) {
                $where .= " AND e.club_id = " . (int)$fil_club;
            }
            if ($fil_num_fecha > 0) {
                $where .= " AND f.numero_fecha = " . (int)$fil_num_fecha;
            }
            if ($fil_dia_sql !== '') {
                $fd = $db->escape($fil_dia_sql);
                $where .= " AND DATE(f.fecha_partido) = '$fd'";
            }
            $ord_copa = (int) fadi_descuentos_numero_fecha_copa();
            $q = "SELECT d.*, c.nombre as equipo_nombre, c.id as club_id, z.nombre as zona_nombre, f.numero_fecha, f.fecha_partido,
                  cat.nombre as categoria_nombre
                  FROM descuentos d
                  INNER JOIN equipos_torneo e ON d.equipo_id = e.id
                  INNER JOIN clubes c ON e.club_id = c.id
                  INNER JOIN zonas_torneo z ON d.zona_id = z.id
                  INNER JOIN fechas_fixture f ON d.fecha_fixture_id = f.id
                  LEFT JOIN categorias cat ON d.categoria_id = cat.id
                  WHERE $where ORDER BY (f.numero_fecha = $ord_copa) DESC, f.numero_fecha ASC, d.zona_id ASC, d.tipo ASC, d.created_at DESC, f.fecha_partido ASC";
            $r = $db->query($q);
            if ($r === false) {
                $error_msg = $db->getConnection()->error;
                $mensaje = 'Error al consultar descuentos: ' . $error_msg;
                $tipo_mensaje = 'danger';
            } else {
                while ($row = $r->fetch_assoc()) {
                    $lista_descuentos[] = $row;
                }
            }
        }
    } catch (Exception $e) {
        $mensaje = 'Error: ' . $e->getMessage();
        $tipo_mensaje = 'danger';
    }
}

$tid_cur = $torneo_activo ? (int) $torneo_activo['id'] : 0;
$qs_solo_filtros_sin_torneo = descuentos_query_solo_filtros([
    'fil_zona' => $fil_zona,
    'fil_club' => $fil_club,
    'fil_num_fecha' => $fil_num_fecha,
    'fil_dia' => $fil_dia,
]);
$qs_solo_filtros = $qs_solo_filtros_sin_torneo;
if ($tid_cur > 0) {
    $qs_solo_filtros = ($qs_solo_filtros !== '' ? $qs_solo_filtros . '&' : '') . 'torneo_id=' . $tid_cur;
}
$qs_ver = descuentos_query_ver([
    'torneo_id' => $tid_cur,
    'fil_zona' => $fil_zona,
    'fil_club' => $fil_club,
    'fil_num_fecha' => $fil_num_fecha,
    'fil_dia' => $fil_dia,
]);
$url_carga_base = 'descuentos.php?tab=cargar' . ($tid_cur > 0 ? '&torneo_id=' . $tid_cur : '');
$js_zona_base = 'descuentos.php?tab=cargar' . ($tid_cur > 0 ? '&torneo_id=' . $tid_cur : '');
if ($editar_id) {
    $js_zona_base .= '&editar=' . (int)$editar_id;
}
if ($qs_solo_filtros_sin_torneo !== '') {
    $js_zona_base .= '&' . $qs_solo_filtros_sin_torneo;
}

// PDF / impresión: logo (misma ruta que index.php) y texto de filtros
$logo_pdf_ruta = '';
if (is_file(__DIR__ . '/assets/images/logo-fadi.png')) {
    $logo_pdf_ruta = 'assets/images/logo-fadi.png';
}
$desc_pdf_torneo = '';
if ($torneo_activo) {
    $desc_pdf_torneo = trim(($torneo_activo['nombre'] ?? '') . ' (' . ($torneo_activo['año'] ?? '') . ')');
}
$desc_pdf_div = 'Todas';
if ($fil_zona > 0) {
    foreach ($zonas as $z) {
        if ((int)$z['id'] === $fil_zona) {
            $desc_pdf_div = 'Div. ' . $z['nombre'];
            break;
        }
    }
}
$desc_pdf_club = 'Todos';
if ($fil_club > 0) {
    foreach ($clubes_torneo as $cl) {
        if ((int)$cl['id'] === $fil_club) {
            $desc_pdf_club = $cl['nombre'];
            break;
        }
    }
}
$desc_pdf_num_fecha = $fil_num_fecha > 0 ? fadi_descuentos_etiqueta_numero_fecha($fil_num_fecha) : 'Todas';
$desc_pdf_dia = '—';
if ($fil_dia !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fil_dia)) {
    $tsf = strtotime($fil_dia);
    if ($tsf) {
        $desc_pdf_dia = date('d/m/Y', $tsf);
    }
}
$desc_pdf_emitido = date('d/m/Y H:i');

// PDF: solo textos de filtros cuando no son «todas/todos» (cabecera impresa)
$pdf_filtros_lineas = [];
if ($fil_zona > 0) {
    $pdf_filtros_lineas[] = 'División: ' . $desc_pdf_div;
}
if ($fil_club > 0) {
    $pdf_filtros_lineas[] = 'Club: ' . $desc_pdf_club;
}
if ($fil_num_fecha > 0) {
    $pdf_filtros_lineas[] = 'N° fecha: ' . fadi_descuentos_etiqueta_numero_fecha($fil_num_fecha);
}
if ($fil_dia !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fil_dia) && $desc_pdf_dia !== '—') {
    $pdf_filtros_lineas[] = 'Día: ' . $desc_pdf_dia;
}

// Nombre sugerido al guardar PDF (beforeprint → document.title; sin caracteres prohibidos en archivos)
$pdf_nombre_partes = [];
if ($fil_zona > 0) {
    $pdf_nombre_partes[] = $desc_pdf_div;
}
if ($fil_club > 0) {
    $pdf_nombre_partes[] = $desc_pdf_club;
}
if ($fil_num_fecha > 0) {
    $pdf_nombre_partes[] = fadi_descuentos_etiqueta_numero_fecha($fil_num_fecha);
}
if ($fil_dia !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fil_dia) && $desc_pdf_dia !== '—') {
    $pdf_nombre_partes[] = str_replace('/', '-', $desc_pdf_dia);
}
$titulo_pdf_archivo = 'FADI Descuentos';
if (!empty($pdf_nombre_partes)) {
    $titulo_pdf_archivo .= ' (' . implode(', ', $pdf_nombre_partes) . ')';
}
$titulo_pdf_archivo = preg_replace('/[\\\\\\/:*?"<>|]+/u', '-', $titulo_pdf_archivo);
$titulo_pdf_archivo = preg_replace('/\s+/u', ' ', trim($titulo_pdf_archivo));
if (function_exists('mb_strlen') && mb_strlen($titulo_pdf_archivo) > 120) {
    $titulo_pdf_archivo = mb_substr($titulo_pdf_archivo, 0, 117) . '...';
} elseif (strlen($titulo_pdf_archivo) > 120) {
    $titulo_pdf_archivo = substr($titulo_pdf_archivo, 0, 117) . '...';
}

$titulo_pestana = 'Descuentos de puntos - ' . SITE_NAME;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title><?php echo htmlspecialchars($titulo_pestana); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .desc-print-header { display: none; }
        .no-print { }
        @media print {
            /*
             * Márgenes: @page suele ignorarse al «Guardar como PDF» o con «Sin márgenes» en el diálogo.
             * El padding en html/body sí se respeta casi siempre y simula márgenes normales (~20 mm).
             */
            @page {
                margin: 0;
                size: auto;
            }
            html {
                background: #fff !important;
            }
            body {
                padding: 20mm !important;
                margin: 0 !important;
                background: #fff !important;
                box-sizing: border-box !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .no-print { display: none !important; }
            nav.navbar, .navbar { display: none !important; }
            .container { max-width: 100% !important; padding: 0 !important; margin: 0 !important; }
            h1.mb-3 { display: none !important; }
            .alert { display: none !important; }
            .nav-tabs { display: none !important; }
            /* Listado siempre visible al imprimir aunque la pestaña activa sea Carga */
            .tab-content > .tab-pane { display: block !important; opacity: 1 !important; visibility: visible !important; }
            #pane-cargar { display: none !important; }
            .desc-print-header {
                display: flex !important;
                align-items: center;
                gap: 0.75rem;
                margin-bottom: 0.75rem;
                padding-bottom: 0.5rem;
                border-bottom: 2px solid #222;
                page-break-inside: avoid;
            }
            .desc-print-header .desc-print-logo { max-height: 56px; width: auto; object-fit: contain; flex-shrink: 0; }
            .desc-print-header .desc-print-texto { flex: 1; min-width: 0; }
            .desc-print-header h2 { font-size: 1.05rem; margin: 0 0 0.2rem 0; font-weight: 700; }
            .desc-print-header .desc-print-sub { font-size: 0.72rem; margin: 0; color: #333; line-height: 1.35; }
            .desc-print-header .desc-print-filtros { font-size: 0.68rem; margin: 0.35rem 0 0 0; color: #444; }
            .card.desc-lista-print { border: none !important; box-shadow: none !important; }
            .card.desc-lista-print .card-header { background: #f8f9fa !important; border: 1px solid #dee2e6 !important; padding: 0.35rem 0.5rem !important; font-size: 0.8rem; }
            .card.desc-lista-print .table { font-size: 0.68rem; }
            .card.desc-lista-print .table th,
            .card.desc-lista-print .table td { padding: 0.25rem 0.35rem !important; vertical-align: middle !important; }
            .card.desc-lista-print .table th { white-space: nowrap; }
        }
    </style>
</head>
<body>
        <?php $admin_panel_header_extra_class = 'no-print'; include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-3 no-print">Descuentos de puntos</h1>
        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show no-print"><?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (empty($torneos_activos)): ?>
            <div class="alert alert-warning no-print">No hay torneos activos. Activá uno en <a href="torneos.php">Torneos</a>.</div>
        <?php elseif (!$torneo_activo): ?>
            <div class="alert alert-warning no-print">No se pudo cargar el torneo seleccionado.</div>
        <?php else: ?>
            <form method="get" class="no-print mb-3 row g-2 align-items-end">
                <input type="hidden" name="tab" value="<?php echo htmlspecialchars($tab); ?>">
                <?php if ($tab === 'ver'): ?>
                    <input type="hidden" name="fil_zona" value="<?php echo (int) $fil_zona; ?>">
                    <input type="hidden" name="fil_club" value="<?php echo (int) $fil_club; ?>">
                    <input type="hidden" name="fil_num_fecha" value="<?php echo (int) $fil_num_fecha; ?>">
                    <input type="hidden" name="fil_dia" value="<?php echo htmlspecialchars($fil_dia); ?>">
                <?php else: ?>
                    <?php if ($zona_sel): ?><input type="hidden" name="zona_id" value="<?php echo (int) $zona_sel; ?>"><?php endif; ?>
                <?php endif; ?>
                <div class="col-auto">
                    <label class="form-label small mb-0" for="sel_torneo_desc">Torneo</label>
                    <select name="torneo_id" id="sel_torneo_desc" class="form-select form-select-sm" style="min-width:14rem;max-width:22rem" onchange="this.form.submit()">
                        <?php foreach ($torneos_activos as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo ($torneo_activo && (int) $torneo_activo['id'] === (int) $t['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?><?php echo ((int) ($t['principal'] ?? 0) === 1) ? ' — principal' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
            <ul class="nav nav-tabs mb-3 no-print" id="descTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link <?php echo $tab === 'ver' ? 'active' : ''; ?>" id="tab-ver-link" href="descuentos.php?<?php echo htmlspecialchars($qs_ver); ?>" role="tab">Descuentos cargados</a>
                </li>
                <li class="nav-item" role="presentation">
                    <?php
                    $href_carga_tab = $url_carga_base . ($zona_sel ? '&zona_id=' . (int) $zona_sel : '') . ($editar_id ? '&editar=' . (int) $editar_id : '');
                    if ($qs_solo_filtros_sin_torneo !== '') {
                        $href_carga_tab .= '&' . $qs_solo_filtros_sin_torneo;
                    }
                    ?>
                    <a class="nav-link <?php echo $tab === 'cargar' ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($href_carga_tab); ?>" role="tab">Carga / edición</a>
                </li>
            </ul>

            <div class="tab-content">
                <div class="tab-pane fade <?php echo $tab === 'ver' ? 'show active' : ''; ?>" id="pane-ver" role="tabpanel">
                    <div class="desc-print-header">
                        <?php if ($logo_pdf_ruta !== ''): ?>
                            <img src="<?php echo htmlspecialchars($logo_pdf_ruta); ?>" alt="" class="desc-print-logo">
                        <?php endif; ?>
                        <div class="desc-print-texto">
                            <h2>Descuentos de puntos</h2>
                            <p class="desc-print-sub"><?php echo htmlspecialchars(SITE_NAME); ?></p>
                            <?php if ($desc_pdf_torneo !== ''): ?>
                                <p class="desc-print-sub"><strong>Torneo:</strong> <?php echo htmlspecialchars($desc_pdf_torneo); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($pdf_filtros_lineas)): ?>
                                <p class="desc-print-filtros">
                                    <strong>Filtros:</strong> <?php echo htmlspecialchars(implode(' · ', $pdf_filtros_lineas)); ?>
                                </p>
                            <?php endif; ?>
                            <p class="desc-print-filtros mb-0"><strong>Emitido:</strong> <?php echo htmlspecialchars($desc_pdf_emitido); ?></p>
                        </div>
                    </div>

                    <div class="card mb-4 no-print">
                        <div class="card-header">Filtros</div>
                        <div class="card-body">
                            <form method="get" class="row g-2 align-items-end">
                                <input type="hidden" name="tab" value="ver">
                                <?php if ($tid_cur > 0): ?><input type="hidden" name="torneo_id" value="<?php echo (int) $tid_cur; ?>"><?php endif; ?>
                                <div class="col-md-3 col-lg-2">
                                    <label class="form-label small mb-0">División</label>
                                    <select name="fil_zona" class="form-select form-select-sm">
                                        <option value="0">Todas</option>
                                        <?php foreach ($zonas as $z): ?>
                                            <option value="<?php echo (int)$z['id']; ?>" <?php echo $fil_zona === (int)$z['id'] ? 'selected' : ''; ?>>Div. <?php echo htmlspecialchars($z['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4 col-lg-3">
                                    <label class="form-label small mb-0">Club</label>
                                    <select name="fil_club" class="form-select form-select-sm">
                                        <option value="0">Todos</option>
                                        <?php foreach ($clubes_torneo as $cl): ?>
                                            <option value="<?php echo (int)$cl['id']; ?>" <?php echo $fil_club === (int)$cl['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($cl['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2 col-lg-2">
                                    <label class="form-label small mb-0">N° fecha</label>
                                    <select name="fil_num_fecha" class="form-select form-select-sm">
                                        <option value="0">Todas</option>
                                        <?php foreach ($numeros_fecha_torneo as $nf): ?>
                                            <option value="<?php echo (int)$nf; ?>" <?php echo $fil_num_fecha === (int)$nf ? 'selected' : ''; ?>><?php echo htmlspecialchars(fadi_descuentos_etiqueta_numero_fecha((int)$nf)); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3 col-lg-2">
                                    <label class="form-label small mb-0">Día (calendario)</label>
                                    <input type="date" name="fil_dia" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fil_dia); ?>">
                                </div>
                                <div class="col-md-12 col-lg-3 d-flex gap-2 flex-wrap">
                                    <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
                                    <a href="descuentos.php?tab=ver<?php echo $tid_cur > 0 ? '&torneo_id=' . (int) $tid_cur : ''; ?>" class="btn btn-outline-secondary btn-sm">Limpiar filtros</a>
                                </div>
                            </form>
                            <p class="text-muted small mb-0 mt-2">Podés combinar división, club, número de fecha y/o fecha de partido en el calendario. <strong>COPA</strong> agrupa descuentos no ligados a una jornada puntual del fixture.</p>
                        </div>
                    </div>

                    <div class="card desc-lista-print">
                        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <span>Listado (<?php echo count($lista_descuentos); ?> registro<?php echo count($lista_descuentos) !== 1 ? 's' : ''; ?>)</span>
                            <span class="d-flex flex-wrap gap-2 no-print">
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="window.print();" title="Guardar como PDF. Si los márgenes salen en cero, en el diálogo de impresión elegí «Márgenes: predeterminado» (no «Ninguno»).">Exportar PDF</button>
                                <a href="<?php echo htmlspecialchars($url_carga_base . ($zona_sel ? '&zona_id=' . (int)$zona_sel : '')); ?>" class="btn btn-sm btn-success">+ Nuevo descuento</a>
                            </span>
                        </div>
                        <div class="card-body p-0">
                            <?php if (empty($lista_descuentos)): ?>
                                <div class="p-3 text-muted">
                                    <span class="d-print-block">No hay descuentos con los filtros elegidos.</span>
                                    <span class="no-print"> Probá ampliar criterios o <a href="<?php echo htmlspecialchars($url_carga_base); ?>">cargá uno nuevo</a>.</span>
                                </div>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-striped mb-0 align-middle">
                                        <thead><tr><th>División</th><th>Equipo</th><th>Tabla</th><th>Categoría</th><th>Fecha</th><th>Día</th><th>Dto</th><th>Obs</th><th class="no-print">Acciones</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($lista_descuentos as $d):
                                                $dia_txt = '';
                                                if (!empty($d['fecha_partido'])) {
                                                    $ts = strtotime($d['fecha_partido']);
                                                    if ($ts) {
                                                        $dia_txt = date('d/m/Y', $ts);
                                                    }
                                                }
                                                if ($dia_txt === '' && fadi_descuentos_numero_es_copa_fecha((int) $d['numero_fecha']) && !empty($d['created_at'])) {
                                                    $tsC = strtotime($d['created_at']);
                                                    if ($tsC) {
                                                        $dia_txt = date('d/m/Y', $tsC);
                                                    }
                                                }
                                            ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($d['zona_nombre']); ?></td>
                                                    <td><?php echo htmlspecialchars($d['equipo_nombre']); ?></td>
                                                    <td><?php echo htmlspecialchars($d['tipo']); ?></td>
                                                    <td><?php echo htmlspecialchars($d['categoria_nombre'] ?? '-'); ?></td>
                                                    <td><?php echo htmlspecialchars(fadi_descuentos_etiqueta_numero_fecha((int) $d['numero_fecha'])); ?></td>
                                                    <td><?php echo htmlspecialchars($dia_txt !== '' ? $dia_txt : '—'); ?></td>
                                                    <td><?php echo htmlspecialchars(fadi_format_dto_tabla($d['puntos_descuento'] ?? 0)); ?></td>
                                                    <td class="small"><?php echo htmlspecialchars($d['observaciones'] ?? ''); ?></td>
                                                    <td class="text-nowrap no-print">
                                                        <a href="descuentos.php?tab=cargar&amp;editar=<?php echo (int)$d['id']; ?>&amp;zona_id=<?php echo (int)$d['zona_id']; ?><?php echo $qs_solo_filtros !== '' ? '&amp;' . htmlspecialchars($qs_solo_filtros) : ''; ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                                        <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este descuento?');">
                                                            <input type="hidden" name="borrar_descuento" value="1">
                                                            <input type="hidden" name="torneo_id" value="<?php echo (int) $tid_cur; ?>">
                                                            <input type="hidden" name="id" value="<?php echo (int)$d['id']; ?>">
                                                            <input type="hidden" name="fil_zona" value="<?php echo (int)$fil_zona; ?>">
                                                            <input type="hidden" name="fil_club" value="<?php echo (int)$fil_club; ?>">
                                                            <input type="hidden" name="fil_num_fecha" value="<?php echo (int)$fil_num_fecha; ?>">
                                                            <input type="hidden" name="fil_dia" value="<?php echo htmlspecialchars($fil_dia); ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger">Borrar</button>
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
                </div>

                <div class="tab-pane fade <?php echo $tab === 'cargar' ? 'show active' : ''; ?>" id="pane-cargar" role="tabpanel">
                    <div class="row justify-content-center">
                        <div class="col-lg-6">
                    <div class="card mb-4">
                        <div class="card-header"><?php echo $descuento_editar ? 'Editar descuento' : 'Cargar descuento'; ?></div>
                        <div class="card-body">
                            <?php if ($descuento_editar): ?>
                                        <a href="descuentos.php?tab=cargar<?php echo $tid_cur > 0 ? '&amp;torneo_id=' . (int) $tid_cur : ''; ?><?php echo $zona_sel ? '&amp;zona_id='.$zona_sel : ''; ?><?php echo $qs_solo_filtros_sin_torneo !== '' ? '&amp;' . htmlspecialchars($qs_solo_filtros_sin_torneo) : ''; ?>" class="btn btn-outline-secondary btn-sm mb-2">Cancelar edición</a>
                            <?php endif; ?>
                                    <p class="small text-muted"><a href="descuentos.php?<?php echo htmlspecialchars($qs_ver); ?>">← Volver al listado filtrado</a></p>
                            <form method="POST">
                                <input type="hidden" name="torneo_id" value="<?php echo (int) $tid_cur; ?>">
                                <?php if ($descuento_editar): ?>
                                    <input type="hidden" name="actualizar_descuento" value="1">
                                            <input type="hidden" name="id" value="<?php echo (int)$descuento_editar['id']; ?>">
                                            <input type="hidden" name="return_torneo_id" value="<?php echo (int) $tid_cur; ?>">
                                            <input type="hidden" name="return_fil_zona" value="<?php echo (int)$fil_zona; ?>">
                                            <input type="hidden" name="return_fil_club" value="<?php echo (int)$fil_club; ?>">
                                            <input type="hidden" name="return_fil_num_fecha" value="<?php echo (int)$fil_num_fecha; ?>">
                                            <input type="hidden" name="return_fil_dia" value="<?php echo htmlspecialchars($fil_dia); ?>">
                                <?php else: ?>
                                    <input type="hidden" name="agregar_descuento" value="1">
                                <?php endif; ?>
                                <div class="mb-2">
                                    <label class="form-label">División</label>
                                            <select name="zona_id" class="form-select" id="zona_id" required onchange="if(!this.value){window.location='<?php echo htmlspecialchars($js_zona_base, ENT_QUOTES); ?>';return;}window.location='<?php echo htmlspecialchars($js_zona_base, ENT_QUOTES); ?>&amp;zona_id='+encodeURIComponent(this.value);">
                                        <option value="">Seleccionar...</option>
                                                <?php foreach ($zonas as $z): ?><option value="<?php echo (int)$z['id']; ?>" <?php echo $zona_sel == (int)$z['id'] ? 'selected' : ''; ?>>División <?php echo htmlspecialchars($z['nombre']); ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Equipo</label>
                                    <select name="equipo_id" class="form-select" required>
                                        <option value="">Seleccionar zona primero...</option>
                                        <?php
                                        if ($zona_sel && !empty($equipos_por_zona[$zona_sel]))
                                            foreach ($equipos_por_zona[$zona_sel] as $eq): ?>
                                                        <option value="<?php echo (int)$eq['id']; ?>" <?php echo ($descuento_editar && (int)$descuento_editar['equipo_id'] === (int)$eq['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($eq['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Aplicar a tabla</label>
                                    <select name="tipo" class="form-select" id="tipo_descuento" required>
                                        <option value="oficiales" <?php echo ($descuento_editar && $descuento_editar['tipo'] === 'oficiales') ? 'selected' : ''; ?>>Tabla Oficiales</option>
                                        <option value="promocional" <?php echo ($descuento_editar && $descuento_editar['tipo'] === 'promocional') ? 'selected' : ''; ?>>Tabla Promocional</option>
                                        <option value="categoria" <?php echo ($descuento_editar && $descuento_editar['tipo'] === 'categoria') ? 'selected' : ''; ?>>Una categoría</option>
                                    </select>
                                </div>
                                <div class="mb-2" id="bloque_categoria" style="display:none;">
                                    <label class="form-label">Categoría</label>
                                    <select name="categoria_id" class="form-select">
                                        <option value="">Seleccionar...</option>
                                                <?php foreach ($categorias as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo ($descuento_editar && (int)$descuento_editar['categoria_id'] === (int)$c['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['nombre']); ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Fecha de juego</label>
                                    <select name="fecha_fixture_id" class="form-select" required>
                                        <option value="">Seleccionar...</option>
                                        <?php
                                        if ($zona_sel && !empty($fechas_por_zona[$zona_sel])) {
                                            foreach ($fechas_por_zona[$zona_sel] as $f) {
                                                $et = fadi_descuentos_etiqueta_numero_fecha((int) $f['numero_fecha']);
                                                ?>
                                                        <option value="<?php echo (int)$f['id']; ?>" <?php echo ($descuento_editar && (int)$descuento_editar['fecha_fixture_id'] === (int)$f['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($et); ?></option>
                                                <?php
                                            }
                                        }
                                        ?>
                                    </select>
                                    <p class="form-text small mb-0">La opción <strong>COPA</strong> crea el vínculo sin día de partido (solo para descuentos).</p>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Puntos a descontar</label>
                                    <input type="number" name="puntos_descuento" class="form-control" min="1" value="<?php echo $descuento_editar ? (int)$descuento_editar['puntos_descuento'] : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Observaciones (opcional)</label>
                                    <input type="text" name="observaciones" class="form-control" maxlength="255" value="<?php echo $descuento_editar ? htmlspecialchars($descuento_editar['observaciones'] ?? '') : ''; ?>">
                                </div>
                                <button type="submit" class="btn btn-primary"><?php echo $descuento_editar ? 'Guardar cambios' : 'Cargar descuento'; ?></button>
                            </form>
                        </div>
                    </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        var tipoEl = document.getElementById('tipo_descuento');
        var bloqueCat = document.getElementById('bloque_categoria');
        if (tipoEl && bloqueCat) {
        function toggleCategoria() { bloqueCat.style.display = tipoEl.value === 'categoria' ? 'block' : 'none'; }
        tipoEl.addEventListener('change', toggleCategoria);
        toggleCategoria();
        }
        (function () {
            var tituloNormal = <?php echo json_encode($titulo_pestana, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var tituloPdf = <?php echo json_encode($titulo_pdf_archivo, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            window.addEventListener('beforeprint', function () {
                document.title = tituloPdf;
            });
            window.addEventListener('afterprint', function () {
                document.title = tituloNormal;
            });
        })();
    </script>
</body>
</html>
