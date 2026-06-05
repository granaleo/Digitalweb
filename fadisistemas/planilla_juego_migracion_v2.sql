-- Planilla v2: agrega columnas solo si no existen (podés ejecutar varias veces sin error).
-- Para tablas que ya tenían planilla_partido sin estos campos.

DELIMITER $$

DROP PROCEDURE IF EXISTS agregar_columnas_planilla_v2$$

CREATE PROCEDURE agregar_columnas_planilla_v2()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'arbitro_nombre'
  ) THEN
    ALTER TABLE planilla_partido ADD COLUMN arbitro_nombre VARCHAR(200) NULL COMMENT 'Nombre del árbitro' AFTER fecha_partido;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'control_mesa_local') THEN
    ALTER TABLE planilla_partido ADD COLUMN control_mesa_local VARCHAR(200) NULL COMMENT 'Control de mesa local' AFTER arbitro_nombre;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'control_mesa_visitante') THEN
    ALTER TABLE planilla_partido ADD COLUMN control_mesa_visitante VARCHAR(200) NULL COMMENT 'Control de mesa visitante' AFTER control_mesa_local;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'hora_inicio') THEN
    ALTER TABLE planilla_partido ADD COLUMN hora_inicio TIME NULL COMMENT 'Hora de inicio del partido' AFTER control_mesa_visitante;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_1') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_local_1 TINYINT UNSIGNED NULL AFTER hora_inicio;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_2') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_local_2 TINYINT UNSIGNED NULL AFTER cambio_local_1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_3') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_local_3 TINYINT UNSIGNED NULL AFTER cambio_local_2;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_4') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_local_4 TINYINT UNSIGNED NULL AFTER cambio_local_3;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_5') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_local_5 TINYINT UNSIGNED NULL AFTER cambio_local_4;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_local_6') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_local_6 TINYINT UNSIGNED NULL AFTER cambio_local_5;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_1') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_1 TINYINT UNSIGNED NULL AFTER cambio_local_6;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_2') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_2 TINYINT UNSIGNED NULL AFTER cambio_visitante_1;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_3') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_3 TINYINT UNSIGNED NULL AFTER cambio_visitante_2;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_4') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_4 TINYINT UNSIGNED NULL AFTER cambio_visitante_3;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_5') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_5 TINYINT UNSIGNED NULL AFTER cambio_visitante_4;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cambio_visitante_6') THEN
    ALTER TABLE planilla_partido ADD COLUMN cambio_visitante_6 TINYINT UNSIGNED NULL AFTER cambio_visitante_5;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'tiene_informe') THEN
    ALTER TABLE planilla_partido ADD COLUMN tiene_informe TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '1=hay informe de incidentes' AFTER cambio_visitante_6;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'delegado_local_1_id') THEN
    ALTER TABLE planilla_partido ADD COLUMN delegado_local_1_id INT UNSIGNED NULL AFTER tiene_informe;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'delegado_local_2_id') THEN
    ALTER TABLE planilla_partido ADD COLUMN delegado_local_2_id INT UNSIGNED NULL AFTER delegado_local_1_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'delegado_visitante_1_id') THEN
    ALTER TABLE planilla_partido ADD COLUMN delegado_visitante_1_id INT UNSIGNED NULL AFTER delegado_local_2_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'delegado_visitante_2_id') THEN
    ALTER TABLE planilla_partido ADD COLUMN delegado_visitante_2_id INT UNSIGNED NULL AFTER delegado_visitante_1_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'estado') THEN
    ALTER TABLE planilla_partido ADD COLUMN estado ENUM('abierta','cerrada') NOT NULL DEFAULT 'abierta' AFTER tiene_informe;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cerrado_local') THEN
    ALTER TABLE planilla_partido ADD COLUMN cerrado_local TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER estado;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cerrado_visitante') THEN
    ALTER TABLE planilla_partido ADD COLUMN cerrado_visitante TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER cerrado_local;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cerrado_arbitro') THEN
    ALTER TABLE planilla_partido ADD COLUMN cerrado_arbitro TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER cerrado_visitante;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cerrado_local_at') THEN
    ALTER TABLE planilla_partido ADD COLUMN cerrado_local_at DATETIME NULL AFTER cerrado_arbitro;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cerrado_visitante_at') THEN
    ALTER TABLE planilla_partido ADD COLUMN cerrado_visitante_at DATETIME NULL AFTER cerrado_local_at;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_partido' AND COLUMN_NAME = 'cerrado_arbitro_at') THEN
    ALTER TABLE planilla_partido ADD COLUMN cerrado_arbitro_at DATETIME NULL AFTER cerrado_visitante_at;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'planilla_linea' AND COLUMN_NAME = 'numero_camiseta') THEN
    ALTER TABLE planilla_linea ADD COLUMN numero_camiseta TINYINT UNSIGNED NULL AFTER fichaje_id;
  END IF;
END$$

DELIMITER ;

CALL agregar_columnas_planilla_v2();
DROP PROCEDURE IF EXISTS agregar_columnas_planilla_v2;
