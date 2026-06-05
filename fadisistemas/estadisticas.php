<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/contador_visitas.php';

$db = Database::getInstance();
$torneo_activo = null;
$result_torneo = $db->query("SELECT * FROM torneos WHERE activo = 1 LIMIT 1");
if ($result_torneo && $result_torneo->num_rows > 0) {
    $torneo_activo = $result_torneo->fetch_assoc();
}
$visitas = obtenerVisitas();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Estadísticas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .site-header { background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff; padding: 1.5rem 0; }
        .header-logo { height: 70px; width: auto; object-fit: contain; }
        .nav-header-wrapper { position: relative; }
        .nav-public { display: flex; gap: 0.5rem; transition: all 0.3s ease; align-items: center; }
        .nav-public .nav-link { color: #fff; padding: 0.55rem 1rem; border-radius: 10px; font-size: 0.9rem; font-weight: 500; border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.08); backdrop-filter: blur(4px); transition: all 0.25s ease; white-space: nowrap; display: inline-flex; align-items: center; }
        .nav-public .nav-link:hover, .nav-public .nav-link:focus { color: #fff; background: rgba(255,255,255,0.2); border-color: rgba(255,255,255,0.5); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
        .nav-public .nav-link.active { background: rgba(255,255,255,0.25); border-color: rgba(255,255,255,0.6); }
        .nav-public .nav-link.nav-link-destacado { background: linear-gradient(135deg, #ff6b35 0%, #f7931e 100%); border-color: #ff6b35; color: #fff; position: relative; animation: pulso-suave 2s ease-in-out infinite; box-shadow: 0 2px 8px rgba(255,107,53,0.4); }
        .nav-public .nav-link.nav-link-destacado:hover { background: linear-gradient(135deg, #ff8555 0%, #ffaa3e 100%); transform: translateY(-2px); box-shadow: 0 4px 15px rgba(255,107,53,0.5); }
        .nav-public .nav-link.nav-link-destacado .badge-nuevo { position: absolute; top: -8px; right: -8px; background: #dc3545; color: #fff; font-size: 0.55rem; padding: 2px 5px; border-radius: 8px; font-weight: 700; text-transform: uppercase; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
        .nav-public .btn-ingresar-header { display: inline-flex; align-items: center; justify-content: center; line-height: 1; min-height: 2.5rem; box-sizing: border-box; }
        @keyframes pulso-suave { 0%, 100% { box-shadow: 0 2px 8px rgba(255,107,53,0.4); } 50% { box-shadow: 0 2px 15px rgba(255,107,53,0.6); } }
        .menu-buttons-mobile { display: none; gap: 0.5rem; }
        .menu-toggle { background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); border-radius: 10px; padding: 0.5rem 0.75rem; cursor: pointer; transition: all 0.2s ease; color: #fff; font-size: 0.9rem; font-weight: 500; text-decoration: none; display: flex; align-items: center; gap: 0.5rem; }
        .menu-toggle:hover { background: rgba(255,255,255,0.25); color: #fff; }
        .menu-toggle .hamburger { width: 22px; height: 18px; position: relative; display: flex; flex-direction: column; justify-content: space-between; }
        .menu-toggle .hamburger span { display: block; height: 2px; width: 100%; background: #fff; border-radius: 2px; transition: all 0.3s ease; }
        .menu-toggle.active .hamburger span:nth-child(1) { transform: rotate(45deg) translate(5px, 5px); }
        .menu-toggle.active .hamburger span:nth-child(2) { opacity: 0; }
        .menu-toggle.active .hamburger span:nth-child(3) { transform: rotate(-45deg) translate(6px, -6px); }
        @media (max-width: 991.98px) {
            .menu-buttons-mobile { display: flex; }
            .nav-public { display: none; width: 100%; flex-direction: row; flex-wrap: wrap; gap: 0.4rem; padding: 0.75rem 0 0.5rem 0; margin-top: 0.75rem; border-top: 1px solid rgba(255,255,255,0.2); }
            .nav-public.show { display: flex; }
            .nav-public .nav-link { width: calc(50% - 0.2rem); text-align: center; padding: 0.65rem 0.5rem; font-size: 0.9rem; display: flex; justify-content: center; align-items: center; }
        }
        @media (min-width: 992px) { .nav-public { display: flex !important; } }
        .nav-public .nav-link.nav-link-partidazos-nuevo { position: relative; overflow: visible; padding-right: 0.85rem; }
        .nav-public .nav-link.nav-link-partidazos-nuevo .partidazos-menu-nuevo {
            position: absolute; right: -6px; top: -7px; display: inline-block; font-size: 0.58rem; font-weight: 800;
            letter-spacing: 0.06em; text-transform: uppercase; line-height: 1;
            background: linear-gradient(135deg, #e53935 0%, #ff6b35 100%); color: #fff; padding: 0.2rem 0.4rem 0.18rem;
            border-radius: 5px; border: 1px solid rgba(255,255,255,0.65); box-shadow: 0 2px 10px rgba(229,57,53,0.55);
            pointer-events: none; animation: partidazos-menu-nuevo-pulso 2.2s ease-in-out infinite; z-index: 2; white-space: nowrap;
        }
        @keyframes partidazos-menu-nuevo-pulso {
            0%, 100% { transform: scale(1) rotate(-2deg); box-shadow: 0 2px 10px rgba(229,57,53,0.5); }
            50% { transform: scale(1.08) rotate(2deg); box-shadow: 0 4px 14px rgba(255,107,53,0.65); }
        }
        @media (max-width: 991.98px) {
            .nav-public .nav-link.nav-link-partidazos-nuevo .partidazos-menu-nuevo { right: 4px; top: 4px; }
        }
        .nav-public .nav-link.nav-link-jornadas-parejas-nuevo { position: relative; overflow: visible; padding-right: 0.85rem; }
        .nav-public .nav-link.nav-link-jornadas-parejas-nuevo .jornadas-parejas-menu-nuevo {
            position: absolute; right: -6px; top: -7px; display: inline-block; font-size: 0.58rem; font-weight: 800;
            letter-spacing: 0.06em; text-transform: uppercase; line-height: 1;
            background: linear-gradient(135deg, #00838f 0%, #00acc1 100%); color: #fff; padding: 0.2rem 0.4rem 0.18rem;
            border-radius: 5px; border: 1px solid rgba(255,255,255,0.75); box-shadow: 0 2px 10px rgba(0, 131, 143, 0.55);
            pointer-events: none; animation: jornadas-parejas-menu-nuevo-pulso 2.2s ease-in-out infinite; z-index: 2; white-space: nowrap;
        }
        @keyframes jornadas-parejas-menu-nuevo-pulso {
            0%, 100% { transform: scale(1) rotate(-2deg); box-shadow: 0 2px 10px rgba(0, 131, 143, 0.5); }
            50% { transform: scale(1.08) rotate(2deg); box-shadow: 0 4px 14px rgba(0, 172, 193, 0.65); }
        }
        @media (max-width: 991.98px) {
            .nav-public .nav-link.nav-link-jornadas-parejas-nuevo .jornadas-parejas-menu-nuevo { right: 4px; top: 4px; }
        }
        .fichas-estadisticas .card { background-color: #d4ebf7; border-color: rgba(0,0,0,0.06); box-shadow: 0 2px 8px rgba(0,0,0,0.08), 0 0 0 1px rgba(0,0,0,0.04); }
        .fichas-estadisticas .card:hover { background-color: #c5e3f4; box-shadow: 0 4px 12px rgba(0,0,0,0.12), 0 0 0 1px rgba(0,0,0,0.06); }
        .fichas-estadisticas .est-ficha-nuevo {
            font-size: 0.65rem; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase;
            padding: 0.2em 0.45em; border-radius: 4px; vertical-align: middle; white-space: nowrap;
        }
        .fichas-estadisticas .est-ficha-nuevo--parti {
            background: linear-gradient(135deg, #e53935 0%, #ff6b35 100%); color: #fff;
            border: 1px solid rgba(255,255,255,0.5);
        }
        .fichas-estadisticas .est-ficha-nuevo--jorn {
            background: linear-gradient(135deg, #00838f 0%, #00acc1 100%); color: #fff;
            border: 1px solid rgba(255,255,255,0.55);
        }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="container">
            <div class="d-flex flex-column gap-2">
                <div class="d-flex flex-column flex-lg-row align-items-stretch align-items-lg-center justify-content-between gap-2">
                    <div class="d-flex align-items-center justify-content-between justify-content-lg-start gap-3 flex-grow-1">
                        <a href="index.php" class="d-flex align-items-center gap-3 text-decoration-none text-white">
                            <img src="assets/images/logo-fadi.png" alt="F.A.D.I." class="header-logo" title="F.A.D.I. - Federación Argentina de Deportes Infantiles">
                            <div class="d-none d-lg-block">
                                <h1 class="h4 mb-0"><?php echo SITE_NAME; ?></h1>
                                <?php if ($torneo_activo): ?>
                                    <p class="mb-0 small opacity-75"><?php echo htmlspecialchars($torneo_activo['nombre']); ?> - Visitas: <?php echo number_format($visitas); ?></p>
                                <?php else: ?>
                                    <p class="mb-0 small opacity-75">Visitas: <?php echo number_format($visitas); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="d-lg-none d-flex flex-column">
                                <?php if ($torneo_activo): ?>
                                    <span class="text-white small opacity-90"><?php echo htmlspecialchars($torneo_activo['nombre']); ?></span>
                                <?php endif; ?>
                                <span class="text-white small opacity-90">Visitas: <?php echo number_format($visitas); ?></span>
                            </div>
                        </a>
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
                    <div class="menu-buttons-mobile">
                        <button type="button" class="menu-toggle" id="menuToggle" aria-label="Abrir menú">
                            <div class="hamburger"><span></span><span></span><span></span></div>
                            <span>Menú</span>
                        </button>
                    </div>
                    <nav class="nav nav-public flex-wrap" id="navPublic">
                        <a class="nav-link" href="index.php">Inicio</a>
                        <a class="nav-link" href="ver_tablas.php">Tablas</a>
                        <a class="nav-link" href="ver_fixture.php">Fixture</a>
                        <a class="nav-link" href="comollegar.php">Cómo llegar</a>
                        <a class="nav-link" href="ver_boletines.php">Boletines</a>
                        <a class="nav-link" href="ver_descargas.php">Descargas</a>
                        <a class="nav-link active" href="estadisticas.php">Estadísticas</a>
                        <a class="nav-link nav-link-partidazos-nuevo" href="partidazos.php">Partidazos<span class="partidazos-menu-nuevo">Nuevo</span></a>
                        <a class="nav-link nav-link-jornadas-parejas-nuevo" href="jornadas_parejas.php">Jornadas parejas<span class="jornadas-parejas-menu-nuevo">Nuevo</span></a>
                        <?php if (estaAutenticado()): ?>
                        <a class="nav-link" href="admin.php">Panel ADMIN</a>
                        <?php endif; ?>
                    </nav>
                </div>
            </div>
        </div>
    </header>

    <div class="container mt-4 mb-4">
        <h1 class="mb-4">Estadísticas</h1>
        <p class="text-muted mb-4">Elegí el tipo de estadística que querés consultar.</p>

        <div class="row g-3 fichas-estadisticas">
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="partidazos.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Partidazos <span class="est-ficha-nuevo est-ficha-nuevo--parti">Nuevo</span></h5>
                            <p class="card-text small text-muted mb-0">Cruces destacados con filtros por torneo, división y categoría; comparativa por posiciones.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="jornadas_parejas.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Jornadas parejas <span class="est-ficha-nuevo est-ficha-nuevo--jorn">Nuevo</span></h5>
                            <p class="card-text small text-muted mb-0">Próxima fecha: cruces parejos según tabla general (suma de categorías y descuentos como en ver tablas).</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php?solo_campania=1" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Campaña x club</h5>
                            <p class="card-text small text-muted mb-0">Solo la tabla campaña por categoría, con selección de torneo y club.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php?solo_tablas_unificadas=1" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Tablas unificadas</h5>
                            <p class="card-text small text-muted mb-0">Tabla general, promocional y categorías globales.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php?solo_tablas_jornada=1" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-1">Tablas x Jornadas<br>CLUBES</h5>
                            <p class="card-text small text-muted mb-0">Tablas Oficial y Promocional como local y visitante.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php?solo_tablas_categoria=1" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Tablas x Jornadas<br>CATEGORÍAS</h5>
                            <p class="card-text small text-muted mb-0">Tabla de las categorías de local y de visitante.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php?solo_promedio_gol=1" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Promedio de gol</h5>
                            <p class="card-text small text-muted mb-0">Mejor promedio GF/PJ por división, categoría, oficial o promocional.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php?solo_valla_menos_vencida=1" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Valla menos vencida</h5>
                            <p class="card-text small text-muted mb-0">Menor promedio GC/PJ por división; por categoría, oficial o promocional.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php?solo_invictos=1" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Invictos</h5>
                            <p class="card-text small text-muted mb-0">Equipos que no perdieron ningún partido por categoría. Filtrar por división o ver todas.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_estadisticas.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Todas en una</h5>
                            <p class="card-text small text-muted mb-0">Campaña por categoría, promedio de gol y tablas de jornada.</p>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <p class="mt-4 mb-0">
            <a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a>
        </p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var menuToggle = document.getElementById('menuToggle');
            var navPublic = document.getElementById('navPublic');
            if (menuToggle && navPublic) {
                menuToggle.addEventListener('click', function() {
                    this.classList.toggle('active');
                    navPublic.classList.toggle('show');
                });
                navPublic.querySelectorAll('.nav-link').forEach(function(link) {
                    link.addEventListener('click', function() {
                        menuToggle.classList.remove('active');
                        navPublic.classList.remove('show');
                    });
                });
            }
        });
    </script>
</body>
</html>
