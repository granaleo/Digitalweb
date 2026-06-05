-- Actualizar nombres de clubes de la División B (EquipoB1 a EquipoB20)
USE liga_futbol_infantil;

UPDATE clubes SET nombre = '7 ESTRELLAS' WHERE nombre = 'EquipoB1';
UPDATE clubes SET nombre = 'CRAMER' WHERE nombre = 'EquipoB2';
UPDATE clubes SET nombre = 'DEF DE ARENAS' WHERE nombre = 'EquipoB3';
-- 1º = ordinal (UTF-8); evita que se guarde como 1?? por codificación
UPDATE clubes SET nombre = CONCAT('1', CONVERT(UNHEX('C2BA') USING utf8mb4), ' DE MAYO') WHERE nombre = 'EquipoB4';
UPDATE clubes SET nombre = 'VERCELLI' WHERE nombre = 'EquipoB5';
UPDATE clubes SET nombre = 'UNION CRUCECITA' WHERE nombre = 'EquipoB6';
UPDATE clubes SET nombre = 'SARM ENTRE VIAS' WHERE nombre = 'EquipoB7';
UPDATE clubes SET nombre = '20 DE JUNIO' WHERE nombre = 'EquipoB8';
UPDATE clubes SET nombre = 'LIBERTAD' WHERE nombre = 'EquipoB9';
UPDATE clubes SET nombre = '25 DE MAYO WDE' WHERE nombre = 'EquipoB10';
UPDATE clubes SET nombre = 'GIMNASIA SDI' WHERE nombre = 'EquipoB11';
UPDATE clubes SET nombre = 'UN PROGRESISTA' WHERE nombre = 'EquipoB12';
UPDATE clubes SET nombre = 'SOL DE ORO' WHERE nombre = 'EquipoB13';
UPDATE clubes SET nombre = 'PROGRESO' WHERE nombre = 'EquipoB14';
UPDATE clubes SET nombre = 'D SAVIO' WHERE nombre = 'EquipoB15';
UPDATE clubes SET nombre = 'SAN EMILIO' WHERE nombre = 'EquipoB16';
UPDATE clubes SET nombre = 'GRAL MITRE' WHERE nombre = 'EquipoB17';
UPDATE clubes SET nombre = 'ESTRELLA DEL SUD' WHERE nombre = 'EquipoB18';
UPDATE clubes SET nombre = 'EL SOCORRO' WHERE nombre = 'EquipoB19';
UPDATE clubes SET nombre = 'OLIMPIA' WHERE nombre = 'EquipoB20';
