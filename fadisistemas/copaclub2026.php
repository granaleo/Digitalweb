<?php
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';

// Página pública: no requiere login, solo muestra selector de llaves
$db = Database::getInstance();

// Obtener todos los clubes activos ordenados por nombre
$clubes = [];
$res = $db->query("SELECT id, nombre FROM clubes WHERE activo = 1 ORDER BY nombre");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $clubes[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Copa de Clubes 2026 - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php
    // Reutilizar el header público de la portada
    include __DIR__ . '/includes/header_publico.php';
    ?>

    <main class="container my-4">
        <h2 class="mb-3 text-center">Copa de Clubes 2026 - Llaves</h2>
        <p class="text-muted text-center mb-4">
            Asigná los clubes de la base de datos a cada llave de 32avos. No se permitirá repetir el mismo club en dos partidos.
        </p>

        <?php if (empty($clubes)): ?>
            <div class="alert alert-warning">No hay clubes cargados en el sistema.</div>
        <?php else: ?>
        <div class="row">
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header bg-primary text-white">
                        <strong>32avos de final</strong> &mdash; 32 partidos (64 clubes)
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php
                            // 32 partidos: P1 vs P2, ..., P63 vs P64 (conceptualmente)
                            // Mostramos en dos columnas (16 partidos por columna)
                            $total_partidos = 32;
                            for ($i = 1; $i <= $total_partidos; $i++):
                                $col_class = $i <= 16 ? 'col-lg-6' : 'col-lg-6';
                            ?>
                            <div class="<?php echo $col_class; ?> mb-3">
                                <div class="border rounded p-2 h-100">
                                    <div class="small text-muted mb-1">Partido <?php echo $i; ?></div>
                                    <div class="d-flex flex-column gap-1">
                                        <select class="form-select form-select-sm copa-club-select" data-partido="<?php echo $i; ?>" data-lado="local">
                                            <option value="">(Elegir club local)</option>
                                            <?php foreach ($clubes as $c): ?>
                                                <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <span class="text-center small text-muted">vs</span>
                                        <select class="form-select form-select-sm copa-club-select" data-partido="<?php echo $i; ?>" data-lado="visitante">
                                            <option value="">(Elegir club visitante)</option>
                                            <?php foreach ($clubes as $c): ?>
                                                <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['nombre']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <?php endfor; ?>
                        </div>
                        <p class="small text-muted mt-2 mb-0">
                            Nota: Esta pantalla solo te ayuda a armar las llaves visualmente. Los datos no se guardan todavía en el sistema.
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    (function() {
        // Evitar clubes duplicados entre todos los selects
        var selects = Array.prototype.slice.call(document.querySelectorAll('.copa-club-select'));
        if (!selects.length) return;

        function actualizarDisponibles() {
            var usados = {};
            selects.forEach(function(sel) {
                var val = sel.value;
                if (val) usados[val] = true;
            });
            selects.forEach(function(sel) {
                var valSel = sel.value;
                Array.prototype.forEach.call(sel.options, function(opt) {
                    if (!opt.value) return;
                    // Permitir ver el valor actualmente seleccionado en este select
                    if (opt.value === valSel) {
                        opt.disabled = false;
                    } else {
                        opt.disabled = !!usados[opt.value];
                    }
                });
            });
        }

        selects.forEach(function(sel) {
            sel.addEventListener('change', actualizarDisponibles);
        });
        // Inicializar una vez al cargar
        actualizarDisponibles();
    })();
    </script>
</body>
</html>

