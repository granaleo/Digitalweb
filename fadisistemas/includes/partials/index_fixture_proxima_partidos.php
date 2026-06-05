<?php
/**
 * Lista de partidos del fixture en el index (normal + libre).
 *
 * @var array $partidos_normales
 * @var array $partidos_libre
 * @var bool $fixture_es_la_proxima
 */
if (!function_exists('fadi_partial_esc')) {
    function fadi_partial_esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}
?>
<?php if (!empty($fixture_es_la_proxima)): ?>
    <div class="partidos-container-index partidos-proxima-expandibles">
        <?php foreach ($partidos_normales as $enfrentamiento): ?>
            <div class="partido-wrap-proxima">
                <div class="partido-fila-vs-expandible" role="button" tabindex="0" aria-expanded="false">
                    <?php
                    $sinHdr = (!empty($enfrentamiento['comparativa_sinoptico']) && is_array($enfrentamiento['comparativa_sinoptico'])) ? $enfrentamiento['comparativa_sinoptico'] : null;
                    $ptsPl = $sinHdr !== null ? (int) ($sinHdr['pts_primera_local'] ?? 0) : null;
                    $ptsPv = $sinHdr !== null ? (int) ($sinHdr['pts_primera_visitante'] ?? 0) : null;
                    ?>
                    <div class="fixture-bloque-izq">
                        <span class="fixture-nombre-club fixture-nombre-local" title="<?php echo fadi_partial_esc((string) ($enfrentamiento['local_nombre'] ?? '')); ?>"><?php echo fadi_partial_esc((string) ($enfrentamiento['local_nombre'] ?? '')); ?></span>
                        <span class="fixture-pts-general" aria-label="PTS generales local"><?php echo $ptsPl !== null ? '(' . (int) $ptsPl . ')' : '—'; ?></span>
                    </div>
                    <div class="vs-separator">
                        <?php if (!empty($enfrentamiento['local_escudo'])): ?><img src="<?php echo fadi_partial_esc((string) $enfrentamiento['local_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                        <span>VS</span>
                        <?php if (!empty($enfrentamiento['visitante_escudo'])): ?><img src="<?php echo fadi_partial_esc((string) $enfrentamiento['visitante_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                    </div>
                    <div class="fixture-bloque-der">
                        <span class="fixture-pts-general" aria-label="PTS generales visitante"><?php echo $ptsPv !== null ? '(' . (int) $ptsPv . ')' : '—'; ?></span>
                        <span class="fixture-nombre-club fixture-nombre-visitante" title="<?php echo fadi_partial_esc((string) ($enfrentamiento['visitante_nombre'] ?? '')); ?>"><?php echo fadi_partial_esc((string) ($enfrentamiento['visitante_nombre'] ?? '')); ?></span>
                    </div>
                </div>
                <?php if (!empty($enfrentamiento['comparativa_sinoptico']) && is_array($enfrentamiento['comparativa_sinoptico'])): ?>
                    <?php $sin = $enfrentamiento['comparativa_sinoptico']; ?>
                    <div class="partido-comparativa-detalle d-none">
                        <p class="small text-muted mb-1 comparativa-sinoptico-leyenda">Puntos de tabla (posiciones netas) comparados por columna.</p>
                        <table class="table table-sm mb-0 resultado-sinoptico partido-comparativa-sinoptico">
                            <thead>
                                <tr>
                                    <?php foreach ($sin['headers'] as $hi => $h): ?>
                                        <?php
                                        $thCls = $hi === 0
                                            ? 'text-start sinoptico-col-equipo'
                                            : (!empty($h['col_pts']) ? 'text-center col-pts sinoptico-col-num' : 'text-center sinoptico-col-num');
                                        ?>
                                        <th scope="col" class="<?php echo fadi_partial_esc($thCls); ?>"<?php if (!empty($h['title'])): ?> title="<?php echo fadi_partial_esc((string) $h['title']); ?>"<?php endif; ?>><?php echo fadi_partial_esc((string) ($h['label'] ?? '')); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <?php foreach ($sin['local'] as $ci => $cell): ?>
                                        <td class="<?php
                                            $tdc = trim((string) ($cell['cls'] ?? ''));
                                            if ($ci > 0 && !empty($sin['headers'][$ci]['col_pts'])) {
                                                $tdc .= ' col-pts-borde';
                                            }
                                            echo fadi_partial_esc(trim($tdc));
                                        ?>">
                                            <?php if ($ci === 0): ?>
                                                <span class="comparativa-equipo-nombre"><?php echo fadi_partial_esc((string) ($cell['text'] ?? '')); ?></span>
                                            <?php else: ?>
                                                <?php echo fadi_partial_esc((string) ($cell['text'] ?? '')); ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                                <tr>
                                    <?php foreach ($sin['visitante'] as $ci => $cell): ?>
                                        <td class="<?php
                                            $tdc = trim((string) ($cell['cls'] ?? ''));
                                            if ($ci > 0 && !empty($sin['headers'][$ci]['col_pts'])) {
                                                $tdc .= ' col-pts-borde';
                                            }
                                            echo fadi_partial_esc(trim($tdc));
                                        ?>">
                                            <?php if ($ci === 0): ?>
                                                <span class="comparativa-equipo-nombre"><?php echo fadi_partial_esc((string) ($cell['text'] ?? '')); ?></span>
                                            <?php else: ?>
                                                <?php echo fadi_partial_esc((string) ($cell['text'] ?? '')); ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if (!empty($partidos_libre)): ?>
        <div class="partidos-container-index">
            <?php foreach ($partidos_libre as $enfrentamiento):
                $local_es_libre = strpos(strtoupper(trim($enfrentamiento['local_nombre'] ?? '')), 'LIBRE') === 0;
                $equipo_rival = $local_es_libre ? ($enfrentamiento['visitante_nombre'] ?? '') : ($enfrentamiento['local_nombre'] ?? '');
                $escudo_rival = $local_es_libre ? ($enfrentamiento['visitante_escudo'] ?? '') : ($enfrentamiento['local_escudo'] ?? '');
                ?>
                <div class="partido-item-index partido-libre-fixture">
                    <div class="equipo-libre-texto" style="grid-column: 1 / -1; text-align: center; padding: 0.35rem; border-bottom: 1px solid #e9ecef; color: #dc3545; font-weight: 600; font-size: 0.7rem;">
                        <?php if (!empty($escudo_rival)): ?><img src="<?php echo fadi_partial_esc((string) $escudo_rival); ?>" alt="" class="escudo-partido" style="width: 20px; height: 20px; object-fit: contain; margin-right: 4px;" loading="lazy"><?php endif; ?>
                        <?php echo fadi_partial_esc((string) $equipo_rival); ?> LIBRE
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <div class="partidos-container-index">
        <?php foreach ($partidos_normales as $enfrentamiento): ?>
            <div class="partido-item-index">
                <div class="equipo-nombre-local" title="<?php echo fadi_partial_esc((string) ($enfrentamiento['local_nombre'] ?? '')); ?>"><span class="text-truncate"><?php echo fadi_partial_esc((string) ($enfrentamiento['local_nombre'] ?? '')); ?></span></div>
                <div class="vs-separator">
                    <?php if (!empty($enfrentamiento['local_escudo'])): ?><img src="<?php echo fadi_partial_esc((string) $enfrentamiento['local_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                    <span>VS</span>
                    <?php if (!empty($enfrentamiento['visitante_escudo'])): ?><img src="<?php echo fadi_partial_esc((string) $enfrentamiento['visitante_escudo']); ?>" alt="" class="escudo-partido" loading="lazy"><?php endif; ?>
                </div>
                <div class="equipo-nombre-visitante" title="<?php echo fadi_partial_esc((string) ($enfrentamiento['visitante_nombre'] ?? '')); ?>"><span class="text-truncate"><?php echo fadi_partial_esc((string) ($enfrentamiento['visitante_nombre'] ?? '')); ?></span></div>
            </div>
        <?php endforeach; ?>
        <?php foreach ($partidos_libre as $enfrentamiento):
            $local_es_libre = strpos(strtoupper(trim($enfrentamiento['local_nombre'] ?? '')), 'LIBRE') === 0;
            $equipo_rival = $local_es_libre ? ($enfrentamiento['visitante_nombre'] ?? '') : ($enfrentamiento['local_nombre'] ?? '');
            $escudo_rival = $local_es_libre ? ($enfrentamiento['visitante_escudo'] ?? '') : ($enfrentamiento['local_escudo'] ?? '');
            ?>
            <div class="partido-item-index partido-libre-fixture">
                <div class="equipo-libre-texto" style="grid-column: 1 / -1; text-align: center; padding: 0.35rem; border-bottom: 1px solid #e9ecef; color: #dc3545; font-weight: 600; font-size: 0.7rem;">
                    <?php if (!empty($escudo_rival)): ?><img src="<?php echo fadi_partial_esc((string) $escudo_rival); ?>" alt="" class="escudo-partido" style="width: 20px; height: 20px; object-fit: contain; margin-right: 4px;" loading="lazy"><?php endif; ?>
                    <?php echo fadi_partial_esc((string) $equipo_rival); ?> LIBRE
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
