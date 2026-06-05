<?php
/**
 * Cómo llegar - Direcciones de sedes de juego de los clubes por división
 * Enlace a Google Maps para ver la ubicación y obtener indicaciones
 */
require_once 'config.php';
require_once 'includes/Database.php';

$db = Database::getInstance();
$torneo_activo = null;
$por_division = [];

$rt = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY id DESC LIMIT 1");
if ($rt && $rt->num_rows > 0) {
    $torneo_activo = $rt->fetch_assoc();
}

if ($torneo_activo) {
    $tid = (int)$torneo_activo['id'];
    $rz = $db->query("SELECT id, nombre FROM zonas_torneo WHERE torneo_id = $tid AND activa = 1 ORDER BY nombre");
    $zonas = [];
    if ($rz) {
        while ($z = $rz->fetch_assoc()) {
            $zonas[] = $z;
        }
    }
    foreach ($zonas as $zona) {
        $zid = (int)$zona['id'];
        $sql = "SELECT c.id, c.nombre, c.direccion_sede_juego, c.direccion
                FROM equipos_torneo et
                INNER JOIN clubes c ON et.club_id = c.id
                WHERE et.torneo_id = $tid AND et.zona_id = $zid AND et.activo = 1 AND c.activo = 1 AND UPPER(TRIM(c.nombre)) NOT LIKE 'LIBRE%'
                ORDER BY c.nombre";
        $rc = $db->query($sql);
        $clubes = [];
        if ($rc) {
            while ($row = $rc->fetch_assoc()) {
                $dir_juego = trim($row['direccion_sede_juego'] ?? '');
                $dir_sede = trim($row['direccion'] ?? '');
                $clubes[] = [
                    'id' => (int)$row['id'],
                    'nombre' => $row['nombre'],
                    'direccion' => $dir_juego !== '' ? $dir_juego : $dir_sede,
                ];
            }
        }
        $por_division[] = [
            'zona_nombre' => $zona['nombre'],
            'clubes' => $clubes,
        ];
    }
}

// URL para abrir la dirección en Google Maps
function urlGoogleMaps($direccion) {
    if ($direccion === '') return null;
    return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($direccion);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Cómo llegar - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
    <?php include __DIR__ . '/includes/header_publico_styles.php'; ?>
    <style>
        .comollegar-club-oculto { display: none !important; }
        .ficha-club-comollegar {
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #e5e7eb;
            transition: box-shadow 0.2s ease;
        }
        .ficha-club-comollegar:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        .ficha-club-comollegar .nombre-y-boton {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }
        .ficha-club-comollegar .nombre-club {
            font-weight: 700;
            font-size: 1.05rem;
            color: #1f2937;
        }
        .btn-como-llegar {
            background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
            color: #fff !important;
            border: none;
            padding: 0.35rem 0.75rem;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none !important;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .btn-como-llegar:hover {
            color: #fff !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(13, 148, 136, 0.4);
        }
        .ficha-club-comollegar .direccion-club {
            margin-top: 0.5rem;
            font-size: 0.9rem;
            color: #6b7280;
            line-height: 1.4;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/includes/header_publico.php'; ?>
<main class="py-4">
    <div class="container">
        <?php if (!$torneo_activo): ?>
            <div class="alert alert-info">No hay torneo activo. No se pueden mostrar direcciones por división.</div>
        <?php elseif (empty($por_division)): ?>
            <div class="alert alert-info">No hay divisiones con clubes en el torneo activo.</div>
        <?php else: ?>
            <div class="mb-4">
                <label for="buscar-club" class="form-label small text-muted">Buscar club</label>
                <input type="text" id="buscar-club" class="form-control form-control-lg" placeholder="Escribí el nombre del club..." autocomplete="off">
                <div id="buscar-resultado" class="small text-muted mt-1 d-none"></div>
            </div>
            <div id="listado-comollegar">
            <?php foreach ($por_division as $div): ?>
                <section class="mb-4 comollegar-division" data-zona="<?php echo htmlspecialchars($div['zona_nombre']); ?>">
                    <h2 class="h5 border-bottom pb-2 mb-3">División <?php echo htmlspecialchars($div['zona_nombre']); ?></h2>
                    <p class="comollegar-sin-coincidencias small text-muted mb-2 d-none">Ningún club coincide en esta división.</p>
                    <div class="row g-3">
                        <?php foreach ($div['clubes'] as $c): ?>
                            <div class="col-12 col-sm-6 col-lg-4 comollegar-club" data-nombre="<?php echo htmlspecialchars($c['nombre']); ?>">
                                <div class="card h-100 ficha-club-comollegar">
                                    <div class="card-body">
                                        <div class="nombre-y-boton">
                                            <span class="nombre-club"><?php echo htmlspecialchars($c['nombre']); ?></span>
                                            <?php if ($c['direccion'] !== '' && urlGoogleMaps($c['direccion'])): ?>
                                                <a href="<?php echo htmlspecialchars(urlGoogleMaps($c['direccion'])); ?>" target="_blank" rel="noopener noreferrer" class="btn-como-llegar">Cómo llegar</a>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($c['direccion'] !== ''): ?>
                                            <div class="direccion-club"><?php echo htmlspecialchars($c['direccion']); ?></div>
                                        <?php else: ?>
                                            <div class="direccion-club fst-italic text-muted">Sin dirección cargada</div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (empty($div['clubes'])): ?>
                        <p class="text-muted small">No hay clubes en esta división.</p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <p class="mt-4 small text-muted">
            <a href="index.php" class="text-decoration-none">← Volver al inicio</a>
        </p>
    </div>
</main>
<footer class="border-top mt-4 py-3"><div class="container text-center text-muted small"><?php echo SITE_NAME; ?></div></footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    var input = document.getElementById('buscar-club');
    var listado = document.getElementById('listado-comollegar');
    var resultado = document.getElementById('buscar-resultado');
    if (!input || !listado) return;
    input.addEventListener('input', function() {
        var q = (this.value || '').trim().toLowerCase();
        var sections = listado.querySelectorAll('.comollegar-division');
        var totalVisible = 0;
        sections.forEach(function(section) {
            var clubs = section.querySelectorAll('.comollegar-club');
            var visibleInSection = 0;
            clubs.forEach(function(li) {
                var nombre = (li.getAttribute('data-nombre') || '').toLowerCase();
                var show = q === '' || nombre.indexOf(q) !== -1;
                if (show) {
                    li.classList.remove('comollegar-club-oculto');
                    visibleInSection++;
                    totalVisible++;
                } else {
                    li.classList.add('comollegar-club-oculto');
                }
            });
            section.style.display = (q === '' || visibleInSection > 0) ? '' : 'none';
            var sinCoincidencias = section.querySelector('.comollegar-sin-coincidencias');
            if (sinCoincidencias) {
                sinCoincidencias.style.display = (q !== '' && visibleInSection === 0) ? '' : 'none';
            }
        });
        if (resultado) {
            if (q === '') {
                resultado.classList.add('d-none');
                resultado.textContent = '';
            } else {
                resultado.classList.remove('d-none');
                resultado.textContent = totalVisible === 0 ? 'Ningún club coincide.' : totalVisible + ' club' + (totalVisible !== 1 ? 'es' : '') + ' encontrado' + (totalVisible !== 1 ? 's' : '') + '.';
            }
        }
    });
})();
</script>
<?php include __DIR__ . '/includes/header_publico_script.php'; ?>
</body>
</html>
