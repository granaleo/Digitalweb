<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Caja Individual - Sistema de Turnera</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            font-family: 'Arial', sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .container {
            width: 25%;
            max-width: 400px;
            text-align: center;
            margin: 0 auto;
        }
        
        /* Responsive para móviles */
        @media (max-width: 768px) {
            .container {
                width: 90%;
                max-width: 100%;
            }
            .caja-numero-grande {
                font-size: 6rem;
            }
            .caja-titulo {
                font-size: 2rem;
            }
            .caja-estado {
                font-size: 1.5rem;
            }
            .caja-display {
                padding: 40px 25px;
            }
        }
        
        @media (max-width: 480px) {
            .container {
                width: 95%;
            }
            .caja-numero-grande {
                font-size: 5rem;
            }
        }
        .caja-display {
            background: rgba(255,255,255,0.1);
            border-radius: 20px;
            padding: 30px 20px;
            backdrop-filter: blur(10px);
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
        }
        .caja-numero-grande {
            font-size: 4rem;
            font-weight: bold;
            color: #fff;
            text-shadow: 0 0 30px rgba(255,255,255,0.5);
            margin: 15px 0;
            animation: pulse 2s infinite;
        }
        .caja-titulo {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 15px;
            text-shadow: 0 0 20px rgba(255,255,255,0.5);
        }
        .caja-estado {
            font-size: 1.2rem;
            margin-top: 15px;
            opacity: 0.9;
        }
        .caja-activa {
            background: rgba(40, 167, 69, 0.3);
            border: 3px solid #28a745;
            animation: glow-green 1.5s infinite alternate;
        }
        .btn-llamar {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border: none;
            padding: 10px 20px;
            font-size: 0.9rem;
            border-radius: 8px;
            margin-top: 20px;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 5px 20px rgba(40, 167, 69, 0.4);
            width: 100%;
        }
        .btn-llamar:hover {
            transform: scale(1.05);
            box-shadow: 0 10px 30px rgba(40, 167, 69, 0.6);
        }
        .btn-llamar:active {
            transform: scale(0.95);
        }
        .btn-volver {
            position: absolute;
            top: 20px;
            left: 20px;
            background: rgba(255,255,255,0.2);
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            color: white;
            font-weight: bold;
            text-decoration: none;
            backdrop-filter: blur(10px);
        }
        .btn-volver:hover {
            background: rgba(255,255,255,0.3);
            color: white;
        }
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        @keyframes glow-green {
            from { box-shadow: 0 0 30px rgba(40, 167, 69, 0.5); }
            to { box-shadow: 0 0 60px rgba(40, 167, 69, 0.8); }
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
    <a href="caja-individual.php" class="btn-volver">
        <i class="fas fa-arrow-left me-2"></i>Volver
    </a>

    <div class="container">
        <?php
        $numeroCaja = isset($_GET['caja']) ? intval($_GET['caja']) : 1;
        if ($numeroCaja < 1 || $numeroCaja > 12) {
            $numeroCaja = 1;
        }
        ?>
        
        <div class="caja-display" id="cajaDisplay">
            <div class="caja-titulo">CAJA</div>
            <div class="caja-numero-grande" id="numeroCaja"><?php echo str_pad($numeroCaja, 2, '0', STR_PAD_LEFT); ?></div>
            <div class="caja-estado" id="estadoCaja">Disponible</div>
            
            <button class="btn-llamar" onclick="llamarCliente(<?php echo $numeroCaja; ?>)">
                <i class="fas fa-bell me-2"></i>Llamar Cliente
            </button>
        </div>
    </div>

    <div class="feedback-message" id="feedbackMessage">
        <i class="fas fa-check-circle me-2"></i>Caja activada
    </div>

    <script>
        const numeroCaja = <?php echo $numeroCaja; ?>;

        function llamarCliente(caja) {
            // Mostrar feedback visual
            const feedback = document.getElementById('feedbackMessage');
            feedback.textContent = `Caja ${caja} activada`;
            feedback.classList.add('show');
            
            setTimeout(() => {
                feedback.classList.remove('show');
            }, 2000);

            // Enviar petición al servidor
            fetch('api.php?action=llamarCliente&caja=' + caja)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Mostrar estado activo
                        const cajaDisplay = document.getElementById('cajaDisplay');
                        cajaDisplay.classList.add('caja-activa');
                        document.getElementById('estadoCaja').textContent = 'ACTIVA';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error al activar la caja. Por favor, intente nuevamente.');
                });
        }

        // Actualizar estado de la caja cada 2 segundos
        setInterval(() => {
            fetch('api.php?action=getEstado')
                .then(response => response.json())
                .then(data => {
                    const cajaDisplay = document.getElementById('cajaDisplay');
                    const estadoCaja = document.getElementById('estadoCaja');
                    
                    if (data.cajaActiva === numeroCaja) {
                        cajaDisplay.classList.add('caja-activa');
                        estadoCaja.textContent = 'ACTIVA';
                    } else {
                        cajaDisplay.classList.remove('caja-activa');
                        estadoCaja.textContent = 'Disponible';
                    }
                })
                .catch(error => console.error('Error:', error));
        }, 2000);
    </script>
</body>
</html>

