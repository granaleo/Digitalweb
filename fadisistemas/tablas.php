<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/fadi_format_tablas.php';
require_once 'includes/fadi_desempate.php';

// Requerir autenticación (cualquier nivel puede ver tablas)
requireAuth();

$db = Database::getInstance();

// Obtener torneo activo
$torneo_activo = null;
$query_torneo = "SELECT * FROM torneos WHERE activo = 1 LIMIT 1";
$result_torneo = $db->query($query_torneo);
if ($result_torneo && $result_torneo->num_rows > 0) {
    $torneo_activo = $result_torneo->fetch_assoc();
}

// Obtener filtros
$zona_id = $_GET['zona_id'] ?? null;

// Obtener zonas del torneo activo
$zonas = [];
if ($torneo_activo) {
    $result_zonas = $db->query("SELECT * FROM zonas_torneo WHERE torneo_id = {$torneo_activo['id']} AND nombre != 'F' ORDER BY nombre");
    while ($zona = $result_zonas->fetch_assoc()) {
        $zonas[] = $zona;
    }
}

// Obtener categorías - Ordenar por año ASC (más pequeño primero = niños más grandes primero)
$categorias = [];
$result_categorias = $db->query("SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC");
while ($cat = $result_categorias->fetch_assoc()) {
    $categorias[] = $cat;
}

// Obtener equipos de la zona (para mostrar tablas en cero cuando no hay resultados)
$equipos_zona = [];
if ($torneo_activo && $zona_id) {
    $r_eq = $db->query("SELECT e.id as equipo_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo, e.numero_equipo 
        FROM equipos_torneo e 
        INNER JOIN clubes c ON e.club_id = c.id 
        WHERE e.torneo_id = {$torneo_activo['id']} AND e.zona_id = $zona_id AND e.activo = 1 
        ORDER BY e.numero_equipo");
    if ($r_eq) {
        while ($eq = $r_eq->fetch_assoc()) {
            $equipos_zona[] = $eq;
        }
    }
}

// Construir fila en cero para un equipo
$filaCero = function($eq, $pos) {
    return [
        'equipo_id' => $eq['equipo_id'],
        'equipo_nombre' => $eq['equipo_nombre'],
        'equipo_escudo' => $eq['equipo_escudo'] ?? null,
        'partidos_jugados' => 0, 'partidos_ganados' => 0, 'partidos_empatados' => 0, 'partidos_perdidos' => 0,
        'goles_a_favor' => 0, 'goles_en_contra' => 0, 'diferencia_goles' => 0,
        'puntos' => 0, 'dto' => 0, 'puntos_net' => 0, 'posicion' => $pos
    ];
};

// Obtener tablas de posiciones para todas las categorías de la zona seleccionada
$tablas_por_categoria = [];
if ($torneo_activo && $zona_id) {
    foreach ($categorias as $categoria) {
        $categoria_id = $categoria['id'];
        $query = "SELECT p.*, 
                  e.club_id, c.nombre as equipo_nombre, c.escudo as equipo_escudo
                  FROM posiciones p
                  INNER JOIN equipos_torneo e ON p.equipo_id = e.id
                  INNER JOIN clubes c ON e.club_id = c.id
                  WHERE p.torneo_id = {$torneo_activo['id']} 
                  AND p.zona_id = $zona_id 
                  AND p.categoria_id = $categoria_id
                  ORDER BY p.puntos DESC, p.diferencia_goles DESC, p.goles_a_favor DESC";
        
        $result_posiciones = $db->query($query);
        $posiciones = [];
        while ($pos = $result_posiciones->fetch_assoc()) {
            $posiciones[] = $pos;
        }
        
        if (!empty($posiciones)) {
            $tablas_por_categoria[$categoria_id] = [
                'categoria' => $categoria,
                'posiciones' => $posiciones
            ];
        } elseif (!empty($equipos_zona)) {
            $posiciones_cero = [];
            foreach ($equipos_zona as $i => $eq) {
                $posiciones_cero[] = $filaCero($eq, $i + 1);
            }
            $tablas_por_categoria[$categoria_id] = [
                'categoria' => $categoria,
                'posiciones' => $posiciones_cero
            ];
        }
    }
}

// Obtener nombre de la zona seleccionada
$zona_seleccionada = null;
if ($zona_id) {
    foreach ($zonas as $zona) {
        if ($zona['id'] == $zona_id) {
            $zona_seleccionada = $zona;
            break;
        }
    }
}

// Tabla General: suma de las primeras 6 categorías más grandes (más antiguas)
$tabla_general = [];
// Tabla Promocional: suma de las últimas 2 categorías más jóvenes
$tabla_promocional = [];
// Nombres de categorías para mostrar en los títulos
$nombres_general = [];
$nombres_promocional = [];

if ($torneo_activo && $zona_id) {
    $torneo_id = $torneo_activo['id'];
    
    // IDs de categorías: primeras 6 más grandes (más antiguas) y últimas 2 más jóvenes
    $ids_general = [];
    $ids_promocional = [];
    $nombres_general = [];
    $nombres_promocional = [];
    $total_categorias = count($categorias);
    
    // Primeras 6 categorías (más grandes de edad = años más antiguos)
    for ($i = 0; $i < min(6, $total_categorias); $i++) {
        $ids_general[] = $categorias[$i]['id'];
        $nombres_general[] = $categorias[$i]['año_nacimiento'];
    }
    
    // Últimas 2 categorías (más jóvenes = años más recientes)
    for ($i = max(0, $total_categorias - 2); $i < $total_categorias; $i++) {
        $ids_promocional[] = $categorias[$i]['id'];
        $nombres_promocional[] = $categorias[$i]['año_nacimiento'];
    }
    
    if (!empty($ids_general)) {
        $ids_general_str = implode(',', array_map('intval', $ids_general));
        $sql_general = "SELECT p.equipo_id,
            SUM(p.partidos_jugados) AS partidos_jugados,
            SUM(p.partidos_ganados) AS partidos_ganados,
            SUM(p.partidos_empatados) AS partidos_empatados,
            SUM(p.partidos_perdidos) AS partidos_perdidos,
            SUM(p.goles_a_favor) AS goles_a_favor,
            SUM(p.goles_en_contra) AS goles_en_contra,
            SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles,
            SUM(p.puntos) AS puntos
            FROM posiciones p
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id
            AND p.categoria_id IN ($ids_general_str)
            GROUP BY p.equipo_id
            ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
        $res_general = $db->query($sql_general);
        if ($res_general) {
            while ($row = $res_general->fetch_assoc()) {
                $tabla_general[] = $row;
            }
        }
        if (empty($tabla_general) && !empty($equipos_zona)) {
            foreach ($equipos_zona as $i => $eq) {
                $tabla_general[] = $filaCero($eq, $i + 1);
            }
        }
        // Nombres y descuentos
        $dto_general = [];
        // Sumar descuentos tipo 'oficiales' y también los tipo 'categoria' de las categorías generales
        $ids_general_str_descuentos = !empty($ids_general) ? implode(',', array_map('intval', $ids_general)) : '0';
        $r = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto 
            FROM descuentos 
            WHERE torneo_id=$torneo_id AND zona_id=$zona_id 
            AND (
                tipo='oficiales' 
                OR (tipo='categoria' AND categoria_id IN ($ids_general_str_descuentos))
            )
            GROUP BY equipo_id");
        if ($r) while ($x = $r->fetch_assoc()) $dto_general[$x['equipo_id']] = (int)$x['dto'];
        foreach ($tabla_general as $i => $row) {
            $eq = $db->query("SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = " . (int)$row['equipo_id']);
            $eqr = $eq && $eq->num_rows ? $eq->fetch_assoc() : null;
            $tabla_general[$i]['equipo_nombre'] = $eqr ? $eqr['nombre'] : '-';
            $tabla_general[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
            $tabla_general[$i]['dto'] = isset($dto_general[$row['equipo_id']]) ? $dto_general[$row['equipo_id']] : 0;
            $tabla_general[$i]['puntos_net'] = $row['puntos'] - $tabla_general[$i]['dto'];
        }
        fadi_desempate_ordenar_filas($tabla_general, $db, $torneo_id, (int) $zona_id, [
            'contexto' => 'general',
            'ids_general' => $ids_general,
            'ids_promocional' => $ids_promocional,
        ]);
        foreach ($tabla_general as $i => $row) { $tabla_general[$i]['posicion'] = $i + 1; }
    }
    
    if (!empty($ids_promocional)) {
        $ids_promocional_str = implode(',', array_map('intval', $ids_promocional));
        $sql_promocional = "SELECT p.equipo_id,
            SUM(p.partidos_jugados) AS partidos_jugados,
            SUM(p.partidos_ganados) AS partidos_ganados,
            SUM(p.partidos_empatados) AS partidos_empatados,
            SUM(p.partidos_perdidos) AS partidos_perdidos,
            SUM(p.goles_a_favor) AS goles_a_favor,
            SUM(p.goles_en_contra) AS goles_en_contra,
            SUM(p.goles_a_favor) - SUM(p.goles_en_contra) AS diferencia_goles,
            SUM(p.puntos) AS puntos
            FROM posiciones p
            WHERE p.torneo_id = $torneo_id AND p.zona_id = $zona_id
            AND p.categoria_id IN ($ids_promocional_str)
            GROUP BY p.equipo_id
            ORDER BY puntos DESC, diferencia_goles DESC, goles_a_favor DESC";
        $res_promocional = $db->query($sql_promocional);
        if ($res_promocional) {
            while ($row = $res_promocional->fetch_assoc()) {
                $tabla_promocional[] = $row;
            }
        }
        if (empty($tabla_promocional) && !empty($equipos_zona)) {
            foreach ($equipos_zona as $i => $eq) {
                $tabla_promocional[] = $filaCero($eq, $i + 1);
            }
        }
        $dto_promocional = [];
        // Sumar descuentos tipo 'promocional' y también los tipo 'categoria' de las categorías promocionales
        $ids_promocional_str_descuentos = !empty($ids_promocional) ? implode(',', array_map('intval', $ids_promocional)) : '0';
        $r = $db->query("SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto 
            FROM descuentos 
            WHERE torneo_id=$torneo_id AND zona_id=$zona_id 
            AND (
                tipo='promocional' 
                OR (tipo='categoria' AND categoria_id IN ($ids_promocional_str_descuentos))
            )
            GROUP BY equipo_id");
        if ($r) while ($x = $r->fetch_assoc()) $dto_promocional[$x['equipo_id']] = (int)$x['dto'];
        foreach ($tabla_promocional as $i => $row) {
            $eq = $db->query("SELECT c.nombre, c.escudo FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE e.id = " . (int)$row['equipo_id']);
            $eqr = $eq && $eq->num_rows ? $eq->fetch_assoc() : null;
            $tabla_promocional[$i]['equipo_nombre'] = $eqr ? $eqr['nombre'] : '-';
            $tabla_promocional[$i]['equipo_escudo'] = $eqr && !empty($eqr['escudo']) ? $eqr['escudo'] : null;
            $tabla_promocional[$i]['dto'] = isset($dto_promocional[$row['equipo_id']]) ? $dto_promocional[$row['equipo_id']] : 0;
            $tabla_promocional[$i]['puntos_net'] = $row['puntos'] - $tabla_promocional[$i]['dto'];
        }
        fadi_desempate_ordenar_filas($tabla_promocional, $db, $torneo_id, (int) $zona_id, [
            'contexto' => 'promocional',
            'ids_general' => $ids_general,
            'ids_promocional' => $ids_promocional,
        ]);
        foreach ($tabla_promocional as $i => $row) { $tabla_promocional[$i]['posicion'] = $i + 1; }
    }
    
    // Descuentos por categoría (para las 8 tablas)
    $dto_por_categoria = [];
    $r = $db->query("SELECT equipo_id, categoria_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND tipo='categoria' GROUP BY equipo_id, categoria_id");
    if ($r) while ($x = $r->fetch_assoc()) $dto_por_categoria[$x['equipo_id']][$x['categoria_id']] = (int)$x['dto'];
    
    foreach ($tablas_por_categoria as $cat_id => $datos) {
        foreach ($datos['posiciones'] as $i => $pos) {
            $eq_id = $pos['equipo_id'];
            $dto = isset($dto_por_categoria[$eq_id][$cat_id]) ? $dto_por_categoria[$eq_id][$cat_id] : 0;
            $tablas_por_categoria[$cat_id]['posiciones'][$i]['dto'] = $dto;
            $tablas_por_categoria[$cat_id]['posiciones'][$i]['puntos_net'] = $pos['puntos'] - $dto;
        }
        $posiciones_ref = &$tablas_por_categoria[$cat_id]['posiciones'];
        fadi_desempate_ordenar_filas($posiciones_ref, $db, $torneo_id, (int) $zona_id, [
            'contexto' => 'categoria',
            'categoria_id' => (int) $cat_id,
            'ids_general' => $ids_general,
            'ids_promocional' => $ids_promocional,
        ]);
        foreach ($posiciones_ref as $i => $p) { $tablas_por_categoria[$cat_id]['posiciones'][$i]['posicion'] = $i + 1; }
        unset($posiciones_ref); // romper referencia para que la vista no sobrescriba la última categoría
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Tablas de Posiciones - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
    <style>
        .tabla-compacta {
            font-size: 0.75rem;
            margin-bottom: 1.5rem;
        }
        .tabla-compacta .card-header {
            padding: 0.5rem;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .tabla-compacta .table {
            margin-bottom: 0;
            font-size: 0.7rem;
        }
        .tabla-compacta th {
            background-color: #0d6efd;
            color: white;
            text-align: center;
            padding: 0.4rem 0.25rem;
            font-size: 0.65rem;
            font-weight: 600;
        }
        .tabla-compacta td {
            text-align: center;
            padding: 0.35rem 0.25rem;
            vertical-align: middle;
        }
        .tabla-compacta .equipo-nombre {
            text-align: left;
            font-size: 0.7rem;
            max-width: 100px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .posicion-1 { background-color: #ffd700 !important; }
        .posicion-2 { background-color: #c0c0c0 !important; }
        .posicion-3 { background-color: #cd7f32 !important; }
        td.columna-dto {
            color: #dc3545 !important;
            font-weight: 600;
        }
        .columna-pts {
            font-weight: bold;
        }
        .tabla-container {
            height: 100%;
        }
        .tabla-scroll {
            overflow: visible;
        }
        
        /* Responsive: celular - mismas reglas para todas las tablas (General, Promocional y categorías) */
        @media (max-width: 768px) {
            .tabla-compacta {
                font-size: 0.7rem;
            }
            .tabla-compacta th,
            .tabla-compacta td {
                padding: 0.3rem 0.2rem;
                font-size: 0.65rem;
            }
            .tabla-compacta .equipo-nombre {
                max-width: 160px;
                font-size: 0.65rem;
                white-space: normal;
                word-break: break-word;
            }
        }
    </style>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Tablas de Posiciones</h1>

        <?php if (!$torneo_activo): ?>
            <div class="alert alert-warning">
                No hay torneo activo. Por favor, activa un torneo primero.
            </div>
        <?php else: ?>
            <div class="card mb-4">
                <div class="card-header">
                    <h5>Seleccionar División</h5>
                </div>
                <div class="card-body">
                    <form method="GET">
                        <div class="row">
                            <div class="col-md-6">
                                <label for="zona_id" class="form-label">División</label>
                                <select class="form-select" id="zona_id" name="zona_id" required onchange="this.form.submit()">
                                    <option value="">Seleccionar división...</option>
                                    <?php foreach ($zonas as $zona): ?>
                                        <option value="<?php echo $zona['id']; ?>" <?php echo $zona_id == $zona['id'] ? 'selected' : ''; ?>>
                                            División <?php echo $zona['nombre']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($zona_id): ?>
                <div class="mb-3">
                    <h3>División <?php echo htmlspecialchars($zona_seleccionada['nombre']); ?></h3>
                </div>
                
                <!-- Tabla General (primeras 6 categorías) y Tabla Promocional (últimas 2 categorías) -->
                <div class="row mb-4">
                    <div class="col-lg-6 mb-3">
                        <div class="card tabla-compacta tabla-general-promo">
                            <div class="card-header bg-success text-white">
                                Tabla General <small class="opacity-75">(suma: <?php echo !empty($nombres_general) ? (count($nombres_general) > 1 ? reset($nombres_general) . ' a la ' . end($nombres_general) : reset($nombres_general)) : ''; ?>)</small>
                            </div>
                            <div class="card-body p-0">
                                <?php if (!empty($tabla_general)): ?>
                                    <table class="table table-striped table-sm mb-0">
                                        <thead>
                                            <tr>
                                                <th>Pos</th>
                                                <th>Equipo</th>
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
                                            <?php foreach ($tabla_general as $pos): ?>
                                                <tr class="<?php echo $pos['posicion'] <= 3 ? 'posicion-' . $pos['posicion'] : ''; ?>">
                                                    <td><?php echo $pos['posicion']; ?></td>
                                                    <td class="equipo-nombre" title="<?php echo htmlspecialchars($pos['equipo_nombre']); ?>"><?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla me-1" style="width:22px;height:22px;object-fit:contain;vertical-align:middle" loading="lazy" width="22" height="22"><?php endif; ?><?php echo htmlspecialchars($pos['equipo_nombre']); ?></td>
                                                    <td class="columna-pts"><?php echo $pos['puntos_net']; ?></td>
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
                                    <div class="p-3 text-center text-muted"><small>Sin datos aún</small></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6 mb-3">
                        <div class="card tabla-compacta tabla-general-promo">
                            <div class="card-header bg-info text-white">
                                Tabla Promocional <small class="opacity-75">(suma: <?php echo !empty($nombres_promocional) ? (count($nombres_promocional) > 1 ? reset($nombres_promocional) . ' a la ' . end($nombres_promocional) : reset($nombres_promocional)) : ''; ?>)</small>
                            </div>
                            <div class="card-body p-0">
                                <?php if (!empty($tabla_promocional)): ?>
                                    <table class="table table-striped table-sm mb-0">
                                        <thead>
                                            <tr>
                                                <th>Pos</th>
                                                <th>Equipo</th>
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
                                            <?php foreach ($tabla_promocional as $pos): ?>
                                                <tr class="<?php echo $pos['posicion'] <= 3 ? 'posicion-' . $pos['posicion'] : ''; ?>">
                                                    <td><?php echo $pos['posicion']; ?></td>
                                                    <td class="equipo-nombre" title="<?php echo htmlspecialchars($pos['equipo_nombre']); ?>"><?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla me-1" style="width:22px;height:22px;object-fit:contain;vertical-align:middle" loading="lazy" width="22" height="22"><?php endif; ?><?php echo htmlspecialchars($pos['equipo_nombre']); ?></td>
                                                    <td class="columna-pts"><?php echo $pos['puntos_net']; ?></td>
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
                                    <div class="p-3 text-center text-muted"><small>Sin datos aún</small></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <h5 class="mb-3">Tablas por categoría</h5>
                <div class="row">
                    <?php foreach ($categorias as $categoria): ?>
                        <?php 
                        $categoria_id = $categoria['id'];
                        $tiene_datos = isset($tablas_por_categoria[$categoria_id]);
                        $posiciones = $tiene_datos ? $tablas_por_categoria[$categoria_id]['posiciones'] : [];
                        ?>
                        <div class="col-lg-4 col-md-6 col-sm-12 mb-3">
                            <div class="card tabla-compacta tabla-container">
                                <div class="card-header bg-primary text-white">
                                    <?php echo htmlspecialchars($categoria['nombre']); ?>
                                </div>
                                <div class="card-body p-0">
                                    <?php if ($tiene_datos && !empty($posiciones)): ?>
                                        <div>
                                            <table class="table table-striped table-sm mb-0">
<thead>
                                                <tr>
                                                    <th>Pos</th>
                                                    <th>Equipo</th>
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
                                                <?php foreach ($posiciones as $pos): ?>
                                                    <tr class="<?php echo $pos['posicion'] <= 3 ? 'posicion-' . $pos['posicion'] : ''; ?>">
                                                        <td><?php echo $pos['posicion']; ?></td>
                                                        <td class="equipo-nombre" title="<?php echo htmlspecialchars($pos['equipo_nombre']); ?>">
                                                                <?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="me-1" style="width:22px;height:22px;object-fit:contain;vertical-align:middle" loading="lazy" width="22" height="22"><?php endif; ?><?php echo htmlspecialchars($pos['equipo_nombre']); ?>
                                                        </td>
                                                        <td class="columna-pts"><?php echo isset($pos['puntos_net']) ? $pos['puntos_net'] : $pos['puntos']; ?></td>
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
                                        </div>
                                    <?php else: ?>
                                        <div class="p-3 text-center text-muted">
                                            <small>Sin datos aún</small>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
