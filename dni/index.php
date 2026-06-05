<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['datos_dni'])) {
    header('Content-Type: application/json');
    $raw = $_POST['datos_dni'];
    $datos = explode('@', $raw);

    // Ajustamos las posiciones según el estándar de DNI Argentino actual
    if (count($datos) >= 7) {
        echo json_encode([
            'status'     => 'success',
            'apellido'   => trim($datos[1]),
            'nombre'     => trim($datos[2]),
            'dni'        => trim($datos[4]),
            'nacimiento' => trim($datos[6]),
            // La dirección suele estar al final, intentamos capturarla
            'direccion'  => isset($datos[count($datos)-2]) ? trim($datos[count($datos)-2]) : 'No detectada'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Código muy borroso o incompleto.']);
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>fichaje por DNI - </title>
    <script src="https://unpkg.com/@zxing/library@latest"></script>
    <style>
        body { font-family: sans-serif; background: #121212; color: white; text-align: center; padding: 20px; }
        .card { background: #1e1e1e; padding: 20px; border-radius: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.5); }
        .btn-foto { background: #007bff; color: white; padding: 20px; border-radius: 15px; display: block; font-weight: bold; cursor: pointer; margin-bottom: 20px; }
        #preview { width: 100%; border-radius: 10px; display: none; border: 2px solid #333; margin-top: 10px; }
        #resultado { text-align: left; background: #252525; padding: 15px; border-radius: 10px; margin-top: 20px; display: none; border-left: 4px solid #007bff; }
        .loader { display: none; margin: 20px 0; color: #007bff; font-weight: bold; }
        input[type="file"] { display: none; }
    </style>
</head>
<body>

<div class="card">
    <h2>Escanear PDF417</h2>
    <p style="color: #aaa;">Saca una foto de cerca al código de barras</p>

    <label for="input-foto" class="btn-foto">📸 TOMAR FOTO AHORA</label>
    <input type="file" id="input-foto" accept="image/*" capture="environment">

    <div id="loader" class="loader">⌛ PROCESANDO IMAGEN...</div>
    <img id="preview">
    <canvas id="canvas" style="display:none;"></canvas> <div id="resultado"></div>
</div>

<script>
    const inputFoto = document.getElementById('input-foto');
    const preview = document.getElementById('preview');
    const loader = document.getElementById('loader');
    const resDiv = document.getElementById('resultado');
    const canvas = document.getElementById('canvas');
    const codeReader = new ZXing.BrowserPDF417Reader();

    inputFoto.addEventListener('change', (e) => {
        const file = e.target.files[0];
        if (!file) return;

        loader.style.display = 'block';
        resDiv.style.display = 'none';

        const reader = new FileReader();
        reader.onload = (event) => {
            const img = new Image();
            img.onload = () => {
                // Redimensionamos la imagen a un tamaño manejable (max 1200px)
                // para que el algoritmo no se cuelgue y sea más preciso.
                const scale = Math.min(1200 / img.width, 1200 / img.height, 1);
                canvas.width = img.width * scale;
                canvas.height = img.height * scale;
                
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                
                // Usamos el canvas (imagen optimizada) para la vista previa y el análisis
                const optimizedDataUrl = canvas.toDataURL('image/jpeg', 0.8);
                preview.src = optimizedDataUrl;
                preview.style.display = 'block';

                analizarCodigo(optimizedDataUrl);
            };
            img.src = event.target.result;
        };
        reader.readAsDataURL(file);
    });

    async function analizarCodigo(dataUrl) {
        try {
            // Analizamos la imagen redimensionada
            const result = await codeReader.decodeFromImageUrl(dataUrl);
            if (result) {
                enviarAPHP(result.text);
            }
        } catch (err) {
            loader.style.display = 'none';
            alert("No se pudo detectar el código. Intenta sacar la foto un poco más de lejos o con mejor luz.");
            console.error(err);
        }
    }

    function enviarAPHP(texto) {
        const fd = new FormData();
        fd.append('datos_dni', texto);

        fetch('', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            loader.style.display = 'none';
            if(data.status === 'success') {
                resDiv.style.display = 'block';
                resDiv.innerHTML = `
                    <p><b>DNI:</b> ${data.dni}</p>
                    <p><b>Nombre:</b> ${data.nombre} ${data.apellido}</p>
                    <p><b>Nacimiento:</b> ${data.nacimiento}</p>
                    
                `;
            }
        }).catch(() => { loader.style.display = 'none'; });
    }
</script>

</body>
</html>