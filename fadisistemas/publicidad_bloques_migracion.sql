-- Módulo publicidad / notas en el index (ejecutá en MySQL o dejá que PHP cree con ensure_schema).
-- Recomendado: utf8mb4

CREATE TABLE IF NOT EXISTS publicidad_bloques (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    torneo_id INT UNSIGNED NULL COMMENT 'NULL = todos los torneos en portada',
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
    KEY idx_pub_ub_bloque (bloque_id),
    CONSTRAINT fk_pub_ub_bloque FOREIGN KEY (bloque_id) REFERENCES publicidad_bloques(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
