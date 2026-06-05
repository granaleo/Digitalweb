<?php
/**
 * Editar fichajes — filtros (torneo, club, función, categoría) y búsqueda opcional por nombre/apellido/DNI.
 * Lista al acotar por club, función o categoría (jugador/todas) y/o al escribir en búsqueda. No lista solo torneo sin más filtros.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/TorneosHelper.php';

requireAuth();
if (!esAdmin() && !tienePermiso('editar_fichajes')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$funciones = ['jugador' => 'Jugador', 'delegado' => 'Delegado', 'representante' => 'Representante', 'presidente' => 'Presidente', 'secretario' => 'Secretario', 'arbitro' => 'Árbitro'];
$labels_funcion = [
    'jugador' => 'Jugador',
    'delegado' => 'Delegado',
    'representante' => 'Representante',
    'presidente' => 'Presidente',
    'secretario' => 'Secretario',
    'arbitro' => 'Árbitro',
];
$filtros_funcion_opciones = [
    'jugador' => 'Jugador',
    'delegado_representante' => 'Del/Repre',
    'presidente' => 'Presidente',
    'secretario' => 'Secretario',
    'arbitro' => 'Árbitro',
];

if (!function_exists('ef_editar_fichajes_redirect_query')) {
    /**
     * @param array<string, string> $filtros_funcion_opciones
     * @return array<string, int|string>
     */
    function ef_editar_fichajes_redirect_query(array $filtros_funcion_opciones, int $tid, int $cid, string $fun, int $catid, string $busq, string $msg_key): array {
        $q = ['torneo_id' => $tid];
        if ($cid > 0) {
            $q['club_id'] = $cid;
        }
        if ($fun !== '' && isset($filtros_funcion_opciones[$fun])) {
            $q['funcion'] = $fun;
        }
        if ($catid > 0) {
            $q['categoria_id'] = $catid;
        }
        if ($busq !== '') {
            $q['busqueda'] = $busq;
        }
        $q['msg'] = $msg_key;

        return $q;
    }
}

$mensaje = '';
$tipo_mensaje = '';

$tablas_ok = false;
$r1 = $db->query("SHOW TABLES LIKE 'personas'");
$r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
if ($r1 && $r1->num_rows > 0 && $r2 && $r2->num_rows > 0) {
    $tablas_ok = true;
}

if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_funcion_fichaje'])) {
    require_once __DIR__ . '/includes/fichaje_cambiar_funcion_post.php';
    $tid_ctx = (int)($_POST['torneo_context_id'] ?? 0);
    if (fichaje_procesar_cambiar_funcion_post($db, $tid_ctx, $funciones, $mensaje, $tipo_mensaje)) {
        $ret_torneo = (int)($_POST['ret_torneo_id'] ?? 0);
        $ret_club = (int)($_POST['ret_club_id'] ?? 0);
        $ret_fun = isset($_POST['ret_funcion']) ? trim((string)$_POST['ret_funcion']) : '';
        $ret_cat = (int)($_POST['ret_categoria_id'] ?? 0);
        $ret_busq = isset($_POST['ret_busqueda']) ? trim((string)$_POST['ret_busqueda']) : '';
        $q = ['torneo_id' => $ret_torneo > 0 ? $ret_torneo : $tid_ctx];
        if ($ret_club > 0) {
            $q['club_id'] = $ret_club;
        }
        if ($ret_fun !== '' && isset($filtros_funcion_opciones[$ret_fun])) {
            $q['funcion'] = $ret_fun;
        }
        if ($ret_cat > 0) {
            $q['categoria_id'] = $ret_cat;
        }
        if ($ret_busq !== '') {
            $q['busqueda'] = $ret_busq;
        }
        $q['msg'] = 'funcion_actualizada';
        header('Location: editar_fichajes.php?' . http_build_query($q));
        exit;
    }
}

if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ef_toggle_activo_fichaje'])) {
    require_once __DIR__ . '/audit.php';
    $fid = (int)($_POST['fichaje_id'] ?? 0);
    $tid_ctx = (int)($_POST['torneo_context_id'] ?? 0);
    $nuevo = isset($_POST['nuevo_activo']) ? (int)$_POST['nuevo_activo'] : -1;
    $ret_torneo = (int)($_POST['ef_ret_torneo_id'] ?? 0);
    $ret_club = (int)($_POST['ef_ret_club_id'] ?? 0);
    $ret_fun = isset($_POST['ef_ret_funcion']) ? trim((string)$_POST['ef_ret_funcion']) : '';
    $ret_cat = (int)($_POST['ef_ret_categoria_id'] ?? 0);
    $ret_busq = isset($_POST['ef_ret_busqueda']) ? trim((string)$_POST['ef_ret_busqueda']) : '';
    $tid_redirect = $ret_torneo > 0 ? $ret_torneo : $tid_ctx;
    if ($fid <= 0 || ($nuevo !== 0 && $nuevo !== 1) || $tid_ctx <= 0) {
        $mensaje = 'Solicitud inválida para cambiar el estado del fichaje.';
        $tipo_mensaje = 'danger';
    } else {
        $st = $db->prepare('SELECT f.id, p.apellido, p.nombre FROM fichajes_torneo f INNER JOIN personas p ON f.persona_id = p.id WHERE f.id = ? AND f.torneo_id = ? LIMIT 1');
        $st->bind_param('ii', $fid, $tid_ctx);
        $st->execute();
        $rowcf = $st->get_result()->fetch_assoc();
        if (!$rowcf) {
            $mensaje = 'No se encontró el fichaje en ese torneo.';
            $tipo_mensaje = 'danger';
        } else {
            $nu = $nuevo === 1 ? 1 : 0;
            $upd = $db->prepare('UPDATE fichajes_torneo SET activo = ? WHERE id = ? AND torneo_id = ? LIMIT 1');
            $upd->bind_param('iii', $nu, $fid, $tid_ctx);
            if ($upd->execute()) {
                $nom_txt = trim(($rowcf['apellido'] ?? '') . ' ' . ($rowcf['nombre'] ?? ''));
                auditLog('modificacion', 'fichaje', $nom_txt . ': fichaje ' . ($nu === 1 ? 'habilitado' : 'inhabilitado'), 'fichaje_id=' . $fid . ', torneo_id=' . $tid_ctx);
                $q = ef_editar_fichajes_redirect_query($filtros_funcion_opciones, $tid_redirect, $ret_club, $ret_fun, $ret_cat, $ret_busq, $nu === 1 ? 'fichaje_habilitado' : 'fichaje_inhabilitado');
                header('Location: editar_fichajes.php?' . http_build_query($q));
                exit;
            }
            $mensaje = 'No se pudo actualizar el estado del fichaje.';
            $tipo_mensaje = 'danger';
        }
    }
}

if ($tablas_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ef_eliminar_fichaje'])) {
    require_once __DIR__ . '/audit.php';
    $fid = (int)($_POST['fichaje_id'] ?? 0);
    $tid_ctx = (int)($_POST['torneo_context_id'] ?? 0);
    $ret_torneo = (int)($_POST['ef_ret_torneo_id'] ?? 0);
    $ret_club = (int)($_POST['ef_ret_club_id'] ?? 0);
    $ret_fun = isset($_POST['ef_ret_funcion']) ? trim((string)$_POST['ef_ret_funcion']) : '';
    $ret_cat = (int)($_POST['ef_ret_categoria_id'] ?? 0);
    $ret_busq = isset($_POST['ef_ret_busqueda']) ? trim((string)$_POST['ef_ret_busqueda']) : '';
    $tid_redirect = $ret_torneo > 0 ? $ret_torneo : $tid_ctx;
    if ($fid <= 0 || $tid_ctx <= 0) {
        $mensaje = 'Solicitud inválida para eliminar el fichaje.';
        $tipo_mensaje = 'danger';
    } else {
        $st = $db->prepare('SELECT f.id, f.funcion, p.apellido, p.nombre FROM fichajes_torneo f INNER JOIN personas p ON f.persona_id = p.id WHERE f.id = ? AND f.torneo_id = ? LIMIT 1');
        $st->bind_param('ii', $fid, $tid_ctx);
        $st->execute();
        $rowcf = $st->get_result()->fetch_assoc();
        if (!$rowcf) {
            $mensaje = 'No se encontró el fichaje en ese torneo.';
            $tipo_mensaje = 'danger';
        } else {
            $nom_ftxt = trim(($rowcf['apellido'] ?? '') . ' ' . ($rowcf['nombre'] ?? '')) . ' — ' . ($labels_funcion[$rowcf['funcion']] ?? $rowcf['funcion']);
            $del = $db->query('DELETE FROM fichajes_torneo WHERE id = ' . $fid . ' AND torneo_id = ' . $tid_ctx . ' LIMIT 1');
            if ($del) {
                auditLog('baja', 'fichaje', $nom_ftxt, 'fichaje_id=' . $fid . ' eliminado desde editar_fichajes');
                $q = ef_editar_fichajes_redirect_query($filtros_funcion_opciones, $tid_redirect, $ret_club, $ret_fun, $ret_cat, $ret_busq, 'fichaje_eliminado');
                header('Location: editar_fichajes.php?' . http_build_query($q));
                exit;
            }
            $mensaje = 'No se pudo eliminar el fichaje' . (($err = $db->getConnection()->error) !== '' ? ': ' . htmlspecialchars($err, ENT_QUOTES, 'UTF-8') : '') . '.';
            $tipo_mensaje = 'danger';
        }
    }
}

if (isset($_GET['msg'])) {
    $m = [
        'funcion_actualizada' => 'Función del fichaje actualizada.',
        'fichaje_habilitado' => 'Fichaje habilitado.',
        'fichaje_inhabilitado' => 'Fichaje inhabilitado.',
        'fichaje_eliminado' => 'Fichaje eliminado.',
    ];
    if (isset($m[$_GET['msg']])) {
        $mensaje = $m[$_GET['msg']];
        $tipo_mensaje = 'success';
    }
}

$torneos = [];
$order_t = 'año DESC, id DESC';
$chk_pr = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($chk_pr && $chk_pr->num_rows > 0) {
    $order_t = 'principal DESC, ' . $order_t;
}
if ($tablas_ok) {
    $rt = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_t");
    if ($rt) {
        while ($row = $rt->fetch_assoc()) {
            $torneos[] = $row;
        }
    }
}

$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
$club_id = isset($_GET['club_id']) ? (int)$_GET['club_id'] : 0;
$funcion = isset($_GET['funcion']) ? trim((string)$_GET['funcion']) : '';
$categoria_id = isset($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0;
$busqueda = isset($_GET['busqueda']) ? trim((string)$_GET['busqueda']) : '';

if ($funcion === 'delegado' || $funcion === 'representante') {
    $funcion = 'delegado_representante';
}
if ($funcion !== '' && !isset($filtros_funcion_opciones[$funcion])) {
    $funcion = '';
}

$torneo_sel = null;
if ($torneo_id > 0 && !empty($torneos)) {
    foreach ($torneos as $t) {
        if ((int)$t['id'] === $torneo_id) {
            $torneo_sel = $t;
            break;
        }
    }
}
if (!$torneo_sel && !empty($torneos)) {
    $tp = getTorneoPrincipal();
    if ($tp) {
        foreach ($torneos as $t) {
            if ((int)$t['id'] === (int)$tp['id']) {
                $torneo_sel = $t;
                $torneo_id = (int)$t['id'];
                break;
            }
        }
    }
    if (!$torneo_sel) {
        $torneo_sel = $torneos[0];
        $torneo_id = (int)$torneo_sel['id'];
    }
}

$clubes_en_torneo = [];
$categorias_ops = [];
$has_liga_arbitro = false;
$rcol = $db->query("SHOW COLUMNS FROM fichajes_torneo LIKE 'liga_arbitro_id'");
if ($rcol && $rcol->num_rows > 0) {
    $has_liga_arbitro = true;
}

if ($tablas_ok && $torneo_sel) {
    $tid = (int)$torneo_sel['id'];
    $rq = $db->query(
        "SELECT DISTINCT c.id, c.nombre, c.escudo FROM fichajes_torneo f
        INNER JOIN clubes c ON f.club_id = c.id
        WHERE f.torneo_id = $tid AND f.club_id IS NOT NULL
        ORDER BY c.nombre"
    );
    if ($rq) {
        while ($c = $rq->fetch_assoc()) {
            $clubes_en_torneo[] = $c;
        }
    }
    $rcat = $db->query('SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC');
    if ($rcat) {
        while ($c = $rcat->fetch_assoc()) {
            $categorias_ops[] = $c;
        }
    }
}

$clubes = [];
$categorias = [];
if ($tablas_ok) {
    $r = $db->query('SELECT id, nombre FROM clubes WHERE activo = 1 ORDER BY nombre');
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $clubes[] = $row;
        }
    }
    $r = $db->query('SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC');
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $categorias[] = $row;
        }
    }
}

$puede_cambiar_funcion_fichaje = esAdmin() || tienePermiso('editar_fichajes');

/** Acota el listado sin texto: club, función, o categoría (válida con jugador o “Todas” las funciones). */
$filtros_acotan_listado = $club_id > 0
    || $funcion !== ''
    || ($categoria_id > 0 && ($funcion === 'jugador' || $funcion === ''));
$ejecutar_busqueda = trim($busqueda) !== '' || $filtros_acotan_listado;
$categoria_sin_efecto = $categoria_id > 0 && $funcion !== '' && $funcion !== 'jugador';

$filas = [];
if ($ejecutar_busqueda && $tablas_ok && $torneo_sel) {
    $tokens = [];
    if (trim($busqueda) !== '') {
        $tokens = preg_split('/[\s,]+/u', $busqueda, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_values(array_filter(array_map('trim', $tokens), static function ($t) {
            return $t !== '';
        }));
        $tokens = array_slice($tokens, 0, 12);
    }

    if (!empty($tokens) || $filtros_acotan_listado) {
        $where = ['f.torneo_id = ?'];
        $params = [(int)$torneo_sel['id']];
        $types = 'i';

        if ($club_id > 0) {
            $where[] = 'f.club_id = ?';
            $params[] = $club_id;
            $types .= 'i';
        }

        if ($funcion !== '') {
            if ($funcion === 'delegado_representante') {
                $where[] = "f.funcion IN ('delegado','representante')";
            } else {
                $where[] = 'f.funcion = ?';
                $params[] = $funcion;
                $types .= 's';
            }
        }

        if ($categoria_id > 0) {
            if ($funcion === 'jugador') {
                $where[] = 'f.categoria_id = ?';
                $params[] = $categoria_id;
                $types .= 'i';
            } elseif ($funcion === '') {
                $where[] = '(f.funcion != ? OR f.categoria_id = ?)';
                $params[] = 'jugador';
                $params[] = $categoria_id;
                $types .= 'si';
            }
        }

        foreach ($tokens as $tok) {
            $like = '%' . $tok . '%';
            $where[] = '(p.nombre LIKE ? OR p.apellido LIKE ? OR p.dni LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= 'sss';
        }

        $sql_sel = 'f.id AS fichaje_id, f.funcion, f.categoria_id, f.club_id AS fichaje_club_id, f.activo AS fichaje_activo,
            p.nombre, p.apellido, p.dni,
            c.nombre AS club_nombre,
            cat.nombre AS categoria_nombre, cat.año_nacimiento AS categoria_año,
            (SELECT z2.nombre FROM equipos_torneo et2 INNER JOIN zonas_torneo z2 ON z2.id = et2.zona_id
                WHERE et2.torneo_id = f.torneo_id AND et2.club_id = f.club_id AND et2.activo = 1 ORDER BY et2.id LIMIT 1) AS division_nombre';
        if ($has_liga_arbitro) {
            $sql_sel .= ', la.nombre AS liga_arbitro_nombre';
        } else {
            $sql_sel .= ', NULL AS liga_arbitro_nombre';
        }

        $sql = "SELECT $sql_sel
            FROM fichajes_torneo f
            INNER JOIN personas p ON f.persona_id = p.id
            LEFT JOIN clubes c ON f.club_id = c.id
            LEFT JOIN categorias cat ON f.categoria_id = cat.id";
        if ($has_liga_arbitro) {
            $sql .= ' LEFT JOIN ligas_arbitros la ON f.liga_arbitro_id = la.id';
        }
        $sql .= ' WHERE ' . implode(' AND ', $where) . '
            ORDER BY division_nombre IS NULL, division_nombre,
              c.nombre IS NULL, c.nombre,
              cat.año_nacimiento IS NULL, cat.año_nacimiento ASC, cat.nombre IS NULL, cat.nombre,
              p.apellido, p.nombre';

        $stmt = $db->prepare($sql);
        if ($stmt) {
            $refs = [$types];
            foreach ($params as $i => $_v) {
                $refs[] = &$params[$i];
            }
            call_user_func_array([$stmt, 'bind_param'], $refs);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res) {
                while ($row = $res->fetch_assoc()) {
                    $filas[] = $row;
                }
            }
        }
    }
}

$ef_modal_form_action = 'editar_fichajes.php';
if ($torneo_id > 0) {
    $qmf = ['torneo_id' => $torneo_id];
    if ($club_id > 0) {
        $qmf['club_id'] = $club_id;
    }
    if ($funcion !== '') {
        $qmf['funcion'] = $funcion;
    }
    if ($categoria_id > 0) {
        $qmf['categoria_id'] = $categoria_id;
    }
    if ($busqueda !== '') {
        $qmf['busqueda'] = $busqueda;
    }
    $ef_modal_form_action .= '?' . http_build_query($qmf);
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Editar fichajes - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-5">
    <h1 class="mb-3">Editar fichajes</h1>
    <p class="text-muted small mb-4">
        Elegí <strong>torneo</strong> y acotá por <strong>club</strong>, <strong>función</strong> o <strong>categoría</strong> para ver todos los fichajes de ese corte (el formulario se actualiza al cambiar un filtro).
        Opcionalmente podés escribir en <strong>Búsqueda</strong> (nombre, apellido o DNI; varias palabras acotan más).
        Con solo el torneo y todo en “Todos” no se lista, para no cargar el campeonato entero de una vez.
        Se listan fichajes <strong>activos e inhabilitados</strong> para poder rehabilitarlos o borrar duplicados viejos.
        Para cambiar la función de un fichaje que sea <strong>jugador</strong>, no se usa esta pantalla (reglas de categoría/planilla): bajá el fichaje y volvé a cargarlo con el rol correcto.
    </p>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?php echo $tipo_mensaje !== '' ? htmlspecialchars($tipo_mensaje) : 'info'; ?>"><?php echo htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <?php if (!$tablas_ok): ?>
        <div class="alert alert-warning">Faltan tablas de personas o fichajes en la base de datos.</div>
    <?php elseif (empty($torneos)): ?>
        <div class="alert alert-warning">No hay torneos activos.</div>
    <?php else: ?>

    <form method="get" id="ef_form" class="card mb-4">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Torneo</label>
                    <select name="torneo_id" id="ef_torneo" class="form-select" onchange="this.form.submit()">
                        <?php foreach ($torneos as $t): ?>
                            <option value="<?php echo (int)$t['id']; ?>" <?php echo $torneo_sel && (int)$torneo_sel['id'] === (int)$t['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] ?? ''); ?> (<?php echo (int)($t['año'] ?? 0); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Club</label>
                    <select name="club_id" id="ef_club" class="form-select" onchange="this.form.submit()">
                        <option value="0">Todos los clubes</option>
                        <?php foreach ($clubes_en_torneo as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo $club_id === (int)$c['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Función</label>
                    <select name="funcion" id="ef_funcion" class="form-select" onchange="this.form.submit()">
                        <option value="">Todas</option>
                        <?php foreach ($filtros_funcion_opciones as $k => $lab): ?>
                            <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $funcion === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($lab); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6 col-lg-4">
                    <label class="form-label">Categoría (jugadores)</label>
                    <select name="categoria_id" id="ef_categoria" class="form-select" onchange="this.form.submit()">
                        <option value="0">Todas</option>
                        <?php foreach ($categorias_ops as $cat): ?>
                            <option value="<?php echo (int)$cat['id']; ?>" <?php echo $categoria_id === (int)$cat['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['nombre'] ?? ''); ?> (<?php echo (int)($cat['año_nacimiento'] ?? 0); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Si elegís categoría con “Todas” las funciones, se muestran quienes no son jugadores y los jugadores de esa categoría.</div>
                </div>
                <div class="col-md-12 col-lg-8">
                    <label class="form-label" for="ef_busqueda">Búsqueda</label>
                    <input type="text" name="busqueda" id="ef_busqueda" class="form-control"
                        placeholder="Opcional: García o 35123456"
                        value="<?php echo htmlspecialchars($busqueda); ?>" autocomplete="off">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Buscar</button>
                    <a href="editar_fichajes.php" class="btn btn-outline-secondary">Restablecer</a>
                </div>
            </div>
        </div>
    </form>

    <?php if ($categoria_sin_efecto): ?>
        <div class="alert alert-info py-2">La categoría seleccionada no filtra porque la función no es “Jugador”. Cambiá función o categoría.</div>
    <?php endif; ?>

    <?php if (!$ejecutar_busqueda): ?>
        <div class="alert alert-secondary mb-0">
            Elegí un <strong>club</strong>, una <strong>función</strong> o una <strong>categoría</strong> (con “Jugador” o “Todas” las funciones), o escribí en <strong>Búsqueda</strong>. Con solo el torneo y “Todos” en el resto no se carga el listado.
        </div>
    <?php elseif ($ejecutar_busqueda && $torneo_sel): ?>
        <p class="small text-muted mb-2">Torneo: <strong><?php echo htmlspecialchars($torneo_sel['nombre'] ?? '', ENT_QUOTES, 'UTF-8'); ?></strong> · Resultados: <strong><?php echo count($filas); ?></strong></p>
        <div class="table-responsive">
            <table class="table table-sm table-striped table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Estado</th>
                        <th>Apellido</th>
                        <th>Nombre</th>
                        <th>DNI</th>
                        <th>Club / Liga</th>
                        <th>Función</th>
                        <th>Categoría</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($filas)): ?>
                        <tr><td colspan="8" class="text-muted text-center py-4">No hay fichajes que coincidan con los filtros y la búsqueda.</td></tr>
                    <?php else: ?>
                        <?php foreach ($filas as $r): ?>
                            <?php
                            $fun_lab = $labels_funcion[$r['funcion']] ?? $r['funcion'];
                            if (($r['funcion'] ?? '') === 'arbitro') {
                                $liga_nom = trim((string)($r['liga_arbitro_nombre'] ?? ''));
                                $club_o_liga = $liga_nom !== '' ? 'Árbitro — ' . $liga_nom : 'Árbitro';
                            } else {
                                $club_o_liga = $r['club_nombre'] ?? '—';
                            }
                            $cat_txt = '—';
                            if (($r['funcion'] ?? '') === 'jugador') {
                                if (isset($r['categoria_año']) && $r['categoria_año'] !== null && $r['categoria_año'] !== '') {
                                    $cat_txt = (string)(int)$r['categoria_año'];
                                }
                            }
                            $fid_row = (int)($r['fichaje_id'] ?? 0);
                            $fcid = isset($r['fichaje_club_id']) && $r['fichaje_club_id'] !== null && $r['fichaje_club_id'] !== '' ? (int)$r['fichaje_club_id'] : 0;
                            $fcat = isset($r['categoria_id']) && $r['categoria_id'] !== null && $r['categoria_id'] !== '' ? (int)$r['categoria_id'] : 0;
                            $ficha_activo = !empty($r['fichaje_activo']);
                            $tid_ctx_form = $torneo_sel ? (int)$torneo_sel['id'] : 0;
                            ?>
                            <tr class="<?php echo $ficha_activo ? '' : 'table-secondary'; ?>">
                                <td><?php echo $ficha_activo ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Inhabilitado</span>'; ?></td>
                                <td><?php echo htmlspecialchars($r['apellido'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($r['nombre'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($r['dni'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($club_o_liga); ?></td>
                                <td><?php echo htmlspecialchars($fun_lab); ?></td>
                                <td><?php echo htmlspecialchars($cat_txt); ?></td>
                                <td class="text-end">
                                    <div class="d-flex flex-wrap gap-1 justify-content-end align-items-center">
                                    <?php if ($puede_cambiar_funcion_fichaje && ($r['funcion'] ?? '') !== 'jugador' && $ficha_activo): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary btn-cambiar-funcion-fichaje"
                                            data-fichaje-id="<?php echo $fid_row; ?>"
                                            data-funcion="<?php echo htmlspecialchars($r['funcion'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                                            data-club-id="<?php echo $fcid > 0 ? $fcid : ''; ?>"
                                            data-categoria-id="<?php echo $fcat > 0 ? $fcat : ''; ?>"
                                            data-dni="">Cambiar función</button>
                                    <?php elseif (($r['funcion'] ?? '') === 'jugador' && $ficha_activo): ?>
                                        <span class="small text-muted">Usá Fichaje para bajar/alta</span>
                                    <?php elseif (($r['funcion'] ?? '') === 'jugador' && !$ficha_activo): ?>
                                        <span class="small text-muted">Jugador · inhabilitado</span>
                                    <?php endif; ?>

                                    <?php if ($puede_cambiar_funcion_fichaje && $tid_ctx_form > 0): ?>
                                        <?php if ($ficha_activo): ?>
                                        <form method="post" action="<?php echo htmlspecialchars($ef_modal_form_action, ENT_QUOTES, 'UTF-8'); ?>" class="d-inline" onsubmit="return confirm('¿Inhabilitar este fichaje en el torneo? No se borra; podés rehabilitarlo después.');">
                                            <input type="hidden" name="ef_toggle_activo_fichaje" value="1">
                                            <input type="hidden" name="fichaje_id" value="<?php echo $fid_row; ?>">
                                            <input type="hidden" name="torneo_context_id" value="<?php echo $tid_ctx_form; ?>">
                                            <input type="hidden" name="nuevo_activo" value="0">
                                            <input type="hidden" name="ef_ret_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                                            <input type="hidden" name="ef_ret_club_id" value="<?php echo (int)$club_id; ?>">
                                            <input type="hidden" name="ef_ret_funcion" value="<?php echo htmlspecialchars($funcion, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="ef_ret_categoria_id" value="<?php echo (int)$categoria_id; ?>">
                                            <input type="hidden" name="ef_ret_busqueda" value="<?php echo htmlspecialchars($busqueda, ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning">Inhabilitar</button>
                                        </form>
                                        <?php else: ?>
                                        <form method="post" action="<?php echo htmlspecialchars($ef_modal_form_action, ENT_QUOTES, 'UTF-8'); ?>" class="d-inline" onsubmit="return confirm('¿Habilitar este fichaje en el torneo?');">
                                            <input type="hidden" name="ef_toggle_activo_fichaje" value="1">
                                            <input type="hidden" name="fichaje_id" value="<?php echo $fid_row; ?>">
                                            <input type="hidden" name="torneo_context_id" value="<?php echo $tid_ctx_form; ?>">
                                            <input type="hidden" name="nuevo_activo" value="1">
                                            <input type="hidden" name="ef_ret_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                                            <input type="hidden" name="ef_ret_club_id" value="<?php echo (int)$club_id; ?>">
                                            <input type="hidden" name="ef_ret_funcion" value="<?php echo htmlspecialchars($funcion, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="ef_ret_categoria_id" value="<?php echo (int)$categoria_id; ?>">
                                            <input type="hidden" name="ef_ret_busqueda" value="<?php echo htmlspecialchars($busqueda, ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-success">Habilitar</button>
                                        </form>
                                        <?php endif; ?>

                                        <form method="post" action="<?php echo htmlspecialchars($ef_modal_form_action, ENT_QUOTES, 'UTF-8'); ?>" class="d-inline" onsubmit="return confirm('¿Eliminar definitivamente este fichaje? Si tiene datos en planillas u otros registros vinculados, puede fallar.');">
                                            <input type="hidden" name="ef_eliminar_fichaje" value="1">
                                            <input type="hidden" name="fichaje_id" value="<?php echo $fid_row; ?>">
                                            <input type="hidden" name="torneo_context_id" value="<?php echo $tid_ctx_form; ?>">
                                            <input type="hidden" name="ef_ret_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                                            <input type="hidden" name="ef_ret_club_id" value="<?php echo (int)$club_id; ?>">
                                            <input type="hidden" name="ef_ret_funcion" value="<?php echo htmlspecialchars($funcion, ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="ef_ret_categoria_id" value="<?php echo (int)$categoria_id; ?>">
                                            <input type="hidden" name="ef_ret_busqueda" value="<?php echo htmlspecialchars($busqueda, ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                                        </form>
                                    <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($puede_cambiar_funcion_fichaje): ?>
                    <div class="modal fade" id="modalCambiarFuncionFichaje" tabindex="-1" aria-labelledby="modalCambiarFuncionFichajeLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="modalCambiarFuncionFichajeLabel">Cambiar función del fichaje</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                </div>
                                <form method="post" id="formCambiarFuncionFichaje" action="<?php echo htmlspecialchars($ef_modal_form_action, ENT_QUOTES, 'UTF-8'); ?>">
                                    <div class="modal-body">
                                        <input type="hidden" name="cambiar_funcion_fichaje" value="1">
                                        <input type="hidden" name="torneo_context_id" id="ef_torneo_context_id" value="<?php echo (int)$torneo_id; ?>">
                                        <input type="hidden" name="fichaje_id" id="cf_fichaje_id" value="">
                                        <input type="hidden" name="ret_torneo_id" value="<?php echo (int)$torneo_id; ?>">
                                        <input type="hidden" name="ret_club_id" value="<?php echo (int)$club_id; ?>">
                                        <input type="hidden" name="ret_funcion" value="<?php echo htmlspecialchars($funcion, ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="ret_categoria_id" value="<?php echo (int)$categoria_id; ?>">
                                        <input type="hidden" name="ret_busqueda" value="<?php echo htmlspecialchars($busqueda, ENT_QUOTES, 'UTF-8'); ?>">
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
    <?php endif; ?>

    <?php endif; ?>

    <p class="mt-3 mb-0"><a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a></p>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
