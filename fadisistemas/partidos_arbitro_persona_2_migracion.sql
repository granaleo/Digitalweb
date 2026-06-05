-- Segundo árbitro por partido (designación doble).
-- Requiere que exista partidos.arbitro_persona_id (partidos_arbitro_persona_migracion.sql).
-- Si "Duplicate column name", la columna ya existe.

SET NAMES utf8mb4;

ALTER TABLE partidos
    ADD COLUMN arbitro_persona_id_2 INT NULL
    COMMENT 'Segunda persona árbitro designada'
    AFTER arbitro_persona_id;

CREATE INDEX idx_partidos_arbitro_persona_2 ON partidos (arbitro_persona_id_2);
