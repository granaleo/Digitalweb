<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';

requireAuth();
// Acceso: admins y representantes/delegados
if (!esAdmin() && !esDelegado()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

$mensaje_mi_cel = '';
$tipo_mi_cel = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_mi_celular_rep']) && (string) $_POST['guardar_mi_celular_rep'] === '1') {
    if (esDelegado() && getDelegadoFuncionSesion() === 'representante') {
        $pid = (int) getDelegadoPersonaId();
        $tel_in = mb_substr(trim((string) ($_POST['telefono_mi_persona'] ?? '')), 0, 50, 'UTF-8');
        if ($pid <= 0) {
            $mensaje_mi_cel = 'No se pudo identificar tu usuario.';
            $tipo_mi_cel = 'danger';
        } elseif ($tel_in === '') {
            $mensaje_mi_cel = 'Ingresá tu número de celular.';
            $tipo_mi_cel = 'warning';
        } else {
            $stmt = $db->prepare('UPDATE personas SET telefono = ? WHERE id = ? AND activo = 1');
            if ($stmt) {
                $stmt->bind_param('si', $tel_in, $pid);
                if ($stmt->execute()) {
                    $mensaje_mi_cel = 'Celular guardado. Ya figurás con teléfono en el listado.';
                    $tipo_mi_cel = 'success';
                } else {
                    $mensaje_mi_cel = 'No se pudo guardar el celular.';
                    $tipo_mi_cel = 'danger';
                }
            } else {
                $mensaje_mi_cel = 'Error al preparar la consulta.';
                $tipo_mi_cel = 'danger';
            }
        }
    }
}

$torneos_activos = [];
$rta = $db->query("SELECT id, nombre, año, principal FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC, id DESC");
if ($rta) {
    while ($row = $rta->fetch_assoc()) {
        $torneos_activos[] = $row;
    }
}

$torneo_activo = null;
if (esDelegado()) {
    $tid_del = getDelegadoTorneoId();
    if ($tid_del) {
        $r = $db->query("SELECT * FROM torneos WHERE id = " . (int) $tid_del . " LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $torneo_activo = $r->fetch_assoc();
        }
    }
} else {
    $torneo_id_get = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
    if ($torneo_id_get > 0) {
        $r = $db->query("SELECT * FROM torneos WHERE id = " . (int) $torneo_id_get . " AND activo = 1 LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $torneo_activo = $r->fetch_assoc();
        }
    }
    if (!$torneo_activo) {
        $torneo_activo = getTorneoPrincipal();
        if ($torneo_activo && (int) ($torneo_activo['activo'] ?? 0) !== 1) {
            $torneo_activo = null;
        }
        if (!$torneo_activo && !empty($torneos_activos)) {
            $r = $db->query("SELECT * FROM torneos WHERE id = " . (int) $torneos_activos[0]['id'] . " LIMIT 1");
            if ($r && $r->num_rows > 0) {
                $torneo_activo = $r->fetch_assoc();
            }
        }
    }
}

$torneo_id = $torneo_activo ? (int) $torneo_activo['id'] : 0;

// Filtros
$q = trim($_GET['q'] ?? '');
$club_id = isset($_GET['club_id']) && $_GET['club_id'] !== '' ? (int)$_GET['club_id'] : 0;
$zona_id = isset($_GET['zona_id']) && $_GET['zona_id'] !== '' ? (int)$_GET['zona_id'] : 0;
// Solo representantes por defecto; se puede elegir delegados o ambos
$funcion_filtro = $_GET['funcion_filtro'] ?? 'representante';
if (!in_array($funcion_filtro, ['representante','delegado','ambos'], true)) {
    $funcion_filtro = 'representante';
}

$mi_persona_id = 0;
$mi_telefono_actual = '';
if (esDelegado() && getDelegadoFuncionSesion() === 'representante') {
    $mi_persona_id = (int) getDelegadoPersonaId();
    if ($mi_persona_id > 0) {
        $rmt = $db->prepare('SELECT TRIM(COALESCE(telefono, \'\')) AS t FROM personas WHERE id = ? LIMIT 1');
        if ($rmt) {
            $rmt->bind_param('i', $mi_persona_id);
            $rmt->execute();
            $rmt_res = $rmt->get_result();
            if ($rmt_res && $rmt_res->num_rows > 0) {
                $mi_telefono_actual = trim((string) ($rmt_res->fetch_assoc()['t'] ?? ''));
            }
        }
    }
}
$mostrar_agregar_mi_celular = $mi_persona_id > 0 && $mi_telefono_actual === '';

// Listas para selects
$clubes = [];
$zonas = [];
if ($torneo_id) {
    $rc = $db->query("SELECT id, nombre FROM clubes ORDER BY nombre");
    if ($rc) while ($row = $rc->fetch_assoc()) $clubes[] = $row;

    $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
    if ($rz) while ($row = $rz->fetch_assoc()) $zonas[] = $row;
}

if ($zona_id && !empty($zonas)) {
    $zona_ok = false;
    foreach ($zonas as $z) {
        if ((int) $z['id'] === $zona_id) {
            $zona_ok = true;
            break;
        }
    }
    if (!$zona_ok) {
        $zona_id = 0;
    }
}

// Listado de representantes/delegados
$representantes = [];
if ($torneo_id) {
    $where = [];
    $where[] = "f.torneo_id = $torneo_id";
    if ($funcion_filtro === 'representante') {
        $where[] = "f.funcion = 'representante'";
    } elseif ($funcion_filtro === 'delegado') {
        $where[] = "f.funcion = 'delegado'";
    } else {
        $where[] = "f.funcion IN ('delegado','representante')";
    }
    $where[] = "f.activo = 1";
    if ($club_id) {
        $where[] = "f.club_id = " . (int)$club_id;
    }
    if ($zona_id) {
        $where[] = "et.zona_id = " . (int)$zona_id;
    }
    if ($q !== '') {
        $q_esc = $db->escape($q);
        $like = "'%" . $q_esc . "%'";
        $where[] = "(p.apellido LIKE $like OR p.nombre LIKE $like OR TRIM(COALESCE(p.telefono,'')) LIKE $like OR c.nombre LIKE $like)";
    }
    $where_sql = implode(' AND ', $where);

    $sql = "
        SELECT
            p.id AS persona_id,
            p.apellido,
            p.nombre,
            TRIM(COALESCE(p.telefono,'')) AS telefono,
            c.id AS club_id,
            c.nombre AS club_nombre,
            f.funcion,
            z.id AS zona_id,
            z.nombre AS zona_nombre
        FROM fichajes_torneo f
        INNER JOIN personas p ON f.persona_id = p.id
        LEFT JOIN clubes c ON f.club_id = c.id
        LEFT JOIN equipos_torneo et ON et.torneo_id = f.torneo_id AND et.club_id = f.club_id
        LEFT JOIN zonas_torneo z ON et.zona_id = z.id
        WHERE $where_sql
        GROUP BY p.id, f.club_id, f.funcion, z.id
        ORDER BY c.nombre ASC, p.apellido ASC, p.nombre ASC
    ";
    $res = $db->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $representantes[] = $row;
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
    <title>Listado de representantes - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        /* Móvil: evitar que el rebote/overscroll al llegar al final suba la vista al inicio */
        html, body {
            overscroll-behavior-y: contain;
        }
        .tabla-representantes-wrap.table-responsive {
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
        }
        .tabla-representantes { --bs-table-border-color: #dee2e6; }
        .tabla-representantes .repre-nombre-stack {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            line-height: 1.25;
        }
        .tabla-representantes .repre-nombre-stack .repre-apellido {
            font-weight: 600;
        }
        .tabla-representantes .repre-club-wrap {
            white-space: normal;
            word-break: break-word;
            overflow-wrap: anywhere;
            line-height: 1.25;
        }
        .tabla-representantes .col-repre-msg {
            text-align: center;
            width: 1%;
            white-space: nowrap;
            vertical-align: middle;
        }
        .tabla-representantes .col-repre-cel {
            white-space: nowrap;
        }
        .tabla-representantes .repre-wa-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.125rem;
            height: 2.125rem;
            border-radius: 50%;
            background: #25d366;
            color: #fff;
            text-decoration: none;
            flex-shrink: 0;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.12);
            transition: background 0.15s ease, transform 0.1s ease;
        }
        .tabla-representantes .repre-wa-btn:hover {
            background: #20bd5a;
            color: #fff;
            transform: scale(1.05);
        }
        .tabla-representantes .repre-wa-btn svg {
            width: 1.2rem;
            height: 1.2rem;
            display: block;
        }
        @media (max-width: 767.98px) {
            .tabla-representantes thead th {
                font-size: 0.68rem;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.02em;
                padding: 0.35rem 0.28rem;
                vertical-align: middle;
                line-height: 1.15;
            }
            .tabla-representantes thead th.col-repre-nombre {
                white-space: normal;
            }
            .tabla-representantes thead th:not(.col-repre-nombre) {
                white-space: nowrap;
            }
            .tabla-representantes tbody td {
                font-size: 0.8rem;
                padding: 0.45rem 0.28rem;
                vertical-align: middle;
                line-height: 1.25;
            }
            .tabla-representantes .col-repre-cel {
                font-size: 1rem;
                white-space: normal;
                word-break: break-word;
            }
        }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-3">Listado de representantes</h1>
        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">No hay torneo activo.</div>
        <?php else: ?>
            <p class="text-muted small mb-3">
                <?php if (esDelegado()): ?>
                    Torneo: <strong><?php echo htmlspecialchars($torneo_activo['nombre'] ?? ''); ?></strong>.
                <?php else: ?>
                    Elegí el torneo activo (por defecto se abre el <strong>principal</strong>).
                <?php endif; ?>
                De forma predeterminada se muestran solo <strong>representantes</strong>. Podés buscar por apellido, nombre, teléfono o club, filtrar por división, club y elegir si ver representantes, delegados o ambos.
            </p>

            <?php if ($mensaje_mi_cel !== ''): ?>
                <div class="alert alert-<?php echo htmlspecialchars($tipo_mi_cel, ENT_QUOTES, 'UTF-8'); ?> alert-dismissible">
                    <?php echo htmlspecialchars($mensaje_mi_cel, ENT_QUOTES, 'UTF-8'); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endif; ?>

            <?php if ($mostrar_agregar_mi_celular): ?>
                <div class="card border-primary shadow-sm mb-3">
                    <div class="card-body py-3">
                        <p class="small mb-2 mb-md-3">
                            <strong>Tu perfil no tiene celular cargado.</strong> Agregalo para que otros representantes y la organización puedan contactarte y usar el acceso directo a WhatsApp desde este listado.
                        </p>
                        <form method="post" class="row g-2 align-items-end">
                            <input type="hidden" name="guardar_mi_celular_rep" value="1">
                            <div class="col-12 col-md-8 col-lg-6">
                                <label for="telefono_mi_persona" class="form-label small mb-0">Mi celular</label>
                                <input type="text" name="telefono_mi_persona" id="telefono_mi_persona" class="form-control form-control-sm" maxlength="50" placeholder="Ej.: 1123456789 o +54 9 11 2345-6789" autocomplete="tel" required>
                            </div>
                            <div class="col-12 col-md-auto">
                                <button type="submit" class="btn btn-primary btn-sm">Guardar mi celular</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <form method="get" class="row g-2 mb-3" id="form-filtro-representantes">
                <?php if (!esDelegado() && !empty($torneos_activos)): ?>
                <div class="col-12 col-md-6">
                    <label class="form-label small">Torneo</label>
                    <select name="torneo_id" id="sel_torneo_representantes" class="form-select form-select-sm">
                        <?php foreach ($torneos_activos as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo $torneo_id === (int) $t['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?><?php echo ((int) ($t['principal'] ?? 0) === 1) ? ' *' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="w-100"></div>
                <?php endif; ?>
                <div class="col-md-3">
                    <label class="form-label small">Buscar texto</label>
                    <input type="text" name="q" class="form-control form-control-sm" value="<?php echo htmlspecialchars($q); ?>" placeholder="Nombre, teléfono, club...">
                </div>
                <div class="col-md-3">
                    <label class="form-label small">División</label>
                    <select name="zona_id" class="form-select form-select-sm">
                        <option value="">(Todas)</option>
                        <?php foreach ($zonas as $z): ?>
                            <option value="<?php echo (int)$z['id']; ?>" <?php echo $zona_id === (int)$z['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($z['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Club</label>
                    <select name="club_id" class="form-select form-select-sm">
                        <option value="">(Todos)</option>
                        <?php foreach ($clubes as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>" <?php echo $club_id === (int)$c['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($c['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small">Rol</label>
                    <select name="funcion_filtro" class="form-select form-select-sm">
                        <option value="representante" <?php echo $funcion_filtro === 'representante' ? 'selected' : ''; ?>>Solo representantes</option>
                        <option value="delegado" <?php echo $funcion_filtro === 'delegado' ? 'selected' : ''; ?>>Solo delegados</option>
                        <option value="ambos" <?php echo $funcion_filtro === 'ambos' ? 'selected' : ''; ?>>Representantes y delegados</option>
                    </select>
                </div>
                <div class="col-12 d-flex gap-2 mt-1">
                    <button type="submit" class="btn btn-primary btn-sm">Buscar</button>
                    <a href="listado_representantes.php<?php echo (!esDelegado() && $torneo_id) ? '?torneo_id=' . (int) $torneo_id : ''; ?>" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                </div>
            </form>

            <?php if (empty($representantes)): ?>
                <div class="alert alert-info mb-0">No se encontraron representantes con los filtros seleccionados.</div>
            <?php else: ?>
                <div class="table-responsive tabla-representantes-wrap">
                    <table class="table table-sm table-bordered align-middle tabla-representantes">
                        <thead class="table-light">
                            <tr>
                                <th scope="col" class="col-repre-nombre">
                                    <span class="d-md-none">Apell.<br>Nom.</span>
                                    <span class="d-none d-md-inline">Apellido y nombre</span>
                                </th>
                                <th scope="col" class="col-repre-msg">Msg</th>
                                <th scope="col" class="col-repre-cel">
                                    <span class="d-md-none">Cel.</span>
                                    <span class="d-none d-md-inline">Celular</span>
                                </th>
                                <th scope="col" class="col-repre-club">Club</th>
                                <th scope="col">
                                    <span class="d-md-none">Div.</span>
                                    <span class="d-none d-md-inline">División</span>
                                </th>
                                <th scope="col">
                                    <span class="d-md-none">Func.</span>
                                    <span class="d-none d-md-inline">Función</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($representantes as $r): ?>
                                <?php
                                $tel = trim((string)($r['telefono'] ?? ''));
                                $wa_link = '';
                                if ($tel !== '') {
                                    $num = preg_replace('/\D+/', '', $tel);
                                    if ($num !== '') {
                                        // Intentar armar número en formato internacional (asumiendo Argentina: +54)
                                        $num_sin_0 = ltrim($num, '0');
                                        $wa_link = 'https://wa.me/54' . $num_sin_0;
                                    }
                                }
                                $func_label = ($r['funcion'] === 'representante') ? 'Repre' : 'Del';
                                $apell = trim((string) ($r['apellido'] ?? ''));
                                $nom = trim((string) ($r['nombre'] ?? ''));
                                ?>
                                <tr>
                                    <td class="col-repre-nombre">
                                        <div class="repre-nombre-stack">
                                            <span class="repre-apellido"><?php echo htmlspecialchars($apell !== '' ? $apell : '—'); ?></span>
                                            <span class="repre-nombre"><?php echo htmlspecialchars($nom !== '' ? $nom : '—'); ?></span>
                                        </div>
                                    </td>
                                    <td class="col-repre-msg">
                                        <?php if ($tel !== '' && $wa_link): ?>
                                            <a href="<?php echo htmlspecialchars($wa_link); ?>" class="repre-wa-btn" target="_blank" rel="noopener" title="WhatsApp" aria-label="Abrir WhatsApp">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-repre-cel">
                                        <?php if ($tel !== ''): ?>
                                            <?php echo htmlspecialchars($tel); ?>
                                        <?php else: ?>
                                            <span class="text-muted"><span class="d-none d-md-inline">Sin celular</span><span class="d-md-none">—</span></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-repre-club">
                                        <span class="repre-club-wrap d-block"><?php echo htmlspecialchars($r['club_nombre'] ?? ''); ?></span>
                                    </td>
                                    <td class="text-center text-md-start"><?php echo htmlspecialchars($r['zona_nombre'] ?? ''); ?></td>
                                    <td class="text-center text-md-start"><?php echo htmlspecialchars($func_label); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="mt-3">
            <a href="admin.php" class="btn btn-secondary btn-sm">Volver al panel</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function() {
        if ('scrollRestoration' in history) {
            history.scrollRestoration = 'manual';
        }
    })();
    </script>
    <script>
    (function() {
        var form = document.getElementById('form-filtro-representantes');
        if (!form) return;
        var inputQ = form.querySelector('input[name="q"]');
        var selZona = form.querySelector('select[name="zona_id"]');
        var selClub = form.querySelector('select[name="club_id"]');
        var selFunc = form.querySelector('select[name="funcion_filtro"]');
        var selTorneo = form.querySelector('select[name="torneo_id"]');
        var debounceTimer = null;

        function submitConDebounce() {
            if (debounceTimer) clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function() {
                form.submit();
            }, 400);
        }

        if (inputQ) {
            inputQ.addEventListener('input', submitConDebounce);
        }
        if (selTorneo) {
            selTorneo.addEventListener('change', function() {
                if (selZona) selZona.value = '';
                form.submit();
            });
        }
        if (selZona) {
            selZona.addEventListener('change', function() { form.submit(); });
        }
        if (selClub) {
            selClub.addEventListener('change', function() { form.submit(); });
        }
        if (selFunc) {
            selFunc.addEventListener('change', function() { form.submit(); });
        }
    })();
    </script>
</body>
</html>

