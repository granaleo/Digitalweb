<footer class="border-top py-3 mt-auto bg-white text-center text-muted small fadijuego-site-footer<?php echo !empty($liflaHasTabbar) ? ' fadijuego-site-footer--with-tabbar' : ''; ?>">
    <div class="container">
        <div>Liga independiente Futsal de Lanús</div>
        <div class="mt-1">L.I.F.LA <?php echo date('Y'); ?> — Demo</div>
    </div>
</footer>
<?php if (!empty($liflaHasTabbar)):
    $liflaTabbar = [
        'torneos' => ['ico' => '🏆', 'label' => 'Torneos', 'href' => 'torneos.php'],
        'clubes' => ['ico' => '⚽', 'label' => 'Clubes', 'href' => 'clubes.php'],
        'fixtures' => ['ico' => '📅', 'label' => 'Fixtures', 'href' => 'fixtures.php'],
        'estadisticas' => ['ico' => '📈', 'label' => 'Estad.', 'href' => 'estadisticas.php'],
        'sistema' => ['ico' => '⚙', 'label' => 'Sistema', 'href' => 'sistema.php'],
    ];
?>
<nav class="fadijuego-tabbar lifla-tabbar-5" role="navigation" aria-label="Menú principal">
    <?php foreach ($liflaTabbar as $key => $item): ?>
    <a class="fadijuego-tabbar__item<?php echo ($navActive ?? '') === $key ? ' fadijuego-tabbar__item--active' : ''; ?>" href="<?php echo lifla_esc($item['href']); ?>">
        <span class="fadijuego-tabbar__ico" aria-hidden="true"><?php echo $item['ico']; ?></span>
        <span class="fadijuego-tabbar__label"><?php echo lifla_esc($item['label']); ?></span>
    </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
