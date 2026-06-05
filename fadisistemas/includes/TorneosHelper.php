<?php
require_once __DIR__ . '/Database.php';

/**
 * Indica si existe la columna torneos.principal.
 */
function torneosTieneColumnaPrincipal() {
    static $hasPrincipal = null;
    if ($hasPrincipal !== null) {
        return $hasPrincipal;
    }
    $db = Database::getInstance();
    $r = $db->query("SHOW COLUMNS FROM torneos LIKE 'principal'");
    $hasPrincipal = (bool)($r && $r->num_rows > 0);
    return $hasPrincipal;
}

/**
 * Devuelve el torneo "principal" del sistema si existe.
 * Si no hay principal definido, devuelve el último torneo activo.
 * Si tampoco hay activo, devuelve null.
 *
 * @return array|null
 */
function getTorneoPrincipal() {
    $db = Database::getInstance();
    $hasPrincipal = torneosTieneColumnaPrincipal();

    // Intentar principal explícito
    if ($hasPrincipal) {
        $r = $db->query("SELECT * FROM torneos WHERE principal = 1 ORDER BY id DESC LIMIT 1");
        if ($r && $r->num_rows > 0) {
            return $r->fetch_assoc();
        }
    }

    // Fallback: último torneo activo (comportamiento anterior)
    $r2 = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY id DESC LIMIT 1");
    if ($r2 && $r2->num_rows > 0) {
        return $r2->fetch_assoc();
    }

    return null;
}

/**
 * Torneo a preseleccionar en fichaje, Excel de fichaje y listados asociados:
 * entre torneos activos, el que tenga principal=1 primero; si no hay activos,
 * el más reciente por principal/año/id.
 *
 * @return array|null
 */
function getTorneoPredeterminadoFichaje() {
    $db = Database::getInstance();
    $order = torneosTieneColumnaPrincipal() ? 'principal DESC, `año` DESC, id DESC' : '`año` DESC, id DESC';
    $r = $db->query("SELECT * FROM torneos WHERE activo = 1 ORDER BY $order LIMIT 1");
    if ($r && $r->num_rows > 0) {
        return $r->fetch_assoc();
    }
    $r2 = $db->query("SELECT * FROM torneos ORDER BY $order LIMIT 1");
    if ($r2 && $r2->num_rows > 0) {
        return $r2->fetch_assoc();
    }
    return null;
}

/**
 * Portada (index): torneo por defecto sin ?torneo_id=.
 * Si el principal tiene fecha de juego hoy → principal.
 * Si no, si algún torneo activo tiene fecha hoy → el más reciente (año, id).
 * Si no → principal.
 *
 * @return array|null Fila de torneos o null
 */
function getTorneoPredeterminadoIndex($fechaYmd = null) {
    $db = Database::getInstance();
    $dia = $fechaYmd ?: date('Y-m-d');
    $hoy_esc = $db->escape($dia);
    $torneo_principal = getTorneoPrincipal();
    $principal_id = $torneo_principal ? (int) $torneo_principal['id'] : 0;
    if ($principal_id > 0) {
        $rp = $db->query("SELECT 1 FROM fechas_fixture WHERE torneo_id = $principal_id AND fecha_partido IS NOT NULL AND DATE(fecha_partido) = '$hoy_esc' LIMIT 1");
        if ($rp && $rp->num_rows > 0) {
            return $torneo_principal;
        }
    }
    $ro = $db->query("
        SELECT t.id
        FROM torneos t
        INNER JOIN fechas_fixture ff ON ff.torneo_id = t.id
            AND ff.fecha_partido IS NOT NULL
            AND DATE(ff.fecha_partido) = '$hoy_esc'
        WHERE t.activo = 1
        ORDER BY t.año DESC, t.id DESC
        LIMIT 1
    ");
    if ($ro && $ro->num_rows > 0) {
        $oid = (int) $ro->fetch_assoc()['id'];
        $r_full = $db->query("SELECT * FROM torneos WHERE id = $oid LIMIT 1");
        if ($r_full && $r_full->num_rows > 0) {
            return $r_full->fetch_assoc();
        }
    }
    return $torneo_principal;
}

