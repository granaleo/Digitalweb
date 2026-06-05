<?php
/**
 * Sistema de Autenticación y Autorización
 * Verifica sesiones y permisos de acceso
 */

if (session_status() === PHP_SESSION_NONE) {
    $un_dia = 86400; // 24 horas en segundos
    session_set_cookie_params([
        'lifetime' => $un_dia,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    ini_set('session.gc_maxlifetime', (string) $un_dia);
    session_start();
}

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/permisos.php';

/**
 * Verifica si el usuario está autenticado (como usuario del sistema o como delegado/representante)
 * Redirige al login si no hay sesión activa
 */
function requireAuth() {
    if (esArbitro()) {
        $db = Database::getInstance();
        $fid = (int)$_SESSION['arbitro_fichaje_id'];
        $r = $db->query("SELECT a.activo FROM accesos_delegados a INNER JOIN fichajes_torneo f ON a.fichaje_id = f.id WHERE a.fichaje_id = $fid AND f.activo = 1");
        if ($r && $r->num_rows > 0 && (int)$r->fetch_assoc()['activo'] === 1) {
            return;
        }
        session_destroy();
        header('Location: login_delegado.php?error=acceso_deshabilitado');
        exit;
    }
    if (esDelegado()) {
        // Verificar que el acceso delegado siga activo
        $db = Database::getInstance();
        $fid = (int)$_SESSION['delegado_fichaje_id'];
        $r = $db->query("SELECT a.activo FROM accesos_delegados a INNER JOIN fichajes_torneo f ON a.fichaje_id = f.id WHERE a.fichaje_id = $fid AND f.activo = 1");
        if ($r && $r->num_rows > 0 && $r->fetch_assoc()['activo']) {
            return;
        }
        session_destroy();
        header('Location: login_delegado.php?error=acceso_deshabilitado');
        exit;
    }
    if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_nivel'])) {
        header('Location: login.php');
        exit;
    }
    $db = Database::getInstance();
    $usuario_id = (int)$_SESSION['usuario_id'];
    $result = $db->query("SELECT activo FROM usuarios WHERE id = $usuario_id");
    if ($result && $result->num_rows > 0) {
        $usuario = $result->fetch_assoc();
        if (!$usuario['activo']) {
            session_destroy();
            header('Location: login.php?error=cuenta_desactivada');
            exit;
        }
    } else {
        session_destroy();
        header('Location: login.php?error=usuario_no_encontrado');
        exit;
    }
}

/**
 * Indica si la sesión actual es de un delegado/representante (no usuario del sistema)
 */
function esDelegado() {
    return isset($_SESSION['delegado_fichaje_id']) && isset($_SESSION['delegado_club_id']) && isset($_SESSION['delegado_torneo_id']);
}

/**
 * Sesión de árbitro (mismo login DNI que delegados; acceso limitado a planillas).
 */
function esArbitro() {
    return isset($_SESSION['arbitro_fichaje_id'], $_SESSION['arbitro_torneo_id'], $_SESSION['arbitro_persona_id']);
}

function getArbitroTorneoId() {
    return isset($_SESSION['arbitro_torneo_id']) ? (int)$_SESSION['arbitro_torneo_id'] : null;
}

function getArbitroPersonaId() {
    return isset($_SESSION['arbitro_persona_id']) ? (int)$_SESSION['arbitro_persona_id'] : null;
}

function getArbitroFichajeId() {
    return isset($_SESSION['arbitro_fichaje_id']) ? (int)$_SESSION['arbitro_fichaje_id'] : null;
}

/**
 * ID del club del delegado (solo si esDelegado())
 */
function getDelegadoClubId() {
    return isset($_SESSION['delegado_club_id']) ? (int)$_SESSION['delegado_club_id'] : null;
}

/**
 * ID del torneo del delegado
 */
function getDelegadoTorneoId() {
    return isset($_SESSION['delegado_torneo_id']) ? (int)$_SESSION['delegado_torneo_id'] : null;
}

/**
 * ID de la persona (delegado/representante)
 */
function getDelegadoPersonaId() {
    return isset($_SESSION['delegado_persona_id']) ? (int)$_SESSION['delegado_persona_id'] : null;
}

/**
 * Persona vinculada al acceso actual (delegado, representante o árbitro).
 * Usuarios del sistema (login habitual) no tienen fila en `personas` asociada aquí.
 *
 * @return int|null ID en tabla personas o null
 */
function getPersonaIdSesionActual() {
    if (esArbitro()) {
        $id = getArbitroPersonaId();
        return $id > 0 ? $id : null;
    }
    if (esDelegado()) {
        $id = getDelegadoPersonaId();
        return $id > 0 ? $id : null;
    }
    return null;
}

/**
 * Verifica si el delegado puede acceder a este club (solo su club)
 */
function delegadoPuedeAccederClub($club_id) {
    if (!esDelegado()) return false;
    return (int)$club_id === (int)$_SESSION['delegado_club_id'];
}

/**
 * Función operativa de la sesión delegada: delegado o representante.
 */
function getDelegadoFuncionSesion() {
    if (!esDelegado()) return null;
    if (!isset($_SESSION['delegado_funcion'])) {
        $db = Database::getInstance();
        $fid = (int)($_SESSION['delegado_fichaje_id'] ?? 0);
        $r = $fid > 0 ? @$db->query("SELECT funcion FROM fichajes_torneo WHERE id = $fid LIMIT 1") : false;
        if ($r && $r->num_rows > 0) {
            $row = $r->fetch_assoc();
            $_SESSION['delegado_funcion'] = ($row['funcion'] ?? '') === 'representante' ? 'representante' : 'delegado';
        } else {
            $_SESSION['delegado_funcion'] = 'delegado';
        }
    }
    return $_SESSION['delegado_funcion'] === 'representante' ? 'representante' : 'delegado';
}

/**
 * Usuario plantilla de permisos para accesos externos.
 */
function getUsuarioPlantillaExterna() {
    if (esArbitro()) return '__PERFIL_ARBITRO__';
    if (esDelegado()) {
        $func = getDelegadoFuncionSesion();
        return $func === 'representante' ? '__PERFIL_REPRESENTANTE__' : '__PERFIL_DELEGADO__';
    }
    return null;
}

/**
 * Chequea permisos externos usando usuarios plantilla de referencia.
 * Devuelve null si no corresponde o si no existe plantilla, para usar fallback.
 */
function permisoDesdePlantillaExterna($permiso) {
    $usuario_plantilla = getUsuarioPlantillaExterna();
    if ($usuario_plantilla === null) {
        return null;
    }
    $db = Database::getInstance();
    $u = $db->escape($usuario_plantilla);
    $p = $db->escape($permiso);
    $r = @$db->query("SELECT up.permiso
        FROM usuarios u
        INNER JOIN usuario_permisos up ON up.usuario_id = u.id
        WHERE u.usuario = '$u'
          AND up.permiso = '$p'
        LIMIT 1");
    if ($r === false) {
        return null;
    }
    return $r->num_rows > 0;
}

/**
 * Verifica si el usuario tiene un nivel de acceso mínimo requerido
 * Niveles: admin > manager > editor > viewer
 * Los delegados no tienen nivel; si requieren admin/manager se redirigen.
 */
function requireNivel($nivel_minimo) {
    requireAuth();
    if (esDelegado() || esArbitro()) {
        header('Location: login_delegado.php?error=sin_permisos');
        exit;
    }
    $niveles = [
        'viewer' => 1,
        'editor' => 2,
        'manager' => 3,
        'admin' => 4
    ];
    
    $nivel_usuario = isset($niveles[$_SESSION['usuario_nivel']]) ? $niveles[$_SESSION['usuario_nivel']] : 0;
    $nivel_requerido = isset($niveles[$nivel_minimo]) ? $niveles[$nivel_minimo] : 999;
    
    if ($nivel_usuario < $nivel_requerido) {
        header('Location: admin.php?error=sin_permisos');
        exit;
    }
}

/**
 * Verifica si el usuario tiene acceso a una funcionalidad específica
 * Los delegados tienen acceso limitado: resultados (solo su club), informes_delegados
 * Para usuarios: admin tiene todo; si tiene permisos asignados en usuario_permisos se usan esos; sino, el nivel por defecto
 */
function tienePermiso($permiso) {
    if (esArbitro()) {
        $tpl = permisoDesdePlantillaExterna($permiso);
        if ($tpl !== null) return $tpl;
        $permisos_arbitro = ['planilla_juego', 'informes_arbitros'];
        return in_array($permiso, $permisos_arbitro);
    }
    if (esDelegado()) {
        $tpl = permisoDesdePlantillaExterna($permiso);
        if ($tpl !== null) return $tpl;
        $permisos_delegado = ['resultados', 'informes_delegados'];
        return in_array($permiso, $permisos_delegado);
    }
    if (!isset($_SESSION['usuario_nivel']) || !isset($_SESSION['usuario_id'])) {
        return false;
    }
    $nivel = $_SESSION['usuario_nivel'];
    $usuario_id = (int)$_SESSION['usuario_id'];

    // Admin tiene acceso a todo
    if (strtolower($nivel) === 'admin') {
        return true;
    }
    
    // Permisos exclusivos de admin: solo admin puede tenerlos
    if (in_array($permiso, getPermisosSoloAdmin())) {
        return false;
    }
    
    // No-admin: SOLO lo que admin le asignó en usuario_permisos (sin fallback por nivel)
    $db = Database::getInstance();
    $p = $db->escape($permiso);
    $r = @$db->query("SELECT 1 FROM usuario_permisos WHERE usuario_id = $usuario_id AND permiso = '$p' LIMIT 1");
    return ($r && $r->num_rows > 0);
}

/**
 * Verifica si el usuario tiene un permiso en la tabla usuario_permisos (sin considerar admin-only)
 * Útil para acceso a usuarios_admin: un manager con "usuarios" asignado puede gestionar usuarios.
 */
function usuarioTienePermisoEnDB($permiso) {
    if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_nivel'])) return false;
    $nivel = $_SESSION['usuario_nivel'];
    if ($nivel === 'admin') return true;
    $usuario_id = (int)$_SESSION['usuario_id'];
    $db = Database::getInstance();
    $p = $db->escape($permiso);
    $r = @$db->query("SELECT 1 FROM usuario_permisos WHERE usuario_id = $usuario_id AND permiso = '$p' LIMIT 1");
    return ($r && $r->num_rows > 0);
}

/**
 * Puede acceder a la gestión de usuarios: admin siempre; también quien tenga permiso "usuarios" asignado.
 */
function puedeGestionarUsuarios() {
    return esAdmin() || usuarioTienePermisoEnDB('usuarios');
}

/**
 * Verifica si el usuario actual es administrador (acceso total a todo).
 */
function esAdmin() {
    if (esDelegado() || esArbitro()) return false;
    $nivel = getUsuarioNivel();
    return $nivel !== null && strtolower($nivel) === 'admin';
}

/**
 * Obtiene el nombre del usuario actual
 */
function getUsuarioNombre() {
    if (esArbitro() && isset($_SESSION['arbitro_nombre'])) {
        return $_SESSION['arbitro_nombre'];
    }
    if (esDelegado() && isset($_SESSION['delegado_nombre'])) {
        return $_SESSION['delegado_nombre'];
    }
    return isset($_SESSION['usuario_nombre']) ? $_SESSION['usuario_nombre'] : 'Usuario';
}

/**
 * Obtiene el usuario de login (ej. "admin") para mostrar en el header
 */
function getUsuarioLogin() {
    if (esDelegado() || esArbitro()) return '';
    return isset($_SESSION['usuario']) ? $_SESSION['usuario'] : '';
}

/**
 * Obtiene el nivel de acceso del usuario actual
 */
function getUsuarioNivel() {
    if (esArbitro()) {
        return 'Arbitro';
    }
    if (esDelegado()) {
        $funcion = getDelegadoFuncionSesion() ?? 'delegado';
        return ucfirst($funcion);
    }
    return isset($_SESSION['usuario_nivel']) ? $_SESSION['usuario_nivel'] : null;
}

/**
 * Verifica si hay alguna sesión activa (usuario o delegado)
 */
function estaAutenticado() {
    return esDelegado() || esArbitro() || (isset($_SESSION['usuario_id']) && isset($_SESSION['usuario_nivel']));
}
