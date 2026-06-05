<?php
/**
 * Backup y Restore - Administración
 * - Backup total: exporta TODAS las tablas del sistema
 * - Backup personalizado: exporta solo las tablas que elijas (para llevar datos a otra web con la misma estructura)
 * - Restore total / personalizado
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';

requireAuth();
if (!tienePermiso('backup_restore')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = 'info';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && isset($_GET['msg'])) {
    $mensaje = (string) $_GET['msg'];
    $tipo_mensaje = isset($_GET['tipo']) ? (string) $_GET['tipo'] : 'info';
}

// Constante para validar archivos de backup generados por el sistema
define('BACKUP_HEADER_TOTAL', '-- FADISISTEMA_BACKUP_TOTAL');
define('BACKUP_HEADER_CUSTOM', '-- FADISISTEMA_BACKUP_PERSONALIZADO');

// Carpeta para restaurar desde archivo ya subido por FTP (evita límites de upload)
define('BACKUP_RESTORE_UPLOADS_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'backup_restore_uploads');
if (!is_dir(BACKUP_RESTORE_UPLOADS_DIR)) {
    @mkdir(BACKUP_RESTORE_UPLOADS_DIR, 0750);
    @file_put_contents(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . '.htaccess', "Deny from all\n");
}

/**
 * Convierte valor de ini (ej. "8M", "128M") a bytes.
 */
function parse_ini_size($val) {
    if ($val === '' || $val === null) return 0;
    $val = trim($val);
    $unit = strtoupper(substr($val, -1));
    $num = (int) $val;
    if ($unit === 'G') return $num * 1024 * 1024 * 1024;
    if ($unit === 'M') return $num * 1024 * 1024;
    if ($unit === 'K') return $num * 1024;
    return $num;
}

/**
 * Parte un SQL en sentencias sin cortar dentro de cadenas (evita que ;\n dentro de INSERT rompa el restore).
 * Devuelve array de sentencias completas. Reune fragmentos que quedaron cortados (ej. por ;\n en un valor).
 */
function sql_split_statements($contenido) {
    $raw = preg_split('/;\s*\n/', $contenido);
    $sentencias = [];
    $buffer = '';
    $keywords = '/^(SET\s+NAMES|SET\s+FOREIGN_KEY|DELETE\s+FROM|INSERT\s+INTO|SET\s+)/i';
    foreach ($raw as $piece) {
        $piece = trim($piece);
        if ($piece === '') continue;
        // Quitar líneas de comentario al inicio para reconocer INSERT/SET/DELETE que vienen después de "-- Tabla: xxx"
        $piece_trim = $piece;
        while (preg_match('/^\s*(--[^\n]*\n?|\s+)/s', $piece_trim, $m)) {
            $piece_trim = substr($piece_trim, strlen($m[0]));
        }
        $starts_stmt = (bool) preg_match($keywords, $piece_trim);
        if ($starts_stmt && $buffer !== '') {
            $sentencias[] = $buffer;
            $buffer = '';
        }
        if ($buffer !== '') $buffer .= ";\n";
        $buffer .= $piece;
    }
    if ($buffer !== '') $sentencias[] = $buffer;
    return $sentencias;
}

/**
 * Extrae del contenido de un backup personalizado la lista de tablas y filas por tabla (para vista previa).
 * Devuelve array de ['tabla' => string, 'filas' => int], orden igual que en el archivo.
 */
function parse_backup_preview($contenido) {
    $sentencias = sql_split_statements($contenido);
    $tablas_filas = []; // tabla => filas (acumulado por si hay varios INSERT de la misma tabla)
    foreach ($sentencias as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') continue;
        if (preg_match('/^\s*DELETE\s+FROM\s+`([^`]+)`/i', $stmt, $m)) {
            $t = $m[1];
            if (!isset($tablas_filas[$t])) $tablas_filas[$t] = 0;
        } elseif (preg_match('/^\s*(?:--[^\n]*\n)*\s*INSERT\s+INTO\s+`([^`]+)`/i', $stmt, $m)) {
            $t = $m[1];
            if (!isset($tablas_filas[$t])) $tablas_filas[$t] = 0;
            // Contar filas: VALUES (x),(y),(z) -> contar "),\n(" o "),(" y sumar 1
            if (preg_match('/\bVALUES\s*\((.*)\)\s*$/is', $stmt, $vm)) {
                $vals = $vm[1];
                $n = 1 + preg_match_all('/\),\s*\(/s', $vals);
                $tablas_filas[$t] += $n;
            }
        }
    }
    return $tablas_filas;
}

/**
 * Parsea un valor SQL desde la posición $pos: NULL, número o 'string'.
 * Devuelve [valor_normalizado, nueva_posición]. Valor como string para comparación (NULL => '').
 */
function parse_sql_value_at($s, $pos) {
    $len = strlen($s);
    while ($pos < $len && (ctype_space($s[$pos]) || $s[$pos] === ',')) $pos++;
    if ($pos >= $len) return [null, $pos];
    if (strtoupper(substr($s, $pos, 4)) === 'NULL') return ['', $pos + 4];
    if ($s[$pos] === "'") {
        $pos++;
        $v = '';
        while ($pos < $len) {
            if ($s[$pos] === "\\") { $pos++; if ($pos < $len) $v .= $s[$pos++]; continue; }
            if ($s[$pos] === "'") {
                if ($pos + 1 < $len && $s[$pos + 1] === "'") { $v .= "'"; $pos += 2; continue; }
                return [$v, $pos + 1];
            }
            $v .= $s[$pos++];
        }
        return [$v, $pos];
    }
    $start = $pos;
    if ($s[$pos] === '-' && $pos + 1 < $len && is_numeric($s[$pos + 1])) $pos++;
    while ($pos < $len && (ctype_digit($s[$pos]) || $s[$pos] === '.')) $pos++;
    if ($pos > $start) return [substr($s, $start, $pos - $start), $pos];
    return [null, $pos];
}

/** Parsea una fila "(v1,v2,v3)" y devuelve array de valores (como string para comparar). */
function parse_sql_row($s) {
    $s = trim($s);
    if ($s === '' || $s[0] !== '(') return [];
    $pos = 1;
    $len = strlen($s);
    $row = [];
    while ($pos < $len) {
        list($v, $pos) = parse_sql_value_at($s, $pos);
        $row[] = $v;
        while ($pos < $len && (ctype_space($s[$pos]) || $s[$pos] === ',')) $pos++;
        if ($pos >= $len || $s[$pos] === ')') break;
    }
    return $row;
}

/**
 * Extrae de una sentencia INSERT la tabla, columnas y filas (cada fila = array de valores en orden).
 * La lista de columnas en el backup es (`col1`,`col2`,`col3`) — varias columnas entre backticks.
 */
function parse_insert_to_rows($stmt) {
    $stmt = trim($stmt);
    if (preg_match('/^\s*(?:--[^\n]*\n)*\s*INSERT\s+INTO\s+`([^`]+)`\s*\((.+?)\)\s*VALUES/is', $stmt, $m)) {
        $tabla = $m[1];
        $col_str = trim(str_replace('`', '', $m[2]));
        $cols = $col_str === '' ? [] : array_map('trim', explode(',', $col_str));
    } else {
        return null;
    }
    if (!preg_match('/\bVALUES\s*(.+)\s*$/is', $stmt, $vm)) return ['tabla' => $tabla, 'columns' => $cols, 'rows' => []];
    $vals_section = trim($vm[1]);
    $rows = [];
    $pos = 0;
    $len = strlen($vals_section);
    while ($pos < $len) {
        while ($pos < $len && (ctype_space($vals_section[$pos]) || $vals_section[$pos] === ',')) $pos++;
        if ($pos >= $len) break;
        if ($vals_section[$pos] !== '(') break;
        $depth = 0;
        $start = $pos;
        $in_str = false;
        $escape = false;
        for ($i = $pos; $i < $len; $i++) {
            $c = $vals_section[$i];
            if ($escape) { $escape = false; continue; }
            if ($c === "\\" && $in_str) { $escape = true; continue; }
            if (!$in_str && $c === "'") { $in_str = true; continue; }
            if ($in_str && $c === "'") {
                if ($i + 1 < $len && $vals_section[$i + 1] === "'") { $i++; continue; }
                $in_str = false;
                continue;
            }
            if (!$in_str) {
                if ($c === '(') $depth++;
                elseif ($c === ')') { $depth--; if ($depth === 0) { $row_str = substr($vals_section, $start, $i - $start + 1); $rows[] = parse_sql_row($row_str); $pos = $i + 1; break; } }
            }
        }
        if ($depth !== 0) break;
    }
    return ['tabla' => $tabla, 'columns' => $cols, 'rows' => $rows];
}

/**
 * Devuelve las columnas de la clave primaria de una tabla.
 */
function get_primary_key_columns($db, $tabla) {
    $r = $db->query("SHOW KEYS FROM `" . $db->escape($tabla) . "` WHERE Key_name = 'PRIMARY' ORDER BY Seq_in_index");
    if (!$r || $r->num_rows === 0) return ['id'];
    $cols = [];
    while ($row = $r->fetch_assoc()) $cols[] = $row['Column_name'];
    return $cols;
}

/**
 * Del contenido de un backup (total o personalizado), extrae por tabla: columnas y filas (cada fila asociativa col=>valor).
 */
function backup_content_to_table_data($contenido) {
    $sentencias = sql_split_statements($contenido);
    $por_tabla = [];
    foreach ($sentencias as $stmt) {
        $parsed = parse_insert_to_rows($stmt);
        if ($parsed === null) continue;
        $t = $parsed['tabla'];
        $cols = $parsed['columns'];
        if (!isset($por_tabla[$t])) $por_tabla[$t] = ['columns' => $cols, 'rows' => []];
        foreach ($parsed['rows'] as $row_vals) {
            if (count($row_vals) !== count($cols)) continue;
            $por_tabla[$t]['rows'][] = array_combine($cols, $row_vals);
        }
    }
    return $por_tabla;
}

/**
 * Compara datos del backup con filas actuales de la tabla. Clave = concatenación de valores PK.
 * Devuelve ['iguales'=>n, 'actualizar'=>[[key, row_db, row_backup],...], 'agregar'=>[row,...], 'eliminar'=>[[key, row_db],...], 'pk'=>[...]]
 */
function compare_table_data($backup_rows, $db_rows, $pk_columns) {
    $make_key = function ($row) use ($pk_columns) {
        $row_lower = [];
        foreach ($row as $k => $v) $row_lower[strtolower($k)] = $v;
        $p = [];
        foreach ($pk_columns as $c) {
            $v = $row_lower[strtolower($c)] ?? $row[$c] ?? '';
            $p[] = (string)$v;
        }
        return implode("\t", $p);
    };
    $backup_by_key = [];
    foreach ($backup_rows as $r) {
        $k = $make_key($r);
        $backup_by_key[$k] = $r;
    }
    $db_by_key = [];
    foreach ($db_rows as $r) {
        $k = $make_key($r);
        $db_by_key[$k] = $r;
    }
    $iguales = 0;
    $actualizar = [];
    $agregar = [];
    $eliminar = [];
    foreach ($backup_by_key as $key => $row_b) {
        if (!isset($db_by_key[$key])) {
            $agregar[] = $row_b;
            continue;
        }
        $row_db = $db_by_key[$key];
        $same = true;
        $db_lower = [];
        foreach ($row_db as $k => $v) $db_lower[strtolower($k)] = $v;
        foreach ($row_b as $col => $val) {
            $v_db = isset($db_lower[strtolower($col)]) ? (string)$db_lower[strtolower($col)] : (isset($row_db[$col]) ? (string)$row_db[$col] : '');
            if ((string)$val !== $v_db) { $same = false; break; }
        }
        if ($same) $iguales++;
        else $actualizar[] = [$key, $row_db, $row_b];
    }
    foreach ($db_by_key as $key => $row_db) {
        if (!isset($backup_by_key[$key])) $eliminar[] = [$key, $row_db];
    }
    return ['iguales' => $iguales, 'actualizar' => $actualizar, 'agregar' => $agregar, 'eliminar' => $eliminar, 'pk' => $pk_columns];
}

/**
 * Si la sentencia es DELETE FROM `tabla` o INSERT INTO `tabla`, devuelve el nombre de la tabla; si no, null.
 */
function sql_statement_table($stmt) {
    $s = $stmt;
    while (preg_match('/^\s*(--[^\n]*\n?|\s+)/s', $s, $m)) {
        $s = substr($s, strlen($m[0]));
    }
    if (preg_match('/^DELETE\s+FROM\s+`([^`]+)`/i', $s, $m)) return $m[1];
    if (preg_match('/^INSERT\s+INTO\s+`([^`]+)`/i', $s, $m)) return $m[1];
    return null;
}

/** Devuelve true si la sentencia (quitando comentarios al inicio) es SET/DELETE/INSERT que debemos ejecutar. */
function sql_statement_should_run($stmt) {
    $s = $stmt;
    while (preg_match('/^\s*(--[^\n]*\n?|\s+)/s', $s, $m)) {
        $s = substr($s, strlen($m[0]));
    }
    return $s !== '' && (
        strpos($s, 'SET NAMES') === 0 || strpos($s, 'SET FOREIGN_KEY') === 0
        || strpos($s, 'DELETE FROM') === 0 || strpos($s, 'INSERT INTO') === 0
        || strpos($s, 'SET ') === 0
    );
}

// --- Acción: descargar backup total ---
if (isset($_GET['accion']) && $_GET['accion'] === 'backup_total') {
    @ini_set('max_execution_time', 300);
    @ini_set('memory_limit', '256M');
    set_time_limit(300);

    // Tablas del sistema en orden respetando claves foráneas (padres antes que hijas).
    // Nota: el backup personalizado usa SHOW TABLES (todas las que existan en la BD).
    // El backup total solo incluye estas + cualquier otra que exista y se agregue abajo al final.
    $tablas_orden_insert = [
        'torneos', 'categorias', 'clubes', 'zonas_torneo', 'equipos_torneo',
        'fechas_fixture', 'partidos', 'copa_penales', 'posiciones',
        'plantillas_fixture', 'plantillas_fixture_detalle',
        'personas', 'ligas_arbitros', 'fichajes_torneo', 'club_recusas_arbitro',
        'usuarios', 'usuario_permisos', 'accesos_delegados',
        'informes_jornadas', 'informes_jornadas_arbitro', 'audit_log',
        'planilla_partido', 'planilla_linea', 'planilla_incidencia_detalle', 'planilla_excluidos',
        'descuentos', 'ascensos_descensos', 'jugadores_torneo',
        'boletines', 'descargas', 'publicidad_bloques', 'publicidad_bloque_ubicaciones', 'publicidad',
    ];

    // Cualquier tabla extra en la BD (migraciones futuras) que no esté en la lista:
    $r_extra = $db->query('SHOW TABLES');
    $existentes = [];
    if ($r_extra) {
        while ($row = $r_extra->fetch_array()) {
            $existentes[] = $row[0];
        }
    }
    $conocidas = array_flip($tablas_orden_insert);
    $extras = [];
    foreach ($existentes as $t) {
        if (!isset($conocidas[$t])) {
            $extras[] = $t;
        }
    }
    sort($extras);
    $tablas_orden_insert = array_merge($tablas_orden_insert, $extras);
    $tablas_orden_delete = array_reverse($tablas_orden_insert);
    $salida = BACKUP_HEADER_TOTAL . "\n";
    $salida .= "-- Generado: " . date('Y-m-d H:i:s') . "\n";
    $salida .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tablas_orden_delete as $tabla) {
        $res = $db->query("SHOW TABLES LIKE '" . $db->escape($tabla) . "'");
        if ($res && $res->num_rows > 0) {
            $salida .= "DELETE FROM `$tabla`;\n";
        }
    }
    $salida .= "\n";

    foreach ($tablas_orden_insert as $tabla) {
        $res = $db->query("SHOW TABLES LIKE '" . $db->escape($tabla) . "'");
        if (!$res || $res->num_rows === 0) continue;

        $res = $db->query("SELECT * FROM `$tabla`");
        if (!$res) continue;

        $salida .= "-- Tabla: $tabla\n";
        $num_rows = $res->num_rows;
        if ($num_rows > 0) {
            $row = $res->fetch_assoc();
            $cols = array_keys($row);
            $col_list = '`' . implode('`,`', $cols) . '`';
            $vals = [];
            do {
                $v = [];
                foreach ($cols as $c) {
                    if ($row[$c] === null) $v[] = 'NULL';
                    else $v[] = "'" . $db->escape($row[$c]) . "'";
                }
                $vals[] = '(' . implode(',', $v) . ')';
            } while ($row = $res->fetch_assoc());

            $chunk = 50;
            for ($i = 0; $i < count($vals); $i += $chunk) {
                $slice = array_slice($vals, $i, $chunk);
                $salida .= "INSERT INTO `$tabla` ($col_list) VALUES\n" . implode(",\n", $slice) . ";\n";
            }
        }
        $salida .= "\n";
    }

    $salida .= "SET FOREIGN_KEY_CHECKS=1;\n";
    $nombre = 'backup_total_' . date('Y-m-d_His') . '.sql';
    if (esAdmin() && !empty($_GET['guardar_servidor']) && is_dir(BACKUP_RESTORE_UPLOADS_DIR)) {
        @file_put_contents(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . $nombre, $salida);
    }
    header('Content-Type: application/octet-stream; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    echo $salida;
    exit;
}

// --- Acción: descargar backup personalizado (tablas elegidas) ---
if (isset($_GET['accion']) && $_GET['accion'] === 'backup_personalizado' && !empty($_GET['tablas']) && is_array($_GET['tablas'])) {
    @ini_set('max_execution_time', 300);
    @ini_set('memory_limit', '256M');
    set_time_limit(300);

    $r = $db->query("SHOW TABLES");
    $tablas_existentes = [];
    if ($r) while ($row = $r->fetch_array()) $tablas_existentes[] = $row[0];

    $tablas_seleccionadas = [];
    foreach ($_GET['tablas'] as $t) {
        $t = trim($t);
        if ($t !== '' && in_array($t, $tablas_existentes)) $tablas_seleccionadas[] = $t;
    }
    $tablas_seleccionadas = array_unique($tablas_seleccionadas);
    if (empty($tablas_seleccionadas)) {
        header('Location: backup_restore.php?error=tablas_vacias');
        exit;
    }

    $tablas_orden_delete = array_reverse($tablas_seleccionadas);
    $salida = BACKUP_HEADER_CUSTOM . "\n";
    $salida .= "-- Tablas: " . implode(', ', $tablas_seleccionadas) . "\n";
    $salida .= "-- Generado: " . date('Y-m-d H:i:s') . "\n";
    $salida .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tablas_orden_delete as $tabla) {
        $salida .= "DELETE FROM `$tabla`;\n";
    }
    $salida .= "\n";

    foreach ($tablas_seleccionadas as $tabla) {
        $res = $db->query("SELECT * FROM `$tabla`");
        if (!$res) continue;

        $salida .= "-- Tabla: $tabla\n";
        $num_rows = $res->num_rows;
        if ($num_rows > 0) {
            $row = $res->fetch_assoc();
            $cols = array_keys($row);
            $col_list = '`' . implode('`,`', $cols) . '`';
            $vals = [];
            do {
                $v = [];
                foreach ($cols as $c) {
                    if ($row[$c] === null) $v[] = 'NULL';
                    else $v[] = "'" . $db->escape($row[$c]) . "'";
                }
                $vals[] = '(' . implode(',', $v) . ')';
            } while ($row = $res->fetch_assoc());

            $chunk = 50;
            for ($i = 0; $i < count($vals); $i += $chunk) {
                $slice = array_slice($vals, $i, $chunk);
                $salida .= "INSERT INTO `$tabla` ($col_list) VALUES\n" . implode(",\n", $slice) . ";\n";
            }
        }
        $salida .= "\n";
    }

    $salida .= "SET FOREIGN_KEY_CHECKS=1;\n";
    $nombre = 'backup_personalizado_' . date('Y-m-d_His') . '.sql';
    if (esAdmin() && !empty($_GET['guardar_servidor']) && is_dir(BACKUP_RESTORE_UPLOADS_DIR)) {
        @file_put_contents(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . $nombre, $salida);
    }
    header('Content-Type: application/octet-stream; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nombre . '"');
    echo $salida;
    exit;
}

// --- Restore total (POST: desde archivo subido por formulario) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_total_confirm']) && isset($_FILES['archivo_total'])) {
    @ini_set('max_execution_time', 600);  // 10 minutos (servidor puede limitar)
    @ini_set('memory_limit', '512M');
    set_time_limit(600);

    if ($_FILES['archivo_total']['error'] !== UPLOAD_ERR_OK) {
        $mensaje = 'Error al subir el archivo.';
        $tipo_mensaje = 'danger';
    } else {
        $tmp = $_FILES['archivo_total']['tmp_name'];
        $tamano = filesize($tmp);
        $upload_max = parse_ini_size(ini_get('upload_max_filesize'));
        $post_max = parse_ini_size(ini_get('post_max_size'));
        $aviso_truncado = '';
        if ($upload_max > 0 && $tamano >= $upload_max * 0.99) {
            $aviso_truncado = ' El archivo podría estar truncado (límite upload_max_filesize: ' . ini_get('upload_max_filesize') . ').';
        }
        if ($post_max > 0 && $tamano >= $post_max * 0.99) {
            $aviso_truncado = ' El archivo podría estar truncado (límite post_max_size: ' . ini_get('post_max_size') . ').';
        }

        $contenido = file_get_contents($tmp);
        if ($contenido === false) {
            $mensaje = 'No se pudo leer el archivo.';
            $tipo_mensaje = 'danger';
        } elseif (strpos($contenido, BACKUP_HEADER_TOTAL) !== 0) {
            $mensaje = 'El archivo no es un backup total válido de este sistema.';
            $tipo_mensaje = 'danger';
        } else {
            $conn = $db->getConnection();
            $sentencias = sql_split_statements($contenido);
            $ejecutadas = 0;
            $fallidas = 0;
            $primer_error_sql = '';
            $ultimo_error_sql = '';
            foreach ($sentencias as $stmt) {
                $stmt = trim($stmt);
                if ($stmt === '') continue;
                if (!sql_statement_should_run($stmt)) continue;
                if (@$conn->query($stmt)) {
                    $ejecutadas++;
                } else {
                    $fallidas++;
                    if ($primer_error_sql === '') $primer_error_sql = $conn->error;
                    $ultimo_error_sql = $conn->error;
                }
                set_time_limit(90);
            }
            $conn->query("SET FOREIGN_KEY_CHECKS=1");
            $mensaje = 'Restore total: ' . $ejecutadas . ' sentencias ejecutadas.';
            if ($fallidas > 0) {
                $mensaje .= ' ' . $fallidas . ' sentencias fallaron.';
                if ($primer_error_sql !== '') $mensaje .= ' Primer error MySQL: ' . htmlspecialchars($primer_error_sql);
                $tipo_mensaje = 'warning';
            } else {
                $tipo_mensaje = 'success';
            }
            if ($aviso_truncado !== '') {
                $mensaje .= $aviso_truncado;
                if ($tipo_mensaje === 'success') $tipo_mensaje = 'warning';
            }
            auditLog('modificacion', 'backup_restore', 'Restore total (upload)', 'Ejecutadas: ' . $ejecutadas . ', fallidas: ' . $fallidas);
        }
    }
}

// --- Restore total desde archivo en el servidor (subido por FTP) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_total_from_server']) && isset($_POST['archivo_servidor'])) {
    @ini_set('max_execution_time', 600);
    @ini_set('memory_limit', '512M');
    set_time_limit(600);

    $nombre = basename(trim((string) $_POST['archivo_servidor']));
    if ($nombre === '' || !preg_match('/^backup_total_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]+\.sql$/', $nombre)) {
        $mensaje = 'Nombre de archivo no válido. Debe ser backup_total_AAAA-MM-DD_HHMMSS.sql';
        $tipo_mensaje = 'danger';
    } else {
        $dir_real = realpath(BACKUP_RESTORE_UPLOADS_DIR);
        $ruta = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . $nombre;
        $ruta_real = realpath($ruta);
        if ($dir_real === false || $ruta_real === false || strpos($ruta_real, $dir_real) !== 0) {
            $mensaje = 'Archivo no encontrado o no permitido. Subí el .sql por FTP a la carpeta backup_restore_uploads.';
            $tipo_mensaje = 'danger';
        } else {
            $contenido = file_get_contents($ruta_real);
            if ($contenido === false) {
                $mensaje = 'No se pudo leer el archivo del servidor.';
                $tipo_mensaje = 'danger';
            } elseif (strpos($contenido, BACKUP_HEADER_TOTAL) !== 0) {
                $mensaje = 'El archivo no es un backup total válido de este sistema.';
                $tipo_mensaje = 'danger';
            } else {
                $conn = $db->getConnection();
                $sentencias = sql_split_statements($contenido);
                $ejecutadas = 0;
                $fallidas = 0;
                $primer_error_sql = '';
                foreach ($sentencias as $stmt) {
                    $stmt = trim($stmt);
                    if ($stmt === '') continue;
                    if (!sql_statement_should_run($stmt)) continue;
                    if (@$conn->query($stmt)) {
                        $ejecutadas++;
                    } else {
                        $fallidas++;
                        if ($primer_error_sql === '') $primer_error_sql = $conn->error;
                    }
                    set_time_limit(90);
                }
                $conn->query("SET FOREIGN_KEY_CHECKS=1");
                $mensaje = 'Restore total (desde servidor): ' . $ejecutadas . ' sentencias ejecutadas.';
                if ($fallidas > 0) {
                    $mensaje .= ' ' . $fallidas . ' fallaron. Primer error: ' . htmlspecialchars($primer_error_sql);
                    $tipo_mensaje = 'warning';
                } else {
                    $tipo_mensaje = 'success';
                }
                auditLog('modificacion', 'backup_restore', 'Restore total (servidor)', $nombre . ' — ejec.: ' . $ejecutadas . ', fall.: ' . $fallidas);
            }
        }
    }
}

// --- Sincronizar: vista previa (archivo backup total o personalizado, sin borrar) ---
$preview_sync_tablas = [];
$preview_sync_token = '';
$informe_sync = [];   // [tabla => [iguales, actualizar, agregar, eliminar, pk, ...datos...]]
$informe_sync_token = '';
$informe_sync_tablas = [];

// Sincronizar desde servidor (archivos grandes subidos por FTP)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_sync_from_server'])) {
    $archivo_servidor = isset($_POST['archivo_servidor_sync']) ? trim($_POST['archivo_servidor_sync']) : '';
    $archivos_sync_servidor = [];
    if (is_dir(BACKUP_RESTORE_UPLOADS_DIR)) {
        $dir_real = realpath(BACKUP_RESTORE_UPLOADS_DIR);
        foreach (array_merge(
            glob(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'backup_total_*.sql') ?: [],
            glob(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'backup_personalizado_*.sql') ?: []
        ) as $path) {
            $real = realpath($path);
            if ($real && strpos($real, $dir_real) === 0) $archivos_sync_servidor[] = basename($path);
        }
    }
    if ($archivo_servidor === '' || !in_array($archivo_servidor, $archivos_sync_servidor, true)) {
        $mensaje = 'Sincronizar: elegí un archivo válido del servidor.';
        $tipo_mensaje = 'danger';
    } else {
        $ruta = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . $archivo_servidor;
        $contenido = @file_get_contents($ruta);
        if ($contenido === false || $contenido === '') {
            $mensaje = 'No se pudo leer el archivo del servidor.';
            $tipo_mensaje = 'danger';
        } else {
            $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
            $contenido = ltrim($contenido, " \t\r\n");
            $es_total = (strpos($contenido, BACKUP_HEADER_TOTAL) === 0);
            $es_personalizado = (strpos($contenido, BACKUP_HEADER_CUSTOM) === 0);
            if (!$es_total && !$es_personalizado) {
                $mensaje = 'El archivo del servidor no es un backup total ni personalizado.';
                $tipo_mensaje = 'danger';
            } else {
                $temp_dir = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp';
                if (!is_dir($temp_dir)) @mkdir($temp_dir, 0750);
                if (is_dir($temp_dir)) {
                    $now = time();
                    foreach (glob($temp_dir . DIRECTORY_SEPARATOR . 'sync_*.sql') ?: [] as $f) {
                        if ($now - filemtime($f) > 3600) @unlink($f);
                    }
                }
                $token = bin2hex(random_bytes(16));
                $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'sync_' . $token . '.sql';
                if (@file_put_contents($temp_file, $contenido) !== false) {
                    $tablas_backup = backup_content_to_table_data($contenido);
                    $preview_sync_tablas = array_keys($tablas_backup);
                    if (empty($preview_sync_tablas)) {
                        $mensaje = 'No se encontraron tablas en el archivo (el formato puede no ser compatible con la sincronización).';
                        $tipo_mensaje = 'warning';
                    } else {
                        $preview_sync_token = $token;
                    }
                } else {
                    $mensaje = 'No se pudo guardar el archivo temporal.';
                    $tipo_mensaje = 'danger';
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_sincronizar'])) {
    $archivo = $_FILES['archivo_sincronizar'] ?? null;
    $upload_err = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($upload_err !== UPLOAD_ERR_OK || empty($archivo['tmp_name']) || !is_uploaded_file($archivo['tmp_name'] ?? '')) {
        $err_text = [
            UPLOAD_ERR_INI_SIZE => 'El archivo supera upload_max_filesize.',
            UPLOAD_ERR_FORM_SIZE => 'El archivo supera el tamaño permitido.',
            UPLOAD_ERR_PARTIAL => 'El archivo se subió solo parcialmente.',
            UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo.',
            UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal en el servidor.',
            UPLOAD_ERR_CANT_WRITE => 'No se pudo guardar el archivo en el servidor.',
            UPLOAD_ERR_EXTENSION => 'Una extensión de PHP detuvo la subida.',
        ];
        $mensaje = 'Sincronizar: ' . ($err_text[$upload_err] ?? 'error al subir (código ' . $upload_err . ')');
        $tipo_mensaje = 'danger';
    } else {
        $contenido = file_get_contents($_FILES['archivo_sincronizar']['tmp_name']);
        if ($contenido === false) {
            $mensaje = 'No se pudo leer el archivo.';
            $tipo_mensaje = 'danger';
        } else {
            $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
            $contenido = ltrim($contenido, " \t\r\n");
            $es_total = (strpos($contenido, BACKUP_HEADER_TOTAL) === 0);
            $es_personalizado = (strpos($contenido, BACKUP_HEADER_CUSTOM) === 0);
            if (!$es_total && !$es_personalizado) {
                $mensaje = 'El archivo debe ser un backup total o personalizado. Inicio del archivo: «' . htmlspecialchars(trim(substr($contenido, 0, 100))) . '»';
                $tipo_mensaje = 'danger';
            } else {
                $temp_dir = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp';
                if (!is_dir($temp_dir)) @mkdir($temp_dir, 0750);
                if (is_dir($temp_dir)) {
                    $now = time();
                    foreach (glob($temp_dir . DIRECTORY_SEPARATOR . 'sync_*.sql') ?: [] as $f) {
                        if ($now - filemtime($f) > 3600) @unlink($f);
                    }
                }
                $token = bin2hex(random_bytes(16));
                $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'sync_' . $token . '.sql';
                if (@file_put_contents($temp_file, $contenido) !== false) {
                    $tablas_backup = backup_content_to_table_data($contenido);
                    $preview_sync_tablas = array_keys($tablas_backup);
                    if (empty($preview_sync_tablas)) {
                        $mensaje = 'No se encontraron tablas en el archivo (el formato del backup puede no ser compatible con la sincronización).';
                        $tipo_mensaje = 'warning';
                    } else {
                        $preview_sync_token = $token;
                    }
                } else {
                    $mensaje = 'No se pudo guardar el archivo temporal.';
                    $tipo_mensaje = 'danger';
                }
            }
        }
    }
}

// --- Sincronizar: generar informe de diferencias ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generar_informe_sincronizar']) && !empty($_POST['sync_token'])) {
    $token = preg_replace('/[^a-f0-9]/', '', (string) $_POST['sync_token']);
    $temp_file = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp' . DIRECTORY_SEPARATOR . 'sync_' . $token . '.sql';
    $dir_real = realpath(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp');
    $file_real = $temp_file && file_exists($temp_file) ? realpath($temp_file) : false;
    if ($dir_real && $file_real && strpos($file_real, $dir_real) === 0) {
        $contenido = file_get_contents($file_real);
        $backup_data = backup_content_to_table_data($contenido);
        $tablas_sel = isset($_POST['tablas_sync']) && is_array($_POST['tablas_sync']) ? array_map('trim', $_POST['tablas_sync']) : [];
        $tablas_sel = array_filter($tablas_sel);
        $informe_sync_token = $token;
        $informe_sync_tablas = $tablas_sel;
        foreach ($tablas_sel as $tabla) {
            if (!isset($backup_data[$tabla])) continue;
            $ex = $db->query("SHOW TABLES LIKE '" . $db->escape($tabla) . "'");
            if (!$ex || $ex->num_rows === 0) continue;
            $pk = get_primary_key_columns($db, $tabla);
            $r = $db->query("SELECT * FROM `" . $db->escape($tabla) . "`");
            $db_rows = [];
            if ($r) while ($row = $r->fetch_assoc()) $db_rows[] = $row;
            $informe_sync[$tabla] = compare_table_data($backup_data[$tabla]['rows'], $db_rows, $pk);
        }
    } else {
        $mensaje = 'Archivo de sincronización no encontrado. Volvé a subir el archivo.';
        $tipo_mensaje = 'danger';
    }
}

// --- Sincronizar: aplicar cambios (actualizar / agregar / eliminar) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aplicar_sincronizar'])) {
    @ini_set('max_execution_time', 600);
    @ini_set('memory_limit', '512M');
    set_time_limit(600);

    $token = preg_replace('/[^a-f0-9]/', '', (string) ($_POST['sync_token'] ?? ''));
    $aplicar_actualizar = !empty($_POST['aplicar_actualizar']);
    $aplicar_agregar = !empty($_POST['aplicar_agregar']);
    $aplicar_eliminar = !empty($_POST['aplicar_eliminar']);
    $tablas_sel = isset($_POST['tablas_sync']) && is_array($_POST['tablas_sync']) ? array_map('trim', $_POST['tablas_sync']) : [];

    $temp_file = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp' . DIRECTORY_SEPARATOR . 'sync_' . $token . '.sql';
    $dir_real = realpath(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp');
    $file_real = $temp_file && file_exists($temp_file) ? realpath($temp_file) : false;

    if (!$dir_real || !$file_real || strpos($file_real, $dir_real) !== 0) {
        $mensaje = 'Archivo de sincronización no encontrado.';
        $tipo_mensaje = 'danger';
        header('Location: backup_restore.php?msg=' . rawurlencode($mensaje) . '&tipo=' . rawurlencode($tipo_mensaje) . '#sincronizar');
        exit;
    } else {
        $contenido = file_get_contents($file_real);
        @unlink($file_real);
        $backup_data = backup_content_to_table_data($contenido);
        $conn = $db->getConnection();
        $resumen = [];
        foreach ($tablas_sel as $tabla) {
            if (!isset($backup_data[$tabla])) continue;
            $pk = get_primary_key_columns($db, $tabla);
            $r = $db->query("SELECT * FROM `" . $db->escape($tabla) . "`");
            $db_rows = [];
            if ($r) while ($row = $r->fetch_assoc()) $db_rows[] = $row;
            $diff = compare_table_data($backup_data[$tabla]['rows'], $db_rows, $pk);
            $cols = $backup_data[$tabla]['columns'];

            if ($aplicar_actualizar && !empty($diff['actualizar'])) {
                $pk_lower = array_map('strtolower', $pk);
                foreach ($diff['actualizar'] as $item) {
                    $row = $item[2];
                    $row_by_lower = [];
                    foreach ($row as $k => $val) $row_by_lower[strtolower($k)] = $val;
                    $where = [];
                    foreach ($pk as $c) {
                        $v = $row_by_lower[strtolower($c)] ?? $row[$c] ?? '';
                        $col = '`' . str_replace('`', '``', $c) . '`';
                        if ($v === '' || $v === null) {
                            $where[] = $col . " IS NULL";
                        } else {
                            $where[] = $col . " = '" . $db->escape($v) . "'";
                        }
                    }
                    $set = [];
                    foreach ($row as $c => $v) {
                        if (in_array(strtolower($c), $pk_lower)) continue;
                        $col = '`' . str_replace('`', '``', $c) . '`';
                        $set[] = ($v === '' || $v === null) ? $col . " = NULL" : $col . " = '" . $db->escape($v) . "'";
                    }
                    if (!empty($set) && !empty($where)) {
                        $conn->query("UPDATE `" . str_replace('`', '``', $tabla) . "` SET " . implode(', ', $set) . " WHERE " . implode(' AND ', $where));
                    }
                }
                $resumen[] = $tabla . ': ' . count($diff['actualizar']) . ' actualizadas';
            }
            if ($aplicar_agregar && !empty($diff['agregar'])) {
                foreach ($diff['agregar'] as $row) {
                    $cols_r = [];
                    $vals = [];
                    foreach ($cols as $c) {
                        $cols_r[] = "`" . $db->escape($c) . "`";
                        $v = isset($row[$c]) ? $row[$c] : '';
                        $vals[] = $v === '' ? "NULL" : "'" . $db->escape($v) . "'";
                    }
                    $conn->query("INSERT INTO `" . $db->escape($tabla) . "` (" . implode(', ', $cols_r) . ") VALUES (" . implode(', ', $vals) . ")");
                }
                $resumen[] = $tabla . ': ' . count($diff['agregar']) . ' agregadas';
            }
            if ($aplicar_eliminar && !empty($diff['eliminar'])) {
                foreach ($diff['eliminar'] as $item) {
                    $key = is_array($item) ? $item[0] : $item;
                    $parts = explode("\t", $key);
                    $where = [];
                    foreach ($pk as $i => $c) {
                        $v = isset($parts[$i]) ? $parts[$i] : '';
                        $where[] = "`" . $db->escape($c) . "` = " . ($v === '' ? "NULL" : "'" . $db->escape($v) . "'");
                    }
                    $conn->query("DELETE FROM `" . $db->escape($tabla) . "` WHERE " . implode(' AND ', $where));
                }
                $resumen[] = $tabla . ': ' . count($diff['eliminar']) . ' eliminadas';
            }
            set_time_limit(90);
        }
        $mensaje = 'Sincronización aplicada. ' . implode('; ', $resumen);
        $tipo_mensaje = 'success';
        auditLog('modificacion', 'backup_restore', 'Sincronizar tablas (diff)', implode('; ', $resumen) . ' | actualizar=' . ($aplicar_actualizar ? '1' : '0') . ' agregar=' . ($aplicar_agregar ? '1' : '0') . ' eliminar=' . ($aplicar_eliminar ? '1' : '0'));
        header('Location: backup_restore.php?msg=' . rawurlencode($mensaje) . '&tipo=' . rawurlencode($tipo_mensaje) . '#sincronizar');
        exit;
    }
}

// --- Vista previa restore personalizado (guarda archivo en temp y muestra tablas/filas) ---
$preview_restore_tablas = [];
$preview_restore_token = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview_restore_personalizado'])) {
    $archivo = $_FILES['archivo_personalizado'] ?? null;
    $upload_err = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($upload_err !== UPLOAD_ERR_OK || empty($archivo['tmp_name']) || !is_uploaded_file($archivo['tmp_name'])) {
        $err_text = [
            UPLOAD_ERR_INI_SIZE => 'El archivo supera upload_max_filesize.',
            UPLOAD_ERR_FORM_SIZE => 'El archivo supera el tamaño permitido.',
            UPLOAD_ERR_PARTIAL => 'El archivo se subió solo parcialmente.',
            UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo.',
            UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal en el servidor.',
            UPLOAD_ERR_CANT_WRITE => 'No se pudo guardar el archivo en el servidor.',
            UPLOAD_ERR_EXTENSION => 'Una extensión de PHP detuvo la subida.',
        ];
        $mensaje = 'Error al subir: ' . ($err_text[$upload_err] ?? 'código ' . $upload_err) . ' Si el archivo es muy grande, usá "Restore total → Desde servidor" (subí el .sql por FTP).';
        $tipo_mensaje = 'danger';
    } else {
        $contenido = file_get_contents($_FILES['archivo_personalizado']['tmp_name']);
        if ($contenido === false) {
            $mensaje = 'No se pudo leer el archivo.';
            $tipo_mensaje = 'danger';
        } else {
            $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
            $contenido_trim = ltrim($contenido, " \t\r\n");
            $es_total = (strpos($contenido_trim, BACKUP_HEADER_TOTAL) === 0);
            $es_personalizado = (strpos($contenido_trim, BACKUP_HEADER_CUSTOM) === 0);
            if (!$es_total && !$es_personalizado) {
                $primera = trim(substr($contenido, 0, 120));
                $mensaje = 'El archivo no es un backup válido (total o personalizado). Inicio del archivo: «' . htmlspecialchars($primera) . '»';
                $tipo_mensaje = 'danger';
            } else {
                $contenido = $contenido_trim;
            $temp_dir = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp';
            if (!is_dir($temp_dir)) @mkdir($temp_dir, 0750);
            // Limpiar archivos temporales de más de 1 hora
            if (is_dir($temp_dir)) {
                $now = time();
                foreach (glob($temp_dir . DIRECTORY_SEPARATOR . '*.sql') ?: [] as $f) {
                    if ($now - filemtime($f) > 3600) @unlink($f);
                }
            }
            $token = bin2hex(random_bytes(16));
            $temp_file = $temp_dir . DIRECTORY_SEPARATOR . 'restore_' . $token . '.sql';
            if (@file_put_contents($temp_file, $contenido) !== false) {
                $preview_restore_tablas = parse_backup_preview($contenido);
                $preview_restore_token = $token;
            } else {
                $mensaje = 'No se pudo guardar el archivo temporal.';
                $tipo_mensaje = 'danger';
            }
            }
        }
    }
}

// --- Restore personalizado: desde archivo subido o desde token (tras vista previa) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_personalizado_confirm'])) {
    @ini_set('max_execution_time', 600);
    @ini_set('memory_limit', '512M');
    set_time_limit(600);

    $contenido = null;
    if (!empty($_POST['restore_token'])) {
        $token = preg_replace('/[^a-f0-9]/', '', (string) $_POST['restore_token']);
        $temp_file = BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp' . DIRECTORY_SEPARATOR . 'restore_' . $token . '.sql';
        $dir_real = realpath(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'restore_temp');
        $file_real = $temp_file && file_exists($temp_file) ? realpath($temp_file) : false;
        if ($dir_real && $file_real && strpos($file_real, $dir_real) === 0) {
            $contenido = file_get_contents($file_real);
            @unlink($file_real);
        }
    } elseif (isset($_FILES['archivo_personalizado']) && $_FILES['archivo_personalizado']['error'] === UPLOAD_ERR_OK) {
        $contenido = file_get_contents($_FILES['archivo_personalizado']['tmp_name']);
    }

    if ($contenido === null || $contenido === false) {
        $mensaje = 'No se pudo leer el archivo para restaurar.';
        $tipo_mensaje = 'danger';
    } else {
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
        $contenido = ltrim($contenido, " \t\r\n");
        $es_valido = (strpos($contenido, BACKUP_HEADER_TOTAL) === 0 || strpos($contenido, BACKUP_HEADER_CUSTOM) === 0);
        if (!$es_valido) {
            $mensaje = 'El archivo no es un backup total ni personalizado válido.';
            $tipo_mensaje = 'danger';
        } else {
        $tablas_seleccionadas = [];
        $filtrar_tablas = isset($_POST['tablas_restore']) && is_array($_POST['tablas_restore']);
        if ($filtrar_tablas) {
            $r = $db->query("SHOW TABLES");
            $existentes = [];
            if ($r) while ($row = $r->fetch_array()) $existentes[] = $row[0];
            foreach ($_POST['tablas_restore'] as $t) {
                $t = trim($t);
                if ($t !== '' && in_array($t, $existentes)) $tablas_seleccionadas[] = $t;
            }
        }

        $conn = $db->getConnection();
        $sentencias = sql_split_statements($contenido);
        $ejecutadas = 0;
        $fallidas = 0;
        $primer_error_sql = '';
        foreach ($sentencias as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') continue;
            if (!sql_statement_should_run($stmt)) continue;
            $tabla = sql_statement_table($stmt);
            if ($tabla !== null && $filtrar_tablas && !in_array($tabla, $tablas_seleccionadas)) continue;
            if (@$conn->query($stmt)) {
                $ejecutadas++;
            } else {
                $fallidas++;
                if ($primer_error_sql === '') $primer_error_sql = $conn->error;
            }
            set_time_limit(90);
        }
        $conn->query("SET FOREIGN_KEY_CHECKS=1");
        $mensaje = 'Restore personalizado: ' . $ejecutadas . ' sentencias ejecutadas.';
        if ($filtrar_tablas && count($tablas_seleccionadas) > 0) {
            $mensaje .= ' Tablas restauradas: ' . implode(', ', $tablas_seleccionadas) . '.';
        }
        if ($fallidas > 0) {
            $mensaje .= ' ' . $fallidas . ' fallaron. Primer error: ' . htmlspecialchars($primer_error_sql);
            $tipo_mensaje = 'warning';
        } else {
            $tipo_mensaje = 'success';
        }
        auditLog('modificacion', 'backup_restore', 'Restore personalizado', 'Ejecutadas: ' . $ejecutadas . ', fallidas: ' . $fallidas . ($filtrar_tablas && count($tablas_seleccionadas) > 0 ? ' — tablas: ' . implode(', ', $tablas_seleccionadas) : ''));
        }
    }
}

$error_url = isset($_GET['error']) ? $_GET['error'] : '';
if ($error_url === 'tablas_vacias') { $mensaje = 'Seleccioná al menos una tabla para el backup personalizado.'; $tipo_mensaje = 'warning'; }

// Archivos de backup total en el servidor (carpeta backup_restore_uploads)
$archivos_servidor = [];
$archivos_sync_servidor = []; // total + personalizado para Sincronizar (evitar upload_max_filesize)
if (is_dir(BACKUP_RESTORE_UPLOADS_DIR)) {
    $dir_real = realpath(BACKUP_RESTORE_UPLOADS_DIR);
    foreach (glob(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'backup_total_*.sql') as $path) {
        $real = realpath($path);
        if ($real && strpos($real, $dir_real) === 0) {
            $archivos_servidor[] = basename($path);
            $archivos_sync_servidor[] = basename($path);
        }
    }
    foreach (glob(BACKUP_RESTORE_UPLOADS_DIR . DIRECTORY_SEPARATOR . 'backup_personalizado_*.sql') as $path) {
        $real = realpath($path);
        if ($real && strpos($real, $dir_real) === 0) $archivos_sync_servidor[] = basename($path);
    }
    rsort($archivos_servidor);
    rsort($archivos_sync_servidor);
}

// Listado de tablas para backup/restore personalizado
$todas_tablas = [];
$r = $db->query("SHOW TABLES");
if ($r) while ($row = $r->fetch_array()) $todas_tablas[] = $row[0];
sort($todas_tablas);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Backup y Restore - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-4">
        <h1 class="mb-4">Backup y Restore</h1>
        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?>"><?php echo htmlspecialchars($mensaje); ?></div>
        <?php endif; ?>

        <div class="row mt-2">
            <div class="col-12">
                <div class="card border-secondary">
                    <div class="card-header bg-secondary text-white">Backup y Restore personalizado</div>
                    <div class="card-body">
                        <p class="card-text">Elegí solo las tablas que quieras exportar o restaurar. Sirve para llevar datos a otra web con la misma estructura (mismas tablas y columnas). Orden recomendado: primero tablas padre (ej. torneos, clubes), después las que dependen (partidos, posiciones, etc.).</p>
                        <div class="row">
                            <div class="col-lg-6">
                                <h6 class="text-secondary">Backup: exportar tablas elegidas</h6>
                                <form method="get" action="backup_restore.php" id="form-backup-personalizado">
                                    <input type="hidden" name="accion" value="backup_personalizado">
                                    <div class="mb-2 small">Seleccioná las tablas (podés usar "Seleccionar todo" / "Ninguna"):</div>
                                    <div class="d-flex gap-2 mb-2">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.querySelectorAll('#form-backup-personalizado input[name=\'tablas[]\']').forEach(c => c.checked = true)">Todas</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.querySelectorAll('#form-backup-personalizado input[name=\'tablas[]\']').forEach(c => c.checked = false)">Ninguna</button>
                                    </div>
                                    <div class="border rounded p-2 mb-2" style="max-height: 220px; overflow-y: auto;">
                                        <?php foreach ($todas_tablas as $tabla): ?>
                                            <div class="form-check form-check-inline" style="min-width: 180px;">
                                                <input class="form-check-input" type="checkbox" name="tablas[]" value="<?php echo htmlspecialchars($tabla); ?>" id="t_<?php echo htmlspecialchars($tabla); ?>">
                                                <label class="form-check-label" for="t_<?php echo htmlspecialchars($tabla); ?>"><?php echo htmlspecialchars($tabla); ?></label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <?php if (esAdmin()): ?>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" name="guardar_servidor" id="bp_guardar_servidor" value="1">
                                        <label class="form-check-label" for="bp_guardar_servidor">Guardar también copia en el servidor (<code>backup_restore_uploads</code>)</label>
                                    </div>
                                    <?php endif; ?>
                                    <button type="submit" class="btn btn-secondary">Descargar backup personalizado</button>
                                </form>
                            </div>
                            <div class="col-lg-6">
                                <h6 class="text-secondary">Restore: restaurar solo las tablas del archivo</h6>
                                <p class="small text-muted">Subí un .sql generado como backup personalizado. Primero verás qué tablas y cuántas filas se restaurarán; después podés confirmar o cancelar.</p>
                                <?php if (!empty($preview_restore_tablas) && $preview_restore_token !== ''): ?>
                                <div class="alert alert-info mb-3">
                                    <strong>Vista previa</strong> — Elegí las tablas que querés restaurar (se vaciarán y rellenarán con los datos del archivo):
                                    <div class="d-flex gap-2 my-2">
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.querySelectorAll('#form-restore-personalizado input[name=\'tablas_restore[]\']').forEach(c => c.checked = true)">Todas</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.querySelectorAll('#form-restore-personalizado input[name=\'tablas_restore[]\']').forEach(c => c.checked = false)">Ninguna</button>
                                    </div>
                                    <form method="post" id="form-restore-personalizado" onsubmit="var n = document.querySelectorAll('#form-restore-personalizado input[name=\'tablas_restore[]\']:checked').length; return n > 0 ? confirm('¿Restaurar las ' + n + ' tabla(s) seleccionadas? Se reemplazarán los datos actuales.') : (alert('Seleccioná al menos una tabla.'), false);">
                                        <input type="hidden" name="restore_personalizado_confirm" value="1">
                                        <input type="hidden" name="restore_token" value="<?php echo htmlspecialchars($preview_restore_token); ?>">
                                        <div class="border rounded p-2 mb-3" style="max-height: 220px; overflow-y: auto;">
                                            <?php foreach ($preview_restore_tablas as $t => $filas): ?>
                                            <div class="form-check form-check-inline" style="min-width: 180px;">
                                                <input class="form-check-input" type="checkbox" name="tablas_restore[]" value="<?php echo htmlspecialchars($t); ?>" id="restore_<?php echo htmlspecialchars($t); ?>" checked>
                                                <label class="form-check-label" for="restore_<?php echo htmlspecialchars($t); ?>"><code><?php echo htmlspecialchars($t); ?></code> (<?php echo (int)$filas; ?> fila<?php echo $filas != 1 ? 's' : ''; ?>)</label>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-primary btn-sm">Confirmar restauración</button>
                                            <a href="backup_restore.php" class="btn btn-outline-secondary btn-sm">Cancelar</a>
                                        </div>
                                    </form>
                                </div>
                                <?php else: ?>
                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="preview_restore_personalizado" value="1">
                                    <div class="mb-2">
                                        <input type="file" name="archivo_personalizado" class="form-control form-control-sm" accept=".sql" required>
                                    </div>
                                    <button type="submit" class="btn btn-outline-secondary">Vista previa (ver tablas y datos)</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-2" id="sincronizar">
            <div class="col-12">
                <div class="card border-info">
                    <div class="card-header bg-info text-white">Sincronizar con backup (sin borrar)</div>
                    <div class="card-body">
                        <p class="card-text">Subí un backup <strong>total o personalizado</strong>. Se compara con la base actual y se genera un informe: cuántos registros son iguales, cuántos actualizar, cuántos agregar y cuántos eliminar (están en la tabla pero no en el archivo). Después podés elegir qué acciones aplicar.</p>
                        <?php if (!empty($informe_sync)): ?>
                        <div class="alert alert-light border">
                            <strong>Informe de diferencias</strong>
                            <table class="table table-sm table-bordered mt-2">
                                <thead><tr><th>Tabla</th><th>Iguales</th><th>Actualizar</th><th>Agregar</th><th>Eliminar</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($informe_sync as $tabla => $d):
                                    $id_det = 'det-' . preg_replace('/[^a-z0-9_]/', '-', $tabla);
                                    $tiene_detalle = count($d['actualizar']) > 0 || count($d['agregar']) > 0 || count($d['eliminar']) > 0;
                                ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($tabla); ?></code></td>
                                    <td><?php echo (int)$d['iguales']; ?></td>
                                    <td><?php echo count($d['actualizar']); ?></td>
                                    <td><?php echo count($d['agregar']); ?></td>
                                    <td><?php echo count($d['eliminar']); ?></td>
                                    <td><?php if ($tiene_detalle): ?><button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#<?php echo $id_det; ?>">Ver detalles</button><?php endif; ?></td>
                                </tr>
                                <?php if ($tiene_detalle): ?>
                                <tr class="collapse" id="<?php echo $id_det; ?>"><td colspan="6" class="p-0">
                                    <div class="p-2 bg-white border-top">
                                        <?php
                                        $fmt = function($v) { if ($v === null || $v === '') return '<em>NULL</em>'; $s = htmlspecialchars((string)$v); return strlen($s) > 80 ? substr($s, 0, 80) . '…' : $s; };
                                        if (!empty($d['actualizar'])): ?>
                                        <h6 class="text-warning mt-2">Actualizar (<?php echo count($d['actualizar']); ?>)</h6>
                                        <div class="table-responsive" style="max-height: 280px; overflow-y: auto;">
                                        <table class="table table-sm table-bordered">
                                        <thead><tr><th>#</th><th>Columna</th><th>Actual (DB)</th><th>Nuevo (backup)</th></tr></thead>
                                        <tbody>
                                        <?php $idx = 0; foreach ($d['actualizar'] as $item): list($key, $row_db, $row_b) = $item; $row_db_lower = array_change_key_case($row_db, CASE_LOWER); $idx++; $first = true;
                                            foreach ($row_b as $col => $val_b): $v_db = isset($row_db_lower[strtolower($col)]) ? (string)$row_db_lower[strtolower($col)] : (isset($row_db[$col]) ? (string)$row_db[$col] : ''); if ((string)$val_b === $v_db) continue; ?>
                                        <tr><td><?php echo $first ? $idx : ''; ?></td><td><code><?php echo htmlspecialchars($col); ?></code></td><td class="text-muted"><?php echo $fmt($v_db); ?></td><td><?php echo $fmt($val_b); ?></td></tr>
                                        <?php $first = false; endforeach; endforeach; ?>
                                        </tbody></table></div>
                                        <?php endif;
                                        if (!empty($d['agregar'])): ?>
                                        <h6 class="text-success mt-3">Agregar (<?php echo count($d['agregar']); ?>)</h6>
                                        <div class="table-responsive" style="max-height: 280px; overflow-y: auto;">
                                        <table class="table table-sm table-bordered">
                                        <thead><tr><?php $cols = array_keys(reset($d['agregar'])); foreach ($cols as $c): ?><th><?php echo htmlspecialchars($c); ?></th><?php endforeach; ?></tr></thead>
                                        <tbody><?php foreach ($d['agregar'] as $row): ?><tr><?php foreach ($cols as $c): $v = isset($row[$c]) ? $row[$c] : ''; ?><td><?php echo $fmt($v); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
                                        <?php endif;
                                        if (!empty($d['eliminar'])): ?>
                                        <h6 class="text-danger mt-3">Eliminar (<?php echo count($d['eliminar']); ?>)</h6>
                                        <div class="table-responsive" style="max-height: 280px; overflow-y: auto;">
                                        <table class="table table-sm table-bordered">
                                        <thead><tr><?php $row0 = isset($d['eliminar'][0][1]) ? $d['eliminar'][0][1] : []; $cols = array_keys($row0); foreach ($cols as $c): ?><th><?php echo htmlspecialchars($c); ?></th><?php endforeach; ?></tr></thead>
                                        <tbody><?php foreach ($d['eliminar'] as $item): $row = is_array($item) ? $item[1] : []; ?><tr><?php foreach ($cols as $c): $v = isset($row[$c]) ? $row[$c] : ''; ?><td><?php echo $fmt($v); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
                                        <?php endif; ?>
                                    </div>
                                </td></tr>
                                <?php endif; ?>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <form method="post" onsubmit="var a=document.querySelectorAll('input[name=aplicar_actualizar], input[name=aplicar_agregar], input[name=aplicar_eliminar]:checked').length; return a>0 ? confirm('¿Aplicar los cambios seleccionados?') : (alert('Marcá al menos una acción.'), false);">
                                <input type="hidden" name="aplicar_sincronizar" value="1">
                                <input type="hidden" name="sync_token" value="<?php echo htmlspecialchars($informe_sync_token); ?>">
                                <?php foreach ($informe_sync_tablas as $t): ?><input type="hidden" name="tablas_sync[]" value="<?php echo htmlspecialchars($t); ?>"><?php endforeach; ?>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="aplicar_actualizar" id="sync_upd" <?php echo (array_sum(array_map(function($d){return count($d['actualizar']);}, $informe_sync)) > 0) ? '' : 'disabled'; ?>>
                                    <label class="form-check-label" for="sync_upd">Aplicar actualizaciones</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="aplicar_agregar" id="sync_add" <?php echo (array_sum(array_map(function($d){return count($d['agregar']);}, $informe_sync)) > 0) ? '' : 'disabled'; ?>>
                                    <label class="form-check-label" for="sync_add">Aplicar inserciones</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="aplicar_eliminar" id="sync_del" <?php echo (array_sum(array_map(function($d){return count($d['eliminar']);}, $informe_sync)) > 0) ? '' : 'disabled'; ?>>
                                    <label class="form-check-label" for="sync_del">Aplicar eliminaciones</label>
                                </div>
                                <div class="mt-2">
                                    <button type="submit" class="btn btn-info btn-sm">Ejecutar cambios seleccionados</button>
                                    <a href="backup_restore.php" class="btn btn-outline-secondary btn-sm">Cancelar</a>
                                </div>
                            </form>
                        </div>
                        <?php elseif (!empty($preview_sync_tablas) && $preview_sync_token !== ''): ?>
                        <div class="alert alert-info">
                            <strong>Tablas en el archivo</strong> — Elegí las tablas para comparar y generar el informe:
                            <form method="post" id="form-sync-tablas">
                                <input type="hidden" name="generar_informe_sincronizar" value="1">
                                <input type="hidden" name="sync_token" value="<?php echo htmlspecialchars($preview_sync_token); ?>">
                                <div class="d-flex gap-2 my-2">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.querySelectorAll('#form-sync-tablas input[name=tablas_sync\\[\\]]').forEach(c => c.checked = true)">Todas</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.querySelectorAll('#form-sync-tablas input[name=tablas_sync\\[\\]]').forEach(c => c.checked = false)">Ninguna</button>
                                </div>
                                <div class="border rounded p-2 mb-2" style="max-height: 200px; overflow-y: auto;">
                                    <?php foreach ($preview_sync_tablas as $t): ?>
                                    <div class="form-check form-check-inline" style="min-width: 160px;">
                                        <input class="form-check-input" type="checkbox" name="tablas_sync[]" value="<?php echo htmlspecialchars($t); ?>" id="sync_t_<?php echo htmlspecialchars($t); ?>" checked>
                                        <label class="form-check-label" for="sync_t_<?php echo htmlspecialchars($t); ?>"><?php echo htmlspecialchars($t); ?></label>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="submit" class="btn btn-info btn-sm">Generar informe de diferencias</button>
                                <a href="backup_restore.php" class="btn btn-outline-secondary btn-sm">Cancelar</a>
                            </form>
                        </div>
                        <?php else: ?>
                        <form method="post" enctype="multipart/form-data" class="mb-3">
                            <input type="hidden" name="preview_sincronizar" value="1">
                            <div class="mb-2">
                                <input type="file" name="archivo_sincronizar" class="form-control form-control-sm" accept=".sql" required>
                            </div>
                            <button type="submit" class="btn btn-info btn-sm">Vista previa (elegir tablas y generar informe)</button>
                        </form>
                        <p class="text-muted small mb-1"><strong>Para archivos grandes:</strong> subí el .sql por FTP a la carpeta <code>backup_restore_uploads</code> y elegí aquí:</p>
                        <form method="post" class="d-flex flex-wrap align-items-end gap-2">
                            <input type="hidden" name="preview_sync_from_server" value="1">
                            <div class="mb-0">
                                <select name="archivo_servidor_sync" class="form-select form-select-sm" style="min-width: 220px;" <?php echo empty($archivos_sync_servidor) ? 'disabled' : ''; ?>>
                                    <option value=""><?php echo empty($archivos_sync_servidor) ? 'No hay archivos (subí .sql por FTP)' : 'Elegir archivo...'; ?></option>
                                    <?php foreach ($archivos_sync_servidor as $f): ?>
                                    <option value="<?php echo htmlspecialchars($f); ?>"><?php echo htmlspecialchars($f); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-outline-info btn-sm" <?php echo empty($archivos_sync_servidor) ? 'disabled' : ''; ?>>Vista previa desde servidor</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-2">
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header bg-primary text-white">Backup total</div>
                    <div class="card-body">
                        <p class="card-text">Exporta todas las tablas: torneos, clubes, zonas, equipos, fechas, partidos, posiciones, descuentos, plantillas, etc.</p>
                        <?php if (esAdmin()): ?>
                        <form method="get" action="backup_restore.php" class="mb-0">
                            <input type="hidden" name="accion" value="backup_total">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="guardar_servidor" id="bt_guardar_servidor" value="1">
                                <label class="form-check-label" for="bt_guardar_servidor">Guardar también copia en el servidor (<code>backup_restore_uploads</code>)</label>
                            </div>
                            <button type="submit" class="btn btn-primary">Descargar backup total</button>
                        </form>
                        <?php else: ?>
                        <a href="backup_restore.php?accion=backup_total" class="btn btn-primary">Descargar backup total</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header bg-warning text-dark">Restore total</div>
                    <div class="card-body">
                        <p class="card-text">Restaura la base desde un archivo de backup total. <strong>Reemplaza todos los datos.</strong></p>
                        <p class="small text-muted">Si el archivo es muy grande y falla la subida, subilo por FTP a la carpeta <code>backup_restore_uploads</code> y usá la opción "Desde servidor".</p>
                        <form method="post" enctype="multipart/form-data" onsubmit="return confirm('¿Restaurar TODO desde el archivo? Se reemplazarán torneos, clubes, resultados, etc.');">
                            <input type="hidden" name="restore_total_confirm" value="1">
                            <div class="mb-2">
                                <input type="file" name="archivo_total" class="form-control form-control-sm" accept=".sql" required>
                            </div>
                            <button type="submit" class="btn btn-warning">Restaurar total (subir archivo)</button>
                        </form>
                        <hr class="my-3">
                        <p class="small mb-2">Restaurar desde archivo ya subido por FTP:</p>
                        <form method="post" onsubmit="return confirm('¿Restaurar TODO desde el archivo del servidor?');">
                            <input type="hidden" name="restore_total_from_server" value="1">
                            <div class="input-group input-group-sm mb-2">
                                <select name="archivo_servidor" class="form-select" <?php echo empty($archivos_servidor) ? 'disabled' : ''; ?>>
                                    <option value=""><?php echo empty($archivos_servidor) ? 'No hay archivos (creá backup_restore_uploads y subí .sql por FTP)' : 'Elegir archivo...'; ?></option>
                                    <?php foreach ($archivos_servidor as $f): ?>
                                        <option value="<?php echo htmlspecialchars($f); ?>"><?php echo htmlspecialchars($f); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline-warning" <?php echo empty($archivos_servidor) ? 'disabled' : ''; ?>>Restaurar desde servidor</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php if (!empty($preview_sync_tablas) || !empty($informe_sync) || (isset($_GET['msg']) && $_GET['msg'] !== '')): ?>
    <script>document.getElementById('sincronizar') && document.getElementById('sincronizar').scrollIntoView({ behavior: 'smooth', block: 'start' });</script>
    <?php endif; ?>
</body>
</html>
