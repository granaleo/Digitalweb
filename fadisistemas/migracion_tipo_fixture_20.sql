-- Migración: agregar campo tipo_fixture_20 para torneos de 20 equipos
-- Permite elegir: completo (38 fechas), apertura (1-19), clausura (20-38)

USE liga_futbol_infantil;

ALTER TABLE torneos 
ADD COLUMN tipo_fixture_20 ENUM('completo', 'apertura', 'clausura') NULL 
COMMENT 'Solo para torneos de 20 equipos: completo=38 fechas, apertura=1-19, clausura=20-38' 
AFTER equipos_por_division;
