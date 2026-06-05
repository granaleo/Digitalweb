<?php
require_once __DIR__ . '/includes/lifla_config.php';

$pageTitle = 'Sistema — L.I.F.LA';
$navActive = 'sistema';
$liflaExtraCss = 'assets/lifla-tablas.css';
$liflaHasTabbar = true;

require __DIR__ . '/includes/header.php';
?>

<main class="container pb-5 fadijuego-home-wide">
    <header class="lifla-tablas-hero mb-4" style="border-radius:1rem;">
        <h1 class="lifla-tablas-hero__title">Sistema</h1>
        <p class="lifla-tablas-hero__meta">Acceso para clubes, árbitros y administración de la liga</p>
    </header>

    <div class="row row-cols-1 row-cols-md-3 g-2 g-md-3 mb-4">
        <div class="col d-flex">
            <div class="fadijuego-dash-card h-100 w-100">
                <a class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav fadijuego-dash-auth-cta text-decoration-none" href="#">
                    <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent" aria-hidden="true">→</span>
                    <span class="fadijuego-dash-card__head">
                        <span class="fadijuego-dash-card__title">Ingresar</span>
                        <span class="fadijuego-dash-card__subtitle">Accedé al panel</span>
                    </span>
                    <span class="fadijuego-dash-card__nav-arrow" aria-hidden="true">›</span>
                </a>
            </div>
        </div>
        <div class="col d-flex">
            <div class="fadijuego-dash-card h-100 w-100">
                <a class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav fadijuego-dash-auth-cta text-decoration-none" href="#">
                    <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent" aria-hidden="true">+</span>
                    <span class="fadijuego-dash-card__head">
                        <span class="fadijuego-dash-card__title">Registrarse</span>
                        <span class="fadijuego-dash-card__subtitle">Alta de club / usuario</span>
                    </span>
                    <span class="fadijuego-dash-card__nav-arrow" aria-hidden="true">›</span>
                </a>
            </div>
        </div>
        <div class="col d-flex">
            <div class="fadijuego-dash-card h-100 w-100">
                <a class="fadijuego-dash-card__toggle fadijuego-dash-card__toggle--nav fadijuego-dash-auth-cta text-decoration-none" href="#">
                    <span class="fadijuego-dash-card__badge fadijuego-dash-card__badge--accent" aria-hidden="true">✉</span>
                    <span class="fadijuego-dash-card__head">
                        <span class="fadijuego-dash-card__title">Recuperar clave</span>
                        <span class="fadijuego-dash-card__subtitle">Link por mail</span>
                    </span>
                    <span class="fadijuego-dash-card__nav-arrow" aria-hidden="true">›</span>
                </a>
            </div>
        </div>
    </div>

    <header class="lifla-tablas-hero mt-2" style="border-radius:1rem;">
        <h1 class="lifla-tablas-hero__title">Modulos solicitados del Sistema</h1>
        <p class="lifla-tablas-hero__meta">Al ingresar, estarán habilitados los siguientes modulos: <br>Manejo de Usuarios: Creación, edición y baja / Asignación de niveles y funciones.<br>Carga de resultados, para actualizar las tablas.<br>Fichaje: fichaje por club, fichaje individual, ver carnet digitales, e imprimir carnet digitales.<br> Fichas individuales de cada jugador.<br>Creacion de torneos, con divisiones y categorias.<br>Asignación de clubes al torneo</p>
    </header>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
