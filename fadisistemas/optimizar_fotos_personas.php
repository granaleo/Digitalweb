<?php
/**
 * Optimiza todas las fotos de personas ya subidas en uploads/personas/:
 * redimensiona a máx. 300px y guarda en WebP (o JPG). Actualiza la base de datos y elimina el archivo antiguo.
 * Solo administradores.
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

requireAuth();
if (!esAdmin()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$dir_personas = __DIR__ . '/uploads/personas/';
define('FOTO_PERSONA_MAX_PX', 300);
define('FOTO_PERSONA_QUALITY', 82);
define('FOTO_PERSONA_MAX_KB_ORIGINAL', 4096);

$mensaje = '';
$tipo_mensaje = '';
$resultados = [];

if (!is_dir($dir_personas)) {
    $mensaje = 'No existe la carpeta uploads/personas/.';
    $tipo_mensaje = 'warning';
} elseif (!function_exists('imagecreatefromstring')) {
    $mensaje = 'La extensión GD de PHP no está disponible. No se puede optimizar imágenes.';
    $tipo_mensaje = 'danger';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $extensiones = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
    $archivos = [];
    foreach (scandir($dir_personas) as $f) {
        if ($f === '.' || $f === '..') continue;
        $path = $dir_personas . $f;
        if (!is_file($path)) continue;
        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if (!in_array($ext, $extensiones)) continue;
        $archivos[] = ['nombre' => $f, 'path' => $path, 'ext' => $ext];
    }

    foreach ($archivos as $ar) {
        $path = $ar['path'];
        $nombre = $ar['nombre'];
        $ruta_rel_antigua = 'uploads/personas/' . $nombre;
        $size_ant = filesize($path);
        if ($size_ant > FOTO_PERSONA_MAX_KB_ORIGINAL * 1024) {
            $resultados[] = ['archivo' => $nombre, 'estado' => 'omitido', 'detalle' => 'Archivo mayor a ' . FOTO_PERSONA_MAX_KB_ORIGINAL . ' KB'];
            continue;
        }

        $dat = @file_get_contents($path);
        if (!$dat) {
            $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => 'No se pudo leer'];
            continue;
        }
        $img = @imagecreatefromstring($dat);
        if (!$img) {
            $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => 'Imagen no válida'];
            continue;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        if ($w < 1 || $h < 1) {
            imagedestroy($img);
            $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => 'Dimensiones inválidas'];
            continue;
        }

        $max = FOTO_PERSONA_MAX_PX;
        if ($w <= $max && $h <= $max) {
            $rw = $w;
            $rh = $h;
        } else {
            $rw = $w > $h ? $max : (int)round($w * $max / $h);
            $rh = $h > $w ? $max : (int)round($h * $max / $w);
        }

        $thumb = imagecreatetruecolor($rw, $rh);
        if (!$thumb) {
            imagedestroy($img);
            $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => 'Error al crear thumbnail'];
            continue;
        }

        // Fondo blanco (no transparente) para fotos
        $blanco = imagecolorallocate($thumb, 255, 255, 255);
        imagefilledrectangle($thumb, 0, 0, $rw, $rh, $blanco);

        if (!imagecopyresampled($thumb, $img, 0, 0, 0, 0, $rw, $rh, $w, $h)) {
            imagedestroy($img);
            imagedestroy($thumb);
            $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => 'Error al redimensionar'];
            continue;
        }
        imagedestroy($img);

        $base = pathinfo($nombre, PATHINFO_FILENAME);
        $ruta_rel_nueva = null;
        $path_nuevo = null;

        if (function_exists('imagewebp')) {
            $path_nuevo = $dir_personas . $base . '.webp';
            $ruta_rel_nueva = 'uploads/personas/' . $base . '.webp';
            if (imagewebp($thumb, $path_nuevo, FOTO_PERSONA_QUALITY)) {
                if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) === 'webp') {
                    $path_nuevo = null;
                    $ruta_rel_nueva = $ruta_rel_antigua;
                }
            } else {
                $path_nuevo = null;
                $ruta_rel_nueva = null;
            }
        }
        if ($ruta_rel_nueva === null) {
            $path_nuevo = $dir_personas . $base . '.jpg';
            $ruta_rel_nueva = 'uploads/personas/' . $base . '.jpg';
            if (!imagejpeg($thumb, $path_nuevo, FOTO_PERSONA_QUALITY)) {
                $ruta_rel_nueva = null;
                $path_nuevo = null;
            }
        }
        imagedestroy($thumb);

        if ($ruta_rel_nueva === null) {
            $resultados[] = ['archivo' => $nombre, 'estado' => 'error', 'detalle' => 'No se pudo guardar WebP ni JPG'];
            continue;
        }

        $size_nuevo = 0;
        if ($path_nuevo && is_file($path_nuevo)) {
            $size_nuevo = filesize($path_nuevo);
        } elseif ($path && is_file($path)) {
            $size_nuevo = filesize($path);
        }

        if ($ruta_rel_nueva !== $ruta_rel_antigua) {
            $ruta_antigua_esc = $db->escape($ruta_rel_antigua);
            $ruta_nueva_esc = $db->escape($ruta_rel_nueva);
            $db->query("UPDATE personas SET foto = '$ruta_nueva_esc' WHERE foto = '$ruta_antigua_esc'");
            if ($path && is_file($path)) {
                @unlink($path);
            }
        }

        $ahorro = $size_ant > 0 && $size_nuevo > 0 ? round((1 - $size_nuevo / $size_ant) * 100) : 0;
        $resultados[] = [
            'archivo' => $nombre,
            'estado' => 'ok',
            'detalle' => $ruta_rel_nueva,
            'antes_kb' => round($size_ant / 1024, 1),
            'despues_kb' => round($size_nuevo / 1024, 1),
            'ahorro' => $ahorro
        ];
    }

    if (!empty($resultados)) {
        $ok = count(array_filter($resultados, function ($r) { return $r['estado'] === 'ok'; }));
        $mensaje = "Proceso finalizado: $ok foto(s) optimizada(s).";
        $tipo_mensaje = $ok > 0 ? 'success' : 'info';
        auditLog('optimizacion', 'personas', "Optimizadas $ok fotos de personas", null);
    } else {
        $mensaje = 'No hay imágenes en uploads/personas/ para optimizar.';
        $tipo_mensaje = 'info';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Optimizar fotos de personas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1>Optimizar fotos de personas</h1>
        <p class="text-muted">Redimensiona las fotos de la carpeta <code>uploads/personas/</code> a un máximo de 300 px y las guarda en WebP (o JPG). Se actualiza la base de datos y se elimina el archivo original si cambia la extensión.</p>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($resultados)): ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr>
                            <th>Archivo</th>
                            <th>Estado</th>
                            <th>Antes</th>
                            <th>Después</th>
                            <th>Ahorro</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resultados as $r): ?>
                            <tr>
                                <td><code><?php echo htmlspecialchars($r['archivo']); ?></code></td>
                                <td>
                                    <?php if ($r['estado'] === 'ok'): ?>
                                        <span class="badge bg-success">OK</span>
                                    <?php elseif ($r['estado'] === 'omitido'): ?>
                                        <span class="badge bg-secondary">Omitido</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Error</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo isset($r['antes_kb']) ? $r['antes_kb'] . ' KB' : '-'; ?></td>
                                <td><?php echo isset($r['despues_kb']) ? $r['despues_kb'] . ' KB' : '-'; ?></td>
                                <td><?php echo isset($r['ahorro']) && $r['ahorro'] > 0 ? $r['ahorro'] . '%' : '-'; ?></td>
                                <td class="small"><?php echo htmlspecialchars($r['detalle']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <form method="post" class="mt-3" onsubmit="return confirm('¿Optimizar todas las fotos de personas de la carpeta? Los archivos originales (PNG/JPG) se reemplazarán por versiones optimizadas.');">
            <button type="submit" class="btn btn-primary">Ejecutar optimización</button>
            <a href="personas_admin.php" class="btn btn-secondary">Volver a Personas</a>
            <a href="admin.php" class="btn btn-outline-secondary">Panel</a>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

