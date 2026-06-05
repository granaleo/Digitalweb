<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = 'info';
$sql_export = '';

// Torneos disponibles
$torneos = [];
$rt = $db->query("SELECT id, nombre, año FROM torneos ORDER BY año DESC, id DESC");
if ($rt) {
    while ($row = $rt->fetch_assoc()) {
        $torneos[] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $torneo_id = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : 0;
    $modo = $_POST['modo'] ?? 'ver';
    if ($torneo_id <= 0) {
        $mensaje = 'Seleccioná un torneo a exportar.';
        $tipo_mensaje = 'danger';
    } else {
        // Verificar que el torneo exista
        $r = $db->query("SELECT * FROM torneos WHERE id = $torneo_id LIMIT 1");
        if (!$r || $r->num_rows === 0) {
            $mensaje = 'El torneo seleccionado no existe.';
            $tipo_mensaje = 'danger';
        } else {
            $torneo = $r->fetch_assoc();
            $nombre_safe = addslashes($torneo['nombre']);
            $sql = "-- Export de torneo {$torneo['id']} - {$torneo['nombre']} ({$torneo['año']})\n";
            $sql .= "-- SOLO datos de este torneo. Importar en destino SOLO si no existe.\n\n";

            // torneos (solo esa fila)
            $sql .= "-- Tabla: torneos\n";
            $sql .= "INSERT INTO torneos (id, nombre, año, fecha_inicio, fecha_fin, estado, equipos_por_division, tipo_fixture_20, activo, principal)\n";
            $sql .= "VALUES ({$torneo['id']}, '{$nombre_safe}', {$torneo['año']}, "
                 . ($torneo['fecha_inicio'] ? "'" . $torneo['fecha_inicio'] . "'" : "NULL") . ", "
                 . ($torneo['fecha_fin'] ? "'" . $torneo['fecha_fin'] . "'" : "NULL") . ", "
                 . "'" . addslashes($torneo['estado']) . "', "
                 . (int)$torneo['equipos_por_division'] . ", "
                 . ($torneo['tipo_fixture_20'] ? "'" . addslashes($torneo['tipo_fixture_20']) . "'" : "NULL") . ", "
                 . (int)$torneo['activo'] . ", "
                 . (int)($torneo['principal'] ?? 0) . ");\n\n";

            // Helper para exportar una tabla por torneo_id (orden respetado para FK al importar con checks off)
            $tablas_por_torneo = [
                'zonas_torneo'   => 'torneo_id',
                'equipos_torneo' => 'torneo_id',
                'fechas_fixture' => 'torneo_id',
                'partidos'       => 'torneo_id',
                'descuentos'     => 'torneo_id',
                'posiciones'     => 'torneo_id',
            ];
            $chk_desempate = @$db->query("SHOW TABLES LIKE 'torneos_desempate_criterios'");
            if ($chk_desempate && $chk_desempate->num_rows > 0) {
                $tablas_por_torneo['torneos_desempate_criterios'] = 'torneo_id';
            }

            foreach ($tablas_por_torneo as $tabla => $col) {
                $r = $db->query("SELECT * FROM $tabla WHERE $col = $torneo_id");
                if ($r && $r->num_rows > 0) {
                    $sql .= "-- Tabla: $tabla\n";
                    while ($row = $r->fetch_assoc()) {
                        $cols = array_keys($row);
                        $vals = [];
                        foreach ($row as $val) {
                            if (is_null($val)) {
                                $vals[] = "NULL";
                            } elseif (is_numeric($val) && !preg_match('/^0[0-9]+$/', (string)$val)) {
                                $vals[] = $val;
                            } else {
                                $vals[] = "'" . addslashes($val) . "'";
                            }
                        }
                        $sql .= "INSERT INTO $tabla (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $vals) . ");\n";
                    }
                    $sql .= "\n";
                }
            }

            $sql_export = $sql;
            if ($modo === 'descargar') {
                auditLog('acceso', 'torneo_export', $torneo['nombre'] . ' (' . $torneo['año'] . ')', 'Descarga SQL torneo_id=' . $torneo['id']);
                $filename = 'torneo_' . $torneo['id'] . '_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', $torneo['nombre']) . '.sql';
                header('Content-Type: application/sql; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                echo $sql_export;
                exit;
            }
            auditLog('acceso', 'torneo_export', $torneo['nombre'] . ' (' . $torneo['año'] . ')', 'Vista en pantalla torneo_id=' . $torneo['id']);
            $mensaje = 'Export generado. Podés copiar el contenido del cuadro o usar el botón de descarga para guardarlo como archivo .sql.';
            $tipo_mensaje = 'success';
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
    <title>Exportar torneo - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-3">Exportar torneo (solo datos de un torneo)</h1>

        <p class="small text-muted">
            Esta herramienta genera un script SQL con <strong>solo</strong> los datos del torneo seleccionado:
            torneo, divisiones, equipos, fechas de fixture, partidos, descuentos, <strong>posiciones</strong> y
            <strong>criterios de desempate</strong> (si existe la tabla <code>torneos_desempate_criterios</code>).
            En el destino, importá <strong>solo si ese torneo no existe</strong> y los clubes/categorías necesarios ya están cargados.
            Si el destino no tiene la tabla de desempates, ejecutá antes <code>torneos_desempate_criterios_migracion.sql</code>.
            Para <strong>actualizar</strong> un torneo que ya existe (mismo id): en <strong>Importar torneo</strong> podés usar
            <strong>Generar informe de sincronización</strong> (altas, cambios y bajas por separado) o el <strong>reemplazo total</strong>.
        </p>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo $mensaje; ?></div>
        <?php endif; ?>

        <form method="post" class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label">Torneo a exportar</label>
                <select name="torneo_id" class="form-select" required>
                    <option value="">Seleccionar torneo...</option>
                    <?php foreach ($torneos as $t): ?>
                        <option value="<?php echo (int)$t['id']; ?>">
                            <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <button type="submit" name="modo" value="ver" class="btn btn-primary me-2">Ver SQL</button>
                <button type="submit" name="modo" value="descargar" class="btn btn-success me-2">Descargar .sql</button>
                <a href="torneos.php" class="btn btn-outline-secondary">Volver a torneos</a>
            </div>
        </form>

        <?php if ($sql_export): ?>
            <div class="mb-3">
                <label class="form-label">Script SQL generado (copiar y pegar en el servidor destino)</label>
                <textarea class="form-control" rows="20" spellcheck="false"><?php echo htmlspecialchars($sql_export); ?></textarea>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

