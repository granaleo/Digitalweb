<?php
/**
 * Configuración de criterios de desempate por torneo (orden de aplicación).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/fadi_desempate.php';

requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

$chk = $db->query("SHOW TABLES LIKE 'torneos_desempate_criterios'");
$tabla_criterios_ok = $chk && $chk->num_rows > 0;

$torneo_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['torneo_id'])) {
    $torneo_id = (int) $_POST['torneo_id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_desempate'])) {
    if (!$tabla_criterios_ok) {
        $mensaje = 'Falta crear la tabla en la base de datos. Ejecutá el script torneos_desempate_criterios_migracion.sql.';
        $tipo_mensaje = 'danger';
    } else {
        $tid = (int) ($_POST['torneo_id'] ?? 0);
        if ($tid <= 0) {
            $mensaje = 'Torneo no válido.';
            $tipo_mensaje = 'danger';
        } else {
            $validos = fadi_desempate_catalogo_criterios();
            $recibidos = $_POST['criterio'] ?? [];
            if (!is_array($recibidos)) {
                $recibidos = [];
            }
            $ordenados = [];
            foreach ($recibidos as $c) {
                $c = is_string($c) ? trim($c) : '';
                if ($c !== '' && isset($validos[$c]) && !in_array($c, $ordenados, true)) {
                    $ordenados[] = $c;
                }
            }
            if ($ordenados === []) {
                $mensaje = 'Definí al menos un criterio en orden.';
                $tipo_mensaje = 'warning';
            } else {
                $db->query('DELETE FROM torneos_desempate_criterios WHERE torneo_id = ' . $tid);
                $stmt = $db->prepare('INSERT INTO torneos_desempate_criterios (torneo_id, orden, criterio) VALUES (?, ?, ?)');
                $orden = 1;
                foreach ($ordenados as $crit) {
                    $stmt->bind_param('iis', $tid, $orden, $crit);
                    $stmt->execute();
                    $orden++;
                }
                $mensaje = 'Criterios guardados. Si ya había resultados cargados, conviene recalcular posiciones desde la herramienta que usés habitualmente.';
                $tipo_mensaje = 'success';
                $torneo_id = $tid;
                auditLog('modificacion', 'torneos_desempate', 'Torneo ID ' . $tid, 'Criterios: ' . implode(' → ', $ordenados));
            }
        }
    }
}

$torneos = [];
$r_t = $db->query('SELECT id, nombre, año, activo FROM torneos ORDER BY año DESC, id DESC');
if ($r_t) {
    while ($t = $r_t->fetch_assoc()) {
        $torneos[] = $t;
    }
}

$torneo_actual = null;
if ($torneo_id > 0) {
    foreach ($torneos as $t) {
        if ((int) $t['id'] === $torneo_id) {
            $torneo_actual = $t;
            break;
        }
    }
}

$criterios_actuales = [];
if ($tabla_criterios_ok && $torneo_actual) {
    $tid = (int) $torneo_actual['id'];
    $r_c = $db->query("SELECT criterio FROM torneos_desempate_criterios WHERE torneo_id = $tid ORDER BY orden ASC");
    if ($r_c) {
        while ($row = $r_c->fetch_assoc()) {
            $criterios_actuales[] = (string) $row['criterio'];
        }
    }
}

$catalogo = fadi_desempate_catalogo_criterios();
$default = fadi_desempate_criterios_default();
$filas_formulario = $criterios_actuales !== [] ? $criterios_actuales : $default;
while (count($filas_formulario) < 9) {
    $filas_formulario[] = '';
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Desempates por torneo — <?php echo htmlspecialchars(SITE_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>

<div class="container mt-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="admin.php">Administración</a></li>
            <li class="breadcrumb-item"><a href="torneos.php">Torneos</a></li>
            <li class="breadcrumb-item active" aria-current="page">Criterios de desempate</li>
        </ol>
    </nav>

    <h1 class="h3 mb-3">Criterios de desempate</h1>
    <p class="text-muted">El orden define cómo se desempatan equipos o clubes cuando están igualados en la tabla anterior. Se aplica en posiciones, tablas del sitio y estadísticas (según el contexto: categoría, general o promocional).</p>

    <?php if ($mensaje !== ''): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <?php if (!$tabla_criterios_ok): ?>
        <div class="alert alert-warning">La tabla <code>torneos_desempate_criterios</code> no existe. Creala con el archivo <code>torneos_desempate_criterios_migracion.sql</code> (phpMyAdmin o cliente MySQL).</div>
    <?php endif; ?>

    <form method="get" class="row g-2 align-items-end mb-4">
        <div class="col-md-6">
            <label class="form-label" for="sel-torneo">Torneo</label>
            <select name="torneo_id" id="sel-torneo" class="form-select" onchange="this.form.submit()">
                <option value="0">— Elegir —</option>
                <?php foreach ($torneos as $t): ?>
                    <option value="<?php echo (int) $t['id']; ?>" <?php echo $torneo_id === (int) $t['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($t['nombre'] ?? ''); ?> (<?php echo (int) ($t['año'] ?? 0); ?>)<?php echo (int) ($t['activo'] ?? 0) === 1 ? ' · activo' : ''; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <?php if ($torneo_actual && $tabla_criterios_ok): ?>
        <form method="post" class="card shadow-sm">
            <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_actual['id']; ?>">
            <div class="card-header"><strong><?php echo htmlspecialchars($torneo_actual['nombre'] ?? ''); ?></strong></div>
            <div class="card-body">
                <p class="small text-muted">Hasta 9 pasos. Dejá «(siguiente vacío)» para no usar más criterios. No se puede repetir el mismo criterio dos veces.</p>
                <ol class="list-group list-group-numbered">
                    <?php foreach ($filas_formulario as $idx => $val_actual): ?>
                        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                            <select name="criterio[]" class="form-select" style="max-width: 36rem;">
                                <option value=""><?php echo $idx === 0 ? '— Elegir —' : '(vacío — fin de lista)'; ?></option>
                                <?php foreach ($catalogo as $codigo => $etiqueta): ?>
                                    <option value="<?php echo htmlspecialchars($codigo); ?>" <?php echo $val_actual === $codigo ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($codigo . ' — ' . $etiqueta); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
            <div class="card-footer">
                <button type="submit" name="guardar_desempate" value="1" class="btn btn-primary">Guardar</button>
                <a href="torneos.php" class="btn btn-outline-secondary">Volver a torneos</a>
            </div>
        </form>
    <?php elseif ($torneo_id <= 0): ?>
        <p class="text-muted">Seleccioná un torneo para editar sus criterios.</p>
    <?php endif; ?>
</div>
</body>
</html>
