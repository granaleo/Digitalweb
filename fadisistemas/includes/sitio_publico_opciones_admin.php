<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/fadi_sitio_opciones.php';

if (!estaAutenticado()) {
    header('Location: login.php?redirect=' . urlencode('sitio_publico_opciones_admin.php'));
    exit;
}
if (!esAdmin()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
fadi_sitio_opciones_ensure_schema($db);

$mensaje = '';
$tipo_mensaje = '';
$labels = fadi_index_proteccion_copia_labels();
$valor_actual = fadi_index_proteccion_copia_leer($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_opciones_sitio'])) {
    $prot = fadi_index_proteccion_copia_normalizar((string) ($_POST['index_proteccion_copia'] ?? 'off'));
    if (fadi_sitio_opcion_set($db, FADI_SITIO_OPT_INDEX_PROT_COPIA, $prot)) {
        $valor_actual = $prot;
        $mensaje = 'Opciones guardadas.';
        $tipo_mensaje = 'success';
        auditLog('modificacion', 'sitio_opciones', 'Protección copiado portada', 'Modo: ' . $prot);
    } else {
        $mensaje = 'No se pudo guardar. Intentá de nuevo.';
        $tipo_mensaje = 'danger';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Opciones sitio público - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
    <div class="container mt-4 mb-5">
        <h1 class="h3 mb-3">Opciones del sitio público</h1>
        <p class="text-muted">Afecta solo la <strong>portada</strong> (<code>index.php</code>).</p>

        <?php if ($mensaje !== ''): ?>
            <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>

        <div class="card shadow-sm">
            <div class="card-header">
                <strong>Protección contra copiado</strong>
            </div>
            <div class="card-body">
                <p class="small text-muted mb-3">
                    Dificulta seleccionar texto, usar clic derecho y atajos como Ctrl+C en la zona elegida.
                    No evita capturas de pantalla ni ver el código fuente.
                </p>
                <form method="post" action="">
                    <input type="hidden" name="guardar_opciones_sitio" value="1">
                    <?php foreach ($labels as $val => $etiqueta): ?>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="index_proteccion_copia"
                                   id="prot_<?php echo htmlspecialchars($val); ?>"
                                   value="<?php echo htmlspecialchars($val); ?>"
                                   <?php echo $valor_actual === $val ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="prot_<?php echo htmlspecialchars($val); ?>">
                                <?php echo htmlspecialchars($etiqueta); ?>
                            </label>
                        </div>
                    <?php endforeach; ?>
                    <button type="submit" class="btn btn-primary mt-3">Guardar</button>
                    <a href="admin.php" class="btn btn-outline-secondary mt-3 ms-1">Volver al panel</a>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
