# Carpeta de pruebas

Esta carpeta contiene versiones de **prueba** para probar mejoras sin tocar los archivos originales del sistema.

## Resultados optimizados

- **URL:** `pruebas/resultados_prueba.php` (mismo login que el resto; requiere permiso de resultados).
- **Qué hace:** Misma pantalla que `resultados.php` para cargar resultados por partido y categoría, pero el guardado usa menos consultas a la base:
  - Se actualizan solo los partidos en el bucle por categoría.
  - Las posiciones se recalculan **una vez por categoría** al final, con una función optimizada que:
    - Trae todos los partidos jugados de la zona/categoría en **una** consulta.
    - Calcula estadísticas en PHP.
    - Actualiza el número de posición con **un** `UPDATE` con `CASE` por categoría.
- **Base de datos:** Usa la **misma** base que el resto del sitio. Los datos que cargues aquí se ven también en el index y en `resultados.php`.
- **Uso recomendado:** Probar aquí que el guardado sea más rápido y que las tablas queden bien. Si todo va bien, se puede aplicar la misma lógica al `resultados.php` y a `includes/actualizar_posiciones.php` originales.

## Estructura

- `resultados_prueba.php` — Cargar resultados (versión prueba).
- `includes/actualizar_posiciones_optimizado.php` — Función de actualización de posiciones optimizada; solo se usa desde esta carpeta.

## Importante

- No reemplaces los archivos originales hasta estar seguro de que todo funciona.
- Si están cargando resultados en producción, que usen `resultados.php`; esta carpeta es solo para pruebas.
