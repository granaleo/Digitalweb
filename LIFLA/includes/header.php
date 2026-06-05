<?php
/** @var string $pageTitle */
/** @var string $navActive torneos|clubes|fixtures|estadisticas|sistema */
if (!isset($navActive)) {
    $navActive = '';
}
$logoUrl = lifla_logo_url();

$liflaMenu = [
    'torneos' => ['label' => 'Torneos', 'href' => 'torneos.php'],
    'clubes' => ['label' => 'Clubes', 'href' => 'clubes.php'],
    'fixtures' => ['label' => 'Fixtures', 'href' => 'fixtures.php'],
    'estadisticas' => ['label' => 'Estadísticas', 'href' => 'estadisticas.php'],
    'sistema' => ['label' => 'Sistema', 'href' => 'sistema.php'],
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo lifla_esc($pageTitle); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/estilo.css">
    <link rel="stylesheet" href="assets/lifla-theme.css">
    <?php if (!empty($liflaExtraCss)): ?>
        <link rel="stylesheet" href="<?php echo lifla_esc($liflaExtraCss); ?>">
    <?php endif; ?>
</head>
<body class="bg-light prode-skin<?php echo !empty($liflaHasTabbar) ? ' fadijuego-has-tabbar' : ''; ?>">
<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4">
    <div class="container">
        <div class="d-flex align-items-center gap-1 gap-sm-2 flex-shrink-1 min-width-0 me-2 py-1">
            <a class="navbar-brand fw-semibold d-flex align-items-center gap-2 mb-0 py-0" href="index.php">
                <img src="<?php echo lifla_esc($logoUrl); ?>" alt="L.I.F.LA" class="fadijuego-navbar-logo" loading="eager" decoding="async">
                <span class="d-flex flex-column lifla-navbar-brand-text">
                    <span class="lifla-navbar-title"><?php echo lifla_esc(LIFLA_SITE_NAME); ?></span>
                    <span class="lifla-navbar-tagline">Liga Independiente Futsal de Lanús</span>
                </span>
            </a>
        </div>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain" aria-label="Abrir menú">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMain">
            <ul class="navbar-nav ms-auto gap-lg-1">
                <?php foreach ($liflaMenu as $key => $item): ?>
                <li class="nav-item">
                    <a class="nav-link<?php echo $navActive === $key ? ' active fw-semibold' : ''; ?>" href="<?php echo lifla_esc($item['href']); ?>">
                        <?php echo lifla_esc($item['label']); ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</nav>
