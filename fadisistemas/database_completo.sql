-- =============================================================================
-- FADI - Base de datos completa (estructura + datos iniciales)
-- Para crear todas las tablas en otra base de datos y poder correr el sistema
-- =============================================================================
-- Uso: En phpMyAdmin o MySQL cliente: crear una base vacía y ejecutar este script.
-- Luego configurar config.php con el nombre de esa base.
-- Para usuarios iniciales (admin/admin123, etc.): ejecutar instalar_usuarios.php
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Crear y usar la base (cambiar el nombre si querés otra)


-- -----------------------------------------------------------------------------
-- Tabla de Torneos
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS torneos (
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

-- -----------------------------------------------------------------------------
-- Tabla de Categorías (años de nacimiento)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    año_nacimiento INT NOT NULL UNIQUE,
    nombre VARCHAR(50) NOT NULL,
    activa TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_año (año_nacimiento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Tabla de Clubes
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS clubes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL UNIQUE,
    direccion VARCHAR(255) NULL,
    direccion_sede_juego VARCHAR(255) NULL,
    escudo VARCHAR(255) NULL,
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

-- -----------------------------------------------------------------------------
-- Zonas por Torneo
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS zonas_torneo (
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

-- -----------------------------------------------------------------------------
-- Equipos por Torneo (club-zona en un torneo)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS equipos_torneo (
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

-- -----------------------------------------------------------------------------
-- Jugadores por Torneo
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS jugadores_torneo (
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

-- -----------------------------------------------------------------------------
-- Fechas del Fixture por Torneo
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fechas_fixture (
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

-- -----------------------------------------------------------------------------
-- Partidos
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS partidos (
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

-- -----------------------------------------------------------------------------
-- Posiciones por Torneo
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS posiciones (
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

-- -----------------------------------------------------------------------------
-- Descuentos de Puntos
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- Plantillas de fixture (18 o 20 equipos)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- Ascensos y Descensos
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ascensos_descensos (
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

-- -----------------------------------------------------------------------------
-- Personas (fichaje)
-- -----------------------------------------------------------------------------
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
    foto VARCHAR(255) NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_apellido_nombre (apellido, nombre),
    INDEX idx_dni (dni),
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Fichajes por Torneo (persona + club + función)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fichajes_torneo (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    persona_id INT NOT NULL,
    club_id INT NULL,
    funcion ENUM('jugador','delegado','representante','presidente','secretario','arbitro') NOT NULL,
    categoria_id INT NULL,
    numero_camiseta INT NULL,
    observaciones VARCHAR(255) NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE CASCADE,
    FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE RESTRICT,
    FOREIGN KEY (club_id) REFERENCES clubes(id) ON DELETE RESTRICT,
    FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE SET NULL,
    UNIQUE KEY unique_torneo_persona_funcion_club (torneo_id, persona_id, funcion, club_id),
    INDEX idx_torneo (torneo_id),
    INDEX idx_persona (persona_id),
    INDEX idx_club (club_id),
    INDEX idx_funcion (funcion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Usuarios del sistema (admin, manager, editor, viewer)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(80) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    nivel_acceso ENUM('admin','manager','editor','viewer') NOT NULL DEFAULT 'viewer',
    activo TINYINT(1) DEFAULT 1,
    email VARCHAR(100) NULL,
    ultimo_acceso DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario),
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Permisos por usuario (para niveles editor/manager)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuario_permisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    permiso VARCHAR(80) NOT NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    UNIQUE KEY unique_usuario_permiso (usuario_id, permiso),
    INDEX idx_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Accesos de delegados (login con DNI + fecha nac)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS accesos_delegados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fichaje_id INT NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    pin_hash VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fichaje (fichaje_id),
    FOREIGN KEY (fichaje_id) REFERENCES fichajes_torneo(id) ON DELETE CASCADE,
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Informes de jornadas (delegados / representantes)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS informes_jornadas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    zona_id INT NOT NULL,
    fecha_fixture_id INT NOT NULL,
    numero_fecha INT NOT NULL,
    equipo_local_id INT NOT NULL,
    equipo_visitante_id INT NOT NULL,
    club_id_informante INT NOT NULL,
    delegado_persona_id INT NULL,
    fecha_juego DATE NULL,
    informe_resumen TEXT NULL,
    expulsados_jugadores TEXT NULL,
    expulsados_publico TEXT NULL,
    expulsados_delegados TEXT NULL,
    expulsados_representantes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (fecha_fixture_id) REFERENCES fechas_fixture(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_local_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_visitante_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (club_id_informante) REFERENCES clubes(id) ON DELETE RESTRICT,
    FOREIGN KEY (delegado_persona_id) REFERENCES personas(id) ON DELETE SET NULL,
    UNIQUE KEY uq_informe_jornada_club (torneo_id, zona_id, fecha_fixture_id, equipo_local_id, equipo_visitante_id, club_id_informante),
    INDEX idx_torneo_zona_fecha (torneo_id, zona_id, numero_fecha),
    INDEX idx_club_informante (club_id_informante)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- Informes de jornadas (árbitros designados al cruce)
-- -----------------------------------------------------------------------------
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

-- -----------------------------------------------------------------------------
-- Registro de auditoría
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tipo_operacion VARCHAR(50) NOT NULL,
    modulo VARCHAR(80) NOT NULL,
    entidad VARCHAR(255) NULL,
    detalle TEXT NULL,
    usuario_tipo ENUM('usuario', 'delegado') NOT NULL DEFAULT 'usuario',
    usuario_id INT NULL,
    usuario_nombre VARCHAR(150) NULL,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(500) NULL,
    INDEX idx_fecha (fecha_hora),
    INDEX idx_modulo (modulo),
    INDEX idx_tipo (tipo_operacion),
    INDEX idx_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

