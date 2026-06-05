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
    }
    // Reactivar usuario
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activar_usuario'])) {
        $id = (int)($_POST['usuario_id'] ?? 0);
        if ($id) {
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
    $solo_admin = getPermisosSoloAdmin();
    $asignados = [];
    foreach ($permisos_disponibles as $perm) {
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
                                    'manager' => ['clubes','fichaje','planillas','resultados','tablas','descuentos','boletines','descargas','informes','informes_delegados','estadisticas','backup_restore','accesos_delegados'],
                                    'editor' => ['fichaje','planillas','resultados','tablas','informes','informes_delegados','estadisticas'],
                                    'viewer' => ['planillas','tablas','estadisticas']
                                ];
                                $permisos_admin_only = getPermisosSoloAdmin(); // No se muestran ni asignan a no-admin
                                ?>
                                <div class="mb-3">
                                    <label class="form-label">Permisos (cuadros que puede ver en el panel)</label>
                                    <div id="bloque_permisos" class="border rounded p-2" style="max-height: 200px; overflow-y: auto;">
                                        <?php foreach (getPermisosDisponibles() as $perm => $label): ?>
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
                                        <tr class="<?php echo !$u['activo'] ? 'table-secondary' : ''; ?>">
                                            <td><?php echo htmlspecialchars($u['usuario']); ?></td>
                                            <td><?php echo htmlspecialchars($u['nombre_completo']); ?></td>
                                            <td><span class="badge bg-<?php echo $u['nivel_acceso']==='admin'?'danger':($u['nivel_acceso']==='manager'?'warning':'secondary'); ?>"><?php echo ucfirst($u['nivel_acceso']); ?></span></td>
                                            <td><?php echo $u['activo'] ? 'Activo' : 'Inactivo'; ?></td>
                                            <td>
                                                <a href="usuarios_admin.php?editar=<?php echo $u['id']; ?>" class="btn btn-sm btn-outline-primary">Editar</a>
                                                <?php if ($u['activo'] && (int)$u['id'] !== $usuario_actual_id): ?>
                                                <form method="post" class="d-inline" onsubmit="return confirm('¿Desactivar este usuario?');">
                                                    <input type="hidden" name="desactivar_usuario" value="1">
                                                    <input type="hidden" name="usuario_id" value="<?php echo $u['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Desactivar</button>
                                                </form>
                                                <?php elseif (!$u['activo']): ?>
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="activar_usuario" value="1">
                                                    <input type="hidden" name="usuario_id" value="<?php echo $u['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-success">Reactivar</button>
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
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
