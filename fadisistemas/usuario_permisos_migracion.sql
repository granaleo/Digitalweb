-- Permisos por usuario: asignar qué cuadros del admin puede ver cada usuario
-- Si un usuario tiene filas aquí, se usan esos permisos. Si no, se usa el nivel por defecto.
-- Ejecutar en la misma base que usa el sistema.

-- Ajustar USE si usás otra base en producción
USE liga_futbol_infantil;

CREATE TABLE IF NOT EXISTS usuario_permisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL,
    permiso VARCHAR(50) NOT NULL,
    UNIQUE KEY uq_usuario_permiso (usuario_id, permiso),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX idx_usuario (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
