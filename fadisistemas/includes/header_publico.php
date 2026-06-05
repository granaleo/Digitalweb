<?php
/**
 * Cabecera pública alineada con index.php (logo, torneo, visitas, menú, ingreso).
 * Las páginas pueden definir antes: $torneo_activo, $torneos_activos, $visitas.
 */
if (!defined('SITE_NAME')) {
    require_once __DIR__ . '/../config.php';
}
if (!function_exists('estaAutenticado')) {
    require_once __DIR__ . '/auth.php';
}

if (!isset($visitas)) {
    if (file_exists(__DIR__ . '/contador_visitas.php')) {
        require_once __DIR__ . '/contador_visitas.php';
        $visitas = function_exists('obtenerVisitas') ? obtenerVisitas() : 0;
    } else {
        $visitas = 0;
    }
}

$hoyHeader = date('Y-m-d');
if (!isset($torneos_activos) || !is_array($torneos_activos)) {
    $torneos_activos = [];
    if (!class_exists('Database', false)) {
        require_once __DIR__ . '/Database.php';
    }
    $dbH = Database::getInstance();
    $r_tor_act = $dbH->query("SELECT id, nombre, año, principal FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC, id DESC");
    if ($r_tor_act) {
        while ($t = $r_tor_act->fetch_assoc()) {
            $torneos_activos[] = $t;
        }
    }
}

if (!isset($torneo_activo)) {
    if (!class_exists('Database', false)) {
        require_once __DIR__ . '/Database.php';
    }
    require_once __DIR__ . '/TorneosHelper.php';
    $torneo_activo = getTorneoPredeterminadoIndex($hoyHeader);
}

$pagina_actual = basename($_SERVER['PHP_SELF']);
?>
<header class="site-header">
    <div class="container">
        <div class="d-flex flex-column gap-2">
            <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center justify-content-between gap-2">
                <div class="d-flex align-items-center justify-content-between justify-content-lg-start gap-3 flex-grow-1">
                    <a href="index.php" class="d-flex align-items-center gap-3 text-decoration-none text-white">
                        <img src="assets/images/logo-fadi.png" alt="F.A.D.I." class="header-logo" title="F.A.D.I. - Federación Argentina de Deportes Infantiles">
                        <div class="d-none d-lg-flex flex-column">
                            <h1 class="h4 mb-1"><?php echo SITE_NAME; ?></h1>
                            <p class="mb-0 small opacity-75">Visitas: <?php echo number_format((int) $visitas); ?></p>
                        </div>
                        <div class="d-lg-none d-flex flex-column">
                            <?php if ($torneo_activo): ?>
                                <span class="text-white small opacity-90"><?php echo htmlspecialchars($torneo_activo['nombre']); ?></span>
                            <?php endif; ?>
                            <span class="text-white small opacity-90">Visitas: <?php echo number_format((int) $visitas); ?></span>
                        </div>
                    </a>
                    <?php if (!empty($torneos_activos)): ?>
                    <div class="d-none d-lg-flex align-items-center ms-3">
                        <form method="get" action="index.php" class="d-flex align-items-center gap-1">
                            <label for="sel_torneo_header" class="small mb-0 text-white-50">Torneo:</label>
                            <select id="sel_torneo_header" name="torneo_id" class="form-select form-select-sm bg-dark text-white border-secondary py-0" style="width:auto;" onchange="this.form.submit()">
                                <?php foreach ($torneos_activos as $t): ?>
                                    <option value="<?php echo (int) $t['id']; ?>" <?php echo ($torneo_activo && (int) $torneo_activo['id'] === (int) $t['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?><?php echo ((int) $t['principal'] === 1) ? ' *' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </form>
                    </div>
                    <?php endif; ?>
                    <?php if (estaAutenticado()): ?>
                    <div class="d-flex flex-column align-items-center d-lg-none text-white text-center" style="line-height:1.2;">
                        <a href="admin.php" class="text-decoration-none text-white"><span class="nav-link py-0 small"><?php echo htmlspecialchars(getUsuarioNombre()); ?></span></a>
                        <a href="mis_datos.php" class="text-decoration-underline small text-white-50" style="font-size:0.72rem;">Mis datos</a>
                    </div>
                    <?php else: ?>
                    <a href="ingreso.php" class="d-lg-none btn btn-light btn-sm px-3 py-1 rounded-pill text-nowrap fw-medium" style="font-size:0.85rem;">INGRESAR</a>
                    <?php endif; ?>
                </div>
                    <?php if (estaAutenticado()): ?>
                <div class="d-none d-lg-flex flex-column align-items-center ms-lg-auto text-white text-center" style="line-height:1.2;">
                    <a href="admin.php" class="text-decoration-none text-white"><span class="nav-link py-0"><?php echo htmlspecialchars(getUsuarioNombre()); ?></span></a>
                    <a href="mis_datos.php" class="text-decoration-underline small text-white-50 mt-1" style="font-size:0.8rem;">Mis datos</a>
                </div>
                    <?php else: ?>
                <a href="ingreso.php" class="d-none d-lg-inline-block btn btn-light btn-sm px-3 py-1 rounded-pill text-nowrap fw-medium ms-lg-auto" style="font-size:0.85rem;">INGRESAR</a>
                    <?php endif; ?>
            </div>
            <div class="nav-header-wrapper">
                <div class="menu-buttons-mobile d-flex d-lg-none align-items-center justify-content-between gap-2">
                    <button type="button" class="menu-toggle" id="menuToggle" aria-label="Abrir menú">
                        <div class="hamburger"><span></span><span></span><span></span></div>
                        <span>Menú</span>
                    </button>
                    <?php if (!empty($torneos_activos)): ?>
                    <form method="get" action="index.php" class="d-flex align-items-center gap-1">
                        <label for="sel_torneo_header_mobile" class="small mb-0 text-white-50">Torneo:</label>
                        <select id="sel_torneo_header_mobile" name="torneo_id" class="form-select form-select-sm bg-dark text-white border-secondary py-0" style="width:auto;" onchange="this.form.submit()">
                            <?php foreach ($torneos_activos as $t): ?>
                                <option value="<?php echo (int) $t['id']; ?>" <?php echo ($torneo_activo && (int) $torneo_activo['id'] === (int) $t['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($t['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                    <?php endif; ?>
                </div>
                <nav class="nav nav-public flex-wrap" id="navPublic">
                    <a class="nav-link<?php echo $pagina_actual === 'index.php' ? ' active' : ''; ?>" href="index.php">Inicio</a>
                    <a class="nav-link<?php echo $pagina_actual === 'ver_tablas.php' ? ' active' : ''; ?>" href="ver_tablas.php">Tablas</a>
                    <a class="nav-link<?php echo $pagina_actual === 'ver_fixture.php' ? ' active' : ''; ?>" href="ver_fixture.php">Fixture</a>
                    <a class="nav-link<?php echo $pagina_actual === 'comollegar.php' ? ' active' : ''; ?>" href="comollegar.php">Cómo llegar</a>
                    <a class="nav-link<?php echo $pagina_actual === 'ver_boletines.php' ? ' active' : ''; ?>" href="ver_boletines.php">Boletines</a>
                    <a class="nav-link<?php echo $pagina_actual === 'ver_descargas.php' ? ' active' : ''; ?>" href="ver_descargas.php">Descargas</a>
                    <a class="nav-link<?php echo ($pagina_actual === 'estadisticas.php' || $pagina_actual === 'ver_estadisticas.php') ? ' active' : ''; ?>" href="estadisticas.php">Estadísticas</a>
                    <a class="nav-link nav-link-partidazos-nuevo<?php echo $pagina_actual === 'partidazos.php' ? ' active' : ''; ?>" href="partidazos.php">Partidazos<span class="partidazos-menu-nuevo">Nuevo</span></a>
                    <a class="nav-link nav-link-jornadas-parejas-nuevo<?php echo $pagina_actual === 'jornadas_parejas.php' ? ' active' : ''; ?>" href="jornadas_parejas.php">Jornadas parejas<span class="jornadas-parejas-menu-nuevo">Nuevo</span></a>
                    <?php if (estaAutenticado()): ?>
                    <a class="nav-link" href="admin.php">Panel ADMIN</a>
                    <?php endif; ?>
                </nav>
            </div>
        </div>
    </div>
</header>
