<?php
require_once __DIR__ . '/fadi_format_tablas.php';

/**
 * Tabla comparativa estilo resultado-sinóptico de la fecha, pero con puntos de tabla (posiciones − descuentos).
 *
 * @param object $db Database
 * @param array<int, array<string, mixed>> $categorias categorías activas (orden año asc como en index)
 * @return array{headers: list<array{label: string, col_pts: bool, title?: string}>, local: list<array{text: string, cls: string}>, visitante: list<array{text: string, cls: string}>}|null
 */
function fadi_fixture_comparativa_sinoptico_standings($db, int $torneo_id, int $zona_id, int $equipo_local_id, int $equipo_visitante_id, array $categorias, string $nombre_local, string $nombre_visitante, string $torneo_nombre = ''): ?array
{
    if ($equipo_local_id <= 0 || $equipo_visitante_id <= 0 || $categorias === []) {
        return null;
    }

    $nombre_local = trim($nombre_local) !== '' ? $nombre_local : 'Local';
    $nombre_visitante = trim($nombre_visitante) !== '' ? $nombre_visitante : 'Visitante';

    $anios_orden_resultados = [2017, 2015, 2013, 2018, 2016, 2014, 2019, 2020];
    $categorias_orden_resultados = [];
    foreach ($anios_orden_resultados as $anio) {
        foreach ($categorias as $c) {
            if ((int) $c['año_nacimiento'] === $anio) {
                $categorias_orden_resultados[] = ['id' => (int) $c['id'], 'nombre' => (string) $c['año_nacimiento']];
                break;
            }
        }
    }

    $ids_pts_primera = [];
    $ids_pts_segunda = [];
    foreach ($categorias as $c) {
        $anio = (int) $c['año_nacimiento'];
        if (in_array($anio, [2013, 2014, 2015, 2016, 2017, 2018], true)) {
            $ids_pts_primera[] = (int) $c['id'];
        }
        if (in_array($anio, [2019, 2020], true)) {
            $ids_pts_segunda[] = (int) $c['id'];
        }
    }

    $es_municipios = $torneo_nombre !== '' && stripos($torneo_nombre, 'municipios del sur') !== false;
    if ($es_municipios) {
        $ids_pts_segunda = [];
        $categorias_orden_resultados = array_values(array_filter($categorias_orden_resultados, static function ($row) {
            return !in_array((int) $row['nombre'], [2019, 2020], true);
        }));
    }

    $cats_primera = array_slice($categorias_orden_resultados, 0, 6);
    $cats_segunda = array_slice($categorias_orden_resultados, 6, 2);

    $catIdsNeeded = array_unique(array_merge(
        $ids_pts_primera,
        $ids_pts_segunda,
        array_column($cats_primera, 'id'),
        array_column($cats_segunda, 'id')
    ));
    $catIdsNeeded = array_values(array_filter(array_map('intval', $catIdsNeeded)));
    if ($catIdsNeeded === []) {
        return null;
    }

    $catStr = implode(',', $catIdsNeeded);
    $eqL = $equipo_local_id;
    $eqV = $equipo_visitante_id;

    $puntos = [];
    $r = $db->query("SELECT categoria_id, equipo_id, puntos FROM posiciones WHERE torneo_id = $torneo_id AND zona_id = $zona_id AND categoria_id IN ($catStr) AND equipo_id IN ($eqL, $eqV)");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $puntos[(int) $row['categoria_id']][(int) $row['equipo_id']] = (int) $row['puntos'];
        }
    }

    $dto = [];
    $r2 = $db->query("SELECT categoria_id, equipo_id, COALESCE(SUM(puntos_descuento),0) AS d FROM descuentos WHERE torneo_id=$torneo_id AND zona_id=$zona_id AND tipo='categoria' AND categoria_id IN ($catStr) AND equipo_id IN ($eqL, $eqV) GROUP BY categoria_id, equipo_id");
    if ($r2) {
        while ($row = $r2->fetch_assoc()) {
            $dto[(int) $row['categoria_id']][(int) $row['equipo_id']] = (int) $row['d'];
        }
    }

    $net = static function (int $cid, int $eq) use ($puntos, $dto): int {
        $p = $puntos[$cid][$eq] ?? 0;
        $d = $dto[$cid][$eq] ?? 0;

        return $p - $d;
    };

    $sumNet = static function (array $ids, int $eq) use ($net): int {
        $s = 0;
        foreach ($ids as $cid) {
            $s += $net((int) $cid, $eq);
        }

        return $s;
    };

    $cmp = static function (int $a, int $b): array {
        if ($a > $b) {
            return ['bg-success text-white', 'bg-danger text-white'];
        }
        if ($a < $b) {
            return ['bg-danger text-white', 'bg-success text-white'];
        }

        return ['bg-warning text-dark', 'bg-warning text-dark'];
    };

    $headers = [];
    $headers[] = ['label' => 'Equipo', 'col_pts' => false];
    $headers[] = ['label' => 'PTS', 'col_pts' => true];
    foreach ($cats_primera as $cat) {
        $nombreCat = (string) $cat['nombre'];
        $hCat = ['label' => fadi_sinoptico_anio_encabezado($nombreCat), 'col_pts' => false];
        if (preg_match('/^\d{4}$/', $nombreCat)) {
            $hCat['title'] = 'Categoría ' . $nombreCat;
        }
        $headers[] = $hCat;
    }
    if ($es_municipios) {
        $headers[] = ['label' => 'PASÓ:', 'col_pts' => false];
    } else {
        $headers[] = ['label' => 'PTS', 'col_pts' => true];
        foreach ($cats_segunda as $cat) {
            $nombreCat = (string) $cat['nombre'];
            $hCat = ['label' => fadi_sinoptico_anio_encabezado($nombreCat), 'col_pts' => false];
            if (preg_match('/^\d{4}$/', $nombreCat)) {
                $hCat['title'] = 'Categoría ' . $nombreCat;
            }
            $headers[] = $hCat;
        }
    }

    $cols = [];
    $cols[] = ['cmp' => false, 'tipo' => 'nombre'];
    $pts1L = $sumNet($ids_pts_primera, $eqL);
    $pts1V = $sumNet($ids_pts_primera, $eqV);
    $cols[] = ['cmp' => true, 'tipo' => 'int', 'l' => $pts1L, 'v' => $pts1V];
    foreach ($cats_primera as $cat) {
        $cid = (int) $cat['id'];
        $cols[] = ['cmp' => true, 'tipo' => 'int', 'l' => $net($cid, $eqL), 'v' => $net($cid, $eqV)];
    }
    if ($es_municipios) {
        $cols[] = ['cmp' => false, 'tipo' => 'paso'];
    } else {
        $pts2L = $sumNet($ids_pts_segunda, $eqL);
        $pts2V = $sumNet($ids_pts_segunda, $eqV);
        $cols[] = ['cmp' => true, 'tipo' => 'int', 'l' => $pts2L, 'v' => $pts2V];
        foreach ($cats_segunda as $cat) {
            $cid = (int) $cat['id'];
            $cols[] = ['cmp' => true, 'tipo' => 'int', 'l' => $net($cid, $eqL), 'v' => $net($cid, $eqV)];
        }
    }

    $local = [];
    $visitante = [];
    foreach ($cols as $col) {
        if ($col['tipo'] === 'nombre') {
            $local[] = ['text' => $nombre_local, 'cls' => 'fw-bold text-dark text-start'];
            $visitante[] = ['text' => $nombre_visitante, 'cls' => 'fw-bold text-dark text-start'];
            continue;
        }
        if ($col['tipo'] === 'paso') {
            $local[] = ['text' => '—', 'cls' => 'text-center fw-bold text-muted'];
            $visitante[] = ['text' => '—', 'cls' => 'text-center fw-bold text-muted'];
            continue;
        }
        $a = (int) $col['l'];
        $b = (int) $col['v'];
        if (!empty($col['cmp'])) {
            [$cL, $cV] = $cmp($a, $b);
            $local[] = ['text' => (string) $a, 'cls' => 'text-center fw-bold ' . $cL];
            $visitante[] = ['text' => (string) $b, 'cls' => 'text-center fw-bold ' . $cV];
        }
    }

    return [
        'headers' => $headers,
        'local' => $local,
        'visitante' => $visitante,
        'pts_primera_local' => $pts1L,
        'pts_primera_visitante' => $pts1V,
    ];
}
