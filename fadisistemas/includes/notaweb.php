<?php
/**
 * Página pública de una nota o detalle de bloque (publicidad_bloques).
 * URL: notaweb.php?id=ID
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/fadi_publicidad_bloques.php';

$db = Database::getInstance();
fadi_publicidad_bloques_ensure_schema($db);

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$row = null;
if ($id > 0) {
    $r = $db->query("SELECT * FROM publicidad_bloques WHERE id = $id LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $row = $r->fetch_assoc();
    }
}

$titulo_pag = 'Nota';
if ($row && trim((string) ($row['titulo'] ?? '')) !== '') {
    $titulo_pag = (string) $row['titulo'];
}
$es_publi = $row && (($row['tipo'] ?? '') === 'publi');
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
        /* Escritorio: casi todo el ancho útil; móvil: sigue cómodo con padding del fluid */
        .notaweb-cuerpo {
            width: 100%;
            max-width: min(96vw, 1680px);
            margin-left: auto;
            margin-right: auto;
        }
        @media (min-width: 992px) {
            .notaweb-cuerpo {
                max-width: min(calc(100vw - 2.5rem), 1680px);
            }
        }
        .notaweb-hero {
            max-width: min(96vw, 1400px);
            margin: 0 auto 1.25rem;
            border-radius: 0.375rem;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            background: #f1f3f5;
            text-align: center;
            padding: 0.75rem 1rem;
        }
        .notaweb-hero img {
            display: block;
            margin-left: auto;
            margin-right: auto;
            max-width: 100%;
            width: auto;
            height: auto;
            max-height: min(78vh, 640px);
            object-fit: contain;
        }
        .notaweb-hero--logo { background: #fff; max-width: min(520px, 100%); }
        .notaweb-hero--logo img { max-height: min(45vh, 300px); padding: 0.35rem; }
        .notaweb-nota-raw { white-space: pre-wrap; word-break: break-word; }
        /* Fotos adicionales: chicas a la izquierda, texto a la derecha */
        .notaweb-cuerpo-bloque {
            display: flex;
            flex-direction: row;
            align-items: flex-start;
            gap: 0.85rem 1rem;
            margin-bottom: 1.35rem;
        }
        .notaweb-cuerpo-bloque:last-child { margin-bottom: 0; }
        .notaweb-cuerpo-thumb {
            flex: 0 0 auto;
            width: 108px;
            max-width: 30%;
            margin: 0;
        }
        .notaweb-cuerpo-thumb img {
            width: 100%;
            height: auto;
            display: block;
            border-radius: 0.35rem;
            box-shadow: 0 1px 6px rgba(0,0,0,0.12);
            object-fit: cover;
        }
        .notaweb-cuerpo-texto {
            flex: 1;
            min-width: 0;
            text-align: left;
        }
        @media (min-width: 576px) {
            .notaweb-cuerpo-thumb { width: 132px; max-width: 26%; }
        }
        @media (min-width: 992px) {
            .notaweb-cuerpo-thumb { width: 156px; max-width: 20%; }
        }
        .notaweb-link { display: inline-flex; align-items: center; gap: 0.5rem; text-decoration: none; color: inherit; }
        .notaweb-link:hover { opacity: 0.85; }
    </style>
</head>
<body class="bg-light">
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container-fluid px-3 px-lg-4 py-4 notaweb-cuerpo">
        <?php if ($row && empty($row['activo'])): ?>
            <div class="alert alert-warning border-0 mb-3 py-2 small shadow-sm">Esta ficha no está visible en la portada; sólo se muestra por enlace directo (archivo).</div>
        <?php endif; ?>
        <?php if (!$row): ?>
            <div class="alert alert-warning">Contenido no disponible.</div>
            <div class="d-flex flex-wrap gap-2">
                <a href="index.php" class="btn btn-outline-primary btn-sm">← Inicio</a>
                <a href="notascompleta.php" class="btn btn-outline-secondary btn-sm">Ver todas las notas</a>
            </div>
        <?php elseif ($es_publi): ?>
            <?php
            $img = trim((string) ($row['imagen_ruta'] ?? ''));
            ?>
            <div class="row justify-content-center">
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-body text-center p-4 p-md-5">
                            <?php if ($img !== '' && is_file(__DIR__ . '/' . $img)): ?>
                                <div class="notaweb-hero notaweb-hero--logo mx-auto mb-4">
                                    <img src="<?php echo htmlspecialchars($img); ?>" alt="<?php echo htmlspecialchars(trim((string) ($row['titulo'] ?? '')) ?: 'Logo'); ?>">
                                </div>
                            <?php endif; ?>
                            <?php if (trim((string) ($row['titulo'] ?? '')) !== ''): ?>
                                <h1 class="h3 mb-2"><?php echo nl2br(htmlspecialchars((string) $row['titulo'], ENT_QUOTES, 'UTF-8')); ?></h1>
                            <?php endif; ?>
                            <?php if (trim((string) ($row['subtitulo'] ?? '')) !== ''): ?>
                                <p class="text-muted mb-3"><?php echo nl2br(htmlspecialchars((string) $row['subtitulo'], ENT_QUOTES, 'UTF-8')); ?></p>
                            <?php endif; ?>
                            <?php if (trim((string) ($row['descripcion'] ?? '')) !== ''): ?>
                                <div class="mb-4 text-start"><?php echo nl2br(htmlspecialchars((string) $row['descripcion'], ENT_QUOTES, 'UTF-8')); ?></div>
                            <?php endif; ?>

                            <?php
                            $links = [
                                'instagram' => ['url' => trim((string) ($row['link_instagram'] ?? '')), 'label' => 'Instagram', 'icon' => '📷'],
                                'facebook'   => ['url' => trim((string) ($row['link_facebook'] ?? '')),   'label' => 'Facebook', 'icon' => '👍'],
                                'tiktok'     => ['url' => trim((string) ($row['link_tiktok'] ?? '')),     'label' => 'TikTok', 'icon' => '🎵'],
                                'web'        => ['url' => trim((string) ($row['link_web'] ?? '')),        'label' => 'Sitio web', 'icon' => '🌐'],
                            ];
                            $tiene_links = false;
                            foreach ($links as $l) {
                                if ($l['url'] !== '') {
                                    $tiene_links = true;
                                }
                            }
                            ?>
                            <?php if ($tiene_links): ?>
                                <div class="d-flex flex-wrap justify-content-center gap-3 mb-4">
                                    <?php foreach ($links as $l): ?>
                                        <?php if ($l['url'] !== ''): ?>
                                            <a href="<?php echo htmlspecialchars($l['url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary notaweb-link">
                                                <span><?php echo $l['icon']; ?></span>
                                                <span><?php echo htmlspecialchars($l['label']); ?></span>
                                            </a>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (trim((string) ($row['pie_pagina'] ?? '')) !== ''): ?>
                                <footer class="border-top pt-3 text-muted small text-start"><?php echo nl2br(htmlspecialchars((string) $row['pie_pagina'], ENT_QUOTES, 'UTF-8')); ?></footer>
                            <?php endif; ?>

                            <?php if (trim((string) ($row['link_externo'] ?? '')) !== ''): ?>
                                <div class="mt-4">
                                    <a href="<?php echo htmlspecialchars((string) $row['link_externo'], ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary" target="_blank" rel="noopener noreferrer">Visitar enlace</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <p class="text-center mt-3 mb-0">
                        <a href="index.php" class="btn btn-outline-secondary btn-sm">← Inicio</a>
                    </p>
                </div>
            </div>
        <?php else: ?>
            <?php
            $img = trim((string) ($row['imagen_ruta'] ?? ''));
            if ($img !== '' && is_file(__DIR__ . '/' . $img)):
            ?>
                <div class="notaweb-hero">
                    <img src="<?php echo htmlspecialchars($img); ?>" alt="">
                </div>
            <?php endif; ?>

            <?php if (trim((string) ($row['titulo'] ?? '')) !== ''): ?>
                <h1 class="h3 mb-2"><?php echo nl2br(htmlspecialchars((string) $row['titulo'], ENT_QUOTES, 'UTF-8')); ?></h1>
            <?php endif; ?>
            <?php if (trim((string) ($row['subtitulo'] ?? '')) !== ''): ?>
                <p class="text-muted lead fs-6 mb-3"><?php echo nl2br(htmlspecialchars((string) $row['subtitulo'], ENT_QUOTES, 'UTF-8')); ?></p>
            <?php endif; ?>
            <?php if (trim((string) ($row['descripcion'] ?? '')) !== ''): ?>
                <div class="mb-3"><?php echo nl2br(htmlspecialchars((string) $row['descripcion'], ENT_QUOTES, 'UTF-8')); ?></div>
            <?php endif; ?>
            <?php
            $imgs_cuerpo = [];
            for ($ni = 1; $ni <= 3; $ni++) {
                $kp = 'nota_cuerpo_imagen_' . $ni;
                $pp = trim((string) ($row[$kp] ?? ''));
                if ($pp !== '' && is_file(__DIR__ . '/' . $pp)) {
                    $imgs_cuerpo[] = $pp;
                }
            }
            $n_imgs_cuerpo = count($imgs_cuerpo);
            $texto_nota_raw = trim((string) ($row['texto_nota'] ?? ''));
            ?>
            <?php if ($texto_nota_raw !== '' || $n_imgs_cuerpo > 0): ?>
                <div class="notaweb-nota-seccion mb-4">
                    <?php if ($n_imgs_cuerpo === 0): ?>
                        <div class="notaweb-nota-raw"><?php echo nl2br(htmlspecialchars($texto_nota_raw, ENT_QUOTES, 'UTF-8')); ?></div>
                    <?php elseif ($n_imgs_cuerpo === 1): ?>
                        <div class="notaweb-cuerpo-bloque">
                            <figure class="notaweb-cuerpo-thumb">
                                <img src="<?php echo htmlspecialchars($imgs_cuerpo[0], ENT_QUOTES, 'UTF-8'); ?>" alt="" loading="lazy">
                            </figure>
                            <?php if ($texto_nota_raw !== ''): ?>
                                <div class="notaweb-cuerpo-texto notaweb-nota-raw"><?php echo nl2br(htmlspecialchars($texto_nota_raw, ENT_QUOTES, 'UTF-8')); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <?php
                        $segmentos = fadi_publicidad_nota_texto_en_partes($texto_nota_raw, $n_imgs_cuerpo);
                        for ($si = 0; $si < $n_imgs_cuerpo; $si++):
                            $seg = (string) ($segmentos[$si] ?? '');
                        ?>
                            <div class="notaweb-cuerpo-bloque">
                                <figure class="notaweb-cuerpo-thumb">
                                    <img src="<?php echo htmlspecialchars($imgs_cuerpo[$si], ENT_QUOTES, 'UTF-8'); ?>" alt="" loading="lazy">
                                </figure>
                                <?php if ($seg !== ''): ?>
                                    <div class="notaweb-cuerpo-texto notaweb-nota-raw"><?php echo nl2br(htmlspecialchars($seg, ENT_QUOTES, 'UTF-8')); ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endfor; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (trim((string) ($row['pie_pagina'] ?? '')) !== ''): ?>
                <footer class="border-top pt-3 text-muted small"><?php echo nl2br(htmlspecialchars((string) $row['pie_pagina'], ENT_QUOTES, 'UTF-8')); ?></footer>
            <?php endif; ?>
            <div class="d-flex flex-wrap justify-content-center gap-2 mt-4 mb-0">
                <a href="index.php" class="btn btn-outline-secondary btn-sm">← Inicio</a>
                <a href="notascompleta.php" class="btn btn-outline-primary btn-sm">Ver todas las notas</a>
            </div>
        <?php endif; ?>
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
