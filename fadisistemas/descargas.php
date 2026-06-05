<?php
/**
 * Gestión de descargas: reglamento, planillas, instructivos, etc.
 * Subir y eliminar archivos (PDF, Word, Excel)
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

requireAuth();
if (!esAdmin() && !tienePermiso('descargas')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

define('UPLOAD_DESCARGAS', __DIR__ . '/uploads/descargas/');
if (!is_dir(UPLOAD_DESCARGAS)) {
    @mkdir(UPLOAD_DESCARGAS, 0755, true);
}

$tipos_descarga = [
    'reglamento' => 'Reglamento',
    'planillas' => 'Planillas',
    'instructivos' => 'Instructivos',
    'otros' => 'Otros',
];

$extensiones_permitidas = ['pdf', 'doc', 'docx', 'xls', 'xlsx'];

$tabla_existe = false;
$r = $db->query("SHOW TABLES LIKE 'descargas'");
if ($r && $r->num_rows > 0) {
    $tabla_existe = true;
}

if ($tabla_existe) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_descarga'])) {
        $tipo = $_POST['tipo'] ?? '';
        $titulo = trim($_POST['titulo'] ?? '');
        if (!in_array($tipo, array_keys($tipos_descarga)) || $titulo === '') {
            $mensaje = 'Seleccioná el tipo y escribí un título.';
            $tipo_mensaje = 'danger';
        } elseif (empty($_FILES['archivo']['name']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
            $mensaje = 'Seleccioná un archivo válido.';
            $tipo_mensaje = 'danger';
        } else {
            $ext = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $extensiones_permitidas)) {
                $mensaje = 'Solo se permiten: PDF, Word (doc, docx), Excel (xls, xlsx).';
                $tipo_mensaje = 'danger';
            } else {
                $nombre_original = $_FILES['archivo']['name'];
                $nombre_archivo = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($nombre_original, PATHINFO_FILENAME));
                $nombre_archivo .= '_' . time() . '_' . uniqid() . '.' . $ext;
                $ruta_completa = UPLOAD_DESCARGAS . $nombre_archivo;
                $ruta_relativa = 'uploads/descargas/' . $nombre_archivo;

                if (move_uploaded_file($_FILES['archivo']['tmp_name'], $ruta_completa)) {
                    $fecha = !empty($_POST['fecha']) ? $_POST['fecha'] : date('Y-m-d');
                    $t = $db->escape($tipo);
                    $tit = $db->escape($titulo);
                    $nom = $db->escape($nombre_original);
                    $rut = $db->escape($ruta_relativa);
                    $fec = $db->escape($fecha);
                    if ($db->query("INSERT INTO descargas (tipo, titulo, nombre_archivo, ruta_archivo, fecha_publicacion) VALUES ('$t', '$tit', '$nom', '$rut', '$fec')")) {
                        auditLog('alta', 'descargas', $titulo . ' (' . $tipos_descarga[$tipo] . ')', null);
                        $mensaje = 'Archivo subido correctamente.';
                        $tipo_mensaje = 'success';
                    } else {
                        @unlink($ruta_completa);
                        $mensaje = 'Error al guardar en base de datos.';
                        $tipo_mensaje = 'danger';
                    }
                } else {
                    $mensaje = 'Error al subir el archivo.';
                    $tipo_mensaje = 'danger';
                }
            }
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_descarga'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $r = $db->query("SELECT titulo, ruta_archivo, tipo FROM descargas WHERE id = $id LIMIT 1");
            if ($r && $r->num_rows > 0) {
                $row = $r->fetch_assoc();
                $ruta_fisica = __DIR__ . '/' . $row['ruta_archivo'];
                if (file_exists($ruta_fisica)) {
                    @unlink($ruta_fisica);
                }
                if ($db->query("DELETE FROM descargas WHERE id = $id")) {
                    auditLog('baja', 'descargas', $row['titulo'] . ' (' . $tipos_descarga[$row['tipo']] . ')', null);
                    $mensaje = 'Archivo eliminado.';
                    $tipo_mensaje = 'success';
                }
            }
        }
    }
}

$tab_activa = $_GET['tipo'] ?? 'reglamento';
if (!isset($tipos_descarga[$tab_activa])) {
    $tab_activa = 'reglamento';
}

$descargas = [];
if ($tabla_existe) {
    $t = $db->escape($tab_activa);
    $r = $db->query("SELECT * FROM descargas WHERE tipo = '$t' ORDER BY fecha_publicacion DESC, created_at DESC");
    if ($r) {
        while ($row = $r->fetch_assoc()) $descargas[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Descargas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Descargas</h1>

        <?php if (!$tabla_existe): ?>
        <div class="alert alert-warning">
            Ejecutá el archivo <strong>descargas_migracion.sql</strong> en la base de datos.
        </div>
        <?php else: ?>

        <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible">
            <?php echo htmlspecialchars($mensaje); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <ul class="nav nav-tabs mb-4">
            <?php foreach ($tipos_descarga as $tipo => $etiqueta): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $tab_activa === $tipo ? 'active' : ''; ?>" href="descargas.php?tipo=<?php echo urlencode($tipo); ?>"><?php echo htmlspecialchars($etiqueta); ?></a>
            </li>
            <?php endforeach; ?>
        </ul>

        <div class="row">
            <div class="col-lg-5">
                <div class="card mb-4">
                    <div class="card-header">Subir nuevo archivo</div>
                    <div class="card-body">
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="subir_descarga" value="1">
                            <input type="hidden" name="tipo" value="<?php echo htmlspecialchars($tab_activa); ?>">
                            <div class="mb-3">
                                <label class="form-label">Título *</label>
                                <input type="text" name="titulo" class="form-control" required placeholder="Ej: Reglamento 2025">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Archivo *</label>
                                <input type="file" name="archivo" class="form-control" accept=".pdf,.doc,.docx,.xls,.xlsx" required>
                                <small class="text-muted">PDF, Word o Excel</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Fecha de publicación</label>
                                <input type="date" name="fecha" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <button type="submit" class="btn btn-primary">Subir archivo</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><?php echo htmlspecialchars($tipos_descarga[$tab_activa]); ?> (<?php echo count($descargas); ?>)</div>
                    <div class="card-body p-0">
                        <?php if (empty($descargas)): ?>
                        <p class="text-muted p-3 mb-0">No hay archivos cargados.</p>
                        <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th>Título</th>
                                        <th>Fecha</th>
                                        <th class="text-end">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($descargas as $d): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($d['titulo']); ?></td>
                                        <td><?php echo $d['fecha_publicacion'] ? date('d/m/Y', strtotime($d['fecha_publicacion'])) : '-'; ?></td>
                                        <td class="text-end">
                                            <a href="<?php echo htmlspecialchars($d['ruta_archivo']); ?>" target="_blank" class="btn btn-sm btn-outline-primary">Ver / Descargar</a>
                                            <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este archivo?');">
                                                <input type="hidden" name="eliminar_descarga" value="1">
                                                <input type="hidden" name="id" value="<?php echo (int)$d['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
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
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
