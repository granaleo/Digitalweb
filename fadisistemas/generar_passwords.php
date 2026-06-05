<?php
/**
 * Script para generar contraseñas hasheadas
 * Ejecutar una vez para obtener los hashes correctos de las contraseñas
 */

$passwords = [
    'admin123' => 'admin',
    'manager123' => 'manager',
    'editor123' => 'editor',
    'viewer123' => 'viewer'
];

echo "Contraseñas hasheadas para insertar en la base de datos:\n\n";

foreach ($passwords as $password => $usuario) {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    echo "Usuario: $usuario\n";
    echo "Contraseña: $password\n";
    echo "Hash: $hash\n\n";
}

echo "\n--- SQL para actualizar usuarios ---\n\n";

foreach ($passwords as $password => $usuario) {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    echo "UPDATE usuarios SET password = '$hash' WHERE usuario = '$usuario';\n";
}
