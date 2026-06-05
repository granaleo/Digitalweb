<?php
require_once 'config.php';
require_once 'includes/Database.php';
if (file_exists(__DIR__ . '/includes/TorneosHelper.php')) {
    require_once 'includes/TorneosHelper.php';
}
require_once 'includes/auth.php';
require_once 'includes/audit.php';

// Aumentar tiempo máximo de ejecución para cargas grandes desde Excel
@set_time_limit(120);

requireAuth();
if (!esAdmin() && !tienePermiso('fichaje')) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';
$resumen = null; // ['personas_creadas' => 0, 'personas_existentes' => 0, 'fichajes_agregados' => 0, 'fichajes_omitidos' => 0, 'errores' => []]

// Fallback defensivo para servidores con helper desactualizado/no subido.
if (!function_exists('torneosTieneColumnaPrincipal')) {
    function torneosTieneColumnaPrincipal() {
        $db_local = Database::getInstance();
        $rcol = $db_local->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
        return (bool)($rcol && $rcol->num_rows > 0);
    }
}
if (!function_exists('getTorneoPredeterminadoFichaje')) {
    function getTorneoPredeterminadoFichaje() {
        $db_local = Database::getInstance();
        $order = torneosTieneColumnaPrincipal() ? "principal DESC, `año` DESC, id DESC" : "`año` DESC, id DESC";
        $r = $db_local->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order LIMIT 1");
        if ($r && $r->num_rows > 0) return $r->fetch_assoc();
        $r2 = $db_local->query("SELECT * FROM torneos ORDER BY $order LIMIT 1");
        if ($r2 && $r2->num_rows > 0) return $r2->fetch_assoc();
        return null;
    }
}

// Verificar tablas de fichaje
$tablas_ok = false;
$r = $db->query("SHOW TABLES LIKE 'personas'");
if ($r && $r->num_rows > 0) {
    $r2 = $db->query("SHOW TABLES LIKE 'fichajes_torneo'");
    $tablas_ok = ($r2 && $r2->num_rows > 0);
}

$torneos = [];
$clubes = [];
$clubes_por_nombre = []; // nombre_normalizado => id (para coincidencia exacta)
$categorias_por_anio = [];
$categorias_lista = []; // id => año_nacimiento para mensajes
if ($tablas_ok) {
    $order_torneos = torneosTieneColumnaPrincipal() ? "principal DESC, activo DESC, `año` DESC, id DESC" : "activo DESC, `año` DESC, id DESC";
    $r = $db->query("SELECT * FROM torneos ORDER BY $order_torneos");
    if ($r) while ($row = $r->fetch_assoc()) $torneos[] = $row;
    $r = $db->query("SELECT id, nombre FROM clubes WHERE activo = 1 ORDER BY nombre");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $clubes[] = $row;
            $clubes_por_nombre[normalizarNombreClub($row['nombre'])] = (int)$row['id'];
        }
    }
    $r = $db->query("SELECT id, año_nacimiento FROM categorias WHERE activa = 1 AND año_nacimiento BETWEEN 2013 AND 2021");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $categorias_por_anio[(int)$row['año_nacimiento']] = (int)$row['id'];
            $categorias_lista[(int)$row['id']] = (int)$row['año_nacimiento'];
        }
    }
}

$torneo_predeterminado = getTorneoPredeterminadoFichaje();

$funciones_permitidas = ['jugador' => 'jugador', 'delegado' => 'delegado', 'representante' => 'representante', 'arbitro' => 'arbitro', 'árbitro' => 'arbitro', 'arbitro' => 'arbitro', 'rere' => 'arbitro', 'presidente' => 'presidente', 'secretario' => 'secretario'];

function normalizarColumna($nombre) {
    $n = mb_strtolower(trim($nombre));
    $n = str_replace(['á','é','í','ó','ú','ñ'], ['a','e','i','o','u','n'], $n);
    $n = preg_replace('/[^a-z0-9]/', '_', $n);
    $n = trim($n, '_');
    if ($n === 'dni') return 'dni';
    if (in_array($n, ['apellido', 'apellidos'])) return 'apellido';
    if (in_array($n, ['nombre', 'nombres'])) return 'nombre';
    if (in_array($n, ['fecha_nacimiento', 'fecha_nac', 'fecha_de_nacimiento', 'nacimiento'])) return 'fecha_nacimiento';
    if (in_array($n, ['club', 'club_nombre', 'equipo', 'institucion'])) return 'club';
    if (in_array($n, ['categoria', 'categoría', 'cat', 'cat_categoria'])) return 'categoria';
    if (in_array($n, ['rol', 'funcion', 'funcion_rol'])) return 'rol';
    if (in_array($n, ['email', 'e_mail', 'correo'])) return 'email';
    if (in_array($n, ['telefono', 'tel', 'celular'])) return 'telefono';
    if (in_array($n, ['numero_camiseta', 'camiseta', 'nro_camiseta'])) return 'numero_camiseta';
    return $n;
}

function parsearFecha($valor) {
    if (empty(trim($valor))) return null;
    $v = trim($valor);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) return $m[1] . '-' . $m[2] . '-' . $m[3];
    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $v, $m)) return $m[3] . '-' . str_pad($m[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m[1], 2, '0', STR_PAD_LEFT);
    if (preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $v, $m)) return $m[1] . '-' . str_pad($m[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($m[3], 2, '0', STR_PAD_LEFT);
    $ts = strtotime($v);
    return $ts ? date('Y-m-d', $ts) : null;
}

function rolAFuncion($rol, $funciones_permitidas) {
    $r = mb_strtolower(trim($rol));
    $r = str_replace(['á','é','í','ó','ú'], ['a','e','i','o','u'], $r);
    if (isset($funciones_permitidas[$r])) return $funciones_permitidas[$r];
    if (strpos($r, 'jugador') !== false) return 'jugador';
    if (strpos($r, 'delegado') !== false) return 'delegado';
    if (strpos($r, 'representante') !== false) return 'representante';
    if (strpos($r, 'arbitro') !== false || strpos($r, 'rere') !== false) return 'arbitro';
    if (strpos($r, 'presidente') !== false) return 'presidente';
    if (strpos($r, 'secretario') !== false) return 'secretario';
    return null;
}

// Convierte a UTF-8 si la cadena viene en Windows-1252 / Latin-1 (típico de Excel en español).
function asegurarUtf8($valor) {
    if ($valor === null || $valor === '') return $valor;
    $v = (string) $valor;
    if (mb_check_encoding($v, 'UTF-8')) return $v;
    $c = @mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
    return $c !== false ? $c : $v;
}

// Normalizar nombre de club para comparación: minúsculas, sin acentos ni caracteres especiales.
// Usa Normalizer (intl) para descomponer y quitar marcas diacríticas; así "Crámer", "Cramer", "Cràmer" coinciden.
function normalizarNombreClub($nombre) {
    $n = trim((string)$nombre);
    if ($n === '') return '';
    $n = mb_strtolower($n, 'UTF-8');
    if (class_exists('Normalizer') && method_exists('Normalizer', 'normalize')) {
        $n = \Normalizer::normalize($n, \Normalizer::FORM_D);
        $n = preg_replace('/\p{M}/u', '', $n);
    } else {
        $n = str_replace(
            ['á','à','â','ä','ã','é','è','ê','ë','í','ì','î','ï','ó','ò','ô','ö','õ','ú','ù','û','ü','ñ','ý','ÿ','ç'],
            ['a','a','a','a','a','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','n','y','y','c'],
            $n
        );
    }
    $n = preg_replace('/\s+/u', ' ', $n);
    return trim($n);
}

// De la columna Categoría: devuelve ['funcion' => 'jugador'|'delegado'|'representante', 'anio' => 2015|null]
function parsearCategoriaColumna($valor, $funciones_permitidas) {
    $v = mb_strtolower(trim((string)$valor));
    $v = str_replace(['á','é','í','ó','ú'], ['a','e','i','o','u'], $v);
    if (strpos($v, 'delegado') !== false) return ['funcion' => 'delegado', 'anio' => null];
    if (strpos($v, 'representante') !== false) return ['funcion' => 'representante', 'anio' => null];
    // Buscar año 2013-2021 en el texto
    if (preg_match('/\b(201[3-9]|202[01])\b/', $v, $m)) return ['funcion' => 'jugador', 'anio' => (int)$m[1]];
    if (preg_match('/\b(sub\s*)?(\d{1,2})\b/', $v, $m)) {
        $num = (int)$m[2];
        $anios_posibles = [ 6=>2020, 7=>2019, 8=>2018, 9=>2017, 10=>2016, 11=>2015, 12=>2014, 13=>2013 ];
        if (isset($anios_posibles[$num])) return ['funcion' => 'jugador', 'anio' => $anios_posibles[$num]];
    }
    return ['funcion' => 'jugador', 'anio' => null];
}

function resolverClubId($nombre_excel, $clubes_por_nombre, $clubes_mapeo) {
    $nombre_excel = trim((string)$nombre_excel);
    if ($nombre_excel === '') return null;
    $norm = normalizarNombreClub($nombre_excel);
    if ($norm !== '' && isset($clubes_por_nombre[$norm])) return $clubes_por_nombre[$norm];
    if (isset($clubes_mapeo[$nombre_excel])) return $clubes_mapeo[$nombre_excel];
    if (isset($clubes_mapeo[$norm])) return $clubes_mapeo[$norm];
    foreach ($clubes_mapeo as $nombre_map => $id) {
        if (normalizarNombreClub($nombre_map) === $norm) return $id;
    }
    return null;
}

/**
 * Dado el año de nacimiento, devuelve el categoria_id.
 * Regla: en la categoría más chica (ej. 2020) también se permiten un año más chicos (2021 → categoría 2020).
 */
function categoriaIdPorAnioNacimiento($anio_nac, $categorias_por_anio) {
    if ($anio_nac === null || empty($categorias_por_anio)) return null;
    if (isset($categorias_por_anio[$anio_nac])) return $categorias_por_anio[$anio_nac];
    $max_anio = max(array_keys($categorias_por_anio));
    if ($anio_nac === $max_anio + 1 && isset($categorias_por_anio[$max_anio])) {
        return $categorias_por_anio[$max_anio];
    }
    return null;
}

/**
 * Procesa filas del Excel y devuelve resumen. clubes_mapeo: nombre_en_excel => club_id (para no encontrados en DB).
 * clubes_por_id: club_id => nombre (para mostrar en detalle dónde se fichó). Opcional.
 */
function procesarFilasFichaje($db, $filas, $headers, $idx_dni, $idx_apellido, $idx_nombre, $idx_fecha, $idx_rol, $idx_email, $idx_telefono, $idx_camiseta, $idx_club, $idx_categoria, $torneo_id, $clubes_por_nombre, $clubes_mapeo, $categorias_por_anio, $categorias_lista, $funciones_permitidas, $clubes_por_id = []) {
    $personas_creadas = 0;
    $personas_existentes = 0;
    $fichajes_agregados = 0;
    $fichajes_omitidos = 0;
    $errores = [];
    $faltantes = []; // listado de quienes tienen algún dato faltante para modificar después
    $existentes_detalle = []; // personas ya existentes reutilizadas
    $omitidos_detalle = [];   // fichajes omitidos por estar ya fichados
    $fichados_detalle = [];   // cada persona fichada con éxito: dónde fue fichada (club, categoría)
    $jugadores_categoria_no_coincide = []; // jugadores fichados en club/categoría cuya fecha de nac. no coincide con la categoría
    $contador_sin_dni = 0;
    $stmt_persona = $db->prepare("SELECT id, fecha_nacimiento FROM personas WHERE activo = 1 AND TRIM(COALESCE(dni,'')) = ? LIMIT 1");
    $stmt_insert_persona = $db->prepare("INSERT INTO personas (nombre, apellido, dni, fecha_nacimiento, email, telefono, direccion, observaciones) VALUES (?,?,?,?,?,?,?,?)");
    $stmt_insert_persona_sin_fecha = $db->prepare("INSERT INTO personas (nombre, apellido, dni, email, telefono, direccion, observaciones) VALUES (?,?,?,?,?,?,?)");
    $stmt_check_fichaje = $db->prepare("SELECT id FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND funcion = ? AND club_id = ? AND activo = 1 LIMIT 1");
    $stmt_check_fichaje_arbitro = $db->prepare("SELECT id FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND funcion = ? AND club_id IS NULL AND activo = 1 LIMIT 1");
    $stmt_insert_fichaje = $db->prepare("INSERT INTO fichajes_torneo (torneo_id, persona_id, club_id, funcion, categoria_id, numero_camiseta, observaciones) VALUES (?,?,?,?,?,?,?)");
    $stmt_insert_fichaje_arbitro = $db->prepare("INSERT INTO fichajes_torneo (torneo_id, persona_id, funcion, categoria_id, numero_camiseta, observaciones) VALUES (?,?,?,?,?,?)");
    $stmt_info_fichaje = $db->prepare("SELECT f.club_id, c.nombre AS club_nombre, f.funcion FROM fichajes_torneo f LEFT JOIN clubes c ON f.club_id = c.id WHERE f.torneo_id = ? AND f.persona_id = ? AND f.funcion = ? AND f.club_id = ? AND f.activo = 1 LIMIT 1");
    $stmt_info_fichaje_arbitro = $db->prepare("SELECT f.club_id, c.nombre AS club_nombre, f.funcion FROM fichajes_torneo f LEFT JOIN clubes c ON f.club_id = c.id WHERE f.torneo_id = ? AND f.persona_id = ? AND f.funcion = 'arbitro' AND f.club_id IS NULL AND f.activo = 1 LIMIT 1");

    foreach ($filas as $num => $row) {
        $fila_num = $num + 2;
        $dni_raw = isset($row[$idx_dni]) ? trim((string)$row[$idx_dni]) : '';
        $dni = preg_replace('/[^0-9]/', '', $dni_raw);
        $sin_dni = ($dni === '');
        if ($sin_dni) {
            $contador_sin_dni++;
            $dni = 'SIN-DNI-' . $contador_sin_dni;
        }

        $apellido = $idx_apellido !== null && isset($row[$idx_apellido]) ? trim((string)$row[$idx_apellido]) : '';
        $nombre = $idx_nombre !== null && isset($row[$idx_nombre]) ? trim((string)$row[$idx_nombre]) : '';
        $fecha_nac = $idx_fecha !== null && isset($row[$idx_fecha]) ? parsearFecha($row[$idx_fecha]) : null;
        $sin_fecha = ($fecha_nac === null || $fecha_nac === '');
        $club_nombre = $idx_club !== null && isset($row[$idx_club]) ? trim((string)$row[$idx_club]) : '';
        $categoria_col = $idx_categoria !== null && isset($row[$idx_categoria]) ? (string)$row[$idx_categoria] : '';
        $rol = $idx_rol !== null && isset($row[$idx_rol]) ? (string)$row[$idx_rol] : '';
        $email = $idx_email !== null && isset($row[$idx_email]) ? trim((string)$row[$idx_email]) : '';
        $telefono = $idx_telefono !== null && isset($row[$idx_telefono]) ? trim((string)$row[$idx_telefono]) : '';
        $numero_camiseta = $idx_camiseta !== null && isset($row[$idx_camiseta]) ? trim((string)$row[$idx_camiseta]) : null;
        $numero_camiseta = ($numero_camiseta !== null && $numero_camiseta !== '') ? (int)$numero_camiseta : null;

        $par_cat = parsearCategoriaColumna($categoria_col, $funciones_permitidas);
        $funcion = $par_cat['funcion'];
        if ($idx_rol !== null && $rol !== '') {
            $funcion_rol = rolAFuncion($rol, $funciones_permitidas);
            if ($funcion_rol !== null) $funcion = $funcion_rol;
        }
        if ($funcion === 'arbitro') {
            $club_id = null;
        } else {
            $club_id = resolverClubId($club_nombre, $clubes_por_nombre, $clubes_mapeo);
            if ($club_id === null && $club_nombre !== '') {
                $errores[] = "Fila $fila_num (DNI " . ($sin_dni ? $dni : $dni) . "): Club \"$club_nombre\" no encontrado. Asignalo en el paso anterior.";
                continue;
            }
        }

        if ($nombre === '') $nombre = 'Sin nombre';
        if ($apellido === '') $apellido = 'Sin apellido';

        $categoria_id = null;
        if ($funcion === 'jugador') {
            $anio_nac = $fecha_nac ? (int)date('Y', strtotime($fecha_nac)) : null;
            // Prioridad: categoría de la columna Excel (si no tiene DNI o no coincide con año de nacimiento, se ficha en la categoría del Excel)
            if ($par_cat['anio'] !== null && isset($categorias_por_anio[$par_cat['anio']])) {
                $categoria_id = $categorias_por_anio[$par_cat['anio']];
            } elseif ($anio_nac !== null) {
                $categoria_id = categoriaIdPorAnioNacimiento($anio_nac, $categorias_por_anio);
            }
        }

        $stmt_persona->bind_param("s", $dni);
        $stmt_persona->execute();
        $res = $stmt_persona->get_result();
        $persona_id = null;
        $fecha_nac_persona = null; // fecha de nacimiento usada para comparar con categoría (Excel o DB)
        if ($res && $res->num_rows > 0) {
            $row_p = $res->fetch_assoc();
            $persona_id = (int)$row_p['id'];
            if (!empty($row_p['fecha_nacimiento'])) {
                $fecha_nac_persona = $row_p['fecha_nacimiento'];
            }
            $personas_existentes++;
            $existentes_detalle[] = [
                'fila' => $fila_num,
                'dni' => $dni,
                'nombre' => $nombre,
                'apellido' => $apellido
            ];
        } else {
            $fecha_ins = $fecha_nac;
            $direccion = '';
            $observaciones = '';
            if ($fecha_ins !== null && $fecha_ins !== '') {
                $stmt_insert_persona->bind_param("ssssssss", $nombre, $apellido, $dni, $fecha_ins, $email, $telefono, $direccion, $observaciones);
                $ok = $stmt_insert_persona->execute();
            } else {
                $stmt_insert_persona_sin_fecha->bind_param("sssssss", $nombre, $apellido, $dni, $email, $telefono, $direccion, $observaciones);
                $ok = $stmt_insert_persona_sin_fecha->execute();
            }
            if ($ok) {
                $persona_id = (int)$db->getConnection()->insert_id;
                $fecha_nac_persona = $fecha_nac; // para nuevos: usar la del Excel
                $personas_creadas++;
            } else {
                $errores[] = "Fila $fila_num (DNI $dni): No se pudo crear la persona.";
                continue;
            }
        }

        $datos_faltantes = [];
        if ($sin_dni) $datos_faltantes[] = 'DNI';
        if ($sin_fecha) $datos_faltantes[] = 'Fecha de nacimiento';
        if ($funcion !== 'arbitro' && $club_nombre === '') $datos_faltantes[] = 'Club';
        if (!empty($datos_faltantes)) {
            $club_donde_falt = ($funcion === 'arbitro') ? 'Árbitro (sin club)' : (isset($clubes_por_id[$club_id]) ? $clubes_por_id[$club_id] : $club_nombre);
            $categoria_donde_falt = ($funcion === 'jugador' && $categoria_id !== null && isset($categorias_lista[$categoria_id])) ? (string)$categorias_lista[$categoria_id] : ucfirst($funcion);
            $faltantes[] = [
                'fila' => $fila_num,
                'dni' => $sin_dni ? $dni : $dni,
                'nombre' => $nombre,
                'apellido' => $apellido,
                'faltantes' => $datos_faltantes,
                'club_donde' => $club_donde_falt,
                'categoria_donde' => $categoria_donde_falt
            ];
        }

        $es_arbitro = ($funcion === 'arbitro');
        if ($es_arbitro) {
            $stmt_check_fichaje_arbitro->bind_param("iis", $torneo_id, $persona_id, $funcion);
            $stmt_check_fichaje_arbitro->execute();
            $resCheck = $stmt_check_fichaje_arbitro->get_result();
        } else {
            $stmt_check_fichaje->bind_param("iisi", $torneo_id, $persona_id, $funcion, $club_id);
            $stmt_check_fichaje->execute();
            $resCheck = $stmt_check_fichaje->get_result();
        }
        if ($resCheck && $resCheck->num_rows > 0) {
            $fichajes_omitidos++;
            // Detalle del fichaje ya existente (club origen) vs club de la planilla (destino)
            $club_origen_nombre = '';
            if ($es_arbitro) {
                $stmt_info_fichaje_arbitro->bind_param("ii", $torneo_id, $persona_id);
                $stmt_info_fichaje_arbitro->execute();
                $info = $stmt_info_fichaje_arbitro->get_result();
            } else {
                $stmt_info_fichaje->bind_param("iisi", $torneo_id, $persona_id, $funcion, $club_id);
                $stmt_info_fichaje->execute();
                $info = $stmt_info_fichaje->get_result();
            }
            if ($info && $info->num_rows > 0) {
                $rowInfo = $info->fetch_assoc();
                $club_origen_nombre = (string)($rowInfo['club_nombre'] ?? '');
            }
            $omitidos_detalle[] = [
                'fila' => $fila_num,
                'dni' => $dni,
                'nombre' => $nombre,
                'apellido' => $apellido,
                'funcion' => $funcion,
                'club_origen' => $club_origen_nombre,
                'club_destino' => $club_nombre
            ];
            continue;
        }
        $obs = '';
        $club_donde_nombre = $es_arbitro ? 'Árbitro (sin club)' : (isset($clubes_por_id[$club_id]) ? $clubes_por_id[$club_id] : $club_nombre);
        $categoria_donde_texto = ($funcion === 'jugador' && $categoria_id !== null && isset($categorias_lista[$categoria_id])) ? (string)$categorias_lista[$categoria_id] : ucfirst($funcion);
        if ($es_arbitro) {
            $stmt_insert_fichaje_arbitro->bind_param("iisiis", $torneo_id, $persona_id, $funcion, $categoria_id, $numero_camiseta, $obs);
            if ($stmt_insert_fichaje_arbitro->execute()) {
                $fichajes_agregados++;
                $fichados_detalle[] = [
                    'fila' => $fila_num,
                    'dni' => $dni,
                    'nombre' => $nombre,
                    'apellido' => $apellido,
                    'funcion' => $funcion,
                    'club_donde' => $club_donde_nombre,
                    'categoria_donde' => $categoria_donde_texto
                ];
            } else {
                $errores[] = "Fila $fila_num (DNI $dni): No se pudo crear el fichaje (árbitro).";
            }
        } else {
            $stmt_insert_fichaje->bind_param("iiisiss", $torneo_id, $persona_id, $club_id, $funcion, $categoria_id, $numero_camiseta, $obs);
            if ($stmt_insert_fichaje->execute()) {
                $fichajes_agregados++;
                $fichados_detalle[] = [
                    'fila' => $fila_num,
                    'dni' => $dni,
                    'nombre' => $nombre,
                    'apellido' => $apellido,
                    'funcion' => $funcion,
                    'club_donde' => $club_donde_nombre,
                    'categoria_donde' => $categoria_donde_texto
                ];
                // Jugadores fichados en una categoría que no coincide con su fecha de nacimiento
                if ($funcion === 'jugador' && $categoria_id !== null && isset($categorias_lista[$categoria_id])) {
                    $anio_categoria = (int)$categorias_lista[$categoria_id];
                    $anio_nac = $fecha_nac_persona ? (int)date('Y', strtotime($fecha_nac_persona)) : null;
                    if ($anio_nac === null || $anio_nac !== $anio_categoria) {
                        $jugadores_categoria_no_coincide[] = [
                            'fila' => $fila_num,
                            'dni' => $dni,
                            'nombre' => $nombre,
                            'apellido' => $apellido,
                            'club_donde' => $club_donde_nombre,
                            'categoria_donde' => $categoria_donde_texto,
                            'fecha_nac' => $fecha_nac_persona ? $fecha_nac_persona : 'Sin fecha',
                            'anio_categoria' => $anio_categoria
                        ];
                    }
                }
            } else {
                $errores[] = "Fila $fila_num (DNI $dni): No se pudo crear el fichaje (posible duplicado).";
            }
        }
    }
    return [
        'personas_creadas' => $personas_creadas,
        'personas_existentes' => $personas_existentes,
        'fichajes_agregados' => $fichajes_agregados,
        'fichajes_omitidos' => $fichajes_omitidos,
        'errores' => $errores,
        'faltantes' => $faltantes,
        'existentes_detalle' => $existentes_detalle,
        'omitidos_detalle' => $omitidos_detalle,
        'fichados_detalle' => $fichados_detalle,
        'jugadores_categoria_no_coincide' => $jugadores_categoria_no_coincide
    ];
}

/**
 * Exporta el resumen de la carga a un archivo de texto en la carpeta /data
 * para poder revisarlo posteriormente (errores + personas con datos faltantes).
 *
 * Devuelve la ruta relativa al archivo generado (por ejemplo: data/fichaje_excel_20260225_123045_torneo_1.txt)
 */
function exportarResumenFichajeExcel($resumen, $torneo_id, $nombre_archivo_origen = '') {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    // Buscar nombre del torneo si está disponible
    $torneo_nombre = '';
    if (function_exists('is_array')) { // evitar notice en caso extremo
        global $torneos;
        if (!empty($torneos) && is_array($torneos)) {
            foreach ($torneos as $t) {
                if ((int)($t['id'] ?? 0) === (int)$torneo_id) {
                    $torneo_nombre = (string)($t['nombre'] ?? '');
                    break;
                }
            }
        }
    }

    $ts = date('Ymd_His');
    $base = 'fichaje_excel_' . $ts . '_torneo_' . (int)$torneo_id;
    $file = $dir . '/' . $base . '.txt';

    $lineas = [];
    $lineas[] = 'Fichaje desde Excel - ' . date('Y-m-d H:i:s');
    $lineas[] = 'Torneo ID: ' . (int)$torneo_id . ($torneo_nombre !== '' ? ' - ' . $torneo_nombre : '');
    if ($nombre_archivo_origen !== '') {
        $lineas[] = 'Archivo origen: ' . $nombre_archivo_origen;
    }
    $lineas[] = 'Personas creadas: ' . (int)($resumen['personas_creadas'] ?? 0);
    $lineas[] = 'Personas existentes reutilizadas: ' . (int)($resumen['personas_existentes'] ?? 0);
    $lineas[] = 'Fichajes agregados: ' . (int)($resumen['fichajes_agregados'] ?? 0);
    $lineas[] = 'Fichajes omitidos: ' . (int)($resumen['fichajes_omitidos'] ?? 0);
    $lineas[] = '';
    $lineas[] = '--- Advertencias / errores ---';
    $errores = $resumen['errores'] ?? [];
    if (!empty($errores)) {
        foreach ($errores as $e) {
            $lineas[] = '- ' . str_replace(["\r", "\n"], ' ', (string)$e);
        }
    } else {
        $lineas[] = '- (ninguno)';
    }
    $lineas[] = '';
    $lineas[] = '--- Personas con datos faltantes ---';
    $faltantes = $resumen['faltantes'] ?? [];
    if (!empty($faltantes)) {
        foreach ($faltantes as $f) {
            $fila = (int)($f['fila'] ?? 0);
            $dni = (string)($f['dni'] ?? '');
            $apellido = (string)($f['apellido'] ?? '');
            $nombre = (string)($f['nombre'] ?? '');
            $falt = isset($f['faltantes']) && is_array($f['faltantes']) ? implode(', ', $f['faltantes']) : '';
            $club_donde = (string)($f['club_donde'] ?? '');
            $categoria_donde = (string)($f['categoria_donde'] ?? '');
            $lineas[] = '- Fila ' . $fila . ' - DNI: ' . $dni . ' - ' . $apellido . ', ' . $nombre . ' - Faltantes: ' . $falt . ' - Fichado en: ' . $club_donde . ', ' . $categoria_donde;
        }
    } else {
        $lineas[] = '- (ninguna persona con datos faltantes)';
    }

    $lineas[] = '';
    $lineas[] = '--- Personas ya existentes reutilizadas ---';
    $existentes_detalle = $resumen['existentes_detalle'] ?? [];
    if (!empty($existentes_detalle)) {
        foreach ($existentes_detalle as $p) {
            $fila = (int)($p['fila'] ?? 0);
            $dni = (string)($p['dni'] ?? '');
            $apellido = (string)($p['apellido'] ?? '');
            $nombre = (string)($p['nombre'] ?? '');
            $lineas[] = '- Fila ' . $fila . ' - DNI: ' . $dni . ' - ' . $apellido . ', ' . $nombre;
        }
    } else {
        $lineas[] = '- (ninguna persona reutilizada)';
    }

    $lineas[] = '';
    $lineas[] = '--- Fichajes omitidos (ya estaban fichados) ---';
    $omitidos_detalle = $resumen['omitidos_detalle'] ?? [];
    if (!empty($omitidos_detalle)) {
        foreach ($omitidos_detalle as $o) {
            $fila = (int)($o['fila'] ?? 0);
            $dni = (string)($o['dni'] ?? '');
            $apellido = (string)($o['apellido'] ?? '');
            $nombre = (string)($o['nombre'] ?? '');
            $funcion = (string)($o['funcion'] ?? '');
            $club_origen = (string)($o['club_origen'] ?? '');
            $club_destino = (string)($o['club_destino'] ?? '');
            $lineas[] = '- Fila ' . $fila . ' - DNI: ' . $dni . ' - ' . $apellido . ', ' . $nombre . ' - Función: ' . $funcion . ' - Ya fichado en: ' . ($club_origen !== '' ? $club_origen : '(club original)') . ' - No se fichó en: ' . ($club_destino !== '' ? $club_destino : '(club de la planilla)');
        }
    } else {
        $lineas[] = '- (ningún fichaje omitido)';
    }

    $lineas[] = '';
    $lineas[] = '--- Fichados (dónde fue fichado cada uno) ---';
    $fichados_detalle = $resumen['fichados_detalle'] ?? [];
    if (!empty($fichados_detalle)) {
        foreach ($fichados_detalle as $f) {
            $fila = (int)($f['fila'] ?? 0);
            $dni = (string)($f['dni'] ?? '');
            $apellido = (string)($f['apellido'] ?? '');
            $nombre = (string)($f['nombre'] ?? '');
            $club_donde = (string)($f['club_donde'] ?? '');
            $categoria_donde = (string)($f['categoria_donde'] ?? '');
            $lineas[] = '- Fila ' . $fila . ' - DNI: ' . $dni . ' - ' . $apellido . ', ' . $nombre . ' - Fichado en: ' . $club_donde . ', ' . $categoria_donde;
        }
    } else {
        $lineas[] = '- (ningún fichaje en esta carga)';
    }

    $lineas[] = '';
    $lineas[] = '--- Jugadores fichados en club/categoría cuya fecha de nacimiento no coincide con la categoría ---';
    $jugadores_no_coincide = $resumen['jugadores_categoria_no_coincide'] ?? [];
    if (!empty($jugadores_no_coincide)) {
        foreach ($jugadores_no_coincide as $j) {
            $fila = (int)($j['fila'] ?? 0);
            $dni = (string)($j['dni'] ?? '');
            $apellido = (string)($j['apellido'] ?? '');
            $nombre = (string)($j['nombre'] ?? '');
            $club_donde = (string)($j['club_donde'] ?? '');
            $categoria_donde = (string)($j['categoria_donde'] ?? '');
            $fecha_nac = (string)($j['fecha_nac'] ?? '');
            $lineas[] = '- Fila ' . $fila . ' - DNI: ' . $dni . ' - ' . $apellido . ', ' . $nombre . ' - Fichado en: ' . $club_donde . ', categoría ' . $categoria_donde . ' - Fecha nac.: ' . $fecha_nac;
        }
    } else {
        $lineas[] = '- (ninguno)';
    }

    $contenido = implode("\r\n", $lineas) . "\r\n";
    @file_put_contents($file, $contenido, LOCK_EX);

    return 'data/' . basename($file);
}

$pide_mapeo_clubes = false;
$datos_mapeo = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_excel_confirmar']) && $tablas_ok) {
    // Segundo paso: procesar con mapeo de clubes
    $torneo_id = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : 0;
    $club_nombres = isset($_POST['club_nombres']) && is_array($_POST['club_nombres']) ? $_POST['club_nombres'] : [];
    $club_ids = isset($_POST['club_ids']) && is_array($_POST['club_ids']) ? $_POST['club_ids'] : [];
    $clubes_mapeo = [];
    foreach ($club_nombres as $idx => $nombre_excel) {
        $nombre_excel = trim((string)$nombre_excel);
        if ($nombre_excel !== '' && isset($club_ids[$idx]) && (int)$club_ids[$idx] > 0) {
            $clubes_mapeo[$nombre_excel] = (int)$club_ids[$idx];
        }
    }
    $datos = isset($_SESSION['_fichaje_excel_datos']) ? $_SESSION['_fichaje_excel_datos'] : null;
    if (!$torneo_id || !$datos || empty($datos['filas']) || empty($datos['headers'])) {
        $mensaje = 'Sesión expirada o datos incompletos. Volvé a subir el archivo.';
        $tipo_mensaje = 'warning';
    } else {
        $filas = $datos['filas'];
        $headers = $datos['headers'];
        unset($_SESSION['_fichaje_excel_datos']);
        // Resolver índices
        $idx_dni = $idx_apellido = $idx_nombre = $idx_fecha = $idx_club = $idx_categoria = null;
        $idx_rol = $idx_email = $idx_telefono = $idx_camiseta = null;
        foreach ($headers as $i => $h) {
            if ($h === 'dni') $idx_dni = $i;
            elseif ($h === 'apellido') $idx_apellido = $i;
            elseif ($h === 'nombre') $idx_nombre = $i;
            elseif ($h === 'fecha_nacimiento') $idx_fecha = $i;
            elseif ($h === 'club') $idx_club = $i;
            elseif ($h === 'categoria') $idx_categoria = $i;
            elseif ($h === 'rol') $idx_rol = $i;
            elseif ($h === 'email') $idx_email = $i;
            elseif ($h === 'telefono') $idx_telefono = $i;
            elseif ($h === 'numero_camiseta') $idx_camiseta = $i;
        }
        if ($idx_dni === null || $idx_club === null || $idx_categoria === null) {
            $mensaje = 'Faltan columnas necesarias (DNI, Club, Categoria).';
            $tipo_mensaje = 'warning';
        } else {
            $clubes_por_id = [];
            foreach ($clubes as $c) { $clubes_por_id[(int)$c['id']] = (string)$c['nombre']; }
            $resumen = procesarFilasFichaje($db, $filas, $headers, $idx_dni, $idx_apellido, $idx_nombre, $idx_fecha, $idx_rol, $idx_email, $idx_telefono, $idx_camiseta, $idx_club, $idx_categoria, $torneo_id, $clubes_por_nombre, $clubes_mapeo, $categorias_por_anio, $categorias_lista, $funciones_permitidas, $clubes_por_id);
            auditLog('modificacion', 'fichaje', "Carga Excel: " . ($resumen['fichajes_agregados'] ?? 0) . " fichajes, " . ($resumen['personas_creadas'] ?? 0) . " personas nuevas", "Torneo $torneo_id");
            $resumen['archivo_log'] = exportarResumenFichajeExcel($resumen, $torneo_id, '');
            $tipo_mensaje = 'success';
            $mensaje = 'Procesamiento finalizado.';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_excel']) && $tablas_ok) {
    $torneo_id = isset($_POST['torneo_id']) ? (int)$_POST['torneo_id'] : 0;
    if (!$torneo_id) {
        $mensaje = 'Seleccioná el torneo.';
        $tipo_mensaje = 'warning';
    } elseif (empty($_FILES['archivo_excel']['tmp_name']) || !is_uploaded_file($_FILES['archivo_excel']['tmp_name'])) {
        $mensaje = 'Seleccioná un archivo CSV o Excel.';
        $tipo_mensaje = 'warning';
    } else {
        $path = $_FILES['archivo_excel']['tmp_name'];
        $nombre_orig = $_FILES['archivo_excel']['name'];
        $ext = strtolower(pathinfo($nombre_orig, PATHINFO_EXTENSION));

        $filas = [];
        $headers = [];

        if ($ext === 'csv') {
            $fp = fopen($path, 'r');
            if (!$fp) {
                $mensaje = 'No se pudo leer el archivo CSV.';
                $tipo_mensaje = 'danger';
            } else {
                $enc = fread($fp, 2);
                fseek($fp, 0);
                if ($enc === "\xFF\xFE" || $enc === "\xFE\xFF") {
                    stream_filter_append($fp, 'convert.iconv.UTF-16/UTF-8');
                }
                $primera = fgetcsv($fp, 0, ';');
                if ($primera === false) $primera = fgetcsv($fp, 0, ',');
                if ($primera !== false) {
                    $primera = array_map('asegurarUtf8', $primera);
                    $headers = array_map('normalizarColumna', $primera);
                    while (($row = fgetcsv($fp, 0, ';')) !== false) {
                        if (count($row) === 1 && strpos($row[0], ',') !== false) $row = str_getcsv($row[0], ',');
                        $row = array_map('asegurarUtf8', $row);
                        $filas[] = $row;
                    }
                }
                fclose($fp);
            }
        } elseif ($ext === 'xlsx' || $ext === 'xls') {
            $autoload = __DIR__ . '/vendor/autoload.php';
            if (!file_exists($autoload)) {
                $mensaje = 'Para subir archivos Excel (.xlsx/.xls) ejecutá en la carpeta del proyecto: <code>composer require phpoffice/phpspreadsheet</code>. Mientras tanto podés exportar la planilla desde Excel como <strong>CSV (delimitado por coma o punto y coma)</strong> y subirla aquí.';
                $tipo_mensaje = 'warning';
            } else {
                require_once $autoload;
                try {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                    $hoja = $spreadsheet->getActiveSheet();
                    $fila1 = $hoja->toArray()[0] ?? [];
                    $headers = array_map('normalizarColumna', $fila1);
                    $maxRow = $hoja->getHighestRow();
                    for ($i = 2; $i <= $maxRow; $i++) {
                        $row = [];
                        $maxCol = $hoja->getHighestColumn();
                        $maxColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($maxCol);
                        for ($c = 1; $c <= $maxColIndex; $c++) {
                            $row[] = $hoja->getCellByColumnAndRow($c, $i)->getValue();
                        }
                        $filas[] = $row;
                    }
                } catch (Exception $e) {
                    $mensaje = 'Error al leer el Excel: ' . htmlspecialchars($e->getMessage());
                    $tipo_mensaje = 'danger';
                }
            }
        } else {
            $mensaje = 'Formato no soportado. Usá .csv o .xlsx (con composer install).';
            $tipo_mensaje = 'warning';
        }

        if (empty($mensaje) && !empty($headers) && isset($headers[0])) {
            $idx_dni = $idx_apellido = $idx_nombre = $idx_fecha = $idx_club = $idx_categoria = null;
            $idx_rol = $idx_email = $idx_telefono = $idx_camiseta = null;
            foreach ($headers as $i => $h) {
                if ($h === 'dni') $idx_dni = $i;
                elseif ($h === 'apellido') $idx_apellido = $i;
                elseif ($h === 'nombre') $idx_nombre = $i;
                elseif ($h === 'fecha_nacimiento') $idx_fecha = $i;
                elseif ($h === 'club') $idx_club = $i;
                elseif ($h === 'categoria') $idx_categoria = $i;
                elseif ($h === 'rol') $idx_rol = $i;
                elseif ($h === 'email') $idx_email = $i;
                elseif ($h === 'telefono') $idx_telefono = $i;
                elseif ($h === 'numero_camiseta') $idx_camiseta = $i;
            }
            if ($idx_dni === null || $idx_club === null || $idx_categoria === null) {
                $mensaje = 'La planilla debe tener columnas: <strong>DNI</strong>, <strong>Apellido</strong>, <strong>Nombre</strong>, <strong>Fecha Nac.</strong>, <strong>Club</strong>, <strong>Categoria</strong>. Revisá la primera fila (encabezados).';
                $tipo_mensaje = 'warning';
            } else {
                $clubes_en_excel = [];
                foreach ($filas as $row) {
                    $club_nom = $idx_club !== null && isset($row[$idx_club]) ? trim((string)$row[$idx_club]) : '';
                    if ($club_nom !== '') $clubes_en_excel[$club_nom] = true;
                }
                $unknown_clubs = [];
                foreach (array_keys($clubes_en_excel) as $nombre_excel) {
                    if (resolverClubId($nombre_excel, $clubes_por_nombre, []) === null) {
                        $unknown_clubs[$nombre_excel] = true;
                    }
                }
                if (!empty($unknown_clubs)) {
                    $_SESSION['_fichaje_excel_datos'] = [
                        'filas' => $filas,
                        'headers' => $headers,
                        'torneo_id' => $torneo_id,
                        'clubes_mapeo' => []
                    ];
                    $torneo_nombre = '';
                    foreach ($torneos as $t) {
                        if ((int)$t['id'] === $torneo_id) { $torneo_nombre = $t['nombre']; break; }
                    }
                    $pide_mapeo_clubes = true;
                    $datos_mapeo = [
                        'unknown_clubs' => array_keys($unknown_clubs),
                        'torneo_id' => $torneo_id,
                        'torneo_nombre' => $torneo_nombre
                    ];
                    $mensaje = 'Algunos clubes del Excel no coinciden con ningún club en el sistema. Indicá a qué club corresponde cada uno y procesá.';
                    $tipo_mensaje = 'warning';
                } else {
                    $clubes_por_id = [];
                    foreach ($clubes as $c) { $clubes_por_id[(int)$c['id']] = (string)$c['nombre']; }
                    $resumen = procesarFilasFichaje($db, $filas, $headers, $idx_dni, $idx_apellido, $idx_nombre, $idx_fecha, $idx_rol, $idx_email, $idx_telefono, $idx_camiseta, $idx_club, $idx_categoria, $torneo_id, $clubes_por_nombre, [], $categorias_por_anio, $categorias_lista, $funciones_permitidas, $clubes_por_id);
                    auditLog('modificacion', 'fichaje', "Carga Excel: " . ($resumen['fichajes_agregados'] ?? 0) . " fichajes, " . ($resumen['personas_creadas'] ?? 0) . " personas nuevas", "Torneo $torneo_id");
                    $resumen['archivo_log'] = exportarResumenFichajeExcel($resumen, $torneo_id, $nombre_orig ?? '');
                    $tipo_mensaje = 'success';
                    $mensaje = 'Procesamiento finalizado.';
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
    <title>Fichar desde Excel - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Fichar desde Excel</h1>
        <p class="text-muted">Subí la planilla con columnas: <strong>DNI</strong>, <strong>Fecha Nac.</strong>, <strong>Apellido</strong>, <strong>Nombre</strong>, <strong>Club</strong>, <strong>Categoria</strong>. El club puede ser el nombre exacto del club en el sistema; si no coincide, te preguntaremos a qué club asignar cada uno. La categoría se verifica con el año de nacimiento (jugadores) o puede ser "Delegado" / "Representante".</p>

        <?php if (!$tablas_ok): ?>
            <div class="alert alert-warning">
                Ejecutá el archivo <strong>fichaje_migracion.sql</strong> en la base de datos para crear las tablas personas y fichajes_torneo.
            </div>
        <?php elseif (!empty($mensaje)): ?>
            <div class="alert alert-<?php echo $tipo_mensaje === 'danger' ? 'danger' : ($tipo_mensaje === 'success' ? 'success' : 'warning'); ?>">
                <?php echo $mensaje; ?>
            </div>
            <?php if ($resumen): ?>
                <div class="card shadow-sm mb-3">
                    <div class="card-header"><strong>Resumen</strong></div>
                    <div class="card-body">
                        <ul class="mb-0">
                            <li><strong>Personas creadas:</strong> <?php echo (int)$resumen['personas_creadas']; ?></li>
                            <li><strong>Personas ya existentes (reutilizadas):</strong> <?php echo (int)$resumen['personas_existentes']; ?></li>
                            <li><strong>Fichajes agregados:</strong> <?php echo (int)$resumen['fichajes_agregados']; ?></li>
                            <li><strong>Fichajes omitidos (ya estaban fichados):</strong> <?php echo (int)$resumen['fichajes_omitidos']; ?></li>
                        </ul>
                        <div class="card bg-light border mt-3 mb-3">
                            <div class="card-body py-2">
                                <p class="mb-2 small fw-bold">Ir al listado:</p>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php if (!empty($resumen['errores'])): ?><a href="#resumen-errores" class="btn btn-sm btn-outline-danger">Advertencias/errores</a><?php endif; ?>
                                    <?php if (!empty($resumen['faltantes'])): ?><a href="#resumen-faltantes" class="btn btn-sm btn-outline-warning">Personas con dato faltante</a><?php endif; ?>
                                    <?php if (!empty($resumen['omitidos_detalle'])): ?><a href="#resumen-omitidos" class="btn btn-sm btn-outline-secondary">Fichajes omitidos (ya fichados)</a><?php endif; ?>
                                    <?php if (!empty($resumen['jugadores_categoria_no_coincide'])): ?><a href="#resumen-categoria-no-coincide" class="btn btn-sm btn-outline-info">Jugadores con categoría que no coincide</a><?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php if (!empty($resumen['errores'])): ?>
                            <div id="resumen-errores">
                            <p class="mt-2 mb-1"><strong>Advertencias/errores:</strong></p>
                            <ul class="small text-muted mb-0">
                                <?php foreach ($resumen['errores'] as $e): ?>
                                    <li><?php echo htmlspecialchars($e); ?></li>
                                <?php endforeach; ?>
                            </ul>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($resumen['faltantes'])): ?>
                            <div id="resumen-faltantes">
                            <p class="mt-3 mb-1"><strong>Personas con algún dato faltante (revisar y completar después):</strong></p>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>Fila</th><th>DNI / Ident.</th><th>Apellido</th><th>Nombre</th><th>Datos faltantes</th><th>Club (donde se fichó)</th><th>Categoría (donde se fichó)</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($resumen['faltantes'] as $f): ?>
                                            <tr>
                                                <td><?php echo (int)$f['fila']; ?></td>
                                                <td><?php echo htmlspecialchars($f['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($f['apellido']); ?></td>
                                                <td><?php echo htmlspecialchars($f['nombre']); ?></td>
                                                <td><?php echo htmlspecialchars(implode(', ', $f['faltantes'])); ?></td>
                                                <td><?php echo htmlspecialchars($f['club_donde'] ?? ''); ?></td>
                                                <td><?php echo htmlspecialchars($f['categoria_donde'] ?? ''); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($resumen['existentes_detalle'])): ?>
                            <p class="mt-3 mb-1"><strong>Personas ya existentes reutilizadas en la base:</strong></p>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead><tr><th>Fila</th><th>DNI</th><th>Apellido</th><th>Nombre</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($resumen['existentes_detalle'] as $p): ?>
                                            <tr>
                                                <td><?php echo (int)$p['fila']; ?></td>
                                                <td><?php echo htmlspecialchars($p['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($p['apellido']); ?></td>
                                                <td><?php echo htmlspecialchars($p['nombre']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($resumen['omitidos_detalle'])): ?>
                            <div id="resumen-omitidos">
                            <p class="mt-3 mb-1"><strong>Fichajes omitidos (ya estaban fichados):</strong></p>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Fila</th>
                                            <th>DNI</th>
                                            <th>Apellido</th>
                                            <th>Nombre</th>
                                            <th>Función</th>
                                            <th>Ya fichado en</th>
                                            <th>No se fichó en</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($resumen['omitidos_detalle'] as $o): ?>
                                            <tr>
                                                <td><?php echo (int)$o['fila']; ?></td>
                                                <td><?php echo htmlspecialchars($o['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($o['apellido']); ?></td>
                                                <td><?php echo htmlspecialchars($o['nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($o['funcion']); ?></td>
                                                <td><?php echo htmlspecialchars($o['club_origen'] !== '' ? $o['club_origen'] : '(club original)'); ?></td>
                                                <td><?php echo htmlspecialchars($o['club_destino'] !== '' ? $o['club_destino'] : '(club de la planilla)'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($resumen['jugadores_categoria_no_coincide'])): ?>
                            <div id="resumen-categoria-no-coincide">
                            <?php
                            $categoria_mas_chica_anio = (!empty($categorias_lista)) ? max($categorias_lista) : null;
                            $jugadores_no_coincide_ordenados = $resumen['jugadores_categoria_no_coincide'];
                            usort($jugadores_no_coincide_ordenados, function($a, $b) use ($categoria_mas_chica_anio) {
                                if ($categoria_mas_chica_anio === null) return 0;
                                $a_es_chica = (isset($a['anio_categoria']) && (int)$a['anio_categoria'] === (int)$categoria_mas_chica_anio);
                                $b_es_chica = (isset($b['anio_categoria']) && (int)$b['anio_categoria'] === (int)$categoria_mas_chica_anio);
                                if ($a_es_chica && !$b_es_chica) return 1;
                                if (!$a_es_chica && $b_es_chica) return -1;
                                return 0;
                            });
                            ?>
                            <p class="mt-3 mb-1"><strong>Jugadores fichados en club/categoría cuya fecha de nacimiento no coincide con la categoría:</strong></p>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Fila</th>
                                            <th>DNI</th>
                                            <th>Apellido</th>
                                            <th>Nombre</th>
                                            <th>Club</th>
                                            <th>Categoría (fichado)</th>
                                            <th>Fecha nac.</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($jugadores_no_coincide_ordenados as $j): ?>
                                            <?php $es_categoria_mas_chica = ($categoria_mas_chica_anio !== null && isset($j['anio_categoria']) && (int)$j['anio_categoria'] === (int)$categoria_mas_chica_anio); ?>
                                            <tr class="<?php echo $es_categoria_mas_chica ? 'table-secondary text-muted' : ''; ?>">
                                                <td><?php echo (int)$j['fila']; ?></td>
                                                <td><?php echo htmlspecialchars($j['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($j['apellido']); ?></td>
                                                <td><?php echo htmlspecialchars($j['nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($j['club_donde']); ?></td>
                                                <td><?php echo htmlspecialchars($j['categoria_donde']); ?></td>
                                                <td><?php echo htmlspecialchars($j['fecha_nac'] ?? ''); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($resumen['archivo_log'])): ?>
                            <p class="mt-3 mb-1 small text-muted">
                                Se generó un archivo de control en la carpeta <code>data</code>:
                                <code><?php echo htmlspecialchars($resumen['archivo_log']); ?></code>
                            </p>
                            <a href="<?php echo htmlspecialchars($resumen['archivo_log']); ?>" class="btn btn-sm btn-outline-secondary" download>
                                Exportar informe
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($resumen['fichados_detalle'])): ?>
                            <p class="mt-3 mb-1"><strong>Fichados (dónde fue fichado cada uno):</strong></p>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Fila</th>
                                            <th>DNI</th>
                                            <th>Apellido</th>
                                            <th>Nombre</th>
                                            <th>Fichado en</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($resumen['fichados_detalle'] as $f): ?>
                                            <tr>
                                                <td><?php echo (int)$f['fila']; ?></td>
                                                <td><?php echo htmlspecialchars($f['dni']); ?></td>
                                                <td><?php echo htmlspecialchars($f['apellido']); ?></td>
                                                <td><?php echo htmlspecialchars($f['nombre']); ?></td>
                                                <td><?php echo htmlspecialchars($f['club_donde']); ?>, <?php echo htmlspecialchars($f['categoria_donde']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($tablas_ok && !empty($torneos) && !empty($clubes)): ?>
            <?php if ($pide_mapeo_clubes && $datos_mapeo): ?>
            <div class="alert alert-warning"><?php echo htmlspecialchars($mensaje); ?></div>
            <div class="card shadow-sm mb-3">
                <div class="card-header"><strong>Indicá a qué club corresponde cada uno</strong></div>
                <div class="card-body">
                    <form method="post">
                        <input type="hidden" name="subir_excel_confirmar" value="1">
                        <input type="hidden" name="torneo_id" value="<?php echo (int)$datos_mapeo['torneo_id']; ?>">
                        <?php foreach ($datos_mapeo['unknown_clubs'] as $idx => $nombre_excel): ?>
                        <div class="mb-3">
                            <label class="form-label">"<?php echo htmlspecialchars($nombre_excel); ?>" → fichar en:</label>
                            <input type="hidden" name="club_nombres[<?php echo (int)$idx; ?>]" value="<?php echo htmlspecialchars($nombre_excel); ?>">
                            <select name="club_ids[<?php echo (int)$idx; ?>]" class="form-select" required>
                                <option value="">-- Elegir club --</option>
                                <?php foreach ($clubes as $c): ?>
                                    <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endforeach; ?>
                        <button type="submit" class="btn btn-primary">Procesar con este mapeo</button>
                        <a href="fichaje_excel.php" class="btn btn-secondary">Cancelar y subir de nuevo</a>
                    </form>
                </div>
            </div>
            <?php else: ?>
            <div class="card shadow-sm">
                <div class="card-body">
                    <form method="post" enctype="multipart/form-data">
                        <input type="hidden" name="subir_excel" value="1">
                        <div class="mb-3">
                            <label for="torneo_id" class="form-label">Torneo</label>
                            <select name="torneo_id" id="torneo_id" class="form-select" required>
                                <?php foreach ($torneos as $t): ?>
                                    <option value="<?php echo (int)$t['id']; ?>" <?php echo $torneo_predeterminado && (int)$torneo_predeterminado['id'] === (int)$t['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($t['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="archivo_excel" class="form-label">Archivo CSV o Excel (.xlsx / .xls)</label>
                            <input type="file" name="archivo_excel" id="archivo_excel" class="form-control" accept=".csv,.xlsx,.xls" required>
                            <small class="text-muted">Primera fila = encabezados. Columnas: <strong>DNI</strong>, <strong>Fecha Nac.</strong> (o Fecha de nacimiento), <strong>Apellido</strong>, <strong>Nombre</strong>, <strong>Club</strong> (nombre del club), <strong>Categoria</strong> (año ej. 2015, o "Delegado"/"Representante"). Opcional: Rol, Email, Telefono, Numero camiseta.</small>
                        </div>
                        <button type="submit" class="btn btn-primary">Subir y procesar</button>
                        <a href="admin.php" class="btn btn-secondary">Volver al admin</a>
                    </form>
                </div>
            </div>
            <?php endif; ?>
        <?php elseif ($tablas_ok): ?>
            <div class="alert alert-warning">No hay torneos o clubes cargados.</div>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
