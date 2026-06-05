<?php
/**
 * Cambio de PIN de acceso (delegados, representantes y árbitros).
 * Deben estar logueados; se pide el PIN actual y el nuevo (4–8 dígitos).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/acceso_externo_pin.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/audit.php';

requireAuth();
if (!esDelegado() && !esArbitro()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$fichaje_id = esDelegado()
    ? (int) ($_SESSION['delegado_fichaje_id'] ?? 0)
    : (int) ($_SESSION['arbitro_fichaje_id'] ?? 0);

$error = '';
$ok = '';
$row_acceso = null;

if ($fichaje_id <= 0) {
    $error = 'Sesión inválida. Volvé a iniciar sesión.';
} else {
    $stmt = $db->prepare("
        SELECT a.pin_hash,
               REPLACE(REPLACE(REPLACE(COALESCE(p.dni,''),'.',''),' ',''),'-','') AS dni_d
        FROM accesos_delegados a
        INNER JOIN fichajes_torneo f ON f.id = a.fichaje_id AND f.activo = 1
        INNER JOIN personas p ON p.id = f.persona_id
        WHERE a.fichaje_id = ? AND a.activo = 1
        LIMIT 1
    ");
    $stmt->bind_param('i', $fichaje_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $error = 'No se encontró tu acceso habilitado. Contactá al administrador.';
    } else {
        $row_acceso = $res->fetch_assoc();
    }

    if ($row_acceso !== null && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_pin'])) {
        $pin_actual = trim((string) ($_POST['pin_actual'] ?? ''));
        $pin_nuevo = trim((string) ($_POST['pin_nuevo'] ?? ''));
        $pin_nuevo2 = trim((string) ($_POST['pin_nuevo2'] ?? ''));
        $dni_d = (string) ($row_acceso['dni_d'] ?? '');
        $hash_db = $row_acceso['pin_hash'] ?? '';

        if ($pin_actual === '' || $pin_nuevo === '' || $pin_nuevo2 === '') {
            $error = 'Completá todos los campos.';
        } elseif (!preg_match('/^\d{4,8}$/', $pin_nuevo)) {
            $error = 'El nuevo PIN debe tener entre 4 y 8 dígitos numéricos.';
        } elseif ($pin_nuevo !== $pin_nuevo2) {
            $error = 'El nuevo PIN y la repetición no coinciden.';
        } elseif (!acceso_verificar_pin_externo($pin_actual, $hash_db, $dni_d)) {
            $error = 'El PIN actual no es correcto.';
        } elseif ($pin_nuevo === $pin_actual) {
            $error = 'El nuevo PIN debe ser distinto del actual.';
        } else {
            $nuevo_hash = password_hash($pin_nuevo, PASSWORD_DEFAULT);
            $up = $db->prepare('UPDATE accesos_delegados SET pin_hash = ? WHERE fichaje_id = ? AND activo = 1');
            $up->bind_param('si', $nuevo_hash, $fichaje_id);
            if ($up->execute()) {
                auditLog('modificacion', 'accesos_delegados', 'Fichaje ID ' . $fichaje_id, 'PIN cambiado por el usuario');
                $ok = 'PIN actualizado. La próxima vez que ingreses usá el nuevo PIN.';
                $row_acceso['pin_hash'] = $nuevo_hash;
            } else {
                $error = 'No se pudo guardar. Intentá de nuevo.';
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Cambiar PIN - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body class="bg-light">
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container py-4" style="max-width: 480px;">
        <h1 class="h4 mb-3">Cambiar clave de ingreso (PIN)</h1>
        <p class="text-muted small">Tu usuario es el <strong>DNI</strong>. Si no cambiaste el PIN, el actual son los <strong>últimos 4 dígitos del DNI</strong>. Podés elegir uno nuevo de 4 a 8 dígitos.</p>

        <?php if ($row_acceso !== null): ?>
            <?php if ($ok !== ''): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($ok); ?></div>
                <p><a href="admin.php" class="btn btn-primary">Volver al panel</a></p>
            <?php else: ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <form method="post" class="card shadow-sm">
                    <div class="card-body">
                        <input type="hidden" name="cambiar_pin" value="1">
                        <div class="mb-3">
                            <label class="form-label" for="pin_actual">PIN actual</label>
                            <input type="password" class="form-control" id="pin_actual" name="pin_actual" required autocomplete="current-password" inputmode="numeric" pattern="[0-9]*" maxlength="8">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="pin_nuevo">PIN nuevo (4 a 8 dígitos)</label>
                            <input type="password" class="form-control" id="pin_nuevo" name="pin_nuevo" required autocomplete="new-password" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="pin_nuevo2">Repetir PIN nuevo</label>
                            <input type="password" class="form-control" id="pin_nuevo2" name="pin_nuevo2" required autocomplete="new-password" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8">
                        </div>
                        <button type="submit" class="btn btn-primary w-100">Guardar nuevo PIN</button>
                    </div>
                </form>
                <p class="mt-3"><a href="admin.php" class="text-muted small">← Volver al panel sin cambiar</a></p>
            <?php endif; ?>
        <?php elseif ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <p><a href="admin.php" class="btn btn-outline-secondary">Volver al panel</a></p>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
