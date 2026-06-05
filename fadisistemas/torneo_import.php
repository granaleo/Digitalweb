<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/audit.php';
require_once 'includes/torneo_sync.php';
require_once 'includes/torneo_import_progress.php';

requireNivel('admin');

/**
 * @return bool true si la tabla existe
 */
function torneo_import_tabla_existe(mysqli $conn, string $tabla): bool
{
    $t = $conn->real_escape_string($tabla);
    $r = $conn->query("SHOW TABLES LIKE '$t'");

    return $r && $r->num_rows > 0;
}

/**
 * Reemplazo total del torneo (modo clásico).
 *
 * @return string|null mensaje de error o null si OK
 */
function torneo_import_purgar_torneo(mysqli $conn, int $torneo_id): ?string
{
    $torneo_id = (int) $torneo_id;
    if ($torneo_id <= 0) {
        return 'ID de torneo inválido.';
    }

    if (!$conn->query('SET FOREIGN_KEY_CHECKS = 0')) {
        return 'No se pudo desactivar comprobación de FK: ' . $conn->error;
    }

    $run = function (string $sql) use ($conn): ?string {
        if (!$conn->query($sql)) {
            return $conn->error . ' | SQL: ' . $sql;
        }

        return null;
    };

    if (torneo_import_tabla_existe($conn, 'informes_jornadas')) {
        if (($e = $run("DELETE FROM informes_jornadas WHERE torneo_id = $torneo_id")) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }
    if (torneo_import_tabla_existe($conn, 'informes_jornadas_arbitro')) {
        if (($e = $run("DELETE FROM informes_jornadas_arbitro WHERE torneo_id = $torneo_id")) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }
    if (torneo_import_tabla_existe($conn, 'copa_penales')) {
        if (($e = $run("DELETE FROM copa_penales WHERE torneo_id = $torneo_id")) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }
    if (torneo_import_tabla_existe($conn, 'planilla_incidencia_detalle') && torneo_import_tabla_existe($conn, 'planilla_partido')) {
        $sql = "DELETE pid FROM planilla_incidencia_detalle pid INNER JOIN planilla_partido pp ON pid.planilla_partido_id = pp.id WHERE pp.torneo_id = $torneo_id";
        if (($e = $run($sql)) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }
    if (torneo_import_tabla_existe($conn, 'planilla_linea') && torneo_import_tabla_existe($conn, 'planilla_partido')) {
        $sql = "DELETE pl FROM planilla_linea pl INNER JOIN planilla_partido pp ON pl.planilla_partido_id = pp.id WHERE pp.torneo_id = $torneo_id";
        if (($e = $run($sql)) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }
    if (torneo_import_tabla_existe($conn, 'planilla_excluidos') && torneo_import_tabla_existe($conn, 'planilla_partido')) {
        $sql = "DELETE pe FROM planilla_excluidos pe INNER JOIN planilla_partido pp ON pe.planilla_partido_id = pp.id WHERE pp.torneo_id = $torneo_id";
        if (($e = $run($sql)) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }
    if (torneo_import_tabla_existe($conn, 'planilla_partido')) {
        if (($e = $run("DELETE FROM planilla_partido WHERE torneo_id = $torneo_id")) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }

    $obligatorias = [
        "DELETE FROM partidos WHERE torneo_id = $torneo_id",
        "DELETE FROM posiciones WHERE torneo_id = $torneo_id",
        "DELETE FROM descuentos WHERE torneo_id = $torneo_id",
    ];
    foreach ($obligatorias as $sql) {
        if (($e = $run($sql)) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }

    if (torneo_import_tabla_existe($conn, 'torneos_desempate_criterios')) {
        if (($e = $run("DELETE FROM torneos_desempate_criterios WHERE torneo_id = $torneo_id")) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }

    if (($e = $run("DELETE FROM fechas_fixture WHERE torneo_id = $torneo_id")) !== null) {
        $conn->query('SET FOREIGN_KEY_CHECKS = 1');

        return $e;
    }

    if (torneo_import_tabla_existe($conn, 'jugadores_torneo')) {
        if (($e = $run("DELETE FROM jugadores_torneo WHERE torneo_id = $torneo_id")) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }
    if (torneo_import_tabla_existe($conn, 'club_recusas_arbitro')) {
        if (($e = $run("DELETE FROM club_recusas_arbitro WHERE torneo_id = $torneo_id")) !== null) {
            $conn->query('SET FOREIGN_KEY_CHECKS = 1');

            return $e;
        }
    }

    if (($e = $run("DELETE FROM equipos_torneo WHERE torneo_id = $torneo_id")) !== null) {
        $conn->query('SET FOREIGN_KEY_CHECKS = 1');

        return $e;
    }
    if (($e = $run("DELETE FROM zonas_torneo WHERE torneo_id = $torneo_id")) !== null) {
        $conn->query('SET FOREIGN_KEY_CHECKS = 1');

        return $e;
    }
    if (($e = $run("DELETE FROM torneos WHERE id = $torneo_id")) !== null) {
        $conn->query('SET FOREIGN_KEY_CHECKS = 1');

        return $e;
    }

    if (!$conn->query('SET FOREIGN_KEY_CHECKS = 1')) {
        return 'No se pudo reactivar comprobación de FK: ' . $conn->error;
    }

    return null;
}

function torneo_import_extraer_torneo_desde_sql(string $sql_raw): ?array
{
    if (!preg_match('/INSERT\s+INTO\s+torneos\s*\([^)]*\)\s*VALUES\s*\((.+?)\);/is', $sql_raw, $m)) {
        return null;
    }
    $vals = $m[1];
    $parts = preg_split('/,(?=(?:[^\'"]|\'[^\']*\'|"[^"]*")*$)/', $vals);
    if (count($parts) < 3) {
        return null;
    }
    $tid = (int) trim($parts[0]);
    $tnombre = trim(trim($parts[1]), " '");
    $tanno = (int) trim($parts[2]);
    if ($tid <= 0) {
        return null;
    }

    return ['id' => $tid, 'nombre' => $tnombre, 'año' => $tanno];
}

function torneo_import_mensaje_error_subida(int $cod): string
{
    switch ($cod) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'El archivo .sql supera el tamaño máximo permitido (upload_max_filesize / post_max_size en php.ini). Probá pegar el SQL en el cuadro de texto o aumentar esos límites.';
        case UPLOAD_ERR_PARTIAL:
            return 'La subida del archivo quedó incompleta. Intentá de nuevo.';
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'No hay carpeta temporal en el servidor para recibir el archivo.';
        case UPLOAD_ERR_CANT_WRITE:
            return 'No se pudo escribir el archivo subido en el servidor.';
        case UPLOAD_ERR_EXTENSION:
            return 'Una extensión de PHP bloqueó la subida del archivo.';
        default:
            return 'Error al subir el archivo (código ' . $cod . ').';
    }
}

/**
 * Lee el SQL del archivo adjunto y/o del textarea sql_export.
 *
 * @return array{0: string, 1: ?string} [sql, mensaje_si_falla_solo_archivo]
 */
function torneo_import_leer_sql_export_desde_request(array $post, array $files): array
{
    $sql = '';
    $errSubida = null;

    $fi = $files['sql_file'] ?? null;
    if (is_array($fi)) {
        $cod = (int) ($fi['error'] ?? UPLOAD_ERR_NO_FILE);
        $tmp = (string) ($fi['tmp_name'] ?? '');
        if ($cod === UPLOAD_ERR_OK && $tmp !== '') {
            if (!is_uploaded_file($tmp)) {
                return ['', 'No se pudo validar el archivo subido.'];
            }
            $sql = (string) file_get_contents($tmp);
        } elseif ($cod !== UPLOAD_ERR_NO_FILE) {
            $errSubida = $cod;
        }
    }

    if (trim($sql) === '') {
        $sql = trim((string) ($post['sql_export'] ?? ''));
    }

    if (trim($sql) === '' && $errSubida !== null) {
        return ['', torneo_import_mensaje_error_subida($errSubida)];
    }

    return [$sql, null];
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = 'info';
$paso = 'form';
$plan = null;
$totales_informe = null;
$sync_token_vista = null;
$sql_recordado = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    if (!empty($_GET['nuevo'])) {
        unset($_SESSION['torneo_import_sync']);
    }
    $flash = $_SESSION['torneo_import_flash'] ?? null;
    if (is_array($flash)) {
        unset($_SESSION['torneo_import_flash']);
        $mensaje = (string) ($flash['mensaje'] ?? '');
        $tipo_mensaje = (string) ($flash['tipo'] ?? 'info');
    }
    if (empty($_GET['nuevo'])) {
        $sessGet = $_SESSION['torneo_import_sync'] ?? null;
        if (is_array($sessGet) && !empty($sessGet['path']) && !empty($sessGet['token'])
            && (empty($sessGet['expires']) || time() <= (int) $sessGet['expires'])
            && is_readable((string) $sessGet['path'])) {
            $planGet = json_decode((string) file_get_contents((string) $sessGet['path']), true);
            if (is_array($planGet)) {
                $plan = $planGet;
                $sync_token_vista = (string) $sessGet['token'];
                $totales_informe = torneo_sync_plan_totales($plan);
                $paso = 'informe';
            }
        }
    }
}

$post_truncado = false;
$ajax_mode = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (($_POST['ajax'] ?? '') === '1');
$progress_token = (string) ($_POST['progress_token'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cl = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($cl > 0 && empty($_POST) && empty($_FILES)) {
        $mensaje = 'El servidor descartó el envío: suele pasar cuando el formulario supera post_max_size en php.ini (el POST llega vacío y no se ejecuta ninguna acción). Solución: pegá el SQL en el cuadro, subí un .sql más chico o aumentá post_max_size y upload_max_filesize y reiniciá Apache.';
        $tipo_mensaje = 'danger';
        $post_truncado = true;
    }
}

if (!$post_truncado && $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['aplicar_sync_confirm'])) {
    $token = (string) ($_POST['sync_token'] ?? '');
    $sess = $_SESSION['torneo_import_sync'] ?? null;
    if (!$sess || !is_array($sess) || empty($sess['token']) || empty($sess['path'])
        || !hash_equals((string) $sess['token'], $token)) {
        $mensaje = 'El informe de sincronización caducó o es inválido. Volvé a generarlo.';
        $tipo_mensaje = 'danger';
    } elseif (!empty($sess['expires']) && time() > (int) $sess['expires']) {
        unset($_SESSION['torneo_import_sync']);
        @unlink((string) $sess['path']);
        $mensaje = 'El informe expiró (1 h). Generá uno nuevo.';
        $tipo_mensaje = 'warning';
    } elseif (!is_readable((string) $sess['path'])) {
        $mensaje = 'No se encontró el archivo temporal del informe.';
        $tipo_mensaje = 'danger';
    } else {
        $doIns = !empty($_POST['aplicar_altas']);
        $doUpd = !empty($_POST['aplicar_modifs']);
        $doDel = !empty($_POST['aplicar_bajas']);
        if (!$doIns && !$doUpd && !$doDel) {
            $mensaje = 'Marcá al menos una acción: altas, modificaciones o bajas.';
            $tipo_mensaje = 'warning';
            $plan = json_decode((string) file_get_contents((string) $sess['path']), true);
            $totales_informe = is_array($plan) ? torneo_sync_plan_totales($plan) : null;
            $sync_token_vista = $token;
            $paso = 'informe';
        } else {
            $plan = json_decode((string) file_get_contents((string) $sess['path']), true);
            if (!is_array($plan)) {
                $mensaje = 'No se pudo leer el plan guardado.';
                $tipo_mensaje = 'danger';
            } else {
                $conn = $db->getConnection();
                $conn->autocommit(false);
                try {
                    $res = torneo_sync_apply_plan($conn, $plan, $doIns, $doUpd, $doDel);
                    if (!$res['ok']) {
                        $conn->rollback();
                        $conn->query('SET FOREIGN_KEY_CHECKS = 1');
                        $mensaje = 'Error al aplicar: ' . $res['error'];
                        $tipo_mensaje = 'danger';
                        $totales_informe = torneo_sync_plan_totales($plan);
                        $sync_token_vista = $token;
                        $paso = 'informe';
                    } else {
                        $conn->commit();
                        $conn->query('SET FOREIGN_KEY_CHECKS = 1');
                        @unlink((string) $sess['path']);
                        unset($_SESSION['torneo_import_sync']);
                        $det = implode('; ', $res['log']);
                        $mensaje = 'Cambios aplicados. ' . $det . ' Si tocaste partidos, podés '
                            . '<a href="admin_recalcular_posiciones.php">recalcular posiciones</a>.';
                        $tipo_mensaje = 'success';
                        auditLog('modificacion', 'torneo_import', 'Sincronización incremental (plan)', strip_tags($det));
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $conn->query('SET FOREIGN_KEY_CHECKS = 1');
                    $mensaje = 'Error: ' . $e->getMessage();
                    $tipo_mensaje = 'danger';
                } finally {
                    $conn->autocommit(true);
                }
            }
        }
    }
} elseif (!$post_truncado && $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['btn_analizar_sync'])) {
    $progTokA = torneo_import_progress_begin($progress_token);
    [$sql_raw, $err_read] = torneo_import_leer_sql_export_desde_request($_POST, $_FILES);
    $sql_recordado = $sql_raw;
    if ($err_read !== null) {
        if ($progTokA) {
            torneo_import_progress_finish($progTokA, false, $err_read);
        }
        $mensaje = $err_read;
        $tipo_mensaje = 'danger';
    } elseif (trim($sql_raw) === '') {
        if ($progTokA) {
            torneo_import_progress_finish($progTokA, false, 'Falta el SQL del export.');
        }
        $mensaje = 'Necesitás el SQL del export para analizar.';
        $tipo_mensaje = 'danger';
    } else {
        if ($progTokA) {
            torneo_import_progress_write($progTokA, 8, 'Leyendo torneo del SQL…', false, null);
        }
        $meta = torneo_import_extraer_torneo_desde_sql($sql_raw);
        if ($meta === null) {
            if ($progTokA) {
                torneo_import_progress_finish($progTokA, false, 'No se pudo leer el torneo del archivo.');
            }
            $mensaje = 'No se pudo leer el torneo del archivo. Usá el export oficial de «Exportar torneo».';
            $tipo_mensaje = 'danger';
        } else {
            $tid = (int) $meta['id'];
            $nombre_esc = $db->escape($meta['nombre']);
            $tanno = (int) $meta['año'];

            $r_id = $db->query("SELECT id, nombre, año FROM torneos WHERE id = $tid LIMIT 1");
            $existe_mismo_id = $r_id && $r_id->num_rows > 0;

            $r_nom = $db->query("SELECT id FROM torneos WHERE nombre = '$nombre_esc' AND año = $tanno LIMIT 1");
            $fila_nom = ($r_nom && $r_nom->num_rows > 0) ? $r_nom->fetch_assoc() : null;
            $conflicto_id = $fila_nom !== null && (int) $fila_nom['id'] !== $tid;

            if ($conflicto_id) {
                if ($progTokA) {
                    torneo_import_progress_finish($progTokA, false, 'Conflicto de nombre y año.');
                }
                $mensaje = 'Ya hay un torneo con el mismo nombre y año pero otro id. Corregí eso antes de sincronizar.';
                $tipo_mensaje = 'danger';
            } elseif (!$existe_mismo_id) {
                if ($progTokA) {
                    torneo_import_progress_finish($progTokA, true);
                }
                $mensaje = 'En destino no hay torneo con id ' . $tid . '. Para la primera carga usá «Importar torneo» sin informe.';
                $tipo_mensaje = 'info';
            } else {
                if ($progTokA) {
                    torneo_import_progress_write($progTokA, 18, 'Parseando INSERTs del export…', false, null);
                }
                $parsed = torneo_sync_parse_export_sql($sql_raw);
                if ($progTokA) {
                    torneo_import_progress_write($progTokA, 28, 'Comparando con la base local…', false, null);
                }
                $conn = $db->getConnection();
                $etiqSync = [
                    'zonas_torneo' => 'Divisiones',
                    'equipos_torneo' => 'Equipos',
                    'fechas_fixture' => 'Fechas fixture',
                    'partidos' => 'Partidos',
                    'descuentos' => 'Descuentos',
                    'posiciones' => 'Posiciones',
                    'torneos_desempate_criterios' => 'Desempates',
                    'torneos' => 'Torneo',
                ];
                $plan = torneo_sync_build_plan($conn, $parsed, $tid, function (int $step, int $total, string $table) use ($progTokA, $etiqSync): void {
                    if (!$progTokA) {
                        return;
                    }
                    $label = $etiqSync[$table] ?? $table;
                    $pct = 28 + (int) floor(62 * $step / max($total, 1));

                    torneo_import_progress_write($progTokA, min(93, $pct), 'Comparando: ' . $label . ' (' . $step . '/' . $total . ')', false, null);
                });
                $totales_informe = torneo_sync_plan_totales($plan);
                if ($progTokA) {
                    torneo_import_progress_write($progTokA, 95, 'Guardando informe…', false, null);
                }
                $token = bin2hex(random_bytes(16));
                $path = torneo_import_sync_plan_path($token);
                if (file_put_contents($path, json_encode($plan, JSON_UNESCAPED_UNICODE)) === false) {
                    if ($progTokA) {
                        torneo_import_progress_finish($progTokA, false, 'No se pudo guardar el informe temporal.');
                    }
                    $mensaje = 'No se pudo guardar el informe temporal.';
                    $tipo_mensaje = 'danger';
                    $plan = null;
                } else {
                    $_SESSION['torneo_import_sync'] = [
                        'token' => $token,
                        'path' => $path,
                        'expires' => time() + 3600,
                    ];
                    $sync_token_vista = $token;
                    $paso = 'informe';
                    if ($progTokA) {
                        torneo_import_progress_finish($progTokA, true);
                    }
                }
            }
        }
    }
} elseif (!$post_truncado && $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['btn_importar_torneo'])) {
    [$sql_raw, $err_read] = torneo_import_leer_sql_export_desde_request($_POST, $_FILES);
    if ($err_read !== null) {
        $mensaje = $err_read;
        $tipo_mensaje = 'danger';
    } elseif (trim($sql_raw) === '') {
        $mensaje = 'Pegá el SQL exportado del torneo o seleccioná un archivo .sql.';
        $tipo_mensaje = 'danger';
    } else {
        $meta = torneo_import_extraer_torneo_desde_sql($sql_raw);
        if ($meta === null) {
            $mensaje = 'No se pudo identificar el torneo dentro del SQL. Asegurate de pegar exactamente lo generado por «Exportar torneo».';
            $tipo_mensaje = 'danger';
        } else {
            $tid = (int) $meta['id'];
            $tnombre = $meta['nombre'];
            $tanno = (int) $meta['año'];
            $nombre_esc = $db->escape($tnombre);
            $sincronizar = !empty($_POST['sincronizar_si_existe']);

            $r_id = $db->query("SELECT id, nombre, año FROM torneos WHERE id = $tid LIMIT 1");
            $existe_mismo_id = $r_id && $r_id->num_rows > 0;

            $r_nom = $db->query("SELECT id FROM torneos WHERE nombre = '$nombre_esc' AND año = $tanno LIMIT 1");
            $fila_nom = ($r_nom && $r_nom->num_rows > 0) ? $r_nom->fetch_assoc() : null;
            $conflicto_id = $fila_nom !== null && (int) $fila_nom['id'] !== $tid;

            if ($conflicto_id) {
                $mensaje = 'Ya existe un torneo con el mismo nombre y año pero con otro id ('
                    . (int) $fila_nom['id'] . '). El archivo usa id ' . $tid . '.';
                $tipo_mensaje = 'danger';
            } elseif (!$sincronizar && ($existe_mismo_id || $fila_nom !== null)) {
                $ex = $existe_mismo_id ? $r_id->fetch_assoc() : $db->query("SELECT nombre, año FROM torneos WHERE nombre = '$nombre_esc' AND año = $tanno LIMIT 1")->fetch_assoc();
                $mensaje = 'Ese torneo ya existe (' . htmlspecialchars($ex['nombre']) . ' ' . (int) $ex['año'] . '). '
                    . 'Usá «Generar informe de sincronización» o marcá reemplazo total.';
                $tipo_mensaje = 'warning';
            } else {
                $conn = $db->getConnection();
                $conn->autocommit(false);
                $ok = true;
                $error_detalle = '';
                $progTokI = torneo_import_progress_begin($progress_token);
                try {
                    if ($sincronizar && $existe_mismo_id) {
                        if ($progTokI) {
                            torneo_import_progress_write($progTokI, 5, 'Reemplazo total: limpiando datos del torneo…', false, null);
                        }
                        $err_purge = torneo_import_purgar_torneo($conn, $tid);
                        if ($err_purge !== null) {
                            $ok = false;
                            $error_detalle = $err_purge;
                        } elseif ($progTokI) {
                            torneo_import_progress_write($progTokI, 14, 'Ejecutando importación SQL…', false, null);
                        }
                    } elseif ($progTokI) {
                        torneo_import_progress_write($progTokI, 8, 'Ejecutando importación SQL…', false, null);
                    }

                    if ($ok) {
                        $conn->query('SET FOREIGN_KEY_CHECKS = 0');
                        $stmts = torneo_import_split_sql_statements($sql_raw);
                        $stmts = array_values(array_filter($stmts, static function (string $s): bool {
                            $t = trim($s);

                            return $t !== '' && !preg_match('/^\s*--/', $t);
                        }));
                        $nSt = count($stmts);
                        if ($nSt === 0) {
                            $ok = false;
                            $error_detalle = 'No se encontraron sentencias SQL ejecutables.';
                        }
                        foreach ($stmts as $i => $stmt) {
                            if (!$ok) {
                                break;
                            }
                            if (!$conn->query($stmt)) {
                                $ok = false;
                                $error_detalle = $conn->error;
                                break;
                            }
                            if ($progTokI && $nSt > 0) {
                                $base = ($sincronizar && $existe_mismo_id) ? 14 : 8;
                                $pct = $base + (int) floor((97 - $base) * ($i + 1) / $nSt);
                                torneo_import_progress_write($progTokI, min(97, $pct), 'Sentencia SQL ' . ($i + 1) . ' / ' . $nSt, false, null);
                            }
                        }
                        $conn->query('SET FOREIGN_KEY_CHECKS = 1');
                    }

                    if ($ok) {
                        $conn->commit();
                        $mensaje = $sincronizar && $existe_mismo_id
                            ? 'Torneo actualizado (reemplazo total): ' . htmlspecialchars($tnombre) . " ($tanno)."
                            : 'Torneo importado correctamente: ' . htmlspecialchars($tnombre) . " ($tanno).";
                        $tipo_mensaje = 'success';
                        auditLog($sincronizar && $existe_mismo_id ? 'modificacion' : 'alta', 'torneo_import', $tnombre . ' (' . $tanno . ')', $sincronizar && $existe_mismo_id ? 'Reemplazo total SQL' : 'Importación clásica SQL');
                        if ($progTokI) {
                            torneo_import_progress_finish($progTokI, true);
                        }
                    } else {
                        $conn->rollback();
                        $conn->query('SET FOREIGN_KEY_CHECKS = 1');
                        $mensaje = "Error al importar. Se revirtieron los cambios.\nDetalle: " . $error_detalle;
                        $tipo_mensaje = 'danger';
                        if ($progTokI) {
                            torneo_import_progress_finish($progTokI, false, $error_detalle !== '' ? $error_detalle : 'Error al importar.');
                        }
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $conn->query('SET FOREIGN_KEY_CHECKS = 1');
                    $mensaje = 'Error al importar: ' . $e->getMessage();
                    $tipo_mensaje = 'danger';
                    if ($progTokI) {
                        torneo_import_progress_finish($progTokI, false, $e->getMessage());
                    }
                } finally {
                    $conn->autocommit(true);
                }
            }
        }
    }
}

$hay_informe = $paso === 'informe' && is_array($plan) && $sync_token_vista;

if ($ajax_mode) {
    header('Content-Type: application/json; charset=UTF-8');
    if ($post_truncado) {
        echo json_encode(['ok' => false, 'message' => $mensaje, 'level' => 'danger'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($hay_informe) {
        if ($progress_token !== '') {
            torneo_import_progress_delete($progress_token);
        }
        echo json_encode(['ok' => true, 'redirect' => 'torneo_import.php'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($tipo_mensaje === 'success') {
        $_SESSION['torneo_import_flash'] = ['tipo' => $tipo_mensaje, 'mensaje' => $mensaje];
        if ($progress_token !== '') {
            torneo_import_progress_delete($progress_token);
        }

        echo json_encode(['ok' => true, 'redirect' => 'torneo_import.php'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'message' => $mensaje, 'level' => $tipo_mensaje], JSON_UNESCAPED_UNICODE);
    exit;
}

$etiquetasTabla = [
    'torneos' => 'Torneo',
    'zonas_torneo' => 'Divisiones',
    'equipos_torneo' => 'Equipos',
    'fechas_fixture' => 'Fechas fixture',
    'partidos' => 'Partidos',
    'descuentos' => 'Descuentos',
    'posiciones' => 'Posiciones',
    'torneos_desempate_criterios' => 'Desempates',
];

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Importar torneo - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .progress-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.35);
            z-index: 1050;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div id="progressOverlay" class="progress-overlay">
    <div class="card shadow" style="max-width: 520px; width: 100%;">
        <div class="card-body">
            <h5 class="mb-2" id="progressTitle">Procesando...</h5>
            <p class="small text-muted mb-2">No cierres esta ventana hasta que termine.</p>
            <div class="progress" role="progressbar" aria-label="Progreso de importación">
                <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%">0%</div>
            </div>
            <p id="progressHint" class="small text-muted mt-2 mb-0">Iniciando...</p>
        </div>
    </div>
</div>
<div class="container mt-4 mb-4">
        <h1 class="mb-3">Importar / sincronizar torneo</h1>

        <p class="small text-muted">
            <strong>Exportar torneo</strong> genera un <code>.sql</code> con datos de ese torneo.
            Podés <strong>importar en blanco</strong>, <strong>reemplazar todo</strong> el torneo existente o armar un
            <strong>informe incremental</strong> (altas, cambios y bajas por separado).
        </p>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo htmlspecialchars($tipo_mensaje); ?>">
                <?php if ($tipo_mensaje === 'success'): ?>
                    <?php echo $mensaje; ?>
                <?php else: ?>
                    <span style="white-space: pre-line;"><?php echo htmlspecialchars($mensaje); ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($hay_informe): ?>
            <div class="card border-primary mb-4">
                <div class="card-header"><strong>Informe de sincronización</strong> — torneo id <?php echo (int) ($plan['torneo_id'] ?? 0); ?>
                    (<?php echo htmlspecialchars((string) ($plan['torneo_nombre'] ?? '')); ?>)</div>
                <div class="card-body">
                    <?php if ($totales_informe): ?>
                    <p class="mb-2">Resumen: <strong><?php echo (int) $totales_informe['inserts']; ?></strong> altas,
                        <strong><?php echo (int) $totales_informe['updates']; ?></strong> filas con diferencias,
                        <strong><?php echo (int) $totales_informe['deletes']; ?></strong> bajas en destino.</p>
                    <?php endif; ?>

                    <p class="small text-muted">Marcá <strong>solo</strong> lo que querés aplicar. Orden interno: primero bajas, luego modificaciones, luego altas.</p>

                    <?php
                    $maxDet = 15;
                    foreach (['deletes' => 'Bajas (solo en destino)', 'updates' => 'Modificaciones', 'inserts' => 'Altas (faltan en destino)'] as $clave => $titulo) {
                        $bloque = $plan[$clave] ?? [];
                        if ($bloque === []) {
                            continue;
                        }
                        echo '<h6 class="mt-3">' . htmlspecialchars($titulo) . '</h6>';
                        echo '<ul class="small list-unstyled">';
                        foreach ($bloque as $tabla => $items) {
                            if ($items === []) {
                                continue;
                            }
                            $nt = count($items);
                            $et = $etiquetasTabla[$tabla] ?? $tabla;
                            echo '<li class="mb-2"><strong>' . htmlspecialchars($et) . '</strong> (' . $nt . ')';
                            if ($clave === 'deletes' && $nt <= $maxDet) {
                                echo ': id ' . implode(', ', array_map('intval', $items));
                            } elseif ($clave === 'inserts' && $nt <= $maxDet) {
                                $ids = array_map(function ($r) {
                                    return (int) ($r['id'] ?? 0);
                                }, $items);
                                echo ': id ' . implode(', ', $ids);
                            } elseif ($clave === 'updates') {
                                $muestra = array_slice($items, 0, min(5, $nt));
                                foreach ($muestra as $it) {
                                    $id = (int) ($it['id'] ?? 0);
                                    $campos = array_keys($it['cambios'] ?? []);
                                    echo '<br>· id ' . $id . ': ' . htmlspecialchars(implode(', ', $campos));
                                }
                                if ($nt > 5) {
                                    echo '<br>· … y ' . ($nt - 5) . ' más';
                                }
                            }
                            if ($clave === 'deletes' && $nt > $maxDet) {
                                echo ' (mostrando primeras; total ' . $nt . ')';
                            }
                            echo '</li>';
                        }
                        echo '</ul>';
                    }
                    ?>

                    <form method="post" class="border-top pt-3 mt-3">
                        <input type="hidden" name="sync_token" value="<?php echo htmlspecialchars($sync_token_vista); ?>">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="aplicar_bajas" value="1" id="ch_bajas">
                            <label class="form-check-label" for="ch_bajas"><strong>Aplicar bajas</strong> (eliminar en destino lo que no está en el export)</label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="aplicar_modifs" value="1" id="ch_mod">
                            <label class="form-check-label" for="ch_mod"><strong>Aplicar modificaciones</strong> (actualizar filas distintas, p. ej. goles o fecha jugada)</label>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="aplicar_altas" value="1" id="ch_altas">
                            <label class="form-check-label" for="ch_altas"><strong>Aplicar altas</strong> (insertar filas que solo están en el export)</label>
                        </div>
                        <button type="submit" name="aplicar_sync_confirm" value="1" class="btn btn-primary">Aplicar lo seleccionado</button>
                        <a href="torneo_import.php?nuevo=1" class="btn btn-outline-secondary">Cancelar y volver</a>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$hay_informe): ?>
        <form method="post" enctype="multipart/form-data" class="card card-body mb-3">
            <div class="mb-3">
                <label for="sql_file" class="form-label">Archivo .sql (opcional)</label>
                <input type="file" name="sql_file" id="sql_file" class="form-control" accept=".sql">
            </div>
            <div class="mb-3">
                <label for="sql_export" class="form-label">O pegar SQL aquí</label>
                <textarea name="sql_export" id="sql_export" class="form-control" rows="16" spellcheck="false" placeholder="Export de «Exportar torneo»..."><?php echo htmlspecialchars($sql_recordado); ?></textarea>
            </div>
            <div class="mb-3 form-check">
                <input class="form-check-input" type="checkbox" name="sincronizar_si_existe" value="1" id="sync_chk">
                <label class="form-check-label" for="sync_chk">
                    <strong>Reemplazo total</strong> del torneo con el mismo id (borra todo y ejecuta el SQL; no usa informe incremental).
                </label>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" name="btn_importar_torneo" value="1" class="btn btn-primary">Importar torneo</button>
                <button type="submit" name="btn_analizar_sync" value="1" class="btn btn-outline-primary">Generar informe de sincronización</button>
                <a href="admin.php" class="btn btn-outline-secondary">Panel</a>
            </div>
            <p class="small text-muted mt-2 mb-0">El informe solo se genera si en destino <strong>ya existe</strong> el torneo con el <strong>mismo id</strong> que el archivo.</p>
        </form>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            const form = document.querySelector('form[enctype="multipart/form-data"]');
            const overlay = document.getElementById('progressOverlay');
            const progressBar = document.getElementById('progressBar');
            const progressTitle = document.getElementById('progressTitle');
            const progressHint = document.getElementById('progressHint');
            if (!form || !overlay || !progressBar || !progressTitle || !progressHint) {
                return;
            }

            const setProgress = function (value) {
                const pct = Math.max(0, Math.min(100, value));
                progressBar.style.width = pct + '%';
                progressBar.textContent = pct + '%';
            };

            form.addEventListener('submit', function (event) {
                const submitter = event.submitter;
                const actionName = submitter && submitter.name ? submitter.name : '';
                if (actionName !== 'btn_importar_torneo' && actionName !== 'btn_analizar_sync') {
                    return;
                }

                event.preventDefault();

                let input = form.querySelector('input[name="progress_token"]');
                if (!input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'progress_token';
                    form.appendChild(input);
                }
                const bytes = new Uint8Array(16);
                crypto.getRandomValues(bytes);
                let token = '';
                for (let i = 0; i < bytes.length; i++) {
                    token += bytes[i].toString(16).padStart(2, '0');
                }
                input.value = token;

                const fd = new FormData(form);
                fd.set('ajax', '1');
                fd.set(actionName, (submitter && submitter.value) ? submitter.value : '1');

                progressTitle.textContent = actionName === 'btn_importar_torneo'
                    ? 'Importando torneo…'
                    : 'Generando informe de sincronización…';
                progressHint.textContent = 'Subiendo y conectando…';
                overlay.style.display = 'flex';
                setProgress(0);

                const allBtns = form.querySelectorAll('button, input[type="submit"]');
                allBtns.forEach(function (btn) {
                    btn.disabled = true;
                });

                const pollUrl = 'torneo_import_progress.php?token=' + encodeURIComponent(token);
                const pollId = setInterval(function () {
                    fetch(pollUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                        .then(function (r) {
                            return r.json();
                        })
                        .then(function (d) {
                            if (!d || d.ok === false) {
                                return;
                            }
                            if (typeof d.pct === 'number') {
                                setProgress(d.pct);
                            }
                            if (d.step) {
                                progressHint.textContent = d.step;
                            }
                            if (d.error) {
                                progressHint.textContent = d.error;
                            }
                            if (d.done) {
                                setProgress(100);
                            }
                        })
                        .catch(function () {});
                }, 280);

                const action = form.getAttribute('action') || 'torneo_import.php';
                fetch(action, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(function (r) {
                        return r.json();
                    })
                    .then(function (data) {
                        clearInterval(pollId);
                        if (data.ok && data.redirect) {
                            setProgress(100);
                            window.location.href = data.redirect;
                            return;
                        }
                        overlay.style.display = 'none';
                        allBtns.forEach(function (btn) {
                            btn.disabled = false;
                        });
                        alert(data.message || 'No se pudo completar la operación.');
                    })
                    .catch(function () {
                        clearInterval(pollId);
                        overlay.style.display = 'none';
                        allBtns.forEach(function (btn) {
                            btn.disabled = false;
                        });
                        alert('Error de red o respuesta inválida. Si el proceso era largo, revisá si igualmente se aplicó el cambio.');
                    });
            });
        })();
    </script>
</body>
</html>
