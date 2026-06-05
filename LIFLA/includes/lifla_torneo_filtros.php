<?php

declare(strict_types=1);

/**
 * Parsea torneo / zona / categoría / fecha desde GET.
 * Requiere $liflaPaginaFiltros = 'tablas.php' | 'fixtures.php'
 *
 * @return array<string, mixed>
 */
function lifla_parse_filtros_torneo(string $pagina): array
{
    $torneoId = isset($_GET['torneo']) ? (string) $_GET['torneo'] : 'masculino';
    if (!in_array($torneoId, ['masculino', 'femenino'], true)) {
        $torneoId = 'masculino';
    }

    $config = lifla_torneo_config($torneoId);
    if ($config === null) {
        http_response_code(404);
        exit('Torneo no encontrado');
    }

    $zonas = $config['zonas'];
    $categorias = $config['categorias'];
    $esMasculino = $torneoId === 'masculino';

    $zonaId = isset($_GET['zona']) ? (string) $_GET['zona'] : '';
    $catId = isset($_GET['cat']) ? (string) $_GET['cat'] : '';
    $fecha = isset($_GET['fecha']) ? (int) $_GET['fecha'] : 8;

    $zonaIds = array_column($zonas, 'id');
    if ($zonaId === '' || !in_array($zonaId, $zonaIds, true)) {
        $zonaId = (string) $zonas[0]['id'];
    }

    $catIds = array_column($categorias, 'id');
    if ($catId === '' || !in_array($catId, $catIds, true)) {
        if ($pagina === 'fixtures.php') {
            $catId = $esMasculino ? '6ta' : 'primera';
        } else {
            $catId = 'general';
        }
    }

    $maxFecha = 14;
    if ($fecha < 1) {
        $fecha = 1;
    }
    if ($fecha > $maxFecha) {
        $fecha = $maxFecha;
    }

    $zonaActual = null;
    foreach ($zonas as $z) {
        if ($z['id'] === $zonaId) {
            $zonaActual = $z;
            break;
        }
    }

    $catActual = null;
    foreach ($categorias as $c) {
        if ($c['id'] === $catId) {
            $catActual = $c;
            break;
        }
    }

    $equipos = (int) ($zonaActual['equipos'] ?? 12);

    $buildUrl = static function (?string $torneo = null, ?string $zona = null, ?string $cat = null, ?int $fechaParam = null)
        use ($pagina, $torneoId, $zonaId, $catId, $fecha): string {
        $params = [
            'torneo' => $torneo ?? $torneoId,
            'zona' => $zona ?? $zonaId,
            'cat' => $cat ?? $catId,
        ];
        if ($pagina === 'fixtures.php') {
            $params['fecha'] = $fechaParam ?? $fecha;
        }
        return $pagina . '?' . http_build_query($params);
    };

    return [
        'torneoId' => $torneoId,
        'config' => $config,
        'zonas' => $zonas,
        'categorias' => $categorias,
        'esMasculino' => $esMasculino,
        'zonaId' => $zonaId,
        'catId' => $catId,
        'fecha' => $fecha,
        'maxFecha' => $maxFecha,
        'zonaActual' => $zonaActual,
        'catActual' => $catActual,
        'equipos' => $equipos,
        'buildUrl' => $buildUrl,
    ];
}

/**
 * Categorías seleccionables en fixture (sin tabla general).
 *
 * @param list<array<string, mixed>> $categorias
 * @return list<array<string, mixed>>
 */
function lifla_categorias_fixture(array $categorias): array
{
    return array_values(array_filter($categorias, static function (array $c): bool {
        return empty($c['general']);
    }));
}
