<?php
/**
 * Endpoint AJAX para index: devuelve HTML de las tablas sin recargar la página
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/TorneosHelper.php';
require_once __DIR__ . '/includes/fadi_format_tablas.php';

$db = Database::getInstance();
require_once __DIR__ . '/includes/fadi_sitio_opciones.php';
$fadi_index_proteccion_copia = fadi_index_proteccion_copia_leer($db);
$torneo_activo = null;
$es_torneo_copa = false;

// Determinar torneo según parámetro recibido o torneo principal
$torneo_id_sel = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
if ($torneo_id_sel > 0) {
    $res_t = $db->query("SELECT * FROM torneos WHERE id = {$torneo_id_sel} LIMIT 1");
    if ($res_t && $res_t->num_rows > 0) {
        $torneo_activo = $res_t->fetch_assoc();
    }
}
if (!$torneo_activo) {
    $torneo_activo = getTorneoPredeterminadoIndex();
}

if ($torneo_activo && isset($torneo_activo['equipos_por_division'])) {
    $epd = (int)$torneo_activo['equipos_por_division'];
    $es_torneo_copa = !in_array($epd, [18, 20], true);
}

require_once __DIR__ . '/includes/fadi_publicidad_bloques.php';
$pub_bloques_por_slot = $torneo_activo
    ? fadi_publicidad_bloques_por_slot($db, (int) $torneo_activo['id'])
    : [];

$zonas = [];
if ($torneo_activo) {
    $r = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($z = $r->fetch_assoc()) $zonas[] = $z;
}
$categorias = [];
$result_cat = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
while ($c = $result_cat->fetch_assoc()) $categorias[] = $c;

require_once __DIR__ . '/includes/index_bloques_data.php';

// PTS en resultados: solo las 6 categorías más grandes (años 2013 a 2018). Triunfo: 2 pts, empate: 1, derrota: 0.
$ids_pts_categorias = [];
$anios_pts = [2013, 2014, 2015, 2016, 2017, 2018];
foreach ($categorias as $c) {
    if (in_array((int)$c['año_nacimiento'], $anios_pts)) {
        $ids_pts_categorias[] = $c['id'];
    }
}
// Orden de mostrar: PTS (6 cat) | 2017, 2015, 2013, 2018, 2016, 2014 | PTS (2 cat) | 2019, 2020
$anios_orden_resultados = [2017, 2015, 2013, 2018, 2016, 2014, 2019, 2020];
$categorias_orden_resultados = [];
foreach ($anios_orden_resultados as $anio) {
    foreach ($categorias as $c) {
        if ((int)$c['año_nacimiento'] === $anio) {
            $categorias_orden_resultados[] = ['id' => $c['id'], 'nombre' => (string)$c['año_nacimiento']];
            break;
        }
    }
}
$ids_pts_primera = [];
$ids_pts_segunda = [];
foreach ($categorias as $c) {
    $anio = (int)$c['año_nacimiento'];
    if (in_array($anio, [2013, 2014, 2015, 2016, 2017, 2018])) $ids_pts_primera[] = $c['id'];
    if (in_array($anio, [2019, 2020])) $ids_pts_segunda[] = $c['id'];
}

$es_copa_municipios_del_sur = !empty($torneo_activo) && stripos((string)($torneo_activo['nombre'] ?? ''), 'municipios del sur') !== false;
if ($es_copa_municipios_del_sur) {
    $ids_pts_segunda = [];
    $categorias_orden_resultados = array_values(array_filter($categorias_orden_resultados, function ($row) {
        return !in_array((int)$row['nombre'], [2019, 2020], true);
    }));
}

$zonas_ids = array_column($zonas, 'id');
$zona_actual_idx = array_search($division_ids[1], $zonas_ids);
$zona_anterior_id = ($zona_actual_idx !== false && $zona_actual_idx > 0) ? $zonas_ids[$zona_actual_idx - 1] : null;
$zona_siguiente_id = ($zona_actual_idx !== false && $zona_actual_idx < count($zonas_ids) - 1) ? $zonas_ids[$zona_actual_idx + 1] : null;

$cat_ids = array_column($categorias, 'id');
$cat_actual_idx = array_search($categoria_3_id, $cat_ids);
$cat_anterior_id = ($cat_actual_idx !== false && $cat_actual_idx > 0) ? $cat_ids[$cat_actual_idx - 1] : null;
$cat_siguiente_id = ($cat_actual_idx !== false && $cat_actual_idx < count($cat_ids) - 1) ? $cat_ids[$cat_actual_idx + 1] : null;

$num_mostrada = $fecha_resultados_info ? (int)$fecha_resultados_info['numero_fecha'] : 0;
$fecha_anterior = $num_mostrada > 1 ? $num_mostrada - 1 : null;
$fecha_siguiente = ($num_mostrada < $max_fecha_zona) ? $num_mostrada + 1 : null;

$fixture_num = (int)$fecha_fixture_mostrar;
$fixture_anterior = $fixture_num > 1 ? $fixture_num - 1 : null;
$fixture_siguiente = ($fixture_num < $max_fecha_zona) ? $fixture_num + 1 : null;
$fecha_data = !empty($proximas_fechas) ? $proximas_fechas[0] : null;
$es_hoy_fixture = ($fecha_data && !empty($fecha_data['fecha_partido']) && $fecha_data['fecha_partido'] === $hoy);
$fixture_es_la_proxima = isset($numero_fecha_proxima_a_jugar) && $numero_fecha_proxima_a_jugar !== null && $fixture_num === (int) $numero_fecha_proxima_a_jugar;
$es_hoy_resultados = ($fecha_resultados_info && !empty($fecha_resultados_info['fecha_partido']) && $fecha_resultados_info['fecha_partido'] === $hoy);

function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function params($div, $cat, $fres, $ffix) {
    return htmlspecialchars(json_encode(['division_1'=>$div,'categoria_3'=>$cat,'fecha_resultados'=>$fres,'fecha_fixture'=>$ffix]), ENT_QUOTES, 'UTF-8');
}

ob_start();
?>
<?php include __DIR__ . '/includes/partials/index_index_row_inner.php'; ?>
<?php
$html = ob_get_clean();
echo json_encode(['ok' => true, 'html' => $html]);
