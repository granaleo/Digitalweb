<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seleccionar Caja Individual - Sistema de Turnera</title>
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
            text-align: center;
        }
        .cajas-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .caja-card {
            background: white;
            border-radius: 15px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
            transition: all 0.3s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
        }
        .caja-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        .caja-numero {
            font-size: 3rem;
            font-weight: bold;
            color: #667eea;
            margin: 15px 0;
        }
        .caja-card:hover .caja-numero {
            color: white;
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
    </style>
</head>
<body>
    <a href="index.php" class="btn-volver">
        <i class="fas fa-arrow-left me-2"></i>Volver
    </a>

    <div class="container">
        <div class="header-section">
            <h1><i class="fas fa-hand-pointer me-2"></i>Seleccionar Caja Individual</h1>
            <p class="lead">Seleccione la caja que desea mostrar en pantalla</p>
        </div>

        <div class="cajas-grid" id="cajasGrid">
            <!-- Las cajas se generarán dinámicamente -->
        </div>
    </div>

    <script>
        // Generar las 12 cajas
        const cajasGrid = document.getElementById('cajasGrid');
        
        for (let i = 1; i <= 12; i++) {
            const cajaCard = document.createElement('a');
            cajaCard.className = 'caja-card';
            cajaCard.href = 'caja-display.php?caja=' + i;
            cajaCard.innerHTML = `
                <i class="fas fa-cash-register fa-3x mb-3" style="color: #667eea;"></i>
                <div class="caja-numero">Caja ${i}</div>
            `;
            cajasGrid.appendChild(cajaCard);
        }
    </script>
</body>
</html>

