<?php
require_once 'config.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/contador_visitas.php';

if (!estaAutenticado()) {
    header('Location: login.php?redirect=' . urlencode('visitas_admin.php'));
    exit;
}
if (!esAdmin()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['visitas'])) {
    $valor = preg_replace('/[^0-9]/', '', (string) $_POST['visitas']);
    $nuevo = $valor === '' ? 0 : (int) $valor;
    if ($nuevo >= 0) {
        if (establecerVisitas($nuevo)) {
            $mensaje = 'El contador de visitas se actualizó correctamente.';
            $tipo_mensaje = 'success';
            auditLog('modificacion', 'visitas', 'Contador público', 'Nuevo valor: ' . $nuevo);
        } else {
            $mensaje = 'No se pudo guardar el valor. Compruebe permisos de la carpeta data.';
            $tipo_mensaje = 'danger';
        }
    } else {
        $mensaje = 'El valor debe ser 0 o mayor.';
        $tipo_mensaje = 'warning';
    }
}

$visitas_actuales = obtenerVisitas();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Visitas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-4">Visitas</h1>
        <p class="text-muted">Contador de visitas del sitio público. Solo administradores pueden ver y modificar este valor.</p>

        <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-body">
                <h5 class="card-title">Número actual de visitas</h5>
                <p class="display-6 mb-4"><?php echo number_format($visitas_actuales); ?></p>
                <form method="post" class="row g-3 align-items-end">
                    <div class="col-auto">
                        <label for="visitas" class="form-label">Nuevo valor</label>
                        <input type="number" name="visitas" id="visitas" class="form-control" min="0" value="<?php echo (int) $visitas_actuales; ?>" style="max-width: 140px;">
                    </div>
                    <div class="col-auto">
                        <button type="submit" class="btn btn-primary">Guardar</button>
                    </div>
                </form>
            </div>
        </div>

        <p class="mt-4 mb-0">
            <a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a>
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
