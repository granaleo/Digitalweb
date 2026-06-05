<?php
/**
 * Colores de división (A–E) alineados con asignación de árbitros y export Excel FADI.
 */
declare(strict_types=1);

/** @return array<string, string> letra => RGB sin # */
function fadi_division_colores_fondo_map(): array
{
    return [
        'A' => 'E53935',
        'B' => '039BE5',
        'C' => '43A047',
        'D' => 'FB8C00',
        'E' => '8E24AA',
    ];
}

/** @return ?string letra A–E si aplica color de división, null en caso contrario */
function fadi_division_letra_para_color(string $zona_nombre): ?string
{
    $map = fadi_division_colores_fondo_map();
    $div_txt = strtoupper(trim($zona_nombre));
    if ($div_txt === '' || $div_txt === '—') {
        return null;
    }
    if (isset($map[$div_txt])) {
        return $div_txt;
    }
    if (preg_match('/([ABCDE])\b/u', $div_txt, $m)) {
        return $m[1];
    }
    $ascii_alnum = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $div_txt));
    if ($ascii_alnum !== '' && preg_match('/([ABCDE])$/', $ascii_alnum, $m2)) {
        return $m2[1];
    }
    foreach (preg_split('//u', $div_txt, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        if (isset($map[$ch])) {
            return $ch;
        }
    }

    return null;
}

/**
 * Atributo style para celda o etiqueta de división (vacío si no hay tono A–E).
 * Mismo criterio que asignacion_arbitros_html_style_attr_div_td.
 */
function fadi_division_style_attr_td(string $zona_nombre): string
{
    $letra = fadi_division_letra_para_color($zona_nombre);
    if ($letra === null) {
        return '';
    }
    $map = fadi_division_colores_fondo_map();
    $bg_enc = htmlspecialchars($map[$letra], ENT_QUOTES, 'UTF-8');

    /* box-shadow:none: ayuda en <td>; en tablas Bootstrap el inset puede seguir tapando el fondo del td. */
    return ' style="background-color:#' . $bg_enc . ' !important;color:#FFFFFF !important;box-shadow:none !important;"';
}

/** ¿Hay color de división (A–E) para esta zona? */
function fadi_division_tiene_tono(string $zona_nombre, string $zona_corta_fallback = ''): bool
{
    if (fadi_division_letra_para_color($zona_nombre) !== null) {
        return true;
    }

    return $zona_corta_fallback !== '' && fadi_division_letra_para_color($zona_corta_fallback) !== null;
}

/**
 * Contenido HTML de celda Div.: span con fondo si aplica, o solo texto escapado.
 * El span se pinta por encima del box-shadow inset de Bootstrap en .table.
 */
function fadi_division_html_celda_div(string $zona_nombre, string $zona_corta_fallback, string $texto_mostrado): string
{
    $letra = fadi_division_letra_para_color($zona_nombre);
    if ($letra === null && $zona_corta_fallback !== '') {
        $letra = fadi_division_letra_para_color($zona_corta_fallback);
    }
    $te = htmlspecialchars($texto_mostrado, ENT_QUOTES, 'UTF-8');
    if ($letra === null) {
        return $te;
    }
    $map = fadi_division_colores_fondo_map();
    $bg_enc = htmlspecialchars($map[$letra], ENT_QUOTES, 'UTF-8');

    return '<span class="fadi-division-celda-tono" style="background-color:#' . $bg_enc . ';color:#fff;">' . $te . '</span>';
}
