<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FADI.AR - Resultados y Próximos Encuentros</title>
    <style>
        /* --- ESTILOS GENERALES --- */
        body {
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background-color: #f4f7f9;
            color: #333;
            margin: 0;
            padding: 20px;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            background: #fff;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        h2 {
            color: #004a99;
            border-bottom: 2px solid #004a99;
            padding-bottom: 10px;
            text-align: center;
        }

        /* --- ESTILOS DE LA TABLA (MODO PC) --- */
        .tabla-fadi {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .tabla-fadi thead th {
            background-color: #004a99;
            color: #ffffff;
            text-align: center;
            padding: 15px;
            text-transform: uppercase;
            font-size: 13px;
            letter-spacing: 1px;
        }

        .tabla-fadi tbody td {
            padding: 12px;
            text-align: center;
            border-bottom: 1px solid #eee;
        }

        /* Resaltado para Club Deportivo Guido */
        .resaltado {
            background-color: #fff9c4 !important; /* Un amarillo muy suave */
            font-weight: bold;
            color: #004a99;
        }

        /* Badge de Estado */
        .badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .finalizado { background: #e0e0e0; color: #666; }
        .en-vivo { background: #ffebee; color: #d32f2f; border: 1px solid #d32f2f; }

        /* --- DISEÑO RESPONSIVE (MODO CELULAR) --- */
        @media screen and (max-width: 650px) {
            .tabla-fadi thead {
                display: none; /* Escondemos cabecera en mobile */
            }

            .tabla-fadi, .tabla-fadi tbody, .tabla-fadi tr, .tabla-fadi td {
                display: block;
                width: 100%;
            }

            .tabla-fadi tr {
                margin-bottom: 20px;
                border: 1px solid #ddd;
                border-radius: 10px;
                overflow: hidden;
                box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            }

            .tabla-fadi td {
                text-align: right;
                padding: 10px 15px;
                position: relative;
                border-bottom: 1px solid #f1f1f1;
            }

            /* El truco del data-label para mostrar el título a la izquierda */
            .tabla-fadi td::before {
                content: attr(data-label);
                position: absolute;
                left: 15px;
                font-weight: bold;
                color: #004a99;
                text-transform: uppercase;
                font-size: 12px;
            }

            .tabla-fadi td:last-child {
                border-bottom: none;
                background-color: #f9f9f9;
                text-align: center;
                padding-left: 15px;
            }
            
            .tabla-fadi td:last-child::before {
                display: none; /* No mostrar label en el estado para que se vea centrado */
            }
        }
    </style>
</head>
<body>

<div class="container">
    <h2>Resultados - Jornada 5</h2>

    <?php
    // Simulamos un array de partidos (esto luego vendría de tu base de datos)
    $partidos = [
        ["local" => "Club Deportivo Guido", "gL" => 3, "gV" => 1, "visitante" => "Arsenal", "estado" => "Finalizado"],
        ["local" => "Piraña", "gL" => 0, "gV" => 0, "visitante" => "El Porvenir", "estado" => "En Vivo"],
        ["local" => "Villa Ideal", "gL" => 2, "gV" => 4, "visitante" => "Gerli FC", "estado" => "Finalizado"],
    ];
    ?>

    <table class="tabla-fadi">
        <thead>
            <tr>
                <th>Local</th>
                <th>Goles</th>
                <th>-</th>
                <th>Goles</th>
                <th>Visitante</th>
                <th>Estado</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($partidos as $p): 
                // Detectamos si es nuestro club para aplicar la clase CSS
                $claseResaltado = (strpos($p['local'], 'Guido') !== false || strpos($p['visitante'], 'Guido') !== false) ? 'resaltado' : '';
                $claseEstado = ($p['estado'] == "En Vivo") ? 'en-vivo' : 'finalizado';
            ?>
                <tr class="<?php echo $claseResaltado; ?>">
                    <td data-label="Local"><?php echo $p['local']; ?></td>
                    <td data-label="Goles L"><?php echo $p['gL']; ?></td>
                    <td data-label="">VS</td>
                    <td data-label="Goles V"><?php echo $p['gV']; ?></td>
                    <td data-label="Visitante"><?php echo $p['visitante']; ?></td>
                    <td data-label="Estado">
                        <span class="badge <?php echo $claseEstado; ?>">
                            <?php echo $p['estado']; ?>
                        </span>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

</body>
</html>