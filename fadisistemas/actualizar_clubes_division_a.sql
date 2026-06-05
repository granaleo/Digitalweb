-- Script para actualizar nombres de clubes de la División A
-- EquipoA1 a EquipoA20 con los nombres reales

USE liga_futbol_infantil;

-- Actualizar nombres de la División A
-- El número de la lista corresponde directamente al número del equipo (A1, A2, etc.)
UPDATE clubes SET nombre = 'DEF BELGRANO' WHERE nombre = 'EquipoA1';
UPDATE clubes SET nombre = 'SARMIENTO LANUS' WHERE nombre = 'EquipoA2';
UPDATE clubes SET nombre = 'DEP GUIDO' WHERE nombre = 'EquipoA3';
UPDATE clubes SET nombre = 'DOCK SUD' WHERE nombre = 'EquipoA4';
UPDATE clubes SET nombre = 'J.U VILLA GIARDINO' WHERE nombre = 'EquipoA5';
UPDATE clubes SET nombre = 'BARRIO LA CARNE' WHERE nombre = 'EquipoA6';
UPDATE clubes SET nombre = 'ARSENAL ONCE' WHERE nombre = 'EquipoA7';
UPDATE clubes SET nombre = 'RACING' WHERE nombre = 'EquipoA8';
UPDATE clubes SET nombre = 'PELLERANO ROJO' WHERE nombre = 'EquipoA9';
UPDATE clubes SET nombre = '6 DE ENERO' WHERE nombre = 'EquipoA10';
UPDATE clubes SET nombre = 'ESTRELLA DEL SUD JR' WHERE nombre = 'EquipoA11';
UPDATE clubes SET nombre = 'JUNCAL FC' WHERE nombre = 'EquipoA12';
UPDATE clubes SET nombre = 'BERNAL OESTE' WHERE nombre = 'EquipoA13';
UPDATE clubes SET nombre = 'DEF MONTE' WHERE nombre = 'EquipoA14';
UPDATE clubes SET nombre = 'CRUCEITA ESTE' WHERE nombre = 'EquipoA15';
UPDATE clubes SET nombre = 'DEP BELGRANO' WHERE nombre = 'EquipoA16';
UPDATE clubes SET nombre = 'PELLERANO AZUL' WHERE nombre = 'EquipoA17';
UPDATE clubes SET nombre = 'DEP DEL SUD' WHERE nombre = 'EquipoA18';
UPDATE clubes SET nombre = 'VILLA URQUIZU' WHERE nombre = 'EquipoA19';
UPDATE clubes SET nombre = 'GERMINAL' WHERE nombre = 'EquipoA20';
