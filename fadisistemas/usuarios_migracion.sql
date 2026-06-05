-- Tabla de Usuarios para Sistema de Autenticación
CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(100) NOT NULL,
    nivel_acceso ENUM('admin', 'manager', 'editor', 'viewer') NOT NULL DEFAULT 'viewer',
    activo TINYINT(1) DEFAULT 1,
    email VARCHAR(100),
    ultimo_acceso DATETIME,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario),
    INDEX idx_nivel_acceso (nivel_acceso),
    INDEX idx_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Usuarios precargados
-- IMPORTANTE: Ejecuta instalar_usuarios.php después de crear la tabla para generar los hashes correctos
-- Las contraseñas por defecto son:
-- admin: admin123
-- manager: manager123
-- editor: editor123
-- viewer: viewer123
-- 
-- Para crear los usuarios, ejecuta: php instalar_usuarios.php
-- O inserta manualmente usando los hashes generados por generar_passwords.php
