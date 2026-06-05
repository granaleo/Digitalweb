<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/TorneosHelper.php';

// Requerir autenticación y nivel manager o superior
requireAuth();
if (!esAdmin() && !tienePermiso('clubes')) { header('Location: admin.php?error=sin_permisos'); exit; }

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Torneo predeterminado entre los activos (para el botón a Fichados)
$torneo_activo = null;
$order_btn = 'año DESC, id DESC';
$chk_p = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($chk_p && $chk_p->num_rows > 0) {
    $order_btn = 'principal DESC, ' . $order_btn;
}
$r_torneo = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_btn");
$torneos_activos_btn = [];
if ($r_torneo) {
    while ($row = $r_torneo->fetch_assoc()) {
        $torneos_activos_btn[] = $row;
    }
}
if (!empty($torneos_activos_btn)) {
    $pr = getTorneoPrincipal();
    if ($pr) {
        foreach ($torneos_activos_btn as $t) {
            if ((int)$t['id'] === (int)$pr['id']) {
                $torneo_activo = $t;
                break;
            }
        }
    }
    if (!$torneo_activo) {
        $torneo_activo = $torneos_activos_btn[0];
    }
}

// Carpeta para escudos
define('UPLOAD_ESCUDOS', __DIR__ . '/uploads/escudos/');
define('ESCUDO_MAX_PX', 96);   // Tamaño máximo (se muestran a ~22px; 96px cubre 2x retina)
define('ESCUDO_QUALITY', 85);  // Calidad JPEG/WebP
define('ESCUDO_MAX_KB', 2048); // Rechazar si pesa más de 2MB (evitar memoria)

if (!is_dir(UPLOAD_ESCUDOS)) {
    @mkdir(UPLOAD_ESCUDOS, 0755, true);
}

/**
 * Optimiza y guarda escudo: redimensiona a max ESCUDO_MAX_PX, comprime.
 * Devuelve ruta relativa o null si falla.
 */
function guardarEscudoOptimizado($tmp_path, $club_id) {
    $fsize = @filesize($tmp_path);
    if ($fsize && $fsize > ESCUDO_MAX_KB * 1024) return null;
    if (!function_exists('imagecreatefromstring')) return null;

    $dat = @file_get_contents($tmp_path);
    if (!$dat) return null;
    $img = @imagecreatefromstring($dat);
    if (!$img) return null;

    $w = imagesx($img);
    $h = imagesy($img);
    if ($w < 1 || $h < 1) { imagedestroy($img); return null; }

    $max = ESCUDO_MAX_PX;
    if ($w <= $max && $h <= $max) {
        $rw = $w; $rh = $h;
    } else {
        $rw = $w > $h ? $max : (int)round($w * $max / $h);
        $rh = $h > $w ? $max : (int)round($h * $max / $w);
    }

    $thumb = imagecreatetruecolor($rw, $rh);
    if (!$thumb) { imagedestroy($img); return null; }

    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    $trans = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
    imagefill($thumb, 0, 0, $trans);

    if (!imagecopyresampled($thumb, $img, 0, 0, 0, 0, $rw, $rh, $w, $h)) {
        imagedestroy($img); imagedestroy($thumb); return null;
    }
    imagedestroy($img);

    $nombre = 'escudo_' . ($club_id ?: time()) . '_' . uniqid();
    $path_webp = UPLOAD_ESCUDOS . $nombre . '.webp';
    $ruta_rel = 'uploads/escudos/' . $nombre . '.webp';

    $ok = false;
    if (function_exists('imagewebp')) {
        $ok = imagewebp($thumb, $path_webp, ESCUDO_QUALITY);
    }
    if (!$ok) {
        $path_jpg = UPLOAD_ESCUDOS . $nombre . '.jpg';
        $ruta_rel = 'uploads/escudos/' . $nombre . '.jpg';
        $ok = imagejpeg($thumb, $path_jpg, ESCUDO_QUALITY);
    }
    imagedestroy($thumb);
    return $ok ? $ruta_rel : null;
}

$accion = $_GET['accion'] ?? '';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Procesar guardado (alta o edición)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_club'])) {
    $nombre = trim($_POST['nombre'] ?? '');
    $direccion = trim($_POST['direccion'] ?? '');
    $direccion_sede_juego = trim($_POST['direccion_sede_juego'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $telefono_secundario = trim($_POST['telefono_secundario'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $sitio_web = trim($_POST['sitio_web'] ?? '');
    $facebook = trim($_POST['facebook'] ?? '');
    $instagram = trim($_POST['instagram'] ?? '');
    $twitter = trim($_POST['twitter'] ?? '');
    $youtube = trim($_POST['youtube'] ?? '');
    $contacto_principal = trim($_POST['contacto_principal'] ?? '');
    $año_fundacion = $_POST['año_fundacion'] !== '' ? (int)$_POST['año_fundacion'] : null;
    $observaciones = trim($_POST['observaciones'] ?? '');
    $activo = isset($_POST['activo']) ? 1 : 0;
    $club_id = isset($_POST['club_id']) ? (int)$_POST['club_id'] : 0;

    if ($nombre === '') {
        $mensaje = 'El nombre del club es obligatorio.';
        $tipo_mensaje = 'danger';
    } else {
        // Subir y optimizar escudo (redimensiona, comprime WebP/JPEG)
        $escudo_path = null;
        if (!empty($_FILES['escudo']['name']) && $_FILES['escudo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['escudo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                $tmp = $_FILES['escudo']['tmp_name'];
                $opt = guardarEscudoOptimizado($tmp, $club_id);
                if ($opt) {
                    $escudo_path = $opt;
                } else {
                    // Fallback: guardar original si la optimización falla (p. ej. archivo muy grande)
                    $nombre_archivo = 'escudo_' . ($club_id ?: time()) . '_' . uniqid() . '.' . $ext;
                    if (move_uploaded_file($tmp, UPLOAD_ESCUDOS . $nombre_archivo)) {
                        $escudo_path = 'uploads/escudos/' . $nombre_archivo;
                    }
                }
            }
        }

        try {
            $cols = $db->query("SHOW COLUMNS FROM clubes LIKE 'direccion'");
            $tiene_campos = $cols && $cols->num_rows > 0;
            if (!$tiene_campos) {
                if ($club_id > 0) {
                    $stmt = $db->prepare("UPDATE clubes SET nombre=?, activo=? WHERE id=?");
                    $stmt->bind_param("sii", $nombre, $activo, $club_id);
                    $stmt->execute();
                } else {
                    $stmt = $db->prepare("INSERT INTO clubes (nombre, activo) VALUES (?,?)");
                    $stmt->bind_param("si", $nombre, $activo);
                    $stmt->execute();
                }
                $mensaje = $club_id > 0 ? 'Club actualizado.' : 'Club creado. Ejecute clubes_migracion.sql para agregar más datos.';
                $tipo_mensaje = 'success';
                auditLog($club_id > 0 ? 'modificacion' : 'alta', 'clubes', $nombre, null);
            } else {
                $eliminar_escudo = isset($_POST['eliminar_escudo']) && $_POST['eliminar_escudo'] == '1';
                if ($club_id > 0) {
                    if ($escudo_path) {
                        $stmt = $db->prepare("UPDATE clubes SET nombre=?, direccion=?, direccion_sede_juego=?, escudo=?, telefono=?, telefono_secundario=?, email=?, sitio_web=?, facebook=?, instagram=?, twitter=?, youtube=?, contacto_principal=?, año_fundacion=?, observaciones=?, activo=? WHERE id=?");
                        $stmt->bind_param("sssssssssssssiiii", $nombre, $direccion, $direccion_sede_juego, $escudo_path, $telefono, $telefono_secundario, $email, $sitio_web, $facebook, $instagram, $twitter, $youtube, $contacto_principal, $año_fundacion, $observaciones, $activo, $club_id);
                    } elseif ($eliminar_escudo) {
                        $escudo_null = null;
                        $stmt = $db->prepare("UPDATE clubes SET nombre=?, direccion=?, direccion_sede_juego=?, escudo=?, telefono=?, telefono_secundario=?, email=?, sitio_web=?, facebook=?, instagram=?, twitter=?, youtube=?, contacto_principal=?, año_fundacion=?, observaciones=?, activo=? WHERE id=?");
                        $stmt->bind_param("sssssssssssssiiii", $nombre, $direccion, $direccion_sede_juego, $escudo_null, $telefono, $telefono_secundario, $email, $sitio_web, $facebook, $instagram, $twitter, $youtube, $contacto_principal, $año_fundacion, $observaciones, $activo, $club_id);
                    } else {
                        $stmt = $db->prepare("UPDATE clubes SET nombre=?, direccion=?, direccion_sede_juego=?, telefono=?, telefono_secundario=?, email=?, sitio_web=?, facebook=?, instagram=?, twitter=?, youtube=?, contacto_principal=?, año_fundacion=?, observaciones=?, activo=? WHERE id=?");
                        $stmt->bind_param("sssssssssssssiii", $nombre, $direccion, $direccion_sede_juego, $telefono, $telefono_secundario, $email, $sitio_web, $facebook, $instagram, $twitter, $youtube, $contacto_principal, $año_fundacion, $observaciones, $activo, $club_id);
                    }
                    $stmt->execute();
                    $mensaje = 'Club actualizado correctamente.';
                    $tipo_mensaje = 'success';
                    auditLog('modificacion', 'clubes', $nombre, null);
                } else {
                    $escudo_val = $escudo_path ?? null;
                    $stmt = $db->prepare("INSERT INTO clubes (nombre, direccion, direccion_sede_juego, escudo, telefono, telefono_secundario, email, sitio_web, facebook, instagram, twitter, youtube, contacto_principal, año_fundacion, observaciones, activo) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                    $stmt->bind_param("sssssssssssssisi", $nombre, $direccion, $direccion_sede_juego, $escudo_val, $telefono, $telefono_secundario, $email, $sitio_web, $facebook, $instagram, $twitter, $youtube, $contacto_principal, $año_fundacion, $observaciones, $activo);
                    $stmt->execute();
                    $mensaje = 'Club creado correctamente.';
                    $tipo_mensaje = 'success';
                    auditLog('alta', 'clubes', $nombre, null);
                }
            }
        } catch (Exception $e) {
            $mensaje = 'Error al guardar: ' . $e->getMessage();
            $tipo_mensaje = 'danger';
        }
    }
}

// Eliminar club (solo si no está usado en equipos_torneo)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_club'])) {
    $club_id = (int)($_POST['club_id'] ?? 0);
    if ($club_id > 0) {
        $uso = $db->query("SELECT 1 FROM equipos_torneo WHERE club_id = $club_id LIMIT 1");
        if ($uso && $uso->num_rows > 0) {
            $mensaje = 'No se puede eliminar el club porque está asignado a equipos en torneos.';
            $tipo_mensaje = 'danger';
        } else {
            $nom = $db->query("SELECT nombre FROM clubes WHERE id = $club_id");
            $nom_club = $nom && $nom->num_rows > 0 ? $nom->fetch_assoc()['nombre'] : "ID $club_id";
            $db->query("DELETE FROM clubes WHERE id = $club_id");
            $mensaje = 'Club eliminado.';
            $tipo_mensaje = 'success';
            auditLog('baja', 'clubes', $nom_club, null);
        }
    }
}

// Obtener club para edición
$club = null;
if ($id > 0) {
    $r = $db->query("SELECT * FROM clubes WHERE id = $id");
    if ($r && $r->num_rows > 0) {
        $club = $r->fetch_assoc();
    }
}

// Listado de clubes
$clubes = [];
$r = $db->query("SELECT * FROM clubes ORDER BY nombre");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $clubes[] = $row;
    }
}

// Detectar si la tabla tiene columnas nuevas (por si no se ejecutó la migración)
$tiene_campos_completos = false;
$check_col = $db->query("SHOW COLUMNS FROM clubes LIKE 'direccion'");
if ($check_col && $check_col->num_rows > 0) {
    $tiene_campos_completos = true;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Clubes - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
            <h1 class="mb-0">Clubes</h1>
            <?php if ($torneo_activo): ?>
                <a href="clubes_fichados.php?torneo_id=<?php echo (int)$torneo_activo['id']; ?>" class="btn btn-outline-primary">Fichados<?php echo count($torneos_activos_btn) > 1 ? ' (elegir torneo)' : ''; ?> — <?php echo htmlspecialchars($torneo_activo['nombre']); ?></a>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
                <a href="optimizar_escudos.php" class="btn btn-outline-secondary">Optimizar escudos</a>
            <?php endif; ?>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!$tiene_campos_completos && !empty($clubes)): ?>
            <div class="alert alert-warning">
                <strong>Migración pendiente.</strong> Para ver y editar todos los datos del club (dirección, teléfono, escudo, redes, etc.) ejecute el archivo <code>clubes_migracion.sql</code> en su base de datos.
            </div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-5">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><?php echo $club ? 'Editar club' : 'Nuevo club'; ?></h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="guardar_club" value="1">
                            <?php if ($club): ?>
                                <input type="hidden" name="club_id" value="<?php echo $club['id']; ?>">
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="nombre" class="form-label">Nombre del club *</label>
                                <input type="text" class="form-control" id="nombre" name="nombre" value="<?php echo $club ? htmlspecialchars($club['nombre']) : ''; ?>" required>
                            </div>

                            <?php if ($tiene_campos_completos): ?>
                            <div class="mb-3">
                                <label for="direccion" class="form-label">Dirección (sede)</label>
                                <input type="text" class="form-control" id="direccion" name="direccion" value="<?php echo $club ? htmlspecialchars($club['direccion'] ?? '') : ''; ?>" placeholder="Calle, número, localidad">
                            </div>
                            <div class="mb-3">
                                <label for="direccion_sede_juego" class="form-label">Dirección donde juega</label>
                                <input type="text" class="form-control" id="direccion_sede_juego" name="direccion_sede_juego" value="<?php echo $club ? htmlspecialchars($club['direccion_sede_juego'] ?? '') : ''; ?>" placeholder="Cancha o predio">
                            </div>
                            <div class="mb-3">
                                <label for="escudo" class="form-label">Escudo</label>
                                <?php if (!empty($club['escudo'])): ?>
                                    <div class="mb-2 d-flex align-items-center gap-3">
                                        <img src="<?php echo htmlspecialchars($club['escudo']); ?>" alt="Escudo" style="max-height: 80px; max-width: 80px; object-fit: contain;">
                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input" id="eliminar_escudo" name="eliminar_escudo" value="1">
                                            <label class="form-check-label text-danger" for="eliminar_escudo">Eliminar escudo</label>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <input type="file" class="form-control" id="escudo" name="escudo" accept="image/jpeg,image/png,image/gif,image/webp">
                                <small class="text-muted">JPG, PNG, GIF o WebP. Se optimiza automáticamente a 96px y comprime para carga rápida. Máx. 2MB.</small>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="telefono" class="form-label">Teléfono</label>
                                    <input type="text" class="form-control" id="telefono" name="telefono" value="<?php echo $club ? htmlspecialchars($club['telefono'] ?? '') : ''; ?>">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="telefono_secundario" class="form-label">Teléfono secundario</label>
                                    <input type="text" class="form-control" id="telefono_secundario" name="telefono_secundario" value="<?php echo $club ? htmlspecialchars($club['telefono_secundario'] ?? '') : ''; ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="email" class="form-label">Correo electrónico</label>
                                <input type="email" class="form-control" id="email" name="email" value="<?php echo $club ? htmlspecialchars($club['email'] ?? '') : ''; ?>">
                            </div>
                            <div class="mb-3">
                                <label for="sitio_web" class="form-label">Sitio web</label>
                                <input type="url" class="form-control" id="sitio_web" name="sitio_web" value="<?php echo $club ? htmlspecialchars($club['sitio_web'] ?? '') : ''; ?>" placeholder="https://...">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Redes sociales</label>
                                <div class="row g-2">
                                    <div class="col-12">
                                        <input type="text" class="form-control" name="facebook" placeholder="Facebook (URL o usuario)" value="<?php echo $club ? htmlspecialchars($club['facebook'] ?? '') : ''; ?>">
                                    </div>
                                    <div class="col-12">
                                        <input type="text" class="form-control" name="instagram" placeholder="Instagram (URL o usuario)" value="<?php echo $club ? htmlspecialchars($club['instagram'] ?? '') : ''; ?>">
                                    </div>
                                    <div class="col-12">
                                        <input type="text" class="form-control" name="twitter" placeholder="Twitter / X (URL o usuario)" value="<?php echo $club ? htmlspecialchars($club['twitter'] ?? '') : ''; ?>">
                                    </div>
                                    <div class="col-12">
                                        <input type="text" class="form-control" name="youtube" placeholder="YouTube (URL o canal)" value="<?php echo $club ? htmlspecialchars($club['youtube'] ?? '') : ''; ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="contacto_principal" class="form-label">Contacto principal</label>
                                <input type="text" class="form-control" id="contacto_principal" name="contacto_principal" value="<?php echo $club ? htmlspecialchars($club['contacto_principal'] ?? '') : ''; ?>" placeholder="Nombre del responsable">
                            </div>
                            <div class="mb-3">
                                <label for="año_fundacion" class="form-label">Año de fundación</label>
                                <input type="number" class="form-control" id="año_fundacion" name="año_fundacion" value="<?php echo $club && !empty($club['año_fundacion']) ? (int)$club['año_fundacion'] : ''; ?>" min="1800" max="2100" placeholder="Ej. 1990">
                            </div>
                            <div class="mb-3">
                                <label for="observaciones" class="form-label">Observaciones</label>
                                <textarea class="form-control" id="observaciones" name="observaciones" rows="2"><?php echo $club ? htmlspecialchars($club['observaciones'] ?? '') : ''; ?></textarea>
                            </div>
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="activo" name="activo" value="1" <?php echo (!$club || !empty($club['activo'])) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="activo">Club activo</label>
                            </div>
                            <?php endif; ?>

                            <button type="submit" class="btn btn-primary"><?php echo $club ? 'Guardar cambios' : 'Crear club'; ?></button>
                            <?php if ($club): ?>
                                <a href="clubes.php" class="btn btn-secondary">Cancelar</a>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Listado de clubes</h5>
                        <span class="badge bg-secondary"><?php echo count($clubes); ?> clubes</span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <?php if ($tiene_campos_completos): ?>
                                            <th style="width: 50px;"></th>
                                        <?php endif; ?>
                                        <th>Nombre</th>
                                        <?php if ($tiene_campos_completos): ?>
                                            <th>Teléfono</th>
                                            <th>Email</th>
                                        <?php endif; ?>
                                        <th>Activo</th>
                                        <th style="width: 120px;">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($clubes as $c): ?>
                                        <tr>
                                            <?php if ($tiene_campos_completos && !empty($c['escudo'])): ?>
                                                <td>
                                                    <img src="<?php echo htmlspecialchars($c['escudo']); ?>" alt="" style="height: 32px; width: 32px; object-fit: contain;">
                                                </td>
                                            <?php elseif ($tiene_campos_completos): ?>
                                                <td></td>
                                            <?php endif; ?>
                                            <td><?php echo htmlspecialchars($c['nombre']); ?></td>
                                            <?php if ($tiene_campos_completos): ?>
                                                <td><?php echo htmlspecialchars($c['telefono'] ?? '-'); ?></td>
                                                <td><?php echo htmlspecialchars($c['email'] ?? '-'); ?></td>
                                            <?php endif; ?>
                                            <td>
                                                <?php if (!empty($c['activo'])): ?>
                                                    <span class="badge bg-success">Sí</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">No</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="clubes.php?id=<?php echo $c['id']; ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                                <?php
                                                $en_uso = $db->query("SELECT 1 FROM equipos_torneo WHERE club_id = {$c['id']} LIMIT 1");
                                                if ($en_uso && $en_uso->num_rows === 0):
                                                ?>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este club?');">
                                                        <input type="hidden" name="eliminar_club" value="1">
                                                        <input type="hidden" name="club_id" value="<?php echo $c['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
