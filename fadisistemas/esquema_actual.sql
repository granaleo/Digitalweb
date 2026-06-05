-- =============================================================================
-- Exportar esquema actual (solo estructura: tablas y columnas)
-- =============================================================================
-- Ejecutá este SELECT en producción (o en local) y guardá el resultado.
-- Podés comparar con el de otro entorno para ver si faltan tablas o columnas.
-- No modifica nada; solo lectura sobre INFORMATION_SCHEMA.
-- =============================================================================

SELECT
    TABLE_NAME AS tabla,
    COLUMN_NAME AS columna,
    COLUMN_TYPE AS tipo,
    IS_NULLABLE AS nullable,
    COLUMN_DEFAULT AS defecto
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'torneos', 'categorias', 'clubes', 'zonas_torneo', 'equipos_torneo',
    'fechas_fixture', 'partidos', 'personas', 'fichajes_torneo', 'usuarios',
    'informes_jornadas', 'planilla_partido', 'planilla_linea', 'planilla_excluidos',
    'ligas_arbitros', 'accesos_delegados', 'usuario_permisos'
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;
