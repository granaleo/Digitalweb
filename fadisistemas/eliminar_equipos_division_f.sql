-- Eliminar de la base de datos los clubes EquipoF1, EquipoF2, etc. (división F ya no se usa).
-- Ejecutar en la base de datos de la liga.
-- Si hay torneos que usan estos clubes en equipos_torneo, puede dar error de clave foránea;
-- en ese caso no deberían existir torneos con zona F (el código solo crea A–E).

USE liga_futbol_infantil;

-- Borrar clubes cuyo nombre es EquipoF1, EquipoF2, ...
DELETE FROM clubes WHERE nombre LIKE 'EquipoF%';
