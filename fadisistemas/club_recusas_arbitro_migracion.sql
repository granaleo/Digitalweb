-- Recusas: un club indica que no acepta que un árbitro (persona) dirija sus partidos en ese torneo.
-- Ejecutar una vez en la base del proyecto.

CREATE TABLE IF NOT EXISTS club_recusas_arbitro (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    club_id INT NOT NULL,
    persona_id INT NOT NULL,
    motivo VARCHAR(500) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_torneo_club_arbitro (torneo_id, club_id, persona_id),
    INDEX idx_torneo_activo (torneo_id, activo),
    CONSTRAINT fk_recusa_torneo FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE CASCADE,
    CONSTRAINT fk_recusa_club FOREIGN KEY (club_id) REFERENCES clubes(id) ON DELETE CASCADE,
    CONSTRAINT fk_recusa_persona FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
