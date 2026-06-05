<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';

// Solo admin puede gestionar torneos
requireNivel('admin');

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Asegurar que existe la columna principal (torneo predeterminado) ANTES de procesar acciones
$col_principal = $db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if (!$col_principal || $col_principal->num_rows === 0) {
    @$db->query("ALTER TABLE torneos ADD COLUMN principal TINYINT(1) NOT NULL DEFAULT 0");
}
$mostrar_preview_copiar = false;
$preview_divisiones = [];
$preview_nombre = $preview_año = $preview_fecha_inicio = $preview_fecha_fin = '';
$preview_torneo_origen_id = 0;
$preview_origen_nombre = '';

/**
 * Función auxiliar para obtener partidos de una fecha desde la plantilla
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

/**
 * Carga el fixture automáticamente para un torneo recién creado
 */
function cargarFixtureAutomatico($db, $torneo_id, $equipos_por_division, $tipo_fixture_20) {
    try {
        $db->getConnection()->autocommit(FALSE);
        
        // Obtener todas las zonas del torneo
        $zonas_procesar = [];
        $result_zonas = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
        while ($zona = $result_zonas->fetch_assoc()) {
            $zonas_procesar[] = $zona;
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
            $result_equipos = $db->query("SELECT id, numero_equipo FROM equipos_torneo WHERE torneo_id = $torneo_id AND zona_id = $zona_actual_id ORDER BY numero_equipo");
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
            if ($cant_equipos == 20 && $tipo_fixture_20) {
                if ($tipo_fixture_20 == 'apertura') {
                    $fecha_inicio = 1;
                    $fecha_fin = 19;
                } elseif ($tipo_fixture_20 == 'clausura') {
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
                $check_fecha = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_actual_id AND numero_fecha = $fecha");
                
                if ($check_fecha->num_rows == 0) {
                    $stmt_fecha = $db->prepare("INSERT INTO fechas_fixture (torneo_id, zona_id, numero_fecha) VALUES (?, ?, ?)");
                    $stmt_fecha->bind_param("iii", $torneo_id, $zona_actual_id, $fecha);
                    $stmt_fecha->execute();
                }
                
                // Obtener el ID de la fecha
                $result_fecha_id = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_actual_id AND numero_fecha = $fecha");
                $fecha_fixture_id = $result_fecha_id->fetch_assoc()['id'];
                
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
                        $check_partido = $db->query("SELECT id FROM partidos WHERE torneo_id = $torneo_id AND fecha_fixture_id = $fecha_fixture_id AND categoria_id = $categoria_id AND equipo_local_id = $equipo_local_id AND equipo_visitante_id = $equipo_visitante_id");
                        
                        if ($check_partido->num_rows == 0) {
                            $stmt_partido = $db->prepare("INSERT INTO partidos (torneo_id, fecha_fixture_id, zona_id, categoria_id, equipo_local_id, equipo_visitante_id) VALUES (?, ?, ?, ?, ?, ?)");
                            $stmt_partido->bind_param("iiiiii", $torneo_id, $fecha_fixture_id, $zona_actual_id, $categoria_id, $equipo_local_id, $equipo_visitante_id);
                            $stmt_partido->execute();
                            $total_partidos++;
                        }
                    }
                }
            }
        }
        
        $db->getConnection()->commit();
        return ['success' => true, 'total_partidos' => $total_partidos];
    } catch (Exception $e) {
        $db->getConnection()->rollback();
        return ['success' => false, 'error' => $e->getMessage()];
    } finally {
        $db->getConnection()->autocommit(TRUE);
    }
}

// Procesar acciones
$accion = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) ? $_POST['accion'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    if ($accion === 'crear_torneo') {
        $nombre = $db->escape($_POST['nombre'] ?? '');
        $año = intval($_POST['año'] ?? date('Y'));
        $fecha_inicio = $_POST['fecha_inicio'] ?? null;
        $fecha_fin = $_POST['fecha_fin'] ?? null;
        $tipo_torneo = $_POST['tipo_torneo'] ?? 'liga'; // 'liga' (por defecto) o 'copa'

        // -----------------------------------------------------------------
        // NUEVO: creación de torneo de Copa (X clubes), sin fixture automático
        // -----------------------------------------------------------------
        if ($tipo_torneo === 'copa') {
            $cantidad_copa = (int)($_POST['cantidad_copa'] ?? 0);
            $nombre_zona_copa = trim($_POST['nombre_zona_copa'] ?? 'Copa');

            $validos_copa = [4, 8, 16, 32, 64, 128];
            if (!in_array($cantidad_copa, $validos_copa, true)) {
                $mensaje = "Cantidad de clubes para la copa no válida. Usá un número como 4, 8, 16, 32, 64 o 128.";
                $tipo_mensaje = "danger";
            } elseif (!$nombre) {
                $mensaje = "El nombre del torneo es obligatorio.";
                $tipo_mensaje = "danger";
            } else {
                $stmt = $db->prepare("INSERT INTO torneos (nombre, año, fecha_inicio, fecha_fin, estado, equipos_por_division, tipo_fixture_20, activo) VALUES (?, ?, ?, ?, 'planificado', 0, NULL, 0)");
                $stmt->bind_param("siss", $nombre, $año, $fecha_inicio, $fecha_fin);
                if ($stmt->execute()) {
                    $torneo_id = $db->getLastInsertId();
                    auditLog('alta', 'torneos', $nombre . ' (' . $año . ')', "Torneo de copa, {$cantidad_copa} clubes (sin fixture automático)");

                    if ($nombre_zona_copa === '') $nombre_zona_copa = 'Copa';
                    $stmt_zona = $db->prepare("INSERT INTO zonas_torneo (torneo_id, nombre) VALUES (?, ?)");
                    $stmt_zona->bind_param("is", $torneo_id, $nombre_zona_copa);
                    $stmt_zona->execute();

                    $mensaje = "Torneo de copa creado correctamente ({$cantidad_copa} clubes planeados).<br>"
                             . "Zona creada: <strong>" . htmlspecialchars($nombre_zona_copa) . "</strong>.<br>"
                             . "Próximos pasos: asigná los clubes a esta zona (equipos_torneo) y armá las llaves/partidos desde «Cargar fixture» o la herramienta de copa.";
                    $tipo_mensaje = "success";
                } else {
                    $mensaje = "Error al crear el torneo de copa: " . $stmt->error;
                    $tipo_mensaje = "danger";
                }
            }

            // No seguir con la lógica de liga
        } else {
            // -----------------------------------------------------------------
            // LÓGICA EXISTENTE: torneos de liga con 18 o 20 equipos por división
            // -----------------------------------------------------------------
            $equipos_por_division = (int)($_POST['equipos_por_division'] ?? 18);
        if (!in_array($equipos_por_division, [18, 20], true)) {
            $equipos_por_division = 18;
        }
        
        $tipo_fixture_20 = null;
        if ($equipos_por_division == 20) {
            $tipo_fixture_20 = $_POST['tipo_fixture_20'] ?? 'completo';
            if (!in_array($tipo_fixture_20, ['completo', 'apertura', 'clausura'], true)) {
                $tipo_fixture_20 = 'completo';
            }
        }
        
        $modo_clubes = $_POST['modo_clubes'] ?? 'automatico'; // 'existentes', 'copiar_apertura' o 'automatico'
        $torneo_origen_id = isset($_POST['torneo_origen_id']) ? (int)$_POST['torneo_origen_id'] : 0;
        $clubes_seleccionados = [];
        if ($modo_clubes == 'existentes' && isset($_POST['clubes_ids']) && is_array($_POST['clubes_ids'])) {
            $clubes_seleccionados = array_map('intval', $_POST['clubes_ids']);
            $clubes_seleccionados = array_filter($clubes_seleccionados, function($id) { return $id > 0; });
        }
        
        if ($nombre) {
            $total_clubes_necesarios = $equipos_por_division * 5; // 5 divisiones (A a E)
            
            // Copiar equipos de un torneo Apertura (solo para Clausura, 20 eq/div)
            if ($modo_clubes === 'copiar_apertura' && $equipos_por_division == 20 && $tipo_fixture_20 === 'clausura' && $torneo_origen_id > 0) {
                $confirmar_copiar = !empty($_POST['confirmar_copiar']);
                $origen = $db->query("SELECT id, nombre, equipos_por_division, tipo_fixture_20 FROM torneos WHERE id = $torneo_origen_id LIMIT 1")->fetch_assoc();
                if (!$origen || $origen['tipo_fixture_20'] !== 'apertura' || (int)$origen['equipos_por_division'] !== 20) {
                    $mensaje = "El torneo origen debe ser un torneo Apertura con 20 equipos por división.";
                    $tipo_mensaje = "danger";
                } elseif (!$confirmar_copiar) {
                    // Mostrar vista previa: divisiones con clubes y números
                    $preview_divisiones = [];
                    $r_zonas = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_origen_id ORDER BY nombre");
                    while ($zona = $r_zonas->fetch_assoc()) {
                        $equipos = [];
                        $r_eq = $db->query("SELECT e.numero_equipo, c.nombre as club_nombre FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = $torneo_origen_id AND e.zona_id = {$zona['id']} ORDER BY e.numero_equipo");
                        while ($eq = $r_eq->fetch_assoc()) {
                            $equipos[] = ['numero' => (int)$eq['numero_equipo'], 'club' => $eq['club_nombre']];
                        }
                        $preview_divisiones[] = ['nombre' => $zona['nombre'], 'equipos' => $equipos];
                    }
                    $mostrar_preview_copiar = true;
                    $preview_nombre = $nombre;
                    $preview_año = $año;
                    $preview_fecha_inicio = $fecha_inicio ?? '';
                    $preview_fecha_fin = $fecha_fin ?? '';
                    $preview_torneo_origen_id = $torneo_origen_id;
                    $preview_origen_nombre = $origen['nombre'];
                } else {
                    $stmt = $db->prepare("INSERT INTO torneos (nombre, año, fecha_inicio, fecha_fin, estado, equipos_por_division, tipo_fixture_20, activo) VALUES (?, ?, ?, ?, 'planificado', 20, 'clausura', 0)");
                    $stmt->bind_param("siss", $nombre, $año, $fecha_inicio, $fecha_fin);
                    if ($stmt->execute()) {
                        $torneo_id = $db->getLastInsertId();
                        auditLog('alta', 'torneos', $nombre . ' (' . $año . ')', 'Clausura copiado de ' . $origen['nombre']);
                        $zonas_nombres = ['A', 'B', 'C', 'D', 'E'];
                        $stmt_zona = $db->prepare("INSERT INTO zonas_torneo (torneo_id, nombre) VALUES (?, ?)");
                        foreach ($zonas_nombres as $z) {
                            $stmt_zona->bind_param("is", $torneo_id, $z);
                            $stmt_zona->execute();
                        }
                        $zonas_nuevo = [];
                        $rzn = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
                        while ($row = $rzn->fetch_assoc()) {
                            $zonas_nuevo[$row['nombre']] = $row['id'];
                        }
                        $stmt_equipo = $db->prepare("INSERT INTO equipos_torneo (torneo_id, club_id, zona_id, numero_equipo) VALUES (?, ?, ?, ?)");
                        $zonas_origen = [];
                        $rzo = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_origen_id ORDER BY nombre");
                        while ($row = $rzo->fetch_assoc()) {
                            $zonas_origen[$row['id']] = $row['nombre'];
                        }
                        foreach ($zonas_origen as $zona_id_orig => $nombre_zona) {
                            if (!isset($zonas_nuevo[$nombre_zona])) {
                                continue;
                            }
                            $zona_id_nuevo = $zonas_nuevo[$nombre_zona];
                            $req_eq = $db->query("SELECT club_id, numero_equipo FROM equipos_torneo WHERE torneo_id = $torneo_origen_id AND zona_id = $zona_id_orig ORDER BY numero_equipo");
                            if ($req_eq) {
                                while ($eq = $req_eq->fetch_assoc()) {
                                    $stmt_equipo->bind_param("iiii", $torneo_id, $eq['club_id'], $zona_id_nuevo, $eq['numero_equipo']);
                                    $stmt_equipo->execute();
                                }
                            }
                        }
                        $resultado_fixture = cargarFixtureAutomatico($db, $torneo_id, 20, 'clausura');
                        if ($resultado_fixture['success']) {
                            $mensaje = "Torneo Clausura creado con los mismos equipos que «" . htmlspecialchars($origen['nombre']) . "» (fechas 20 a 38).<br>El fixture se cargó automáticamente (" . $resultado_fixture['total_partidos'] . " partidos creados).<br><strong>Próximo paso:</strong> Activa este torneo cuando quieras cargar resultados.";
                            $tipo_mensaje = "success";
                        } else {
                            $mensaje = "Torneo Clausura creado con los mismos equipos que «" . htmlspecialchars($origen['nombre']) . "».<br><strong>Error al cargar el fixture:</strong> " . $resultado_fixture['error'] . "<br>Podés cargar el fixture desde «Cargar fixture».";
                            $tipo_mensaje = "warning";
                        }
                    } else {
                        $mensaje = "Error al crear el torneo: " . $stmt->error;
                        $tipo_mensaje = "danger";
                    }
                }
            }
            // Validar cantidad de clubes si se seleccionaron existentes
            elseif ($modo_clubes == 'existentes') {
                if (count($clubes_seleccionados) != $total_clubes_necesarios) {
                    $mensaje = "Debe seleccionar exactamente $total_clubes_necesarios clubes ($equipos_por_division por división × 5 divisiones). Seleccionados: " . count($clubes_seleccionados) . ". Por favor, seleccione la cantidad correcta o use la opción «Generar automáticamente».";
                    $tipo_mensaje = "danger";
                } elseif (empty($clubes_seleccionados)) {
                    $mensaje = "No se seleccionaron clubes. Seleccione $total_clubes_necesarios clubes o use la opción «Generar automáticamente».";
                    $tipo_mensaje = "danger";
                } else {
                    // Crear torneo
                    $stmt = $db->prepare("INSERT INTO torneos (nombre, año, fecha_inicio, fecha_fin, estado, equipos_por_division, tipo_fixture_20, activo) VALUES (?, ?, ?, ?, 'planificado', ?, ?, 0)");
                    $stmt->bind_param("sissis", $nombre, $año, $fecha_inicio, $fecha_fin, $equipos_por_division, $tipo_fixture_20);
                    
                    if ($stmt->execute()) {
                        $torneo_id = $db->getLastInsertId();
                        auditLog('alta', 'torneos', $nombre . ' (' . $año . ')', "$equipos_por_division eq/div, zonas A-E");
                        // Crear zonas para el torneo (A a E; no existe división F)
                        $zonas = ['A', 'B', 'C', 'D', 'E'];
                        $stmt_zona = $db->prepare("INSERT INTO zonas_torneo (torneo_id, nombre) VALUES (?, ?)");
                        
                        foreach ($zonas as $zona) {
                            $stmt_zona->bind_param("is", $torneo_id, $zona);
                            $stmt_zona->execute();
                        }
                        
                        // Obtener IDs de zonas creadas
                        $zonas_ids = [];
                        $result_zonas = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
                        while ($zona_row = $result_zonas->fetch_assoc()) {
                            $zonas_ids[$zona_row['nombre']] = $zona_row['id'];
                        }
                        
                        // Obtener datos de los clubes seleccionados
                        $clubes_ids_str = implode(',', $clubes_seleccionados);
                        $clubes = $db->query("SELECT id, nombre FROM clubes WHERE id IN ($clubes_ids_str) ORDER BY nombre");
                        
                        $stmt_equipo = $db->prepare("INSERT INTO equipos_torneo (torneo_id, club_id, zona_id, numero_equipo) VALUES (?, ?, ?, ?)");
                        
                        // Asignar clubes seleccionados a zonas
                        $zona_index = 0;
                        $numero = 1;
                        while ($club = $clubes->fetch_assoc()) {
                            $zona_nombre = $zonas[$zona_index];
                            $zona_id = $zonas_ids[$zona_nombre];
                            
                            $stmt_equipo->bind_param("iiii", $torneo_id, $club['id'], $zona_id, $numero);
                            $stmt_equipo->execute();
                            
                            $numero++;
                            if ($numero > $equipos_por_division) {
                                $numero = 1;
                                $zona_index++;
                            }
                        }
                        
                        // Cargar fixture automáticamente
                        $resultado_fixture = cargarFixtureAutomatico($db, $torneo_id, $equipos_por_division, $tipo_fixture_20);
                        
                        $mensaje_tipo = "";
                        if ($equipos_por_division == 20 && $tipo_fixture_20) {
                            $tipo_texto = $tipo_fixture_20 == 'apertura' ? 'Apertura (Fechas 1-19)' : ($tipo_fixture_20 == 'clausura' ? 'Clausura (Fechas 20-38)' : 'Completo (Fechas 1-38)');
                            $mensaje_tipo = " - Tipo: " . $tipo_texto;
                        }
                        
                        if ($resultado_fixture['success']) {
                            $mensaje = "Torneo creado exitosamente con clubes seleccionados (" . $equipos_por_division . " por división" . $mensaje_tipo . ").<br>El fixture se cargó automáticamente (" . $resultado_fixture['total_partidos'] . " partidos creados).<br><strong>Próximo paso:</strong> Activa este torneo para comenzar a cargar resultados.";
                        } else {
                            $mensaje = "Torneo creado exitosamente con clubes seleccionados (" . $equipos_por_division . " por división" . $mensaje_tipo . ").<br><strong>Error al cargar el fixture:</strong> " . $resultado_fixture['error'] . "<br>Puedes cargar el fixture manualmente desde «Cargar fixture».";
                            $tipo_mensaje = "warning";
                        }
                        if ($tipo_mensaje !== "warning") {
                            $tipo_mensaje = "success";
                        }
                    } else {
                        $mensaje = "Error al crear el torneo: " . $stmt->error;
                        $tipo_mensaje = "danger";
                    }
                }
            } else {
                // Modo automático: generar clubes con nombres EquipoA1, EquipoB1, etc.
                $stmt = $db->prepare("INSERT INTO torneos (nombre, año, fecha_inicio, fecha_fin, estado, equipos_por_division, tipo_fixture_20, activo) VALUES (?, ?, ?, ?, 'planificado', ?, ?, 0)");
                $stmt->bind_param("sissis", $nombre, $año, $fecha_inicio, $fecha_fin, $equipos_por_division, $tipo_fixture_20);
                
                if ($stmt->execute()) {
                    $torneo_id = $db->getLastInsertId();
                    auditLog('alta', 'torneos', $nombre . ' (' . $año . ')', "Generado automático - $equipos_por_division eq/div");
                    // Crear zonas para el torneo (A a E; no existe división F)
                    $zonas = ['A', 'B', 'C', 'D', 'E'];
                    $stmt_zona = $db->prepare("INSERT INTO zonas_torneo (torneo_id, nombre) VALUES (?, ?)");
                    
                    foreach ($zonas as $zona) {
                        $stmt_zona->bind_param("is", $torneo_id, $zona);
                        $stmt_zona->execute();
                    }
                    
                    // Obtener IDs de zonas creadas
                    $zonas_ids = [];
                    $result_zonas = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
                    while ($zona_row = $result_zonas->fetch_assoc()) {
                        $zonas_ids[$zona_row['nombre']] = $zona_row['id'];
                    }
                    
                    // Crear clubes automáticamente y asignarlos a zonas
                    $stmt_club = $db->prepare("INSERT INTO clubes (nombre) VALUES (?)");
                    $stmt_equipo = $db->prepare("INSERT INTO equipos_torneo (torneo_id, club_id, zona_id, numero_equipo) VALUES (?, ?, ?, ?)");
                    
                    $clubes_creados = [];
                    foreach ($zonas as $zona_nombre) {
                        for ($num = 1; $num <= $equipos_por_division; $num++) {
                            $nombre_club = "Equipo" . $zona_nombre . $num;
                            
                            // Verificar si el club ya existe, si no crearlo
                            $nombre_club_escaped = $db->escape($nombre_club);
                            $check = $db->query("SELECT id FROM clubes WHERE nombre = '$nombre_club_escaped' LIMIT 1");
                            if ($check && $check->num_rows > 0) {
                                $club_id = (int)$check->fetch_assoc()['id'];
                            } else {
                                $stmt_club->bind_param("s", $nombre_club);
                                $stmt_club->execute();
                                $club_id = (int)$db->getLastInsertId();
                            }
                            
                            $zona_id = $zonas_ids[$zona_nombre];
                            $stmt_equipo->bind_param("iiii", $torneo_id, $club_id, $zona_id, $num);
                            $stmt_equipo->execute();
                            
                            $clubes_creados[] = $nombre_club;
                        }
                    }
                    
                    // Cargar fixture automáticamente
                    $resultado_fixture = cargarFixtureAutomatico($db, $torneo_id, $equipos_por_division, $tipo_fixture_20);
                    
                    $mensaje_tipo = "";
                    if ($equipos_por_division == 20 && $tipo_fixture_20) {
                        $tipo_texto = $tipo_fixture_20 == 'apertura' ? 'Apertura (Fechas 1-19)' : ($tipo_fixture_20 == 'clausura' ? 'Clausura (Fechas 20-38)' : 'Completo (Fechas 1-38)');
                        $mensaje_tipo = " - Tipo: " . $tipo_texto;
                    }
                    
                    if ($resultado_fixture['success']) {
                        $mensaje = "Torneo creado exitosamente con clubes generados automáticamente (" . $equipos_por_division . " por división" . $mensaje_tipo . ").<br>El fixture se cargó automáticamente (" . $resultado_fixture['total_partidos'] . " partidos creados).<br><strong>Próximo paso:</strong> Activa este torneo para comenzar a cargar resultados.";
                    } else {
                        $mensaje = "Torneo creado exitosamente con clubes generados automáticamente (" . $equipos_por_division . " por división" . $mensaje_tipo . ").<br><strong>Error al cargar el fixture:</strong> " . $resultado_fixture['error'] . "<br>Puedes cargar el fixture manualmente desde «Cargar fixture».";
                        $tipo_mensaje = "warning";
                    }
                    if ($tipo_mensaje !== "warning") {
                        $tipo_mensaje = "success";
                    }
                } else {
                    $mensaje = "Error al crear el torneo: " . $stmt->error;
                    $tipo_mensaje = "danger";
                }
            }
        } else {
            $mensaje = "El nombre del torneo es obligatorio.";
            $tipo_mensaje = "danger";
        }
        } // fin else (liga)
    }
    
    if ($accion === 'activar_torneo') {
        $torneo_id = intval($_POST['torneo_id'] ?? 0);
        if ($torneo_id > 0) {
            $stmt = $db->prepare("UPDATE torneos SET activo = 1, estado = 'en_curso' WHERE id = ?");
            $stmt->bind_param("i", $torneo_id);
            if ($stmt->execute()) {
                $r_t = $db->query("SELECT nombre FROM torneos WHERE id = $torneo_id LIMIT 1");
                $nom_t = $r_t && $r_t->num_rows > 0 ? $r_t->fetch_assoc()['nombre'] : "ID $torneo_id";
                auditLog('modificacion', 'torneos', $nom_t, 'Torneo activado');
                $mensaje = "Torneo activado. Podés tener varios torneos activos a la vez.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al activar el torneo.";
                $tipo_mensaje = "danger";
            }
        }
    }

    if ($accion === 'desactivar_torneo') {
        $torneo_id = intval($_POST['torneo_id'] ?? 0);
        if ($torneo_id > 0) {
            $stmt = $db->prepare("UPDATE torneos SET activo = 0 WHERE id = ?");
            $stmt->bind_param("i", $torneo_id);
            if ($stmt->execute()) {
                $r_t = $db->query("SELECT nombre FROM torneos WHERE id = $torneo_id LIMIT 1");
                $nom_t = $r_t && $r_t->num_rows > 0 ? $r_t->fetch_assoc()['nombre'] : "ID $torneo_id";
                auditLog('modificacion', 'torneos', $nom_t, 'Torneo desactivado');
                $mensaje = "Torneo desactivado.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al desactivar el torneo.";
                $tipo_mensaje = "danger";
            }
        }
    }
    
    if ($accion === 'eliminar_torneo') {
        $torneo_id = intval($_POST['torneo_id'] ?? 0);
        
        if ($torneo_id > 0) {
            $r_t = $db->query("SELECT nombre FROM torneos WHERE id = $torneo_id LIMIT 1");
            $nom_t = $r_t && $r_t->num_rows > 0 ? $r_t->fetch_assoc()['nombre'] : "ID $torneo_id";
            try {
                $db->getConnection()->autocommit(FALSE);
                
                // Desactivar verificación de foreign keys temporalmente
                $db->query("SET FOREIGN_KEY_CHECKS = 0");
                
                // Eliminar datos relacionados en orden inverso de dependencias
                $db->query("DELETE FROM descuentos WHERE torneo_id = $torneo_id");
                $db->query("DELETE FROM posiciones WHERE torneo_id = $torneo_id");
                $db->query("DELETE FROM partidos WHERE torneo_id = $torneo_id");
                $db->query("DELETE FROM fechas_fixture WHERE torneo_id = $torneo_id");
                $db->query("DELETE FROM ascensos_descensos WHERE torneo_origen_id = $torneo_id OR torneo_destino_id = $torneo_id");
                $db->query("DELETE FROM jugadores_torneo WHERE torneo_id = $torneo_id");
                $db->query("DELETE FROM equipos_torneo WHERE torneo_id = $torneo_id");
                $db->query("DELETE FROM zonas_torneo WHERE torneo_id = $torneo_id");
                $db->query("DELETE FROM torneos WHERE id = $torneo_id");
                
                // Reactivar verificación de foreign keys
                $db->query("SET FOREIGN_KEY_CHECKS = 1");
                
                $db->getConnection()->commit();
                auditLog('baja', 'torneos', $nom_t, 'Torneo y datos relacionados eliminados');
                $mensaje = "Torneo eliminado exitosamente junto con todos sus datos relacionados.";
                $tipo_mensaje = "success";
            } catch (Exception $e) {
                $db->getConnection()->rollback();
                $mensaje = "Error al eliminar el torneo: " . $e->getMessage();
                $tipo_mensaje = "danger";
            } finally {
                $db->getConnection()->autocommit(TRUE);
                }
            }
        } // fin else (liga)
    }
    if ($accion === 'marcar_principal') {
        $torneo_id_principal = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : 0;
        if ($torneo_id_principal > 0) {
            // Primero, desmarcar todos
            $db->query("UPDATE torneos SET principal = 0");
            // Luego, marcar solo este como principal
            $stmt_pri = $db->prepare("UPDATE torneos SET principal = 1 WHERE id = ?");
            if ($stmt_pri) {
                $stmt_pri->bind_param("i", $torneo_id_principal);
                $stmt_pri->execute();
            }
            $_SESSION['torneos_mensaje'] = "Torneo marcado como predeterminado correctamente.";
            $_SESSION['torneos_tipo_mensaje'] = "success";
            header("Location: torneos.php?tab=lista");
            exit;
        }
    }

// Obtener todos los torneos
$torneos = $db->query("SELECT * FROM torneos ORDER BY id DESC");
$fichados_por_torneo = [];
$fichados_desglose_por_torneo = [];
$r_fichados = $db->query("SELECT torneo_id, COUNT(*) AS total FROM fichajes_torneo WHERE activo = 1 GROUP BY torneo_id");
if ($r_fichados) {
    while ($row_f = $r_fichados->fetch_assoc()) {
        $tid_f = (int)($row_f['torneo_id'] ?? 0);
        if ($tid_f > 0) {
            $fichados_por_torneo[$tid_f] = (int)($row_f['total'] ?? 0);
        }
    }
}
$r_fichados_desglose = $db->query("SELECT torneo_id, funcion, COUNT(*) AS total FROM fichajes_torneo WHERE activo = 1 GROUP BY torneo_id, funcion");
if ($r_fichados_desglose) {
    while ($row_fd = $r_fichados_desglose->fetch_assoc()) {
        $tid_fd = (int)($row_fd['torneo_id'] ?? 0);
        $func_fd = trim((string)($row_fd['funcion'] ?? ''));
        if ($tid_fd > 0 && $func_fd !== '') {
            if (!isset($fichados_desglose_por_torneo[$tid_fd])) {
                $fichados_desglose_por_torneo[$tid_fd] = [];
            }
            $fichados_desglose_por_torneo[$tid_fd][$func_fd] = (int)($row_fd['total'] ?? 0);
        }
    }
}

// Referencia de torneo activo (uno cualquiera de los activos, para compatibilidad)
$id_torneo_activo = null;
$r_act = $db->query("SELECT id FROM torneos WHERE activo = 1 ORDER BY id DESC LIMIT 1");
if ($r_act && $r_act->num_rows > 0) {
    $id_torneo_activo = (int)$r_act->fetch_assoc()['id'];
}

// Datos del torneo principal (para mostrar arriba de la lista)
$torneo_principal_actual = null;
$r_pri = $db->query("SELECT nombre, año FROM torneos WHERE principal = 1 ORDER BY id DESC LIMIT 1");
if ($r_pri && $r_pri->num_rows > 0) {
    $torneo_principal_actual = $r_pri->fetch_assoc();
}

// Mensaje tras redirect (ej. después de marcar predeterminado)
if (isset($_SESSION['torneos_mensaje'])) {
    $mensaje = $_SESSION['torneos_mensaje'];
    $tipo_mensaje = $_SESSION['torneos_tipo_mensaje'] ?? 'success';
    unset($_SESSION['torneos_mensaje'], $_SESSION['torneos_tipo_mensaje']);
}

// Qué pestaña mostrar activa (para quedarse en Lista tras predeterminar)
$tab_activo = (isset($_GET['tab']) && $_GET['tab'] === 'lista') ? 'lista' : 'crear';

// Torneos Apertura (20 eq/div) para copiar equipos al crear un Clausura
$torneos_apertura = [];
$r_aper = $db->query("SELECT id, nombre, año, equipos_por_division FROM torneos WHERE equipos_por_division = 20 AND tipo_fixture_20 = 'apertura' ORDER BY año DESC, id DESC");
if ($r_aper) {
    while ($t = $r_aper->fetch_assoc()) {
        $torneos_apertura[] = $t;
    }
}

// Obtener todos los clubes para el selector
$todos_los_clubes = [];
$result_clubes = $db->query("SELECT id, nombre FROM clubes WHERE activo = 1 ORDER BY nombre");
if ($result_clubes) {
    while ($club = $result_clubes->fetch_assoc()) {
        $todos_los_clubes[] = $club;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Gestión de Torneos - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-2">Gestión de Torneos</h1>
        <?php if ($torneo_principal_actual): ?>
            <div class="alert alert-info py-2 mb-3 d-flex align-items-center" role="status">
                <span class="badge bg-info text-dark me-2">Predeterminado</span>
                <span>El torneo que usa la portada y la carga de resultados por defecto es: <strong><?php echo htmlspecialchars($torneo_principal_actual['nombre']); ?></strong> (<?php echo (int)$torneo_principal_actual['año']; ?>).</span>
            </div>
        <?php else: ?>
            <div class="alert alert-secondary py-2 mb-3" role="status">
                Aún no hay un torneo marcado como predeterminado. En la pestaña <strong>Lista de torneos</strong> podés hacer clic en <em>Predeterminar</em> en el que quieras usar por defecto.
            </div>
        <?php endif; ?>
        
        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show">
                <?php echo $tipo_mensaje === 'success' ? $mensaje : htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <ul class="nav nav-tabs mb-3" id="tabsTorneos" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $tab_activo === 'crear' ? 'active' : ''; ?>" id="tab-crear-torneo" data-bs-toggle="tab" data-bs-target="#contenido-crear" type="button" role="tab" aria-controls="contenido-crear" aria-selected="<?php echo $tab_activo === 'crear' ? 'true' : 'false'; ?>">Crear torneo</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?php echo $tab_activo === 'lista' ? 'active' : ''; ?>" id="tab-lista-torneos" data-bs-toggle="tab" data-bs-target="#contenido-lista" type="button" role="tab" aria-controls="contenido-lista" aria-selected="<?php echo $tab_activo === 'lista' ? 'true' : 'false'; ?>">Lista de torneos</button>
            </li>
        </ul>

        <div class="tab-content" id="tabsTorneosContent">
            <div class="tab-pane fade <?php echo $tab_activo === 'crear' ? 'show active' : ''; ?>" id="contenido-crear" role="tabpanel" aria-labelledby="tab-crear-torneo">
                <?php if (!empty($mostrar_preview_copiar) && !empty($preview_divisiones)): ?>
                <div class="card border-primary mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Vista previa – Clausura (copiar de «<?php echo htmlspecialchars($preview_origen_nombre); ?>»)</h5>
                    </div>
                    <div class="card-body">
                        <p class="mb-3">
                            <strong>Nuevo torneo:</strong> <?php echo htmlspecialchars($preview_nombre); ?> (<?php echo (int)$preview_año; ?>) — Fechas 20 a 38.<br>
                            <strong>Divisiones y clubes</strong> (mismo número de equipo que en el Apertura):
                        </p>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>División</th>
                                        <th>N.º</th>
                                        <th>Club</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($preview_divisiones as $div): ?>
                                        <?php foreach ($div['equipos'] as $i => $eq): ?>
                                        <tr>
                                            <?php if ($i === 0): ?>
                                            <td rowspan="<?php echo count($div['equipos']); ?>" class="align-middle fw-bold">División <?php echo htmlspecialchars($div['nombre']); ?></td>
                                            <?php endif; ?>
                                            <td><?php echo (int)$eq['numero']; ?></td>
                                            <td><?php echo htmlspecialchars($eq['club']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <form method="post" class="mt-3">
                            <input type="hidden" name="accion" value="crear_torneo">
                            <input type="hidden" name="modo_clubes" value="copiar_apertura">
                            <input type="hidden" name="torneo_origen_id" value="<?php echo (int)$preview_torneo_origen_id; ?>">
                            <input type="hidden" name="confirmar_copiar" value="1">
                            <input type="hidden" name="nombre" value="<?php echo htmlspecialchars($preview_nombre); ?>">
                            <input type="hidden" name="año" value="<?php echo (int)$preview_año; ?>">
                            <input type="hidden" name="fecha_inicio" value="<?php echo htmlspecialchars($preview_fecha_inicio); ?>">
                            <input type="hidden" name="fecha_fin" value="<?php echo htmlspecialchars($preview_fecha_fin); ?>">
                            <input type="hidden" name="equipos_por_division" value="20">
                            <input type="hidden" name="tipo_fixture_20" value="clausura">
                            <button type="submit" class="btn btn-success btn-lg">Confirmar y crear torneo Clausura</button>
                            <a href="torneos.php" class="btn btn-outline-secondary btn-lg ms-2">Cancelar</a>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Crear Nuevo Torneo</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="accion" value="crear_torneo">
                            <div class="mb-3">
                                <label for="nombre" class="form-label">Nombre del Torneo</label>
                                <input type="text" class="form-control" id="nombre" name="nombre" required>
                            </div>
                            <div class="mb-3">
                                <label for="año" class="form-label">Año</label>
                                <input type="number" class="form-control" id="año" name="año" value="<?php echo date('Y'); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label for="fecha_inicio" class="form-label">Fecha de Inicio</label>
                                <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio">
                            </div>
                            <div class="mb-3">
                                <label for="fecha_fin" class="form-label">Fecha de Fin</label>
                                <input type="date" class="form-control" id="fecha_fin" name="fecha_fin">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Tipo de torneo</label>
                                <div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="tipo_torneo" id="tipo_liga" value="liga" checked onclick="toggleTipoTorneo()">
                                        <label class="form-check-label" for="tipo_liga">
                                            <strong>Liga</strong> (fixture todos contra todos, 18 o 20 equipos por división)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="tipo_torneo" id="tipo_copa" value="copa" onclick="toggleTipoTorneo()">
                                        <label class="form-check-label" for="tipo_copa">
                                            <strong>Copa por eliminación</strong> (X clubes, sin fixture automático)
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3" id="liga_config_container">
                                <label class="form-label">Equipos por división (define el fixture a usar)</label>
                                <div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="equipos_por_division" id="eq18" value="18" checked onchange="toggleTipoFixture20()">
                                        <label class="form-check-label" for="eq18">18 equipos (17 fechas)</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="equipos_por_division" id="eq20" value="20" onchange="toggleTipoFixture20()">
                                        <label class="form-check-label" for="eq20">20 equipos</label>
                                    </div>
                                </div>
                                <small class="text-muted">Se necesitan 90 clubes para 18 eq/div o 100 para 20 eq/div (5 divisiones A–E).</small>
                            </div>
                            <div class="mb-3" id="tipo_fixture_20_container" style="display: none;">
                                <label class="form-label">Tipo de fixture (20 equipos)</label>
                                <div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="tipo_fixture_20" id="fixture_completo" value="completo" checked>
                                        <label class="form-check-label" for="fixture_completo">
                                            <strong>Completo</strong> - 38 fechas (todas las fechas del cuadro)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="tipo_fixture_20" id="fixture_apertura" value="apertura">
                                        <label class="form-check-label" for="fixture_apertura">
                                            <strong>Apertura</strong> - Fechas 1 a 19 (19 fechas)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="tipo_fixture_20" id="fixture_clausura" value="clausura">
                                        <label class="form-check-label" for="fixture_clausura">
                                            <strong>Clausura</strong> - Fechas 20 a 38 (19 fechas)
                                        </label>
                                    </div>
                                </div>
                                <small class="text-muted">Permite hacer torneos Apertura y Clausura por separado.</small>
                            </div>
                            <div class="mb-3 d-none" id="copa_config_container">
                                <label class="form-label">Configuración de Copa</label>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label class="form-label small">Cantidad de clubes</label>
                                        <input type="number" class="form-control form-control-sm" name="cantidad_copa" min="4" step="1" placeholder="Ej: 64">
                                        <small class="text-muted">Usá 4, 8, 16, 32, 64 o 128.</small>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small">Nombre de la división / zona</label>
                                        <input type="text" class="form-control form-control-sm" name="nombre_zona_copa" placeholder="Ej: Copa 64 clubes">
                                    </div>
                                </div>
                                <small class="text-muted d-block mt-1">No se genera fixture automático; después podés asignar clubes y armar las llaves desde «Cargar fixture» u otra herramienta.</small>
                            </div>
                            <div class="mb-3" id="liga_clubes_container">
                                <label class="form-label">Selección de clubes</label>
                                <div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="modo_clubes" id="modo_automatico" value="automatico" checked onchange="toggleModoClubes()">
                                        <label class="form-check-label" for="modo_automatico">
                                            <strong>Generar automáticamente</strong> - Crear clubes con nombres EquipoA1, EquipoA2... EquipoE<?php echo $equipos_por_division ?? 18; ?>
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="modo_clubes" id="modo_existentes" value="existentes" onchange="toggleModoClubes()">
                                        <label class="form-check-label" for="modo_existentes">
                                            <strong>Seleccionar de clubes existentes</strong> - Elegir de la lista de clubes disponibles
                                        </label>
                                    </div>
                                    <div class="form-check" id="modo_copiar_apertura_wrap" style="display: none;">
                                        <input class="form-check-input" type="radio" name="modo_clubes" id="modo_copiar_apertura" value="copiar_apertura" onchange="toggleModoClubes()">
                                        <label class="form-check-label" for="modo_copiar_apertura">
                                            <strong>Copiar del torneo Apertura</strong> - Mismos clubes y mismo número de equipo por división (solo para Clausura)
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3" id="copiar_apertura_container" style="display: none;">
                                <label class="form-label">Torneo Apertura del cual copiar equipos</label>
                                <select name="torneo_origen_id" id="torneo_origen_id" class="form-select" style="max-width: 320px;">
                                    <option value="">Seleccionar torneo Apertura...</option>
                                    <?php foreach ($torneos_apertura as $ta): ?>
                                        <option value="<?php echo (int)$ta['id']; ?>"><?php echo htmlspecialchars($ta['nombre'] . ' (' . $ta['año'] . ')'); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Se copian las mismas divisiones y el mismo número de equipo en cada una.</small>
                            </div>
                            <div class="mb-3" id="clubes_existentes_container" style="display: none;">
                                <label class="form-label">Seleccionar clubes (<span id="clubes_necesarios">90</span> necesarios)</label>
                                <div class="border rounded p-3" style="max-height: 400px; overflow-y: auto; background-color: #f8f9fa;">
                                    <div class="mb-3">
                                        <div class="input-group mb-2">
                                            <input type="text" class="form-control" id="buscar_club" placeholder="Buscar club..." onkeyup="filtrarClubes()">
                                            <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('buscar_club').value=''; filtrarClubes();">Limpiar</button>
                                        </div>
                                        <div>
                                            <button type="button" class="btn btn-sm btn-outline-primary" onclick="seleccionarTodosClubes()">Seleccionar todos</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="deseleccionarTodosClubes()">Deseleccionar todos</button>
                                            <span class="ms-2"><strong><span id="clubes_seleccionados_count">0</span></strong> de <strong><span id="clubes_necesarios_display">90</span></strong> seleccionados</span>
                                        </div>
                                    </div>
                                    <div id="lista_clubes">
                                        <div class="row">
                                            <?php foreach ($todos_los_clubes as $club): ?>
                                                <div class="col-md-6 col-lg-4 mb-2 club-item" data-nombre="<?php echo strtolower(htmlspecialchars($club['nombre'])); ?>">
                                                    <div class="form-check">
                                                        <input class="form-check-input club-checkbox" type="checkbox" name="clubes_ids[]" value="<?php echo $club['id']; ?>" id="club_<?php echo $club['id']; ?>" onchange="actualizarContadorClubes()">
                                                        <label class="form-check-label" for="club_<?php echo $club['id']; ?>">
                                                            <?php echo htmlspecialchars($club['nombre']); ?>
                                                        </label>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php if (empty($todos_los_clubes)): ?>
                                        <p class="text-muted">No hay clubes disponibles. Se generarán automáticamente.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary" onclick="return validarFormularioTorneo()">Crear Torneo</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade <?php echo $tab_activo === 'lista' ? 'show active' : ''; ?>" id="contenido-lista" role="tabpanel" aria-labelledby="tab-lista-torneos">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Lista de Torneos</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Nombre</th>
                                        <th>Año</th>
                                        <th>Estado</th>
                                        <th>Activo</th>
                                        <th>Principal</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($torneo = $torneos->fetch_assoc()): ?>
                                        <?php $es_principal = (int)($torneo['principal'] ?? 0) === 1; ?>
                                        <?php
                                            $tid = (int)$torneo['id'];
                                            $desglose = $fichados_desglose_por_torneo[$tid] ?? [];
                                            $tooltip_fichados = 'Cantidad total de fichados activos en este torneo';
                                            if (!empty($desglose)) {
                                                $partes = [];
                                                foreach ($desglose as $funcion => $cantidad) {
                                                    $partes[] = ucfirst(str_replace('_', ' ', (string)$funcion)) . ': ' . (int)$cantidad;
                                                }
                                                sort($partes);
                                                $tooltip_fichados .= ' | ' . implode(' · ', $partes);
                                            }
                                        ?>
                                        <tr class="<?php echo $es_principal ? 'table-info' : ''; ?>">
                                            <td>
                                                <?php if ($es_principal): ?>
                                                    <span class="badge bg-info text-dark me-1" title="Torneo predeterminado">★</span>
                                                <?php endif; ?>
                                                <?php echo htmlspecialchars($torneo['nombre']); ?>
                                                <span class="badge bg-secondary ms-2" title="<?php echo htmlspecialchars($tooltip_fichados, ENT_QUOTES, 'UTF-8'); ?>">
                                                    Fichados: <?php echo (int)($fichados_por_torneo[$tid] ?? 0); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $torneo['año']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $torneo['estado'] == 'en_curso' ? 'success' : 
                                                        ($torneo['estado'] == 'finalizado' ? 'secondary' : 'warning'); 
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $torneo['estado'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php $es_activo = (int)($torneo['activo'] ?? 0) === 1; ?>
                                                <?php if ($es_activo): ?>
                                                    <span class="badge bg-success">Sí</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">No</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="accion" value="marcar_principal">
                                                    <input type="hidden" name="torneo_id" value="<?php echo $torneo['id']; ?>">
                                                    <?php if ($es_principal): ?>
                                                        <button type="button" class="btn btn-success btn-sm py-0 px-2" disabled>PREDETERMINADO</button>
                                                    <?php else: ?>
                                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Predeterminar</button>
                                                    <?php endif; ?>
                                                </form>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm" role="group" aria-label="Acciones torneo">
                                                    <?php if ($es_activo): ?>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="accion" value="desactivar_torneo">
                                                            <input type="hidden" name="torneo_id" value="<?php echo $torneo['id']; ?>">
                                                            <button type="submit" class="btn btn-outline-warning py-0 px-2">Desactivar</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="accion" value="activar_torneo">
                                                            <input type="hidden" name="torneo_id" value="<?php echo $torneo['id']; ?>">
                                                            <button type="submit" class="btn btn-outline-success py-0 px-2">Activar</button>
                                                        </form>
                                                    <?php endif; ?>
                                                    <a href="admin_desempate_torneo.php?torneo_id=<?php echo (int) $torneo['id']; ?>" class="btn btn-outline-secondary py-0 px-2" title="Orden de criterios al empatar">Desempates</a>
                                                    <form method="POST" class="d-inline" onsubmit="return confirm('¿Estás seguro de eliminar el torneo «<?php echo htmlspecialchars($torneo['nombre'], ENT_QUOTES); ?>»? Esta acción eliminará TODOS los datos relacionados (partidos, resultados, posiciones, descuentos, etc.) y NO se puede deshacer.');">
                                                        <input type="hidden" name="accion" value="eliminar_torneo">
                                                        <input type="hidden" name="torneo_id" value="<?php echo $torneo['id']; ?>">
                                                        <button type="submit" class="btn btn-outline-danger py-0 px-2">Eliminar</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleTipoTorneo() {
            const esCopa = document.getElementById('tipo_copa').checked;
            const ligaConfig = document.getElementById('liga_config_container');
            const ligaClubes = document.getElementById('liga_clubes_container');
            const tipoFixture20 = document.getElementById('tipo_fixture_20_container');
            const copaConfig = document.getElementById('copa_config_container');

            if (esCopa) {
                // Ocultar opciones específicas de liga
                if (ligaConfig) ligaConfig.style.display = 'none';
                if (ligaClubes) ligaClubes.style.display = 'none';
                if (tipoFixture20) tipoFixture20.style.display = 'none';
                if (copaConfig) copaConfig.classList.remove('d-none');
            } else {
                if (ligaConfig) ligaConfig.style.display = '';
                if (ligaClubes) ligaClubes.style.display = '';
                if (tipoFixture20) toggleTipoFixture20();
                if (copaConfig) copaConfig.classList.add('d-none');
            }
        }

        function toggleTipoFixture20() {
            const eq20 = document.getElementById('eq20').checked;
            const clausura = document.getElementById('fixture_clausura').checked;
            const container = document.getElementById('tipo_fixture_20_container');
            const wrapCopiar = document.getElementById('modo_copiar_apertura_wrap');
            const containerCopiar = document.getElementById('copiar_apertura_container');
            if (eq20) {
                container.style.display = 'block';
                if (clausura) {
                    wrapCopiar.style.display = 'block';
                } else {
                    wrapCopiar.style.display = 'none';
                    containerCopiar.style.display = 'none';
                    if (document.getElementById('modo_copiar_apertura').checked) {
                        document.getElementById('modo_automatico').checked = true;
                        toggleModoClubes();
                    }
                }
            } else {
                container.style.display = 'none';
                wrapCopiar.style.display = 'none';
                containerCopiar.style.display = 'none';
                if (document.getElementById('modo_copiar_apertura').checked) {
                    document.getElementById('modo_automatico').checked = true;
                    toggleModoClubes();
                }
            }
            actualizarClubesNecesarios();
        }
        
        function toggleModoClubes() {
            const modoExistentes = document.getElementById('modo_existentes').checked;
            const modoCopiar = document.getElementById('modo_copiar_apertura').checked;
            const container = document.getElementById('clubes_existentes_container');
            const containerCopiar = document.getElementById('copiar_apertura_container');
            if (modoExistentes) {
                container.style.display = 'block';
                containerCopiar.style.display = 'none';
            } else if (modoCopiar) {
                container.style.display = 'none';
                containerCopiar.style.display = 'block';
            } else {
                container.style.display = 'none';
                containerCopiar.style.display = 'none';
            }
            actualizarContadorClubes();
        }
        
        function actualizarClubesNecesarios() {
            const eq20 = document.getElementById('eq20').checked;
            const necesarios = eq20 ? 100 : 90;
            document.getElementById('clubes_necesarios').textContent = necesarios;
            document.getElementById('clubes_necesarios_display').textContent = necesarios;
        }
        
        function filtrarClubes() {
            const busqueda = document.getElementById('buscar_club').value.toLowerCase();
            const items = document.querySelectorAll('.club-item');
            items.forEach(item => {
                const nombre = item.getAttribute('data-nombre');
                if (nombre.includes(busqueda)) {
                    item.style.display = '';
                } else {
                    item.style.display = 'none';
                }
            });
        }
        
        function actualizarContadorClubes() {
            const checkboxes = document.querySelectorAll('.club-checkbox:checked');
            const count = checkboxes.length;
            document.getElementById('clubes_seleccionados_count').textContent = count;
            
            const eq20 = document.getElementById('eq20').checked;
            const necesarios = eq20 ? 100 : 90;
            const span = document.getElementById('clubes_seleccionados_count');
            if (count === necesarios) {
                span.className = 'text-success fw-bold';
            } else {
                span.className = '';
            }
        }
        
        function seleccionarTodosClubes() {
            document.querySelectorAll('.club-checkbox').forEach(cb => cb.checked = true);
            actualizarContadorClubes();
        }
        
        function deseleccionarTodosClubes() {
            document.querySelectorAll('.club-checkbox').forEach(cb => cb.checked = false);
            actualizarContadorClubes();
        }
        
        // Ejecutar al cargar la página
        toggleTipoFixture20();
        toggleModoClubes();
        actualizarClubesNecesarios();
        
        // Actualizar cuando cambia equipos por división
        document.getElementById('eq18').addEventListener('change', function() {
            actualizarClubesNecesarios();
            actualizarContadorClubes();
            toggleTipoFixture20();
        });
        document.getElementById('eq20').addEventListener('change', function() {
            actualizarClubesNecesarios();
            actualizarContadorClubes();
            toggleTipoFixture20();
        });
        document.querySelectorAll('input[name="tipo_fixture_20"]').forEach(function(radio) {
            radio.addEventListener('change', toggleTipoFixture20);
        });
        
        function validarFormularioTorneo() {
            const modoCopiar = document.getElementById('modo_copiar_apertura').checked;
            if (modoCopiar) {
                const sel = document.getElementById('torneo_origen_id');
                if (!sel.value || sel.value === '') {
                    alert('Seleccioná el torneo Apertura del cual copiar los equipos.');
                    return false;
                }
            }
            const modoExistentes = document.getElementById('modo_existentes').checked;
            if (modoExistentes) {
                const checkboxes = document.querySelectorAll('.club-checkbox:checked');
                const eq20 = document.getElementById('eq20').checked;
                const necesarios = eq20 ? 100 : 90;
                if (checkboxes.length !== necesarios) {
                    alert('Debe seleccionar exactamente ' + necesarios + ' clubes (' + (eq20 ? '20' : '18') + ' por división × 5 divisiones). Actualmente seleccionó ' + checkboxes.length + '.');
                    return false;
                }
            }
            return true;
        }
    </script>
</body>
</html>
