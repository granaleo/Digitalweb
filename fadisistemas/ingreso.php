<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';

$db = Database::getInstance();

// Si ya está logueado (usuario o delegado/repre), ir al panel
if (estaAutenticado()) {
    header('Location: admin.php');
    exit;
}

// Torneo activo (solo para mostrar nombre)
$torneo_activo = null;
$result_torneo = $db->query("SELECT * FROM torneos WHERE activo = 1 LIMIT 1");
if ($result_torneo && $result_torneo->num_rows > 0) {
    $torneo_activo = $result_torneo->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Ingreso - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body {
            background: radial-gradient(circle at top, rgba(255,255,255,0.12), transparent 55%), #f4f6fb;
        }
        .card-ingreso {
            border-radius: 1rem;
            overflow: hidden;
            border: none;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .card-ingreso:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.12);
        }
        .card-ingreso-admin {
            background: linear-gradient(135deg, #0d6efd 0%, #4dabf7 100%);
            color: #fff;
        }
        .card-ingreso-delegado {
            background: linear-gradient(135deg, #198754 0%, #38c172 100%);
            color: #fff;
        }
        .card-ingreso h5,
        .card-ingreso p {
            color: inherit;
        }
        .card-ingreso p {
            opacity: 0.9;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container my-4">
        <h1 class="mb-4">Ingreso al sistema</h1>
        <?php if ($torneo_activo): ?>
        <p class="text-muted">Torneo activo: <strong><?php echo htmlspecialchars($torneo_activo['nombre']); ?></strong> (<?php echo (int)$torneo_activo['año']; ?>)</p>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-md-6">
                <a href="login.php" class="text-decoration-none">
                    <div class="card card-ingreso card-ingreso-admin h-100 shadow-sm">
                        <div class="card-body d-flex flex-column justify-content-center text-center py-4">
                            <h5 class="card-title mb-2">Ingreso Administración</h5>
                            <p class="card-text small mb-0">
                                Usuarios del sistema (admin, manager, etc.).<br>
                                Acceso al panel completo de gestión.
                            </p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6">
                <a href="login_delegado.php" class="text-decoration-none">
                    <div class="card card-ingreso card-ingreso-delegado h-100 shadow-sm">
                        <div class="card-body d-flex flex-column justify-content-center text-center py-4">
                            <h5 class="card-title mb-2">Ingreso Delegados / Representantes</h5>
                            <p class="card-text small mb-0">
                                Acceso para delegados y representantes de clubes.<br>
                                Carga de resultados e informes de jornadas.
                            </p>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <div class="mt-4">
            <a href="index.php" class="btn btn-outline-secondary btn-sm">&laquo; Volver al inicio</a>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

