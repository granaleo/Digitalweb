-- Ejecutar solo si ya tenés la base creada (agrega la tabla descuentos)
USE liga_futbol_infantil;

CREATE TABLE IF NOT EXISTS descuentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    zona_id INT NOT NULL,
    equipo_id INT NOT NULL,
    tipo ENUM('oficiales', 'promocional', 'categoria') NOT NULL,
    categoria_id INT NULL,
    fecha_fixture_id INT NOT NULL,
    puntos_descuento INT NOT NULL DEFAULT 0,
    observaciones VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
    FOREIGN KEY (fecha_fixture_id) REFERENCES fechas_fixture(id) ON DELETE RESTRICT,
    INDEX idx_torneo_zona (torneo_id, zona_id),
    INDEX idx_equipo_tipo (equipo_id, tipo, categoria_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
