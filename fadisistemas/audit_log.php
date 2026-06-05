<?php
/**
 * Registro de auditoría - Ver quién hizo qué y cuándo
 * Solo administrador (el permiso audit_log está reservado a nivel producto; no se asigna a perfiles externos).
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';

requireAuth();
if (!esAdmin()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();

// Verificar que exista la tabla
$tabla_existe = false;
$r = $db->query("SHOW TABLES LIKE 'audit_log'");
if ($r && $r->num_rows > 0) {
    $tabla_existe = true;
}

// Filtros
$filtro_modulo = isset($_GET['modulo']) ? trim($_GET['modulo']) : '';
$filtro_tipo = isset($_GET['tipo']) ? trim($_GET['tipo']) : '';
$filtro_usuario = isset($_GET['usuario']) ? trim($_GET['usuario']) : '';
$filtro_desde = isset($_GET['desde']) ? trim($_GET['desde']) : '';
$filtro_hasta = isset($_GET['hasta']) ? trim($_GET['hasta']) : '';
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$por_pagina = 50;
$offset = ($pagina - 1) * $por_pagina;

$where = [];
$params = [];
$tipos = '';
if ($filtro_modulo !== '') {
    $where[] = "modulo = ?";
    $params[] = $filtro_modulo;
    $tipos .= 's';
}
if ($filtro_tipo !== '') {
    $where[] = "tipo_operacion = ?";
    $params[] = $filtro_tipo;
    $tipos .= 's';
}
if ($filtro_usuario !== '') {
    $where[] = "(usuario_nombre LIKE ? OR usuario_id = ?)";
    $params[] = '%' . $filtro_usuario . '%';
    $params[] = is_numeric($filtro_usuario) ? (int)$filtro_usuario : 0;
    $tipos .= 'si';
}
if ($filtro_desde !== '') {
    $where[] = "DATE(fecha_hora) >= ?";
    $params[] = $filtro_desde;
    $tipos .= 's';
}
if ($filtro_hasta !== '') {
    $where[] = "DATE(fecha_hora) <= ?";
    $params[] = $filtro_hasta;
    $tipos .= 's';
}
$where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

// Total y lista
$total = 0;
$filas = [];
if ($tabla_existe) {
    $sql_count = "SELECT COUNT(*) as total FROM audit_log $where_sql";
    if (count($params) > 0) {
        $stmt = $db->prepare($sql_count);
        $stmt->bind_param($tipos, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) $total = (int)$res->fetch_assoc()['total'];
    } else {
        $res = $db->query($sql_count);
        if ($res) $total = (int)$res->fetch_assoc()['total'];
    }

    $sql = "SELECT * FROM audit_log $where_sql ORDER BY fecha_hora DESC LIMIT $por_pagina OFFSET $offset";
    if (count($params) > 0) {
        $stmt = $db->prepare($sql);
        $stmt->bind_param($tipos, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
    } else {
        $res = $db->query($sql);
    }
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $filas[] = $row;
        }
    }
}

// Módulos y tipos únicos para filtros
$modulos_distintos = [];
$tipos_distintos = [];
if ($tabla_existe) {
    $r = $db->query("SELECT DISTINCT modulo FROM audit_log ORDER BY modulo");
    if ($r) while ($row = $r->fetch_assoc()) $modulos_distintos[] = $row['modulo'];
    $r = $db->query("SELECT DISTINCT tipo_operacion FROM audit_log ORDER BY tipo_operacion");
    if ($r) while ($row = $r->fetch_assoc()) $tipos_distintos[] = $row['tipo_operacion'];
}

$total_paginas = $por_pagina > 0 ? ceil($total / $por_pagina) : 1;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Registro de auditoría - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Registro de auditoría</h1>
        <p class="text-muted">Historial de operaciones registradas explícitamente en el código (quién, cuándo, módulo lógico, IP). La columna <strong>Módulo</strong> no siempre coincide con el nombre de una tabla: agrupa la funcionalidad (ej. <code>fixture</code>, <code>resultados</code>). Operaciones masivas o pantallas sin llamada a auditoría pueden no aparecer.</p>

        <?php if (!$tabla_existe): ?>
            <div class="alert alert-warning">
                La tabla de auditoría no existe. Ejecutá <strong>audit_log_migracion.sql</strong> en la base de datos.
            </div>
        <?php else: ?>
            <form method="GET" class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title mb-3">Filtros</h5>
                    <div class="row g-2">
                        <div class="col-md-2">
                            <label class="form-label small">Módulo</label>
                            <select name="modulo" class="form-select form-select-sm">
                                <option value="">Todos</option>
                                <?php foreach ($modulos_distintos as $m): ?>
                                    <option value="<?php echo htmlspecialchars($m); ?>" <?php echo $filtro_modulo === $m ? 'selected' : ''; ?>><?php echo htmlspecialchars($m); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Tipo</label>
                            <select name="tipo" class="form-select form-select-sm">
                                <option value="">Todos</option>
                                <?php foreach ($tipos_distintos as $t): ?>
                                    <option value="<?php echo htmlspecialchars($t); ?>" <?php echo $filtro_tipo === $t ? 'selected' : ''; ?>><?php echo htmlspecialchars($t); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Usuario</label>
                            <input type="text" name="usuario" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filtro_usuario); ?>" placeholder="Nombre o ID">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Desde</label>
                            <input type="date" name="desde" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filtro_desde); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">Hasta</label>
                            <input type="date" name="hasta" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filtro_hasta); ?>">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary btn-sm me-2">Filtrar</button>
                            <a href="audit_log.php" class="btn btn-outline-secondary btn-sm">Limpiar</a>
                        </div>
                    </div>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Fecha/Hora</th>
                            <th>Tipo</th>
                            <th>Módulo</th>
                            <th>Entidad</th>
                            <th>Usuario</th>
                            <th>Tipo usu.</th>
                            <th>IP</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($filas)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No hay registros.</td></tr>
                        <?php else: ?>
                            <?php foreach ($filas as $row): ?>
                                <tr>
                                    <td class="text-nowrap small"><?php echo htmlspecialchars($row['fecha_hora']); ?></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['tipo_operacion']); ?></span></td>
                                    <td><?php echo htmlspecialchars($row['modulo']); ?></td>
                                    <td class="text-break" style="max-width:180px"><?php echo htmlspecialchars($row['entidad'] ?? '-'); ?></td>
                                    <td><?php echo htmlspecialchars($row['usuario_nombre']); ?></td>
                                    <td><span class="badge bg-<?php echo $row['usuario_tipo'] === 'delegado' ? 'info' : 'dark'; ?>"><?php echo htmlspecialchars($row['usuario_tipo']); ?></span></td>
                                    <td class="small text-muted text-nowrap"><?php echo htmlspecialchars(mb_substr($row['ip'] ?? '', 0, 40)); ?></td>
                                    <td class="small text-muted" style="max-width:260px" title="<?php echo htmlspecialchars($row['detalle'] ?? ''); ?>"><?php echo htmlspecialchars(mb_substr($row['detalle'] ?? '', 0, 100)); ?><?php echo mb_strlen($row['detalle'] ?? '') > 100 ? '…' : ''; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_paginas > 1): ?>
                <nav class="mt-3">
                    <ul class="pagination pagination-sm">
                        <?php for ($i = 1; $i <= min($total_paginas, 20); $i++): ?>
                            <?php
                            $qs = $_GET;
                            $qs['pagina'] = $i;
                            $url = 'audit_log.php?' . http_build_query($qs);
                            ?>
                            <li class="page-item <?php echo $pagina === $i ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo htmlspecialchars($url); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            <?php endif; ?>
            <p class="text-muted small">Total: <?php echo $total; ?> registros</p>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
