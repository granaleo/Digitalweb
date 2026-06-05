<?php
/**
 * Listados - Ficha en admin que agrupa accesos a listados del sistema.
 * El permiso 'listados' controla la visibilidad del cuadro en el panel.
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/TorneosHelper.php';
require_once 'includes/auth.php';

requireAuth();
if (!esAdmin() && !tienePermiso('listados_admin') && !tienePermiso('listados')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$torneo_actual = getTorneoPredeterminadoFichaje();
$torneo_id_actual = $torneo_actual ? (int)$torneo_actual['id'] : 0;

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Listados - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Listados</h1>
        <p class="text-muted">Acá podés acceder a los listados del sistema. Se irán sumando más según se necesiten.</p>

        <div class="row g-3">
            <div class="col-md-6 col-lg-4">
                <a href="listado_datos_faltantes.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body">
                            <h5 class="card-title">Personas con datos faltantes</h5>
                            <p class="card-text small text-muted mb-0">Listado de personas sin DNI, fecha de nacimiento, nombre o apellido completo (torneo activo).</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4">
                <a href="listado_personas_incoherencias.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body">
                            <h5 class="card-title">Personas con datos incoherentes</h5>
                            <p class="card-text small text-muted mb-0">Auditoría de DNI y fecha de nacimiento con alertas por año fuera de rango y categoría no compatible.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4">
                <a href="fichaje.php?tab=duplicados&torneo_id=<?php echo $torneo_id_actual; ?>" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body">
                            <h5 class="card-title">Fichajes duplicados</h5>
                            <p class="card-text small text-muted mb-0">Revisar y corregir fichajes duplicados (misma persona en el mismo club/función) en el torneo actual.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4">
                <a href="fichaje.php?tab=informes&torneo_id=<?php echo $torneo_id_actual; ?>#informe-categoria-no-coincide" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body">
                            <h5 class="card-title">Categoría no coincide</h5>
                            <p class="card-text small text-muted mb-0">Jugadores fichados en club/categoría cuya fecha de nacimiento no coincide con la categoría.</p>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <p class="mt-4 mb-0">
            <a href="admin.php" class="btn btn-secondary">Volver al panel</a>
        </p>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
