-- =============================================================================
-- Corrección: incidencias de OLIMPIA y SOL DE ORO con zona_id mal tomada del
-- partido enlazado (planilla con partido_id de otro cruce / otra división).
-- Asigna la zona del torneo cuyo nombre es B (o "División B").
-- Idempotente: re-ejecutar no cambia filas ya en B.
-- =============================================================================

UPDATE planilla_incidencia_detalle i
INNER JOIN clubes cc ON cc.id = i.club_id AND UPPER(TRIM(cc.nombre)) IN ('OLIMPIA', 'SOL DE ORO')
INNER JOIN (
    SELECT torneo_id, MIN(id) AS zona_b_id
    FROM zonas_torneo
    WHERE UPPER(TRIM(nombre)) IN ('B', 'DIVISION B', 'DIVISIÓN B')
    GROUP BY torneo_id
) zb ON zb.torneo_id = i.torneo_id
SET i.zona_id = zb.zona_b_id
WHERE i.origen = 'planilla'
  AND (i.zona_id IS NULL OR i.zona_id <> zb.zona_b_id);
