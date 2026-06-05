<?php
require_once __DIR__ . '/includes/lifla_config.php';

$pageTitle = 'Estadísticas — L.I.F.LA';
$navActive = 'estadisticas';
$liflaExtraCss = 'assets/lifla-tablas.css';
$liflaHasTabbar = true;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 lifla-tablas-main">
    <header class="lifla-tablas-hero">
        <h1 class="lifla-tablas-hero__title">Estadísticas</h1>
        <p class="lifla-tablas-hero__meta">Resumen demo de la liga · Temporada 2026</p>
    </header>

    <div class="lifla-stat-grid mt-3">
        <div class="lifla-stat-card"><div class="lifla-stat-card__num">63</div><div class="lifla-stat-card__lbl">Clubes totales</div></div>
        <div class="lifla-stat-card"><div class="lifla-stat-card__num">48</div><div class="lifla-stat-card__lbl">Masculino</div></div>
        <div class="lifla-stat-card"><div class="lifla-stat-card__num">15</div><div class="lifla-stat-card__lbl">Femenino</div></div>
        <div class="lifla-stat-card"><div class="lifla-stat-card__num">21</div><div class="lifla-stat-card__lbl">Categorías</div></div>
        <div class="lifla-stat-card"><div class="lifla-stat-card__num">14</div><div class="lifla-stat-card__lbl">Fechas</div></div>
        <div class="lifla-stat-card"><div class="lifla-stat-card__num">5</div><div class="lifla-stat-card__lbl">Zonas</div></div>
    </div>

    <div class="fadijuego-dash-card mt-3">
        <div class="fadijuego-dash-card__body py-3 px-3">
            <p class="small text-white-50 mb-0">Próximamente: goleadores, fair play, valla invicta y estadísticas por categoría con datos reales.</p>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
