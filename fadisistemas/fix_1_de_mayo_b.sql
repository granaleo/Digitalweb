-- Corregir nombre "1º DE MAYO" (símbolo ordinal en UTF-8)
USE liga_futbol_infantil;

-- º en UTF-8 = C2 BA. Actualizar cualquier variante rota de "1... DE MAYO" en clubes que sea el 1º de Mayo
UPDATE clubes 
SET nombre = CONCAT('1', CONVERT(UNHEX('C2BA') USING utf8mb4), ' DE MAYO') 
WHERE nombre LIKE '1%DE MAYO' AND nombre NOT LIKE '10%' AND nombre NOT LIKE '1%1%';
