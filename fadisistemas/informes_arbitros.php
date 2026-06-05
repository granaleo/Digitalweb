<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';

if (!function_exists('fadi_informes_es_torneo_copa')) {
    function fadi_informes_es_torneo_copa(?array $row_torneo): bool
    {
        if (!$row_torneo || !isset($row_torneo['equipos_por_division'])) {
            return false;
        }

        return !in_array((int) $row_torneo['equipos_por_division'], [18, 20], true);
    }
}

if (!function_exists('fadi_informe_delegado_plazo_cerrado')) {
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

function fadi_informes_ensure_tabla_arbitro($db): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    $r = @$db->query("SHOW TABLES LIKE 'informes_jornadas_arbitro'");
    if ($r && $r->num_rows > 0) {
        $ok = true;

        return true;
    }
    $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS informes_jornadas_arbitro (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    zona_id INT NOT NULL,
    fecha_fixture_id INT NOT NULL,
    numero_fecha INT NOT NULL,
    equipo_local_id INT NOT NULL,
    equipo_visitante_id INT NOT NULL,
    arbitro_persona_id INT NOT NULL,
    fecha_juego DATE NULL,
    informe_resumen TEXT NULL,
    expulsados_jugadores TEXT NULL,
    expulsados_publico TEXT NULL,
    expulsados_delegados TEXT NULL,
    expulsados_representantes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inf_arb_cruce (torneo_id, zona_id, fecha_fixture_id, equipo_local_id, equipo_visitante_id, arbitro_persona_id),
    INDEX idx_inf_arb_torneo_zona_fecha (torneo_id, zona_id, numero_fecha),
    INDEX idx_inf_arb_persona (arbitro_persona_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
    $ok = (bool) @$db->query($sql);

    return $ok;
}

/**
 * @return int[]
 */
function fadi_informe_arbitro_ids_del_cruce(mysqli $conn, int $torneo_id, int $zona_id, int $fecha_fixture_id, int $equipo_local_id, int $equipo_visitante_id, bool $tiene_col_arbitro, bool $tiene_col_arb2): array
{
    if (!$tiene_col_arbitro) {
        return [];
    }
    $tid = (int) $torneo_id;
    $zid = (int) $zona_id;
    $ff = (int) $fecha_fixture_id;
    $el = (int) $equipo_local_id;
    $ev = (int) $equipo_visitante_id;
    $sel = $tiene_col_arb2
        ? "SELECT arbitro_persona_id, arbitro_persona_id_2 FROM partidos WHERE torneo_id = $tid AND zona_id = $zid AND fecha_fixture_id = $ff AND equipo_local_id = $el AND equipo_visitante_id = $ev LIMIT 1"
        : "SELECT arbitro_persona_id FROM partidos WHERE torneo_id = $tid AND zona_id = $zid AND fecha_fixture_id = $ff AND equipo_local_id = $el AND equipo_visitante_id = $ev LIMIT 1";
    $r = $conn->query($sel);
    if (!$r || $r->num_rows === 0) {
        return [];
    }
    $row = $r->fetch_assoc();
    $out = [];
    $a1 = isset($row['arbitro_persona_id']) ? (int) $row['arbitro_persona_id'] : 0;
    if ($a1 > 0) {
        $out[] = $a1;
    }
    if ($tiene_col_arb2) {
        $a2 = isset($row['arbitro_persona_id_2']) ? (int) $row['arbitro_persona_id_2'] : 0;
        if ($a2 > 0 && $a2 !== $a1) {
            $out[] = $a2;
        }
    }

    return $out;
}

function fadi_informe_arbitro_nombre_persona($db, int $pid): string
{
    static $cache = [];
    if (isset($cache[$pid])) {
        return $cache[$pid];
    }
    if ($pid <= 0) {
        $cache[$pid] = '';

        return '';
    }
    $r = $db->query('SELECT apellido, nombre FROM personas WHERE id = ' . $pid . ' LIMIT 1');
    if ($r && $r->num_rows > 0) {
        $p = $r->fetch_assoc();
        $cache[$pid] = trim(($p['apellido'] ?? '') . ' ' . ($p['nombre'] ?? ''));
    } else {
        $cache[$pid] = 'Árbitro #' . $pid;
    }

    return $cache[$pid];
}

requireAuth();
if (!esAdmin() && !esArbitro()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$conn = $db->getConnection();
if (!$conn) {
    die('Sin conexión a la base de datos.');
}

if (!fadi_informes_ensure_tabla_arbitro($db)) {
    die('Falta la tabla informes_jornadas_arbitro. Ejecutá en la base el archivo informes_jornadas_arbitro_migracion.sql.');
}

$es_admin = esAdmin();
$persona_id_arb = ($es_admin || !function_exists('getArbitroPersonaId')) ? 0 : (int) getArbitroPersonaId();
if (!$es_admin && $persona_id_arb <= 0) {
    die('Acceso árbitro inválido.');
}

$tiene_col_arbitro_partido = false;
$r_col_arb = @$db->query("SHOW COLUMNS FROM partidos LIKE 'arbitro_persona_id'");
if ($r_col_arb && $r_col_arb->num_rows > 0) {
    $tiene_col_arbitro_partido = true;
}
$tiene_col_arb2 = false;
$r_col_arb2 = @$db->query("SHOW COLUMNS FROM partidos LIKE 'arbitro_persona_id_2'");
if ($r_col_arb2 && $r_col_arb2->num_rows > 0) {
    $tiene_col_arb2 = true;
}

$torneo_sesion_arb = (!$es_admin && function_exists('getArbitroTorneoId')) ? (int) getArbitroTorneoId() : 0;

$order_torneos = '`año` DESC, id DESC';
$chk_principal = @$db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
if ($chk_principal && $chk_principal->num_rows > 0) {
    $order_torneos = 'principal DESC, ' . $order_torneos;
}

$torneos = [];
if ($es_admin) {
    $rtl = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order_torneos");
    if ($rtl) {
        while ($row = $rtl->fetch_assoc()) {
            $torneos[] = $row;
        }
    }
} elseif ($tiene_col_arbitro_partido) {
    $pid = (int) $persona_id_arb;
    $filtro_arb = $tiene_col_arb2
        ? "(p.arbitro_persona_id = $pid OR p.arbitro_persona_id_2 = $pid)"
        : "p.arbitro_persona_id = $pid";
    $rtl = $db->query("
        SELECT DISTINCT t.*
        FROM torneos t
        INNER JOIN partidos p ON p.torneo_id = t.id
        WHERE t.activo = 1 AND $filtro_arb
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
    $torneo_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
    if ($torneo_id > 0) {
        $torneo_ok = false;
        foreach ($torneos as $t) {
            if ((int) $t['id'] === $torneo_id) {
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
        if ($tp && (int) ($tp['activo'] ?? 0) === 1) {
            $pid_t = (int) $tp['id'];
            foreach ($torneos as $t) {
                if ((int) $t['id'] === $pid_t) {
                    $torneo_id = $pid_t;
                    break;
                }
            }
        }
        if (!$torneo_id) {
            $torneo_id = (int) $torneos[0]['id'];
        }
    }
    $rt = $db->query('SELECT * FROM torneos WHERE id = ' . (int) $torneo_id . ' LIMIT 1');
    if ($rt && $rt->num_rows > 0) {
        $torneo = $rt->fetch_assoc();
    }
    $zonas = [];
    $rz = $db->query('SELECT id, nombre FROM zonas_torneo WHERE torneo_id = ' . (int) $torneo_id . ' ORDER BY nombre');
    if ($rz) {
        while ($row = $rz->fetch_assoc()) {
            $zonas[] = $row;
        }
    }
    $zona_id = isset($_GET['zona_id']) ? (int) $_GET['zona_id'] : 0;
    $zona_ids_ok = array_column($zonas, 'id');
    if ($zona_id && !in_array($zona_id, $zona_ids_ok, true)) {
        $zona_id = 0;
    }
    if (!$zona_id && !empty($zonas)) {
        $zona_id = (int) $zonas[0]['id'];
    }
    $fechas = [];
    if ($zona_id) {
        $rf = $db->query('SELECT id, numero_fecha, fecha_partido FROM fechas_fixture WHERE torneo_id = ' . (int) $torneo_id . ' AND zona_id = ' . (int) $zona_id . ' ORDER BY numero_fecha ASC');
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
        $torneo_id = isset($_GET['torneo_id']) ? (int) $_GET['torneo_id'] : 0;
        if ($torneo_id > 0) {
            $torneo_ok_ar = false;
            foreach ($torneos as $t) {
                if ((int) $t['id'] === $torneo_id) {
                    $torneo_ok_ar = true;
                    break;
                }
            }
            if (!$torneo_ok_ar) {
                $torneo_id = 0;
            }
        }
        if (!$torneo_id) {
            $sess = (int) $torneo_sesion_arb;
            foreach ($torneos as $t) {
                if ((int) $t['id'] === $sess) {
                    $torneo_id = $sess;
                    break;
                }
            }
        }
        if (!$torneo_id) {
            $tp = getTorneoPrincipal();
            if ($tp && (int) ($tp['activo'] ?? 0) === 1) {
                $pid_t = (int) $tp['id'];
                foreach ($torneos as $t) {
                    if ((int) $t['id'] === $pid_t) {
                        $torneo_id = $pid_t;
                        break;
                    }
                }
            }
        }
        if (!$torneo_id) {
            $torneo_id = (int) $torneos[0]['id'];
        }
        $rt = $db->query('SELECT * FROM torneos WHERE id = ' . (int) $torneo_id . ' LIMIT 1');
        if ($rt && $rt->num_rows > 0) {
            $torneo = $rt->fetch_assoc();
        }
        $es_copa_inf = fadi_informes_es_torneo_copa($torneo);
        $pid = (int) $persona_id_arb;
        $tid = (int) $torneo_id;
        if (!$tiene_col_arbitro_partido) {
            $zonas = [];
        } else {
        $filtro_arb = $tiene_col_arb2
            ? "(p.arbitro_persona_id = $pid OR p.arbitro_persona_id_2 = $pid)"
            : "p.arbitro_persona_id = $pid";
        $rz = $db->query("
            SELECT DISTINCT z.id, z.nombre
            FROM partidos p
            INNER JOIN zonas_torneo z ON z.id = p.zona_id AND z.torneo_id = p.torneo_id
            WHERE p.torneo_id = $tid AND $filtro_arb
            ORDER BY z.nombre
        ");
        if ($rz) {
            while ($row = $rz->fetch_assoc()) {
                $zonas[] = $row;
            }
        }
        }
        $zona_id = isset($_GET['zona_id']) ? (int) $_GET['zona_id'] : 0;
        $zona_ids_ok = array_column($zonas, 'id');
        if ($zona_id && !in_array($zona_id, $zona_ids_ok, true)) {
            $zona_id = 0;
        }
        if (!$zona_id && !empty($zonas)) {
            $zona_id = (int) $zonas[0]['id'];
        }
        if ($zona_id && $tiene_col_arbitro_partido) {
            $zid = (int) $zona_id;
            if ($es_copa_inf) {
                $rf = $db->query("
                    SELECT DISTINCT ff.id, ff.numero_fecha, ff.fecha_partido
                    FROM partidos p
                    INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND ff.torneo_id = p.torneo_id
                    WHERE p.torneo_id = $tid
                      AND p.zona_id = $zid
                      AND $filtro_arb
                      AND (ff.fecha_partido IS NULL OR ff.fecha_partido <= CURDATE())
                    ORDER BY ff.numero_fecha ASC
                ");
            } else {
                $rf = $db->query("
                    SELECT DISTINCT ff.id, ff.numero_fecha, ff.fecha_partido
                    FROM partidos p
                    INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND p.zona_id = ff.zona_id
                    INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
                    INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
                    WHERE ff.torneo_id = $tid AND ff.zona_id = $zid AND $filtro_arb
                      AND (ff.fecha_partido IS NOT NULL AND ff.fecha_partido <= CURDATE())
                    ORDER BY ff.numero_fecha ASC
                ");
            }
            if ($rf) {
                while ($row = $rf->fetch_assoc()) {
                    $fechas[] = $row;
                }
            }
        }
    }
}

$numero_fecha = isset($_GET['numero_fecha']) ? (int) $_GET['numero_fecha'] : 0;
if ($numero_fecha && !empty($fechas)) {
    $nums_fecha = array_map('intval', array_column($fechas, 'numero_fecha'));
    if (!in_array($numero_fecha, $nums_fecha, true)) {
        $numero_fecha = 0;
    }
}
if (!$numero_fecha && !empty($fechas)) {
    $numero_fecha = (int) $fechas[0]['numero_fecha'];
}

$mensaje = isset($_GET['msg']) ? $_GET['msg'] : '';
$tipo_mensaje = isset($_GET['tipo']) ? $_GET['tipo'] : 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_informe_arbitro'])) {
    $torneo_id_post = (int) ($_POST['torneo_id'] ?? 0);
    $valid_torneo_post = false;
    foreach ($torneos as $t) {
        if ((int) $t['id'] === $torneo_id_post) {
            $valid_torneo_post = true;
            $torneo_id = $torneo_id_post;
            break;
        }
    }
    if (!$valid_torneo_post) {
        header('Location: informes_arbitros.php?' . http_build_query([
            'msg' => 'Torneo no válido.',
            'tipo' => 'danger',
        ]));
        exit;
    }

    $zona_id_post = (int) ($_POST['zona_id'] ?? 0);
    $numero_fecha_post = (int) ($_POST['numero_fecha'] ?? 0);
    $fecha_fixture_id = (int) ($_POST['fecha_fixture_id'] ?? 0);
    $equipo_local_id = (int) ($_POST['equipo_local_id'] ?? 0);
    $equipo_visitante_id = (int) ($_POST['equipo_visitante_id'] ?? 0);
    $arbitro_persona_id_post = (int) ($_POST['arbitro_persona_id'] ?? 0);

    if (!$es_admin) {
        $arbitro_persona_id_post = (int) $persona_id_arb;
    }

    $informe_resumen = trim($_POST['informe_resumen'] ?? '');
    $expulsados_jugadores = trim($_POST['expulsados_jugadores'] ?? '');
    $expulsados_publico = trim($_POST['expulsados_publico'] ?? '');
    $expulsados_delegados = trim($_POST['expulsados_delegados'] ?? '');
    $expulsados_representantes = trim($_POST['expulsados_representantes'] ?? '');

    $asignados = fadi_informe_arbitro_ids_del_cruce(
        $conn,
        $torneo_id,
        $zona_id_post,
        $fecha_fixture_id,
        $equipo_local_id,
        $equipo_visitante_id,
        $tiene_col_arbitro_partido,
        $tiene_col_arb2
    );
    $ok_partido = $torneo_id && $zona_id_post && $fecha_fixture_id && $equipo_local_id && $equipo_visitante_id
        && $arbitro_persona_id_post > 0
        && in_array($arbitro_persona_id_post, $asignados, true);

    if (!$ok_partido) {
        header('Location: informes_arbitros.php?' . http_build_query([
            'torneo_id' => (int) $torneo_id,
            'zona_id' => $zona_id_post,
            'numero_fecha' => $numero_fecha_post,
            'msg' => 'No tenés permiso para informar este partido o el árbitro no coincide con la designación.',
            'tipo' => 'danger',
        ]));
        exit;
    } else {
        $fecha_juego = null;
        $rfj = $db->query('SELECT fecha_partido FROM fechas_fixture WHERE id = ' . $fecha_fixture_id . ' LIMIT 1');
        if ($rfj && $rfj->num_rows > 0) {
            $row_fj = $rfj->fetch_assoc();
            $fecha_juego = $row_fj['fecha_partido'] ?? null;
        }
        $tiene_fecha = ($fecha_juego !== null && $fecha_juego !== '');
        $fecha_juego_sql = $tiene_fecha ? $fecha_juego : null;

        $r_tor_post = $db->query('SELECT * FROM torneos WHERE id = ' . (int) $torneo_id . ' LIMIT 1');
        $es_copa_post = ($r_tor_post && $r_tor_post->num_rows > 0)
            ? fadi_informes_es_torneo_copa($r_tor_post->fetch_assoc())
            : false;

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
            $sql_exist = 'SELECT id, fecha_juego FROM informes_jornadas_arbitro
                      WHERE torneo_id = ? AND zona_id = ? AND fecha_fixture_id = ?
                        AND equipo_local_id = ? AND equipo_visitante_id = ?
                        AND arbitro_persona_id = ?
                      LIMIT 1';
            $stmt_exist = $db->prepare($sql_exist);
            $stmt_exist->bind_param(
                'iiiiii',
                $torneo_id,
                $zona_id_post,
                $fecha_fixture_id,
                $equipo_local_id,
                $equipo_visitante_id,
                $arbitro_persona_id_post
            );
            $stmt_exist->execute();
            $res_exist = $stmt_exist->get_result();

            $ok = false;
            $stmt_err = null;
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
                    header('Location: informes_arbitros.php?' . http_build_query([
                        'zona_id' => $zona_id_post,
                        'numero_fecha' => $numero_fecha_post,
                        'msg' => 'Pasaron más de 48 horas desde la fecha de juego. El informe ya no se puede modificar; contactá a administración si necesitás un cambio.',
                        'tipo' => 'danger',
                        'torneo_id' => (int) $torneo_id,
                    ]));
                    exit;
                }
            }

            if ($fila_informe_existente) {
                $id_inf = (int) $fila_informe_existente['id'];
                if ($tiene_fecha) {
                    $stmt_upd = $db->prepare('
                        UPDATE informes_jornadas_arbitro
                        SET numero_fecha = ?, fecha_juego = ?, informe_resumen = ?, expulsados_jugadores = ?,
                            expulsados_publico = ?, expulsados_delegados = ?, expulsados_representantes = ?,
                            updated_at = NOW()
                        WHERE id = ?
                    ');
                    $stmt_upd->bind_param(
                        'issssssi',
                        $numero_fecha_post,
                        $fecha_juego_sql,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes,
                        $id_inf
                    );
                } else {
                    $stmt_upd = $db->prepare('
                        UPDATE informes_jornadas_arbitro
                        SET numero_fecha = ?, fecha_juego = NULL, informe_resumen = ?, expulsados_jugadores = ?,
                            expulsados_publico = ?, expulsados_delegados = ?, expulsados_representantes = ?,
                            updated_at = NOW()
                        WHERE id = ?
                    ');
                    $stmt_upd->bind_param(
                        'isssssi',
                        $numero_fecha_post,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes,
                        $id_inf
                    );
                }
                $ok = $stmt_upd->execute();
                if (!$ok) {
                    $stmt_err = $stmt_upd;
                }
            } else {
                if ($tiene_fecha) {
                    $stmt_ins = $db->prepare('
                        INSERT INTO informes_jornadas_arbitro
                        (torneo_id, zona_id, fecha_fixture_id, numero_fecha, equipo_local_id, equipo_visitante_id,
                         arbitro_persona_id, fecha_juego, informe_resumen,
                         expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ');
                    $tipos_ins = str_repeat('i', 7) . str_repeat('s', 6);
                    $stmt_ins->bind_param(
                        $tipos_ins,
                        $torneo_id,
                        $zona_id_post,
                        $fecha_fixture_id,
                        $numero_fecha_post,
                        $equipo_local_id,
                        $equipo_visitante_id,
                        $arbitro_persona_id_post,
                        $fecha_juego_sql,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes
                    );
                } else {
                    $stmt_ins = $db->prepare('
                        INSERT INTO informes_jornadas_arbitro
                        (torneo_id, zona_id, fecha_fixture_id, numero_fecha, equipo_local_id, equipo_visitante_id,
                         arbitro_persona_id, fecha_juego, informe_resumen,
                         expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes)
                        VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)
                    ');
                    $tipos_ins = str_repeat('i', 7) . str_repeat('s', 5);
                    $stmt_ins->bind_param(
                        $tipos_ins,
                        $torneo_id,
                        $zona_id_post,
                        $fecha_fixture_id,
                        $numero_fecha_post,
                        $equipo_local_id,
                        $equipo_visitante_id,
                        $arbitro_persona_id_post,
                        $informe_resumen,
                        $expulsados_jugadores,
                        $expulsados_publico,
                        $expulsados_delegados,
                        $expulsados_representantes
                    );
                }
                $ok = $stmt_ins->execute();
                if (!$ok) {
                    $stmt_err = $stmt_ins;
                }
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

        header('Location: informes_arbitros.php?' . http_build_query([
            'zona_id' => $zona_id_post,
            'numero_fecha' => $numero_fecha_post,
            'msg' => $mensaje,
            'tipo' => $tipo_mensaje,
            'torneo_id' => (int) $torneo_id,
        ]));
        exit;
    }
}

$enfrentamientos = [];
if ($zona_id && $numero_fecha && $torneo_id) {
    $row_torneo_enf = null;
    $rtr = $db->query('SELECT * FROM torneos WHERE id = ' . (int) $torneo_id . ' LIMIT 1');
    if ($rtr && $rtr->num_rows > 0) {
        $row_torneo_enf = $rtr->fetch_assoc();
    }
    $es_copa_enf = fadi_informes_es_torneo_copa($row_torneo_enf);
    $join_ff_fixture = $es_copa_enf
        ? 'INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND ff.torneo_id = p.torneo_id'
        : 'INNER JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id AND p.zona_id = ff.zona_id';

    $sql_partidos = "SELECT p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id,
            MAX(cl.nombre) AS local_nombre, MAX(cv.nombre) AS visitante_nombre,
            MAX(ff.fecha_partido) AS fecha_partido
            FROM partidos p
            $join_ff_fixture
            INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
            INNER JOIN clubes cl ON el.club_id = cl.id
            INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
            INNER JOIN clubes cv ON ev.club_id = cv.id
            WHERE p.torneo_id = " . (int) $torneo_id . ' AND p.zona_id = ' . (int) $zona_id . ' AND ff.numero_fecha = ' . (int) $numero_fecha . '
            GROUP BY p.fecha_fixture_id, p.equipo_local_id, p.equipo_visitante_id
            ORDER BY fecha_partido ASC, local_nombre ASC, visitante_nombre ASC';

    $re = $db->query($sql_partidos);
    if ($re) {
        while ($partido = $re->fetch_assoc()) {
            $arb_ids = fadi_informe_arbitro_ids_del_cruce(
                $conn,
                (int) $torneo_id,
                (int) $zona_id,
                (int) $partido['fecha_fixture_id'],
                (int) $partido['equipo_local_id'],
                (int) $partido['equipo_visitante_id'],
                $tiene_col_arbitro_partido,
                $tiene_col_arb2
            );
            if (!$es_admin) {
                $arb_ids = array_values(array_intersect($arb_ids, [(int) $persona_id_arb]));
            }
            foreach ($arb_ids as $apid) {
                $apid = (int) $apid;
                if ($apid <= 0) {
                    continue;
                }
                $r = $db->query('SELECT id AS informe_id, fecha_juego AS informe_fecha_juego, informe_resumen, expulsados_jugadores, expulsados_publico, expulsados_delegados, expulsados_representantes FROM informes_jornadas_arbitro WHERE torneo_id = ' . (int) $torneo_id . ' AND zona_id = ' . (int) $zona_id . ' AND fecha_fixture_id = ' . (int) $partido['fecha_fixture_id'] . ' AND equipo_local_id = ' . (int) $partido['equipo_local_id'] . ' AND equipo_visitante_id = ' . (int) $partido['equipo_visitante_id'] . ' AND arbitro_persona_id = ' . $apid . ' LIMIT 1');
                $rep = ($r && $r->num_rows > 0) ? $r->fetch_assoc() : [];
                $enfrentamientos[] = array_merge($partido, [
                    'arbitro_persona_id' => $apid,
                    'informante_nombre' => fadi_informe_arbitro_nombre_persona($db, $apid),
                    'informe_id' => $rep['informe_id'] ?? null,
                    'informe_fecha_juego' => $rep['informe_fecha_juego'] ?? null,
                    'informe_resumen' => $rep['informe_resumen'] ?? '',
                    'expulsados_jugadores' => $rep['expulsados_jugadores'] ?? '',
                    'expulsados_publico' => $rep['expulsados_publico'] ?? '',
                    'expulsados_delegados' => $rep['expulsados_delegados'] ?? '',
                    'expulsados_representantes' => $rep['expulsados_representantes'] ?? '',
                ]);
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
    <title>Informes de jornadas (árbitro) - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-3"><?php echo $es_admin ? 'Informes de jornada — árbitros' : 'Mi informe de jornada'; ?></h1>
        <?php if ($torneo || $es_admin): ?>
        <p class="text-muted mb-3">
            <?php echo $es_admin
                ? 'Elegí torneo, división y fecha. Se listan los cruces con árbitro designado; cada árbitro tiene su propio informe (mismos campos que delegados).'
                : 'Elegí torneo (donde tenés partidos asignados), división y fecha. Un informe ya enviado no se puede modificar pasadas 48 horas desde la fecha de juego.'; ?>
        </p>
        <?php endif; ?>
        <?php if ($mensaje): ?>
        <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($mensaje); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
        <?php endif; ?>

        <?php if (!$tiene_col_arbitro_partido): ?>
        <div class="alert alert-warning">En la tabla <code>partidos</code> falta la columna <code>arbitro_persona_id</code>. Ejecutá la migración de asignación de árbitros en la base para usar informes de árbitros.</div>
        <?php elseif (!$es_admin && empty($torneos)): ?>
        <div class="alert alert-warning">No tenés partidos asignados como árbitro en ningún torneo activo, o falta cargar la designación en el fixture.</div>
        <?php elseif (empty($zonas)): ?>
            <div class="alert alert-warning"><?php echo $es_admin ? 'No hay divisiones en el torneo actual.' : 'No hay divisiones con partidos tuyos en este torneo.'; ?></div>
        <?php else: ?>
        <form method="get" class="row g-3 mb-4">
            <?php if (!empty($torneos)): ?>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">Torneo</label>
                <select name="torneo_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($torneos as $t): ?>
                    <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === (int) $torneo_id ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?><?php echo isset($t['principal']) && (int) $t['principal'] === 1 ? ' *' : ''; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!$es_admin && count($torneos) > 1): ?>
                <p class="small text-muted mb-0 mt-1">El predeterminado es el de tu acceso, o el torneo principal (*) si también dirigís ahí.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="col-12 col-md-4 col-lg-3">
                <label class="form-label small">División</label>
                <select name="zona_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($zonas as $z): ?>
                    <option value="<?php echo (int) $z['id']; ?>" <?php echo (int) $z['id'] === (int) $zona_id ? 'selected' : ''; ?>>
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
                    <option value="<?php echo (int) $f['numero_fecha']; ?>" <?php echo (int) $f['numero_fecha'] === (int) $numero_fecha ? 'selected' : ''; ?>>
                        Fecha <?php echo (int) $f['numero_fecha']; ?><?php echo $fs ? ' (' . $fs . ')' : ''; ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if (empty($enfrentamientos)): ?>
            <div class="alert alert-info"><?php echo $es_admin ? 'No hay cruces con árbitro asignado en esta división y fecha (o la fecha aún no está habilitada).' : 'No hay partidos tuyos en esta división y fecha.'; ?></div>
        <?php else: ?>
            <?php foreach ($enfrentamientos as $enf):
                $fecha_juego_str = !empty($enf['fecha_partido']) ? date('d/m/Y', strtotime($enf['fecha_partido'])) : '';
                $ref_plazo_vista = fadi_informe_fecha_referencia_plazo(
                    !empty($enf['fecha_partido']) ? (string) $enf['fecha_partido'] : null,
                    !empty($enf['informe_fecha_juego']) ? (string) $enf['informe_fecha_juego'] : null
                );
                $informe_bloqueado = !$es_admin
                    && !empty($enf['informe_id'])
                    && $ref_plazo_vista !== null
                    && fadi_informe_delegado_plazo_cerrado($ref_plazo_vista);
                $ref_plazo_str = ($ref_plazo_vista !== null) ? date('d/m/Y', strtotime($ref_plazo_vista)) : '';
            ?>
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <strong><?php echo htmlspecialchars($enf['local_nombre']); ?></strong>
                        <span class="text-muted">vs</span>
                        <strong><?php echo htmlspecialchars($enf['visitante_nombre']); ?></strong>
                        <?php if ($fecha_juego_str): ?>
                        <span class="text-muted small ms-2">(<?php echo $fecha_juego_str; ?>)</span>
                        <?php endif; ?>
                        <span class="ms-2 badge bg-light text-dark">Árbitro: <?php echo htmlspecialchars($enf['informante_nombre']); ?></span>
                    </div>
                    <?php if (!empty($enf['informe_id'])): ?>
                    <span class="badge bg-success">Cargado</span>
                    <?php else: ?>
                    <span class="badge bg-secondary">Sin cargar</span>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if ($informe_bloqueado): ?>
                    <div class="alert alert-secondary small mb-3 py-2">
                        Informe cerrado para edición: pasaron más de 48 horas desde la fecha de juego<?php echo $ref_plazo_str !== '' ? ' (' . htmlspecialchars($ref_plazo_str) . ')' : ''; ?>. Para correcciones, contactá a administración.
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Resumen del informe</label>
                        <div class="form-control form-control-sm bg-light" style="min-height: 3rem; white-space: pre-wrap;"><?php echo htmlspecialchars($enf['informe_resumen'] ?? ''); ?></div>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small">Jugadores expulsados</label>
                            <div class="form-control form-control-sm bg-light" style="min-height: 3rem; white-space: pre-wrap;"><?php echo htmlspecialchars($enf['expulsados_jugadores'] ?? ''); ?></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Público expulsado</label>
                            <div class="form-control form-control-sm bg-light" style="min-height: 3rem; white-space: pre-wrap;"><?php echo htmlspecialchars($enf['expulsados_publico'] ?? ''); ?></div>
                        </div>
                    </div>
                    <div class="row g-2 mt-1">
                        <div class="col-md-6">
                            <label class="form-label small">Delegados expulsados</label>
                            <div class="form-control form-control-sm bg-light" style="min-height: 3rem; white-space: pre-wrap;"><?php echo htmlspecialchars($enf['expulsados_delegados'] ?? ''); ?></div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Representantes expulsados</label>
                            <div class="form-control form-control-sm bg-light" style="min-height: 3rem; white-space: pre-wrap;"><?php echo htmlspecialchars($enf['expulsados_representantes'] ?? ''); ?></div>
                        </div>
                    </div>
                    <?php else: ?>
                    <?php if (!empty($enf['informe_resumen'])): ?>
                    <p class="small text-muted mb-2"><strong>Resumen actual:</strong> <?php echo nl2br(htmlspecialchars($enf['informe_resumen'])); ?></p>
                    <?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="guardar_informe_arbitro" value="1">
                        <input type="hidden" name="torneo_id" value="<?php echo (int) $torneo_id; ?>">
                        <input type="hidden" name="zona_id" value="<?php echo (int) $zona_id; ?>">
                        <input type="hidden" name="numero_fecha" value="<?php echo (int) $numero_fecha; ?>">
                        <input type="hidden" name="fecha_fixture_id" value="<?php echo (int) $enf['fecha_fixture_id']; ?>">
                        <input type="hidden" name="equipo_local_id" value="<?php echo (int) $enf['equipo_local_id']; ?>">
                        <input type="hidden" name="equipo_visitante_id" value="<?php echo (int) $enf['equipo_visitante_id']; ?>">
                        <input type="hidden" name="arbitro_persona_id" value="<?php echo (int) $enf['arbitro_persona_id']; ?>">

                        <div class="mb-2">
                            <label class="form-label small">Resumen del informe</label>
                            <textarea name="informe_resumen" class="form-control form-control-sm" rows="2"><?php echo htmlspecialchars($enf['informe_resumen'] ?? ''); ?></textarea>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small">Jugadores expulsados</label>
                                <textarea name="expulsados_jugadores" class="form-control form-control-sm" rows="2"><?php echo htmlspecialchars($enf['expulsados_jugadores'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Público expulsado</label>
                                <textarea name="expulsados_publico" class="form-control form-control-sm" rows="2"><?php echo htmlspecialchars($enf['expulsados_publico'] ?? ''); ?></textarea>
                            </div>
                        </div>
                        <div class="row g-2 mt-1">
                            <div class="col-md-6">
                                <label class="form-label small">Delegados expulsados</label>
                                <textarea name="expulsados_delegados" class="form-control form-control-sm" rows="2"><?php echo htmlspecialchars($enf['expulsados_delegados'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small">Representantes expulsados</label>
                                <textarea name="expulsados_representantes" class="form-control form-control-sm" rows="2"><?php echo htmlspecialchars($enf['expulsados_representantes'] ?? ''); ?></textarea>
                            </div>
                        </div>
                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary btn-sm">Guardar informe</button>
                        </div>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
