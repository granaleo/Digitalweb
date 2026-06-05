-- Migración: ampliar tabla clubes con datos completos
-- Ejecutar UNA SOLA VEZ en instalaciones que ya tienen la tabla clubes

USE liga_futbol_infantil;

ALTER TABLE clubes 
  ADD COLUMN direccion VARCHAR(255) NULL AFTER nombre,
  ADD COLUMN direccion_sede_juego VARCHAR(255) NULL COMMENT 'Dirección donde juega' AFTER direccion,
  ADD COLUMN escudo VARCHAR(255) NULL COMMENT 'Ruta del archivo escudo' AFTER direccion_sede_juego,
  ADD COLUMN telefono VARCHAR(50) NULL AFTER escudo,
  ADD COLUMN telefono_secundario VARCHAR(50) NULL AFTER telefono,
  ADD COLUMN email VARCHAR(100) NULL AFTER telefono_secundario,
  ADD COLUMN sitio_web VARCHAR(255) NULL AFTER email,
  ADD COLUMN facebook VARCHAR(255) NULL AFTER sitio_web,
  ADD COLUMN instagram VARCHAR(255) NULL AFTER facebook,
  ADD COLUMN twitter VARCHAR(255) NULL AFTER instagram,
  ADD COLUMN youtube VARCHAR(255) NULL AFTER twitter,
  ADD COLUMN contacto_principal VARCHAR(100) NULL AFTER youtube,
  ADD COLUMN año_fundacion INT NULL AFTER contacto_principal,
  ADD COLUMN observaciones TEXT NULL AFTER año_fundacion;
