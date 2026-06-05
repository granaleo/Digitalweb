<?php
if (!isset($fadi_index_proteccion_copia)) {
    $fadi_index_proteccion_copia = 'off';
}
$fadi_prot_clase_resultado_fecha = ($fadi_index_proteccion_copia === 'tabla_resultados') ? ' resultados-fecha-completos-protegidos' : '';
?>
                <!-- Bloque 1: Tabla General -->
                <?php if (!$es_torneo_copa): ?>
                <div class="col-12 px-0">
                <?php
                $fadi_ix_movil_cls = '';
                if (!empty($movil_index_reorden_dia_partido)) {
                    $fadi_ix_movil_cls = ' index-liga-movil-dia-partido';
                } elseif (!empty($movil_index_reorden_bloques)) {
                    $fadi_ix_movil_cls = ' index-liga-movil-fixture-cerca';
                }
                ?>
                <div class="index-liga-grid-wrapper<?php echo $fadi_ix_movil_cls; ?>">
                <div class="index-liga-col">
                <div class="index-liga-item index-liga-general" id="bloque-tabla-general">
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_tabla_general'); ?>
                    <div class="card shadow-sm tabla-card">
                        <div class="card-header py-2">
                            <?php
                            // Índices para navegación de divisiones
                            $zonas_ids = array_column($zonas, 'id');
                            $zona_actual_idx = array_search($division_ids[1], $zonas_ids);
                            $zona_anterior_id = ($zona_actual_idx !== false && $zona_actual_idx > 0) ? $zonas_ids[$zona_actual_idx - 1] : null;
                            $zona_siguiente_id = ($zona_actual_idx !== false && $zona_actual_idx < count($zonas_ids) - 1) ? $zonas_ids[$zona_actual_idx + 1] : null;
                            $zona_nombre_actual = '';
                            foreach ($zonas as $z) { if ((int)$z['id'] === (int)$division_ids[1]) { $zona_nombre_actual = $z['nombre']; break; } }
                            ?>
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-1">
                                    <?php if (!$es_torneo_copa): ?>
                                        <?php if ($zona_anterior_id): ?>
                                            <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="División anterior" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$zona_anterior_id,'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$num_mostrada,'fecha_fixture'=>$fixture_num])); ?>">&laquo;</a>
                                        <?php else: ?>
                                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&laquo;</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <span class="small fw-bold">
                                        Tabla General<?php echo !$es_torneo_copa && $zona_nombre_actual ? ' - Div. ' . htmlspecialchars($zona_nombre_actual) : ''; ?>
                                    </span>
                                    <?php if (!$es_torneo_copa): ?>
                                        <?php if ($zona_siguiente_id): ?>
                                            <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="División siguiente" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$zona_siguiente_id,'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$num_mostrada,'fecha_fixture'=>$fixture_num])); ?>">&raquo;</a>
                                        <?php else: ?>
                                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&raquo;</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($zonas) && !$es_torneo_copa): ?>
                                    <select name="division_1" id="select_division_1" class="form-select form-select-sm js-ajax-select" style="width: auto; min-width: 80px;">
                                        <?php foreach ($zonas as $z): ?>
                                            <option value="<?php echo $z['id']; ?>" <?php echo $division_ids[1] == $z['id'] ? 'selected' : ''; ?>>Div. <?php echo htmlspecialchars($z['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="hidden" name="division_3" id="hidden_division_3" value="<?php echo $division_ids[1]; ?>">
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <?php if (!empty($tablas_index[1])): ?>
                                <table class="table table-striped table-sm mb-0 tabla-mini">
                                    <thead><tr><th>#</th><th>Equipo</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>Dto</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($tablas_index[1] as $pos): ?>
                                            <tr class="<?php echo $pos['posicion'] <= 3 ? 'pos-' . $pos['posicion'] : ''; ?>">
                                                <td><?php echo $pos['posicion']; ?></td>
                                                <td class="equipo-cell" title="<?php echo htmlspecialchars($pos['equipo_nombre']); ?>"><?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla" loading="lazy" width="20" height="20"><?php endif; ?><?php echo htmlspecialchars($pos['equipo_nombre']); ?></td>
                                                <td><strong><?php echo $pos['puntos_net']; ?></strong></td>
                                                <td><?php echo $pos['partidos_jugados']; ?></td>
                                                <td><?php echo $pos['partidos_ganados']; ?></td>
                                                <td><?php echo $pos['partidos_empatados']; ?></td>
                                                <td><?php echo $pos['partidos_perdidos']; ?></td>
                                                <td><?php echo htmlspecialchars(fadi_format_dto_tabla($pos['dto'] ?? 0)); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="p-2 small text-muted">Sin datos</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_tabla_general'); ?>
                </div>

                <div class="index-liga-item index-liga-tabla-cat">
                    <!-- Tabla por categoría (debajo de Tabla General) -->
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_tabla_categoria'); ?>
                    <div class="card shadow-sm tabla-card" id="bloque-tabla-categoria">
                        <div class="card-header py-2">
                            <?php
                            $cat_ids = array_column($categorias, 'id');
                            $cat_actual_idx = array_search($categoria_3_id, $cat_ids);
                            $cat_anterior_id = ($cat_actual_idx !== false && $cat_actual_idx > 0) ? $cat_ids[$cat_actual_idx - 1] : null;
                            $cat_siguiente_id = ($cat_actual_idx !== false && $cat_actual_idx < count($cat_ids) - 1) ? $cat_ids[$cat_actual_idx + 1] : null;
                            $zona_nombre_tabla_cat = '';
                            foreach ($zonas as $z) {
                                if ((int)$z['id'] === (int)$division_ids[1]) {
                                    $zona_nombre_tabla_cat = (string)($z['nombre'] ?? '');
                                    break;
                                }
                            }
                            ?>
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-1">
                                    <?php if ($cat_anterior_id): ?>
                                        <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="Categoría anterior" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$division_ids[1],'categoria_3'=>$cat_anterior_id,'fecha_resultados'=>$num_mostrada,'fecha_fixture'=>$fixture_num])); ?>">&laquo;</a>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&laquo;</span>
                                    <?php endif; ?>
                                    <span class="fw-bold small"><?php echo $titulo_tabla_3 ? ('Tabla ' . htmlspecialchars($titulo_tabla_3) . (!$es_torneo_copa && $zona_nombre_tabla_cat !== '' ? ' - Div. ' . htmlspecialchars($zona_nombre_tabla_cat) : '')) : ''; ?></span>
                                    <?php if ($cat_siguiente_id): ?>
                                        <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="Categoría siguiente" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$division_ids[1],'categoria_3'=>$cat_siguiente_id,'fecha_resultados'=>$num_mostrada,'fecha_fixture'=>$fixture_num])); ?>">&raquo;</a>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&raquo;</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($categorias)): ?>
                                    <select name="categoria_3" class="form-select form-select-sm js-ajax-select" style="width: auto; min-width: 72px;">
                                        <?php foreach ($categorias as $c): ?>
                                            <option value="<?php echo $c['id']; ?>" <?php echo $categoria_3_id == $c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)$c['año_nacimiento']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <?php if (!empty($tablas_index[3])): ?>
                                <table class="table table-striped table-sm mb-0 tabla-mini">
                                    <thead><tr><th>#</th><th>Equipo</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>Dto</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($tablas_index[3] as $pos): ?>
                                            <tr class="<?php echo $pos['posicion'] <= 3 ? 'pos-' . $pos['posicion'] : ''; ?>">
                                                <td><?php echo $pos['posicion']; ?></td>
                                                <td class="equipo-cell" title="<?php echo htmlspecialchars($pos['equipo_nombre']); ?>"><?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla" loading="lazy" width="20" height="20"><?php endif; ?><?php echo htmlspecialchars($pos['equipo_nombre']); ?></td>
                                                <td><strong><?php echo $pos['puntos_net']; ?></strong></td>
                                                <td><?php echo $pos['partidos_jugados']; ?></td>
                                                <td><?php echo $pos['partidos_ganados']; ?></td>
                                                <td><?php echo $pos['partidos_empatados']; ?></td>
                                                <td><?php echo $pos['partidos_perdidos']; ?></td>
                                                <td><?php echo htmlspecialchars(fadi_format_dto_tabla($pos['dto'] ?? 0)); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="p-2 small text-muted">Sin datos</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_tabla_categoria'); ?>
                    <!-- Móvil: cuadro 3 después de Tabla Categorías -->
                    <div class="row g-3 mt-3 d-lg-none">
                        <div class="col-12 cuadro-vacio">
                            <div class="info-box">Otro cuadro de información</div>
                        </div>
                    </div>
                </div>
                </div>
                <div class="index-liga-col">

                <div class="index-liga-item index-liga-promo" id="bloque-tabla-promocional">
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_tabla_promocional'); ?>
                    <div class="card shadow-sm tabla-card">
                        <div class="card-header py-2">
                            <?php
                            $zona_actual_idx_p = array_search($division_ids[1], $zonas_ids);
                            $zona_anterior_id_p = ($zona_actual_idx_p !== false && $zona_actual_idx_p > 0) ? $zonas_ids[$zona_actual_idx_p - 1] : null;
                            $zona_siguiente_id_p = ($zona_actual_idx_p !== false && $zona_actual_idx_p < count($zonas_ids) - 1) ? $zonas_ids[$zona_actual_idx_p + 1] : null;
                            ?>
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-1">
                                    <?php if (!$es_torneo_copa): ?>
                                        <?php if ($zona_anterior_id_p): ?>
                                            <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="División anterior" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$zona_anterior_id_p,'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$num_mostrada,'fecha_fixture'=>$fixture_num])); ?>">&laquo;</a>
                                        <?php else: ?>
                                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&laquo;</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <span class="small fw-bold">
                                        Tabla Promocional<?php echo !$es_torneo_copa && ($zona_nombre_actual ?? '') ? ' - Div. ' . htmlspecialchars($zona_nombre_actual ?? '') : ''; ?>
                                    </span>
                                    <?php if (!$es_torneo_copa): ?>
                                        <?php if ($zona_siguiente_id_p): ?>
                                            <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="División siguiente" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$zona_siguiente_id_p,'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$num_mostrada,'fecha_fixture'=>$fixture_num])); ?>">&raquo;</a>
                                        <?php else: ?>
                                            <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&raquo;</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($zonas) && !$es_torneo_copa): ?>
                                    <select name="division_1" class="form-select form-select-sm js-ajax-select" style="width: auto; min-width: 80px;" data-sync-division>
                                        <?php foreach ($zonas as $z): ?>
                                            <option value="<?php echo $z['id']; ?>" <?php echo $division_ids[1] == $z['id'] ? 'selected' : ''; ?>>Div. <?php echo htmlspecialchars($z['nombre']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <?php if (!empty($tablas_index['promocional'])): ?>
                                <table class="table table-striped table-sm mb-0 tabla-mini">
                                    <thead><tr><th>#</th><th>Equipo</th><th>Pts</th><th>PJ</th><th>PG</th><th>PE</th><th>PP</th><th>Dto</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($tablas_index['promocional'] as $pos): ?>
                                            <tr class="<?php echo $pos['posicion'] <= 3 ? 'pos-' . $pos['posicion'] : ''; ?>">
                                                <td><?php echo $pos['posicion']; ?></td>
                                                <td class="equipo-cell" title="<?php echo htmlspecialchars($pos['equipo_nombre']); ?>"><?php if (!empty($pos['equipo_escudo'])): ?><img src="<?php echo htmlspecialchars($pos['equipo_escudo']); ?>" alt="" class="escudo-tabla" loading="lazy" width="20" height="20"><?php endif; ?><?php echo htmlspecialchars($pos['equipo_nombre']); ?></td>
                                                <td><strong><?php echo $pos['puntos_net']; ?></strong></td>
                                                <td><?php echo $pos['partidos_jugados']; ?></td>
                                                <td><?php echo $pos['partidos_ganados']; ?></td>
                                                <td><?php echo $pos['partidos_empatados']; ?></td>
                                                <td><?php echo $pos['partidos_perdidos']; ?></td>
                                                <td><?php echo htmlspecialchars(fadi_format_dto_tabla($pos['dto'] ?? 0)); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else: ?>
                                <div class="p-2 small text-muted">Sin datos</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_tabla_promocional'); ?>
                </div>

                <div class="index-liga-item index-liga-fixture">
                    <?php if (!empty($proximas_fechas) || $max_fecha_zona > 0): ?>
                        <?php
                        $fadi_ix_fixture_params = function ($d, $c, $fr, $ff) {
                            return htmlspecialchars(json_encode(['division_1' => $d, 'categoria_3' => $c, 'fecha_resultados' => $fr, 'fecha_fixture' => $ff]), ENT_QUOTES, 'UTF-8');
                        };
                        include __DIR__ . '/index_index_fixture_proxima_bloque.php';
                        unset($fadi_ix_fixture_params);
                        ?>
                    <?php endif; ?>
                </div>
                </div>
                <div class="index-liga-col">

                <div class="index-liga-item index-liga-resfecha" id="bloque-resultados">
                    <?php
                    $es_hoy_resultados = ($fecha_resultados_info && !empty($fecha_resultados_info['fecha_partido']) && $fecha_resultados_info['fecha_partido'] === $hoy);
                    ?>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_resultados_fecha'); ?>
                    <div class="card shadow-sm mb-3 tabla-card<?php echo !empty($es_hoy_resultados) ? ' fecha-en-vivo' : ''; ?>">
                        <div class="card-header py-2">
                            <?php 
                            $num_mostrada = $fecha_resultados_info ? (int)$fecha_resultados_info['numero_fecha'] : 0;
                            $zona_nombre_res = $fecha_resultados_info && isset($fecha_resultados_info['zona_nombre']) ? $fecha_resultados_info['zona_nombre'] : '';
                            $fecha_anterior = $num_mostrada > 1 ? $num_mostrada - 1 : null;
                            $fecha_siguiente = ($num_mostrada < $max_fecha_zona) ? $num_mostrada + 1 : null;
                            $url_base = '?division_1=' . (int)$division_ids[1] . '&categoria_3=' . (int)$categoria_3_id;
                            ?>
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($fecha_anterior): ?>
                                        <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="Fecha anterior" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$division_ids[1],'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$fecha_anterior,'fecha_fixture'=>$fixture_num])); ?>">&laquo;</a>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&laquo;</span>
                                    <?php endif; ?>
                                    <span class="small fw-bold">
                                        Fecha <?php echo $num_mostrada; ?>
                                        <?php if (!$es_torneo_copa): ?>
                                            - Div. <?php echo htmlspecialchars($zona_nombre_res); ?>
                                        <?php else: ?>
                                            - Copa
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($fecha_siguiente): ?>
                                        <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="Fecha siguiente" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$division_ids[1],'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$fecha_siguiente,'fecha_fixture'=>$fixture_num])); ?>">&raquo;</a>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&raquo;</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($es_hoy_resultados)): ?><span class="d-flex align-items-center"><span class="punto-en-vivo" title="Se juega hoy"></span><span class="texto-en-vivo">En vivo</span></span><?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body p-1 resultado-fecha<?php echo $fadi_prot_clase_resultado_fecha; ?>">
                            <?php if (!empty($ultima_fecha_partidos)): ?>
                                <?php 
                                $total_partidos = count($ultima_fecha_partidos);
                                $idx_partido = 0;
                                foreach ($ultima_fecha_partidos as $enfrentamiento): 
                                    $idx_partido++;
                                    $es_ultimo = ($idx_partido == $total_partidos);
                                    $es_vs_libre = (isset($enfrentamiento['local_nombre']) && strpos(strtoupper(trim($enfrentamiento['local_nombre'])), 'LIBRE') === 0)
                                        || (isset($enfrentamiento['visitante_nombre']) && strpos(strtoupper(trim($enfrentamiento['visitante_nombre'])), 'LIBRE') === 0);
                                ?>
                                    <div class="<?php echo $es_ultimo ? 'mb-0 pb-0' : 'mb-2 pb-2 border-bottom'; ?>">
                                        <?php
                                        if ($es_vs_libre) {
                                            // Si uno de los equipos es LIBRE, no mostrar resultados por categoría.
                                            // Mostrar solo "NombreClub LIBRE" y pasar al siguiente partido.
                                            $local_es_libre = isset($enfrentamiento['local_nombre']) && strpos(strtoupper(trim($enfrentamiento['local_nombre'])), 'LIBRE') === 0;
                                            $visitante_es_libre = isset($enfrentamiento['visitante_nombre']) && strpos(strtoupper(trim($enfrentamiento['visitante_nombre'])), 'LIBRE') === 0;
                                            $nombre_equipo = $local_es_libre
                                                ? ($enfrentamiento['visitante_nombre'] ?? '')
                                                : ($enfrentamiento['local_nombre'] ?? '');
                                        ?>
                                            <div class="text-center fw-bold text-danger" style="font-size: 0.75rem;">
                                                <?php echo htmlspecialchars($nombre_equipo); ?> LIBRE
                                            </div>
                                        <?php } else {
                                            // PTS primera: 6 categorías 2013-2018 (triunfo 2, empate 1, derrota 0)
                                            $pts_primera_local = 0;
                                            $pts_primera_visitante = 0;
                                            foreach ($ids_pts_primera as $cid) {
                                                if (!isset($enfrentamiento['categorias'][$cid])) continue;
                                                $c = $enfrentamiento['categorias'][$cid];
                                                $gl = $c['goles_local']; $gv = $c['goles_visitante'];
                                                if ($gl !== '-' && $gl !== null && $gv !== '-' && $gv !== null) {
                                                    $gl = (int)$gl; $gv = (int)$gv;
                                                    if ($gl > $gv) { $pts_primera_local += 2; }
                                                    elseif ($gl < $gv) { $pts_primera_visitante += 2; }
                                                    else { $pts_primera_local += 1; $pts_primera_visitante += 1; }
                                                }
                                            }
                                            // PTS segunda: 2 categorías más chicas (2019, 2020)
                                            $pts_segunda_local = 0;
                                            $pts_segunda_visitante = 0;
                                            foreach ($ids_pts_segunda as $cid) {
                                                if (!isset($enfrentamiento['categorias'][$cid])) continue;
                                                $c = $enfrentamiento['categorias'][$cid];
                                                $gl = $c['goles_local']; $gv = $c['goles_visitante'];
                                                if ($gl !== '-' && $gl !== null && $gv !== '-' && $gv !== null) {
                                                    $gl = (int)$gl; $gv = (int)$gv;
                                                    if ($gl > $gv) { $pts_segunda_local += 2; }
                                                    elseif ($gl < $gv) { $pts_segunda_visitante += 2; }
                                                    else { $pts_segunda_local += 1; $pts_segunda_visitante += 1; }
                                                }
                                            }
                                            $paso_municipios_tabla = !empty($es_copa_municipios_del_sur)
                                                ? index_municipios_sur_paso_ronda(
                                                    (int)$pts_primera_local,
                                                    (int)$pts_primera_visitante,
                                                    (string)($enfrentamiento['ganador_penales'] ?? '')
                                                )
                                                : null;
                                            $cats_primera = array_slice($categorias_orden_resultados, 0, 6);
                                            $cats_segunda = array_slice($categorias_orden_resultados, 6, 2);
                                            ?>
                                            <table class="table table-sm mb-0 resultado-sinoptico">
                                                <thead>
                                                    <tr>
                                                        <th class="text-start sinoptico-col-equipo" style="width: 25%; font-size: 0.65rem; padding: 0.15rem 0.2rem;">Equipo</th>
                                                        <th class="text-center col-pts sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;">PTS</th>
                                                        <?php foreach ($cats_primera as $cat): ?>
                                                            <th class="text-center sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;" title="<?php echo htmlspecialchars($cat['nombre']); ?>"><?php echo htmlspecialchars(fadi_sinoptico_anio_encabezado((string) $cat['nombre'])); ?></th>
                                                        <?php endforeach; ?>
                                                        <?php if (!empty($es_copa_municipios_del_sur)): ?>
                                                            <th class="text-center sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 36px;">PASÓ:</th>
                                                        <?php else: ?>
                                                            <th class="text-center col-pts sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;">PTS</th>
                                                            <?php foreach ($cats_segunda as $cat): ?>
                                                                <th class="text-center sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;" title="<?php echo htmlspecialchars($cat['nombre']); ?>"><?php echo htmlspecialchars(fadi_sinoptico_anio_encabezado((string) $cat['nombre'])); ?></th>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td class="fw-bold text-dark" style="font-size: 0.65rem; padding: 0.2rem 0.2rem;"><?php echo htmlspecialchars($enfrentamiento['local_nombre']); ?></td>
                                                        <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_primera_local; ?></td>
                                                        <?php foreach ($cats_primera as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                            <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_local'] : '-'; ?></td>
                                                        <?php endforeach; ?>
                                                        <?php if (!empty($es_copa_municipios_del_sur)): ?>
                                                            <td class="text-center" style="font-size: 0.75rem; padding: 0.2rem 0.1rem; line-height: 1;">
                                                                <?php
                                                                $st_paso = $paso_municipios_tabla['local'] ?? null;
                                                                if ($st_paso === true) {
                                                                    echo '<span class="text-success fw-bold" title="Pasó de ronda">✓</span>';
                                                                } elseif ($st_paso === false) {
                                                                    echo '<span class="text-danger fw-bold" title="No pasó">✗</span>';
                                                                } else {
                                                                    echo '<span class="text-muted" title="Serie en juego (≥7 pts al ganador o penales si empatan)">—</span>';
                                                                }
                                                                ?>
                                                            </td>
                                                        <?php else: ?>
                                                            <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_segunda_local; ?></td>
                                                            <?php foreach ($cats_segunda as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                                <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_local'] : '-'; ?></td>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-bold text-dark" style="font-size: 0.65rem; padding: 0.2rem 0.2rem;"><?php echo htmlspecialchars($enfrentamiento['visitante_nombre']); ?></td>
                                                        <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_primera_visitante; ?></td>
                                                        <?php foreach ($cats_primera as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                            <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_visitante'] : '-'; ?></td>
                                                        <?php endforeach; ?>
                                                        <?php if (!empty($es_copa_municipios_del_sur)): ?>
                                                            <td class="text-center" style="font-size: 0.75rem; padding: 0.2rem 0.1rem; line-height: 1;">
                                                                <?php
                                                                $st_paso_v = $paso_municipios_tabla['visitante'] ?? null;
                                                                if ($st_paso_v === true) {
                                                                    echo '<span class="text-success fw-bold" title="Pasó de ronda">✓</span>';
                                                                } elseif ($st_paso_v === false) {
                                                                    echo '<span class="text-danger fw-bold" title="No pasó">✗</span>';
                                                                } else {
                                                                    echo '<span class="text-muted" title="Serie en juego (≥7 pts al ganador o penales si empatan)">—</span>';
                                                                }
                                                                ?>
                                                            </td>
                                                        <?php else: ?>
                                                            <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_segunda_visitante; ?></td>
                                                            <?php foreach ($cats_segunda as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                                <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_visitante'] : '-'; ?></td>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        <?php } ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="small text-muted">Sin resultados aún</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_resultados_fecha'); ?>
                </div>

                <div class="index-liga-item index-liga-res-cat">
                    <!-- Resultados por categoría (formato fixture: local vs visitante con resultado), mismo ancho que col -->
                    <?php if ($torneo_activo && $zona_id_resultados && !empty($ultima_fecha_partidos) && !empty($categorias_orden_resultados)): ?>
                    <?php $num_mostrada_res = $fecha_resultados_info ? (int)$fecha_resultados_info['numero_fecha'] : 0; ?>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_resultados_por_categoria'); ?>
                    <div class="card shadow-sm mt-3 tabla-card" id="bloque-resultados-por-categoria" data-div-nombre="<?php echo !$es_torneo_copa ? htmlspecialchars((string)($fecha_resultados_info['zona_nombre'] ?? ''), ENT_QUOTES, 'UTF-8') : ''; ?>">
                        <div class="card-header py-2">
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 cat-res-prev" title="Categoría anterior" aria-label="Anterior" disabled>&laquo;</button>
                                    <span class="d-inline-flex align-items-center small fw-bold"><span class="cat-res-nombre-actual">Categoría <?php echo htmlspecialchars($categorias_orden_resultados[0]['nombre']); ?><?php echo !$es_torneo_copa ? (' - Div. ' . htmlspecialchars((string)($fecha_resultados_info['zona_nombre'] ?? ''))) : ''; ?></span><button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 cat-res-next" title="Categoría siguiente" aria-label="Siguiente"<?php echo count($categorias_orden_resultados) <= 1 ? ' disabled' : ''; ?>>&raquo;</button></span>
                                </div>
                                <span class="small text-muted">
                                    Fecha <?php echo $num_mostrada_res; ?>
                                    <?php if (!$es_torneo_copa): ?>
                                        - Div. <?php echo htmlspecialchars($fecha_resultados_info['zona_nombre'] ?? ''); ?>
                                    <?php else: ?>
                                        - Copa
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                        <div class="card-body p-2" data-cat-res-activo="0">
                            <?php foreach ($categorias_orden_resultados as $ic => $cat_res): ?>
                                <div class="resultados-categoria-fixture" data-cat-id="<?php echo (int)$cat_res['id']; ?>" data-cat-index="<?php echo $ic; ?>" data-cat-nombre="<?php echo htmlspecialchars($cat_res['nombre']); ?>" style="display: <?php echo $ic === 0 ? 'block' : 'none'; ?>;">
                                    <div class="partidos-container-index">
                                        <?php foreach ($ultima_fecha_partidos as $enf):
                                            $es_vs_libre = (isset($enf['local_nombre']) && strpos(strtoupper(trim($enf['local_nombre'])), 'LIBRE') === 0) || (isset($enf['visitante_nombre']) && strpos(strtoupper(trim($enf['visitante_nombre'])), 'LIBRE') === 0);
                                            if ($es_vs_libre):
                                                $local_es_libre = isset($enf['local_nombre']) && strpos(strtoupper(trim($enf['local_nombre'])), 'LIBRE') === 0;
                                                $nombre_equipo_libre = $local_es_libre ? ($enf['visitante_nombre'] ?? '') : ($enf['local_nombre'] ?? '');
                                                $escudo_equipo_libre = $local_es_libre ? ($enf['visitante_escudo'] ?? '') : ($enf['local_escudo'] ?? '');
                                        ?>
                                            <div class="partido-item-index partido-resultado-cat partido-libre-cat">
                                                <div class="partido-libre-cat-texto">
                                                    <?php if (!empty($escudo_equipo_libre)): ?><img src="<?php echo htmlspecialchars($escudo_equipo_libre); ?>" alt="" class="escudo-partido" style="width:20px;height:20px;object-fit:contain;" loading="lazy"><?php endif; ?>
                                                    <?php echo htmlspecialchars($nombre_equipo_libre); ?> LIBRE
                                                </div>
                                            </div>
                                        <?php else:
                                            $cat_id = (int)$cat_res['id'];
                                            $d = isset($enf['categorias'][$cat_id]) ? $enf['categorias'][$cat_id] : null;
                                            $gl = $d && (string)$d['goles_local'] !== '-' && $d['goles_local'] !== null ? $d['goles_local'] : null;
                                            $gv = $d && (string)$d['goles_visitante'] !== '-' && $d['goles_visitante'] !== null ? $d['goles_visitante'] : null;
                                        ?>
                                            <div class="partido-item-index partido-resultado-cat">
                                                <div class="celda-local" title="<?php echo htmlspecialchars($enf['local_nombre']); ?>">
                                                    <span class="equipo-nombre"><?php echo htmlspecialchars($enf['local_nombre']); ?></span>
                                                    <?php if (!empty($enf['local_escudo'])): ?><img src="<?php echo htmlspecialchars($enf['local_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                </div>
                                                <div class="goles-local fw-bold"><?php echo $gl !== null ? (int)$gl : '−'; ?></div>
                                                <div class="vs-celda">−</div>
                                                <div class="goles-visitante fw-bold"><?php echo $gv !== null ? (int)$gv : '−'; ?></div>
                                                <div class="celda-visitante" title="<?php echo htmlspecialchars($enf['visitante_nombre']); ?>">
                                                    <?php if (!empty($enf['visitante_escudo'])): ?><img src="<?php echo htmlspecialchars($enf['visitante_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                    <span class="equipo-nombre"><?php echo htmlspecialchars($enf['visitante_nombre']); ?></span>
                                                </div>
                                            </div>
                                        <?php endif; endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_resultados_por_categoria'); ?>
                <?php endif; ?>
                </div>
                </div>
                </div>
                </div>

                <?php else: ?>
                <div class="col-lg-4 col-md-12" id="bloque-resultados">
                    <?php
                    $es_hoy_resultados = ($fecha_resultados_info && !empty($fecha_resultados_info['fecha_partido']) && $fecha_resultados_info['fecha_partido'] === $hoy);
                    ?>
                    <?php if ($es_torneo_copa && $torneo_activo): ?>
                    <div class="mb-3">
                        <a href="copa_llaves.php?torneo_id=<?php echo (int)$torneo_activo['id']; ?>" class="btn btn-primary w-100">Ver llaves de la copa</a>
                    </div>
                    <?php endif; ?>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_resultados_fecha'); ?>
                    <div class="card shadow-sm mb-3 tabla-card<?php echo !empty($es_hoy_resultados) ? ' fecha-en-vivo' : ''; ?>">
                        <div class="card-header py-2">
                            <?php 
                            $num_mostrada = $fecha_resultados_info ? (int)$fecha_resultados_info['numero_fecha'] : 0;
                            $zona_nombre_res = $fecha_resultados_info && isset($fecha_resultados_info['zona_nombre']) ? $fecha_resultados_info['zona_nombre'] : '';
                            $fecha_anterior = $num_mostrada > 1 ? $num_mostrada - 1 : null;
                            $fecha_siguiente = ($num_mostrada < $max_fecha_zona) ? $num_mostrada + 1 : null;
                            $url_base = '?division_1=' . (int)$division_ids[1] . '&categoria_3=' . (int)$categoria_3_id;
                            ?>
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($fecha_anterior): ?>
                                        <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="Fecha anterior" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$division_ids[1],'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$fecha_anterior,'fecha_fixture'=>$fixture_num])); ?>">&laquo;</a>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&laquo;</span>
                                    <?php endif; ?>
                                    <span class="small fw-bold">
                                        Fecha <?php echo $num_mostrada; ?>
                                        <?php if (!$es_torneo_copa): ?>
                                            - Div. <?php echo htmlspecialchars($zona_nombre_res); ?>
                                        <?php else: ?>
                                            - Copa
                                        <?php endif; ?>
                                    </span>
                                    <?php if ($fecha_siguiente): ?>
                                        <a href="#" class="btn btn-sm btn-outline-secondary py-0 px-1 js-ajax-nav" title="Fecha siguiente" data-params="<?php echo htmlspecialchars(json_encode(['division_1'=>$division_ids[1],'categoria_3'=>$categoria_3_id,'fecha_resultados'=>$fecha_siguiente,'fecha_fixture'=>$fixture_num])); ?>">&raquo;</a>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline-secondary py-0 px-1 disabled opacity-25">&raquo;</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($es_hoy_resultados)): ?><span class="d-flex align-items-center"><span class="punto-en-vivo" title="Se juega hoy"></span><span class="texto-en-vivo">En vivo</span></span><?php endif; ?>
                            </div>
                        </div>
                        <div class="card-body p-1 resultado-fecha<?php echo $fadi_prot_clase_resultado_fecha; ?>">
                            <?php if (!empty($ultima_fecha_partidos)): ?>
                                <?php 
                                $total_partidos = count($ultima_fecha_partidos);
                                $idx_partido = 0;
                                foreach ($ultima_fecha_partidos as $enfrentamiento): 
                                    $idx_partido++;
                                    $es_ultimo = ($idx_partido == $total_partidos);
                                    $es_vs_libre = (isset($enfrentamiento['local_nombre']) && strpos(strtoupper(trim($enfrentamiento['local_nombre'])), 'LIBRE') === 0)
                                        || (isset($enfrentamiento['visitante_nombre']) && strpos(strtoupper(trim($enfrentamiento['visitante_nombre'])), 'LIBRE') === 0);
                                ?>
                                    <div class="<?php echo $es_ultimo ? 'mb-0 pb-0' : 'mb-2 pb-2 border-bottom'; ?>">
                                        <?php
                                        if ($es_vs_libre) {
                                            // Si uno de los equipos es LIBRE, no mostrar resultados por categoría.
                                            // Mostrar solo "NombreClub LIBRE" y pasar al siguiente partido.
                                            $local_es_libre = isset($enfrentamiento['local_nombre']) && strpos(strtoupper(trim($enfrentamiento['local_nombre'])), 'LIBRE') === 0;
                                            $visitante_es_libre = isset($enfrentamiento['visitante_nombre']) && strpos(strtoupper(trim($enfrentamiento['visitante_nombre'])), 'LIBRE') === 0;
                                            $nombre_equipo = $local_es_libre
                                                ? ($enfrentamiento['visitante_nombre'] ?? '')
                                                : ($enfrentamiento['local_nombre'] ?? '');
                                        ?>
                                            <div class="text-center fw-bold text-danger" style="font-size: 0.75rem;">
                                                <?php echo htmlspecialchars($nombre_equipo); ?> LIBRE
                                            </div>
                                        <?php } else {
                                            // PTS primera: 6 categorías 2013-2018 (triunfo 2, empate 1, derrota 0)
                                            $pts_primera_local = 0;
                                            $pts_primera_visitante = 0;
                                            foreach ($ids_pts_primera as $cid) {
                                                if (!isset($enfrentamiento['categorias'][$cid])) continue;
                                                $c = $enfrentamiento['categorias'][$cid];
                                                $gl = $c['goles_local']; $gv = $c['goles_visitante'];
                                                if ($gl !== '-' && $gl !== null && $gv !== '-' && $gv !== null) {
                                                    $gl = (int)$gl; $gv = (int)$gv;
                                                    if ($gl > $gv) { $pts_primera_local += 2; }
                                                    elseif ($gl < $gv) { $pts_primera_visitante += 2; }
                                                    else { $pts_primera_local += 1; $pts_primera_visitante += 1; }
                                                }
                                            }
                                            // PTS segunda: 2 categorías más chicas (2019, 2020)
                                            $pts_segunda_local = 0;
                                            $pts_segunda_visitante = 0;
                                            foreach ($ids_pts_segunda as $cid) {
                                                if (!isset($enfrentamiento['categorias'][$cid])) continue;
                                                $c = $enfrentamiento['categorias'][$cid];
                                                $gl = $c['goles_local']; $gv = $c['goles_visitante'];
                                                if ($gl !== '-' && $gl !== null && $gv !== '-' && $gv !== null) {
                                                    $gl = (int)$gl; $gv = (int)$gv;
                                                    if ($gl > $gv) { $pts_segunda_local += 2; }
                                                    elseif ($gl < $gv) { $pts_segunda_visitante += 2; }
                                                    else { $pts_segunda_local += 1; $pts_segunda_visitante += 1; }
                                                }
                                            }
                                            $paso_municipios_tabla = !empty($es_copa_municipios_del_sur)
                                                ? index_municipios_sur_paso_ronda(
                                                    (int)$pts_primera_local,
                                                    (int)$pts_primera_visitante,
                                                    (string)($enfrentamiento['ganador_penales'] ?? '')
                                                )
                                                : null;
                                            $cats_primera = array_slice($categorias_orden_resultados, 0, 6);
                                            $cats_segunda = array_slice($categorias_orden_resultados, 6, 2);
                                            ?>
                                            <table class="table table-sm mb-0 resultado-sinoptico">
                                                <thead>
                                                    <tr>
                                                        <th class="text-start sinoptico-col-equipo" style="width: 25%; font-size: 0.65rem; padding: 0.15rem 0.2rem;">Equipo</th>
                                                        <th class="text-center col-pts sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;">PTS</th>
                                                        <?php foreach ($cats_primera as $cat): ?>
                                                            <th class="text-center sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;" title="<?php echo htmlspecialchars($cat['nombre']); ?>"><?php echo htmlspecialchars(fadi_sinoptico_anio_encabezado((string) $cat['nombre'])); ?></th>
                                                        <?php endforeach; ?>
                                                        <?php if (!empty($es_copa_municipios_del_sur)): ?>
                                                            <th class="text-center sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 36px;">PASÓ:</th>
                                                        <?php else: ?>
                                                            <th class="text-center col-pts sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;">PTS</th>
                                                            <?php foreach ($cats_segunda as $cat): ?>
                                                                <th class="text-center sinoptico-col-num" style="font-size: 0.6rem; padding: 0.15rem 0.1rem; min-width: 28px;" title="<?php echo htmlspecialchars($cat['nombre']); ?>"><?php echo htmlspecialchars(fadi_sinoptico_anio_encabezado((string) $cat['nombre'])); ?></th>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td class="fw-bold text-dark" style="font-size: 0.65rem; padding: 0.2rem 0.2rem;"><?php echo htmlspecialchars($enfrentamiento['local_nombre']); ?></td>
                                                        <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_primera_local; ?></td>
                                                        <?php foreach ($cats_primera as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                            <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_local'] : '-'; ?></td>
                                                        <?php endforeach; ?>
                                                        <?php if (!empty($es_copa_municipios_del_sur)): ?>
                                                            <td class="text-center" style="font-size: 0.75rem; padding: 0.2rem 0.1rem; line-height: 1;">
                                                                <?php
                                                                $st_paso = $paso_municipios_tabla['local'] ?? null;
                                                                if ($st_paso === true) {
                                                                    echo '<span class="text-success fw-bold" title="Pasó de ronda">✓</span>';
                                                                } elseif ($st_paso === false) {
                                                                    echo '<span class="text-danger fw-bold" title="No pasó">✗</span>';
                                                                } else {
                                                                    echo '<span class="text-muted" title="Serie en juego (≥7 pts al ganador o penales si empatan)">—</span>';
                                                                }
                                                                ?>
                                                            </td>
                                                        <?php else: ?>
                                                            <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_segunda_local; ?></td>
                                                            <?php foreach ($cats_segunda as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                                <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_local'] : '-'; ?></td>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tr>
                                                    <tr>
                                                        <td class="fw-bold text-dark" style="font-size: 0.65rem; padding: 0.2rem 0.2rem;"><?php echo htmlspecialchars($enfrentamiento['visitante_nombre']); ?></td>
                                                        <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_primera_visitante; ?></td>
                                                        <?php foreach ($cats_primera as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                            <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_visitante'] : '-'; ?></td>
                                                        <?php endforeach; ?>
                                                        <?php if (!empty($es_copa_municipios_del_sur)): ?>
                                                            <td class="text-center" style="font-size: 0.75rem; padding: 0.2rem 0.1rem; line-height: 1;">
                                                                <?php
                                                                $st_paso_v = $paso_municipios_tabla['visitante'] ?? null;
                                                                if ($st_paso_v === true) {
                                                                    echo '<span class="text-success fw-bold" title="Pasó de ronda">✓</span>';
                                                                } elseif ($st_paso_v === false) {
                                                                    echo '<span class="text-danger fw-bold" title="No pasó">✗</span>';
                                                                } else {
                                                                    echo '<span class="text-muted" title="Serie en juego (≥7 pts al ganador o penales si empatan)">—</span>';
                                                                }
                                                                ?>
                                                            </td>
                                                        <?php else: ?>
                                                            <td class="text-center fw-bold col-pts" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $pts_segunda_visitante; ?></td>
                                                            <?php foreach ($cats_segunda as $cat): $d = isset($enfrentamiento['categorias'][$cat['id']]) ? $enfrentamiento['categorias'][$cat['id']] : null; ?>
                                                                <td class="text-center fw-bold" style="font-size: 0.65rem; padding: 0.2rem 0.1rem;"><?php echo $d ? $d['goles_visitante'] : '-'; ?></td>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        <?php } ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="small text-muted">Sin resultados aún</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_resultados_fecha'); ?>
                    <!-- Resultados por categoría (formato fixture: local vs visitante con resultado), mismo ancho que col -->
                    <?php if ($torneo_activo && $zona_id_resultados && !empty($ultima_fecha_partidos) && !empty($categorias_orden_resultados)): ?>
                    <?php $num_mostrada_res = $fecha_resultados_info ? (int)$fecha_resultados_info['numero_fecha'] : 0; ?>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_resultados_por_categoria'); ?>
                    <div class="card shadow-sm mt-3 tabla-card" id="bloque-resultados-por-categoria" data-div-nombre="<?php echo !$es_torneo_copa ? htmlspecialchars((string)($fecha_resultados_info['zona_nombre'] ?? ''), ENT_QUOTES, 'UTF-8') : ''; ?>">
                        <div class="card-header py-2">
                            <div class="d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 cat-res-prev" title="Categoría anterior" aria-label="Anterior" disabled>&laquo;</button>
                                    <span class="d-inline-flex align-items-center small fw-bold"><span class="cat-res-nombre-actual">Categoría <?php echo htmlspecialchars($categorias_orden_resultados[0]['nombre']); ?><?php echo !$es_torneo_copa ? (' - Div. ' . htmlspecialchars((string)($fecha_resultados_info['zona_nombre'] ?? ''))) : ''; ?></span><button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1 cat-res-next" title="Categoría siguiente" aria-label="Siguiente"<?php echo count($categorias_orden_resultados) <= 1 ? ' disabled' : ''; ?>>&raquo;</button></span>
                                </div>
                                <span class="small text-muted">
                                    Fecha <?php echo $num_mostrada_res; ?>
                                    <?php if (!$es_torneo_copa): ?>
                                        - Div. <?php echo htmlspecialchars($fecha_resultados_info['zona_nombre'] ?? ''); ?>
                                    <?php else: ?>
                                        - Copa
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                        <div class="card-body p-2" data-cat-res-activo="0">
                            <?php foreach ($categorias_orden_resultados as $ic => $cat_res): ?>
                                <div class="resultados-categoria-fixture" data-cat-id="<?php echo (int)$cat_res['id']; ?>" data-cat-index="<?php echo $ic; ?>" data-cat-nombre="<?php echo htmlspecialchars($cat_res['nombre']); ?>" style="display: <?php echo $ic === 0 ? 'block' : 'none'; ?>;">
                                    <div class="partidos-container-index">
                                        <?php foreach ($ultima_fecha_partidos as $enf):
                                            $es_vs_libre = (isset($enf['local_nombre']) && strpos(strtoupper(trim($enf['local_nombre'])), 'LIBRE') === 0) || (isset($enf['visitante_nombre']) && strpos(strtoupper(trim($enf['visitante_nombre'])), 'LIBRE') === 0);
                                            if ($es_vs_libre):
                                                $local_es_libre = isset($enf['local_nombre']) && strpos(strtoupper(trim($enf['local_nombre'])), 'LIBRE') === 0;
                                                $nombre_equipo_libre = $local_es_libre ? ($enf['visitante_nombre'] ?? '') : ($enf['local_nombre'] ?? '');
                                                $escudo_equipo_libre = $local_es_libre ? ($enf['visitante_escudo'] ?? '') : ($enf['local_escudo'] ?? '');
                                        ?>
                                            <div class="partido-item-index partido-resultado-cat partido-libre-cat">
                                                <div class="partido-libre-cat-texto">
                                                    <?php if (!empty($escudo_equipo_libre)): ?><img src="<?php echo htmlspecialchars($escudo_equipo_libre); ?>" alt="" class="escudo-partido" style="width:20px;height:20px;object-fit:contain;" loading="lazy"><?php endif; ?>
                                                    <?php echo htmlspecialchars($nombre_equipo_libre); ?> LIBRE
                                                </div>
                                            </div>
                                        <?php else:
                                            $cat_id = (int)$cat_res['id'];
                                            $d = isset($enf['categorias'][$cat_id]) ? $enf['categorias'][$cat_id] : null;
                                            $gl = $d && (string)$d['goles_local'] !== '-' && $d['goles_local'] !== null ? $d['goles_local'] : null;
                                            $gv = $d && (string)$d['goles_visitante'] !== '-' && $d['goles_visitante'] !== null ? $d['goles_visitante'] : null;
                                        ?>
                                            <div class="partido-item-index partido-resultado-cat">
                                                <div class="celda-local" title="<?php echo htmlspecialchars($enf['local_nombre']); ?>">
                                                    <span class="equipo-nombre"><?php echo htmlspecialchars($enf['local_nombre']); ?></span>
                                                    <?php if (!empty($enf['local_escudo'])): ?><img src="<?php echo htmlspecialchars($enf['local_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                </div>
                                                <div class="goles-local fw-bold"><?php echo $gl !== null ? (int)$gl : '−'; ?></div>
                                                <div class="vs-celda">−</div>
                                                <div class="goles-visitante fw-bold"><?php echo $gv !== null ? (int)$gv : '−'; ?></div>
                                                <div class="celda-visitante" title="<?php echo htmlspecialchars($enf['visitante_nombre']); ?>">
                                                    <?php if (!empty($enf['visitante_escudo'])): ?><img src="<?php echo htmlspecialchars($enf['visitante_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                                                    <span class="equipo-nombre"><?php echo htmlspecialchars($enf['visitante_nombre']); ?></span>
                                                </div>
                                            </div>
                                        <?php endif; endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_resultados_por_categoria'); ?>
                <?php endif; ?>
                </div>

                <?php endif; ?>
