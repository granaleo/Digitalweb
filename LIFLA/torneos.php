<?php
require_once __DIR__ . '/includes/lifla_config.php';

$pageTitle = 'Torneos — L.I.F.LA';
$navActive = 'torneos';
$liflaExtraCss = 'assets/lifla-tablas.css';
$liflaHasTabbar = true;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 lifla-tablas-main">
    <header class="lifla-tablas-hero">
        <h1 class="lifla-tablas-hero__title">Torneos L.I.F.LA</h1>
        <p class="lifla-tablas-hero__meta">Temporada 2026 · masculino y femenino</p>
    </header>

    <div class="row g-3 mt-2">
        <div class="col-12 col-md-6">
            <a href="tablas.php?torneo=masculino&amp;zona=a&amp;cat=general" class="text-decoration-none d-block h-100">
                <div class="fadijuego-dash-card h-100 lifla-torneo-entry">
                    <div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner">
                        <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent" aria-hidden="true">♂</span>
                        <span class="fadijuego-dash-card__head">
                            <span class="fadijuego-dash-card__title">Torneo masculino</span>
                            <span class="fadijuego-dash-card__subtitle">4 zonas · 12 equipos · 10 cat. + general/zona</span>
                        </span>
                        <span class="lifla-torneo-entry__cta">Tablas →</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6">
            <a href="tablas.php?torneo=femenino&amp;zona=a&amp;cat=general" class="text-decoration-none d-block h-100">
                <div class="fadijuego-dash-card h-100 lifla-torneo-entry">
                    <div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner">
                        <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent" aria-hidden="true">♀</span>
                        <span class="fadijuego-dash-card__head">
                            <span class="fadijuego-dash-card__title">Torneo femenino</span>
                            <span class="fadijuego-dash-card__subtitle">Zona A · 15 equipos · 11 cat. + general</span>
                        </span>
                        <span class="lifla-torneo-entry__cta">Tablas →</span>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-12 col-md-6">
            <a href="fixtures.php?torneo=masculino&amp;zona=a&amp;cat=6ta&amp;fecha=8" class="text-decoration-none d-block">
                <div class="fadijuego-dash-card">
                    <div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                        <span class="fadijuego-dash-card__badge" aria-hidden="true">📅</span>
                        <span class="fadijuego-dash-card__head">
                            <span class="fadijuego-dash-card__title">Fixture masculino</span>
                            <span class="fadijuego-dash-card__subtitle">Por zona, categoría y fecha</span>
                        </span>
                        <span class="lifla-torneo-entry__cta">Ver →</span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-12 col-md-6">
            <a href="fixtures.php?torneo=femenino&amp;zona=a&amp;cat=primera&amp;fecha=8" class="text-decoration-none d-block">
                <div class="fadijuego-dash-card">
                    <div class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav lifla-torneo-entry__inner py-3">
                        <span class="fadijuego-dash-card__badge" aria-hidden="true">📅</span>
                        <span class="fadijuego-dash-card__head">
                            <span class="fadijuego-dash-card__title">Fixture femenino</span>
                            <span class="fadijuego-dash-card__subtitle">Por categoría y fecha</span>
                        </span>
                        <span class="lifla-torneo-entry__cta">Ver →</span>
                    </div>
                </div>
            </a>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
