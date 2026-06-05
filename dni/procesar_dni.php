<?php
header('Content-Type: application/json');

if (isset($_POST['datos_dni'])) {
    $raw = $_POST['datos_dni'];
    
    // El formato del DNI argentino suele ser: 
    // 00000000000 @ APELLIDO @ NOMBRE @ M @ DNI @ EJEMPLAR @ FECHA_NAC @ FECHA_EMISION @ 20
    $datos = explode('@', $raw);

    // Verificamos que tenga la cantidad mínima de campos
    if (count($datos) >= 5) {
        $respuesta = [
            'status'   => 'success',
            'tramite'  => trim($datos[0]),
            'apellido' => trim($datos[1]),
            'nombre'   => trim($datos[2]),
            'genero'   => trim($datos[3]),
            'dni'      => trim($datos[4]),
            'ejemplar' => trim($datos[5] ?? 'N/A'),
            'nacimiento' => trim($datos[6] ?? 'N/A')
        ];
        echo json_encode($respuesta);
    } else {
        echo json_encode([
            'status' => 'error', 
            'message' => 'Código leído pero formato no reconocido.'
        ]);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'No se recibieron datos.']);
}