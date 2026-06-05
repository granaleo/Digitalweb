<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Cajas - Sistema de Turnera</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
        }
        .header-section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        .cajas-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .caja-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s;
        }
        .caja-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        .caja-numero {
            font-size: 3rem;
            font-weight: bold;
            color: #667eea;
            margin: 15px 0;
        }
        .btn-llamar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            font-size: 1.2rem;
            border-radius: 10px;
            width: 100%;
            transition: all 0.3s;
            margin-top: 15px;
        }
        .btn-llamar:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        .btn-llamar:active {
            transform: scale(0.95);
        }
        .btn-llamar:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
        }
        .estado-activo {
            background: #28a745;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.9rem;
            margin-top: 10px;
            display: inline-block;
        }
        .btn-volver {
            position: absolute;
            top: 20px;
            left: 20px;
            background: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            color: #667eea;
            font-weight: bold;
            text-decoration: none;
        }
        .btn-volver:hover {
            background: #f8f9fa;
            color: #764ba2;
        }
        .feedback-message {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: rgba(0,0,0,0.9);
            color: white;
            padding: 30px 50px;
            border-radius: 15px;
            font-size: 2rem;
            z-index: 1000;
            display: none;
        }
        .feedback-message.show {
            display: block;
            animation: fadeInOut 2s;
        }
        @keyframes fadeInOut {
            0%, 100% { opacity: 0; transform: translate(-50%, -50%) scale(0.8); }
            50% { opacity: 1; transform: translate(-50%, -50%) scale(1); }
        }
    </style>
</head>
<body>
    <a href="index.php" class="btn-volver">
        <i class="fas fa-arrow-left me-2"></i>Volver
    </a>

    <div class="container">
        <div class="header-section text-center">
            <h1><i class="fas fa-cash-register me-2"></i>Gestión de Cajas</h1>
            <p class="lead">Seleccione la caja que desea activar</p>
        </div>

        <div class="cajas-grid" id="cajasGrid">
            <!-- Las cajas se generarán dinámicamente -->
        </div>
    </div>

    <div class="feedback-message" id="feedbackMessage">
        <i class="fas fa-check-circle me-2"></i>Caja activada
    </div>

    <script>
        // Generar las 12 cajas
        const cajasGrid = document.getElementById('cajasGrid');
        
        for (let i = 1; i <= 12; i++) {
            const cajaCard = document.createElement('div');
            cajaCard.className = 'caja-card';
            cajaCard.innerHTML = `
                <i class="fas fa-cash-register fa-3x mb-3" style="color: #667eea;"></i>
                <div class="caja-numero">Caja ${i}</div>
                <button class="btn-llamar" onclick="llamarCliente(${i})">
                    <i class="fas fa-bell me-2"></i>Llamar Cliente
                </button>
                <div id="estado-${i}" class="estado-activo" style="display: none;">
                    <i class="fas fa-check me-1"></i>Activa
                </div>
            `;
            cajasGrid.appendChild(cajaCard);
        }

        function llamarCliente(numeroCaja) {
            // Mostrar feedback visual
            const feedback = document.getElementById('feedbackMessage');
            feedback.textContent = `Caja ${numeroCaja} activada`;
            feedback.classList.add('show');
            
            setTimeout(() => {
                feedback.classList.remove('show');
            }, 2000);

            // Enviar petición al servidor
            fetch('api.php?action=llamarCliente&caja=' + numeroCaja)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Mostrar estado activo en la caja
                        const estadoDiv = document.getElementById(`estado-${numeroCaja}`);
                        estadoDiv.style.display = 'inline-block';
                        
                        // Ocultar estado activo después de 5 segundos
                        setTimeout(() => {
                            estadoDiv.style.display = 'none';
                        }, 5000);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error al activar la caja. Por favor, intente nuevamente.');
                });
        }

        // Actualizar estado de cajas activas cada 2 segundos
        setInterval(() => {
            fetch('api.php?action=getEstado')
                .then(response => response.json())
                .then(data => {
                    // Ocultar todos los estados
                    for (let i = 1; i <= 12; i++) {
                        const estadoDiv = document.getElementById(`estado-${i}`);
                        if (data.cajaActiva !== i) {
                            estadoDiv.style.display = 'none';
                        }
                    }
                })
                .catch(error => console.error('Error:', error));
        }, 2000);
    </script>
</body>
</html>

