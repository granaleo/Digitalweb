<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$dataFile = __DIR__ . '/data/estado.json';

// Crear directorio data si no existe
if (!file_exists(__DIR__ . '/data')) {
    mkdir(__DIR__ . '/data', 0777, true);
}

// Inicializar archivo si no existe
if (!file_exists($dataFile)) {
    file_put_contents($dataFile, json_encode([
        'cajaActiva' => null, 
        'timestamp' => time(),
        'historial' => [],
        'siguienteCaja' => null,
        'timestampSiguiente' => null
    ]));
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'llamarCliente':
        $numeroCaja = intval($_GET['caja'] ?? 0);
        
        if ($numeroCaja >= 1 && $numeroCaja <= 12) {
            $estado = json_decode(file_get_contents($dataFile), true);
            $historial = $estado['historial'] ?? [];
            $tiempoActual = time();
            
            // Verificar si hay una caja activa y si han pasado al menos 2 segundos
            $cajaActiva = $estado['cajaActiva'] ?? null;
            $timestampActiva = $estado['timestamp'] ?? 0;
            $tiempoDesdeActiva = $tiempoActual - $timestampActiva;
            
            // Si hay una caja activa y no han pasado 2 segundos, guardar como siguiente caja
            if ($cajaActiva !== null && $cajaActiva !== $numeroCaja && $tiempoDesdeActiva < 2) {
                // Agregar nueva llamada al historial
                array_unshift($historial, [
                    'caja' => $numeroCaja,
                    'timestamp' => $tiempoActual
                ]);
                
                // Mantener solo las últimas 5 llamadas
                $historial = array_slice($historial, 0, 5);
                
                // Guardar como siguiente caja a activar
                $estado['historial'] = $historial;
                $estado['siguienteCaja'] = $numeroCaja;
                $estado['timestampSiguiente'] = $tiempoActual;
                
                file_put_contents($dataFile, json_encode($estado));
                
                echo json_encode([
                    'success' => true,
                    'caja' => $numeroCaja,
                    'message' => "Caja $numeroCaja en cola",
                    'esperando' => true,
                    'tiempoRestante' => 2 - $tiempoDesdeActiva
                ]);
            } else {
                // Si no hay caja activa o han pasado 2 segundos, cambiar inmediatamente
                // Agregar nueva llamada al historial
                array_unshift($historial, [
                    'caja' => $numeroCaja,
                    'timestamp' => $tiempoActual
                ]);
                
                // Mantener solo las últimas 5 llamadas
                $historial = array_slice($historial, 0, 5);
                
                $estado = [
                    'cajaActiva' => $numeroCaja,
                    'timestamp' => $tiempoActual,
                    'historial' => $historial,
                    'siguienteCaja' => null,
                    'timestampSiguiente' => null
                ];
                
                file_put_contents($dataFile, json_encode($estado));
                
                echo json_encode([
                    'success' => true,
                    'caja' => $numeroCaja,
                    'message' => "Caja $numeroCaja activada"
                ]);
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Número de caja inválido'
            ]);
        }
        break;
        
    case 'getEstado':
        $estado = json_decode(file_get_contents($dataFile), true);
        $tiempoActual = time();
        
        // Verificar si hay una siguiente caja pendiente y si han pasado 2 segundos desde la caja actual
        $cajaActiva = $estado['cajaActiva'] ?? null;
        $timestampActiva = $estado['timestamp'] ?? 0;
        $siguienteCaja = $estado['siguienteCaja'] ?? null;
        
        if ($cajaActiva !== null && $siguienteCaja !== null) {
            $tiempoDesdeActiva = $tiempoActual - $timestampActiva;
            
            // Si han pasado 2 segundos desde que se activó la caja actual, activar la siguiente
            if ($tiempoDesdeActiva >= 2) {
                $historial = $estado['historial'] ?? [];
                
                $estado = [
                    'cajaActiva' => $siguienteCaja,
                    'timestamp' => $tiempoActual,
                    'historial' => $historial,
                    'siguienteCaja' => null,
                    'timestampSiguiente' => null
                ];
                
                file_put_contents($dataFile, json_encode($estado));
                $cajaActiva = $siguienteCaja;
                $timestampActiva = $tiempoActual;
            }
        }
        
        // Si la caja fue activada hace más de 10 segundos, resetear solo la caja activa
        if ($cajaActiva !== null && ($tiempoActual - $timestampActiva) > 10) {
            $historial = $estado['historial'] ?? [];
            // Limitar historial a 5 llamadas
            $historial = array_slice($historial, 0, 5);
            $estado = [
                'cajaActiva' => null, 
                'timestamp' => $tiempoActual,
                'historial' => $historial,
                'siguienteCaja' => null,
                'timestampSiguiente' => null
            ];
            file_put_contents($dataFile, json_encode($estado));
            $cajaActiva = null;
        }
        
        // Asegurar que el historial tenga máximo 5 llamadas
        $historial = $estado['historial'] ?? [];
        $historial = array_slice($historial, 0, 5);
        
        echo json_encode([
            'cajaActiva' => $cajaActiva,
            'timestamp' => $estado['timestamp'] ?? $tiempoActual,
            'historial' => $historial,
            'siguienteCaja' => $estado['siguienteCaja'] ?? null
        ]);
        break;
        
    case 'resetear':
        $estado = [
            'cajaActiva' => null, 
            'timestamp' => time(),
            'historial' => [],
            'siguienteCaja' => null,
            'timestampSiguiente' => null
        ];
        file_put_contents($dataFile, json_encode($estado));
        
        echo json_encode([
            'success' => true,
            'message' => 'Estado resetado'
        ]);
        break;
        
    case 'borrarHistorial':
        $estado = json_decode(file_get_contents($dataFile), true);
        $estado['historial'] = [];
        file_put_contents($dataFile, json_encode($estado));
        
        echo json_encode([
            'success' => true,
            'message' => 'Historial borrado'
        ]);
        break;
        
    default:
        echo json_encode([
            'error' => 'Acción no válida'
        ]);
        break;
}
?>

