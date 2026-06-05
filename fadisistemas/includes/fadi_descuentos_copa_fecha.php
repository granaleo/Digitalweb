<?php
/**
 * “COPA” en descuentos: una fila extra en fechas_fixture (sin partidos).
 * Número de jornada reservado para no chocar con el fixture (1…N).
 */
function fadi_descuentos_numero_fecha_copa(): int
{
    return 9000;
}

function fadi_descuentos_numero_es_copa_fecha(int $numeroFecha): bool
{
    return $numeroFecha === fadi_descuentos_numero_fecha_copa();
}

/** Etiqueta en listados y filtros (ej. COPA o F12). */
function fadi_descuentos_etiqueta_numero_fecha(int $numeroFecha): string
{
    return fadi_descuentos_numero_es_copa_fecha($numeroFecha) ? 'COPA' : ('F' . $numeroFecha);
}

/**
 * Garantiza una fila fechas_fixture por zona para asociar descuentos a “COPA”.
 *
 * @param object $db Database (mysqli)
 */
function fadi_descuentos_ensure_fila_copa($db, int $torneoId, int $zonaId): void
{
    $torneoId = (int) $torneoId;
    $zonaId = (int) $zonaId;
    if ($torneoId < 1 || $zonaId < 1) {
        return;
    }
    $n = (int) fadi_descuentos_numero_fecha_copa();
    $chk = $db->query("SELECT id FROM fechas_fixture WHERE torneo_id = $torneoId AND zona_id = $zonaId AND numero_fecha = $n LIMIT 1");
    if ($chk && $chk->num_rows > 0) {
        return;
    }
    $db->query("INSERT INTO fechas_fixture (torneo_id, zona_id, numero_fecha, fecha_partido, activa) VALUES ($torneoId, $zonaId, $n, NULL, 1)");
}
