-- Informes de jornada cargados por árbitros (un registro por cruce y persona árbitro).
-- Ejecutar una vez en la base si no usás database_completo.sql actualizado.

CREATE TABLE IF NOT EXISTS informes_jornadas_arbitro (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    zona_id INT NOT NULL,
    fecha_fixture_id INT NOT NULL,
    numero_fecha INT NOT NULL,
    equipo_local_id INT NOT NULL,
    equipo_visitante_id INT NOT NULL,
    arbitro_persona_id INT NOT NULL,
    fecha_juego DATE NULL,
    informe_resumen TEXT NULL,
    expulsados_jugadores TEXT NULL,
    expulsados_publico TEXT NULL,
    expulsados_delegados TEXT NULL,
    expulsados_representantes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inf_arb_cruce (torneo_id, zona_id, fecha_fixture_id, equipo_local_id, equipo_visitante_id, arbitro_persona_id),
    INDEX idx_inf_arb_torneo_zona_fecha (torneo_id, zona_id, numero_fecha),
    INDEX idx_inf_arb_persona (arbitro_persona_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
