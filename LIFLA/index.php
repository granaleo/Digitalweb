<?php
require_once __DIR__ . '/includes/lifla_config.php';

$pageTitle = 'Inicio — L.I.F.LA';
$navActive = '';
$liflaHasTabbar = true;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 fadijuego-home-wide">
<section class="fadijuego-home-hero fadijuego-home-hero--prode mb-4" aria-labelledby="lifla-hero-title">
    <div class="fadijuego-home-hero__shade" aria-hidden="true"></div>
    <div class="fadijuego-home-hero__inner">
        <div class="fadijuego-home-hero__layout">
            <div class="fadijuego-home-hero__text">
                <h1 id="lifla-hero-title" class="fadijuego-home-hero__title"><span class="fadijuego-home-hero__title-accent">L.I.F.LA</span></h1>
                <p class="fadijuego-home-hero__subtitle">Liga independiente Futsal de Lanús</p>
                <p class="fadijuego-home-hero__countdown-caption fadijuego-home-hero__countdown-caption--muted">
                    Torneos masculino y femenino · 
                </p>
            </div>
        </div>
    </div>
</section>

<div class="row g-2 g-md-3 mb-4">
    <div class="col-6 col-md-4">
        <a href="torneos.php" class="text-decoration-none d-block h-100">
            <div class="fadijuego-dash-card h-100"><div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent">🏆</span>
                <span class="fadijuego-dash-card__head"><span class="fadijuego-dash-card__title">Torneos</span><span class="fadijuego-dash-card__subtitle">Tablas por zona y cat.</span></span>
            </div></div>
        </a>
    </div>
    <div class="col-6 col-md-4">
        <a href="fixtures.php" class="text-decoration-none d-block h-100">
            <div class="fadijuego-dash-card h-100"><div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent">📅</span>
                <span class="fadijuego-dash-card__head"><span class="fadijuego-dash-card__title">Fixtures</span><span class="fadijuego-dash-card__subtitle">Programación de fechas</span></span>
            </div></div>
        </a>
    </div>
    <div class="col-6 col-md-4">
        <a href="clubes.php" class="text-decoration-none d-block h-100">
            <div class="fadijuego-dash-card h-100"><div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent">⚽</span>
                <span class="fadijuego-dash-card__head"><span class="fadijuego-dash-card__title">Clubes</span><span class="fadijuego-dash-card__subtitle">Listado de equipos</span></span>
            </div></div>
        </a>
    </div>
    <div class="col-6 col-md-4">
        <a href="estadisticas.php" class="text-decoration-none d-block h-100">
            <div class="fadijuego-dash-card h-100"><div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent">📈</span>
                <span class="fadijuego-dash-card__head"><span class="fadijuego-dash-card__title">Estadísticas</span><span class="fadijuego-dash-card__subtitle">Resumen de la liga</span></span>
            </div></div>
        </a>
    </div>
    <div class="col-6 col-md-4">
        <a href="noticias.php" class="text-decoration-none d-block h-100">
            <div class="fadijuego-dash-card h-100"><div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent">📰</span>
                <span class="fadijuego-dash-card__head"><span class="fadijuego-dash-card__title">Noticias</span><span class="fadijuego-dash-card__subtitle">Novedades de la liga</span></span>
            </div></div>
        </a>
    </div>
    <div class="col-6 col-md-4">
        <a href="sistema.php" class="text-decoration-none d-block h-100">
            <div class="fadijuego-dash-card h-100"><div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent">⚙</span>
                <span class="fadijuego-dash-card__head"><span class="fadijuego-dash-card__title">Sistema</span><span class="fadijuego-dash-card__subtitle">Ingreso y administración</span></span>
            </div></div>
        </a>
    </div>
</div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
