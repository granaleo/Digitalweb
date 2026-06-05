<?php
require_once __DIR__ . '/includes/lifla_config.php';

$clubes = lifla_demo_clubes();
$torneoFiltro = isset($_GET['torneo']) ? (string) $_GET['torneo'] : 'todos';
if (!in_array($torneoFiltro, ['todos', 'masculino', 'femenino'], true)) {
    $torneoFiltro = 'todos';
}

if ($torneoFiltro !== 'todos') {
    $labelTorneo = $torneoFiltro === 'masculino' ? 'Masculino' : 'Femenino';
    $clubes = array_values(array_filter($clubes, static fn(array $c): bool => $c['torneo'] === $labelTorneo));
}

$pageTitle = 'Clubes — L.I.F.LA';
$navActive = 'clubes';
$liflaExtraCss = 'assets/lifla-tablas.css';
$liflaHasTabbar = true;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 lifla-tablas-main">
    <header class="lifla-tablas-hero">
        <h1 class="lifla-tablas-hero__title">Clubes</h1>
        <p class="lifla-tablas-hero__meta"><strong><?php echo count($clubes); ?></strong> clubes en demo · Temporada 2026</p>
    </header>

    <div class="lifla-torneo-switch mt-3" role="tablist">
        <a class="lifla-torneo-switch__btn<?php echo $torneoFiltro === 'todos' ? ' lifla-torneo-switch__btn--active' : ''; ?>" href="clubes.php?torneo=todos">Todos</a>
        <a class="lifla-torneo-switch__btn<?php echo $torneoFiltro === 'masculino' ? ' lifla-torneo-switch__btn--active' : ''; ?>" href="clubes.php?torneo=masculino">Masculino</a>
        <a class="lifla-torneo-switch__btn<?php echo $torneoFiltro === 'femenino' ? ' lifla-torneo-switch__btn--active' : ''; ?>" href="clubes.php?torneo=femenino">Femenino</a>
    </div>

    <div class="lifla-tabla-card mt-3">
        <div class="lifla-tabla-card__body p-3">
            <div class="lifla-club-grid">
                <?php foreach ($clubes as $club): ?>
                    <div class="lifla-club-card">
                        <div class="lifla-club-card__name"><?php echo lifla_esc($club['nombre']); ?></div>
                        <div class="lifla-club-card__meta"><?php echo lifla_esc($club['torneo']); ?> · <?php echo lifla_esc($club['zona']); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
