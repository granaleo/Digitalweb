-- Ligas de árbitros (equivalente a "club" para el fichaje de árbitros por torneo)
CREATE TABLE IF NOT EXISTS ligas_arbitros (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Columna liga_arbitro_id en fichajes_torneo (para funcion = 'arbitro').
-- Si la columna ya existe, comentar la línea ADD COLUMN y la ADD CONSTRAINT.
ALTER TABLE fichajes_torneo
    ADD COLUMN liga_arbitro_id INT NULL AFTER club_id;

ALTER TABLE fichajes_torneo
    ADD CONSTRAINT fk_fichaje_liga_arbitro
        FOREIGN KEY (liga_arbitro_id) REFERENCES ligas_arbitros(id) ON DELETE SET NULL;

CREATE INDEX idx_liga_arbitro ON fichajes_torneo(liga_arbitro_id);
