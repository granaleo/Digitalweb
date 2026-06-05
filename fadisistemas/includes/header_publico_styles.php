<style>
    .site-header { background: linear-gradient(135deg, #1e3a5f 0%, #2d5a87 100%); color: #fff; padding: 1.5rem 0; }
    .header-logo { height: 70px; width: auto; object-fit: contain; }
    .nav-header-wrapper { position: relative; }
    .nav-public { display: flex; gap: 0.5rem; transition: all 0.3s ease; }
    .nav-public .nav-link { color: #fff; padding: 0.55rem 1rem; border-radius: 10px; font-size: 0.9rem; font-weight: 500; border: 1px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.08); backdrop-filter: blur(4px); transition: all 0.25s ease; white-space: nowrap; }
    .nav-public .nav-link:hover, .nav-public .nav-link:focus { color: #fff; background: rgba(255,255,255,0.2); border-color: rgba(255,255,255,0.5); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.15); }
    .nav-public .nav-link.active { background: rgba(255,255,255,0.25); border-color: rgba(255,255,255,0.6); }
    .nav-public .nav-link.nav-link-destacado { background: linear-gradient(135deg, #ff6b35 0%, #f7931e 100%); border-color: #ff6b35; color: #fff; position: relative; animation: pulso-suave 2s ease-in-out infinite; box-shadow: 0 2px 8px rgba(255,107,53,0.4); }
    .nav-public .nav-link.nav-link-destacado:hover { background: linear-gradient(135deg, #ff8555 0%, #ffaa3e 100%); transform: translateY(-2px); box-shadow: 0 4px 15px rgba(255,107,53,0.5); }
    .nav-public .nav-link.nav-link-destacado .badge-nuevo { position: absolute; top: -8px; right: -8px; background: #dc3545; color: #fff; font-size: 0.55rem; padding: 2px 5px; border-radius: 8px; font-weight: 700; text-transform: uppercase; box-shadow: 0 2px 4px rgba(0,0,0,0.2); }
    @keyframes pulso-suave { 0%, 100% { box-shadow: 0 2px 8px rgba(255,107,53,0.4); } 50% { box-shadow: 0 2px 15px rgba(255,107,53,0.6); } }
    .menu-buttons-mobile { display: none; gap: 0.5rem; }
    .menu-toggle { background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); border-radius: 10px; padding: 0.5rem 0.75rem; cursor: pointer; transition: all 0.2s ease; color: #fff; font-size: 0.9rem; font-weight: 500; text-decoration: none; display: flex; align-items: center; gap: 0.5rem; }
    .menu-toggle:hover { background: rgba(255,255,255,0.25); color: #fff; }
    .menu-toggle .hamburger { width: 22px; height: 18px; position: relative; display: flex; flex-direction: column; justify-content: space-between; }
    .menu-toggle .hamburger span { display: block; height: 2px; width: 100%; background: #fff; border-radius: 2px; transition: all 0.3s ease; }
    .menu-toggle.active .hamburger span:nth-child(1) { transform: rotate(45deg) translate(5px, 5px); }
    .menu-toggle.active .hamburger span:nth-child(2) { opacity: 0; }
    .menu-toggle.active .hamburger span:nth-child(3) { transform: rotate(-45deg) translate(6px, -6px); }
    @media (max-width: 991.98px) {
        .menu-buttons-mobile { display: flex; }
        .nav-public { display: none; width: 100%; flex-direction: row; flex-wrap: wrap; gap: 0.4rem; padding: 0.75rem 0 0.5rem 0; margin-top: 0.75rem; border-top: 1px solid rgba(255,255,255,0.2); }
        .nav-public.show { display: flex; }
        .nav-public .nav-link { width: calc(50% - 0.2rem); text-align: center; padding: 0.65rem 0.5rem; font-size: 0.9rem; display: flex; justify-content: center; align-items: center; }
    }
    @media (min-width: 992px) { .nav-public { display: flex !important; } }
    /* Destaque "Nuevo" al costado de Partidazos */
    .nav-public .nav-link.nav-link-partidazos-nuevo {
        position: relative;
        overflow: visible;
        padding-right: 0.85rem;
    }
    .nav-public .nav-link.nav-link-partidazos-nuevo .partidazos-menu-nuevo {
        position: absolute;
        right: -6px;
        top: -7px;
        display: inline-block;
        font-size: 0.58rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        line-height: 1;
        background: linear-gradient(135deg, #e53935 0%, #ff6b35 100%);
        color: #fff;
        padding: 0.2rem 0.4rem 0.18rem;
        border-radius: 5px;
        border: 1px solid rgba(255,255,255,0.65);
        box-shadow: 0 2px 10px rgba(229,57,53,0.55);
        pointer-events: none;
        animation: partidazos-menu-nuevo-pulso 2.2s ease-in-out infinite;
        z-index: 2;
        white-space: nowrap;
    }
    @keyframes partidazos-menu-nuevo-pulso {
        0%, 100% { transform: scale(1) rotate(-2deg); box-shadow: 0 2px 10px rgba(229,57,53,0.5); }
        50% { transform: scale(1.08) rotate(2deg); box-shadow: 0 4px 14px rgba(255,107,53,0.65); }
    }
    @media (max-width: 991.98px) {
        .nav-public .nav-link.nav-link-partidazos-nuevo .partidazos-menu-nuevo {
            right: 4px;
            top: 4px;
            transform-origin: center;
        }
    }
    /* Destaque "Nuevo" al costado de Jornadas parejas (cian; distinto del rojo de Partidazos) */
    .nav-public .nav-link.nav-link-jornadas-parejas-nuevo {
        position: relative;
        overflow: visible;
        padding-right: 0.85rem;
    }
    .nav-public .nav-link.nav-link-jornadas-parejas-nuevo .jornadas-parejas-menu-nuevo {
        position: absolute;
        right: -6px;
        top: -7px;
        display: inline-block;
        font-size: 0.58rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        line-height: 1;
        background: linear-gradient(135deg, #00838f 0%, #00acc1 100%);
        color: #fff;
        padding: 0.2rem 0.4rem 0.18rem;
        border-radius: 5px;
        border: 1px solid rgba(255, 255, 255, 0.75);
        box-shadow: 0 2px 10px rgba(0, 131, 143, 0.55);
        pointer-events: none;
        animation: jornadas-parejas-menu-nuevo-pulso 2.2s ease-in-out infinite;
        z-index: 2;
        white-space: nowrap;
    }
    @keyframes jornadas-parejas-menu-nuevo-pulso {
        0%, 100% { transform: scale(1) rotate(-2deg); box-shadow: 0 2px 10px rgba(0, 131, 143, 0.5); }
        50% { transform: scale(1.08) rotate(2deg); box-shadow: 0 4px 14px rgba(0, 172, 193, 0.65); }
    }
    @media (max-width: 991.98px) {
        .nav-public .nav-link.nav-link-jornadas-parejas-nuevo .jornadas-parejas-menu-nuevo {
            right: 4px;
            top: 4px;
            transform-origin: center;
        }
    }
    /* Menús desplegables más compactos (altura y ancho; lista nativa = navegador). w-100 = ancho completo a propósito. */
    select.form-select:not(.form-select-lg):not(.w-100) {
        padding-top: 0.25rem;
        padding-bottom: 0.25rem;
        padding-left: 0.5rem;
        font-size: 0.8125rem;
        line-height: 1.25;
        min-height: calc(1.25em + 0.5rem + 2px);
        width: auto;
        max-width: min(100%, 19rem);
        display: inline-block;
        vertical-align: middle;
    }
    select.form-select-sm:not(.form-select-lg):not(.w-100) {
        padding-top: 0.18rem;
        padding-bottom: 0.18rem;
        padding-left: 0.42rem;
        font-size: 0.75rem;
        line-height: 1.2;
        min-height: calc(1.2em + 0.38rem + 2px);
        width: auto;
        max-width: min(100%, 17rem);
        display: inline-block;
        vertical-align: middle;
    }
    .dropdown-menu {
        --bs-dropdown-padding-y: 0.2rem;
        --bs-dropdown-font-size: 0.8125rem;
    }
    .dropdown-menu .dropdown-item,
    .dropdown-menu .dropdown-item-text {
        padding-top: 0.28rem;
        padding-bottom: 0.28rem;
    }
</style>
