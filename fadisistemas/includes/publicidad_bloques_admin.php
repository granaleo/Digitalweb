<?php
/**
 * Admin: bloques de publicidad y notas (ubicaciones en index).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/fadi_publicidad_bloques.php';

requireAuth();
if (!esAdmin() && !tienePermiso('publicidad')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
fadi_publicidad_bloques_ensure_schema($db);

define('UPLOAD_PUB_BLOQUES', __DIR__ . '/uploads/publicidad_bloques/');
if (!is_dir(UPLOAD_PUB_BLOQUES)) {
    @mkdir(UPLOAD_PUB_BLOQUES, 0755, true);
}

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrar_bloque'])) {
    $bid = (int) ($_POST['bloque_id'] ?? 0);
    if ($bid > 0) {
        $rbp = $db->query('SELECT imagen_ruta, nota_cuerpo_imagen_1, nota_cuerpo_imagen_2, nota_cuerpo_imagen_3 FROM publicidad_bloques WHERE id = ' . $bid . ' LIMIT 1');
        if ($rbp && $rbp->num_rows > 0) {
            $bp = $rbp->fetch_assoc();
            foreach (['imagen_ruta', 'nota_cuerpo_imagen_1', 'nota_cuerpo_imagen_2', 'nota_cuerpo_imagen_3'] as $col) {
                $p = trim((string) ($bp[$col] ?? ''));
                if ($p !== '' && is_file(__DIR__ . '/' . $p)) {
                    @unlink(__DIR__ . '/' . $p);
                }
            }
        }
        $db->query('DELETE FROM publicidad_bloque_ubicaciones WHERE bloque_id = ' . $bid);
        $db->query('DELETE FROM publicidad_bloques WHERE id = ' . $bid);
        $mensaje = 'Bloque eliminado.';
        $tipo_mensaje = 'success';
        auditLog('baja', 'publicidad_bloques', 'Bloque ID ' . $bid, null);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_activo_bloque'])) {
    $bid = (int) ($_POST['bloque_id'] ?? 0);
    if ($bid > 0) {
        $ra = $db->query('SELECT activo FROM publicidad_bloques WHERE id = ' . $bid . ' LIMIT 1');
        if ($ra && $ra->num_rows > 0) {
            $cur = (int) ($ra->fetch_assoc()['activo'] ?? 0);
            $nuevo = $cur ? 0 : 1;
            $db->query('UPDATE publicidad_bloques SET activo = ' . $nuevo . ' WHERE id = ' . $bid);
            $mensaje = $nuevo
                ? 'Bloque activado: vuelve a mostrarse en la portada.'
                : 'Bloque desactivado: no se borró; no se muestra en la portada ni en notaweb.';
            $tipo_mensaje = 'success';
            auditLog('modificacion', 'publicidad_bloques', 'Bloque ID ' . $bid, $nuevo ? 'activado' : 'desactivado');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_bloque'])) {
    $editId = (int) ($_POST['bloque_id'] ?? 0);
    $tipo = ($_POST['tipo'] ?? 'publi') === 'nota' ? 'nota' : 'publi';
    $torneo_id = isset($_POST['torneo_id']) && $_POST['torneo_id'] !== '' ? (int) $_POST['torneo_id'] : null;
    $titulo = trim((string) ($_POST['titulo'] ?? ''));
    $subtitulo = trim((string) ($_POST['subtitulo'] ?? ''));
    $descripcion = trim((string) ($_POST['descripcion'] ?? ''));
    $texto_nota = trim((string) ($_POST['texto_nota'] ?? ''));
    $pie_pagina = trim((string) ($_POST['pie_pagina'] ?? ''));
    $link_externo = trim((string) ($_POST['link_externo'] ?? ''));
    $link_instagram = trim((string) ($_POST['link_instagram'] ?? ''));
    $link_facebook = trim((string) ($_POST['link_facebook'] ?? ''));
    $link_tiktok = trim((string) ($_POST['link_tiktok'] ?? ''));
    $link_web = trim((string) ($_POST['link_web'] ?? ''));
    $nota_imagen_ratio = '1_1';
    if ($tipo === 'nota') {
        $r = (string) ($_POST['nota_imagen_ratio'] ?? '1_1');
        $nota_imagen_ratio = in_array($r, ['1_1', '1_2', '1_3'], true) ? $r : '1_1';
    }
    $activo = !empty($_POST['activo']) ? 1 : 0;
    $visible_pc = !empty($_POST['visible_pc']) ? 1 : 0;
    $visible_mobile = !empty($_POST['visible_mobile']) ? 1 : 0;
    $slots_in = isset($_POST['slots']) && is_array($_POST['slots']) ? $_POST['slots'] : [];
    $valid_slots = fadi_publicidad_slot_keys();
    $slots = array_values(array_intersect($valid_slots, array_map('strval', $slots_in)));

    $imagen_ruta = null;
    if ($editId > 0) {
        $r0 = $db->query('SELECT imagen_ruta FROM publicidad_bloques WHERE id = ' . $editId . ' LIMIT 1');
        if ($r0 && $r0->num_rows > 0) {
            $imagen_ruta = $r0->fetch_assoc()['imagen_ruta'];
        }
    }
    if (!empty($_FILES['imagen']['name']) && (int) ($_FILES['imagen']['error'] ?? 0) === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['imagen']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $mensaje = 'La imagen debe ser JPG, PNG, GIF o WebP.';
            $tipo_mensaje = 'danger';
        } else {
            $nombre = 'pub_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
            $ruta_completa = UPLOAD_PUB_BLOQUES . $nombre;
            if (move_uploaded_file($_FILES['imagen']['tmp_name'], $ruta_completa)) {
                if ($imagen_ruta && is_file(__DIR__ . '/' . $imagen_ruta)) {
                    @unlink(__DIR__ . '/' . $imagen_ruta);
                }
                $imagen_ruta = 'uploads/publicidad_bloques/' . $nombre;
            }
        }
    }

    if ($tipo_mensaje === 'danger') {
        // skip save
    } elseif (empty($slots)) {
        $mensaje = 'Elegí al menos un lugar de aparición.';
        $tipo_mensaje = 'danger';
    } elseif ($tipo === 'publi' && ($imagen_ruta === null || $imagen_ruta === '')) {
        $mensaje = 'En Publicidad (logo) tenés que subir la imagen del logo (es lo único que se ve en la portada).';
        $tipo_mensaje = 'danger';
    } elseif ($tipo === 'nota' && $titulo === '' && ($imagen_ruta === null || $imagen_ruta === '')) {
        $mensaje = 'En Nota, completá al menos título o imagen.';
        $tipo_mensaje = 'danger';
    } elseif ($tipo === 'nota' && $texto_nota === '' && $descripcion === '') {
        $mensaje = 'Para una nota, completá descripción o texto de la nota.';
        $tipo_mensaje = 'danger';
    } else {
        $torneo_sql = $torneo_id === null ? 'NULL' : (string) (int) $torneo_id;
        $img_esc = $imagen_ruta !== null ? "'" . $db->escape($imagen_ruta) . "'" : 'NULL';

        $old_cuerpo = [null, null, null];
        if ($editId > 0) {
            $rcu = @$db->query('SELECT nota_cuerpo_imagen_1, nota_cuerpo_imagen_2, nota_cuerpo_imagen_3 FROM publicidad_bloques WHERE id = ' . $editId . ' LIMIT 1');
            if ($rcu && $rcu->num_rows > 0) {
                $cu = $rcu->fetch_assoc();
                for ($ii = 1; $ii <= 3; $ii++) {
                    $v = trim((string) ($cu['nota_cuerpo_imagen_' . $ii] ?? ''));
                    $old_cuerpo[$ii - 1] = $v !== '' ? $v : null;
                }
            }
        }

        $cuerpo1_sql = 'NULL';
        $cuerpo2_sql = 'NULL';
        $cuerpo3_sql = 'NULL';
        if ($tipo === 'publi') {
            foreach ($old_cuerpo as $op) {
                if ($op !== null && $op !== '' && is_file(__DIR__ . '/' . $op)) {
                    @unlink(__DIR__ . '/' . $op);
                }
            }
        } elseif ($tipo === 'nota' && $editId > 0) {
            $merged = fadi_publicidad_merge_imagenes_cuerpo_nota($editId, $old_cuerpo, $_POST, $_FILES, __DIR__);
            $cuerpo1_sql = ($merged[0] !== null && $merged[0] !== '') ? "'" . $db->escape($merged[0]) . "'" : 'NULL';
            $cuerpo2_sql = ($merged[1] !== null && $merged[1] !== '') ? "'" . $db->escape($merged[1]) . "'" : 'NULL';
            $cuerpo3_sql = ($merged[2] !== null && $merged[2] !== '') ? "'" . $db->escape($merged[2]) . "'" : 'NULL';
        }

        if ($editId <= 0) {
            $sql = "INSERT INTO publicidad_bloques (torneo_id, tipo, imagen_ruta, titulo, subtitulo, descripcion, texto_nota, pie_pagina, link_externo, link_instagram, link_facebook, link_tiktok, link_web, nota_imagen_ratio, nota_cuerpo_imagen_1, nota_cuerpo_imagen_2, nota_cuerpo_imagen_3, activo, visible_pc, visible_mobile)
                    VALUES ($torneo_sql, '$tipo', $img_esc, '" . $db->escape($titulo) . "', '" . $db->escape($subtitulo) . "', '" . $db->escape($descripcion) . "', '" . $db->escape($texto_nota) . "', '" . $db->escape($pie_pagina) . "', '" . $db->escape($link_externo) . "', '" . $db->escape($link_instagram) . "', '" . $db->escape($link_facebook) . "', '" . $db->escape($link_tiktok) . "', '" . $db->escape($link_web) . "', '" . $db->escape($nota_imagen_ratio) . "', NULL, NULL, NULL, $activo, $visible_pc, $visible_mobile)";
            if ($db->query($sql)) {
                $newId = (int) $db->getLastInsertId();
                if ($tipo === 'nota') {
                    $mergedN = fadi_publicidad_merge_imagenes_cuerpo_nota($newId, [null, null, null], $_POST, $_FILES, __DIR__);
                    $u1 = ($mergedN[0] !== null && $mergedN[0] !== '') ? "'" . $db->escape($mergedN[0]) . "'" : 'NULL';
                    $u2 = ($mergedN[1] !== null && $mergedN[1] !== '') ? "'" . $db->escape($mergedN[1]) . "'" : 'NULL';
                    $u3 = ($mergedN[2] !== null && $mergedN[2] !== '') ? "'" . $db->escape($mergedN[2]) . "'" : 'NULL';
                    @$db->query("UPDATE publicidad_bloques SET nota_cuerpo_imagen_1 = $u1, nota_cuerpo_imagen_2 = $u2, nota_cuerpo_imagen_3 = $u3 WHERE id = $newId");
                }
                $ord = 0;
                foreach ($slots as $sl) {
                    $ord++;
                    $db->query('INSERT INTO publicidad_bloque_ubicaciones (bloque_id, slot, sort_order) VALUES (' . $newId . ", '" . $db->escape($sl) . "', $ord)");
                }
                $mensaje = 'Bloque creado. Página pública: notaweb.php?id=' . $newId;
                $tipo_mensaje = 'success';
                auditLog('alta', 'publicidad_bloques', 'Bloque ID ' . $newId . ' — ' . $titulo, 'Tipo ' . $tipo . ', slots: ' . implode(',', $slots));
            } else {
                $mensaje = 'Error al guardar.';
                $tipo_mensaje = 'danger';
            }
        } else {
            if ($imagen_ruta === null) {
                $imgSet = 'imagen_ruta = NULL';
            } else {
                $imgSet = "imagen_ruta = '" . $db->escape($imagen_ruta) . "'";
            }
            $sql = "UPDATE publicidad_bloques SET torneo_id = $torneo_sql, tipo = '$tipo', $imgSet, titulo = '" . $db->escape($titulo) . "', subtitulo = '" . $db->escape($subtitulo) . "', descripcion = '" . $db->escape($descripcion) . "', texto_nota = '" . $db->escape($texto_nota) . "', pie_pagina = '" . $db->escape($pie_pagina) . "', link_externo = '" . $db->escape($link_externo) . "', link_instagram = '" . $db->escape($link_instagram) . "', link_facebook = '" . $db->escape($link_facebook) . "', link_tiktok = '" . $db->escape($link_tiktok) . "', link_web = '" . $db->escape($link_web) . "', nota_imagen_ratio = '" . $db->escape($nota_imagen_ratio) . "', nota_cuerpo_imagen_1 = $cuerpo1_sql, nota_cuerpo_imagen_2 = $cuerpo2_sql, nota_cuerpo_imagen_3 = $cuerpo3_sql, activo = $activo, visible_pc = $visible_pc, visible_mobile = $visible_mobile WHERE id = $editId";
            if ($db->query($sql)) {
                $db->query('DELETE FROM publicidad_bloque_ubicaciones WHERE bloque_id = ' . $editId);
                $ord = 0;
                foreach ($slots as $sl) {
                    $ord++;
                    $db->query('INSERT INTO publicidad_bloque_ubicaciones (bloque_id, slot, sort_order) VALUES (' . $editId . ", '" . $db->escape($sl) . "', $ord)");
                }
                $mensaje = 'Bloque actualizado. notaweb.php?id=' . $editId;
                $tipo_mensaje = 'success';
                auditLog('modificacion', 'publicidad_bloques', 'Bloque ID ' . $editId . ' — ' . $titulo, 'Tipo ' . $tipo . ', slots: ' . implode(',', $slots));
            } else {
                $mensaje = 'Error al actualizar.';
                $tipo_mensaje = 'danger';
            }
        }
    }
}

$editar = isset($_GET['editar']) ? (int) $_GET['editar'] : 0;
$ed = null;
$ed_slots = [];
if ($editar > 0) {
    $re = $db->query('SELECT * FROM publicidad_bloques WHERE id = ' . $editar . ' LIMIT 1');
    if ($re && $re->num_rows > 0) {
        $ed = $re->fetch_assoc();
        $ru = $db->query('SELECT slot FROM publicidad_bloque_ubicaciones WHERE bloque_id = ' . $editar . ' ORDER BY sort_order ASC, id ASC');
        if ($ru) {
            while ($u = $ru->fetch_assoc()) {
                $ed_slots[] = $u['slot'];
            }
        }
    }
}

$lista = [];
$rl = $db->query('SELECT b.*, GROUP_CONCAT(u.slot ORDER BY u.sort_order SEPARATOR ", ") AS slots_txt
    FROM publicidad_bloques b
    LEFT JOIN publicidad_bloque_ubicaciones u ON u.bloque_id = b.id
    GROUP BY b.id
    ORDER BY b.id DESC');
if ($rl) {
    while ($x = $rl->fetch_assoc()) {
        $lista[] = $x;
    }
}

$torneos = [];
$rt = $db->query('SELECT id, nombre, año FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC');
if ($rt) {
    while ($t = $rt->fetch_assoc()) {
        $torneos[] = $t;
    }
}

$slot_labels = fadi_publicidad_slot_labels();
$vista_form = ($ed !== null || isset($_GET['nuevo']));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Publicidad y notas (bloques) — <?php echo htmlspecialchars(SITE_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h3 mb-0">Publicidad y notas en portada</h1>
        <div class="d-flex gap-2">
            <?php if (!$vista_form): ?>
                <a href="publicidad_bloques_admin.php?nuevo=1" class="btn btn-primary btn-sm">+ Nuevo bloque</a>
            <?php endif; ?>
            <a href="publicidad_bloques_admin.php" class="btn btn-outline-secondary btn-sm">Volver a publicidad</a>
        </div>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <?php if ($vista_form): ?>
        <?php
        $b = $ed;
        $torneo_val = $b ? ($b['torneo_id'] !== null ? (int) $b['torneo_id'] : '') : '';
        $slots_sel = $ed ? $ed_slots : [];
        ?>
        <form method="post" enctype="multipart/form-data" class="card shadow-sm">
            <div class="card-body">
                <input type="hidden" name="guardar_bloque" value="1">
                <input type="hidden" name="bloque_id" value="<?php echo $b ? (int) $b['id'] : 0; ?>">

                <div class="mb-3">
                    <label class="form-label">Tipo</label>
                    <select name="tipo" id="tipo_bloque" class="form-select">
                        <option value="publi" <?php echo (!$b || ($b['tipo'] ?? '') === 'publi') ? 'selected' : ''; ?>>Publicidad (logo)</option>
                        <option value="nota" <?php echo ($b && ($b['tipo'] ?? '') === 'nota') ? 'selected' : ''; ?>>Nota</option>
                    </select>
                    <div class="form-text js-only-publi">En la portada solo se muestra el <strong>logo</strong>. Al hacer clic se abre la página con texto y enlaces (como el logo clásico).</div>
                    <div class="form-text js-only-nota">En la portada: foto a la izquierda (proporción 1:1, 1:2 o 1:3) y a la derecha título, subtítulo y descripción breve. La nota completa en <code>notaweb.php?id=…</code></div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Torneo</label>
                    <select name="torneo_id" class="form-select">
                        <option value="">Todos los torneos (portada)</option>
                        <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo ($torneo_val !== '' && (int) $torneo_val === (int) $t['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Si elegís un torneo, el bloque solo se muestra cuando ese torneo está seleccionado en la portada.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label js-only-publi">Imagen del logo <span class="text-danger">*</span></label>
                    <label class="form-label js-only-nota">Imagen de la nota</label>
                    <input type="file" name="imagen" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
                    <?php if ($b && !empty($b['imagen_ruta']) && is_file(__DIR__ . '/' . $b['imagen_ruta'])): ?>
                        <p class="small mt-2 mb-0"><img src="<?php echo htmlspecialchars($b['imagen_ruta']); ?>" alt="" style="max-width:280px;height:auto;"></p>
                    <?php endif; ?>
                </div>

                <div class="mb-3 js-only-nota">
                    <?php
                    $nr = $b ? (string) ($b['nota_imagen_ratio'] ?? '1_1') : '1_1';
                    if (!in_array($nr, ['1_1', '1_2', '1_3'], true)) {
                        $nr = '1_1';
                    }
                    ?>
                    <label class="form-label">Proporción de la imagen en el index</label>
                    <select name="nota_imagen_ratio" class="form-select">
                        <option value="1_1" <?php echo $nr === '1_1' ? 'selected' : ''; ?>>1 : 1 (cuadrada)</option>
                        <option value="1_2" <?php echo $nr === '1_2' ? 'selected' : ''; ?>>1 : 2 (más alta)</option>
                        <option value="1_3" <?php echo $nr === '1_3' ? 'selected' : ''; ?>>1 : 3 (vertical)</option>
                    </select>
                    <div class="form-text">Define el recuadro de la foto a la izquierda en la portada.</div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Título</label>
                    <input type="text" name="titulo" class="form-control" value="<?php echo htmlspecialchars((string) ($b['titulo'] ?? '')); ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">Subtítulo</label>
                    <input type="text" name="subtitulo" class="form-control" value="<?php echo htmlspecialchars((string) ($b['subtitulo'] ?? '')); ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label js-only-nota">Descripción breve (se muestra en el index)</label>
                    <label class="form-label js-only-publi">Descripción o nota (solo en la página al hacer clic en el logo; no se ve en la portada)</label>
                    <textarea name="descripcion" class="form-control" rows="2"><?php echo htmlspecialchars((string) ($b['descripcion'] ?? '')); ?></textarea>
                </div>
                <div class="mb-3 js-only-nota">
                    <label class="form-label">Nota — texto libre (página completa)</label>
                    <textarea name="texto_nota" class="form-control" rows="6"><?php echo htmlspecialchars((string) ($b['texto_nota'] ?? '')); ?></textarea>
                    <div class="form-text">Podés intercalar hasta <strong>3 fotos extra</strong> solo en la página de la nota: se optimizan (WebP/JPEG, máx. ~880px) como escudos/personas. Orden: 1 = tras el encabezado; 2 y 3 reparten el texto en mitades o tercios.</div>
                </div>
                <div class="card mb-3 js-only-nota border-info">
                    <div class="card-header py-2">Fotos solo en la nota (notaweb) — opcionales</div>
                    <div class="card-body">
                        <?php for ($fi = 1; $fi <= 3; $fi++): ?>
                            <?php
                            $ck = 'nota_cuerpo_imagen_' . $fi;
                            $pv = $b ? trim((string) ($b[$ck] ?? '')) : '';
                            $pvOk = $pv !== '' && is_file(__DIR__ . '/' . $pv);
                            ?>
                            <div class="mb-3 pb-3 <?php echo $fi < 3 ? 'border-bottom' : ''; ?>">
                                <label class="form-label">Foto extra <?php echo $fi; ?><?php if ($fi === 1): ?> — al inicio del cuerpo<?php elseif ($fi === 2): ?> — al medio del texto<?php else: ?> — al final<?php endif; ?></label>
                                <input type="file" name="<?php echo htmlspecialchars($ck); ?>" class="form-control form-control-sm" accept="image/jpeg,image/png,image/gif,image/webp">
                                <?php if ($pvOk): ?>
                                    <p class="small mt-2 mb-1"><img src="<?php echo htmlspecialchars($pv); ?>" alt="" style="max-width:220px;height:auto;max-height:160px;object-fit:contain"></p>
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input" name="eliminar_nota_cuerpo_imagen_<?php echo $fi; ?>" value="1" id="el_cu<?php echo $fi; ?>">
                                        <label class="form-check-label text-danger small" for="el_cu<?php echo $fi; ?>">Quitar esta foto</label>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Pie de página</label>
                    <input type="text" name="pie_pagina" class="form-control" value="<?php echo htmlspecialchars((string) ($b['pie_pagina'] ?? '')); ?>">
                </div>
                <div class="mb-3 js-only-publi">
                    <label class="form-label">Enlace principal (opcional)</label>
                    <input type="url" name="link_externo" class="form-control" placeholder="https://..." value="<?php echo htmlspecialchars((string) ($b['link_externo'] ?? '')); ?>">
                    <div class="form-text">Si lo cargás, en la página de detalle aparece un botón destacado “Visitar enlace” (Instagram, web del auspiciante, etc.).</div>
                </div>

                <div class="card mb-3 js-only-publi">
                    <div class="card-header">Enlaces (igual que en logo clásico)</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label">Instagram (URL completa)</label>
                            <input type="url" name="link_instagram" class="form-control" placeholder="https://instagram.com/..." value="<?php echo htmlspecialchars((string) ($b['link_instagram'] ?? '')); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Facebook (URL completa)</label>
                            <input type="url" name="link_facebook" class="form-control" placeholder="https://facebook.com/..." value="<?php echo htmlspecialchars((string) ($b['link_facebook'] ?? '')); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">TikTok (URL completa)</label>
                            <input type="url" name="link_tiktok" class="form-control" placeholder="https://tiktok.com/..." value="<?php echo htmlspecialchars((string) ($b['link_tiktok'] ?? '')); ?>">
                        </div>
                        <div class="mb-0">
                            <label class="form-label">Sitio web (URL)</label>
                            <input type="url" name="link_web" class="form-control" placeholder="https://..." value="<?php echo htmlspecialchars((string) ($b['link_web'] ?? '')); ?>">
                        </div>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="activo" value="1" id="chk_activo" <?php echo (!$b || !empty($b['activo'])) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="chk_activo">Activo</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="visible_pc" value="1" id="chk_pc" <?php echo (!$b || !empty($b['visible_pc'])) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="chk_pc">Visible en PC</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="visible_mobile" value="1" id="chk_mob" <?php echo (!$b || !empty($b['visible_mobile'])) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="chk_mob">Visible en celular</label>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Lugares de aparición</label>
                    <div class="row g-2">
                        <?php foreach ($slot_labels as $key => $lab): ?>
                            <div class="col-md-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="slots[]" value="<?php echo htmlspecialchars($key); ?>" id="sl_<?php echo htmlspecialchars($key); ?>"
                                        <?php echo in_array($key, $slots_sel, true) ? 'checked' : ''; ?>>
                                    <label class="form-check-label small" for="sl_<?php echo htmlspecialchars($key); ?>"><?php echo htmlspecialchars($lab); ?></label>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Guardar</button>
                <a href="publicidad_bloques_admin.php" class="btn btn-secondary">Cancelar</a>
                <?php if ($b): ?>
                    <span class="small text-muted ms-2">URL: <a href="notaweb.php?id=<?php echo (int) $b['id']; ?>" target="_blank" rel="noopener">notaweb.php?id=<?php echo (int) $b['id']; ?></a></span>
                <?php endif; ?>
            </div>
        </form>
    <?php else: ?>

        <div class="table-responsive card shadow-sm">
            <table class="table table-sm table-striped mb-0">
                <thead><tr><th>ID</th><th>Tipo</th><th>Título</th><th>Torneo</th><th>Ubicaciones</th><th>Activo</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                    <?php if (empty($lista)): ?>
                        <tr><td colspan="7" class="text-muted p-3">No hay bloques. <a href="?nuevo=1">Crear uno</a>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($lista as $row): ?>
                            <tr>
                                <td><?php echo (int) $row['id']; ?></td>
                                <td><?php echo htmlspecialchars($row['tipo']); ?></td>
                                <td><?php echo htmlspecialchars((string) ($row['titulo'] ?: '—')); ?></td>
                                <td><?php echo $row['torneo_id'] ? '#' . (int) $row['torneo_id'] : 'Todos'; ?></td>
                                <td class="small"><?php echo htmlspecialchars((string) ($row['slots_txt'] ?? '')); ?></td>
                                <td><?php echo !empty($row['activo']) ? 'Sí' : 'No'; ?></td>
                                <td class="text-end text-nowrap">
                                    <a href="?editar=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                    <form method="post" class="d-inline">
                                        <input type="hidden" name="toggle_activo_bloque" value="1">
                                        <input type="hidden" name="bloque_id" value="<?php echo (int) $row['id']; ?>">
                                        <?php if (!empty($row['activo'])): ?>
                                            <button type="submit" class="btn btn-sm btn-outline-warning" title="Ocultar en portada sin borrar">Desactivar</button>
                                        <?php else: ?>
                                            <button type="submit" class="btn btn-sm btn-outline-success">Activar</button>
                                        <?php endif; ?>
                                    </form>
                                    <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este bloque para siempre?');">
                                        <input type="hidden" name="borrar_bloque" value="1">
                                        <input type="hidden" name="bloque_id" value="<?php echo (int) $row['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Borrar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    var sel = document.getElementById('tipo_bloque');
    if (!sel) return;
    function sync() {
        var nota = sel.value === 'nota';
        document.querySelectorAll('.js-only-nota').forEach(function (el) {
            el.classList.toggle('d-none', !nota);
        });
        document.querySelectorAll('.js-only-publi').forEach(function (el) {
            el.classList.toggle('d-none', nota);
        });
    }
    sel.addEventListener('change', sync);
    sync();
})();
</script>
</body>
</html>
