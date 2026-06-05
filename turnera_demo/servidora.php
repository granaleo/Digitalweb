<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terminal Servidora - Sistema de Turnera</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            background: #000;
            color: #fff;
            font-family: 'Arial', sans-serif;
            overflow: hidden;
            height: 100vh;
        }
        .main-container {
            display: flex;
            height: 100vh;
        }
        .container {
            flex: 1;
            height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        .status-display {
            text-align: center;
            width: 100%;
        }
        .mensaje-principal {
            font-size: 4rem;
            font-weight: bold;
            margin: 20px 0;
            text-shadow: 0 0 30px rgba(255,255,255,0.5);
            animation: pulse 2s infinite;
        }
        .numero-caja {
            font-size: 12rem;
            font-weight: bold;
            color: #00ff00;
            text-shadow: 0 0 50px rgba(0,255,0,0.8);
            margin: 20px 0;
            animation: glow 1.5s infinite alternate;
        }
        .mensaje-secundario {
            font-size: 2rem;
            margin: 20px 0;
            opacity: 0.9;
        }
        .estado-inicial {
            font-size: 2.5rem;
            opacity: 0.7;
            margin-top: 50px;
        }
        .historial-panel {
            width: 350px;
            background: rgba(255,255,255,0.1);
            border-left: 2px solid rgba(255,255,255,0.3);
            padding: 20px;
            overflow-y: auto;
            backdrop-filter: blur(10px);
        }
        .historial-header {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid rgba(255,255,255,0.3);
            text-align: center;
        }
        .historial-item {
            background: rgba(255,255,255,0.1);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid #00ff00;
            transition: all 0.3s;
        }
        .historial-item:hover {
            background: rgba(255,255,255,0.2);
            transform: translateX(-5px);
        }
        .historial-caja {
            font-size: 1.8rem;
            font-weight: bold;
            color: #00ff00;
            margin-bottom: 5px;
        }
        .historial-tiempo {
            font-size: 0.9rem;
            opacity: 0.7;
        }
        .historial-vacio {
            text-align: center;
            padding: 40px 20px;
            opacity: 0.5;
            font-size: 1.2rem;
        }
        .btn-borrar-historial {
            background: rgba(220, 53, 69, 0.3);
            color: white;
            border: 1px solid rgba(220, 53, 69, 0.5);
            padding: 10px 15px;
            border-radius: 8px;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
            margin-top: 15px;
            text-align: center;
        }
        .btn-borrar-historial:hover {
            background: rgba(220, 53, 69, 0.5);
            border-color: rgba(220, 53, 69, 0.8);
            transform: translateY(-2px);
        }
        .header {
            position: absolute;
            top: 20px;
            left: 20px;
            font-size: 1.5rem;
            opacity: 0.8;
        }
        .footer {
            position: absolute;
            bottom: 20px;
            right: 20px;
            font-size: 1rem;
            opacity: 0.6;
        }
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        @keyframes glow {
            from { text-shadow: 0 0 50px rgba(0,255,0,0.8); }
            to { text-shadow: 0 0 80px rgba(0,255,0,1), 0 0 100px rgba(0,255,0,0.8); }
        }
        .hidden {
            display: none;
        }
    </style>
</head>
<body>
    <div class="header">
        <i class="fas fa-desktop me-2"></i>Terminal Servidora
    </div>
    
    <div class="main-container">
        <div class="container">
            <div class="status-display">
                <!-- Estado inicial -->
                <div id="estadoInicial" class="estado-inicial">
                    <i class="fas fa-shopping-cart fa-3x mb-3 d-block"></i>
                    Esperando llamada de caja...
                </div>
                
                <!-- Mensaje cuando hay caja disponible -->
                <div id="mensajeCaja" class="hidden">
                    <div class="mensaje-principal">PASE POR</div>
                    <div class="numero-caja" id="numeroCaja">CAJA 00</div>
                </div>
            </div>
        </div>
        
        <!-- Panel de historial -->
        <div class="historial-panel">
            <div class="historial-header">
                <i class="fas fa-history me-2"></i>Últimas Llamadas
            </div>
            <div id="historialLista">
                <!-- El historial se cargará dinámicamente -->
            </div>
        </div>
    </div>
    
    <div class="footer">
        <i class="fas fa-sync-alt me-1"></i>Actualizando...
    </div>

    <script>
        function formatearTiempo(timestamp) {
            const ahora = Math.floor(Date.now() / 1000);
            const diferencia = ahora - timestamp;
            
            if (diferencia < 60) {
                return 'Hace ' + diferencia + ' seg';
            } else if (diferencia < 3600) {
                const minutos = Math.floor(diferencia / 60);
                return 'Hace ' + minutos + ' min';
            } else {
                const horas = Math.floor(diferencia / 3600);
                return 'Hace ' + horas + ' h';
            }
        }

        function actualizarHistorial(historial) {
            const historialLista = document.getElementById('historialLista');
            
            historialLista.innerHTML = '';
            
            if (historial.length === 0) {
                historialLista.innerHTML = '<div class="historial-vacio"><i class="fas fa-inbox fa-2x mb-3 d-block"></i>No hay llamadas recientes</div>';
                return;
            }
            
            // Limitar a las últimas 5 llamadas
            const historialLimitado = historial.slice(0, 5);
            
            historialLimitado.forEach((item, index) => {
                const historialItem = document.createElement('div');
                historialItem.className = 'historial-item';
                historialItem.setAttribute('data-timestamp', item.timestamp);
                historialItem.innerHTML = `
                    <div class="historial-caja">Caja Nº ${String(item.caja).padStart(2, '0')}</div>
                    <div class="historial-tiempo" data-timestamp="${item.timestamp}">${formatearTiempo(item.timestamp)}</div>
                `;
                historialLista.appendChild(historialItem);
            });
            
            // Agregar botón de borrar historial después del último ítem
            const btnBorrar = document.createElement('button');
            btnBorrar.className = 'btn-borrar-historial';
            btnBorrar.innerHTML = '<i class="fas fa-trash-alt me-2"></i>Borrar el historial';
            btnBorrar.onclick = borrarHistorial;
            historialLista.appendChild(btnBorrar);
        }

        function borrarHistorial() {
            if (confirm('¿Está seguro que desea borrar todo el historial de llamadas?')) {
                fetch('api.php?action=borrarHistorial')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Actualizar el historial inmediatamente
                            actualizarEstado();
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Error al borrar el historial');
                    });
            }
        }

        function actualizarTiemposHistorial() {
            const tiempos = document.querySelectorAll('.historial-tiempo[data-timestamp]');
            tiempos.forEach(tiempo => {
                const timestamp = parseInt(tiempo.getAttribute('data-timestamp'));
                tiempo.textContent = formatearTiempo(timestamp);
            });
        }

        function actualizarEstado() {
            fetch('api.php?action=getEstado')
                .then(response => response.json())
                .then(data => {
                    if (data.cajaActiva !== null && data.cajaActiva > 0) {
                        // Mostrar mensaje de caja
                        document.getElementById('estadoInicial').classList.add('hidden');
                        document.getElementById('mensajeCaja').classList.remove('hidden');
                        document.getElementById('numeroCaja').textContent = 'CAJA ' + String(data.cajaActiva).padStart(2, '0');
                    } else {
                        // Mostrar estado inicial
                        document.getElementById('estadoInicial').classList.remove('hidden');
                        document.getElementById('mensajeCaja').classList.add('hidden');
                    }
                    
                    // Actualizar historial
                    actualizarHistorial(data.historial || []);
                })
                .catch(error => {
                    console.error('Error:', error);
                });
        }

        // Actualizar cada segundo
        setInterval(actualizarEstado, 1000);
        
        // Actualizar tiempos del historial cada segundo
        setInterval(actualizarTiemposHistorial, 1000);
        
        // Actualizar inmediatamente al cargar
        actualizarEstado();
    </script>
</body>
</html>

