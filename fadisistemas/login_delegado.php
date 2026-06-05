<?php
$un_dia = 86400; // 24 horas
// session_set_cookie_params con firma clásica (PHP < 7.3 no acepta array)
session_set_cookie_params(
    $un_dia,
    '/',
    '',
    isset($_SERVER['HTTPS']) && (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    true
);
ini_set('session.gc_maxlifetime', (string) $un_dia);
session_start();
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/login_rate_limit.php';
require_once 'includes/acceso_externo_pin.php';
require_once 'includes/auth.php';

$error = '';
$mensaje = '';

// Cerrar sesión de delegado ANTES de cualquier redirección (si no, nunca se ejecuta session_destroy)
if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

// Si ya hay sesión (usuario o delegado), redirigir (salvo ?probar=1 para que admin pueda probar)
$modo_prueba = isset($_GET['probar']) && $_GET['probar'] === '1';
if (!$modo_prueba) {
    if (esDelegado() || esArbitro()) {
        header('Location: admin.php');
        exit;
    }
    if (estaAutenticado() && !esDelegado() && !esArbitro()) {
        header('Location: admin.php');
        exit;
    }
}

/**
 * Si el acceso no tenía hash guardado y entró por PIN default, persistimos el hash.
 */
function acceso_externo_guardar_hash_si_faltaba($db, $fichaje_id, $dni_limpio, $pin_hash_actual) {
    if ($pin_hash_actual !== null && trim((string) $pin_hash_actual) !== '') {
        return;
    }
    $hash = acceso_pin_hash_default_para_dni_digitos($dni_limpio);
    $stmt = $db->prepare('UPDATE accesos_delegados SET pin_hash = ? WHERE fichaje_id = ?');
    if (!$stmt) {
        return;
    }
    $fid = (int) $fichaje_id;
    $stmt->bind_param('si', $hash, $fid);
    $stmt->execute();
}

// Procesar login: DNI + PIN (por defecto los últimos 4 números del DNI)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dni = trim($_POST['dni'] ?? '');
    $pin = isset($_POST['pin']) ? trim((string) $_POST['pin']) : '';

    if ($dni === '' || $pin === '') {
        $error = 'Ingresá tu DNI y PIN (los últimos 4 números de tu DNI).';
    } else {
        $dni_limpio = preg_replace('/\D/', '', $dni);
        $rate_key = login_rate_limit_key_delegado($dni_limpio !== '' ? $dni_limpio : '_invalid_');
        $st_rate = login_rate_limit_status($rate_key);
        if ($st_rate['locked']) {
            $error = login_rate_limit_mensaje_bloqueo($st_rate['retry_after']);
        } else {
        $db = Database::getInstance();

        $stmt = $db->prepare("
            SELECT p.id, p.nombre, p.apellido
            FROM personas p
            WHERE p.activo = 1
            AND REPLACE(REPLACE(REPLACE(COALESCE(p.dni,''), '.', ''), ' ', ''), '-', '') = ?
            LIMIT 1
        ");
        $stmt->bind_param('s', $dni_limpio);
        $stmt->execute();
        $r = $stmt->get_result();

        if (!$r || $r->num_rows === 0) {
            login_rate_limit_register_failure($rate_key);
            $error = 'DNI o PIN incorrectos, o no tenés acceso habilitado.';
        } else {
            $persona = $r->fetch_assoc();
            $persona_id = (int) $persona['id'];
            $nombre_completo = trim($persona['apellido'] . ' ' . $persona['nombre']);

            $q = "
                SELECT f.id AS fichaje_id, f.club_id, f.torneo_id, f.persona_id, f.funcion,
                       a.pin_hash, a.activo
                FROM fichajes_torneo f
                INNER JOIN accesos_delegados a ON a.fichaje_id = f.id AND a.activo = 1
                WHERE f.persona_id = ?
                AND f.funcion IN ('delegado', 'representante')
                AND f.club_id IS NOT NULL
                AND f.activo = 1
                ORDER BY f.torneo_id DESC
                LIMIT 10
            ";
            $stmt = $db->prepare($q);
            $stmt->bind_param('i', $persona_id);
            $stmt->execute();
            $fichajes = $stmt->get_result();

            $acceso_valido = null;
            while ($row = $fichajes->fetch_assoc()) {
                $ph = $row['pin_hash'] ?? '';
                if (acceso_verificar_pin_externo($pin, $ph, $dni_limpio)) {
                    $acceso_valido = $row;
                    acceso_externo_guardar_hash_si_faltaba($db, (int) $row['fichaje_id'], $dni_limpio, $ph);
                    break;
                }
            }

            if ($acceso_valido === null) {
                $q_arb = "
                    SELECT f.id AS fichaje_id, f.club_id, f.torneo_id, f.persona_id, f.funcion,
                           a.pin_hash, a.activo
                    FROM fichajes_torneo f
                    INNER JOIN accesos_delegados a ON a.fichaje_id = f.id AND a.activo = 1
                    WHERE f.persona_id = ?
                    AND f.funcion = 'arbitro'
                    AND f.activo = 1
                    ORDER BY f.torneo_id DESC
                    LIMIT 10
                ";
                $stmt_arb = $db->prepare($q_arb);
                $stmt_arb->bind_param('i', $persona_id);
                $stmt_arb->execute();
                $fichajes_arb = $stmt_arb->get_result();
                $acceso_arbitro = null;
                while ($row = $fichajes_arb->fetch_assoc()) {
                    $ph = $row['pin_hash'] ?? '';
                    if (acceso_verificar_pin_externo($pin, $ph, $dni_limpio)) {
                        $acceso_arbitro = $row;
                        acceso_externo_guardar_hash_si_faltaba($db, (int) $row['fichaje_id'], $dni_limpio, $ph);
                        break;
                    }
                }

                if ($acceso_arbitro !== null) {
                    login_rate_limit_clear($rate_key);
                    unset(
                        $_SESSION['delegado_fichaje_id'],
                        $_SESSION['delegado_club_id'],
                        $_SESSION['delegado_torneo_id'],
                        $_SESSION['delegado_persona_id'],
                        $_SESSION['delegado_nombre'],
                        $_SESSION['delegado_funcion']
                    );
                    $_SESSION['arbitro_fichaje_id'] = $acceso_arbitro['fichaje_id'];
                    $_SESSION['arbitro_torneo_id'] = $acceso_arbitro['torneo_id'];
                    $_SESSION['arbitro_persona_id'] = $acceso_arbitro['persona_id'];
                    $_SESSION['arbitro_nombre'] = $nombre_completo;

                    require_once __DIR__ . '/includes/audit.php';
                    auditLog('login', 'login_delegado', $nombre_completo, 'Acceso árbitro (planilla)');

                    header('Location: admin.php');
                    exit;
                }

                login_rate_limit_register_failure($rate_key);
                $error = 'DNI o PIN incorrectos, o no tenés acceso habilitado.';
            } else {
                login_rate_limit_clear($rate_key);
                unset(
                    $_SESSION['arbitro_fichaje_id'],
                    $_SESSION['arbitro_torneo_id'],
                    $_SESSION['arbitro_persona_id'],
                    $_SESSION['arbitro_nombre']
                );
                $_SESSION['delegado_fichaje_id'] = $acceso_valido['fichaje_id'];
                $_SESSION['delegado_club_id'] = $acceso_valido['club_id'];
                $_SESSION['delegado_torneo_id'] = $acceso_valido['torneo_id'];
                $_SESSION['delegado_persona_id'] = $acceso_valido['persona_id'];
                $_SESSION['delegado_nombre'] = $nombre_completo;
                $_SESSION['delegado_funcion'] = isset($acceso_valido['funcion']) && $acceso_valido['funcion'] === 'representante' ? 'representante' : 'delegado';

                require_once __DIR__ . '/includes/audit.php';
                auditLog('login', 'login_delegado', $nombre_completo, 'Acceso delegado/representante');

                header('Location: admin.php');
                exit;
            }
        }
        }
    }
}

// Mensajes de error desde URL
if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'acceso_deshabilitado':
            $error = 'Tu acceso fue deshabilitado. Contactá al administrador.';
            break;
        case 'sin_permisos':
            $error = 'No tenés permisos para acceder a esa sección.';
            break;
        case 'sesion_expirada':
            $error = 'Tu sesión expiró. Iniciá sesión nuevamente.';
            break;
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'logout') {
    $mensaje = 'Cerraste sesión correctamente.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Acceso Delegados y Árbitros - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #1a5f2a 0%, #2d8a3e 50%, #1a5f2a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            padding: 2rem;
            max-width: 400px;
            width: 100%;
        }
        .login-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .login-header h2 {
            color: #1a5f2a;
            margin-bottom: 0.5rem;
        }
        .login-header .badge {
            background: #2d8a3e;
        }
        .btn-login {
            width: 100%;
            padding: 0.75rem;
            font-weight: 600;
            background: #1a5f2a;
            border-color: #1a5f2a;
        }
        .btn-login:hover {
            background: #144722;
            border-color: #144722;
        }
        .alert {
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h2>FADI</h2>
            <p><span class="badge">Delegados / Representantes / Árbitros</span></p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($mensaje): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($mensaje); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="mb-3">
                <label for="dni" class="form-label">DNI</label>
                <input type="text" class="form-control" id="dni" name="dni"
                       placeholder="Solo números sin puntos" required autofocus
                       inputmode="numeric" autocomplete="username"
                       value="<?php echo htmlspecialchars($_POST['dni'] ?? ''); ?>">
            </div>

            <div class="mb-3">
                <label for="pin" class="form-label">PIN</label>
                <input type="password" class="form-control" id="pin" name="pin"
                       placeholder="" required maxlength="8"
                       inputmode="numeric" pattern="[0-9]*" autocomplete="current-password">
            </div>

            <button type="submit" class="btn btn-primary btn-login">Ingresar</button>
        </form>

        <div class="mt-4 text-center">
            <a href="index.php" class="text-muted text-decoration-none">Volver al sitio</a>
            &nbsp;|&nbsp;
            <a href="login.php" class="text-muted text-decoration-none">Acceso administradores</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
