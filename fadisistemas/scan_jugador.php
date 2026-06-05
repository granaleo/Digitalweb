<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/TorneosHelper.php';

requireAuth();

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

// Torneo a usar para el escaneo
$torneo_activo = null;
$torneo_id = 0;
$es_delegado = esDelegado();

// Permitir override por GET para admin/usuarios (selector de torneo)
$torneo_id_sel = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;

if ($es_delegado && function_exists('getDelegadoTorneoId')) {
    $delegado_torneo_id = (int)getDelegadoTorneoId();
    if ($delegado_torneo_id > 0) {
        $r = $db->query("SELECT * FROM torneos WHERE id = $delegado_torneo_id LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $torneo_activo = $r->fetch_assoc();
            $torneo_id = (int)$torneo_activo['id'];
        }
    }
}

// Si no es delegado o no se encontró su torneo, usar torneo seleccionado o principal
if (!$torneo_activo) {
    if ($torneo_id_sel > 0) {
        $r = $db->query("SELECT * FROM torneos WHERE id = $torneo_id_sel LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $torneo_activo = $r->fetch_assoc();
            $torneo_id = (int)$torneo_activo['id'];
        }
    }
    if (!$torneo_activo) {
        $torneo_principal = getTorneoPrincipal();
        if ($torneo_principal) {
            $torneo_activo = $torneo_principal;
            $torneo_id = (int)$torneo_activo['id'];
        }
    }
}

$dni_scan = trim($_GET['dni'] ?? '');
$dni_normalizado = $dni_scan !== '' ? preg_replace('/[^0-9]/', '', $dni_scan) : '';
$persona = null;
$fichajes = [];

if ($dni_normalizado !== '' && $torneo_id) {
    $sql_persona_activa = "
        SELECT *
        FROM personas
        WHERE activo = 1
          AND REPLACE(REPLACE(REPLACE(TRIM(COALESCE(dni, '')), '.', ''), ' ', ''), '-', '') = ?
        LIMIT 1
    ";
    $stmt = $db->prepare($sql_persona_activa);
    $stmt->bind_param("s", $dni_normalizado);
    $stmt->execute();
    $res = $stmt->get_result();

    if (!$res || $res->num_rows === 0) {
        $sql_persona_cualquiera = "
            SELECT *
            FROM personas
            WHERE REPLACE(REPLACE(REPLACE(TRIM(COALESCE(dni, '')), '.', ''), ' ', ''), '-', '') = ?
            LIMIT 1
        ";
        $stmt = $db->prepare($sql_persona_cualquiera);
        $stmt->bind_param("s", $dni_normalizado);
        $stmt->execute();
        $res = $stmt->get_result();
    }

    if ($res && $res->num_rows > 0) {
        $persona = $res->fetch_assoc();
        $persona_id = (int)$persona['id'];
        $fichaje_inactivo = null;
        $sql_f = "
            SELECT f.*, 
                   c.nombre AS club_nombre,
                   cat.año_nacimiento,
                   cat.nombre AS categoria_nombre
            FROM fichajes_torneo f
            LEFT JOIN clubes c ON f.club_id = c.id
            LEFT JOIN categorias cat ON f.categoria_id = cat.id
            WHERE f.torneo_id = ? AND f.persona_id = ? AND f.activo = 1
            ORDER BY f.funcion, cat.año_nacimiento DESC
        ";
        $stmt_f = $db->prepare($sql_f);
        $stmt_f->bind_param("ii", $torneo_id, $persona_id);
        $stmt_f->execute();
        $rf = $stmt_f->get_result();
        if ($rf) while ($row = $rf->fetch_assoc()) $fichajes[] = $row;
        if (empty($fichajes)) {
            $mensaje = 'La persona existe pero no tiene fichajes activos en el torneo actual.';
            $tipo_mensaje = 'warning';
            $sql_inactivo = "SELECT f.*, c.nombre AS club_nombre, cat.año_nacimiento, cat.nombre AS categoria_nombre
                FROM fichajes_torneo f
                LEFT JOIN clubes c ON f.club_id = c.id
                LEFT JOIN categorias cat ON f.categoria_id = cat.id
                WHERE f.torneo_id = ? AND f.persona_id = ? AND f.activo = 0
                ORDER BY f.id DESC LIMIT 1";
            $stmt_in = $db->prepare($sql_inactivo);
            $stmt_in->bind_param("ii", $torneo_id, $persona_id);
            $stmt_in->execute();
            $ri = $stmt_in->get_result();
            if ($ri && $ri->num_rows > 0) $fichaje_inactivo = $ri->fetch_assoc();
        }
    } else {
        $mensaje = 'No se encontró ninguna persona con ese DNI.';
        $tipo_mensaje = 'danger';
    }
} elseif ($dni_scan !== '') {
    $mensaje = 'El QR escaneado no contiene un DNI válido.';
    $tipo_mensaje = 'danger';
}

// Respuesta AJAX
if (!empty($_GET['ajax']) && $dni_scan !== '') {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'dni_scan' => $dni_scan,
        'mensaje' => $mensaje,
        'tipo_mensaje' => $tipo_mensaje,
        'persona' => $persona,
        'fichajes' => $fichajes,
        'fichaje_inactivo' => isset($fichaje_inactivo) ? $fichaje_inactivo : null,
        'torneo_nombre' => $torneo_activo ? ($torneo_activo['nombre'] ?? '') : '',
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Escanear carnet - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <style>
        body { background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); min-height: 100vh; }
        .verificacion-card { max-width: 100%; margin: 0 auto; padding: 0 0.5rem; }
        .foto-container { width: 100%; display: flex; justify-content: center; margin-bottom: 1rem; }
        .foto-persona { width: 55vw; height: 55vw; max-width: 220px; max-height: 220px; object-fit: cover; border: 4px solid #1e3a5f; border-radius: 12px; box-shadow: 0 8px 25px rgba(0,0,0,0.3); }
        .foto-placeholder { width: 55vw; height: 55vw; max-width: 220px; max-height: 220px; background: #e9ecef; border: 4px solid #1e3a5f; border-radius: 12px; display: flex; align-items: center; justify-content: center; color: #6c757d; font-size: 1.2rem; box-shadow: 0 8px 25px rgba(0,0,0,0.3); }
        .datos-persona { background: #fff; border-radius: 12px; padding: 1rem; margin-bottom: 1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .nombre-persona { font-size: 1.4rem; font-weight: 700; color: #1e3a5f; margin-bottom: 0.5rem; text-align: center; }
        .info-linea { display: flex; justify-content: center; gap: 2rem; color: #555; font-size: 1rem; }
        .fichaje-card { background: #fff; border-radius: 12px; padding: 1rem; margin-bottom: 1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); text-align: center; }
        .fichaje-card.habilitado { background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%); border: 3px solid #28a745; }
        .fichaje-card.no-habilitado { background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%); border: 3px solid #dc3545; }
        .fichaje-torneo { font-size: 1.2rem; font-weight: 700; color: #1e3a5f; margin-bottom: 0.5rem; text-transform: uppercase; }
        .fichaje-club { font-size: 1.4rem; font-weight: 700; color: #1e3a5f; margin-bottom: 0.3rem; }
        .fichaje-funcion { font-size: 1.1rem; font-weight: 600; color: #333; margin-bottom: 0.3rem; }
        .fichaje-categoria { font-size: 1rem; color: #555; margin-bottom: 0.5rem; }
        .habilitado-texto { display: inline-block; background: #28a745; color: #fff; padding: 0.5rem 1.5rem; border-radius: 8px; font-weight: 700; font-size: 1.2rem; margin-top: 0.5rem; border: 2px solid #1e7e34; }
        .no-habilitado-texto { display: inline-block; background: #dc3545; color: #fff; padding: 0.5rem 1.5rem; border-radius: 8px; font-weight: 700; font-size: 1rem; margin-top: 0.5rem; border: 2px solid #bd2130; }
        /* Visor moderado: si el preview es enorme, el qrbox suele crecer y obliga a acercar demasiado (desenfoque). */
        #qr-reader { background: #fff; border-radius: 12px; overflow: hidden; min-height: min(48vw, 260px); width: 100%; max-width: 300px; margin: 0 auto; }
        #qr-reader video { border-radius: 12px; }
        .btn-escanear { background: linear-gradient(135deg, #28a745 0%, #20c997 100%); border: none; color: #fff; padding: 2rem 3rem; border-radius: 20px; font-size: 1.5rem; font-weight: 700; display: flex; flex-direction: column; align-items: center; gap: 1rem; margin: 2rem auto; box-shadow: 0 8px 30px rgba(40,167,69,0.5); cursor: pointer; transition: transform 0.2s, box-shadow 0.2s; }
        .btn-escanear:hover, .btn-escanear:active { transform: scale(1.05); box-shadow: 0 12px 40px rgba(40,167,69,0.6); }
        .btn-escanear svg { filter: drop-shadow(0 2px 4px rgba(0,0,0,0.2)); }
        .botones-accion { display: flex; justify-content: center; gap: 0.5rem; margin-top: 1rem; }
        .botones-accion .btn { flex: 1; max-width: 180px; }
    </style>
</head>
<body>
    <div class="container py-4">
        <div class="text-center mb-4" id="header-logo">
            <img src="assets/images/logo-fadi.png" alt="F.A.D.I." style="height: 70px;" class="mb-2">
            <h4 class="text-white mb-1">Escanear Carnet</h4>
            <?php if ($torneo_activo): ?>
            <p class="text-white-50 mb-1 small"><?php echo htmlspecialchars($torneo_activo['nombre']); ?></p>
            <?php endif; ?>
            <?php
            // Selector de torneo para admin/usuarios (no para delegados)
            $torneos_activos = [];
            if (!$es_delegado) {
                $rt = $db->query("SELECT id, nombre, año FROM torneos WHERE activo = 1 ORDER BY año DESC, id DESC");
                if ($rt) while ($row = $rt->fetch_assoc()) $torneos_activos[] = $row;
            }
            ?>
            <?php if (!$es_delegado && !empty($torneos_activos)): ?>
            <form method="get" action="scan_jugador.php" class="d-inline-flex align-items-center gap-1 mt-1">
                <label for="sel_torneo_scan" class="small mb-0 text-white-50">Torneo:</label>
                <select id="sel_torneo_scan" name="torneo_id" class="form-select form-select-sm bg-dark text-white border-secondary py-0" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ($torneos_activos as $t): ?>
                        <option value="<?php echo (int)$t['id']; ?>" <?php echo ($torneo_activo && (int)$torneo_activo['id'] === (int)$t['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($t['nombre'] . ' (' . $t['año'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
        </div>

        <!-- Resultado del escaneo -->
        <div id="resultado-scan" style="display: none;">
            <div class="verificacion-card">
                <div id="resultado-contenido"></div>
                <div class="botones-accion">
                    <button type="button" class="btn btn-primary" id="btn-continuar-escaneando">Escanear</button>
                    <a href="index.php" class="btn btn-secondary">Inicio</a>
                </div>
            </div>
        </div>

        <!-- Área de escaneo -->
        <div id="area-escaneo">
            <div class="verificacion-card">
                <div id="btn-escanear-container" class="text-center">
                    <button type="button" class="btn-escanear" id="btn-iniciar-escaneo">
                        <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M0 .5A.5.5 0 0 1 .5 0h3a.5.5 0 0 1 0 1H1v2.5a.5.5 0 0 1-1 0v-3Zm12 0a.5.5 0 0 1 .5-.5h3a.5.5 0 0 1 .5.5v3a.5.5 0 0 1-1 0V1h-2.5a.5.5 0 0 1-.5-.5ZM.5 12a.5.5 0 0 1 .5.5V15h2.5a.5.5 0 0 1 0 1h-3a.5.5 0 0 1-.5-.5v-3a.5.5 0 0 1 .5-.5Zm15 0a.5.5 0 0 1 .5.5v3a.5.5 0 0 1-.5.5h-3a.5.5 0 0 1 0-1H15v-2.5a.5.5 0 0 1 .5-.5Z"/>
                            <path d="M4 4h1v1H4V4Z"/>
                            <path d="M7 2H2v5h5V2ZM3 3h3v3H3V3Zm2 8H4v1h1v-1Z"/>
                            <path d="M7 9H2v5h5V9Zm-4 1h3v3H3v-3Zm8-6h1v1h-1V4Z"/>
                            <path d="M9 2h5v5H9V2Zm1 1v3h3V3h-3ZM8 8v2h1v1H8v1h2v-2h1v2h1v-1h1v-1h-2V9h1V8H8Zm2 2H9V9h1v1Z"/>
                            <path d="M12 9h2V8h-2v1Zm-2 3h1v2h-1v-2Zm3 0v2h1v-1h1v-1h-2Zm0-1h2v-1h-1v-1h-1v2Z"/>
                        </svg>
                        <span>ESCANEAR</span>
                    </button>
                    <p class="text-white-50 mt-3 small">Presioná para activar la cámara</p>
                </div>
                <div id="qr-reader-area" style="display: none;">
                    <div class="card shadow">
                        <div class="card-body p-3">
                            <div id="qr-reader"></div>
                            <div id="qr-reader-status" class="small text-muted text-center mt-2">Escaneando...</div>
                        </div>
                    </div>
                </div>
                <div class="text-center mt-3">
                    <a href="index.php" class="btn btn-outline-light btn-sm">Ir al inicio</a>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var torneoIdScan = <?php echo (int) $torneo_id; ?>;
        var ultimaClaveEscan = "";
        var ultimaClaveTs = 0;
        var statusEl = document.getElementById('qr-reader-status');
        var resultadoEl = document.getElementById('resultado-scan');
        var resultadoContenido = document.getElementById('resultado-contenido');
        var areaEscaneo = document.getElementById('area-escaneo');
        var btnContinuar = document.getElementById('btn-continuar-escaneando');
        var btnEscanearContainer = document.getElementById('btn-escanear-container');
        var qrReaderArea = document.getElementById('qr-reader-area');
        var btnIniciarEscaneo = document.getElementById('btn-iniciar-escaneo');
        var headerLogo = document.getElementById('header-logo');
        var html5Qrcode = null;
        var escaneando = false;

        function esc(s) {
            if (s == null || s === undefined) return '';
            var d = document.createElement('div');
            d.textContent = s;
            return d.innerHTML;
        }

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

        function crearLectorQr() {
            if (typeof Html5QrcodeSupportedFormats !== 'undefined') {
                try {
                    return new Html5Qrcode('qr-reader', { formatsToSupport: [ Html5QrcodeSupportedFormats.QR_CODE ] });
                } catch (e) { /* seguir con default */ }
            }
            return new Html5Qrcode('qr-reader');
        }

        /**
         * Recuadro central (~62% del lado corto): balance entre píxeles en el QR (URLs más cortas en carnet)
         * y no obligar a llenar todo el visor (foco del celular).
         */
        function qrboxAdaptativo(viewfinderWidth, viewfinderHeight) {
            var w = viewfinderWidth || 300;
            var h = viewfinderHeight || 300;
            var edge = Math.min(w, h);
            var size = Math.floor(edge * 0.62);
            if (size < 160) size = 160;
            if (size > 280) size = 280;
            return { width: size, height: size };
        }

        function iniciarEscaneo() {
            if (escaneando) return;
            btnEscanearContainer.style.display = 'none';
            qrReaderArea.style.display = 'block';
            if (headerLogo) headerLogo.style.display = 'none';

            var elQr = document.getElementById('qr-reader');
            if (elQr) elQr.innerHTML = '';
            html5Qrcode = crearLectorQr();
            /* Sin resolución "ideal" fija: en muchos móviles getUserMedia falla y no abre la cámara. */
            var scanConfig = {
                fps: 10,
                qrbox: qrboxAdaptativo
            };
            var onFailCam = function() {
                if (statusEl) statusEl.textContent = 'Error al acceder a la cámara';
                btnEscanearContainer.style.display = 'block';
                qrReaderArea.style.display = 'none';
                escaneando = false;
                html5Qrcode = null;
            };
            html5Qrcode.start(
                { facingMode: 'environment' },
                scanConfig,
                onScanSuccess,
                function() {}
            ).catch(function() {
                return html5Qrcode.start({ facingMode: 'user' }, scanConfig, onScanSuccess, function() {});
            }).catch(function() {
                return html5Qrcode.start({ video: true }, scanConfig, onScanSuccess, function() {});
            }).then(function() {
                escaneando = true;
                if (statusEl) {
                    statusEl.textContent = 'Centrá el QR en el cuadro verde. Carnets nuevos de “Ver carnets” llevan QR más simple; reimprimí viejos si costaba leerlos.';
                }
            }).catch(onFailCam);
        }

        function detenerEscaneo() {
            if (!html5Qrcode || !escaneando) return;
            var inst = html5Qrcode;
            inst.stop().then(function() { escaneando = false; }).catch(function() { escaneando = false; });
        }

        function mostrarResultado() {
            detenerEscaneo();
            if (headerLogo) headerLogo.style.display = 'none';
            if (resultadoEl) resultadoEl.style.display = 'block';
            if (areaEscaneo) areaEscaneo.style.display = 'none';
        }

        function ocultarResultado() {
            if (resultadoEl) resultadoEl.style.display = 'none';
            if (resultadoContenido) resultadoContenido.innerHTML = '';
            if (areaEscaneo) areaEscaneo.style.display = 'block';
            if (headerLogo) headerLogo.style.display = 'none';
            btnEscanearContainer.style.display = 'none';
            qrReaderArea.style.display = 'block';
            if (statusEl) statusEl.textContent = 'Escaneando...';
            ultimaClaveEscan = '';
            ultimaClaveTs = 0;
            iniciarEscaneo();
        }

        function renderResultado(data) {
            if (!resultadoContenido) return;
            var html = '';
            
            if (data.mensaje && !data.persona) {
                html += '<div class="datos-persona text-center py-4">';
                html += '<div class="text-danger mb-3">';
                html += '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" fill="currentColor" viewBox="0 0 16 16"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14zm0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16z"/><path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708z"/></svg>';
                html += '</div>';
                html += '<h5 class="text-danger">No encontrado</h5>';
                html += '<p class="text-muted mb-0">' + esc(data.mensaje) + '</p>';
                html += '</div>';
                resultadoContenido.innerHTML = html;
                mostrarResultado();
                return;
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
                html += '</div>';
                html += '</div>';
                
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
                            var cat = (fi.año_nacimiento != null && fi.año_nacimiento !== '') ? ('Categoría ' + parseInt(fi.año_nacimiento, 10)) : (fi.categoria_nombre || '');
                            if (cat) html += '<div class="fichaje-categoria">' + esc(cat) + '</div>';
                        }
                    }
                    html += '<span class="no-habilitado-texto">NO HABILITADO</span>';
                    html += '</div>';
                }
            }
            
            resultadoContenido.innerHTML = html;
            mostrarResultado();
        }

        if (btnContinuar) {
            btnContinuar.addEventListener('click', function() {
                ocultarResultado();
            });
        }

        if (btnIniciarEscaneo) {
            btnIniciarEscaneo.addEventListener('click', function() {
                iniciarEscaneo();
            });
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

        function extraerTorneoDesdeEscaneo(raw) {
            var s = (raw || '').trim();
            if (!s) return 0;
            var m = s.match(/[?&]t=(\d+)/i) || s.match(/[?&]torneo_id=(\d+)/i);
            if (!m || !m[1]) return 0;
            var n = parseInt(m[1], 10);
            return isNaN(n) || n < 0 ? 0 : n;
        }

        function onScanSuccess(decodedText) {
            var dniParaEnviar = extraerDniDesdeEscaneo(decodedText);
            if (!dniParaEnviar) return;
            var ahora = Date.now();
            if (dniParaEnviar === ultimaClaveEscan && (ahora - ultimaClaveTs) < 2500) return;
            ultimaClaveEscan = dniParaEnviar;
            ultimaClaveTs = ahora;
            if (statusEl) statusEl.textContent = 'Verificando...';

            var tidAjax = extraerTorneoDesdeEscaneo(decodedText);
            if (tidAjax <= 0) tidAjax = torneoIdScan;

            var url = 'scan_jugador.php?dni=' + encodeURIComponent(dniParaEnviar) + '&ajax=1';
            if (tidAjax > 0) url += '&torneo_id=' + tidAjax;
            fetch(url)
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    renderResultado(data);
                })
                .catch(function() {
                    if (statusEl) statusEl.textContent = "Error al consultar. Probá de nuevo.";
                });
        }
    })();
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
