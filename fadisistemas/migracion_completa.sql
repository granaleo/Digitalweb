-- =============================================================================
-- FADI - Migración completa: crea tablas si no existen y agrega columnas
--        faltantes para alinear producción con el código actual.
-- =============================================================================
-- Uso: 1) BACKUP de la base en producción.
--      2) Seleccionar la base (en phpMyAdmin elegir la BD, o USE `nombre_bd`;)
--      3) Ejecutar todo este script.
--
-- Seguridad datos:
--   - NO usa DELETE / TRUNCATE / DROP TABLE sobre tablas de negocio.
--   - CREATE TABLE IF NOT EXISTS: no pisa tablas ya creadas.
--   - Solo ALTER ... ADD COLUMN / ADD FK cuando falta la columna (procedimiento).
--   - DROP PROCEDURE solo elimina el procedimiento temporal migracion_agregar_columnas.
--      Se puede ejecutar varias veces (idempotente).
-- =============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------
-- 1) TABLAS PRINCIPALES (CREATE TABLE IF NOT EXISTS)
-- -----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS torneos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(200) NOT NULL,
    año INT NOT NULL,
    fecha_inicio DATE,
    fecha_fin DATE,
    estado ENUM('planificado', 'en_curso', 'finalizado', 'cancelado') DEFAULT 'planificado',
    activo TINYINT(1) DEFAULT 1,
    equipos_por_division INT NOT NULL DEFAULT 18,
    observaciones TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_estado (estado),
    INDEX idx_año (año),
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categorias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    año_nacimiento INT NOT NULL UNIQUE,
    nombre VARCHAR(50) NOT NULL,
    activa TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_año (año_nacimiento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Ligas de árbitros (antes de fichajes_torneo para poder referenciar)
CREATE TABLE IF NOT EXISTS ligas_arbitros (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    activo TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES clubes(id) ON DELETE CASCADE,
    FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS usuario_permisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    permiso VARCHAR(80) NOT NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    UNIQUE KEY unique_usuario_permiso (usuario_id, permiso),
    INDEX idx_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

-- Planilla de juego
CREATE TABLE IF NOT EXISTS planilla_partido (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    torneo_id INT UNSIGNED NOT NULL,
    categoria_id INT UNSIGNED NOT NULL,
    club_local_id INT UNSIGNED NOT NULL,
    club_visitante_id INT UNSIGNED NOT NULL,
    fecha_partido DATE NULL,
    arbitro_nombre VARCHAR(200) NULL,
    control_mesa_local VARCHAR(200) NULL,
    control_mesa_visitante VARCHAR(200) NULL,
    hora_inicio TIME NULL,
    cambio_local_1 TINYINT UNSIGNED NULL,
    cambio_local_2 TINYINT UNSIGNED NULL,
    cambio_local_3 TINYINT UNSIGNED NULL,
    cambio_local_4 TINYINT UNSIGNED NULL,
    cambio_local_5 TINYINT UNSIGNED NULL,
    cambio_local_6 TINYINT UNSIGNED NULL,
    cambio_visitante_1 TINYINT UNSIGNED NULL,
    cambio_visitante_2 TINYINT UNSIGNED NULL,
    cambio_visitante_3 TINYINT UNSIGNED NULL,
    cambio_visitante_4 TINYINT UNSIGNED NULL,
    cambio_visitante_5 TINYINT UNSIGNED NULL,
    cambio_visitante_6 TINYINT UNSIGNED NULL,
    tiene_informe TINYINT UNSIGNED NOT NULL DEFAULT 0,
    delegado_local_1_id INT UNSIGNED NULL,
    delegado_local_2_id INT UNSIGNED NULL,
    delegado_visitante_1_id INT UNSIGNED NULL,
    delegado_visitante_2_id INT UNSIGNED NULL,
    estado ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta',
    cerrado_local TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cerrado_visitante TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cerrado_arbitro TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cerrado_local_at DATETIME NULL,
    cerrado_visitante_at DATETIME NULL,
    cerrado_arbitro_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_planilla (torneo_id, categoria_id, club_local_id, club_visitante_id),
    KEY fk_planilla_torneo (torneo_id),
    KEY fk_planilla_categoria (categoria_id),
    KEY fk_planilla_local (club_local_id),
    KEY fk_planilla_visitante (club_visitante_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS planilla_linea (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    planilla_partido_id INT UNSIGNED NOT NULL,
    fichaje_id INT UNSIGNED NOT NULL,
    numero_camiseta TINYINT UNSIGNED NULL,
    goles TINYINT UNSIGNED NOT NULL DEFAULT 0,
    mano TINYINT UNSIGNED NOT NULL DEFAULT 0,
    amarillas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    roja TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uk_planilla_fichaje (planilla_partido_id, fichaje_id),
    KEY fk_linea_planilla (planilla_partido_id),
    KEY fk_linea_fichaje (fichaje_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS planilla_excluidos (
    planilla_partido_id INT UNSIGNED NOT NULL,
    fichaje_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (planilla_partido_id, fichaje_id),
    KEY fk_excluidos_planilla (planilla_partido_id),
    KEY fk_excluidos_fichaje (fichaje_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jugadores por torneo (listados históricos / módulos que aún la referencian)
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

-- Copa: ganador por penales cuando el cruce queda empatado por puntos (resultados / llaves)
CREATE TABLE IF NOT EXISTS copa_penales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT NOT NULL,
    zona_id INT NOT NULL,
    numero_fecha INT NOT NULL COMMENT 'Número de fecha del fixture (no id de fechas_fixture)',
    equipo_local_id INT NOT NULL,
    equipo_visitante_id INT NOT NULL,
    ganador_penales ENUM('L', 'V') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_copa_penales_cruce (torneo_id, zona_id, numero_fecha, equipo_local_id, equipo_visitante_id),
    INDEX idx_torneo_zona_fecha (torneo_id, zona_id, numero_fecha),
    FOREIGN KEY (torneo_id) REFERENCES torneos(id) ON DELETE RESTRICT,
    FOREIGN KEY (zona_id) REFERENCES zonas_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_local_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT,
    FOREIGN KEY (equipo_visitante_id) REFERENCES equipos_torneo(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Boletines PDF (admin boletines)
CREATE TABLE IF NOT EXISTS boletines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(50) NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    nombre_archivo VARCHAR(255) NOT NULL,
    ruta_archivo VARCHAR(500) NOT NULL,
    fecha_publicacion DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_boletines_tipo (tipo),
    INDEX idx_boletines_fecha (fecha_publicacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Descargas (reglamento, planillas, etc.)
CREATE TABLE IF NOT EXISTS descargas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo VARCHAR(50) NOT NULL,
    titulo VARCHAR(255) NOT NULL,
    nombre_archivo VARCHAR(255) NOT NULL,
    ruta_archivo VARCHAR(500) NOT NULL,
    fecha_publicacion DATE NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_descargas_tipo (tipo),
    INDEX idx_descargas_fecha (fecha_publicacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Publicidad home (un solo registro id=1; no borra si ya existe)
CREATE TABLE IF NOT EXISTS publicidad (
    id INT PRIMARY KEY DEFAULT 1,
    logo_ruta VARCHAR(255) DEFAULT NULL,
    titulo VARCHAR(200) DEFAULT NULL,
    subtitulo VARCHAR(200) DEFAULT NULL,
    descripcion TEXT DEFAULT NULL,
    link_instagram VARCHAR(500) DEFAULT NULL,
    link_facebook VARCHAR(500) DEFAULT NULL,
    link_tiktok VARCHAR(500) DEFAULT NULL,
    link_web VARCHAR(500) DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO publicidad (id) VALUES (1);

-- Bloques de publicidad y notas en la portada (index) + notaweb.php (mismo esquema que fadi_publicidad_bloques_ensure_schema)
CREATE TABLE IF NOT EXISTS publicidad_bloques (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    torneo_id INT UNSIGNED NULL,
    tipo ENUM('publi','nota') NOT NULL DEFAULT 'publi',
    imagen_ruta VARCHAR(500) NULL,
    titulo VARCHAR(300) NULL,
    subtitulo VARCHAR(300) NULL,
    descripcion TEXT NULL,
    texto_nota LONGTEXT NULL,
    pie_pagina VARCHAR(500) NULL,
    link_externo VARCHAR(500) NULL,
    link_instagram VARCHAR(500) NULL,
    link_facebook VARCHAR(500) NULL,
    link_tiktok VARCHAR(500) NULL,
    link_web VARCHAR(500) NULL,
    nota_imagen_ratio ENUM('1_1','1_2','1_3') NOT NULL DEFAULT '1_1',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    visible_pc TINYINT(1) NOT NULL DEFAULT 1,
    visible_mobile TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pub_bloq_torneo (torneo_id),
    KEY idx_pub_bloq_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS publicidad_bloque_ubicaciones (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bloque_id INT UNSIGNED NOT NULL,
    slot VARCHAR(64) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_pub_ub_slot (slot),
    KEY idx_pub_ub_bloque (bloque_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Descuentos y ascensos/descensos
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

CREATE TABLE IF NOT EXISTS ascensos_descensos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    torneo_origen_id INT NOT NULL,
    torneo_destino_id INT NOT NULL,
    club_id INT NOT NULL,
    zona_origen_id INT NOT NULL,
    zona_destino_id INT NOT NULL,
    tipo ENUM('ascenso', 'descenso', 'mantiene') NOT NULL,
    categoria_id INT NULL,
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
-- 2) PROCEDIMIENTOS: agregar columnas/cambios si no existen
-- -----------------------------------------------------------------------------

DELIMITER $$

DROP PROCEDURE IF EXISTS migracion_agregar_columnas$$

CREATE PROCEDURE migracion_agregar_columnas()
BEGIN
    DECLARE col_count INT DEFAULT 0;

    -- torneos.principal (torneo por defecto en el sitio)
    SELECT COUNT(*) INTO col_count FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'torneos' AND COLUMN_NAME = 'principal';
    IF col_count = 0 THEN
        ALTER TABLE torneos ADD COLUMN principal TINYINT(1) NOT NULL DEFAULT 0 AFTER activo;
    END IF;

    -- torneos.tipo_fixture_20 (completo / apertura / clausura para 20 equipos)
    SELECT COUNT(*) INTO col_count FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'torneos' AND COLUMN_NAME = 'tipo_fixture_20';
    IF col_count = 0 THEN
        ALTER TABLE torneos ADD COLUMN tipo_fixture_20 VARCHAR(32) NULL AFTER equipos_por_division;
    END IF;

    -- fichajes_torneo.liga_arbitro_id (árbitros)
    SELECT COUNT(*) INTO col_count FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fichajes_torneo' AND COLUMN_NAME = 'liga_arbitro_id';
    IF col_count = 0 THEN
        ALTER TABLE fichajes_torneo ADD COLUMN liga_arbitro_id INT NULL AFTER club_id;
        ALTER TABLE fichajes_torneo ADD CONSTRAINT fk_fichaje_liga_arbitro
            FOREIGN KEY (liga_arbitro_id) REFERENCES ligas_arbitros(id) ON DELETE SET NULL;
        CREATE INDEX idx_liga_arbitro ON fichajes_torneo(liga_arbitro_id);
    END IF;

    -- planilla_partido: columnas *_sale para cambios (sale × entra)
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_1_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_local_1_sale TINYINT UNSIGNED NULL AFTER cambio_local_1;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_2_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_local_2_sale TINYINT UNSIGNED NULL AFTER cambio_local_2;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_3_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_local_3_sale TINYINT UNSIGNED NULL AFTER cambio_local_3;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_4_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_local_4_sale TINYINT UNSIGNED NULL AFTER cambio_local_4;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_5_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_local_5_sale TINYINT UNSIGNED NULL AFTER cambio_local_5;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_6_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_local_6_sale TINYINT UNSIGNED NULL AFTER cambio_local_6;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_1_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_1_sale TINYINT UNSIGNED NULL AFTER cambio_visitante_1;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_2_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_2_sale TINYINT UNSIGNED NULL AFTER cambio_visitante_2;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_3_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_3_sale TINYINT UNSIGNED NULL AFTER cambio_visitante_3;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_4_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_4_sale TINYINT UNSIGNED NULL AFTER cambio_visitante_4;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_5_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_5_sale TINYINT UNSIGNED NULL AFTER cambio_visitante_5;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_6_sale') THEN
        ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_6_sale TINYINT UNSIGNED NULL AFTER cambio_visitante_6;
    END IF;

    -- partidos.arbitro_persona_id (planilla de juego: solo partidos asignados al árbitro)
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'partidos' AND COLUMN_NAME = 'arbitro_persona_id') THEN
        ALTER TABLE partidos ADD COLUMN arbitro_persona_id INT NULL COMMENT 'Persona árbitro asignada (acceso app planilla)' AFTER observaciones;
        CREATE INDEX idx_partidos_arbitro_persona ON partidos (arbitro_persona_id);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'partidos' AND COLUMN_NAME = 'arbitro_persona_id_2') THEN
        ALTER TABLE partidos ADD COLUMN arbitro_persona_id_2 INT NULL COMMENT 'Segunda persona árbitro (opcional)' AFTER arbitro_persona_id;
        CREATE INDEX idx_partidos_arbitro_persona_2 ON partidos (arbitro_persona_id_2);
    END IF;
END$$

DELIMITER ;

CALL migracion_agregar_columnas();
DROP PROCEDURE IF EXISTS migracion_agregar_columnas;

SET FOREIGN_KEY_CHECKS = 1;

-- =============================================================================
-- Fin de la migración.
-- Tablas cubiertas (creación si no existen): torneos, categorías, clubes,
-- zonas_torneo, equipos_torneo, fechas_fixture, partidos, posiciones,
-- plantillas*, personas, ligas_arbitros, fichajes_torneo, club_recusas_arbitro, usuarios*,
-- accesos_delegados, informes_jornadas, audit_log, planilla_*, jugadores_torneo,
-- copa_penales, boletines, descargas, publicidad, publicidad_bloques, publicidad_bloque_ubicaciones, descuentos, ascensos_descensos.
-- Columnas extra en BD viejas: principal y tipo_fixture_20 en torneos; liga_arbitro_id;
-- columnas *_sale en planilla_partido; partidos.arbitro_persona_id y arbitro_persona_id_2 (vía procedimiento).
-- =============================================================================
