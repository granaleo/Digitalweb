<?php

declare(strict_types=1);

/**
 * Bloque reutilizable: switch torneo, zona, categoría y (opcional) fecha.
 *
 * @var callable $buildUrl
 * @var bool $esMasculino
 * @var bool $mostrarFecha
 * @var int $fecha
 * @var int $maxFecha
 */
$mostrarFecha = !empty($mostrarFecha);
$catsFiltro = !empty($filtroSinGeneral)
    ? lifla_categorias_fixture($categorias)
    : $categorias;
if (!empty($filtroSinGeneral) && ($catId === 'general' || !in_array($catId, array_column($catsFiltro, 'id'), true))) {
    $catId = (string) ($catsFiltro[0]['id'] ?? '6ta');
    foreach ($categorias as $c) {
        if ($c['id'] === $catId) {
            $catActual = $c;
            break;
        }
    }
}
?>
<div class="lifla-torneo-switch" role="tablist" aria-label="Elegir torneo">
    <a class="lifla-torneo-switch__btn<?php echo $torneoId === 'masculino' ? ' lifla-torneo-switch__btn--active' : ''; ?>"
       href="<?php echo lifla_esc($buildUrl('masculino', 'a', !empty($filtroSinGeneral) ? '6ta' : 'general', $mostrarFecha ? 8 : null)); ?>">
        <span aria-hidden="true">♂</span> Masculino
    </a>
    <a class="lifla-torneo-switch__btn<?php echo $torneoId === 'femenino' ? ' lifla-torneo-switch__btn--active' : ''; ?>"
       href="<?php echo lifla_esc($buildUrl('femenino', 'a', !empty($filtroSinGeneral) ? 'primera' : 'general', $mostrarFecha ? 8 : null)); ?>">
        <span aria-hidden="true">♀</span> Femenino
    </a>
</div>

<div class="lifla-filter-block">
    <span class="lifla-filter-label">Zona</span>
    <div class="lifla-zona-tabs<?php echo count($zonas) === 1 ? ' lifla-zona-tabs--solo' : ''; ?>" role="tablist" aria-label="Zonas">
        <?php foreach ($zonas as $z): ?>
            <a class="lifla-zona-tabs__btn<?php echo $z['id'] === $zonaId ? ' lifla-zona-tabs__btn--active' : ''; ?>"
               href="<?php echo lifla_esc($buildUrl(null, (string) $z['id'], null, null)); ?>"
               role="tab"
               aria-selected="<?php echo $z['id'] === $zonaId ? 'true' : 'false'; ?>">
                <?php echo lifla_esc($z['nombre']); ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php /* categoría — zona arriba para masculino y femenino */ ?>
<div class="lifla-filter-block">
    <span class="lifla-filter-label">Categoría</span>
    <div class="lifla-cat-scroll" role="tablist" aria-label="Categorías">
        <?php foreach ($catsFiltro as $c):
                $isGeneral = !empty($c['general']);
                ?>
            <a class="lifla-cat-chip<?php echo $c['id'] === $catId ? ' lifla-cat-chip--active' : ''; ?><?php echo $isGeneral ? ' lifla-cat-chip--general' : ''; ?>"
               href="<?php echo lifla_esc($buildUrl(null, null, (string) $c['id'], null)); ?>"
               role="tab"
               aria-selected="<?php echo $c['id'] === $catId ? 'true' : 'false'; ?>">
                <?php echo lifla_esc($c['nombre']); ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($mostrarFecha): ?>
<div class="lifla-filter-block">
    <span class="lifla-filter-label">Fecha</span>
    <div class="lifla-fecha-nav">
        <?php if ($fecha > 1): ?>
            <a class="lifla-fecha-nav__btn" href="<?php echo lifla_esc($buildUrl(null, null, null, $fecha - 1)); ?>" aria-label="Fecha anterior">‹</a>
        <?php else: ?>
            <span class="lifla-fecha-nav__btn lifla-fecha-nav__btn--disabled" aria-hidden="true">‹</span>
        <?php endif; ?>
        <span class="lifla-fecha-nav__actual">Fecha <?php echo (int) $fecha; ?></span>
        <?php if ($fecha < $maxFecha): ?>
            <a class="lifla-fecha-nav__btn" href="<?php echo lifla_esc($buildUrl(null, null, null, $fecha + 1)); ?>" aria-label="Fecha siguiente">›</a>
        <?php else: ?>
            <span class="lifla-fecha-nav__btn lifla-fecha-nav__btn--disabled" aria-hidden="true">›</span>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
