<?php
require_once __DIR__ . '/includes/lifla_config.php';

$pageTitle = 'Noticias — L.I.F.LA';
$navActive = '';
$liflaExtraCss = 'assets/lifla-tablas.css';
$liflaHasTabbar = true;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 lifla-tablas-main">
    <header class="lifla-tablas-hero">
        <h1 class="lifla-tablas-hero__title">Noticias</h1>
        <p class="lifla-tablas-hero__meta">Novedades de la liga · Temporada 2026</p>
    </header>

    <div class="fadijuego-dash-card mt-3">
        <div class="fadijuego-dash-card__body py-3 px-3">
            <p class="small text-white-50 mb-0">Próximamente: noticias, comunicados y novedades de L.I.F.LA.</p>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
