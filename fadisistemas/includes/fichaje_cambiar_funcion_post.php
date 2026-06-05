<?php
if (!function_exists('esAdmin')) {
    require_once __DIR__ . '/auth.php';
}
/**
 * Ejecuta POST cambiar_funcion_fichaje (misma lógica que fichaje.php).
 *
 * @param object $db Database::getInstance()
 * @param int    $torneo_id Torneo del fichaje (GET en fichaje.php; POST torneo_context_id en editar_fichajes.php)
 * @param array  $funciones Mapa función => etiqueta (keys válidas para nueva función)
 * @param string &$mensaje
 * @param string &$tipo_mensaje
 * @return bool true si el fichaje se actualizó (el llamador debe hacer redirect); false si error o no aplica
 */
function fichaje_procesar_cambiar_funcion_post($db, $torneo_id, array $funciones, &$mensaje, &$tipo_mensaje) {
    $mensaje = '';
    $tipo_mensaje = '';

    if (!esAdmin() && !tienePermiso('fichaje')) {
        $mensaje = 'No tenés permiso para cambiar la función de un fichaje.';
        $tipo_mensaje = 'danger';
        return false;
    }
    if ($torneo_id <= 0) {
        $mensaje = 'Seleccioná un torneo.';
        $tipo_mensaje = 'danger';
        return false;
    }

    $fid = (int)($_POST['fichaje_id'] ?? 0);
    $nueva = trim((string)($_POST['nueva_funcion'] ?? ''));
    $club_post = isset($_POST['club_id_nuevo']) && $_POST['club_id_nuevo'] !== '' ? (int)$_POST['club_id_nuevo'] : 0;
    $cat_post = isset($_POST['categoria_id_nuevo']) && $_POST['categoria_id_nuevo'] !== '' ? (int)$_POST['categoria_id_nuevo'] : 0;

    if ($fid <= 0 || !array_key_exists($nueva, $funciones)) {
        $mensaje = 'Datos inválidos para cambiar la función.';
        $tipo_mensaje = 'danger';
        return false;
    }

    $stmt = $db->prepare('SELECT f.* FROM fichajes_torneo f WHERE f.id = ? AND f.torneo_id = ? AND f.activo = 1 LIMIT 1');
    $stmt->bind_param('ii', $fid, $torneo_id);
    $stmt->execute();
    $cur = $stmt->get_result()->fetch_assoc();
    if (!$cur) {
        $mensaje = 'No se encontró el fichaje activo en este torneo.';
        $tipo_mensaje = 'danger';
        return false;
    }

    $pid = (int)$cur['persona_id'];
    $old_fun = (string)$cur['funcion'];
    $old_club = ($cur['club_id'] !== null && $cur['club_id'] !== '') ? (int)$cur['club_id'] : null;
    $old_cat = ($cur['categoria_id'] !== null && $cur['categoria_id'] !== '') ? (int)$cur['categoria_id'] : 0;

    if ($old_fun === 'jugador') {
        $mensaje = 'No se puede cambiar la función ni el club desde aquí cuando el fichaje es jugador (evita inconsistencias de categoría/planilla). Bajá el fichaje y cargalo de nuevo con otro rol si corresponde.';
        $tipo_mensaje = 'warning';
        return false;
    }

    $club_nuevo = null;
    if ($nueva === 'arbitro') {
        $club_nuevo = null;
    } else {
        if ($club_post > 0) {
            $club_nuevo = $club_post;
        } elseif ($old_club !== null && $old_club > 0) {
            $club_nuevo = $old_club;
        }
        if ($club_nuevo === null || $club_nuevo <= 0) {
            $mensaje = 'Para esa función hay que elegir un club.';
            $tipo_mensaje = 'danger';
            return false;
        }
    }

    $cat_nueva = null;
    if ($nueva === 'jugador') {
        if ($cat_post > 0) {
            $cat_nueva = $cat_post;
        } elseif ($old_fun === 'jugador' && $old_cat > 0) {
            $cat_nueva = $old_cat;
        }
        if ($cat_nueva === null || $cat_nueva <= 0) {
            $mensaje = 'Para jugador elegí una categoría.';
            $tipo_mensaje = 'danger';
            return false;
        }
    }

    $r_liga = $db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fichajes_torneo' AND COLUMN_NAME = 'liga_arbitro_id' LIMIT 1");
    $tiene_liga_arbitro = ($r_liga && $r_liga->num_rows > 0);

    // La UNIQUE en BD incluye todas las filas (activas o no); antes solo mirábamos activo=1 y MySQL podía fallar igual.
    $dup = false;
    if ($nueva === 'arbitro') {
        $st_dup = $db->prepare('SELECT id FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND funcion = \'arbitro\' AND club_id IS NULL AND id <> ? LIMIT 1');
        $st_dup->bind_param('iii', $torneo_id, $pid, $fid);
        $st_dup->execute();
        $dup = $st_dup->get_result()->num_rows > 0;
    } else {
        $cid_dup = (int)$club_nuevo;
        $st_dup = $db->prepare('SELECT id FROM fichajes_torneo WHERE torneo_id = ? AND persona_id = ? AND funcion = ? AND club_id = ? AND id <> ? LIMIT 1');
        $st_dup->bind_param('iisii', $torneo_id, $pid, $nueva, $cid_dup, $fid);
        $st_dup->execute();
        $dup = $st_dup->get_result()->num_rows > 0;
    }

    if ($dup) {
        $mensaje = 'Ya existe otro fichaje con esa función' . ($nueva === 'arbitro' ? ' como árbitro' : ' en ese club') . ' para esa persona en este torneo (la base no permite duplicar torneo + persona + función + club, incluso si el otro registro está inhabilitado). Revisá en Fichaje si hay un fichaje viejo/inactivo con el mismo rol y club y eliminalo o unificá antes de cambiar.';
        $tipo_mensaje = 'danger';
        return false;
    }

    $ok = false;
    if ($nueva === 'arbitro') {
        $sql_u = 'UPDATE fichajes_torneo SET funcion = \'arbitro\', club_id = NULL, categoria_id = NULL';
        if ($tiene_liga_arbitro) {
            $sql_u .= ', liga_arbitro_id = NULL';
        }
        $sql_u .= ' WHERE id = ? AND torneo_id = ? AND activo = 1 LIMIT 1';
        $upd = $db->prepare($sql_u);
        $upd->bind_param('ii', $fid, $torneo_id);
        $ok = $upd->execute();
    } elseif ($nueva === 'jugador') {
        $sql_u = 'UPDATE fichajes_torneo SET funcion = \'jugador\', club_id = ?, categoria_id = ?';
        if ($tiene_liga_arbitro) {
            $sql_u .= ', liga_arbitro_id = NULL';
        }
        $sql_u .= ' WHERE id = ? AND torneo_id = ? AND activo = 1 LIMIT 1';
        $upd = $db->prepare($sql_u);
        $cid_u = (int)$club_nuevo;
        $cat_u = (int)$cat_nueva;
        $upd->bind_param('iiii', $cid_u, $cat_u, $fid, $torneo_id);
        $ok = $upd->execute();
    } else {
        $sql_u = 'UPDATE fichajes_torneo SET funcion = ?, club_id = ?, categoria_id = NULL';
        if ($tiene_liga_arbitro) {
            $sql_u .= ', liga_arbitro_id = NULL';
        }
        $sql_u .= ' WHERE id = ? AND torneo_id = ? AND activo = 1 LIMIT 1';
        $upd = $db->prepare($sql_u);
        $cid_u = (int)$club_nuevo;
        $upd->bind_param('siii', $nueva, $cid_u, $fid, $torneo_id);
        $ok = $upd->execute();
    }

    if (!$ok) {
        $mensaje = 'No se pudo actualizar el fichaje: ' . htmlspecialchars($upd->error ?? '', ENT_QUOTES, 'UTF-8');
        $tipo_mensaje = 'danger';
        return false;
    }

    require_once __DIR__ . '/audit.php';
    $stmt_nom = $db->prepare('SELECT p.nombre, p.apellido FROM personas p WHERE p.id = ? LIMIT 1');
    $stmt_nom->bind_param('i', $pid);
    $stmt_nom->execute();
    $rn = $stmt_nom->get_result()->fetch_assoc();
    $nom_txt = $rn ? trim($rn['apellido'] . ' ' . $rn['nombre']) : ('persona_id ' . $pid);
    auditLog('modificacion', 'fichaje', $nom_txt . ': ' . $old_fun . ' → ' . $nueva, 'fichaje_id=' . $fid . ', torneo_id=' . $torneo_id);

    return true;
}
