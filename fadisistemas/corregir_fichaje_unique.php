<?php
/**
 * Script de una sola ejecución: corrige la restricción única de fichajes_torneo
 * para permitir fichar a la misma persona como jugador en distintos clubes en el mismo torneo.
 * Accedé una vez desde el navegador (ej. http://localhost/fadisistema/corregir_fichaje_unique.php)
 * y luego podés borrar este archivo.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/auth.php';
requireAuth();

header('Content-Type: text/html; charset=utf-8');
echo '<h1>Corrección de restricción de fichajes</h1>';

$db = Database::getInstance();
$conn = $db->getConnection();

// Ver qué índices únicos tiene la tabla
$r = $conn->query("SHOW INDEX FROM fichajes_torneo WHERE Non_unique = 0");
if (!$r) {
    echo '<p style="color:red;">Error: ' . htmlspecialchars($conn->error) . '</p>';
    exit;
}

$indices = [];
while ($row = $r->fetch_assoc()) {
    $key = $row['Key_name'];
    if (!isset($indices[$key])) $indices[$key] = [];
    $indices[$key][] = $row['Column_name'];
}

$tiene_viejo = isset($indices['unique_torneo_persona_funcion']);
$tiene_nuevo = isset($indices['unique_torneo_persona_funcion_club']);

if ($tiene_nuevo && !$tiene_viejo) {
    echo '<p style="color:green;">La tabla ya tiene la restricción correcta (unique_torneo_persona_funcion_club). No hace falta hacer nada.</p>';
    echo '<p><a href="fichaje.php">Volver a Fichaje</a></p>';
    exit;
}

$ok = true;
if ($tiene_viejo) {
    if ($conn->query("ALTER TABLE fichajes_torneo DROP INDEX unique_torneo_persona_funcion")) {
        echo '<p>Se eliminó la restricción antigua (unique_torneo_persona_funcion).</p>';
    } else {
        echo '<p style="color:red;">Error al eliminar restricción antigua: ' . htmlspecialchars($conn->error) . '</p>';
        $ok = false;
    }
}

if ($ok && !$tiene_nuevo) {
    if ($conn->query("ALTER TABLE fichajes_torneo ADD UNIQUE KEY unique_torneo_persona_funcion_club (torneo_id, persona_id, funcion, club_id)")) {
        echo '<p>Se agregó la restricción correcta. Ahora podés fichar a la misma persona en distintos clubes en el mismo torneo.</p>';
    } else {
        echo '<p style="color:red;">Error al agregar restricción: ' . htmlspecialchars($conn->error) . '</p>';
    }
} elseif ($ok) {
    echo '<p style="color:green;">Listo. Ya podés fichar a la misma persona en otro club.</p>';
}

echo '<p><a href="fichaje.php">Ir a Fichaje</a></p>';
