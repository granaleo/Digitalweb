<?php
$un_dia = 86400; // 24 horas
$es_https = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
session_set_cookie_params($un_dia, '/', '', $es_https, true);
ini_set('session.gc_maxlifetime', (string) $un_dia);
session_start();
require_once 'config.php';
require_once 'includes/Database.php';
require_once __DIR__ . '/includes/login_rate_limit.php';

$error = '';
$mensaje = '';

// Si ya está autenticado, redirigir al admin o a la URL indicada
if (isset($_SESSION['usuario_id'])) {
    $redirect = isset($_GET['redirect']) ? $_GET['redirect'] : 'admin.php';
    header('Location: ' . (preg_match('/^[a-z0-9_.\-]+\.php(\?.*)?$/i', $redirect) ? $redirect : 'admin.php'));
    exit;
}

// Procesar login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['usuario']) && isset($_POST['password'])) {
    $usuario_raw = is_string($_POST['usuario']) ? $_POST['usuario'] : '';
    $rate_key = login_rate_limit_key_admin($usuario_raw);
    $st_rate = login_rate_limit_status($rate_key);
    if ($st_rate['locked']) {
        $error = login_rate_limit_mensaje_bloqueo($st_rate['retry_after']);
    } else {
    $db = Database::getInstance();
    $usuario = $db->escape($usuario_raw);
    $password = $_POST['password'];
    
    $query = "SELECT id, usuario, password, nombre_completo, nivel_acceso, activo FROM usuarios WHERE usuario = '$usuario' AND activo = 1 LIMIT 1";
    $result = $db->query($query);
    
    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        if (password_verify($password, $user['password'])) {
            login_rate_limit_clear($rate_key);
            // Login exitoso
            $_SESSION['usuario_id'] = $user['id'];
            $_SESSION['usuario'] = $user['usuario'];
            $_SESSION['usuario_nombre'] = $user['nombre_completo'];
            $_SESSION['usuario_nivel'] = $user['nivel_acceso'];
            
            require_once __DIR__ . '/includes/audit.php';
            auditLog('login', 'login', $user['usuario'], 'Acceso al sistema');
            
            // Actualizar último acceso
            $db->query("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = {$user['id']}");
            
            // Redirigir a la URL indicada o a admin.php
            $redirect = isset($_POST['redirect']) ? $_POST['redirect'] : (isset($_GET['redirect']) ? $_GET['redirect'] : 'admin.php');
            $destino = (is_string($redirect) && preg_match('/^[a-z0-9_.\-]+\.php(\?.*)?$/i', $redirect)) ? $redirect : 'admin.php';
            header('Location: ' . $destino);
            exit;
        } else {
            login_rate_limit_register_failure($rate_key);
            $error = 'Usuario o contraseña incorrectos';
        }
    } else {
        login_rate_limit_register_failure($rate_key);
        $error = 'Usuario o contraseña incorrectos';
    }
    }
}

// Mensajes de error desde URL
if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'cuenta_desactivada':
            $error = 'Tu cuenta ha sido desactivada. Contacta al administrador.';
            break;
        case 'usuario_no_encontrado':
            $error = 'Usuario no encontrado en el sistema.';
            break;
        case 'sin_permisos':
            $error = 'No tienes permisos para acceder a esa sección.';
            break;
        case 'sesion_expirada':
            $error = 'Tu sesión ha expirado. Por favor, inicia sesión nuevamente.';
            break;
    }
}

if (isset($_GET['logout'])) {
    $mensaje = 'Has cerrado sesión correctamente';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Iniciar Sesión - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
            color: #333;
            margin-bottom: 0.5rem;
        }
        .login-header p {
            color: #666;
            font-size: 0.9rem;
        }
        .btn-login {
            width: 100%;
            padding: 0.75rem;
            font-weight: 600;
        }
        .alert {
            margin-bottom: 1rem;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-header">
            <h2><?php echo SITE_NAME; ?></h2>
            <p>Sistema de Administración</p>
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
            <?php if (!empty($_GET['redirect'])): ?>
            <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($_GET['redirect']); ?>">
            <?php endif; ?>
            <div class="mb-3">
                <label for="usuario" class="form-label">Usuario</label>
                <input type="text" class="form-control" id="usuario" name="usuario" required autofocus>
            </div>
            
            <div class="mb-3">
                <label for="password" class="form-label">Contraseña</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>
            
            <button type="submit" class="btn btn-primary btn-login">Iniciar Sesión</button>
        </form>
        
        <div class="mt-4 text-center">
            <a href="index.php" class="text-muted text-decoration-none">Volver al sitio público</a>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
