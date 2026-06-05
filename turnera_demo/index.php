<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Turnera - Digitalweb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .selection-container {
            background: white;
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 800px;
            width: 100%;
        }
        .btn-selection {
            padding: 30px;
            font-size: 1.5rem;
            margin: 15px 0;
            border-radius: 15px;
            transition: all 0.3s;
            text-decoration: none;
            display: block;
        }
        .btn-selection:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
        }
        .btn-servidora {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
        }
        .btn-cajas {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
            border: none;
        }
        .btn-caja-individual {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border: none;
        }
        .cajas-row {
            display: flex;
            gap: 15px;
        }
        .cajas-row .btn-selection {
            flex: 1;
            margin: 0;
        }
    </style>
</head>
<body>
    <div class="selection-container text-center">
        <h1 class="mb-4"><i class="fas fa-shopping-cart me-2"></i>Sistema de Turnera</h1>
        <p class="lead mb-4">Seleccione el modo de operación:</p>
        
        <a href="servidora.php" class="btn btn-selection btn-servidora">
            <i class="fas fa-desktop fa-2x mb-2 d-block"></i>
            Terminal Servidora<br>
            <small>Pantalla de muestra para clientes</small>
        </a>
        
        <div class="cajas-row">
            <a href="cajas.php" class="btn btn-selection btn-cajas">
                <i class="fas fa-cash-register fa-2x mb-2 d-block"></i>
                Cajas de Supermercado<br>
                <small>Gestión de cajas (1-12)</small>
            </a>
            
            <a href="caja-individual.php" class="btn btn-selection btn-caja-individual">
                <i class="fas fa-cash-register fa-2x mb-2 d-block"></i>
                Caja Individual<br>
                <small>Seleccionar una caja</small>
            </a>
        </div>
    </div>
</body>
</html>

