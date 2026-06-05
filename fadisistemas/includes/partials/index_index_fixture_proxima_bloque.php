<?php
/**
 * Fixture navegable (fecha) + banner Digital Web + slot below_fixture_proxima.
 * Usado en index.php e index_ajax.php.
 *
 * Requiere: $pub_bloques_por_slot, $fecha_fixture_mostrar, $max_fecha_zona, $division_ids,
 *   $categoria_3_id, $num_mostrada, $proximas_fechas, $proximas_fechas_partidos, $hoy,
 *   $numero_fecha_proxima_a_jugar
 * Opcional: $zonas, $zona_nombre_actual — para la letra de división junto al encabezado de fecha
 * Opcional: $fadi_ix_fixture_params callable(div, cat, fres, ffix) -> string para data-params
 * Opcional: $ix_fixture_movil_arriba bool — card sin mt-3 (bloque duplicado arriba en móvil)
 */
if (!isset($fadi_ix_fixture_params) || !is_callable($fadi_ix_fixture_params)) {
    $fadi_ix_fixture_params = function ($d, $c, $fr, $ff) {
        return htmlspecialchars(json_encode(['division_1' => $d, 'categoria_3' => $c, 'fecha_resultados' => $fr, 'fecha_fixture' => $ff]), ENT_QUOTES, 'UTF-8');
    };
}
$p_ix = $fadi_ix_fixture_params;
$fixture_num = isset($fecha_fixture_mostrar) ? (int) $fecha_fixture_mostrar : 1;
$fixture_anterior = $fixture_num > 1 ? $fixture_num - 1 : null;
$fixture_siguiente = ($fixture_num < $max_fecha_zona) ? $fixture_num + 1 : null;
$fecha_data = !empty($proximas_fechas) ? $proximas_fechas[0] : null;
$es_hoy_fixture = ($fecha_data && !empty($fecha_data['fecha_partido']) && $fecha_data['fecha_partido'] === $hoy);
$fixture_es_la_proxima = isset($numero_fecha_proxima_a_jugar) && $numero_fecha_proxima_a_jugar !== null && $fixture_num === (int) $numero_fecha_proxima_a_jugar;
$card_mt = !empty($ix_fixture_movil_arriba) ? '' : ' mt-3';

$ix_fixture_div_letra = '';
$ix_fixture_div_title = '';
if (!empty($division_ids[1])) {
    $ix_zn = '';
    if (isset($zona_nombre_actual) && (string) $zona_nombre_actual !== '') {
        $ix_zn = trim((string) $zona_nombre_actual);
    } elseif (!empty($zonas) && is_array($zonas)) {
        foreach ($zonas as $z_ixf) {
            if ((int) ($z_ixf['id'] ?? 0) === (int) $division_ids[1]) {
                $ix_zn = trim((string) ($z_ixf['nombre'] ?? ''));
                break;
            }
        }
    }
    if ($ix_zn !== '') {
        if (!function_exists('fadi_division_letra_para_color')) {
            require_once dirname(__DIR__) . '/fadi_division_colores.php';
        }
        $ix_fixture_div_title = $ix_zn;
        $lett_ixf = fadi_division_letra_para_color($ix_zn);
        $ix_fixture_div_letra = $lett_ixf !== null ? $lett_ixf : '';
        if ($ix_fixture_div_letra === '') {
            $cmp_ixf = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $ix_zn));
            if ($cmp_ixf !== '') {
                $ix_fixture_div_letra = substr($cmp_ixf, 0, 1);
            }
        }
    }
}
?>
<?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'above_fixture_proxima'); ?>
<div class="card fecha-card-index shadow-sm<?php echo $card_mt; ?><?php echo $es_hoy_fixture ? ' fecha-en-vivo' : ''; ?>">
    <div class="fecha-header-index d-flex align-items-center justify-content-between px-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($fixture_anterior): ?>
                <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-ajax-nav" title="Fecha anterior" data-params="<?php echo call_user_func($p_ix, $division_ids[1], $categoria_3_id, $num_mostrada, $fixture_anterior); ?>">&laquo;</a>
            <?php else: ?>
                <span class="btn btn-sm btn-outline-light py-0 px-1 disabled opacity-25">&laquo;</span>
            <?php endif; ?>
            <span><strong>Fecha <?php echo $fixture_num; ?></strong><?php if ($fecha_data && !empty($fecha_data['fecha_partido'])): ?> <small class="opacity-75"><?php echo date('d/m/Y', strtotime($fecha_data['fecha_partido'])); ?></small><?php endif; ?></span>
            <?php if ($fixture_siguiente): ?>
                <a href="#" class="btn btn-sm btn-outline-light py-0 px-1 js-ajax-nav" title="Fecha siguiente" data-params="<?php echo call_user_func($p_ix, $division_ids[1], $categoria_3_id, $num_mostrada, $fixture_siguiente); ?>">&raquo;</a>
            <?php else: ?>
                <span class="btn btn-sm btn-outline-light py-0 px-1 disabled opacity-25">&raquo;</span>
            <?php endif; ?>
            <?php if ($ix_fixture_div_letra !== ''): ?>
                <span class="fixture-header-div-letra align-self-center" title="<?php echo htmlspecialchars($ix_fixture_div_title !== '' ? $ix_fixture_div_title : 'División'); ?>"><?php echo htmlspecialchars($ix_fixture_div_letra); ?></span>
            <?php endif; ?>
            <?php if ($fixture_es_la_proxima && !$es_hoy_fixture): ?>
                <span class="badge bg-warning text-dark proxima-fecha-badge" title="La fecha de juego más cercana (hoy o a futuro) que aún tiene partidos sin jugar">LA PRÓXIMA</span>
            <?php endif; ?>
        </div>
        <?php if ($es_hoy_fixture): ?><span class="d-flex align-items-center"><span class="punto-en-vivo" title="Se juega hoy"></span><span class="texto-en-vivo">En vivo</span></span><?php endif; ?>
    </div>
    <div class="card-body p-2">
        <?php if ($fecha_data && isset($proximas_fechas_partidos[$fecha_data['numero_fecha']]) && !empty($proximas_fechas_partidos[$fecha_data['numero_fecha']])): ?>
            <?php if (!empty($fixture_es_la_proxima)): ?>
                <p class="fixture-subtitulo-click mb-0">Hace click en el partido y compará la fecha</p>
            <?php endif; ?>
            <?php
            $partidos_normales = [];
            $partidos_libre = [];
            foreach ($proximas_fechas_partidos[$fecha_data['numero_fecha']] as $enfrentamiento) {
                $local_es_libre = isset($enfrentamiento['local_nombre']) && strpos(strtoupper(trim($enfrentamiento['local_nombre'])), 'LIBRE') === 0;
                $visitante_es_libre = isset($enfrentamiento['visitante_nombre']) && strpos(strtoupper(trim($enfrentamiento['visitante_nombre'])), 'LIBRE') === 0;
                if ($local_es_libre || $visitante_es_libre) {
                    $partidos_libre[] = $enfrentamiento;
                } else {
                    $partidos_normales[] = $enfrentamiento;
                }
            }
            include __DIR__ . '/index_fixture_proxima_partidos.php';
            ?>
        <?php else: ?>
            <div class="small text-muted">Sin partidos para esta fecha</div>
        <?php endif; ?>
    </div>
</div>
<div class="mt-3 digitalweb-debajo-fixture">
    <div class="info-box info-box-digitalweb same-size">
        <a href="https://www.digitalweb.com.ar" target="_blank" rel="noopener">
            <img src="assets/images/digitalweb-banner.png" alt="Digital Web - Soluciones Digitales">
        </a>
    </div>
</div>
<?php echo fadi_publicidad_slot_html($pub_bloques_por_slot, 'below_fixture_proxima'); ?>
