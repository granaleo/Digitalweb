# Resumen del sistema desde index.php – Flujo de datos y tablas

## 1. Entrada al sistema

**Archivo:** `index.php`  
**Acceso:** Página principal pública (ej: `http://localhost/fadi/index.php` o `index.php?division_1=2&categoria_3=5&fecha_resultados=3&fecha_fixture=4`).

---

## 2. Orden de ejecución (flujo)

```
1. config.php           → Configuración (DB, entorno, sesión).
2. Database.php         → Conexión a la base de datos.
3. contador_visitas.php → Cuenta visitas (archivo JSON, no BD).
4. index.php (PHP)      → Carga torneo, zonas, categorías.
5. index_bloques_data.php → Parámetros GET, tablas y datos de resultados/fixture.
6. index.php (PHP)      → Completa datos propios (fecha en juego hoy, fixture con partidos).
7. index.php (HTML)      → Pinta la página con los 3 bloques.
```

**Navegación por AJAX (sin recargar):**

- El usuario cambia división, categoría o fecha (flechas o selects).
- JavaScript lee el formulario, arma `division_1`, `categoria_3`, `fecha_resultados`, `fecha_fixture`.
- Pide `index_ajax.php?division_1=…&categoria_3=…&fecha_resultados=…&fecha_fixture=…`.
- `index_ajax.php` usa los mismos `config`, `Database`, `zonas`, `categorias` y **vuelve a incluir** `index_bloques_data.php` con esos GET.
- Responde **JSON** `{ "ok": true, "html": "…" }` con el HTML de las 3 columnas.
- El script reemplaza el contenido de `#ajax-row-contenedor` y actualiza la URL con `history.replaceState`.

---

## 3. Parámetros de la URL (GET) y origen

| Parámetro         | Uso                         | Valor por defecto / origen                          |
|-------------------|-----------------------------|-----------------------------------------------------|
| `division_1`      | Zona/división a mostrar     | Primera zona del torneo, o cookie `fadi_division`   |
| `categoria_3`      | Categoría de la tabla 3     | Primera categoría activa                           |
| `fecha_resultados`| Número de fecha de resultados | Última fecha con resultados cargados, o 1          |
| `fecha_fixture`   | Número de fecha del fixture | Siguiente a la última jugada, o 1                  |

**Ejemplo:**  
`index.php?division_1=2&categoria_3=5&fecha_resultados=3&fecha_fixture=4`  
→ División 2, categoría 5, resultados de la fecha 3, fixture de la fecha 4.

---

## 4. Tablas de la base de datos: solo lectura en index

En **index.php** e **index_ajax.php** no se hace ningún `INSERT`, `UPDATE` ni `DELETE`. Solo **consultas SELECT**.  
Las tablas que se **leen** son:

---

### 4.1 `torneos`

- **Uso:** Saber qué torneo está activo.
- **Consulta:** `SELECT * FROM torneos WHERE activo = 1 LIMIT 1`
- **Datos usados:** `id`, `nombre` (para el encabezado).

---

### 4.2 `zonas_torneo`

- **Uso:** Listado de divisiones del torneo activo.
- **Consulta:** `SELECT * FROM zonas_torneo WHERE torneo_id = {id} AND nombre != 'F' ORDER BY nombre`
- **Datos usados:** `id`, `nombre` (selectores de división, títulos “Div. X”).

---

### 4.3 `categorias`

- **Uso:** Categorías activas (por año) para tablas y resultados.
- **Consulta:** `SELECT * FROM categorias WHERE activa = 1 ORDER BY año_nacimiento ASC`
- **Datos usados:** `id`, `nombre`, `año_nacimiento` (tabla por categoría, orden de juego, resultados por categoría).

---

### 4.4 `posiciones`

- **Uso:** Puntos y estadísticas por equipo (tablas de posiciones).
- **Consultas:**
  - **Tabla general (bloque 1):** suma de las primeras 6 categorías por zona.  
    `SELECT p.equipo_id, SUM(p.partidos_jugados), SUM(p.partidos_ganados), … FROM posiciones p WHERE torneo_id = ? AND zona_id = ? AND categoria_id IN (ids_primeras_6) GROUP BY p.equipo_id ORDER BY puntos DESC, …`
  - **Tabla promocional:** últimas 2 categorías, misma zona.  
    `… AND categoria_id IN (ids_promocional) …`
  - **Tabla por categoría (bloque 3):** una sola categoría.  
    `SELECT … FROM posiciones p WHERE … AND categoria_id = ? …`
- **Datos usados:** equipo_id, partidos_jugados, partidos_ganados, partidos_empatados, partidos_perdidos, goles_a_favor, goles_en_contra, puntos. Luego se restan descuentos para `puntos_net`.

---

### 4.5 `descuentos`

- **Uso:** Restar puntos por descuentos (oficiales, por categoría, promocional).
- **Consultas:**  
  `SELECT equipo_id, COALESCE(SUM(puntos_descuento),0) AS dto FROM descuentos WHERE torneo_id = ? AND zona_id = ? AND (tipo = 'oficiales' OR (tipo = 'categoria' AND categoria_id IN (...))) GROUP BY equipo_id`  
  (y variantes para promocional / una categoría).
- **Datos usados:** Solo lectura para calcular `dto` y `puntos_net` en cada tabla.

---

### 4.6 `equipos_torneo`

- **Uso:** Equipos de la zona cuando no hay filas en `posiciones`, y para unir partidos con clubes.
- **Consultas:**
  - Listado de equipos de la zona (con club) para tablas en cero.  
    `SELECT e.id AS equipo_id, c.nombre AS equipo_nombre, c.escudo … FROM equipos_torneo e INNER JOIN clubes c ON e.club_id = c.id WHERE torneo_id = ? AND zona_id = ? AND activo = 1 AND c.nombre != 'LIBRE' ORDER BY c.nombre`
  - En partidos: JOIN con `partidos` para obtener `local_nombre`, `visitante_nombre` y orden.
- **Datos usados:** `id`, `club_id`, `numero_equipo` (orden).

---

### 4.7 `clubes`

- **Uso:** Nombre y escudo de cada equipo.
- **Consultas:** Siempre vía JOIN con `equipos_torneo` (ej. para completar nombres en `posiciones` o en partidos).
- **Datos usados:** `nombre`, `escudo`. Se excluye “LIBRE” en tablas.

---

### 4.8 `fechas_fixture`

- **Uso:** Fechas de juego (número y día que se juega) por zona.
- **Consultas:**
  - Número de fecha que se juega “hoy”:  
    `SELECT numero_fecha FROM fechas_fixture WHERE torneo_id = ? AND zona_id = ? AND fecha_partido = ? LIMIT 1`
  - Última fecha con resultados:  
    `SELECT ff.numero_fecha, ff.fecha_partido, … FROM fechas_fixture ff INNER JOIN partidos p ON ff.id = p.fecha_fixture_id WHERE … AND p.jugado = 1 AND goles_local IS NOT NULL … ORDER BY ff.numero_fecha DESC LIMIT 1`
  - Lista de números de fecha de la zona:  
    `SELECT DISTINCT numero_fecha FROM fechas_fixture WHERE torneo_id = ? AND zona_id = ? ORDER BY numero_fecha ASC`
  - Para la fecha de resultados: `zona_nombre` y `fecha_partido` (incluye en `fecha_resultados_info`).
  - Para el fixture navegable: `numero_fecha`, `fecha_partido`, `zona_id` de la fecha mostrada.
- **Datos usados:** `id`, `numero_fecha`, `fecha_partido`, `zona_id` (y JOIN con `zonas_torneo` para nombre).

---

### 4.9 `partidos`

- **Uso:** Enfrentamientos y resultados por fecha y categoría.
- **Consultas:**
  - Última fecha con algún partido jugado (para determinar “última fecha con resultados”).
  - Partidos de la **fecha de resultados** seleccionada: por `fecha_fixture_id`, agrupados por local/visitante, con goles por categoría.  
    `SELECT … FROM partidos p … WHERE p.fecha_fixture_id = ?` y por cada par local/visitante y categoría: `goles_local`, `goles_visitante`.
  - Partidos de la **fecha de fixture** mostrada (solo cruces Local vs Visitante, sin goles).  
    `SELECT p.*, cl.nombre AS local_nombre, cv.nombre AS visitante_nombre … WHERE p.fecha_fixture_id = ? ORDER BY el.numero_equipo, ev.numero_equipo …`
- **Datos usados:** `equipo_local_id`, `equipo_visitante_id`, `fecha_fixture_id`, `categoria_id`, `goles_local`, `goles_visitante`, `jugado`.

---

## 5. Resumen por tabla: ¿se modifica o solo se lee?

| Tabla             | En index / index_ajax | Operación |
|-------------------|------------------------|-----------|
| torneos           | Solo lectura           | SELECT    |
| zonas_torneo       | Solo lectura           | SELECT    |
| categorias        | Solo lectura           | SELECT    |
| posiciones        | Solo lectura           | SELECT    |
| descuentos        | Solo lectura           | SELECT    |
| equipos_torneo    | Solo lectura           | SELECT    |
| clubes            | Solo lectura           | SELECT    |
| fechas_fixture    | Solo lectura           | SELECT    |
| partidos          | Solo lectura           | SELECT    |

Ninguna de estas tablas se **modifica** (INSERT/UPDATE/DELETE) desde la parte pública del index.

---

## 6. Contador de visitas (fuera de la BD)

- **Archivo:** `includes/contador_visitas.php`
- **Acción:** Incrementa un contador y guarda la IP con timestamp en un **archivo JSON** (`data/contador_visitas.json`). Si la misma IP entra en menos de 15 minutos, no suma.
- **No usa base de datos.**  
- **Uso en index:** `$visitas = contadorVisitas();` y se muestra en el header (“Visitas X”).

---

## 7. Archivos que intervienen en el flujo del index

| Archivo                    | Rol |
|----------------------------|-----|
| `config.php`               | Constantes de BD, URL, sesión, zona horaria. |
| `includes/Database.php`    | Singleton de conexión MySQLi. |
| `includes/contador_visitas.php` | Contador en archivo (no BD). |
| `includes/index_bloques_data.php` | Parámetros GET, tablas 1/promocional/3, resultados y fixture (fechas, partidos, zona). |
| `index.php`                | Carga inicial, include del bloque de datos, datos extra (fecha en juego hoy, fixture con partidos), HTML completo. |
| `index_ajax.php`           | Misma lógica de datos vía GET + include; devuelve solo el HTML de las 3 columnas en JSON. |

---

## 8. Ejemplo de flujo de datos con una URL

**URL:**  
`index.php?division_1=2&categoria_3=5&fecha_resultados=3&fecha_fixture=4`

1. **config.php** define BD y entorno.
2. **index.php** carga:
   - Torneo activo desde `torneos`.
   - Zonas desde `zonas_torneo` (torneo activo).
   - Categorías desde `categorias`.
3. **index_bloques_data.php** recibe GET:
   - `division_ids[1] = 2`, `categoria_3_id = 5`, `fecha_resultados_get = 3`, `fecha_fixture_nav = 4`.
   - Lee `posiciones` + `descuentos` + `equipos_torneo` + `clubes` para:
     - Tabla general (zona 2, primeras 6 categorías).
     - Tabla promocional (zona 2, últimas 2 categorías).
     - Tabla por categoría (zona 2, categoría 5).
   - Lee `fechas_fixture` y `partidos` para:
     - Última fecha con resultados, lista de fechas, fecha 3 como “resultados”, fecha 4 como “fixture”.
     - Partidos de la fecha 3 (resultados por categoría) y de la fecha 4 (cruces para el fixture).
4. **index.php** (tras el include):
   - Consulta si existe fecha con `fecha_partido = hoy` en `fechas_fixture` → `$fecha_en_juego_hoy`.
   - Si hay torneo y zona, rearma resultados de la fecha 3 con más detalle (index usa su propio bucle de partidos por categoría) y fixture de la fecha 4.
5. **HTML:** Se pintan:
   - Cuadro “En juego hoy la fecha: N” (si aplica).
   - Columna 1: Tabla general Div. 2, Tabla promocional, Tabla categoría 5.
   - Columna 2: (espacios/publicidad), Fixture fecha 4 con “En vivo” si esa fecha es hoy.
   - Columna 3: Resultados fecha 3 con “En vivo” si esa fecha es hoy.

Si el usuario cambia a “Fecha siguiente” con la flecha:
- JavaScript pone `fecha_resultados=4` en un input oculto y llama a `index_ajax.php?…&fecha_resultados=4&…`.
- `index_ajax.php` repite el flujo con `fecha_resultados=4` y devuelve el HTML de las 3 columnas; el navegador reemplaza solo `#ajax-row-contenedor`.

---

## 9. Resumen final

- **index.php** es la página principal que muestra torneo activo, tablas (general, promocional, por categoría), fixture por fecha y resultados por fecha.
- Toda la información sale de **lecturas** a: `torneos`, `zonas_torneo`, `categorias`, `posiciones`, `descuentos`, `equipos_torneo`, `clubes`, `fechas_fixture`, `partidos`. **No se modifica ninguna tabla** desde index ni index_ajax.
- La navegación por división, categoría y fechas puede ser por **recarga** (form GET) o por **AJAX** (index_ajax.php devuelve HTML en JSON).
- El contador de visitas usa **archivo** (JSON), no base de datos.
- Los parámetros `division_1`, `categoria_3`, `fecha_resultados`, `fecha_fixture` gobiernan qué zona, categoría y fechas se muestran en cada bloque.
