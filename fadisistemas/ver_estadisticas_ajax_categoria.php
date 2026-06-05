<?php
/**
 * AJAX: devuelve HTML de la tabla por categoría (todas las divisiones) para Tablas unificadas
 * GET: torneo_id, categoria_id
 * Respuesta: JSON { html, categoria_nombre, cat_anterior_id, cat_siguiente_id }
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/fadi_format_tablas.php';
require_once __DIR__ . '/includes/fadi_desempate.php';

$db = Database::getInstance();
$torneo_id = isset($_GET['torneo_id']) ? (int)$_GET['torneo_id'] : 0;
$categoria_id = isset($_GET['categoria_id']) ? (int)$_GET['categoria_id'] : 0;

if ($torneo_id <= 0 || $categoria_id <= 0) {
    echo json_encode(['html' => '<p class="text-muted p-3 mb-0">Parámetros inválidos.</p>', 'categoria_nombre' => '', 'cat_anterior_id' => null, 'cat_siguiente_id' => null]);
    exit;
}

$torneo = null;
$r_t = $db->query("SELECT * FROM torneos WHERE id = $torneo_id LIMIT 1");
if ($r_t && $r_t->num_rows) $torneo = $r_t->fetch_assoc();
$zonas = [];
if ($torneo) {
    $r_z = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = $torneo_id AND nombre != 'F' ORDER BY nombre");
    if ($r_z) while ($z = $r_z->fetch_assoc()) $zonas[] = $z;
}
$categorias = [];
$r_c = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
if ($r_c) while ($c = $r_c->fetch_assoc()) $categorias[] = $c;
$total_cat = count($categorias);
$ids_general = [];
$ids_promocional = [];
for ($i = 0; $i < min(6, $total_cat); $i++) {
    $ids_general[] = (int) $categorias[$i]['id'];
}
for ($i = max(0, $total_cat - 2); $i < $total_cat; $i++) {
    $ids_promocional[] = (int) $categorias[$i]['id'];
}

$tabla = [];
if ($torneo && !empty($zonas)) {
    $zonas_in = implode(',', array_map('intval', array_column($zonas, 'id')));
    $sql = "SELECT e.club_id, c.nombre as club_nombre,
        GROUP_CONCAT(DISTINCT z.nombre ORDER BY z.nombre SEPARATOR ', ') AS divisiones,
        SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados,
        SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos,
        SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra,
        SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos
        FROM posiciones p
        INNER JOIN equipos_torneo e ON p.equipo_id = e.id
        INNER JOIN clubes c ON e.club_id = c.id
        INNER JOIN zonas_torneo z ON p.zona_id = z.id
        WHERE p.torneo_id = $torneo_id AND p.zona_id IN ($zonas_in) AND p.categoria_id = $categoria_id
        AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
        GROUP BY e.club_id, c.nombre
        ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
    $res = $db->query($sql);
    if ($res) while ($row = $res->fetch_assoc()) $tabla[] = $row;
    $rd = $db->query("SELECT e.club_id, COALESCE(SUM(d.puntos_descuento),0) AS dto FROM descuentos d INNER JOIN equipos_torneo e ON d.equipo_id = e.id AND e.torneo_id = $torneo_id WHERE d.torneo_id = $torneo_id AND d.zona_id IN ($zonas_in) AND d.tipo = 'categoria' AND d.categoria_id = $categoria_id GROUP BY e.club_id");
    $dto = [];
    if ($rd) while ($x = $rd->fetch_assoc()) $dto[(int)$x['club_id']] = (int)$x['dto'];
    foreach ($tabla as $i => $row) {
        $tabla[$i]['dto'] = isset($dto[(int)$row['club_id']]) ? $dto[(int)$row['club_id']] : 0;
        $tabla[$i]['puntos_net'] = (int)$row['puntos'] - $tabla[$i]['dto'];
    }
    $zonas_ids_ajax = array_map('intval', array_column($zonas, 'id'));
    fadi_desempate_ordenar_filas($tabla, $db, $torneo_id, 0, [
        'zona_ids' => $zonas_ids_ajax,
        'agrupar_por' => 'club',
        'contexto' => 'categoria',
        'categoria_id' => $categoria_id,
        'ids_general' => $ids_general,
        'ids_promocional' => $ids_promocional,
    ]);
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
<div class="col-12">
    <div class="card stat-card shadow-sm">
        <div class="card-header d-flex flex-wrap align-items-center gap-2" style="background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff;">
            <span class="me-2">Tabla por categoría (todas las divisiones)</span>
            <div class="d-flex align-items-center gap-1">
                <?php if ($cat_anterior_id): ?>
                <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-cat-nav" title="Categoría anterior" data-categoria-id="<?php echo $cat_anterior_id; ?>">&laquo;</a>
                <?php else: ?>
                <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled">&laquo;</span>
                <?php endif; ?>
                <select id="select-categoria-unificada" class="form-select form-select-sm js-cat-select" style="width: auto; min-width: 5rem;">
                    <?php foreach ($categorias as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === $categoria_id ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['año_nacimiento'] ?? $c['nombre'] ?? ''); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($cat_siguiente_id): ?>
                <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-cat-nav" title="Categoría siguiente" data-categoria-id="<?php echo $cat_siguiente_id; ?>">&raquo;</a>
                <?php else: ?>
                <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled">&raquo;</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (empty($tabla)): ?>
            <p class="text-muted p-3 mb-0">No hay datos para esta categoría.</p>
            <?php else: ?>
            <div class="contenedor-tabla-estadistica">
                <table class="table tabla-estadistica table-hover mb-0" id="tabla-categoria-unificada">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Club</th>
                            <th>Pts</th>
                            <th>PJ</th>
                            <th>PG</th>
                            <th>PE</th>
                            <th>PP</th>
                            <th>GF</th>
                            <th>GC</th>
                            <th>DG</th>
                            <th>Dto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tabla as $i => $r): ?>
                        <tr class="<?php echo $i===0?'pos-1':($i===1?'pos-2':($i===2?'pos-3':'')); ?> <?php echo $i >= $top20 ? 'fila-top20-oculta' : ''; ?>">
                            <td><?php echo $i+1; ?></td>
                            <td><strong><?php echo htmlspecialchars(trim(($r['divisiones'] ?? '') . ' - ' . $r['club_nombre'])); ?></strong></td>
                            <td><strong><?php echo (int)($r['puntos_net'] ?? $r['puntos']); ?></strong></td>
                            <td><?php echo (int)$r['partidos_jugados']; ?></td>
                            <td><?php echo (int)$r['partidos_ganados']; ?></td>
                            <td><?php echo (int)$r['partidos_empatados']; ?></td>
                            <td><?php echo (int)$r['partidos_perdidos']; ?></td>
                            <td><?php echo (int)$r['goles_a_favor']; ?></td>
                            <td><?php echo (int)$r['goles_en_contra']; ?></td>
                            <td><?php echo (int)($r['diferencia_goles'] ?? 0); ?></td>
                            <td><?php echo htmlspecialchars(fadi_format_dto_tabla($r['dto'] ?? 0)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($tabla) > $top20): ?>
            <div class="text-center py-2 border-top bg-light">
                <button type="button" class="btn btn-sm btn-outline-primary js-ver-todas-cat" data-table-id="tabla-categoria-unificada">Ver todas</button>
                <button type="button" class="btn btn-sm btn-outline-secondary js-volver-top20-cat" data-table-id="tabla-categoria-unificada" style="display:none">Ver solo Top 20</button>
            </div>
            <?php endif; ?>
            <?php endif; ?>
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
