-- =============================================================================
-- Backfill: volcar planillas ya guardadas (planilla_linea) a planilla_incidencia_detalle
-- =============================================================================
-- Requisito: haber ejecutado antes planilla_incidencias_migracion.sql (tabla + partido_id).
--
-- Qué hace:
--   1) Borra solo filas con origen = 'planilla' (no toca futuras sanciones de tribunal).
--   2) Inserta de nuevo goles, mano, amarillas y rojas desde planilla_linea + cabecera de planilla.
--
-- Es idempotente: podés ejecutarlo varias veces (p. ej. después de corregir partido_id o fechas).
-- =============================================================================

DELETE FROM planilla_incidencia_detalle WHERE origen = 'planilla';

-- Goles
INSERT INTO planilla_incidencia_detalle (
    torneo_id, partido_id, planilla_partido_id, fecha_partido, numero_fecha, zona_id,
    categoria_id, fichaje_id, persona_id, club_id, tipo, cantidad, origen
)
SELECT
    pp.torneo_id,
    pp.partido_id,
    pp.id,
    COALESCE(DATE(ff.fecha_partido), pp.fecha_partido),
    ff.numero_fecha,
    p.zona_id,
    pp.categoria_id,
    pl.fichaje_id,
    f.persona_id,
    f.club_id,
    'gol',
    pl.goles,
    'planilla'
FROM planilla_linea pl
INNER JOIN planilla_partido pp ON pp.id = pl.planilla_partido_id
INNER JOIN fichajes_torneo f ON f.id = pl.fichaje_id AND f.persona_id IS NOT NULL AND f.persona_id > 0
LEFT JOIN partidos p ON p.id = pp.partido_id
LEFT JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
WHERE pl.goles > 0;

-- Goles de mano
INSERT INTO planilla_incidencia_detalle (
    torneo_id, partido_id, planilla_partido_id, fecha_partido, numero_fecha, zona_id,
    categoria_id, fichaje_id, persona_id, club_id, tipo, cantidad, origen
)
SELECT
    pp.torneo_id,
    pp.partido_id,
    pp.id,
    COALESCE(DATE(ff.fecha_partido), pp.fecha_partido),
    ff.numero_fecha,
    p.zona_id,
    pp.categoria_id,
    pl.fichaje_id,
    f.persona_id,
    f.club_id,
    'gol_mano',
    pl.mano,
    'planilla'
FROM planilla_linea pl
INNER JOIN planilla_partido pp ON pp.id = pl.planilla_partido_id
INNER JOIN fichajes_torneo f ON f.id = pl.fichaje_id AND f.persona_id IS NOT NULL AND f.persona_id > 0
LEFT JOIN partidos p ON p.id = pp.partido_id
LEFT JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
WHERE pl.mano > 0;

-- Amarillas
INSERT INTO planilla_incidencia_detalle (
    torneo_id, partido_id, planilla_partido_id, fecha_partido, numero_fecha, zona_id,
    categoria_id, fichaje_id, persona_id, club_id, tipo, cantidad, origen
)
SELECT
    pp.torneo_id,
    pp.partido_id,
    pp.id,
    COALESCE(DATE(ff.fecha_partido), pp.fecha_partido),
    ff.numero_fecha,
    p.zona_id,
    pp.categoria_id,
    pl.fichaje_id,
    f.persona_id,
    f.club_id,
    'amarilla',
    pl.amarillas,
    'planilla'
FROM planilla_linea pl
INNER JOIN planilla_partido pp ON pp.id = pl.planilla_partido_id
INNER JOIN fichajes_torneo f ON f.id = pl.fichaje_id AND f.persona_id IS NOT NULL AND f.persona_id > 0
LEFT JOIN partidos p ON p.id = pp.partido_id
LEFT JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
WHERE pl.amarillas > 0;

-- Roja (0/1 en planilla_linea → una fila cantidad 1)
INSERT INTO planilla_incidencia_detalle (
    torneo_id, partido_id, planilla_partido_id, fecha_partido, numero_fecha, zona_id,
    categoria_id, fichaje_id, persona_id, club_id, tipo, cantidad, origen
)
SELECT
    pp.torneo_id,
    pp.partido_id,
    pp.id,
    COALESCE(DATE(ff.fecha_partido), pp.fecha_partido),
    ff.numero_fecha,
    p.zona_id,
    pp.categoria_id,
    pl.fichaje_id,
    f.persona_id,
    f.club_id,
    'roja',
    1,
    'planilla'
FROM planilla_linea pl
INNER JOIN planilla_partido pp ON pp.id = pl.planilla_partido_id
INNER JOIN fichajes_torneo f ON f.id = pl.fichaje_id AND f.persona_id IS NOT NULL AND f.persona_id > 0
LEFT JOIN partidos p ON p.id = pp.partido_id
LEFT JOIN fechas_fixture ff ON p.fecha_fixture_id = ff.id
WHERE pl.roja > 0;

-- Verificación rápida (opcional: descomentar)
-- SELECT tipo, COUNT(*) AS filas, SUM(cantidad) AS unidades FROM planilla_incidencia_detalle WHERE origen = 'planilla' GROUP BY tipo;
