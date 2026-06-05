<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';
require_once 'includes/audit.php';

// Requerir autenticación: si no está logueado, redirige a login
requireAuth();
// Requerir permiso de resultados (admin o editor/manager)
if (!tienePermiso('resultados')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

/**
 * Fecha de fixture por defecto para carga de resultados (por calendario, no por N° arbitrario).
 * 1) Jornada con fecha_partido = hoy.
 * 2) Si no: la jornada con fecha_partido más reciente que sea estrictamente anterior
 *    a la primera fecha_partido futura (la "anterior a la siguiente").
 * 3) Si la primera jornada en el tiempo es futura (no hay anteriores): esa próxima jornada.
 * 4) Si no hay futuras: la jornada con fecha_partido más reciente (última jugada).
 * 5) Sin fechas de calendario: última por numero_fecha en el array.
 *
 * @param array $fechas filas con numero_fecha, fecha_partido
 * @return int|null numero_fecha
 */
function resultados_fecha_defecto_por_calendario(array $fechas, string $hoy_ymd): ?int {
    if ($fechas === []) {
        return null;
    }
    $parsed = [];
    foreach ($fechas as $f) {
        $nf = (int)($f['numero_fecha'] ?? 0);
        if ($nf <= 0) {
            continue;
        }
        $fp = isset($f['fecha_partido']) ? trim((string)$f['fecha_partido']) : '';
        $d = null;
        if ($fp !== '') {
            $ts = strtotime($fp);
            if ($ts !== false) {
                $d = date('Y-m-d', $ts);
            }
        }
        $parsed[] = ['numero_fecha' => $nf, 'fecha' => $d, 'raw' => $f];
    }
    if ($parsed === []) {
        $last = end($fechas);
        return isset($last['numero_fecha']) ? (int)$last['numero_fecha'] : null;
    }
    // 1) Hoy
    foreach ($parsed as $p) {
        if ($p['fecha'] !== null && $p['fecha'] === $hoy_ymd) {
            return $p['numero_fecha'];
        }
    }
    // Fechas de calendario ordenadas
    $con_cal = array_values(array_filter($parsed, static function ($p) {
        return $p['fecha'] !== null;
    }));
    if ($con_cal === []) {
        $last = end($fechas);
        return isset($last['numero_fecha']) ? (int)$last['numero_fecha'] : null;
    }
    usort($con_cal, static function ($a, $b) {
        $c = strcmp($a['fecha'], $b['fecha']);
        return $c !== 0 ? $c : $a['numero_fecha'] - $b['numero_fecha'];
    });
    // 2–3) Primera fecha futura > hoy
    $next_date = null;
    foreach ($con_cal as $p) {
        if ($p['fecha'] > $hoy_ymd) {
            $next_date = $p['fecha'];
            break;
        }
    }
    if ($next_date !== null) {
        $antes = array_values(array_filter($con_cal, static function ($p) use ($next_date) {
            return $p['fecha'] < $next_date;
        }));
        if ($antes !== []) {
            usort($antes, static function ($a, $b) {
                $c = strcmp($b['fecha'], $a['fecha']);
                return $c !== 0 ? $c : $b['numero_fecha'] - $a['numero_fecha'];
            });
            return $antes[0]['numero_fecha'];
        }
        // Solo jornadas futuras: la más próxima
        $proximas = array_values(array_filter($con_cal, static function ($p) use ($hoy_ymd) {
            return $p['fecha'] > $hoy_ymd;
        }));
        usort($proximas, static function ($a, $b) {
            $c = strcmp($a['fecha'], $b['fecha']);
            return $c !== 0 ? $c : $a['numero_fecha'] - $b['numero_fecha'];
        });
        return $proximas[0]['numero_fecha'] ?? null;
    }
    // 4) Nada en el futuro: última por calendario
    usort($con_cal, static function ($a, $b) {
        $c = strcmp($b['fecha'], $a['fecha']);
        return $c !== 0 ? $c : $b['numero_fecha'] - $a['numero_fecha'];
    });
    return $con_cal[0]['numero_fecha'];
}

// Modo delegado (se usa en varios bloques más arriba y más abajo)
$es_modo_delegado = esDelegado();
// Mensaje por URL (más confiable tras redirect) o por sesión
$mensaje = $_GET['msg'] ?? $_SESSION['resultados_mensaje'] ?? '';
$tipo_mensaje = $_GET['tipo'] ?? $_SESSION['resultados_tipo'] ?? 'info';
if (isset($_SESSION['resultados_mensaje'])) {
    unset($_SESSION['resultados_mensaje'], $_SESSION['resultados_tipo']);
}
$msg_ok = ['guardado' => 'Resultados guardados y tablas actualizadas.', 'borrado' => 'Resultados borrados y tablas actualizadas.'];
$msg_err = ['error_guardar' => 'Error al guardar.', 'error_borrar' => 'Error al borrar.'];
$msg_info = ['nada' => 'No hay resultados para guardar. Completa al menos una categoría.'];
if (isset($msg_ok[$mensaje])) { $mensaje = $msg_ok[$mensaje]; $tipo_mensaje = 'success'; }
elseif (isset($msg_err[$mensaje])) { $mensaje = $msg_err[$mensaje]; $tipo_mensaje = 'danger'; }
elseif (isset($msg_info[$mensaje])) { $mensaje = $msg_info[$mensaje]; $tipo_mensaje = 'warning'; }

// Obtener torneo principal (o activo por defecto)
$torneo_activo = getTorneoPrincipal();

// Si hay más de un torneo activo, permitir elegir cuál cargar (solo no-delegados).
// Delegados quedan forzados por la lógica existente (fecha del día y su club).
$torneos_activos = [];
$rt_activos = $db->query("SELECT id, nombre, año, principal, equipos_por_division FROM torneos WHERE activo = 1 ORDER BY principal DESC, año DESC, id DESC");
if ($rt_activos) {
    while ($t = $rt_activos->fetch_assoc()) $torneos_activos[] = $t;
}

$torneo_id_sel = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if (!$torneo_id_sel && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $torneo_id_sel = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : 0;
}
if (!$es_modo_delegado && $torneo_id_sel > 0) {
    foreach ($torneos_activos as $t) {
        if ((int)$t['id'] === $torneo_id_sel) {
            $torneo_activo = $t;
            break;
        }
    }
}

// Sin ?torneo_id=…: si hoy hay fecha de juego en algún torneo activo, preferir uno que NO sea el principal
// (ORDER BY principal ASC → primero torneos con principal=0; si solo el principal juega hoy, queda igual).
if (!$es_modo_delegado && $torneo_id_sel === 0 && !empty($torneos_activos)) {
    $hoy_esc = $db->escape(date('Y-m-d'));
    $r_torneo_hoy = $db->query("
        SELECT t.id
        FROM torneos t
        INNER JOIN fechas_fixture ff ON ff.torneo_id = t.id
            AND ff.fecha_partido IS NOT NULL
            AND DATE(ff.fecha_partido) = '$hoy_esc'
        WHERE t.activo = 1
        GROUP BY t.id, t.principal, t.año, t.nombre
        ORDER BY t.principal ASC, t.año DESC, t.id DESC
        LIMIT 1
    ");
    if ($r_torneo_hoy && $r_torneo_hoy->num_rows > 0) {
        $tid_hoy = (int) $r_torneo_hoy->fetch_assoc()['id'];
        foreach ($torneos_activos as $t) {
            if ((int) $t['id'] === $tid_hoy) {
                $torneo_activo = $t;
                break;
            }
        }
    }
}

// Torneos de copa (no liga): cualquier torneo cuya cantidad de equipos_por_division
// NO sea 18 ni 20 (las ligas normales usan solo 18 o 20 equipos por división).
$es_torneo_copa = false;
if ($torneo_activo && isset($torneo_activo['equipos_por_division'])) {
    $es_torneo_copa = !in_array((int)$torneo_activo['equipos_por_division'], [18, 20], true);
}
$es_torneo_municipios_sur = !empty($torneo_activo)
    && stripos((string) ($torneo_activo['nombre'] ?? ''), 'municipios del sur') !== false;

// Procesar carga de resultado múltiple (todas las categorías de un enfrentamiento)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_resultados'])) {
    if (!$torneo_activo) {
        $mensaje = "No hay torneo activo.";
        $tipo_mensaje = "danger";
    } else {
        $zona_id_update = intval($_POST['zona_id'] ?? 0);
        $fecha_id_update = intval($_POST['fecha_id'] ?? 0);
        $equipo_local_id = intval($_POST['equipo_local_id'] ?? 0);
        $equipo_visitante_id = intval($_POST['equipo_visitante_id'] ?? 0);
        
        if ($zona_id_update == 0 || $fecha_id_update == 0 || $equipo_local_id == 0 || $equipo_visitante_id == 0) {
            $mensaje = "Error: Faltan datos necesarios para actualizar.";
            $tipo_mensaje = "danger";
        } else {
            $ok_delegado = true;
            if (esDelegado()) {
                $delegado_club_id = getDelegadoClubId();
                $check = $db->query("SELECT 1 FROM equipos_torneo el, equipos_torneo ev 
                    WHERE el.id = $equipo_local_id AND ev.id = $equipo_visitante_id 
                    AND (el.club_id = $delegado_club_id OR ev.club_id = $delegado_club_id) LIMIT 1");
                $ok_delegado = ($check && $check->num_rows > 0);
                if (!$ok_delegado) {
                    $mensaje = "No tienes permiso para cargar resultados de este partido.";
                    $tipo_mensaje = "danger";
                }
            }
            if ($ok_delegado) {
            // Delegados: solo permitir cargar resultados de la fecha que se juega HOY
            if (esDelegado()) {
                $r_ff = $db->query("SELECT id, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id_update AND numero_fecha = $fecha_id_update LIMIT 1");
                if ($r_ff && $r_ff->num_rows > 0) {
                    $row_ff = $r_ff->fetch_assoc();
                    $fp = $row_ff['fecha_partido'] ?? '';
                    if (!$fp || date('Y-m-d', strtotime($fp)) !== date('Y-m-d')) {
                        $mensaje = 'Solo podés cargar resultados de la fecha que se juega hoy.';
                        $tipo_mensaje = 'danger';
                        $ok_delegado = false;
                    }
                }
            }
            if ($ok_delegado) {
            // Obtener fecha_fixture_id
            $fecha_fixture_result = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id_update AND numero_fecha = $fecha_id_update LIMIT 1");
            if (!$fecha_fixture_result || $fecha_fixture_result->num_rows == 0) {
                $mensaje = "Error: No se encontró la fecha del fixture.";
                $tipo_mensaje = "danger";
            } else {
                $fecha_fixture_id = $fecha_fixture_result->fetch_assoc()['id'];
                
                // Iniciar transacción
                $db->getConnection()->autocommit(FALSE);
                
                try {
                    require_once 'includes/actualizar_posiciones.php';
                    $categorias_result = $db->query("SELECT id FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
                    $categorias_ids = [];
                    while ($cat = $categorias_result->fetch_assoc()) {
                        $categorias_ids[] = $cat['id'];
                    }
                    
                    $algo_guardado = false;
                    // Para torneos de copa por clubes: acumularemos puntos por enfrentamiento
                    $total_puntos_local = 0;
                    $total_puntos_visitante = 0;
                    // Procesar cada categoría
                    foreach ($categorias_ids as $categoria_id) {
                        $goles_local_key = 'goles_local_' . $categoria_id;
                        $goles_visitante_key = 'goles_visitante_' . $categoria_id;
                        
                        // Obtener valores del POST
                        $goles_local_raw = isset($_POST[$goles_local_key]) ? trim($_POST[$goles_local_key]) : '';
                        $goles_visitante_raw = isset($_POST[$goles_visitante_key]) ? trim($_POST[$goles_visitante_key]) : '';
                        
                        // Buscar el partido
                        $partido_query = "SELECT id FROM partidos 
                                         WHERE torneo_id = {$torneo_activo['id']} 
                                         AND fecha_fixture_id = $fecha_fixture_id
                                         AND zona_id = $zona_id_update 
                                         AND categoria_id = $categoria_id
                                         AND equipo_local_id = $equipo_local_id 
                                         AND equipo_visitante_id = $equipo_visitante_id
                                         LIMIT 1";
                        $partido_result = $db->query($partido_query);
                        
                        if ($partido_result && $partido_result->num_rows > 0) {
                            $partido_id = $partido_result->fetch_assoc()['id'];
                            
                            if ($goles_local_raw !== '' && $goles_visitante_raw !== '') {
                                // Guardar resultado
                                $goles_local = intval($goles_local_raw);
                                $goles_visitante = intval($goles_visitante_raw);
                                if ($goles_local >= 0 && $goles_visitante >= 0) {
                                    $stmt = $db->prepare("UPDATE partidos SET goles_local = ?, goles_visitante = ?, jugado = 1, fecha_carga = NOW() WHERE id = ?");
                                    $stmt->bind_param("iii", $goles_local, $goles_visitante, $partido_id);
                                    if (!$stmt->execute()) {
                                        throw new Exception("Error al guardar resultado para categoría $categoria_id: " . $stmt->error);
                                    }
                                    // Acumular puntos 2-1-0 para copa por clubes
                                    if ($es_torneo_copa) {
                                        if ($goles_local > $goles_visitante) {
                                            $total_puntos_local += 2;
                                        } elseif ($goles_local < $goles_visitante) {
                                            $total_puntos_visitante += 2;
                                        } else {
                                            $total_puntos_local += 1;
                                            $total_puntos_visitante += 1;
                                        }
                                    }
                                    actualizarPosiciones($db, $torneo_activo['id'], $zona_id_update, $categoria_id);
                                    $algo_guardado = true;
                                }
                            } else {
                                // Ambos vacíos: borrar resultado de esta categoría
                                $stmt = $db->prepare("UPDATE partidos SET goles_local = NULL, goles_visitante = NULL, jugado = 0, fecha_carga = NULL WHERE id = ?");
                                $stmt->bind_param("i", $partido_id);
                                if (!$stmt->execute()) {
                                    throw new Exception("Error al borrar resultado para categoría $categoria_id: " . $stmt->error);
                                }
                                actualizarPosiciones($db, $torneo_activo['id'], $zona_id_update, $categoria_id);
                                $algo_guardado = true;
                            }
                        }
                    }
                    
                    // Si es copa por clubes y se indicó ganador por penales con puntos empatados,
                    // guardar esa definición en tabla auxiliar (para llaves/brackets).
                    if ($es_torneo_copa) {
                        $ganador_penales = isset($_POST['ganador_penales']) ? $_POST['ganador_penales'] : '';
                        $ganador_penales = ($ganador_penales === 'L' || $ganador_penales === 'V') ? $ganador_penales : '';

                        if ($ganador_penales && $total_puntos_local === $total_puntos_visitante && $total_puntos_local > 0) {
                            // Tabla sugerida: copa_penales (torneo_id, zona_id, numero_fecha, equipo_local_id, equipo_visitante_id, ganador_penales)
                            $torneo_id_pen = (int)$torneo_activo['id'];
                            $sql_upsert = "
                                INSERT INTO copa_penales (torneo_id, zona_id, numero_fecha, equipo_local_id, equipo_visitante_id, ganador_penales)
                                VALUES ($torneo_id_pen, $zona_id_update, $fecha_id_update, $equipo_local_id, $equipo_visitante_id, '" . $db->escape($ganador_penales) . "')
                                ON DUPLICATE KEY UPDATE ganador_penales = VALUES(ganador_penales)
                            ";
                            @($db->query($sql_upsert));
                        } elseif (!$ganador_penales) {
                            // Si se borró la selección de penales, eliminar registro si existiera
                            $torneo_id_pen = (int)$torneo_activo['id'];
                            $sql_del_pen = "
                                DELETE FROM copa_penales
                                WHERE torneo_id = $torneo_id_pen
                                  AND zona_id = $zona_id_update
                                  AND numero_fecha = $fecha_id_update
                                  AND equipo_local_id = $equipo_local_id
                                  AND equipo_visitante_id = $equipo_visitante_id
                            ";
                            @($db->query($sql_del_pen));
                        }
                    }

                    // Recalcular posiciones de TODAS las categorías activas de la zona para que
                    // la tabla por categoría (ej. 2020) y las tablas general/promocional queden sincronizadas
                    foreach ($categorias_ids as $categoria_id) {
                        actualizarPosiciones($db, $torneo_activo['id'], $zona_id_update, $categoria_id);
                    }
                    
                    $db->getConnection()->commit();
                    if ($algo_guardado) {
                        $ent = "Zona $zona_id_update Fecha $fecha_id_update - equipos $equipo_local_id vs $equipo_visitante_id";
                        auditLog('modificacion', 'resultados', $ent, null);
                    }
                    $msg = $algo_guardado ? 'guardado' : 'nada';
                    $url_redirect = esDelegado()
                        ? "resultados.php?msg=" . $msg
                        : "resultados.php?torneo_id=" . (int)$torneo_activo['id'] . "&zona_id=" . $zona_id_update . "&fecha_id=" . $fecha_id_update . "&msg=" . $msg;
                    header("Location: " . $url_redirect);
                    exit;
                    
                } catch (Exception $e) {
                    // Revertir transacción en caso de error
                    $db->getConnection()->rollback();
                    $mensaje = "Error: " . $e->getMessage();
                    $tipo_mensaje = "danger";
                } finally {
                    $db->getConnection()->autocommit(TRUE);
                }
            }
            }
        }
    }
}
}

// Procesar borrado de resultados de un enfrentamiento (solo admin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['borrar_resultados']) && getUsuarioNivel() === 'admin') {
    if (!$torneo_activo) {
        $mensaje = "No hay torneo activo.";
        $tipo_mensaje = "danger";
    } else {
        $zona_id_update = intval($_POST['zona_id'] ?? 0);
        $fecha_id_update = intval($_POST['fecha_id'] ?? 0);
        $equipo_local_id = intval($_POST['equipo_local_id'] ?? 0);
        $equipo_visitante_id = intval($_POST['equipo_visitante_id'] ?? 0);
        
        if ($zona_id_update == 0 || $fecha_id_update == 0 || $equipo_local_id == 0 || $equipo_visitante_id == 0) {
            $mensaje = "Error: Faltan datos para borrar.";
            $tipo_mensaje = "danger";
        } else {
            $fecha_fixture_result = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id_update AND numero_fecha = $fecha_id_update LIMIT 1");
            if (!$fecha_fixture_result || $fecha_fixture_result->num_rows == 0) {
                $mensaje = "Error: No se encontró la fecha del fixture.";
                $tipo_mensaje = "danger";
            } else {
                $fecha_fixture_id = $fecha_fixture_result->fetch_assoc()['id'];
                $db->getConnection()->autocommit(FALSE);
                
                try {
                    require_once 'includes/actualizar_posiciones.php';
                    $categorias_result = $db->query("SELECT id FROM categorias WHERE activa = 1");
                    
                    // Borrar resultados de todos los partidos de este enfrentamiento
                    $stmt_clear = $db->prepare("UPDATE partidos SET goles_local = NULL, goles_visitante = NULL, jugado = 0, fecha_carga = NULL WHERE torneo_id = ? AND fecha_fixture_id = ? AND zona_id = ? AND equipo_local_id = ? AND equipo_visitante_id = ?");
                    $stmt_clear->bind_param("iiiii", $torneo_activo['id'], $fecha_fixture_id, $zona_id_update, $equipo_local_id, $equipo_visitante_id);
                    $stmt_clear->execute();
                    
                    // Recalcular tablas para todas las categorías de la zona
                    while ($cat = $categorias_result->fetch_assoc()) {
                        actualizarPosiciones($db, $torneo_activo['id'], $zona_id_update, $cat['id']);
                    }
                    
                    $db->getConnection()->commit();
                    auditLog('baja', 'resultados', "Partido zona $zona_id_update fecha $fecha_id_update", "Local ID $equipo_local_id vs Visitante ID $equipo_visitante_id");
                    header("Location: resultados.php?torneo_id=" . (int)$torneo_activo['id'] . "&zona_id=" . $zona_id_update . "&fecha_id=" . $fecha_id_update . "&msg=borrado");
                    exit;
                } catch (Exception $e) {
                    $db->getConnection()->rollback();
                    $mensaje = "Error al borrar: " . $e->getMessage();
                    $tipo_mensaje = "danger";
                } finally {
                    $db->getConnection()->autocommit(TRUE);
                }
            }
        }
    }
}

// Obtener filtros (si no vienen por GET, se definirán valores por defecto más abajo)
$zona_id = $_GET['zona_id'] ?? null;
$fecha_id = $_GET['fecha_id'] ?? null;

$fecha_hoy_delegado = null;
$zona_nombre_delegado = null;
$no_hay_fecha_hoy = false;

// Delegados: forzar solo la fecha del día (fecha_partido = hoy), sin dropdowns
if ($es_modo_delegado && $torneo_activo) {
    $delegado_club_id = (int)getDelegadoClubId();
    $hoy = date('Y-m-d');
    $r_hoy = $db->query("
        SELECT DISTINCT ff.id as fecha_fixture_id, ff.zona_id, ff.numero_fecha, ff.fecha_partido
        FROM fechas_fixture ff
        INNER JOIN partidos p ON p.fecha_fixture_id = ff.id AND p.zona_id = ff.zona_id
        INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
        INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
        WHERE ff.torneo_id = {$torneo_activo['id']}
        AND ff.fecha_partido IS NOT NULL AND DATE(ff.fecha_partido) = '$hoy'
        AND (el.club_id = $delegado_club_id OR ev.club_id = $delegado_club_id)
        ORDER BY ff.zona_id, ff.numero_fecha
    ");
    if ($r_hoy && $r_hoy->num_rows > 0) {
        $row_hoy = $r_hoy->fetch_assoc();
        $zona_id = (int)$row_hoy['zona_id'];
        $fecha_id = (int)$row_hoy['numero_fecha'];
        $fecha_hoy_delegado = !empty($row_hoy['fecha_partido']) ? date('d/m/Y', strtotime($row_hoy['fecha_partido'])) : null;
        $rz = $db->query("SELECT nombre FROM zonas_torneo WHERE id = $zona_id LIMIT 1");
        $zona_nombre_delegado = ($rz && $rz->num_rows > 0) ? $rz->fetch_assoc()['nombre'] : '';
    } else {
        $no_hay_fecha_hoy = true;
        $zona_id = null;
        $fecha_id = null;
    }
}

// Obtener zonas del torneo activo
$zonas = [];
if ($torneo_activo) {
    $result_zonas = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($zona = $result_zonas->fetch_assoc()) {
        $zonas[] = $zona;
    }
}

// Si zona_id viene por GET pero no pertenece a ESTE torneo (ej. cambiaste de torneo en el filtro),
// limpiar para poder aplicar la división por defecto.
if (!$es_modo_delegado && $torneo_activo && $zona_id !== null && $zona_id !== '' && !empty($zonas)) {
    $zona_id_int = (int)$zona_id;
    $zona_pertenece = false;
    foreach ($zonas as $z) {
        if ((int)$z['id'] === $zona_id_int) {
            $zona_pertenece = true;
            break;
        }
    }
    $zona_id = $zona_pertenece ? $zona_id_int : null;
} elseif ($zona_id !== null && $zona_id !== '' && !$es_modo_delegado) {
    $zona_id = (int)$zona_id;
}

// Sin zona/fecha en la URL: si en el torneo activo hoy hay fecha_partido, abrir esa división y número de fecha
if (!$es_modo_delegado && $torneo_activo && !empty($zonas)) {
    $sin_zona_get = !isset($_GET['zona_id']) || $_GET['zona_id'] === '' || $_GET['zona_id'] === null;
    $sin_fecha_get = !isset($_GET['fecha_id']) || $_GET['fecha_id'] === '' || $_GET['fecha_id'] === null;
    if ($sin_zona_get && $sin_fecha_get) {
        $tid = (int) $torneo_activo['id'];
        $h_esc = $db->escape(date('Y-m-d'));
        $r_ff_hoy = $db->query("
            SELECT zona_id, numero_fecha
            FROM fechas_fixture
            WHERE torneo_id = $tid
              AND fecha_partido IS NOT NULL
              AND DATE(fecha_partido) = '$h_esc'
            ORDER BY zona_id ASC, numero_fecha ASC
            LIMIT 1
        ");
        if ($r_ff_hoy && $r_ff_hoy->num_rows > 0) {
            $row_ff0 = $r_ff_hoy->fetch_assoc();
            $z_cand = (int) $row_ff0['zona_id'];
            foreach ($zonas as $z) {
                if ((int) $z['id'] === $z_cand) {
                    $zona_id = $z_cand;
                    $fecha_id = (int) $row_ff0['numero_fecha'];
                    break;
                }
            }
        }
    }
}

// Para usuarios de resultados (no delegados): división por defecto
// - Torneo copa (no liga 18/20): División C si existe (el fixture de copa se carga ahí); si no, A; si no, la primera.
// - Liga: División A si existe; si no, la primera.
if (!$es_modo_delegado && $torneo_activo && !$zona_id && !empty($zonas)) {
    $zona_defecto_id = null;
    if ($es_torneo_copa) {
        foreach ($zonas as $z) {
            if (strtoupper(trim($z['nombre'])) === 'C') {
                $zona_defecto_id = (int)$z['id'];
                break;
            }
        }
    }
    if ($zona_defecto_id === null) {
        foreach ($zonas as $z) {
            if (strtoupper(trim($z['nombre'])) === 'A') {
                $zona_defecto_id = (int)$z['id'];
                break;
            }
        }
    }
    if ($zona_defecto_id === null) {
        $zona_defecto_id = (int)$zonas[0]['id'];
    }
    $zona_id = $zona_defecto_id;
}

// Copa Municipios del Sur: el fixture va siempre en división C; no se ofrece selector.
if (!$es_modo_delegado && $es_torneo_municipios_sur && $torneo_activo && !empty($zonas)) {
    foreach ($zonas as $z) {
        if (strtoupper(trim($z['nombre'])) === 'C') {
            $zona_id = (int) $z['id'];
            break;
        }
    }
}

// Obtener categorías (orden: más grande por año)
$categorias_raw = [];
$result_categorias = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
while ($cat = $result_categorias->fetch_assoc()) {
    $categorias_raw[] = $cat;
}

// Si es un torneo de copa (no liga 18/20 equipos) y ya tenemos división seleccionada,
// filtrar categorías para mostrar SOLO las que realmente tienen partidos cargados
// para este torneo+zona. Así evitamos mostrar categorías que no juegan esa copa.
if ($es_torneo_copa && $zona_id) {
    $cats_filtradas = [];
    foreach ($categorias_raw as $cat) {
        $cid = (int)$cat['id'];
        $sql_cat_tiene_partidos = "
            SELECT 1
            FROM partidos p
            INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
            WHERE p.torneo_id = {$torneo_activo['id']}
              AND p.zona_id = $zona_id
              AND p.categoria_id = $cid
            LIMIT 1
        ";
        $r_has = $db->query($sql_cat_tiene_partidos);
        if ($r_has && $r_has->num_rows > 0) {
            $cats_filtradas[] = $cat;
        }
    }
    $categorias_raw = $cats_filtradas;
}

// Orden de carga: 1→+4, 2→+2, 3→+6, 4→más grande, 5→+7, 6→+5, 7→+3, 8→+1
$orden_carga = [4, 2, 6, 0, 7, 5, 3, 1];
$categorias = [];
foreach ($orden_carga as $idx) {
    if (isset($categorias_raw[$idx])) $categorias[] = $categorias_raw[$idx];
}
for ($i = count($orden_carga); $i < count($categorias_raw); $i++) {
    $categorias[] = $categorias_raw[$i];
}

// Obtener fechas del fixture
$fechas = [];
if ($torneo_activo && $zona_id) {
    $result_fechas = $db->query("SELECT id, numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = {$torneo_activo['id']} AND zona_id = $zona_id ORDER BY numero_fecha");
    while ($fecha = $result_fechas->fetch_assoc()) {
        $fechas[] = $fecha;
    }
}

// Si fecha_id viene por GET pero no existe en esta división/torneo, ignorarla (ej. cambio de torneo o fixture distinto)
if (!$es_modo_delegado && $torneo_activo && $zona_id && $fecha_id !== null && $fecha_id !== '' && !empty($fechas)) {
    $fecha_id_int = (int)$fecha_id;
    $existe = false;
    foreach ($fechas as $fx) {
        if ((int)$fx['numero_fecha'] === $fecha_id_int) {
            $existe = true;
            break;
        }
    }
    if (!$existe) {
        $fecha_id = null;
    } else {
        $fecha_id = $fecha_id_int;
    }
} elseif (!$es_modo_delegado && ($fecha_id !== null && $fecha_id !== '')) {
    $fecha_id = (int)$fecha_id;
}

$hoy_resultados = date('Y-m-d');

// No delegados: fecha por defecto = hoy si hay jornada hoy; si no, anterior en calendario a la próxima; etc.
if ($torneo_activo && !$es_modo_delegado && $zona_id && ($fecha_id === null || $fecha_id === '' || $fecha_id === false) && !empty($fechas)) {
    $fecha_def = resultados_fecha_defecto_por_calendario($fechas, $hoy_resultados);
    if ($fecha_def !== null) {
        $fecha_id = $fecha_def;
    }
}

// Obtener enfrentamientos (agrupados por equipos) de la fecha seleccionada
$enfrentamientos = [];
if ($torneo_activo && $zona_id && $fecha_id) {
    // Buscar el fecha_fixture_id correspondiente al numero_fecha
    $fecha_fixture_id = null;
    foreach ($fechas as $fecha) {
        if ($fecha['numero_fecha'] == $fecha_id) {
            $fecha_fixture_id = $fecha['id'];
            break;
        }
    }
    
    if ($fecha_fixture_id) {
        // Obtener todos los partidos de esta fecha (todas las categorías)
        // Si es delegado, solo partidos donde su club participa (local o visitante)
        $filtro_delegado = '';
        if (esDelegado()) {
            $dcid = (int)getDelegadoClubId();
            $filtro_delegado = " AND (el.club_id = $dcid OR ev.club_id = $dcid)";
        }
        $query = "SELECT p.*, 
                  el.club_id as local_club_id, cl.nombre as local_nombre,
                  ev.club_id as visitante_club_id, cv.nombre as visitante_nombre,
                  c.nombre as categoria_nombre, c.año_nacimiento
                  FROM partidos p
                  INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                  INNER JOIN clubes cl ON el.club_id = cl.id
                  INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                  INNER JOIN clubes cv ON ev.club_id = cv.id
                  INNER JOIN categorias c ON p.categoria_id = c.id
                  WHERE p.torneo_id = {$torneo_activo['id']} 
                  AND p.zona_id = $zona_id 
                  AND p.fecha_fixture_id = $fecha_fixture_id
                  AND UPPER(TRIM(cl.nombre)) NOT LIKE 'LIBRE%'
                  AND UPPER(TRIM(cv.nombre)) NOT LIKE 'LIBRE%'
                  $filtro_delegado
                  ORDER BY el.numero_equipo, ev.numero_equipo, c.año_nacimiento ASC";
        
        $result_partidos = $db->query($query);
        
        // Agrupar por enfrentamiento
        while ($partido = $result_partidos->fetch_assoc()) {
            $key = $partido['equipo_local_id'] . '_' . $partido['equipo_visitante_id'];
            
            if (!isset($enfrentamientos[$key])) {
                $enfrentamientos[$key] = [
                    'equipo_local_id' => $partido['equipo_local_id'],
                    'equipo_local_nombre' => $partido['local_nombre'],
                    'equipo_visitante_id' => $partido['equipo_visitante_id'],
                    'equipo_visitante_nombre' => $partido['visitante_nombre'],
                    'partidos' => []
                ];
            }
            
            $enfrentamientos[$key]['partidos'][$partido['categoria_id']] = $partido;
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
    <title>Cargar Resultados - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .enfrentamiento-card {
            margin-bottom: 0.75rem;
            border: 1px solid #dee2e6;
        }
        .enfrentamiento-card > form {
            padding: 0.2rem 0.3rem;
        }
        .goles-tabla {
            width: 100%;
            padding: 0;
            margin: 0;
        }
        .goles-tabla thead th {
            font-size: 0.7rem;
            font-weight: 600;
            color: #495057;
            padding: 0.15rem 0.1rem;
            text-align: center;
            border-bottom: 1px solid #dee2e6;
        }
        .goles-tabla thead th.equipo-th {
            text-align: left;
            width: 1%;
            white-space: nowrap;
            padding-right: 0.5rem;
        }
        .categorias-fila {
            display: grid;
            grid-template-columns: repeat(var(--num-cat, 8), 1fr);
            gap: 0.2rem;
            width: 100%;
        }
        .categorias-fila .gol-celda {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .categorias-fila .gol-celda .anio {
            font-size: 0.8rem;
            font-weight: 600;
            color: #495057;
            margin-bottom: 0.08rem;
        }
        .categorias-fila input {
            width: 34px;
            padding: 0.15rem 0.1rem;
            font-size: 0.82rem;
            font-weight: bold;
            text-align: center;
        }
        .equipo-row td.equipo-cell {
            font-weight: bold;
            font-size: 0.85rem;
            color: #0d6efd;
            padding-right: 0.5rem;
            vertical-align: middle;
            width: 1%;
            white-space: nowrap;
        }
        .equipo-row {
            padding: 0.08rem 0;
            border-bottom: 1px solid #eee;
        }
        .equipo-row:last-child {
            border-bottom: none;
        }
        .goles-tabla td {
            vertical-align: middle;
            padding: 0.1rem 0;
        }
        .enfrentamiento-card .card-footer {
            padding: 0.3rem 0.4rem;
        }
        .enfrentamiento-card .btn {
            font-size: 0.875rem;
            padding: 0.35rem 0.75rem;
        }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Cargar Resultados</h1>
        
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
        <?php elseif ($es_modo_delegado && $no_hay_fecha_hoy): ?>
            <div class="alert alert-info">
                Hoy no hay partidos programados para tu club. Solo podés cargar resultados el día en que se juega la fecha.
            </div>
        <?php else: ?>
            <?php if ($es_modo_delegado && $fecha_hoy_delegado): ?>
            <div class="alert alert-success mb-3">
                <strong>Cargar resultados - Fecha del día <?php echo htmlspecialchars($fecha_hoy_delegado); ?></strong><br>
                <small class="opacity-75">Solo podés cargar los partidos de tu club que se juegan hoy.</small>
            </div>
            <?php elseif (!$es_modo_delegado): ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5>Filtros</h5>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3">
                        <?php if (!empty($torneos_activos)): ?>
                        <div class="<?php echo $es_torneo_municipios_sur ? 'col-md-6' : 'col-md-4'; ?>">
                            <label for="torneo_id" class="form-label">Torneo</label>
                            <select class="form-select" id="torneo_id" name="torneo_id" onchange="(function(f){var z=f.querySelector('#zona_id');if(z)z.value='';var fd=f.querySelector('#fecha_id');if(fd)fd.value='';f.submit();})(this.form)">
                                <?php foreach ($torneos_activos as $t): ?>
                                    <option value="<?php echo (int)$t['id']; ?>" <?php echo ($torneo_activo && (int)$torneo_activo['id'] === (int)$t['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?><?php echo ((int)($t['principal'] ?? 0) === 1) ? ' *' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <?php if (!$es_torneo_municipios_sur): ?>
                        <div class="col-md-4">
                            <label for="zona_id" class="form-label">División</label>
                            <select class="form-select" id="zona_id" name="zona_id" required onchange="(function(f){var fd=f.querySelector('#fecha_id');if(fd)fd.value='';f.submit();})(this.form)">
                                <option value="">Seleccionar...</option>
                                <?php foreach ($zonas as $zona): ?>
                                    <option value="<?php echo $zona['id']; ?>" <?php echo $zona_id == $zona['id'] ? 'selected' : ''; ?>>
                                        División <?php echo $zona['nombre']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php else: ?>
                        <input type="hidden" name="zona_id" value="<?php echo (int) $zona_id; ?>">
                        <?php endif; ?>
                        <?php if ($zona_id): ?>
                            <div class="<?php echo $es_torneo_municipios_sur ? 'col-md-6' : 'col-md-4'; ?>">
                                <label for="fecha_id" class="form-label">Fecha</label>
                                <select class="form-select" id="fecha_id" name="fecha_id" required onchange="this.form.submit()">
                                    <option value="">Seleccionar...</option>
                                    <?php if (empty($fechas)): ?>
                                        <option value="" disabled>No hay fechas disponibles</option>
                                    <?php else: ?>
                                        <?php foreach ($fechas as $fecha): ?>
                                            <option value="<?php echo $fecha['numero_fecha']; ?>" <?php echo isset($fecha_id) && $fecha_id == $fecha['numero_fecha'] ? 'selected' : ''; ?>>
                                                Fecha <?php echo $fecha['numero_fecha']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                                <?php if (empty($fechas)): ?>
                                    <small class="text-danger d-block mt-1">
                                        <strong>⚠ No hay fechas disponibles para esta división.</strong><br>
                                        Primero debes cargar el fixture desde <a href="cargar_fixture.php">«Cargar fixture»</a>.
                                    </small>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($enfrentamientos)): ?>
                <div class="mb-3">
                    <h4>Fecha <?php echo $fecha_id; ?> - División <?php 
                    $zn = $es_modo_delegado ? $zona_nombre_delegado : '';
                    if (!$zn && $zona_id) { foreach ($zonas as $z) { if ((int)$z['id'] === (int)$zona_id) { $zn = $z['nombre']; break; } } }
                    echo htmlspecialchars($zn); 
                ?></h4>
                </div>
                <div class="row g-2">
                <?php 
                $num_categorias = count($categorias);
                $tabbase = 0; 
                foreach ($enfrentamientos as $enfrentamiento): 
                    // Orden de tab: local cat1 → visitante cat1 → local cat2 → visitante cat2 → … → Guardar
                    $tabbase_actual = $tabbase;
                    $tabbase += 2 * $num_categorias + 2; // inputs + Guardar + Borrar
                ?>
                    <div class="col-lg-6 col-xl-6">
                    <div class="card enfrentamiento-card h-100">
                        <form method="POST">
                            <input type="hidden" name="guardar_resultados" value="1">
                            <input type="hidden" name="torneo_id" value="<?php echo $torneo_activo ? (int)$torneo_activo['id'] : 0; ?>">
                            <input type="hidden" name="zona_id" value="<?php echo $zona_id; ?>">
                            <input type="hidden" name="fecha_id" value="<?php echo $fecha_id; ?>">
                            <input type="hidden" name="equipo_local_id" value="<?php echo $enfrentamiento['equipo_local_id']; ?>">
                            <input type="hidden" name="equipo_visitante_id" value="<?php echo $enfrentamiento['equipo_visitante_id']; ?>">
                            
                            <?php $num_cat = count($categorias); ?>
                            <table class="goles-tabla">
                                <thead>
                                    <tr>
                                        <th class="equipo-th">Equipo</th>
                                        <th>
                                            <div class="categorias-fila" style="--num-cat: <?php echo $num_cat; ?>">
                                                <?php foreach ($categorias as $c): ?>
                                                    <div class="gol-celda"><span class="anio"><?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre']); ?></span></div>
                                                <?php endforeach; ?>
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="equipo-row">
                                        <td class="equipo-cell"><?php echo htmlspecialchars($enfrentamiento['equipo_local_nombre']); ?></td>
                                        <td>
                                            <div class="categorias-fila" style="--num-cat: <?php echo $num_cat; ?>">
                                                <?php foreach ($categorias as $idx => $categoria): 
                                                    $partido = isset($enfrentamiento['partidos'][$categoria['id']]) ? $enfrentamiento['partidos'][$categoria['id']] : null;
                                                    $goles_local = $partido ? $partido['goles_local'] : '';
                                                    $tab_local = $tabbase_actual + 1 + $idx * 2;
                                                ?>
                                                <div class="gol-celda">
                                                    <input type="number" name="goles_local_<?php echo $categoria['id']; ?>" class="form-control form-control-sm" min="0" value="<?php echo ($goles_local !== null && $goles_local !== '') || $goles_local === 0 ? $goles_local : ''; ?>" tabindex="<?php echo $tab_local; ?>">
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr class="equipo-row">
                                        <td class="equipo-cell"><?php echo htmlspecialchars($enfrentamiento['equipo_visitante_nombre']); ?></td>
                                        <td>
                                            <div class="categorias-fila" style="--num-cat: <?php echo $num_cat; ?>">
                                                <?php foreach ($categorias as $idx => $categoria): 
                                                    $partido = isset($enfrentamiento['partidos'][$categoria['id']]) ? $enfrentamiento['partidos'][$categoria['id']] : null;
                                                    $goles_visitante = $partido ? $partido['goles_visitante'] : '';
                                                    $tab_visitante = $tabbase_actual + 2 + $idx * 2;
                                                ?>
                                                <div class="gol-celda">
                                                    <input type="number" name="goles_visitante_<?php echo $categoria['id']; ?>" class="form-control form-control-sm" min="0" value="<?php echo ($goles_visitante !== null && $goles_visitante !== '') || $goles_visitante === 0 ? $goles_visitante : ''; ?>" tabindex="<?php echo $tab_visitante; ?>">
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <?php if ($es_torneo_copa): ?>
                                <?php
                                // Calcular puntos totales actuales por club en este enfrentamiento (2-1-0) para mostrar ayuda
                                $pts_local = 0;
                                $pts_visitante = 0;
                                foreach ($categorias as $categoria_tmp) {
                                    $p_tmp = isset($enfrentamiento['partidos'][$categoria_tmp['id']]) ? $enfrentamiento['partidos'][$categoria_tmp['id']] : null;
                                    if ($p_tmp && $p_tmp['jugado'] && $p_tmp['goles_local'] !== null && $p_tmp['goles_visitante'] !== null) {
                                        if ((int)$p_tmp['goles_local'] > (int)$p_tmp['goles_visitante']) {
                                            $pts_local += 2;
                                        } elseif ((int)$p_tmp['goles_local'] < (int)$p_tmp['goles_visitante']) {
                                            $pts_visitante += 2;
                                        } else {
                                            $pts_local += 1;
                                            $pts_visitante += 1;
                                        }
                                    }
                                }
                                // Buscar si ya hay definición por penales guardada
                                $ganador_penales_existente = '';
                                if (isset($db) && isset($torneo_activo['id'])) {
                                    $tid_pen = (int)$torneo_activo['id'];
                                    $sql_pen = "
                                        SELECT ganador_penales
                                        FROM copa_penales
                                        WHERE torneo_id = $tid_pen
                                          AND zona_id = $zona_id
                                          AND numero_fecha = $fecha_id
                                          AND equipo_local_id = {$enfrentamiento['equipo_local_id']}
                                          AND equipo_visitante_id = {$enfrentamiento['equipo_visitante_id']}
                                        LIMIT 1
                                    ";
                                    $r_pen = @$db->query($sql_pen);
                                    if ($r_pen && $r_pen->num_rows > 0) {
                                        $ganador_penales_existente = $r_pen->fetch_assoc()['ganador_penales'];
                                    }
                                }
                                ?>
                                <div class="mt-2 small">
                                    <strong>Puntos totales (copa por clubes):</strong>
                                    <?php echo htmlspecialchars($enfrentamiento['equipo_local_nombre']); ?>: <?php echo $pts_local; ?>
                                    &nbsp;–&nbsp;
                                    <?php echo htmlspecialchars($enfrentamiento['equipo_visitante_nombre']); ?>: <?php echo $pts_visitante; ?>
                                </div>
                                <?php if ($pts_local === $pts_visitante && ($pts_local + $pts_visitante) > 0): ?>
                                    <div class="mt-1">
                                        <label class="form-label form-label-sm mb-1"><strong>Definición por penales (quién pasa de ronda)</strong></label>
                                        <select name="ganador_penales" class="form-select form-select-sm" style="max-width: 320px;">
                                            <option value="">Empate (aún sin definir)</option>
                                            <option value="L" <?php echo $ganador_penales_existente === 'L' ? 'selected' : ''; ?>>
                                                Pasa <?php echo htmlspecialchars($enfrentamiento['equipo_local_nombre']); ?> por penales
                                            </option>
                                            <option value="V" <?php echo $ganador_penales_existente === 'V' ? 'selected' : ''; ?>>
                                                Pasa <?php echo htmlspecialchars($enfrentamiento['equipo_visitante_nombre']); ?> por penales
                                            </option>
                                        </select>
                                    </div>
                                <?php elseif ($pts_local !== $pts_visitante && ($pts_local + $pts_visitante) > 0): ?>
                                    <div class="mt-1 text-muted small">
                                        <?php if ($pts_local > $pts_visitante): ?>
                                            Pasa <?php echo htmlspecialchars($enfrentamiento['equipo_local_nombre']); ?> por puntos.
                                        <?php else: ?>
                                            Pasa <?php echo htmlspecialchars($enfrentamiento['equipo_visitante_nombre']); ?> por puntos.
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                            <div class="card-footer d-flex gap-2 align-items-center flex-wrap">
                                <button type="submit" class="btn btn-primary" tabindex="<?php echo $tabbase_actual + 2 * $num_categorias + 1; ?>">
                                    Guardar Resultados
                                </button>
                        </form>
                        <?php if (getUsuarioNivel() === 'admin'): ?>
                        <form method="POST" class="d-inline ms-auto form-borrar-resultados">
                            <input type="hidden" name="borrar_resultados" value="1">
                            <input type="hidden" name="torneo_id" value="<?php echo $torneo_activo ? (int)$torneo_activo['id'] : 0; ?>">
                            <input type="hidden" name="zona_id" value="<?php echo $zona_id; ?>">
                            <input type="hidden" name="fecha_id" value="<?php echo $fecha_id; ?>">
                            <input type="hidden" name="equipo_local_id" value="<?php echo $enfrentamiento['equipo_local_id']; ?>">
                            <input type="hidden" name="equipo_visitante_id" value="<?php echo $enfrentamiento['equipo_visitante_id']; ?>">
                            <button type="button" class="btn btn-outline-danger btn-confirmar-borrar" tabindex="<?php echo $tabbase_actual + 2 * $num_categorias + 2; ?>">
                                Borrar
                            </button>
                        </form>
                        <?php endif; ?>
                            </div>
                    </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php elseif ($zona_id && $fecha_id): ?>
                <div class="alert alert-info">
                    <?php echo esDelegado() ? 'No hay partidos de tu club en esta zona/fecha.' : 'No hay partidos cargados para esta fecha. Primero debes crear el fixture.'; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Modal confirmar borrar resultados -->
    <div class="modal fade" id="modalConfirmarBorrar" tabindex="-1" aria-labelledby="modalConfirmarBorrarLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalConfirmarBorrarLabel">Confirmar borrado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    ¿Borrar todos los resultados de este enfrentamiento? Las tablas se actualizarán.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" id="btnCancelarBorrar" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-danger" id="btnAceptarBorrar">Aceptar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function() {
        var modal = document.getElementById('modalConfirmarBorrar');
        if (!modal) return;
        var formAPedir = null;
        document.querySelectorAll('.btn-confirmar-borrar').forEach(function(btn) {
            btn.addEventListener('click', function() {
                formAPedir = this.closest('form');
                if (formAPedir) {
                    var m = new bootstrap.Modal(modal);
                    m.show();
                }
            });
        });
        modal.addEventListener('shown.bs.modal', function() {
            document.getElementById('btnCancelarBorrar').focus();
        });
        document.getElementById('btnCancelarBorrar').addEventListener('click', function() {
            formAPedir = null;
        });
        document.getElementById('btnAceptarBorrar').addEventListener('click', function() {
            if (formAPedir) {
                formAPedir.submit();
            }
            formAPedir = null;
            bootstrap.Modal.getInstance(modal).hide();
        });
    })();
    </script>
</body>
</html>
