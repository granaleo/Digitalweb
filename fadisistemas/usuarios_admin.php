<?php
/**
 * Manejo de usuarios - Solo accesible con contraseña de administrador
 * Alta, baja y modificación de usuarios del sistema
 */
require_once 'config.php';
require_once 'includes/Database.php';
require_once 'includes/auth.php';
require_once 'includes/permisos.php';
require_once 'includes/audit.php';

requireAuth();
if (!puedeGestionarUsuarios()) {
    header('Location: admin.php?error=sin_permisos');
    exit;
}

$db = Database::getInstance();
$mensaje = '';
$tipo_mensaje = '';

$usuario_actual_id = (int)$_SESSION['usuario_id'];
$nivel_actual = getUsuarioNivel();
$niveles_orden = ['admin' => 4, 'manager' => 3, 'editor' => 2, 'viewer' => 1];
$orden_actual = isset($niveles_orden[$nivel_actual]) ? $niveles_orden[$nivel_actual] : 0;

function plantillasPermisosDefinidas(): array {
    return [
        '__PERFIL_DELEGADO__' => 'Plantilla permisos: Delegado',
        '__PERFIL_REPRESENTANTE__' => 'Plantilla permisos: Representante',
        '__PERFIL_ARBITRO__' => 'Plantilla permisos: Arbitro',
    ];
}

function esUsuarioPlantillaPermisosNombre(string $usuario): bool {
    return array_key_exists($usuario, plantillasPermisosDefinidas());
}

function cargarResumenPermisosPlantillas(Database $db): array {
    $resumen = [];
    foreach (plantillasPermisosDefinidas() as $usuario_tpl => $nombre_tpl) {
        $u = $db->escape($usuario_tpl);
        $row = null;
        $r = @$db->query("SELECT id, activo FROM usuarios WHERE usuario = '$u' LIMIT 1");
        if ($r && $r->num_rows > 0) {
            $row = $r->fetch_assoc();
        }
        $permisos = [];
        if ($row && !empty($row['id'])) {
            $uid = (int)$row['id'];
            $rp = @$db->query("SELECT permiso FROM usuario_permisos WHERE usuario_id = $uid ORDER BY permiso");
            if ($rp) {
                while ($p = $rp->fetch_assoc()) {
                    $permisos[] = (string)($p['permiso'] ?? '');
                }
            }
        }
        $resumen[] = [
            'usuario' => $usuario_tpl,
            'nombre' => $nombre_tpl,
            'existe' => $row !== null,
            'activo' => $row ? ((int)($row['activo'] ?? 0) === 1) : false,
            'permisos' => $permisos,
        ];
    }
    return $resumen;
}

function cargarResumenPermisosUsuariosSistema(Database $db, int $orden_actual, array $niveles_orden): array {
    $out = [];
    $sql = "SELECT u.id, u.usuario, u.nombre_completo, u.nivel_acceso, u.activo,
                   GROUP_CONCAT(up.permiso ORDER BY up.permiso SEPARATOR ',') AS permisos_csv
            FROM usuarios u
            LEFT JOIN usuario_permisos up ON up.usuario_id = u.id
            WHERE u.usuario NOT IN ('__PERFIL_DELEGADO__','__PERFIL_REPRESENTANTE__','__PERFIL_ARBITRO__')";
    if (!esAdmin()) {
        $sql .= " AND u.nivel_acceso != 'admin'";
    }
    $sql .= " GROUP BY u.id, u.usuario, u.nombre_completo, u.nivel_acceso, u.activo
              ORDER BY u.nivel_acceso DESC, u.usuario";
    $r = $db->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            if (!puedeModificarUsuarioObjetivo($row['nivel_acceso'] ?? null, $orden_actual, $niveles_orden)) {
                continue;
            }
            $csv = (string)($row['permisos_csv'] ?? '');
            $permisos = $csv !== '' ? array_values(array_filter(array_map('trim', explode(',', $csv)))) : [];
            $out[] = [
                'usuario' => (string)($row['usuario'] ?? ''),
                'nombre' => (string)($row['nombre_completo'] ?? ''),
                'nivel' => (string)($row['nivel_acceso'] ?? ''),
                'activo' => (int)($row['activo'] ?? 0) === 1,
                'permisos' => $permisos,
            ];
        }
    }
    return $out;
}

function nivelOrden($nivel, $niveles_orden) {
    return isset($niveles_orden[$nivel]) ? $niveles_orden[$nivel] : 0;
}

function puedeGestionarNivel($nivel_target, $orden_actual, $niveles_orden) {
    return $orden_actual > nivelOrden($nivel_target, $niveles_orden);
}

/** Niveles que el usuario logueado puede asignar al crear o editar cuentas. */
function nivelesAsignablesUsuarioGestion(int $orden_actual, array $niveles_orden): array {
    if (esAdmin()) {
        return ['admin', 'manager', 'editor', 'viewer'];
    }

    return array_values(array_filter(['admin', 'manager', 'editor', 'viewer'], function ($n) use ($orden_actual, $niveles_orden) {
        return $orden_actual > nivelOrden($n, $niveles_orden);
    }));
}

/** Si el usuario actual puede modificar en esta pantalla al usuario objetivo (por nivel). El admin puede a todos, inclusive sí mismo. */
function puedeModificarUsuarioObjetivo(?string $nivel_objetivo, int $orden_actual, array $niveles_orden): bool {
    if (!$nivel_objetivo) {
        return false;
    }
    if (esAdmin()) {
        return true;
    }

    return puedeGestionarNivel($nivel_objetivo, $orden_actual, $niveles_orden);
}

// Usuario con permiso 'usuarios' ya está habilitado; no pedir clave admin
$verificado = true;

// Procesar ABM
if ($verificado) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_usuarios_plantilla'])) {
        $plantillas = plantillasPermisosDefinidas();
        $creados = 0;
        foreach ($plantillas as $usuario_tpl => $nombre_tpl) {
            $u_esc = $db->escape($usuario_tpl);
            $r_ex = $db->query("SELECT id FROM usuarios WHERE usuario = '$u_esc' LIMIT 1");
            if ($r_ex && $r_ex->num_rows > 0) {
                continue;
            }
            $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            $nivel = 'viewer';
            $activo = 0; // Solo referencia de permisos, no inicia sesión.
            $stmt = $db->prepare("INSERT INTO usuarios (usuario, password, nombre_completo, nivel_acceso, activo, email) VALUES (?, ?, ?, ?, ?, '')");
            $stmt->bind_param("ssssi", $usuario_tpl, $hash, $nombre_tpl, $nivel, $activo);
            if ($stmt->execute()) {
                $creados++;
            }
        }
        if ($creados > 0) {
            $mensaje = 'Se crearon ' . $creados . ' usuario(s) plantilla para permisos.';
            $tipo_mensaje = 'success';
        } else {
            $mensaje = 'Los usuarios plantilla ya existían.';
            $tipo_mensaje = 'info';
        }
    }

    // Alta usuario
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_usuario']) && empty($_POST['usuario_id'])) {
        $usuario = trim($_POST['usuario'] ?? '');
        $password = $_POST['password'] ?? '';
        $nombre_completo = trim($_POST['nombre_completo'] ?? '');
        $nivel = $_POST['nivel_acceso'] ?? 'viewer';
        $email = trim($_POST['email'] ?? '');
        $niveles_permitidos = nivelesAsignablesUsuarioGestion($orden_actual, $niveles_orden);
        if ($usuario && $password && $nombre_completo && in_array($nivel, $niveles_permitidos, true)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $activo = 1;
            $stmt = $db->prepare("INSERT INTO usuarios (usuario, password, nombre_completo, nivel_acceso, activo, email) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssis", $usuario, $hash, $nombre_completo, $nivel, $activo, $email);
            if ($stmt->execute()) {
                $nuevo_id = $db->getLastInsertId();
                guardarPermisosUsuario($db, $nuevo_id, $nivel, $_POST);
                auditLog('alta', 'usuarios', $usuario . ' (' . $nombre_completo . ')', "Nivel: $nivel");
                $mensaje = 'Usuario creado correctamente.';
                $tipo_mensaje = 'success';
            } else {
                $mensaje = 'Error: ' . $stmt->error;
                $tipo_mensaje = 'danger';
            }
        } else {
            if ($usuario && $password && $nombre_completo && !in_array($nivel, $niveles_permitidos, true)) {
                $mensaje = 'Solo podés asignar niveles de menor rango al tuyo.';
            } else {
                $mensaje = 'Completá usuario, contraseña y nombre.';
            }
            $tipo_mensaje = 'danger';
        }
    }
    // Editar usuario
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_usuario']) && !empty($_POST['usuario_id'])) {
        $id = (int)$_POST['usuario_id'];
        $r_nivel = $db->query("SELECT nivel_acceso FROM usuarios WHERE id = $id LIMIT 1");
        $nivel_objetivo = null;
        if ($r_nivel && $r_nivel->num_rows > 0) $nivel_objetivo = $r_nivel->fetch_assoc()['nivel_acceso'];
        if (!puedeModificarUsuarioObjetivo($nivel_objetivo, $orden_actual, $niveles_orden)) {
            $mensaje = 'No podés editar a un usuario de tu mismo nivel o superior.';
            $tipo_mensaje = 'warning';
        } else {
        $usuario = trim($_POST['usuario'] ?? '');
        $password = $_POST['password'] ?? '';
        $nombre_completo = trim($_POST['nombre_completo'] ?? '');
        $nivel = $_POST['nivel_acceso'] ?? 'viewer';
        $niveles_permitidos = nivelesAsignablesUsuarioGestion($orden_actual, $niveles_orden);
        if (!in_array($nivel, $niveles_permitidos, true)) {
            $nivel = esAdmin() ? 'admin' : 'viewer';
        }
        $activo = isset($_POST['activo']) ? 1 : 0;
        if ($id === $usuario_actual_id) {
            $activo = 1;
        }
        $email = trim($_POST['email'] ?? '');
        if ($id && $usuario && $nombre_completo && in_array($nivel, $niveles_permitidos, true)) {
            if (esUsuarioPlantillaPermisosNombre($usuario)) {
                $activo = 0; // Plantillas nunca deben iniciar sesión.
            }
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE usuarios SET usuario=?, password=?, nombre_completo=?, nivel_acceso=?, activo=?, email=? WHERE id=?");
                $stmt->bind_param("ssssisi", $usuario, $hash, $nombre_completo, $nivel, $activo, $email, $id);
            } else {
                $stmt = $db->prepare("UPDATE usuarios SET usuario=?, nombre_completo=?, nivel_acceso=?, activo=?, email=? WHERE id=?");
                $stmt->bind_param("sssisi", $usuario, $nombre_completo, $nivel, $activo, $email, $id);
            }
            if ($stmt->execute()) {
                guardarPermisosUsuario($db, $id, $nivel, $_POST);
                auditLog('modificacion', 'usuarios', $usuario . ' (' . $nombre_completo . ')', "Nivel: $nivel, activo: $activo");
                if ($id === $usuario_actual_id) {
                    $_SESSION['usuario'] = $usuario;
                    $_SESSION['usuario_nombre'] = $nombre_completo;
                    $_SESSION['usuario_nivel'] = $nivel;
                }
                $mensaje = 'Usuario actualizado.';
                $tipo_mensaje = 'success';
            } else {
                $mensaje = 'Error: ' . $stmt->error;
                $tipo_mensaje = 'danger';
            }
        }
        }
    }
    // Baja (desactivar) - no borramos, desactivamos
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['desactivar_usuario'])) {
        $id = (int)($_POST['usuario_id'] ?? 0);
        if ($id && $id != $usuario_actual_id) {
            $r_tpl = $db->query("SELECT usuario FROM usuarios WHERE id = $id LIMIT 1");
            $es_plantilla = ($r_tpl && $r_tpl->num_rows > 0) ? esUsuarioPlantillaPermisosNombre((string)($r_tpl->fetch_assoc()['usuario'] ?? '')) : false;
            if ($es_plantilla) {
                $mensaje = 'Los usuarios plantilla son solo de referencia y no se pueden cambiar desde este botón.';
                $tipo_mensaje = 'info';
                goto fin_desactivar_usuario;
            }
            $r_nivel = $db->query("SELECT nivel_acceso FROM usuarios WHERE id = $id LIMIT 1");
            $nivel_objetivo = ($r_nivel && $r_nivel->num_rows > 0) ? $r_nivel->fetch_assoc()['nivel_acceso'] : null;
            if (!puedeModificarUsuarioObjetivo($nivel_objetivo, $orden_actual, $niveles_orden)) {
                $mensaje = 'No podés desactivar a un usuario de tu mismo nivel o superior.';
                $tipo_mensaje = 'warning';
            } else {
                $r_usr = $db->query("SELECT usuario, nombre_completo FROM usuarios WHERE id = $id LIMIT 1");
                $nom_usr = "ID $id";
                if ($r_usr && $r_usr->num_rows > 0) { $u = $r_usr->fetch_assoc(); $nom_usr = $u['usuario'] . ' (' . $u['nombre_completo'] . ')'; }
                if ($db->query("UPDATE usuarios SET activo = 0 WHERE id = $id")) {
                    auditLog('baja', 'usuarios', $nom_usr, 'Usuario desactivado');
                    $mensaje = 'Usuario desactivado.';
                    $tipo_mensaje = 'success';
                }
            }
        }
        fin_desactivar_usuario:
    }
    // Reactivar usuario
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activar_usuario'])) {
        $id = (int)($_POST['usuario_id'] ?? 0);
        if ($id) {
            $r_tpl = $db->query("SELECT usuario FROM usuarios WHERE id = $id LIMIT 1");
            $es_plantilla = ($r_tpl && $r_tpl->num_rows > 0) ? esUsuarioPlantillaPermisosNombre((string)($r_tpl->fetch_assoc()['usuario'] ?? '')) : false;
            if ($es_plantilla) {
                $mensaje = 'Los usuarios plantilla son solo de referencia y no se pueden activar para ingreso.';
                $tipo_mensaje = 'warning';
                goto fin_activar_usuario;
            }
            $r_nivel = $db->query("SELECT nivel_acceso FROM usuarios WHERE id = $id LIMIT 1");
            $nivel_objetivo = ($r_nivel && $r_nivel->num_rows > 0) ? $r_nivel->fetch_assoc()['nivel_acceso'] : null;
            if (!puedeModificarUsuarioObjetivo($nivel_objetivo, $orden_actual, $niveles_orden)) {
                $mensaje = 'No podés reactivar a un usuario de tu mismo nivel o superior.';
                $tipo_mensaje = 'warning';
            } else {
                $r_usr = $db->query("SELECT usuario, nombre_completo FROM usuarios WHERE id = $id LIMIT 1");
                $nom_usr = "ID $id";
                if ($r_usr && $r_usr->num_rows > 0) { $u = $r_usr->fetch_assoc(); $nom_usr = $u['usuario'] . ' (' . $u['nombre_completo'] . ')'; }
                if ($db->query("UPDATE usuarios SET activo = 1 WHERE id = $id")) {
                    auditLog('modificacion', 'usuarios', $nom_usr, 'Usuario reactivado');
                    $mensaje = 'Usuario reactivado.';
                    $tipo_mensaje = 'success';
                }
            }
        }
        fin_activar_usuario:
    }

    // Eliminación definitiva (solo admin)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['eliminar_usuario_definitivo'])) {
        if (!esAdmin()) {
            $mensaje = 'Solo un administrador puede eliminar usuarios definitivamente.';
            $tipo_mensaje = 'warning';
        } else {
            $id = (int)($_POST['usuario_id'] ?? 0);
            if ($id <= 0 || $id === $usuario_actual_id) {
                $mensaje = 'No se puede eliminar ese usuario.';
                $tipo_mensaje = 'warning';
            } else {
                $r_usr = $db->query("SELECT usuario, nombre_completo, nivel_acceso FROM usuarios WHERE id = $id LIMIT 1");
                if (!$r_usr || $r_usr->num_rows === 0) {
                    $mensaje = 'Usuario no encontrado.';
                    $tipo_mensaje = 'warning';
                } else {
                    $urow = $r_usr->fetch_assoc();
                    $usr_login = (string)($urow['usuario'] ?? '');
                    if (esUsuarioPlantillaPermisosNombre($usr_login)) {
                        $mensaje = 'Los usuarios plantilla no se eliminan desde este botón.';
                        $tipo_mensaje = 'info';
                    } else {
                        $nom_usr = $usr_login . ' (' . (string)($urow['nombre_completo'] ?? '') . ')';
                        // Intentar limpiar permisos asociados antes de borrar el usuario
                        @$db->query("DELETE FROM usuario_permisos WHERE usuario_id = $id");
                        if ($db->query("DELETE FROM usuarios WHERE id = $id LIMIT 1")) {
                            auditLog('baja', 'usuarios', $nom_usr, 'Usuario eliminado definitivamente');
                            $mensaje = 'Usuario eliminado definitivamente.';
                            $tipo_mensaje = 'success';
                        } else {
                            $err = $db->getConnection()->error ?? '';
                            $mensaje = 'No se pudo eliminar el usuario' . ($err !== '' ? ': ' . $err : '') . '.';
                            $tipo_mensaje = 'danger';
                        }
                    }
                }
            }
        }
    }
}

$usuarios_lista = [];
if ($verificado) {
    $sql = "SELECT id, usuario, nombre_completo, nivel_acceso, activo, email FROM usuarios";
    if (!esAdmin()) {
        $sql .= " WHERE nivel_acceso != 'admin'";
    }
    $sql .= " ORDER BY nivel_acceso DESC, usuario";
    $r = $db->query($sql);
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            if (puedeModificarUsuarioObjetivo($row['nivel_acceso'] ?? null, $orden_actual, $niveles_orden)) {
                $usuarios_lista[] = $row;
            }
        }
    }
}

function guardarPermisosUsuario($db, $usuario_id, $nivel, $post) {
    $usuario_id = (int)$usuario_id;
    @$db->query("DELETE FROM usuario_permisos WHERE usuario_id = $usuario_id");
    if ($nivel === 'admin') {
        auditLog('modificacion', 'usuario_permisos', 'Usuario ID ' . $usuario_id, 'Nivel admin: permisos en tabla vaciados (acceso total)');
        return;
    }
    $permisos_disponibles = array_keys(getPermisosDisponibles());
    $permisos_ocultos_abm = ['tablas', 'estadisticas'];
    $solo_admin = getPermisosSoloAdmin();
    $asignados = [];
    foreach ($permisos_disponibles as $perm) {
        if (in_array($perm, $permisos_ocultos_abm, true)) continue;
        if (in_array($perm, $solo_admin)) continue;
        if ($perm === 'usuarios' && !esAdmin()) continue;
        if (!esAdmin() && !tienePermiso($perm)) continue;
        if (!empty($post['perm_' . $perm])) {
            $p = $db->escape($perm);
            @$db->query("INSERT INTO usuario_permisos (usuario_id, permiso) VALUES ($usuario_id, '$p')");
            $asignados[] = $perm;
        }
    }
    auditLog('modificacion', 'usuario_permisos', 'Usuario ID ' . $usuario_id, $asignados === [] ? '(ninguno)' : implode(', ', $asignados));
}

function cargarPermisosUsuario($db, $usuario_id) {
    $permisos = [];
    $usuario_id = (int)$usuario_id;
    $r = @$db->query("SELECT permiso FROM usuario_permisos WHERE usuario_id = $usuario_id");
    if ($r) while ($row = $r->fetch_assoc()) $permisos[] = $row['permiso'];
    return $permisos;
}

function permisoMarcado($perm, $usuario_editar, $permisos_usuario, $defaults_por_nivel) {
    if (!$usuario_editar) return in_array($perm, $defaults_por_nivel['viewer'] ?? []);
    if ($usuario_editar['nivel_acceso'] === 'admin') return true;
    if (!empty($permisos_usuario)) return in_array($perm, $permisos_usuario);
    return in_array($perm, $defaults_por_nivel[$usuario_editar['nivel_acceso']] ?? []);
}

$editar_id = isset($_GET['editar']) ? (int)$_GET['editar'] : 0;
$usuario_editar = null;
$permisos_usuario = [];
if ($editar_id) {
    foreach ($usuarios_lista as $u) {
        if ((int)$u['id'] === $editar_id) { $usuario_editar = $u; break; }
    }
    if ($usuario_editar && !esAdmin() && $usuario_editar['nivel_acceso'] === 'admin') {
        $usuario_editar = null;
        $editar_id = 0;
    }
    if ($usuario_editar) {
        $permisos_usuario = cargarPermisosUsuario($db, $editar_id);
    }
}

$resumen_plantillas = cargarResumenPermisosPlantillas($db);
$resumen_usuarios_permisos = cargarResumenPermisosUsuariosSistema($db, $orden_actual, $niveles_orden);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include __DIR__ . '/includes/favicon.php'; ?>
    <title>Manejo de usuarios - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include __DIR__ . '/includes/admin_panel_header_styles.php'; ?>
</head>
<body>
        <?php include __DIR__ . '/includes/admin_panel_header_bar.php'; ?>
<div class="container mt-4">
        <h1 class="mb-4">Manejo de usuarios</h1>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible">
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            <div class="row">
                <div class="col-lg-5">
                    <div class="card mb-4">
                        <div class="card-header"><?php echo $usuario_editar ? 'Editar usuario' : 'Alta de usuario'; ?></div>
                        <div class="card-body">
                            <?php if ($usuario_editar): ?>
                            <a href="usuarios_admin.php" class="btn btn-outline-secondary btn-sm mb-2">Cancelar edición</a>
                            <?php endif; ?>
                            <form method="post">
                                <input type="hidden" name="guardar_usuario" value="1">
                                <?php if ($usuario_editar): ?>
                                <input type="hidden" name="usuario_id" value="<?php echo $usuario_editar['id']; ?>">
                                <?php endif; ?>
                                <div class="mb-2">
                                    <label class="form-label">Usuario *</label>
                                    <input type="text" name="usuario" class="form-control" value="<?php echo $usuario_editar ? htmlspecialchars($usuario_editar['usuario']) : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Contraseña <?php echo $usuario_editar ? '(dejar vacío para no cambiar)' : '*'; ?></label>
                                    <input type="password" name="password" class="form-control" <?php echo !$usuario_editar ? 'required' : ''; ?>>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Nombre completo *</label>
                                    <input type="text" name="nombre_completo" class="form-control" value="<?php echo $usuario_editar ? htmlspecialchars($usuario_editar['nombre_completo']) : ''; ?>" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Nivel de acceso</label>
                                    <select name="nivel_acceso" id="nivel_acceso" class="form-select">
                                        <?php
                                        $niveles_labels = ['admin'=>'Administrador','manager'=>'Gestor','editor'=>'Editor','viewer'=>'Visualizador'];
                                        $asignables_form = nivelesAsignablesUsuarioGestion($orden_actual, $niveles_orden);
                                        $opciones_nivel = 0;
                                        foreach ($niveles_labels as $v => $l):
                                            if (!in_array($v, $asignables_form, true)) continue;
                                            $opciones_nivel++;
                                        ?>
                                        <option value="<?php echo $v; ?>" <?php echo ($usuario_editar && $usuario_editar['nivel_acceso']===$v) ? 'selected' : ''; ?>><?php echo $l; ?></option>
                                        <?php endforeach; ?>
                                        <?php if ($opciones_nivel === 0): ?>
                                        <option value="" disabled>— No hay nivel de menor rango al tuyo —</option>
                                        <?php endif; ?>
                                    </select>
                                    <small class="text-muted"><?php echo esAdmin() ? 'Como administrador podés asignar cualquier nivel.' : 'Solo podés asignar niveles de menor rango al tuyo.'; ?></small>
                                </div>
                                <?php
                                $defaults_por_nivel = [
                                    'manager' => ['clubes','fichaje','planillas','resultados','descuentos','boletines','descargas','informes','informes_delegados','backup_restore','accesos_delegados'],
                                    'editor' => ['fichaje','planillas','resultados','informes','informes_delegados'],
                                    'viewer' => ['planillas']
                                ];
                                $permisos_ocultos_abm = ['tablas', 'estadisticas'];
                                $permisos_admin_only = getPermisosSoloAdmin(); // No se muestran ni asignan a no-admin
                                ?>
                                <div class="mb-3">
                                    <label class="form-label">Permisos (cuadros que puede ver en el panel)</label>
                                    <div id="bloque_permisos" class="border rounded p-2" style="max-height: 200px; overflow-y: auto;">
                                        <?php foreach (getPermisosDisponibles() as $perm => $label): ?>
                                        <?php if (in_array($perm, $permisos_ocultos_abm, true)) continue; ?>
                                        <?php if (in_array($perm, $permisos_admin_only)) continue; ?>
                                        <?php if ($perm === 'usuarios' && !esAdmin()) continue; ?>
                                        <?php if (!esAdmin() && !tienePermiso($perm)) continue; ?>
                                        <div class="form-check">
                                            <input class="form-check-input perm-check" type="checkbox" name="perm_<?php echo $perm; ?>" id="perm_<?php echo $perm; ?>" value="1"
                                                <?php echo permisoMarcado($perm, $usuario_editar, $permisos_usuario, $defaults_por_nivel) ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="perm_<?php echo $perm; ?>"><?php echo htmlspecialchars($label); ?></label>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <small class="text-muted">Solo se muestran los permisos que vos tenés. Solo aplica a usuarios que no son Administrador.</small>
                                </div>
                                <?php if ($usuario_editar): ?>
                                <div class="mb-2 form-check">
                                    <input type="checkbox" name="activo" class="form-check-input" id="activo" <?php echo $usuario_editar['activo'] ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="activo">Activo</label>
                                </div>
                                <?php endif; ?>
                                <script>
                                document.getElementById('nivel_acceso').addEventListener('change', function() {
                                    var isAdmin = this.value === 'admin';
                                    document.querySelectorAll('.perm-check').forEach(function(cb) { cb.disabled = isAdmin; if (isAdmin) cb.checked = true; });
                                });
                                document.getElementById('nivel_acceso').dispatchEvent(new Event('change'));
                                </script>
                                <div class="mb-2">
                                    <label class="form-label">Email</label>
                                    <input type="email" name="email" class="form-control" value="<?php echo $usuario_editar ? htmlspecialchars($usuario_editar['email'] ?? '') : ''; ?>">
                                </div>
                                <button type="submit" class="btn btn-primary"><?php echo $usuario_editar ? 'Guardar cambios' : 'Crear usuario'; ?></button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="card">
                        <div class="card-header">Usuarios del sistema</div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0">
                                    <thead><tr><th>Usuario</th><th>Nombre</th><th>Nivel</th><th>Estado</th><th></th></tr></thead>
                                    <tbody>
                                        <?php foreach ($usuarios_lista as $u): ?>
                                        <?php $es_plantilla = esUsuarioPlantillaPermisosNombre((string)($u['usuario'] ?? '')); ?>
                                        <tr class="<?php echo !$u['activo'] ? 'table-secondary' : ''; ?>">
                                            <td><?php echo htmlspecialchars($u['usuario']); ?></td>
                                            <td><?php echo htmlspecialchars($u['nombre_completo']); ?></td>
                                            <td><span class="badge bg-<?php echo $u['nivel_acceso']==='admin'?'danger':($u['nivel_acceso']==='manager'?'warning':'secondary'); ?>"><?php echo ucfirst($u['nivel_acceso']); ?></span></td>
                                            <td><?php echo $u['activo'] ? 'Activo' : 'Inactivo'; ?></td>
                                            <td>
                                                <a href="usuarios_admin.php?editar=<?php echo $u['id']; ?>" class="btn btn-sm btn-outline-primary">Editar permisos</a>
                                                <?php if (!$es_plantilla && $u['activo'] && (int)$u['id'] !== $usuario_actual_id): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('¿Desactivar este usuario?');">
                                                    <input type="hidden" name="desactivar_usuario" value="1">
                                                    <input type="hidden" name="usuario_id" value="<?php echo $u['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Desactivar</button>
                                                </form>
                                                <?php elseif (!$es_plantilla && !$u['activo']): ?>
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="activar_usuario" value="1">
                                                    <input type="hidden" name="usuario_id" value="<?php echo $u['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-success">Reactivar</button>
                                                </form>
                                                <?php endif; ?>
                                                <?php if (esAdmin() && !$es_plantilla && (int)$u['id'] !== $usuario_actual_id): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('¿Eliminar definitivamente este usuario de la base de datos? Esta acción no se puede deshacer.');">
                                                    <input type="hidden" name="eliminar_usuario_definitivo" value="1">
                                                    <input type="hidden" name="usuario_id" value="<?php echo $u['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">Eliminar</button>
                                                </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="alert alert-secondary py-2 small mt-4">
                <strong>Plantillas de permisos (sin ingreso):</strong> Podés crear usuarios de referencia para <em>delegado</em>, <em>representante</em> y <em>arbitro</em>. Sirven para configurar permisos, pero siempre quedan inactivos.
                <form method="post" class="d-inline ms-2">
                    <input type="hidden" name="crear_usuarios_plantilla" value="1">
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Crear usuarios plantilla</button>
                </form>
            </div>
            <div class="card mb-3">
                <div class="card-header">Permisos efectivos de plantillas (acceso externo)</div>
                <div class="card-body py-2">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Plantilla</th>
                                    <th>Estado</th>
                                    <th>Permisos asignados</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($resumen_plantillas as $rp): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo htmlspecialchars($rp['nombre']); ?></div>
                                        <div class="text-muted small"><?php echo htmlspecialchars($rp['usuario']); ?></div>
                                    </td>
                                    <td>
                                        <?php if (!$rp['existe']): ?>
                                            <span class="badge text-bg-warning">No creada</span>
                                        <?php elseif ($rp['activo']): ?>
                                            <span class="badge text-bg-danger">Activa (no recomendado)</span>
                                        <?php else: ?>
                                            <span class="badge text-bg-success">Inactiva</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!$rp['existe']): ?>
                                            <span class="text-muted">Sin usuario plantilla</span>
                                        <?php elseif (empty($rp['permisos'])): ?>
                                            <span class="text-muted">Sin permisos asignados</span>
                                        <?php else: ?>
                                            <span class="small"><?php echo htmlspecialchars(implode(', ', $rp['permisos'])); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="card mb-3">
                <div class="card-header">Permisos efectivos de usuarios del sistema</div>
                <div class="card-body py-2">
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Usuario</th>
                                    <th>Nivel</th>
                                    <th>Estado</th>
                                    <th>Permisos asignados</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($resumen_usuarios_permisos as $ru): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?php echo htmlspecialchars($ru['usuario']); ?></div>
                                        <div class="text-muted small"><?php echo htmlspecialchars($ru['nombre']); ?></div>
                                    </td>
                                    <td><?php echo htmlspecialchars(ucfirst($ru['nivel'])); ?></td>
                                    <td><?php echo $ru['activo'] ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Inactivo</span>'; ?></td>
                                    <td>
                                        <?php if (strtolower($ru['nivel']) === 'admin'): ?>
                                            <span class="text-muted">Acceso total (admin)</span>
                                        <?php elseif (empty($ru['permisos'])): ?>
                                            <span class="text-muted">Sin permisos asignados</span>
                                        <?php else: ?>
                                            <span class="small"><?php echo htmlspecialchars(implode(', ', $ru['permisos'])); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
