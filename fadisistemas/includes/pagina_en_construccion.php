<?php
if (!isset($titulo_seccion)) {
    $titulo_seccion = 'Sección';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/favicon.php'; ?>
    <title><?php echo htmlspecialchars($titulo_seccion); ?> - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
        <?php include __DIR__ . '/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <div class="card shadow-sm">
            <div class="card-body text-center py-5">
                <h2 class="text-muted mb-3"><?php echo htmlspecialchars($titulo_seccion); ?></h2>
                <p class="lead text-secondary">En construcción</p>
                <p class="text-muted">Esta sección estará disponible próximamente.</p>
                <a href="admin.php" class="btn btn-primary mt-3">Volver al panel</a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
