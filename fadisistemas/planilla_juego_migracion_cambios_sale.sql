-- Planilla: por cada cambio anotar número que sale y número que entra (ej: 3×5 = sale 3, entra 5).
-- Ejecutar una vez en la base de datos. Las columnas cambio_local_1..6 y cambio_visitante_1..6 pasan a ser "entra";
-- se agregan cambio_local_1_sale..cambio_local_6_sale y cambio_visitante_1_sale..cambio_visitante_6_sale.

DELIMITER $$

DROP PROCEDURE IF EXISTS agregar_columnas_planilla_cambios_sale$$

CREATE PROCEDURE agregar_columnas_planilla_cambios_sale()
BEGIN
  -- Local: sale (quien sale) para cada cambio 1..6
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_1_sale') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_local_1_sale TINYINT UNSIGNED NULL COMMENT 'Nro. camiseta que sale' AFTER cambio_local_1;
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
  -- Visitante: sale para cada cambio 1..6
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
END$$

DELIMITER ;

CALL agregar_columnas_planilla_cambios_sale();
DROP PROCEDURE IF EXISTS agregar_columnas_planilla_cambios_sale;
