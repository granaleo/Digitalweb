<?php
/**
 * Admin: Publicidad - subir logo, título, subtítulo, descripción y enlaces (Instagram, Facebook, TikTok, web).
 * Al guardar se crea/actualiza un único registro; al hacer clic en el logo en el sitio se abre publicidad.php.
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';

requireAuth();
if (!esAdmin() && !tienePermiso('publicidad')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
define('UPLOAD_PUBLICIDAD', __DIR__ . '/uploads/publicidad/');
if (!is_dir(UPLOAD_PUBLICIDAD)) {
    @mkdir(UPLOAD_PUBLICIDAD, 0755, true);
}

// Crear tabla si no existe
$db->query("CREATE TABLE IF NOT EXISTS publicidad (
    id INT PRIMARY KEY DEFAULT 1,
    logo_ruta VARCHAR(255) DEFAULT NULL,
    titulo VARCHAR(200) DEFAULT NULL,
    subtitulo VARCHAR(200) DEFAULT NULL,
    descripcion TEXT DEFAULT NULL,
    link_instagram VARCHAR(500) DEFAULT NULL,
    link_facebook VARCHAR(500) DEFAULT NULL,
    link_tiktok VARCHAR(500) DEFAULT NULL,
    link_web VARCHAR(500) DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$db->query("INSERT IGNORE INTO publicidad (id) VALUES (1)");

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_publicidad'])) {
    $titulo = trim($_POST['titulo'] ?? '');
    $subtitulo = trim($_POST['subtitulo'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $link_instagram = trim($_POST['link_instagram'] ?? '');
    $link_facebook = trim($_POST['link_facebook'] ?? '');
    $link_tiktok = trim($_POST['link_tiktok'] ?? '');
    $link_web = trim($_POST['link_web'] ?? '');

    $logo_ruta = null;
    $r = $db->query("SELECT logo_ruta FROM publicidad WHERE id = 1");
    if ($r && $row = $r->fetch_assoc()) $logo_ruta = $row['logo_ruta'];

    if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            $mensaje = 'El logo debe ser imagen (JPG, PNG, GIF o WebP).';
            $tipo_mensaje = 'danger';
        } else {
            $nombre = 'logo_' . time() . '.' . $ext;
            $ruta_completa = UPLOAD_PUBLICIDAD . $nombre;
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $ruta_completa)) {
                if ($logo_ruta && file_exists(__DIR__ . '/' . $logo_ruta)) @unlink(__DIR__ . '/' . $logo_ruta);
                $logo_ruta = 'uploads/publicidad/' . $nombre;
            }
        }
    }

    if ($tipo_mensaje !== 'danger') {
        $t = $db->escape($titulo);
        $s = $db->escape($subtitulo);
        $d = $db->escape($descripcion);
        $li = $db->escape($link_instagram);
        $lf = $db->escape($link_facebook);
        $lt = $db->escape($link_tiktok);
        $lw = $db->escape($link_web);
        if ($logo_ruta !== null) {
            $lr = $db->escape($logo_ruta);
            $sql = "UPDATE publicidad SET logo_ruta='$lr', titulo='$t', subtitulo='$s', descripcion='$d', link_instagram='$li', link_facebook='$lf', link_tiktok='$lt', link_web='$lw' WHERE id = 1";
        } else {
            $sql = "UPDATE publicidad SET titulo='$t', subtitulo='$s', descripcion='$d', link_instagram='$li', link_facebook='$lf', link_tiktok='$lt', link_web='$lw' WHERE id = 1";
        }
        if ($db->query($sql)) {
            $mensaje = 'Publicidad guardada correctamente.';
            $tipo_mensaje = 'success';
        } else {
            $mensaje = 'Error al guardar.';
            $tipo_mensaje = 'danger';
        }
    }
}

$pub = null;
$r = $db->query("SELECT * FROM publicidad WHERE id = 1");
if ($r && $row = $r->fetch_assoc()) $pub = $row;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Publicidad - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Publicidad</h1>
        <p class="text-muted">Subí un logo y completá los datos. Después definimos en qué lugar del sitio se muestra el logo; al hacer clic se abre la página con esta información.</p>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data" class="mb-4">
            <input type="hidden" name="guardar_publicidad" value="1">

            <div class="card mb-3">
                <div class="card-header">Logo</div>
                <div class="card-body">
                    <?php if ($pub && !empty($pub['logo_ruta']) && file_exists(__DIR__ . '/' . $pub['logo_ruta'])): ?>
                        <p class="mb-2"><img src="<?php echo htmlspecialchars($pub['logo_ruta']); ?>?v=<?php echo time(); ?>" alt="Logo actual" style="max-height: 120px; max-width: 100%;"></p>
                        <p class="small text-muted">Reemplazar logo:</p>
                    <?php endif; ?>
                    <input type="file" name="logo" accept="image/jpeg,image/png,image/gif,image/webp" class="form-control">
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Texto de la página (al hacer clic en el logo)</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Título</label>
                        <input type="text" name="titulo" class="form-control" value="<?php echo htmlspecialchars($pub['titulo'] ?? ''); ?>" maxlength="200">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Subtítulo</label>
                        <input type="text" name="subtitulo" class="form-control" value="<?php echo htmlspecialchars($pub['subtitulo'] ?? ''); ?>" maxlength="200">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción o nota</label>
                        <textarea name="descripcion" class="form-control" rows="4"><?php echo htmlspecialchars($pub['descripcion'] ?? ''); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Enlaces</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label">Instagram (URL completa)</label>
                        <input type="url" name="link_instagram" class="form-control" value="<?php echo htmlspecialchars($pub['link_instagram'] ?? ''); ?>" placeholder="https://instagram.com/...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Facebook (URL completa)</label>
                        <input type="url" name="link_facebook" class="form-control" value="<?php echo htmlspecialchars($pub['link_facebook'] ?? ''); ?>" placeholder="https://facebook.com/...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">TikTok (URL completa)</label>
                        <input type="url" name="link_tiktok" class="form-control" value="<?php echo htmlspecialchars($pub['link_tiktok'] ?? ''); ?>" placeholder="https://tiktok.com/...">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Sitio web (URL)</label>
                        <input type="url" name="link_web" class="form-control" value="<?php echo htmlspecialchars($pub['link_web'] ?? ''); ?>" placeholder="https://...">
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Guardar</button>
            <a href="admin.php" class="btn btn-secondary">Volver al panel</a>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
