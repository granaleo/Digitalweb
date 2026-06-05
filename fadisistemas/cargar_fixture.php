<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

// Solo admin puede cargar fixture
requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Obtener torneo activo
$torneo_activo = null;
$query_torneo = "SELECT * FROM torneos WHERE activo = 1 LIMIT 1";
$result_torneo = $db->query($query_torneo);
if ($result_torneo && $result_torneo->num_rows > 0) {
    $torneo_activo = $result_torneo->fetch_assoc();
}

// Procesar carga del fixture
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cargar_fixture'])) {
    if (!$torneo_activo) {
        $mensaje = "No hay torneo activo. Por favor, activa un torneo primero.";
        $tipo_mensaje = "danger";
    } else {
        $zona_id = intval($_POST['zona_id'] ?? 0);
        $cargar_todas_zonas = isset($_POST['todas_zonas']) && $_POST['todas_zonas'] == '1';
        $recargar_fixture = isset($_POST['recargar_fixture']) && $_POST['recargar_fixture'] == '1';
        
        try {
            $db->getConnection()->autocommit(FALSE); // Iniciar transacción
            
            // Obtener zonas a procesar
            $zonas_procesar = [];
            if ($cargar_todas_zonas) {
                $result_zonas = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
                while ($zona = $result_zonas->fetch_assoc()) {
                    $zonas_procesar[] = $zona;
                }
            } else {
                $result_zona = $db->query("SELECT id, nombre FROM zonas_torneo WHERE id = $zona_id AND torneo_id = {$torneo_activo['id']}");
                if ($zona = $result_zona->fetch_assoc()) {
                    $zonas_procesar[] = $zona;
                }
            }
            
            if (empty($zonas_procesar)) {
                throw new Exception("No se encontraron divisiones para procesar.");
            }
            
            // Obtener todas las categorías
            $categorias = [];
            $result_categorias = $db->query("SELECT id FROM categorias WHERE activa = 1 ORDER BY año_nacimiento DESC");
            while ($cat = $result_categorias->fetch_assoc()) {
                $categorias[] = $cat['id'];
            }
            
            $total_partidos = 0;
            
            foreach ($zonas_procesar as $zona) {
                $zona_actual_id = $zona['id'];
                
                // Obtener equipos de la zona ordenados por numero_equipo
                $equipos_map = [];
                $result_equipos = $db->query("SELECT id, numero_equipo FROM equipos_torneo WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_actual_id ORDER BY numero_equipo");
                while ($equipo = $result_equipos->fetch_assoc()) {
                    $equipos_map[$equipo['numero_equipo']] = $equipo['id'];
                }
                
                $cant_equipos = count($equipos_map);
                // Buscar plantilla por cantidad de equipos (18 o 20)
                $res_plantilla = $db->query("SELECT id, cantidad_fechas FROM plantillas_fixture WHERE cantidad_equipos = $cant_equipos LIMIT 1");
                if (!$res_plantilla || $res_plantilla->num_rows === 0) {
                    throw new Exception("La división {$zona['nombre']} tiene $cant_equipos equipos. No existe una plantilla de fixture para $cant_equipos equipos. Cargue la plantilla en «Plantillas de fixture».");
                }
                $plantilla = $res_plantilla->fetch_assoc();
                $plantilla_id = (int)$plantilla['id'];
                $cantidad_fechas = (int)$plantilla['cantidad_fechas'];
                
                // Determinar rango de fechas según tipo_fixture_20 del torneo (solo para 20 equipos)
                $fecha_inicio = 1;
                $fecha_fin = $cantidad_fechas;
                if ($cant_equipos == 20 && isset($torneo_activo['tipo_fixture_20'])) {
                    $tipo_fixture = $torneo_activo['tipo_fixture_20'];
                    if ($tipo_fixture == 'apertura') {
                        $fecha_inicio = 1;
                        $fecha_fin = 19;
                    } elseif ($tipo_fixture == 'clausura') {
                        $fecha_inicio = 20;
                        $fecha_fin = 38;
                    }
                    // 'completo' usa todas las fechas (1-38)
                }
                
                $fechas_a_cargar = $fecha_fin - $fecha_inicio + 1;
                $esperado = ($cant_equipos == 18) ? 153 : ($fechas_a_cargar * 10);
                
                // Verificar que la plantilla tenga suficientes partidos para el rango seleccionado
                $num_partidos_plantilla = (int)$db->query("SELECT COUNT(*) AS n FROM plantillas_fixture_detalle WHERE plantilla_id = $plantilla_id AND numero_fecha >= $fecha_inicio AND numero_fecha <= $fecha_fin")->fetch_assoc()['n'];
                if ($num_partidos_plantilla < $esperado) {
                    throw new Exception("La plantilla de $cant_equipos equipos no tiene suficientes partidos para el rango seleccionado (Fechas $fecha_inicio-$fecha_fin). Tiene $num_partidos_plantilla partidos, se necesitan $esperado.");
                }
                
                // Crear las fechas del fixture según el rango seleccionado
                for ($fecha = $fecha_inicio; $fecha <= $fecha_fin; $fecha++) {
                    // Verificar si la fecha ya existe
                    $check_fecha = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_actual_id AND numero_fecha = $fecha");
                    
                    if ($check_fecha->num_rows == 0) {
                        $stmt_fecha = $db->prepare("INSERT INTO fechas_fixture (torneo_id, zona_id, numero_fecha) VALUES (?, ?, ?)");
                        $stmt_fecha->bind_param("iii", $torneo_activo['id'], $zona_actual_id, $fecha);
                        $stmt_fecha->execute();
                    }
                    
                    // Obtener el ID de la fecha
                    $result_fecha_id = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_actual_id AND numero_fecha = $fecha");
                    $fecha_fixture_id = $result_fecha_id->fetch_assoc()['id'];
                    
                    // Si se solicita recargar, eliminar partidos existentes de esta fecha (solo si no tienen resultados cargados)
                    if ($recargar_fixture) {
                        $db->query("DELETE FROM partidos WHERE torneo_id = {$torneo_activo['id']} AND fecha_fixture_id = $fecha_fixture_id AND zona_id = $zona_actual_id AND jugado = 0");
                    }
                    
                    // Partidos según plantilla guardada en BD
                    $partidos_fecha = obtenerPartidosFechaDesdePlantilla($db, $plantilla_id, $fecha);
                    
                    // Crear partidos para cada categoría
                    foreach ($categorias as $categoria_id) {
                        foreach ($partidos_fecha as $partido) {
                            $local_num = $partido['local'];
                            $visitante_num = $partido['visitante'];
                            
                            if (!isset($equipos_map[$local_num]) || !isset($equipos_map[$visitante_num])) {
                                continue;
                            }
                            
                            $equipo_local_id = $equipos_map[$local_num];
                            $equipo_visitante_id = $equipos_map[$visitante_num];
                            
                            // Verificar si el partido ya existe
                            $check_partido = $db->query("SELECT id FROM partidos WHERE torneo_id = {$torneo_activo['id']} AND fecha_fixture_id = $fecha_fixture_id AND categoria_id = $categoria_id AND equipo_local_id = $equipo_local_id AND equipo_visitante_id = $equipo_visitante_id");
                            
                            if ($check_partido->num_rows == 0) {
                                $stmt_partido = $db->prepare("INSERT INTO partidos (torneo_id, fecha_fixture_id, zona_id, categoria_id, equipo_local_id, equipo_visitante_id) VALUES (?, ?, ?, ?, ?, ?)");
                                $stmt_partido->bind_param("iiiiii", $torneo_activo['id'], $fecha_fixture_id, $zona_actual_id, $categoria_id, $equipo_local_id, $equipo_visitante_id);
                                $stmt_partido->execute();
                                $total_partidos++;
                            }
                        }
                    }
                }
            }
            
            $db->getConnection()->commit();
            $zonas_nom = implode(', ', array_map(function($z) { return 'Div ' . $z['nombre']; }, $zonas_procesar));
            auditLog('alta', 'fixture', "Torneo {$torneo_activo['nombre']}", "$total_partidos partidos - $zonas_nom" . ($recargar_fixture ? ' (recargado)' : ''));
            $info_fechas = "";
            if ($torneo_activo['equipos_por_division'] == 20 && isset($torneo_activo['tipo_fixture_20'])) {
                $tipo = $torneo_activo['tipo_fixture_20'];
                if ($tipo == 'apertura') {
                    $info_fechas = " (Fechas 1-19)";
                } elseif ($tipo == 'clausura') {
                    $info_fechas = " (Fechas 20-38)";
                } else {
                    $info_fechas = " (Fechas 1-38 - Completo)";
                }
            }
            $mensaje = "Fixture cargado exitosamente. Se crearon " . number_format($total_partidos) . " partidos" . $info_fechas . ".";
            $tipo_mensaje = "success";
            
        } catch (Exception $e) {
            $db->getConnection()->rollback();
            $mensaje = "Error al cargar el fixture: " . $e->getMessage();
            $tipo_mensaje = "danger";
        } finally {
            $db->getConnection()->autocommit(TRUE);
        }
    }
}

/**
 * Función que retorna los partidos de una fecha específica según el fixture proporcionado
 */
function obtenerPartidosFecha($fecha) {
    // Fixture completo basado en la tabla proporcionada
    $fixture = [
        1 => [
            ['local' => 1, 'visitante' => 18],
            ['local' => 2, 'visitante' => 17],
            ['local' => 3, 'visitante' => 16],
            ['local' => 4, 'visitante' => 15],
            ['local' => 5, 'visitante' => 14],
            ['local' => 6, 'visitante' => 13],
            ['local' => 7, 'visitante' => 12],
            ['local' => 8, 'visitante' => 11],
            ['local' => 9, 'visitante' => 10],
        ],
        2 => [
            ['local' => 18, 'visitante' => 10],
            ['local' => 11, 'visitante' => 9],
            ['local' => 12, 'visitante' => 8],
            ['local' => 13, 'visitante' => 7],
            ['local' => 14, 'visitante' => 6],
            ['local' => 15, 'visitante' => 5],
            ['local' => 16, 'visitante' => 4],
            ['local' => 17, 'visitante' => 3],
            ['local' => 1, 'visitante' => 2],
        ],
        3 => [
            ['local' => 2, 'visitante' => 18],
            ['local' => 3, 'visitante' => 1],
            ['local' => 4, 'visitante' => 17],
            ['local' => 5, 'visitante' => 16],
            ['local' => 6, 'visitante' => 15],
            ['local' => 7, 'visitante' => 14],
            ['local' => 8, 'visitante' => 13],
            ['local' => 9, 'visitante' => 12],
            ['local' => 10, 'visitante' => 11],
        ],
        4 => [
            ['local' => 18, 'visitante' => 11],
            ['local' => 12, 'visitante' => 10],
            ['local' => 13, 'visitante' => 9],
            ['local' => 14, 'visitante' => 8],
            ['local' => 15, 'visitante' => 7],
            ['local' => 16, 'visitante' => 6],
            ['local' => 17, 'visitante' => 5],
            ['local' => 1, 'visitante' => 4],
            ['local' => 2, 'visitante' => 3],
        ],
        5 => [
            ['local' => 3, 'visitante' => 18],
            ['local' => 4, 'visitante' => 2],
            ['local' => 5, 'visitante' => 1],
            ['local' => 6, 'visitante' => 17],
            ['local' => 7, 'visitante' => 16],
            ['local' => 8, 'visitante' => 15],
            ['local' => 9, 'visitante' => 14],
            ['local' => 10, 'visitante' => 13],
            ['local' => 11, 'visitante' => 12],
        ],
        6 => [
            ['local' => 18, 'visitante' => 12],
            ['local' => 13, 'visitante' => 11],
            ['local' => 14, 'visitante' => 10],
            ['local' => 15, 'visitante' => 9],
            ['local' => 16, 'visitante' => 8],
            ['local' => 17, 'visitante' => 7],
            ['local' => 1, 'visitante' => 6],
            ['local' => 2, 'visitante' => 5],
            ['local' => 3, 'visitante' => 4],
        ],
        7 => [
            ['local' => 4, 'visitante' => 18],
            ['local' => 5, 'visitante' => 3],
            ['local' => 6, 'visitante' => 2],
            ['local' => 7, 'visitante' => 1],
            ['local' => 8, 'visitante' => 17],
            ['local' => 9, 'visitante' => 16],
            ['local' => 10, 'visitante' => 15],
            ['local' => 11, 'visitante' => 14],
            ['local' => 12, 'visitante' => 13],
        ],
        8 => [
            ['local' => 18, 'visitante' => 13],
            ['local' => 14, 'visitante' => 12],
            ['local' => 15, 'visitante' => 11],
            ['local' => 16, 'visitante' => 10],
            ['local' => 17, 'visitante' => 9],
            ['local' => 1, 'visitante' => 8],
            ['local' => 2, 'visitante' => 7],
            ['local' => 3, 'visitante' => 6],
            ['local' => 4, 'visitante' => 5],
        ],
        9 => [
            ['local' => 5, 'visitante' => 18],
            ['local' => 6, 'visitante' => 4],
            ['local' => 7, 'visitante' => 3],
            ['local' => 8, 'visitante' => 2],
            ['local' => 9, 'visitante' => 1],
            ['local' => 10, 'visitante' => 17],
            ['local' => 11, 'visitante' => 16],
            ['local' => 12, 'visitante' => 15],
            ['local' => 13, 'visitante' => 14],
        ],
        10 => [
            ['local' => 18, 'visitante' => 14],
            ['local' => 15, 'visitante' => 13],
            ['local' => 16, 'visitante' => 12],
            ['local' => 17, 'visitante' => 11],
            ['local' => 1, 'visitante' => 10],
            ['local' => 2, 'visitante' => 9],
            ['local' => 3, 'visitante' => 8],
            ['local' => 4, 'visitante' => 7],
            ['local' => 5, 'visitante' => 6],
        ],
        11 => [
            ['local' => 6, 'visitante' => 18],
            ['local' => 7, 'visitante' => 5],
            ['local' => 8, 'visitante' => 4],
            ['local' => 9, 'visitante' => 3],
            ['local' => 10, 'visitante' => 2],
            ['local' => 11, 'visitante' => 1],
            ['local' => 12, 'visitante' => 17],
            ['local' => 13, 'visitante' => 16],
            ['local' => 14, 'visitante' => 15],
        ],
        12 => [
            ['local' => 18, 'visitante' => 15],
            ['local' => 16, 'visitante' => 14],
            ['local' => 17, 'visitante' => 13],
            ['local' => 1, 'visitante' => 12],
            ['local' => 2, 'visitante' => 11],
            ['local' => 3, 'visitante' => 10],
            ['local' => 4, 'visitante' => 9],
            ['local' => 5, 'visitante' => 8],
            ['local' => 6, 'visitante' => 7],
        ],
        13 => [
            ['local' => 7, 'visitante' => 18],
            ['local' => 8, 'visitante' => 6],
            ['local' => 9, 'visitante' => 5],
            ['local' => 10, 'visitante' => 4],
            ['local' => 11, 'visitante' => 3],
            ['local' => 12, 'visitante' => 2],
            ['local' => 13, 'visitante' => 1],
            ['local' => 14, 'visitante' => 17],
            ['local' => 15, 'visitante' => 16],
        ],
        14 => [
            ['local' => 18, 'visitante' => 16],
            ['local' => 17, 'visitante' => 15],
            ['local' => 1, 'visitante' => 14],
            ['local' => 2, 'visitante' => 13],
            ['local' => 3, 'visitante' => 12],
            ['local' => 4, 'visitante' => 11],
            ['local' => 5, 'visitante' => 10],
            ['local' => 6, 'visitante' => 9],
            ['local' => 7, 'visitante' => 8],
        ],
        15 => [
            ['local' => 8, 'visitante' => 18],
            ['local' => 9, 'visitante' => 7],
            ['local' => 10, 'visitante' => 6],
            ['local' => 11, 'visitante' => 5],
            ['local' => 12, 'visitante' => 4],
            ['local' => 13, 'visitante' => 3],
            ['local' => 14, 'visitante' => 2],
            ['local' => 15, 'visitante' => 1],
            ['local' => 16, 'visitante' => 17],
        ],
        16 => [
            ['local' => 18, 'visitante' => 17],
            ['local' => 1, 'visitante' => 16],
            ['local' => 2, 'visitante' => 15],
            ['local' => 3, 'visitante' => 14],
            ['local' => 4, 'visitante' => 13],
            ['local' => 5, 'visitante' => 12],
            ['local' => 6, 'visitante' => 11],
            ['local' => 7, 'visitante' => 10],
            ['local' => 8, 'visitante' => 9],
        ],
        17 => [
            ['local' => 9, 'visitante' => 18],
            ['local' => 10, 'visitante' => 8],
            ['local' => 11, 'visitante' => 7],
            ['local' => 12, 'visitante' => 6],
            ['local' => 13, 'visitante' => 5],
            ['local' => 14, 'visitante' => 4],
            ['local' => 15, 'visitante' => 3],
            ['local' => 16, 'visitante' => 2],
            ['local' => 17, 'visitante' => 1],
        ],
    ];
    
    return isset($fixture[$fecha]) ? $fixture[$fecha] : [];
}

/**
 * Obtiene los partidos de una fecha desde la plantilla guardada en BD
 */
function obtenerPartidosFechaDesdePlantilla($db, $plantilla_id, $numero_fecha) {
    $plantilla_id = (int)$plantilla_id;
    $numero_fecha = (int)$numero_fecha;
    $r = $db->query("SELECT local, visitante FROM plantillas_fixture_detalle WHERE plantilla_id = $plantilla_id AND numero_fecha = $numero_fecha ORDER BY id");
    $partidos = [];
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $partidos[] = ['local' => (int)$row['local'], 'visitante' => (int)$row['visitante']];
        }
    }
    return $partidos;
}

// Obtener zonas del torneo activo
$zonas = [];
if ($torneo_activo) {
    $result_zonas = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($zona = $result_zonas->fetch_assoc()) {
        $zonas[] = $zona;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Cargar Fixture - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Cargar Fixture Completo</h1>
        
        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">
                No hay torneo activo. Por favor, activa un torneo primero desde la sección <a href="torneos.php">Torneos</a>.
            </div>
        <?php else: ?>
            <div class="alert alert-info">
                <strong>Torneo Activo:</strong> <?php echo htmlspecialchars($torneo_activo['nombre']); ?> (<?php echo $torneo_activo['año']; ?>)
                <?php if ($torneo_activo['equipos_por_division'] == 20 && isset($torneo_activo['tipo_fixture_20'])): 
                    $tipo = $torneo_activo['tipo_fixture_20'];
                    $tipo_texto = $tipo == 'apertura' ? 'Apertura (Fechas 1-19)' : ($tipo == 'clausura' ? 'Clausura (Fechas 20-38)' : 'Completo (Fechas 1-38)');
                ?>
                    <br><small><strong>Tipo de fixture:</strong> <?php echo $tipo_texto; ?></small>
                <?php endif; ?>
            </div>

            <div class="card">
                <div class="card-header bg-warning text-dark">
                    <h5>⚠️ Cargar Fixture Completo</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted">
                        Este proceso usa la <strong>plantilla de fixture</strong> según la cantidad de equipos de cada división:
                        <strong>18 equipos</strong> → 17 fechas, 9 partidos/fecha; 
                        <strong>20 equipos</strong> → según el tipo seleccionado al crear el torneo:
                        <strong>Completo</strong> (38 fechas), <strong>Apertura</strong> (1-19) o <strong>Clausura</strong> (20-38), 10 partidos/fecha.
                        Configure las plantillas en <a href="plantillas_fixture.php">Plantillas de fixture</a>.
                    </p>
                    <p class="text-danger">
                        <strong>Advertencia:</strong> Si ya existen partidos para las fechas seleccionadas, estos serán omitidos para evitar duplicados.
                        Si marcás "Recargar fixture con nueva plantilla", se eliminarán los partidos sin resultados y se recrearán según la plantilla actual.
                    </p>
                    
                    <form method="POST" id="formCargarFixture">
                        <input type="hidden" name="cargar_fixture" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label">Seleccionar División</label>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="todas_zonas" id="todas_zonas" value="1" checked onchange="toggleZonaSelect()">
                                <label class="form-check-label" for="todas_zonas">
                                    <strong>Todas las divisiones</strong> (A, B, C, D, E)
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="todas_zonas" id="zona_especifica" value="0" onchange="toggleZonaSelect()">
                                <label class="form-check-label" for="zona_especifica">
                                    División específica
                                </label>
                            </div>
                        </div>
                        
                        <div class="mb-3" id="zona_select_container" style="display: none;">
                            <label for="zona_id" class="form-label">División</label>
                            <select class="form-select" id="zona_id" name="zona_id">
                                <option value="0">Seleccionar...</option>
                                <?php foreach ($zonas as $zona): ?>
                                    <option value="<?php echo $zona['id']; ?>">División <?php echo $zona['nombre']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="recargar_fixture" id="recargar_fixture" value="1">
                                <label class="form-check-label" for="recargar_fixture">
                                    <strong>Recargar fixture con nueva plantilla</strong> (elimina partidos sin resultados y los recrea según la plantilla actual)
                                </label>
                            </div>
                        </div>
                        
                        <div class="alert alert-warning">
                            <strong>El proceso puede tardar varios minutos</strong> dependiendo de la cantidad de zonas y categorías.
                            Por favor, no cierres esta página hasta que se complete.
                        </div>
                        
                        <button type="submit" class="btn btn-primary btn-lg" onclick="return confirm('¿Estás seguro de cargar el fixture completo? Este proceso puede tardar varios minutos.');">
                            Cargar Fixture Completo
                        </button>
                        <a href="fixture.php" class="btn btn-secondary btn-lg">Cancelar</a>
                    </form>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header">
                    <h5>Información del Fixture</h5>
                </div>
                <div class="card-body">
                    <ul>
                        <li><strong>18 equipos:</strong> 17 fechas, 9 partidos/fecha → 153 partidos por categoría</li>
                        <li><strong>20 equipos - Completo:</strong> 38 fechas, 10 partidos/fecha → 380 partidos por categoría</li>
                        <li><strong>20 equipos - Apertura:</strong> Fechas 1-19, 10 partidos/fecha → 190 partidos por categoría</li>
                        <li><strong>20 equipos - Clausura:</strong> Fechas 20-38, 10 partidos/fecha → 190 partidos por categoría</li>
                        <li><strong>Categorías:</strong> 8 categorías (2013-2020)</li>
                        <li><strong>Total por división (8 categorías):</strong> 18 eq. → 1.224 partidos; 20 eq. completo → 3.040 partidos; 20 eq. apertura/clausura → 1.520 partidos</li>
                    </ul>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleZonaSelect() {
            const todasZonas = document.getElementById('todas_zonas').checked;
            const zonaSelectContainer = document.getElementById('zona_select_container');
            const zonaSelect = document.getElementById('zona_id');
            
            if (todasZonas) {
                zonaSelectContainer.style.display = 'none';
                zonaSelect.value = '0';
            } else {
                zonaSelectContainer.style.display = 'block';
            }
        }
    </script>
</body>
</html>
