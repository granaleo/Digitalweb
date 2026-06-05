# Sistema FADI – Descripción para Clientes
## Federación Argentina de Deportes Infantiles

---

## 1. Resumen general

El **Sistema FADI** es una plataforma web integral para la gestión de ligas de fútbol infantil. Permite administrar torneos, clubes, fichajes, resultados, tablas de posiciones, fixtures y accesos, con un panel público para consulta y un panel de administración con control de usuarios y permisos.

---

## 2. Sitio público

### 2.1 Página principal (index.php)

- **Tabla general de posiciones**: Muestra la sumatoria de puntos de las primeras categorías (general) por división.
- **Tabla promocional**: Posiciones de las últimas dos categorías.
- **Resultados de la última fecha**: Partidos jugados con resultados por categoría.
- **Próximas fechas / Fixture**: Partidos a jugar con fecha y local/visitante.
- **Bloque por categoría**: Tabla de posiciones para una categoría seleccionada.
- **Selector de división**: Cambiar entre divisiones/zona.
- **Selector de categoría**: Ver una categoría específica.
- **Cuadros de publicidad**: Espacios configurables para banners o información institucional.

### 2.2 Tablas (ver_tablas.php)

- Tablas de posiciones por división y categoría.
- Tabla general (suma de varias categorías).
- Tabla promocional (últimas categorías).
- Descuentos de puntos aplicados según configuración.

### 2.3 Fixture (ver_fixture.php)

- Fixture completo por división.
- Fechas con equipos local/visitante.
- Información de sede de juego (dirección) si está cargada en el club.

### 2.4 Delegados (login_delegado.php)

- Acceso exclusivo para delegados y representantes habilitados.
- Ingreso con **DNI** + **fecha de nacimiento** (y PIN opcional).
- Tras el login, redirección directa a la carga de resultados de su club.

---

## 3. Panel de administración

### 3.1 Torneos

- Crear, editar y activar torneos.
- Definir divisiones (zonas) y asignar clubes.
- Crear equipos por club y por categoría.
- Copiar torneo desde uno existente.
- Tipos de fixture para 20 equipos: Apertura, Clausura o Completo.
- Generación automática del fixture al crear torneo (según plantillas).

### 3.2 Clubes

- Alta, edición y baja de clubes.
- Datos: nombre, dirección, sede de juego, teléfonos, email, redes sociales, año de fundación, contacto principal.
- Subida de escudo.
- Estado activo/inactivo.

### 3.3 Fichaje

- **Fichaje DNI x club**: Escanear el código de barras PDF417 del DNI con la cámara. Los datos (DNI, nombre, apellido, fecha de nacimiento) se cargan automáticamente. Si faltan datos, se puede completar en el mismo formulario y fichar.
- **Fichaje por club**: Selección de club, categoría y función; búsqueda por DNI o alta manual de persona.
- **Fichaje individual**: Buscar persona por DNI y fichar en un club con función (jugador, delegado, representante, etc.).
- **Alta de persona**: Crear/editar personas con datos completos (foto 4×4, email, teléfono, etc.).
- **Fichajes duplicados**: Detección y gestión de jugadores fichados en más de un club.
- Determinación automática de función (jugador/delegado) según fecha de nacimiento y categorías.

### 3.4 Ver carnets

- Consulta y visualización de carnets en línea (módulo en desarrollo).

### 3.5 Cargar resultados

- Carga de resultados por fecha, división y enfrentamiento.
- Múltiples categorías por partido (todas en un solo formulario).
- Actualización automática de tablas de posiciones.
- **Delegados**: Solo pueden cargar resultados de la fecha del día y solo de partidos donde participa su club.

### 3.6 Carga resultados full

- Carga masiva de la planilla de juego (módulo en desarrollo).

### 3.7 Tablas de posiciones

- Ver tablas por división y categoría.
- Aplicación de descuentos de puntos.
- Tabla general y promocional.

### 3.8 Manejo de descuentos

- Descuentos de puntos por equipo.
- Tipos: **oficiales** (general), **promocional** (últimas categorías), **por categoría**.
- Asignación a fecha y categoría específica.
- Edición y eliminación.

### 3.9 Boletines informativos

- Gestión de boletines informativos (módulo en desarrollo).

### 3.10 Boletines tribunal

- Gestión de boletines del tribunal (módulo en desarrollo).

### 3.11 Carga de informes de jornadas

- Informes de delegados por jornada (módulo en desarrollo).

### 3.12 Carga informes de árbitros

- Carga de informes de árbitros. Solo visible para administradores (no para delegados).

### 3.13 Plantillas de fixture

- Plantillas predefinidas para 18 y 20 equipos.
- Define los enfrentamientos por fecha (local vs visitante).
- Permite cargar/editar plantillas para generar fixtures automáticamente.

### 3.14 Cargar fixture

- Carga del fixture completo por división usando las plantillas.
- Opción de cargar todas las divisiones o una sola.
- Opción de recargar (sobrescribir) fixture existente.
- Genera partidos por fecha, categoría y equipos.

### 3.15 Estadísticas

- Consulta de estadísticas (módulo en desarrollo).

### 3.16 Manejo de usuarios

- Alta, baja y edición de usuarios del sistema.
- Niveles: **admin**, **manager**, **editor**.
- Permisos por módulo (torneos, clubes, fichaje, resultados, tablas, descuentos, boletines, informes, fixture, estadísticas, backup, accesos de delegados, auditoría).
- Requiere clave de administrador para cambios sensibles.

### 3.17 Registro de auditoría

- Registro de acciones: quién realizó cada operación y cuándo.
- Módulos auditados: fichaje, usuarios, accesos de delegados, fixture, descuentos, torneos, resultados, clubes, login.

### 3.18 Accesos de delegados

- Habilitar o deshabilitar el acceso al sistema para delegados/representantes fichados.
- Asignar o quitar PIN opcional (además de DNI + fecha de nacimiento).
- Listado de delegados/representantes con estado de acceso.
- Filtros por club y función (delegado/representante).

### 3.19 Backup / Restore

- **Backup total**: Exporta todas las tablas del sistema (torneos, clubes, resultados, posiciones, fixture, etc.).
- **Backup por fecha**: Exporta partidos de un rango de fechas del torneo.
- **Restore total**: Restaura desde un archivo de backup total.
- **Restore por fecha**: Restaura partidos en un rango de fechas y recalcula posiciones.
- Descarga de archivos .sql para respaldo local.

### 3.20 Planillas de juego

- Impresión de planillas de juego (módulo en desarrollo).

### 3.21 Planillas de resultados

- Impresión de planillas de resultados (módulo en desarrollo).

### 3.22 Planillas de fichaje

- Impresión de planillas de fichaje (módulo en desarrollo).

### 3.23 Ver sitio público

- Enlace para abrir el sitio público en una nueva pestaña.

---

## 4. Usuarios y permisos

| Nivel   | Descripción                                                                 |
|---------|-----------------------------------------------------------------------------|
| Admin   | Acceso total; puede gestionar usuarios, permisos y todas las funciones.     |
| Manager | Gestión completa de torneos, clubes, fichaje, fixture, descuentos.          |
| Editor  | Acceso según permisos asignados por módulo.                                 |
| Delegado| Acceso limitado: carga de resultados de su club (solo fecha del día), informes de jornadas. No ve informes de árbitros ni otras secciones administrativas. |

---

## 5. Roles especiales

### Delegados y representantes

- Fichados como delegado o representante de un club.
- Necesitan acceso habilitado en “Accesos de delegados”.
- Ingresan con DNI + fecha de nacimiento (y PIN si se configuró).
- Pueden cargar resultados solo de partidos donde participa su club y solo de la fecha del día.

---

## 6. Características técnicas

- Desarrollo en **PHP** con base de datos **MySQL**.
- Interfaz responsiva (Bootstrap 5).
- Escaneo de DNI mediante código PDF417 (lector con cámara).
- Foto 4×4 para carnets (captura o subida).
- Sistema de auditoría para trazabilidad de operaciones.
- Sistema de permisos flexible por usuario y módulo.
- Backup y restauración de datos.
- Zona horaria Argentina.

---

## 7. Módulos en desarrollo

- Ver carnets online  
- Carga full planilla de juego  
- Planillas de juego (impresión)  
- Planillas de resultados (impresión)  
- Planillas de fichaje (impresión)  
- Boletines informativos  
- Boletines tribunal  
- Carga de informes de jornadas (delegados)  
- Carga informes de árbitros  
- Estadísticas  

---

*Documento actualizado a febrero de 2025. Para más información o soporte, contactar al administrador del sistema.*
