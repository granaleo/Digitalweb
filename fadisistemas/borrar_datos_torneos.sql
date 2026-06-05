-- Script para borrar TODOS los datos de torneos y empezar de cero
-- ⚠️ ADVERTENCIA: Este script elimina TODOS los torneos, partidos, resultados, posiciones, descuentos, etc.
-- NO elimina: categorías, clubes, ni plantillas de fixture (son maestras)

USE liga_futbol_infantil;

-- Desactivar verificación de foreign keys temporalmente para poder borrar en cualquier orden
SET FOREIGN_KEY_CHECKS = 0;

-- Eliminar datos en orden inverso de dependencias

-- 1. Descuentos (depende de partidos, equipos, zonas, torneos)
DELETE FROM descuentos;

-- 2. Posiciones (depende de equipos, zonas, categorías, torneos)
DELETE FROM posiciones;

-- 3. Partidos (depende de fechas_fixture, equipos, zonas, categorías, torneos)
DELETE FROM partidos;

-- 4. Fechas del fixture (depende de zonas y torneos)
DELETE FROM fechas_fixture;

-- 5. Ascensos y descensos (depende de torneos y zonas)
DELETE FROM ascensos_descensos;

-- 6. Jugadores por torneo (depende de torneos, clubes, categorías)
DELETE FROM jugadores_torneo;

-- 7. Equipos por torneo (depende de torneos, clubes, zonas)
DELETE FROM equipos_torneo;

-- 8. Zonas por torneo (depende de torneos)
DELETE FROM zonas_torneo;

-- 9. Torneos (tabla principal)
DELETE FROM torneos;

-- Reactivar verificación de foreign keys
SET FOREIGN_KEY_CHECKS = 1;

-- Mensaje de confirmación
SELECT 'Todos los datos de torneos han sido eliminados. Las tablas maestras (categorías, clubes, plantillas) se mantienen intactas.' AS mensaje;
