<?php
/** Estilos de la barra superior del panel (admin y fichas). Incluir dentro de <head>. */
if (!defined('SITE_NAME')) {
    return;
}
?>
    <style>
        .admin-panel-headerbar {
            border-bottom: 1px solid rgba(255,255,255,0.12);
            overflow: visible;
        }
        .admin-panel-headerbar .container-fluid {
            overflow: visible;
        }
        /* Móvil: el header usa todo el ancho útil del contenedor (tres tercios reales) */
        @media (max-width: 767.98px) {
            .admin-panel-headerbar > .container-fluid {
                max-width: 100%;
            }
        }
        .admin-panel-headerbar .admin-header-logo {
            display: block;
            height: 48px;
            width: auto;
            max-width: 160px;
            object-fit: contain;
            object-position: center center;
        }
        .admin-panel-headerbar .admin-header-user {
            color: rgba(255,255,255,0.95);
            font-weight: 600;
            line-height: 1.2;
        }
        /* Móvil: 3 columnas = tercio | tercio | tercio del ancho total; botones al borde derecho del 3er tercio */
        .admin-header-movil {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr);
            grid-template-rows: auto;
            width: 100%;
            column-gap: 0.35rem;
            align-items: center;
        }
        .admin-header-movil__logo {
            grid-column: 1;
            grid-row: 1;
            justify-self: start;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            min-width: 0;
            min-height: 0;
            text-decoration: none;
        }
        .admin-header-movil__logo .admin-header-logo {
            height: auto;
            max-height: 118px;
            width: auto;
            max-width: 100%;
            object-fit: contain;
            object-position: left center;
        }
        .admin-header-movil__fila1 {
            grid-column: 2;
            grid-row: 1;
            justify-self: center;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 0;
            align-self: center;
        }
        .admin-header-user-stack {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.06rem;
            width: 100%;
            min-width: 0;
        }
        .admin-header-mis-datos {
            font-size: 0.62rem;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.9);
            text-decoration: underline;
            text-underline-offset: 2px;
            white-space: nowrap;
        }
        .admin-header-mis-datos:hover {
            color: #fff;
        }
        .admin-header-club-escudo {
            display: block;
            width: 48px;
            height: 48px;
            object-fit: contain;
            margin: 0.12rem auto 0;
            border-radius: 4px;
        }
        .admin-header-movil__fila1 .admin-header-user {
            text-align: center;
            font-size: 0.72rem;
            letter-spacing: 0.02em;
            white-space: normal;
            word-break: break-word;
            hyphens: auto;
        }
        .admin-header-movil__btns {
            grid-column: 3;
            grid-row: 1;
            justify-self: end;
            display: grid;
            grid-template-columns: minmax(0, max-content);
            justify-items: stretch;
            gap: 0.35rem;
            width: max-content;
            max-width: 100%;
        }
        .admin-header-movil__btns .btn {
            width: 100%;
            min-width: 0;
            padding-left: 0.45rem;
            padding-right: 0.45rem;
            white-space: nowrap;
        }
        .admin-header-desktop {
            display: none;
        }
        @media (min-width: 768px) {
            .admin-header-movil {
                display: none !important;
            }
            .admin-header-desktop {
                display: grid;
                grid-template-columns: auto minmax(0, 1fr) auto;
                align-items: center;
                gap: 0.75rem 1rem;
                width: 100%;
                overflow: visible;
            }
            .admin-panel-headerbar .admin-header-logo {
                height: 52px;
                max-height: 52px;
                max-width: 200px;
            }
            .admin-header-desktop .admin-header-user-stack {
                justify-self: start;
                align-items: flex-start;
                min-width: 0;
            }
            .admin-header-desktop .admin-header-user {
                letter-spacing: 0.04em;
                font-size: 0.9rem;
                white-space: normal;
                word-break: break-word;
                overflow: visible;
                text-overflow: clip;
            }
            .admin-header-desktop .admin-header-mis-datos {
                font-size: 0.72rem;
            }
            .admin-header-desktop .admin-header-club-escudo {
                width: 52px;
                height: 52px;
                margin-left: 0;
                margin-right: 0;
            }
            .admin-header-desktop .admin-header-nav {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 0.35rem;
                justify-self: end;
                flex-shrink: 0;
            }
        }
        /* Selects y dropdowns Bootstrap más compactos en el panel (ancho acotado salvo .w-100). */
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
