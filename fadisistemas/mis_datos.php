<?php
/**
 * Autogestión: datos de contacto y foto (personas vinculadas) o cuenta del usuario del sistema.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/persona_foto_optimizar.php';

requireAuth();

$db = Database::getInstance();
mis_datos_ensure_usuario_extra_columns($db);
$mensaje = '';
$tipo_mensaje = '';

/**
 * Añade columnas opcionales en usuarios para autogestión (nombre, apellido, DNI, teléfono, foto).
 */
function mis_datos_ensure_usuario_extra_columns(Database $db): void
{
    static $hecho = false;
    if ($hecho) {
        return;
    }
    $hecho = true;
    if (!defined('DB_NAME') || DB_NAME === '') {
        return;
    }
    $sch = $db->escape(DB_NAME);
    $have = [];
    $q = $db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '$sch' AND TABLE_NAME = 'usuarios'");
    if ($q) {
        while ($row = $q->fetch_assoc()) {
            $have[$row['COLUMN_NAME']] = true;
        }
    }
    if (empty($have['nombre'])) {
        @$db->query('ALTER TABLE usuarios ADD COLUMN nombre VARCHAR(100) NULL AFTER email');
        $have['nombre'] = true;
    }
    if (empty($have['apellido'])) {
        @$db->query('ALTER TABLE usuarios ADD COLUMN apellido VARCHAR(100) NULL AFTER nombre');
        $have['apellido'] = true;
    }
    if (empty($have['dni'])) {
        @$db->query('ALTER TABLE usuarios ADD COLUMN dni VARCHAR(20) NULL AFTER apellido');
        $have['dni'] = true;
    }
    if (empty($have['telefono'])) {
        @$db->query('ALTER TABLE usuarios ADD COLUMN telefono VARCHAR(50) NULL AFTER dni');
        $have['telefono'] = true;
    }
    if (empty($have['foto'])) {
        @$db->query('ALTER TABLE usuarios ADD COLUMN foto VARCHAR(255) NULL AFTER telefono');
    }
}

$persona_id = getPersonaIdSesionActual();
$es_externo = esDelegado() || esArbitro();
$es_usuario_sistema = !$es_externo;

$persona = null;
$tabla_personas = false;
$rtp = $db->query("SHOW TABLES LIKE 'personas'");
if ($rtp && $rtp->num_rows > 0) {
    $tabla_personas = true;
}
if ($persona_id && $tabla_personas) {
    $r = $db->query('SELECT * FROM personas WHERE id = ' . (int) $persona_id . ' LIMIT 1');
    if ($r && $r->num_rows > 0) {
        $persona = $r->fetch_assoc();
    }
}

$usuario_row = null;
if ($es_usuario_sistema && isset($_SESSION['usuario_id'])) {
    $uid = (int) $_SESSION['usuario_id'];
    $ru = $db->query("SELECT * FROM usuarios WHERE id = $uid AND activo = 1 LIMIT 1");
    if ($ru && $ru->num_rows > 0) {
        $usuario_row = $ru->fetch_assoc();
    }
}

/**
 * Guarda foto en personas o usuarios. $opts: table, upload_subdir, file_field, post_base64, post_eliminar.
 * Retorna null si OK, o texto de error.
 */
function mis_datos_aplicar_foto(Database $db, int $entity_id, array $post, array $files, array $opts = []): ?string
{
    $table = $opts['table'] ?? 'personas';
    $subdir = $opts['upload_subdir'] ?? 'personas';
    $fileField = $opts['file_field'] ?? 'foto';
    $postB64 = $opts['post_base64'] ?? 'foto_base64';
    $postDel = $opts['post_eliminar'] ?? 'eliminar_foto';
    if (!in_array($table, ['personas', 'usuarios'], true) || !in_array($subdir, ['personas', 'usuarios'], true)) {
        return 'Configuración de imagen no válida.';
    }
    $root = __DIR__;
    $foto_guardada = null;
    $b64 = $post[$postB64] ?? '';
    if (!empty($b64) && preg_match('/^data:image\/(\w+);base64,/', $b64)) {
        $dat = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $b64));
        if ($dat !== false && strlen($dat) > 0) {
            $foto_guardada = $dat;
        }
    } elseif (!empty($files[$fileField]['tmp_name']) && is_uploaded_file($files[$fileField]['tmp_name'])) {
        $foto_guardada = file_get_contents($files[$fileField]['tmp_name']);
    }
    $eliminar_foto = !empty($post[$postDel]);
    if ($eliminar_foto && $entity_id > 0) {
        $r_foto = $db->query('SELECT foto FROM `' . $table . '` WHERE id = ' . (int) $entity_id . ' LIMIT 1');
        if ($r_foto && $r_foto->num_rows > 0) {
            $foto_old = $r_foto->fetch_assoc()['foto'] ?? '';
            if ($foto_old !== '' && is_file($root . '/' . $foto_old)) {
                @unlink($root . '/' . $foto_old);
            }
        }
        $db->query('UPDATE `' . $table . '` SET foto = NULL WHERE id = ' . (int) $entity_id);

        return null;
    }
    if ($foto_guardada !== null && $table === 'personas') {
        return persona_foto_guardar_optimizada($db, $entity_id, $foto_guardada);
    }
    if ($foto_guardada !== null && $table === 'usuarios' && function_exists('imagecreatefromstring')) {
        $dir = $root . '/uploads/' . $subdir;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $img = @imagecreatefromstring($foto_guardada);
        if (!$img) {
            return 'No se pudo procesar la imagen.';
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $max = 300;
        if ($w > $max || $h > $max) {
            $rw = $w > $h ? $max : (int) ($w * $max / $h);
            $rh = $h > $w ? $max : (int) ($h * $max / $w);
            $thumb = imagecreatetruecolor($rw, $rh);
            if ($thumb) {
                $blanco = imagecolorallocate($thumb, 255, 255, 255);
                imagefilledrectangle($thumb, 0, 0, $rw, $rh, $blanco);
                if (imagecopyresampled($thumb, $img, 0, 0, 0, 0, $rw, $rh, $w, $h)) {
                    imagedestroy($img);
                    $img = $thumb;
                } else {
                    imagedestroy($thumb);
                }
            }
        }
        $ruta = 'uploads/' . $subdir . '/' . $entity_id . '.jpg';
        $path = $root . '/' . $ruta;
        $ok = false;
        $calidad = 82;
        if (function_exists('imagewebp')) {
            $ruta = 'uploads/' . $subdir . '/' . $entity_id . '.webp';
            $path = $root . '/' . $ruta;
            $ok = imagewebp($img, $path, $calidad);
        }
        if (!$ok) {
            $ruta = 'uploads/' . $subdir . '/' . $entity_id . '.jpg';
            $path = $root . '/' . $ruta;
            $ok = imagejpeg($img, $path, $calidad);
        }
        if ($ok) {
            $r_old = $db->query('SELECT foto FROM `' . $table . '` WHERE id = ' . (int) $entity_id . ' LIMIT 1');
            if ($r_old && $r_old->num_rows > 0) {
                $foto_old = $r_old->fetch_assoc()['foto'] ?? '';
                if ($foto_old !== '' && $foto_old !== $ruta && is_file($root . '/' . $foto_old)) {
                    @unlink($root . '/' . $foto_old);
                }
            }
            $stmt_foto = $db->prepare('UPDATE `' . $table . '` SET foto = ? WHERE id = ?');
            $stmt_foto->bind_param('si', $ruta, $entity_id);
            $stmt_foto->execute();
        }
        if (is_resource($img)) {
            imagedestroy($img);
        } elseif (class_exists('GdImage') && $img instanceof GdImage) {
            imagedestroy($img);
        }
    }

    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mis_datos_persona'])) {
    if (!$persona_id || !$persona) {
        $mensaje = 'No hay persona vinculada a tu sesión.';
        $tipo_mensaje = 'danger';
    } else {
        $nombre_p = mb_substr(trim((string) ($_POST['nombre'] ?? '')), 0, 100);
        $apellido_p = mb_substr(trim((string) ($_POST['apellido'] ?? '')), 0, 100);
        $dni_p = mb_substr(trim((string) ($_POST['dni'] ?? '')), 0, 20);
        if ($nombre_p === '' || $apellido_p === '') {
            $mensaje = 'Nombre y apellido son obligatorios.';
            $tipo_mensaje = 'danger';
        } else {
        $fecha_nac = !empty($_POST['fecha_nacimiento']) ? $_POST['fecha_nacimiento'] : null;
        $email = trim((string) ($_POST['email'] ?? ''));
        $telefono = trim((string) ($_POST['telefono'] ?? ''));
        $direccion = trim((string) ($_POST['direccion'] ?? ''));
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));
        $stmt = $db->prepare('UPDATE personas SET nombre=?, apellido=?, dni=?, fecha_nacimiento=?, email=?, telefono=?, direccion=?, observaciones=? WHERE id=?');
        $stmt->bind_param('ssssssssi', $nombre_p, $apellido_p, $dni_p, $fecha_nac, $email, $telefono, $direccion, $observaciones, $persona_id);
        if (!$stmt->execute()) {
            $mensaje = 'No se pudieron guardar los datos.';
            $tipo_mensaje = 'danger';
        } else {
            auditLog('modificacion', 'personas', 'Mis datos (autogestión)', 'persona_id=' . $persona_id);
            $err_foto = mis_datos_aplicar_foto($db, $persona_id, $_POST, $_FILES, []);
            if ($err_foto !== null) {
                $mensaje = 'Datos guardados. ' . $err_foto;
                $tipo_mensaje = 'warning';
            } else {
                $mensaje = 'Datos actualizados correctamente.';
                $tipo_mensaje = 'success';
            }
            $r = $db->query('SELECT * FROM personas WHERE id = ' . (int) $persona_id . ' LIMIT 1');
            if ($r && $r->num_rows > 0) {
                $persona = $r->fetch_assoc();
            }
            if (esDelegado()) {
                $_SESSION['delegado_nombre'] = trim($apellido_p . ' ' . $nombre_p);
            }
            if (esArbitro()) {
                $_SESSION['arbitro_nombre'] = trim($apellido_p . ' ' . $nombre_p);
            }
        }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mis_datos_cuenta']) && $es_usuario_sistema && $usuario_row) {
    $uid = (int) $usuario_row['id'];
    $nombre_completo = mb_substr(trim((string) ($_POST['nombre_completo_cuenta'] ?? '')), 0, 150);
    $email = trim((string) ($_POST['email_cuenta'] ?? ''));
    $nombre_u = mb_substr(trim((string) ($_POST['nombre_cuenta'] ?? '')), 0, 100);
    $apellido_u = mb_substr(trim((string) ($_POST['apellido_cuenta'] ?? '')), 0, 100);
    $dni_u = mb_substr(trim((string) ($_POST['dni_cuenta'] ?? '')), 0, 20);
    $telefono_u = mb_substr(trim((string) ($_POST['telefono_cuenta'] ?? '')), 0, 50);
    if ($nombre_completo === '') {
        $mensaje = 'El nombre para mostrar en el sistema es obligatorio.';
        $tipo_mensaje = 'danger';
    } else {
        $stmt = $db->prepare('UPDATE usuarios SET nombre_completo=?, email=?, nombre=?, apellido=?, dni=?, telefono=? WHERE id=?');
        $stmt->bind_param('ssssssi', $nombre_completo, $email, $nombre_u, $apellido_u, $dni_u, $telefono_u, $uid);
        if ($stmt->execute()) {
            auditLog('modificacion', 'usuarios', $usuario_row['usuario'] ?? '', 'Datos de cuenta actualizados (Mis datos)');
            $_SESSION['usuario_nombre'] = $nombre_completo;
            $err_foto_u = mis_datos_aplicar_foto($db, $uid, $_POST, $_FILES, [
                'table' => 'usuarios',
                'upload_subdir' => 'usuarios',
                'file_field' => 'foto_usuario',
                'post_base64' => 'foto_base64_usuario',
                'post_eliminar' => 'eliminar_foto_usuario',
            ]);
            if ($err_foto_u !== null) {
                $mensaje = 'Datos guardados. ' . $err_foto_u;
                $tipo_mensaje = 'warning';
            } else {
                $mensaje = 'Cuenta actualizada correctamente.';
                $tipo_mensaje = 'success';
            }
            $ru = $db->query("SELECT * FROM usuarios WHERE id = $uid LIMIT 1");
            if ($ru && $ru->num_rows > 0) {
                $usuario_row = $ru->fetch_assoc();
            }
        } else {
            $mensaje = 'No se pudieron guardar los datos.';
            $tipo_mensaje = 'danger';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mis_datos_password']) && $es_usuario_sistema && $usuario_row) {
    $actual = (string) ($_POST['password_actual'] ?? '');
    $nuevo = (string) ($_POST['password_nuevo'] ?? '');
    $nuevo2 = (string) ($_POST['password_nuevo2'] ?? '');
    $uid = (int) $usuario_row['id'];
    $r = $db->query("SELECT password FROM usuarios WHERE id = $uid LIMIT 1");
    $hash_db = '';
    if ($r && $r->num_rows > 0) {
        $hash_db = (string) ($r->fetch_assoc()['password'] ?? '');
    }
    if ($actual === '' || $nuevo === '') {
        $mensaje = 'Completá la contraseña actual y la nueva.';
        $tipo_mensaje = 'danger';
    } elseif (!password_verify($actual, $hash_db)) {
        $mensaje = 'La contraseña actual no es correcta.';
        $tipo_mensaje = 'danger';
    } elseif ($nuevo !== $nuevo2) {
        $mensaje = 'La nueva contraseña y la repetición no coinciden.';
        $tipo_mensaje = 'danger';
    } elseif (strlen($nuevo) < 6) {
        $mensaje = 'La nueva contraseña debe tener al menos 6 caracteres.';
        $tipo_mensaje = 'danger';
    } else {
        $nh = password_hash($nuevo, PASSWORD_DEFAULT);
        $st = $db->prepare('UPDATE usuarios SET password = ? WHERE id = ?');
        $st->bind_param('si', $nh, $uid);
        if ($st->execute()) {
            auditLog('modificacion', 'usuarios', $usuario_row['usuario'] ?? '', 'Contraseña cambiada (Mis datos)');
            $mensaje = 'Contraseña actualizada.';
            $tipo_mensaje = 'success';
        } else {
            $mensaje = 'No se pudo guardar la nueva contraseña.';
            $tipo_mensaje = 'danger';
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
    <title>Mis datos - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-5">
    <h1 class="h3 mb-3">Mis datos</h1>
    <p class="text-muted">Actualizá tu información de contacto y foto. Como usuario del sistema podés también cambiar el nombre que se muestra en el panel y los datos opcionales de tu cuenta.</p>

    <?php if ($mensaje !== ''): ?>
    <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <?php if ($persona && $tabla_personas): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header">Datos personales</div>
        <div class="card-body">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="mis_datos_persona" value="1">
                <input type="hidden" name="foto_base64" id="foto_base64" value="">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="nombre">Nombre</label>
                        <input type="text" name="nombre" id="nombre" class="form-control" maxlength="100" required
                            value="<?php echo htmlspecialchars($persona['nombre'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="apellido">Apellido</label>
                        <input type="text" name="apellido" id="apellido" class="form-control" maxlength="100" required
                            value="<?php echo htmlspecialchars($persona['apellido'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="dni">DNI</label>
                        <input type="text" name="dni" id="dni" class="form-control" maxlength="20"
                            value="<?php echo htmlspecialchars($persona['dni'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="fecha_nacimiento">Fecha de nacimiento</label>
                        <input type="date" name="fecha_nacimiento" id="fecha_nacimiento" class="form-control"
                            value="<?php echo !empty($persona['fecha_nacimiento']) ? htmlspecialchars($persona['fecha_nacimiento']) : ''; ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" name="email" id="email" class="form-control" value="<?php echo htmlspecialchars($persona['email'] ?? ''); ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="telefono">Teléfono</label>
                        <input type="text" name="telefono" id="telefono" class="form-control" value="<?php echo htmlspecialchars($persona['telefono'] ?? ''); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="direccion">Dirección</label>
                        <input type="text" name="direccion" id="direccion" class="form-control" value="<?php echo htmlspecialchars($persona['direccion'] ?? ''); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="observaciones">Observaciones</label>
                        <textarea name="observaciones" id="observaciones" class="form-control" rows="2"><?php echo htmlspecialchars($persona['observaciones'] ?? ''); ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Foto</label>
                        <div class="d-flex align-items-start gap-2 flex-wrap mb-2">
                            <div id="foto-preview-container">
                                <?php if (!empty($persona['foto']) && is_file(__DIR__ . '/' . $persona['foto'])): ?>
                                <img id="foto-preview" src="<?php echo htmlspecialchars($persona['foto']); ?>" alt="Foto" class="rounded border" style="width:96px;height:96px;object-fit:cover">
                                <?php else: ?>
                                <img id="foto-preview" src="" alt="" class="rounded border d-none" style="width:96px;height:96px;object-fit:cover">
                                <?php endif; ?>
                            </div>
                            <div>
                                <input type="file" name="foto" id="input-foto" class="form-control form-control-sm" accept="image/*" style="max-width:260px">
                                <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="btn-tomar-foto">Tomar foto (cámara)</button>
                            </div>
                        </div>
                        <?php if (!empty($persona['foto']) && is_file(__DIR__ . '/' . $persona['foto'])): ?>
                        <div class="form-check">
                            <input type="checkbox" name="eliminar_foto" value="1" class="form-check-input" id="eliminar-foto">
                            <label class="form-check-label text-danger" for="eliminar-foto">Quitar foto actual</label>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal fade" id="modalCamara" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Tomar foto</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                            </div>
                            <div class="modal-body text-center">
                                <video id="video-camara" autoplay playsinline style="max-width:100%;max-height:320px;background:#000;"></video>
                                <div id="error-camara" class="alert alert-warning mt-2 d-none"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="button" class="btn btn-primary" id="btn-capturar">Capturar</button>
                            </div>
                        </div>
                    </div>
                </div>
                <canvas id="canvas-captura" class="d-none"></canvas>
                <button type="submit" class="btn btn-primary mt-3">Guardar datos personales</button>
            </form>
        </div>
    </div>
    <?php elseif ($es_externo): ?>
    <div class="alert alert-warning">No se encontró tu ficha de persona. Contactá al administrador.</div>
    <?php endif; ?>

    <?php if ($es_externo && $persona): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header">Clave de ingreso (PIN)</div>
        <div class="card-body">
            <p class="mb-2">El ingreso con DNI y PIN se gestiona en la página dedicada.</p>
            <a href="cambiar_pin_acceso.php" class="btn btn-outline-primary">Cambiar PIN de acceso</a>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($es_usuario_sistema && $usuario_row): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header">Cuenta del sistema</div>
        <div class="card-body">
            <p class="small text-muted mb-3">Nombre de inicio de sesión: <strong><?php echo htmlspecialchars($usuario_row['usuario']); ?></strong> (solo el administrador puede cambiarlo desde Usuarios).</p>
            <form method="post" enctype="multipart/form-data" class="row g-3 mb-0">
                <input type="hidden" name="mis_datos_cuenta" value="1">
                <input type="hidden" name="foto_base64_usuario" id="foto_base64_usuario" value="">
                <div class="col-md-6">
                    <label class="form-label" for="nombre_completo_cuenta">Nombre para mostrar en el sistema</label>
                    <input type="text" name="nombre_completo_cuenta" id="nombre_completo_cuenta" class="form-control" maxlength="150" required
                        value="<?php echo htmlspecialchars($usuario_row['nombre_completo'] ?? ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="email_cuenta">Email</label>
                    <input type="email" name="email_cuenta" id="email_cuenta" class="form-control" value="<?php echo htmlspecialchars($usuario_row['email'] ?? ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="nombre_cuenta">Nombre</label>
                    <input type="text" name="nombre_cuenta" id="nombre_cuenta" class="form-control" maxlength="100"
                        value="<?php echo htmlspecialchars($usuario_row['nombre'] ?? ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="apellido_cuenta">Apellido</label>
                    <input type="text" name="apellido_cuenta" id="apellido_cuenta" class="form-control" maxlength="100"
                        value="<?php echo htmlspecialchars($usuario_row['apellido'] ?? ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="dni_cuenta">DNI</label>
                    <input type="text" name="dni_cuenta" id="dni_cuenta" class="form-control" maxlength="20"
                        value="<?php echo htmlspecialchars($usuario_row['dni'] ?? ''); ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="telefono_cuenta">Teléfono</label>
                    <input type="text" name="telefono_cuenta" id="telefono_cuenta" class="form-control" maxlength="50"
                        value="<?php echo htmlspecialchars($usuario_row['telefono'] ?? ''); ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Foto</label>
                    <div class="d-flex align-items-start gap-2 flex-wrap mb-2">
                        <div id="foto-preview-container-usuario">
                            <?php
                            $ufoto = $usuario_row['foto'] ?? '';
                            $ufoto_path = is_string($ufoto) && $ufoto !== '' && is_file(__DIR__ . '/' . $ufoto);
                            ?>
                            <?php if ($ufoto_path): ?>
                            <img id="foto-preview-usuario" src="<?php echo htmlspecialchars($ufoto); ?>" alt="Foto" class="rounded border" style="width:96px;height:96px;object-fit:cover">
                            <?php else: ?>
                            <img id="foto-preview-usuario" src="" alt="" class="rounded border d-none" style="width:96px;height:96px;object-fit:cover">
                            <?php endif; ?>
                        </div>
                        <div>
                            <input type="file" name="foto_usuario" id="input-foto-usuario" class="form-control form-control-sm" accept="image/*" style="max-width:260px">
                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="btn-tomar-foto-usuario">Tomar foto (cámara)</button>
                        </div>
                    </div>
                    <?php if ($ufoto_path): ?>
                    <div class="form-check">
                        <input type="checkbox" name="eliminar_foto_usuario" value="1" class="form-check-input" id="eliminar-foto-usuario">
                        <label class="form-check-label text-danger" for="eliminar-foto-usuario">Quitar foto actual</label>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal fade" id="modalCamaraUsuario" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Tomar foto</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                            </div>
                            <div class="modal-body text-center">
                                <video id="video-camara-usuario" autoplay playsinline style="max-width:100%;max-height:320px;background:#000;"></video>
                                <div id="error-camara-usuario" class="alert alert-warning mt-2 d-none"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="button" class="btn btn-primary" id="btn-capturar-usuario">Capturar</button>
                            </div>
                        </div>
                    </div>
                </div>
                <canvas id="canvas-captura-usuario" class="d-none"></canvas>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Guardar datos de la cuenta</button>
                </div>
            </form>
        </div>
    </div>
    <div class="card shadow-sm mb-4">
        <div class="card-header">Cambiar contraseña</div>
        <div class="card-body">
            <form method="post" class="row g-3">
                <input type="hidden" name="mis_datos_password" value="1">
                <div class="col-md-4">
                    <label class="form-label" for="password_actual">Contraseña actual</label>
                    <input type="password" name="password_actual" id="password_actual" class="form-control" required autocomplete="current-password">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="password_nuevo">Nueva contraseña</label>
                    <input type="password" name="password_nuevo" id="password_nuevo" class="form-control" required autocomplete="new-password" minlength="6">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="password_nuevo2">Repetir nueva</label>
                    <input type="password" name="password_nuevo2" id="password_nuevo2" class="form-control" required autocomplete="new-password" minlength="6">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-warning">Actualizar contraseña</button>
                </div>
            </form>
        </div>
    </div>
    <?php elseif ($es_usuario_sistema && !$usuario_row): ?>
    <div class="alert alert-danger">No se pudo cargar tu usuario de sistema.</div>
    <?php endif; ?>

    <p class="mb-0">
        <a href="admin.php" class="btn btn-secondary">Volver al panel</a>
        <a href="index.php" class="btn btn-outline-secondary" target="_blank" rel="noopener">Ir al inicio público</a>
    </p>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($persona && $tabla_personas): ?>
<script>
(function() {
    var video = document.getElementById('video-camara');
    var canvas = document.getElementById('canvas-captura');
    if (!canvas || !video) return;
    var ctx = canvas.getContext('2d');
    var fotoBase64 = document.getElementById('foto_base64');
    var fotoPreview = document.getElementById('foto-preview');
    var inputFoto = document.getElementById('input-foto');
    var errorCamara = document.getElementById('error-camara');
    var stream = null;
    var modalCamara = document.getElementById('modalCamara');
    var btnTomar = document.getElementById('btn-tomar-foto');
    var btnCapturar = document.getElementById('btn-capturar');
    if (!btnTomar || !modalCamara || !btnCapturar) return;

    function detenerCamara() {
        if (stream) {
            stream.getTracks().forEach(function(t) { t.stop(); });
            stream = null;
        }
    }
    btnTomar.addEventListener('click', function() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            if (errorCamara) { errorCamara.classList.remove('d-none'); errorCamara.textContent = 'Tu navegador no soporta la cámara.'; }
            return;
        }
        if (errorCamara) errorCamara.classList.add('d-none');
        var modal = new bootstrap.Modal(modalCamara);
        modal.show();
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' } })
            .then(function(s) {
                stream = s;
                video.srcObject = s;
            })
            .catch(function() {
                if (errorCamara) {
                    errorCamara.classList.remove('d-none');
                    errorCamara.textContent = 'No se pudo acceder a la cámara.';
                }
            });
    });
    modalCamara.addEventListener('hidden.bs.modal', function() {
        detenerCamara();
        video.srcObject = null;
    });
    btnCapturar.addEventListener('click', function() {
        if (!video.videoWidth) return;
        var w = video.videoWidth, h = video.videoHeight, max = 600;
        if (w > max || h > max) {
            if (w > h) { h = Math.round(h * max / w); w = max; }
            else { w = Math.round(w * max / h); h = max; }
        }
        canvas.width = w;
        canvas.height = h;
        ctx.drawImage(video, 0, 0, w, h);
        var dataUrl = canvas.toDataURL('image/jpeg', 0.85);
        fotoBase64.value = dataUrl;
        if (fotoPreview) {
            fotoPreview.src = dataUrl;
            fotoPreview.classList.remove('d-none');
        }
        if (inputFoto) inputFoto.value = '';
        bootstrap.Modal.getInstance(modalCamara).hide();
    });
    if (inputFoto) {
        inputFoto.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                var r = new FileReader();
                r.onload = function() {
                    if (fotoPreview) { fotoPreview.src = r.result; fotoPreview.classList.remove('d-none'); }
                    fotoBase64.value = '';
                };
                r.readAsDataURL(this.files[0]);
            }
        });
    }
})();
</script>
<?php endif; ?>
<?php if ($es_usuario_sistema && $usuario_row): ?>
<script>
(function() {
    var video = document.getElementById('video-camara-usuario');
    var canvas = document.getElementById('canvas-captura-usuario');
    if (!canvas || !video) return;
    var ctx = canvas.getContext('2d');
    var fotoBu = document.getElementById('foto_base64_usuario');
    var fotoPreview = document.getElementById('foto-preview-usuario');
    var inputFoto = document.getElementById('input-foto-usuario');
    var errorCamara = document.getElementById('error-camara-usuario');
    var stream = null;
    var modalCamara = document.getElementById('modalCamaraUsuario');
    var btnTomar = document.getElementById('btn-tomar-foto-usuario');
    var btnCapturar = document.getElementById('btn-capturar-usuario');
    if (!btnTomar || !modalCamara || !btnCapturar) return;

    function detenerCamara() {
        if (stream) {
            stream.getTracks().forEach(function(t) { t.stop(); });
            stream = null;
        }
    }
    btnTomar.addEventListener('click', function() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            if (errorCamara) { errorCamara.classList.remove('d-none'); errorCamara.textContent = 'Tu navegador no soporta la cámara.'; }
            return;
        }
        if (errorCamara) errorCamara.classList.add('d-none');
        var modal = new bootstrap.Modal(modalCamara);
        modal.show();
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' } })
            .then(function(s) {
                stream = s;
                video.srcObject = s;
            })
            .catch(function() {
                if (errorCamara) {
                    errorCamara.classList.remove('d-none');
                    errorCamara.textContent = 'No se pudo acceder a la cámara.';
                }
            });
    });
    modalCamara.addEventListener('hidden.bs.modal', function() {
        detenerCamara();
        video.srcObject = null;
    });
    btnCapturar.addEventListener('click', function() {
        if (!video.videoWidth) return;
        var w = video.videoWidth, h = video.videoHeight, max = 600;
        if (w > max || h > max) {
            if (w > h) { h = Math.round(h * max / w); w = max; }
            else { w = Math.round(w * max / h); h = max; }
        }
        canvas.width = w;
        canvas.height = h;
        ctx.drawImage(video, 0, 0, w, h);
        var dataUrl = canvas.toDataURL('image/jpeg', 0.85);
        if (fotoBu) fotoBu.value = dataUrl;
        if (fotoPreview) {
            fotoPreview.src = dataUrl;
            fotoPreview.classList.remove('d-none');
        }
        if (inputFoto) inputFoto.value = '';
        bootstrap.Modal.getInstance(modalCamara).hide();
    });
    if (inputFoto) {
        inputFoto.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                var r = new FileReader();
                r.onload = function() {
                    if (fotoPreview) { fotoPreview.src = r.result; fotoPreview.classList.remove('d-none'); }
                    if (fotoBu) fotoBu.value = '';
                };
                r.readAsDataURL(this.files[0]);
            }
        });
    }
})();
</script>
<?php endif; ?>
</body>
</html>
