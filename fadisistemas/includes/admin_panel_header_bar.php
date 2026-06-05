<?php
/**
 * Barra superior unificada del panel (mismo aspecto que admin.php).
 * Requiere config + auth; sesión ya autenticada.
 *
 * Opcional antes del include:
 * - $admin_panel_header_base: prefijo URL ('' o '../' desde subcarpetas)
 * - $admin_panel_header_extra_class: clases extra en <header> (ej. no-print)
 */
if (!defined('SITE_NAME') || !function_exists('estaAutenticado') || !estaAutenticado()) {
    return;
}

$apb = isset($admin_panel_header_base) ? rtrim((string) $admin_panel_header_base, '/') : '';
$apb = ($apb !== '') ? $apb . '/' : '';

$es_delegado = function_exists('esDelegado') && esDelegado();
$es_arbitro = function_exists('esArbitro') && esArbitro();

$admin_panel_root = dirname(__DIR__);
$logo_admin_relpath = $apb . 'assets/images/logo-fadi.png';
foreach (['logo_bcof.png', 'logo_bcof.jpg', 'logo_bcof.jpeg', 'logo_bcof.webp'] as $logo_bco_file) {
    if (is_file($admin_panel_root . '/assets/images/' . $logo_bco_file)) {
        $logo_admin_relpath = $apb . 'assets/images/' . $logo_bco_file;
        break;
    }
}

$admin_header_usuario_visible = ($es_delegado || $es_arbitro)
    ? getUsuarioNombre()
    : (getUsuarioLogin() !== '' ? getUsuarioLogin() : getUsuarioNombre());
$admin_header_usuario_mostrar = function_exists('mb_strtoupper')
    ? mb_strtoupper(trim((string) $admin_header_usuario_visible), 'UTF-8')
    : strtoupper(trim((string) $admin_header_usuario_visible));

$admin_header_bg = $es_arbitro ? 'bg-dark' : ($es_delegado ? 'bg-success' : 'bg-primary');
$extra_header_class = isset($admin_panel_header_extra_class) ? ' ' . trim((string) $admin_panel_header_extra_class) : '';

$href_admin = htmlspecialchars($apb . 'admin.php', ENT_QUOTES, 'UTF-8');
$href_index = htmlspecialchars($apb . 'index.php', ENT_QUOTES, 'UTF-8');
$href_mis_datos = htmlspecialchars($apb . 'mis_datos.php', ENT_QUOTES, 'UTF-8');
$club_escudo_header = '';
if ($es_delegado && !$es_arbitro && function_exists('getDelegadoClubId')) {
    $club_id_sesion = (int) (getDelegadoClubId() ?? 0);
    if ($club_id_sesion > 0) {
        $db_hdr = Database::getInstance();
        $r_club_hdr = $db_hdr->query("SELECT escudo FROM clubes WHERE id = $club_id_sesion LIMIT 1");
        if ($r_club_hdr && $r_club_hdr->num_rows > 0) {
            $esc_rel = trim((string) ($r_club_hdr->fetch_assoc()['escudo'] ?? ''));
            if ($esc_rel !== '') {
                if (preg_match('#^(https?:)?//#i', $esc_rel) || strpos($esc_rel, '/') === 0) {
                    $club_escudo_header = $esc_rel;
                } else {
                    $club_escudo_header = $apb . ltrim($esc_rel, '/');
                }
            }
        }
    }
}
?>
    <header class="admin-panel-headerbar navbar navbar-dark py-2 <?php echo $admin_header_bg . $extra_header_class; ?>">
        <div class="container-fluid">
            <div class="admin-header-movil d-md-none">
                <a href="<?php echo $href_admin; ?>" class="admin-header-movil__logo" title="<?php echo htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8'); ?>">
                    <img src="<?php echo htmlspecialchars($logo_admin_relpath, ENT_QUOTES, 'UTF-8'); ?>" alt="FADI" class="admin-header-logo">
                </a>
                <div class="admin-header-movil__fila1">
                    <div class="admin-header-user-stack">
                        <span class="admin-header-user"><?php echo htmlspecialchars($admin_header_usuario_mostrar, ENT_QUOTES, 'UTF-8'); ?></span>
                        <a class="admin-header-mis-datos" href="<?php echo $href_mis_datos; ?>">Mis datos</a>
                        <?php if ($club_escudo_header !== ''): ?>
                            <img src="<?php echo htmlspecialchars($club_escudo_header, ENT_QUOTES, 'UTF-8'); ?>" alt="Escudo del club" class="admin-header-club-escudo" loading="lazy">
                        <?php endif; ?>
                    </div>
                </div>
                <div class="admin-header-movil__btns">
                    <a class="btn btn-sm btn-outline-light" href="<?php echo $href_index; ?>" target="_blank" rel="noopener">Ver sitio</a>
                    <a class="btn btn-sm btn-outline-light" href="<?php echo $href_admin; ?>">Menú admin</a>
                    <?php if ($es_delegado || $es_arbitro): ?>
                    <a class="btn btn-sm btn-light text-dark" href="<?php echo htmlspecialchars($apb . 'login_delegado.php?logout=1', ENT_QUOTES, 'UTF-8'); ?>">Cerrar sesión</a>
                    <?php else: ?>
                    <a class="btn btn-sm btn-light text-dark" href="<?php echo htmlspecialchars($apb . 'logout.php', ENT_QUOTES, 'UTF-8'); ?>">Cerrar sesión</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="admin-header-desktop">
                <a href="<?php echo $href_admin; ?>" class="text-decoration-none d-flex align-items-center flex-shrink-0" title="<?php echo htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8'); ?>">
                    <img src="<?php echo htmlspecialchars($logo_admin_relpath, ENT_QUOTES, 'UTF-8'); ?>" alt="FADI" class="admin-header-logo">
                </a>
                <div class="admin-header-user-stack">
                    <span class="admin-header-user"><?php echo htmlspecialchars($admin_header_usuario_mostrar, ENT_QUOTES, 'UTF-8'); ?></span>
                    <a class="admin-header-mis-datos" href="<?php echo $href_mis_datos; ?>">Mis datos</a>
                    <?php if ($club_escudo_header !== ''): ?>
                        <img src="<?php echo htmlspecialchars($club_escudo_header, ENT_QUOTES, 'UTF-8'); ?>" alt="Escudo del club" class="admin-header-club-escudo" loading="lazy">
                    <?php endif; ?>
                </div>
                <nav class="admin-header-nav">
                    <a class="btn btn-sm btn-outline-light" href="<?php echo $href_index; ?>" target="_blank" rel="noopener">Ver sitio</a>
                    <a class="btn btn-sm btn-outline-light" href="<?php echo $href_admin; ?>">Menú admin</a>
                    <?php if ($es_delegado || $es_arbitro): ?>
                    <a class="btn btn-sm btn-light text-dark" href="<?php echo htmlspecialchars($apb . 'login_delegado.php?logout=1', ENT_QUOTES, 'UTF-8'); ?>">Cerrar sesión</a>
                    <?php else: ?>
                    <a class="btn btn-sm btn-light text-dark" href="<?php echo htmlspecialchars($apb . 'logout.php', ENT_QUOTES, 'UTF-8'); ?>">Cerrar sesión</a>
                    <?php endif; ?>
                </nav>
            </div>
        </div>
    </header>
