<?php
/**
 * Gestión de boletines: informativos, tribunal de disciplina, comité ejecutivo
 * Subir y eliminar archivos PDF
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

requireAuth();
if (!esAdmin() && !tienePermiso('boletines')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

define('UPLOAD_BOLETINES', __DIR__ . '/uploads/boletines/');
if (!is_dir(UPLOAD_BOLETINES)) {
    @mkdir(UPLOAD_BOLETINES, 0755, true);
}

$tipos_boletin = [
    'informativo' => 'Boletines informativos',
    'tribunal' => 'Tribunal de disciplina',
    'comite_ejecutivo' => 'Comité ejecutivo',
];

// Verificar si existe la tabla
$tabla_existe = false;
$r = $db->query("SHOW TABLES LIKE 'boletines'");
if ($r && $r->num_rows > 0) {
    $tabla_existe = true;
}

if ($tabla_existe) {
    // Editar título
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_boletin_guardar'])) {
        $id = (int)($_POST['id'] ?? 0);
        $nuevo_titulo = trim($_POST['titulo_editar'] ?? '');
        if ($id <= 0 || $nuevo_titulo === '') {
            $mensaje = 'Completá el nuevo título.';
            $tipo_mensaje = 'danger';
        } else {
            $r = $db->query("SELECT titulo, tipo FROM boletines WHERE id = $id LIMIT 1");
            if ($r && $r->num_rows > 0) {
                $row = $r->fetch_assoc();
                $tit_ant = $row['titulo'];
                $tipo_b = $row['tipo'];
                $tit_nuevo_db = $db->escape($nuevo_titulo);
                if ($db->query("UPDATE boletines SET titulo = '$tit_nuevo_db' WHERE id = $id")) {
                    $detalle = 'Título cambiado de "' . $tit_ant . '" a "' . $nuevo_titulo . '"';
                    auditLog('modificacion', 'boletines', $nuevo_titulo . ' (' . ($tipos_boletin[$tipo_b] ?? $tipo_b) . ')', $detalle);
                    $mensaje = 'Título actualizado.';
                    $tipo_mensaje = 'success';
                } else {
                    $mensaje = 'Error al actualizar el título.';
                    $tipo_mensaje = 'danger';
                }
            } else {
                $mensaje = 'Boletín no encontrado.';
                $tipo_mensaje = 'danger';
            }
        }
    }

    // Procesar subida
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_boletin'])) {
        $tipo = $_POST['tipo'] ?? '';
        $titulo = trim($_POST['titulo'] ?? '');
        if (!in_array($tipo, array_keys($tipos_boletin)) || $titulo === '') {
            $mensaje = 'Seleccioná el tipo y escribí un título.';
            $tipo_mensaje = 'danger';
        } elseif (empty($_FILES['archivo']['name'])) {
            $mensaje = 'Seleccioná un archivo PDF.';
            $tipo_mensaje = 'danger';
        } elseif (!isset($_FILES['archivo']['error']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
            $codigo = isset($_FILES['archivo']['error']) ? (int)$_FILES['archivo']['error'] : -1;
            $errores_upload = [
                UPLOAD_ERR_INI_SIZE => 'El archivo supera el límite permitido por el servidor (upload_max_filesize).',
                UPLOAD_ERR_FORM_SIZE => 'El archivo supera el tamaño máximo del formulario.',
                UPLOAD_ERR_PARTIAL => 'El archivo se subió solo parcialmente. Volvé a intentar.',
                UPLOAD_ERR_NO_FILE => 'No se recibió ningún archivo.',
                UPLOAD_ERR_NO_TMP_DIR => 'Error del servidor: falta carpeta temporal.',
                UPLOAD_ERR_CANT_WRITE => 'Error del servidor: no se pudo guardar el archivo.',
                UPLOAD_ERR_EXTENSION => 'Una extensión de PHP detuvo la subida.',
            ];
            $mensaje = $errores_upload[$codigo] ?? 'Error al subir el archivo (código ' . $codigo . '). Si el PDF es muy pesado, aumentá upload_max_filesize y post_max_size en php.ini.';
            $tipo_mensaje = 'danger';
        } else {
            $ext = strtolower(pathinfo($_FILES['archivo']['name'], PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                $mensaje = 'Solo se permiten archivos PDF.';
                $tipo_mensaje = 'danger';
            } else {
                $nombre_original = $_FILES['archivo']['name'];
                $nombre_archivo = preg_replace('/[^a-zA-Z0-9._-]/', '_', pathinfo($nombre_original, PATHINFO_FILENAME));
                $nombre_archivo .= '_' . time() . '_' . uniqid() . '.pdf';
                $ruta_completa = UPLOAD_BOLETINES . $nombre_archivo;
                $ruta_relativa = 'uploads/boletines/' . $nombre_archivo;

                if (move_uploaded_file($_FILES['archivo']['tmp_name'], $ruta_completa)) {
                    $fecha = !empty($_POST['fecha']) ? $_POST['fecha'] : date('Y-m-d');
                    $t = $db->escape($tipo);
                    $tit = $db->escape($titulo);
                    $nom = $db->escape($nombre_original);
                    $rut = $db->escape($ruta_relativa);
                    $fec = $db->escape($fecha);
                    if ($db->query("INSERT INTO boletines (tipo, titulo, nombre_archivo, ruta_archivo, fecha_publicacion) VALUES ('$t', '$tit', '$nom', '$rut', '$fec')")) {
                        auditLog('alta', 'boletines', $titulo . ' (' . $tipos_boletin[$tipo] . ')', null);
                        $mensaje = 'Boletín subido correctamente.';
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

    // Procesar eliminación
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_boletin'])) {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $r = $db->query("SELECT titulo, ruta_archivo, tipo FROM boletines WHERE id = $id LIMIT 1");
            if ($r && $r->num_rows > 0) {
                $row = $r->fetch_assoc();
                $ruta_fisica = __DIR__ . '/' . $row['ruta_archivo'];
                if (file_exists($ruta_fisica)) {
                    @unlink($ruta_fisica);
                }
                if ($db->query("DELETE FROM boletines WHERE id = $id")) {
                    auditLog('baja', 'boletines', $row['titulo'] . ' (' . $tipos_boletin[$row['tipo']] . ')', null);
                    $mensaje = 'Boletín eliminado.';
                    $tipo_mensaje = 'success';
                }
            }
        }
    }
}

$tab_activa = $_GET['tipo'] ?? 'informativo';
if (!isset($tipos_boletin[$tab_activa])) {
    $tab_activa = 'informativo';
}

$boletines = [];
if ($tabla_existe) {
    $t = $db->escape($tab_activa);
    $r = $db->query("SELECT * FROM boletines WHERE tipo = '$t' ORDER BY fecha_publicacion DESC, created_at DESC");
    if ($r) {
        while ($row = $r->fetch_assoc()) $boletines[] = $row;
    }
}

$boletin_editar = null;
if ($tabla_existe && isset($_GET['editar'])) {
    $editar_id = (int)$_GET['editar'];
    if ($editar_id > 0) {
        $r = $db->query("SELECT * FROM boletines WHERE id = $editar_id LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $tmp = $r->fetch_assoc();
            if ($tmp['tipo'] === $tab_activa) {
                $boletin_editar = $tmp;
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
    <title>Boletines - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Boletines</h1>

        <?php if (!$tabla_existe): ?>
        <div class="alert alert-warning">
            Ejecutá el archivo <strong>boletines_migracion.sql</strong> en la base de datos para crear la tabla de boletines.
        </div>
        <?php else: ?>

        <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible">
            <?php echo htmlspecialchars($mensaje); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <ul class="nav nav-tabs mb-4">
            <?php foreach ($tipos_boletin as $tipo => $etiqueta): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $tab_activa === $tipo ? 'active' : ''; ?>" href="boletines.php?tipo=<?php echo urlencode($tipo); ?>"><?php echo htmlspecialchars($etiqueta); ?></a>
            </li>
            <?php endforeach; ?>
        </ul>

        <div class="row">
            <div class="col-lg-5">
                <div class="card mb-4">
                    <div class="card-header">Subir nuevo boletín</div>
                    <div class="card-body">
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="subir_boletin" value="1">
                            <input type="hidden" name="tipo" value="<?php echo htmlspecialchars($tab_activa); ?>">
                            <div class="mb-3">
                                <label class="form-label">Título *</label>
                                <input type="text" name="titulo" class="form-control" required placeholder="Ej: Boletín Nº 15 - Febrero 2025">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Archivo PDF *</label>
                                <input type="file" name="archivo" class="form-control" accept=".pdf" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Fecha de publicación</label>
                                <input type="date" name="fecha" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <button type="submit" class="btn btn-primary">Subir boletín</button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><?php echo htmlspecialchars($tipos_boletin[$tab_activa]); ?> (<?php echo count($boletines); ?>)</div>
                    <div class="card-body p-0">
                        <?php if (empty($boletines)): ?>
                        <p class="text-muted p-3 mb-0">No hay boletines cargados.</p>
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
                                    <?php foreach ($boletines as $b): ?>
                                    <tr>
                                        <td>
                                            <?php if ($boletin_editar && (int)$boletin_editar['id'] === (int)$b['id']): ?>
                                            <form method="post" class="d-flex flex-wrap align-items-center gap-2">
                                                <input type="hidden" name="editar_boletin_guardar" value="1">
                                                <input type="hidden" name="id" value="<?php echo (int)$boletin_editar['id']; ?>">
                                                <input type="text" name="titulo_editar" class="form-control form-control-sm" required value="<?php echo htmlspecialchars($boletin_editar['titulo']); ?>" style="min-width: 200px; max-width: 100%;">
                                                <button type="submit" class="btn btn-sm btn-primary">Guardar</button>
                                                <a href="boletines.php?tipo=<?php echo urlencode($tab_activa); ?>" class="btn btn-sm btn-outline-secondary">Cancelar</a>
                                            </form>
                                            <?php else: ?>
                                            <?php echo htmlspecialchars($b['titulo']); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo $b['fecha_publicacion'] ? date('d/m/Y', strtotime($b['fecha_publicacion'])) : '-'; ?></td>
                                        <td class="text-end">
                                            <a href="<?php echo htmlspecialchars($b['ruta_archivo']); ?>" target="_blank" class="btn btn-sm btn-outline-primary">Ver</a>
                                            <a href="boletines.php?tipo=<?php echo urlencode($tab_activa); ?>&editar=<?php echo (int)$b['id']; ?>" class="btn btn-sm btn-outline-secondary">Editar</a>
                                            <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este boletín?');">
                                                <input type="hidden" name="eliminar_boletin" value="1">
                                                <input type="hidden" name="id" value="<?php echo (int)$b['id']; ?>">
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
