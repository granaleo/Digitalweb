-- Migración: agregar soporte para fixture de 18 o 20 equipos
-- Ejecutar en instalaciones que ya tienen la base creada

USE liga_futbol_infantil;

-- Columna en torneos (omitir si ya existe)
ALTER TABLE torneos ADD COLUMN equipos_por_division INT NOT NULL DEFAULT 18 COMMENT '18 o 20 equipos por división' AFTER activo;

-- Tablas de plantillas (omitir si ya existen)
CREATE TABLE IF NOT EXISTS plantillas_fixture (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    cantidad_equipos INT NOT NULL,
    cantidad_fechas INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_cantidad (cantidad_equipos),
    INDEX idx_equipos (cantidad_equipos)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plantillas_fixture_detalle (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plantilla_id INT NOT NULL,
    numero_fecha INT NOT NULL,
    local INT NOT NULL,
    visitante INT NOT NULL,
    FOREIGN KEY (plantilla_id) REFERENCES plantillas_fixture(id) ON DELETE CASCADE,
    UNIQUE KEY unique_partido (plantilla_id, numero_fecha, local, visitante),
    INDEX idx_plantilla_fecha (plantilla_id, numero_fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Luego ejecutar: source plantillas_fixture_seed.sql;
-- (o ejecutar el contenido de plantillas_fixture_seed.sql)
