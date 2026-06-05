-- =============================================================================
-- ELIMINAR CLUBES DE EJEMPLO (EquipoA1, EquipoB2, EquipoF1, etc.)
-- Elimina primero las referencias en otras tablas y luego los clubes
-- =============================================================================

USE liga_futbol_infantil;

-- Desactivar chequeo de claves foráneas temporalmente
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Eliminar fichajes de personas en esos clubes
DELETE ft FROM fichajes_torneo ft
INNER JOIN clubes c ON ft.club_id = c.id
WHERE c.nombre LIKE 'Equipo%';

-- 2. Eliminar descuentos de esos equipos
DELETE d FROM descuentos d
INNER JOIN equipos_torneo et ON d.equipo_id = et.id
INNER JOIN clubes c ON et.club_id = c.id
WHERE c.nombre LIKE 'Equipo%';

-- 3. Eliminar posiciones de esos equipos
DELETE p FROM posiciones p
INNER JOIN equipos_torneo et ON p.equipo_id = et.id
INNER JOIN clubes c ON et.club_id = c.id
WHERE c.nombre LIKE 'Equipo%';

-- 4. Eliminar partidos donde juegan esos equipos
DELETE p FROM partidos p
INNER JOIN equipos_torneo et ON p.equipo_local_id = et.id OR p.equipo_visitante_id = et.id
INNER JOIN clubes c ON et.club_id = c.id
WHERE c.nombre LIKE 'Equipo%';

-- 5. Eliminar jugadores_torneo de esos clubes
DELETE jt FROM jugadores_torneo jt
INNER JOIN clubes c ON jt.club_id = c.id
WHERE c.nombre LIKE 'Equipo%';

-- 6. Eliminar ascensos_descensos de esos clubes
DELETE ad FROM ascensos_descensos ad
INNER JOIN clubes c ON ad.club_id = c.id
WHERE c.nombre LIKE 'Equipo%';

-- 7. Eliminar equipos_torneo de esos clubes
DELETE et FROM equipos_torneo et
INNER JOIN clubes c ON et.club_id = c.id
WHERE c.nombre LIKE 'Equipo%';

-- 8. Finalmente eliminar los clubes de ejemplo
DELETE FROM clubes WHERE nombre LIKE 'Equipo%';

-- Reactivar chequeo de claves foráneas
SET FOREIGN_KEY_CHECKS = 1;

-- Verificar cuántos clubes quedan
SELECT COUNT(*) AS clubes_restantes FROM clubes;
SELECT nombre FROM clubes ORDER BY nombre;
