<?php
/**
 * AJAX: Tabla promedio de gol (por categoría, oficial o promocional)
 * GET: torneo_id, zona_id (número o "todas"), tipo (categoria|oficial|promocional), categoria_id (si tipo=categoria)
 * Respuesta: JSON { html, titulo }
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';

$db = Database::getInstance();
$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
$zona_id_param = isset($_GET['zona_id']) ? $_GET['zona_id'] : '';
$tipo = isset($_GET['tipo']) ? $_GET['tipo'] : 'categoria';
$categoria_id_param = isset($_GET['categoria_id']) ? $_GET['categoria_id'] : '';
$categoria_todas = ($categoria_id_param === 'todas');
$categoria_id = $categoria_todas ? 0 : (int)$categoria_id_param;
$tabla_id_sufijo = isset($_GET['tabla_id']) ? preg_replace('/[^a-z0-9_-]/', '', $_GET['tabla_id']) : 'ajax';
if ($tabla_id_sufijo === '') $tabla_id_sufijo = 'ajax';
$solo_cuerpo = ($tipo === 'categoria' && isset($_GET['solo_cuerpo']) && $_GET['solo_cuerpo'] === '1');

if ($torneo_id <= 0) {
    echo json_encode(['html' => '<p class="text-muted p-3 mb-0">Parámetros inválidos.</p>', 'titulo' => '']);
    exit;
}

$todas_juntas = ($zona_id_param === 'todas' || $zona_id_param === '');
$zonas = [];
$r_z = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = $torneo_id AND nombre != 'F' ORDER BY nombre");
if ($r_z) while ($z = $r_z->fetch_assoc()) $zonas[] = $z;
if (empty($zonas)) {
    echo json_encode(['html' => '<p class="text-muted p-3 mb-0">No hay divisiones.</p>', 'titulo' => '']);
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
$total_cat = count($categorias);
$ids_general = [];
$ids_promocional = [];
for ($i = 0; $i < min(6, $total_cat); $i++) $ids_general[] = (int)$categorias[$i]['id'];
for ($i = max(0, $total_cat - 2); $i < $total_cat; $i++) $ids_promocional[] = (int)$categorias[$i]['id'];
$ids_general_str = !empty($ids_general) ? implode(',', $ids_general) : '';
$ids_promocional_str = !empty($ids_promocional) ? implode(',', $ids_promocional) : '';

$tabla = [];
$titulo = 'Promedio de gol';

if ($tipo === 'categoria' && $categoria_todas) {
    $titulo .= ' · Por categoría · TODAS';
    if ($todas_juntas) {
        $titulo .= ' (todas las divisiones)';
        $sql = "SELECT e.club_id, c.nombre as club_nombre, p.categoria_id, cat.nombre as cat_nombre,
            GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') as divisiones,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN categorias cat ON p.categoria_id = cat.id
            INNER JOIN zonas_torneo z ON p.zona_id = z.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in) AND p.jugado = 1
            AND e.torneo_id = $torneo_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, p.categoria_id, cat.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    } else {
        $zona_nombre = '';
        foreach ($zonas as $z) { if ((int)$z['id'] === $zona_id) { $zona_nombre = $z['nombre']; break; } }
        $titulo .= ' (división ' . htmlspecialchars($zona_nombre) . ')';
        $sql = "SELECT e.club_id, c.nombre as club_nombre, p.categoria_id, cat.nombre as cat_nombre,
            '' as divisiones,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN categorias cat ON p.categoria_id = cat.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.jugado = 1
            AND e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, p.categoria_id, cat.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    }
    $res = $db->query($sql);
    if ($res) while ($r = $res->fetch_assoc()) {
        $r['promedio'] = $r['PJ'] > 0 ? round($r['GF'] / $r['PJ'], 2) : 0;
        $r['divisiones'] = $r['divisiones'] ?? '';
        $tabla[] = $r;
    }
} elseif ($tipo === 'categoria' && $categoria_id > 0) {
    $titulo .= ' · Por categoría';
    if ($todas_juntas) {
        $sql = "SELECT e.club_id, c.nombre as club_nombre, p.categoria_id, cat.nombre as cat_nombre,
            GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') as divisiones,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN categorias cat ON p.categoria_id = cat.id
            INNER JOIN zonas_torneo z ON p.zona_id = z.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in) AND p.jugado = 1 AND p.categoria_id = $categoria_id
            AND e.torneo_id = $torneo_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, p.categoria_id, cat.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    } else {
        $sql = "SELECT e.club_id, c.nombre as club_nombre, p.categoria_id, cat.nombre as cat_nombre,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN categorias cat ON p.categoria_id = cat.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.jugado = 1 AND p.categoria_id = $categoria_id
            AND e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre, p.categoria_id, cat.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    }
    $res = $db->query($sql);
    if ($res) while ($r = $res->fetch_assoc()) {
        $r['promedio'] = $r['PJ'] > 0 ? round($r['GF'] / $r['PJ'], 2) : 0;
        $r['divisiones'] = $todas_juntas ? ($r['divisiones'] ?? '') : '';
        $tabla[] = $r;
    }
    foreach ($categorias as $c) {
        if ((int)$c['id'] === $categoria_id) {
            $titulo .= ' · ' . ($c['año_nacimiento'] ?? $c['nombre'] ?? '');
            break;
        }
    }
} elseif ($tipo === 'oficial' && $ids_general_str) {
    $titulo .= ' · Oficiales';
    if ($todas_juntas) {
        $sql = "SELECT e.club_id, c.nombre as club_nombre,
            GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') as divisiones,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN zonas_torneo z ON p.zona_id = z.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in) AND p.jugado = 1 AND p.categoria_id IN ($ids_general_str)
            AND e.torneo_id = $torneo_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    } else {
        $sql = "SELECT e.club_id, c.nombre as club_nombre,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.jugado = 1 AND p.categoria_id IN ($ids_general_str)
            AND e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    }
    $res = $db->query($sql);
    if ($res) while ($r = $res->fetch_assoc()) {
        $r['promedio'] = $r['PJ'] > 0 ? round($r['GF'] / $r['PJ'], 2) : 0;
        $r['divisiones'] = $todas_juntas ? ($r['divisiones'] ?? '') : '';
        $r['cat_nombre'] = 'Oficiales';
        $tabla[] = $r;
    }
} elseif ($tipo === 'promocional' && $ids_promocional_str) {
    $titulo .= ' · Promocionales';
    if ($todas_juntas) {
        $sql = "SELECT e.club_id, c.nombre as club_nombre,
            GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') as divisiones,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            INNER JOIN zonas_torneo z ON p.zona_id = z.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in) AND p.jugado = 1 AND p.categoria_id IN ($ids_promocional_str)
            AND e.torneo_id = $torneo_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    } else {
        $sql = "SELECT e.club_id, c.nombre as club_nombre,
            SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) as GF,
            COUNT(*) as PJ
            FROM partidos p
            INNER JOIN equipos_torneo e ON (p.equipo_local_id = e.id OR p.equipo_visitante_id = e.id)
            INNER JOIN clubes c ON e.club_id = c.id
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.jugado = 1 AND p.categoria_id IN ($ids_promocional_str)
            AND e.torneo_id = $torneo_id AND e.zona_id = $zona_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
            GROUP BY e.club_id, c.nombre
            HAVING COUNT(*) > 0
            ORDER BY (SUM(CASE WHEN p.equipo_local_id = e.id THEN COALESCE(p.goles_local,0) ELSE COALESCE(p.goles_visitante,0) END) / COUNT(*)) DESC";
    }
    $res = $db->query($sql);
    if ($res) while ($r = $res->fetch_assoc()) {
        $r['promedio'] = $r['PJ'] > 0 ? round($r['GF'] / $r['PJ'], 2) : 0;
        $r['divisiones'] = $todas_juntas ? ($r['divisiones'] ?? '') : '';
        $r['cat_nombre'] = 'Promocionales';
        $tabla[] = $r;
    }
}

$top20 = 20;
ob_start();
?>
        <?php if (empty($tabla)): ?>
        <p class="text-muted p-3 mb-0">No hay datos para esta vista.</p>
        <?php else: ?>
        <div class="contenedor-tabla-estadistica">
            <table class="table table-sm table-hover mb-0 tabla-promedio-gol" id="tabla-promedio-gol-<?php echo htmlspecialchars($tabla_id_sufijo); ?>">
                <thead>
                    <tr>
                        <th class="col-num">#</th>
                        <th class="col-club-cat"><?php echo ($tipo === 'categoria') ? 'Club (categoría)' : 'Club'; ?></th>
                        <th class="col-num">GF</th>
                        <th class="col-num">PJ</th>
                        <th class="col-num">Prom.</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tabla as $i => $r): ?>
                    <tr class="<?php echo $i===0?'pos-1':''; ?> <?php echo $i >= $top20 ? 'fila-top20-oculta' : ''; ?>">
                        <td><?php echo $i+1; ?></td>
                        <td><strong><?php echo htmlspecialchars(trim((isset($r['divisiones']) && $r['divisiones'] !== '' ? $r['divisiones'] . ' - ' : '') . ($r['club_nombre'] ?? ''))); ?></strong><?php if (!empty($r['cat_nombre']) && $tipo === 'categoria'): ?><br><span class="text-muted small">(<?php echo htmlspecialchars($r['cat_nombre']); ?>)</span><?php endif; ?></td>
                        <td><?php echo (int)$r['GF']; ?></td>
                        <td><?php echo (int)$r['PJ']; ?></td>
                        <td><strong><?php echo number_format($r['promedio'], 2, ',', '.'); ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($tabla) > $top20): ?>
        <div class="text-center py-2 border-top bg-light">
            <button type="button" class="btn btn-sm btn-outline-primary js-ver-todas-prom" data-table-id="tabla-promedio-gol-<?php echo htmlspecialchars($tabla_id_sufijo); ?>">Ver todas</button>
            <button type="button" class="btn btn-sm btn-outline-secondary js-volver-top20-prom" data-table-id="tabla-promedio-gol-<?php echo htmlspecialchars($tabla_id_sufijo); ?>" style="display:none">Ver solo Top 20</button>
        </div>
        <?php endif; ?>
        <?php endif; ?>
<?php
$body_html = ob_get_clean();

if ($solo_cuerpo) {
    echo json_encode(['html' => $body_html, 'titulo' => $titulo]);
    exit;
}

$html = '<div class="card stat-card shadow-sm"><div class="card-header bg-primary text-white"><h5 class="mb-0">' . htmlspecialchars($titulo) . '</h5><small class="opacity-75">Top 20 · GF / Partidos jugados.</small></div><div class="card-body p-0">' . $body_html . '</div></div>';
echo json_encode(['html' => $html, 'titulo' => $titulo]);
