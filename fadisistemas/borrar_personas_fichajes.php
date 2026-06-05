<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

requireAuth();
if (!esAdmin()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Obtener totales actuales
$total_personas = 0;
$total_fichajes = 0;
$r = $db->query("SELECT COUNT(*) AS n FROM personas");
if ($r && $row = $r->fetch_assoc()) $total_personas = (int)$row['n'];
$r = $db->query("SELECT COUNT(*) AS n FROM fichajes_torneo");
if ($r && $row = $r->fetch_assoc()) $total_fichajes = (int)$row['n'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrar_todo'])) {
    $frase = trim($_POST['frase_confirmacion'] ?? '');
    $confirm = isset($_POST['confirmo']) && $_POST['confirmo'] === '1';
    if ($frase !== 'BORRAR TODO' || !$confirm) {
        $mensaje = 'Debés marcar la casilla de confirmación y escribir exactamente "BORRAR TODO".';
        $tipo_mensaje = 'danger';
    } else {
        // Vuelve a tomar los valores actuales antes de borrar para el log
        $r = $db->query("SELECT COUNT(*) AS n FROM fichajes_torneo");
        $fichajes_antes = ($r && $row = $r->fetch_assoc()) ? (int)$row['n'] : 0;
        $r = $db->query("SELECT COUNT(*) AS n FROM personas");
        $personas_antes = ($r && $row = $r->fetch_assoc()) ? (int)$row['n'] : 0;

        $ok = true;
        // Borrar fichajes primero (tiene FKs hacia personas)
        if (!$db->query("DELETE FROM fichajes_torneo")) {
            $ok = false;
        }
        // Borrar personas
        if ($ok && !$db->query("DELETE FROM personas")) {
            $ok = false;
        }

        if ($ok) {
            auditLog(
                'baja',
                'fichaje_reset',
                'Borrado masivo de personas y fichajes',
                "Fichajes borrados: $fichajes_antes; Personas borradas: $personas_antes"
            );
            $mensaje = 'Se borraron todas las personas y todos los fichajes de la base actual.';
            $tipo_mensaje = 'success';
            $total_personas = 0;
            $total_fichajes = 0;
        } else {
            $mensaje = 'Ocurrió un error al borrar. Verificá la base de datos.';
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
    <title>Borrar personas y fichajes - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-3 text-danger">Borrar personas y fichajes</h1>
        <p class="text-muted">
            Esta herramienta <strong>NO aparece en ningún menú</strong> y está pensada solo para casos excepcionales
            (por ejemplo, reiniciar completamente el sistema de fichajes en una base de prueba o al comenzar de cero).
        </p>
        <div class="alert alert-danger">
            <strong>ATENCIÓN:</strong> esta acción borrará <strong>todas las personas</strong> y <strong>todos los fichajes</strong> de la base de datos actual.
            Esto incluye jugadores, delegados, representantes y cualquier relación de fichaje con clubes y torneos.
            La operación <strong>no se puede deshacer</strong>.
        </div>

        <?php if (!empty($mensaje)): ?>
            <div class="alert alert-<?php echo $tipo_mensaje === 'success' ? 'success' : ($tipo_mensaje === 'danger' ? 'danger' : 'warning'); ?>">
                <?php echo $mensaje; ?>
            </div>
        <?php endif; ?>

        <div class="card border-danger mb-4">
            <div class="card-header bg-danger text-white">
                Situación actual
            </div>
            <div class="card-body">
                <ul class="mb-0">
                    <li><strong>Total de personas:</strong> <?php echo (int)$total_personas; ?></li>
                    <li><strong>Total de fichajes:</strong> <?php echo (int)$total_fichajes; ?></li>
                </ul>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                Confirmación de borrado masivo
            </div>
            <div class="card-body">
                <form method="post" onsubmit="return confirm('¿Estás seguro de que querés borrar TODAS las personas y TODOS los fichajes? Esta acción no se puede deshacer.');">
                    <input type="hidden" name="borrar_todo" value="1">
                    <p class="mb-2">
                        Para continuar, marcá la casilla y escribí exactamente <code>BORRAR TODO</code>:
                    </p>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="confirmo" id="confirmo" value="1">
                        <label class="form-check-label" for="confirmo">
                            Entiendo que esta acción es irreversible y borrará todas las personas y fichajes.
                        </label>
                    </div>
                    <div class="mb-3">
                        <input type="text" name="frase_confirmacion" class="form-control" placeholder="Escribí aquí: BORRAR TODO">
                    </div>
                    <button type="submit" class="btn btn-danger">Borrar personas y fichajes</button>
                    <a href="admin.php" class="btn btn-secondary">Cancelar y volver</a>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

