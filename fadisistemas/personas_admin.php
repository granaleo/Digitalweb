<?php
/**
 * Manejo de personas - Solo accesible para administrador
 * Alta, baja y edición de personas (datos personales del sistema de fichaje)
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

$labels_funcion = ['jugador' => 'Jugador', 'delegado' => 'Delegado', 'representante' => 'Representante', 'presidente' => 'Presidente', 'secretario' => 'Secretario', 'arbitro' => 'Árbitro'];

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

$tabla_existe = false;
$r = $db->query("SHOW TABLES LIKE 'personas'");
if ($r && $r->num_rows > 0) {
    $tabla_existe = true;
}

if ($tabla_existe) {
    // Guardar persona (alta o edición)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_persona'])) {
        $id = isset($_POST['persona_id']) ? (int)$_POST['persona_id'] : 0;
        $nombre = trim($_POST['nombre'] ?? '');
        $apellido = trim($_POST['apellido'] ?? '');
        $dni = trim($_POST['dni'] ?? '');
        $fecha_nac = !empty($_POST['fecha_nacimiento']) ? $_POST['fecha_nacimiento'] : null;
        $email = trim($_POST['email'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $observaciones = trim($_POST['observaciones'] ?? '');
        if ($nombre === '' || $apellido === '' || $dni === '') {
            $mensaje = 'Nombre, apellido y DNI son obligatorios.';
            $tipo_mensaje = 'danger';
        } else {
            if ($id > 0) {
                $stmt = $db->prepare("UPDATE personas SET nombre=?, apellido=?, dni=?, fecha_nacimiento=?, email=?, telefono=?, direccion=?, observaciones=? WHERE id=?");
                $stmt->bind_param("ssssssssi", $nombre, $apellido, $dni, $fecha_nac, $email, $telefono, $direccion, $observaciones, $id);
            } else {
                $stmt = $db->prepare("INSERT INTO personas (nombre, apellido, dni, fecha_nacimiento, email, telefono, direccion, observaciones) VALUES (?,?,?,?,?,?,?,?)");
                $stmt->bind_param("ssssssss", $nombre, $apellido, $dni, $fecha_nac, $email, $telefono, $direccion, $observaciones);
            }
            if ($stmt->execute()) {
                $persona_id_guardado = ($id > 0) ? $id : $db->getLastInsertId();
                auditLog($id > 0 ? 'modificacion' : 'alta', 'personas', $nombre . ' ' . $apellido . ' (DNI ' . $dni . ')', null);
                // Foto: archivo subido o base64 desde formulario
                $foto_guardada = null;
                if (!empty($_POST['foto_base64']) && preg_match('/^data:image\/(\w+);base64,/', $_POST['foto_base64'], $m)) {
                    $dat = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $_POST['foto_base64']));
                    if ($dat !== false && strlen($dat) > 0) $foto_guardada = $dat;
                } elseif (!empty($_FILES['foto']['tmp_name']) && is_uploaded_file($_FILES['foto']['tmp_name'])) {
                    $foto_guardada = file_get_contents($_FILES['foto']['tmp_name']);
                }
                $eliminar_foto = !empty($_POST['eliminar_foto']);
                if ($eliminar_foto && $persona_id_guardado > 0) {
                    $r_foto = $db->query("SELECT foto FROM personas WHERE id = " . (int)$persona_id_guardado . " LIMIT 1");
                    if ($r_foto && $r_foto->num_rows > 0) {
                        $foto_old = $r_foto->fetch_assoc()['foto'] ?? '';
                        if ($foto_old !== '' && is_file(__DIR__ . '/' . $foto_old)) {
                            @unlink(__DIR__ . '/' . $foto_old);
                        }
                    }
                    $db->query("UPDATE personas SET foto = NULL WHERE id = " . (int)$persona_id_guardado);
                } elseif ($foto_guardada !== null && function_exists('imagecreatefromstring')) {
                    $dir = __DIR__ . '/uploads/personas';
                    if (!is_dir($dir)) @mkdir($dir, 0755, true);
                    $img = @imagecreatefromstring($foto_guardada);
                    if ($img) {
                        $w = imagesx($img); $h = imagesy($img);
                        $max = 320;
                        if ($w > $max || $h > $max) {
                            $rw = $w > $h ? $max : (int)($w * $max / $h);
                            $rh = $h > $w ? $max : (int)($h * $max / $w);
                            $thumb = imagecreatetruecolor($rw, $rh);
                            if ($thumb && imagecopyresampled($thumb, $img, 0, 0, 0, 0, $rw, $rh, $w, $h)) {
                                imagedestroy($img);
                                $img = $thumb;
                            }
                        }
                        $ruta = 'uploads/personas/' . $persona_id_guardado . '.jpg';
                        $path = __DIR__ . '/' . $ruta;
                        $ok = false;
                        $calidad_webp = 75;
                        $calidad_jpeg = 78;
                        if (function_exists('imagewebp')) {
                            $ruta = 'uploads/personas/' . $persona_id_guardado . '.webp';
                            $path = __DIR__ . '/' . $ruta;
                            $ok = imagewebp($img, $path, $calidad_webp);
                        }
                        if (!$ok) {
                            $ruta = 'uploads/personas/' . $persona_id_guardado . '.jpg';
                            $path = __DIR__ . '/' . $ruta;
                            $ok = imagejpeg($img, $path, $calidad_jpeg);
                        }
                        if ($ok) {
                            if ($persona_id_guardado > 0) {
                                $r_old = $db->query("SELECT foto FROM personas WHERE id = " . (int)$persona_id_guardado . " LIMIT 1");
                                if ($r_old && $r_old->num_rows > 0) {
                                    $foto_old = $r_old->fetch_assoc()['foto'] ?? '';
                                    if ($foto_old !== '' && $foto_old !== $ruta && is_file(__DIR__ . '/' . $foto_old)) {
                                        @unlink(__DIR__ . '/' . $foto_old);
                                    }
                                }
                            }
                            $stmt_foto = $db->prepare("UPDATE personas SET foto = ? WHERE id = ?");
                            $stmt_foto->bind_param("si", $ruta, $persona_id_guardado);
                            $stmt_foto->execute();
                        }
                        if (is_resource($img)) imagedestroy($img);
                    }
                }
                $mensaje = $id > 0 ? 'Persona actualizada.' : 'Persona creada.';
                $tipo_mensaje = 'success';
                $qs_guardar = ['solapa' => 'alta', 'msg' => 'ok', 'editar' => $persona_id_guardado];
                if (!empty($_POST['retorno_listado_datos_faltantes'])) {
                    $qs_guardar['retorno'] = 'listado_datos_faltantes';
                }
                header('Location: personas_admin.php?' . http_build_query($qs_guardar));
                exit;
            }
            $mensaje = 'Error al guardar: ' . $stmt->error;
            $tipo_mensaje = 'danger';
        }
    }

    // Desactivar persona (baja lógica) y también sus fichajes en torneos
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['desactivar_persona'])) {
        $id = (int)($_POST['persona_id'] ?? 0);
        if ($id > 0) {
            $r = $db->query("SELECT nombre, apellido, dni FROM personas WHERE id = $id LIMIT 1");
            $nom = "ID $id";
            if ($r && $r->num_rows > 0) { $row = $r->fetch_assoc(); $nom = ($row['apellido'] ?? '') . ' ' . ($row['nombre'] ?? '') . ' (DNI ' . ($row['dni'] ?? '') . ')'; }
            $db->query("UPDATE fichajes_torneo SET activo = 0 WHERE persona_id = $id");
            if ($db->query("UPDATE personas SET activo = 0 WHERE id = $id")) {
                auditLog('baja', 'personas', $nom, 'Persona y sus fichajes desactivados');
                $qs = ['msg' => 'baja'];
                if (!empty($_POST['retorno_solapa']) && $_POST['retorno_solapa'] === 'buscar') {
                    $qs['solapa'] = 'buscar';
                    $bq = isset($_POST['retorno_busqueda']) ? trim((string)$_POST['retorno_busqueda']) : '';
                    if ($bq !== '') {
                        $qs['busqueda'] = $bq;
                    }
                } else {
                    $qs['solapa'] = 'alta';
                }
                header('Location: personas_admin.php?' . http_build_query($qs));
                exit;
            }
        }
    }

    // Reactivar persona
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activar_persona'])) {
        $id = (int)($_POST['persona_id'] ?? 0);
        if ($id > 0) {
            $r = $db->query("SELECT nombre, apellido, dni FROM personas WHERE id = $id LIMIT 1");
            $nom = "ID $id";
            if ($r && $r->num_rows > 0) { $row = $r->fetch_assoc(); $nom = ($row['apellido'] ?? '') . ' ' . ($row['nombre'] ?? ''); }
            if ($db->query("UPDATE personas SET activo = 1 WHERE id = $id")) {
                auditLog('modificacion', 'personas', $nom, 'Persona reactivada');
                $qs = ['msg' => 'reactivar'];
                if (!empty($_POST['retorno_solapa']) && $_POST['retorno_solapa'] === 'buscar') {
                    $qs['solapa'] = 'buscar';
                    $bq = isset($_POST['retorno_busqueda']) ? trim((string)$_POST['retorno_busqueda']) : '';
                    if ($bq !== '') {
                        $qs['busqueda'] = $bq;
                    }
                } else {
                    $qs['solapa'] = 'alta';
                }
                header('Location: personas_admin.php?' . http_build_query($qs));
                exit;
            }
        }
    }

    // Eliminar persona (borrado definitivo): primero se borran sus fichajes, luego la persona
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_persona'])) {
        $id = (int)($_POST['persona_id'] ?? 0);
        if ($id > 0) {
            $r = $db->query("SELECT nombre, apellido, dni, foto FROM personas WHERE id = $id LIMIT 1");
            $nom = "ID $id";
            $foto_ruta = null;
            if ($r && $r->num_rows > 0) {
                $row = $r->fetch_assoc();
                $nom = ($row['apellido'] ?? '') . ' ' . ($row['nombre'] ?? '') . ' (DNI ' . ($row['dni'] ?? '') . ')';
                $foto_ruta = !empty($row['foto']) ? $row['foto'] : null;
            }
            $db->query("DELETE FROM fichajes_torneo WHERE persona_id = $id");
            if ($db->query("DELETE FROM personas WHERE id = $id")) {
                if ($foto_ruta && is_file(__DIR__ . '/' . $foto_ruta)) {
                    @unlink(__DIR__ . '/' . $foto_ruta);
                }
                auditLog('eliminacion', 'personas', $nom, 'Persona y sus fichajes eliminados definitivamente');
                $qs = ['msg' => 'eliminado'];
                if (!empty($_POST['retorno_solapa']) && $_POST['retorno_solapa'] === 'buscar') {
                    $qs['solapa'] = 'buscar';
                    $bq = isset($_POST['retorno_busqueda']) ? trim((string)$_POST['retorno_busqueda']) : '';
                    if ($bq !== '') {
                        $qs['busqueda'] = $bq;
                    }
                } else {
                    $qs['solapa'] = 'alta';
                }
                header('Location: personas_admin.php?' . http_build_query($qs));
                exit;
            }
        }
    }

    // Eliminar un fichaje puntual (listado Búsqueda)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_fichaje_personas_admin'])) {
        $fid = (int)($_POST['fichaje_id'] ?? 0);
        if ($fid > 0) {
            $stf = $db->prepare('SELECT f.id, f.funcion, p.nombre, p.apellido FROM fichajes_torneo f INNER JOIN personas p ON f.persona_id = p.id WHERE f.id = ? LIMIT 1');
            $stf->bind_param('i', $fid);
            $stf->execute();
            $rowf = $stf->get_result()->fetch_assoc();
            if ($rowf) {
                $nom_ftxt = trim(($rowf['apellido'] ?? '') . ' ' . ($rowf['nombre'] ?? '')) . ' — ' . ($labels_funcion[$rowf['funcion']] ?? $rowf['funcion']);
                $del = $db->query('DELETE FROM fichajes_torneo WHERE id = ' . $fid . ' LIMIT 1');
                if ($del) {
                    auditLog('baja', 'fichaje', $nom_ftxt, 'fichaje_id=' . $fid . ' eliminado desde personas_admin');
                    $qs = ['solapa' => 'buscar', 'msg' => 'fichaje_eliminado'];
                    $bq = isset($_POST['retorno_busqueda']) ? trim((string)$_POST['retorno_busqueda']) : '';
                    if ($bq !== '') {
                        $qs['busqueda'] = $bq;
                    }
                    header('Location: personas_admin.php?' . http_build_query($qs));
                    exit;
                }
                $mensaje = 'No se pudo eliminar el fichaje' . (($err = $db->getConnection()->error) !== '' ? ': ' . htmlspecialchars($err, ENT_QUOTES, 'UTF-8') : '') . '.';
                $tipo_mensaje = 'danger';
            }
        }
    }

}

// Mensaje por GET
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'ok') { $mensaje = 'Persona guardada.'; $tipo_mensaje = 'success'; }
    elseif ($_GET['msg'] === 'baja') { $mensaje = 'Persona desactivada.'; $tipo_mensaje = 'success'; }
    elseif ($_GET['msg'] === 'reactivar') { $mensaje = 'Persona reactivada.'; $tipo_mensaje = 'success'; }
    elseif ($_GET['msg'] === 'eliminado') { $mensaje = 'Persona eliminada definitivamente.'; $tipo_mensaje = 'success'; }
    elseif ($_GET['msg'] === 'fichaje_eliminado') { $mensaje = 'Fichaje eliminado.'; $tipo_mensaje = 'success'; }
}
if (isset($_GET['error']) && $_GET['error'] === 'no_eliminar_fichajes') {
    $detalle = isset($_GET['det']) ? $_GET['det'] : '';
    if ($detalle !== '') {
        $mensaje = 'No se puede eliminar: esta persona tiene fichajes en: ' . $detalle;
    } else {
        $mensaje = 'No se puede eliminar: esta persona tiene fichajes en torneos. Usá Desactivar si querés ocultarla.';
    }
    $tipo_mensaje = 'warning';
}

$solapa = $_GET['solapa'] ?? 'alta';
if ($solapa !== 'alta' && $solapa !== 'buscar') {
    $solapa = 'alta';
}

$retorno_datos_faltantes = isset($_GET['retorno']) && $_GET['retorno'] === 'listado_datos_faltantes';

$personas_lista = [];
$fichajes_por_persona = [];
$busqueda = trim($_GET['busqueda'] ?? '');
$busqueda_ctx = $busqueda;
$editar_id = isset($_GET['editar']) ? (int)$_GET['editar'] : 0;
$persona_editar = null;

if ($tabla_existe) {
    if ($solapa === 'buscar' && $busqueda !== '') {
        // Varias palabras (espacio o coma): cada una debe coincidir en nombre, apellido o DNI (ej. "Juan García" encuentra nombre/apellido separados).
        $tokens = preg_split('/[\s,]+/u', $busqueda, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_values(array_filter(array_map('trim', $tokens), static function ($t) {
            return $t !== '';
        }));
        $tokens = array_slice($tokens, 0, 12);
        if (!empty($tokens)) {
            $conds = [];
            $params = [];
            $types = '';
            foreach ($tokens as $tok) {
                $like = '%' . $tok . '%';
                $conds[] = '(nombre LIKE ? OR apellido LIKE ? OR dni LIKE ?)';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $types .= 'sss';
            }
            $sql = 'SELECT * FROM personas WHERE ' . implode(' AND ', $conds) . ' ORDER BY activo DESC, apellido, nombre';
            $stmt = $db->prepare($sql);
            if ($stmt) {
                $refs = [$types];
                foreach ($params as $i => $_v) {
                    $refs[] = &$params[$i];
                }
                call_user_func_array([$stmt, 'bind_param'], $refs);
                $stmt->execute();
                $r = $stmt->get_result();
                if ($r) {
                    while ($row = $r->fetch_assoc()) {
                        $personas_lista[] = $row;
                    }
                }
            }
        }
    }

    if ($solapa === 'alta' && $editar_id > 0) {
        foreach ($personas_lista as $p) {
            if ((int)$p['id'] === $editar_id) {
                $persona_editar = $p;
                break;
            }
        }
        if (!$persona_editar) {
            $r = $db->query('SELECT * FROM personas WHERE id = ' . $editar_id . ' LIMIT 1');
            if ($r && $r->num_rows > 0) {
                $persona_editar = $r->fetch_assoc();
            }
        }
    }

    if ($solapa === 'buscar' && !empty($personas_lista)) {
        $ids = [];
        foreach ($personas_lista as $p) {
            $ids[] = (int)$p['id'];
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if (!empty($ids)) {
            $has_liga = false;
            $rc = $db->query("SHOW COLUMNS FROM fichajes_torneo LIKE 'liga_arbitro_id'");
            if ($rc && $rc->num_rows > 0) {
                $has_liga = true;
            }
            $in = implode(',', $ids);
            $sql_f = 'SELECT f.id, f.torneo_id, f.persona_id, f.club_id, f.funcion, f.categoria_id,
                         f.numero_camiseta, f.observaciones, f.activo,
                         t.nombre AS torneo_nombre, t.año AS torneo_año, t.fecha_inicio,
                         c.nombre AS club_nombre,
                         cat.nombre AS categoria_nombre, cat.año_nacimiento AS categoria_año';
            if ($has_liga) {
                $sql_f .= ', la.nombre AS liga_arbitro_nombre';
            } else {
                $sql_f .= ', NULL AS liga_arbitro_nombre';
            }
            $sql_f .= ' FROM fichajes_torneo f
                INNER JOIN torneos t ON f.torneo_id = t.id
                LEFT JOIN clubes c ON f.club_id = c.id
                LEFT JOIN categorias cat ON f.categoria_id = cat.id';
            if ($has_liga) {
                $sql_f .= ' LEFT JOIN ligas_arbitros la ON f.liga_arbitro_id = la.id';
            }
            $sql_f .= ' WHERE f.persona_id IN (' . $in . ')
                ORDER BY t.año DESC, t.fecha_inicio DESC, t.nombre, f.activo DESC, c.nombre, f.funcion';
            $rf = $db->query($sql_f);
            if ($rf) {
                while ($row = $rf->fetch_assoc()) {
                    $pid = (int)$row['persona_id'];
                    if (!isset($fichajes_por_persona[$pid])) {
                        $fichajes_por_persona[$pid] = [];
                    }
                    $fichajes_por_persona[$pid][] = $row;
                }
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
    <title>Manejo de personas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Manejo de personas</h1>
        <p class="text-muted small">Alta, baja y edición de personas (solo administrador). Usá la solapa <strong>Altas</strong> para crear o editar datos personales y <strong>Búsqueda</strong> para localizar personas y ver sus fichajes por torneo.</p>

        <?php if (!$tabla_existe): ?>
            <div class="alert alert-warning">
                No existe la tabla <strong>personas</strong>. Ejecutá el script de migración de fichaje en la base de datos.
            </div>
        <?php else: ?>
            <?php if ($mensaje): ?>
                <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible">
                    <?php echo htmlspecialchars($mensaje); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link <?php echo $solapa === 'alta' ? 'active' : ''; ?>" href="personas_admin.php?solapa=alta<?php echo $retorno_datos_faltantes ? '&amp;retorno=listado_datos_faltantes' : ''; ?>">Altas</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $solapa === 'buscar' ? 'active' : ''; ?>" href="personas_admin.php?solapa=buscar">Búsqueda</a>
                </li>
            </ul>

            <?php if ($retorno_datos_faltantes): ?>
            <div class="mb-3">
                <a href="listado_datos_faltantes.php" class="btn btn-outline-primary">← Volver a datos faltantes</a>
            </div>
            <?php endif; ?>

            <?php if ($solapa === 'alta'): ?>
            <div class="row">
                <div class="col-lg-8">
                    <div class="card mb-4">
                        <div class="card-header"><?php echo $persona_editar ? 'Editar persona' : 'Alta de persona'; ?></div>
                        <div class="card-body">
                            <?php if ($persona_editar): ?>
                                <?php if (!$retorno_datos_faltantes && $busqueda_ctx !== ''): ?>
                                    <a href="personas_admin.php?solapa=buscar&amp;busqueda=<?php echo urlencode($busqueda_ctx); ?>" class="btn btn-outline-secondary btn-sm mb-2">← Volver a resultados</a>
                                <?php elseif (!$retorno_datos_faltantes): ?>
                                    <a href="personas_admin.php?solapa=alta" class="btn btn-outline-secondary btn-sm mb-2">Cancelar edición</a>
                                <?php endif; ?>
                            <?php endif; ?>
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="guardar_persona" value="1">
                                <input type="hidden" name="foto_base64" id="foto_base64" value="">
                                <?php if ($retorno_datos_faltantes): ?>
                                    <input type="hidden" name="retorno_listado_datos_faltantes" value="1">
                                <?php endif; ?>
                                <?php if ($persona_editar): ?>
                                    <input type="hidden" name="persona_id" value="<?php echo $persona_editar['id']; ?>">
                                <?php endif; ?>
                                <div class="mb-2">
                                    <label class="form-label">Nombre *</label>
                                    <input type="text" name="nombre" class="form-control" value="<?php echo $persona_editar ? htmlspecialchars($persona_editar['nombre']) : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Apellido *</label>
                                    <input type="text" name="apellido" class="form-control" value="<?php echo $persona_editar ? htmlspecialchars($persona_editar['apellido']) : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">DNI *</label>
                                    <input type="text" name="dni" class="form-control" value="<?php echo $persona_editar ? htmlspecialchars($persona_editar['dni'] ?? '') : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Fecha de nacimiento</label>
                                    <input type="date" name="fecha_nacimiento" class="form-control" value="<?php echo $persona_editar && !empty($persona_editar['fecha_nacimiento']) ? $persona_editar['fecha_nacimiento'] : ''; ?>">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control" value="<?php echo $persona_editar ? htmlspecialchars($persona_editar['email'] ?? '') : ''; ?>">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Teléfono</label>
                                    <input type="text" name="telefono" class="form-control" value="<?php echo $persona_editar ? htmlspecialchars($persona_editar['telefono'] ?? '') : ''; ?>">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Dirección</label>
                                    <input type="text" name="direccion" class="form-control" value="<?php echo $persona_editar ? htmlspecialchars($persona_editar['direccion'] ?? '') : ''; ?>">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Observaciones</label>
                                    <textarea name="observaciones" class="form-control" rows="2"><?php echo $persona_editar ? htmlspecialchars($persona_editar['observaciones'] ?? '') : ''; ?></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Foto (opcional)</label>
                                    <div class="d-flex align-items-start gap-2 flex-wrap mb-2">
                                        <div id="foto-preview-container">
                                            <?php if ($persona_editar && !empty($persona_editar['foto']) && is_file(__DIR__ . '/' . $persona_editar['foto'])): ?>
                                                <img id="foto-preview" src="<?php echo htmlspecialchars($persona_editar['foto']); ?>" alt="Foto" class="rounded border" style="width:80px;height:80px;object-fit:cover">
                                            <?php else: ?>
                                                <img id="foto-preview" src="" alt="" class="rounded border d-none" style="width:80px;height:80px;object-fit:cover">
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <div class="mb-1">
                                                <input type="file" name="foto" id="input-foto" class="form-control form-control-sm" accept="image/*" style="max-width:220px">
                                            </div>
                                            <button type="button" class="btn btn-sm btn-outline-primary" id="btn-tomar-foto">Tomar foto (cámara)</button>
                                        </div>
                                    </div>
                                    <?php if ($persona_editar && !empty($persona_editar['foto']) && is_file(__DIR__ . '/' . $persona_editar['foto'])): ?>
                                    <div class="form-check mt-1">
                                        <input type="checkbox" name="eliminar_foto" value="1" class="form-check-input" id="eliminar-foto">
                                        <label class="form-check-label text-danger" for="eliminar-foto">Eliminar foto actual</label>
                                    </div>
                                    <?php endif; ?>
                                    <small class="text-muted d-block">Subí una imagen o usá la cámara del celular/PC.</small>
                                    <!-- Modal cámara -->
                                    <div class="modal fade" id="modalCamara" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Tomar foto</h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                </div>
                                                <div class="modal-body text-center">
                                                    <video id="video-camara" autoplay playsinline style="max-width:100%;max-height:300px;background:#000;"></video>
                                                    <div id="error-camara" class="alert alert-warning mt-2 d-none">No se pudo acceder a la cámara.</div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    <button type="button" class="btn btn-primary" id="btn-capturar">Capturar</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <canvas id="canvas-captura" class="d-none"></canvas>
                                </div>
                                <button type="submit" class="btn btn-primary"><?php echo $persona_editar ? 'Guardar cambios' : 'Crear persona'; ?></button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <?php else: ?>

            <div class="card mb-4">
                <div class="card-header">Búsqueda de personas</div>
                <div class="card-body">
                    <form method="get" class="mb-4">
                        <input type="hidden" name="solapa" value="buscar">
                        <label class="form-label small text-muted mb-1">Buscar por nombre, apellido o DNI (varias palabras separadas por espacio o coma; cada una debe aparecer en algún campo)</label>
                        <div class="input-group">
                            <input type="text" name="busqueda" class="form-control" placeholder="Ej.: García o 35123456" value="<?php echo htmlspecialchars($busqueda); ?>" autocomplete="off">
                            <button type="submit" class="btn btn-outline-primary">Buscar</button>
                            <?php if ($busqueda !== ''): ?>
                                <a href="personas_admin.php?solapa=buscar" class="btn btn-outline-secondary">Limpiar</a>
                            <?php endif; ?>
                        </div>
                    </form>

                    <?php if ($busqueda === ''): ?>
                        <p class="text-muted small mb-0">No se listan personas hasta que busques (evita cargar todo el padrón).</p>
                    <?php elseif (empty($personas_lista)): ?>
                        <p class="text-muted mb-0">No hay personas que coincidan con la búsqueda.</p>
                    <?php else: ?>
                        <?php foreach ($personas_lista as $p):
                            $pid = (int)$p['id'];
                            $filas = $fichajes_por_persona[$pid] ?? [];
                            $por_torneo = [];
                            foreach ($filas as $ff) {
                                $tid = (int)$ff['torneo_id'];
                                if (!isset($por_torneo[$tid])) {
                                    $por_torneo[$tid] = [];
                                }
                                $por_torneo[$tid][] = $ff;
                            }
                            ?>
                        <div class="card mb-3 border shadow-sm">
                            <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <strong><?php echo htmlspecialchars($p['apellido'] . ', ' . $p['nombre']); ?></strong>
                                <span class="text-muted small">DNI <?php echo htmlspecialchars($p['dni'] ?? '-'); ?> · <?php echo !empty($p['activo']) ? 'Persona activa' : 'Persona inactiva'; ?></span>
                            </div>
                            <div class="card-body py-3">
                                <?php if (empty($filas)): ?>
                                    <p class="text-muted small mb-3 mb-lg-2">Sin fichajes registrados en torneos.</p>
                                <?php else: ?>
                                    <?php foreach ($por_torneo as $tid => $lineas):
                                        $primera = $lineas[0];
                                        ?>
                                    <div class="mb-3 pb-3 border-bottom">
                                        <h6 class="mb-2 text-primary"><?php echo htmlspecialchars($primera['torneo_nombre'] ?? ''); ?>
                                            <span class="text-muted fw-normal small">(<?php echo (int)($primera['torneo_año'] ?? 0); ?>)</span>
                                        </h6>
                                        <ul class="list-unstyled small mb-0 ms-md-2">
                                            <?php foreach ($lineas as $ff):
                                                $fun_label = $labels_funcion[$ff['funcion']] ?? $ff['funcion'];
                                                if (($ff['funcion'] ?? '') === 'arbitro') {
                                                    $liga_nom = trim((string)($ff['liga_arbitro_nombre'] ?? ''));
                                                    $club_txt = $liga_nom !== '' ? 'Árbitro · Liga ' . htmlspecialchars($liga_nom) : 'Árbitro';
                                                } else {
                                                    $cn = trim((string)($ff['club_nombre'] ?? ''));
                                                    $club_txt = $cn !== '' ? htmlspecialchars($cn) : '—';
                                                }
                                                $cat_parts = [];
                                                if (!empty($ff['categoria_nombre'])) {
                                                    $cat_parts[] = htmlspecialchars($ff['categoria_nombre']);
                                                }
                                                if (isset($ff['categoria_año']) && $ff['categoria_año'] !== null && $ff['categoria_año'] !== '') {
                                                    $cat_parts[] = 'año cat. ' . htmlspecialchars((string)$ff['categoria_año']);
                                                }
                                                $cat_txt = !empty($cat_parts) ? implode(' · ', $cat_parts) : '';
                                                $cam = isset($ff['numero_camiseta']) && $ff['numero_camiseta'] !== null && $ff['numero_camiseta'] !== '' ? (int)$ff['numero_camiseta'] : null;
                                                $badge_estado_ft = !empty($ff['activo']) ? '<span class="badge bg-success">Fichaje activo</span>' : '<span class="badge bg-secondary">Fichaje inactivo</span>';
                                                ?>
                                            <li class="mb-2">
                                                <span class="fw-medium"><?php echo $club_txt; ?></span>
                                                · <?php echo htmlspecialchars($fun_label); ?>
                                                <?php if ($cat_txt !== ''): ?> · <?php echo $cat_txt; ?><?php endif; ?>
                                                <?php if ($cam !== null): ?> · Camiseta <?php echo $cam; ?><?php endif; ?>
                                                · <?php echo $badge_estado_ft; ?>
                                                <?php
                                                $obs_f = trim((string)($ff['observaciones'] ?? ''));
                                                if ($obs_f !== ''): ?>
                                                    <span class="text-muted"> · <?php echo htmlspecialchars($obs_f); ?></span>
                                                <?php endif; ?>
                                                <form method="post" class="d-inline ms-2" onsubmit="return confirm('¿Eliminar este fichaje del torneo? No queda registro del vínculo persona–torneo para ese rol/club.');">
                                                    <input type="hidden" name="eliminar_fichaje_personas_admin" value="1">
                                                    <input type="hidden" name="fichaje_id" value="<?php echo (int)($ff['id'] ?? 0); ?>">
                                                    <input type="hidden" name="retorno_busqueda" value="<?php echo htmlspecialchars($busqueda); ?>">
                                                    <button type="submit" class="btn btn-link btn-sm text-danger p-0 align-baseline">Eliminar fichaje</button>
                                                </form>
                                            </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>

                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    <a href="personas_admin.php?solapa=alta&amp;editar=<?php echo $p['id']; ?><?php echo $busqueda !== '' ? '&amp;busqueda=' . urlencode($busqueda) : ''; ?>" class="btn btn-sm btn-outline-primary">Editar datos personales</a>
                                    <?php if (!empty($p['activo'])): ?>
                                        <form method="post" class="d-inline" onsubmit="return confirm('¿Desactivar esta persona?');">
                                            <input type="hidden" name="desactivar_persona" value="1">
                                            <input type="hidden" name="persona_id" value="<?php echo $p['id']; ?>">
                                            <input type="hidden" name="retorno_solapa" value="buscar">
                                            <input type="hidden" name="retorno_busqueda" value="<?php echo htmlspecialchars($busqueda); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Desactivar</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" class="d-inline">
                                            <input type="hidden" name="activar_persona" value="1">
                                            <input type="hidden" name="persona_id" value="<?php echo $p['id']; ?>">
                                            <input type="hidden" name="retorno_solapa" value="buscar">
                                            <input type="hidden" name="retorno_busqueda" value="<?php echo htmlspecialchars($busqueda); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-success">Reactivar</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar definitivamente esta persona? Esta acción no se puede deshacer.');">
                                        <input type="hidden" name="eliminar_persona" value="1">
                                        <input type="hidden" name="persona_id" value="<?php echo $p['id']; ?>">
                                        <input type="hidden" name="retorno_solapa" value="buscar">
                                        <input type="hidden" name="retorno_busqueda" value="<?php echo htmlspecialchars($busqueda); ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-dark">Eliminar</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <?php endif; ?>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function() {
        var btnTomar = document.getElementById('btn-tomar-foto');
        if (!btnTomar) return;
        var video = document.getElementById('video-camara');
        var canvas = document.getElementById('canvas-captura');
        var modalCamara = document.getElementById('modalCamara');
        if (!video || !canvas || !modalCamara) return;
        var ctx = canvas.getContext('2d');
        var fotoBase64 = document.getElementById('foto_base64');
        var fotoPreview = document.getElementById('foto-preview');
        var inputFoto = document.getElementById('input-foto');
        var errorCamara = document.getElementById('error-camara');
        var stream = null;
        var modalCamara = document.getElementById('modalCamara');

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
                    if (video) video.srcObject = s;
                })
                .catch(function(err) {
                    if (errorCamara) {
                        errorCamara.classList.remove('d-none');
                        errorCamara.textContent = 'No se pudo acceder a la cámara. Asegurate de permitir el acceso.';
                    }
                });
        });

        modalCamara.addEventListener('hidden.bs.modal', function() {
            detenerCamara();
            if (video) video.srcObject = null;
        });

        document.getElementById('btn-capturar').addEventListener('click', function() {
            if (!video || !video.videoWidth) return;
            var w = video.videoWidth;
            var h = video.videoHeight;
            var max = 600;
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
</body>
</html>
