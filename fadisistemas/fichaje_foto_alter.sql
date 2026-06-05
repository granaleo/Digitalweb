-- Agregar columna foto a personas (para instalaciones ya existentes)
USE liga_futbol_infantil;
ALTER TABLE personas ADD COLUMN foto VARCHAR(255) NULL COMMENT 'Ruta relativa ej. uploads/personas/123.jpg' AFTER observaciones;
