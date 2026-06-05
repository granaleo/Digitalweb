<?php
/**
 * Copa Municipios del Sur — columna PASÓ: quién pasa de ronda.
 * - Gana por puntos (6 categorías) quien llegue primero a >= 7 PTS y vaya arriba en el marcador.
 * - Si empatan en PTS, define tabla copa_penales (L = local, V = visitante).
 *
 * @return array{local: ?bool, visitante: ?bool} true=pasó, false=no pasó, null=aún no definido
 */
function index_municipios_sur_paso_ronda(int $pts_local, int $pts_visitante, string $ganador_penales): array
{
    $pen = ($ganador_penales === 'L' || $ganador_penales === 'V') ? $ganador_penales : '';
    $umbral = 7;
    $out = ['local' => null, 'visitante' => null];

    if ($pts_local > $pts_visitante) {
        if ($pts_local >= $umbral) {
            $out['local'] = true;
            $out['visitante'] = false;
        }
    } elseif ($pts_visitante > $pts_local) {
        if ($pts_visitante >= $umbral) {
            $out['local'] = false;
            $out['visitante'] = true;
        }
    } else {
        if ($pen === 'L') {
            $out['local'] = true;
            $out['visitante'] = false;
        } elseif ($pen === 'V') {
            $out['local'] = false;
            $out['visitante'] = true;
        }
    }

    return $out;
}
