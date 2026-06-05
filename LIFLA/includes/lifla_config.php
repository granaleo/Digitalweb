<?php

declare(strict_types=1);

const LIFLA_SITE_NAME = 'L.I.F.LA';

/** @return array<string, mixed> */
function lifla_torneo_config(string $torneo): ?array
{
    static $cfg = [
        'femenino' => [
            'id' => 'femenino',
            'nombre' => 'Torneo Femenino',
            'icono' => '♀',
            'zonas' => [
                ['id' => 'a', 'nombre' => 'Zona A', 'equipos' => 15],
            ],
            'categorias' => [
                ['id' => 'general', 'nombre' => 'Tabla General', 'general' => true],
                ['id' => '9na', 'nombre' => '9na'],
                ['id' => '8va', 'nombre' => '8va'],
                ['id' => '7ma', 'nombre' => '7ma'],
                ['id' => '6ta', 'nombre' => '6ta'],
                ['id' => '5ta', 'nombre' => '5ta'],
                ['id' => '4ta', 'nombre' => '4ta'],
                ['id' => '3ra', 'nombre' => '3ra'],
                ['id' => 'reserva', 'nombre' => 'Reserva'],
                ['id' => 'primera', 'nombre' => 'Primera'],
                ['id' => 'mas30', 'nombre' => '+30'],
                ['id' => 'mas35', 'nombre' => '+35'],
            ],
        ],
        'masculino' => [
            'id' => 'masculino',
            'nombre' => 'Torneo Masculino',
            'icono' => '♂',
            'zonas' => [
                ['id' => 'a', 'nombre' => 'Zona A', 'equipos' => 12],
                ['id' => 'b', 'nombre' => 'Zona B', 'equipos' => 12],
                ['id' => 'c', 'nombre' => 'Zona C', 'equipos' => 12],
                ['id' => 'd', 'nombre' => 'Zona D', 'equipos' => 12],
            ],
            'categorias' => [
                ['id' => 'general', 'nombre' => 'Tabla General', 'general' => true],
                ['id' => '6ta', 'nombre' => '6ta'],
                ['id' => '5ta', 'nombre' => '5ta'],
                ['id' => '4ta', 'nombre' => '4ta'],
                ['id' => '3ra', 'nombre' => '3ra'],
                ['id' => 'reserva', 'nombre' => 'Reserva'],
                ['id' => '1ra', 'nombre' => '1ra'],
                ['id' => 'mas38', 'nombre' => '+38'],
                ['id' => 'reserva_fem', 'nombre' => 'Reserva femenina'],
                ['id' => '1ra_fem', 'nombre' => '1ra femenina'],
                ['id' => 'mas32', 'nombre' => '+32'],
            ],
        ],
    ];

    return $cfg[$torneo] ?? null;
}

/** @return list<string> */
function lifla_nombres_equipos_demo(int $cantidad, string $torneo, string $zona): array
{
    $bases = [
        'Atlético', 'Sportivo', 'Deportivo', 'Unión', 'Defensores', 'Estrella',
        'Racing', 'San Martín', 'Villa', 'Ferro', 'Juventud', 'Central',
        'Progreso', 'Los Pinos', 'Barrio', 'Lanús', 'Sur', 'Norte',
    ];
    $sufijos = ['FC', 'SC', 'Club', ''];

    $out = [];
    $seed = crc32($torneo . '|' . $zona);
    for ($i = 0; $i < $cantidad; $i++) {
        $b = $bases[($seed + $i * 3) % count($bases)];
        $s = $sufijos[($seed + $i) % count($sufijos)];
        $nombre = trim($b . ' ' . ($s !== '' ? $s : chr(65 + ($i % 26))));
        if ($i >= count($bases)) {
            $nombre = $b . ' ' . ($i + 1);
        }
        $out[] = $nombre;
    }

    return $out;
}

/**
 * Categorías que suman en la tabla general (sin la fila "general").
 *
 * @return list<string>
 */
function lifla_categorias_para_suma(string $torneo): array
{
    $config = lifla_torneo_config($torneo);
    if ($config === null) {
        return [];
    }
    $out = [];
    foreach ($config['categorias'] as $c) {
        if (empty($c['general'])) {
            $out[] = (string) $c['id'];
        }
    }
    return $out;
}

/**
 * @return list<array{posicion:int,equipo_nombre:string,puntos_net:int,partidos_jugados:int,partidos_ganados:int,partidos_empatados:int,partidos_perdidos:int,dto:int}>
 */
function lifla_demo_tabla_categoria(string $torneo, string $zonaId, string $categoriaId, int $equipos): array
{
    $nombres = lifla_nombres_equipos_demo($equipos, $torneo, $zonaId);
    $rows = [];
    $seed = crc32($torneo . '|' . $zonaId . '|' . $categoriaId);

    foreach ($nombres as $i => $nombre) {
        $pj = 6 + (($seed + $i) % 4);
        $pg = max(0, (int) (5 - ($i % 5) + (($seed >> $i) & 1)));
        $pp = max(0, (int) (($i % 3)));
        $pe = max(0, $pj - $pg - $pp);
        if ($pe < 0) {
            $pe = 0;
            $pp = max(0, $pj - $pg);
        }
        $pts = $pg * 2 + $pe;
        $dto = ($pp * 2) - (($seed + $i * 7) % 5);

        $rows[] = [
            'posicion' => 0,
            'equipo_nombre' => $nombre,
            'puntos_net' => $pts,
            'partidos_jugados' => $pj,
            'partidos_ganados' => $pg,
            'partidos_empatados' => $pe,
            'partidos_perdidos' => $pp,
            'dto' => $dto,
        ];
    }

    return lifla_ordenar_tabla($rows);
}

/**
 * Tabla general: suma de todas las categorías del torneo en la zona elegida.
 *
 * @return list<array{posicion:int,equipo_nombre:string,puntos_net:int,partidos_jugados:int,partidos_ganados:int,partidos_empatados:int,partidos_perdidos:int,dto:int}>
 */
function lifla_demo_tabla_general(string $torneo, string $zonaId, int $equipos): array
{
    $nombres = lifla_nombres_equipos_demo($equipos, $torneo, $zonaId);
    $acum = [];
    foreach ($nombres as $nombre) {
        $acum[$nombre] = [
            'posicion' => 0,
            'equipo_nombre' => $nombre,
            'puntos_net' => 0,
            'partidos_jugados' => 0,
            'partidos_ganados' => 0,
            'partidos_empatados' => 0,
            'partidos_perdidos' => 0,
            'dto' => 0,
        ];
    }

    foreach (lifla_categorias_para_suma($torneo) as $catId) {
        foreach (lifla_demo_tabla_categoria($torneo, $zonaId, $catId, $equipos) as $row) {
            $n = $row['equipo_nombre'];
            if (!isset($acum[$n])) {
                continue;
            }
            $acum[$n]['puntos_net'] += $row['puntos_net'];
            $acum[$n]['partidos_jugados'] += $row['partidos_jugados'];
            $acum[$n]['partidos_ganados'] += $row['partidos_ganados'];
            $acum[$n]['partidos_empatados'] += $row['partidos_empatados'];
            $acum[$n]['partidos_perdidos'] += $row['partidos_perdidos'];
            $acum[$n]['dto'] += $row['dto'];
        }
    }

    return lifla_ordenar_tabla(array_values($acum));
}

/**
 * @param list<array{posicion:int,equipo_nombre:string,puntos_net:int,partidos_jugados:int,partidos_ganados:int,partidos_empatados:int,partidos_perdidos:int,dto:int}> $rows
 * @return list<array{posicion:int,equipo_nombre:string,puntos_net:int,partidos_jugados:int,partidos_ganados:int,partidos_empatados:int,partidos_perdidos:int,dto:int}>
 */
function lifla_ordenar_tabla(array $rows): array
{
    usort($rows, static function (array $a, array $b): int {
        if ($a['puntos_net'] !== $b['puntos_net']) {
            return $b['puntos_net'] <=> $a['puntos_net'];
        }
        if ($a['dto'] !== $b['dto']) {
            return $b['dto'] <=> $a['dto'];
        }
        return strcmp($a['equipo_nombre'], $b['equipo_nombre']);
    });

    foreach ($rows as $idx => &$row) {
        $row['posicion'] = $idx + 1;
    }
    unset($row);

    return $rows;
}

/**
 * Tabla demo determinística según torneo / zona / categoría.
 *
 * @return list<array{posicion:int,equipo_nombre:string,puntos_net:int,partidos_jugados:int,partidos_ganados:int,partidos_empatados:int,partidos_perdidos:int,dto:int}>
 */
function lifla_demo_tabla(string $torneo, string $zonaId, string $categoriaId, int $equipos): array
{
    if ($categoriaId === 'general') {
        return lifla_demo_tabla_general($torneo, $zonaId, $equipos);
    }

    return lifla_demo_tabla_categoria($torneo, $zonaId, $categoriaId, $equipos);
}

function lifla_esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function lifla_logo_url(): string
{
    static $url = null;
    if ($url !== null) {
        return $url;
    }
    $candidates = ['logo_lifla.jpg', 'logo_lifla.png', 'logo-lifla.png', 'logo-lifla.jpg', 'logo-lifla.svg'];
    $url = 'assets/images/logo_lifla.jpg';
    foreach ($candidates as $file) {
        if (is_file(__DIR__ . '/../assets/images/' . $file)) {
            $url = 'assets/images/' . $file;
            break;
        }
    }
    return $url;
}

function lifla_format_dto(int $dto): string
{
    if ($dto > 0) {
        return '+' . $dto;
    }
    return (string) $dto;
}

const LIFLA_FIXTURE_MAX_FECHA = 14;

/**
 * @return list<array{local:string,visitante:string,hora:string,cancha:string,libre:bool}>
 */
function lifla_demo_fixture(string $torneo, string $zonaId, string $categoriaId, int $fecha, int $equipos): array
{
    if ($categoriaId === 'general') {
        $cats = lifla_categorias_para_suma($torneo);
        $categoriaId = $cats[0] ?? '6ta';
    }

    $nombres = lifla_nombres_equipos_demo($equipos, $torneo, $zonaId);
    $n = count($nombres);
    if ($n < 2) {
        return [];
    }

    $seed = crc32($torneo . '|' . $zonaId . '|' . $categoriaId . '|' . $fecha);
    $partidos = [];
    $usados = [];

    for ($i = 0; $i < intdiv($n, 2); $i++) {
        $li = ($i * 2 + $fecha + ($seed % 3)) % $n;
        $vi = ($li + 1 + $i + ($fecha % max(1, $n - 1))) % $n;
        if ($vi === $li) {
            $vi = ($vi + 1) % $n;
        }

        $hora = sprintf('%02d:%02d', 9 + ($i % 9), ($seed + $i * 17) % 60);
        $partidos[] = [
            'local' => $nombres[$li],
            'visitante' => $nombres[$vi],
            'hora' => $hora,
            'cancha' => 'Cancha ' . (1 + ($i % 5)),
            'libre' => false,
        ];
        $usados[$li] = true;
        $usados[$vi] = true;
    }

    if ($n % 2 === 1) {
        for ($j = 0; $j < $n; $j++) {
            if (!isset($usados[$j])) {
                $partidos[] = [
                    'local' => $nombres[$j],
                    'visitante' => 'LIBRE',
                    'hora' => '—',
                    'cancha' => '—',
                    'libre' => true,
                ];
                break;
            }
        }
    }

    return $partidos;
}

/** @return list<array{nombre:string,torneo:string,zona:string}> */
function lifla_demo_clubes(): array
{
    $out = [];
    foreach (['masculino', 'femenino'] as $torneo) {
        $cfg = lifla_torneo_config($torneo);
        if ($cfg === null) {
            continue;
        }
        foreach ($cfg['zonas'] as $z) {
            $nombres = lifla_nombres_equipos_demo((int) $z['equipos'], $torneo, (string) $z['id']);
            foreach ($nombres as $nombre) {
                $key = $nombre . '|' . $torneo;
                if (!isset($out[$key])) {
                    $out[$key] = [
                        'nombre' => $nombre,
                        'torneo' => $torneo === 'masculino' ? 'Masculino' : 'Femenino',
                        'zona' => (string) $z['nombre'],
                    ];
                }
            }
        }
    }
    usort($out, static fn(array $a, array $b): int => strcmp($a['nombre'], $b['nombre']));
    return array_values($out);
}

