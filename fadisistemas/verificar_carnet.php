<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once __DIR__ . '/includes/TorneosHelper.php';

$db = Database::getInstance();
$dni = trim((string) ($_GET['dni'] ?? $_GET['d'] ?? ''));
$torneo_ctx_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : (isset($_GET['t']) ? (int) $_GET['t'] : 0);
$torneo_ctx_nombre = '';
$club_ctx_nombre = '';

if ($torneo_ctx_id > 0) {
    $r_t = $db->query('SELECT id, nombre FROM torneos WHERE id = ' . $torneo_ctx_id . ' LIMIT 1');
    if ($r_t && $r_t->num_rows > 0) {
        $torneo_ctx_nombre = (string) ($r_t->fetch_assoc()['nombre'] ?? '');
    } else {
        $torneo_ctx_id = 0;
    }
}
if ($torneo_ctx_id === 0) {
    $tp = getTorneoPrincipal();
    if ($tp) {
        $torneo_ctx_id = (int) $tp['id'];
        $torneo_ctx_nombre = (string) ($tp['nombre'] ?? '');
    }
}

$persona = null;
$error = '';

if ($dni === '') {
    $error = 'No se proporcionó un DNI para verificar.';
} else {
    $stmt = $db->prepare("SELECT * FROM personas WHERE dni = ? AND activo = 1 LIMIT 1");
    $stmt->bind_param("s", $dni);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) {
        $persona = $res->fetch_assoc();
        if ($torneo_ctx_id > 0 && $persona) {
            $pid = (int) $persona['id'];
            $stmt_f = $db->prepare(
                'SELECT c.nombre AS club_nom FROM fichajes_torneo f '
                . 'INNER JOIN clubes c ON c.id = f.club_id '
                . 'WHERE f.persona_id = ? AND f.torneo_id = ? AND f.activo = 1 ORDER BY f.id ASC LIMIT 1'
            );
            $stmt_f->bind_param('ii', $pid, $torneo_ctx_id);
            $stmt_f->execute();
            $rf = $stmt_f->get_result();
            if ($rf && $rf->num_rows > 0) {
                $club_ctx_nombre = (string) ($rf->fetch_assoc()['club_nom'] ?? '');
            }
        }
    } else {
        $error = 'No se encontró ninguna persona activa con el DNI proporcionado.';
    }
}

$url_seguir = 'scan_jugador.php';
if ($torneo_ctx_id > 0) {
    $url_seguir .= '?torneo_id=' . $torneo_ctx_id;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Verificar Carnet - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); min-height: 100vh; }
        .verificacion-card { max-width: 400px; margin: 2rem auto; }
        .foto-persona { width: 120px; height: 150px; object-fit: cover; border: 3px solid #1e3a5f; border-radius: 8px; }
        .foto-placeholder { width: 120px; height: 150px; background: #e9ecef; border: 3px solid #1e3a5f; border-radius: 8px; display: flex; align-items: center; justify-content: center; color: #6c757d; }
        .verificado-badge { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); color: #fff; padding: 0.5rem 1rem; border-radius: 50px; font-weight: 600; display: inline-flex; align-items: center; gap: 0.5rem; }
        .verificado-badge svg { width: 20px; height: 20px; }
        .dato-label { font-size: 0.75rem; color: #6c757d; text-transform: uppercase; margin-bottom: 0.1rem; }
        .dato-valor { font-size: 1rem; font-weight: 600; color: #1e3a5f; }
        .vc-header-titulo { font-size: 1.1rem; font-weight: 600; color: rgba(255,255,255,0.95); letter-spacing: 0.02em; }
        .vc-ctx-bajo-nombre { font-size: 0.92rem; color: #1e3a5f; line-height: 1.45; text-align: center; }
        .vc-ctx-bajo-nombre strong { font-weight: 600; color: #153252; }
        @media (max-width: 767.98px) {
            .vc-header-site-largo { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="text-center mb-4 vc-header">
            <img src="assets/images/logo-fadi.png" alt="F.A.D.I." style="height: 80px;" class="mb-2 vc-header-logo">
            <h4 class="text-white vc-header-site-largo mb-1"><?php echo htmlspecialchars(SITE_NAME); ?></h4>
            <p class="vc-header-titulo mb-0">Verificación de carnet</p>
        </div>

        <?php if ($error): ?>
            <div class="verificacion-card">
                <div class="card shadow">
                    <div class="card-body text-center py-5">
                        <div class="text-danger mb-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" fill="currentColor" viewBox="0 0 16 16">
                                <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/>
                                <path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708z"/>
                            </svg>
                        </div>
                        <h5 class="text-danger">Verificación Fallida</h5>
                        <p class="text-muted mb-0"><?php echo htmlspecialchars($error); ?></p>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="verificacion-card">
                <div class="card shadow">
                    <div class="card-body text-center pt-4 pb-3">
                        <div class="mb-3">
                            <span class="verificado-badge">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 16 16">
                                    <path d="M12.736 3.97a.733.733 0 0 1 1.047 0c.286.289.29.756.01 1.05L7.88 12.01a.733.733 0 0 1-1.065.02L3.217 8.384a.757.757 0 0 1 0-1.06.733.733 0 0 1 1.047 0l3.052 3.093 5.4-6.425a.247.247 0 0 1 .02-.022Z"/>
                                </svg>
                                Carnet Verificado
                            </span>
                        </div>
                        
                        <div class="mb-3">
                            <?php 
                            $foto_ruta = !empty($persona['foto']) ? $persona['foto'] : null;
                            if ($foto_ruta && is_file(__DIR__ . '/' . $foto_ruta)): 
                            ?>
                                <img src="<?php echo htmlspecialchars($foto_ruta); ?>" alt="Foto" class="foto-persona">
                            <?php else: ?>
                                <div class="foto-placeholder mx-auto">Sin foto</div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <h4 class="mb-2"><?php echo htmlspecialchars(trim(($persona['apellido'] ?? '') . ', ' . ($persona['nombre'] ?? ''))); ?></h4>
                            <?php if ($torneo_ctx_nombre !== '' || $club_ctx_nombre !== ''): ?>
                            <div class="vc-ctx-bajo-nombre px-2">
                                <?php if ($torneo_ctx_nombre !== ''): ?>
                                    <div><strong>Torneo:</strong> <?php echo htmlspecialchars($torneo_ctx_nombre); ?></div>
                                <?php endif; ?>
                                <?php if ($club_ctx_nombre !== ''): ?>
                                    <div><strong>Club:</strong> <?php echo htmlspecialchars($club_ctx_nombre); ?></div>
                                <?php elseif ($torneo_ctx_id > 0): ?>
                                    <div class="text-muted small">Sin fichaje activo en este torneo.</div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="row g-3 text-start px-3">
                            <div class="col-6">
                                <div class="dato-label">DNI</div>
                                <div class="dato-valor"><?php echo htmlspecialchars($persona['dni'] ?? '-'); ?></div>
                            </div>
                            <div class="col-6">
                                <div class="dato-label">Fecha Nac.</div>
                                <div class="dato-valor"><?php echo !empty($persona['fecha_nacimiento']) ? date('d/m/Y', strtotime($persona['fecha_nacimiento'])) : '-'; ?></div>
                            </div>
                            <?php if ($club_ctx_nombre === '' && (!empty($persona['club_nombre']) || !empty($persona['club_id']))): ?>
                            <div class="col-12">
                                <div class="dato-label">Club</div>
                                <div class="dato-valor">
                                    <?php
                                    if (!empty($persona['club_nombre'])) {
                                        echo htmlspecialchars($persona['club_nombre']);
                                    } elseif (!empty($persona['club_id'])) {
                                        $rc = $db->query('SELECT nombre FROM clubes WHERE id = ' . (int) $persona['club_id']);
                                        echo $rc && $rc->num_rows > 0 ? htmlspecialchars($rc->fetch_assoc()['nombre']) : '-';
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($persona['rol'])): ?>
                            <div class="col-6">
                                <div class="dato-label">Rol</div>
                                <div class="dato-valor"><?php echo htmlspecialchars(ucfirst($persona['rol'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-footer bg-light text-center small text-muted py-2">
                        Verificado el <?php echo date('d/m/Y H:i'); ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="text-center mt-4 d-flex flex-wrap justify-content-center gap-2">
            <a href="<?php echo htmlspecialchars($url_seguir); ?>" class="btn btn-light btn-sm">Seguir</a>
            <a href="index.php" class="btn btn-outline-light btn-sm">Ir al inicio</a>
        </div>
    </div>
</body>
</html>
