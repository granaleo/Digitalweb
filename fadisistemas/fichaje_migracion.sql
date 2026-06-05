-- Sistema de Fichaje: personas (una vez) y fichaje por torneo (club + función)
-- Una persona se carga una vez; en cada torneo se vuelve a fichar indicando club y función.

USE liga_futbol_infantil;

-- Personas: datos personales (se cargan una sola vez)
CREATE TABLE IF NOT EXISTS personas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    apellido VARCHAR(100) NOT NULL,
    dni VARCHAR(20) NULL,
    fecha_nacimiento DATE NULL,
    email VARCHAR(100) NULL,
    telefono VARCHAR(50) NULL,
    direccion VARCHAR(255) NULL,
    observaciones TEXT NULL,
    foto VARCHAR(255) NULL COMMENT 'Ruta relativa ej. uploads/personas/123.jpg',
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_apellido_nombre (apellido, nombre),
    INDEX idx_dni (dni),
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fichajes por torneo: en cada torneo se asigna persona + club + función
-- club_id NULL = árbitro (no pertenece a un club en ese torneo)
-- categoria_id y numero_camiseta solo para función 'jugador'
CREATE TABLE IF NOT EXISTS fichajes_torneo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    persona_id INT NOT NULL,
    club_id INT NULL COMMENT 'NULL para árbitros',
    funcion ENUM('jugador','delegado','representante','presidente','secretario','arbitro') NOT NULL,
    categoria_id INT NULL COMMENT 'Solo para jugadores',
    numero_camiseta INT NULL COMMENT 'Solo para jugadores',
    observaciones VARCHAR(255) NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE CASCADE,
    FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE RESTRICT,
    FOREIGN KEY (club_id) REFERENCES clubes(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE SET NULL,
    UNIQUE KEY unique_torneo_persona_funcion_club (torneo_id, persona_id, funcion, club_id) COMMENT 'Una persona por función por club por torneo; jugador puede estar en varios clubes',
    INDEX idx_torneo (torneo_id),
    INDEX idx_persona (persona_id),
    INDEX idx_club (club_id),
    INDEX idx_funcion (funcion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
