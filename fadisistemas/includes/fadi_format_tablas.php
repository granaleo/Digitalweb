<?php
/**
 * Formato de columna "Dto" en tablas de posiciones y listados.
 * 0 → guión; distinto de 0 → siempre número negativo (el descuento se guarda como positivo en BD).
 */
function fadi_format_dto_tabla($dto): string
{
    $d = (int) $dto;
    if ($d === 0) {
        return '-';
    }

    return (string) (-abs($d));
}

/**
 * Encabezado de columna en tablas sinópticas (fixture / resultados): año 4 cifras → dos últimas (ej. 2016 → 16).
 */
function fadi_sinoptico_anio_encabezado(string $label): string
{
    if (preg_match('/^\d{4}$/', $label)) {
        return substr($label, -2);
    }

    return $label;
}
