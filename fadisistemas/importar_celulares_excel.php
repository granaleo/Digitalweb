<?php
/**
 * Importar celulares desde Excel/CSV: columnas club, función, apellido, nombre, celular.
 * Actualiza personas.telefono cuando apellido y nombre coinciden (exacto, trim) y celular no está vacío.
 * Procesamiento por lotes (AJAX) con barra de progreso.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
if (file_exists(__DIR__ . '/includes/audit.php')) {
    require_once __DIR__ . '/includes/audit.php';
}

@set_time_limit(120);

requireAuth();
if (!esAdmin()) {
    if (!empty($_POST['ic_action'])) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'error' => 'sin_permisos']);
        exit;
    }
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';
/** @var array<int, array<string, string|int>>|null */
$filas_reporte = null;
$resumen = null;

$tabla_ok = false;
$r = $db->query("SHOW TABLES LIKE 'personas'");
if ($r && $r->num_rows > 0) {
    $tabla_ok = true;
}

function ic_tmp_dir() {
    $d = __DIR__ . '/data/import_cel_tmp';
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    return $d;
}

function ic_tmp_path($token) {
    $token = preg_replace('/[^a-f0-9]/', '', (string) $token);
    return ic_tmp_dir() . '/ic_' . $token . '.json';
}

function ic_json_response($data) {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function ic_normalizarColumnaImportCel($nombre) {
    $n = mb_strtolower(trim((string) $nombre), 'UTF-8');
    $n = str_replace(['á', 'é', 'í', 'ó', 'ú', 'ñ'], ['a', 'e', 'i', 'o', 'u', 'n'], $n);
    $n = preg_replace('/[^a-z0-9]/', '_', $n);
    $n = trim($n, '_');
    if (in_array($n, ['apellido', 'apellidos'], true)) {
        return 'apellido';
    }
    if (in_array($n, ['nombre', 'nombres'], true)) {
        return 'nombre';
    }
    if (in_array($n, ['telefono', 'tel', 'celular', 'cel', 'movil', 'móvil'], true)) {
        return 'telefono';
    }
    if (in_array($n, ['club', 'club_nombre', 'equipo'], true)) {
        return 'club';
    }
    if (in_array($n, ['rol', 'funcion', 'funció_n', 'función'], true)) {
        return 'funcion';
    }
    return $n;
}

function ic_asegurarUtf8($valor) {
    if ($valor === null || $valor === '') {
        return $valor;
    }
    $v = (string) $valor;
    if (mb_check_encoding($v, 'UTF-8')) {
        return $v;
    }
    $c = @mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
    return $c !== false ? $c : $v;
}

function ic_celdaATexto($v) {
    if ($v === null) {
        return '';
    }
    if (is_float($v) || is_int($v)) {
        return (string) $v;
    }
    if (is_numeric($v)) {
        $f = (float) $v;
        if (abs($f - round($f)) < 1e-9) {
            return (string) (int) round($f);
        }
    }
    return trim(ic_asegurarUtf8((string) $v));
}

/**
 * @return array{0: array, 1: array, 2: string}
 */
function ic_leer_archivo_planilla($path, $ext) {
    $filas = [];
    $headers = [];
    $mensaje = '';

    if ($ext === 'csv') {
        $fp = fopen($path, 'r');
        if (!$fp) {
            return [[], [], 'No se pudo leer el CSV.'];
        }
        $enc = fread($fp, 2);
        fseek($fp, 0);
        if ($enc === "\xFF\xFE" || $enc === "\xFE\xFF") {
            stream_filter_append($fp, 'convert.iconv.UTF-16/UTF-8');
        }
        $primera = fgetcsv($fp, 0, ';');
        if ($primera === false) {
            $primera = fgetcsv($fp, 0, ',');
        }
        if ($primera !== false) {
            $primera = array_map('ic_asegurarUtf8', $primera);
            $headers = array_map('ic_normalizarColumnaImportCel', $primera);
            while (($row = fgetcsv($fp, 0, ';')) !== false) {
                if (count($row) === 1 && strpos($row[0], ',') !== false) {
                    $row = str_getcsv($row[0], ',');
                }
                $row = array_map('ic_asegurarUtf8', $row);
                $filas[] = $row;
            }
        }
        fclose($fp);
    } elseif ($ext === 'xlsx' || $ext === 'xls') {
        $autoload = __DIR__ . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            return [[], [], 'Para Excel instalá dependencias: composer install (phpoffice/phpspreadsheet). O exportá el archivo como CSV.'];
        }
        require_once $autoload;
        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
            $hoja = $spreadsheet->getActiveSheet();
            $maxRow = $hoja->getHighestRow();
            $maxCol = $hoja->getHighestColumn();
            $maxColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($maxCol);
            $fila1 = [];
            for ($c = 1; $c <= $maxColIndex; $c++) {
                $cell = $hoja->getCellByColumnAndRow($c, 1);
                $raw = $cell->getValue();
                if (is_object($raw) && method_exists($raw, '__toString')) {
                    $raw = (string) $raw;
                }
                $fila1[] = $raw;
            }
            $headers = array_map('ic_normalizarColumnaImportCel', $fila1);
            for ($i = 2; $i <= $maxRow; $i++) {
                $row = [];
                for ($c = 1; $c <= $maxColIndex; $c++) {
                    $cell = $hoja->getCellByColumnAndRow($c, $i);
                    $raw = $cell->getValue();
                    if (is_object($raw) && method_exists($raw, '__toString')) {
                        $raw = (string) $raw;
                    }
                    $row[] = $raw;
                }
                $filas[] = $row;
            }
        } catch (Throwable $e) {
            return [[], [], 'Error al leer el Excel: ' . $e->getMessage()];
        }
    } else {
        return [[], [], 'Formato no soportado. Usá .csv, .xlsx o .xls'];
    }

    return [$headers, $filas, $mensaje];
}

/**
 * @param array $headers
 * @return array{0: ?int, 1: ?int, 2: ?int, 3: ?int, 4: ?int, 5: string}
 */
function ic_indices_desde_headers($headers) {
    $idx_apellido = $idx_nombre = $idx_tel = $idx_club = $idx_funcion = null;
    foreach ($headers as $i => $h) {
        if ($h === 'apellido') {
            $idx_apellido = $i;
        } elseif ($h === 'nombre') {
            $idx_nombre = $i;
        } elseif ($h === 'telefono') {
            $idx_tel = $i;
        } elseif ($h === 'club') {
            $idx_club = $i;
        } elseif ($h === 'funcion') {
            $idx_funcion = $i;
        }
    }
    if ($idx_apellido === null || $idx_nombre === null || $idx_tel === null) {
        return [null, null, null, null, null, 'Faltan columnas obligatorias: Apellido, Nombre y Celular (o Teléfono).'];
    }
    return [$idx_apellido, $idx_nombre, $idx_tel, $idx_club, $idx_funcion, ''];
}

/** Procesar un lote de filas; devuelve [ reporte_filas, delta_resumen ] */
function ic_procesar_lote(
    mysqli $mysqli,
    array $filas_slice,
    int $offset_base,
    int $idx_apellido,
    int $idx_nombre,
    int $idx_tel,
    $idx_club,
    $idx_funcion
) {
    $filas_reporte = [];
    $delta = ['actualizados' => 0, 'sin_celular' => 0, 'no_encontrado' => 0, 'ambiguo' => 0, 'sin_datos' => 0];

    $stmt_find = $mysqli->prepare('SELECT id FROM personas WHERE apellido = ? AND nombre = ? AND activo = 1');
    $stmt_upd = $mysqli->prepare('UPDATE personas SET telefono = ? WHERE id = ? AND activo = 1');
    if (!$stmt_find || !$stmt_upd) {
        return [[[
            'fila' => $offset_base + 2,
            'apellido' => '',
            'nombre' => '',
            'club' => '',
            'funcion' => '',
            'celular' => '',
            'estado' => 'error',
            'detalle' => $mysqli->error,
        ]], $delta];
    }

    foreach ($filas_slice as $j => $row) {
        $nrow = $offset_base + $j + 2;
        $ap = isset($row[$idx_apellido]) ? trim(ic_celdaATexto($row[$idx_apellido])) : '';
        $nom = isset($row[$idx_nombre]) ? trim(ic_celdaATexto($row[$idx_nombre])) : '';
        $cel = isset($row[$idx_tel]) ? trim(ic_celdaATexto($row[$idx_tel])) : '';
        $club_txt = ($idx_club !== null && isset($row[$idx_club])) ? trim(ic_celdaATexto($row[$idx_club])) : '';
        $fun_txt = ($idx_funcion !== null && isset($row[$idx_funcion])) ? trim(ic_celdaATexto($row[$idx_funcion])) : '';

        if ($ap === '' && $nom === '' && $cel === '') {
            continue;
        }

        if ($ap === '' || $nom === '') {
            $delta['sin_datos']++;
            $filas_reporte[] = [
                'fila' => $nrow,
                'apellido' => $ap,
                'nombre' => $nom,
                'club' => $club_txt,
                'funcion' => $fun_txt,
                'celular' => $cel,
                'estado' => 'sin_apellido_o_nombre',
                'detalle' => 'Falta apellido o nombre',
            ];
            continue;
        }

        if ($cel === '') {
            $delta['sin_celular']++;
            $filas_reporte[] = [
                'fila' => $nrow,
                'apellido' => $ap,
                'nombre' => $nom,
                'club' => $club_txt,
                'funcion' => $fun_txt,
                'celular' => '',
                'estado' => 'omitido_sin_celular',
                'detalle' => 'Celular vacío; no se actualiza',
            ];
            continue;
        }

        $stmt_find->bind_param('ss', $ap, $nom);
        $stmt_find->execute();
        $res = $stmt_find->get_result();
        $ids = [];
        if ($res) {
            while ($rr = $res->fetch_assoc()) {
                $ids[] = (int) $rr['id'];
            }
        }

        if (count($ids) === 0) {
            $delta['no_encontrado']++;
            $filas_reporte[] = [
                'fila' => $nrow,
                'apellido' => $ap,
                'nombre' => $nom,
                'club' => $club_txt,
                'funcion' => $fun_txt,
                'celular' => $cel,
                'estado' => 'no_encontrado',
                'detalle' => 'Ninguna persona activa con ese apellido y nombre',
            ];
        } elseif (count($ids) > 1) {
            $delta['ambiguo']++;
            $filas_reporte[] = [
                'fila' => $nrow,
                'apellido' => $ap,
                'nombre' => $nom,
                'club' => $club_txt,
                'funcion' => $fun_txt,
                'celular' => $cel,
                'estado' => 'ambiguo',
                'detalle' => count($ids) . ' personas coinciden; no se actualiza',
            ];
        } else {
            $pid = $ids[0];
            $tel_norm = mb_substr($cel, 0, 50, 'UTF-8');
            $stmt_upd->bind_param('si', $tel_norm, $pid);
            if ($stmt_upd->execute()) {
                $delta['actualizados']++;
                $filas_reporte[] = [
                    'fila' => $nrow,
                    'apellido' => $ap,
                    'nombre' => $nom,
                    'club' => $club_txt,
                    'funcion' => $fun_txt,
                    'celular' => $tel_norm,
                    'estado' => 'ok',
                    'detalle' => 'ID ' . $pid,
                ];
            } else {
                $filas_reporte[] = [
                    'fila' => $nrow,
                    'apellido' => $ap,
                    'nombre' => $nom,
                    'club' => $club_txt,
                    'funcion' => $fun_txt,
                    'celular' => $cel,
                    'estado' => 'error',
                    'detalle' => $stmt_upd->error,
                ];
            }
        }
    }

    $stmt_find->close();
    $stmt_upd->close();

    return [$filas_reporte, $delta];
}

// ——— API AJAX ———
if ($tabla_ok && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ic_action'])) {
    $action = (string) $_POST['ic_action'];
    if ($action === 'start') {
        if (empty($_FILES['archivo']['tmp_name']) || !is_uploaded_file($_FILES['archivo']['tmp_name'])) {
            ic_json_response(['ok' => false, 'error' => 'Seleccioná un archivo Excel o CSV.']);
        }
        $path = $_FILES['archivo']['tmp_name'];
        $nombre_orig = $_FILES['archivo']['name'] ?? '';
        $ext = strtolower(pathinfo((string) $nombre_orig, PATHINFO_EXTENSION));

        [$headers, $filas, $err] = ic_leer_archivo_planilla($path, $ext);
        if ($err !== '') {
            ic_json_response(['ok' => false, 'error' => $err]);
        }
        if ($headers === [] || !isset($headers[0])) {
            ic_json_response(['ok' => false, 'error' => 'No se encontraron encabezados en la primera fila.']);
        }

        [$idx_apellido, $idx_nombre, $idx_tel, $idx_club, $idx_funcion, $err_cols] = ic_indices_desde_headers($headers);
        if ($err_cols !== '') {
            ic_json_response(['ok' => false, 'error' => $err_cols]);
        }

        if (!empty($_SESSION['ic_import_token'])) {
            @unlink(ic_tmp_path($_SESSION['ic_import_token']));
        }

        $token = bin2hex(random_bytes(16));
        $payload = [
            'filas' => $filas,
            'idx_apellido' => $idx_apellido,
            'idx_nombre' => $idx_nombre,
            'idx_tel' => $idx_tel,
            'idx_club' => $idx_club,
            'idx_funcion' => $idx_funcion,
            'creado' => time(),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            ic_json_response(['ok' => false, 'error' => 'No se pudo serializar la planilla (caracteres no válidos).']);
        }
        if (file_put_contents(ic_tmp_path($token), $json) === false) {
            ic_json_response(['ok' => false, 'error' => 'No se pudo guardar la planilla temporal en data/import_cel_tmp/.']);
        }
        $_SESSION['ic_import_token'] = $token;
        $_SESSION['ic_delta_acc'] = [
            'actualizados' => 0,
            'sin_celular' => 0,
            'no_encontrado' => 0,
            'ambiguo' => 0,
            'sin_datos' => 0,
        ];

        $total = count($filas);
        ic_json_response([
            'ok' => true,
            'token' => $token,
            'total' => $total,
        ]);
    }

    if ($action === 'batch') {
        $token = isset($_POST['token']) ? (string) $_POST['token'] : '';
        if ($token === '' || empty($_SESSION['ic_import_token']) || !hash_equals($_SESSION['ic_import_token'], $token)) {
            ic_json_response(['ok' => false, 'error' => 'Sesión o token inválido. Volvé a subir el archivo.']);
        }
        $path = ic_tmp_path($token);
        if (!is_file($path)) {
            ic_json_response(['ok' => false, 'error' => 'El archivo temporal expiró o no existe. Subí de nuevo.']);
        }
        $raw = file_get_contents($path);
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['filas'], $data['idx_apellido'], $data['idx_nombre'], $data['idx_tel'])) {
            ic_json_response(['ok' => false, 'error' => 'Datos temporales corruptos.']);
        }

        $filas = $data['filas'];
        $total = count($filas);
        $offset = isset($_POST['offset']) ? max(0, (int) $_POST['offset']) : 0;
        $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 25;
        $limit = min(80, max(5, $limit));

        $slice = array_slice($filas, $offset, $limit);
        $mysqli = $db->getConnection();

        [$chunk_report, $delta] = ic_procesar_lote(
            $mysqli,
            $slice,
            $offset,
            (int) $data['idx_apellido'],
            (int) $data['idx_nombre'],
            (int) $data['idx_tel'],
            $data['idx_club'],
            $data['idx_funcion']
        );

        if (empty($_SESSION['ic_delta_acc']) || !is_array($_SESSION['ic_delta_acc'])) {
            $_SESSION['ic_delta_acc'] = [
                'actualizados' => 0,
                'sin_celular' => 0,
                'no_encontrado' => 0,
                'ambiguo' => 0,
                'sin_datos' => 0,
            ];
        }
        foreach ($delta as $k => $v) {
            $_SESSION['ic_delta_acc'][$k] = (int) ($_SESSION['ic_delta_acc'][$k] ?? 0) + (int) $v;
        }

        $processed_hasta = $offset + count($slice);
        $done = $processed_hasta >= $total;
        $percent = $total > 0 ? min(100, (int) round($processed_hasta / $total * 100)) : 100;

        $out = [
            'ok' => true,
            'offset' => $offset,
            'processed' => count($slice),
            'total' => $total,
            'percent' => $percent,
            'done' => $done,
            'rows' => $chunk_report,
            'delta' => $delta,
            'resumen' => $_SESSION['ic_delta_acc'],
        ];

        if ($done) {
            @unlink($path);
            unset($_SESSION['ic_import_token']);
            if (function_exists('auditLog')) {
                auditLog('modificacion', 'personas', 'Import celulares Excel', json_encode($_SESSION['ic_delta_acc'], JSON_UNESCAPED_UNICODE));
            }
            unset($_SESSION['ic_delta_acc']);
        }

        ic_json_response($out);
    }

    ic_json_response(['ok' => false, 'error' => 'Acción no reconocida.']);
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Importar celulares (Excel) - <?php echo htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
<?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4 mb-5">
    <h1 class="h3 mb-3">Importar celulares desde Excel</h1>
    <p class="text-muted small">Subí una planilla con encabezados: <strong>Club</strong>, <strong>Función</strong>, <strong>Apellido</strong>, <strong>Nombre</strong>, <strong>Celular</strong>. Se busca persona por apellido y nombre exactos (tras quitar espacios al inicio/fin). Si el celular no está vacío, se guarda en el campo teléfono de la persona. Si hay más de una persona con el mismo nombre y apellido, esa fila no se modifica.</p>

    <?php if (!$tabla_ok): ?>
        <div class="alert alert-warning">No existe la tabla <code>personas</code>.</div>
    <?php else: ?>
        <div id="ic-alerta" class="alert d-none" role="alert"></div>

        <div id="ic-progreso-wrap" class="mb-4 d-none">
            <label class="form-label small text-muted mb-1" id="ic-progreso-label">Procesando…</label>
            <div class="progress" style="height: 28px;">
                <div id="ic-progreso-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>
            </div>
        </div>

        <div id="ic-resumen-badges" class="row g-2 mb-3 small d-none"></div>

        <div id="ic-tabla-wrap" class="d-none table-responsive border rounded mb-4">
            <table class="table table-sm table-striped mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Fila</th>
                        <th>Apellido</th>
                        <th>Nombre</th>
                        <th>Club</th>
                        <th>Función</th>
                        <th>Celular</th>
                        <th>Resultado</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody id="ic-tabla-body"></tbody>
            </table>
        </div>

        <form id="ic-form" class="card shadow-sm" enctype="multipart/form-data">
            <div class="card-body">
                <div class="mb-3">
                    <label for="archivo" class="form-label">Archivo (.xlsx, .xls o .csv)</label>
                    <input type="file" name="archivo" id="archivo" class="form-control" accept=".csv,.xlsx,.xls" required>
                </div>
                <button type="submit" class="btn btn-primary" id="ic-btn-enviar">Procesar e importar</button>
                <a href="admin.php" class="btn btn-outline-secondary">Volver al menú</a>
            </div>
        </form>
    <?php endif; ?>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if ($tabla_ok): ?>
<script>
(function () {
  'use strict';
  var form = document.getElementById('ic-form');
  if (!form) return;
  var alerta = document.getElementById('ic-alerta');
  var progresoWrap = document.getElementById('ic-progreso-wrap');
  var progresoBar = document.getElementById('ic-progreso-bar');
  var progresoLabel = document.getElementById('ic-progreso-label');
  var resumenBadges = document.getElementById('ic-resumen-badges');
  var tablaWrap = document.getElementById('ic-tabla-wrap');
  var tablaBody = document.getElementById('ic-tabla-body');
  var btnEnviar = document.getElementById('ic-btn-enviar');

  function mostrarAlerta(tipo, html) {
    alerta.className = 'alert alert-' + tipo;
    alerta.innerHTML = html + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
    alerta.classList.remove('d-none');
  }
  function ocultarAlerta() {
    alerta.classList.add('d-none');
  }

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
  }

  function badgeClass(estado) {
    if (estado === 'ok') return 'success';
    if (estado === 'no_encontrado' || estado === 'omitido_sin_celular') return 'warning';
    if (estado === 'ambiguo' || estado === 'error') return 'danger';
    return 'secondary';
  }

  function actualizarResumen(r) {
    var h = '';
    h += '<div class="col-auto"><span class="badge text-bg-success">Actualizados: ' + (r.actualizados || 0) + '</span></div>';
    h += '<div class="col-auto"><span class="badge text-bg-secondary">Sin celular (omitidos): ' + (r.sin_celular || 0) + '</span></div>';
    h += '<div class="col-auto"><span class="badge text-bg-warning text-dark">No encontrados: ' + (r.no_encontrado || 0) + '</span></div>';
    h += '<div class="col-auto"><span class="badge text-bg-danger">Ambiguos: ' + (r.ambiguo || 0) + '</span></div>';
    h += '<div class="col-auto"><span class="badge text-bg-light text-dark">Sin apellido/nombre: ' + (r.sin_datos || 0) + '</span></div>';
    resumenBadges.innerHTML = h;
    resumenBadges.classList.remove('d-none');
  }

  function postFormData(fd) {
    return fetch('importar_celulares_excel.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    ocultarAlerta();
    tablaBody.innerHTML = '';
    tablaWrap.classList.add('d-none');
    resumenBadges.classList.add('d-none');

    var inputFile = document.getElementById('archivo');
    if (!inputFile.files || !inputFile.files.length) {
      mostrarAlerta('warning', 'Seleccioná un archivo.');
      return;
    }

    btnEnviar.disabled = true;
    progresoWrap.classList.remove('d-none');
    progresoBar.style.width = '0%';
    progresoBar.textContent = '0%';
    progresoBar.setAttribute('aria-valuenow', '0');
    progresoLabel.textContent = 'Leyendo planilla…';

    var fdStart = new FormData();
    fdStart.append('ic_action', 'start');
    fdStart.append('archivo', inputFile.files[0]);

    postFormData(fdStart).then(function (data) {
      if (!data.ok) {
        progresoWrap.classList.add('d-none');
        btnEnviar.disabled = false;
        mostrarAlerta('warning', esc(data.error || 'Error al iniciar.'));
        return;
      }
      var token = data.token;
      var total = data.total || 0;
      progresoLabel.textContent = total ? ('Procesando 0 / ' + total + ' filas') : 'Sin filas de datos';

      function batch(offset) {
        var fd = new FormData();
        fd.append('ic_action', 'batch');
        fd.append('token', token);
        fd.append('offset', String(offset));
        fd.append('limit', '30');
        return postFormData(fd).then(function (b) {
          if (!b.ok) {
            throw new Error(b.error || 'Error en el lote.');
          }
          var pct = typeof b.percent === 'number' ? b.percent : 0;
          progresoBar.style.width = pct + '%';
          progresoBar.textContent = pct + '%';
          progresoBar.setAttribute('aria-valuenow', String(pct));
          if (b.total) {
            var hecho = Math.min(b.offset + b.processed, b.total);
            progresoLabel.textContent = 'Procesando ' + hecho + ' / ' + b.total + ' filas';
          }
          if (b.resumen) actualizarResumen(b.resumen);
          if (b.rows && b.rows.length) {
            tablaWrap.classList.remove('d-none');
            var frag = document.createDocumentFragment();
            b.rows.forEach(function (fr) {
              var tr = document.createElement('tr');
              var bc = badgeClass(fr.estado);
              tr.innerHTML =
                '<td>' + fr.fila + '</td>' +
                '<td>' + esc(String(fr.apellido)) + '</td>' +
                '<td>' + esc(String(fr.nombre)) + '</td>' +
                '<td>' + esc(String(fr.club)) + '</td>' +
                '<td>' + esc(String(fr.funcion)) + '</td>' +
                '<td>' + esc(String(fr.celular)) + '</td>' +
                '<td><span class="badge text-bg-' + bc + '">' + esc(String(fr.estado)) + '</span></td>' +
                '<td>' + esc(String(fr.detalle)) + '</td>';
              frag.appendChild(tr);
            });
            tablaBody.appendChild(frag);
          }
          if (b.done) {
            progresoBar.classList.remove('progress-bar-animated');
            progresoLabel.textContent = 'Listo.';
            btnEnviar.disabled = false;
            var act = (b.resumen && b.resumen.actualizados) || 0;
            mostrarAlerta('success', 'Proceso terminado: ' + act + ' teléfono(s) actualizado(s).');
            return;
          }
          return batch(offset + b.processed);
        });
      }

      return batch(0);
    }).catch(function (err) {
      progresoWrap.classList.add('d-none');
      btnEnviar.disabled = false;
      mostrarAlerta('danger', esc(err.message || 'Error de red.'));
    });
  });
})();
</script>
<?php endif; ?>
</body>
</html>
