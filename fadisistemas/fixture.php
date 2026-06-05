<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/TorneosHelper.php';

// Solo admin puede gestionar fixture
requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Obtener torneo por defecto (predeterminado/principal)
$torneo_activo = getTorneoPrincipal();

// Procesar creación de fecha
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_fecha'])) {
    if (!$torneo_activo) {
        $mensaje = "No hay torneo activo.";
        $tipo_mensaje = "danger";
    } else {
        $zona_id = intval($_POST['zona_id'] ?? 0);
        $numero_fecha = intval($_POST['numero_fecha'] ?? 0);
        $fecha_partido = $_POST['fecha_partido'] ?? null;
        
        // Crear fecha para todas las zonas si no se especifica zona
        if ($zona_id == 0) {
            $zonas = $db->query("SELECT id FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']}");
            while ($zona = $zonas->fetch_assoc()) {
                $stmt = $db->prepare("INSERT INTO fechas_fixture (torneo_id, zona_id, numero_fecha, fecha_partido) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("iiis", $torneo_activo['id'], $zona['id'], $numero_fecha, $fecha_partido);
                $stmt->execute();
            }
            $mensaje = "Fecha creada para todas las divisiones.";
            auditLog('alta', 'fixture', 'Fechas fixture — todas las divisiones', 'Torneo ID ' . (int)$torneo_activo['id'] . ', fecha nº ' . $numero_fecha);
        } else {
            $stmt = $db->prepare("INSERT INTO fechas_fixture (torneo_id, zona_id, numero_fecha, fecha_partido) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("iiis", $torneo_activo['id'], $zona_id, $numero_fecha, $fecha_partido);
            
            if ($stmt->execute()) {
                $mensaje = "Fecha creada exitosamente.";
                auditLog('alta', 'fixture', "Fecha fixture zona $zona_id", 'Torneo ID ' . (int)$torneo_activo['id'] . ', fecha nº ' . $numero_fecha);
            } else {
                $mensaje = "Error al crear la fecha: " . $stmt->error;
                $tipo_mensaje = "danger";
            }
        }
        $tipo_mensaje = $tipo_mensaje ?: "success";
    }
}

// Procesar actualización de fechas de juego (una división o todas)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_fechas_juego'])) {
    $torneo_id = isset($_POST['torneo_id_fechas']) ? (int)$_POST['torneo_id_fechas'] : 0;
    if ($torneo_id < 1) {
        $mensaje = "Seleccioná un torneo.";
        $tipo_mensaje = "danger";
    } else {
    $aplicar_todas = !empty($_POST['aplicar_todas_divisiones']);
    $zona_id_fecha = isset($_POST['zona_id_fechas']) ? (int)$_POST['zona_id_fechas'] : 0;
    $actualizados = 0;
    $fechas_enviadas = isset($_POST['fecha_partido']) && is_array($_POST['fecha_partido']) ? $_POST['fecha_partido'] : [];
    foreach ($fechas_enviadas as $numero_fecha_str => $valor) {
        $numero_fecha = (int)$numero_fecha_str;
        if ($numero_fecha < 1) continue;
        $fecha_partido = trim($valor);
        if ($fecha_partido === '') continue;
        if ($aplicar_todas) {
            $stmt = $db->prepare("UPDATE fechas_fixture SET fecha_partido = ? WHERE torneo_id = ? AND numero_fecha = ?");
            $stmt->bind_param("sii", $fecha_partido, $torneo_id, $numero_fecha);
            $stmt->execute();
            $actualizados += $stmt->affected_rows;
        } else {
            if ($zona_id_fecha > 0) {
                $stmt = $db->prepare("UPDATE fechas_fixture SET fecha_partido = ? WHERE torneo_id = ? AND zona_id = ? AND numero_fecha = ?");
                $stmt->bind_param("siii", $fecha_partido, $torneo_id, $zona_id_fecha, $numero_fecha);
                $stmt->execute();
                $actualizados += $stmt->affected_rows;
            }
        }
    }
    if ($actualizados > 0) {
        $mensaje = "Se actualizaron las fechas de juego correctamente (" . $actualizados . " registro(s)).";
        $tipo_mensaje = "success";
        auditLog('modificacion', 'fixture', 'Calendario fechas de juego', 'Torneo ID ' . $torneo_id . ', registros afectados: ' . $actualizados . ($aplicar_todas ? ', todas las divisiones' : ', zona ' . $zona_id_fecha));
    } else {
        $mensaje = "No se modificó ningún registro. Comprobá que hayas elegido división o «todas» y que las fechas tengan valor.";
        $tipo_mensaje = "warning";
    }
    }
}

// Procesar creación de partidos para una fecha
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_partidos'])) {
    if (!$torneo_activo) {
        $mensaje = "No hay torneo activo.";
        $tipo_mensaje = "danger";
    } else {
        $fecha_id = intval($_POST['fecha_id'] ?? 0);
        $zona_id = intval($_POST['zona_id'] ?? 0);
        $categoria_id = intval($_POST['categoria_id'] ?? 0);
        
        // Obtener equipos de la zona
        $equipos = $db->query("SELECT id FROM equipos_torneo WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id ORDER BY numero_equipo");
        $equipos_array = [];
        while ($equipo = $equipos->fetch_assoc()) {
            $equipos_array[] = $equipo['id'];
        }
        
        // Obtener fecha_fixture_id
        $fecha_fixture = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id AND numero_fecha = (SELECT numero_fecha FROM fechas_fixture WHERE id = $fecha_id) LIMIT 1");
        $fecha_fixture_id = $fecha_fixture->fetch_assoc()['id'];
        
        // Crear partidos (equipos enfrentados manualmente - aquí puedes implementar la lógica que necesites)
        // Por ahora, crearemos partidos simples: equipo 1 vs equipo 2, equipo 3 vs equipo 4, etc.
        $stmt = $db->prepare("INSERT INTO partidos (torneo_id, fecha_fixture_id, zona_id, categoria_id, equipo_local_id, equipo_visitante_id) VALUES (?, ?, ?, ?, ?, ?)");
        
        for ($i = 0; $i < count($equipos_array); $i += 2) {
            if (isset($equipos_array[$i + 1])) {
                $local = $equipos_array[$i];
                $visitante = $equipos_array[$i + 1];
                
                $stmt->bind_param("iiiiii", $torneo_activo['id'], $fecha_fixture_id, $zona_id, $categoria_id, $local, $visitante);
                $stmt->execute();
            }
        }
        
        $mensaje = "Partidos creados exitosamente para esta fecha.";
        $tipo_mensaje = "success";
        auditLog('alta', 'fixture', 'Partidos manuales por fecha', 'Torneo ID ' . (int)$torneo_activo['id'] . ', zona ' . $zona_id . ', categoría ' . $categoria_id . ', fecha_fixture_id ' . $fecha_fixture_id);
    }
}

// Obtener zonas del torneo activo (sin división F)
$zonas = [];
if ($torneo_activo) {
    $result_zonas = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($zona = $result_zonas->fetch_assoc()) {
        $zonas[] = $zona;
    }
}

// Todos los torneos (para selector en Fechas de juego)
$todos_torneos = [];
$r_torneos = $db->query("SELECT * FROM torneos ORDER BY año DESC, id DESC");
if ($r_torneos) {
    while ($t = $r_torneos->fetch_assoc()) {
        $todos_torneos[] = $t;
    }
}

// Torneo seleccionado para la solapa "Fechas de juego": GET o activo
$torneo_fechas_juego = $torneo_activo;
$torneo_id_fechas_get = isset($_GET['torneo_id_fechas']) ? (int)$_GET['torneo_id_fechas'] : 0;
if ($torneo_id_fechas_get > 0) {
    foreach ($todos_torneos as $t) {
        if ((int)$t['id'] === $torneo_id_fechas_get) {
            $torneo_fechas_juego = $t;
            break;
        }
    }
}

// Zonas del torneo elegido para Fechas de juego
$zonas_fechas_juego = [];
if ($torneo_fechas_juego) {
    $r_zf = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_fechas_juego['id']} AND nombre != 'F' ORDER BY nombre");
    if ($r_zf) {
        while ($z = $r_zf->fetch_assoc()) {
            $zonas_fechas_juego[] = $z;
        }
    }
}

// Fechas del fixture para la solapa "Fechas de juego" (del torneo elegido)
$fechas_para_editar = [];
if ($torneo_fechas_juego && !empty($zonas_fechas_juego)) {
    $primer_zona_id = (int)$zonas_fechas_juego[0]['id'];
    $r_ff = $db->query("SELECT numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_fechas_juego['id']} AND zona_id = $primer_zona_id ORDER BY numero_fecha");
    if ($r_ff) {
        while ($row = $r_ff->fetch_assoc()) {
            $fechas_para_editar[] = ['numero_fecha' => (int)$row['numero_fecha'], 'fecha_partido' => $row['fecha_partido']];
        }
    }
}

// Obtener categorías
$categorias = [];
$result_categorias = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento DESC");
while ($cat = $result_categorias->fetch_assoc()) {
    $categorias[] = $cat;
}

// Obtener fechas del fixture
$fechas = [];
if ($torneo_activo && isset($_GET['zona_id'])) {
    $zona_filtro = intval($_GET['zona_id']);
    $result_fechas = $db->query("SELECT DISTINCT numero_fecha, fecha_partido, id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_filtro ORDER BY numero_fecha");
    while ($fecha = $result_fechas->fetch_assoc()) {
        $fechas[] = $fecha;
    }
}

// Obtener fixture completo para una división (si se solicita)
$fixture_completo = [];
$zona_fixture_completo = null;
if ($torneo_activo && isset($_GET['ver_fixture']) && isset($_GET['zona_fixture'])) {
    $zona_fixture_id = intval($_GET['zona_fixture']);
    $zona_fixture_completo = $db->query("SELECT * FROM zonas_torneo WHERE id = $zona_fixture_id AND torneo_id = {$torneo_activo['id']}")->fetch_assoc();
    
    if ($zona_fixture_completo) {
        // Obtener una categoría de referencia (todas las categorías tienen los mismos enfrentamientos)
        $cat_ref = $db->query("SELECT id FROM categorias WHERE activa = 1 ORDER BY año_nacimiento DESC LIMIT 1");
        $cat_id_ref = null;
        if ($cat_ref && $cat_ref->num_rows > 0) {
            $cat_id_ref = (int)$cat_ref->fetch_assoc()['id'];
        }
        
        if ($cat_id_ref) {
            // Obtener todas las fechas de esta división
            $fechas_fixture = $db->query("SELECT DISTINCT numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_fixture_id ORDER BY numero_fecha");
            
            while ($fecha_row = $fechas_fixture->fetch_assoc()) {
                $numero_fecha = $fecha_row['numero_fecha'];
                
                // Obtener todos los partidos de esta fecha
                $partidos_query = "SELECT DISTINCT p.equipo_local_id, p.equipo_visitante_id,
                                  el.numero_equipo as local_num, cl.nombre as local_nombre,
                                  ev.numero_equipo as visitante_num, cv.nombre as visitante_nombre
                                  FROM partidos p
                                  INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                                  INNER JOIN clubes cl ON el.club_id = cl.id
                                  INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                                  INNER JOIN clubes cv ON ev.club_id = cv.id
                                  INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
                                  WHERE p.torneo_id = {$torneo_activo['id']} 
                                  AND p.zona_id = $zona_fixture_id
                                  AND ff.numero_fecha = $numero_fecha
                                  AND p.categoria_id = $cat_id_ref
                                  ORDER BY el.numero_equipo, ev.numero_equipo";
                
                $partidos_result = $db->query($partidos_query);
                $partidos_fecha = [];
                if ($partidos_result) {
                    while ($partido = $partidos_result->fetch_assoc()) {
                        $partidos_fecha[] = $partido;
                    }
                }
                
                if (!empty($partidos_fecha)) {
                    $fixture_completo[$numero_fecha] = [
                        'fecha_partido' => $fecha_row['fecha_partido'],
                        'partidos' => $partidos_fecha
                    ];
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Fixture - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1>Fixture</h1>
            <a href="cargar_fixture.php" class="btn btn-success btn-lg">
                📥 Cargar Fixture Completo
            </a>
        </div>
        
        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">
                No hay torneo activo. Por favor, activa un torneo primero.
            </div>
        <?php else: ?>
            <!-- Menú de navegación -->
            <ul class="nav nav-tabs mb-4" id="fixtureTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo !isset($_GET['ver_fixture']) && !isset($_GET['fechas_juego']) ? 'active' : ''; ?>" id="gestion-tab" data-bs-toggle="tab" data-bs-target="#gestion" type="button" role="tab">
                        Gestión de Fechas
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo isset($_GET['fechas_juego']) ? 'active' : ''; ?>" id="fechas-juego-tab" data-bs-toggle="tab" data-bs-target="#fechas-juego" type="button" role="tab">
                        Fechas de juego
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo isset($_GET['ver_fixture']) ? 'active' : ''; ?>" id="completo-tab" data-bs-toggle="tab" data-bs-target="#completo" type="button" role="tab">
                        Ver Fixture Completo
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="fixtureTabsContent">
                <!-- Tab: Gestión de Fechas -->
                <div class="tab-pane fade <?php echo !isset($_GET['ver_fixture']) ? 'show active' : ''; ?>" id="gestion" role="tabpanel">
            <div class="row">
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5>Crear Nueva Fecha</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="crear_fecha" value="1">
                                <div class="mb-3">
                                    <label for="zona_id_fecha" class="form-label">División (dejar vacío para todas)</label>
                                    <select class="form-select" id="zona_id_fecha" name="zona_id">
                                        <option value="0">Todas las divisiones</option>
                                        <?php foreach ($zonas as $zona): ?>
                                            <option value="<?php echo $zona['id']; ?>">División <?php echo $zona['nombre']; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="numero_fecha" class="form-label">Número de Fecha</label>
                                    <input type="number" class="form-control" id="numero_fecha" name="numero_fecha" min="1" required>
                                </div>
                                <div class="mb-3">
                                    <label for="fecha_partido" class="form-label">Fecha del Partido</label>
                                    <input type="date" class="form-control" id="fecha_partido" name="fecha_partido">
                                </div>
                                <button type="submit" class="btn btn-primary">Crear Fecha</button>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5>Crear Partidos para Fecha</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST">
                                <input type="hidden" name="crear_partidos" value="1">
                                <div class="mb-3">
                                    <label for="zona_id_partido" class="form-label">División</label>
                                    <select class="form-select" id="zona_id_partido" name="zona_id" required>
                                        <option value="">Seleccionar...</option>
                                        <?php foreach ($zonas as $zona): ?>
                                            <option value="<?php echo $zona['id']; ?>">División <?php echo $zona['nombre']; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="categoria_id_partido" class="form-label">Categoría</label>
                                    <select class="form-select" id="categoria_id_partido" name="categoria_id" required>
                                        <option value="">Seleccionar...</option>
                                        <?php foreach ($categorias as $cat): ?>
                                            <option value="<?php echo $cat['id']; ?>"><?php echo $cat['nombre']; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="fecha_id_partido" class="form-label">Fecha del Fixture</label>
                                    <select class="form-select" id="fecha_id_partido" name="fecha_id" required>
                                        <option value="">Primero selecciona una división</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary">Crear Partidos</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5>Fechas Creadas</h5>
                </div>
                <div class="card-body">
                    <form method="GET" class="mb-3">
                        <div class="row">
                            <div class="col-md-4">
                                <select class="form-select" name="zona_id" onchange="this.form.submit()">
                                    <option value="">Seleccionar división...</option>
                                    <?php foreach ($zonas as $zona): ?>
                                        <option value="<?php echo $zona['id']; ?>" <?php echo (isset($_GET['zona_id']) && $_GET['zona_id'] == $zona['id']) ? 'selected' : ''; ?>>
                                            División <?php echo $zona['nombre']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                    </select>
                            </div>
                        </div>
                    </form>

                    <?php if (!empty($fechas)): ?>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Número</th>
                                        <th>Fecha</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($fechas as $fecha): ?>
                                        <tr>
                                            <td>Fecha <?php echo $fecha['numero_fecha']; ?></td>
                                            <td><?php echo $fecha['fecha_partido'] ? date('d/m/Y', strtotime($fecha['fecha_partido'])) : 'Sin fecha'; ?></td>
                                            <td>
                                                <a href="resultados.php?zona_id=<?php echo $_GET['zona_id']; ?>&fecha_id=<?php echo $fecha['numero_fecha']; ?>" class="btn btn-sm btn-primary">Ver Partidos</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">Selecciona una división para ver las fechas creadas.</p>
                    <?php endif; ?>
                </div>
            </div>
                </div>

                <!-- Tab: Fechas de juego -->
                <div class="tab-pane fade <?php echo isset($_GET['fechas_juego']) ? 'show active' : ''; ?>" id="fechas-juego" role="tabpanel">
                    <div class="card">
                        <div class="card-header">
                            <h5>Modificar fecha de juego de cada fecha</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" class="mb-4">
                                <input type="hidden" name="fechas_juego" value="1">
                                <label class="form-label">Torneo</label>
                                <select name="torneo_id_fechas" class="form-select" style="max-width: 280px;" onchange="this.form.submit()">
                                    <?php foreach ($todos_torneos as $t): ?>
                                        <option value="<?php echo (int)$t['id']; ?>" <?php echo ($torneo_fechas_juego && (int)$torneo_fechas_juego['id'] === (int)$t['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                            <?php if (empty($torneo_fechas_juego)): ?>
                                <p class="text-muted mb-0">No hay torneos. Creá uno desde <a href="torneos.php">Torneos</a>.</p>
                            <?php elseif (empty($fechas_para_editar)): ?>
                                <p class="text-muted mb-0">No hay fechas cargadas en el fixture para este torneo. Cargá el fixture desde <a href="cargar_fixture.php">«Cargar fixture completo»</a> y volvé acá.</p>
                            <?php else: ?>
                                <form method="POST" class="mb-4">
                                    <input type="hidden" name="actualizar_fechas_juego" value="1">
                                    <input type="hidden" name="torneo_id_fechas" value="<?php echo (int)$torneo_fechas_juego['id']; ?>">
                                    <div class="row mb-4">
                                        <div class="col-md-6">
                                            <label class="form-label">División (si no usás «todas»)</label>
                                            <select name="zona_id_fechas" class="form-select">
                                                <?php foreach ($zonas_fechas_juego as $z): ?>
                                                    <option value="<?php echo $z['id']; ?>">División <?php echo htmlspecialchars($z['nombre']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6 d-flex align-items-end">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="aplicar_todas_divisiones" id="aplicar_todas_divisiones" value="1" checked>
                                                <label class="form-check-label" for="aplicar_todas_divisiones">
                                                    <strong>La misma fecha de juego para todas las divisiones del torneo</strong>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    <p class="text-muted small">Si marcás la opción anterior, al guardar se aplicará la fecha de juego a todas las divisiones (A–E) para cada número de fecha. Así la cargás una sola vez.</p>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Nº Fecha</th>
                                                    <th>Fecha de juego</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($fechas_para_editar as $f): ?>
                                                    <tr>
                                                        <td class="align-middle"><strong>Fecha <?php echo $f['numero_fecha']; ?></strong></td>
                                                        <td>
                                                            <input type="date" class="form-control form-control-sm" name="fecha_partido[<?php echo $f['numero_fecha']; ?>]" value="<?php echo $f['fecha_partido'] ? date('Y-m-d', strtotime($f['fecha_partido'])) : ''; ?>">
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Guardar fechas de juego</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab: Ver Fixture Completo -->
                <div class="tab-pane fade <?php echo isset($_GET['ver_fixture']) ? 'show active' : ''; ?>" id="completo" role="tabpanel">
                    <div class="card">
                        <div class="card-header">
                            <h5>Fixture Completo por División</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" class="mb-4">
                                <input type="hidden" name="ver_fixture" value="1">
                                <div class="row">
                                    <div class="col-md-4">
                                        <label for="zona_fixture" class="form-label">Seleccionar División</label>
                                        <select class="form-select" id="zona_fixture" name="zona_fixture" required onchange="this.form.submit()">
                                            <option value="">Seleccionar división...</option>
                                            <?php foreach ($zonas as $zona): ?>
                                                <option value="<?php echo $zona['id']; ?>" <?php echo (isset($_GET['zona_fixture']) && $_GET['zona_fixture'] == $zona['id']) ? 'selected' : ''; ?>>
                                                    División <?php echo $zona['nombre']; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </form>

                            <?php if ($zona_fixture_completo && !empty($fixture_completo)): ?>
                                <div class="mb-4">
                                    <h4>División <?php echo htmlspecialchars($zona_fixture_completo['nombre']); ?></h4>
                                    <p class="text-muted">Total de fechas: <?php echo count($fixture_completo); ?></p>
                                </div>

                                <style>
                                    .fecha-card {
                                        height: 100%;
                                        transition: transform 0.2s, box-shadow 0.2s;
                                    }
                                    .fecha-card:hover {
                                        transform: translateY(-2px);
                                        box-shadow: 0 4px 8px rgba(0,0,0,0.15);
                                    }
                                    .fecha-header {
                                        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                                        color: white;
                                        padding: 0.75rem 1rem;
                                        border-radius: 0.375rem 0.375rem 0 0;
                                    }
                                    .partido-item {
                                        padding: 0.6rem 0.5rem;
                                        border-bottom: 1px solid #e9ecef;
                                        font-size: 0.85rem;
                                        transition: background-color 0.2s;
                                    }
                                    .partido-item:hover {
                                        background-color: #f8f9fa;
                                    }
                                    .partido-item:last-child {
                                        border-bottom: none;
                                    }
                                    .equipo-nombre {
                                        font-weight: 600;
                                        color: #212529;
                                        line-height: 1.3;
                                    }
                                    @media (max-width: 576px) {
                                        .partido-item {
                                            font-size: 0.8rem;
                                            padding: 0.5rem;
                                        }
                                        .equipo-nombre {
                                            font-size: 0.85rem;
                                        }
                                    }
                                </style>

                                <div class="row g-3">
                                    <?php foreach ($fixture_completo as $numero_fecha => $fecha_data): ?>
                                        <div class="col-xxl-2 col-xl-3 col-lg-4 col-md-6 col-sm-12">
                                            <div class="card fecha-card shadow-sm">
                                                <div class="fecha-header">
                                                    <h6 class="mb-0"><strong>Fecha <?php echo $numero_fecha; ?></strong></h6>
                                                    <?php if ($fecha_data['fecha_partido']): ?>
                                                        <small class="d-block mt-1 opacity-75"><?php echo date('d/m/Y', strtotime($fecha_data['fecha_partido'])); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="card-body p-2">
                                                    <?php foreach ($fecha_data['partidos'] as $idx => $partido): ?>
                                                        <div class="partido-item">
                                                            <div class="d-flex align-items-center justify-content-between">
                                                                <div class="flex-grow-1">
                                                                    <div class="equipo-nombre"><?php echo htmlspecialchars($partido['local_nombre']); ?></div>
                                                                </div>
                                                                <div class="mx-2 text-muted fw-bold">vs</div>
                                                                <div class="flex-grow-1 text-end">
                                                                    <div class="equipo-nombre"><?php echo htmlspecialchars($partido['visitante_nombre']); ?></div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif ($zona_fixture_completo && empty($fixture_completo)): ?>
                                <div class="alert alert-warning">
                                    No hay partidos cargados para la División <?php echo htmlspecialchars($zona_fixture_completo['nombre']); ?>.
                                    <br>Primero debes cargar el fixture desde <a href="cargar_fixture.php">«Cargar fixture completo»</a>.
                                </div>
                            <?php else: ?>
                                <div class="alert alert-info">
                                    Selecciona una división para ver su fixture completo.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Cargar fechas cuando se selecciona una zona
        document.getElementById('zona_id_partido').addEventListener('change', function() {
            const zonaId = this.value;
            const fechaSelect = document.getElementById('fecha_id_partido');
            
            if (zonaId) {
                // Recargar página con zona seleccionada para obtener fechas
                window.location.href = 'fixture.php?zona_id=' + zonaId;
            }
        });
        
        // Si hay zona seleccionada en GET, cargar fechas en el select
        <?php if (isset($_GET['zona_id']) && !empty($fechas)): ?>
            const fechaSelect = document.getElementById('fecha_id_partido');
            fechaSelect.innerHTML = '<option value="">Seleccionar...</option>';
            <?php foreach ($fechas as $fecha): ?>
                fechaSelect.innerHTML += '<option value="<?php echo $fecha['id']; ?>">Fecha <?php echo $fecha['numero_fecha']; ?></option>';
            <?php endforeach; ?>
        <?php endif; ?>
    </script>
</body>
</html>
