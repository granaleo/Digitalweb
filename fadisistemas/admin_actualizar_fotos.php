<?php
/**
 * Actualizar fotos y datos de personas fichadas. Filtro por modo: solo foto, fotos y datos, solo datos (criterio alineado al botón Datos).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/persona_foto_optimizar.php';

requireAuth();

if (esArbitro()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$puede = esAdmin() || tienePermiso('fichaje') || esDelegado();
if (!$puede) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$acceso_total = esAdmin() || (!esDelegado() && tienePermiso('fichaje'));
$delegado_club_id = esDelegado() ? (int) getDelegadoClubId() : 0;
$delegado_torneo_id = esDelegado() ? (int) getDelegadoTorneoId() : 0;
$persona_sesion_id = function_exists('getPersonaIdSesionActual') ? (int) (getPersonaIdSesionActual() ?? 0) : 0;

$db = Database::getInstance();
$torneo_principal_id = 0;
$r_principal = $db->query("SELECT id FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC, id DESC LIMIT 1");
if ($r_principal && $r_principal->num_rows > 0) {
    $torneo_principal_id = (int) ($r_principal->fetch_assoc()['id'] ?? 0);
}

$funciones_validas = ['jugador', 'delegado', 'representante', 'presidente', 'secretario', 'arbitro'];
$f_func = trim((string) ($_GET['funcion'] ?? ''));
if ($f_func !== '' && !in_array($f_func, $funciones_validas, true)) {
    $f_func = '';
}
$modos_validos = ['solo_foto', 'fotos_y_datos', 'solo_datos'];
$modo_default_sesion = esDelegado() ? 'fotos_y_datos' : 'solo_datos';
$f_modo_raw = isset($_GET['modo']) ? trim((string) $_GET['modo']) : '';
$f_modo = in_array($f_modo_raw, $modos_validos, true) ? $f_modo_raw : $modo_default_sesion;
$modos_etiquetas = [
    'solo_foto' => 'Solo foto',
    'fotos_y_datos' => 'Fotos y datos',
    'solo_datos' => 'Solo datos',
];
if ($acceso_total) {
    $f_torneo = (int) ($_GET['torneo_id'] ?? ($torneo_principal_id > 0 ? $torneo_principal_id : 0));
    $f_zona = (int) ($_GET['zona_id'] ?? 0);
    $f_club = (int) ($_GET['club_id'] ?? 0);
    $f_cat = (int) ($_GET['categoria_id'] ?? 0);
} else {
    $f_torneo = (int) ($_GET['torneo_id'] ?? ($delegado_torneo_id > 0 ? $delegado_torneo_id : ($torneo_principal_id > 0 ? $torneo_principal_id : 0)));
    $f_zona = (int) ($_GET['zona_id'] ?? 0);
    $f_club = $delegado_club_id;
    $f_cat = (int) ($_GET['categoria_id'] ?? 0);
}
if ($acceso_total && $f_torneo < 1) {
    $f_zona = 0;
    $f_club = 0;
}
$zonas_permitidas_delegado = [];
if (!$acceso_total && $f_torneo > 0 && $delegado_club_id > 0) {
    $rz_perm = $db->query("SELECT DISTINCT z.id
        FROM equipos_torneo et
        INNER JOIN zonas_torneo z ON z.id = et.zona_id AND z.torneo_id = et.torneo_id AND z.activa = 1
        WHERE et.torneo_id = " . (int) $f_torneo . " AND et.club_id = " . (int) $delegado_club_id . " AND et.activo = 1
        ORDER BY z.nombre");
    $primera_zona_permitida = 0;
    if ($rz_perm) {
        while ($row = $rz_perm->fetch_assoc()) {
            $zid = (int) ($row['id'] ?? 0);
            if ($zid > 0) {
                $zonas_permitidas_delegado[$zid] = true;
                if ($primera_zona_permitida <= 0) {
                    $primera_zona_permitida = $zid;
                }
            }
        }
    }
    if ($f_zona <= 0 && $primera_zona_permitida > 0) {
        $f_zona = $primera_zona_permitida;
    }
    if ($f_zona > 0 && !isset($zonas_permitidas_delegado[$f_zona])) {
        $f_zona = $primera_zona_permitida > 0 ? $primera_zona_permitida : 0;
    }
}
$filtros = [
    'torneo_id' => $f_torneo,
    'modo' => $f_modo,
    'funcion' => $f_func,
    'zona_id' => $f_zona,
    'club_id' => $f_club,
    'categoria_id' => $f_cat,
];

/**
 * @return bool true si la persona puede recibir foto por quien está logueado
 */
function admin_actualizar_fotos_permite_persona(Database $db, int $persona_id, bool $acceso_total, int $delegado_club_id): bool
{
    if ($persona_id < 1) {
        return false;
    }
    if ($acceso_total) {
        return true;
    }
    if ($delegado_club_id < 1) {
        return false;
    }
    $pid = (int) $persona_id;
    $cid = (int) $delegado_club_id;
    $r = $db->query("SELECT 1 AS ok FROM fichajes_torneo f INNER JOIN torneos t ON t.id = f.torneo_id AND t.activo = 1 WHERE f.persona_id = $pid AND f.club_id = $cid AND f.activo = 1 LIMIT 1");

    return $r && $r->num_rows > 0;
}

/**
 * Devuelve true si el campo se considera faltante para completar datos básicos.
 */
function admin_actualizar_fotos_es_faltante(string $campo, array $persona): bool
{
    $v = trim((string)($persona[$campo] ?? ''));
    if ($campo === 'dni') {
        return $v === '' || stripos($v, 'SIN-DNI-') === 0;
    }
    if ($campo === 'fecha_nacimiento') {
        return $v === '' || $v === '0000-00-00';
    }
    if ($campo === 'nombre') {
        return $v === '' || strcasecmp($v, 'Sin nombre') === 0;
    }
    if ($campo === 'apellido') {
        return $v === '' || strcasecmp($v, 'Sin apellido') === 0;
    }
    return $v === '';
}

/**
 * DNI numérico alto: se marca como incoherente.
 */
function admin_actualizar_fotos_dni_incoherente(array $persona, int $umbral = 100000000): bool
{
    $dni = trim((string)($persona['dni'] ?? ''));
    if ($dni === '' || stripos($dni, 'SIN-DNI-') === 0) {
        return false;
    }
    if (!preg_match('/^[0-9]+$/', $dni)) {
        return false;
    }
    return (int)$dni > $umbral;
}

$mensaje = '';
$tipo_mensaje = '';
if (isset($_GET['foto_ok']) && (string) $_GET['foto_ok'] === '1') {
    $mensaje = 'Foto guardada correctamente.';
    $tipo_mensaje = 'success';
}
if (isset($_GET['datos_ok']) && (string) $_GET['datos_ok'] === '1') {
    $mensaje = 'Datos faltantes actualizados correctamente.';
    $tipo_mensaje = 'success';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['admin_actualizar_foto_guardar'])) {
    $persona_id = isset($_POST['persona_id']) ? (int) $_POST['persona_id'] : 0;
    if (!admin_actualizar_fotos_permite_persona($db, $persona_id, $acceso_total, $delegado_club_id)) {
        $mensaje = 'No tenés permiso para actualizar la foto de esa persona.';
        $tipo_mensaje = 'danger';
    } else {
        $raw = '';
        $b64 = (string) ($_POST['foto_base64'] ?? '');
        if ($b64 !== '' && preg_match('/^data:image\/(\w+);base64,/', $b64)) {
            $dec = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $b64), true);
            if ($dec !== false && $dec !== '') {
                $raw = $dec;
            }
        } elseif (!empty($_FILES['foto']['tmp_name']) && is_uploaded_file($_FILES['foto']['tmp_name'])) {
            $raw = (string) file_get_contents($_FILES['foto']['tmp_name']);
        }
        if ($raw === '') {
            $mensaje = 'No se recibió ninguna imagen.';
            $tipo_mensaje = 'warning';
        } else {
            $err = persona_foto_guardar_optimizada($db, $persona_id, $raw);
            if ($err !== null) {
                $mensaje = $err;
                $tipo_mensaje = 'danger';
            } else {
                auditLog('modificacion', 'personas', 'Foto cargada desde Actualizar fotos', 'persona_id=' . $persona_id);
                $q = [
                    'torneo_id' => (int) ($_POST['filt_torneo_id'] ?? 0),
                    'zona_id' => (int) ($_POST['filt_zona_id'] ?? 0),
                    'club_id' => (int) ($_POST['filt_club_id'] ?? 0),
                    'categoria_id' => (int) ($_POST['filt_categoria_id'] ?? 0),
                    'foto_ok' => 1,
                ];
                $ffpost = (string) ($_POST['filt_funcion'] ?? '');
                if ($ffpost !== '') {
                    $q['funcion'] = $ffpost;
                }
                $qm = trim((string) ($_POST['filt_modo'] ?? ''));
                $q['modo'] = in_array($qm, $modos_validos, true) ? $qm : $modo_default_sesion;
                header('Location: admin_actualizar_fotos.php?' . http_build_query($q));
                exit;
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['admin_actualizar_datos_faltantes_guardar'])) {
    $persona_id_form = isset($_POST['persona_id']) ? (int)$_POST['persona_id'] : 0;
    if ($persona_id_form <= 0 || !admin_actualizar_fotos_permite_persona($db, $persona_id_form, $acceso_total, $delegado_club_id)) {
        $mensaje = 'No tenés permiso para completar datos de esa persona.';
        $tipo_mensaje = 'danger';
    } else {
        $r_persona = $db->query("SELECT id, nombre, apellido, dni, fecha_nacimiento FROM personas WHERE id = " . (int)$persona_id_form . " LIMIT 1");
        if (!$r_persona || $r_persona->num_rows === 0) {
            $mensaje = 'No se encontró la persona para completar datos.';
            $tipo_mensaje = 'danger';
        } else {
            $persona_actual = $r_persona->fetch_assoc();
            $sets = [];
            $tipos = '';
            $params = [];

            if (admin_actualizar_fotos_es_faltante('nombre', $persona_actual)) {
                $nombre_new = mb_substr(trim((string)($_POST['nombre'] ?? '')), 0, 100);
                if ($nombre_new !== '') {
                    $sets[] = 'nombre = ?';
                    $tipos .= 's';
                    $params[] = $nombre_new;
                }
            }
            if (admin_actualizar_fotos_es_faltante('apellido', $persona_actual)) {
                $apellido_new = mb_substr(trim((string)($_POST['apellido'] ?? '')), 0, 100);
                if ($apellido_new !== '') {
                    $sets[] = 'apellido = ?';
                    $tipos .= 's';
                    $params[] = $apellido_new;
                }
            }
            $dni_es_faltante = admin_actualizar_fotos_es_faltante('dni', $persona_actual);
            $dni_incoherente = admin_actualizar_fotos_dni_incoherente($persona_actual);
            if ($dni_es_faltante || $dni_incoherente) {
                $dni_new = mb_substr(trim((string)($_POST['dni'] ?? '')), 0, 20);
                if ($dni_new !== '') {
                    $sets[] = 'dni = ?';
                    $tipos .= 's';
                    $params[] = $dni_new;
                }
            }
            if (admin_actualizar_fotos_es_faltante('fecha_nacimiento', $persona_actual)) {
                $fecha_new = trim((string)($_POST['fecha_nacimiento'] ?? ''));
                if ($fecha_new !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_new)) {
                    $sets[] = 'fecha_nacimiento = ?';
                    $tipos .= 's';
                    $params[] = $fecha_new;
                }
            }

            if (empty($sets)) {
                $mensaje = 'No hay nuevos datos faltantes para guardar.';
                $tipo_mensaje = 'warning';
            } else {
                $sql_upd = "UPDATE personas SET " . implode(', ', $sets) . " WHERE id = ?";
                $stmt_upd = $db->prepare($sql_upd);
                if ($stmt_upd) {
                    $tipos .= 'i';
                    $params[] = $persona_id_form;
                    $stmt_upd->bind_param($tipos, ...$params);
                    if ($stmt_upd->execute()) {
                        auditLog('modificacion', 'personas', 'Completa datos faltantes desde Actualizar fotos', 'persona_id=' . $persona_id_form);
                        $q = [
                            'torneo_id' => (int)($_POST['filt_torneo_id'] ?? 0),
                            'zona_id' => (int)($_POST['filt_zona_id'] ?? 0),
                            'club_id' => (int)($_POST['filt_club_id'] ?? 0),
                            'categoria_id' => (int)($_POST['filt_categoria_id'] ?? 0),
                            'datos_ok' => 1,
                        ];
                        $ffpost = (string)($_POST['filt_funcion'] ?? '');
                        if ($ffpost !== '') {
                            $q['funcion'] = $ffpost;
                        }
                        $qm = trim((string)($_POST['filt_modo'] ?? ''));
                        $q['modo'] = in_array($qm, $modos_validos, true) ? $qm : $modo_default_sesion;
                        header('Location: admin_actualizar_fotos.php?' . http_build_query($q));
                        exit;
                    } else {
                        $mensaje = 'No se pudieron guardar los datos faltantes.';
                        $tipo_mensaje = 'danger';
                    }
                } else {
                    $mensaje = 'No se pudo preparar la actualización de datos.';
                    $tipo_mensaje = 'danger';
                }
            }
        }
    }
}

$sql = "SELECT DISTINCT p.id, p.apellido, p.nombre, p.dni, p.fecha_nacimiento, p.foto, f.funcion AS funcion_fichaje,
 CASE
        WHEN f.funcion = 'arbitro' THEN TRIM(CONCAT('Árbitro', IF(l.nombre IS NULL OR TRIM(l.nombre) = '', '', CONCAT(' · ', l.nombre))))
        ELSE IFNULL(c.nombre, '')
    END AS club_nombre,
    t.nombre AS torneo_nombre,
    (SELECT z2.nombre FROM equipos_torneo et2 INNER JOIN zonas_torneo z2 ON z2.id = et2.zona_id
        WHERE et2.torneo_id = f.torneo_id AND et2.club_id = f.club_id AND et2.activo = 1 ORDER BY et2.id LIMIT 1) AS division_nombre,
    (SELECT cat2.nombre FROM categorias cat2 WHERE cat2.id = f.categoria_id LIMIT 1) AS categoria_nombre,
    cat_sort.año_nacimiento AS categoria_año_nac
 FROM personas p
    INNER JOIN fichajes_torneo f ON f.persona_id = p.id AND f.activo = 1
    INNER JOIN torneos t ON t.id = f.torneo_id AND t.activo = 1
    LEFT JOIN clubes c ON c.id = f.club_id
    LEFT JOIN ligas_arbitros l ON l.id = f.liga_arbitro_id
    LEFT JOIN categorias cat_sort ON cat_sort.id = f.categoria_id
    WHERE (
        (f.club_id IS NOT NULL AND c.id IS NOT NULL)
        OR f.funcion = 'arbitro'
    )";
$sql_sin_foto = '(p.foto IS NULL OR TRIM(p.foto) = \'\')';
$sql_datos_btn = '(
        TRIM(COALESCE(p.nombre, \'\')) = \'\'
        OR LOWER(TRIM(COALESCE(p.nombre, \'\'))) = \'sin nombre\'
        OR TRIM(COALESCE(p.apellido, \'\')) = \'\'
        OR LOWER(TRIM(COALESCE(p.apellido, \'\'))) = \'sin apellido\'
        OR TRIM(COALESCE(p.dni, \'\')) = \'\'
        OR UPPER(TRIM(COALESCE(p.dni, \'\'))) LIKE \'SIN-DNI-%\'
        OR (
            TRIM(COALESCE(p.dni, \'\')) REGEXP \'^[0-9]+$\'
            AND CAST(TRIM(COALESCE(p.dni, \'\')) AS UNSIGNED) > 100000000
        )
        OR p.fecha_nacimiento IS NULL
        OR p.fecha_nacimiento = \'0000-00-00\'
    )';
if ($f_modo === 'solo_foto') {
    $sql .= " AND ($sql_sin_foto) AND NOT ($sql_datos_btn)";
} elseif ($f_modo === 'fotos_y_datos') {
    $sql .= " AND (($sql_sin_foto) OR ($sql_datos_btn))";
} else {
    $sql .= " AND ($sql_datos_btn)";
}
if (!$acceso_total) {
    if ($f_torneo > 0) {
        $sql .= ' AND f.torneo_id = ' . (int) $f_torneo;
    }
    if ($delegado_club_id > 0) {
        $sql .= ' AND f.club_id = ' . (int) $delegado_club_id;
    }
} elseif ($f_torneo > 0) {
    $sql .= ' AND f.torneo_id = ' . (int) $f_torneo;
}
if ($f_func !== '') {
    $sql .= " AND f.funcion = '" . $db->escape($f_func) . "'";
}
$filtro_arbitro_solo = ($f_func === 'arbitro');
if (!$filtro_arbitro_solo) {
    if ($acceso_total && $f_club > 0 && $f_torneo > 0) {
        $sql .= ' AND f.club_id = ' . (int) $f_club;
    }
    if ($f_zona > 0 && ($f_torneo > 0 || !$acceso_total)) {
        $tid_z = $f_torneo > 0 ? (int) $f_torneo : (int) $delegado_torneo_id;
        if ($tid_z > 0) {
            $sql .= ' AND f.funcion <> \'arbitro\' AND EXISTS (
                SELECT 1 FROM equipos_torneo etz
                WHERE etz.torneo_id = f.torneo_id AND etz.club_id = f.club_id AND etz.zona_id = ' . (int) $f_zona . ' AND etz.activo = 1
            )';
        }
    }
    if ($f_cat > 0) {
        $sql .= ' AND f.categoria_id = ' . (int) $f_cat;
    }
}
$sql .= ' ORDER BY division_nombre IS NULL, division_nombre,
    club_nombre IS NULL, club_nombre,
    categoria_año_nac IS NULL, categoria_año_nac ASC, categoria_nombre IS NULL, categoria_nombre,
    p.apellido, p.nombre, p.id';

$torneos_opts = [];
$sql_torneos = "SELECT DISTINCT t.id, t.nombre, t.año, t.principal
    FROM torneos t";
if ($persona_sesion_id > 0) {
    $sql_torneos .= " INNER JOIN fichajes_torneo fts ON fts.torneo_id = t.id
        AND fts.persona_id = " . (int) $persona_sesion_id . "
        AND fts.activo = 1";
}
$sql_torneos .= " WHERE t.activo = 1 ORDER BY t.principal DESC, t.año DESC, t.id DESC";
$rt = $db->query($sql_torneos);
if ($rt) {
    while ($row = $rt->fetch_assoc()) {
        $torneos_opts[] = $row;
    }
}
if (!$acceso_total) {
    $torneos_permitidos = [];
    foreach ($torneos_opts as $to) {
        $torneos_permitidos[(int)($to['id'] ?? 0)] = true;
    }
    if ($f_torneo > 0 && !isset($torneos_permitidos[$f_torneo])) {
        $f_torneo = $delegado_torneo_id > 0 ? $delegado_torneo_id : 0;
        if ($f_torneo <= 0 && !empty($torneos_opts)) {
            $f_torneo = (int)($torneos_opts[0]['id'] ?? 0);
        }
        $filtros['torneo_id'] = $f_torneo;
    }
}
$zonas_opts = [];
$clubes_opts = [];
$torneo_para_listas = $f_torneo > 0 ? $f_torneo : ($delegado_torneo_id > 0 ? $delegado_torneo_id : 0);
if ($torneo_para_listas > 0) {
    $sql_zonas = 'SELECT id, nombre FROM zonas_torneo WHERE torneo_id = ' . (int) $torneo_para_listas . ' AND activa = 1';
    if (!$acceso_total && $delegado_club_id > 0) {
        $sql_zonas .= ' AND id IN (SELECT DISTINCT zona_id FROM equipos_torneo WHERE torneo_id = ' . (int) $torneo_para_listas . ' AND club_id = ' . (int) $delegado_club_id . ' AND activo = 1)';
    }
    $sql_zonas .= ' ORDER BY nombre';
    $rz = $db->query($sql_zonas);
    if ($rz) {
        while ($row = $rz->fetch_assoc()) {
            $zonas_opts[] = $row;
        }
    }
    $sqlc = 'SELECT DISTINCT c.id, c.nombre FROM equipos_torneo et INNER JOIN clubes c ON c.id = et.club_id
        WHERE et.torneo_id = ' . (int) $torneo_para_listas . ' AND et.activo = 1 AND UPPER(TRIM(c.nombre)) NOT LIKE \'LIBRE%\'';
    if ($f_zona > 0) {
        $sqlc .= ' AND et.zona_id = ' . (int) $f_zona;
    }
    if (!$acceso_total && $delegado_club_id > 0) {
        $sqlc .= ' AND c.id = ' . (int) $delegado_club_id;
    }
    $sqlc .= ' ORDER BY c.nombre';
    $rc = $db->query($sqlc);
    if ($rc) {
        while ($row = $rc->fetch_assoc()) {
            $clubes_opts[] = $row;
        }
    }
}
$categorias_opts = [];
$sql_cat_opts = 'SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1';
if (!$acceso_total && $f_torneo > 0 && $delegado_club_id > 0) {
    $sql_cat_opts .= ' AND id IN (
        SELECT DISTINCT f2.categoria_id
        FROM fichajes_torneo f2
        WHERE f2.torneo_id = ' . (int) $f_torneo . '
          AND f2.club_id = ' . (int) $delegado_club_id . '
          AND f2.activo = 1
          AND f2.categoria_id IS NOT NULL
    )';
}
$sql_cat_opts .= ' ORDER BY año_nacimiento ASC, nombre';
$rct = $db->query($sql_cat_opts);
if ($rct) {
    while ($row = $rct->fetch_assoc()) {
        $categorias_opts[] = $row;
    }
}
$etiquetas_funcion = [
    'jugador' => 'Jugador',
    'delegado' => 'Delegado',
    'representante' => 'Representante',
    'presidente' => 'Presidente',
    'secretario' => 'Secretario',
    'arbitro' => 'Árbitro',
];

$filas = [];
$r = $db->query($sql);
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $filas[] = $row;
    }
}

$titulo_sub = $acceso_total
    ? 'Incluye jugadores y cuerpo técnico por club y árbitros fichados (ligas), siempre en torneos activos. Usá «Mostrar» para listar solo faltantes de foto, de datos (botón Datos), o ambos.'
    : 'Solo personas fichadas en tu club (torneos activos). Los árbitros no tienen club en el fichaje: solo los ve el administrador o personal con acceso total. Usá «Mostrar» para acotar foto y/o datos.';
$filtro_arbitro_ui = ($f_func === 'arbitro');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Actualizar fotos - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .admin-fotos-filtros .form-label-stacked {
            font-size: 0.72rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            color: #5c636a;
            line-height: 1.2;
            margin-bottom: 0.25rem;
            display: block;
        }
        .admin-fotos-filtros .form-select-sm { font-size: 0.8125rem; padding-top: 0.28rem; padding-bottom: 0.28rem; }
        .admin-fotos-filtros .filt-col-torneo { min-width: 10rem; }
        .admin-fotos-tabla {
            width: auto;
            table-layout: auto;
        }
        .admin-fotos-tabla th,
        .admin-fotos-tabla td {
            white-space: nowrap;
            vertical-align: middle;
        }
        .admin-fotos-tabla .col-nombre { min-width: 14rem; white-space: normal; }
        .admin-fotos-tabla .col-cat { width: 4rem; text-align: center; }
        .admin-fotos-tabla .col-acciones { width: 15rem; }
        .admin-fotos-tabla .col-div { width: 5.5rem; text-align: center; }
        .admin-fotos-tabla .col-dni { width: 6.5rem; text-align: center; }
        .admin-fotos-tabla .col-funcion { width: 7rem; }
        .admin-fotos-tabla .col-club { min-width: 10rem; white-space: normal; }
        .btn-tomar-foto-pastel {
            background: #ffd9b3;
            border-color: #ffbe80;
            color: #6a3b00;
            font-weight: 600;
        }
        .btn-tomar-foto-pastel:hover,
        .btn-tomar-foto-pastel:focus {
            background: #ffc48a;
            border-color: #ffad66;
            color: #4d2a00;
        }
        .btn-datos-pastel {
            background: #7b1e3a;
            border-color: #64172f;
            color: #ffffff;
            font-weight: 600;
        }
        .btn-datos-pastel:hover,
        .btn-datos-pastel:focus {
            background: #63182f;
            border-color: #4f1225;
            color: #ffffff;
        }
        @media (min-width: 992px) {
            .admin-fotos-filtros .filt-col-torneo { max-width: 17rem; }
            .admin-fotos-filtros .filt-col-modo { max-width: 12rem; }
            .admin-fotos-filtros .filt-col-funcion { max-width: 8.5rem; }
            .admin-fotos-filtros .filt-col-zona { max-width: 9rem; }
            .admin-fotos-filtros .filt-col-club { max-width: 11rem; }
            .admin-fotos-filtros .filt-col-cat { max-width: 10rem; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>

<div class="container mt-4 mb-5">
    <h1 class="mb-2">Actualizar fotos</h1>
    <p class="text-muted"><?php echo htmlspecialchars($titulo_sub); ?> Máx. 300 px, WebP o JPEG (misma optimización que el mantenimiento de fotos de personas).</p>

    <form method="get" action="admin_actualizar_fotos.php" class="card card-body mb-4 shadow-sm admin-fotos-filtros py-3">
        <?php if ($filtro_arbitro_ui): ?>
        <p class="small text-muted mb-2 mb-lg-3">Con <strong>Árbitro</strong>, división, club y categoría no aplican.</p>
        <?php endif; ?>
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-4 col-lg-auto filt-col-torneo">
                <label class="form-label form-label-stacked" for="filt_torneo">Torneo</label>
                <select name="torneo_id" id="filt_torneo" class="form-select form-select-sm w-100" onchange="this.form.submit()">
                    <?php if ($acceso_total): ?>
                        <option value="0">Todos los torneos activos</option>
                        <?php foreach ($torneos_opts as $to): ?>
                            <option value="<?php echo (int) $to['id']; ?>" <?php echo $f_torneo === (int) $to['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) ($to['nombre'] ?? '')); ?> (<?php echo (int) ($to['año'] ?? 0); ?>)<?php echo !empty($to['principal']) ? ' *' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php foreach ($torneos_opts as $to): ?>
                            <option value="<?php echo (int) $to['id']; ?>" <?php echo $f_torneo === (int) $to['id'] ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars((string) ($to['nombre'] ?? '')); ?> (<?php echo (int) ($to['año'] ?? 0); ?>)<?php echo !empty($to['principal']) ? ' *' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-auto filt-col-modo">
                <label class="form-label form-label-stacked" for="filt_modo">Mostrar</label>
                <select name="modo" id="filt_modo" class="form-select form-select-sm w-100" onchange="this.form.submit()">
                    <?php foreach ($modos_etiquetas as $mk => $mlab): ?>
                        <option value="<?php echo htmlspecialchars($mk); ?>"<?php echo $f_modo === $mk ? ' selected' : ''; ?>><?php echo htmlspecialchars($mlab); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-auto filt-col-funcion">
                <label class="form-label form-label-stacked" for="filt_funcion">Función</label>
                <select name="funcion" id="filt_funcion" class="form-select form-select-sm w-100" onchange="this.form.submit()">
                    <option value="">Todas</option>
                    <?php foreach ($etiquetas_funcion as $k => $lab): ?>
                        <option value="<?php echo htmlspecialchars($k); ?>"<?php echo $f_func === $k ? ' selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!$filtro_arbitro_ui): ?>
            <div class="col-6 col-md-4 col-lg-auto filt-col-zona">
                <label class="form-label form-label-stacked" for="filt_zona">División</label>
                <select name="zona_id" id="filt_zona" class="form-select form-select-sm w-100" <?php echo ($acceso_total && $f_torneo < 1) ? 'disabled title="Elegí un torneo"' : ''; ?> onchange="this.form.submit()">
                    <option value="0">Todas</option>
                    <?php foreach ($zonas_opts as $zo): ?>
                        <option value="<?php echo (int) $zo['id']; ?>"<?php echo $f_zona === (int) $zo['id'] ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) ($zo['nombre'] ?? '')); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($acceso_total && $f_torneo < 1): ?>
                    <input type="hidden" name="zona_id" value="0">
                <?php endif; ?>
            </div>
            <div class="col-6 col-md-4 col-lg-auto filt-col-club">
                <label class="form-label form-label-stacked" for="filt_club">Club</label>
                <?php if ($acceso_total): ?>
                    <select name="club_id" id="filt_club" class="form-select form-select-sm w-100" <?php echo $f_torneo < 1 ? 'disabled title="Elegí un torneo"' : ''; ?> onchange="this.form.submit()">
                        <option value="0">Todos</option>
                        <?php foreach ($clubes_opts as $co): ?>
                            <option value="<?php echo (int) $co['id']; ?>"<?php echo $f_club === (int) $co['id'] ? ' selected' : ''; ?>><?php echo htmlspecialchars((string) ($co['nombre'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($f_torneo < 1): ?>
                        <input type="hidden" name="club_id" value="0">
                    <?php endif; ?>
                <?php else: ?>
                    <select name="club_id" id="filt_club" class="form-select form-select-sm w-100" disabled>
                        <?php foreach ($clubes_opts as $co): ?>
                            <?php if ((int) $co['id'] !== (int) $f_club) continue; ?>
                            <option value="<?php echo (int) $co['id']; ?>" selected><?php echo htmlspecialchars((string) ($co['nombre'] ?? '')); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="club_id" value="<?php echo (int) $f_club; ?>">
                <?php endif; ?>
            </div>
            <div class="col-6 col-md-4 col-lg-auto filt-col-cat">
                <label class="form-label form-label-stacked" for="filt_cat">Categoría</label>
                <select name="categoria_id" id="filt_cat" class="form-select form-select-sm w-100" onchange="this.form.submit()">
                    <option value="0">Todas</option>
                    <?php foreach ($categorias_opts as $cat): ?>
                        <option value="<?php echo (int) $cat['id']; ?>"<?php echo $f_cat === (int) $cat['id'] ? ' selected' : ''; ?>>
                            <?php echo htmlspecialchars(trim((string) ($cat['nombre'] ?? '') . ' (' . (int) ($cat['año_nacimiento'] ?? 0) . ')')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-12 col-lg-auto ms-lg-auto">
                <div class="form-label form-label-stacked text-secondary text-opacity-50 user-select-none" aria-hidden="true">&nbsp;</div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="submit" class="btn btn-sm btn-outline-primary">Aplicar</button>
                    <?php if (esAdmin()): ?>
                    <a href="optimizar_fotos_personas.php" class="btn btn-sm btn-outline-info">Optimizar fotos ya subidas</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <?php if ($filas === []): ?>
        <div class="alert alert-info mb-0">No hay personas que coincidan con el modo <strong><?php echo htmlspecialchars($modos_etiquetas[$f_modo] ?? $f_modo); ?></strong> y el resto de filtros.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle admin-fotos-tabla">
                <thead>
                    <tr>
                        <th class="col-nombre">Apellido y nombre</th>
                        <th class="col-cat">Cat.</th>
                        <th class="col-acciones text-start">Acciones faltantes</th>
                        <th class="col-div">Div.</th>
                        <th class="col-dni">DNI</th>
                        <th class="col-funcion">Función</th>
                        <th class="col-club">Club / árbitro</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($filas as $f): ?>
                        <?php
                        $pid = (int) $f['id'];
                        $nom = trim((string) ($f['apellido'] ?? '') . ', ' . (string) ($f['nombre'] ?? ''));
                        $ff = (string) ($f['funcion_fichaje'] ?? '');
                        $labf = $etiquetas_funcion[$ff] ?? $ff;
                        $cat_txt = '—';
                        if (!empty($f['categoria_nombre'])) {
                            $cat_txt = (string)$f['categoria_nombre'];
                        }
                        if (preg_match('/(\d{4})/', $cat_txt, $m_cat)) {
                            $cat_txt = $m_cat[1];
                        }
                        ?>
                        <tr>
                            <td class="col-nombre"><?php echo htmlspecialchars($nom); ?></td>
                            <td class="col-cat"><?php echo htmlspecialchars((string) $cat_txt); ?></td>
                            <td class="col-acciones text-start">
                                <button type="button" class="btn btn-sm btn-tomar-foto-pastel js-tomar-foto" data-persona-id="<?php echo $pid; ?>" data-persona-nombre="<?php echo htmlspecialchars($nom, ENT_QUOTES, 'UTF-8'); ?>">Tomar foto</button>
                                <form method="post" enctype="multipart/form-data" class="d-inline">
                                    <input type="hidden" name="admin_actualizar_foto_guardar" value="1">
                                    <input type="hidden" name="persona_id" value="<?php echo $pid; ?>">
                                    <input type="hidden" name="filt_torneo_id" value="<?php echo (int) $filtros['torneo_id']; ?>">
                                    <input type="hidden" name="filt_funcion" value="<?php echo htmlspecialchars((string) $filtros['funcion']); ?>">
                                    <input type="hidden" name="filt_zona_id" value="<?php echo (int) $filtros['zona_id']; ?>">
                                    <input type="hidden" name="filt_club_id" value="<?php echo (int) $filtros['club_id']; ?>">
                                    <input type="hidden" name="filt_categoria_id" value="<?php echo (int) $filtros['categoria_id']; ?>">
                                    <input type="hidden" name="filt_modo" value="<?php echo htmlspecialchars($f_modo, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="file" name="foto" id="foto-file-<?php echo $pid; ?>" class="d-none" accept="image/*" onchange="if(this.files.length) this.form.submit()">
                                    <button type="button" class="btn btn-sm btn-primary" onclick="document.getElementById('foto-file-<?php echo $pid; ?>').click()">Subir foto</button>
                                </form>
                                <?php
                                $faltante_nombre = admin_actualizar_fotos_es_faltante('nombre', $f);
                                $faltante_apellido = admin_actualizar_fotos_es_faltante('apellido', $f);
                                $faltante_dni = admin_actualizar_fotos_es_faltante('dni', $f);
                                $dni_incoherente = admin_actualizar_fotos_dni_incoherente($f);
                                $faltante_fecha = admin_actualizar_fotos_es_faltante('fecha_nacimiento', $f);
                                $tiene_faltantes = $faltante_nombre || $faltante_apellido || $faltante_dni || $faltante_fecha;
                                $puede_completar_datos = $tiene_faltantes || $dni_incoherente;
                                ?>
                                <?php if ($puede_completar_datos): ?>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-datos-pastel js-completar-datos"
                                        data-persona-id="<?php echo $pid; ?>"
                                        data-persona-nombre="<?php echo htmlspecialchars($nom, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-valor-nombre="<?php echo htmlspecialchars((string)($f['nombre'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-valor-apellido="<?php echo htmlspecialchars((string)($f['apellido'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-valor-dni="<?php echo htmlspecialchars((string)($f['dni'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-valor-fecha="<?php echo htmlspecialchars((string)($f['fecha_nacimiento'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-faltante-nombre="<?php echo $faltante_nombre ? '1' : '0'; ?>"
                                        data-faltante-apellido="<?php echo $faltante_apellido ? '1' : '0'; ?>"
                                        data-faltante-dni="<?php echo ($faltante_dni || $dni_incoherente) ? '1' : '0'; ?>"
                                        data-faltante-fecha="<?php echo $faltante_fecha ? '1' : '0'; ?>"
                                    >Datos</button>
                                <?php endif; ?>
                            </td>
                            <td class="col-div"><?php echo htmlspecialchars((string) ($f['division_nombre'] ?? '—')); ?></td>
                            <td class="col-dni"><?php echo htmlspecialchars((string) ($f['dni'] ?? '')); ?></td>
                            <td class="col-funcion"><?php echo htmlspecialchars($labf); ?></td>
                            <td class="col-club"><?php echo htmlspecialchars((string) ($f['club_nombre'] ?? '')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <p class="mt-3 mb-0">
        <a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a>
    </p>
</div>

<!-- Modal completar datos faltantes -->
<div class="modal fade" id="modalCompletarDatos" tabindex="-1" aria-labelledby="modalCompletarDatosLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCompletarDatosLabel">Completar datos faltantes</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form method="post" id="formCompletarDatos">
                <div class="modal-body">
                    <p class="small text-muted mb-3" id="datosPersonaNombre"></p>
                    <input type="hidden" name="admin_actualizar_datos_faltantes_guardar" value="1">
                    <input type="hidden" name="persona_id" id="datosPersonaId" value="">
                    <input type="hidden" name="filt_torneo_id" value="<?php echo (int)$filtros['torneo_id']; ?>">
                    <input type="hidden" name="filt_funcion" value="<?php echo htmlspecialchars((string)$filtros['funcion']); ?>">
                    <input type="hidden" name="filt_zona_id" value="<?php echo (int)$filtros['zona_id']; ?>">
                    <input type="hidden" name="filt_club_id" value="<?php echo (int)$filtros['club_id']; ?>">
                    <input type="hidden" name="filt_categoria_id" value="<?php echo (int)$filtros['categoria_id']; ?>">
                    <input type="hidden" name="filt_modo" value="<?php echo htmlspecialchars($f_modo, ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="mb-3 d-none" id="wrapDatoNombre">
                        <label for="datosNombre" class="form-label">Nombre</label>
                        <input type="text" class="form-control" id="datosNombre" name="nombre" maxlength="100">
                    </div>
                    <div class="mb-3 d-none" id="wrapDatoApellido">
                        <label for="datosApellido" class="form-label">Apellido</label>
                        <input type="text" class="form-control" id="datosApellido" name="apellido" maxlength="100">
                    </div>
                    <div class="mb-3 d-none" id="wrapDatoDni">
                        <label for="datosDni" class="form-label">DNI</label>
                        <input type="text" class="form-control" id="datosDni" name="dni" maxlength="20">
                    </div>
                    <div class="mb-0 d-none" id="wrapDatoFecha">
                        <label for="datosFechaNacimiento" class="form-label">Fecha de nacimiento</label>
                        <input type="date" class="form-control" id="datosFechaNacimiento" name="fecha_nacimiento">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar datos</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal cámara / webcam -->
<div class="modal fade" id="modalCamaraFoto" tabindex="-1" aria-labelledby="modalCamaraFotoLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCamaraFotoLabel">Tomar foto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2" id="camaraPersonaNombre"></p>
                <div class="ratio ratio-4x3 bg-dark rounded overflow-hidden position-relative">
                    <video id="videoCamaraFoto" class="w-100 h-100" playsinline autoplay muted style="object-fit:cover;"></video>
                </div>
                <canvas id="canvasCamaraFoto" class="d-none"></canvas>
                <div class="d-flex flex-wrap gap-2 mt-3">
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnCamaraFrontal">Cámara frontal</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btnCamaraTrasera">Cámara trasera</button>
                    <button type="button" class="btn btn-sm btn-success" id="btnCapturarFoto">Capturar</button>
                    <button type="button" class="btn btn-sm btn-warning d-none" id="btnNuevaCaptura">Volver a filmar</button>
                </div>
                <p class="small text-muted mt-2 mb-0">En PC suele usarse la webcam. En el celular podés elegir frontal o trasera (según el navegador).</p>
            </div>
            <div class="modal-footer">
                <form method="post" id="formCamaraFoto" class="d-flex flex-wrap gap-2 ms-auto">
                    <input type="hidden" name="admin_actualizar_foto_guardar" value="1">
                    <input type="hidden" name="persona_id" id="inputCamaraPersonaId" value="">
                    <input type="hidden" name="foto_base64" id="inputCamaraBase64" value="">
                    <input type="hidden" name="filt_torneo_id" value="<?php echo (int) $filtros['torneo_id']; ?>">
                    <input type="hidden" name="filt_funcion" value="<?php echo htmlspecialchars((string) $filtros['funcion']); ?>">
                    <input type="hidden" name="filt_zona_id" value="<?php echo (int) $filtros['zona_id']; ?>">
                    <input type="hidden" name="filt_club_id" value="<?php echo (int) $filtros['club_id']; ?>">
                    <input type="hidden" name="filt_categoria_id" value="<?php echo (int) $filtros['categoria_id']; ?>">
                    <input type="hidden" name="filt_modo" value="<?php echo htmlspecialchars($f_modo, ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btnAceptarFotoCamara" disabled>Aceptar y guardar</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
    var modalDatosEl = document.getElementById('modalCompletarDatos');
    if (!modalDatosEl) return;
    var modalDatos = new bootstrap.Modal(modalDatosEl);
    var personaId = document.getElementById('datosPersonaId');
    var personaNombre = document.getElementById('datosPersonaNombre');
    var wrapNombre = document.getElementById('wrapDatoNombre');
    var wrapApellido = document.getElementById('wrapDatoApellido');
    var wrapDni = document.getElementById('wrapDatoDni');
    var wrapFecha = document.getElementById('wrapDatoFecha');
    var inNombre = document.getElementById('datosNombre');
    var inApellido = document.getElementById('datosApellido');
    var inDni = document.getElementById('datosDni');
    var inFecha = document.getElementById('datosFechaNacimiento');

    function toggleField(wrap, input, show) {
        if (!wrap || !input) return;
        if (show) {
            wrap.classList.remove('d-none');
            input.required = true;
        } else {
            wrap.classList.add('d-none');
            input.required = false;
            input.value = '';
        }
    }

    document.querySelectorAll('.js-completar-datos').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (personaId) personaId.value = btn.getAttribute('data-persona-id') || '';
            if (personaNombre) personaNombre.textContent = btn.getAttribute('data-persona-nombre') || '';

            toggleField(wrapNombre, inNombre, btn.getAttribute('data-faltante-nombre') === '1');
            toggleField(wrapApellido, inApellido, btn.getAttribute('data-faltante-apellido') === '1');
            toggleField(wrapDni, inDni, btn.getAttribute('data-faltante-dni') === '1');
            toggleField(wrapFecha, inFecha, btn.getAttribute('data-faltante-fecha') === '1');

            if (inNombre && !wrapNombre.classList.contains('d-none')) {
                inNombre.value = btn.getAttribute('data-valor-nombre') || '';
            }
            if (inApellido && !wrapApellido.classList.contains('d-none')) {
                inApellido.value = btn.getAttribute('data-valor-apellido') || '';
            }
            if (inDni && !wrapDni.classList.contains('d-none')) {
                inDni.value = btn.getAttribute('data-valor-dni') || '';
            }
            if (inFecha && !wrapFecha.classList.contains('d-none')) {
                var fechaActual = btn.getAttribute('data-valor-fecha') || '';
                inFecha.value = (fechaActual && fechaActual !== '0000-00-00') ? fechaActual : '';
            }

            modalDatos.show();
        });
    });
})();
</script>
<script>
(function () {
    var stream = null;
    var facing = 'environment';
    var personaIdActual = 0;
    var video = document.getElementById('videoCamaraFoto');
    var canvas = document.getElementById('canvasCamaraFoto');
    var modalEl = document.getElementById('modalCamaraFoto');
    var modal = modalEl ? new bootstrap.Modal(modalEl) : null;

    function stopStream() {
        if (stream) {
            stream.getTracks().forEach(function (t) { t.stop(); });
            stream = null;
        }
        if (video) video.srcObject = null;
    }

    function startStream(mode) {
        stopStream();
        facing = mode || facing;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert('Tu navegador no permite acceso a la cámara desde esta página.');
            return;
        }
        var constraints = { video: { facingMode: { ideal: facing } }, audio: false };
        navigator.mediaDevices.getUserMedia(constraints).then(function (s) {
            stream = s;
            video.srcObject = s;
        }).catch(function () {
            navigator.mediaDevices.getUserMedia({ video: true, audio: false }).then(function (s) {
                stream = s;
                video.srcObject = s;
            }).catch(function () {
                alert('No se pudo abrir la cámara. Revisá permisos o usá «Subir foto».');
            });
        });
    }

    function resetCapturaUi() {
        document.getElementById('btnAceptarFotoCamara').disabled = true;
        document.getElementById('inputCamaraBase64').value = '';
        document.getElementById('btnNuevaCaptura').classList.add('d-none');
        video.classList.remove('d-none');
        canvas.classList.add('d-none');
        canvas.style.display = '';
        if (video.parentElement) video.parentElement.classList.remove('d-none');
    }

    document.querySelectorAll('.js-tomar-foto').forEach(function (btn) {
        btn.addEventListener('click', function () {
            personaIdActual = parseInt(btn.getAttribute('data-persona-id'), 10) || 0;
            document.getElementById('inputCamaraPersonaId').value = String(personaIdActual);
            document.getElementById('camaraPersonaNombre').textContent = btn.getAttribute('data-persona-nombre') || '';
            resetCapturaUi();
            if (modal) modal.show();
            startStream('environment');
        });
    });

    document.getElementById('btnCamaraFrontal').addEventListener('click', function () { startStream('user'); });
    document.getElementById('btnCamaraTrasera').addEventListener('click', function () { startStream('environment'); });

    document.getElementById('btnCapturarFoto').addEventListener('click', function () {
        if (!video.videoWidth) return;
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        var ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0);
        var dataUrl = canvas.toDataURL('image/jpeg', 0.92);
        document.getElementById('inputCamaraBase64').value = dataUrl;
        document.getElementById('btnAceptarFotoCamara').disabled = false;
        stopStream();
        video.classList.add('d-none');
        canvas.classList.remove('d-none');
        canvas.style.width = '100%';
        canvas.style.height = 'auto';
        canvas.style.display = 'block';
        document.getElementById('btnNuevaCaptura').classList.remove('d-none');
    });

    document.getElementById('btnNuevaCaptura').addEventListener('click', function () {
        resetCapturaUi();
        startStream(facing);
    });

    if (modalEl) {
        modalEl.addEventListener('hidden.bs.modal', function () {
            stopStream();
            resetCapturaUi();
        });
    }
})();
</script>
</body>
</html>
