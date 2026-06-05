<?php
require_once __DIR__ . '/includes/lifla_config.php';
require_once __DIR__ . '/includes/lifla_torneo_filtros.php';

$f = lifla_parse_filtros_torneo('fixtures.php');
extract($f);
/** @var callable $buildUrl */

$partidos = lifla_demo_fixture($torneoId, $zonaId, $catId, $fecha, $equipos);

$pageTitle = 'Fixtures — L.I.F.LA';
$navActive = 'fixtures';
$liflaExtraCss = 'assets/lifla-tablas.css';
$liflaHasTabbar = true;
$filtroSinGeneral = true;
$mostrarFecha = true;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 lifla-tablas-main">
    <?php require __DIR__ . '/includes/partials/torneo_filtros.php'; ?>

    <header class="lifla-tablas-hero mt-3">
        <h1 class="lifla-tablas-hero__title">Fixture — <?php echo lifla_esc($config['nombre']); ?></h1>
        <p class="lifla-tablas-hero__meta">
            <?php echo lifla_esc($zonaActual['nombre']); ?> · <?php echo lifla_esc($catActual['nombre']); ?> · Fecha <?php echo (int) $fecha; ?>
        </p>
    </header>

    <div class="lifla-tabla-card mt-3">
        <div class="lifla-tabla-card__head">
            <h2 class="lifla-tabla-card__title">
                Fecha <?php echo (int) $fecha; ?>
                — <?php echo lifla_esc($zonaActual['nombre']); ?> — <?php echo lifla_esc($catActual['nombre']); ?>
            </h2>
            <span class="lifla-tabla-card__badge"><?php echo count($partidos); ?> partidos</span>
        </div>
        <div class="lifla-fixture-list">
            <?php if ($partidos === []): ?>
                <p class="small text-white-50 mb-0 px-1">Sin partidos cargados para esta combinación.</p>
            <?php else: ?>
                <?php foreach ($partidos as $p): ?>
                    <div class="lifla-fixture-row<?php echo !empty($p['libre']) ? ' lifla-fixture-row--libre' : ''; ?>">
                        <span class="lifla-fixture-row__club lifla-fixture-row__club--local"><?php echo lifla_esc($p['local']); ?></span>
                        <span class="lifla-fixture-row__vs">
                            <?php if (!empty($p['libre'])): ?>
                                <strong>LIBRE</strong>
                            <?php else: ?>
                                <strong>VS</strong>
                                <span class="lifla-fixture-meta"><?php echo lifla_esc($p['hora']); ?> · <?php echo lifla_esc($p['cancha']); ?></span>
                            <?php endif; ?>
                        </span>
                        <span class="lifla-fixture-row__club lifla-fixture-row__club--visit"><?php echo lifla_esc($p['visitante']); ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="lifla-tabla-footnote">
            <?php if ($esMasculino): ?>
                Masculino: elegí zona, categoría y fecha. Los cruces son datos de demostración.
            <?php else: ?>
                Femenino: elegí zona, categoría y fecha. Datos de demostración.
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
