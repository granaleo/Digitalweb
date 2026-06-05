-- Detalle de incidencias por planilla (gol, mano, amarilla, roja) + vínculo planilla_partido.partido_id.
-- Ejecutar en la base de datos (phpMyAdmin o mysql CLI) después de las migraciones de planilla existentes.
--
-- Efecto:
-- 1) planilla_partido.partido_id → un partido del fixture por planilla (consultas por fecha/jornada).
-- 2) Se reemplaza UNIQUE (torneo, categoría, clubes) por UNIQUE(partido_id) con NULL permitidos en legados.
-- 3) planilla_incidencia_detalle: filas regeneradas desde planilla_linea al guardar (origen='planilla').
--
-- Nota backfill: si el mismo cruce repite en el torneo, partido_id se asigna al partido con id más alto
-- (heurística); revisar a mano si hiciera falta.

DELIMITER $$

DROP PROCEDURE IF EXISTS migracion_planilla_incidencias$$

CREATE PROCEDURE migracion_planilla_incidencias()
BEGIN
    -- Columna partido_id
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'partido_id'
    ) THEN
        ALTER TABLE planilla_partido
            ADD COLUMN partido_id INT NULL COMMENT 'FK partidos: una planilla por partido/categoría'
            AFTER club_visitante_id;
    END IF;

    -- Backfill partido_id (misma heurística MAX(id) por cruce que listados legacy)
    UPDATE planilla_partido pp
    INNER JOIN (
        SELECT MAX(p.id) AS pid, p.torneo_id, p.categoria_id, el.club_id AS loc, ev.club_id AS vis
        FROM partidos p
        INNER JOIN equipos_torneo el ON p.equipo_local_id = el.id
        INNER JOIN equipos_torneo ev ON p.equipo_visitante_id = ev.id
        GROUP BY p.torneo_id, p.categoria_id, el.club_id, ev.club_id
    ) m ON m.torneo_id = pp.torneo_id AND m.categoria_id = pp.categoria_id
        AND m.loc = pp.club_local_id AND m.vis = pp.club_visitante_id
    SET pp.partido_id = m.pid
    WHERE pp.partido_id IS NULL;

    -- Índice y FK partido
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND INDEX_NAME = 'idx_planilla_partido_id'
    ) THEN
        ALTER TABLE planilla_partido ADD INDEX idx_planilla_partido_id (partido_id);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido'
          AND CONSTRAINT_NAME = 'fk_planilla_partido_partido'
    ) THEN
        ALTER TABLE planilla_partido
            ADD CONSTRAINT fk_planilla_partido_partido
            FOREIGN KEY (partido_id) REFERENCES partidos(id) ON DELETE SET NULL;
    END IF;

    -- Quitar UNIQUE antiguo; nueva unicidad por partido cuando está informado
    IF EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND INDEX_NAME = 'uk_planilla'
    ) THEN
        ALTER TABLE planilla_partido DROP INDEX uk_planilla;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND INDEX_NAME = 'uk_planilla_partido'
    ) THEN
        ALTER TABLE planilla_partido ADD UNIQUE KEY uk_planilla_partido (partido_id);
    END IF;

    -- Tabla detalle incidencias
    IF NOT EXISTS (
        SELECT 1 FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_incidencia_detalle'
    ) THEN
        CREATE TABLE planilla_incidencia_detalle (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            torneo_id INT NOT NULL,
            partido_id INT NULL,
            planilla_partido_id INT UNSIGNED NOT NULL,
            fecha_partido DATE NULL,
            numero_fecha SMALLINT UNSIGNED NULL,
            zona_id INT NULL,
            categoria_id INT NOT NULL,
            fichaje_id INT NOT NULL,
            persona_id INT NOT NULL,
            club_id INT NULL,
            tipo VARCHAR(40) NOT NULL COMMENT 'gol, gol_mano, amarilla, roja; tribunal: tipos futuros',
            cantidad TINYINT UNSIGNED NOT NULL DEFAULT 1,
            origen VARCHAR(32) NOT NULL DEFAULT 'planilla' COMMENT 'planilla | tribunal | admin',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_inc_torneo_persona_tipo (torneo_id, persona_id, tipo),
            KEY idx_inc_torneo_fichaje (torneo_id, fichaje_id),
            KEY idx_inc_partido (partido_id),
            KEY idx_inc_planilla (planilla_partido_id),
            KEY idx_inc_fecha (fecha_partido),
            KEY idx_inc_origen (origen),
            CONSTRAINT fk_inc_planilla FOREIGN KEY (planilla_partido_id) REFERENCES planilla_partido(id) ON DELETE CASCADE,
            CONSTRAINT fk_inc_partido FOREIGN KEY (partido_id) REFERENCES partidos(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    END IF;
END$$

DELIMITER ;

CALL migracion_planilla_incidencias();
DROP PROCEDURE IF EXISTS migracion_planilla_incidencias;

-- Planillas ya guardadas antes de esta migración: ejecutá una vez
--   planilla_incidencias_backfill_desde_guardadas.sql
-- para llenar planilla_incidencia_detalle sin volver a cargar datos a mano.
