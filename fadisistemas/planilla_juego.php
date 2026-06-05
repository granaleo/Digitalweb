<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/TorneosHelper.php';
require_once __DIR__ . '/includes/fadi_planilla_incidencias.php';

requireAuth();
if (!esAdmin() && !tienePermiso('fichaje') && !tienePermiso('planillas') && !esDelegado() && !esArbitro()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}
$planilla_qr_mode = defined('PLANILLA_JUEGO_QR_MODE') && PLANILLA_JUEGO_QR_MODE;
$planilla_self_script = $planilla_qr_mode ? 'planilla_juego_qr.php' : 'planilla_juego.php';

$es_admin = esAdmin();
$es_delegado = function_exists('esDelegado') && esDelegado();
$es_arbitro = function_exists('esArbitro') && esArbitro();
$delegado_club_id = ($es_delegado && function_exists('getDelegadoClubId')) ? (int)getDelegadoClubId() : 0;
$mensaje_arbitro_planilla = '';
$arbitro_designado_nombre_completo = ''; // persona(es) asignada(s) al cruce (todas las categorías); solo lectura en planilla

function numeroEnLetrasEs($n) {
    $n = (int)$n;
    if ($n < 0) $n = -$n;
    $map = [
        0 => 'cero',
        1 => 'uno',
        2 => 'dos',
        3 => 'tres',
        4 => 'cuatro',
        5 => 'cinco',
        6 => 'seis',
        7 => 'siete',
        8 => 'ocho',
        9 => 'nueve',
        10 => 'diez',
        11 => 'once',
        12 => 'doce',
        13 => 'trece',
        14 => 'catorce',
        15 => 'quince',
        16 => 'dieciséis',
        17 => 'diecisiete',
        18 => 'dieciocho',
        19 => 'diecinueve',
        20 => 'veinte',
        30 => 'treinta',
        40 => 'cuarenta',
        50 => 'cincuenta',
        60 => 'sesenta',
        70 => 'setenta',
        80 => 'ochenta',
        90 => 'noventa',
    ];
    if (isset($map[$n])) return $map[$n];
    if ($n < 30) return 'veinti' . $map[$n - 20];
    if ($n < 100) {
        $decenas = (int)floor($n / 10) * 10;
        $unidad = $n % 10;
        return $map[$decenas] . ' y ' . $map[$unidad];
    }
    return (string)$n;
}

$db = Database::getInstance();

$tiene_col_arbitro_partido = false;
$r_col_arb = @$db->query("SHOW COLUMNS FROM partidos LIKE 'arbitro_persona_id'");
if ($r_col_arb && $r_col_arb->num_rows > 0) {
    $tiene_col_arbitro_partido = true;
}
$tiene_col_arbitro_partido_2 = false;
$r_col_arb2 = @$db->query("SHOW COLUMNS FROM partidos LIKE 'arbitro_persona_id_2'");
if ($r_col_arb2 && $r_col_arb2->num_rows > 0) {
    $tiene_col_arbitro_partido_2 = true;
}

// Verificar tablas
$tablas_ok = false;
$tablas_planilla_ok = false;
$r = $db->query("SHOW TABLES LIKE 'personas'");
if ($r && $r->num_rows > 0) {
    $r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
    $tablas_ok = ($r2 && $r2->num_rows > 0);
}
$r = $db->query("SHOW TABLES LIKE 'planilla_partido'");
if ($r && $r->num_rows > 0) {
    $r2 = $db->query("SHOW TABLES LIKE 'planilla_linea'");
    $tablas_planilla_ok = ($r2 && $r2->num_rows > 0);
}
$tabla_excluidos_ok = false;
$r = $db->query("SHOW TABLES LIKE 'planilla_excluidos'");
if ($r && $r->num_rows > 0) $tabla_excluidos_ok = true;
$columnas_sale_existen = false;
if ($tablas_planilla_ok) {
    $rc = @$db->query("SHOW COLUMNS FROM planilla_partido LIKE 'cambio_local_1_sale'");
    if ($rc && $rc->num_rows > 0) $columnas_sale_existen = true;
}
$tabla_incidencias_detalle_ok = fadi_planilla_tabla_incidencias_detalle($db);

$torneo_activo = null;
$torneos_activos = [];
$clubes = [];
$categorias = [];
$jugadores_local = [];
$jugadores_visitante = [];
$delegados_local = [];
$delegados_visitante = [];
$zonas = [];
$fechas = [];
$partidos_lista = [];
$club_local_nombre = '';
$club_visitante_nombre = '';
$club_local_escudo = '';
$club_visitante_escudo = '';
$categoria_nombre = '';
$torneo_id = 0;
$lineas_guardadas = []; // fichaje_id => ['goles'=>n, 'mano'=>n, 'amarillas'=>n, 'roja'=>n]
$planilla_datos = []; // arbitro_nombre, control_mesa_local, control_mesa_visitante, hora_inicio, cambio_local_1..6, cambio_visitante_1..6, tiene_informe
$total_goles_local = 0;
$total_goles_visitante = 0;
$planilla_id = 0;
$excluidos_local = [];
$excluidos_visitante = [];

if ($tablas_ok) {
    // Todos los torneos activos; predeterminado primero (principal), luego año/id
    $order_torneo = 'año DESC, id DESC';
    $chk_pr = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
    if ($chk_pr && $chk_pr->num_rows > 0) {
        $order_torneo = 'principal DESC, ' . $order_torneo;
    }
    $r = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_torneo");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $torneos_activos[] = $row;
        }
    }
    $torneo_id_get = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
    if ($torneo_id_get > 0) {
        foreach ($torneos_activos as $t) {
            if ((int)$t['id'] === $torneo_id_get) {
                $torneo_activo = $t;
                break;
            }
        }
    }
    if (!$torneo_activo && !empty($torneos_activos)) {
        $principal = getTorneoPrincipal();
        if ($principal) {
            $pid = (int)$principal['id'];
            foreach ($torneos_activos as $t) {
                if ((int)$t['id'] === $pid) {
                    $torneo_activo = $t;
                    break;
                }
            }
        }
        if (!$torneo_activo) {
            $torneo_activo = $torneos_activos[0];
        }
    }
    $torneo_id = $torneo_activo ? (int)$torneo_activo['id'] : 0;

    // Árbitro: solo el torneo de su fichaje (ignora otros torneos en la lista)
    if ($es_arbitro && function_exists('getArbitroTorneoId')) {
        $tid_arb = (int)getArbitroTorneoId();
        if ($tid_arb > 0) {
            $torneo_activo = null;
            foreach ($torneos_activos as $t) {
                if ((int)$t['id'] === $tid_arb) {
                    $torneo_activo = $t;
                    break;
                }
            }
            if (!$torneo_activo) {
                $r_one = $db->query("SELECT * FROM torneos WHERE id = $tid_arb LIMIT 1");
                if ($r_one && $r_one->num_rows > 0) {
                    $torneo_activo = $r_one->fetch_assoc();
                }
            }
            $torneo_id = $tid_arb;
            if ($torneo_activo) {
                $torneos_activos = [$torneo_activo];
            }
        }
    }

    $r = $db->query("SELECT id, nombre, escudo FROM clubes WHERE activo = 1 ORDER BY nombre");
    if ($r) while ($row = $r->fetch_assoc()) $clubes[] = $row;
    $r = $db->query("SELECT id, nombre, año_nacimiento FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
    if ($r) while ($row = $r->fetch_assoc()) $categorias[] = $row;
    $categoria_año_por_id = [];
    foreach ($categorias as $c) {
        if (isset($c['id'], $c['año_nacimiento'])) $categoria_año_por_id[(int)$c['id']] = (int)$c['año_nacimiento'];
    }
    // Zonas/divisiones del torneo activo
    if ($torneo_id) {
        if ($es_delegado && $delegado_club_id > 0) {
            $sql_zonas = "SELECT DISTINCT z.id, z.nombre
                FROM zonas_torneo z
                INNER JOIN equipos_torneo et ON et.zona_id = z.id AND et.torneo_id = z.torneo_id
                WHERE z.torneo_id = " . (int)$torneo_id . "
                  AND et.club_id = " . (int)$delegado_club_id . "
                  AND et.activo = 1
                ORDER BY z.nombre";
            $rz = $db->query($sql_zonas);
        } else {
            $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $torneo_id ORDER BY nombre");
        }
        if ($rz) while ($row = $rz->fetch_assoc()) $zonas[] = $row;
    }
}

$zona_id = isset($_GET['zona_id']) ? (int)$_GET['zona_id'] : 0;
$fecha_id = isset($_GET['fecha_id']) ? (int)$_GET['fecha_id'] : 0; // numero_fecha
$partido_id = isset($_GET['partido_id']) ? (int)$_GET['partido_id'] : 0;
$categoria_id = isset($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0;
$club_local_id = isset($_GET['club_local_id']) ? (int)$_GET['club_local_id'] : 0;
$club_visitante_id = isset($_GET['club_visitante_id']) ? (int)$_GET['club_visitante_id'] : 0;

// Delegado/representante: usar división permitida por defecto.
if ($es_delegado && $zona_id <= 0 && !empty($zonas)) {
    $zona_id = (int)($zonas[0]['id'] ?? 0);
}

// Si cambió el torneo y la división no pertenece a ese torneo, limpiar selección en cascada
if ($tablas_ok && $torneo_id && $zona_id && !empty($zonas)) {
    $zona_ok = false;
    foreach ($zonas as $z) {
        if ((int)$z['id'] === $zona_id) {
            $zona_ok = true;
            break;
        }
    }
    if (!$zona_ok) {
        $zona_id = 0;
        $fecha_id = 0;
        $partido_id = 0;
        $categoria_id = 0;
        $club_local_id = 0;
        $club_visitante_id = 0;
    }
}

/** Query string base para redirecciones (mantiene torneo y selección de planilla) */
function planilla_juego_url_params($torneo_id_p, $zona_id_p, $fecha_id_p, $partido_id_p, $extra = []) {
    $q = [];
    if ($torneo_id_p > 0) {
        $q['torneo_id'] = (int)$torneo_id_p;
    }
    if ($zona_id_p > 0) {
        $q['zona_id'] = (int)$zona_id_p;
    }
    if ($fecha_id_p > 0) {
        $q['fecha_id'] = (int)$fecha_id_p;
    }
    if ($partido_id_p > 0) {
        $q['partido_id'] = (int)$partido_id_p;
    }
    foreach ($extra as $k => $v) {
        if ($v !== '' && $v !== null) {
            $q[$k] = $v;
        }
    }
    return $q ? ('?' . http_build_query($q)) : '';
}

function planilla_juego_redirect_script($self_script, $torneo_id_p, $zona_id_p, $fecha_id_p, $partido_id_p, $extra = []) {
    return $self_script . planilla_juego_url_params($torneo_id_p, $zona_id_p, $fecha_id_p, $partido_id_p, $extra);
}

// POST: admin asigna persona-árbitro a todos los partidos del mismo cruce (misma fecha/zona/local/visitante, todas las categorías)
if ($tablas_ok && $es_admin && $tiene_col_arbitro_partido && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_arbitro_partido'])) {
    $pid = (int)($_POST['partido_arbitro_id'] ?? 0);
    $torneo_post = (int)($_POST['torneo_id_arb'] ?? 0);
    $zona_post = (int)($_POST['zona_id_arb'] ?? 0);
    $fecha_post = (int)($_POST['fecha_id_arb'] ?? 0);
    $pers_sel = isset($_POST['arbitro_persona_asignado']) ? (int)$_POST['arbitro_persona_asignado'] : 0;
    $pers_sel_2 = ($tiene_col_arbitro_partido_2 && isset($_POST['arbitro_persona_asignado_2'])) ? (int)$_POST['arbitro_persona_asignado_2'] : 0;
    if ($pid > 0 && $torneo_post > 0) {
        $r0 = $db->query("
            SELECT p.fecha_fixture_id, p.zona_id, p.equipo_local_id, p.equipo_visitante_id,
                   el.club_id AS club_local_id, ev.club_id AS club_visitante_id
            FROM partidos p
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            WHERE p.id = " . (int)$pid . " AND p.torneo_id = " . (int)$torneo_post . "
            LIMIT 1
        ");
        if ($r0 && $r0->num_rows > 0) {
            $p0 = $r0->fetch_assoc();
            $ff = (int) $p0['fecha_fixture_id'];
            $zn = (int) $p0['zona_id'];
            $el = (int) $p0['equipo_local_id'];
            $ev = (int) $p0['equipo_visitante_id'];
            $cloc = (int) $p0['club_local_id'];
            $cvis = (int) $p0['club_visitante_id'];
            if ($tiene_col_arbitro_partido_2 && $pers_sel > 0 && $pers_sel_2 > 0 && $pers_sel === $pers_sel_2) {
                header('Location: ' . planilla_juego_redirect_script($planilla_self_script, $torneo_post, $zona_post, $fecha_post, $pid > 0 ? $pid : 0, ['error' => 'arbitro_duplicado']));
                exit;
            }
            if ($pers_sel <= 0) {
                if ($tiene_col_arbitro_partido_2) {
                    $stmt_ap = $db->prepare('UPDATE partidos SET arbitro_persona_id = NULL, arbitro_persona_id_2 = NULL WHERE torneo_id = ? AND fecha_fixture_id = ? AND zona_id = ? AND equipo_local_id = ? AND equipo_visitante_id = ?');
                } else {
                    $stmt_ap = $db->prepare('UPDATE partidos SET arbitro_persona_id = NULL WHERE torneo_id = ? AND fecha_fixture_id = ? AND zona_id = ? AND equipo_local_id = ? AND equipo_visitante_id = ?');
                }
                $stmt_ap->bind_param('iiiii', $torneo_post, $ff, $zn, $el, $ev);
                $stmt_ap->execute();
                if ($tablas_planilla_ok) {
                    $db->query('UPDATE planilla_partido SET arbitro_nombre = NULL WHERE torneo_id = ' . (int)$torneo_post . " AND club_local_id = $cloc AND club_visitante_id = $cvis");
                }
            } else {
                if ($tiene_col_arbitro_partido_2) {
                    $sql_v2 = ($pers_sel_2 > 0) ? (string) (int) $pers_sel_2 : 'NULL';
                    $db->query('UPDATE partidos SET arbitro_persona_id = ' . (int) $pers_sel . ', arbitro_persona_id_2 = ' . $sql_v2
                        . ' WHERE torneo_id = ' . (int) $torneo_post . ' AND fecha_fixture_id = ' . (int) $ff . ' AND zona_id = ' . (int) $zn
                        . ' AND equipo_local_id = ' . (int) $el . ' AND equipo_visitante_id = ' . (int) $ev);
                } else {
                    $stmt_ap = $db->prepare('UPDATE partidos SET arbitro_persona_id = ? WHERE torneo_id = ? AND fecha_fixture_id = ? AND zona_id = ? AND equipo_local_id = ? AND equipo_visitante_id = ?');
                    $stmt_ap->bind_param('iiiiii', $pers_sel, $torneo_post, $ff, $zn, $el, $ev);
                    $stmt_ap->execute();
                }
                $nom_parts = [];
                foreach ([$pers_sel, $tiene_col_arbitro_partido_2 ? $pers_sel_2 : 0] as $apid_nom) {
                    if ($apid_nom <= 0) {
                        continue;
                    }
                    $rn = $db->query('SELECT apellido, nombre FROM personas WHERE id = ' . (int) $apid_nom . ' LIMIT 1');
                    if ($rn && $rn->num_rows > 0) {
                        $prow = $rn->fetch_assoc();
                        $nom_parts[] = trim(($prow['apellido'] ?? '') . ', ' . ($prow['nombre'] ?? ''));
                    }
                }
                $nom_arb = implode(' / ', array_filter($nom_parts));
                if ($nom_arb !== '' && $tablas_planilla_ok) {
                    $nom_esc = $db->escape($nom_arb);
                    $db->query("UPDATE planilla_partido SET arbitro_nombre = '$nom_esc' WHERE torneo_id = " . (int) $torneo_post . " AND club_local_id = $cloc AND club_visitante_id = $cvis");
                }
            }
            $det_arb = ($pers_sel <= 0)
                ? 'Quitar árbitros del cruce (partidos + planilla_partido)'
                : ('persona_id ' . $pers_sel . ($tiene_col_arbitro_partido_2 && $pers_sel_2 > 0 ? ' + ' . $pers_sel_2 : ''));
            auditLog('modificacion', 'planilla_juego', 'Árbitro en cruce partidos/planilla', 'Torneo ' . $torneo_post . ' partido_id=' . $pid . ' ' . $det_arb);
        }
    }
    header('Location: ' . planilla_juego_redirect_script($planilla_self_script, $torneo_post, $zona_post, $fecha_post, $pid > 0 ? $pid : 0, ['arbitro_asignado' => 1]));
    exit;
}

// POST: quitar jugador de la planilla (solo de esta planilla; el repre solo puede quitar de su club)
if ($tablas_ok && $tablas_planilla_ok && $tabla_excluidos_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quitar_jugador'])) {
    $fichaje_id_quitar = isset($_POST['fichaje_id']) ? (int)$_POST['fichaje_id'] : 0;
    $torneo_id_q = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : $torneo_id;
    $categoria_id_q = isset($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : $categoria_id;
    $club_local_id_q = isset($_POST['club_local_id']) ? (int)$_POST['club_local_id'] : $club_local_id;
    $club_visitante_id_q = isset($_POST['club_visitante_id']) ? (int)$_POST['club_visitante_id'] : $club_visitante_id;
    $zona_id_q = isset($_POST['zona_id']) ? (int)$_POST['zona_id'] : $zona_id;
    $fecha_id_q = isset($_POST['fecha_id']) ? (int)$_POST['fecha_id'] : $fecha_id;
    $partido_id_q = isset($_POST['partido_id']) ? (int)$_POST['partido_id'] : $partido_id;
    if ($fichaje_id_quitar > 0 && $torneo_id_q && $categoria_id_q && $club_local_id_q && $club_visitante_id_q && $club_local_id_q !== $club_visitante_id_q) {
        $planilla_id_quitar = fadi_planilla_obtener_id($db, $torneo_id_q, $categoria_id_q, $club_local_id_q, $club_visitante_id_q, $partido_id_q);
        if ($planilla_id_quitar <= 0) {
            if (fadi_planilla_col_partido_id($db) && $partido_id_q > 0) {
                $ins_plan = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id, partido_id) VALUES (?,?,?,?,?)");
                $ins_plan->bind_param("iiiii", $torneo_id_q, $categoria_id_q, $club_local_id_q, $club_visitante_id_q, $partido_id_q);
            } else {
                $ins_plan = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id) VALUES (?,?,?,?)");
                $ins_plan->bind_param("iiii", $torneo_id_q, $categoria_id_q, $club_local_id_q, $club_visitante_id_q);
            }
            $ins_plan->execute();
            $planilla_id_quitar = (int)$db->getLastInsertId();
        }
        if ($planilla_id_quitar > 0) {
            $estado_cerrada_actual = false;
            $cerrada_por_confirmacion = false;
            $st_pc = $db->prepare("SELECT estado, cerrado_local, cerrado_visitante, cerrado_arbitro FROM planilla_partido WHERE id = ? LIMIT 1");
            if ($st_pc) {
                $st_pc->bind_param("i", $planilla_id_quitar);
                $st_pc->execute();
                $rs_pc = $st_pc->get_result();
                if ($rs_pc && $rs_pc->num_rows > 0) {
                    $row_pc = $rs_pc->fetch_assoc();
                    $estado_cerrada_actual = ((string)($row_pc['estado'] ?? 'abierta')) === 'cerrada';
                    $cerrada_por_confirmacion = !empty($row_pc['cerrado_local']) || !empty($row_pc['cerrado_visitante']) || !empty($row_pc['cerrado_arbitro']);
                }
            }
            $club_del_fichaje = 0;
            $r_f = $db->query("SELECT club_id FROM fichajes_torneo WHERE id = $fichaje_id_quitar LIMIT 1");
            if ($r_f && $r_f->num_rows > 0) $club_del_fichaje = (int)$r_f->fetch_assoc()['club_id'];
            $puede = $es_admin || ($es_delegado && $delegado_club_id > 0 && (int)$club_del_fichaje === $delegado_club_id);
            if (!$estado_cerrada_actual && !$cerrada_por_confirmacion && $puede) {
                $db->query("INSERT IGNORE INTO planilla_excluidos (planilla_partido_id, fichaje_id) VALUES ($planilla_id_quitar, $fichaje_id_quitar)");
                $db->query("DELETE FROM planilla_linea WHERE planilla_partido_id = $planilla_id_quitar AND fichaje_id = $fichaje_id_quitar");
                fadi_planilla_sincronizar_incidencias_detalle($db, $planilla_id_quitar);
                auditLog('modificacion', 'planilla_juego', 'Quitar jugador de planilla (excluido)', 'planilla_partido_id=' . $planilla_id_quitar . ' fichaje_id=' . $fichaje_id_quitar . ' torneo=' . $torneo_id_q . ' cat=' . $categoria_id_q);
            }
        }
    }
    $redir = planilla_juego_redirect_script($planilla_self_script, $torneo_id_q, $zona_id_q, $fecha_id_q, $partido_id_q, [
        'categoria_id' => $categoria_id_q,
        'club_local_id' => $club_local_id_q,
        'club_visitante_id' => $club_visitante_id_q,
        'scroll_restore' => 1,
    ]);
    header('Location: ' . $redir);
    exit;
}

// POST: volver a agregar jugador a la planilla (quitar de planilla_excluidos)
if ($tablas_ok && $tablas_planilla_ok && $tabla_excluidos_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['agregar_jugador'])) {
    $fichaje_id_agregar = isset($_POST['fichaje_id']) ? (int)$_POST['fichaje_id'] : 0;
    $torneo_id_a = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : $torneo_id;
    $categoria_id_a = isset($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : $categoria_id;
    $club_local_id_a = isset($_POST['club_local_id']) ? (int)$_POST['club_local_id'] : $club_local_id;
    $club_visitante_id_a = isset($_POST['club_visitante_id']) ? (int)$_POST['club_visitante_id'] : $club_visitante_id;
    $zona_id_a = isset($_POST['zona_id']) ? (int)$_POST['zona_id'] : $zona_id;
    $fecha_id_a = isset($_POST['fecha_id']) ? (int)$_POST['fecha_id'] : $fecha_id;
    $partido_id_a = isset($_POST['partido_id']) ? (int)$_POST['partido_id'] : $partido_id;
    if ($fichaje_id_agregar > 0 && $torneo_id_a && $categoria_id_a && $club_local_id_a && $club_visitante_id_a && $club_local_id_a !== $club_visitante_id_a) {
        $planilla_id_agregar = fadi_planilla_obtener_id($db, $torneo_id_a, $categoria_id_a, $club_local_id_a, $club_visitante_id_a, $partido_id_a);
        if ($planilla_id_agregar > 0) {
            $estado_cerrada_actual = false;
            $cerrada_por_confirmacion = false;
            $st_pc = $db->prepare("SELECT estado, cerrado_local, cerrado_visitante, cerrado_arbitro FROM planilla_partido WHERE id = ? LIMIT 1");
            if ($st_pc) {
                $st_pc->bind_param("i", $planilla_id_agregar);
                $st_pc->execute();
                $rs_pc = $st_pc->get_result();
                if ($rs_pc && $rs_pc->num_rows > 0) {
                    $row_pc = $rs_pc->fetch_assoc();
                    $estado_cerrada_actual = ((string)($row_pc['estado'] ?? 'abierta')) === 'cerrada';
                    $cerrada_por_confirmacion = !empty($row_pc['cerrado_local']) || !empty($row_pc['cerrado_visitante']) || !empty($row_pc['cerrado_arbitro']);
                }
            }
            $club_del_fichaje = 0;
            $r_f = $db->query("SELECT club_id FROM fichajes_torneo WHERE id = $fichaje_id_agregar LIMIT 1");
            if ($r_f && $r_f->num_rows > 0) $club_del_fichaje = (int)$r_f->fetch_assoc()['club_id'];
            $puede = $es_admin || ($es_delegado && $delegado_club_id > 0 && (int)$club_del_fichaje === $delegado_club_id);
            if (!$estado_cerrada_actual && !$cerrada_por_confirmacion && $puede && ((int)$club_del_fichaje === $club_local_id_a || (int)$club_del_fichaje === $club_visitante_id_a)) {
                $db->query("DELETE FROM planilla_excluidos WHERE planilla_partido_id = $planilla_id_agregar AND fichaje_id = $fichaje_id_agregar");
                fadi_planilla_sincronizar_incidencias_detalle($db, $planilla_id_agregar);
                auditLog('modificacion', 'planilla_juego', 'Volver jugador a planilla (quitar exclusión)', 'planilla_partido_id=' . $planilla_id_agregar . ' fichaje_id=' . $fichaje_id_agregar . ' torneo=' . $torneo_id_a . ' cat=' . $categoria_id_a);
            }
        }
    }
    $redir = planilla_juego_redirect_script($planilla_self_script, $torneo_id_a, $zona_id_a, $fecha_id_a, $partido_id_a, [
        'categoria_id' => $categoria_id_a,
        'club_local_id' => $club_local_id_a,
        'club_visitante_id' => $club_visitante_id_a,
        'scroll_restore' => 1,
    ]);
    header('Location: ' . $redir);
    exit;
}

// POST AJAX (modo QR): paso 1 — validar carnet (sin modificar planilla)
if ($planilla_qr_mode && $tablas_ok && $tablas_planilla_ok && $tabla_excluidos_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['scan_validar_jugador'])) {
    header('Content-Type: application/json; charset=UTF-8');
    $resp = ['ok' => false, 'mensaje' => 'No se pudo validar el escaneo.'];
    $torneo_id_s = (int)($_POST['torneo_id'] ?? 0);
    $categoria_id_s = (int)($_POST['categoria_id'] ?? 0);
    $club_local_id_s = (int)($_POST['club_local_id'] ?? 0);
    $club_visitante_id_s = (int)($_POST['club_visitante_id'] ?? 0);
    $partido_id_s = (int)($_POST['partido_id'] ?? 0);
    $dni_raw = trim((string)($_POST['dni'] ?? ''));
    $dni_s = preg_replace('/[^0-9]/', '', $dni_raw);

    if ($torneo_id_s <= 0 || $categoria_id_s <= 0 || $club_local_id_s <= 0 || $club_visitante_id_s <= 0 || $partido_id_s <= 0 || $club_local_id_s === $club_visitante_id_s) {
        $resp['mensaje'] = 'Faltan datos del partido para validar el jugador.';
        $resp['categoria_en_juego_año'] = null;
        echo json_encode($resp);
        exit;
    }

    $categoria_a_s = null;
    $stmt_cat = $db->prepare("SELECT año_nacimiento FROM categorias WHERE id = ? LIMIT 1");
    if ($stmt_cat) {
        $stmt_cat->bind_param("i", $categoria_id_s);
        $stmt_cat->execute();
        $r_cat = $stmt_cat->get_result();
        if ($r_cat && $r_cat->num_rows > 0) {
            $categoria_a_s = (int)$r_cat->fetch_assoc()['año_nacimiento'];
        }
    }
    $categoria_id_chica_s = 0;
    if ($categoria_a_s !== null) {
        $stmt_cat_ch = $db->prepare("SELECT id FROM categorias WHERE año_nacimiento = ? LIMIT 1");
        if ($stmt_cat_ch) {
            $a_busq = $categoria_a_s + 1;
            $stmt_cat_ch->bind_param("i", $a_busq);
            $stmt_cat_ch->execute();
            $r_cat_ch = $stmt_cat_ch->get_result();
            if ($r_cat_ch && $r_cat_ch->num_rows > 0) {
                $categoria_id_chica_s = (int)$r_cat_ch->fetch_assoc()['id'];
            }
        }
    }

    if ($dni_s === '') {
        $resp['mensaje'] = 'El QR no contiene un DNI válido.';
        $resp['categoria_en_juego_año'] = $categoria_a_s;
        echo json_encode($resp);
        exit;
    }

    $sql_j = "
        SELECT f.id AS fichaje_id, f.club_id, f.categoria_id,
               p.id AS persona_id, p.apellido, p.nombre, p.dni, p.foto
        FROM fichajes_torneo f
        INNER JOIN personas p ON p.id = f.persona_id
        WHERE f.torneo_id = ? AND f.funcion = 'jugador' AND f.activo = 1
          AND f.club_id IN (?, ?)
          AND (f.categoria_id = ? " . ($categoria_id_chica_s > 0 ? " OR f.categoria_id = ?" : "") . ")
          AND REPLACE(REPLACE(REPLACE(TRIM(COALESCE(p.dni, '')), '.', ''), ' ', ''), '-', '') = ?
        LIMIT 1
    ";
    $stmt_j = $db->prepare($sql_j);
    if (!$stmt_j) {
        $resp['mensaje'] = 'No se pudo preparar la validación del jugador.';
        $resp['categoria_en_juego_año'] = $categoria_a_s;
        echo json_encode($resp);
        exit;
    }
    if ($categoria_id_chica_s > 0) {
        $stmt_j->bind_param("iiiiis", $torneo_id_s, $club_local_id_s, $club_visitante_id_s, $categoria_id_s, $categoria_id_chica_s, $dni_s);
    } else {
        $stmt_j->bind_param("iiiis", $torneo_id_s, $club_local_id_s, $club_visitante_id_s, $categoria_id_s, $dni_s);
    }
    $stmt_j->execute();
    $r_j = $stmt_j->get_result();
    if (!$r_j || $r_j->num_rows === 0) {
        $resp['mensaje'] = 'Jugador no habilitado para este partido (club/categoría).';
        $resp['categoria_en_juego_año'] = $categoria_a_s;
        echo json_encode($resp);
        exit;
    }
    $jug = $r_j->fetch_assoc();
    $club_fichaje = (int)$jug['club_id'];
    $delegado_en_partido = $es_delegado && $delegado_club_id > 0 && ($delegado_club_id === $club_local_id_s || $delegado_club_id === $club_visitante_id_s);
    $puede_cargar = $es_admin || $delegado_en_partido || $es_arbitro;
    if (!$puede_cargar) {
        $resp['mensaje'] = 'No tenés permisos para cargar jugadores de ese club.';
        $resp['categoria_en_juego_año'] = $categoria_a_s;
        echo json_encode($resp);
        exit;
    }

    $fichaje_id_s = (int)$jug['fichaje_id'];
    $planilla_id_s = fadi_planilla_obtener_id($db, $torneo_id_s, $categoria_id_s, $club_local_id_s, $club_visitante_id_s, $partido_id_s);
    if ($planilla_id_s > 0) {
        $r_ex = $db->query("SELECT 1 FROM planilla_excluidos WHERE planilla_partido_id = " . (int)$planilla_id_s . " AND fichaje_id = " . (int)$fichaje_id_s . " LIMIT 1");
        if (!$r_ex || $r_ex->num_rows === 0) {
            $resp['mensaje'] = 'Este jugador ya figura en la planilla.';
            $resp['categoria_en_juego_año'] = $categoria_a_s;
            echo json_encode($resp);
            exit;
        }
    }

    $resp['ok'] = true;
    $resp['mensaje'] = 'Jugador habilitado.';
    $resp['jugador'] = [
        'fichaje_id' => $fichaje_id_s,
        'apellido' => (string)($jug['apellido'] ?? ''),
        'nombre' => (string)($jug['nombre'] ?? ''),
        'dni' => (string)($jug['dni'] ?? ''),
        'foto' => (string)($jug['foto'] ?? ''),
        'club_id' => $club_fichaje,
        'equipo' => $club_fichaje === $club_local_id_s ? 'local' : 'visitante',
    ];
    $resp['categoria_en_juego_año'] = $categoria_a_s;
    echo json_encode($resp);
    exit;
}

// POST AJAX (modo QR): paso 2 — confirmar alta con número de camiseta
if ($planilla_qr_mode && $tablas_ok && $tablas_planilla_ok && $tabla_excluidos_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['scan_confirmar_jugador'])) {
    header('Content-Type: application/json; charset=UTF-8');
    $resp = ['ok' => false, 'mensaje' => 'No se pudo agregar el jugador.'];
    $torneo_id_s = (int)($_POST['torneo_id'] ?? 0);
    $categoria_id_s = (int)($_POST['categoria_id'] ?? 0);
    $club_local_id_s = (int)($_POST['club_local_id'] ?? 0);
    $club_visitante_id_s = (int)($_POST['club_visitante_id'] ?? 0);
    $zona_id_s = (int)($_POST['zona_id'] ?? 0);
    $fecha_id_s = (int)($_POST['fecha_id'] ?? 0);
    $partido_id_s = (int)($_POST['partido_id'] ?? 0);
    $fichaje_id_in = (int)($_POST['fichaje_id'] ?? 0);
    $nro_camiseta_s = trim((string)($_POST['numero_camiseta'] ?? ''));

    if ($torneo_id_s <= 0 || $categoria_id_s <= 0 || $club_local_id_s <= 0 || $club_visitante_id_s <= 0 || $partido_id_s <= 0 || $club_local_id_s === $club_visitante_id_s || $fichaje_id_in <= 0) {
        $resp['mensaje'] = 'Faltan datos para confirmar el jugador.';
        echo json_encode($resp);
        exit;
    }
    if ($nro_camiseta_s === '' || !is_numeric($nro_camiseta_s)) {
        $resp['mensaje'] = 'Ingresá el número de camiseta.';
        echo json_encode($resp);
        exit;
    }
    $nro_camiseta_i = (int)$nro_camiseta_s;
    if ($nro_camiseta_i < 0 || $nro_camiseta_i > 99) {
        $resp['mensaje'] = 'El número de camiseta debe estar entre 0 y 99.';
        echo json_encode($resp);
        exit;
    }

    $categoria_a_s = null;
    $stmt_cat = $db->prepare("SELECT año_nacimiento FROM categorias WHERE id = ? LIMIT 1");
    if ($stmt_cat) {
        $stmt_cat->bind_param("i", $categoria_id_s);
        $stmt_cat->execute();
        $r_cat = $stmt_cat->get_result();
        if ($r_cat && $r_cat->num_rows > 0) {
            $categoria_a_s = (int)$r_cat->fetch_assoc()['año_nacimiento'];
        }
    }
    $categoria_id_chica_s = 0;
    if ($categoria_a_s !== null) {
        $stmt_cat_ch = $db->prepare("SELECT id FROM categorias WHERE año_nacimiento = ? LIMIT 1");
        if ($stmt_cat_ch) {
            $a_busq = $categoria_a_s + 1;
            $stmt_cat_ch->bind_param("i", $a_busq);
            $stmt_cat_ch->execute();
            $r_cat_ch = $stmt_cat_ch->get_result();
            if ($r_cat_ch && $r_cat_ch->num_rows > 0) {
                $categoria_id_chica_s = (int)$r_cat_ch->fetch_assoc()['id'];
            }
        }
    }

    $sql_f = "
        SELECT f.id AS fichaje_id, f.club_id, f.categoria_id,
               p.apellido, p.nombre, p.dni, p.foto
        FROM fichajes_torneo f
        INNER JOIN personas p ON p.id = f.persona_id
        WHERE f.id = ? AND f.torneo_id = ? AND f.funcion = 'jugador' AND f.activo = 1
          AND f.club_id IN (?, ?)
          AND (f.categoria_id = ? " . ($categoria_id_chica_s > 0 ? " OR f.categoria_id = ?" : "") . ")
        LIMIT 1
    ";
    $stmt_f = $db->prepare($sql_f);
    if (!$stmt_f) {
        $resp['mensaje'] = 'No se pudo verificar el fichaje.';
        echo json_encode($resp);
        exit;
    }
    if ($categoria_id_chica_s > 0) {
        $stmt_f->bind_param("iiiiii", $fichaje_id_in, $torneo_id_s, $club_local_id_s, $club_visitante_id_s, $categoria_id_s, $categoria_id_chica_s);
    } else {
        $stmt_f->bind_param("iiiii", $fichaje_id_in, $torneo_id_s, $club_local_id_s, $club_visitante_id_s, $categoria_id_s);
    }
    $stmt_f->execute();
    $r_f = $stmt_f->get_result();
    if (!$r_f || $r_f->num_rows === 0) {
        $resp['mensaje'] = 'El fichaje no corresponde a este partido o categoría.';
        echo json_encode($resp);
        exit;
    }
    $jug = $r_f->fetch_assoc();
    $club_fichaje = (int)$jug['club_id'];
    $delegado_en_partido = $es_delegado && $delegado_club_id > 0 && ($delegado_club_id === $club_local_id_s || $delegado_club_id === $club_visitante_id_s);
    $puede_cargar = $es_admin || $delegado_en_partido || $es_arbitro;
    if (!$puede_cargar) {
        $resp['mensaje'] = 'No tenés permisos para cargar jugadores de ese club.';
        echo json_encode($resp);
        exit;
    }

    $planilla_id_s = fadi_planilla_obtener_id($db, $torneo_id_s, $categoria_id_s, $club_local_id_s, $club_visitante_id_s, $partido_id_s);
    if ($planilla_id_s <= 0) {
        if (fadi_planilla_col_partido_id($db) && $partido_id_s > 0) {
            $ins_plan = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id, partido_id) VALUES (?,?,?,?,?)");
            if ($ins_plan) {
                $ins_plan->bind_param("iiiii", $torneo_id_s, $categoria_id_s, $club_local_id_s, $club_visitante_id_s, $partido_id_s);
            }
        } else {
            $ins_plan = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id) VALUES (?,?,?,?)");
            if ($ins_plan) {
                $ins_plan->bind_param("iiii", $torneo_id_s, $categoria_id_s, $club_local_id_s, $club_visitante_id_s);
            }
        }
        if (!empty($ins_plan)) {
            $ins_plan->execute();
            $planilla_id_s = (int)$db->getLastInsertId();
        }
    }
    if ($planilla_id_s <= 0) {
        $resp['mensaje'] = 'No se pudo crear/abrir la planilla del partido.';
        echo json_encode($resp);
        exit;
    }

    $fichaje_id_s = (int)$jug['fichaje_id'];
    $r_ex2 = $db->query("SELECT 1 FROM planilla_excluidos WHERE planilla_partido_id = " . (int)$planilla_id_s . " AND fichaje_id = " . (int)$fichaje_id_s . " LIMIT 1");
    if (!$r_ex2 || $r_ex2->num_rows === 0) {
        $resp['mensaje'] = 'Este jugador ya figura en la planilla.';
        echo json_encode($resp);
        exit;
    }

    $db->query("DELETE FROM planilla_excluidos WHERE planilla_partido_id = $planilla_id_s AND fichaje_id = $fichaje_id_s");
    $stmt_up = $db->prepare("
        INSERT INTO planilla_linea (planilla_partido_id, fichaje_id, numero_camiseta, goles, mano, amarillas, roja)
        VALUES (?,?,?,0,0,0,0)
        ON DUPLICATE KEY UPDATE numero_camiseta = VALUES(numero_camiseta)
    ");
    if ($stmt_up) {
        $stmt_up->bind_param("iii", $planilla_id_s, $fichaje_id_s, $nro_camiseta_i);
        $stmt_up->execute();
    }
    auditLog('modificacion', 'planilla_juego_qr', 'Alta jugador por QR', 'planilla_partido_id=' . $planilla_id_s . ' fichaje_id=' . $fichaje_id_s . ' torneo=' . $torneo_id_s . ' cat=' . $categoria_id_s . ' partido=' . $partido_id_s . ' nro=' . $nro_camiseta_i);

    $resp['ok'] = true;
    $resp['mensaje'] = 'Jugador agregado correctamente.';
    $resp['jugador'] = [
        'fichaje_id' => $fichaje_id_s,
        'apellido' => (string)($jug['apellido'] ?? ''),
        'nombre' => (string)($jug['nombre'] ?? ''),
        'dni' => (string)($jug['dni'] ?? ''),
        'foto' => (string)($jug['foto'] ?? ''),
        'club_id' => $club_fichaje,
        'equipo' => $club_fichaje === $club_local_id_s ? 'local' : 'visitante',
    ];
    $resp['redirect'] = planilla_juego_redirect_script($planilla_self_script, $torneo_id_s, $zona_id_s, $fecha_id_s, $partido_id_s, [
        'categoria_id' => $categoria_id_s,
        'club_local_id' => $club_local_id_s,
        'club_visitante_id' => $club_visitante_id_s,
        'scroll_restore' => 1,
        'qr_sesion' => 1,
    ]);
    echo json_encode($resp);
    exit;
}

// POST: guardar datos de la planilla
if ($tablas_ok && $tablas_planilla_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_planilla'])) {
    $torneo_id_post = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : 0;
    $categoria_id_post = isset($_POST['categoria_id']) ? (int)$_POST['categoria_id'] : 0;
    $club_local_id_post = isset($_POST['club_local_id']) ? (int)$_POST['club_local_id'] : 0;
    $club_visitante_id_post = isset($_POST['club_visitante_id']) ? (int)$_POST['club_visitante_id'] : 0;
    $zona_id_post = isset($_POST['zona_id']) ? (int)$_POST['zona_id'] : 0;
    $fecha_id_post = isset($_POST['fecha_id']) ? (int)$_POST['fecha_id'] : 0;
    $partido_id_post = isset($_POST['partido_id']) ? (int)$_POST['partido_id'] : 0;
        $lineas_post = isset($_POST['lineas']) && is_array($_POST['lineas']) ? $_POST['lineas'] : [];
        $nros_post = isset($_POST['nro']) && is_array($_POST['nro']) ? $_POST['nro'] : [];
    if ($torneo_id_post && $categoria_id_post && $club_local_id_post && $club_visitante_id_post && $club_local_id_post !== $club_visitante_id_post) {
        if ($es_arbitro) {
            if (!$tiene_col_arbitro_partido || $partido_id_post <= 0) {
                header('Location: ' . planilla_juego_redirect_script($planilla_self_script, $torneo_id_post, $zona_id_post, $fecha_id_post, 0, ['error' => 'arbitro_sin_partido']));
                exit;
            }
            $apid = (int)getArbitroPersonaId();
            if ($tiene_col_arbitro_partido_2) {
                $stc = $db->prepare("SELECT 1 FROM partidos WHERE id = ? AND torneo_id = ? AND (arbitro_persona_id = ? OR arbitro_persona_id_2 = ?) LIMIT 1");
                $stc->bind_param("iiii", $partido_id_post, $torneo_id_post, $apid, $apid);
            } else {
                $stc = $db->prepare("SELECT 1 FROM partidos WHERE id = ? AND torneo_id = ? AND arbitro_persona_id = ? LIMIT 1");
                $stc->bind_param("iii", $partido_id_post, $torneo_id_post, $apid);
            }
            $stc->execute();
            $rvc = $stc->get_result();
            if (!$rvc || $rvc->num_rows === 0) {
                header('Location: ' . planilla_juego_redirect_script($planilla_self_script, $torneo_id_post, $zona_id_post, $fecha_id_post, 0, ['error' => 'arbitro_no_asignado']));
                exit;
            }
        }
        $planilla_id = fadi_planilla_obtener_id($db, $torneo_id_post, $categoria_id_post, $club_local_id_post, $club_visitante_id_post, $partido_id_post);
        $estado_actual = 'abierta';
        $cerr_local = $cerr_visit = $cerr_arb = 0;
        if ($planilla_id > 0) {
            $stmt_est = $db->prepare("SELECT estado, cerrado_local, cerrado_visitante, cerrado_arbitro FROM planilla_partido WHERE id = ? LIMIT 1");
            if ($stmt_est) {
                $stmt_est->bind_param("i", $planilla_id);
                $stmt_est->execute();
                $rp = $stmt_est->get_result();
                if ($rp && $rp->num_rows > 0) {
                    $row_plan = $rp->fetch_assoc();
                    $estado_actual = (string)($row_plan['estado'] ?? 'abierta');
                    $cerr_local = (int)($row_plan['cerrado_local'] ?? 0);
                    $cerr_visit = (int)($row_plan['cerrado_visitante'] ?? 0);
                    $cerr_arb = (int)($row_plan['cerrado_arbitro'] ?? 0);
                }
            }
            if ($estado_actual === 'cerrada' && !$es_admin) {
                header('Location: ' . planilla_juego_redirect_script($planilla_self_script, $torneo_id_post, $zona_id_post, $fecha_id_post, $partido_id_post, ['error' => 'cerrada']));
                exit;
            }
        } else {
            if (fadi_planilla_col_partido_id($db) && $partido_id_post > 0) {
                $ins = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id, partido_id) VALUES (?,?,?,?,?)");
                $ins->bind_param("iiiii", $torneo_id_post, $categoria_id_post, $club_local_id_post, $club_visitante_id_post, $partido_id_post);
            } else {
                $ins = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id) VALUES (?,?,?,?)");
                $ins->bind_param("iiii", $torneo_id_post, $categoria_id_post, $club_local_id_post, $club_visitante_id_post);
            }
            $ins->execute();
            $planilla_id = (int)$db->getLastInsertId();
        }
        $edicion_bloqueada_por_confirmacion = ($cerr_local || $cerr_visit || $cerr_arb);
        if (fadi_planilla_col_partido_id($db) && $partido_id_post > 0 && $planilla_id > 0) {
            $db->query(
                "UPDATE planilla_partido pp INNER JOIN partidos p ON p.id = " . (int) $partido_id_post
                . " INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id SET pp.fecha_partido = DATE(ff.fecha_partido), pp.partido_id = " . (int) $partido_id_post
                . " WHERE pp.id = " . (int) $planilla_id
            );
        }
        $arbitro = trim((string)($_POST['arbitro_nombre'] ?? ''));
        if ($tiene_col_arbitro_partido && $partido_id_post > 0 && $torneo_id_post > 0) {
            $sel_ab = 'SELECT arbitro_persona_id';
            if ($tiene_col_arbitro_partido_2) {
                $sel_ab .= ', arbitro_persona_id_2';
            }
            $sel_ab .= ' FROM partidos WHERE id = ? AND torneo_id = ? LIMIT 1';
            $st_ab = $db->prepare($sel_ab);
            $st_ab->bind_param('ii', $partido_id_post, $torneo_id_post);
            $st_ab->execute();
            $rab = $st_ab->get_result();
            if ($rab && $row_ab = $rab->fetch_assoc()) {
                $nom_lock_parts = [];
                foreach ([(int)($row_ab['arbitro_persona_id'] ?? 0), $tiene_col_arbitro_partido_2 ? (int)($row_ab['arbitro_persona_id_2'] ?? 0) : 0] as $apid_fix) {
                    if ($apid_fix <= 0) {
                        continue;
                    }
                    $st_nom = $db->prepare('SELECT apellido, nombre FROM personas WHERE id = ? LIMIT 1');
                    $st_nom->bind_param('i', $apid_fix);
                    $st_nom->execute();
                    $rnm = $st_nom->get_result();
                    if ($rnm && $rnm->num_rows > 0) {
                        $pn = $rnm->fetch_assoc();
                        $nom_lock_parts[] = trim(($pn['apellido'] ?? '') . ', ' . ($pn['nombre'] ?? ''));
                    }
                }
                if ($nom_lock_parts !== []) {
                    $arbitro = implode(' / ', array_filter($nom_lock_parts));
                }
            }
        }
        $control_local = trim((string)($_POST['control_mesa_local'] ?? ''));
        $control_visitante = trim((string)($_POST['control_mesa_visitante'] ?? ''));
        $hora_inicio = trim((string)($_POST['hora_inicio'] ?? ''));
        if ($hora_inicio === '') $hora_inicio = null;
        $cambios_local = [];
        $cambios_visitante = [];
        $cambios_local_sale = [];
        $cambios_visitante_sale = [];
        for ($i = 1; $i <= 6; $i++) {
            $cambios_local[] = isset($_POST['cambio_local_' . $i]) && $_POST['cambio_local_' . $i] !== '' ? (int)$_POST['cambio_local_' . $i] : null;
            $cambios_visitante[] = isset($_POST['cambio_visitante_' . $i]) && $_POST['cambio_visitante_' . $i] !== '' ? (int)$_POST['cambio_visitante_' . $i] : null;
            $cambios_local_sale[] = isset($_POST['cambio_local_' . $i . '_sale']) && $_POST['cambio_local_' . $i . '_sale'] !== '' ? (int)$_POST['cambio_local_' . $i . '_sale'] : null;
            $cambios_visitante_sale[] = isset($_POST['cambio_visitante_' . $i . '_sale']) && $_POST['cambio_visitante_' . $i . '_sale'] !== '' ? (int)$_POST['cambio_visitante_' . $i . '_sale'] : null;
        }
        $cambios_local_sale = [];
        $cambios_visitante_sale = [];
        for ($i = 1; $i <= 6; $i++) {
            $cambios_local_sale[] = isset($_POST['cambio_local_' . $i . '_sale']) && $_POST['cambio_local_' . $i . '_sale'] !== '' ? (int)$_POST['cambio_local_' . $i . '_sale'] : null;
            $cambios_visitante_sale[] = isset($_POST['cambio_visitante_' . $i . '_sale']) && $_POST['cambio_visitante_' . $i . '_sale'] !== '' ? (int)$_POST['cambio_visitante_' . $i . '_sale'] : null;
        }
        $tiene_informe = isset($_POST['tiene_informe']) && $_POST['tiene_informe'] ? 1 : 0;
        // Regla automática: si hay al menos una roja en la planilla, va informe = sí.
        $hay_roja_en_lineas = false;
        if (is_array($lineas_post)) {
            foreach ($lineas_post as $dat_auto) {
                $roja_auto = isset($dat_auto['roja']) ? (int)$dat_auto['roja'] : 0;
                if ($roja_auto > 0) {
                    $hay_roja_en_lineas = true;
                    break;
                }
            }
        }
        if ($hay_roja_en_lineas) {
            $tiene_informe = 1;
        }
        $delegado_local_1_id = isset($_POST['delegado_local_1']) && $_POST['delegado_local_1'] !== '' ? (int)$_POST['delegado_local_1'] : 0;
        $delegado_local_2_id = isset($_POST['delegado_local_2']) && $_POST['delegado_local_2'] !== '' ? (int)$_POST['delegado_local_2'] : 0;
        $delegado_visit_1_id = isset($_POST['delegado_visitante_1']) && $_POST['delegado_visitante_1'] !== '' ? (int)$_POST['delegado_visitante_1'] : 0;
        $delegado_visit_2_id = isset($_POST['delegado_visitante_2']) && $_POST['delegado_visitante_2'] !== '' ? (int)$_POST['delegado_visitante_2'] : 0;
        // UPDATE con valores directos para evitar problemas de bind_param con NULL/enteros (entra y sale)
        $e = function ($s) use ($db) { return "'" . $db->escape($s) . "'"; };
        $n = function ($v) { return $v === null ? 'NULL' : (int)$v; };
        $hora_sql = $hora_inicio === null ? 'NULL' : $e($hora_inicio);
        // columnas_sale_existen ya está definido al inicio del script
        if ($columnas_sale_existen) {
            $sql = "UPDATE planilla_partido SET
                arbitro_nombre=" . $e($arbitro) . ",
                control_mesa_local=" . $e($control_local) . ",
                control_mesa_visitante=" . $e($control_visitante) . ",
                hora_inicio=" . $hora_sql . ",
                cambio_local_1=" . $n($cambios_local[0]) . ", cambio_local_2=" . $n($cambios_local[1]) . ", cambio_local_3=" . $n($cambios_local[2]) . ", cambio_local_4=" . $n($cambios_local[3]) . ", cambio_local_5=" . $n($cambios_local[4]) . ", cambio_local_6=" . $n($cambios_local[5]) . ",
                cambio_local_1_sale=" . $n($cambios_local_sale[0]) . ", cambio_local_2_sale=" . $n($cambios_local_sale[1]) . ", cambio_local_3_sale=" . $n($cambios_local_sale[2]) . ", cambio_local_4_sale=" . $n($cambios_local_sale[3]) . ", cambio_local_5_sale=" . $n($cambios_local_sale[4]) . ", cambio_local_6_sale=" . $n($cambios_local_sale[5]) . ",
                cambio_visitante_1=" . $n($cambios_visitante[0]) . ", cambio_visitante_2=" . $n($cambios_visitante[1]) . ", cambio_visitante_3=" . $n($cambios_visitante[2]) . ", cambio_visitante_4=" . $n($cambios_visitante[3]) . ", cambio_visitante_5=" . $n($cambios_visitante[4]) . ", cambio_visitante_6=" . $n($cambios_visitante[5]) . ",
                cambio_visitante_1_sale=" . $n($cambios_visitante_sale[0]) . ", cambio_visitante_2_sale=" . $n($cambios_visitante_sale[1]) . ", cambio_visitante_3_sale=" . $n($cambios_visitante_sale[2]) . ", cambio_visitante_4_sale=" . $n($cambios_visitante_sale[3]) . ", cambio_visitante_5_sale=" . $n($cambios_visitante_sale[4]) . ", cambio_visitante_6_sale=" . $n($cambios_visitante_sale[5]) . ",
                tiene_informe=" . (int)$tiene_informe . ",
                delegado_local_1_id=" . (int)$delegado_local_1_id . ", delegado_local_2_id=" . (int)$delegado_local_2_id . ",
                delegado_visitante_1_id=" . (int)$delegado_visit_1_id . ", delegado_visitante_2_id=" . (int)$delegado_visit_2_id . "
                WHERE id=" . (int)$planilla_id;
        } else {
            $sql = "UPDATE planilla_partido SET
                arbitro_nombre=" . $e($arbitro) . ",
                control_mesa_local=" . $e($control_local) . ",
                control_mesa_visitante=" . $e($control_visitante) . ",
                hora_inicio=" . $hora_sql . ",
                cambio_local_1=" . $n($cambios_local[0]) . ", cambio_local_2=" . $n($cambios_local[1]) . ", cambio_local_3=" . $n($cambios_local[2]) . ", cambio_local_4=" . $n($cambios_local[3]) . ", cambio_local_5=" . $n($cambios_local[4]) . ", cambio_local_6=" . $n($cambios_local[5]) . ",
                cambio_visitante_1=" . $n($cambios_visitante[0]) . ", cambio_visitante_2=" . $n($cambios_visitante[1]) . ", cambio_visitante_3=" . $n($cambios_visitante[2]) . ", cambio_visitante_4=" . $n($cambios_visitante[3]) . ", cambio_visitante_5=" . $n($cambios_visitante[4]) . ", cambio_visitante_6=" . $n($cambios_visitante[5]) . ",
                tiene_informe=" . (int)$tiene_informe . ",
                delegado_local_1_id=" . (int)$delegado_local_1_id . ", delegado_local_2_id=" . (int)$delegado_local_2_id . ",
                delegado_visitante_1_id=" . (int)$delegado_visit_1_id . ", delegado_visitante_2_id=" . (int)$delegado_visit_2_id . "
                WHERE id=" . (int)$planilla_id;
        }
        if (!$edicion_bloqueada_por_confirmacion || $es_admin) {
            $db->query($sql);
        }
        $sql_upsert_num = "INSERT INTO planilla_linea (planilla_partido_id, fichaje_id, numero_camiseta, goles, mano, amarillas, roja) VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE numero_camiseta = VALUES(numero_camiseta), goles = VALUES(goles), mano = VALUES(mano), amarillas = VALUES(amarillas), roja = VALUES(roja)";
        $sql_upsert_null = "INSERT INTO planilla_linea (planilla_partido_id, fichaje_id, numero_camiseta, goles, mano, amarillas, roja) VALUES (?,?,NULL,?,?,?,?)
            ON DUPLICATE KEY UPDATE numero_camiseta = VALUES(numero_camiseta), goles = VALUES(goles), mano = VALUES(mano), amarillas = VALUES(amarillas), roja = VALUES(roja)";
        $stmt_upsert_num = $db->prepare($sql_upsert_num);
        $stmt_upsert_null = $db->prepare($sql_upsert_null);
        if (!$edicion_bloqueada_por_confirmacion || $es_admin) {
            foreach ($lineas_post as $fid => $dat) {
                $fichaje_id = (int)$fid;
                if ($fichaje_id <= 0) continue;
                $numero_cam = isset($nros_post[$fichaje_id]) && $nros_post[$fichaje_id] !== '' ? max(0, (int)$nros_post[$fichaje_id]) : null;
                $goles = isset($dat['goles']) ? max(0, (int)$dat['goles']) : 0;
                $mano = isset($dat['mano']) ? max(0, (int)$dat['mano']) : 0;
                $amarillas = isset($dat['amarillas']) ? max(0, (int)$dat['amarillas']) : 0;
                $roja = isset($dat['roja']) ? (int)$dat['roja'] : 0;
                if ($roja > 0) $roja = 1;
                // PHP 8.1+: bind_param tipo "i" no admite null para numero_camiseta; usamos sentencia con NULL literal.
                if ($numero_cam === null && $stmt_upsert_null) {
                    $stmt_upsert_null->bind_param("iiiiii", $planilla_id, $fichaje_id, $goles, $mano, $amarillas, $roja);
                    $stmt_upsert_null->execute();
                } elseif ($numero_cam !== null && $stmt_upsert_num) {
                    $stmt_upsert_num->bind_param("iiiiiii", $planilla_id, $fichaje_id, $numero_cam, $goles, $mano, $amarillas, $roja);
                    $stmt_upsert_num->execute();
                }
            }
        }
        // Cierres de planilla: admin puede «cierre total»; el resto por rol (delegado / árbitro)
        $marcar_total_admin = $es_admin && isset($_POST['cerrar_total_admin']) && $_POST['cerrar_total_admin'] === '1';
        $reabrir_local = false;
        $reabrir_visit = false;
        $reabrir_arb = false;
        if ($marcar_total_admin) {
            $db->query(
                "UPDATE planilla_partido SET cerrado_local = 1, cerrado_visitante = 1, cerrado_arbitro = 1, estado = 'cerrada', "
                . 'cerrado_local_at = NOW(), cerrado_visitante_at = NOW(), cerrado_arbitro_at = NOW() WHERE id = ' . (int) $planilla_id
            );
        } else {
            $marcar_local = isset($_POST['cerrar_local']) && $_POST['cerrar_local'] == '1';
            $marcar_visit = isset($_POST['cerrar_visitante']) && $_POST['cerrar_visitante'] == '1';
            $marcar_arb = isset($_POST['cerrar_arbitro']) && $_POST['cerrar_arbitro'] == '1';
            if ($marcar_local && ($es_admin || ($es_delegado && $delegado_club_id === $club_local_id_post))) {
                $db->query("UPDATE planilla_partido SET cerrado_local = 1, cerrado_local_at = NOW() WHERE id = $planilla_id");
            }
            if ($marcar_visit && ($es_admin || ($es_delegado && $delegado_club_id === $club_visitante_id_post))) {
                $db->query("UPDATE planilla_partido SET cerrado_visitante = 1, cerrado_visitante_at = NOW() WHERE id = $planilla_id");
            }
            if ($marcar_arb && ($es_admin || $es_arbitro)) {
                $db->query("UPDATE planilla_partido SET cerrado_arbitro = 1, cerrado_arbitro_at = NOW() WHERE id = $planilla_id");
            }
            // Reapertura parcial por rol (solo mientras no esté cerrada por las 3 partes).
            if (!$es_admin) {
                if (isset($_POST['reabrir_local']) && $_POST['reabrir_local'] == '1' && $es_delegado && $delegado_club_id === $club_local_id_post) {
                    $reabrir_local = true;
                    $db->query("UPDATE planilla_partido SET cerrado_local = 0, cerrado_local_at = NULL WHERE id = $planilla_id AND estado <> 'cerrada'");
                }
                if (isset($_POST['reabrir_visitante']) && $_POST['reabrir_visitante'] == '1' && $es_delegado && $delegado_club_id === $club_visitante_id_post) {
                    $reabrir_visit = true;
                    $db->query("UPDATE planilla_partido SET cerrado_visitante = 0, cerrado_visitante_at = NULL WHERE id = $planilla_id AND estado <> 'cerrada'");
                }
                if (isset($_POST['reabrir_arbitro']) && $_POST['reabrir_arbitro'] == '1' && $es_arbitro) {
                    $reabrir_arb = true;
                    $db->query("UPDATE planilla_partido SET cerrado_arbitro = 0, cerrado_arbitro_at = NULL WHERE id = $planilla_id AND estado <> 'cerrada'");
                }
            }
            // Estado final: cerrada sólo cuando las 3 partes confirmaron.
            $db->query(
                "UPDATE planilla_partido SET estado = CASE "
                . "WHEN cerrado_local = 1 AND cerrado_visitante = 1 AND cerrado_arbitro = 1 THEN 'cerrada' "
                . "ELSE 'abierta' END WHERE id = $planilla_id"
            );
        }
        // Reapertura por admin
        if (isset($_POST['reabrir_planilla']) && $_POST['reabrir_planilla'] == '1' && $es_admin) {
            $db->query("UPDATE planilla_partido SET estado = 'abierta', cerrado_local = 0, cerrado_visitante = 0, cerrado_arbitro = 0, cerrado_local_at = NULL, cerrado_visitante_at = NULL, cerrado_arbitro_at = NULL WHERE id = $planilla_id");
        }
        $extras_guardado = [];
        if (!empty($marcar_total_admin)) {
            $extras_guardado[] = 'cierre_total_admin';
        } else {
            if (!empty($marcar_local) && ($es_admin || ($es_delegado && $delegado_club_id === $club_local_id_post))) {
                $extras_guardado[] = 'cierre_local';
            }
            if (!empty($marcar_visit) && ($es_admin || ($es_delegado && $delegado_club_id === $club_visitante_id_post))) {
                $extras_guardado[] = 'cierre_visitante';
            }
            if (!empty($marcar_arb) && ($es_admin || $es_arbitro)) {
                $extras_guardado[] = 'cierre_arbitro';
            }
        }
        if (isset($_POST['reabrir_planilla']) && $_POST['reabrir_planilla'] == '1' && $es_admin) {
            $extras_guardado[] = 'reabrir_admin';
        }
        if ($reabrir_local) $extras_guardado[] = 'reabrir_local';
        if ($reabrir_visit) $extras_guardado[] = 'reabrir_visitante';
        if ($reabrir_arb) $extras_guardado[] = 'reabrir_arbitro';
        fadi_planilla_sincronizar_incidencias_detalle($db, $planilla_id);
        auditLog('modificacion', 'planilla_juego', 'Guardar planilla ID ' . $planilla_id, 'Torneo ' . $torneo_id_post . ' cat=' . $categoria_id_post . ' clubs L' . $club_local_id_post . '/V' . $club_visitante_id_post . ' partido_id=' . $partido_id_post . ' líneas_jugadores=' . count($lineas_post) . ($extras_guardado !== [] ? ' | ' . implode(',', $extras_guardado) : ''));
        header('Location: ' . planilla_juego_redirect_script($planilla_self_script, $torneo_id_post, $zona_id_post, $fecha_id_post, $partido_id_post, ['guardado' => 1]));
        exit;
    }
}

// Construir fechas disponibles y lista de partidos según zona y rol (admin vs delegado vs árbitro)
if ($tablas_ok && $torneo_id && $zona_id) {
    $rf = $db->query("SELECT id, numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = $torneo_id AND zona_id = $zona_id ORDER BY numero_fecha");
    $fechas_raw = [];
    if ($rf) while ($row = $rf->fetch_assoc()) $fechas_raw[] = $row;
    $hoy = date('Y-m-d');
    if (($es_delegado || $es_arbitro) && !empty($fechas_raw)) {
        $hay_hoy = false;
        $proxima = null;
        foreach ($fechas_raw as $f) {
            $fp = !empty($f['fecha_partido']) ? substr($f['fecha_partido'], 0, 10) : null;
            if ($fp === null) continue;
            if ($fp === $hoy) $hay_hoy = true;
            if ($fp > $hoy && ($proxima === null || $fp < $proxima)) $proxima = $fp;
        }
        $limite = null;
        if ($proxima !== null) {
            $limite = $hay_hoy ? $hoy : $proxima;
        }
        foreach ($fechas_raw as $f) {
            $fp = !empty($f['fecha_partido']) ? substr($f['fecha_partido'], 0, 10) : null;
            if ($limite === null) {
                // Sin límite claro por fecha_partido: mostrar todas las fechas (aunque no tengan fecha_partido cargada)
                $fechas[] = $f;
            } else {
                if ($fp !== null && $fp <= $limite) $fechas[] = $f;
            }
        }
    } else {
        $fechas = $fechas_raw;
    }
    // Construir lista de partidos para la fecha seleccionada
    if ($fecha_id) {
        $fecha_fixture_id = null;
        foreach ($fechas as $f) {
            if ((int)$f['numero_fecha'] === $fecha_id) {
                $fecha_fixture_id = (int)$f['id'];
                break;
            }
        }
        if ($fecha_fixture_id) {
            $filtro_delegado = '';
            if ($es_delegado && function_exists('getDelegadoClubId')) {
                $dcid = (int)getDelegadoClubId();
                if ($dcid) $filtro_delegado = " AND (el.club_id = $dcid OR ev.club_id = $dcid)";
            }
            $filtro_arbitro = '';
            if ($es_arbitro && $tiene_col_arbitro_partido && function_exists('getArbitroPersonaId')) {
                $apid_list = (int)getArbitroPersonaId();
                if ($apid_list > 0) {
                    if ($tiene_col_arbitro_partido_2) {
                        $filtro_arbitro = " AND (p.arbitro_persona_id = $apid_list OR p.arbitro_persona_id_2 = $apid_list)";
                    } else {
                        $filtro_arbitro = " AND p.arbitro_persona_id = $apid_list";
                    }
                }
            } elseif ($es_arbitro && !$tiene_col_arbitro_partido) {
                $filtro_arbitro = ' AND 0';
            }
            $qplist = "
                SELECT p.id,
                       el.club_id AS local_club_id, cl.nombre AS local_nombre,
                       ev.club_id AS visitante_club_id, cv.nombre AS visitante_nombre,
                       c.id AS categoria_id, c.nombre AS categoria_nombre, c.año_nacimiento
                FROM partidos p
                INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                INNER JOIN clubes cl ON el.club_id = cl.id
                INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                INNER JOIN clubes cv ON ev.club_id = cv.id
                INNER JOIN categorias c ON p.categoria_id = c.id
                WHERE p.torneo_id = $torneo_id
                  AND p.zona_id = $zona_id
                  AND p.fecha_fixture_id = $fecha_fixture_id
                  $filtro_delegado
                  $filtro_arbitro
                ORDER BY c.año_nacimiento ASC, cl.nombre ASC, cv.nombre ASC
            ";
            $rp_list = $db->query($qplist);
            if ($rp_list) while ($row = $rp_list->fetch_assoc()) $partidos_lista[] = $row;
        }
    }
}

// Si se eligió partido, resolver categoría y clubes a partir de la tabla partidos
if ($tablas_ok && $torneo_id && $partido_id) {
    $qp = "
        SELECT p.categoria_id, el.club_id AS club_local_id, ev.club_id AS club_visitante_id, p.zona_id
        FROM partidos p
        INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
        INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
        WHERE p.id = $partido_id AND p.torneo_id = $torneo_id
        LIMIT 1
    ";
    $rp2 = $db->query($qp);
    if ($rp2 && $rp2->num_rows > 0) {
        $rowp = $rp2->fetch_assoc();
        $categoria_id = (int)$rowp['categoria_id'];
        $club_local_id = (int)$rowp['club_local_id'];
        $club_visitante_id = (int)$rowp['club_visitante_id'];
        if (!$zona_id) $zona_id = (int)$rowp['zona_id'];
    }
}

if ($tablas_ok && $es_arbitro && !$tiene_col_arbitro_partido && $partido_id > 0) {
    $mensaje_arbitro_planilla = 'El administrador debe ejecutar en la base la migración <code>partidos_arbitro_persona_migracion.sql</code> (o <code>migracion_completa.sql</code>) para asignar árbitros a los partidos.';
    $partido_id = 0;
    $categoria_id = 0;
    $club_local_id = 0;
    $club_visitante_id = 0;
}

if ($tablas_ok && $tiene_col_arbitro_partido && $es_arbitro && $partido_id > 0 && $torneo_id > 0) {
    $apid_chk = (int)getArbitroPersonaId();
    if ($tiene_col_arbitro_partido_2) {
        $rpv = $db->query("SELECT id FROM partidos WHERE id = " . (int)$partido_id . " AND torneo_id = " . (int)$torneo_id . " AND (arbitro_persona_id = $apid_chk OR arbitro_persona_id_2 = $apid_chk) LIMIT 1");
    } else {
        $rpv = $db->query("SELECT id FROM partidos WHERE id = " . (int)$partido_id . " AND torneo_id = " . (int)$torneo_id . " AND arbitro_persona_id = $apid_chk LIMIT 1");
    }
    if (!$rpv || $rpv->num_rows === 0) {
        $mensaje_arbitro_planilla = 'No tenés acceso a ese partido o aún no figura como árbitro designado.';
        $partido_id = 0;
        $categoria_id = 0;
        $club_local_id = 0;
        $club_visitante_id = 0;
    }
}

if ($tablas_ok && $torneo_id && $partido_id > 0 && $tiene_col_arbitro_partido) {
    $sql_rpa = "
        SELECT p.arbitro_persona_id, per.apellido, per.nombre";
    if ($tiene_col_arbitro_partido_2) {
        $sql_rpa .= ", p.arbitro_persona_id_2, per2.apellido AS ap2, per2.nombre AS nom2";
    }
    $sql_rpa .= "
        FROM partidos p
        LEFT JOIN personas per ON per.id = p.arbitro_persona_id";
    if ($tiene_col_arbitro_partido_2) {
        $sql_rpa .= " LEFT JOIN personas per2 ON per2.id = p.arbitro_persona_id_2";
    }
    $sql_rpa .= "
        WHERE p.id = " . (int)$partido_id . "
        LIMIT 1
    ";
    $rpa = $db->query($sql_rpa);
    if ($rpa && $row = $rpa->fetch_assoc()) {
        $pid1 = isset($row['arbitro_persona_id']) && $row['arbitro_persona_id'] !== null && $row['arbitro_persona_id'] !== ''
            ? (int)$row['arbitro_persona_id'] : null;
        $pid2 = null;
        if ($tiene_col_arbitro_partido_2) {
            $pid2 = isset($row['arbitro_persona_id_2']) && $row['arbitro_persona_id_2'] !== null && $row['arbitro_persona_id_2'] !== ''
                ? (int)$row['arbitro_persona_id_2'] : null;
        }
        $nom_parts = [];
        if ($pid1) {
            $nom_parts[] = trim(($row['apellido'] ?? '') . ', ' . ($row['nombre'] ?? ''));
        }
        if ($tiene_col_arbitro_partido_2 && $pid2) {
            $nom_parts[] = trim(($row['ap2'] ?? '') . ', ' . ($row['nom2'] ?? ''));
        }
        if ($nom_parts !== []) {
            $arbitro_designado_nombre_completo = implode(' / ', array_filter($nom_parts));
        }
    }
}

if ($tablas_ok && $torneo_id && $categoria_id && $club_local_id && $club_visitante_id && $club_local_id !== $club_visitante_id) {
    foreach ($clubes as $c) {
        if ((int)$c['id'] === $club_local_id) {
            $club_local_nombre = (string)$c['nombre'];
            $club_local_escudo = isset($c['escudo']) && $c['escudo'] !== '' ? (string)$c['escudo'] : '';
        }
        if ((int)$c['id'] === $club_visitante_id) {
            $club_visitante_nombre = (string)$c['nombre'];
            $club_visitante_escudo = isset($c['escudo']) && $c['escudo'] !== '' ? (string)$c['escudo'] : '';
        }
    }
    $categoria_año_actual = null;
    foreach ($categorias as $cat) {
        if ((int)$cat['id'] === $categoria_id) {
            $categoria_nombre = isset($cat['año_nacimiento']) ? 'Categoría ' . (int)$cat['año_nacimiento'] : (string)($cat['nombre'] ?? '');
            $categoria_año_actual = isset($cat['año_nacimiento']) ? (int)$cat['año_nacimiento'] : null;
            break;
        }
    }
    $categoria_id_chica = null;
    if ($categoria_año_actual !== null) {
        foreach ($categorias as $cat) {
            if ((int)($cat['año_nacimiento'] ?? 0) === $categoria_año_actual + 1) {
                $categoria_id_chica = (int)$cat['id'];
                break;
            }
        }
    }
    $fichajes_categoria_chica_ids = [];
    $jugadores_categoria_chica_local = [];
    $jugadores_categoria_chica_visitante = [];
    $stmt = $db->prepare("
        SELECT f.id, f.numero_camiseta, f.club_id, f.categoria_id,
               p.id AS persona_id, p.apellido, p.nombre, p.dni,
               c.nombre AS club_nombre
        FROM fichajes_torneo f
        INNER JOIN personas p ON f.persona_id = p.id
        LEFT JOIN clubes c ON f.club_id = c.id
        WHERE f.torneo_id = ? AND f.funcion = 'jugador' AND f.activo = 1
          AND f.categoria_id = ? AND f.club_id IN (?, ?)
        ORDER BY f.club_id, f.categoria_id, p.apellido, p.nombre
    ");
    $stmt->bind_param("iiii", $torneo_id, $categoria_id, $club_local_id, $club_visitante_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $jug = [
                'fichaje_id' => (int)$row['id'],
                'apellido' => (string)($row['apellido'] ?? ''),
                'nombre' => (string)($row['nombre'] ?? ''),
                'dni' => (string)($row['dni'] ?? ''),
                'numero_camiseta' => $row['numero_camiseta'] !== null && $row['numero_camiseta'] !== '' ? (int)$row['numero_camiseta'] : null,
                'categoria_id' => isset($row['categoria_id']) ? (int)$row['categoria_id'] : null
            ];
            if ((int)$row['club_id'] === $club_local_id) {
                $jugadores_local[] = $jug;
            } else {
                $jugadores_visitante[] = $jug;
            }
        }
    }
    if ($categoria_id_chica !== null) {
        $stmt_ch = $db->prepare("
            SELECT f.id, f.numero_camiseta, f.club_id, f.categoria_id,
                   p.apellido, p.nombre, p.dni
            FROM fichajes_torneo f
            INNER JOIN personas p ON f.persona_id = p.id
            WHERE f.torneo_id = ? AND f.funcion = 'jugador' AND f.activo = 1
              AND f.categoria_id = ? AND f.club_id IN (?, ?)
            ORDER BY f.club_id, p.apellido, p.nombre
        ");
        if ($stmt_ch) {
            $stmt_ch->bind_param("iiii", $torneo_id, $categoria_id_chica, $club_local_id, $club_visitante_id);
            $stmt_ch->execute();
            $res_ch = $stmt_ch->get_result();
            if ($res_ch) {
                while ($row_ch = $res_ch->fetch_assoc()) {
                    $fid_ch = (int)($row_ch['id'] ?? 0);
                    if ($fid_ch > 0) {
                        $fichajes_categoria_chica_ids[$fid_ch] = true;
                        $jug_ch = [
                            'fichaje_id' => $fid_ch,
                            'apellido' => (string)($row_ch['apellido'] ?? ''),
                            'nombre' => (string)($row_ch['nombre'] ?? ''),
                            'dni' => (string)($row_ch['dni'] ?? ''),
                            'numero_camiseta' => $row_ch['numero_camiseta'] !== null && $row_ch['numero_camiseta'] !== '' ? (int)$row_ch['numero_camiseta'] : null,
                            'categoria_id' => isset($row_ch['categoria_id']) ? (int)$row_ch['categoria_id'] : null
                        ];
                        if ((int)($row_ch['club_id'] ?? 0) === $club_local_id) {
                            $jugadores_categoria_chica_local[] = $jug_ch;
                        } else {
                            $jugadores_categoria_chica_visitante[] = $jug_ch;
                        }
                    }
                }
            }
        }
    }
    $fichajes_qr_excluir_ids = [];
    if ($planilla_qr_mode) {
        foreach ($jugadores_local as $jug_qr) {
            $fid_qr = (int)($jug_qr['fichaje_id'] ?? 0);
            if ($fid_qr > 0) $fichajes_qr_excluir_ids[$fid_qr] = true;
        }
        foreach ($jugadores_visitante as $jug_qr) {
            $fid_qr = (int)($jug_qr['fichaje_id'] ?? 0);
            if ($fid_qr > 0) $fichajes_qr_excluir_ids[$fid_qr] = true;
        }
        foreach (array_keys($fichajes_categoria_chica_ids) as $fid_qr) {
            $fid_qr = (int)$fid_qr;
            if ($fid_qr > 0) $fichajes_qr_excluir_ids[$fid_qr] = true;
        }
    }
    // Delegados/representantes fichados por equipo (para seleccionar en planilla)
    $sql_del = "
        SELECT p.id, p.apellido, p.nombre
        FROM fichajes_torneo f
        INNER JOIN personas p ON f.persona_id = p.id
        WHERE f.torneo_id = ? AND f.funcion IN ('delegado','representante') AND f.activo = 1 AND f.club_id = ?
        ORDER BY p.apellido, p.nombre
    ";
    $stmt_del = $db->prepare($sql_del);
    if ($stmt_del) {
        $stmt_del->bind_param("ii", $torneo_id, $club_local_id);
        $stmt_del->execute();
        $rd = $stmt_del->get_result();
        if ($rd) {
            while ($row = $rd->fetch_assoc()) {
                $delegados_local[] = $row;
            }
        }
        $stmt_del->bind_param("ii", $torneo_id, $club_visitante_id);
        $stmt_del->execute();
        $rd2 = $stmt_del->get_result();
        if ($rd2) {
            while ($row = $rd2->fetch_assoc()) {
                $delegados_visitante[] = $row;
            }
        }
    }
    // Cargar datos guardados de la planilla (goles, mano, amarillas, roja)
    if ($tablas_planilla_ok) {
        $planilla_res = fadi_planilla_obtener_id($db, $torneo_id, $categoria_id, $club_local_id, $club_visitante_id, $partido_id);
        $planilla_creada_en_este_request = false;
        $debe_crear_planilla_qr = $planilla_qr_mode && $tabla_excluidos_ok && !empty($fichajes_qr_excluir_ids);
        if ($planilla_res <= 0 && (($tabla_excluidos_ok && !empty($fichajes_categoria_chica_ids)) || $debe_crear_planilla_qr)) {
            if (fadi_planilla_col_partido_id($db) && $partido_id > 0) {
                $ins_plan = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id, partido_id) VALUES (?,?,?,?,?)");
                if ($ins_plan) {
                    $ins_plan->bind_param("iiiii", $torneo_id, $categoria_id, $club_local_id, $club_visitante_id, $partido_id);
                }
            } else {
                $ins_plan = $db->prepare("INSERT INTO planilla_partido (torneo_id, categoria_id, club_local_id, club_visitante_id) VALUES (?,?,?,?)");
                if ($ins_plan) {
                    $ins_plan->bind_param("iiii", $torneo_id, $categoria_id, $club_local_id, $club_visitante_id);
                }
            }
            if (isset($ins_plan) && $ins_plan) {
                $ins_plan->execute();
                $planilla_res = (int)$db->getLastInsertId();
                $planilla_creada_en_este_request = $planilla_res > 0;
            }
        }
        if ($planilla_res > 0) {
            $planilla_id = $planilla_res;
            if ($planilla_creada_en_este_request && $tabla_excluidos_ok) {
                if ($planilla_qr_mode && !empty($fichajes_qr_excluir_ids)) {
                    foreach (array_keys($fichajes_qr_excluir_ids) as $fid_ch_ex) {
                        $db->query("INSERT IGNORE INTO planilla_excluidos (planilla_partido_id, fichaje_id) VALUES ($planilla_id, " . (int)$fid_ch_ex . ")");
                    }
                } elseif (!empty($fichajes_categoria_chica_ids)) {
                    foreach (array_keys($fichajes_categoria_chica_ids) as $fid_ch_ex) {
                        $db->query("INSERT IGNORE INTO planilla_excluidos (planilla_partido_id, fichaje_id) VALUES ($planilla_id, " . (int)$fid_ch_ex . ")");
                    }
                }
            }
            $r_lineas = $db->query("SELECT fichaje_id, numero_camiseta, goles, mano, amarillas, roja FROM planilla_linea WHERE planilla_partido_id = $planilla_id");
            if ($r_lineas) {
                while ($row = $r_lineas->fetch_assoc()) {
                    $lineas_guardadas[(int)$row['fichaje_id']] = [
                        'numero_camiseta' => isset($row['numero_camiseta']) ? (int)$row['numero_camiseta'] : null,
                        'goles' => (int)$row['goles'],
                        'mano' => (int)$row['mano'],
                        'amarillas' => (int)$row['amarillas'],
                        'roja' => (int)$row['roja']
                    ];
                }
            }
            $r_p = @$db->query("SELECT arbitro_nombre, control_mesa_local, control_mesa_visitante, hora_inicio,
                cambio_local_1, cambio_local_2, cambio_local_3, cambio_local_4, cambio_local_5, cambio_local_6,
                cambio_visitante_1, cambio_visitante_2, cambio_visitante_3, cambio_visitante_4, cambio_visitante_5, cambio_visitante_6,
                tiene_informe, delegado_local_1_id, delegado_local_2_id, delegado_visitante_1_id, delegado_visitante_2_id,
                estado, cerrado_local, cerrado_visitante, cerrado_arbitro,
                cerrado_local_at, cerrado_visitante_at, cerrado_arbitro_at
                FROM planilla_partido WHERE id = $planilla_id LIMIT 1");
            if ($r_p && $r_p->num_rows > 0) {
                $planilla_datos = $r_p->fetch_assoc();
                $r_sale = @$db->query("SELECT cambio_local_1_sale, cambio_local_2_sale, cambio_local_3_sale, cambio_local_4_sale, cambio_local_5_sale, cambio_local_6_sale, cambio_visitante_1_sale, cambio_visitante_2_sale, cambio_visitante_3_sale, cambio_visitante_4_sale, cambio_visitante_5_sale, cambio_visitante_6_sale FROM planilla_partido WHERE id = $planilla_id LIMIT 1");
                if ($r_sale && $r_sale->num_rows > 0) {
                    $planilla_datos = array_merge($planilla_datos, $r_sale->fetch_assoc());
                }
            }
            // Excluidos de la planilla: no mostrar jugadores quitados
            if ($tabla_excluidos_ok && $planilla_id > 0) {
                $r_excl = $db->query("SELECT fichaje_id FROM planilla_excluidos WHERE planilla_partido_id = $planilla_id");
                $excluidos_ids = [];
                if ($r_excl) while ($row = $r_excl->fetch_assoc()) $excluidos_ids[(int)$row['fichaje_id']] = true;
                if (!empty($excluidos_ids)) {
                    $jugadores_local = array_values(array_filter($jugadores_local, function ($j) use ($excluidos_ids) { return !isset($excluidos_ids[$j['fichaje_id']]); }));
                    $jugadores_visitante = array_values(array_filter($jugadores_visitante, function ($j) use ($excluidos_ids) { return !isset($excluidos_ids[$j['fichaje_id']]); }));
                }
                // Jugadores categoría chica: se muestran si ya no están excluidos.
                if (!empty($jugadores_categoria_chica_local)) {
                    foreach ($jugadores_categoria_chica_local as $jch) {
                        $fid_jch = (int)$jch['fichaje_id'];
                        if ($fid_jch > 0 && !isset($excluidos_ids[$fid_jch])) {
                            $jugadores_local[] = $jch;
                        }
                    }
                }
                if (!empty($jugadores_categoria_chica_visitante)) {
                    foreach ($jugadores_categoria_chica_visitante as $jch) {
                        $fid_jch = (int)$jch['fichaje_id'];
                        if ($fid_jch > 0 && !isset($excluidos_ids[$fid_jch])) {
                            $jugadores_visitante[] = $jch;
                        }
                    }
                }
                // Lista de excluidos con nombre para el desplegable "Agregar"
                $r_excl_list = $db->query("SELECT e.fichaje_id, f.club_id, f.categoria_id, p.apellido, p.nombre FROM planilla_excluidos e INNER JOIN fichajes_torneo f ON e.fichaje_id = f.id INNER JOIN personas p ON f.persona_id = p.id WHERE e.planilla_partido_id = $planilla_id ORDER BY f.club_id, p.apellido, p.nombre");
                if ($r_excl_list) {
                    while ($row = $r_excl_list->fetch_assoc()) {
                        $item = [
                            'fichaje_id' => (int)$row['fichaje_id'],
                            'apellido' => (string)($row['apellido'] ?? ''),
                            'nombre' => (string)($row['nombre'] ?? ''),
                            'categoria_id' => isset($row['categoria_id']) ? (int)$row['categoria_id'] : null
                        ];
                        if ((int)$row['club_id'] === $club_local_id) $excluidos_local[] = $item;
                        elseif ((int)$row['club_id'] === $club_visitante_id) $excluidos_visitante[] = $item;
                    }
                }
            }
        }
    }
}

if (!empty($jugadores_local)) {
    foreach ($jugadores_local as $j) {
        $fid = $j['fichaje_id'];
        $total_goles_local += isset($lineas_guardadas[$fid]['goles']) ? (int)$lineas_guardadas[$fid]['goles'] : 0;
    }
}
if (!empty($jugadores_visitante)) {
    foreach ($jugadores_visitante as $j) {
        $fid = $j['fichaje_id'];
        $total_goles_visitante += isset($lineas_guardadas[$fid]['goles']) ? (int)$lineas_guardadas[$fid]['goles'] : 0;
    }
}

$estado_cerrada = !empty($planilla_datos['estado']) && $planilla_datos['estado'] === 'cerrada';
$cerrado_local_flag = !empty($planilla_datos['cerrado_local']);
$cerrado_visit_flag = !empty($planilla_datos['cerrado_visitante']);
$cerrado_arb_flag = !empty($planilla_datos['cerrado_arbitro']);
$hay_alguna_confirmacion = $cerrado_local_flag || $cerrado_visit_flag || $cerrado_arb_flag;
$edicion_bloqueada_para_usuario = $hay_alguna_confirmacion && !$es_admin;
$puede_confirmar_local = $es_admin || ($es_delegado && $delegado_club_id > 0 && (int)$club_local_id === $delegado_club_id);
$puede_confirmar_visit = $es_admin || ($es_delegado && $delegado_club_id > 0 && (int)$club_visitante_id === $delegado_club_id);
$puede_confirmar_arb = $es_admin || $es_arbitro;
$puede_reabrir_local = !$estado_cerrada && $cerrado_local_flag && ($es_delegado && $delegado_club_id > 0 && (int)$club_local_id === $delegado_club_id);
$puede_reabrir_visit = !$estado_cerrada && $cerrado_visit_flag && ($es_delegado && $delegado_club_id > 0 && (int)$club_visitante_id === $delegado_club_id);
$puede_reabrir_arb = !$estado_cerrada && $cerrado_arb_flag && $es_arbitro;
$puede_quitar_local = !$estado_cerrada && !$edicion_bloqueada_para_usuario && ($es_admin || ($es_delegado && $delegado_club_id > 0 && (int)$club_local_id === $delegado_club_id));
$puede_quitar_visitante = !$estado_cerrada && !$edicion_bloqueada_para_usuario && ($es_admin || ($es_delegado && $delegado_club_id > 0 && (int)$club_visitante_id === $delegado_club_id));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title><?php echo $planilla_qr_mode ? 'Planilla de juego QR' : 'Planilla de juego'; ?> - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php if ($planilla_qr_mode): ?>
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <style>
        body.planilla-qr-scan-open { overflow: hidden; }
        .planilla-qr-overlay {
            position: fixed; inset: 0; z-index: 2000;
            background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%);
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
        }
        .planilla-qr-overlay .verificacion-card { max-width: 100%; margin: 0 auto; padding: 0 0.5rem; }
        .planilla-qr-overlay .foto-container { width: 100%; display: flex; justify-content: center; margin-bottom: 1rem; }
        .planilla-qr-overlay .foto-persona { width: 55vw; height: 55vw; max-width: 220px; max-height: 220px; object-fit: cover; border: 4px solid #1e3a5f; border-radius: 12px; box-shadow: 0 8px 25px rgba(0,0,0,0.3); }
        .planilla-qr-overlay .foto-placeholder { width: 55vw; height: 55vw; max-width: 220px; max-height: 220px; background: #e9ecef; border: 4px solid #1e3a5f; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #6c757d; font-size: 1.2rem; box-shadow: 0 8px 25px rgba(0,0,0,0.3); }
        .planilla-qr-overlay .datos-persona { background: #fff; border-radius: 12px; padding: 1rem; margin-bottom: 1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .planilla-qr-overlay .nombre-persona { font-size: 1.4rem; font-weight: 700; color: #1e3a5f; margin-bottom: 0.5rem; text-align: center; }
        .planilla-qr-overlay .info-linea { display: flex; justify-content: center; flex-wrap: wrap; gap: 1rem; color: #555; font-size: 1rem; }
        .planilla-qr-overlay .fichaje-card { background: #fff; border-radius: 12px; padding: 1rem; margin-bottom: 1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); text-align: center; }
        .planilla-qr-overlay .fichaje-card.habilitado { background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%); border: 3px solid #28a745; }
        .planilla-qr-overlay .fichaje-card.no-habilitado { background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%); border: 3px solid #dc3545; }
        .planilla-qr-overlay .fichaje-card.planilla-qr-fichaje-cat-no { background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%); border: 3px solid #dc3545; }
        .planilla-qr-overlay .planilla-qr-cat-no-habilitado-texto {
            display: inline-block; background: #dc3545; color: #fff; padding: 0.5rem 0.85rem; border-radius: 8px; font-weight: 700;
            font-size: 0.9rem; margin-top: 0.5rem; border: 2px solid #bd2130; max-width: 100%; line-height: 1.3; text-align: center;
        }
        .planilla-qr-overlay .fichaje-torneo { font-size: 1.2rem; font-weight: 700; color: #1e3a5f; margin-bottom: 0.5rem; text-transform: uppercase; }
        .planilla-qr-overlay .fichaje-club { font-size: 1.4rem; font-weight: 700; color: #1e3a5f; margin-bottom: 0.3rem; }
        .planilla-qr-overlay .fichaje-funcion { font-size: 1.1rem; font-weight: 600; color: #333; margin-bottom: 0.3rem; }
        .planilla-qr-overlay .fichaje-categoria { font-size: 1rem; color: #555; margin-bottom: 0.5rem; }
        .planilla-qr-overlay .habilitado-texto { display: inline-block; background: #28a745; color: #fff; padding: 0.45rem 1rem; border-radius: 8px; font-weight: 700; font-size: 1.05rem; margin-top: 0.5rem; border: 2px solid #1e7e34; max-width: 100%; }
        .planilla-qr-overlay .no-habilitado-texto { display: inline-block; background: #dc3545; color: #fff; padding: 0.5rem 1.5rem; border-radius: 8px; font-weight: 700; font-size: 1rem; margin-top: 0.5rem; border: 2px solid #bd2130; }
        .planilla-qr-overlay #planilla-qr-reader { background: #fff; border-radius: 12px; overflow: hidden; min-height: min(48vw, 260px); width: 100%; max-width: 300px; margin: 0 auto; }
        .planilla-qr-overlay #planilla-qr-reader video { border-radius: 12px; }
        .planilla-qr-overlay .btn-escanear { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); border: none; color: #fff; padding: 2rem 3rem; border-radius: 20px; font-size: 1.5rem; font-weight: 700; display: flex; flex-direction: column; align-items: center; gap: 1rem; margin: 2rem auto; box-shadow: 0 8px 30px rgba(40,167,69,0.5); cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; }
        .planilla-qr-overlay .btn-escanear:hover, .planilla-qr-overlay .btn-escanear:active { transform: scale(1.05); box-shadow: 0 12px 40px rgba(40,167,69,0.6); }
        .planilla-qr-overlay .btn-escanear svg { filter: drop-shadow(0 2px 4px rgba(0,0,0,0.2)); }
        .planilla-qr-overlay .planilla-qr-camiseta-bloque { text-align: center; margin-top: 1rem; padding-top: 0.5rem; }
        .planilla-qr-overlay .planilla-qr-camiseta-label {
            display: block; font-size: 1.2rem; font-weight: 700; color: #fff; margin-bottom: 0.65rem;
            letter-spacing: 0.02em;
            text-shadow: 0 1px 3px rgba(0, 0, 0, 0.45);
        }
        .planilla-qr-overlay .planilla-qr-camiseta-input {
            max-width: 11rem; margin-left: auto; margin-right: auto; font-size: 1.15rem; font-weight: 600;
            text-align: center; border-width: 2px; border-color: #0d6efd;
        }
        .planilla-qr-overlay .planilla-qr-fila-guardar { display: flex; justify-content: center; flex-wrap: wrap; gap: 0.75rem; margin-top: 1.25rem; }
        .planilla-qr-overlay .planilla-qr-fila-guardar .btn { min-width: 160px; }
    </style>
    <?php endif; ?>
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php $admin_panel_header_extra_class = 'no-print'; include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <?php if (!$tablas_ok): ?>
            <div class="alert alert-warning">
                Ejecutá el archivo <strong>fichaje_migracion.sql</strong> en la base de datos para crear las tablas personas y fichajes_torneo.
            </div>
        <?php elseif (empty($torneos_activos)): ?>
            <div class="alert alert-warning">
                No hay torneo activo. Activá al menos un torneo desde Torneos.
            </div>
        <?php else: ?>
            <?php if ($mensaje_arbitro_planilla !== ''): ?>
                <div class="alert alert-warning no-print"><?php echo $mensaje_arbitro_planilla; ?></div>
            <?php endif; ?>
            <?php if (!empty($_GET['error'])): ?>
                <?php if ($_GET['error'] === 'cerrada'): ?>
                    <div class="alert alert-warning no-print">La planilla está cerrada; no se puede editar.</div>
                <?php elseif ($_GET['error'] === 'arbitro_no_asignado' || $_GET['error'] === 'arbitro_sin_partido'): ?>
                    <div class="alert alert-danger no-print">No se pudo guardar: el partido no corresponde a tu acceso como árbitro.</div>
                <?php elseif ($_GET['error'] === 'arbitro_duplicado'): ?>
                    <div class="alert alert-warning no-print">No se guardó: el 1.º y el 2.º árbitro no pueden ser la misma persona.</div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($edicion_bloqueada_para_usuario)): ?>
                <div class="alert alert-info no-print">La edición está bloqueada porque al menos una parte ya confirmó. Para volver a editar, primero hay que reabrir la confirmación correspondiente.</div>
            <?php endif; ?>
            <?php if (!empty($_GET['arbitro_asignado'])): ?>
                <div class="alert alert-success no-print">Árbitro designado del partido actualizado.</div>
            <?php endif; ?>
            <?php
            $zona_nombre = '';
            if ($zona_id && !empty($zonas)) {
                foreach ($zonas as $z) {
                    if ((int)$z['id'] === $zona_id) {
                        $zona_nombre = (string)$z['nombre'];
                        break;
                    }
                }
            }
            $fecha_juego_dia = '';
            if ($fecha_id && !empty($fechas)) {
                foreach ($fechas as $f) {
                    if ((int)$f['numero_fecha'] === $fecha_id) {
                        $fp = isset($f['fecha_partido']) ? trim($f['fecha_partido']) : '';
                        $fecha_juego_dia = ($fp !== '') ? date('d/m/Y', strtotime($fp)) : '—';
                        break;
                    }
                }
            }
            ?>
            <div class="card shadow-sm mb-4 no-print">
                <div class="card-header text-white d-flex flex-wrap justify-content-between align-items-center gap-2" style="background: #1e3a5f;">
                    <span>Seleccione la planilla</span>
                    <?php if ($torneo_activo): ?>
                        <span class="small opacity-90">Torneo: <strong><?php echo htmlspecialchars(($torneo_activo['nombre'] ?? '') . ' (' . ($torneo_activo['año'] ?? '') . ')'); ?></strong></span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <form method="get" class="row g-3" id="form-seleccion-planilla">
                        <?php if (count($torneos_activos) > 1 && !$es_arbitro): ?>
                        <div class="col-md-12 col-lg-4">
                            <label for="torneo_id_planilla" class="form-label">Torneo</label>
                            <select name="torneo_id" id="torneo_id_planilla" class="form-select" required>
                                <?php foreach ($torneos_activos as $topt):
                                    $es_pr = !empty($topt['principal']);
                                ?>
                                    <option value="<?php echo (int)$topt['id']; ?>" <?php echo $torneo_id === (int)$topt['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars(trim(($topt['nombre'] ?? '') . ' (' . ($topt['año'] ?? '') . ')') . ($es_pr ? ' — predeterminado' : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Elegí el torneo antes de la división y el partido.</div>
                        </div>
                        <?php else: ?>
                            <input type="hidden" name="torneo_id" value="<?php echo (int)$torneo_id; ?>">
                        <?php endif; ?>
                        <div class="col-md-4">
                            <label for="zona_id" class="form-label">División</label>
                            <select name="zona_id" id="zona_id" class="form-select" required>
                                <option value="">-- Elegir división --</option>
                                <?php foreach ($zonas as $z): ?>
                                    <option value="<?php echo (int)$z['id']; ?>" <?php echo $zona_id === (int)$z['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($z['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="fecha_id" class="form-label">Fecha</label>
                            <select name="fecha_id" id="fecha_id" class="form-select">
                                <option value="">-- Elegir fecha --</option>
                                <?php foreach ($fechas as $f): ?>
                                    <option value="<?php echo (int)$f['numero_fecha']; ?>" <?php echo $fecha_id === (int)$f['numero_fecha'] ? 'selected' : ''; ?>>
                                        <?php
                                        $fp = !empty($f['fecha_partido']) ? substr($f['fecha_partido'], 0, 10) : '';
                                        $label = 'Fecha ' . (int)$f['numero_fecha'] . ($fp ? ' - ' . $fp : '');
                                        echo htmlspecialchars($label);
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="partido_id" class="form-label">Partido</label>
                            <select name="partido_id" id="partido_id" class="form-select">
                                <option value="">-- Elegir partido --</option>
                                <?php foreach ($partidos_lista as $p): ?>
                                    <option value="<?php echo (int)$p['id']; ?>" <?php echo $partido_id === (int)$p['id'] ? 'selected' : ''; ?>>
                                        <?php
                                        $cat = isset($p['año_nacimiento']) ? 'Cat. ' . (int)$p['año_nacimiento'] : (string)($p['categoria_nombre'] ?? '');
                                        echo htmlspecialchars($cat . ' - ' . $p['local_nombre'] . ' vs ' . $p['visitante_nombre']);
                                        ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">Ver planilla</button>
                            <a href="<?php echo htmlspecialchars($planilla_self_script . ($torneo_id ? '?torneo_id=' . (int)$torneo_id : '')); ?>" class="btn btn-outline-secondary">Limpiar</a>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($partido_id && $categoria_id && $club_local_id && $club_visitante_id): ?>
                <?php if ($club_local_id === $club_visitante_id): ?>
                    <div class="alert alert-warning">Elegí dos equipos distintos (local y visitante).</div>
                <?php else: ?>
                    <?php if (isset($_GET['guardado'])): ?>
                        <div class="alert alert-success mb-3 no-print">Datos de la planilla guardados correctamente.</div>
                    <?php endif; ?>
                    <?php if (!$tablas_planilla_ok): ?>
                        <div class="alert alert-info mb-3">Para guardar goles, mano, amarillas y rojas ejecutá <code>planilla_juego_migracion.sql</code> en la base de datos. Para anotar en cada cambio el número que sale y el que entra (ej: 3×5), ejecutá también <code>planilla_juego_migracion_cambios_sale.sql</code>. Mientras tanto podés completar los cuadros en pantalla.</div>
                    <?php elseif (!$tabla_excluidos_ok): ?>
                        <div class="alert alert-info mb-3 small">Para poder quitar jugadores de la planilla ejecutá <code>planilla_juego_migracion_excluidos.sql</code> en la base de datos.</div>
                    <?php elseif (!$columnas_sale_existen): ?>
                        <div class="alert alert-warning mb-3 small"><strong>Cambios (sale × entra):</strong> En la base solo hay un campo por cambio (<code>cambio_local_1</code>, etc.), por eso solo se guarda <strong>el número que ENTRA</strong> (el segundo cuadro). Para guardar también el que sale, ejecutá <code>planilla_juego_migracion_cambios_sale.sql</code> en la base de datos; así se crean las columnas <code>cambio_local_1_sale</code>, etc., y se guardan los dos números.</div>
                    <?php endif; ?>
                    <?php if ($tablas_planilla_ok && !$tabla_incidencias_detalle_ok): ?>
                        <div class="alert alert-info mb-3 small">Para registrar incidencias por jugador con <strong>fecha y partido</strong> (consultas futuras: goles/amarillas por jornada), ejecutá <code>planilla_incidencias_migracion.sql</code> en la base. Si ya tenías planillas guardadas, después ejecutá una vez <code>planilla_incidencias_backfill_desde_guardadas.sql</code> para volcar lo existente sin cargar de nuevo.</div>
                    <?php endif; ?>
                    <?php
                    $partido_vs = htmlspecialchars($club_local_nombre) . ' VS ' . htmlspecialchars($club_visitante_nombre);
                    ?>
                    <?php if ($es_admin): ?>
                    <div class="mb-3 no-print">
                        <a href="planillas_guardadas.php<?php echo $torneo_id ? '?torneo_id=' . (int) $torneo_id : ''; ?>" class="btn btn-outline-secondary btn-sm">← Volver al listado de planillas guardadas</a>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3 no-print">
                        <button type="button" class="btn btn-outline-dark btn-sm" onclick="window.print();" title="Imprimir o guardar como PDF desde el diálogo de impresión"><span aria-hidden="true">🖨</span> Imprimir / Guardar PDF</button>
                    </div>
                    <?php if ($planilla_qr_mode): ?>
                    <div class="card shadow-sm mb-3 no-print">
                        <div class="card-header bg-success text-white"><strong>Alta de jugadores por QR</strong></div>
                        <div class="card-body">
                            <p class="small text-muted mb-3">
                                Se abre una pantalla tipo <strong>Escanear carnet</strong>: misma vista de datos, número de camiseta y <strong>Guardar</strong> en la misma pantalla hasta que elijas <strong>Terminar</strong>.
                            </p>
                            <button type="button" class="btn btn-success" id="btn-iniciar-scan-qr">Iniciar escaneo</button>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="alert mb-3 fw-medium text-white text-start planilla-titulo-pantalla d-flex align-items-stretch gap-3" style="background: #1e3a5f; font-size: 1.15rem;">
                        <div class="flex-grow-0 align-self-center">
                            <div class="mb-1"><strong>Planilla de juego — <?php echo htmlspecialchars(mb_strtoupper($categoria_nombre, 'UTF-8')); ?></strong></div>
                            <div class="mb-1"><?php if ($torneo_activo): ?><strong>Torneo:</strong> <?php echo htmlspecialchars(($torneo_activo['nombre'] ?? '') . ' (' . ($torneo_activo['año'] ?? '') . ')'); ?> — <?php endif; ?><?php if ($fecha_id): ?><strong>Fecha:</strong> <?php echo (int)$fecha_id; ?><?php endif; ?><?php if ($fecha_juego_dia !== ''): ?><?php if ($fecha_id): ?> - <?php endif; ?><strong>Jugada el:</strong> <?php echo htmlspecialchars($fecha_juego_dia); ?><?php endif; ?><?php if ($zona_nombre !== ''): ?><?php if ($fecha_id || $fecha_juego_dia !== ''): ?> - <?php endif; ?><strong>Zona:</strong> <?php echo htmlspecialchars($zona_nombre); ?><?php endif; ?></div>
                            <div><?php echo $partido_vs; ?></div>
                        </div>
                        <div class="planilla-titulo-logo-wrap flex-shrink-0">
                            <img src="assets/images/logo_bcof.png" alt="" class="planilla-titulo-logo" loading="lazy">
                        </div>
                    </div>
                    <div class="d-none d-print-block mb-2 fw-bold" style="font-size: 11px; line-height: 1.3;">DIVISIÓN: <?php echo htmlspecialchars($zona_nombre); ?> — FECHA: <?php echo (int)$fecha_id; ?> — CATEGORÍA: <?php echo htmlspecialchars(mb_strtoupper($categoria_nombre)); ?> — FECHA: <?php echo htmlspecialchars($fecha_juego_dia !== '' ? $fecha_juego_dia : '—'); ?></div>
                    <form method="post" id="form-planilla">
                        <input type="hidden" name="guardar_planilla" value="1">
                        <input type="hidden" name="torneo_id" value="<?php echo $torneo_id; ?>">
                        <input type="hidden" name="categoria_id" value="<?php echo $categoria_id; ?>">
                        <input type="hidden" name="club_local_id" value="<?php echo $club_local_id; ?>">
                        <input type="hidden" name="club_visitante_id" value="<?php echo $club_visitante_id; ?>">
                        <input type="hidden" name="zona_id" value="<?php echo $zona_id; ?>">
                        <input type="hidden" name="fecha_id" value="<?php echo $fecha_id; ?>">
                        <input type="hidden" name="partido_id" value="<?php echo $partido_id; ?>">
                    <div class="card shadow-sm">
                        <div class="card-body p-0">
                            <!-- EQUIPO LOCAL (arriba) -->
                            <div class="p-3 border-bottom planilla-seccion-local">
                                <div class="mb-2 d-flex align-items-center flex-wrap gap-2">
                                    <strong>EQUIPO LOCAL</strong> —
                                    <span class="nombre-equipo-planilla"><?php if (!empty($club_local_escudo)): ?><img src="<?php echo htmlspecialchars($club_local_escudo); ?>" alt="" class="escudo-planilla me-1" loading="lazy"><?php endif; ?><strong><?php echo htmlspecialchars($club_local_nombre); ?></strong></span>
                                    <span class="text-muted ms-1">(<?php echo count($jugadores_local); ?> jugadores)</span>
                                    <?php if (!$planilla_qr_mode && $puede_quitar_local && !empty($excluidos_local)): ?>
                                    <div class="dropdown no-print">
                                        <button class="btn btn-sm btn-outline-success dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Agregar jugador excluido">Agregar jugador</button>
                                        <ul class="dropdown-menu">
                                            <?php foreach ($excluidos_local as $ex):
                                                $texto_ex = trim($ex['apellido'] . ', ' . $ex['nombre']);
                                                if (!empty($ex['categoria_id']) && isset($categoria_año_por_id[$ex['categoria_id']])) $texto_ex .= ' (' . $categoria_año_por_id[$ex['categoria_id']] . ')';
                                            ?>
                                            <li><button type="button" class="dropdown-item" onclick="planillaAgregarJugador(<?php echo (int)$ex['fichaje_id']; ?>, <?php echo (int)$torneo_id; ?>, <?php echo (int)$categoria_id; ?>, <?php echo (int)$club_local_id; ?>, <?php echo (int)$club_visitante_id; ?>, <?php echo (int)$zona_id; ?>, <?php echo (int)$fecha_id; ?>, <?php echo (int)$partido_id; ?>)"><?php echo htmlspecialchars($texto_ex); ?></button></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php if (empty($jugadores_local)): ?>
                                    <p class="text-muted mb-0 small">No hay jugadores cargados en esta categoría para este club.</p>
                                <?php else: ?>
                                    <div class="planilla-tabla-contenedor">
                                    <table class="table table-sm table-bordered mb-0 planilla-tabla">
                                        <thead>
                                            <tr>
                                                <?php if ($puede_quitar_local): ?><th class="d-none d-md-table-cell d-print-table-cell text-center" style="width:2rem;">#</th><th class="col-quitar no-print" style="width:2.5rem;"></th><?php endif; ?>
                                                <th class="col-nro">Nro.</th>
                                                <th class="col-nombre text-start">Apellido y nombre</th>
                                                <th class="col-dni">DNI</th>
                                                <th class="col-mini">Goles</th>
                                                <th class="col-mini">Mano</th>
                                                <th class="col-mini">Amari</th>
                                                <th class="col-mini">Roja</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($jugadores_local as $i => $j): ?>
                                                <?php
                                                $dat = $lineas_guardadas[$j['fichaje_id']] ?? [];
                                                $nro_val = '';
                                                if (isset($dat['numero_camiseta']) && $dat['numero_camiseta'] !== null) {
                                                    $nro_val = (int)$dat['numero_camiseta'];
                                                } elseif ($j['numero_camiseta'] !== null) {
                                                    $nro_val = (int)$j['numero_camiseta'];
                                                }
                                                $tiene_roja = isset($dat['roja']) && (int)$dat['roja'] > 0;
                                                ?>
                                                <tr class="<?php echo $tiene_roja ? 'fila-roja' : ''; ?>">
                                                    <?php if ($puede_quitar_local): ?>
                                                    <td class="d-none d-md-table-cell d-print-table-cell text-center"><?php echo $i + 1; ?></td>
                                                    <td class="text-center no-print">
                                                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" title="Quitar de la planilla"
                                                                onclick="planillaQuitarJugador(<?php echo (int)$j['fichaje_id']; ?>, <?php echo (int)$torneo_id; ?>, <?php echo (int)$categoria_id; ?>, <?php echo (int)$club_local_id; ?>, <?php echo (int)$club_visitante_id; ?>, <?php echo (int)$zona_id; ?>, <?php echo (int)$fecha_id; ?>, <?php echo (int)$partido_id; ?>)">✕</button>
                                                    </td>
                                                    <?php endif; ?>
                                                    <td>
                                                        <input type="number" min="0" max="99" class="form-control form-control-sm planilla-input"
                                                               name="nro[<?php echo $j['fichaje_id']; ?>]"
                                                               value="<?php echo $nro_val !== '' ? (int)$nro_val : ''; ?>">
                                                    </td>
                                                    <td class="text-start"><?php echo htmlspecialchars(trim($j['apellido'] . ', ' . $j['nombre'])); ?><?php if (!empty($j['categoria_id']) && (int)$j['categoria_id'] !== $categoria_id && isset($categoria_año_por_id[$j['categoria_id']])): ?><br><span class="small text-muted">(<?php echo $categoria_año_por_id[$j['categoria_id']]; ?>)</span><?php endif; ?></td>
                                                    <td><?php echo htmlspecialchars($j['dni']); ?></td>
                                                    <td><input type="number" min="0" max="99" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][goles]" value="<?php $g=(int)($dat['goles']??0); echo $g===0?'':$g; ?>"></td>
                                                    <td><input type="number" min="0" max="99" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][mano]" value="<?php $m=(int)($dat['mano']??0); echo $m===0?'':$m; ?>"></td>
                                                    <td><input type="number" min="0" max="99" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][amarillas]" value="<?php $a=(int)($dat['amarillas']??0); echo $a===0?'':$a; ?>"></td>
                                                    <td><input type="number" min="0" max="1" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][roja]" value="<?php $r=(int)($dat['roja']??0); echo $r===0?'':$r; ?>" title="0=No, 1=Sí"></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <?php if ($puede_quitar_local): ?><td class="d-none d-md-table-cell d-print-table-cell"></td><td class="no-print"></td><?php endif; ?>
                                                <td></td>
                                                <td></td>
                                                <td></td>
                                                <td colspan="4" class="planilla-resumen-goles">
                                                    Goles: <?php echo (int)$total_goles_local; ?>
                                                    (<?php echo htmlspecialchars(numeroEnLetrasEs($total_goles_local)); ?>)
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($delegados_local)): ?>
                                    <div class="mt-3 planilla-delegados-fila">
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <label class="form-label small mb-1">Delegado local</label>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small mb-1">Sub-delegado local</label>
                                            </div>
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <select name="delegado_local_1" class="form-select form-select-sm">
                                                    <option value="">-- Seleccionar delegado --</option>
                                                    <?php
                                                    $del_loc_1_sel = (int)($planilla_datos['delegado_local_1_id'] ?? 0);
                                                    foreach ($delegados_local as $d):
                                                        $idDel = (int)$d['id'];
                                                        $nombreDel = trim(($d['apellido'] ?? '') . ', ' . ($d['nombre'] ?? ''));
                                                        $sel = $del_loc_1_sel === $idDel ? 'selected' : '';
                                                    ?>
                                                        <option value="<?php echo $idDel; ?>" <?php echo $sel; ?>>
                                                            <?php echo htmlspecialchars($nombreDel); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <select name="delegado_local_2" class="form-select form-select-sm">
                                                    <option value="">-- Seleccionar sub-delegado --</option>
                                                    <?php
                                                    $del_loc_2_sel = (int)($planilla_datos['delegado_local_2_id'] ?? 0);
                                                    foreach ($delegados_local as $d):
                                                        $idDel = (int)$d['id'];
                                                        $nombreDel = trim(($d['apellido'] ?? '') . ', ' . ($d['nombre'] ?? ''));
                                                        $sel = $del_loc_2_sel === $idDel ? 'selected' : '';
                                                    ?>
                                                        <option value="<?php echo $idDel; ?>" <?php echo $sel; ?>>
                                                            <?php echo htmlspecialchars($nombreDel); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <div class="mt-3">
                                    <label class="form-label small mb-2">Cambios local</label>
                                    <div class="d-flex flex-wrap gap-3 align-items-end cambios-fila">
                                        <?php for ($i = 1; $i <= 6; $i++):
                                            $v_entra = $planilla_datos['cambio_local_' . $i] ?? '';
                                            $v_sale = isset($planilla_datos['cambio_local_' . $i . '_sale']) ? ($planilla_datos['cambio_local_' . $i . '_sale'] ?? '') : '';
                                            $ve = ($v_entra !== '' && $v_entra !== null) ? (int)$v_entra : ''; $ve = ($ve !== '' && $ve !== 0) ? $ve : '';
                                            $vs = ($v_sale !== '' && $v_sale !== null) ? (int)$v_sale : ''; $vs = ($vs !== '' && $vs !== 0) ? $vs : '';
                                        ?>
                                            <div class="cambio-par">
                                                <span class="d-block small text-muted mb-1 text-center">Cambio <?php echo $i; ?></span>
                                                <div class="d-flex align-items-center gap-1">
                                                    <input type="number" min="0" max="99" class="form-control form-control-sm planilla-cambio-input" name="cambio_local_<?php echo $i; ?>" value="<?php echo $ve; ?>" placeholder="entra" title="Nº que entra">
                                                    <span class="text-muted px-1">×</span>
                                                    <input type="number" min="0" max="99" class="form-control form-control-sm planilla-cambio-input" name="cambio_local_<?php echo $i; ?>_sale" value="<?php echo $vs; ?>" placeholder="sale" title="Nº que sale">
                                                </div>
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                            <!-- EQUIPO VISITANTE (abajo) -->
                            <div class="p-3 planilla-seccion-visitante">
                                <div class="mb-2 d-flex align-items-center flex-wrap gap-2">
                                    <strong>EQUIPO VISITANTE</strong> —
                                    <span class="nombre-equipo-planilla"><?php if (!empty($club_visitante_escudo)): ?><img src="<?php echo htmlspecialchars($club_visitante_escudo); ?>" alt="" class="escudo-planilla me-1" loading="lazy"><?php endif; ?><strong><?php echo htmlspecialchars($club_visitante_nombre); ?></strong></span>
                                    <span class="text-muted ms-1">(<?php echo count($jugadores_visitante); ?> jugadores)</span>
                                    <?php if (!$planilla_qr_mode && $puede_quitar_visitante && !empty($excluidos_visitante)): ?>
                                    <div class="dropdown no-print">
                                        <button class="btn btn-sm btn-outline-success dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Agregar jugador excluido">Agregar jugador</button>
                                        <ul class="dropdown-menu">
                                            <?php foreach ($excluidos_visitante as $ex):
                                                $texto_ex = trim($ex['apellido'] . ', ' . $ex['nombre']);
                                                if (!empty($ex['categoria_id']) && isset($categoria_año_por_id[$ex['categoria_id']])) $texto_ex .= ' (' . $categoria_año_por_id[$ex['categoria_id']] . ')';
                                            ?>
                                            <li><button type="button" class="dropdown-item" onclick="planillaAgregarJugador(<?php echo (int)$ex['fichaje_id']; ?>, <?php echo (int)$torneo_id; ?>, <?php echo (int)$categoria_id; ?>, <?php echo (int)$club_local_id; ?>, <?php echo (int)$club_visitante_id; ?>, <?php echo (int)$zona_id; ?>, <?php echo (int)$fecha_id; ?>, <?php echo (int)$partido_id; ?>)"><?php echo htmlspecialchars($texto_ex); ?></button></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php if (empty($jugadores_visitante)): ?>
                                    <p class="text-muted mb-0 small">No hay jugadores cargados en esta categoría para este club.</p>
                                <?php else: ?>
                                    <div class="planilla-tabla-contenedor">
                                    <table class="table table-sm table-bordered mb-0 planilla-tabla">
                                        <thead>
                                            <tr>
                                                <?php if ($puede_quitar_visitante): ?><th class="d-none d-md-table-cell d-print-table-cell text-center" style="width:2rem;">#</th><th class="col-quitar no-print" style="width:2.5rem;"></th><?php endif; ?>
                                                <th class="col-nro">Nro.</th>
                                                <th class="col-nombre text-start">Apellido y nombre</th>
                                                <th class="col-dni">DNI</th>
                                                <th class="col-mini">Goles</th>
                                                <th class="col-mini">Mano</th>
                                                <th class="col-mini">Amari</th>
                                                <th class="col-mini">Roja</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($jugadores_visitante as $i => $j): ?>
                                                <?php
                                                $dat = $lineas_guardadas[$j['fichaje_id']] ?? [];
                                                $nro_val = '';
                                                if (isset($dat['numero_camiseta']) && $dat['numero_camiseta'] !== null) {
                                                    $nro_val = (int)$dat['numero_camiseta'];
                                                } elseif ($j['numero_camiseta'] !== null) {
                                                    $nro_val = (int)$j['numero_camiseta'];
                                                }
                                                $tiene_roja = isset($dat['roja']) && (int)$dat['roja'] > 0;
                                                ?>
                                                <tr class="<?php echo $tiene_roja ? 'fila-roja' : ''; ?>">
                                                    <?php if ($puede_quitar_visitante): ?>
                                                    <td class="d-none d-md-table-cell d-print-table-cell text-center"><?php echo $i + 1; ?></td>
                                                    <td class="text-center no-print">
                                                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" title="Quitar de la planilla"
                                                                onclick="planillaQuitarJugador(<?php echo (int)$j['fichaje_id']; ?>, <?php echo (int)$torneo_id; ?>, <?php echo (int)$categoria_id; ?>, <?php echo (int)$club_local_id; ?>, <?php echo (int)$club_visitante_id; ?>, <?php echo (int)$zona_id; ?>, <?php echo (int)$fecha_id; ?>, <?php echo (int)$partido_id; ?>)">✕</button>
                                                    </td>
                                                    <?php endif; ?>
                                                    <td>
                                                        <input type="number" min="0" max="99" class="form-control form-control-sm planilla-input"
                                                               name="nro[<?php echo $j['fichaje_id']; ?>]"
                                                               value="<?php echo $nro_val !== '' ? (int)$nro_val : ''; ?>">
                                                    </td>
                                                    <td class="text-start"><?php echo htmlspecialchars(trim($j['apellido'] . ', ' . $j['nombre'])); ?><?php if (!empty($j['categoria_id']) && (int)$j['categoria_id'] !== $categoria_id && isset($categoria_año_por_id[$j['categoria_id']])): ?><br><span class="small text-muted">(<?php echo $categoria_año_por_id[$j['categoria_id']]; ?>)</span><?php endif; ?></td>
                                                    <td><?php echo htmlspecialchars($j['dni']); ?></td>
                                                    <td><input type="number" min="0" max="99" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][goles]" value="<?php $g=(int)($dat['goles']??0); echo $g===0?'':$g; ?>"></td>
                                                    <td><input type="number" min="0" max="99" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][mano]" value="<?php $m=(int)($dat['mano']??0); echo $m===0?'':$m; ?>"></td>
                                                    <td><input type="number" min="0" max="99" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][amarillas]" value="<?php $a=(int)($dat['amarillas']??0); echo $a===0?'':$a; ?>"></td>
                                                    <td><input type="number" min="0" max="1" class="form-control form-control-sm planilla-input" name="lineas[<?php echo $j['fichaje_id']; ?>][roja]" value="<?php $r=(int)($dat['roja']??0); echo $r===0?'':$r; ?>" title="0=No, 1=Sí"></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                        <tfoot>
                                            <tr>
                                                <?php if ($puede_quitar_visitante): ?><td class="d-none d-md-table-cell d-print-table-cell"></td><td class="no-print"></td><?php endif; ?>
                                                <td></td>
                                                <td></td>
                                                <td></td>
                                                <td colspan="4" class="planilla-resumen-goles">
                                                    Goles: <?php echo (int)$total_goles_visitante; ?>
                                                    (<?php echo htmlspecialchars(numeroEnLetrasEs($total_goles_visitante)); ?>)
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($delegados_visitante)): ?>
                                    <div class="mt-3 planilla-delegados-fila">
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <label class="form-label small mb-1">Delegado visitante</label>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label small mb-1">Sub-delegado visitante</label>
                                            </div>
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <select name="delegado_visitante_1" class="form-select form-select-sm">
                                                    <option value="">-- Seleccionar delegado --</option>
                                                    <?php
                                                    $del_vis_1_sel = (int)($planilla_datos['delegado_visitante_1_id'] ?? 0);
                                                    foreach ($delegados_visitante as $d):
                                                        $idDel = (int)$d['id'];
                                                        $nombreDel = trim(($d['apellido'] ?? '') . ', ' . ($d['nombre'] ?? ''));
                                                        $sel = $del_vis_1_sel === $idDel ? 'selected' : '';
                                                    ?>
                                                        <option value="<?php echo $idDel; ?>" <?php echo $sel; ?>>
                                                            <?php echo htmlspecialchars($nombreDel); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <select name="delegado_visitante_2" class="form-select form-select-sm">
                                                    <option value="">-- Seleccionar sub-delegado --</option>
                                                    <?php
                                                    $del_vis_2_sel = (int)($planilla_datos['delegado_visitante_2_id'] ?? 0);
                                                    foreach ($delegados_visitante as $d):
                                                        $idDel = (int)$d['id'];
                                                        $nombreDel = trim(($d['apellido'] ?? '') . ', ' . ($d['nombre'] ?? ''));
                                                        $sel = $del_vis_2_sel === $idDel ? 'selected' : '';
                                                    ?>
                                                        <option value="<?php echo $idDel; ?>" <?php echo $sel; ?>>
                                                            <?php echo htmlspecialchars($nombreDel); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <div class="mt-3">
                                    <label class="form-label small mb-2">Cambios visitante</label>
                                    <div class="d-flex flex-wrap gap-3 align-items-end cambios-fila">
                                        <?php for ($i = 1; $i <= 6; $i++):
                                            $v_entra = $planilla_datos['cambio_visitante_' . $i] ?? '';
                                            $v_sale = isset($planilla_datos['cambio_visitante_' . $i . '_sale']) ? ($planilla_datos['cambio_visitante_' . $i . '_sale'] ?? '') : '';
                                            $ve = ($v_entra !== '' && $v_entra !== null) ? (int)$v_entra : ''; $ve = ($ve !== '' && $ve !== 0) ? $ve : '';
                                            $vs = ($v_sale !== '' && $v_sale !== null) ? (int)$v_sale : ''; $vs = ($vs !== '' && $vs !== 0) ? $vs : '';
                                        ?>
                                            <div class="cambio-par">
                                                <span class="d-block small text-muted mb-1 text-center">Cambio <?php echo $i; ?></span>
                                                <div class="d-flex align-items-center gap-1">
                                                    <input type="number" min="0" max="99" class="form-control form-control-sm planilla-cambio-input" name="cambio_visitante_<?php echo $i; ?>" value="<?php echo $ve; ?>" placeholder="entra" title="Nº que entra">
                                                    <span class="text-muted px-1">×</span>
                                                    <input type="number" min="0" max="99" class="form-control form-control-sm planilla-cambio-input" name="cambio_visitante_<?php echo $i; ?>_sale" value="<?php echo $vs; ?>" placeholder="sale" title="Nº que sale">
                                                </div>
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="card shadow-sm mt-3 card-datos-partido">
                        <div class="card-header text-white" style="background: #1e3a5f; font-size: 1.1rem;"><strong>Datos del partido</strong></div>
                        <div class="card-body">
                            <div class="row g-2 mb-2">
                                <div class="col-md-4">
                                    <label class="form-label small">Árbitro</label>
                                    <?php if ($arbitro_designado_nombre_completo !== ''): ?>
                                        <div class="border rounded px-2 py-2 bg-light small fw-medium"><?php echo htmlspecialchars($arbitro_designado_nombre_completo); ?></div>
                                        <input type="hidden" name="arbitro_nombre" value="<?php echo htmlspecialchars($arbitro_designado_nombre_completo); ?>">
                                    <?php else: ?>
                                        <input type="text" class="form-control form-control-sm" name="arbitro_nombre" value="<?php echo htmlspecialchars($planilla_datos['arbitro_nombre'] ?? ''); ?>" placeholder="Nombre del árbitro (sin designación en partido)">
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Control de mesa local</label>
                                    <?php if (!empty($delegados_local)): ?>
                                        <select name="control_mesa_local" class="form-select form-select-sm">
                                            <option value="">-- Seleccionar control local --</option>
                                            <?php
                                            $control_local_actual = (string)($planilla_datos['control_mesa_local'] ?? '');
                                            foreach ($delegados_local as $d):
                                                $nombreDel = trim(($d['apellido'] ?? '') . ', ' . ($d['nombre'] ?? ''));
                                                $sel = ($control_local_actual === $nombreDel) ? 'selected' : '';
                                            ?>
                                                <option value="<?php echo htmlspecialchars($nombreDel); ?>" <?php echo $sel; ?>>
                                                    <?php echo htmlspecialchars($nombreDel); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <input type="text" class="form-control form-control-sm" name="control_mesa_local" value="<?php echo htmlspecialchars($planilla_datos['control_mesa_local'] ?? ''); ?>" placeholder="Delegado/representante local">
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small">Control de mesa visitante</label>
                                    <?php if (!empty($delegados_visitante)): ?>
                                        <select name="control_mesa_visitante" class="form-select form-select-sm">
                                            <option value="">-- Seleccionar control visitante --</option>
                                            <?php
                                            $control_vis_actual = (string)($planilla_datos['control_mesa_visitante'] ?? '');
                                            foreach ($delegados_visitante as $d):
                                                $nombreDel = trim(($d['apellido'] ?? '') . ', ' . ($d['nombre'] ?? ''));
                                                $sel = ($control_vis_actual === $nombreDel) ? 'selected' : '';
                                            ?>
                                                <option value="<?php echo htmlspecialchars($nombreDel); ?>" <?php echo $sel; ?>>
                                                    <?php echo htmlspecialchars($nombreDel); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <input type="text" class="form-control form-control-sm" name="control_mesa_visitante" value="<?php echo htmlspecialchars($planilla_datos['control_mesa_visitante'] ?? ''); ?>" placeholder="Delegado/representante visitante">
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-end gap-3 gap-md-4 mb-2 planilla-fila-hora-informe">
                                <div class="flex-shrink-0">
                                    <label class="form-label small mb-1" for="hora_inicio_planilla">Hora de inicio</label>
                                    <input type="time" class="form-control form-control-sm" id="hora_inicio_planilla" name="hora_inicio" value="<?php echo !empty($planilla_datos['hora_inicio']) ? substr($planilla_datos['hora_inicio'], 0, 5) : ''; ?>">
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2 min-w-0 flex-grow-1">
                                    <span class="form-label small mb-0" id="label_tiene_informe">¿Hay informe de incidentes para presentar?</span>
                                    <label class="form-check mb-0">
                                        <input type="checkbox" class="form-check-input" name="tiene_informe" value="1" aria-labelledby="label_tiene_informe" <?php echo !empty($planilla_datos['tiene_informe']) ? 'checked' : ''; ?>>
                                        <span class="form-check-label">Sí</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3 d-flex flex-wrap gap-2 no-print">
                        <button type="submit" class="btn btn-primary" <?php echo !$tablas_planilla_ok ? 'disabled title="Ejecutá planilla_juego_migracion.sql para poder guardar"' : ((($estado_cerrada || $edicion_bloqueada_para_usuario) && !$es_admin) ? 'disabled title="La edición está bloqueada por confirmación"' : ''); ?>>Guardar planilla</button>
                        <a href="<?php echo htmlspecialchars($planilla_self_script . planilla_juego_url_params($torneo_id, $zona_id, $fecha_id, $partido_id)); ?>" class="btn btn-outline-secondary">Recargar</a>
                        <?php if ($tablas_planilla_ok && !$estado_cerrada): ?>
                            <?php if ($es_admin): ?>
                                <button type="submit" name="cerrar_total_admin" value="1" class="btn btn-danger btn-sm">Cierre total</button>
                                <span class="small text-muted ms-1 align-self-center">Cierra la planilla por completo; árbitros y representantes ya no podrán modificarla.</span>
                            <?php else: ?>
                                <?php if ($puede_confirmar_local): ?>
                                    <button type="submit" name="cerrar_local" value="1" class="btn btn-success btn-sm" <?php echo $cerrado_local_flag ? 'disabled' : ''; ?>>Delegado local: confirmar planilla</button>
                                <?php endif; ?>
                                <?php if ($puede_confirmar_visit): ?>
                                    <button type="submit" name="cerrar_visitante" value="1" class="btn btn-success btn-sm" <?php echo $cerrado_visit_flag ? 'disabled' : ''; ?>>Delegado visitante: confirmar planilla</button>
                                <?php endif; ?>
                                <?php if ($puede_confirmar_arb): ?>
                                    <button type="submit" name="cerrar_arbitro" value="1" class="btn btn-success btn-sm" <?php echo $cerrado_arb_flag ? 'disabled' : ''; ?>>Árbitro: confirmar planilla</button>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($puede_reabrir_local): ?>
                            <button type="submit" name="reabrir_local" value="1" class="btn btn-warning btn-sm">Delegado local: abrir nuevamente</button>
                        <?php endif; ?>
                        <?php if ($puede_reabrir_visit): ?>
                            <button type="submit" name="reabrir_visitante" value="1" class="btn btn-warning btn-sm">Delegado visitante: abrir nuevamente</button>
                        <?php endif; ?>
                        <?php if ($puede_reabrir_arb): ?>
                            <button type="submit" name="reabrir_arbitro" value="1" class="btn btn-warning btn-sm">Árbitro: abrir nuevamente</button>
                        <?php endif; ?>
                        <?php if ($estado_cerrada && $es_admin): ?>
                            <button type="submit" name="reabrir_planilla" value="1" class="btn btn-warning btn-sm">Reabrir planilla (solo admin)</button>
                        <?php endif; ?>
                    </div>
                    <div class="mt-2 no-print small">
                        <span class="me-2">Estado de confirmación:</span>
                        <span class="badge <?php echo $cerrado_local_flag ? 'text-bg-success' : 'text-bg-secondary'; ?>">Delegado local: <?php echo $cerrado_local_flag ? 'confirmado' : 'pendiente'; ?></span>
                        <span class="badge <?php echo $cerrado_visit_flag ? 'text-bg-success' : 'text-bg-secondary'; ?>">Delegado visitante: <?php echo $cerrado_visit_flag ? 'confirmado' : 'pendiente'; ?></span>
                        <span class="badge <?php echo $cerrado_arb_flag ? 'text-bg-success' : 'text-bg-secondary'; ?>">Árbitro: <?php echo $cerrado_arb_flag ? 'confirmado' : 'pendiente'; ?></span>
                    </div>
                    </form>
                    <style>
                        /* Tabla planilla: aspecto moderno y legible */
                        .planilla-tabla {
                            font-size: 0.9rem;
                            table-layout: fixed;
                            width: 100%;
                            max-width: 720px;
                            border-collapse: separate;
                            border-spacing: 0;
                            border: 1px solid #e2e8f0;
                            border-radius: 8px;
                            overflow: hidden;
                            box-shadow: 0 1px 3px rgba(0,0,0,0.06);
                        }
                        .planilla-tabla thead th {
                            background: #1e3a5f;
                            color: #fff;
                            font-weight: 600;
                            padding: 0.6rem 0.4rem;
                            border: none;
                            font-size: 0.85rem;
                        }
                        .planilla-tabla tbody td {
                            padding: 0.45rem 0.4rem;
                            border-color: #e2e8f0;
                            vertical-align: middle;
                        }
                        /* Franjas alternadas: una blanca, una gris clara (aplicado a celdas para que no lo pise Bootstrap) */
                        .planilla-tabla tbody tr:nth-child(odd) td { background-color: #ffffff !important; }
                        .planilla-tabla tbody tr:nth-child(even) td { background-color: #f0f4f8 !important; }
                        .planilla-tabla tbody tr:nth-child(odd):hover td { background-color: #f8fafc !important; }
                        .planilla-tabla tbody tr:nth-child(even):hover td { background-color: #e2e8f0 !important; }
                        .planilla-tabla .col-nro { width: 3.75rem; }
                        .planilla-tabla .col-dni { width: 6.5rem; white-space: nowrap; }
                        /* Evitar corte de DNI en celdas (local y visitante) */
                        .planilla-tabla tbody td:nth-child(5) { white-space: nowrap; }
                        .planilla-tabla .col-mini { width: 3.75rem; text-align: center; }
                        .planilla-tabla .col-nombre { width: auto; }
                        .planilla-tabla th.col-mini,
                        .planilla-tabla td:nth-child(4),
                        .planilla-tabla td:nth-child(5),
                        .planilla-tabla td:nth-child(6),
                        .planilla-tabla td:nth-child(7) { text-align: center; }
                        .planilla-tabla tfoot td {
                            background: #f1f5f9;
                            border-color: #e2e8f0;
                            font-weight: 600;
                        }
                        .planilla-resumen-goles {
                            font-weight: bold;
                            font-size: 1.5rem;
                            text-align: center;
                            color: #1e3a5f;
                            padding: 0.5rem !important;
                        }
                        .planilla-tabla .planilla-input {
                            width: 100%;
                            max-width: 3.25rem;
                            margin: 0 auto;
                            text-align: center;
                            border: 1px solid #cbd5e1;
                            border-radius: 6px;
                            padding: 0.35rem 0.25rem;
                            font-weight: 500;
                        }
                        .planilla-tabla .planilla-input:focus {
                            border-color: #1e3a5f;
                            box-shadow: 0 0 0 2px rgba(30, 58, 95, 0.25);
                        }
                        .fila-roja td { background-color: #fef2f2 !important; }
                        .fila-roja:hover td { background-color: #fee2e2 !important; }
                        .planilla-seccion-local {
                            background: linear-gradient(to bottom, #f0f7ff 0%, #fff 100%);
                            border-bottom: 2px solid #e2e8f0 !important;
                        }
                        .planilla-seccion-visitante {
                            background: linear-gradient(to bottom, #f0fdf4 0%, #fff 100%);
                        }
                        .cambio-par {
                            padding: 0.5rem 0.75rem;
                            background: #fff;
                            border-radius: 8px;
                            border: 1px solid #e2e8f0;
                            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
                        }
                        .planilla-cambio-input { width: 3rem; min-width: 3rem; }
                        .nombre-equipo-planilla { font-weight: bold; font-size: 1.125rem; }
                        .escudo-planilla { width: 28px; height: 28px; object-fit: contain; vertical-align: middle; }
                        .planilla-titulo-logo-wrap { align-self: stretch; display: flex; align-items: center; }
                        .planilla-titulo-logo { height: 100%; max-height: 100%; width: auto; max-width: 70px; object-fit: contain; display: block; }
                        .card.shadow-sm { border: 1px solid #e2e8f0; border-radius: 8px; }
                        /* Datos del partido: títulos más visibles */
                        .card-datos-partido .form-label { font-weight: 600; color: #1e3a5f; font-size: 0.95rem; margin-bottom: 0.35rem; }
                        .card-datos-partido .form-check-label { font-weight: 500; color: #334155; }
                        /* Móvil: scroll horizontal y tamaños mínimos */
                        @media (max-width: 767.98px) {
                            .planilla-tabla-contenedor { overflow-x: auto; -webkit-overflow-scrolling: touch; margin-left: -0.5rem; margin-right: -0.5rem; padding-left: 0.5rem; padding-right: 0.5rem; }
                            .planilla-tabla { min-width: 520px; }
                            .planilla-tabla .col-nombre { min-width: 120px; width: 120px; }
                            .planilla-tabla .col-dni { min-width: 5.5rem; width: 5.5rem; }
                        }
                        /* Imprimir / PDF: ocultar elementos de pantalla y ajustar a una página */
                        @media print {
                            .no-print { display: none !important; }
                            .planilla-titulo-pantalla { display: none !important; }
                            body { padding: 0; margin: 0; background: #fff; }
                            .container { max-width: 100% !important; padding: 0 8px !important; }
                            .card, .alert.mb-3.fw-medium { box-shadow: none !important; border: 1px solid #333 !important; }
                            .planilla-seccion-local, .planilla-seccion-visitante { padding: 4px 8px !important; }
                            /* Segundo equipo en página nueva (imprimir / PDF) */
                            .planilla-seccion-visitante {
                                break-before: page;
                                page-break-before: always;
                            }
                            .planilla-tabla { font-size: 10px !important; }
                            .planilla-tabla th, .planilla-tabla td { padding: 1px 4px !important; line-height: 1.15 !important; }
                            .planilla-tabla .planilla-input { font-size: 10px !important; padding: 0 2px !important; min-height: 18px !important; border-width: 1px !important; line-height: 1.2 !important; }
                            .card-datos-partido .form-control, .card-datos-partido .form-select { font-size: 10px !important; padding: 2px 4px !important; }
                            .card-header { padding: 4px 8px !important; font-size: 1rem !important; }
                            .card-body { padding: 6px 8px !important; }
                            .nombre-equipo-planilla { font-size: 0.95rem !important; }
                            .escudo-planilla { width: 22px !important; height: 22px !important; }
                            .cambio-par { padding: 2px 4px !important; }
                            .planilla-delegados-fila .row { display: flex !important; flex-wrap: nowrap !important; }
                            .planilla-delegados-fila .row > [class*="col-"] { flex: 0 0 50% !important; max-width: 50% !important; }
                            .cambios-fila { flex-wrap: nowrap !important; gap: 4px !important; }
                            .cambios-fila .cambio-par { flex: 1 1 0 !important; min-width: 0 !important; }
                            .cambios-fila .planilla-cambio-input { width: 2rem !important; min-width: 2rem !important; font-size: 9px !important; padding: 0 2px !important; }
                            @page { size: A4; margin: 10mm; }
                            .planilla-tabla-contenedor { overflow: visible !important; }
                            .planilla-tabla { min-width: auto !important; }
                        }
                    </style>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php if ($planilla_qr_mode && $partido_id && $categoria_id && $club_local_id && $club_visitante_id): ?>
    <div id="planilla-qr-overlay" class="planilla-qr-overlay d-none" role="dialog" aria-modal="true" aria-label="Escanear carnet para la planilla">
        <div class="container py-3 pb-5">
            <div id="planilla-qr-resultado-wrap" class="d-none">
                <div class="verificacion-card">
                    <div id="planilla-qr-resultado-contenido"></div>
                    <div id="planilla-qr-acciones-planilla" class="d-none"></div>
                </div>
            </div>
            <div id="planilla-qr-area-escaneo">
                <div class="verificacion-card">
                    <div id="planilla-qr-btn-escanear-container" class="text-center">
                        <button type="button" class="btn-escanear" id="planilla-qr-btn-activar-cam" aria-label="Activar cámara para escanear QR">
                            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" viewBox="0 0 16 16">
                                <path d="M0 .5A.5.5 0 0 1 .5 0h3a.5.5 0 0 1 0 1H1v2.5a.5.5 0 0 1-1 0v-3Zm12 0a.5.5 0 0 1 .5-.5h3a.5.5 0 0 1 .5.5v3a.5.5 0 0 1-1 0V1h-2.5a.5.5 0 0 1-.5-.5ZM.5 12a.5.5 0 0 1 .5.5V15h2.5a.5.5 0 0 1 0 1h-3a.5.5 0 0 1-.5-.5v-3a.5.5 0 0 1 .5-.5Zm15 0a.5.5 0 0 1 .5.5v3a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1 0-1H15v-2.5a.5.5 0 0 1 .5-.5Z"/>
                                <path d="M4 4h1v1H4V4Z"/><path d="M7 2H2v5h5V2ZM3 3h3v3H3V3Zm2 8H4v1h1v-1Z"/>
                                <path d="M7 9H2v5h5V9Zm-4 1h3v3H3v-3Zm8-6h1v1h-1V4Z"/>
                                <path d="M9 2h5v5H9V2Zm1 1v3h3V3h-3ZM8 8v2h1v1H8v1h2v-2h1v2h1v-1h1v-1h-2V9h1V8H8Zm2 2H9V9h1v1Z"/>
                                <path d="M12 9h2V8h-2v1Zm-2 3h1v2h-1v-2Zm3 0v2h1v-1h1v-1h-2Zm0-1h2v-1h-1v-1h-1v2Z"/>
                            </svg>
                            <span>ESCANEAR</span>
                        </button>
                        <p class="text-white-50 mt-3 small">Presioná para activar la cámara</p>
                    </div>
                    <div id="planilla-qr-reader-area" class="d-none">
                        <div class="card shadow">
                            <div class="card-body p-3">
                                <div id="planilla-qr-reader"></div>
                                <div id="planilla-qr-reader-status" class="small text-muted text-center mt-2">Escaneando...</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="text-center mt-4 pt-1">
                <button type="button" class="btn btn-outline-light px-4" id="planilla-qr-btn-terminar"><?php echo htmlspecialchars('Terminar'); ?></button>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php if ($planilla_qr_mode && $partido_id && $categoria_id && $club_local_id && $club_visitante_id): ?>
    <script>
    (function() {
        var btnIniciar = document.getElementById('btn-iniciar-scan-qr');
        if (!btnIniciar) return;
        var overlay = document.getElementById('planilla-qr-overlay');
        var wrapResultado = document.getElementById('planilla-qr-resultado-wrap');
        var wrapAreaEscaneo = document.getElementById('planilla-qr-area-escaneo');
        var resultadoContenido = document.getElementById('planilla-qr-resultado-contenido');
        var accionesPlanilla = document.getElementById('planilla-qr-acciones-planilla');
        var btnActivarCam = document.getElementById('planilla-qr-btn-activar-cam');
        var btnTerminarOverlay = document.getElementById('planilla-qr-btn-terminar');
        var btnEscanearContainer = document.getElementById('planilla-qr-btn-escanear-container');
        var qrReaderArea = document.getElementById('planilla-qr-reader-area');
        var statusEl = document.getElementById('planilla-qr-reader-status');
        var html5Qr = null;
        var escaneando = false;
        var ultimaClave = '';
        var ultimaTs = 0;
        var esperandoConfirmacion = false;
        var sesionQrActiva = false;
        var postUrl = <?php echo json_encode($planilla_self_script); ?>;
        var urlPlanillaLimpia = <?php echo json_encode($planilla_self_script . planilla_juego_url_params($torneo_id, $zona_id, $fecha_id, $partido_id, ['categoria_id' => $categoria_id, 'club_local_id' => $club_local_id, 'club_visitante_id' => $club_visitante_id])); ?>;
        var payloadPartido = {
            torneo_id: <?php echo (int)$torneo_id; ?>,
            categoria_id: <?php echo (int)$categoria_id; ?>,
            club_local_id: <?php echo (int)$club_local_id; ?>,
            club_visitante_id: <?php echo (int)$club_visitante_id; ?>,
            zona_id: <?php echo (int)$zona_id; ?>,
            fecha_id: <?php echo (int)$fecha_id; ?>,
            partido_id: <?php echo (int)$partido_id; ?>
        };

        function esc(s) {
            if (s == null || s === undefined) return '';
            var d = document.createElement('div');
            d.textContent = s;
            return d.innerHTML;
        }

        /** Fecha de nacimiento legible DD-MM-AAAA (entrada típica YYYY-MM-DD desde el servidor). */
        function formatFechaNacimientoDdMmYyyy(raw) {
            if (raw == null || raw === '') return '';
            var t = String(raw).trim();
            if (!t) return '';
            var iso = t.match(/^(\d{4})-(\d{1,2})-(\d{1,2})(?:\s|T|$)/);
            if (iso) {
                var da = parseInt(iso[3], 10);
                var mo = parseInt(iso[2], 10);
                var yy = iso[1];
                return (da < 10 ? '0' : '') + da + '-' + (mo < 10 ? '0' : '') + mo + '-' + yy;
            }
            var slash = t.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})/);
            if (slash) {
                var d = parseInt(slash[1], 10);
                var m = parseInt(slash[2], 10);
                return (d < 10 ? '0' : '') + d + '-' + (m < 10 ? '0' : '') + m + '-' + slash[3];
            }
            return t;
        }

        function stripQrSesionDeUrl() {
            if (!window.history || !window.history.replaceState) return;
            var p = new URLSearchParams(window.location.search);
            if (p.get('qr_sesion') !== '1') return;
            p.delete('qr_sesion');
            var qs = p.toString();
            window.history.replaceState({}, '', window.location.pathname + (qs ? '?' + qs : ''));
        }

        function entrarSesionEscaneo() {
            sesionQrActiva = true;
        }

        function salirSesionEscaneo() {
            sesionQrActiva = false;
        }

        function abrirOverlay() {
            if (!overlay) return;
            overlay.classList.remove('d-none');
            document.body.classList.add('planilla-qr-scan-open');
        }

        function cerrarOverlayCompleto() {
            return detenerCamaraInterno().then(function() {
                if (overlay) overlay.classList.add('d-none');
                document.body.classList.remove('planilla-qr-scan-open');
                limpiarVistaResultado();
                mostrarVistaEscaneoInicial();
            });
        }

        function mostrarVistaEscaneoInicial() {
            if (wrapResultado) wrapResultado.classList.add('d-none');
            if (wrapAreaEscaneo) wrapAreaEscaneo.classList.remove('d-none');
            if (btnEscanearContainer) btnEscanearContainer.classList.remove('d-none');
            if (qrReaderArea) qrReaderArea.classList.add('d-none');
        }

        function mostrarVistaResultado() {
            if (wrapAreaEscaneo) wrapAreaEscaneo.classList.add('d-none');
            if (wrapResultado) wrapResultado.classList.remove('d-none');
        }

        function limpiarVistaResultado() {
            if (resultadoContenido) resultadoContenido.innerHTML = '';
            if (accionesPlanilla) {
                accionesPlanilla.innerHTML = '';
                accionesPlanilla.classList.add('d-none');
            }
        }

        function extraerDniDesdeEscaneo(raw) {
            var t = (raw || '').trim();
            if (!t) return '';
            var lower = t.toLowerCase();
            if (lower.indexOf('verificar_carnet') !== -1 || /[?&]dni=/i.test(t) || /[?&]d=/i.test(t)) {
                var m = t.match(/[?&]dni=([^&]+)/i) || t.match(/[?&]d=([^&]+)/i);
                if (m && m[1]) {
                    try {
                        return decodeURIComponent(m[1].replace(/\+/g, ' ')).trim();
                    } catch (e) {
                        return m[1].trim();
                    }
                }
            }
            return t;
        }

        function setStatus(msg, isError) {
            if (!statusEl) return;
            statusEl.textContent = msg || '';
            statusEl.className = 'small text-center mt-2 ' + (isError ? 'text-danger' : 'text-muted');
        }

        function limpiarConfirmacion() {
            esperandoConfirmacion = false;
            limpiarVistaResultado();
            ultimaClave = '';
            ultimaTs = 0;
        }

        function crearLectorQr() {
            if (typeof Html5QrcodeSupportedFormats !== 'undefined') {
                try {
                    return new Html5Qrcode('planilla-qr-reader', { formatsToSupport: [ Html5QrcodeSupportedFormats.QR_CODE ] });
                } catch (e1) { /* seguir */ }
            }
            return new Html5Qrcode('planilla-qr-reader');
        }

        function qrboxAdaptativo(viewfinderWidth, viewfinderHeight) {
            var w = viewfinderWidth || 300;
            var h = viewfinderHeight || 300;
            var edge = Math.min(w, h);
            var size = Math.floor(edge * 0.62);
            if (size < 160) size = 160;
            if (size > 280) size = 280;
            return { width: size, height: size };
        }

        function detenerCamaraInterno() {
            if (!html5Qr || !escaneando) return Promise.resolve();
            return html5Qr.stop().catch(function() {}).then(function() {
                escaneando = false;
                html5Qr = null;
            });
        }

        function iniciarCamaraEnOverlay(saltarBotonGrande) {
            if (escaneando) return;
            limpiarConfirmacion();
            if (!window.Html5Qrcode) {
                setStatus('No se pudo iniciar el escáner QR en este navegador.', true);
                return;
            }
            if (saltarBotonGrande) {
                if (btnEscanearContainer) btnEscanearContainer.classList.add('d-none');
                if (qrReaderArea) qrReaderArea.classList.remove('d-none');
            } else {
                if (btnEscanearContainer) btnEscanearContainer.classList.add('d-none');
                if (qrReaderArea) qrReaderArea.classList.remove('d-none');
            }
            var elQr = document.getElementById('planilla-qr-reader');
            if (elQr) elQr.innerHTML = '';
            html5Qr = crearLectorQr();
            var scanConfig = { fps: 10, qrbox: qrboxAdaptativo };
            var onFailCam = function() {
                setStatus('Error al acceder a la cámara', true);
                if (btnEscanearContainer) btnEscanearContainer.classList.remove('d-none');
                if (qrReaderArea) qrReaderArea.classList.add('d-none');
                escaneando = false;
                html5Qr = null;
            };
            html5Qr.start({ facingMode: 'environment' }, scanConfig, onScanSuccess, function() {})
                .catch(function() { return html5Qr.start({ facingMode: 'user' }, scanConfig, onScanSuccess, function() {}); })
                .catch(function() { return html5Qr.start({ video: true }, scanConfig, onScanSuccess, function() {}); })
                .then(function() {
                    escaneando = true;
                    setStatus('Centrá el QR en el cuadro verde.', false);
                })
                .catch(onFailCam);
        }

        function fetchScanJugadorVisual(dniParaUrl) {
            var tid = payloadPartido.torneo_id;
            var url = 'scan_jugador.php?dni=' + encodeURIComponent(dniParaUrl) + '&ajax=1';
            if (tid > 0) url += '&torneo_id=' + tid;
            return fetch(url).then(function(r) { return r.json(); });
        }

        function renderHtmlScanJugador(data) {
            var html = '';
            if (data.mensaje && !data.persona) {
                html += '<div class="datos-persona text-center py-4">';
                html += '<div class="text-danger mb-3">';
                html += '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" fill="currentColor" viewBox="0 0 16 16"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/><path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708z"/></svg>';
                html += '</div>';
                html += '<h5 class="text-danger">No encontrado</h5>';
                html += '<p class="text-muted mb-0">' + esc(data.mensaje) + '</p>';
                html += '</div>';
                return html;
            }
            if (data.persona) {
                var nombreCompleto = (data.persona.apellido || '') + ', ' + (data.persona.nombre || '');
                html += '<div class="foto-container">';
                if (data.persona.foto) {
                    html += '<img src="' + esc(data.persona.foto) + '" alt="Foto" class="foto-persona">';
                } else {
                    html += '<div class="foto-placeholder">Sin foto</div>';
                }
                html += '</div>';
                html += '<div class="datos-persona">';
                html += '<div class="nombre-persona">' + esc(nombreCompleto) + '</div>';
                html += '<div class="info-linea">';
                html += '<span><strong>DNI:</strong> ' + esc(data.persona.dni) + '</span>';
                if (data.persona.fecha_nacimiento) {
                    html += '<span><strong>Nac:</strong> ' + esc(formatFechaNacimientoDdMmYyyy(data.persona.fecha_nacimiento)) + '</span>';
                }
                html += '</div></div>';
                if (data.fichajes && data.fichajes.length > 0) {
                    for (var i = 0; i < data.fichajes.length; i++) {
                        var f = data.fichajes[i];
                        var funcion = (f.funcion || '').toUpperCase();
                        html += '<div class="fichaje-card habilitado">';
                        html += '<div class="fichaje-torneo">' + esc(data.torneo_nombre || 'TORNEO ACTUAL') + '</div>';
                        html += '<div class="fichaje-club">' + esc(f.club_nombre || '') + '</div>';
                        html += '<div class="fichaje-funcion">' + esc(funcion) + '</div>';
                        if (funcion === 'JUGADOR' || funcion === 'JUGADORA') {
                            var cat = (f.año_nacimiento != null && f.año_nacimiento !== '') ? ('Categoría ' + parseInt(f.año_nacimiento, 10)) : (f.categoria_nombre || '');
                            if (cat) {
                                var nro = (f.numero_camiseta != null && f.numero_camiseta !== '') ? parseInt(f.numero_camiseta, 10) : '';
                                html += '<div class="fichaje-categoria">' + esc(cat);
                                if (nro) html += ' - Camiseta #' + nro;
                                html += '</div>';
                            }
                        }
                        html += '<span class="habilitado-texto">✓ HABILITADO</span>';
                        html += '</div>';
                    }
                } else {
                    html += '<div class="fichaje-card no-habilitado">';
                    html += '<div class="fichaje-torneo">' + esc(data.torneo_nombre || 'TORNEO ACTUAL') + '</div>';
                    var fi = data.fichaje_inactivo;
                    if (fi) {
                        html += '<div class="fichaje-club">' + esc(fi.club_nombre || '') + '</div>';
                        var func = (fi.funcion || '').toUpperCase();
                        html += '<div class="fichaje-funcion">' + esc(func) + '</div>';
                        if (func === 'JUGADOR' || func === 'JUGADORA') {
                            var cat2 = (fi.año_nacimiento != null && fi.año_nacimiento !== '') ? ('Categoría ' + parseInt(fi.año_nacimiento, 10)) : (fi.categoria_nombre || '');
                            if (cat2) html += '<div class="fichaje-categoria">' + esc(cat2) + '</div>';
                        }
                    }
                    html += '<span class="no-habilitado-texto">NO HABILITADO</span>';
                    html += '</div>';
                }
            }
            return html;
        }

        function montarAccionesPlanilla(resPlanilla, dataScan) {
            if (!accionesPlanilla) return;
            accionesPlanilla.innerHTML = '';
            accionesPlanilla.classList.add('d-none');
            if (!resPlanilla || !resPlanilla.ok) {
                var msg = (resPlanilla && resPlanilla.mensaje) ? resPlanilla.mensaje : 'No habilitado para esta planilla.';
                var msgRedundanteCarnet = 'Jugador no habilitado para este partido (club/categoría).';
                var cajaError = (msg === msgRedundanteCarnet) ? '' :
                    '<div class="datos-persona"><p class="text-danger mb-0 small">' + esc(msg) + '</p></div>';
                accionesPlanilla.innerHTML = cajaError +
                    '<div class="planilla-qr-fila-guardar">' +
                    '<button type="button" class="btn btn-primary" id="planilla-qr-btn-escanear-otro">Escanear otro carnet</button></div>';
                accionesPlanilla.classList.remove('d-none');
                return;
            }
            if (!resPlanilla.jugador) return;
            var j = resPlanilla.jugador;
            accionesPlanilla.innerHTML =
                '<div class="planilla-qr-camiseta-bloque">' +
                '<label for="planilla-qr-inp-camiseta" class="planilla-qr-camiseta-label">Ingrese N° de camiseta</label>' +
                '<input type="number" min="0" max="99" class="form-control planilla-qr-camiseta-input" id="planilla-qr-inp-camiseta" placeholder="Ej. 10">' +
                '</div>' +
                '<div class="planilla-qr-fila-guardar">' +
                '<button type="button" class="btn btn-success btn-lg" id="planilla-qr-btn-guardar">Guardar</button>' +
                '<button type="button" class="btn btn-primary btn-lg" id="planilla-qr-btn-escanear-otro">Escanear otro carnet</button>' +
                '</div>';
            accionesPlanilla.classList.remove('d-none');
            var btnG = document.getElementById('planilla-qr-btn-guardar');
            if (btnG) {
                btnG.addEventListener('click', function() {
                    var inp = document.getElementById('planilla-qr-inp-camiseta');
                    var nro = inp && inp.value !== '' ? String(inp.value).trim() : '';
                    if (nro === '') {
                        alert('Ingresá el número de camiseta.');
                        return;
                    }
                    var data = new URLSearchParams();
                    data.set('scan_confirmar_jugador', '1');
                    Object.keys(payloadPartido).forEach(function(k) { data.set(k, String(payloadPartido[k])); });
                    data.set('fichaje_id', String(j.fichaje_id));
                    data.set('numero_camiseta', nro);
                    btnG.disabled = true;
                    fetch(postUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: data.toString() })
                        .then(function(r) { return r.json(); })
                        .then(function(out) {
                            btnG.disabled = false;
                            if (!out.ok) {
                                alert(out.mensaje || 'No se pudo guardar.');
                                return;
                            }
                            if (out.redirect) window.location.href = out.redirect;
                        })
                        .catch(function() {
                            btnG.disabled = false;
                            alert('Error de red al guardar.');
                        });
                });
            }
        }

        function mostrarPantallaPostEscaneo(resPlanilla, dniUsado) {
            esperandoConfirmacion = true;
            detenerCamaraInterno().then(function() {
                if (btnEscanearContainer) btnEscanearContainer.classList.remove('d-none');
                if (qrReaderArea) qrReaderArea.classList.add('d-none');
                fetchScanJugadorVisual(dniUsado)
                    .then(function(dataScan) {
                        if (resultadoContenido) {
                            resultadoContenido.innerHTML = renderHtmlScanJugador(dataScan);
                            if (resPlanilla && resPlanilla.ok && resPlanilla.jugador) {
                                var sufEq = (resPlanilla.jugador.equipo === 'local') ? 'LOCAL' : 'VISITANTE';
                                resultadoContenido.querySelectorAll('.habilitado-texto').forEach(function(el) {
                                    el.textContent = '✓ HABILITADO — ' + sufEq;
                                });
                            } else if (resPlanilla && !resPlanilla.ok) {
                                var anioCat = resPlanilla.categoria_en_juego_año;
                                var msgCat = 'NO HABILITADO PARA LA CATEGORÍA EN JUEGO';
                                if (anioCat != null && anioCat !== '' && !isNaN(Number(anioCat))) {
                                    msgCat += ' (' + String(parseInt(anioCat, 10)) + ')';
                                }
                                resultadoContenido.querySelectorAll('.habilitado-texto').forEach(function(el) {
                                    el.textContent = msgCat;
                                    el.classList.remove('habilitado-texto');
                                    el.classList.add('planilla-qr-cat-no-habilitado-texto');
                                });
                                resultadoContenido.querySelectorAll('.fichaje-card.habilitado').forEach(function(card) {
                                    card.classList.remove('habilitado');
                                    card.classList.add('planilla-qr-fichaje-cat-no');
                                });
                                resultadoContenido.querySelectorAll('.no-habilitado-texto').forEach(function(el) {
                                    el.textContent = msgCat;
                                });
                            }
                        }
                        montarAccionesPlanilla(resPlanilla, dataScan);
                        mostrarVistaResultado();
                    })
                    .catch(function() {
                        if (resultadoContenido) {
                            resultadoContenido.innerHTML = '<div class="datos-persona text-center text-danger">No se pudo cargar la vista del carnet. Probá de nuevo.</div>';
                        }
                        montarAccionesPlanilla(resPlanilla, null);
                        mostrarVistaResultado();
                    });
            });
        }

        function validarDni(dni) {
            var data = new URLSearchParams();
            data.set('scan_validar_jugador', '1');
            Object.keys(payloadPartido).forEach(function(k) { data.set(k, String(payloadPartido[k])); });
            data.set('dni', dni);
            setStatus('Verificando...', false);
            fetch(postUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: data.toString() })
                .then(function(r) { return r.json(); })
                .then(function(res) {
                    mostrarPantallaPostEscaneo(res, dni);
                })
                .catch(function() {
                    setStatus('Error al consultar. Probá de nuevo.', true);
                });
        }

        function onScanSuccess(decodedText) {
            if (esperandoConfirmacion) return;
            var dni = extraerDniDesdeEscaneo(decodedText);
            if (!dni) return;
            var ahora = Date.now();
            if (dni === ultimaClave && (ahora - ultimaTs) < 2500) return;
            ultimaClave = dni;
            ultimaTs = ahora;
            validarDni(dni);
        }

        btnIniciar.addEventListener('click', function() {
            entrarSesionEscaneo();
            abrirOverlay();
            mostrarVistaEscaneoInicial();
        });

        if (btnActivarCam) {
            btnActivarCam.addEventListener('click', function() {
                iniciarCamaraEnOverlay(false);
            });
        }

        function volverAEscanearCarnet() {
            esperandoConfirmacion = false;
            ultimaClave = '';
            ultimaTs = 0;
            limpiarVistaResultado();
            mostrarVistaEscaneoInicial();
        }
        if (wrapResultado) {
            wrapResultado.addEventListener('click', function(ev) {
                var t = ev.target;
                if (t && t.id === 'planilla-qr-btn-escanear-otro') {
                    ev.preventDefault();
                    volverAEscanearCarnet();
                }
            });
        }

        if (btnTerminarOverlay) {
            btnTerminarOverlay.addEventListener('click', function() {
                salirSesionEscaneo();
                cerrarOverlayCompleto().then(function() {
                    window.location.href = urlPlanillaLimpia;
                });
            });
        }

        var paramsIni = new URLSearchParams(window.location.search);
        if (paramsIni.get('qr_sesion') === '1') {
            entrarSesionEscaneo();
            abrirOverlay();
            stripQrSesionDeUrl();
            function iniciarTrasRecarga() {
                setTimeout(function() {
                    mostrarVistaEscaneoInicial();
                    iniciarCamaraEnOverlay(true);
                }, 350);
            }
            if (document.readyState === 'complete') iniciarTrasRecarga();
            else window.addEventListener('load', iniciarTrasRecarga);
        }
    })();
    </script>
    <?php endif; ?>
    <script>
    function planillaQuitarJugador(fichajeId, torneoId, categoriaId, clubLocalId, clubVisitanteId, zonaId, fechaId, partidoId) {
        if (!confirm('¿Quitar a este jugador de la planilla de este partido?')) return;
        sessionStorage.setItem('planilla_scroll', String(window.scrollY || window.pageYOffset));
        var f = document.createElement('form');
        f.method = 'post';
        f.action = <?php echo json_encode($planilla_self_script); ?>;
        var add = function(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
        add('quitar_jugador', '1');
        add('fichaje_id', fichajeId);
        add('torneo_id', torneoId);
        add('categoria_id', categoriaId);
        add('club_local_id', clubLocalId);
        add('club_visitante_id', clubVisitanteId);
        add('zona_id', zonaId);
        add('fecha_id', fechaId);
        add('partido_id', partidoId);
        document.body.appendChild(f);
        f.submit();
    }
    function planillaAgregarJugador(fichajeId, torneoId, categoriaId, clubLocalId, clubVisitanteId, zonaId, fechaId, partidoId) {
        sessionStorage.setItem('planilla_scroll', String(window.scrollY || window.pageYOffset));
        var f = document.createElement('form');
        f.method = 'post';
        f.action = <?php echo json_encode($planilla_self_script); ?>;
        var add = function(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
        add('agregar_jugador', '1');
        add('fichaje_id', fichajeId);
        add('torneo_id', torneoId);
        add('categoria_id', categoriaId);
        add('club_local_id', clubLocalId);
        add('club_visitante_id', clubVisitanteId);
        add('zona_id', zonaId);
        add('fecha_id', fechaId);
        add('partido_id', partidoId);
        document.body.appendChild(f);
        f.submit();
    }
    (function() {
        var form = document.getElementById('form-seleccion-planilla');
        if (!form) return;
        var torneoSel = document.getElementById('torneo_id_planilla');
        if (torneoSel) {
            torneoSel.addEventListener('change', function() {
                window.location = <?php echo json_encode($planilla_self_script); ?> + '?torneo_id=' + encodeURIComponent(this.value);
            });
        }
        var zonaSel = document.getElementById('zona_id');
        var fechaSel = document.getElementById('fecha_id');
        if (zonaSel) {
            zonaSel.addEventListener('change', function() {
                form.submit();
            });
        }
        if (fechaSel) {
            fechaSel.addEventListener('change', function() {
                form.submit();
            });
        }
    })();
    </script>
    <script>
    (function() {
        var params = new URLSearchParams(window.location.search);
        if (params.get('scroll_restore') !== '1') return;
        var y = sessionStorage.getItem('planilla_scroll');
        if (y !== null && y !== '') {
            sessionStorage.removeItem('planilla_scroll');
            var top = parseInt(y, 10);
            if (!isNaN(top)) {
                window.addEventListener('load', function() {
                    window.scrollTo(0, top);
                });
                if (document.readyState === 'complete') window.scrollTo(0, top);
            }
        }
        params.delete('scroll_restore');
        var qs = params.toString();
        if (window.history && window.history.replaceState) {
            window.history.replaceState({}, '', window.location.pathname + (qs ? '?' + qs : ''));
        }
    })();
    </script>
</body>
</html>
