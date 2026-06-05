-- =============================================================================
-- partidos.arbitro_persona_id — designa qué persona (árbitro) ve ese partido
-- en Planilla de juego. Ejecutar una vez en la BD (phpMyAdmin).
-- Si "Duplicate column name", la columna ya existe: ignorar.
-- =============================================================================

SET NAMES utf8mb4;

ALTER TABLE partidos
    ADD COLUMN arbitro_persona_id INT NULL
    COMMENT 'Persona árbitro asignada (acceso app planilla)'
    AFTER observaciones;

CREATE INDEX idx_partidos_arbitro_persona ON partidos (arbitro_persona_id);

-- Opcional (recomendado si personas.id existe):
-- ALTER TABLE partidos ADD CONSTRAINT fk_partidos_arbitro_persona
--   FOREIGN KEY (arbitro_persona_id) REFERENCES personas(id) ON DELETE SET NULL;
