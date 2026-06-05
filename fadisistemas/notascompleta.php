<?php
/**
 * Archivo público de todas las notas (tipo nota), orden cronológico inverso.
 * Incluye notas inactivas en el listado; el detalle está en notaweb.php?id=…
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/fadi_publicidad_bloques.php';

$db = Database::getInstance();
fadi_publicidad_bloques_ensure_schema($db);

$notas = [];
$r = $db->query("SELECT * FROM publicidad_bloques WHERE tipo = 'nota' ORDER BY updated_at DESC, id DESC");
if ($r) {
    while ($row = $r->fetch_assoc()) {
        $notas[] = $row;
    }
}

$titulo_pag = 'Todas las notas';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title><?php echo htmlspecialchars($titulo_pag); ?> — <?php echo htmlspecialchars(SITE_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .notas-archivo-hero {
            background: linear-gradient(135deg, #1e3a5f 0%, #2c5282 55%, #3d6ea8 100%);
            color: #fff;
            border-radius: 0.5rem;
            padding: 1rem 1.15rem;
            margin-bottom: 1.25rem;
            box-shadow: 0 4px 14px rgba(30, 58, 95, 0.2);
        }
        .notas-archivo-hero h1 {
            font-weight: 700;
            font-size: 1.15rem;
            letter-spacing: -0.02em;
            margin-bottom: 0.35rem;
        }
        .notas-archivo-hero p { font-size: 0.8rem; line-height: 1.4; opacity: 0.92; }
        .nota-card-mini {
            border: 1px solid rgba(0,0,0,0.06);
            border-radius: 0.5rem;
            overflow: hidden;
            height: 100%;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
            transition: box-shadow 0.2s ease, border-color 0.2s ease, transform 0.15s ease;
            border-left: 3px solid #1e3a5f;
        }
        .nota-card-mini:hover {
            box-shadow: 0 6px 20px rgba(0,0,0,0.08);
            border-color: rgba(13, 110, 253, 0.2);
            transform: translateY(-2px);
        }
        .nota-card-mini.nota-card-mini--alt { border-left-color: #0d6efd; }
        .nota-card-mini.nota-card-mini--ter { border-left-color: #198754; }
        .nota-card-mini .nota-thumb {
            height: 92px;
            background: #f1f3f5;
            overflow: hidden;
        }
        .nota-card-mini .nota-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
        }
        .nota-card-mini .card-body-mini { padding: 0.65rem 0.75rem 0.7rem; }
        .nota-card-mini .card-title-mini {
            font-weight: 650;
            font-size: 0.8125rem;
            line-height: 1.3;
            color: #1e293b;
            margin: 0 0 0.35rem;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .nota-card-mini .card-sub-mini {
            font-size: 0.7rem;
            color: #64748b;
            line-height: 1.35;
            margin: 0 0 0.35rem;
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .nota-card-mini .card-preview-mini {
            font-size: 0.68rem;
            color: #94a3b8;
            line-height: 1.4;
            margin: 0;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .nota-fecha-mini {
            font-size: 0.62rem;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            font-weight: 600;
        }
        .nota-link-mini {
            text-decoration: none !important;
            color: inherit;
            display: block;
            height: 100%;
        }
        .nota-link-mini:hover .card-title-mini { color: #0d6efd; }
        .nota-link-mini .nota-ver {
            font-size: 0.65rem;
            font-weight: 600;
            color: #0d6efd;
            margin-top: 0.45rem;
        }
        .badge-archivo-mini {
            font-size: 0.55rem;
            font-weight: 650;
            padding: 0.2em 0.45em;
            vertical-align: middle;
        }
        .nota-thumb--empty {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            color: #adb5bd;
        }
    </style>
</head>
<body class="bg-light">
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-3 pb-5" style="max-width: 1140px;">
        <header class="notas-archivo-hero">
            <h1 class="mb-0"><?php echo htmlspecialchars($titulo_pag); ?></h1>
            <p class="mb-0 mt-1 col-lg-9">Historial de notas (recientes primero). Incluye las que ya no están en la portada.</p>
        </header>

        <?php if (empty($notas)): ?>
            <div class="alert alert-secondary py-2 small shadow-sm">Todavía no hay notas cargadas. Cuando crees bloques tipo <strong>Nota</strong> en administración, aparecerán aquí.</div>
            <p class="mb-0"><a href="index.php" class="btn btn-outline-primary btn-sm">Volver al inicio</a></p>
        <?php else: ?>
            <div class="row g-2 g-md-3">
                <?php
                $idx = 0;
                foreach ($notas as $n):
                    $idx++;
                    $variantes = ['', 'nota-card-mini--alt', 'nota-card-mini--ter'];
                    $vc = $variantes[$idx % 3];
                    $imgN = trim((string) ($n['imagen_ruta'] ?? ''));
                    $tieneImgN = $imgN !== '' && is_file(__DIR__ . '/' . $imgN);
                    $fuN = !empty($n['updated_at']) ? strtotime((string) $n['updated_at']) : null;
                    ?>
                    <div class="col-6 col-md-4 col-xl-3">
                        <article class="card nota-card-mini <?php echo $vc; ?>">
                            <a class="nota-link-mini" href="notaweb.php?id=<?php echo (int) $n['id']; ?>">
                                <?php if ($tieneImgN): ?>
                                    <div class="nota-thumb">
                                        <img src="<?php echo htmlspecialchars($imgN); ?>" alt="" loading="lazy" decoding="async">
                                    </div>
                                <?php else: ?>
                                    <div class="nota-thumb nota-thumb--empty">Sin imagen</div>
                                <?php endif; ?>
                                <div class="card-body-mini">
                                    <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                                        <?php if ($fuN): ?>
                                            <span class="nota-fecha-mini"><?php echo date('d/m/Y', $fuN); ?></span>
                                        <?php endif; ?>
                                        <?php if (empty($n['activo'])): ?>
                                            <span class="badge bg-warning text-dark badge-archivo-mini">Archivo</span>
                                        <?php endif; ?>
                                    </div>
                                    <h2 class="card-title-mini"><?php echo htmlspecialchars((string) ($n['titulo'] ?? 'Sin título'), ENT_QUOTES, 'UTF-8'); ?></h2>
                                    <?php if (trim((string) ($n['subtitulo'] ?? '')) !== ''): ?>
                                        <p class="card-sub-mini"><?php echo htmlspecialchars((string) $n['subtitulo'], ENT_QUOTES, 'UTF-8'); ?></p>
                                    <?php endif; ?>
                                    <?php
                                    $prev = trim((string) ($n['descripcion'] ?? ''));
                                    if ($prev !== ''):
                                        if (function_exists('mb_substr')) {
                                            $prevCorto = mb_strlen($prev) > 100 ? mb_substr($prev, 0, 100) . '…' : $prev;
                                        } else {
                                            $prevCorto = strlen($prev) > 100 ? substr($prev, 0, 100) . '…' : $prev;
                                        }
                                        ?>
                                        <p class="card-preview-mini"><?php echo htmlspecialchars($prevCorto, ENT_QUOTES, 'UTF-8'); ?></p>
                                    <?php endif; ?>
                                    <div class="nota-ver">Ver nota →</div>
                                </div>
                            </a>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>

            <p class="mt-4 mb-0 text-center">
                <a href="index.php" class="btn btn-outline-secondary btn-sm">← Inicio</a>
            </p>
        <?php endif; ?>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
