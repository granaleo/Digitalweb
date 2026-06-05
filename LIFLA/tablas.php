<?php
require_once __DIR__ . '/includes/lifla_config.php';
require_once __DIR__ . '/includes/lifla_torneo_filtros.php';

$f = lifla_parse_filtros_torneo('tablas.php');
extract($f);
/** @var callable $buildUrl */

$tabla = lifla_demo_tabla($torneoId, $zonaId, $catId, $equipos);

$pageTitle = $config['nombre'] . ' — Tablas — L.I.F.LA';
$navActive = 'torneos';
$liflaExtraCss = 'assets/lifla-tablas.css';
$liflaHasTabbar = true;
$filtroSinGeneral = false;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 lifla-tablas-main">
    <?php require __DIR__ . '/includes/partials/torneo_filtros.php'; ?>

    <header class="lifla-tablas-hero mt-3">
        <h1 class="lifla-tablas-hero__title"><?php echo lifla_esc($config['nombre']); ?> — Tablas</h1>
        <p class="lifla-tablas-hero__meta">
            <?php if ($esMasculino): ?>
                <strong>4 zonas</strong> · 12 equipos c/u · <strong>10 categorías</strong> + tabla general por zona
            <?php else: ?>
                <strong>Zona A</strong> · 15 equipos · <strong>11 categorías</strong> + tabla general acumulada
            <?php endif; ?>
        </p>
    </header>

    <div class="lifla-tabla-card mt-3">
        <div class="lifla-tabla-card__head">
            <h2 class="lifla-tabla-card__title">
                <?php echo lifla_esc($zonaActual['nombre']); ?> — <?php echo lifla_esc($catActual['nombre']); ?>
            </h2>
            <span class="lifla-tabla-card__badge"><?php echo (int) count($tabla); ?> equipos</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm lifla-tabla-mini mb-0">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Equipo</th>
                        <th scope="col">Pts</th>
                        <th scope="col">PJ</th>
                        <th scope="col">PG</th>
                        <th scope="col">PE</th>
                        <th scope="col">PP</th>
                        <th scope="col">Dto</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tabla as $row): ?>
                        <tr class="<?php echo $row['posicion'] <= 3 ? 'pos-' . $row['posicion'] : ''; ?>">
                            <td><?php echo (int) $row['posicion']; ?></td>
                            <td class="equipo-cell" title="<?php echo lifla_esc($row['equipo_nombre']); ?>">
                                <?php echo lifla_esc($row['equipo_nombre']); ?>
                            </td>
                            <td><?php echo (int) $row['puntos_net']; ?></td>
                            <td><?php echo (int) $row['partidos_jugados']; ?></td>
                            <td><?php echo (int) $row['partidos_ganados']; ?></td>
                            <td><?php echo (int) $row['partidos_empatados']; ?></td>
                            <td><?php echo (int) $row['partidos_perdidos']; ?></td>
                            <td><?php echo lifla_esc(lifla_format_dto((int) $row['dto'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="lifla-tabla-footnote">
            <?php if (!empty($catActual['general'])): ?>
                Tabla general<?php echo $esMasculino ? (' de ' . lifla_esc($zonaActual['nombre'])) : ''; ?>: suma de todas las categorías (demo).
            <?php else: ?>
                <?php echo lifla_esc($esMasculino ? $zonaActual['nombre'] . ' · ' : ''); ?>Categoría <?php echo lifla_esc($catActual['nombre']); ?> · datos de demostración.
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
