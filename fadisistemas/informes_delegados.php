<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';

if (!function_exists('fadi_informes_es_torneo_copa')) {
    /**
     * Copa: torneos cuya liga no es 18/20 equipos por división.
     */
    function fadi_informes_es_torneo_copa(?array $row_torneo): bool
    {
        if (!$row_torneo || !isset($row_torneo['equipos_por_division'])) {
            return false;
        }

        return !in_array((int) $row_torneo['equipos_por_division'], [18, 20], true);
    }
}

if (!function_exists('fadi_informe_delegado_plazo_cerrado')) {
    /**
     * True si pasaron más de 48 horas desde las 00:00 del día de juego (referencia en servidor).
     *
     * @param string|null $fecha_ymd Y-m-d (fecha_partido o fecha_juego del informe)
     */
    function fadi_informe_delegado_plazo_cerrado(?string $fecha_ymd): bool
    {
        if ($fecha_ymd === null || $fecha_ymd === '') {
            return false;
        }
        $fecha_ymd = substr(trim($fecha_ymd), 0, 10);
        $ts = strtotime($fecha_ymd . ' 00:00:00');
        if ($ts === false) {
            return false;
        }

        return (time() - $ts) > 48 * 3600;
    }
}

/**
 * Fecha de referencia para el plazo de 48 h: fixture primero, si no la guardada en el informe.
 *
 * @return string|null Y-m-d
 */
function fadi_informe_fecha_referencia_plazo(?string $fecha_partido_ff, ?string $fecha_juego_informe): ?string
{
    if ($fecha_partido_ff !== null && $fecha_partido_ff !== '') {
        return substr($fecha_partido_ff, 0, 10);
    }
    if ($fecha_juego_informe !== null && $fecha_juego_informe !== '') {
        return substr($fecha_juego_informe, 0, 10);
    }

    return null;
}

/**
 * Genera un texto sugerido de resumen usando planilla de juego:
 * - solo si la planilla tiene marca "va informe" (tiene_informe=1)
 * - toma jugadores con roja
 * - incluye categoría + apellido/nombre + DNI
 */
function fadi_informe_resumen_desde_planilla($db, int $torneo_id, int $zona_id, int $fecha_fixture_id, int $equipo_local_id, int $equipo_visitante_id, int $club_id_informante): string
{
    static $planilla_ok = null;
    if ($planilla_ok === null) {
        $planilla_ok = false;
        $r1 = @$db->query("SHOW TABLES LIKE 'planilla_partido'");
        $r2 = @$db->query("SHOW TABLES LIKE 'planilla_linea'");
        if ($r1 && $r1->num_rows > 0 && $r2 && $r2->num_rows > 0) {
            $planilla_ok = true;
        }
    }
    if (!$planilla_ok) {
        return '';
    }

    static $pp_cols = null;
    if ($pp_cols === null) {
        $pp_cols = [];
        $rc = @$db->query("SHOW COLUMNS FROM planilla_partido");
        if ($rc) {
            while ($c = $rc->fetch_assoc()) {
                $pp_cols[(string)($c['Field'] ?? '')] = true;
            }
        }
    }

    $from_extra = '';
    $where_extra = '';
    if (!empty($pp_cols['partido_id'])) {
        // Esquema recomendado: planilla_partido referencia al partido.
        $from_extra = " INNER JOIN partidos pj ON pj.id = pp.partido_id";
        $where_extra = " AND pj.torneo_id = " . (int)$torneo_id . "
                         AND pj.fecha_fixture_id = " . (int)$fecha_fixture_id . "
                         AND pj.equipo_local_id = " . (int)$equipo_local_id . "
                         AND pj.equipo_visitante_id = " . (int)$equipo_visitante_id;
    } elseif (!empty($pp_cols['fecha_fixture_id']) && !empty($pp_cols['equipo_local_id']) && !empty($pp_cols['equipo_visitante_id'])) {
        // Esquema legacy con datos del partido en planilla_partido.
        $where_extra = " AND pp.fecha_fixture_id = " . (int)$fecha_fixture_id . "
                         AND pp.equipo_local_id = " . (int)$equipo_local_id . "
                         AND pp.equipo_visitante_id = " . (int)$equipo_visitante_id;
    } elseif (!empty($pp_cols['club_local_id']) && !empty($pp_cols['club_visitante_id'])) {
        // Fallback: cruzar por clubes del partido.
        $club_local_id = 0;
        $club_visitante_id = 0;
        $rl = @$db->query("SELECT club_id FROM equipos_torneo WHERE id = " . (int)$equipo_local_id . " LIMIT 1");
        if ($rl && $rl->num_rows > 0) {
            $club_local_id = (int)($rl->fetch_assoc()['club_id'] ?? 0);
        }
        $rv = @$db->query("SELECT club_id FROM equipos_torneo WHERE id = " . (int)$equipo_visitante_id . " LIMIT 1");
        if ($rv && $rv->num_rows > 0) {
            $club_visitante_id = (int)($rv->fetch_assoc()['club_id'] ?? 0);
        }
        if ($club_local_id > 0 && $club_visitante_id > 0) {
            $where_extra = " AND pp.club_local_id = " . $club_local_id . "
                             AND pp.club_visitante_id = " . $club_visitante_id;
        }
    }

    $club_local_id_ord = 0;
    $club_visitante_id_ord = 0;
    $rl_ord = @$db->query("SELECT club_id FROM equipos_torneo WHERE id = " . (int)$equipo_local_id . " LIMIT 1");
    if ($rl_ord && $rl_ord->num_rows > 0) {
        $club_local_id_ord = (int)($rl_ord->fetch_assoc()['club_id'] ?? 0);
    }
    $rv_ord = @$db->query("SELECT club_id FROM equipos_torneo WHERE id = " . (int)$equipo_visitante_id . " LIMIT 1");
    if ($rv_ord && $rv_ord->num_rows > 0) {
        $club_visitante_id_ord = (int)($rv_ord->fetch_assoc()['club_id'] ?? 0);
    }

    $sql = "SELECT ft.categoria_id,
                   cat.`año_nacimiento` AS categoria_anio,
                   p.apellido, p.nombre, p.dni,
                   c.nombre AS club_nombre
            FROM planilla_partido pp
            $from_extra
            INNER JOIN planilla_linea pl ON pl.planilla_partido_id = pp.id AND pl.roja = 1
            INNER JOIN fichajes_torneo ft ON ft.id = pl.fichaje_id
            INNER JOIN personas p ON p.id = ft.persona_id
            LEFT JOIN clubes c ON c.id = ft.club_id
            LEFT JOIN categorias cat ON cat.id = ft.categoria_id
            WHERE pp.torneo_id = " . (int)$torneo_id . "
              AND pp.tiene_informe = 1
              $where_extra
            ORDER BY
                cat.`año_nacimiento` ASC,
                CASE
                    WHEN ft.club_id = " . (int)$club_local_id_ord . " THEN 0
                    WHEN ft.club_id = " . (int)$club_visitante_id_ord . " THEN 1
                    ELSE 2
                END ASC,
                p.apellido ASC,
                p.nombre ASC";
    $r = @$db->query($sql);
    if (!$r) {
        return '';
    }

    $por_categoria = [];
    while ($row = $r->fetch_assoc()) {
        $anio = trim((string)($row['categoria_anio'] ?? ''));
        $cat_label = $anio !== '' ? ('Categoría ' . $anio) : 'Categoría sin definir';
        $nombre = trim((string)($row['apellido'] ?? '') . ' ' . (string)($row['nombre'] ?? ''));
        $dni = trim((string)($row['dni'] ?? ''));
        $club = trim((string)($row['club_nombre'] ?? ''));
        $jug_nombre = $nombre !== '' ? $nombre : 'Sin nombre';
        if ($dni !== '') {
            $jug_nombre .= ' (DNI ' . $dni . ')';
        }
        $jug = 'Club: ' . ($club !== '' ? $club : 'Sin club') . ', Jugador expulsado: ' . $jug_nombre;
        if (!isset($por_categoria[$cat_label])) {
            $por_categoria[$cat_label] = [];
        }
        $por_categoria[$cat_label][] = $jug;
    }
    if (empty($por_categoria)) {
        return '';
    }

    $lineas = [];
    $lineas[] = 'VA INFORME (autocompletado desde planilla):';
    foreach ($por_categoria as $cat_label => $jugadores) {
        $lineas[] = $cat_label . ':';
        foreach ($jugadores as $jug) {
            $lineas[] = '- ' . $jug;
        }
    }
    return implode("\n", $lineas);
}

// Admin o delegado/representante (todos pueden cargar informes de su club)
requireAuth();
if (!esAdmin() && !esDelegado() && !tienePermiso('informes_delegados')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$es_admin = esAdmin();

$torneos = [];
$club_id = null;
$persona_id = null;
$torneo_sesion_delegado = null;

$order_torneos = '`año` DESC, id DESC';
$chk_principal = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($chk_principal && $chk_principal->num_rows > 0) {
    $order_torneos = 'principal DESC, ' . $order_torneos;
}

if ($es_admin) {
    $rtl = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_torneos");
    if ($rtl) {
        while ($row = $rtl->fetch_assoc()) {
            $torneos[] = $row;
        }
    }
} else {
    $club_id = getDelegadoClubId();
    $persona_id = getDelegadoPersonaId();
    $torneo_sesion_delegado = getDelegadoTorneoId();
    if (!$club_id || !$torneo_sesion_delegado) {
        die('Acceso delegado inválido.');
    }
    $cid = (int)$club_id;
    $rtl = $db->query("
        SELECT t.*
        FROM torneos t
        WHERE t.activo = 1
          AND (
              EXISTS (
                  SELECT 1 FROM equipos_torneo e
                  WHERE e.torneo_id = t.id AND e.club_id = $cid
              )
              OR EXISTS (
                  SELECT 1 FROM partidos p
                  INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                  INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                  WHERE p.torneo_id = t.id
                    AND (el.club_id = $cid OR ev.club_id = $cid)
              )
          )
        ORDER BY $order_torneos
    ");
    if ($rtl) {
        while ($row = $rtl->fetch_assoc()) {
            $torneos[] = $row;
        }
    }
}

$torneo_id = 0;
$torneo = null;
$es_copa_inf = false;

if ($es_admin) {
    if (empty($torneos)) {
        die('No hay torneo activo.');
    }
    $torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
    if ($torneo_id > 0) {
        $torneo_ok = false;
        foreach ($torneos as $t) {
            if ((int)$t['id'] === $torneo_id) {
                $torneo_ok = true;
                break;
            }
        }
        if (!$torneo_ok) {
            $torneo_id = 0;
        }
    }
    if (!$torneo_id) {
        $tp = getTorneoPrincipal();
        if ($tp && (int)($tp['activo'] ?? 0) === 1) {
            $pid = (int)$tp['id'];
            foreach ($torneos as $t) {
                if ((int)$t['id'] === $pid) {
                    $torneo_id = $pid;
                    break;
                }
            }
        }
        if (!$torneo_id) {
            $torneo_id = (int)$torneos[0]['id'];
        }
    }
    $rt = $db->query("SELECT * FROM torneos WHERE id = " . (int)$torneo_id . " LIMIT 1");
    if ($rt && $rt->num_rows > 0) {
        $torneo = $rt->fetch_assoc();
    }
    $zonas = [];
    $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = " . (int)$torneo_id . " ORDER BY nombre");
    if ($rz) {
        while ($row = $rz->fetch_assoc()) {
            $zonas[] = $row;
        }
    }
    $zona_id = isset($_GET['zona_id']) ? (int)$_GET['zona_id'] : 0;
    $zona_ids_ok = array_column($zonas, 'id');
    if ($zona_id && !in_array($zona_id, $zona_ids_ok, true)) {
        $zona_id = 0;
    }
    if (!$zona_id && !empty($zonas)) {
        $zona_id = (int)$zonas[0]['id'];
    }
    $fechas = [];
    if ($zona_id) {
        $rf = $db->query("SELECT id, numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = " . (int)$torneo_id . " AND zona_id = " . (int)$zona_id . " ORDER BY numero_fecha DESC");
        if ($rf) {
            while ($row = $rf->fetch_assoc()) {
                $fechas[] = $row;
            }
        }
    }
} else {
    $zonas = [];
    $zona_id = 0;
    $fechas = [];
    if (empty($torneos)) {
        $torneo_id = 0;
        $torneo = null;
    } else {
        $torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
        if ($torneo_id > 0) {
            $torneo_ok_del = false;
            foreach ($torneos as $t) {
                if ((int)$t['id'] === $torneo_id) {
                    $torneo_ok_del = true;
                    break;
                }
            }
            if (!$torneo_ok_del) {
                $torneo_id = 0;
            }
        }
        if (!$torneo_id) {
            $sess = (int)$torneo_sesion_delegado;
            foreach ($torneos as $t) {
                if ((int)$t['id'] === $sess) {
                    $torneo_id = $sess;
                    break;
                }
            }
        }
        if (!$torneo_id) {
            $tp = getTorneoPrincipal();
            if ($tp && (int)($tp['activo'] ?? 0) === 1) {
                $pid = (int)$tp['id'];
                foreach ($torneos as $t) {
                    if ((int)$t['id'] === $pid) {
                        $torneo_id = $pid;
                        break;
                    }
                }
            }
        }
        if (!$torneo_id) {
            $torneo_id = (int)$torneos[0]['id'];
        }
        $rt = $db->query("SELECT * FROM torneos WHERE id = " . (int)$torneo_id . " LIMIT 1");
        if ($rt && $rt->num_rows > 0) {
            $torneo = $rt->fetch_assoc();
        }
        $es_copa_inf = fadi_informes_es_torneo_copa($torneo);
        if ($es_copa_inf) {
            $rz = $db->query("
                SELECT DISTINCT z.id, z.nombre
                FROM partidos p
                INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                INNER JOIN zonas_torneo z ON z.id = p.zona_id AND z.torneo_id = p.torneo_id
                WHERE p.torneo_id = " . (int)$torneo_id . "
                  AND (el.club_id = " . (int)$club_id . " OR ev.club_id = " . (int)$club_id . ")
                ORDER BY z.nombre
            ");
        } else {
            $rz = $db->query("SELECT DISTINCT z.id, z.nombre FROM equipos_torneo e INNER JOIN zonas_torneo z ON e.zona_id = z.id WHERE e.torneo_id = " . (int)$torneo_id . " AND e.club_id = " . (int)$club_id . " ORDER BY z.nombre");
        }
        if ($rz) {
            while ($row = $rz->fetch_assoc()) {
                $zonas[] = $row;
            }
        }
        $zona_id = isset($_GET['zona_id']) ? (int)$_GET['zona_id'] : 0;
        $zona_ids_ok = array_column($zonas, 'id');
        if ($zona_id && !in_array($zona_id, $zona_ids_ok, true)) {
            $zona_id = 0;
        }
        if (!$zona_id && !empty($zonas)) {
            $zona_id = (int)$zonas[0]['id'];
        }
        if ($zona_id) {
            $cid = (int)$club_id;
            $tid = (int)$torneo_id;
            $zid = (int)$zona_id;
            if ($es_copa_inf) {
                $rf = $db->query("
                    SELECT DISTINCT ff.id, ff.numero_fecha, ff.fecha_partido
                    FROM partidos p
                    INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND ff.torneo_id = p.torneo_id
                    INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                    INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                    WHERE p.torneo_id = $tid
                      AND p.zona_id = $zid
                      AND (el.club_id = $cid OR ev.club_id = $cid)
                      AND (ff.fecha_partido IS NULL OR ff.fecha_partido <= CURDATE())
                    ORDER BY ff.numero_fecha DESC
                ");
            } else {
                $rf = $db->query("SELECT DISTINCT ff.id, ff.numero_fecha, ff.fecha_partido FROM fechas_fixture ff INNER JOIN partidos p ON p.fecha_fixture_id = ff.id AND p.zona_id = ff.zona_id INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id WHERE ff.torneo_id = $tid AND ff.zona_id = $zid AND (el.club_id = $cid OR ev.club_id = $cid) AND (ff.fecha_partido IS NOT NULL AND ff.fecha_partido <= CURDATE()) ORDER BY ff.numero_fecha DESC");
            }
            if ($rf) {
                while ($row = $rf->fetch_assoc()) {
                    $fechas[] = $row;
                }
            }
        }
    }
}

$numero_fecha = isset($_GET['numero_fecha']) ? (int)$_GET['numero_fecha'] : 0;
if ($numero_fecha && !empty($fechas)) {
    $nums_fecha = array_map('intval', array_column($fechas, 'numero_fecha'));
    if (!in_array($numero_fecha, $nums_fecha, true)) {
        $numero_fecha = 0;
    }
}
if (!$numero_fecha && !empty($fechas)) {
    $hoy = date('Y-m-d');
    $fecha_en_juego = null;
    $ultima_jugada = null;
    foreach ($fechas as $f) {
        $fp = isset($f['fecha_partido']) ? substr((string)$f['fecha_partido'], 0, 10) : '';
        if ($fp === $hoy) {
            $fecha_en_juego = (int)$f['numero_fecha'];
            break;
        }
        if ($ultima_jugada === null && $fp !== '' && $fp <= $hoy) {
            $ultima_jugada = (int)$f['numero_fecha'];
        }
    }
    if ($fecha_en_juego !== null) {
        $numero_fecha = $fecha_en_juego;
    } elseif ($ultima_jugada !== null) {
        $numero_fecha = $ultima_jugada;
    } else {
        // Fallback (por ejemplo, copas con fechas sin día definido)
        $numero_fecha = (int)$fechas[0]['numero_fecha'];
    }
}

// Manejo de mensajes
$mensaje = isset($_GET['msg']) ? $_GET['msg'] : '';
$tipo_mensaje = isset($_GET['tipo']) ? $_GET['tipo'] : 'info';

// Guardar informe
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_informe'])) {
    $torneo_id_post = (int)($_POST['torneo_id'] ?? 0);
    $valid_torneo_post = false;
    foreach ($torneos as $t) {
        if ((int)$t['id'] === $torneo_id_post) {
            $valid_torneo_post = true;
            $torneo_id = $torneo_id_post;
            break;
        }
    }
    if (!$valid_torneo_post) {
        header('Location: informes_delegados.php?' . http_build_query([
            'msg' => 'Torneo no válido.',
            'tipo' => 'danger',
        ]));
        exit;
    }

    $zona_id_post        = (int)($_POST['zona_id'] ?? 0);
    $numero_fecha_post   = (int)($_POST['numero_fecha'] ?? 0);
    $fecha_fixture_id    = (int)($_POST['fecha_fixture_id'] ?? 0);
    $equipo_local_id     = (int)($_POST['equipo_local_id'] ?? 0);
    $equipo_visitante_id = (int)($_POST['equipo_visitante_id'] ?? 0);
    $club_id_post = $es_admin ? (int)($_POST['club_id'] ?? 0) : (int)$club_id;

    $informe_resumen         = trim($_POST['informe_resumen'] ?? '');
    $expulsados_jugadores    = trim($_POST['expulsados_jugadores'] ?? '');
    $expulsados_publico      = trim($_POST['expulsados_publico'] ?? '');
    $expulsados_delegados    = trim($_POST['expulsados_delegados'] ?? '');
    $expulsados_representantes = trim($_POST['expulsados_representantes'] ?? '');

    // Admin: club que informa viene por POST; verificar que el partido exista y el club sea local o visitante
    $ok_partido = false;
    if ($torneo_id && $zona_id_post && $fecha_fixture_id && $equipo_local_id && $equipo_visitante_id && $club_id_post) {
        $check = $db->query("
            SELECT 1
            FROM partidos p
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            WHERE p.torneo_id = " . (int)$torneo_id . "
              AND p.zona_id = " . $zona_id_post . "
              AND p.fecha_fixture_id = " . $fecha_fixture_id . "
              AND p.equipo_local_id = " . $equipo_local_id . "
              AND p.equipo_visitante_id = " . $equipo_visitante_id . "
              AND (el.club_id = " . $club_id_post . " OR ev.club_id = " . $club_id_post . ")
            LIMIT 1
        ");
        $ok_partido = ($check && $check->num_rows > 0);
    }

    if (!$ok_partido) {
        $mensaje = 'No tienes permiso para informar esta jornada.';
        $tipo_mensaje = 'danger';
    } else {
        // Obtener fecha de juego (puede ser null; MySQL DATE no acepta cadena vacía)
        $fecha_juego = null;
        $rfj = $db->query("SELECT fecha_partido FROM fechas_fixture WHERE id = " . $fecha_fixture_id . " LIMIT 1");
        if ($rfj && $rfj->num_rows > 0) {
            $row_fj = $rfj->fetch_assoc();
            $fecha_juego = $row_fj['fecha_partido'] ?? null;
        }
        $tiene_fecha = ($fecha_juego !== null && $fecha_juego !== '');
        $fecha_juego_sql = $tiene_fecha ? $fecha_juego : null;

        $r_tor_post = $db->query("SELECT * FROM torneos WHERE id = " . (int)$torneo_id . " LIMIT 1");
        $es_copa_post = ($r_tor_post && $r_tor_post->num_rows > 0)
            ? fadi_informes_es_torneo_copa($r_tor_post->fetch_assoc())
            : false;

        // Delegado liga: solo fechas con día definido ya jugadas o hoy. Copa: permite fecha NULL; si hay día, no futura.
        if (!$es_admin) {
            if ($es_copa_post) {
                if ($tiene_fecha && $fecha_juego > date('Y-m-d')) {
                    $mensaje = 'Solo podés cargar informes de fechas ya jugadas o del día de hoy.';
                    $tipo_mensaje = 'danger';
                    $ok_partido = false;
                }
            } elseif (!$tiene_fecha || $fecha_juego > date('Y-m-d')) {
                $mensaje = 'Solo podés cargar informes de fechas ya jugadas o del día de hoy.';
                $tipo_mensaje = 'danger';
                $ok_partido = false;
            }
        }
        if ($ok_partido) {
        // Insertar o actualizar
        $sql_exist = "SELECT id, fecha_juego FROM informes_jornadas
                      WHERE torneo_id = ? AND zona_id = ? AND fecha_fixture_id = ?
                        AND equipo_local_id = ? AND equipo_visitante_id = ?
                        AND club_id_informante = ?
                      LIMIT 1";
        $stmt_exist = $db->prepare($sql_exist);
        $stmt_exist->bind_param(
            "iiiiii",
            $torneo_id,
            $zona_id_post,
            $fecha_fixture_id,
            $equipo_local_id,
            $equipo_visitante_id,
            $club_id_post
        );
        $stmt_exist->execute();
        $res_exist = $stmt_exist->get_result();

        $ok = false;
        $stmt_err = null; // para mostrar error del statement que falló
        $persona_id_bind = ($persona_id > 0) ? $persona_id : null;
        $usar_persona = $persona_id_bind !== null;

        $fila_informe_existente = null;
        if ($res_exist && $res_exist->num_rows > 0) {
            $fila_informe_existente = $res_exist->fetch_assoc();
        }

        if (!$es_admin && $fila_informe_existente) {
            $fj_guardada = isset($fila_informe_existente['fecha_juego']) ? (string) $fila_informe_existente['fecha_juego'] : '';
            $ref_plazo = fadi_informe_fecha_referencia_plazo(
                $tiene_fecha ? (string) $fecha_juego : null,
                $fj_guardada !== '' ? $fj_guardada : null
            );
            if ($ref_plazo !== null && fadi_informe_delegado_plazo_cerrado($ref_plazo)) {
                $params_plazo = [
                    'zona_id' => $zona_id_post,
                    'numero_fecha' => $numero_fecha_post,
                    'msg' => urlencode('Pasaron más de 48 horas desde la fecha de juego. El informe ya no se puede modificar; contactá a administración si necesitás un cambio.'),
                    'tipo' => 'danger',
                    'torneo_id' => (int) $torneo_id,
                ];
                header('Location: informes_delegados.php?' . http_build_query($params_plazo));
                exit;
            }
        }

        if ($fila_informe_existente) {
            $id_inf = (int) $fila_informe_existente['id'];
            if ($tiene_fecha) {
                if ($usar_persona) {
                    $stmt_upd = $db->prepare("
                        UPDATE informes_jornadas
                        SET numero_fecha = ?, fecha_juego = ?, informe_resumen = ?, expulsados_jugadores = ?,
                            expulsados_publico = ?, expulsados_delegados = ?, expulsados_representantes = ?,
                            delegado_persona_id = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt_upd->bind_param(
                        "issssssii",
                        $numero_fecha_post,
                        $fecha_juego_sql,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes,
                        $persona_id_bind,
                        $id_inf
                    );
                } else {
                    $stmt_upd = $db->prepare("
                        UPDATE informes_jornadas
                        SET numero_fecha = ?, fecha_juego = ?, informe_resumen = ?, expulsados_jugadores = ?,
                            expulsados_publico = ?, expulsados_delegados = ?, expulsados_representantes = ?,
                            delegado_persona_id = NULL, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt_upd->bind_param(
                        "issssssi",
                        $numero_fecha_post,
                        $fecha_juego_sql,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes,
                        $id_inf
                    );
                }
            } else {
                if ($usar_persona) {
                    $stmt_upd = $db->prepare("
                        UPDATE informes_jornadas
                        SET numero_fecha = ?, fecha_juego = NULL, informe_resumen = ?, expulsados_jugadores = ?,
                            expulsados_publico = ?, expulsados_delegados = ?, expulsados_representantes = ?,
                            delegado_persona_id = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt_upd->bind_param(
                        "isssssii",
                        $numero_fecha_post,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes,
                        $persona_id_bind,
                        $id_inf
                    );
                } else {
                    $stmt_upd = $db->prepare("
                        UPDATE informes_jornadas
                        SET numero_fecha = ?, fecha_juego = NULL, informe_resumen = ?, expulsados_jugadores = ?,
                            expulsados_publico = ?, expulsados_delegados = ?, expulsados_representantes = ?,
                            delegado_persona_id = NULL, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $stmt_upd->bind_param(
                        "issssssi",
                        $numero_fecha_post,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes,
                        $id_inf
                    );
                }
            }
            $ok = $stmt_upd->execute();
            if (!$ok) $stmt_err = $stmt_upd;
        } else {
            if ($tiene_fecha && $usar_persona) {
                $stmt_ins = $db->prepare("
                    INSERT INTO informes_jornadas
                    (torneo_id, zona_id, fecha_fixture_id, numero_fecha, equipo_local_id, equipo_visitante_id,
                     club_id_informante, delegado_persona_id, fecha_juego, informe_resumen,
                     expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $tipos_ins1 = str_repeat('i', 8) . str_repeat('s', 6);
                $stmt_ins->bind_param(
                    $tipos_ins1,
                    $torneo_id,
                    $zona_id_post,
                    $fecha_fixture_id,
                    $numero_fecha_post,
                    $equipo_local_id,
                    $equipo_visitante_id,
                    $club_id_post,
                    $persona_id_bind,
                    $fecha_juego_sql,
                    $informe_resumen,
                    $expulsados_jugadores,
                    $expulsados_publico,
                    $expulsados_delegados,
                    $expulsados_representantes
                );
            } elseif ($tiene_fecha && !$usar_persona) {
                $stmt_ins = $db->prepare("
                    INSERT INTO informes_jornadas
                    (torneo_id, zona_id, fecha_fixture_id, numero_fecha, equipo_local_id, equipo_visitante_id,
                     club_id_informante, delegado_persona_id, fecha_juego, informe_resumen,
                     expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)
                ");
                $tipos_ins2 = str_repeat('i', 7) . str_repeat('s', 6);
                $stmt_ins->bind_param(
                    $tipos_ins2,
                    $torneo_id,
                    $zona_id_post,
                    $fecha_fixture_id,
                    $numero_fecha_post,
                    $equipo_local_id,
                    $equipo_visitante_id,
                    $club_id_post,
                    $fecha_juego_sql,
                    $informe_resumen,
                    $expulsados_jugadores,
                    $expulsados_publico,
                    $expulsados_delegados,
                    $expulsados_representantes
                );
            } elseif (!$tiene_fecha && $usar_persona) {
                $stmt_ins = $db->prepare("
                    INSERT INTO informes_jornadas
                    (torneo_id, zona_id, fecha_fixture_id, numero_fecha, equipo_local_id, equipo_visitante_id,
                     club_id_informante, delegado_persona_id, fecha_juego, informe_resumen,
                     expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)
                ");
                $tipos_ins3 = str_repeat('i', 8) . str_repeat('s', 5);
                $stmt_ins->bind_param(
                    $tipos_ins3,
                    $torneo_id,
                    $zona_id_post,
                    $fecha_fixture_id,
                    $numero_fecha_post,
                    $equipo_local_id,
                    $equipo_visitante_id,
                    $club_id_post,
                    $persona_id_bind,
                    $informe_resumen,
                    $expulsados_jugadores,
                    $expulsados_publico,
                    $expulsados_delegados,
                    $expulsados_representantes
                );
            } else {
                $stmt_ins = $db->prepare("
                    INSERT INTO informes_jornadas
                    (torneo_id, zona_id, fecha_fixture_id, numero_fecha, equipo_local_id, equipo_visitante_id,
                     club_id_informante, delegado_persona_id, fecha_juego, informe_resumen,
                     expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, ?)
                ");
                $tipos_ins4 = str_repeat('i', 7) . str_repeat('s', 5);
                $stmt_ins->bind_param(
                    $tipos_ins4,
                    $torneo_id,
                    $zona_id_post,
                    $fecha_fixture_id,
                    $numero_fecha_post,
                    $equipo_local_id,
                    $equipo_visitante_id,
                    $club_id_post,
                    $informe_resumen,
                    $expulsados_jugadores,
                    $expulsados_publico,
                    $expulsados_delegados,
                    $expulsados_representantes
                );
            }
            $ok = $stmt_ins->execute();
            if (!$ok) $stmt_err = $stmt_ins;
        }

        if ($ok) {
            $mensaje = 'Informe guardado correctamente.';
            $tipo_mensaje = 'success';
        } else {
            $err = '';
            if ($stmt_err && isset($stmt_err->error)) {
                $err = $stmt_err->error;
            }
            if ($err === '' && $db->getConnection()) {
                $err = $db->getConnection()->error ?? '';
            }
            $mensaje = 'Error al guardar el informe.' . ($err ? ' ' . $err : '');
            $tipo_mensaje = 'danger';
        }
    }

        // Redirigir para evitar reenvío del formulario (solo si se procesó el guardado)
        $params = [
            'zona_id' => $zona_id_post,
            'numero_fecha' => $numero_fecha_post,
            'msg' => urlencode($mensaje),
            'tipo' => $tipo_mensaje
        ];
        $params['torneo_id'] = (int)$torneo_id;
        header('Location: informes_delegados.php?' . http_build_query($params));
        exit;
        }
}

// Listado de partidos: admin ve todos con 2 informes por partido (local + visitante); delegado solo partidos de su club con 1 informe
// partidos tiene una fila por categoría; agrupamos por (fecha_fixture_id, equipo_local_id, equipo_visitante_id) para mostrar un partido por enfrentamiento
$enfrentamientos = [];
if ($zona_id && $numero_fecha && $torneo_id) {
    $row_torneo_enf = null;
    $rtr = $db->query("SELECT * FROM torneos WHERE id = " . (int)$torneo_id . " LIMIT 1");
    if ($rtr && $rtr->num_rows > 0) {
        $row_torneo_enf = $rtr->fetch_assoc();
    }
    $es_copa_enf = fadi_informes_es_torneo_copa($row_torneo_enf);
    $join_ff_fixture = $es_copa_enf
        ? 'INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND ff.torneo_id = p.torneo_id'
        : 'INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND p.zona_id = ff.zona_id';

    if ($es_admin) {
        $sql_partidos = "SELECT p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id,
            MAX(el.club_id) AS local_club_id, MAX(ev.club_id) AS visitante_club_id,
            MAX(cl.nombre) AS local_nombre, MAX(cv.nombre) AS visitante_nombre,
            MAX(ff.fecha_partido) AS fecha_partido
            FROM partidos p
            $join_ff_fixture
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN clubes cl ON el.club_id = cl.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            INNER JOIN clubes cv ON ev.club_id = cv.id
            WHERE p.torneo_id = " . (int)$torneo_id . " AND p.zona_id = " . (int)$zona_id . " AND ff.numero_fecha = " . (int)$numero_fecha . "
            GROUP BY p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id
            ORDER BY fecha_partido ASC, local_nombre ASC, visitante_nombre ASC";
        $re = $db->query($sql_partidos);
        if ($re) {
            while ($partido = $re->fetch_assoc()) {
                foreach ([['club_id_informante' => (int)$partido['local_club_id'], 'informante_nombre' => $partido['local_nombre']], ['club_id_informante' => (int)$partido['visitante_club_id'], 'informante_nombre' => $partido['visitante_nombre']]] as $par) {
                    $cid = $par['club_id_informante'];
                    $r = $db->query("SELECT id AS informe_id, fecha_juego AS informe_fecha_juego, informe_resumen, expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes FROM informes_jornadas WHERE torneo_id = " . (int)$torneo_id . " AND zona_id = " . (int)$zona_id . " AND fecha_fixture_id = " . (int)$partido['fecha_fixture_id'] . " AND equipo_local_id = " . (int)$partido['equipo_local_id'] . " AND equipo_visitante_id = " . (int)$partido['equipo_visitante_id'] . " AND club_id_informante = " . $cid . " LIMIT 1");
                    $rep = ($r && $r->num_rows > 0) ? $r->fetch_assoc() : [];
                    $resumen_auto = fadi_informe_resumen_desde_planilla(
                        $db,
                        (int)$torneo_id,
                        (int)$zona_id,
                        (int)$partido['fecha_fixture_id'],
                        (int)$partido['equipo_local_id'],
                        (int)$partido['equipo_visitante_id'],
                        (int)$cid
                    );
                    $resumen_guardado = trim((string)($rep['informe_resumen'] ?? ''));
                    $resumen_prefill = $resumen_guardado !== '' ? $resumen_guardado : $resumen_auto;
                    $enfrentamientos[] = array_merge($partido, $par, [
                        'informe_id' => $rep['informe_id'] ?? null,
                        'informe_fecha_juego' => $rep['informe_fecha_juego'] ?? null,
                        'informe_resumen' => $rep['informe_resumen'] ?? '',
                        'informe_resumen_prefill' => $resumen_prefill,
                        'expulsados_jugadores' => $rep['expulsados_jugadores'] ?? '',
                        'expulsados_publico' => $rep['expulsados_publico'] ?? '',
                        'expulsados_delegados' => $rep['expulsados_delegados'] ?? '',
                        'expulsados_representantes' => $rep['expulsados_representantes'] ?? ''
                    ]);
                }
            }
        }
    } else {
        $filtro_fecha_copa_del = $es_copa_enf
            ? '(ff.fecha_partido IS NULL OR ff.fecha_partido <= CURDATE())'
            : '(ff.fecha_partido IS NOT NULL AND ff.fecha_partido <= CURDATE())';
        $sql_enf = "SELECT DISTINCT p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id, cl.nombre AS local_nombre, cv.nombre AS visitante_nombre, ff.fecha_partido, ij.id AS informe_id, ij.fecha_juego AS informe_fecha_juego, ij.informe_resumen, ij.expulsados_jugadores, ij.expulsados_publico, ij.expulsados_delegados, ij.expulsados_representantes FROM partidos p $join_ff_fixture INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id INNER JOIN clubes cl ON el.club_id = cl.id INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id INNER JOIN clubes cv ON ev.club_id = cv.id LEFT JOIN informes_jornadas ij ON ij.torneo_id = p.torneo_id AND ij.zona_id = p.zona_id AND ij.fecha_fixture_id = ff.id AND ij.equipo_local_id = p.equipo_local_id AND ij.equipo_visitante_id = p.equipo_visitante_id AND ij.club_id_informante = " . (int)$club_id . " WHERE p.torneo_id = " . (int)$torneo_id . " AND p.zona_id = " . (int)$zona_id . " AND ff.numero_fecha = " . (int)$numero_fecha . " AND (el.club_id = " . (int)$club_id . " OR ev.club_id = " . (int)$club_id . ") AND $filtro_fecha_copa_del ORDER BY ff.fecha_partido ASC, cl.nombre ASC, cv.nombre ASC";
        $re = $db->query($sql_enf);
        if ($re) {
            while ($row = $re->fetch_assoc()) {
                $resumen_auto = fadi_informe_resumen_desde_planilla(
                    $db,
                    (int)$torneo_id,
                    (int)$zona_id,
                    (int)$row['fecha_fixture_id'],
                    (int)$row['equipo_local_id'],
                    (int)$row['equipo_visitante_id'],
                    (int)$club_id
                );
                $resumen_guardado = trim((string)($row['informe_resumen'] ?? ''));
                $row['informe_resumen_prefill'] = $resumen_guardado !== '' ? $resumen_guardado : $resumen_auto;
                $enfrentamientos[] = array_merge($row, ['club_id_informante' => $club_id, 'informante_nombre' => 'Tu club']);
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
    <title>Informes de jornadas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-3"><?php echo $es_admin ? 'Carga de informes de jornadas' : 'Informes de jornadas'; ?></h1>
        <?php if ($torneo || $es_admin): ?>
        <p class="text-muted mb-3">
            <?php echo $es_admin
                ? 'Elegí torneo, división y fecha; podés cargar el informe del club local o del visitante de cada partido.'
                : 'Elegí torneo (activos donde tu club tiene equipo o figura en la copa), división y fecha. Podés usar el de tu acceso o el predeterminado de la lista. Un informe ya enviado no se puede modificar pasadas 48 horas desde la fecha de juego.'; ?>
        </p>
        <?php endif; ?>
        <?php if (!$es_admin && empty($torneos)): ?>
        <div class="alert alert-warning">Tu club no tiene equipos cargados en ningún torneo activo. No podés cargar informes hasta que figuren en el fixture.</div>
        <?php endif; ?>

        <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($mensaje); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
        <?php endif; ?>

        <?php if (!$es_admin && empty($torneos)): ?>
        <?php elseif (empty($zonas)): ?>
            <div class="alert alert-warning"><?php echo $es_admin ? 'No hay divisiones en el torneo actual.' : 'Tu club no tiene equipo en ninguna división de este torneo.'; ?></div>
        <?php else: ?>
        <form method="get" class="row g-3 mb-4">
            <?php if (!empty($torneos)): ?>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">Torneo</label>
                <select name="torneo_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($torneos as $t): ?>
                    <option value="<?php echo (int)$t['id']; ?>" <?php echo (int)$t['id'] === (int)$torneo_id ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?><?php echo isset($t['principal']) && (int)$t['principal'] === 1 ? ' *' : ''; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php if (count($torneos) > 1): ?>
                <p class="small text-muted mb-0 mt-1">El predeterminado al entrar es el de tu acceso, o el torneo principal (*) si tu club también juega ahí.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">División</label>
                <select name="zona_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($zonas as $z): ?>
                    <option value="<?php echo (int)$z['id']; ?>" <?php echo (int)$z['id'] === (int)$zona_id ? 'selected' : ''; ?>>
                        Div. <?php echo htmlspecialchars($z['nombre']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">Fecha</label>
                <select name="numero_fecha" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($fechas as $f):
                        $fs = !empty($f['fecha_partido']) ? date('d/m/Y', strtotime($f['fecha_partido'])) : '';
                    ?>
                    <option value="<?php echo (int)$f['numero_fecha']; ?>" <?php echo (int)$f['numero_fecha'] === (int)$numero_fecha ? 'selected' : ''; ?>>
                        Fecha <?php echo (int)$f['numero_fecha']; ?><?php echo $fs ? ' (' . $fs . ')' : ''; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if (empty($enfrentamientos)): ?>
            <div class="alert alert-info"><?php echo $es_admin ? 'No hay partidos en la división y fecha seleccionadas.' : 'No hay partidos de tu club en la división y fecha seleccionadas.'; ?></div>
        <?php else: ?>
            <?php foreach ($enfrentamientos as $idx => $enf):
                $fecha_juego_str = !empty($enf['fecha_partido']) ? date('d/m/Y', strtotime($enf['fecha_partido'])) : '';
                $ref_plazo_vista = fadi_informe_fecha_referencia_plazo(
                    !empty($enf['fecha_partido']) ? (string) $enf['fecha_partido'] : null,
                    !empty($enf['informe_fecha_juego']) ? (string) $enf['informe_fecha_juego'] : null
                );
                $delegado_informe_bloqueado = !$es_admin
                    && !empty($enf['informe_id'])
                    && $ref_plazo_vista !== null
                    && fadi_informe_delegado_plazo_cerrado($ref_plazo_vista);
                $ref_plazo_str = ($ref_plazo_vista !== null) ? date('d/m/Y', strtotime($ref_plazo_vista)) : '';
                $collapse_id = 'informe-enf-' . $idx . '-' . (int)$enf['fecha_fixture_id'] . '-' . (int)$enf['equipo_local_id'] . '-' . (int)$enf['equipo_visitante_id'] . '-' . (int)$enf['club_id_informante'];
            ?>
            <div class="card mb-3">
                <button type="button"
                        class="card-header btn btn-link text-start text-decoration-none w-100 d-flex justify-content-between align-items-center"
                        data-bs-toggle="collapse"
                        data-bs-target="#<?php echo htmlspecialchars($collapse_id); ?>"
                        aria-expanded="false"
                        aria-controls="<?php echo htmlspecialchars($collapse_id); ?>">
                    <span>
                        <strong><?php echo htmlspecialchars($enf['local_nombre']); ?></strong>
                        <span class="text-muted">vs</span>
                        <strong><?php echo htmlspecialchars($enf['visitante_nombre']); ?></strong>
                        <?php if ($fecha_juego_str): ?>
                        <span class="text-muted small ms-2">(<?php echo $fecha_juego_str; ?>)</span>
                        <?php endif; ?>
                        <span class="ms-2 badge bg-light text-dark">Informe: <?php echo htmlspecialchars($enf['informante_nombre']); ?></span>
                    </span>
                    <span>
                        <?php if (!empty($enf['informe_id'])): ?>
                        <span class="badge bg-success">Cargado</span>
                        <?php else: ?>
                        <span class="badge bg-secondary">Sin cargar</span>
                        <?php endif; ?>
                    </span>
                </button>
                <div id="<?php echo htmlspecialchars($collapse_id); ?>" class="collapse">
                <div class="card-body">
                    <?php if ($delegado_informe_bloqueado): ?>
                    <div class="alert alert-secondary small mb-3 py-2">
                        Informe cerrado para edición: pasaron más de 48 horas desde la fecha de juego<?php echo $ref_plazo_str !== '' ? ' (' . htmlspecialchars($ref_plazo_str) . ')' : ''; ?>. Para correcciones, contactá a administración.
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Resumen del informe</label>
                        <div class="form-control form-control-sm bg-light" style="min-height: 3rem; white-space: pre-wrap;"><?php echo htmlspecialchars($enf['informe_resumen'] ?? ''); ?></div>
                    </div>
                    <?php else: ?>
                    <?php if (!empty($enf['informe_resumen'])): ?>
                    <p class="small text-muted mb-2"><strong>Resumen actual:</strong> <?php echo nl2br(htmlspecialchars($enf['informe_resumen'])); ?></p>
                    <?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="guardar_informe" value="1">
                        <input type="hidden" name="torneo_id" value="<?php echo (int)$torneo_id; ?>">
                        <input type="hidden" name="zona_id" value="<?php echo (int)$zona_id; ?>">
                        <input type="hidden" name="numero_fecha" value="<?php echo (int)$numero_fecha; ?>">
                        <input type="hidden" name="fecha_fixture_id" value="<?php echo (int)$enf['fecha_fixture_id']; ?>">
                        <input type="hidden" name="equipo_local_id" value="<?php echo (int)$enf['equipo_local_id']; ?>">
                        <input type="hidden" name="equipo_visitante_id" value="<?php echo (int)$enf['equipo_visitante_id']; ?>">
                        <input type="hidden" name="club_id" value="<?php echo (int)$enf['club_id_informante']; ?>">

                        <div class="mb-2">
                            <label class="form-label small">Resumen del informe</label>
                            <textarea name="informe_resumen" class="form-control form-control-sm js-resumen-auto" rows="6" data-extra-lines="4"><?php echo htmlspecialchars($enf['informe_resumen_prefill'] ?? ($enf['informe_resumen'] ?? '')); ?></textarea>
                        </div>
                        <input type="hidden" name="expulsados_jugadores" value="<?php echo htmlspecialchars($enf['expulsados_jugadores'] ?? ''); ?>">
                        <input type="hidden" name="expulsados_publico" value="<?php echo htmlspecialchars($enf['expulsados_publico'] ?? ''); ?>">
                        <input type="hidden" name="expulsados_delegados" value="<?php echo htmlspecialchars($enf['expulsados_delegados'] ?? ''); ?>">
                        <input type="hidden" name="expulsados_representantes" value="<?php echo htmlspecialchars($enf['expulsados_representantes'] ?? ''); ?>">
                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary btn-sm">Guardar informe</button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function() {
        var textareas = document.querySelectorAll('.js-resumen-auto');
        if (!textareas.length) return;

        function ajustarFilas(el) {
            var extra = parseInt(el.getAttribute('data-extra-lines') || '4', 10);
            if (!Number.isFinite(extra) || extra < 0) extra = 4;
            var lineas = (el.value || '').split('\n').length;
            var minFilas = 6;
            el.rows = Math.max(minFilas, lineas + extra);
        }

        textareas.forEach(function(el) {
            ajustarFilas(el);
            el.addEventListener('input', function() { ajustarFilas(el); });
        });
    })();
    </script>
</body>
</html>
