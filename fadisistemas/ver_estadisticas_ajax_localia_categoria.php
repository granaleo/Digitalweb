<?php
/**
 * AJAX: Tablas x categoría (como local y como visitante)
 * GET: torneo_id, zona_id (número o "todas"), categoria_id
 * Respuesta: JSON { html, categoria_nombre, cat_anterior_id, cat_siguiente_id }
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';

$db = Database::getInstance();
$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
$zona_id_param = isset($_GET['zona_id']) ? $_GET['zona_id'] : '';
$categoria_id = isset($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0;

if ($torneo_id <= 0 || $categoria_id <= 0) {
    echo json_encode(['html' => '<p class="text-muted p-3 mb-0">Parámetros inválidos.</p>', 'categoria_nombre' => '', 'cat_anterior_id' => null, 'cat_siguiente_id' => null]);
    exit;
}

$todas_juntas = ($zona_id_param === 'todas' || $zona_id_param === '');
$zonas = [];
$r_z = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = $torneo_id AND nombre != 'F' ORDER BY nombre");
if ($r_z) while ($z = $r_z->fetch_assoc()) $zonas[] = $z;
if (empty($zonas)) {
    echo json_encode(['html' => '<p class="text-muted p-3 mb-0">No hay divisiones.</p>', 'categoria_nombre' => '', 'cat_anterior_id' => null, 'cat_siguiente_id' => null]);
    exit;
}

$zonas_in = implode(',', array_map('intval', array_column($zonas, 'id')));
if (!$todas_juntas) {
    $zona_id = (int)$zona_id_param;
    if (!in_array($zona_id, array_map('intval', array_column($zonas, 'id')))) $zona_id = (int)$zonas[0]['id'];
} else {
    $zona_id = null;
}

$categorias = [];
$r_c = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
if ($r_c) while ($c = $r_c->fetch_assoc()) $categorias[] = $c;

$tabla_local = [];
$tabla_visitante = [];

if ($todas_juntas) {
    $equipo_a_club = [];
    $req_eq = $db->query("SELECT e.id, e.club_id, c.nombre FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = $torneo_id AND e.zona_id IN ($zonas_in) AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'");
    if ($req_eq) while ($eq = $req_eq->fetch_assoc()) $equipo_a_club[(int)$eq['id']] = ['club_id' => (int)$eq['club_id'], 'nombre' => $eq['nombre']];
    $club_divisiones = [];
    $rd_div = $db->query("SELECT e.club_id, GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') as divisiones FROM equipos_torneo e INNER JOIN zonas_torneo z ON e.zona_id = z.id WHERE e.torneo_id = $torneo_id AND e.zona_id IN ($zonas_in) GROUP BY e.club_id");
    if ($rd_div) while ($x = $rd_div->fetch_assoc()) $club_divisiones[(int)$x['club_id']] = $x['divisiones'] ?? '';
    $club_ids = array_unique(array_column($equipo_a_club, 'club_id'));
    $nombres_club = [];
    foreach ($equipo_a_club as $eq) { $nombres_club[$eq['club_id']] = $eq['nombre']; }
    $stats_local = [];
    $stats_visitante = [];
    foreach ($club_ids as $cid) {
        $div = isset($club_divisiones[$cid]) && $club_divisiones[$cid] !== '' ? trim($club_divisiones[$cid]) . ' - ' : '';
        $nombre = $nombres_club[$cid] ?? '?';
        $base = ['club_id' => $cid, 'nombre' => $div . $nombre, 'PJ' => 0, 'PG' => 0, 'PE' => 0, 'PP' => 0, 'GF' => 0, 'GC' => 0, 'puntos' => 0];
        $stats_local[$cid] = $base;
        $stats_visitante[$cid] = array_merge([], $base);
    }
    $partidos = $db->query("SELECT * FROM partidos WHERE torneo_id = $torneo_id AND zona_id IN ($zonas_in) AND jugado = 1 AND categoria_id = $categoria_id");
    if ($partidos) {
        while ($p = $partidos->fetch_assoc()) {
            $el = (int)$p['equipo_local_id'];
            $ev = (int)$p['equipo_visitante_id'];
            if (!isset($equipo_a_club[$el]) || !isset($equipo_a_club[$ev])) continue;
            $club_local = $equipo_a_club[$el]['club_id'];
            $club_vis = $equipo_a_club[$ev]['club_id'];
            $gl = (int)($p['goles_local'] ?? 0);
            $gv = (int)($p['goles_visitante'] ?? 0);
            $stats_local[$club_local]['PJ']++;
            $stats_local[$club_local]['GF'] += $gl;
            $stats_local[$club_local]['GC'] += $gv;
            $stats_visitante[$club_vis]['PJ']++;
            $stats_visitante[$club_vis]['GF'] += $gv;
            $stats_visitante[$club_vis]['GC'] += $gl;
            if ($gl > $gv) {
                $stats_local[$club_local]['PG']++; $stats_local[$club_local]['puntos'] += 2;
                $stats_visitante[$club_vis]['PP']++;
            } elseif ($gl < $gv) {
                $stats_local[$club_local]['PP']++;
                $stats_visitante[$club_vis]['PG']++; $stats_visitante[$club_vis]['puntos'] += 2;
            } else {
                $stats_local[$club_local]['PE']++; $stats_local[$club_local]['puntos']++;
                $stats_visitante[$club_vis]['PE']++; $stats_visitante[$club_vis]['puntos']++;
            }
        }
    }
    $build = function($stats) {
        $tabla = [];
        foreach ($stats as $s) {
            $s['DG'] = $s['GF'] - $s['GC'];
            $tabla[] = $s;
        }
        usort($tabla, function($a, $b) {
            if ($a['puntos'] !== $b['puntos']) return $b['puntos'] - $a['puntos'];
            return ($b['GF'] - $b['GC']) - ($a['GF'] - $a['GC']);
        });
        return $tabla;
    };
    $tabla_local = $build($stats_local);
    $tabla_visitante = $build($stats_visitante);
} else {
    $equipos_zona = [];
    $req_eq = $db->query("SELECT e.id, e.club_id, c.nombre FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'");
    if ($req_eq) while ($eq = $req_eq->fetch_assoc()) $equipos_zona[$eq['id']] = $eq;
    $stats_local = [];
    $stats_visitante = [];
    foreach ($equipos_zona as $eq_id => $eq) {
        $base = ['club_id' => $eq['club_id'], 'nombre' => $eq['nombre'], 'PJ' => 0, 'PG' => 0, 'PE' => 0, 'PP' => 0, 'GF' => 0, 'GC' => 0, 'puntos' => 0];
        $stats_local[$eq_id] = $base;
        $stats_visitante[$eq_id] = array_merge([], $base);
    }
    $partidos = $db->query("SELECT * FROM partidos WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND jugado = 1 AND categoria_id = $categoria_id");
    if ($partidos) {
        while ($p = $partidos->fetch_assoc()) {
            $el = (int)$p['equipo_local_id'];
            $ev = (int)$p['equipo_visitante_id'];
            if (!isset($stats_local[$el]) || !isset($stats_visitante[$ev])) continue;
            $gl = (int)($p['goles_local'] ?? 0);
            $gv = (int)($p['goles_visitante'] ?? 0);
            $stats_local[$el]['PJ']++; $stats_local[$el]['GF'] += $gl; $stats_local[$el]['GC'] += $gv;
            $stats_visitante[$ev]['PJ']++; $stats_visitante[$ev]['GF'] += $gv; $stats_visitante[$ev]['GC'] += $gl;
            if ($gl > $gv) {
                $stats_local[$el]['PG']++; $stats_local[$el]['puntos'] += 2;
                $stats_visitante[$ev]['PP']++;
            } elseif ($gl < $gv) {
                $stats_local[$el]['PP']++;
                $stats_visitante[$ev]['PG']++; $stats_visitante[$ev]['puntos'] += 2;
            } else {
                $stats_local[$el]['PE']++; $stats_local[$el]['puntos']++;
                $stats_visitante[$ev]['PE']++; $stats_visitante[$ev]['puntos']++;
            }
        }
    }
    $build = function($stats) {
        $tabla = [];
        foreach ($stats as $s) {
            $s['DG'] = $s['GF'] - $s['GC'];
            $tabla[] = $s;
        }
        usort($tabla, function($a, $b) {
            if ($a['puntos'] !== $b['puntos']) return $b['puntos'] - $a['puntos'];
            return ($b['GF'] - $b['GC']) - ($a['GF'] - $a['GC']);
        });
        return $tabla;
    };
    $tabla_local = $build($stats_local);
    $tabla_visitante = $build($stats_visitante);
}

$categoria_nombre = '';
$cat_anterior_id = null;
$cat_siguiente_id = null;
$cat_ids = array_column($categorias, 'id');
$idx = array_search($categoria_id, $cat_ids);
foreach ($categorias as $c) {
    if ((int)$c['id'] === $categoria_id) {
        $categoria_nombre = $c['año_nacimiento'] ?? $c['nombre'] ?? '';
        break;
    }
}
if ($idx !== false && $idx > 0) $cat_anterior_id = (int)$cat_ids[$idx - 1];
if ($idx !== false && $idx < count($cat_ids) - 1) $cat_siguiente_id = (int)$cat_ids[$idx + 1];

$top20 = 20;
ob_start();
?>
<div class="row g-4 mb-0">
    <div class="col-lg-6">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0">Como local</h5>
                <small class="opacity-75">Categoría <?php echo htmlspecialchars($categoria_nombre); ?> · Top 20</small>
            </div>
            <div class="card-body p-0">
                <?php if (empty($tabla_local)): ?>
                <p class="text-muted p-3 mb-0">No hay partidos jugados aún.</p>
                <?php else: ?>
                <div class="contenedor-tabla-estadistica">
                    <table class="table tabla-estadistica table-hover mb-0" id="tabla-localia-cat-local">
                        <thead>
                            <tr><th>#</th><th>Club</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>GF</th><th>GC</th><th>DG</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tabla_local as $i => $r): ?>
                            <tr class="<?php echo $i===0?'pos-1':($i===1?'pos-2':($i===2?'pos-3':'')); ?> <?php echo $i >= $top20 ? 'fila-top20-oculta' : ''; ?>">
                                <td><?php echo $i+1; ?></td>
                                <td><strong><?php echo htmlspecialchars($r['nombre']); ?></strong></td>
                                <td><strong><?php echo (int)$r['puntos']; ?></strong></td>
                                <td><?php echo (int)$r['PJ']; ?></td>
                                <td><?php echo (int)$r['PG']; ?></td>
                                <td><?php echo (int)$r['PE']; ?></td>
                                <td><?php echo (int)$r['PP']; ?></td>
                                <td><?php echo (int)$r['GF']; ?></td>
                                <td><?php echo (int)$r['GC']; ?></td>
                                <td><?php echo (int)$r['DG']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (count($tabla_local) > $top20): ?>
                <div class="text-center py-2 border-top bg-light">
                    <button type="button" class="btn btn-sm btn-outline-primary js-ver-todas-localia-cat" data-table-id="tabla-localia-cat-local">Ver todas</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary js-volver-top20-localia-cat" data-table-id="tabla-localia-cat-local" style="display:none">Ver solo Top 20</button>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card stat-card shadow-sm h-100">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Como visitante</h5>
                <small class="opacity-75">Categoría <?php echo htmlspecialchars($categoria_nombre); ?> · Top 20</small>
            </div>
            <div class="card-body p-0">
                <?php if (empty($tabla_visitante)): ?>
                <p class="text-muted p-3 mb-0">No hay partidos jugados aún.</p>
                <?php else: ?>
                <div class="contenedor-tabla-estadistica">
                    <table class="table tabla-estadistica table-hover mb-0" id="tabla-localia-cat-visitante">
                        <thead>
                            <tr><th>#</th><th>Club</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>GF</th><th>GC</th><th>DG</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tabla_visitante as $i => $r): ?>
                            <tr class="<?php echo $i===0?'pos-1':($i===1?'pos-2':($i===2?'pos-3':'')); ?> <?php echo $i >= $top20 ? 'fila-top20-oculta' : ''; ?>">
                                <td><?php echo $i+1; ?></td>
                                <td><strong><?php echo htmlspecialchars($r['nombre']); ?></strong></td>
                                <td><strong><?php echo (int)$r['puntos']; ?></strong></td>
                                <td><?php echo (int)$r['PJ']; ?></td>
                                <td><?php echo (int)$r['PG']; ?></td>
                                <td><?php echo (int)$r['PE']; ?></td>
                                <td><?php echo (int)$r['PP']; ?></td>
                                <td><?php echo (int)$r['GF']; ?></td>
                                <td><?php echo (int)$r['GC']; ?></td>
                                <td><?php echo (int)$r['DG']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (count($tabla_visitante) > $top20): ?>
                <div class="text-center py-2 border-top bg-light">
                    <button type="button" class="btn btn-sm btn-outline-primary js-ver-todas-localia-cat" data-table-id="tabla-localia-cat-visitante">Ver todas</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary js-volver-top20-localia-cat" data-table-id="tabla-localia-cat-visitante" style="display:none">Ver solo Top 20</button>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php
$html = ob_get_clean();
echo json_encode([
    'html' => $html,
    'categoria_nombre' => $categoria_nombre,
    'cat_anterior_id' => $cat_anterior_id,
    'cat_siguiente_id' => $cat_siguiente_id
]);
