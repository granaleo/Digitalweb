<?php
/**
 * Recalcular tablas de posiciones con la misma lógica que al cargar resultados (actualizarPosiciones).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/actualizar_posiciones.php';

requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = 'info';

$torneos = [];
$order_t = 'año DESC, id DESC';
$chk_principal = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($chk_principal && $chk_principal->num_rows > 0) {
    $order_t = 'principal DESC, ' . $order_t;
}
$r_t = $db->query("SELECT id, nombre, año, activo, principal FROM torneos ORDER BY $order_t");
if ($r_t) {
    while ($row = $r_t->fetch_assoc()) {
        $torneos[] = $row;
    }
}

$categorias_activas = [];
$r_c = $db->query('SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC');
if ($r_c) {
    while ($row = $r_c->fetch_assoc()) {
        $categorias_activas[] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recalcular_posiciones'])) {
    $torneo_id = (int) ($_POST['torneo_id'] ?? 0);
    $alcance = $_POST['alcance'] ?? 'todo';
    $zona_id = (int) ($_POST['zona_id'] ?? 0);
    $categoria_id = (int) ($_POST['categoria_id'] ?? 0);

    if ($torneo_id <= 0) {
        $mensaje = 'Seleccioná un torneo.';
        $tipo_mensaje = 'danger';
    } elseif ($categorias_activas === []) {
        $mensaje = 'No hay categorías activas en el sistema.';
        $tipo_mensaje = 'danger';
    } else {
        $zonas_torneo = [];
        $r_z = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
        if ($r_z) {
            while ($z = $r_z->fetch_assoc()) {
                $zonas_torneo[] = $z;
            }
        }

        $ejecutadas = 0;
        $fallidas = 0;

        if ($alcance === 'celda') {
            if ($zona_id <= 0 || $categoria_id <= 0) {
                $mensaje = 'Para recalcular una sola tabla elegí división y categoría.';
                $tipo_mensaje = 'warning';
            } else {
                if (actualizarPosiciones($db, $torneo_id, $zona_id, $categoria_id)) {
                    $ejecutadas++;
                } else {
                    $fallidas++;
                }
            }
        } elseif ($alcance === 'zona') {
            if ($zona_id <= 0) {
                $mensaje = 'Elegí una división.';
                $tipo_mensaje = 'warning';
            } else {
                foreach ($categorias_activas as $c) {
                    if (actualizarPosiciones($db, $torneo_id, $zona_id, (int) $c['id'])) {
                        $ejecutadas++;
                    } else {
                        $fallidas++;
                    }
                }
            }
        } else {
            if ($zonas_torneo === []) {
                $mensaje = 'Este torneo no tiene divisiones cargadas.';
                $tipo_mensaje = 'warning';
            } else {
                foreach ($zonas_torneo as $z) {
                    $zid = (int) $z['id'];
                    foreach ($categorias_activas as $c) {
                        if (actualizarPosiciones($db, $torneo_id, $zid, (int) $c['id'])) {
                            $ejecutadas++;
                        } else {
                            $fallidas++;
                        }
                    }
                }
            }
        }

        if ($mensaje === '' && ($ejecutadas > 0 || $fallidas > 0)) {
            auditLog('modificacion', 'posiciones', "Torneo ID $torneo_id", "Recálculo manual: $ejecutadas OK, $fallidas fallidas (alcance: $alcance)");
            $mensaje = "Listo: se ejecutó actualizarPosiciones $ejecutadas vez" . ($ejecutadas === 1 ? '' : 'es')
                . ($fallidas > 0 ? " ($fallidas con error; revisá el log del servidor)." : '.');
            $tipo_mensaje = $fallidas > 0 ? 'warning' : 'success';
        }
    }
}

$zonas_para_js = [];
foreach ($torneos as $t) {
    $tid = (int) $t['id'];
    $zonas_para_js[$tid] = [];
    $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $tid ORDER BY nombre");
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas_para_js[$tid][] = ['id' => (int) $z['id'], 'nombre' => (string) $z['nombre']];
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
    <title>Recalcular posiciones — <?php echo htmlspecialchars(SITE_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>

<div class="container mt-4 mb-5">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="admin.php">Administración</a></li>
            <li class="breadcrumb-item active" aria-current="page">Recalcular posiciones</li>
        </ol>
    </nav>

    <h1 class="h3 mb-3">Recalcular posiciones</h1>
    <p class="text-muted small">
        Usa la misma función <code>actualizarPosiciones</code> que al guardar resultados en
        <a href="resultados.php">Cargar resultados</a>: puntos desde partidos jugados, descuentos de categoría
        y orden según los <a href="admin_desempate_torneo.php">criterios de desempate</a> del torneo.
    </p>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <form method="post" class="card shadow-sm" id="form-recalc">
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label" for="torneo_id">Torneo</label>
                <select name="torneo_id" id="torneo_id" class="form-select" required>
                    <option value="">— Elegir —</option>
                    <?php foreach ($torneos as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>">
                            <?php echo htmlspecialchars($t['nombre'] ?? ''); ?> (<?php echo (int) ($t['año'] ?? 0); ?>)
                            <?php if ((int) ($t['principal'] ?? 0) === 1): ?>(predeterminado)<?php endif; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <span class="form-label d-block">Alcance</span>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="alcance" id="alc_todo" value="todo" checked>
                    <label class="form-check-label" for="alc_todo">Todo el torneo (cada división × cada categoría activa)</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="alcance" id="alc_zona" value="zona">
                    <label class="form-check-label" for="alc_zona">Una división (todas las categorías activas)</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="alcance" id="alc_celda" value="celda">
                    <label class="form-check-label" for="alc_celda">Una división y una categoría</label>
                </div>
            </div>

            <div class="mb-3" id="wrap_zona">
                <label class="form-label" for="zona_id">División</label>
                <select name="zona_id" id="zona_id" class="form-select" disabled>
                    <option value="0">— Primero elegí torneo —</option>
                </select>
            </div>

            <div class="mb-3" id="wrap_categoria">
                <label class="form-label" for="categoria_id">Categoría</label>
                <select name="categoria_id" id="categoria_id" class="form-select" disabled>
                    <option value="0">—</option>
                    <?php foreach ($categorias_activas as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>">
                            <?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre'] ?? ''); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <p class="small text-muted mb-0">En torneos grandes, “todo el torneo” puede tardar unos segundos.</p>
        </div>
        <div class="card-footer d-flex flex-wrap gap-2">
            <button type="submit" name="recalcular_posiciones" value="1" class="btn btn-primary" id="btn-submit">Recalcular</button>
            <a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a>
        </div>
    </form>
</div>

<script>
(function () {
    var zonasPorTorneo = <?php echo json_encode($zonas_para_js, JSON_UNESCAPED_UNICODE); ?>;
    var selTorneo = document.getElementById('torneo_id');
    var selZona = document.getElementById('zona_id');
    var selCat = document.getElementById('categoria_id');
    var alcTodo = document.getElementById('alc_todo');
    var alcZona = document.getElementById('alc_zona');
    var alcCelda = document.getElementById('alc_celda');

    function refreshZonas() {
        var tid = parseInt(selTorneo.value, 10) || 0;
        selZona.innerHTML = '';
        if (tid <= 0 || !zonasPorTorneo[tid] || zonasPorTorneo[tid].length === 0) {
            var o = document.createElement('option');
            o.value = '0';
            o.textContent = '— Sin divisiones o elegí torneo —';
            selZona.appendChild(o);
            return;
        }
        zonasPorTorneo[tid].forEach(function (z) {
            var opt = document.createElement('option');
            opt.value = String(z.id);
            opt.textContent = z.nombre;
            selZona.appendChild(opt);
        });
    }

    function updateDisabledState() {
        var todo = alcTodo.checked;
        var zona = alcZona.checked;
        var celda = alcCelda.checked;
        selZona.disabled = todo || parseInt(selTorneo.value, 10) <= 0;
        selCat.disabled = !celda;
        if (todo) {
            selZona.value = '0';
            selCat.value = '0';
        }
    }

    selTorneo.addEventListener('change', function () {
        refreshZonas();
        updateDisabledState();
    });
    [alcTodo, alcZona, alcCelda].forEach(function (r) {
        r.addEventListener('change', updateDisabledState);
    });

    refreshZonas();
    updateDisabledState();

    document.getElementById('form-recalc').addEventListener('submit', function () {
        var btn = document.getElementById('btn-submit');
        btn.disabled = true;
        btn.textContent = 'Procesando…';
    });
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
