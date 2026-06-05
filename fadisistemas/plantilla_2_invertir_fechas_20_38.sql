-- Reemplazar fechas 20-38 de plantilla_id=2 (20 equipos, 38 fechas)
-- con la inversión de localía de las fechas 1-19 (fecha 20 = invierte fecha 1, etc.)

USE liga_futbol_infantil;

-- Eliminar las fechas 20 a 38 actuales
DELETE FROM plantillas_fixture_detalle 
WHERE plantilla_id = 2 AND numero_fecha BETWEEN 20 AND 38;

-- Insertar fechas 20-38 como inversión de 1-19 (visitante pasa a local, local a visitante)
INSERT INTO plantillas_fixture_detalle (plantilla_id, numero_fecha, local, visitante)
SELECT plantilla_id, numero_fecha + 19, visitante, local
FROM plantillas_fixture_detalle
WHERE plantilla_id = 2 AND numero_fecha BETWEEN 1 AND 19;
