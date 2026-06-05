<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
requireAuth();

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Verificar que existan las tablas del sistema de fichaje
$tablas_ok = false;
$r = $db->query("SHOW TABLES LIKE 'personas'");
if ($r && $r->num_rows > 0) {
    $r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
    $tablas_ok = ($r2 && $r2->num_rows > 0);
}

if (!$tablas_ok) {
    $mensaje = 'Ejecutá el archivo <strong>fichaje_migracion.sql</strong> en la base de datos para crear las tablas personas y fichajes_torneo.';
    $tipo_mensaje = 'warning';
}

// Listar torneos (para selector y fichajes)
$torneos = [];
$r = $db->query("SELECT * FROM torneos ORDER BY año DESC, id DESC");
if ($r) while ($row = $r->fetch_assoc()) $torneos[] = $row;

$torneo_principal = null;
$torneo_activo = null;
$tiene_col_principal = false;
$rcol_pr = $db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($rcol_pr && $rcol_pr->num_rows > 0) {
    $tiene_col_principal = true;
}
foreach ($torneos as $t) {
    if ($tiene_col_principal && $torneo_principal === null && !empty($t['principal'])) {
        $torneo_principal = $t;
    }
    if ($torneo_activo === null && !empty($t['activo'])) {
        $torneo_activo = $t;
    }
}
$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : ($torneo_principal ? (int)$torneo_principal['id'] : ($torneo_activo ? (int)$torneo_activo['id'] : (int)($torneos[0]['id'] ?? 0)));
$torneo_sel = null;
foreach ($torneos as $t) { if ($t['id'] == $torneo_id) { $torneo_sel = $t; break; } }

$funciones = ['jugador' => 'Jugador', 'delegado' => 'Delegado', 'representante' => 'Representante', 'presidente' => 'Presidente', 'secretario' => 'Secretario', 'arbitro' => 'Árbitro'];

// DNI buscado en Fichajes: si viene por GET, buscar persona
$dni_fichaje = trim($_GET['dni'] ?? '');
$busqueda_fichajes = trim($_GET['busqueda_fichajes'] ?? '');
$persona_para_fichar = null;
if ($tablas_ok && $dni_fichaje !== '') {
    $stmt = $db->prepare("SELECT * FROM personas WHERE activo = 1 AND TRIM(COALESCE(dni,'')) = ? LIMIT 1");
    $stmt->bind_param("s", $dni_fichaje);
    $stmt->execute();
    $r = $stmt->get_result();
    if ($r && $r->num_rows > 0) {
        $persona_para_fichar = $r->fetch_assoc();
    }
}
// Alta/edición de personas: solo en personas_admin.php (compatibilidad con enlaces viejos ?tab=personas)
if ((isset($_GET['tab']) && $_GET['tab'] === 'personas') || isset($_GET['editar_persona'])) {
    $dest = 'personas_admin.php';
    $qs = [];
    if (!empty($_GET['editar_persona'])) {
        $qs['editar'] = (int)$_GET['editar_persona'];
    }
    $bq = trim((string)($_GET['busqueda'] ?? ''));
    if ($bq !== '') {
        $qs['busqueda'] = $bq;
    }
    $dn = trim((string)($_GET['dni'] ?? ''));
    if ($dn !== '' && $bq === '') {
        $qs['busqueda'] = $dn;
    }
    if ($qs !== []) {
        $dest .= '?' . http_build_query($qs);
    }
    header('Location: ' . $dest);
    exit;
}
$mostrar_tab_fichajes = (isset($_GET['tab']) && $_GET['tab'] === 'fichajes') || (isset($_GET['dni']) && $_GET['dni'] !== '');
$tab_duplicados = (isset($_GET['tab']) && $_GET['tab'] === 'duplicados');
$tab_informes = (isset($_GET['tab']) && $_GET['tab'] === 'informes');
$tab_categoria_no_coincide = (isset($_GET['tab']) && $_GET['tab'] === 'categoria_no_coincide');
$tab_exportar_torneo = (isset($_GET['tab']) && $_GET['tab'] === 'exportar_torneo');
$puede_cambiar_funcion_fichaje = esAdmin() || tienePermiso('fichaje');
/** Quien puede fichar suele poder cargar una persona nueva si el DNI no está en la base (no requiere ir a personas_admin). */
$puede_alta_persona_desde_fichaje = esAdmin() || tienePermiso('fichaje');
$tab_dniscan = (isset($_GET['tab']) && $_GET['tab'] === 'dniscan') || (isset($_GET['club_dniscan']) && (!isset($_GET['tab']) || $_GET['tab'] === ''));
$club_dniscan_id = isset($_GET['club_dniscan']) ? (int)$_GET['club_dniscan'] : 0;
$tab_rapido = (isset($_GET['tab']) && $_GET['tab'] === 'rapido') || (isset($_GET['club_id']) && (!isset($_GET['tab']) || $_GET['tab'] === ''));
$mostrar_cuadros = (!$tab_dniscan && !$tab_rapido && !$mostrar_tab_fichajes && !$tab_duplicados && !$tab_informes && !$tab_categoria_no_coincide && !$tab_exportar_torneo);
$club_rapido_id = isset($_GET['club_id']) ? (int)$_GET['club_id'] : 0;
$categoria_rapido_id = isset($_GET['categoria_id']) && $_GET['categoria_id'] !== '' ? (int)$_GET['categoria_id'] : null;
$funcion_fija_rapido = isset($_GET['funcion_fija']) && $_GET['funcion_fija'] === 'jugador';
$club_rapido_nombre = '';
$categoria_rapido_nombre = '';
if ($club_rapido_id && $tablas_ok) {
    $r = $db->query("SELECT nombre FROM clubes WHERE id = $club_rapido_id LIMIT 1");
    if ($r && $r->num_rows > 0) $club_rapido_nombre = $r->fetch_assoc()['nombre'];
}
if ($categoria_rapido_id && !empty($categorias)) {
    foreach ($categorias as $c) {
        if ((int)$c['id'] === $categoria_rapido_id) {
            $categoria_rapido_nombre = 'Categoría ' . (int)($c['año_nacimiento'] ?? 0);
            break;
        }
    }
}

// --- POST: Alta rápida de persona desde fichaje (DNI aún no cargado en el padrón)
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_persona_desde_fichaje'])) {
    if (!esAdmin() && !tienePermiso('fichaje')) {
        $mensaje = 'No tenés permiso para dar de alta personas.';
        $tipo_mensaje = 'danger';
    } else {
        $tid_post = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : $torneo_id;
        if ($tid_post <= 0) {
            $mensaje = 'Torneo no válido.';
            $tipo_mensaje = 'danger';
        } else {
            $nombre = trim($_POST['nombre'] ?? '');
            $apellido = trim($_POST['apellido'] ?? '');
            $dni = trim($_POST['dni'] ?? '');
            $fecha_nac = !empty($_POST['fecha_nacimiento']) ? $_POST['fecha_nacimiento'] : null;
            $email = trim($_POST['email'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $direccion = trim($_POST['direccion'] ?? '');
            $observaciones = trim($_POST['observaciones'] ?? '');
            $retorno = ($_POST['retorno_alta'] ?? '') === 'rapido' ? 'rapido' : 'fichajes';
            $club_ret = isset($_POST['club_retorno']) ? (int)$_POST['club_retorno'] : 0;
            $cat_ret = isset($_POST['categoria_retorno']) && $_POST['categoria_retorno'] !== '' ? (int)$_POST['categoria_retorno'] : null;
            $func_ret = isset($_POST['funcion_fija_retorno']) && $_POST['funcion_fija_retorno'] === 'jugador';

            if ($nombre === '' || $apellido === '' || $dni === '' || $fecha_nac === null || $fecha_nac === '') {
                $mensaje = 'Nombre, apellido, DNI y fecha de nacimiento son obligatorios.';
                $tipo_mensaje = 'danger';
            } else {
                $chk = $db->prepare("SELECT id FROM personas WHERE activo = 1 AND TRIM(COALESCE(dni,'')) = ? LIMIT 1");
                $chk->bind_param('s', $dni);
                $chk->execute();
                $ex = $chk->get_result();
                if ($ex && $ex->num_rows > 0) {
                    $mensaje = 'Ya existe una persona activa con ese DNI.';
                    $tipo_mensaje = 'warning';
                } else {
                    $stmt = $db->prepare('INSERT INTO personas (nombre, apellido, dni, fecha_nacimiento, email, telefono, direccion, observaciones) VALUES (?,?,?,?,?,?,?,?)');
                    $stmt->bind_param('ssssssss', $nombre, $apellido, $dni, $fecha_nac, $email, $telefono, $direccion, $observaciones);
                    if ($stmt->execute()) {
                        auditLog('alta', 'personas', $nombre . ' ' . $apellido . ' (DNI ' . $dni . ')', 'Alta desde fichaje');
                        $url = 'fichaje.php?torneo_id=' . $tid_post . '&dni=' . rawurlencode($dni);
                        if ($retorno === 'rapido' && $club_ret > 0) {
                            $url .= '&tab=rapido&club_id=' . $club_ret;
                            if ($cat_ret) {
                                $url .= '&categoria_id=' . $cat_ret;
                            }
                            if ($func_ret) {
                                $url .= '&funcion_fija=jugador';
                            }
                        } else {
                            $url .= '&tab=fichajes';
                        }
                        $url .= '&msg=persona_alta_ok';
                        header('Location: ' . $url);
                        exit;
                    }
                    $mensaje = 'Error al guardar: ' . $stmt->error;
                    $tipo_mensaje = 'danger';
                }
            }
        }
    }
}

// --- POST: Alta de fichaje (fichar en el torneo)
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar_fichaje'])) {
    $persona_id = (int)($_POST['persona_id'] ?? 0);
    $club_id = isset($_POST['club_id']) && $_POST['club_id'] !== '' ? (int)$_POST['club_id'] : null;
    $funcion = $_POST['funcion'] ?? '';
    $categoria_id = ($funcion === 'jugador' && !empty($_POST['categoria_id'])) ? (int)$_POST['categoria_id'] : null;
    $numero_camiseta = null;
    $observaciones = trim($_POST['observaciones_fichaje'] ?? '');
    if (!$persona_id || !in_array($funcion, array_keys($funciones))) {
        $mensaje = 'Seleccioná persona y función.';
        $tipo_mensaje = 'danger';
    } elseif ($funcion !== 'arbitro' && !$club_id) {
        $mensaje = 'Para esa función hay que elegir un club.';
        $tipo_mensaje = 'danger';
    } elseif ($funcion === 'arbitro') {
        $r = $db->query("SELECT id FROM fichajes_torneo WHERE torneo_id = $torneo_id AND persona_id = $persona_id AND funcion = 'arbitro' AND activo = 1 LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $mensaje = 'Esa persona ya está fichada como árbitro en este torneo.';
            $tipo_mensaje = 'danger';
        } else {
            $stmt = $db->prepare("INSERT INTO fichajes_torneo (torneo_id, persona_id, club_id, funcion, categoria_id, numero_camiseta, observaciones) VALUES (?,?,?,?,?,?,?)");
            $stmt->bind_param("iiisiss", $torneo_id, $persona_id, $club_id, $funcion, $categoria_id, $numero_camiseta, $observaciones);
            if ($stmt->execute()) {
                $ent = "Persona ID $persona_id como $funcion" . ($club_id ? " en club ID $club_id" : " (árbitro)");
                auditLog('alta', 'fichaje', $ent, "Torneo ID $torneo_id");
                $url = 'fichaje.php?torneo_id=' . $torneo_id;
                if (isset($_POST['origen_rapido']) && (int)$_POST['origen_rapido'] && isset($_POST['club_id']) && (int)$_POST['club_id'] > 0) {
                    $url .= '&tab=rapido&club_id=' . (int)$_POST['club_id'];
                    if ($funcion === 'jugador' && $categoria_id) $url .= '&categoria_id=' . $categoria_id;
                    $url .= '&msg=fichaje_agregado';
                } else {
                    $url .= '&msg=fichaje_agregado';
                }
                header('Location: ' . $url);
                exit;
            }
            $mensaje = 'Error al guardar: ' . $stmt->error;
            $tipo_mensaje = 'danger';
        }
    } else {
        // Solo impedir si ya está fichada en ESTE torneo en ESTE club con esta función (permite mismo jugador en otro club)
        $check = $db->prepare("SELECT id FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND club_id = ? AND funcion = ? AND activo = 1 LIMIT 1");
        $check->bind_param("iiis", $torneo_id, $persona_id, $club_id, $funcion);
        $check->execute();
        $existe = $check->get_result();
        if ($existe && $existe->num_rows > 0) {
            $mensaje = 'Esa persona ya está fichada en este torneo en ese club con esa función.';
            $tipo_mensaje = 'danger';
        } else {
        $stmt = $db->prepare("INSERT INTO fichajes_torneo (torneo_id, persona_id, club_id, funcion, categoria_id, numero_camiseta, observaciones) VALUES (?,?,?,?,?,?,?)");
        $stmt->bind_param("iiisiss", $torneo_id, $persona_id, $club_id, $funcion, $categoria_id, $numero_camiseta, $observaciones);
        if ($stmt->execute()) {
            $ent = "Persona ID $persona_id como $funcion en club ID $club_id";
            auditLog('alta', 'fichaje', $ent, "Torneo ID $torneo_id");
            $url = 'fichaje.php?torneo_id=' . $torneo_id;
            if (isset($_POST['origen_rapido']) && (int)$_POST['origen_rapido'] && isset($_POST['club_id']) && (int)$_POST['club_id'] > 0) {
                $url .= '&tab=rapido&club_id=' . (int)$_POST['club_id'];
                if ($funcion === 'jugador' && $categoria_id) $url .= '&categoria_id=' . $categoria_id;
                if ($funcion === 'jugador') $url .= '&funcion_fija=jugador';
                $url .= '&msg=fichaje_agregado';
            } else {
                $url .= '&msg=fichaje_agregado';
            }
            header('Location: ' . $url);
            exit;
        }
        $err = $stmt->error;
        if (strpos($err, 'unique_torneo_persona_funcion') !== false || strpos($err, 'Duplicate') !== false) {
            $mensaje = 'Esa persona ya está fichada en este torneo en ese club con esa función. Si querés ficharla en OTRO club, elegí ese club en el formulario y enviá de nuevo. Si ya elegiste otro club y sigue fallando, <a href="corregir_fichaje_unique.php">ejecutá esta corrección en la base de datos</a>.';
        } else {
            $mensaje = 'Error al guardar: ' . $err;
        }
        $tipo_mensaje = 'danger';
        }
    }
}

// --- POST: Fichar desde escaneo DNI (tab DNI x club)
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fichar_desde_dniscan'])) {
    $persona_id = (int)($_POST['persona_id'] ?? 0);
    $club_id = isset($_POST['club_id']) ? (int)$_POST['club_id'] : 0;
    $funcion = $_POST['funcion'] ?? '';
    $categoria_id = ($funcion === 'jugador' && !empty($_POST['categoria_id'])) ? (int)$_POST['categoria_id'] : null;
    if ($persona_id === 0 && !empty($_POST['dni_nuevo']) && !empty($_POST['nombre_nuevo']) && !empty($_POST['apellido_nuevo']) && !empty($_POST['fecha_nac_nuevo'])) {
        $stmt_ins = $db->prepare("INSERT INTO personas (nombre, apellido, dni, fecha_nacimiento, email, telefono, direccion, observaciones) VALUES (?,?,?,?,?,?,?,?)");
        $nom = trim($_POST['nombre_nuevo']);
        $ape = trim($_POST['apellido_nuevo']);
        $dni = trim($_POST['dni_nuevo']);
        $fn = $_POST['fecha_nac_nuevo'] ?: null;
        $e = $t = $d = $o = '';
        $stmt_ins->bind_param("ssssssss", $nom, $ape, $dni, $fn, $e, $t, $d, $o);
        if ($stmt_ins->execute()) $persona_id = $db->getLastInsertId();
    }
    // Guardar foto si vino en el formulario
    if ($persona_id && !empty($_POST['foto_base64']) && preg_match('/^data:image\/(\w+);base64,/', $_POST['foto_base64'])) {
        $dat = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $_POST['foto_base64']));
        if ($dat && strlen($dat) > 0 && function_exists('imagecreatefromstring')) {
            $dir = __DIR__ . '/uploads/personas';
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $img = @imagecreatefromstring($dat);
            if ($img) {
                $w = imagesx($img); $h = imagesy($img);
                $max = 300;
                if ($w > $max || $h > $max) {
                    $rw = $w > $h ? $max : (int)($w * $max / $h);
                    $rh = $h > $w ? $max : (int)($h * $max / $w);
                    $thumb = imagecreatetruecolor($rw, $rh);
                    if ($thumb && imagecopyresampled($thumb, $img, 0, 0, 0, 0, $rw, $rh, $w, $h)) {
                        imagedestroy($img);
                        $img = $thumb;
                    }
                }
                $ruta = 'uploads/personas/' . $persona_id . '.jpg';
                $path_full = __DIR__ . '/' . $ruta;
                $ok = false;
                if (function_exists('imagewebp')) {
                    $ruta = 'uploads/personas/' . $persona_id . '.webp';
                    $path_full = __DIR__ . '/' . $ruta;
                    $ok = imagewebp($img, $path_full, 82);
                }
                if (!$ok) {
                    $ruta = 'uploads/personas/' . $persona_id . '.jpg';
                    $path_full = __DIR__ . '/' . $ruta;
                    $ok = imagejpeg($img, $path_full, 82);
                }
                if ($ok) {
                    $st = $db->prepare("UPDATE personas SET foto = ? WHERE id = ?");
                    $st->bind_param("si", $ruta, $persona_id);
                    $st->execute();
                }
                imagedestroy($img);
            }
        }
    }
    if ($persona_id && $club_id && in_array($funcion, ['jugador','delegado','representante'])) {
        $check = $db->prepare("SELECT id FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND club_id = ? AND funcion = ? AND activo = 1 LIMIT 1");
        $check->bind_param("iiis", $torneo_id, $persona_id, $club_id, $funcion);
        $check->execute();
        $ex = $check->get_result();
        if ($ex && $ex->num_rows > 0) {
            $mensaje = 'Esa persona ya está fichada con esa función en este club.';
            $tipo_mensaje = 'danger';
        } else {
            $stmt = $db->prepare("INSERT INTO fichajes_torneo (torneo_id, persona_id, club_id, funcion, categoria_id, numero_camiseta, observaciones) VALUES (?,?,?,?,?,?,?)");
            $nc = null;
            $obs = '';
            $stmt->bind_param("iiisiss", $torneo_id, $persona_id, $club_id, $funcion, $categoria_id, $nc, $obs);
            if ($stmt->execute()) {
                auditLog('alta', 'fichaje', "Persona ID $persona_id - Club ID $club_id - $funcion (DNI scan)", "Torneo ID $torneo_id");
                header('Location: fichaje.php?torneo_id=' . $torneo_id . '&tab=dniscan&club_dniscan=' . $club_id . '&msg=fichaje_agregado');
                exit;
            }
            $mensaje = 'Error al fichar: ' . $stmt->error;
            $tipo_mensaje = 'danger';
        }
    }
}

// --- POST: Borrar fichaje
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrar_fichaje'])) {
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $r_bf = $db->query("SELECT f.id, p.nombre, p.apellido, c.nombre as club_nom, f.funcion FROM fichajes_torneo f INNER JOIN personas p ON f.persona_id = p.id LEFT JOIN clubes c ON f.club_id = c.id WHERE f.id = $id LIMIT 1");
        $ent_bf = "Fichaje ID $id";
        if ($r_bf && $r_bf->num_rows > 0) {
            $row_bf = $r_bf->fetch_assoc();
            $ent_bf = $row_bf['nombre'] . ' ' . $row_bf['apellido'] . ' - ' . ($row_bf['club_nom'] ?? 'árbitro') . ' (' . $row_bf['funcion'] . ')';
        }
        if ($db->query("DELETE FROM fichajes_torneo WHERE id = $id")) {
            auditLog('baja', 'fichaje', $ent_bf, "Torneo ID $torneo_id");
            $url = 'fichaje.php?torneo_id=' . $torneo_id . '&msg=fichaje_borrado';
            if (!empty($_POST['tab_volver']) && $_POST['tab_volver'] === 'duplicados') $url .= '&tab=duplicados';
            header('Location: ' . $url);
            exit;
        }
    }
}

// --- POST: Cambiar función (y club / categoría) de un fichaje existente
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_funcion_fichaje'])) {
    require_once __DIR__ . '/includes/fichaje_cambiar_funcion_post.php';
    if (fichaje_procesar_cambiar_funcion_post($db, $torneo_id, $funciones, $mensaje, $tipo_mensaje)) {
        $redirect_dni = trim((string)($_POST['redirect_dni'] ?? ''));
        $url = 'fichaje.php?torneo_id=' . $torneo_id . '&tab=fichajes&msg=funcion_actualizada';
        if ($redirect_dni !== '') {
            $url .= '&dni=' . rawurlencode($redirect_dni);
        }
        header('Location: ' . $url);
        exit;
    }
}

// --- POST: Inhabilitar fichaje (solo para duplicados: marca activo=0 para ese club en este torneo)
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inhabilitar_fichaje'])) {
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $r_inf = $db->query("SELECT f.id, f.torneo_id, f.persona_id, f.club_id, p.nombre, p.apellido, c.nombre as club_nom FROM fichajes_torneo f INNER JOIN personas p ON f.persona_id = p.id LEFT JOIN clubes c ON f.club_id = c.id WHERE f.id = $id AND f.funcion = 'jugador' LIMIT 1");
        if ($r_inf && $r_inf->num_rows > 0) {
            $row_inf = $r_inf->fetch_assoc();
            if ($db->query("UPDATE fichajes_torneo SET activo = 0 WHERE id = $id")) {
                auditLog('modificacion', 'fichaje', $row_inf['nombre'] . ' ' . $row_inf['apellido'] . ' - ' . ($row_inf['club_nom'] ?? '') . ' (inhabilitado para este club)', "Torneo ID $torneo_id");
                $url = 'fichaje.php?torneo_id=' . $torneo_id . '&tab=duplicados&msg=fichaje_inhabilitado';
                header('Location: ' . $url);
                exit;
            }
        }
    }
}

// --- POST: Rehabilitar fichaje (volver a activo=1 en duplicados)
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rehabilitar_fichaje'])) {
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $r_ref = $db->query("SELECT f.id, f.persona_id, p.nombre, p.apellido, c.nombre as club_nom FROM fichajes_torneo f INNER JOIN personas p ON f.persona_id = p.id LEFT JOIN clubes c ON f.club_id = c.id WHERE f.id = $id AND f.funcion = 'jugador' LIMIT 1");
        if ($r_ref && $r_ref->num_rows > 0 && $db->query("UPDATE fichajes_torneo SET activo = 1 WHERE id = $id")) {
            $url = 'fichaje.php?torneo_id=' . $torneo_id . '&tab=duplicados&msg=fichaje_rehabilitado';
            header('Location: ' . $url);
            exit;
        }
    }
}

// --- POST: Copiar fichajes completos de un torneo a otro (incluye accesos de delegados/árbitros)
if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['copiar_fichajes_torneo'])) {
    if (!esAdmin() && !tienePermiso('fichaje')) {
        $mensaje = 'No tenés permiso para copiar fichajes entre torneos.';
        $tipo_mensaje = 'danger';
    } else {
        try {
            $torneo_origen = (int)($_POST['torneo_origen_id'] ?? 0);
            $torneo_destino = (int)($_POST['torneo_destino_id'] ?? 0);
            if ($torneo_origen <= 0 || $torneo_destino <= 0) {
                $mensaje = 'Elegí torneo de origen y torneo de destino.';
                $tipo_mensaje = 'danger';
            } elseif ($torneo_origen === $torneo_destino) {
                $mensaje = 'El torneo de origen y el de destino tienen que ser distintos.';
                $tipo_mensaje = 'warning';
            } elseif (empty($_POST['confirmar_copia_torneo'])) {
                $mensaje = 'Tenés que confirmar la copia para continuar.';
                $tipo_mensaje = 'warning';
            } else {
                $ids_torneo = [];
                foreach ($torneos as $t) $ids_torneo[(int)$t['id']] = true;
                if (empty($ids_torneo[$torneo_origen]) || empty($ids_torneo[$torneo_destino])) {
                    $mensaje = 'Torneo de origen o destino no válido.';
                    $tipo_mensaje = 'danger';
                } else {
                $r_col_liga = $db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fichajes_torneo' AND COLUMN_NAME = 'liga_arbitro_id' LIMIT 1");
                $tiene_liga_arbitro = ($r_col_liga && $r_col_liga->num_rows > 0);
                $r_tab_acc = $db->query("SHOW TABLES LIKE 'accesos_delegados'");
                $tiene_tabla_accesos = ($r_tab_acc && $r_tab_acc->num_rows > 0);

                $stmt_src = $db->prepare("SELECT id, persona_id, club_id, funcion, categoria_id, numero_camiseta, observaciones" . ($tiene_liga_arbitro ? ", liga_arbitro_id" : "") . " FROM fichajes_torneo WHERE torneo_id = ? AND activo = 1");
                $stmt_src->bind_param("i", $torneo_origen);
                $stmt_src->execute();
                $res_src = $stmt_src->get_result();
                $filas = [];
                if ($res_src) while ($row = $res_src->fetch_assoc()) $filas[] = $row;

                if (empty($filas)) {
                    $mensaje = 'No hay fichajes activos en el torneo de origen para copiar.';
                    $tipo_mensaje = 'info';
                } else {
                    $sql_ins = $tiene_liga_arbitro
                        ? "INSERT INTO fichajes_torneo (torneo_id, persona_id, club_id, funcion, liga_arbitro_id, categoria_id, numero_camiseta, observaciones, activo) VALUES (?,?,?,?,?,?,?,?,1)"
                        : "INSERT INTO fichajes_torneo (torneo_id, persona_id, club_id, funcion, categoria_id, numero_camiseta, observaciones, activo) VALUES (?,?,?,?,?,?,?,1)";
                    $stmt_ins = $db->prepare($sql_ins);
                    $stmt_dup = $db->prepare("SELECT id, activo FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND funcion = ? AND (club_id <=> ?) LIMIT 1");
                    $stmt_react = $tiene_liga_arbitro
                        ? $db->prepare("UPDATE fichajes_torneo SET activo = 1, liga_arbitro_id = ?, categoria_id = ?, numero_camiseta = ?, observaciones = ? WHERE id = ? AND torneo_id = ?")
                        : $db->prepare("UPDATE fichajes_torneo SET activo = 1, categoria_id = ?, numero_camiseta = ?, observaciones = ? WHERE id = ? AND torneo_id = ?");

                    $stmt_acc_sel_src = $tiene_tabla_accesos ? $db->prepare("SELECT pin_hash, activo FROM accesos_delegados WHERE fichaje_id = ? LIMIT 1") : null;
                    $stmt_acc_sel_dst = $tiene_tabla_accesos ? $db->prepare("SELECT id FROM accesos_delegados WHERE fichaje_id = ? LIMIT 1") : null;
                    $stmt_acc_ins = $tiene_tabla_accesos ? $db->prepare("INSERT INTO accesos_delegados (fichaje_id, pin_hash, activo) VALUES (?, ?, ?)") : null;
                    $stmt_acc_upd = $tiene_tabla_accesos ? $db->prepare("UPDATE accesos_delegados SET pin_hash = ?, activo = ? WHERE fichaje_id = ?") : null;

                    $conn = $db->getConnection();
                    $conn->begin_transaction();
                    $copiados = 0;
                    $saltados = 0;
                    $accesos_copiados = 0;
                    $error_copia = '';

                    foreach ($filas as $f) {
                        $fichaje_id_origen = (int)$f['id'];
                        $pid = (int)$f['persona_id'];
                        $club_id = isset($f['club_id']) && $f['club_id'] !== null && $f['club_id'] !== '' ? (int)$f['club_id'] : null;
                        $funcion = (string)$f['funcion'];
                        $cat_id = isset($f['categoria_id']) && $f['categoria_id'] !== null && $f['categoria_id'] !== '' ? (int)$f['categoria_id'] : null;
                        $num_cam = isset($f['numero_camiseta']) && $f['numero_camiseta'] !== null && $f['numero_camiseta'] !== '' ? (int)$f['numero_camiseta'] : null;
                        $obs = isset($f['observaciones']) ? (string)$f['observaciones'] : '';
                        $liga_id = $tiene_liga_arbitro && isset($f['liga_arbitro_id']) && $f['liga_arbitro_id'] !== null && $f['liga_arbitro_id'] !== '' ? (int)$f['liga_arbitro_id'] : null;

                        $stmt_dup->bind_param("iisi", $torneo_destino, $pid, $funcion, $club_id);
                        if (!$stmt_dup->execute()) { $error_copia = $stmt_dup->error; break; }
                        $rdup = $stmt_dup->get_result();

                        $fichaje_id_destino = 0;
                        if ($rdup && $rdup->num_rows > 0) {
                            $dup = $rdup->fetch_assoc();
                            $fichaje_id_destino = (int)$dup['id'];
                            if ((int)$dup['activo'] === 1) {
                                $saltados++;
                                continue;
                            }
                            if ($tiene_liga_arbitro) {
                                $stmt_react->bind_param("iiisii", $liga_id, $cat_id, $num_cam, $obs, $fichaje_id_destino, $torneo_destino);
                            } else {
                                $stmt_react->bind_param("iisii", $cat_id, $num_cam, $obs, $fichaje_id_destino, $torneo_destino);
                            }
                            if (!$stmt_react->execute()) { $error_copia = $stmt_react->error; break; }
                            $copiados++;
                        } else {
                            if ($tiene_liga_arbitro) {
                                $stmt_ins->bind_param("iiisiiis", $torneo_destino, $pid, $club_id, $funcion, $liga_id, $cat_id, $num_cam, $obs);
                            } else {
                                $stmt_ins->bind_param("iiisiss", $torneo_destino, $pid, $club_id, $funcion, $cat_id, $num_cam, $obs);
                            }
                            if (!$stmt_ins->execute()) { $error_copia = $stmt_ins->error; break; }
                            $fichaje_id_destino = (int)$db->getLastInsertId();
                            $copiados++;
                        }

                        if ($tiene_tabla_accesos && $stmt_acc_sel_src && $stmt_acc_sel_dst && $stmt_acc_ins && $stmt_acc_upd && $fichaje_id_origen > 0 && $fichaje_id_destino > 0) {
                            $stmt_acc_sel_src->bind_param("i", $fichaje_id_origen);
                            if (!$stmt_acc_sel_src->execute()) { $error_copia = $stmt_acc_sel_src->error; break; }
                            $racc_src = $stmt_acc_sel_src->get_result();
                            if ($racc_src && $racc_src->num_rows > 0) {
                                $acc_src = $racc_src->fetch_assoc();
                                $pin_hash = $acc_src['pin_hash'];
                                $acc_activo = isset($acc_src['activo']) ? (int)$acc_src['activo'] : 1;

                                $stmt_acc_sel_dst->bind_param("i", $fichaje_id_destino);
                                if (!$stmt_acc_sel_dst->execute()) { $error_copia = $stmt_acc_sel_dst->error; break; }
                                $racc_dst = $stmt_acc_sel_dst->get_result();
                                if ($racc_dst && $racc_dst->num_rows > 0) {
                                    $stmt_acc_upd->bind_param("sii", $pin_hash, $acc_activo, $fichaje_id_destino);
                                    if (!$stmt_acc_upd->execute()) { $error_copia = $stmt_acc_upd->error; break; }
                                } else {
                                    $stmt_acc_ins->bind_param("isi", $fichaje_id_destino, $pin_hash, $acc_activo);
                                    if (!$stmt_acc_ins->execute()) { $error_copia = $stmt_acc_ins->error; break; }
                                }
                                $accesos_copiados++;
                            }
                        }
                    }

                    if ($error_copia !== '') {
                        $conn->rollback();
                        $mensaje = 'Error al copiar fichajes: ' . htmlspecialchars($error_copia, ENT_QUOTES, 'UTF-8');
                        $tipo_mensaje = 'danger';
                    } else {
                        $conn->commit();
                        auditLog('alta', 'fichaje', "Copia torneo $torneo_origen → $torneo_destino: $copiados fichajes copiados/reactivados, $saltados omitidos, $accesos_copiados accesos copiados", "Torneo destino ID $torneo_destino");
                        header('Location: fichaje.php?torneo_id=' . $torneo_destino . '&tab=exportar_torneo&msg=copiar_ok&copiados=' . $copiados . '&saltados=' . $saltados . '&accesos=' . $accesos_copiados);
                        exit;
                    }
                }
            }
            }
        } catch (Throwable $e) {
            $mensaje = 'Error al copiar fichajes: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
            $tipo_mensaje = 'danger';
        }
    }
}

// Mensajes por GET
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'copiar_ok') {
        $cop = (int)($_GET['copiados'] ?? 0);
        $sal = (int)($_GET['saltados'] ?? 0);
        $acc = (int)($_GET['accesos'] ?? 0);
        $mensaje = 'Copia finalizada: ' . $cop . ' fichaje(s) copiado(s) / reactivado(s).';
        if ($sal > 0) $mensaje .= ' Omitidos: ' . $sal . ' (ya activos en destino).';
        $mensaje .= ' Accesos copiados/actualizados: ' . $acc . '.';
        $tipo_mensaje = 'success';
    } else {
        $m = ['persona_alta_ok' => 'Persona cargada. Ya podés ficharla.', 'fichaje_agregado' => 'Fichaje agregado.', 'fichaje_borrado' => 'Fichaje eliminado.', 'fichaje_inhabilitado' => 'Fichaje marcado como inhabilitado para ese club.', 'fichaje_rehabilitado' => 'Fichaje rehabilitado para ese club.', 'funcion_actualizada' => 'Función del fichaje actualizada.'];
        if (isset($m[$_GET['msg']])) { $mensaje = $m[$_GET['msg']]; $tipo_mensaje = 'success'; }
    }
}

// Listar clubes y categorías
$clubes = [];
$categorias = [];
if ($tablas_ok) {
    $r = $db->query("SELECT id, nombre FROM clubes WHERE activo = 1 ORDER BY nombre");
    if ($r) while ($row = $r->fetch_assoc()) $clubes[] = $row;
    $r = $db->query("SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
    if ($r) while ($row = $r->fetch_assoc()) $categorias[] = $row;
}

// Cantidad de fichajes activos por torneo (para pestaña Exportar)
$fichajes_activos_por_torneo = [];
if ($tablas_ok) {
    $rc = $db->query("SELECT torneo_id, COUNT(*) AS c FROM fichajes_torneo WHERE activo = 1 GROUP BY torneo_id");
    if ($rc) {
        while ($row = $rc->fetch_assoc()) {
            $fichajes_activos_por_torneo[(int)$row['torneo_id']] = (int)$row['c'];
        }
    }
}

// Listar fichajes del torneo: informes/export necesitan todo; pestaña "Fichaje individual" solo si hay búsqueda
$fichajes = [];
$necesita_cargar_informes = $tab_informes || $tab_categoria_no_coincide || (isset($_GET['export_informe']) && $_GET['export_informe'] !== '') || isset($_GET['export_categoria_no_coincide_xlsx']);
$sql_fichajes_base = "SELECT f.*, p.nombre as persona_nombre, p.apellido as persona_apellido, p.dni as persona_dni, p.fecha_nacimiento as persona_fecha_nacimiento,
            c.nombre as club_nombre, cat.año_nacimiento as categoria_año
            FROM fichajes_torneo f
            INNER JOIN personas p ON f.persona_id = p.id
            LEFT JOIN clubes c ON f.club_id = c.id
            LEFT JOIN categorias cat ON f.categoria_id = cat.id
            WHERE f.torneo_id = ? AND f.activo = 1";
$order_fichajes = ' ORDER BY f.funcion, p.apellido, p.nombre';
if ($tablas_ok && $torneo_id) {
    if ($necesita_cargar_informes) {
        $stmt = $db->prepare($sql_fichajes_base . $order_fichajes);
        $stmt->bind_param('i', $torneo_id);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r) {
            while ($row = $r->fetch_assoc()) {
                $fichajes[] = $row;
            }
        }
    } elseif ($mostrar_tab_fichajes && $busqueda_fichajes !== '') {
        $like1 = '%' . $busqueda_fichajes . '%';
        $like2 = $like1;
        $like3 = $like1;
        $like4 = $like1;
        $sql_filtrado = $sql_fichajes_base
            . ' AND (p.apellido LIKE ? OR p.nombre LIKE ? OR p.dni LIKE ? OR c.nombre LIKE ?)' . $order_fichajes;
        $stmt = $db->prepare($sql_filtrado);
        $stmt->bind_param('issss', $torneo_id, $like1, $like2, $like3, $like4);
        $stmt->execute();
        $r = $stmt->get_result();
        if ($r) {
            while ($row = $r->fetch_assoc()) {
                $fichajes[] = $row;
            }
        }
    }
}

// Informes del torneo: analizar fichados actuales y datos de personas
$informe_errores = [];
$informe_faltantes = [];
$informe_omitidos = [];      // jugadores fichados en más de un club
$informe_categoria_no_coincide = [];

if (!function_exists('fichaje_omitido_club_grupo')) {
    function fichaje_omitido_club_grupo($o) {
        $clubs = isset($o['clubs']) && is_array($o['clubs']) ? $o['clubs'] : [];
        return !empty($clubs) ? (string)$clubs[0] : '(Sin club)';
    }
}

if (!function_exists('fichaje_ordenar_omitidos_por_club')) {
    function fichaje_ordenar_omitidos_por_club($omitidos) {
        usort($omitidos, function($a, $b) {
            $ca = fichaje_omitido_club_grupo($a);
            $cb = fichaje_omitido_club_grupo($b);
            $cmp = strcasecmp($ca, $cb);
            if ($cmp !== 0) return $cmp;
            return strcasecmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
        });
        return $omitidos;
    }
}
if ($tablas_ok && $torneo_id && $necesita_cargar_informes && !empty($fichajes)) {
    $categoria_mas_chica_anio = !empty($categorias) ? max(array_map(function($c) { return (int)($c['año_nacimiento'] ?? 0); }, $categorias)) : null;
    $cont_sin_dni = 0;
    $cont_sin_fecha = 0;
    $personas_omitidos = []; // persona_id => [ clubs ]
    foreach ($fichajes as $f) {
        $dni = trim((string)($f['persona_dni'] ?? ''));
        $fecha_nac = isset($f['persona_fecha_nacimiento']) && $f['persona_fecha_nacimiento'] !== null && $f['persona_fecha_nacimiento'] !== '' ? $f['persona_fecha_nacimiento'] : null;
        $cat_anio = isset($f['categoria_año']) && $f['categoria_año'] !== null ? (int)$f['categoria_año'] : null;
        $sin_dni = ($dni === '');
        $sin_fecha = ($fecha_nac === null);
        if ($sin_dni) $cont_sin_dni++;
        if ($sin_fecha) $cont_sin_fecha++;
        // Faltantes: fichados con dato faltante (DNI o fecha nac.)
        if ($sin_dni || $sin_fecha) {
            $falt = [];
            if ($sin_dni) $falt[] = 'DNI';
            if ($sin_fecha) $falt[] = 'Fecha de nacimiento';
            $informe_faltantes[] = [
                'id' => (int)$f['id'],
                'persona_id' => (int)$f['persona_id'],
                'dni' => $dni ?: '-',
                'apellido' => (string)($f['persona_apellido'] ?? ''),
                'nombre' => (string)($f['persona_nombre'] ?? ''),
                'club_nombre' => (string)($f['club_nombre'] ?? 'Árbitro'),
                'funcion' => (string)($f['funcion'] ?? ''),
                'categoria_donde' => $cat_anio !== null ? (string)$cat_anio : ucfirst($f['funcion'] ?? ''),
                'faltantes' => $falt
            ];
        }
        // Jugadores con categoría que no coincide con fecha de nacimiento
        if (isset($f['funcion']) && $f['funcion'] === 'jugador' && $cat_anio !== null) {
            $anio_nac = $fecha_nac ? (int)date('Y', strtotime($fecha_nac)) : null;
            $permite_un_anio_menor_en_cat_mas_chica = (
                $anio_nac !== null
                && $categoria_mas_chica_anio !== null
                && $cat_anio === (int)$categoria_mas_chica_anio
                && $anio_nac === ((int)$cat_anio + 1)
            );
            if (($anio_nac === null || $anio_nac !== $cat_anio) && !$permite_un_anio_menor_en_cat_mas_chica) {
                $informe_categoria_no_coincide[] = [
                    'persona_id' => (int)$f['persona_id'],
                    'dni' => $dni ?: '-',
                    'apellido' => (string)($f['persona_apellido'] ?? ''),
                    'nombre' => (string)($f['persona_nombre'] ?? ''),
                    'club_nombre' => (string)($f['club_nombre'] ?? ''),
                    'categoria_donde' => (string)$cat_anio,
                    'fecha_nac' => $fecha_nac ? $fecha_nac : 'Sin fecha',
                    'anio_categoria' => $cat_anio,
                    'es_categoria_mas_chica' => ($categoria_mas_chica_anio !== null && $cat_anio === $categoria_mas_chica_anio)
                ];
            }
        }
        // Omitidos: jugadores fichados en más de un club (agrupar por persona_id)
        if (isset($f['funcion']) && $f['funcion'] === 'jugador' && isset($f['club_id']) && $f['club_id'] !== null) {
            $pid = (int)$f['persona_id'];
            if (!isset($personas_omitidos[$pid])) $personas_omitidos[$pid] = ['clubs' => [], 'nombre' => trim(($f['persona_apellido'] ?? '') . ', ' . ($f['persona_nombre'] ?? '')), 'dni' => $dni ?: '-'];
            $club_nom = (string)($f['club_nombre'] ?? '');
            if ($club_nom !== '' && !in_array($club_nom, $personas_omitidos[$pid]['clubs'])) $personas_omitidos[$pid]['clubs'][] = $club_nom;
        }
    }
    if ($cont_sin_dni > 0) $informe_errores[] = $cont_sin_dni . ' persona(s) fichada(s) con DNI vacío.';
    if ($cont_sin_fecha > 0) $informe_errores[] = $cont_sin_fecha . ' persona(s) fichada(s) sin fecha de nacimiento.';
    foreach ($personas_omitidos as $pid => $dat) {
        if (count($dat['clubs']) > 1) {
            $informe_omitidos[] = [
                'persona_id' => $pid,
                'dni' => $dat['dni'],
                'nombre' => $dat['nombre'],
                'clubs' => $dat['clubs']
            ];
        }
    }
    if (!empty($informe_categoria_no_coincide)) {
        $informe_errores[] = count($informe_categoria_no_coincide) . ' jugador(es) con categoría que no coincide con su fecha de nacimiento.';
    }
    if (!empty($informe_omitidos)) {
        $informe_omitidos = fichaje_ordenar_omitidos_por_club($informe_omitidos);
    }
}

// Exportar informes a Excel (CSV) desde la pestaña Informes
if ($tab_informes && $tablas_ok && $torneo_id && isset($_GET['export_informe'])) {
    $tipo_export = $_GET['export_informe'];
    if ($tipo_export === 'omitidos') {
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

            $omitidos_export = fichaje_ordenar_omitidos_por_club($informe_omitidos);
            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Omitidos');
            $sheet->fromArray(['DNI', 'Apellido, Nombre', 'Clubs donde está fichado'], null, 'A1');
            $sheet->getStyle('A1:C1')->getFont()->setBold(true);
            $sheet->getStyle('A1:C1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFEFEFEF');

            $row = 2;
            $club_actual = null;
            foreach ($omitidos_export as $o) {
                $club_grupo = fichaje_omitido_club_grupo($o);
                if ($club_grupo !== $club_actual) {
                    $club_actual = $club_grupo;
                    $sheet->setCellValue('A' . $row, 'Club: ' . $club_actual);
                    $sheet->mergeCells("A{$row}:C{$row}");
                    $sheet->getStyle("A{$row}:C{$row}")->getFont()->setBold(true);
                    $sheet->getStyle("A{$row}:C{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFD9E1F2');
                    $row++;
                }
                $sheet->fromArray([
                    $o['dni'],
                    $o['nombre'],
                    implode(', ', $o['clubs']),
                ], null, 'A' . $row);
                $row++;
            }
            foreach (range('A', 'C') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

            $filename = 'fichajes_duplicados_torneo_' . $torneo_id . '_' . date('Ymd_His') . '.xlsx';
            if (ob_get_length()) @ob_clean();
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"');
            header('Cache-Control: max-age=0');
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        } catch (Throwable $e) {
            if (ob_get_length()) @ob_clean();
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'No se pudo generar el Excel (.xlsx): ' . $e->getMessage();
        }
        error_reporting($prev_reporting);
        @ini_set('display_errors', (string)$prev_display_errors);
        exit;
    } else {
        header('Content-Type: text/csv; charset=UTF-8');
        $nombre_base = 'informe_' . $tipo_export;
        header('Content-Disposition: attachment; filename="' . $nombre_base . '_torneo_' . $torneo_id . '_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        if ($out) {
            // BOM para que Excel detecte UTF-8
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            $sep = ';';
            if ($tipo_export === 'faltantes') {
                fputcsv($out, ['DNI / Ident.', 'Apellido', 'Nombre', 'Club', 'Función / Categoría', 'Datos faltantes'], $sep);
                foreach ($informe_faltantes as $f) {
                    fputcsv($out, [
                        $f['dni'],
                        $f['apellido'],
                        $f['nombre'],
                        $f['club_nombre'],
                        $f['categoria_donde'],
                        implode(', ', $f['faltantes']),
                    ], $sep);
                }
            } elseif ($tipo_export === 'categoria_no_coincide') {
                fputcsv($out, ['DNI', 'Apellido', 'Nombre', 'Club', 'Categoría (fichado)', 'Fecha nac.'], $sep);
                foreach ($informe_categoria_no_coincide as $j) {
                    fputcsv($out, [
                        $j['dni'],
                        $j['apellido'],
                        $j['nombre'],
                        $j['club_nombre'],
                        $j['categoria_donde'],
                        $j['fecha_nac'],
                    ], $sep);
                }
            }
            fclose($out);
        }
        exit;
    }
}

// Listado aparte: Categoría no coincide (ordenado por club) a Excel .xlsx
if ($tablas_ok && $torneo_id && isset($_GET['export_categoria_no_coincide_xlsx'])) {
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

        $listado_cat = $informe_categoria_no_coincide;
        usort($listado_cat, function($a, $b) {
            $ca = (string)($a['club_nombre'] ?? '');
            $cb = (string)($b['club_nombre'] ?? '');
            $cmp = strcasecmp($ca, $cb);
            if ($cmp !== 0) return $cmp;
            $cmp = strcasecmp((string)($a['apellido'] ?? ''), (string)($b['apellido'] ?? ''));
            if ($cmp !== 0) return $cmp;
            return strcasecmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
        });

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Categoria no coincide');

        $row = 1;
        $club_actual = null;
        foreach ($listado_cat as $j) {
            $club = (string)($j['club_nombre'] ?? '');
            if ($club !== $club_actual) {
                $club_actual = $club;
                $sheet->setCellValue('A' . $row, 'Club: ' . ($club_actual !== '' ? $club_actual : '(Sin club)'));
                $sheet->mergeCells("A{$row}:F{$row}");
                $sheet->getStyle("A{$row}:F{$row}")->getFont()->setBold(true);
                $sheet->getStyle("A{$row}:F{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFD9E1F2');
                $sheet->getStyle("A{$row}:F{$row}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $row++;
                $sheet->fromArray(['DNI', 'Apellido', 'Nombre', 'Club', 'Categoría (fichado)', 'Fecha nac.'], null, 'A' . $row);
                $sheet->getStyle("A{$row}:F{$row}")->getFont()->setBold(true);
                $sheet->getStyle("A{$row}:F{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFF5F5F5');
                $row++;
            }
            $sheet->fromArray([
                (string)($j['dni'] ?? ''),
                (string)($j['apellido'] ?? ''),
                (string)($j['nombre'] ?? ''),
                $club,
                (string)($j['categoria_donde'] ?? ''),
                (string)($j['fecha_nac'] ?? ''),
            ], null, 'A' . $row);
            $row++;
        }
        foreach (range('A', 'F') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        $filename = 'categoria_no_coincide_torneo_' . $torneo_id . '_' . date('Ymd_His') . '.xlsx';
        if (ob_get_length()) @ob_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
    } catch (Throwable $e) {
        if (ob_get_length()) @ob_clean();
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'No se pudo generar el Excel (.xlsx): ' . $e->getMessage();
    }
    error_reporting($prev_reporting);
    @ini_set('display_errors', (string)$prev_display_errors);
    exit;
}

// Categoría por defecto en fichaje: la que coincide con el año de nacimiento de la persona
// En la categoría más chica (ej. 2020) también se permiten un año más chicos: 2021 → categoría 2020
$categoria_por_defecto_id = null;
if (!empty($persona_para_fichar['fecha_nacimiento']) && !empty($categorias)) {
    $año_nac = (int) date('Y', strtotime($persona_para_fichar['fecha_nacimiento']));
    $años_cat = array_map(function($c) { return (int)($c['año_nacimiento'] ?? 0); }, $categorias);
    $año_max_cat = !empty($años_cat) ? max($años_cat) : null;
    foreach ($categorias as $c) {
        if ((int)($c['año_nacimiento'] ?? 0) === $año_nac) {
            $categoria_por_defecto_id = (int) $c['id'];
            break;
        }
    }
    if ($categoria_por_defecto_id === null && $año_max_cat !== null && $año_nac === $año_max_cat + 1) {
        foreach ($categorias as $c) {
            if ((int)($c['año_nacimiento'] ?? 0) === $año_max_cat) {
                $categoria_por_defecto_id = (int) $c['id'];
                break;
            }
        }
    }
}

// Clubes donde esta persona ya está fichada como jugador en este torneo (para aviso)
$clubes_ya_jugador = [];
if ($tablas_ok && $persona_para_fichar && $torneo_id) {
    $pid = (int)$persona_para_fichar['id'];
    $r = $db->query("SELECT c.nombre FROM fichajes_torneo f INNER JOIN clubes c ON f.club_id = c.id WHERE f.torneo_id = $torneo_id AND f.persona_id = $pid AND f.funcion = 'jugador' AND f.activo = 1");
    if ($r) while ($row = $r->fetch_assoc()) $clubes_ya_jugador[] = $row['nombre'];
}

// Datos del DNI escaneado (tab Fichaje DNI x club): determinar función y categoría
$persona_dniscan = null;
$funcion_dniscan = '';
$categoria_dniscan_id = null;
$categoria_dniscan_nombre = '';
$club_dniscan_nombre = '';
if ($tablas_ok && $tab_dniscan && $club_dniscan_id && !empty($_GET['dni_scan'])) {
    $dni_scan = trim($_GET['dni_scan']);
    $nombre_scan = trim($_GET['nombre_scan'] ?? '');
    $apellido_scan = trim($_GET['apellido_scan'] ?? '');
    $fecha_nac_scan = trim($_GET['fecha_nac_scan'] ?? '');
    // Buscar persona por DNI
    $stmt_p = $db->prepare("SELECT * FROM personas WHERE activo = 1 AND TRIM(COALESCE(dni,'')) = ? LIMIT 1");
    $stmt_p->bind_param("s", $dni_scan);
    $stmt_p->execute();
    $rp = $stmt_p->get_result();
    if ($rp && $rp->num_rows > 0) {
        $persona_dniscan = $rp->fetch_assoc();
    } else {
        $persona_dniscan = ['id' => 0, 'dni' => $dni_scan, 'nombre' => $nombre_scan, 'apellido' => $apellido_scan, 'fecha_nacimiento' => $fecha_nac_scan ?: null];
    }
    $año_nac = null;
    if (!empty($persona_dniscan['fecha_nacimiento'])) {
        $año_nac = (int) date('Y', strtotime($persona_dniscan['fecha_nacimiento']));
    } elseif ($fecha_nac_scan) {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha_nac_scan, $m)) {
            $año_nac = (int)$m[1];
        } elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $fecha_nac_scan, $m)) {
            $año_nac = (int)$m[1];
        } elseif (preg_match('/^(\d{2})(\d{2})(\d{4})$/', $fecha_nac_scan, $m)) {
            $año_nac = (int)$m[3];
        }
    }
    $año_min = 2013;
    $año_max = 2020;
    if (!empty($categorias)) {
        $años = array_map(function($c) { return (int)($c['año_nacimiento'] ?? 0); }, $categorias);
        $año_min = min($años);
        $año_max = max($años);
    }
    if ($año_nac !== null) {
        if ($año_nac >= $año_min && $año_nac <= $año_max) {
            $funcion_dniscan = 'jugador';
            foreach ($categorias as $c) {
                if ((int)($c['año_nacimiento'] ?? 0) === $año_nac) {
                    $categoria_dniscan_id = (int)$c['id'];
                    $categoria_dniscan_nombre = $c['nombre'] ?? 'Categoría ' . $año_nac;
                    break;
                }
            }
        } elseif ($año_nac > $año_max) {
            $funcion_dniscan = 'jugador';
            foreach ($categorias as $c) {
                if ((int)($c['año_nacimiento'] ?? 0) === $año_max) {
                    $categoria_dniscan_id = (int)$c['id'];
                    $categoria_dniscan_nombre = ($c['nombre'] ?? 'Categoría ' . $año_max) . ' (edad menor)';
                    break;
                }
            }
        } else {
            $funcion_dniscan = 'delegado';
        }
    } else {
        $funcion_dniscan = 'delegado';
    }
    $rc = $db->query("SELECT nombre FROM clubes WHERE id = $club_dniscan_id LIMIT 1");
    if ($rc && $rc->num_rows > 0) $club_dniscan_nombre = $rc->fetch_assoc()['nombre'];
}
$puede_fichar_dniscan = $persona_dniscan && (
    ($persona_dniscan['id'] > 0) ||
    (!empty($persona_dniscan['nombre']) && !empty($persona_dniscan['apellido']) && !empty($persona_dniscan['fecha_nacimiento']))
);

// Fichajes solo de este club (para pestaña Rápido): orden por función y categoría; marcar si también es jugador en otro club
$fichajes_club_rapido = [];
if ($tablas_ok && $torneo_id && $club_rapido_id) {
    $sql_club = "SELECT f.*, p.nombre as persona_nombre, p.apellido as persona_apellido,
            c.nombre as club_nombre, cat.año_nacimiento as categoria_año,
            (SELECT 1 FROM fichajes_torneo f2 WHERE f2.torneo_id = f.torneo_id AND f2.persona_id = f.persona_id AND f2.funcion = 'jugador' AND f2.activo = 1 AND f2.club_id != f.club_id LIMIT 1) AS tambien_jugador_otro_club
            FROM fichajes_torneo f
            INNER JOIN personas p ON f.persona_id = p.id
            LEFT JOIN clubes c ON f.club_id = c.id
            LEFT JOIN categorias cat ON f.categoria_id = cat.id
            WHERE f.torneo_id = ? AND f.club_id = ? AND f.activo = 1
            ORDER BY f.funcion, COALESCE(cat.año_nacimiento, 0) DESC, p.apellido, p.nombre";
    $stmt_club = $db->prepare($sql_club);
    $stmt_club->bind_param("ii", $torneo_id, $club_rapido_id);
    $stmt_club->execute();
    $r_club = $stmt_club->get_result();
    if ($r_club) while ($row = $r_club->fetch_assoc()) $fichajes_club_rapido[] = $row;
}

// Jugadores fichados en más de un club (para pestaña Fichajes duplicados)
// Incluye activo=1 y activo=0 para mostrar "inhabilitado para este club"
$jugadores_duplicados = [];
if ($tablas_ok && $torneo_id) {
    $sql_dup = "SELECT f.id, f.activo, f.persona_id, p.apellido AS persona_apellido, p.nombre AS persona_nombre, f.club_id, c.nombre AS club_nombre, cat.año_nacimiento AS categoria_año
        FROM fichajes_torneo f
        INNER JOIN personas p ON f.persona_id = p.id
        INNER JOIN clubes c ON f.club_id = c.id
        LEFT JOIN categorias cat ON f.categoria_id = cat.id
        WHERE f.torneo_id = ? AND f.funcion = 'jugador'
        AND f.persona_id IN (
            SELECT persona_id FROM fichajes_torneo
            WHERE torneo_id = ? AND funcion = 'jugador'
            GROUP BY persona_id HAVING COUNT(DISTINCT club_id) > 1
        )
        ORDER BY p.apellido, p.nombre, c.nombre";
    $stmt_dup = $db->prepare($sql_dup);
    $stmt_dup->bind_param("ii", $torneo_id, $torneo_id);
    $stmt_dup->execute();
    $r_dup = $stmt_dup->get_result();
    if ($r_dup) {
        while ($row = $r_dup->fetch_assoc()) $jugadores_duplicados[] = $row;
    }
    // Ordenar: apellido (luego nombre, club) | club (luego categoría, apellido)
    $orden_dup = isset($_GET['orden_dup']) ? $_GET['orden_dup'] : 'club';
    if (!in_array($orden_dup, ['apellido', 'club'], true)) $orden_dup = 'club';
    usort($jugadores_duplicados, function ($a, $b) use ($orden_dup) {
        if ($orden_dup === 'apellido') {
            $c = strcasecmp((string)$a['persona_apellido'], (string)$b['persona_apellido']);
            if ($c !== 0) return $c;
            $c = strcasecmp((string)$a['persona_nombre'], (string)$b['persona_nombre']);
            if ($c !== 0) return $c;
            return strcasecmp((string)($a['club_nombre'] ?? ''), (string)($b['club_nombre'] ?? ''));
        }
        // orden club: luego por categoría, luego apellido
        $c = strcasecmp((string)($a['club_nombre'] ?? ''), (string)($b['club_nombre'] ?? ''));
        if ($c !== 0) return $c;
        $cat_a = isset($a['categoria_año']) && $a['categoria_año'] !== null ? (int)$a['categoria_año'] : 9999;
        $cat_b = isset($b['categoria_año']) && $b['categoria_año'] !== null ? (int)$b['categoria_año'] : 9999;
        if ($cat_a !== $cat_b) return $cat_a - $cat_b;
        $c = strcasecmp((string)$a['persona_apellido'], (string)$b['persona_apellido']);
        if ($c !== 0) return $c;
        return strcasecmp((string)$a['persona_nombre'], (string)$b['persona_nombre']);
    });
    // Clubes que aparecen en duplicados (para el filtro)
    $clubes_dup = [];
    foreach ($jugadores_duplicados as $r) {
        $id = (int)$r['club_id'];
        if (!isset($clubes_dup[$id])) $clubes_dup[$id] = $r['club_nombre'];
    }
    asort($clubes_dup, SORT_FLAG_CASE | SORT_STRING);
    $filter_club_id = isset($_GET['filter_club_id']) ? (int)$_GET['filter_club_id'] : 0;
    $listado_dup = $filter_club_id ? array_values(array_filter($jugadores_duplicados, function($r) use ($filter_club_id) { return (int)$r['club_id'] === $filter_club_id; })) : $jugadores_duplicados;
}

// Exportar listado "Jugadores fichados en más de un club" a Excel (.xlsx)
if ($tablas_ok && $torneo_id && isset($_GET['export_duplicados_xlsx'])) {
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
        $sheet->setTitle('Duplicados');

        $row = 1;
        $club_actual = null;
        foreach ($listado_dup as $f) {
            $club_row = (string)($f['club_nombre'] ?? '');
            if ($club_row !== $club_actual) {
                $club_actual = $club_row;
                $sheet->setCellValue('A' . $row, 'Club: ' . $club_actual);
                $sheet->mergeCells("A{$row}:E{$row}");
                $sheet->getStyle("A{$row}:E{$row}")->getFont()->setBold(true);
                $sheet->getStyle("A{$row}:E{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFD9E1F2');
                $sheet->getStyle("A{$row}:E{$row}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $row++;
                $sheet->fromArray(['Categoría', 'Jugador', 'Club', 'También fichado en', 'Estado'], null, 'A' . $row);
                $sheet->getStyle("A{$row}:E{$row}")->getFont()->setBold(true);
                $sheet->getStyle("A{$row}:E{$row}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFF5F5F5');
                $row++;
            }
            $otros_clubes = array_filter($jugadores_duplicados, function($r) use ($f) {
                return (int)$r['persona_id'] === (int)$f['persona_id'] && (string)($r['club_nombre'] ?? '') !== (string)($f['club_nombre'] ?? '');
            });
            $otros_clubes_str = implode(', ', array_unique(array_column($otros_clubes, 'club_nombre')));
            $estado = ((isset($f['activo']) && (int)$f['activo'] === 0) ? 'Inhabilitado para este club' : 'Activo');
            $sheet->fromArray([
                (isset($f['categoria_año']) && $f['categoria_año'] !== null) ? (int)$f['categoria_año'] : '—',
                trim((string)($f['persona_apellido'] ?? '') . ', ' . (string)($f['persona_nombre'] ?? '')),
                $club_row,
                $otros_clubes_str,
                $estado,
            ], null, 'A' . $row);
            $row++;
        }
        foreach (range('A', 'E') as $col) $sheet->getColumnDimension($col)->setAutoSize(true);

        $filename = 'fichajes_duplicados_torneo_' . $torneo_id . '_' . date('Ymd_His') . '.xlsx';
        if (ob_get_length()) @ob_clean();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"');
        header('Cache-Control: max-age=0');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
    } catch (Throwable $e) {
        if (ob_get_length()) @ob_clean();
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'No se pudo generar el Excel (.xlsx): ' . $e->getMessage();
    }
    error_reporting($prev_reporting);
    @ini_set('display_errors', (string)$prev_display_errors);
    exit;
}

// Exportar listado "Jugadores fichados en más de un club" a PDF (HTML para imprimir / Guardar como PDF)
if ($tablas_ok && $torneo_id && isset($_GET['export_duplicados_pdf'])) {
    $torneo_nombre = $torneo_sel ? htmlspecialchars($torneo_sel['nombre'] . ' (' . $torneo_sel['año'] . ')') : 'Torneo';
    header('Content-Type: text/html; charset=UTF-8');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Jugadores fichados en más de un club - <?php echo $torneo_nombre; ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; margin: 1rem; color: #333; display: flex; flex-direction: column; align-items: center; }
        .contenido { width: 100%; max-width: 100%; display: flex; flex-direction: column; align-items: center; }
        h1 { font-size: 1.25rem; margin-bottom: 0.5rem; text-align: center; }
        .subtitulo { color: #666; margin-bottom: 1rem; font-size: 0.9rem; text-align: center; }
        table { border-collapse: collapse; margin-top: 0.5rem; width: auto; max-width: 100%; }
        th, td { border: 1px solid #ddd; padding: 0.35rem 0.6rem; text-align: left; }
        th { background: #f5f5f5; font-weight: bold; white-space: nowrap; }
        td { white-space: nowrap; }
        tr.inhabilitado { background: #f0f0f0; }
        .estado-activo { color: #198754; font-weight: 600; }
        .estado-inhabilitado { color: #6c757d; font-weight: 600; }
        .separador { border-top: 2px solid #999; }
        @media print { body { margin: 0.5rem; } .no-print { display: none !important; } body, .contenido { align-items: center; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 1rem;">
        <p style="color: #666; font-size: 0.9rem;">Para guardar como PDF: <strong>Archivo → Imprimir</strong> (o Ctrl+P) y elegí <strong>Guardar como PDF</strong> como destino.</p>
        <button type="button" onclick="window.print();">Imprimir / Guardar como PDF</button>
    </div>
    <div class="contenido">
    <h1>Jugadores fichados en más de un club</h1>
    <p class="subtitulo"><?php echo $torneo_nombre; ?> — <?php echo date('d/m/Y H:i'); ?></p>
    <table>
        <thead>
            <tr>
                <th>Categoría</th>
                <th>Jugador</th>
                <th>Club</th>
                <th>También fichado en</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $persona_anterior = null;
            foreach ($listado_dup as $f):
                $esta_inhabilitado = (isset($f['activo']) && (int)$f['activo'] === 0);
                $otros_clubes = array_filter($jugadores_duplicados, function($r) use ($f) {
                    return (int)$r['persona_id'] === (int)$f['persona_id'] && (string)($r['club_nombre'] ?? '') !== (string)($f['club_nombre'] ?? '');
                });
                $otros_clubes_str = implode(', ', array_unique(array_column($otros_clubes, 'club_nombre')));
                if ($persona_anterior !== null && $persona_anterior !== $f['persona_id']):
            ?>
            <tr><td colspan="5" class="separador"></td></tr>
            <?php endif; ?>
            <tr class="<?php echo $esta_inhabilitado ? 'inhabilitado' : ''; ?>">
                <td><?php echo isset($f['categoria_año']) && $f['categoria_año'] !== null ? (int)$f['categoria_año'] : '—'; ?></td>
                <td><?php echo htmlspecialchars($f['persona_apellido'] . ', ' . $f['persona_nombre']); ?></td>
                <td><?php echo htmlspecialchars($f['club_nombre']); ?></td>
                <td><?php echo htmlspecialchars($otros_clubes_str); ?></td>
                <td class="<?php echo $esta_inhabilitado ? 'estado-inhabilitado' : 'estado-activo'; ?>">
                    <?php echo $esta_inhabilitado ? 'Inhabilitado para este club' : 'Activo'; ?>
                </td>
            </tr>
            <?php
                $persona_anterior = $f['persona_id'];
            endforeach;
            ?>
        </tbody>
    </table>
    </div>
</body>
</html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Fichaje - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Sistema de Fichaje</h1>
        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show"><?php echo $mensaje; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!$tablas_ok): ?>
            <div class="alert alert-warning"><?php echo $mensaje; ?></div>
        <?php else: ?>

        <p class="text-muted">Los datos personales se cargan una vez. En cada torneo se vuelve a fichar indicando club y función (jugador, delegado, árbitro, etc.).</p>

        <!-- Selector de torneo -->
        <div class="mb-4">
            <form method="get" class="d-inline">
                <label class="me-2">Torneo:</label>
                <select name="torneo_id" class="form-select form-select-sm d-inline-block w-auto" onchange="this.form.submit()">
                    <?php foreach ($torneos as $t): ?>
                        <option value="<?php echo $t['id']; ?>" <?php echo $torneo_id == $t['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($t['nombre']); ?> (<?php echo $t['año']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if ($mostrar_cuadros): ?>
        <!-- Vista de cuadros de opciones (como admin) -->
        <div class="row mt-4 g-3">
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=dniscan" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Fichaje x DNI x club</h5>
                            <p class="card-text small text-muted mb-0">Elegí el club y escaneá el DNI con la cámara para cargar datos automáticamente.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Fichaje por club sin DNI</h5>
                            <p class="card-text small text-muted mb-0">Elegí un club y cargá DNI manualmente para fichar jugadores, delegados o representantes.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=fichajes" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Fichaje individual</h5>
                            <p class="card-text small text-muted mb-0">Buscá una persona por DNI y agregale un fichaje en el torneo.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=duplicados" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Fichajes duplicados</h5>
                            <p class="card-text small text-muted mb-0">Revisar y corregir fichajes duplicados (misma persona en el mismo club/función).</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=informes" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Informes del torneo</h5>
                            <p class="card-text small text-muted mb-0">Advertencias, datos faltantes, omitidos y jugadores con categoría no coincidente.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje_excel.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Fichar desde Excel</h5>
                            <p class="card-text small text-muted mb-0">Carga masiva de personas y fichaje desde planilla Excel del club.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="listado_datos_faltantes.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Datos faltantes</h5>
                            <p class="card-text small text-muted mb-0">Listado de personas sin DNI, fecha de nac. o nombre completo; club y función si están fichadas.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=categoria_no_coincide" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Categoría no coincide</h5>
                            <p class="card-text small text-muted mb-0">Jugadores fichados en club/categoría cuya fecha de nacimiento no coincide con la categoría.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=exportar_torneo" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Exportar fichajes</h5>
                            <p class="card-text small text-muted mb-0">Pasar fichajes de un torneo a otro manteniendo club y función.</p>
                        </div>
                    </div>
                </a>
            </div>
        </div>
        <style>
            .admin-card { transition: transform 0.2s, box-shadow 0.2s; }
            .admin-card:hover { transform: translateY(-4px); box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.15) !important; }
        </style>
        <?php else: ?>
        <!-- Vista de una opción: enlace Volver y contenido -->
        <div class="mb-3">
            <?php
            // Si el usuario no tiene permiso de fichaje pero sí de listados/listados_admin, volver a Listados (no a Fichaje)
            $url_volver = 'fichaje.php?torneo_id=' . (int)$torneo_id;
            $texto_volver = '← Volver a opciones de fichaje';
            if (!tienePermiso('fichaje') && (esAdmin() || tienePermiso('listados_admin') || tienePermiso('listados'))) {
                $url_volver = 'listados_admin.php';
                $texto_volver = '← Volver a listados';
            }
            ?>
            <a href="<?php echo htmlspecialchars($url_volver); ?>" class="btn btn-outline-secondary"><?php echo htmlspecialchars($texto_volver); ?></a>
        </div>
        <div class="tab-content" id="fichajeTabsContent">
            <!-- Pestaña Informes del torneo -->
            <div class="tab-pane fade <?php echo $tab_informes ? 'show active' : ''; ?>" id="informes" role="tabpanel">
                <?php if ($tab_informes): ?>
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>Informes del torneo<?php echo $torneo_sel ? ' — ' . htmlspecialchars($torneo_sel['nombre']) : ''; ?></strong></div>
                    <div class="card-body">
                        <p class="text-muted small mb-3">Análisis de los fichados actuales y datos de personas en este torneo.</p>
                        <?php if (empty($fichajes)): ?>
                            <p class="mb-0">No hay fichajes en este torneo.</p>
                        <?php else: ?>
                        <div class="card bg-light border mt-2 mb-3">
                            <div class="card-body py-2">
                                <p class="mb-2 small fw-bold">Ir al listado:</p>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if (!empty($informe_errores)): ?><a href="#informe-errores" class="btn btn-sm btn-outline-danger">Advertencias/errores</a><?php endif; ?>
                                    <?php if (!empty($informe_faltantes)): ?><a href="#informe-faltantes" class="btn btn-sm btn-outline-warning">Personas con dato faltante</a><?php endif; ?>
                                    <?php if (!empty($informe_omitidos)): ?><a href="#informe-omitidos" class="btn btn-sm btn-outline-secondary">Fichados en más de un club</a><?php endif; ?>
                                    
                                </div>
                                <?php if (empty($informe_errores) && empty($informe_faltantes) && empty($informe_omitidos)): ?>
                                    <p class="mb-0 small text-success mt-2">No hay advertencias ni listados con datos en esta carga.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (!empty($informe_errores)): ?>
                        <div id="informe-errores">
                            <p class="mt-2 mb-1"><strong>Advertencias/errores:</strong></p>
                            <ul class="small text-muted mb-0">
                                <?php foreach ($informe_errores as $e): ?>
                                    <li><?php echo htmlspecialchars($e); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($informe_faltantes)): ?>
                        <div id="informe-faltantes">
                            <p class="mt-3 mb-1 d-flex justify-content-between align-items-center">
                                <strong>Personas con algún dato faltante (revisar y completar):</strong>
                                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=informes&export_informe=faltantes" class="btn btn-sm btn-outline-success">
                                    Exportar a Excel
                                </a>
                            </p>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>DNI / Ident.</th><th>Apellido</th><th>Nombre</th><th>Club</th><th>Función / Categoría</th><th>Datos faltantes</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($informe_faltantes as $f): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($f['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($f['apellido']); ?></td>
                                                <td><?php echo htmlspecialchars($f['nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($f['club_nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($f['categoria_donde']); ?></td>
                                                <td><?php echo htmlspecialchars(implode(', ', $f['faltantes'])); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($informe_omitidos)): ?>
                        <div id="informe-omitidos">
                            <p class="mt-3 mb-1 d-flex justify-content-between align-items-center">
                                <strong>Jugadores fichados en más de un club (revisar):</strong>
                                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=informes&export_informe=omitidos" class="btn btn-sm btn-outline-success">
                                    Exportar a Excel (.xlsx)
                                </a>
                            </p>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>DNI</th><th>Apellido, Nombre</th><th>Clubs donde está fichado</th></tr></thead>
                                    <tbody>
                                        <?php $club_omitido_actual = null; ?>
                                        <?php foreach ($informe_omitidos as $o): ?>
                                            <?php $club_omitido = fichaje_omitido_club_grupo($o); ?>
                                            <?php if ($club_omitido !== $club_omitido_actual): ?>
                                                <?php $club_omitido_actual = $club_omitido; ?>
                                                <tr class="table-secondary">
                                                    <td colspan="3"><strong>Club:</strong> <?php echo htmlspecialchars($club_omitido_actual); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($o['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($o['nombre']); ?></td>
                                                <td><?php echo htmlspecialchars(implode(', ', $o['clubs'])); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <!-- Pestaña Exportar fichajes -->
            <div class="tab-pane fade <?php echo $tab_exportar_torneo ? 'show active' : ''; ?>" id="exportar_torneo" role="tabpanel">
                <?php if ($tab_exportar_torneo): ?>
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>Exportar fichajes entre torneos</strong></div>
                    <div class="card-body">
                        <?php if (!esAdmin() && !tienePermiso('fichaje')): ?>
                            <p class="text-muted mb-0">No tenés permisos para ejecutar esta acción.</p>
                        <?php else: ?>
                            <p class="text-muted small mb-3">Copia todos los fichajes activos del torneo origen al torneo destino (jugadores, árbitros, delegados, representantes, presidente y secretario). Mantiene club, función, categoría, observaciones, liga de árbitro (si existe) y también los accesos de login (`accesos_delegados`).</p>
                            <form method="post" class="row g-3">
                                <input type="hidden" name="copiar_fichajes_torneo" value="1">
                                <div class="col-md-6">
                                    <label class="form-label">Torneo de origen</label>
                                    <select name="torneo_origen_id" class="form-select" required>
                                        <option value="">Elegir torneo...</option>
                                        <?php $sel_o = (int)($_POST['torneo_origen_id'] ?? 0); ?>
                                        <?php foreach ($torneos as $t): ?>
                                            <?php $tid = (int)$t['id']; $cnt = $fichajes_activos_por_torneo[$tid] ?? 0; ?>
                                            <option value="<?php echo $tid; ?>" <?php echo $sel_o === $tid ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($t['nombre'] . ' (' . (int)$t['año'] . ') — ' . $cnt . ' activo(s)'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Torneo de destino</label>
                                    <select name="torneo_destino_id" class="form-select" required>
                                        <?php $sel_d = (int)($_POST['torneo_destino_id'] ?? $torneo_id); ?>
                                        <?php foreach ($torneos as $t): ?>
                                            <?php $tid = (int)$t['id']; $cnt = $fichajes_activos_por_torneo[$tid] ?? 0; ?>
                                            <option value="<?php echo $tid; ?>" <?php echo $sel_d === $tid ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($t['nombre'] . ' (' . (int)$t['año'] . ') — ' . $cnt . ' activo(s)'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="1" id="confirmar_copia_torneo" name="confirmar_copia_torneo" required>
                                        <label class="form-check-label" for="confirmar_copia_torneo">
                                            Confirmo que quiero copiar todos los fichajes activos del torneo origen al destino.
                                        </label>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary">Copiar fichajes</button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <!-- Pestaña Categoría no coincide -->
            <div class="tab-pane fade <?php echo $tab_categoria_no_coincide ? 'show active' : ''; ?>" id="categoria_no_coincide" role="tabpanel">
                <?php if ($tab_categoria_no_coincide): ?>
                <div class="card shadow-sm mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong>Jugadores con categoría no coincide<?php echo $torneo_sel ? ' — ' . htmlspecialchars($torneo_sel['nombre']) : ''; ?></strong>
                        <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=categoria_no_coincide&export_categoria_no_coincide_xlsx=1" class="btn btn-sm btn-outline-success">Exportar a Excel (.xlsx)</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($informe_categoria_no_coincide)): ?>
                            <p class="text-muted mb-0">No hay jugadores con categoría no coincidente en este torneo.</p>
                        <?php else: ?>
                            <?php
                            $listado_cat_no_coincide = $informe_categoria_no_coincide;
                            usort($listado_cat_no_coincide, function($a, $b) {
                                $ca = (string)($a['club_nombre'] ?? '');
                                $cb = (string)($b['club_nombre'] ?? '');
                                $cmp = strcasecmp($ca, $cb);
                                if ($cmp !== 0) return $cmp;
                                $cmp = strcasecmp((string)($a['apellido'] ?? ''), (string)($b['apellido'] ?? ''));
                                if ($cmp !== 0) return $cmp;
                                return strcasecmp((string)($a['nombre'] ?? ''), (string)($b['nombre'] ?? ''));
                            });
                            ?>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0">
                                    <thead>
                                        <tr>
                                            <th>DNI</th>
                                            <th>Apellido</th>
                                            <th>Nombre</th>
                                            <th>Club</th>
                                            <th>Categoría (fichado)</th>
                                            <th>Fecha nac.</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php $club_cat_actual = null; ?>
                                        <?php foreach ($listado_cat_no_coincide as $j): ?>
                                            <?php $club_cat = (string)($j['club_nombre'] ?? ''); ?>
                                            <?php if ($club_cat !== $club_cat_actual): ?>
                                                <?php $club_cat_actual = $club_cat; ?>
                                                <tr class="table-secondary">
                                                    <td colspan="6"><strong>Club:</strong> <?php echo htmlspecialchars($club_cat_actual !== '' ? $club_cat_actual : '(Sin club)'); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($j['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($j['apellido']); ?></td>
                                                <td><?php echo htmlspecialchars($j['nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($j['club_nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($j['categoria_donde']); ?></td>
                                                <td><?php echo htmlspecialchars($j['fecha_nac'] ?? ''); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <!-- Pestaña Fichaje DNI x club -->
            <div class="tab-pane fade <?php echo $tab_dniscan ? 'show active' : ''; ?>" id="dniscan" role="tabpanel">
                <?php if (!$torneo_sel): ?>
                    <div class="alert alert-warning">Seleccioná un torneo.</div>
                <?php elseif (!$club_dniscan_id && !$persona_dniscan): ?>
                    <div class="card">
                        <div class="card-header">Fichaje DNI x club</div>
                        <div class="card-body">
                            <p class="text-muted">Seleccioná el club y luego escaneá el código de barras del DNI con la cámara del celular. Los datos se cargarán automáticamente.</p>
                            <form method="get" id="form-dniscan-club">
                                <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                                <input type="hidden" name="tab" value="dniscan">
                                <div class="mb-2">
                                    <label class="form-label">Club a fichar</label>
                                    <select name="club_dniscan" class="form-select" required>
                                        <option value="">Seleccionar club...</option>
                                        <?php foreach ($clubes as $c): ?>
                                            <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary">Continuar y escanear</button>
                            </form>
                        </div>
                    </div>
                <?php elseif ($puede_fichar_dniscan): ?>
                    <div class="card">
                        <div class="card-header">Confirmar fichaje - <?php echo htmlspecialchars($club_dniscan_nombre); ?></div>
                        <div class="card-body">
                            <p class="mb-2"><strong>Datos:</strong></p>
                            <ul class="list-unstyled mb-3">
                                <li><strong>DNI:</strong> <?php echo htmlspecialchars($persona_dniscan['dni'] ?? '-'); ?></li>
                                <li><strong>Apellido:</strong> <?php echo htmlspecialchars($persona_dniscan['apellido'] ?? '-'); ?></li>
                                <li><strong>Nombre:</strong> <?php echo htmlspecialchars($persona_dniscan['nombre'] ?? '-'); ?></li>
                                <li><strong>Fecha nac.:</strong> <?php echo !empty($persona_dniscan['fecha_nacimiento']) ? date('d/m/Y', strtotime($persona_dniscan['fecha_nacimiento'])) : '-'; ?></li>
                                <li><strong>Función:</strong> <?php echo $funcion_dniscan === 'jugador' ? 'Jugador' : 'Delegado'; ?>
                                    <?php if ($funcion_dniscan === 'delegado'): ?>
                                        <label class="ms-2 mb-0"><input type="checkbox" id="cb_representante_dni"> ¿Va a ser representante?</label>
                                    <?php endif; ?>
                                </li>
                                <?php if ($funcion_dniscan === 'jugador' && !empty($categoria_dniscan_id)): ?>
                                <li><strong>Categoría:</strong> <?php echo htmlspecialchars($categoria_dniscan_nombre ?? ''); ?></li>
                                <?php endif; ?>
                                <li><strong>Club:</strong> <?php echo htmlspecialchars($club_dniscan_nombre); ?></li>
                            </ul>
                            <form method="post" id="form_fichar_dniscan">
                                <input type="hidden" name="fichar_desde_dniscan" value="1">
                                <input type="hidden" name="persona_id" value="<?php echo (int)($persona_dniscan['id'] ?? 0); ?>">
                                <input type="hidden" name="club_id" value="<?php echo $club_dniscan_id; ?>">
                                <input type="hidden" name="funcion" id="input_funcion_dni" value="<?php echo htmlspecialchars($funcion_dniscan); ?>">
                                <input type="hidden" name="foto_base64" id="foto_base64_dniscan" value="">
                                <?php if ($categoria_dniscan_id): ?><input type="hidden" name="categoria_id" value="<?php echo $categoria_dniscan_id; ?>"><?php endif; ?>
                                <?php if (empty($persona_dniscan['id'])): ?>
                                <input type="hidden" name="dni_nuevo" value="<?php echo htmlspecialchars($persona_dniscan['dni'] ?? ''); ?>">
                                <input type="hidden" name="nombre_nuevo" value="<?php echo htmlspecialchars($persona_dniscan['nombre'] ?? ''); ?>">
                                <input type="hidden" name="apellido_nuevo" value="<?php echo htmlspecialchars($persona_dniscan['apellido'] ?? ''); ?>">
                                <input type="hidden" name="fecha_nac_nuevo" value="<?php echo htmlspecialchars($persona_dniscan['fecha_nacimiento'] ?? ''); ?>">
                                <?php endif; ?>
                                <div class="mb-3">
                                    <button type="button" id="btn_abrir_camara_4x4" class="btn btn-outline-primary mb-0">📷 Tomar foto 4×4</button>
                                    <input type="file" id="input_foto_dniscan" accept="image/*" capture="environment" class="d-none">
                                    <small class="d-block text-muted mt-1">Centrá el rostro en el recuadro: se guarda solo la zona clara.</small>
                                    <img id="preview_foto_dniscan" alt="" class="rounded border mt-2" style="width:120px;height:120px;object-fit:cover;display:none;">
                                    <div id="camara_4x4_container" class="mt-2" style="display:none;max-width:320px;margin:0 auto;">
                                        <div style="position:relative;aspect-ratio:1;overflow:hidden;border-radius:8px;">
                                            <video id="video_4x4" autoplay playsinline muted style="position:absolute;width:100%;height:100%;object-fit:cover;transform-origin:center center;transition:transform 0.2s ease;"></video>
                                            <div id="overlay_4x4" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;">
                                                <div style="width:75%;height:75%;box-shadow:0 0 0 9999px rgba(0,0,0,0.55);border:3px solid #fff;border-radius:4px;"></div>
                                            </div>
                                        </div>
                                        <div class="mt-2 d-flex align-items-center justify-content-center gap-2 flex-wrap">
                                            <span class="small text-muted">Zoom:</span>
                                            <button type="button" id="btn_zoom_menos_4x4" class="btn btn-outline-secondary btn-sm" title="Alejar">−</button>
                                            <span id="zoom_valor_4x4" class="small" style="min-width:2.5rem;">1×</span>
                                            <button type="button" id="btn_zoom_mas_4x4" class="btn btn-outline-secondary btn-sm" title="Acercar">+</button>
                                        </div>
                                        <div class="mt-2 d-flex gap-2 justify-content-center">
                                            <button type="button" id="btn_capturar_4x4" class="btn btn-success">Capturar</button>
                                            <button type="button" id="btn_cerrar_camara_4x4" class="btn btn-outline-secondary">Cancelar</button>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-success">Aceptar y fichar</button>
                                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=dniscan&club_dniscan=<?php echo $club_dniscan_id; ?>" class="btn btn-outline-secondary">Volver a escanear</a>
                            </form>
                            <script>
                            (function() {
                                var cb = document.getElementById('cb_representante_dni');
                                var inputFuncion = document.getElementById('input_funcion_dni');
                                if (cb && inputFuncion) {
                                    cb.addEventListener('change', function() { inputFuncion.value = this.checked ? 'representante' : 'delegado'; });
                                }
                                var fotoBase64 = document.getElementById('foto_base64_dniscan');
                                var preview = document.getElementById('preview_foto_dniscan');
                                var btnAbrir = document.getElementById('btn_abrir_camara_4x4');
                                var inputFoto = document.getElementById('input_foto_dniscan');
                                var container = document.getElementById('camara_4x4_container');
                                var video = document.getElementById('video_4x4');
                                var btnCapturar = document.getElementById('btn_capturar_4x4');
                                var btnCerrar = document.getElementById('btn_cerrar_camara_4x4');
                                var btnZoomMenos = document.getElementById('btn_zoom_menos_4x4');
                                var btnZoomMas = document.getElementById('btn_zoom_mas_4x4');
                                var zoomValor = document.getElementById('zoom_valor_4x4');
                                var stream = null;
                                var zoom4x4 = 1;
                                var ZOOM_MIN = 1, ZOOM_MAX = 3, ZOOM_STEP = 0.5;

                                function actualizarZoom4x4() {
                                    video.style.transform = 'scale(' + zoom4x4 + ')';
                                    if (zoomValor) zoomValor.textContent = zoom4x4 + '×';
                                    if (btnZoomMenos) btnZoomMenos.disabled = (zoom4x4 <= ZOOM_MIN);
                                    if (btnZoomMas) btnZoomMas.disabled = (zoom4x4 >= ZOOM_MAX);
                                }

                                function procesarArchivo(file) {
                                    if (!file || !file.type.match(/^image\//)) return;
                                    var reader = new FileReader();
                                    reader.onload = function(ev) {
                                        var img = new Image();
                                        img.onload = function() {
                                            var w = img.width, h = img.height;
                                            var lado = Math.min(w, h);
                                            var sx = (w - lado) / 2, sy = (h - lado) / 2;
                                            var c = document.createElement('canvas');
                                            c.width = c.height = 300;
                                            c.getContext('2d').drawImage(img, sx, sy, lado, lado, 0, 0, 300, 300);
                                            guardarFoto(c.toDataURL('image/jpeg', 0.82));
                                        };
                                        img.src = ev.target.result;
                                    };
                                    reader.readAsDataURL(file);
                                }

                                function guardarFoto(dataUrl) {
                                    fotoBase64.value = dataUrl;
                                    if (preview) { preview.src = dataUrl; preview.style.display = 'block'; }
                                }

                                if (btnAbrir) {
                                    btnAbrir.addEventListener('click', function() {
                                        if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                                            container.style.display = 'block';
                                            zoom4x4 = 1;
                                            actualizarZoom4x4();
                                            navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function(s) {
                                                stream = s;
                                                video.srcObject = s;
                                            }).catch(function() {
                                                inputFoto.click();
                                            });
                                        } else {
                                            inputFoto.click();
                                        }
                                    });
                                }
                                if (btnZoomMenos) btnZoomMenos.addEventListener('click', function() { if (zoom4x4 > ZOOM_MIN) { zoom4x4 = Math.max(ZOOM_MIN, zoom4x4 - ZOOM_STEP); actualizarZoom4x4(); } });
                                if (btnZoomMas) btnZoomMas.addEventListener('click', function() { if (zoom4x4 < ZOOM_MAX) { zoom4x4 = Math.min(ZOOM_MAX, zoom4x4 + ZOOM_STEP); actualizarZoom4x4(); } });
                                if (inputFoto && fotoBase64) {
                                    inputFoto.addEventListener('change', function(e) {
                                        procesarArchivo(e.target.files && e.target.files[0]);
                                        e.target.value = '';
                                    });
                                }
                                if (btnCapturar && video && fotoBase64) {
                                    btnCapturar.addEventListener('click', function() {
                                        if (!video.videoWidth) return;
                                        var w = video.videoWidth, h = video.videoHeight;
                                        var lado = Math.min(w, h) * 0.75 / zoom4x4;
                                        var sx = (w - lado) / 2, sy = (h - lado) / 2;
                                        var c = document.createElement('canvas');
                                        c.width = c.height = 300;
                                        c.getContext('2d').drawImage(video, sx, sy, lado, lado, 0, 0, 300, 300);
                                        guardarFoto(c.toDataURL('image/jpeg', 0.82));
                                        if (stream) { stream.getTracks().forEach(function(t) { t.stop(); }); stream = null; }
                                        video.srcObject = null;
                                        container.style.display = 'none';
                                    });
                                }
                                if (btnCerrar && container) {
                                    btnCerrar.addEventListener('click', function() {
                                        if (stream) { stream.getTracks().forEach(function(t) { t.stop(); }); stream = null; }
                                        video.srcObject = null;
                                        container.style.display = 'none';
                                    });
                                }
                            })();
                            </script>
                        </div>
                    </div>
                <?php elseif ($persona_dniscan): ?>
                    <?php
                    $fn_val = $persona_dniscan['fecha_nacimiento'] ?? '';
                    if ($fn_val && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $fn_val)) {
                        $fn_html = substr($fn_val, 0, 10);
                    } elseif ($fn_val && preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $fn_val, $m)) {
                        $fn_html = $m[3] . '-' . $m[2] . '-' . $m[1];
                    } elseif ($fn_val && preg_match('/^(\d{4})(\d{2})(\d{2})$/', $fn_val, $m)) {
                        $fn_html = $m[1] . '-' . $m[2] . '-' . $m[3];
                    } else {
                        $fn_html = $fn_val;
                    }
                    ?>
                    <div class="card">
                        <div class="card-header">Completar datos y fichar - <?php echo htmlspecialchars($club_dniscan_nombre); ?></div>
                        <div class="card-body">
                            <p class="text-muted small mb-3">El DNI trajo algunos datos. Completá lo que falte y podés fichar acá mismo.</p>
                            <form method="post">
                                <input type="hidden" name="fichar_desde_dniscan" value="1">
                                <input type="hidden" name="persona_id" value="0">
                                <input type="hidden" name="club_id" value="<?php echo $club_dniscan_id; ?>">
                                <div class="row g-2 mb-2">
                                    <div class="col-md-4">
                                        <label class="form-label small">DNI *</label>
                                        <input type="text" name="dni_nuevo" class="form-control form-control-sm" value="<?php echo htmlspecialchars($persona_dniscan['dni'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small">Apellido *</label>
                                        <input type="text" name="apellido_nuevo" class="form-control form-control-sm" value="<?php echo htmlspecialchars($persona_dniscan['apellido'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small">Nombre *</label>
                                        <input type="text" name="nombre_nuevo" class="form-control form-control-sm" value="<?php echo htmlspecialchars($persona_dniscan['nombre'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small">Fecha nacimiento *</label>
                                        <input type="date" name="fecha_nac_nuevo" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fn_html ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small">Función</label>
                                        <select name="funcion" class="form-select form-select-sm" required>
                                            <option value="jugador" <?php echo ($funcion_dniscan === 'jugador') ? 'selected' : ''; ?>>Jugador</option>
                                            <option value="delegado" <?php echo ($funcion_dniscan === 'delegado' || $funcion_dniscan === 'representante') ? 'selected' : ''; ?>>Delegado</option>
                                            <option value="representante">Representante</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4" id="wrap_cat_dni_faltante">
                                        <label class="form-label small">Categoría <span class="cat-req">(si jugador)</span></label>
                                        <select name="categoria_id" class="form-select form-select-sm">
                                            <option value="">—</option>
                                            <?php foreach ($categorias as $c): ?>
                                                <option value="<?php echo $c['id']; ?>" <?php echo ($categoria_dniscan_id == $c['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['nombre'] ?? $c['año_nacimiento']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <input type="hidden" name="foto_base64" value="">
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    <button type="submit" class="btn btn-success">Guardar y fichar</button>
                                    <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=dniscan&club_dniscan=<?php echo $club_dniscan_id; ?>" class="btn btn-outline-secondary">Volver a escanear</a>
                                    <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_dniscan_id; ?>" class="btn btn-outline-secondary">Fichar manualmente</a>
                                </div>
                            </form>
                            <script>
                            (function(){
                                var sel = document.querySelector('form select[name="funcion"]');
                                var wrap = document.getElementById('wrap_cat_dni_faltante');
                                if (sel && wrap) {
                                    function toggle(){ wrap.style.display = (sel.value === 'jugador') ? 'block' : 'none'; }
                                    sel.addEventListener('change', toggle);
                                    toggle();
                                }
                            })();
                            </script>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="d-flex gap-2 mb-3">
                        <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=dniscan" class="btn btn-outline-secondary">Cambiar de club</a>
                        <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>" class="btn btn-outline-secondary">Salir</a>
                    </div>
                    <div class="card">
                        <div class="card-header">Escanear DNI - <?php echo htmlspecialchars($club_dniscan_nombre); ?></div>
                        <div class="card-body">
                            <p class="text-muted small mb-2">Sacá una foto de cerca al código de barras PDF417 del DNI (reverso o frente según versión).</p>
                            <label for="input-foto-dni" class="btn btn-primary btn-lg w-100 mb-3" style="cursor:pointer;">
                                📸 TOMAR FOTO DEL DNI
                            </label>
                            <input type="file" id="input-foto-dni" accept="image/*" capture="environment" class="d-none">
                            <div id="loader-dni" class="text-primary fw-bold mb-2" style="display:none;">⌛ Procesando imagen...</div>
                            <img id="preview-dni" class="img-fluid rounded border" style="max-height:200px;display:none;">
                            <canvas id="canvas-dni" class="d-none"></canvas>
                            <p class="mt-3 small text-muted">Si falla el escaneo, podés usar <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_dniscan_id; ?>">Fichaje por club</a> e ingresar el DNI manualmente.</p>
                        </div>
                    </div>
                    <script src="https://unpkg.com/@zxing/library@latest"></script>
                    <script>
                    (function() {
                        var clubId = <?php echo $club_dniscan_id; ?>;
                        var torneoId = <?php echo $torneo_id; ?>;
                        var inputFoto = document.getElementById('input-foto-dni');
                        var preview = document.getElementById('preview-dni');
                        var loader = document.getElementById('loader-dni');
                        var canvas = document.getElementById('canvas-dni');

                        function parseDniArgentina(raw) {
                            var parts = raw.split('@');
                            var out = { dni: '', nombre: '', apellido: '', fecha_nac: '' };
                            function formatearFecha(fn) {
                                var s = (fn || '').trim();
                                if (s.length === 8) return s.substr(0,4)+'-'+s.substr(4,2)+'-'+s.substr(6,2);
                                if (s.length === 6) return '19'+s.substr(0,2)+'-'+s.substr(2,2)+'-'+s.substr(4,2);
                                return '';
                            }
                            if (parts.length < 5) {
                                var m = raw.match(/\d{7,8}/);
                                if (m) out.dni = m[0];
                                return out;
                            }
                            if (parts.length >= 14 && parts.length <= 18) {
                                out.dni = (parts[1] || '').trim();
                                out.apellido = (parts[4] || '').trim();
                                out.nombre = (parts[5] || '').trim();
                                out.fecha_nac = formatearFecha(parts[7]);
                                return out;
                            }
                            if (parts.length >= 7) {
                                out.apellido = (parts[1] || '').trim();
                                out.nombre = (parts[2] || '').trim();
                                out.dni = (parts[4] || '').trim();
                                out.fecha_nac = formatearFecha(parts[6]);
                                return out;
                            }
                            var m = raw.match(/\d{7,8}/);
                            if (m) out.dni = m[0];
                            return out;
                        }

                        function redirigirConDatos(d) {
                            if (!d.dni) { mostrarError(); return; }
                            var params = 'torneo_id='+torneoId+'&tab=dniscan&club_dniscan='+clubId+'&dni_scan='+encodeURIComponent(d.dni);
                            if (d.nombre) params += '&nombre_scan='+encodeURIComponent(d.nombre);
                            if (d.apellido) params += '&apellido_scan='+encodeURIComponent(d.apellido);
                            if (d.fecha_nac) params += '&fecha_nac_scan='+encodeURIComponent(d.fecha_nac);
                            window.location = 'fichaje.php?'+params;
                        }

                        function mostrarError() {
                            loader.innerHTML = '❌ No se detectó el código. <strong>Intentá otra foto</strong> — acercá bien el DNI, buena luz, código nítido.';
                            loader.style.display = 'block';
                        }

                        function dibujarImagen(img, escala, conContraste) {
                            var w = Math.round(img.width * escala);
                            var h = Math.round(img.height * escala);
                            canvas.width = w;
                            canvas.height = h;
                            var ctx = canvas.getContext('2d');
                            ctx.drawImage(img, 0, 0, w, h);
                            if (conContraste) {
                                try {
                                    var id = ctx.getImageData(0, 0, w, h);
                                    var d = id.data;
                                    var factor = 1.25;
                                    for (var i = 0; i < d.length; i += 4) {
                                        var r = ((d[i] / 255 - 0.5) * factor + 0.5) * 255;
                                        var g = ((d[i+1] / 255 - 0.5) * factor + 0.5) * 255;
                                        var b = ((d[i+2] / 255 - 0.5) * factor + 0.5) * 255;
                                        d[i] = Math.max(0, Math.min(255, r));
                                        d[i+1] = Math.max(0, Math.min(255, g));
                                        d[i+2] = Math.max(0, Math.min(255, b));
                                    }
                                    ctx.putImageData(id, 0, 0);
                                } catch (err) {}
                            }
                            return canvas.toDataURL('image/jpeg', 0.92);
                        }

                        function intentarDecodificar(img) {
                            var ZXing = window.ZXing;
                            if (!ZXing || !ZXing.BrowserPDF417Reader) {
                                alert('Error al cargar el lector. Recargá la página.');
                                loader.style.display = 'none';
                                loader.innerHTML = '⌛ Procesando imagen...';
                                return;
                            }
                            var codeReader = new ZXing.BrowserPDF417Reader();
                            var intentos = [
                                { escala: Math.min(1800 / img.width, 1800 / img.height, 2), contraste: false },
                                { escala: Math.min(1800 / img.width, 1800 / img.height, 2), contraste: true },
                                { escala: Math.min(1200 / img.width, 1200 / img.height, 1), contraste: false },
                                { escala: Math.min(1000 / img.width, 1000 / img.height, 1), contraste: false }
                            ];
                            function probar(i) {
                                if (i >= intentos.length) {
                                    mostrarError();
                                    return;
                                }
                                var dataUrl = dibujarImagen(img, intentos[i].escala, intentos[i].contraste);
                                if (i === 0) {
                                    preview.src = dataUrl;
                                    preview.style.display = 'block';
                                }
                                codeReader.decodeFromImageUrl(dataUrl).then(function(result) {
                                    var d = parseDniArgentina(result.text);
                                    redirigirConDatos(d);
                                }).catch(function() {
                                    probar(i + 1);
                                });
                            }
                            probar(0);
                        }

                        inputFoto.addEventListener('change', function(e) {
                            var file = e.target.files && e.target.files[0];
                            if (!file) return;
                            loader.style.display = 'block';
                            loader.innerHTML = '⌛ Procesando imagen...';
                            var reader = new FileReader();
                            reader.onload = function(ev) {
                                var img = new Image();
                                img.onload = function() {
                                    intentarDecodificar(img);
                                };
                                img.src = ev.target.result;
                            };
                            reader.readAsDataURL(file);
                            e.target.value = '';
                        });
                    })();
                    </script>
                <?php endif; ?>
            </div>

            <!-- Pestaña Fichaje por club -->
            <div class="tab-pane fade <?php echo $tab_rapido ? 'show active' : ''; ?>" id="rapido" role="tabpanel">
                <?php if (!$torneo_sel): ?>
                    <div class="alert alert-warning">Seleccioná un torneo.</div>
                <?php elseif (!$club_rapido_id): ?>
                    <div class="card">
                        <div class="card-header">Fichaje por club</div>
                        <div class="card-body">
                            <p class="text-muted">Elegí el club para agilizar la carga. Podés dejar fijos club, función (jugador) y categoría; se mantienen hasta que los cambies.</p>
                            <form method="get">
                                <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                                <input type="hidden" name="tab" value="rapido">
                                <div class="mb-2">
                                    <label class="form-label">Club</label>
                                    <select name="club_id" class="form-select" required>
                                        <option value="">Seleccionar club...</option>
                                        <?php foreach ($clubes as $c): ?>
                                            <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary">Continuar</button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <div class="col-lg-5">
                            <div class="card mb-4">
                                <div class="card-header">Fichaje por club: <?php echo htmlspecialchars($club_rapido_nombre); ?></div>
                                <div class="card-body">
                                    <p class="mb-2"><strong>Club:</strong> <?php echo htmlspecialchars($club_rapido_nombre); ?> — <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido">Cambiar club</a></p>
                                    <?php if ($persona_para_fichar === null): ?>
                                        <form method="get" class="mb-3">
                                            <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                                            <input type="hidden" name="tab" value="rapido">
                                            <input type="hidden" name="club_id" value="<?php echo $club_rapido_id; ?>">
                                            <?php if ($categoria_rapido_id): ?><input type="hidden" name="categoria_id" value="<?php echo $categoria_rapido_id; ?>"><?php endif; ?>
                                            <?php if ($funcion_fija_rapido): ?><input type="hidden" name="funcion_fija" value="jugador"><?php endif; ?>
                                            <label class="form-label">DNI de la persona</label>
                                            <div class="input-group">
                                                <input type="text" name="dni" class="form-control" placeholder="DNI" value="<?php echo htmlspecialchars($dni_fichaje); ?>" required autofocus>
                                                <button type="submit" class="btn btn-primary">Continuar</button>
                                            </div>
                                        </form>
                                        <?php if ($dni_fichaje !== ''): ?>
                                            <div class="alert alert-warning">No hay persona con DNI <strong><?php echo htmlspecialchars($dni_fichaje); ?></strong>.</div>
                                            <?php if ($puede_alta_persona_desde_fichaje): ?>
                                                <div class="card border-primary mt-2">
                                                    <div class="card-header py-2 small fw-semibold">Alta rápida (solo datos obligatorios)</div>
                                                    <div class="card-body pt-3">
                                                        <form method="post" class="row g-2">
                                                            <input type="hidden" name="guardar_persona_desde_fichaje" value="1">
                                                            <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                                                            <input type="hidden" name="retorno_alta" value="rapido">
                                                            <input type="hidden" name="club_retorno" value="<?php echo $club_rapido_id; ?>">
                                                            <?php if ($categoria_rapido_id): ?><input type="hidden" name="categoria_retorno" value="<?php echo $categoria_rapido_id; ?>"><?php endif; ?>
                                                            <?php if ($funcion_fija_rapido): ?><input type="hidden" name="funcion_fija_retorno" value="jugador"><?php endif; ?>
                                                            <div class="col-md-6"><label class="form-label small mb-0">Nombre *</label><input type="text" name="nombre" class="form-control form-control-sm" required autocomplete="given-name"></div>
                                                            <div class="col-md-6"><label class="form-label small mb-0">Apellido *</label><input type="text" name="apellido" class="form-control form-control-sm" required autocomplete="family-name"></div>
                                                            <div class="col-md-6"><label class="form-label small mb-0">DNI *</label><input type="text" name="dni" class="form-control form-control-sm" value="<?php echo htmlspecialchars($dni_fichaje); ?>" required autocomplete="off"></div>
                                                            <div class="col-md-6"><label class="form-label small mb-0">Fecha de nacimiento *</label><input type="date" name="fecha_nacimiento" class="form-control form-control-sm" required></div>
                                                            <div class="col-md-6"><label class="form-label small mb-0">Email</label><input type="email" name="email" class="form-control form-control-sm" autocomplete="email"></div>
                                                            <div class="col-md-6"><label class="form-label small mb-0">Teléfono</label><input type="text" name="telefono" class="form-control form-control-sm" autocomplete="tel"></div>
                                                            <div class="col-12"><button type="submit" class="btn btn-primary btn-sm">Guardar persona y seguir</button></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <p class="small text-muted mb-0 mt-2">Sin permiso para cargar personas: pedí a un administrador que la dé de alta o que active tu permiso de fichaje.</p>
                                                <?php if (esAdmin()): ?><a href="personas_admin.php?solapa=buscar&amp;busqueda=<?php echo rawurlencode($dni_fichaje); ?>" class="btn btn-sm btn-outline-secondary mt-2">Abrir administración de personas</a><?php endif; ?>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                        <p class="text-muted small mt-2 mb-0">Para agilizar: fijar <strong>Jugador</strong> y <strong>categoría</strong> — 
                                            <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_rapido_id; ?>&funcion_fija=jugador<?php echo $categoria_rapido_id ? '&categoria_id='.$categoria_rapido_id : ''; ?>">Función: Jugador</a>
                                            <?php foreach ($categorias as $cat): ?>
                                                | <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_rapido_id; ?>&funcion_fija=jugador&categoria_id=<?php echo $cat['id']; ?>">Cat. <?php echo (int)($cat['año_nacimiento'] ?? 0); ?></a>
                                            <?php endforeach; ?>
                                        </p>
                                    <?php else: ?>
                                        <p class="mb-2"><strong>Persona:</strong> <?php echo htmlspecialchars($persona_para_fichar['apellido'] . ', ' . $persona_para_fichar['nombre']); ?></p>
                                        <?php if (!empty($clubes_ya_jugador)): ?>
                                        <div class="alert alert-warning py-2 mb-2">Atención: esta persona ya está fichada como jugador en <?php echo htmlspecialchars(implode(', ', $clubes_ya_jugador)); ?>. Para ficharla en otro club, elegilo abajo.</div>
                                        <?php endif; ?>
                                        <p class="mb-3"><a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_rapido_id; ?><?php echo $categoria_rapido_id ? '&categoria_id='.$categoria_rapido_id : ''; ?><?php echo $funcion_fija_rapido ? '&funcion_fija=jugador' : ''; ?>">Fichar otra persona (mismo club)</a></p>
                                        <form method="post">
                                            <input type="hidden" name="agregar_fichaje" value="1">
                                            <input type="hidden" name="origen_rapido" value="1">
                                            <input type="hidden" name="persona_id" value="<?php echo (int)$persona_para_fichar['id']; ?>">
                                            <?php if (!empty($clubes_ya_jugador)): ?>
                                            <div class="mb-2">
                                                <label class="form-label">Club *</label>
                                                <select name="club_id" class="form-select" required>
                                                    <?php foreach ($clubes as $c): ?>
                                                    <option value="<?php echo $c['id']; ?>"<?php echo (int)$c['id'] === (int)$club_rapido_id ? ' selected' : ''; ?>><?php echo htmlspecialchars($c['nombre']); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <small class="text-muted">Elegí otro club para fichar acá (si elegís el mismo ya fichado, no se permitirá).</small>
                                            </div>
                                            <?php else: ?>
                                            <input type="hidden" name="club_id" value="<?php echo $club_rapido_id; ?>">
                                            <?php endif; ?>
                                            <?php if ($funcion_fija_rapido): ?>
                                            <input type="hidden" name="funcion" value="jugador">
                                            <div class="mb-2">
                                                <strong>Función:</strong> Jugador (fija) — <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_rapido_id; ?><?php echo $categoria_rapido_id ? '&categoria_id='.$categoria_rapido_id : ''; ?>">Cambiar</a>
                                            </div>
                                            <?php if ($categoria_rapido_nombre && $categoria_rapido_id): ?>
                                            <input type="hidden" name="categoria_id" value="<?php echo $categoria_rapido_id; ?>">
                                            <div class="mb-2">
                                                <strong>Categoría:</strong> <?php echo htmlspecialchars($categoria_rapido_nombre); ?> (fija) — <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_rapido_id; ?>&funcion_fija=jugador">Cambiar</a>
                                            </div>
                                            <?php else: ?>
                                            <div class="mb-2">
                                                <label class="form-label">Categoría (año de nacimiento) *</label>
                                                <select name="categoria_id" class="form-select" required>
                                                    <option value="">—</option>
                                                    <?php foreach ($categorias as $cat): 
                                                        $sel = ($categoria_por_defecto_id !== null && (int)$cat['id'] === $categoria_por_defecto_id);
                                                    ?>
                                                        <option value="<?php echo $cat['id']; ?>"<?php echo $sel ? ' selected' : ''; ?>>Categoría <?php echo (int)($cat['año_nacimiento'] ?? 0); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <?php endif; ?>
                                            <?php else: ?>
                                            <div class="mb-2">
                                                <label class="form-label">Función *</label>
                                                <select name="funcion" id="funcion_rapido" class="form-select" required>
                                                    <?php foreach (['jugador'=>'Jugador','delegado'=>'Delegado','representante'=>'Representante','presidente'=>'Presidente','secretario'=>'Secretario'] as $k => $v): ?>
                                                        <option value="<?php echo $k; ?>"<?php echo ($funcion_fija_rapido && $k === 'jugador') ? ' selected' : ''; ?>><?php echo $v; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if ($funcion_fija_rapido): ?> <small class="text-muted">(fija: Jugador — <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_rapido_id; ?><?php echo $categoria_rapido_id ? '&categoria_id='.$categoria_rapido_id : ''; ?>">quitar fija</a>)</small><?php endif; ?>
                                            </div>
                                            <div class="mb-2" id="bloque_jugador_rapido" style="display:<?php echo $funcion_fija_rapido ? 'block' : 'none'; ?>;">
                                                <label class="form-label">Categoría (año de nacimiento)</label>
                                                <select name="categoria_id" class="form-select">
                                                    <option value="">—</option>
                                                    <?php foreach ($categorias as $cat): 
                                                        $sel = ($categoria_rapido_id !== null && (int)$cat['id'] === $categoria_rapido_id) || ($categoria_rapido_id === null && $categoria_por_defecto_id !== null && (int)$cat['id'] === $categoria_por_defecto_id);
                                                    ?>
                                                        <option value="<?php echo $cat['id']; ?>"<?php echo $sel ? ' selected' : ''; ?>>Categoría <?php echo (int)($cat['año_nacimiento'] ?? 0); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if ($categoria_rapido_nombre): ?> <small class="text-muted">(fija — <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=rapido&club_id=<?php echo $club_rapido_id; ?><?php echo $funcion_fija_rapido ? '&funcion_fija=jugador' : ''; ?>">quitar fija</a>)</small><?php endif; ?>
                                            </div>
                                            <?php endif; ?>
                                            <div class="mb-2">
                                                <label class="form-label">Observaciones</label>
                                                <input type="text" name="observaciones_fichaje" class="form-control" placeholder="Opcional">
                                            </div>
                                            <button type="submit" class="btn btn-primary">Fichar en este torneo</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-7">
                            <div class="card">
                                <div class="card-header">Fichajes de este club</div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover">
                                            <thead><tr><th>Función</th><th>Apellido, Nombre</th><th>Categoría</th><th></th></tr></thead>
                                            <tbody>
                                                <?php foreach ($fichajes_club_rapido as $f): ?>
                                                    <tr class="<?php echo !empty($f['tambien_jugador_otro_club']) ? 'text-danger' : ''; ?>">
                                                        <td><?php echo $funciones[$f['funcion']] ?? $f['funcion']; ?></td>
                                                        <td><?php echo htmlspecialchars($f['persona_apellido'] . ', ' . $f['persona_nombre']); ?></td>
                                                        <td><?php echo isset($f['categoria_año']) && $f['categoria_año'] !== null ? 'Categoría ' . (int)$f['categoria_año'] : '—'; ?></td>
                                                        <td>
                                                            <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este fichaje?');">
                                                                <input type="hidden" name="borrar_fichaje" value="1">
                                                                <input type="hidden" name="id" value="<?php echo $f['id']; ?>">
                                                                <button type="submit" class="btn btn-sm btn-outline-danger">Quitar</button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <?php if (empty($fichajes_club_rapido)): ?><p class="text-muted mb-0">Aún no hay fichajes de este club en el torneo.</p><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <script>
                    (function() {
                        var f = document.getElementById('funcion_rapido');
                        var bJug = document.getElementById('bloque_jugador_rapido');
                        if (f && bJug) {
                            function upd() {
                                var isJug = f.value === 'jugador';
                                bJug.style.display = isJug ? 'block' : 'none';
                            }
                            f.addEventListener('change', upd);
                            upd();
                        }
                    })();
                    </script>
                <?php endif; ?>
            </div>

            <!-- Pestaña Fichaje individual -->
            <div class="tab-pane fade <?php echo $mostrar_tab_fichajes ? 'show active' : ''; ?>" id="fichajes" role="tabpanel">
                <?php if (!$torneo_sel): ?>
                    <div class="alert alert-warning">Seleccioná un torneo.</div>
                <?php else: ?>
                <div class="row">
                    <div class="col-lg-5">
                        <?php if ($persona_para_fichar === null): ?>
                            <!-- Paso 1: Pedir DNI -->
                            <div class="card mb-4">
                                <div class="card-header">Fichar en torneo: <?php echo htmlspecialchars($torneo_sel['nombre']); ?></div>
                                <div class="card-body">
                                    <p class="text-muted">Ingresá el DNI de la persona a fichar.</p>
                                    <form method="get" class="mb-3">
                                        <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                                        <input type="hidden" name="tab" value="fichajes">
                                        <div class="input-group">
                                            <input type="text" name="dni" class="form-control" placeholder="DNI" value="<?php echo htmlspecialchars($dni_fichaje); ?>" required autofocus>
                                            <button type="submit" class="btn btn-primary">Continuar</button>
                                        </div>
                                    </form>
                                    <?php if ($dni_fichaje !== ''): ?>
                                        <div class="alert alert-warning">No hay ninguna persona con DNI <strong><?php echo htmlspecialchars($dni_fichaje); ?></strong>.</div>
                                        <?php if ($puede_alta_persona_desde_fichaje): ?>
                                            <div class="card border-primary mt-2">
                                                <div class="card-header py-2 small fw-semibold">Alta rápida de persona</div>
                                                <div class="card-body pt-3">
                                                    <form method="post" class="row g-2">
                                                        <input type="hidden" name="guardar_persona_desde_fichaje" value="1">
                                                        <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                                                        <input type="hidden" name="retorno_alta" value="fichajes">
                                                        <div class="col-md-6"><label class="form-label small mb-0">Nombre *</label><input type="text" name="nombre" class="form-control form-control-sm" required autocomplete="given-name"></div>
                                                        <div class="col-md-6"><label class="form-label small mb-0">Apellido *</label><input type="text" name="apellido" class="form-control form-control-sm" required autocomplete="family-name"></div>
                                                        <div class="col-md-6"><label class="form-label small mb-0">DNI *</label><input type="text" name="dni" class="form-control form-control-sm" value="<?php echo htmlspecialchars($dni_fichaje); ?>" required autocomplete="off"></div>
                                                        <div class="col-md-6"><label class="form-label small mb-0">Fecha de nacimiento *</label><input type="date" name="fecha_nacimiento" class="form-control form-control-sm" required></div>
                                                        <div class="col-md-6"><label class="form-label small mb-0">Email</label><input type="email" name="email" class="form-control form-control-sm" autocomplete="email"></div>
                                                        <div class="col-md-6"><label class="form-label small mb-0">Teléfono</label><input type="text" name="telefono" class="form-control form-control-sm" autocomplete="tel"></div>
                                                        <div class="col-12"><button type="submit" class="btn btn-primary btn-sm">Guardar persona y fichar</button></div>
                                                    </form>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <p class="small text-muted mb-0">Sin permiso para cargar personas: pedí a un administrador que la dé de alta o que active tu permiso de fichaje.</p>
                                            <?php if (esAdmin()): ?><a href="personas_admin.php?solapa=buscar&amp;busqueda=<?php echo rawurlencode($dni_fichaje); ?>" class="btn btn-sm btn-outline-secondary mt-2">Administración de personas</a><?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <!-- Paso 2: Completar fichaje (persona encontrada) -->
                            <div class="card mb-4">
                                <div class="card-header">Fichar en torneo: <?php echo htmlspecialchars($torneo_sel['nombre']); ?></div>
                                <div class="card-body">
                                    <p class="mb-2"><strong>Persona:</strong> <?php echo htmlspecialchars($persona_para_fichar['apellido'] . ', ' . $persona_para_fichar['nombre']); ?> <?php if (!empty($persona_para_fichar['dni'])) echo ' (DNI ' . htmlspecialchars($persona_para_fichar['dni']) . ')'; ?></p>
                                    <?php if (!empty($clubes_ya_jugador)): ?>
                                    <div class="alert alert-warning py-2 mb-2">Atención: esta persona ya está fichada como jugador en <?php echo htmlspecialchars(implode(', ', $clubes_ya_jugador)); ?>. Se permite ficharla en otro club.</div>
                                    <?php endif; ?>
                                    <p class="mb-3"><a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=fichajes">Fichar otra persona</a></p>
                                    <form method="post">
                                        <input type="hidden" name="agregar_fichaje" value="1">
                                        <input type="hidden" name="persona_id" value="<?php echo (int)$persona_para_fichar['id']; ?>">
                                        <div class="mb-2">
                                            <label class="form-label">Función *</label>
                                            <select name="funcion" id="funcion_fichaje" class="form-select" required>
                                                <?php foreach ($funciones as $k => $v): ?>
                                                    <option value="<?php echo $k; ?>"><?php echo $v; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-2" id="bloque_club">
                                            <label class="form-label">Club *</label>
                                            <select name="club_id" class="form-select" id="club_id_select">
                                                <option value="">Seleccionar...</option>
                                                <?php foreach ($clubes as $c): ?>
                                                    <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <small class="text-muted">Para árbitro no se asigna club.</small>
                                        </div>
                                        <div class="mb-2" id="bloque_jugador" style="display:none;">
                                            <label class="form-label">Categoría (año de nacimiento)</label>
                                            <select name="categoria_id" class="form-select">
                                                <option value="">—</option>
                                                <?php foreach ($categorias as $cat): ?>
                                                    <option value="<?php echo $cat['id']; ?>"<?php echo ($categoria_por_defecto_id !== null && (int)$cat['id'] === $categoria_por_defecto_id) ? ' selected' : ''; ?>>Categoría <?php echo (int)($cat['año_nacimiento'] ?? 0); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">Observaciones</label>
                                            <input type="text" name="observaciones_fichaje" class="form-control" placeholder="Opcional">
                                        </div>
                                        <button type="submit" class="btn btn-primary">Fichar en este torneo</button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header">Fichajes en este torneo</div>
                            <div class="card-body">
                                <form method="get" class="mb-3">
                                    <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                                    <input type="hidden" name="tab" value="fichajes">
                                    <?php if ($dni_fichaje !== ''): ?><input type="hidden" name="dni" value="<?php echo htmlspecialchars($dni_fichaje); ?>"><?php endif; ?>
                                    <label class="form-label small text-muted mb-1">Buscar por apellido, nombre, DNI o club</label>
                                    <div class="input-group">
                                        <input type="text" name="busqueda_fichajes" class="form-control" placeholder="Ej.: García o 35123456 o nombre del club" value="<?php echo htmlspecialchars($busqueda_fichajes); ?>" autocomplete="off">
                                        <button type="submit" class="btn btn-outline-primary">Buscar</button>
                                        <?php if ($busqueda_fichajes !== ''): ?>
                                            <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=fichajes<?php echo $dni_fichaje !== '' ? '&dni=' . rawurlencode($dni_fichaje) : ''; ?>" class="btn btn-outline-secondary">Limpiar</a>
                                        <?php endif; ?>
                                    </div>
                                </form>
                                <?php if ($busqueda_fichajes === ''): ?>
                                    <p class="text-muted mb-0">Escribí en el buscador y pulsá <strong>Buscar</strong> para ver fichajes de este torneo (no se cargan todos de entrada).</p>
                                <?php else: ?>
                                    <?php if (empty($fichajes)): ?>
                                        <p class="text-muted mb-0">No hay fichajes que coincidan con «<?php echo htmlspecialchars($busqueda_fichajes); ?>».</p>
                                    <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover">
                                        <thead><tr><th>Función</th><th>Apellido, Nombre</th><th>Club</th><th>Categoría</th><th class="text-end">Acciones</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($fichajes as $f): ?>
                                                <?php
                                                $cf_club = ($f['club_id'] !== null && $f['club_id'] !== '') ? (int)$f['club_id'] : '';
                                                $cf_cat = ($f['categoria_id'] !== null && $f['categoria_id'] !== '') ? (int)$f['categoria_id'] : '';
                                                $cf_dni = (string)($f['persona_dni'] ?? '');
                                                ?>
                                                <tr>
                                                    <td><?php echo $funciones[$f['funcion']] ?? $f['funcion']; ?></td>
                                                    <td><?php echo htmlspecialchars($f['persona_apellido'] . ', ' . $f['persona_nombre']); ?></td>
                                                    <td><?php echo $f['club_nombre'] ? htmlspecialchars($f['club_nombre']) : '—'; ?></td>
                                                    <td><?php echo isset($f['categoria_año']) && $f['categoria_año'] !== null ? 'Categoría ' . (int)$f['categoria_año'] : '—'; ?></td>
                                                    <td class="text-end text-nowrap">
                                                        <?php if ($puede_cambiar_funcion_fichaje && ($f['funcion'] ?? '') !== 'jugador'): ?>
                                                        <button type="button" class="btn btn-sm btn-outline-primary btn-cambiar-funcion-fichaje me-1"
                                                            data-fichaje-id="<?php echo (int)$f['id']; ?>"
                                                            data-funcion="<?php echo htmlspecialchars($f['funcion']); ?>"
                                                            data-club-id="<?php echo $cf_club === '' ? '' : (int)$cf_club; ?>"
                                                            data-categoria-id="<?php echo $cf_cat === '' ? '' : (int)$cf_cat; ?>"
                                                            data-dni="<?php echo htmlspecialchars($cf_dni); ?>">Cambiar función</button>
                                                        <?php endif; ?>
                                                        <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar este fichaje?');">
                                                            <input type="hidden" name="borrar_fichaje" value="1">
                                                            <input type="hidden" name="id" value="<?php echo $f['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger">Quitar</button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php if ($puede_cambiar_funcion_fichaje): ?>
                    <div class="modal fade" id="modalCambiarFuncionFichaje" tabindex="-1" aria-labelledby="modalCambiarFuncionFichajeLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="modalCambiarFuncionFichajeLabel">Cambiar función del fichaje</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                </div>
                                <form method="post" id="formCambiarFuncionFichaje">
                                    <div class="modal-body">
                                        <input type="hidden" name="cambiar_funcion_fichaje" value="1">
                                        <input type="hidden" name="fichaje_id" id="cf_fichaje_id" value="">
                                        <input type="hidden" name="redirect_dni" id="cf_redirect_dni" value="">
                                        <p class="small text-muted mb-3">Se actualiza el mismo registro (no se duplica la persona en el torneo). Si la nueva función ya está ocupada en ese club, el sistema lo rechaza.</p>
                                        <div class="mb-3">
                                            <label class="form-label" for="cf_nueva_funcion">Nueva función</label>
                                            <select name="nueva_funcion" id="cf_nueva_funcion" class="form-select" required>
                                                <?php foreach ($funciones as $k => $v): ?>
                                                    <option value="<?php echo htmlspecialchars($k); ?>"><?php echo htmlspecialchars($v); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-3" id="cf_bloque_club">
                                            <label class="form-label" for="cf_club_id">Club</label>
                                            <select name="club_id_nuevo" id="cf_club_id" class="form-select">
                                                <option value="">Mantener el club actual (si ya tiene)</option>
                                                <?php foreach ($clubes as $c): ?>
                                                    <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <small class="text-muted">Obligatorio para funciones con club; si el fichaje ya tenía club podés dejar “Mantener…” y elegir solo si querés cambiarlo.</small>
                                        </div>
                                        <div class="mb-0" id="cf_bloque_categoria" style="display:none;">
                                            <label class="form-label" for="cf_categoria_id">Categoría (jugador)</label>
                                            <select name="categoria_id_nuevo" id="cf_categoria_id" class="form-select">
                                                <option value="">Mantener la categoría actual (si ya es jugador)</option>
                                                <?php foreach ($categorias as $cat): ?>
                                                    <option value="<?php echo (int)$cat['id']; ?>">Categoría <?php echo (int)($cat['año_nacimiento'] ?? 0); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                                        <button type="submit" class="btn btn-primary">Guardar</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <script>
                    (function() {
                        var modalEl = document.getElementById('modalCambiarFuncionFichaje');
                        var selFun = document.getElementById('cf_nueva_funcion');
                        var bloClub = document.getElementById('cf_bloque_club');
                        var bloCat = document.getElementById('cf_bloque_categoria');
                        var selClub = document.getElementById('cf_club_id');
                        var selCat = document.getElementById('cf_categoria_id');
                        var hidId = document.getElementById('cf_fichaje_id');
                        var hidDni = document.getElementById('cf_redirect_dni');
                        var formCf = document.getElementById('formCambiarFuncionFichaje');
                        var cfAbrioConClub = false;
                        var cfAbrioConCategoria = false;
                        if (!modalEl || !selFun || !bloClub || !bloCat || !formCf) return;
                        function cfToggleBloques() {
                            var esArb = selFun.value === 'arbitro';
                            var esJug = selFun.value === 'jugador';
                            bloClub.style.display = esArb ? 'none' : 'block';
                            bloCat.style.display = esJug ? 'block' : 'none';
                        }
                        selFun.addEventListener('change', cfToggleBloques);
                        document.querySelectorAll('.btn-cambiar-funcion-fichaje').forEach(function(btn) {
                            btn.addEventListener('click', function() {
                                hidId.value = btn.getAttribute('data-fichaje-id') || '';
                                hidDni.value = btn.getAttribute('data-dni') || '';
                                var f0 = btn.getAttribute('data-funcion') || 'jugador';
                                selFun.value = f0;
                                var cid = btn.getAttribute('data-club-id');
                                cfAbrioConClub = !!(cid && String(cid) !== '');
                                selClub.value = cfAbrioConClub ? String(cid) : '';
                                var catid = btn.getAttribute('data-categoria-id');
                                cfAbrioConCategoria = !!(catid && String(catid) !== '');
                                selCat.value = cfAbrioConCategoria ? String(catid) : '';
                                cfToggleBloques();
                                var m = bootstrap.Modal.getOrCreateInstance(modalEl);
                                m.show();
                            });
                        });
                        formCf.addEventListener('submit', function(ev) {
                            if (selFun.value === 'arbitro') return;
                            if ((!selClub.value || selClub.value === '') && !cfAbrioConClub) {
                                ev.preventDefault();
                                alert('Elegí un club para esta función.');
                                return false;
                            }
                            if (selFun.value === 'jugador' && (!selCat.value || selCat.value === '') && !cfAbrioConCategoria) {
                                ev.preventDefault();
                                alert('Elegí una categoría para jugador.');
                                return false;
                            }
                        });
                    })();
                    </script>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Pestaña Fichajes duplicados -->
            <div class="tab-pane fade <?php echo $tab_duplicados ? 'show active' : ''; ?>" id="duplicados" role="tabpanel">
                <?php if (!$torneo_sel): ?>
                    <div class="alert alert-warning">Seleccioná un torneo.</div>
                <?php else: ?>
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Jugadores fichados en más de un club</span>
                        <span class="d-flex gap-1">
                            <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=duplicados&export_duplicados_xlsx=1<?php if (!empty($orden_dup) && $orden_dup !== 'club') echo '&orden_dup=' . urlencode($orden_dup); ?><?php if ($filter_club_id) echo '&filter_club_id=' . $filter_club_id; ?>" class="btn btn-sm btn-outline-success">Exportar a Excel (.xlsx)</a>
                            <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=duplicados&export_duplicados_pdf=1<?php if (!empty($orden_dup) && $orden_dup !== 'club') echo '&orden_dup=' . urlencode($orden_dup); ?><?php if ($filter_club_id) echo '&filter_club_id=' . $filter_club_id; ?>" class="btn btn-sm btn-outline-success" target="_blank">Exportar a PDF</a>
                        </span>
                    </div>
                    <div class="card-body">
                        <?php if (empty($jugadores_duplicados)): ?>
                            <p class="text-muted mb-0">No hay jugadores con fichaje en más de un club en este torneo.</p>
                        <?php else: ?>
                            <p class="mb-2 small text-muted d-flex align-items-center flex-wrap gap-2">
                                <span>Filtrar por club:</span>
                                <select class="form-select form-select-sm" style="width: auto; max-width: 220px;" onchange="window.location.href=this.value">
                                    <option value="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=duplicados&orden_dup=<?php echo urlencode($orden_dup ?? 'club'); ?>">Todos</option>
                                    <?php foreach ($clubes_dup as $cid => $cnom): ?>
                                    <option value="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=duplicados&orden_dup=<?php echo urlencode($orden_dup ?? 'club'); ?>&filter_club_id=<?php echo $cid; ?>"<?php echo $filter_club_id === $cid ? ' selected' : ''; ?>><?php echo htmlspecialchars($cnom); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </p>
                            <p class="mb-2 small text-muted d-flex align-items-center flex-wrap gap-2">
                                <span>Ordenar por:</span>
                                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=duplicados&orden_dup=apellido<?php if ($filter_club_id) echo '&filter_club_id=' . $filter_club_id; ?>" class="<?php echo ($orden_dup ?? 'club') === 'apellido' ? 'fw-bold' : ''; ?>">Apellido</a>
                                <span>|</span>
                                <a href="fichaje.php?torneo_id=<?php echo $torneo_id; ?>&tab=duplicados&orden_dup=club<?php if ($filter_club_id) echo '&filter_club_id=' . $filter_club_id; ?>" class="<?php echo ($orden_dup ?? 'club') === 'club' ? 'fw-bold' : ''; ?>">Club (después por categoría)</a>
                            </p>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover">
                                    <thead><tr><th>Categoría</th><th>Jugador</th><th>Club</th><th>También fichado en</th><th>Estado</th><th></th></tr></thead>
                                    <tbody>
                                        <?php
                                        $club_anterior = null;
                                        foreach ($listado_dup as $f):
                                            $esta_inhabilitado = (isset($f['activo']) && (int)$f['activo'] === 0);
                                            $otros_clubes = array_filter($jugadores_duplicados, function($r) use ($f) {
                                                return (int)$r['persona_id'] === (int)$f['persona_id'] && (string)($r['club_nombre'] ?? '') !== (string)($f['club_nombre'] ?? '');
                                            });
                                            $otros_clubes_str = implode(', ', array_unique(array_column($otros_clubes, 'club_nombre')));
                                            $club_actual = (string)($f['club_nombre'] ?? '');
                                            if ($club_anterior !== null && $club_anterior !== $club_actual):
                                        ?>
                                            <tr><td colspan="6" class="border-top pt-2 pb-1"></td></tr>
                                        <?php endif; ?>
                                            <tr class="<?php echo $esta_inhabilitado ? 'table-secondary' : ''; ?>">
                                                <td><?php echo isset($f['categoria_año']) && $f['categoria_año'] !== null ? (int)$f['categoria_año'] : '—'; ?></td>
                                                <td><?php echo htmlspecialchars($f['persona_apellido'] . ', ' . $f['persona_nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($f['club_nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($otros_clubes_str); ?></td>
                                                <td>
                                                    <?php if ($esta_inhabilitado): ?>
                                                        <span class="badge bg-secondary">Inhabilitado para este club</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-success">Activo</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?php if ($esta_inhabilitado): ?>
                                                        <form method="post" class="d-inline" onsubmit="return confirm('¿Rehabilitar a este jugador en este club?');">
                                                            <input type="hidden" name="rehabilitar_fichaje" value="1">
                                                        <input type="hidden" name="id" value="<?php echo $f['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-success">Rehabilitar</button>
                                                    </form>
                                                    <?php else: ?>
                                                        <form method="post" class="d-inline" onsubmit="return confirm('¿Inhabilitar a este jugador en este club? Seguirá apareciendo aquí como inhabilitado para este club.');">
                                                            <input type="hidden" name="inhabilitar_fichaje" value="1">
                                                            <input type="hidden" name="id" value="<?php echo $f['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-warning">Inhabilitar en este club</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php
                                            $club_anterior = $club_actual;
                                        endforeach;
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
        <!-- fin vista opción (tab-content) -->

        <?php if (!$mostrar_cuadros): ?>
        <script>
        (function() {
            var funcionSelect = document.getElementById('funcion_fichaje');
            if (!funcionSelect) return;
            var bloqueClub = document.getElementById('bloque_club');
            var bloqueJugador = document.getElementById('bloque_jugador');
            var clubSelect = document.getElementById('club_id_select');
            function actualizarBloques() {
                var f = funcionSelect.value;
                if (f === 'arbitro') {
                    bloqueClub.style.display = 'none';
                    clubSelect.removeAttribute('required');
                    clubSelect.value = '';
                } else {
                    bloqueClub.style.display = 'block';
                    clubSelect.setAttribute('required', 'required');
                }
                if (f === 'jugador') {
                    bloqueJugador.style.display = 'block';
                } else {
                    bloqueJugador.style.display = 'none';
                }
            }
            funcionSelect.addEventListener('change', actualizarBloques);
            actualizarBloques();
        })();
        </script>
        <?php endif; ?>

        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
