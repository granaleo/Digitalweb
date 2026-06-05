-- Criterios de desempate configurables por torneo (orden y tipo).
-- Ejecutar una vez en la base del sitio. Si la tabla ya existe, omitir o usar IF NOT EXISTS manualmente.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS torneos_desempate_criterios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    torneo_id INT NOT NULL,
    orden TINYINT UNSIGNED NOT NULL COMMENT '1 = primer criterio, 2 = segundo, ...',
    criterio VARCHAR(64) NOT NULL COMMENT 'Codigo: PUNTOS_NETOS, ENFRENTAMIENTO_DIRECTO, etc.',
    PRIMARY KEY (id),
    UNIQUE KEY uq_torneo_orden (torneo_id, orden),
    UNIQUE KEY uq_torneo_criterio (torneo_id, criterio),
    KEY idx_torneo (torneo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
