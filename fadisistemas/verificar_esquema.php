<?php
/**
 * Verifica si la base de datos tiene las tablas y columnas que espera la aplicación.
 * Útil para saber si en producción falta aplicar alguna migración (campo nuevo o tabla nueva).
 *
 * Uso: ejecutar en el navegador como admin, o por línea de comandos:
 *      php verificar_esquema.php
 *
 * Solo consulta INFORMATION_SCHEMA (lectura); no modifica datos.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';

// Exigir login admin si se accede por web
if (php_sapi_name() !== 'cli') {
    if (!estaAutenticado() || !esAdmin()) {
        header('Location: admin.php?error=sin_permisos');
        exit;
    }
}

$db = Database::getInstance();

// Esquema esperado: tablas que deben existir y columnas críticas (las que suelen agregarse en migraciones)
$esquema_esperado = [
    'torneos' => ['id', 'nombre', 'activo', 'equipos_por_division', 'principal', 'tipo_fixture_20'],
    'clubes' => ['id', 'nombre'],
    'categorias' => ['id', 'año_nacimiento', 'nombre'],
    'zonas_torneo' => ['id', 'torneo_id', 'nombre'],
    'equipos_torneo' => ['id', 'torneo_id', 'club_id', 'zona_id'],
    'fechas_fixture' => ['id', 'torneo_id', 'zona_id', 'numero_fecha'],
    'partidos' => ['id', 'torneo_id', 'equipo_local_id', 'equipo_visitante_id', 'arbitro_persona_id', 'arbitro_persona_id_2'],
    'personas' => ['id', 'nombre', 'apellido', 'dni'],
    'fichajes_torneo' => ['id', 'torneo_id', 'persona_id', 'club_id', 'funcion', 'liga_arbitro_id'],
    'usuarios' => ['id', 'usuario', 'nivel_acceso'],
    'informes_jornadas' => ['id', 'torneo_id', 'club_id_informante', 'informe_resumen'],
    'informes_jornadas_arbitro' => ['id', 'torneo_id', 'arbitro_persona_id', 'informe_resumen'],
    'planilla_partido' => [
        'id', 'torneo_id', 'club_local_id', 'club_visitante_id', 'partido_id',
        'cambio_local_1_sale', 'cambio_local_6_sale',
        'cambio_visitante_1_sale', 'cambio_visitante_6_sale',
    ],
    'planilla_linea' => ['id', 'planilla_partido_id', 'fichaje_id', 'goles', 'roja'],
    'planilla_incidencia_detalle' => ['id', 'torneo_id', 'partido_id', 'planilla_partido_id', 'tipo', 'origen'],
    'planilla_excluidos' => ['planilla_partido_id', 'fichaje_id'],
    'ligas_arbitros' => ['id', 'nombre'],
    'club_recusas_arbitro' => ['id', 'torneo_id', 'club_id', 'persona_id', 'motivo', 'activo'],
    'copa_penales' => ['torneo_id', 'zona_id', 'numero_fecha', 'equipo_local_id', 'equipo_visitante_id', 'ganador_penales'],
    'jugadores_torneo' => ['torneo_id', 'club_id', 'categoria_id', 'nombre', 'apellido'],
    'boletines' => ['id', 'tipo', 'titulo', 'ruta_archivo', 'fecha_publicacion'],
    'descargas' => ['id', 'tipo', 'titulo', 'ruta_archivo', 'fecha_publicacion'],
    'publicidad_bloques' => ['id', 'torneo_id', 'tipo', 'link_externo', 'link_instagram', 'link_facebook', 'link_tiktok', 'link_web', 'nota_imagen_ratio', 'activo', 'visible_pc', 'visible_mobile'],
    'publicidad_bloque_ubicaciones' => ['bloque_id', 'slot', 'sort_order'],
    'sitio_opciones' => ['clave', 'valor'],
];

$base = defined('DB_NAME') ? DB_NAME : '';
if ($base === '') {
    $r = @$db->query("SELECT DATABASE() AS db");
    if ($r && $row = $r->fetch_assoc() && !empty($row['db'])) {
        $base = $row['db'];
    }
}

$faltan_tablas = [];
$faltan_columnas = [];
$ok_tablas = 0;
$ok_columnas = 0;

$base_esc = $base !== '' ? "'" . $db->escape($base) . "'" : "DATABASE()";

foreach ($esquema_esperado as $tabla => $columnas) {
    $tabla_esc = "'" . $db->escape($tabla) . "'";
    $r = $db->query("
        SELECT COLUMN_NAME
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = $base_esc
          AND TABLE_NAME = $tabla_esc
    ");
    if (!$r) {
        $faltan_tablas[] = $tabla;
        continue;
    }
    $existentes = [];
    while ($row = $r->fetch_assoc()) {
        $existentes[] = $row['COLUMN_NAME'];
    }
    if (count($existentes) === 0) {
        $faltan_tablas[] = $tabla;
        continue;
    }
    $ok_tablas++;
    foreach ($columnas as $col) {
        if (in_array($col, $existentes)) {
            $ok_columnas++;
        } else {
            $faltan_columnas[] = $tabla . '.' . $col;
        }
    }
}

$es_cli = (php_sapi_name() === 'cli');
function salida($msg, $es_cli) {
    if ($es_cli) {
        echo $msg . "\n";
    } else {
        echo $msg . "<br>";
    }
}

if (!$es_cli) {
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Verificar esquema</title>";
    echo "<link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'></head><body class='p-4'>";
    echo "<h1>Verificación del esquema de la base de datos</h1>";
    if ($base) {
        echo "<p class='text-muted'>Base de datos: <strong>" . htmlspecialchars($base) . "</strong></p>";
    }
    echo "<div class='alert " . (count($faltan_tablas) === 0 && count($faltan_columnas) === 0 ? 'alert-success' : 'alert-warning') . "'>";
}

if (count($faltan_tablas) === 0 && count($faltan_columnas) === 0) {
    salida("✓ Todas las tablas y columnas esperadas existen. El esquema está al día.", $es_cli);
} else {
    if (count($faltan_tablas) > 0) {
        salida("✗ Tablas que no existen: " . implode(', ', $faltan_tablas) . ". Ejecutá database_completo.sql o migracion_completa.sql.", $es_cli);
    }
    if (count($faltan_columnas) > 0) {
        salida("✗ Columnas que no existen (faltan migraciones): " . implode(', ', $faltan_columnas) . ". Ejecutá migracion_completa.sql.", $es_cli);
    }
}

if (!$es_cli) {
    echo "</div>";
    echo "<p><a href='admin.php' class='btn btn-secondary'>Volver al panel</a></p>";
    echo "</body></html>";
}
