<?php
/**
 * Página pública de descargas - reglamento, planillas, instructivos, etc.
 * PC: columnas por tipo. Móvil: botones desplegables.
 */
require_once 'config.php';
require_once 'includes/Database.php';

$db = Database::getInstance();

$torneo_activo = null;
$r_t = $db->query("SELECT * FROM torneos WHERE activo = 1 LIMIT 1");
if ($r_t && $r_t->num_rows > 0) {
    $torneo_activo = $r_t->fetch_assoc();
}

$tipos_descarga = [
    'reglamento' => 'Reglamento',
    'planillas' => 'Planillas',
    'instructivos' => 'Instructivos',
    'otros' => 'Otros',
];

$descargas_por_tipo = [];
$tabla_existe = false;
$r = $db->query("SHOW TABLES LIKE 'descargas'");
if ($r && $r->num_rows > 0) {
    $tabla_existe = true;
    foreach (array_keys($tipos_descarga) as $tipo) {
        $t = $db->escape($tipo);
        $res = $db->query("SELECT * FROM descargas WHERE tipo = '$t' ORDER BY fecha_publicacion DESC, created_at DESC");
        $descargas_por_tipo[$tipo] = [];
        if ($res) while ($row = $res->fetch_assoc()) $descargas_por_tipo[$tipo][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Descargas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .descarga-col { min-height: 200px; }
        .descarga-col .card { height: 100%; }
        .descarga-item { padding: 0.5rem 0; border-bottom: 1px solid #eee; }
        .descarga-item:last-child { border-bottom: none; }
        .descarga-item a { text-decoration: none; color: #1e3a5f; }
        .descarga-item a:hover { text-decoration: underline; }
        .descarga-fecha { font-size: 0.8rem; color: #6c757d; }
        .btn-tipo-movil { width: 100%; padding: 1rem; font-weight: 600; text-align: left; border-radius: 8px; margin-bottom: 0.75rem; }
        .descargas-desplegable { display: none; padding: 1rem 0; }
        .descargas-desplegable.abierto { display: block; }
        @media (min-width: 992px) {
            .descargas-movil { display: none !important; }
        }
        @media (max-width: 991.98px) {
            .descargas-pc { display: none !important; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-4">
        <h2 class="mb-4">Descargas</h2>

        <?php if (!$tabla_existe): ?>
        <div class="alert alert-info">No hay archivos para descargar aún.</div>
        <?php else: ?>

        <!-- PC: columnas por tipo -->
        <div class="descargas-pc row g-4">
            <?php foreach ($tipos_descarga as $tipo => $etiqueta): ?>
            <div class="col-md-6 col-lg-3 descarga-col">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><?php echo htmlspecialchars($etiqueta); ?>
                        <?php if (!empty($descargas_por_tipo[$tipo])): 
                            $ult = $descargas_por_tipo[$tipo][0];
                            $fecha_ult = $ult['fecha_publicacion'] ? date('d/m/Y', strtotime($ult['fecha_publicacion'])) : ($ult['created_at'] ? date('d/m/Y', strtotime($ult['created_at'])) : '');
                            if ($fecha_ult): ?><span class="opacity-75 small fw-normal"> · <?php echo $fecha_ult; ?></span><?php endif;
                        endif; ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($descargas_por_tipo[$tipo])): ?>
                        <p class="text-muted mb-0">No hay archivos.</p>
                        <?php else: ?>
                        <?php foreach ($descargas_por_tipo[$tipo] as $d): ?>
                        <div class="descarga-item">
                            <a href="<?php echo htmlspecialchars($d['ruta_archivo']); ?>" target="_blank" rel="noopener" download>
                                <?php echo htmlspecialchars($d['titulo']); ?>
                            </a>
                            <div class="descarga-fecha"><?php echo $d['fecha_publicacion'] ? date('d/m/Y', strtotime($d['fecha_publicacion'])) : ''; ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Móvil: botones con desplegable -->
        <div class="descargas-movil">
            <?php foreach ($tipos_descarga as $tipo => $etiqueta): ?>
            <div class="mb-2">
                <button type="button" class="btn btn-tipo-movil btn-outline-primary" onclick="toggleDescargas('<?php echo htmlspecialchars($tipo); ?>')">
                    <?php echo htmlspecialchars($etiqueta); ?>
                    <?php if (!empty($descargas_por_tipo[$tipo])): 
                        $ult = $descargas_por_tipo[$tipo][0];
                        $fecha_ult = $ult['fecha_publicacion'] ? date('d/m/Y', strtotime($ult['fecha_publicacion'])) : ($ult['created_at'] ? date('d/m/Y', strtotime($ult['created_at'])) : '');
                        if ($fecha_ult): ?><span class="text-muted small fw-normal"> · <?php echo $fecha_ult; ?></span><?php endif;
                    endif; ?>
                    <span class="badge bg-secondary"><?php echo count($descargas_por_tipo[$tipo]); ?></span>
                </button>
                <div id="desplegable-<?php echo htmlspecialchars($tipo); ?>" class="descargas-desplegable border rounded p-3 bg-light">
                    <?php if (empty($descargas_por_tipo[$tipo])): ?>
                    <p class="text-muted mb-0">No hay archivos.</p>
                    <?php else: ?>
                    <?php foreach ($descargas_por_tipo[$tipo] as $d): ?>
                    <div class="descarga-item">
                        <a href="<?php echo htmlspecialchars($d['ruta_archivo']); ?>" target="_blank" rel="noopener" download>
                            <?php echo htmlspecialchars($d['titulo']); ?>
                        </a>
                        <div class="descarga-fecha"><?php echo $d['fecha_publicacion'] ? date('d/m/Y', strtotime($d['fecha_publicacion'])) : ''; ?></div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php endif; ?>
    </main>

    <script>
    function toggleDescargas(tipo) {
        var el = document.getElementById('desplegable-' + tipo);
        if (el.classList.contains('abierto')) {
            el.classList.remove('abierto');
        } else {
            document.querySelectorAll('.descargas-desplegable').forEach(function(d) { d.classList.remove('abierto'); });
            el.classList.add('abierto');
        }
    }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
