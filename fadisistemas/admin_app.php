<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin</title>

<style>
:root{--bg:#0b0f1a;--card:#121826;--line:#1f2937;--accent:#00e676;--text:#e5e7eb;--muted:#9ca3af;}

body{margin:0;font-family:system-ui;background:var(--bg);color:var(--text);padding:10px;}

h1,h2,h3{margin:10px 0;}

/* TABLE → CARD STYLE */
table{width:100%;border-collapse:separate;border-spacing:0 10px;}

tr{background:var(--card);}

td,th{padding:10px;font-size:13px;}

tr td:first-child{border-radius:12px 0 0 12px;}
tr td:last-child{border-radius:0 12px 12px 0;}

th{color:var(--muted);text-align:left;}

/* LINKS / BUTTONS */
a{color:var(--accent);text-decoration:none;font-weight:500;}

a[href*="editar"], a[href*="eliminar"], a[href*="add"], a[href*="nuevo"]{
background:var(--accent);
color:#000;
padding:6px 10px;
border-radius:8px;
font-size:12px;
margin-right:5px;
display:inline-block;
}

/* INPUTS */
input,select{background:#020617;color:white;border:none;padding:8px;border-radius:8px;margin-bottom:8px;width:100%;}

</style>

</head>
<body>

<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';

// Requerir login: si no está autenticado, redirigir (delegados a login_delegado, resto a login)
if (!estaAutenticado()) {
    header('Location: login.php?redirect=' . urlencode('admin.php'));
    exit;
}

$es_delegado = esDelegado();
$es_arbitro = esArbitro();
$rol_delegado_texto = $es_delegado ? getUsuarioNivel() : ''; // "Delegado" o "Representante"
$rol_panel_externo = $es_arbitro ? 'Árbitro' : ($es_delegado ? $rol_delegado_texto : '');

$db = Database::getInstance();
// Siempre mostrar todos los cuadros; cada página valida el acceso (login/permisos)

// Todos los torneos activos (el predeterminado primero si existe columna principal)
$torneos_activos_admin = [];
$order_ta = 'año DESC, id DESC';
$chk_principal = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($chk_principal && $chk_principal->num_rows > 0) {
    $order_ta = 'principal DESC, ' . $order_ta;
}
$result_torneos = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_ta");
if ($result_torneos) {
    while ($row = $result_torneos->fetch_assoc()) {
        $torneos_activos_admin[] = $row;
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title><?php echo ($es_delegado || $es_arbitro) ? 'Panel ' . htmlspecialchars($rol_panel_externo) : 'Administración'; ?> - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>

    <div class="container mt-4">
        <h1 class="mb-4"><?php echo $es_arbitro ? 'Panel de árbitros' : ($es_delegado ? 'Panel de Delegados / Representantes' : 'Panel de Administración'); ?></h1>
        
        <?php if (isset($_GET['error']) && $_GET['error'] === 'sin_permisos'): ?>
            <div class="alert alert-warning">
                No tienes permisos para acceder a esa sección.
            </div>
        <?php endif; ?>
        
        <?php if (!empty($torneos_activos_admin) && !$es_arbitro): ?>
            <div class="alert alert-info">
                <h5 class="mb-2">Torneos activos <span class="badge bg-secondary"><?php echo count($torneos_activos_admin); ?></span></h5>
                <p class="small text-muted mb-2">El marcado como <strong>Predeterminado</strong> es el que usa el sitio público y varias pantallas por defecto. Podés cambiarlo en <a href="torneos.php" class="alert-link">Torneos</a>.</p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($torneos_activos_admin as $ta): ?>
                        <?php
                        $es_pred = isset($ta['principal']) && (int)$ta['principal'] === 1;
                        $est = (string)($ta['estado'] ?? '');
                        ?>
                        <li class="mb-2 pb-2 border-bottom border-light">
                            <strong><?php echo htmlspecialchars($ta['nombre'] ?? ''); ?></strong>
                            <?php if ($es_pred): ?>
                                <span class="badge bg-primary ms-1">Predeterminado</span>
                            <?php endif; ?>
                            <br>
                            <span class="small">
                                Año <?php echo htmlspecialchars((string)($ta['año'] ?? '')); ?>
                                · Estado:
                                <span class="badge bg-<?php echo $est === 'en_curso' ? 'success' : 'warning'; ?>">
                                    <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $est))); ?>
                                </span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php elseif (!$es_arbitro): ?>
            <div class="alert alert-warning">
                <h5>No hay torneos activos</h5>
                <p>Activá al menos un torneo desde la gestión de torneos o creá uno nuevo.</p>
                <a href="torneos.php?accion=nuevo" class="btn btn-primary">Crear nuevo torneo</a>
                <a href="torneos.php" class="btn btn-outline-secondary ms-1">Ir a torneos</a>
            </div>
        <?php endif; ?>
        <?php if ($es_arbitro): ?>
            <div class="alert alert-secondary">
                <strong>Acceso árbitro:</strong> ingresás con <strong>DNI + PIN</strong> (últimos 4 del DNI). Podés abrir la <strong>Planilla de juego</strong> y cargar el <strong>informe de jornada</strong> de los partidos donde te designaron.
            </div>
        <?php endif; ?>

        <div class="row mt-4 g-3">
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="torneos.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Torneos</h5>
                            <p class="card-text small text-muted mb-0">Gestionar torneos y divisiones.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="admin_desempate_torneo.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Desempates</h5>
                            <p class="card-text small text-muted mb-0">Criterios por torneo (tablas y posiciones).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('clubes')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="clubes.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Clubes</h5>
                            <p class="card-text small text-muted mb-0">Gestionar clubes y datos.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('fichaje')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fichaje.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Fichaje</h5>
                            <p class="card-text small text-muted mb-0">Gestión de fichaje.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('editar_fichajes')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="editar_fichajes.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Editar fichajes</h5>
                            <p class="card-text small text-muted mb-0">Buscar por nombre o DNI y cambiar función/club/categoría del fichaje (no jugadores).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('listas_buena_fe')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="listas_buena_fe.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card border-success">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Listas de Buena Fe</h5>
                            <p class="card-text small text-muted mb-0">Consultar fichajes por torneo, club, función y categoría.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (!$es_arbitro && (esAdmin() || tienePermiso('fichaje') || esDelegado())): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="admin_actualizar_fotos.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Actualizar fotos y datos</h5>
                            <p class="card-text small text-muted mb-0"><?php echo esDelegado() ? 'Personas de tu club sin foto: subir archivo o tomar foto con la cámara.' : 'Personas fichadas sin foto o sin datos.'; ?></p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('arbitros')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="arbitros.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Árbitros</h5>
                            <p class="card-text small text-muted mb-0">Fichaje de árbitros por torneo y liga.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('asignacion_arbitros')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="asignacion_arbitros.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Asignación de árbitros</h5>
                            <p class="card-text small text-muted mb-0">Designar árbitros a los partidos del fixture.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="recusas_arbitros.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Recusar árbitros</h5>
                            <p class="card-text small text-muted mb-0">Clubes que no aceptan un árbitro en el torneo.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('fichaje') || tienePermiso('planillas') || tienePermiso('resultados') || $es_arbitro || $es_delegado): ?>
            <?php if (esAdmin() || tienePermiso('resultados')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="resultados.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Cargar Resultados</h5>
                            <p class="card-text small text-muted mb-0">Carga de la planilla de resultados.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('planillas')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="planilla_juego.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Planilla de juego</h5>
                            <p class="card-text small text-muted mb-0"><?php echo $es_delegado ? 'Partidos donde participa tu club: cargá o editá la planilla si no está cerrada.' : 'Planilla por división y fecha, manual.'; ?></p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="planilla_juego_qr.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Planillas de juego QR</h5>
                            <p class="card-text small text-muted mb-0">Alta por escaneo QR de carnet.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('planillas')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="planillas_guardadas.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Planillas guardadas</h5>
                            <p class="card-text small text-muted mb-0">Ver listado de planillas guardadas y abrir la que quieras.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('fichaje')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="incidencias_torneo.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Incidencias por torneo</h5>
                            <p class="card-text small text-muted mb-0">Goles, mano, amarillas y rojas por fecha y club (base para goleadores).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || esDelegado() || tienePermiso('informes_delegados')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="informes_delegados.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Informes de jornada<br>(Representante)</h5>
                            <p class="card-text small text-muted mb-0"><?php echo esDelegado() ? 'Cargar informes de la jornada de tu club (delegado o representante).' : 'Cargar informes de la jornada por club.'; ?></p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if ((esAdmin() || $es_arbitro || (!esDelegado() && tienePermiso('informes'))) && !$es_delegado): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="informes_arbitros.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Informes de jornada<br>(árbitro)</h5>
                            <p class="card-text small text-muted mb-0">Informe de la jornada (Por árbitro).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || (!esDelegado() && (tienePermiso('informes') || tienePermiso('informes_delegados')))): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="informes_jornadas_admin.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Informes Jornadas</h5>
                            <p class="card-text small text-muted mb-0">Ver informes de jornadas cargados por delegados.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('fichaje')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="goleadores_torneo.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Goleadores (prueba)</h5>
                            <p class="card-text small text-muted mb-0">Tabla por torneo con filtros de división, categoría y club.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="admin_recalcular_posiciones.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Recalcular posiciones</h5>
                            <p class="card-text small text-muted mb-0">Misma lógica que al guardar resultados.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (estaAutenticado() && !$es_arbitro && !$es_delegado && (esAdmin() || tienePermiso('resultados') || tienePermiso('listados_admin') || tienePermiso('listados'))): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="partidos_pendientes.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Partidos pendientes</h5>
                            <p class="card-text small text-muted mb-0">Listado de partidos sin resultado cargado (fecha de juego &le; hoy).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('descuentos')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="descuentos.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Manejo de Descuentos</h5>
                            <p class="card-text small text-muted mb-0">Gestionar descuentos de puntos.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('boletines')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="boletines.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Boletines</h5>
                            <p class="card-text small text-muted mb-0">Informativos, tribunal de disciplina y comité ejecutivo (PDF).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('descargas')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="descargas.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Descargas</h5>
                            <p class="card-text small text-muted mb-0">Reglamento, planillas, instructivos y otras.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('listados') || tienePermiso('listados_admin')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="listados_admin.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Listados</h5>
                            <p class="card-text small text-muted mb-0">Acceso a listados del sistema.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="copa_equipos.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Copa: asignar clubes</h5>
                            <p class="card-text small text-muted mb-0">Elegir clubes para torneos de copa y generar los partidos iniciales.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="copa_llaves.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Copa: llaves / bracket</h5>
                            <p class="card-text small text-muted mb-0">Ver la llave de la copa por categoría, lista para imprimir.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || esDelegado()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="listado_representantes.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Listado de representantes</h5>
                            <p class="card-text small text-muted mb-0">Buscar representantes por nombre, club, división y contactar por WhatsApp.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('publicidad')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="publicidad_bloques_admin.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Publicidad y notas</h5>
                            <p class="card-text small text-muted mb-0">Logos, banners y notas en la portada; páginas de detalle con enlaces (notaweb).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="plantillas_fixture.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Plantillas de fixture</h5>
                            <p class="card-text small text-muted mb-0">Configurar plantillas 18/20 equipos.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="torneo_export.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Exportar torneo</h5>
                            <p class="card-text small text-muted mb-0">Generar SQL con datos de un torneo para llevarlo a otro servidor.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="torneo_import.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Importar torneo</h5>
                            <p class="card-text small text-muted mb-0">Pegar SQL exportado para importar un torneo que no exista aún.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="cargar_fixture.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Cargar Fixture</h5>
                            <p class="card-text small text-muted mb-0">Cargar fixture completo por división.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="fixture.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Fixture</h5>
                            <p class="card-text small text-muted mb-0">Gestionar fechas del torneo, <strong>fechas de juego</strong> (calendario), ver partidos y fixture completo.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="verificar_esquema.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Verificar esquema</h5>
                            <p class="card-text small text-muted mb-0">Comprobar si faltan tablas o columnas en la base.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="visitas_admin.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Visitas</h5>
                            <p class="card-text small text-muted mb-0">Ver y modificar el contador de visitas del sitio.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="sitio_publico_opciones_admin.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Opciones sitio público</h5>
                            <p class="card-text small text-muted mb-0">Protección contra copiado en la portada (tabla o página completa).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (puedeGestionarUsuarios()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="usuarios_admin.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card border-warning">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Manejo de usuarios</h5>
                            <p class="card-text small text-muted mb-0">Alta, baja y edición de usuarios (requiere clave admin).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="personas_admin.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card border-info">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Manejo de personas</h5>
                            <p class="card-text small text-muted mb-0">Alta, baja y edición de personas (solo administrador).</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="importar_celulares_excel.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card border-info">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Importar celulares (Excel)</h5>
                            <p class="card-text small text-muted mb-0">Actualizar teléfonos por apellido y nombre desde planilla.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin()): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="audit_log.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card border-secondary">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Registro de auditoría</h5>
                            <p class="card-text small text-muted mb-0">Ver quién hizo qué y cuándo en el sistema.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('accesos_delegados')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="accesos_delegados.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card border-info">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Accesos delegados / árbitros</h5>
                            <p class="card-text small text-muted mb-0">Habilitar acceso con DNI (delegados, representantes y árbitros).</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if (esAdmin() || tienePermiso('backup_restore')): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="backup_restore.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Backup / Restore</h5>
                            <p class="card-text small text-muted mb-0">Respaldo y restauración de datos.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <?php if ((esAdmin() || esDelegado() || tienePermiso('planillas')) && !$es_arbitro): ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="ver_carnets.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Ver carnets</h5>
                            <p class="card-text small text-muted mb-0">Consultar y ver carnets OnLine.</p>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="scan_jugador.php" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Escanear jugador</h5>
                            <p class="card-text small text-muted mb-0">Leer QR del carnet y ver fichaje en torneo actual.</p>
                        </div>
                    </div>
                </a>
            </div>
            <?php endif; ?>
            <div class="col-md-6 col-lg-4 col-xl-3">
                <a href="index.php" target="_blank" class="text-decoration-none text-dark">
                    <div class="card h-100 shadow-sm admin-card border-primary">
                        <div class="card-body text-center d-flex flex-column justify-content-center">
                            <h5 class="card-title mb-2">Ver sitio público</h5>
                            <p class="card-text small text-muted mb-0">Abrir la web en nueva pestaña.</p>
                        </div>
                    </div>
                </a>
            </div>
        </div>
    </div>
    <style>
        .admin-card { background-color: #ffd9a8; border-color: rgba(0,0,0,0.06); box-shadow: 0 2px 8px rgba(0,0,0,0.08), 0 0 0 1px rgba(0,0,0,0.04); transition: transform 0.2s, box-shadow 0.2s, background-color 0.2s; }
        .admin-card:hover { background-color: #ffcc8a; transform: translateY(-4px); box-shadow: 0 4px 12px rgba(0,0,0,0.12), 0 0 0 1px rgba(0,0,0,0.06) !important; }
    </style>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>


</body>
</html>
