<?php
/**
 * Script de instalación del sistema de usuarios
 * Ejecutar una vez después de crear la tabla usuarios
 */

require_once 'config.php';
require_once 'includes/Database.php';

$db = Database::getInstance();

// Verificar si la tabla existe
$check_table = $db->query("SHOW TABLES LIKE 'usuarios'");
if (!$check_table || $check_table->num_rows == 0) {
    die("Error: La tabla 'usuarios' no existe. Por favor, ejecuta primero usuarios_migracion.sql\n");
}

// Verificar si ya hay usuarios
$check_users = $db->query("SELECT COUNT(*) as total FROM usuarios");
$total = $check_users->fetch_assoc()['total'];

if ($total > 0) {
    echo "Ya existen usuarios en la base de datos. ¿Deseas actualizar las contraseñas? (s/n): ";
    $handle = fopen("php://stdin", "r");
    $line = fgets($handle);
    fclose($handle);
    if (trim(strtolower($line)) !== 's') {
        echo "Operación cancelada.\n";
        exit;
    }
}

// Generar hashes de contraseñas
$usuarios = [
    [
        'usuario' => 'admin',
        'password' => 'admin123',
        'nombre_completo' => 'Administrador Principal',
        'nivel_acceso' => 'admin',
        'email' => 'admin@sistema.com'
    ],
    [
        'usuario' => 'manager',
        'password' => 'manager123',
        'nombre_completo' => 'Gestor de Torneos',
        'nivel_acceso' => 'manager',
        'email' => 'manager@sistema.com'
    ],
    [
        'usuario' => 'editor',
        'password' => 'editor123',
        'nombre_completo' => 'Editor de Resultados',
        'nivel_acceso' => 'editor',
        'email' => 'editor@sistema.com'
    ],
    [
        'usuario' => 'viewer',
        'password' => 'viewer123',
        'nombre_completo' => 'Visualizador',
        'nivel_acceso' => 'viewer',
        'email' => 'viewer@sistema.com'
    ]
];

echo "Instalando usuarios...\n\n";

foreach ($usuarios as $user) {
    $hash = password_hash($user['password'], PASSWORD_DEFAULT);
    $usuario = $db->escape($user['usuario']);
    $nombre = $db->escape($user['nombre_completo']);
    $nivel = $db->escape($user['nivel_acceso']);
    $email = $db->escape($user['email']);
    
    $sql = "INSERT INTO usuarios (usuario, password, nombre_completo, nivel_acceso, activo, email) 
            VALUES ('$usuario', '$hash', '$nombre', '$nivel', 1, '$email')
            ON DUPLICATE KEY UPDATE 
            password = '$hash',
            nombre_completo = '$nombre',
            nivel_acceso = '$nivel',
            activo = 1,
            email = '$email'";
    
    if ($db->query($sql)) {
        echo "✓ Usuario '{$user['usuario']}' instalado/actualizado correctamente\n";
    } else {
        echo "✗ Error al instalar usuario '{$user['usuario']}': " . $db->error . "\n";
    }
}

echo "\n¡Instalación completada!\n\n";
echo "Usuarios creados:\n";
echo "- admin / admin123 (Administrador - acceso total)\n";
echo "- manager / manager123 (Gestor - gestión de torneos, clubes, etc.)\n";
echo "- editor / editor123 (Editor - carga de resultados)\n";
echo "- viewer / viewer123 (Visualizador - solo lectura)\n";
echo "\nIMPORTANTE: Cambia las contraseñas después del primer acceso.\n";
