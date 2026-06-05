-- Base de datos para Liga de Fútbol Infantil
-- Crear base de datos
CREATE DATABASE IF NOT EXISTS liga_futbol_infantil CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE liga_futbol_infantil;

-- Tabla de Torneos
CREATE TABLE torneos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(200) NOT NULL,
    año INT NOT NULL,
    fecha_inicio DATE,
    fecha_fin DATE,
    estado ENUM('planificado', 'en_curso', 'finalizado', 'cancelado') DEFAULT 'planificado',
    activo TINYINT(1) DEFAULT 1,
    equipos_por_division INT NOT NULL DEFAULT 18 COMMENT '18 o 20 equipos por división',
    observaciones TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_estado (estado),
    INDEX idx_año (año),
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Categorías (años de nacimiento) - Maestra, no cambia entre torneos
CREATE TABLE categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    año_nacimiento INT NOT NULL UNIQUE,
    nombre VARCHAR(50) NOT NULL,
    activa TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_año (año_nacimiento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Clubes (maestra de todos los clubes que participan)
CREATE TABLE clubes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL UNIQUE,
    direccion VARCHAR(255) NULL,
    direccion_sede_juego VARCHAR(255) NULL COMMENT 'Dirección donde juega',
    escudo VARCHAR(255) NULL COMMENT 'Ruta del archivo escudo',
    telefono VARCHAR(50) NULL,
    telefono_secundario VARCHAR(50) NULL,
    email VARCHAR(100) NULL,
    sitio_web VARCHAR(255) NULL,
    facebook VARCHAR(255) NULL,
    instagram VARCHAR(255) NULL,
    twitter VARCHAR(255) NULL,
    youtube VARCHAR(255) NULL,
    contacto_principal VARCHAR(100) NULL,
    año_fundacion INT NULL,
    observaciones TEXT NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_nombre (nombre),
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Zonas por Torneo (cada torneo tiene sus propias zonas)
CREATE TABLE zonas_torneo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    nombre VARCHAR(1) NOT NULL,
    activa TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_torneo_zona (torneo_id, nombre),
    INDEX idx_torneo (torneo_id),
    INDEX idx_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Equipos por Torneo (relación club-zona en un torneo específico)
CREATE TABLE equipos_torneo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    club_id INT NOT NULL,
    zona_id INT NOT NULL,
    numero_equipo INT NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (club_id) REFERENCES clubes(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_torneo_zona_numero (torneo_id, zona_id, numero_equipo),
    INDEX idx_torneo (torneo_id),
    INDEX idx_zona (zona_id),
    INDEX idx_club (club_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Jugadores por Torneo
CREATE TABLE jugadores_torneo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    club_id INT NOT NULL,
    categoria_id INT NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    apellido VARCHAR(100) NOT NULL,
    numero_camiseta INT,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (club_id) REFERENCES clubes(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
    INDEX idx_torneo (torneo_id),
    INDEX idx_club (club_id),
    INDEX idx_categoria (categoria_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Fechas del Fixture por Torneo
CREATE TABLE fechas_fixture (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    zona_id INT NOT NULL,
    numero_fecha INT NOT NULL,
    fecha_partido DATE,
    activa TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_torneo_zona_fecha (torneo_id, zona_id, numero_fecha),
    INDEX idx_torneo (torneo_id),
    INDEX idx_zona (zona_id),
    INDEX idx_numero_fecha (numero_fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Partidos
CREATE TABLE partidos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    fecha_fixture_id INT NOT NULL,
    zona_id INT NOT NULL,
    categoria_id INT NOT NULL,
    equipo_local_id INT NOT NULL,
    equipo_visitante_id INT NOT NULL,
    goles_local INT DEFAULT NULL,
    goles_visitante INT DEFAULT NULL,
    jugado TINYINT(1) DEFAULT 0,
    fecha_carga TIMESTAMP NULL,
    observaciones TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (fecha_fixture_id) REFERENCES fechas_fixture(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_local_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_visitante_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT,
    INDEX idx_torneo (torneo_id),
    INDEX idx_fecha_fixture (fecha_fixture_id),
    INDEX idx_zona_categoria (zona_id, categoria_id),
    INDEX idx_equipos (equipo_local_id, equipo_visitante_id),
    INDEX idx_jugado (jugado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Posiciones por Torneo
CREATE TABLE posiciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    zona_id INT NOT NULL,
    categoria_id INT NOT NULL,
    equipo_id INT NOT NULL,
    partidos_jugados INT DEFAULT 0,
    partidos_ganados INT DEFAULT 0,
    partidos_empatados INT DEFAULT 0,
    partidos_perdidos INT DEFAULT 0,
    goles_a_favor INT DEFAULT 0,
    goles_en_contra INT DEFAULT 0,
    diferencia_goles INT DEFAULT 0,
    puntos INT DEFAULT 0,
    posicion INT DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT,
    UNIQUE KEY unique_torneo_zona_categoria_equipo (torneo_id, zona_id, categoria_id, equipo_id),
    INDEX idx_torneo (torneo_id),
    INDEX idx_zona_categoria (zona_id, categoria_id),
    INDEX idx_puntos (puntos DESC, diferencia_goles DESC, goles_a_favor DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Descuentos de Puntos (por equipo, tipo de tabla y fecha de juego)
CREATE TABLE descuentos (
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

-- Plantillas de fixture (18 o 20 equipos) para usar al cargar el fixture
CREATE TABLE plantillas_fixture (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    cantidad_equipos INT NOT NULL,
    cantidad_fechas INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_cantidad (cantidad_equipos),
    INDEX idx_equipos (cantidad_equipos)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Detalle de cada plantilla: partidos por fecha (local y visitante por número 1..N)
CREATE TABLE plantillas_fixture_detalle (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plantilla_id INT NOT NULL,
    numero_fecha INT NOT NULL,
    local INT NOT NULL,
    visitante INT NOT NULL,
    FOREIGN KEY (plantilla_id) REFERENCES plantillas_fixture(id) ON DELETE CASCADE,
    UNIQUE KEY unique_partido (plantilla_id, numero_fecha, local, visitante),
    INDEX idx_plantilla_fecha (plantilla_id, numero_fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla de Ascensos y Descensos entre Torneos
CREATE TABLE ascensos_descensos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_origen_id INT NOT NULL,
    torneo_destino_id INT NOT NULL,
    club_id INT NOT NULL,
    zona_origen_id INT NOT NULL,
    zona_destino_id INT NOT NULL,
    tipo ENUM('ascenso', 'descenso', 'mantiene') NOT NULL,
    categoria_id INT,
    observaciones TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_origen_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (torneo_destino_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (club_id) REFERENCES clubes(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_origen_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_destino_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE SET NULL,
    INDEX idx_torneo_origen (torneo_origen_id),
    INDEX idx_torneo_destino (torneo_destino_id),
    INDEX idx_club (club_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insertar Categorías (2013 a 2020) - Maestra
INSERT INTO categorias (año_nacimiento, nombre) VALUES 
(2013, 'Categoría 2013'),
(2014, 'Categoría 2014'),
(2015, 'Categoría 2015'),
(2016, 'Categoría 2016'),
(2017, 'Categoría 2017'),
(2018, 'Categoría 2018'),
(2019, 'Categoría 2019'),
(2020, 'Categoría 2020');

-- Insertar Clubes (maestra de todos los clubes)
-- Zona A (18 clubes)
INSERT INTO clubes (nombre) VALUES
('EquipoA1'), ('EquipoA2'), ('EquipoA3'), ('EquipoA4'),
('EquipoA5'), ('EquipoA6'), ('EquipoA7'), ('EquipoA8'),
('EquipoA9'), ('EquipoA10'), ('EquipoA11'), ('EquipoA12'),
('EquipoA13'), ('EquipoA14'), ('EquipoA15'), ('EquipoA16'),
('EquipoA17'), ('EquipoA18');

-- Zona B (18 clubes)
INSERT INTO clubes (nombre) VALUES
('EquipoB1'), ('EquipoB2'), ('EquipoB3'), ('EquipoB4'),
('EquipoB5'), ('EquipoB6'), ('EquipoB7'), ('EquipoB8'),
('EquipoB9'), ('EquipoB10'), ('EquipoB11'), ('EquipoB12'),
('EquipoB13'), ('EquipoB14'), ('EquipoB15'), ('EquipoB16'),
('EquipoB17'), ('EquipoB18');

-- Zona C (18 clubes)
INSERT INTO clubes (nombre) VALUES
('EquipoC1'), ('EquipoC2'), ('EquipoC3'), ('EquipoC4'),
('EquipoC5'), ('EquipoC6'), ('EquipoC7'), ('EquipoC8'),
('EquipoC9'), ('EquipoC10'), ('EquipoC11'), ('EquipoC12'),
('EquipoC13'), ('EquipoC14'), ('EquipoC15'), ('EquipoC16'),
('EquipoC17'), ('EquipoC18');

-- Zona D (18 clubes)
INSERT INTO clubes (nombre) VALUES
('EquipoD1'), ('EquipoD2'), ('EquipoD3'), ('EquipoD4'),
('EquipoD5'), ('EquipoD6'), ('EquipoD7'), ('EquipoD8'),
('EquipoD9'), ('EquipoD10'), ('EquipoD11'), ('EquipoD12'),
('EquipoD13'), ('EquipoD14'), ('EquipoD15'), ('EquipoD16'),
('EquipoD17'), ('EquipoD18');

-- Zona E (18 clubes)
INSERT INTO clubes (nombre) VALUES
('EquipoE1'), ('EquipoE2'), ('EquipoE3'), ('EquipoE4'),
('EquipoE5'), ('EquipoE6'), ('EquipoE7'), ('EquipoE8'),
('EquipoE9'), ('EquipoE10'), ('EquipoE11'), ('EquipoE12'),
('EquipoE13'), ('EquipoE14'), ('EquipoE15'), ('EquipoE16'),
('EquipoE17'), ('EquipoE18');

-- NOTA: Para crear un nuevo torneo, se debe:
-- 1. Insertar un registro en la tabla 'torneos'
-- 2. Insertar las zonas en 'zonas_torneo' relacionadas con ese torneo
-- 3. Insertar los equipos en 'equipos_torneo' relacionando clubes con zonas del torneo
-- 4. Los partidos, fechas y posiciones se relacionarán automáticamente con el torneo
