<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/fadi_format_tablas.php';
require_once 'includes/fadi_desempate.php';

$db = Database::getInstance();

$torneo_activo = null;
$result_torneo = $db->query("SELECT * FROM torneos WHERE activo = 1 LIMIT 1");
if ($result_torneo && $result_torneo->num_rows > 0) {
    $torneo_activo = $result_torneo->fetch_assoc();
}

$zonas = [];
if ($torneo_activo) {
    $r = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($z = $r->fetch_assoc()) $zonas[] = $z;
}

$zona_id = isset($_GET['zona_id']) ? (int)$_GET['zona_id'] : null;
if ($zona_id === null && !empty($zonas)) {
    $zona_id = (int)$zonas[0]['id'];
}

$categorias = [];
$result_cat = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
while ($c = $result_cat->fetch_assoc()) $categorias[] = $c;

// Equipos de la zona (para armar tablas en 0 cuando no hay posiciones)
$equipos_zona = [];
if ($torneo_activo && $zona_id) {
    $r_eq = $db->query("SELECT e.id as equipo_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.torneo_id = {$torneo_activo['id']} AND e.zona_id = $zona_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%' ORDER BY e.numero_equipo");
    if ($r_eq) while ($row = $r_eq->fetch_assoc()) $equipos_zona[] = $row;
}

$tablas_por_categoria = [];
if ($torneo_activo && $zona_id) {
    foreach ($categorias as $categoria) {
        $categoria_id = $categoria['id'];
        $query = "SELECT p.*, e.club_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo
                  FROM posiciones p
                  INNER JOIN equipos_torneo e ON p.equipo_id = e.id
                  INNER JOIN clubes c ON e.club_id = c.id
                  WHERE p.torneo_id = {$torneo_activo['id']} AND p.zona_id = $zona_id AND p.categoria_id = $categoria_id AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
                  ORDER BY p.puntos DESC, p.diferencia_goles DESC, p.goles_a_favor DESC";
        $result_posiciones = $db->query($query);
        $posiciones = [];
        while ($pos = $result_posiciones->fetch_assoc()) $posiciones[] = $pos;
        if (!empty($posiciones)) {
            $tablas_por_categoria[$categoria_id] = ['categoria' => $categoria, 'posiciones' => $posiciones];
        } elseif (!empty($equipos_zona)) {
            $posiciones = [];
            foreach ($equipos_zona as $i => $eq) {
                $posiciones[] = [
                    'equipo_id' => $eq['equipo_id'],
                    'equipo_nombre' => $eq['equipo_nombre'],
                    'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                    'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                    'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0,
                    'dto' => 0, 'puntos_net' => 0, 'posicion' => $i + 1
                ];
            }
            $tablas_por_categoria[$categoria_id] = ['categoria' => $categoria, 'posiciones' => $posiciones];
        }
    }
}

$zona_seleccionada = null;
if ($zona_id) {
    foreach ($zonas as $zona) {
        if ($zona['id'] == $zona_id) { $zona_seleccionada = $zona; break; }
    }
}

$tabla_general = [];
$tabla_promocional = [];
$nombres_general = [];
$nombres_promocional = [];

if ($torneo_activo && $zona_id) {
    $torneo_id = $torneo_activo['id'];
    $ids_general = [];
    $ids_promocional = [];
    $total_categorias = count($categorias);
    for ($i = 0; $i < min(6, $total_categorias); $i++) {
        $ids_general[] = $categorias[$i]['id'];
        $nombres_general[] = $categorias[$i]['año_nacimiento'];
    }
    for ($i = max(0, $total_categorias - 2); $i < $total_categorias; $i++) {
        $ids_promocional[] = $categorias[$i]['id'];
        $nombres_promocional[] = $categorias[$i]['año_nacimiento'];
    }

    if (!empty($ids_general)) {
        $ids_str = implode(',', array_map('intval', $ids_general));
        $sql = "SELECT p.equipo_id, SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados, SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos, SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra, SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos FROM posiciones p WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id IN ($ids_str) GROUP BY p.equipo_id ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
        $res = $db->query($sql);
        if ($res) while ($row = $res->fetch_assoc()) $tabla_general[] = $row;
        if (empty($tabla_general) && !empty($equipos_zona)) {
            foreach ($equipos_zona as $i => $eq) {
                $tabla_general[] = [
                    'equipo_id' => $eq['equipo_id'], 'equipo_nombre' => $eq['equipo_nombre'], 'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                    'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                    'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0
                ];
            }
        }
        $dto = [];
        // Sumar descuentos tipo 'oficiales' y también los tipo 'categoria' de las categorías generales
        $ids_general_str_descuentos = !empty($ids_general) ? implode(',', array_map('intval', $ids_general)) : '0';
        $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto 
            FROM descuentos 
            WHERE torneo_id=$torneo_id AND zona_id=$zona_id 
            AND (
                tipo='oficiales' 
                OR (tipo='categoria' AND categoria_id IN ($ids_general_str_descuentos))
            )
            GROUP BY equipo_id");
        if ($rd) while ($x = $rd->fetch_assoc()) $dto[$x['equipo_id']] = (int)$x['dto'];
        foreach ($tabla_general as $i => $row) {
            if (!isset($tabla_general[$i]['equipo_nombre'])) {
                $eq = $db->query("SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = " . (int)$row['equipo_id']);
                $eqr = $eq && $eq->num_rows ? $eq->fetch_assoc() : null;
                if ($eqr && strpos(strtoupper(trim($eqr['nombre'])), 'LIBRE') === 0) {
                    unset($tabla_general[$i]);
                    continue;
                }
                $tabla_general[$i]['equipo_nombre'] = $eqr ? $eqr['nombre'] : '-';
                $tabla_general[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
            }
            if (isset($tabla_general[$i])) {
                $tabla_general[$i]['dto'] = isset($dto[$row['equipo_id']]) ? $dto[$row['equipo_id']] : 0;
                $tabla_general[$i]['puntos_net'] = (isset($row['puntos']) ? $row['puntos'] : 0) - $tabla_general[$i]['dto'];
            }
        }
        $tabla_general = array_values($tabla_general);
        fadi_desempate_ordenar_filas($tabla_general, $db, $torneo_id, $zona_id, [
            'contexto' => 'general',
            'ids_general' => $ids_general,
            'ids_promocional' => $ids_promocional,
        ]);
        foreach ($tabla_general as $i => $row) { $tabla_general[$i]['posicion'] = $i + 1; }
    }

    if (!empty($ids_promocional)) {
        $ids_str = implode(',', array_map('intval', $ids_promocional));
        $sql = "SELECT p.equipo_id, SUM(p.partidos_jugados) AS partidos_jugados, SUM(p.partidos_ganados) AS partidos_ganados, SUM(p.partidos_empatados) AS partidos_empatados, SUM(p.partidos_perdidos) AS partidos_perdidos, SUM(p.goles_a_favor) AS goles_a_favor, SUM(p.goles_en_contra) AS goles_en_contra, SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles, SUM(p.puntos) AS puntos FROM posiciones p WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id AND p.categoria_id IN ($ids_str) GROUP BY p.equipo_id ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
        $res = $db->query($sql);
        if ($res) while ($row = $res->fetch_assoc()) $tabla_promocional[] = $row;
        if (empty($tabla_promocional) && !empty($equipos_zona)) {
            foreach ($equipos_zona as $i => $eq) {
                $tabla_promocional[] = [
                    'equipo_id' => $eq['equipo_id'], 'equipo_nombre' => $eq['equipo_nombre'], 'equipo_escudo' => $eq['equipo_escudo'] ?? null,
                    'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
                    'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0, 'puntos' => 0
                ];
            }
        }
        $dto = [];
        // Sumar descuentos tipo 'promocional' y también los tipo 'categoria' de las categorías promocionales
        $ids_promocional_str_descuentos = !empty($ids_promocional) ? implode(',', array_map('intval', $ids_promocional)) : '0';
        $rd = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto 
            FROM descuentos 
            WHERE torneo_id=$torneo_id AND zona_id=$zona_id 
            AND (
                tipo='promocional' 
                OR (tipo='categoria' AND categoria_id IN ($ids_promocional_str_descuentos))
            )
            GROUP BY equipo_id");
        if ($rd) while ($x = $rd->fetch_assoc()) $dto[$x['equipo_id']] = (int)$x['dto'];
        foreach ($tabla_promocional as $i => $row) {
            if (!isset($tabla_promocional[$i]['equipo_nombre'])) {
                $eq = $db->query("SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = " . (int)$row['equipo_id']);
                $eqr = $eq && $eq->num_rows ? $eq->fetch_assoc() : null;
                if ($eqr && strpos(strtoupper(trim($eqr['nombre'])), 'LIBRE') === 0) {
                    unset($tabla_promocional[$i]);
                    continue;
                }
                $tabla_promocional[$i]['equipo_nombre'] = $eqr ? $eqr['nombre'] : '-';
                $tabla_promocional[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
            }
            if (isset($tabla_promocional[$i])) {
                $tabla_promocional[$i]['dto'] = isset($dto[$row['equipo_id']]) ? $dto[$row['equipo_id']] : 0;
                $tabla_promocional[$i]['puntos_net'] = (isset($row['puntos']) ? $row['puntos'] : 0) - $tabla_promocional[$i]['dto'];
            }
        }
        $tabla_promocional = array_values($tabla_promocional);
        fadi_desempate_ordenar_filas($tabla_promocional, $db, $torneo_id, $zona_id, [
            'contexto' => 'promocional',
            'ids_general' => $ids_general,
            'ids_promocional' => $ids_promocional,
        ]);
        foreach ($tabla_promocional as $i => $row) { $tabla_promocional[$i]['posicion'] = $i + 1; }
    }

    $dto_por_categoria = [];
    $r = $db->query("SELECT equipo_id, categoria_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND tipo='categoria' GROUP BY equipo_id, categoria_id");
    if ($r) while ($x = $r->fetch_assoc()) $dto_por_categoria[$x['equipo_id']][$x['categoria_id']] = (int)$x['dto'];
    foreach ($tablas_por_categoria as $cat_id => $datos) {
        foreach ($datos['posiciones'] as $i => $pos) {
            $dto = isset($dto_por_categoria[$pos['equipo_id']][$cat_id]) ? $dto_por_categoria[$pos['equipo_id']][$cat_id] : 0;
            $tablas_por_categoria[$cat_id]['posiciones'][$i]['dto'] = $dto;
            $tablas_por_categoria[$cat_id]['posiciones'][$i]['puntos_net'] = $pos['puntos'] - $dto;
        }
        $arr = &$tablas_por_categoria[$cat_id]['posiciones'];
        fadi_desempate_ordenar_filas($arr, $db, $torneo_activo['id'], $zona_id, [
            'contexto' => 'categoria',
            'categoria_id' => (int) $cat_id,
            'ids_general' => $ids_general,
            'ids_promocional' => $ids_promocional,
        ]);
        foreach ($arr as $i => $p) { $tablas_por_categoria[$cat_id]['posiciones'][$i]['posicion'] = $i + 1; }
        unset($arr);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Tablas - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .tabla-compacta { font-size: 0.8rem; }
        .tabla-compacta .card-body { overflow-x: auto; }
        .tabla-compacta th { background: #1e3a5f; color: #fff; }
        .posicion-1 { background-color: #fff3cd !important; }
        .posicion-2 { background-color: #e9ecef !important; }
        .posicion-3 { background-color: #f8d7da !important; }
        .columna-dto { color: #dc3545 !important; font-weight: 600; }
        .card-header-categoria { font-size: 1.1rem !important; font-weight: 700 !important; }
        .tabla-categoria .table { font-size: 0.7rem; }
        .tabla-categoria .table th,
        .tabla-categoria .table td { padding: 0.2rem 0.25rem; vertical-align: middle; }
        .escudo-tabla { width: 22px; height: 22px; object-fit: contain; vertical-align: middle; margin-right: 4px; }
        /* Columna Equipo más ancha para que no se corten los nombres de clubes */
        .tabla-compacta .table th:nth-child(2),
        .tabla-compacta .table td:nth-child(2) { min-width: 200px; white-space: normal; word-break: break-word; }
        .tabla-categoria .table th:nth-child(2),
        .tabla-categoria .table td:nth-child(2) { min-width: 200px; white-space: normal; word-break: break-word; }
        .tabla-categoria .card-body { overflow-x: auto; }
        /* En celular, General y Promocional igual que categorías: nombres completos, wrap */
        @media (max-width: 768px) {
            .tabla-general-promo .table th:nth-child(2),
            .tabla-general-promo .table td:nth-child(2) {
                min-width: 200px;
                white-space: normal;
                word-break: break-word;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>

    <main class="container py-4">
        <h2 class="mb-4">Tablas de Posiciones<?php if ($zona_seleccionada): ?> - División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?><?php endif; ?></h2>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">No hay torneo activo.</div>
        <?php else: ?>
            <form method="get" class="mb-4">
                <label class="form-label">División</label>
                <select name="zona_id" class="form-select" style="max-width: 200px;" onchange="this.form.submit()">
                    <?php foreach ($zonas as $z): ?>
                        <option value="<?php echo $z['id']; ?>" <?php echo $zona_id == $z['id'] ? 'selected' : ''; ?>>
                            División <?php echo htmlspecialchars($z['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>

            <?php if ($zona_id): ?>
                <h3 class="h5 mb-3">División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?></h3>

                <div class="row mb-4">
                    <div class="col-lg-6 mb-3">
                        <div class="card tabla-compacta tabla-general-promo">
                            <div class="card-header card-header-categoria bg-success text-white">
                                Tabla General - División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?> <small class="opacity-75">(<?php echo !empty($nombres_general) ? (count($nombres_general) > 1 ? reset($nombres_general) . ' a la ' . end($nombres_general) : reset($nombres_general)) : ''; ?>)</small>
                            </div>
                            <div class="card-body p-0">
                                <?php if (!empty($tabla_general)): ?>
                                    <table class="table table-striped table-sm mb-0">
                                        <thead><tr><th>Pos</th><th>Equipo</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>GF</th><th>GC</th><th>DG</th><th>Dto</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($tabla_general as $pos): ?>
                                                <tr class="<?php echo $pos['posicion'] <= 3 ? 'posicion-' . $pos['posicion'] : ''; ?>">
                                                    <td><?php echo $pos['posicion']; ?></td>
                                                    <td>
                                                        <?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla" loading="lazy" width="22" height="22"><?php endif; ?>
                                                        <?php echo htmlspecialchars($pos['equipo_nombre']); ?>
                                                    </td>
                                                    <td><strong><?php echo $pos['puntos_net']; ?></strong></td>
                                                    <td><?php echo $pos['partidos_jugados']; ?></td>
                                                    <td><?php echo $pos['partidos_ganados']; ?></td>
                                                    <td><?php echo $pos['partidos_empatados']; ?></td>
                                                    <td><?php echo $pos['partidos_perdidos']; ?></td>
                                                    <td><?php echo $pos['goles_a_favor']; ?></td>
                                                    <td><?php echo $pos['goles_en_contra']; ?></td>
                                                    <td><?php echo $pos['diferencia_goles']; ?></td>
                                                    <td class="columna-dto"><?php echo htmlspecialchars(fadi_format_dto_tabla($pos['dto'] ?? 0)); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php else: ?>
                                    <div class="p-3 text-muted small">Sin datos aún</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6 mb-3">
                        <div class="card tabla-compacta tabla-general-promo">
                            <div class="card-header card-header-categoria bg-info text-white">
                                Tabla Promocional - División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?> <small class="opacity-75">(<?php echo !empty($nombres_promocional) ? (count($nombres_promocional) > 1 ? reset($nombres_promocional) . ' a la ' . end($nombres_promocional) : reset($nombres_promocional)) : ''; ?>)</small>
                            </div>
                            <div class="card-body p-0">
                                <?php if (!empty($tabla_promocional)): ?>
                                    <table class="table table-striped table-sm mb-0">
                                        <thead><tr><th>Pos</th><th>Equipo</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>GF</th><th>GC</th><th>DG</th><th>Dto</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($tabla_promocional as $pos): ?>
                                                <tr class="<?php echo $pos['posicion'] <= 3 ? 'posicion-' . $pos['posicion'] : ''; ?>">
                                                    <td><?php echo $pos['posicion']; ?></td>
                                                    <td>
                                                        <?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla" loading="lazy" width="22" height="22"><?php endif; ?>
                                                        <?php echo htmlspecialchars($pos['equipo_nombre']); ?>
                                                    </td>
                                                    <td><strong><?php echo $pos['puntos_net']; ?></strong></td>
                                                    <td><?php echo $pos['partidos_jugados']; ?></td>
                                                    <td><?php echo $pos['partidos_ganados']; ?></td>
                                                    <td><?php echo $pos['partidos_empatados']; ?></td>
                                                    <td><?php echo $pos['partidos_perdidos']; ?></td>
                                                    <td><?php echo $pos['goles_a_favor']; ?></td>
                                                    <td><?php echo $pos['goles_en_contra']; ?></td>
                                                    <td><?php echo $pos['diferencia_goles']; ?></td>
                                                    <td class="columna-dto"><?php echo htmlspecialchars(fadi_format_dto_tabla($pos['dto'] ?? 0)); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php else: ?>
                                    <div class="p-3 text-muted small">Sin datos aún</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <h5 class="mb-3">Por categoría - División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?></h5>
                <div class="row">
                    <?php foreach ($categorias as $categoria): ?>
                        <?php
                        $categoria_id = $categoria['id'];
                        $tiene_datos = isset($tablas_por_categoria[$categoria_id]);
                        $posiciones = $tiene_datos ? $tablas_por_categoria[$categoria_id]['posiciones'] : [];
                        ?>
                        <div class="col-lg-6 col-md-6 mb-3">
                            <div class="card tabla-compacta tabla-categoria">
                                <div class="card-header card-header-categoria bg-primary text-white py-2"><?php echo htmlspecialchars($categoria['nombre']); ?> - División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?></div>
                                <div class="card-body p-0">
                                    <?php if ($tiene_datos && !empty($posiciones)): ?>
                                        <table class="table table-striped table-sm mb-0">
                                            <thead><tr><th>Pos</th><th>Equipo</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>GF</th><th>GC</th><th>DG</th><th>Dto</th></tr></thead>
                                            <tbody>
                                                <?php foreach ($posiciones as $pos): ?>
                                                    <tr class="<?php echo $pos['posicion'] <= 3 ? 'posicion-' . $pos['posicion'] : ''; ?>">
                                                        <td><?php echo $pos['posicion']; ?></td>
                                                        <td>
                                                        <?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla" loading="lazy" width="22" height="22"><?php endif; ?>
                                                        <?php echo htmlspecialchars($pos['equipo_nombre']); ?>
                                                    </td>
                                                        <td><strong><?php echo isset($pos['puntos_net']) ? $pos['puntos_net'] : $pos['puntos']; ?></strong></td>
                                                        <td><?php echo $pos['partidos_jugados']; ?></td>
                                                        <td><?php echo $pos['partidos_ganados']; ?></td>
                                                        <td><?php echo $pos['partidos_empatados']; ?></td>
                                                        <td><?php echo $pos['partidos_perdidos']; ?></td>
                                                        <td><?php echo $pos['goles_a_favor']; ?></td>
                                                        <td><?php echo $pos['goles_en_contra']; ?></td>
                                                        <td><?php echo $pos['diferencia_goles']; ?></td>
                                                        <td class="columna-dto"><?php echo htmlspecialchars(fadi_format_dto_tabla($pos['dto'] ?? 0)); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    <?php else: ?>
                                        <div class="p-3 text-muted small">Sin datos aún</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer class="border-top mt-4 py-3"><div class="container text-center text-muted small"><?php echo SITE_NAME; ?></div></footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
