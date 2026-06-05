# Sistema de Gestión de Liga de Fútbol Infantil

Sistema web desarrollado en PHP y MySQL para la gestión de una liga de fútbol infantil con múltiples torneos, zonas y categorías.

## Características Principales

- **Gestión de Múltiples Torneos**: Cada torneo queda registrado con su historial completo
- **5 Zonas**: A, B, C, D, E con 18 o 20 equipos cada una (no existe división F)
- **8 Categorías**: Según año de nacimiento (2013 a 2020)
- **Carga de Resultados**: Sistema para cargar resultados de partidos
- **Tablas de Posiciones**: Actualización automática por zona y categoría
- **Fixture**: Gestión de fechas y partidos del torneo
- **Ascensos y Descensos**: Preparado para gestionar movimientos entre torneos

## Requisitos

- PHP 7.4 o superior
- MySQL 5.7 o superior (o MariaDB)
- Servidor web (Apache/Nginx) o XAMPP
- Navegador web moderno

## Instalación

1. **Clonar o copiar los archivos** en la carpeta de tu servidor web (ej: `htdocs` en XAMPP)

2. **Crear la base de datos**:
   - Abre phpMyAdmin o tu cliente MySQL
   - Ejecuta el archivo `database.sql` para crear la base de datos y todas las tablas

3. **Configurar la conexión**:
   - Edita el archivo `config.php` y ajusta los datos de conexión si es necesario:
     ```php
     define('DB_HOST', 'localhost');
     define('DB_USER', 'root');
     define('DB_PASS', '');
     define('DB_NAME', 'liga_futbol_infantil');
     ```

4. **Acceder al sistema**:
   - Abre tu navegador y ve a: `http://localhost/fadisistema`

## Estructura del Proyecto

```
fadisistema/
├── assets/
│   └── css/
│       └── style.css          # Estilos CSS
├── includes/
│   ├── Database.php           # Clase de conexión a BD
│   └── actualizar_posiciones.php  # Función para actualizar tablas
├── config.php                 # Configuración general
├── database.sql               # Script SQL de creación
├── index.php                  # Página principal
├── torneos.php                # Gestión de torneos
├── resultados.php             # Carga de resultados
├── tablas.php                 # Visualización de tablas
└── fixture.php                # Gestión del fixture
```

## Uso del Sistema

### 1. Crear un Torneo

1. Ve a **Torneos** en el menú
2. Completa el formulario "Crear Nuevo Torneo":
   - Nombre del torneo
   - Año
   - Fechas de inicio y fin (opcional)
3. Haz clic en "Crear Torneo"
4. El sistema creará automáticamente:
   - Las 5 zonas (A a E)
   - La asignación de los 108 equipos a las zonas

### 2. Activar un Torneo

1. En la lista de torneos, haz clic en **"Activar"** en el torneo que deseas usar
2. Solo puede haber un torneo activo a la vez

### 3. Crear Fechas del Fixture

1. Ve a **Fixture**
2. Completa el formulario "Crear Nueva Fecha":
   - Selecciona la zona (o "Todas las zonas")
   - Número de fecha
   - Fecha del partido (opcional)
3. Haz clic en "Crear Fecha"

### 4. Crear Partidos para una Fecha

1. En **Fixture**, completa el formulario "Crear Partidos para Fecha":
   - Selecciona la zona
   - Selecciona la categoría
   - Selecciona la fecha del fixture
2. Haz clic en "Crear Partidos"
3. El sistema creará los partidos automáticamente (por ahora de forma simple: equipo 1 vs 2, 3 vs 4, etc.)

**Nota**: El sistema de creación automática de partidos es básico. Puedes modificarlo en `fixture.php` para implementar tu lógica específica de emparejamiento.

### 5. Cargar Resultados

1. Ve a **Cargar Resultados**
2. Selecciona:
   - Zona
   - Categoría
   - Fecha
3. Completa los goles de cada partido
4. Haz clic en "Guardar"
5. Las tablas de posiciones se actualizarán automáticamente

### 6. Ver Tablas de Posiciones

1. Ve a **Tablas de Posiciones**
2. Selecciona la zona y categoría
3. Verás la tabla completa con todas las estadísticas

## Estructura de la Base de Datos

- **torneos**: Información de cada torneo
- **clubes**: Maestra de todos los clubes
- **categorias**: Categorías por año de nacimiento
- **zonas_torneo**: Zonas específicas de cada torneo
- **equipos_torneo**: Relación club-zona en cada torneo
- **jugadores_torneo**: Jugadores por torneo
- **fechas_fixture**: Fechas del fixture por torneo
- **partidos**: Partidos con resultados
- **posiciones**: Tabla de posiciones (se actualiza automáticamente)
- **ascensos_descensos**: Registro de movimientos entre torneos

## Notas Importantes

- **Fixture Manual**: El sistema está preparado para que cargues el fixture manualmente fecha por fecha
- **Actualización de Posiciones**: Se actualiza automáticamente al cargar resultados
- **Múltiples Torneos**: Cada torneo mantiene su historial independiente
- **Ascensos y Descensos**: La tabla está preparada pero la funcionalidad de gestión aún no está implementada en la interfaz

## Próximas Mejoras Sugeridas

- Sistema de autenticación de usuarios
- Interfaz para gestionar ascensos y descensos
- Exportación de tablas a PDF/Excel
- Historial de partidos por equipo
- Estadísticas avanzadas
- Panel de administración más completo

## Soporte

Para dudas o problemas, revisa el código fuente o contacta al desarrollador.

---

**Desarrollado para la gestión de Liga de Fútbol Infantil**
