<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script>(function(){var KEY='vetessence:k3d',m='on';try{localStorage.removeItem(KEY);if(sessionStorage.getItem(KEY)==='off')m='off';}catch(e){}document.documentElement.dataset.k3d=m;document.documentElement.classList.toggle('tema-relevo',m==='on');})();</script>
    @include('partials.session-tab-guard')
    <title>{{ $title ?? branding('clinic_name', 'Amigo Bicho') }} - {{ branding('clinic_name', 'Amigo Bicho') }}</title>
    <link rel="icon" type="image/x-icon" href="{{ branding_favicon_url() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="preconnect" href="https://cdn.jsdelivr.net">
    <link rel="preconnect" href="https://cdn.datatables.net">
    <link rel="preconnect" href="https://code.jquery.com">
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://fonts.gstatic.com">
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
    <link rel="dns-prefetch" href="https://cdn.jsdelivr.net">
    <link rel="dns-prefetch" href="https://cdn.datatables.net">
    <link rel="dns-prefetch" href="https://code.jquery.com">
    <style>{!! branding_css_vars() !!}</style>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:wght@300;400;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap4.min.css">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <style>
        .btn-action { padding: 0.25rem 0.5rem; }
        .btn-action i { margin: 0; }
        .ts-wrapper .ts-control { min-height: 38px; cursor: pointer; }
        .ts-dropdown { background: #fff !important; z-index: 1060 !important; }
        .ts-dropdown .ts-dropdown-content { max-height: 280px; overflow-y: auto; }
        .ts-dropdown .option { background: #fff !important; }
        .ts-dropdown .option.active { background: #e9ecef !important; }
        .ts-dropdown .option:hover { background: #dee2e6 !important; }
        .main-sidebar {
            display: flex !important;
            flex-direction: column !important;
        }
        .main-sidebar .sidebar {
            flex: 1 1 auto !important;
            height: auto !important;
            min-height: 0 !important;
        }
        .main-sidebar .brand-link {
            white-space: normal !important;
            line-height: 1.25 !important;
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            text-align: center !important;
            border-bottom: 1px solid rgba(255,255,255,0.12) !important;
            padding: 0.75rem 16px 0.7rem 16px !important;
            background: transparent !important;
            flex-shrink: 0;
            overflow: hidden;
            max-height: 220px;
            opacity: 1;
            cursor: default !important;
            pointer-events: none !important;
            user-select: none !important;
            transition: max-height 0.25s ease, padding 0.25s ease, opacity 0.22s ease, border-color 0.25s ease;
        }
        .main-sidebar .brand-link .ab-sidebar-pets-frame {
            width: 100%;
            aspect-ratio: 16 / 10;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.42), 0 0 0 1px rgba(255, 255, 255, 0.14);
            background: #17342b;
            pointer-events: none;
            user-select: none;
        }
        .main-sidebar .brand-link .ab-sidebar-pets-img {
            width: 100%;
            height: 100%;
            aspect-ratio: 16 / 10;
            object-fit: cover;
            object-position: center;
            display: block;
            pointer-events: none;
            user-select: none;
            -webkit-user-drag: none;
        }
        @media (min-width: 992px) {
            body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .brand-link {
                max-height: 0 !important;
                padding-top: 0 !important;
                padding-bottom: 0 !important;
                border-bottom-width: 0 !important;
                opacity: 0 !important;
                pointer-events: none !important;
            }
            body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .sidebar {
                padding-top: 10px;
            }
        }
        /* ===== LOGO 3D CENTRALIZADA NA BARRA SUPERIOR (DECORATIVA ESTÁTICA) ===== */
        .main-header.navbar {
            display: flex;
            align-items: center;
        }
        .main-header.navbar > .navbar-nav {
            flex-shrink: 0;
        }
        .ab-navbar-brand-center {
            flex: 1 1 auto;
            min-width: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 14px;
            height: 100%;
            overflow: hidden;
            cursor: default;
            pointer-events: none;
            user-select: none;
        }
        .ab-navbar-brand-static {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            max-width: 100%;
            height: 100%;
            line-height: 0;
            pointer-events: none;
            user-select: none;
        }
        .ab-navbar-brand-logo {
            max-height: 44px;
            width: auto;
            max-width: 100%;
            object-fit: contain;
            display: block;
            background: transparent;
            pointer-events: none;
            user-select: none;
            -webkit-user-drag: none;
            transition: max-height 0.2s ease;
        }
        body.is-dashboard-modernizado:not(.tema-relevo) .ab-navbar-brand-logo {
            max-height: 40px;
        }
        html.tema-relevo body.is-dashboard-modernizado .ab-navbar-brand-logo {
            max-height: 44px;
        }
        @media (max-width: 1279.98px) {
            .ab-navbar-brand-logo,
            html.tema-relevo body.is-dashboard-modernizado .ab-navbar-brand-logo {
                max-height: 36px;
            }
            .ab-navbar-brand-center {
                padding: 0 10px;
            }
        }
        @media (max-width: 1179.98px) {
            body.is-dashboard-modernizado .main-header .dm-breadcrumb {
                display: none !important;
            }
            html.tema-relevo body.is-dashboard-modernizado .main-header {
                padding: 0 14px !important;
            }
            html.tema-relevo body.is-dashboard-modernizado .main-header .navbar-nav {
                gap: 10px !important;
            }
            html.tema-relevo body.is-dashboard-modernizado .main-header .k3d-toggle,
            html.tema-relevo body.is-dashboard-modernizado .main-header .dm-nav-btn {
                padding: 0 12px !important;
            }
            .ab-navbar-brand-logo,
            html.tema-relevo body.is-dashboard-modernizado .ab-navbar-brand-logo {
                max-height: 34px;
            }
            .ab-navbar-brand-center {
                padding: 0 8px;
            }
        }
        @media (max-width: 767.98px) {
            .ab-navbar-brand-logo,
            html.tema-relevo body.is-dashboard-modernizado .ab-navbar-brand-logo {
                max-height: 28px;
            }
        }
        @media (max-width: 575.98px) {
            .ab-navbar-brand-center {
                display: none !important;
            }
            .main-header.navbar > .navbar-nav.ab-navbar-right {
                margin-left: auto !important;
            }
        }
        .main-sidebar .brand-link .brand-text {
            white-space: normal !important;
        }
        .main-sidebar.sidebar-dark-primary {
            background: var(--sidebar-bg, #051c12) !important;
        }
        .main-header.navbar-light .navbar-nav .nav-link {
            color: #374151 !important;
        }
        .main-header.navbar-light .navbar-nav .nav-link:hover,
        .main-header.navbar-light .navbar-nav .nav-link:focus {
            color: #111827 !important;
        }
        .main-sidebar.sidebar-dark-primary .nav-sidebar > .nav-item > .nav-link,
        .main-sidebar.sidebar-dark-primary .nav-sidebar > .nav-item.has-treeview > .nav-treeview > .nav-item > .nav-link {
            color: rgba(255, 255, 255, 0.92);
        }
        /* ===== MELHORIA VISUAL DO MENU LATERAL (5 CAMADAS + CORES SUTIS POR GRUPO) ===== */
        .main-sidebar .nav-sidebar {
            padding-bottom: 1.5rem;
        }
        .main-sidebar .nav-sidebar > .nav-item.has-treeview {
            --group-accent: var(--brand-accent, #d6c38d);
            --group-header-bg: rgba(214, 195, 141, 0.16);
            --group-tint: rgba(255, 255, 255, 0.06);
            --group-border: rgba(214, 195, 141, 0.35);
            margin-bottom: 3px;
            border-radius: 8px;
            transition: background-color 0.2s ease, box-shadow 0.2s ease;
        }
        /* Paleta sutil individual por grupo */
        .main-sidebar .nav-sidebar > .nav-item.nav-group-cadastros {
            --group-accent: #6ec1e4;
            --group-header-bg: rgba(110, 193, 228, 0.20);
            --group-tint: rgba(110, 193, 228, 0.09);
            --group-border: rgba(110, 193, 228, 0.45);
        }
        .main-sidebar .nav-sidebar > .nav-item.nav-group-atendimento {
            --group-accent: #52d1a0;
            --group-header-bg: rgba(82, 209, 160, 0.20);
            --group-tint: rgba(82, 209, 160, 0.09);
            --group-border: rgba(82, 209, 160, 0.45);
        }
        .main-sidebar .nav-sidebar > .nav-item.nav-group-agenda {
            --group-accent: #66d9e8;
            --group-header-bg: rgba(102, 217, 232, 0.20);
            --group-tint: rgba(102, 217, 232, 0.09);
            --group-border: rgba(102, 217, 232, 0.45);
        }
        .main-sidebar .nav-sidebar > .nav-item.nav-group-financeiro {
            --group-accent: #e5c678;
            --group-header-bg: rgba(229, 198, 120, 0.20);
            --group-tint: rgba(229, 198, 120, 0.09);
            --group-border: rgba(229, 198, 120, 0.45);
        }
        .main-sidebar .nav-sidebar > .nav-item.nav-group-estoque {
            --group-accent: #f0b27a;
            --group-header-bg: rgba(240, 178, 122, 0.20);
            --group-tint: rgba(240, 178, 122, 0.09);
            --group-border: rgba(240, 178, 122, 0.45);
        }
        .main-sidebar .nav-sidebar > .nav-item.nav-group-config {
            --group-accent: #b8c6db;
            --group-header-bg: rgba(184, 198, 219, 0.20);
            --group-tint: rgba(184, 198, 219, 0.09);
            --group-border: rgba(184, 198, 219, 0.45);
        }

        /* Ícone do grupo pai com toque sutil da cor do grupo mesmo fechado */
        .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-link > .nav-icon {
            color: var(--group-accent);
            opacity: 0.85;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }
        .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-link:hover > .nav-icon,
        .main-sidebar .nav-sidebar > .nav-item.has-treeview.menu-open > .nav-link > .nav-icon {
            opacity: 1;
        }

        /* Camada 1: Card/bloco destacado quando o grupo está aberto */
        .main-sidebar .nav-sidebar > .nav-item.has-treeview.menu-open {
            background: var(--group-tint);
            border: 1px solid var(--group-border);
            border-radius: 8px;
            margin: 5px 0 8px 0;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.22);
            overflow: hidden;
        }

        /* Camada 2: Cabeçalho do grupo expandido em destaque */
        .main-sidebar .nav-sidebar > .nav-item.has-treeview.menu-open > .nav-link {
            background: var(--group-header-bg) !important;
            color: #ffffff !important;
            font-weight: 600;
            border-radius: 7px 7px 0 0 !important;
            border-bottom: 1px solid var(--group-border);
            margin-bottom: 0 !important;
        }

        /* Camada 3: Bloco de subitens com linha-guia vertical e recuo */
        .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-treeview {
            background: rgba(0, 0, 0, 0.14);
            padding: 5px 6px 6px 10px;
            margin: 0;
        }
        .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-treeview > .nav-item {
            position: relative;
            border-left: 2px solid var(--group-border);
            padding-left: 6px;
            margin-left: 6px;
        }
        .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-treeview > .nav-item > .nav-link {
            font-size: 0.89rem;
            padding: 0.42rem 0.65rem;
            margin-bottom: 2px;
            border-radius: 6px;
            color: rgba(255, 255, 255, 0.88);
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-treeview > .nav-item > .nav-link > .nav-icon {
            font-size: 0.82rem;
            opacity: 0.85;
            margin-right: 0.45rem;
        }
        .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-treeview > .nav-item > .nav-link:hover {
            background: rgba(255, 255, 255, 0.10) !important;
            color: #ffffff !important;
        }

        /* Item ativo continua com destaque máximo dourado */
        .main-sidebar .nav-sidebar .nav-item .nav-link.active {
            background: var(--brand-accent, #d6c38d) !important;
            font-weight: 600;
            box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
        }
        .main-sidebar .nav-sidebar .nav-item .nav-link.active,
        .main-sidebar .nav-sidebar .nav-item .nav-link.active i {
            color: #1a1a1a !important;
            opacity: 1 !important;
        }

        /* Ajustes limpos para sidebar recolhida (mini) */
        body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .nav-sidebar > .nav-item.has-treeview.menu-open {
            border-color: transparent;
            background: transparent;
            box-shadow: none;
            margin: 0;
        }
        body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-treeview {
            padding: 0;
        }
        body.sidebar-collapse:not(.sidebar-is-opening) .main-sidebar .nav-sidebar > .nav-item.has-treeview > .nav-treeview > .nav-item {
            border-left: none;
            padding-left: 0;
            margin-left: 0;
        }

        /* ===== PESQUISA RÁPIDA NO MENU LATERAL ===== */
        .sidebar-quick-search {
            position: relative;
            padding: 0.65rem 0.5rem 0.35rem 0.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            margin-bottom: 0.25rem;
        }
        .sidebar-quick-search-box {
            position: relative;
            display: flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.16);
            border-radius: 8px;
            transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
        }
        .sidebar-quick-search-box:focus-within {
            background: rgba(255, 255, 255, 0.13);
            border-color: var(--brand-accent, #d6c38d);
            box-shadow: 0 0 0 2px rgba(214, 195, 141, 0.22);
        }
        .sidebar-quick-search-icon {
            position: absolute;
            left: 10px;
            color: var(--brand-accent, #d6c38d);
            font-size: 0.82rem;
            pointer-events: none;
            opacity: 0.9;
        }
        .sidebar-quick-search-input {
            width: 100%;
            background: transparent;
            border: 0;
            outline: none;
            color: #ffffff;
            font-size: 0.86rem;
            padding: 0.48rem 2.2rem 0.48rem 1.95rem;
            line-height: 1.3;
        }
        .sidebar-quick-search-input::placeholder {
            color: rgba(255, 255, 255, 0.55);
        }
        .sidebar-quick-search-clear {
            position: absolute;
            right: 6px;
            background: transparent;
            border: 0;
            color: rgba(255, 255, 255, 0.65);
            font-size: 0.85rem;
            padding: 2px 6px;
            cursor: pointer;
            display: none;
            line-height: 1;
        }
        .sidebar-quick-search-clear:hover {
            color: #ffffff;
        }
        .sidebar-quick-search-kbd {
            position: absolute;
            right: 8px;
            font-size: 0.65rem;
            color: rgba(255, 255, 255, 0.85);
            background: rgba(255, 255, 255, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.25);
            border-radius: 4px;
            padding: 1px 5px;
            pointer-events: none;
            letter-spacing: 0.3px;
        }
        .sidebar-quick-search-results {
            position: absolute;
            left: 0.5rem;
            right: 0.5rem;
            top: calc(100% - 2px);
            background: #0d2b1e;
            border: 1px solid rgba(214, 195, 141, 0.45);
            border-radius: 8px;
            box-shadow: 0 10px 26px rgba(0, 0, 0, 0.55);
            max-height: 320px;
            overflow-y: auto;
            z-index: 1080;
            display: none;
            padding: 4px;
        }
        .sidebar-quick-search-results.open {
            display: block;
        }
        .sidebar-quick-search-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 0.48rem 0.6rem;
            border-radius: 6px;
            color: rgba(255, 255, 255, 0.92) !important;
            text-decoration: none !important;
            font-size: 0.85rem;
            transition: background-color 0.12s ease;
        }
        .sidebar-quick-search-item:hover,
        .sidebar-quick-search-item.is-selected {
            background: rgba(214, 195, 141, 0.22);
            color: #ffffff !important;
        }
        .sidebar-quick-search-item-main {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }
        .sidebar-quick-search-item-main i {
            width: 16px;
            text-align: center;
            color: var(--brand-accent, #d6c38d);
            font-size: 0.8rem;
            flex-shrink: 0;
        }
        .sidebar-quick-search-item-label {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-quick-search-item-label mark {
            background: rgba(214, 195, 141, 0.35);
            color: #ffffff;
            padding: 0 2px;
            border-radius: 2px;
        }
        .sidebar-quick-search-item-group {
            font-size: 0.68rem;
            color: rgba(255, 255, 255, 0.62);
            background: rgba(255, 255, 255, 0.08);
            padding: 1px 6px;
            border-radius: 10px;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .sidebar-quick-search-empty {
            padding: 0.65rem 0.75rem;
            text-align: center;
            font-size: 0.82rem;
            color: rgba(255, 255, 255, 0.58);
        }
        body.sidebar-collapse:not(.sidebar-is-opening) .sidebar-quick-search {
            display: none !important;
        }
        .btn-secondary-custom { background: var(--brand-secondary, #9aaa7e); border-color: var(--brand-secondary, #9aaa7e); color: #fff; }
        .btn-secondary-custom:hover { filter: brightness(0.9); color: #fff; }
        .text-accent { color: var(--brand-accent, #d6c38d); }
        .badge-accent { background: var(--brand-accent, #d6c38d); color: #1a1a1a; }

        .btn-secondary, .btn-secondary:hover, .btn-secondary:active, .btn-secondary:focus,
        .btn-secondary.disabled, .btn-secondary:disabled,
        .bg-secondary, .badge-secondary, .alert-secondary {
            background-color: #495057 !important;
            border-color: #495057 !important;
            color: #ffffff !important;
        }
        .btn-outline-secondary {
            background-color: transparent !important;
            border-color: #495057 !important;
            color: #374151 !important;
        }
        .btn-outline-secondary:hover,
        .btn-outline-secondary:focus,
        .btn-outline-secondary:active {
            background-color: #495057 !important;
            border-color: #495057 !important;
            color: #ffffff !important;
        }
        .bg-teal, .btn-teal {
            background-color: #0d6e52 !important;
            border-color: #0b5d45 !important;
            color: #ffffff !important;
        }
        .page-link {
            color: #1b4332 !important;
        }
        .page-item.disabled .page-link {
            color: #4b5563 !important;
        }
        code {
            color: #9f1251 !important;
        }

        .btn-primary, .btn-primary:hover, .btn-primary:active, .btn-primary:focus,
        .btn-primary.disabled, .btn-primary:disabled,
        .bg-primary, .badge-primary, .alert-primary,
        .nav-pills .nav-link.active, .nav-pills .show > .nav-link,
        .page-item.active .page-link,
        .custom-control-input:checked ~ .custom-control-label::before,
        .nav-tabs .nav-link.active,
        .nav-tabs .nav-link.active i {
            background-color: var(--brand-primary, #455e36) !important;
            border-color: var(--brand-primary, #455e36) !important;
            color: #fff !important;
        }
        .btn-outline-primary {
            color: var(--brand-primary, #455e36) !important;
            border-color: var(--brand-primary, #455e36) !important;
        }
        .btn-outline-primary:hover {
            background-color: var(--brand-primary, #455e36) !important;
            border-color: var(--brand-primary, #455e36) !important;
            color: #fff !important;
        }
        .text-primary, a.text-primary:hover, a.text-primary:focus {
            color: var(--brand-primary, #455e36) !important;
        }
        .bg-info, .badge-info, .btn-info {
            background-color: #0c6b7a !important;
            border-color: #0c6b7a !important;
            color: #ffffff !important;
        }
        .btn-success, .badge-success, .bg-success {
            background-color: #1e6b34 !important;
            border-color: #1e6b34 !important;
            color: #ffffff !important;
        }
        .btn-danger, .badge-danger, .bg-danger {
            background-color: #b91c1c !important;
            border-color: #b91c1c !important;
            color: #ffffff !important;
        }
        .text-muted, .main-footer, .main-footer strong {
            color: #495057 !important;
        }
        a {
            color: var(--brand-primary, #455e36);
        }

        /* Proteção global de tamanho para SVGs em paginação e chevrons */
        nav[role="navigation"] svg,
        .pagination svg,
        .page-link svg,
        svg.w-5,
        svg.h-5 {
            width: 1.15rem !important;
            height: 1.15rem !important;
            max-width: 1.15rem !important;
            max-height: 1.15rem !important;
            display: inline-block !important;
            vertical-align: -0.15em !important;
        }

        /* Paginação Global - Layout e Espaçamento */
        .card-footer nav[role="navigation"],
        nav[role="navigation"] {
            margin-top: 0.25rem;
            margin-bottom: 0.25rem;
            width: 100%;
        }
        .pagination-info {
            font-size: 0.875rem;
            color: #6c757d;
        }
        .pagination {
            margin-bottom: 0;
            flex-wrap: wrap;
        }
        .pagination .page-item .page-link {
            padding: 0.35rem 0.65rem;
            font-size: 0.875rem;
            line-height: 1.35;
        }
        /* DataTables info and pagination spacing */
        .dataTables_wrapper .dataTables_info {
            padding-top: 0.75rem !important;
            color: #6c757d;
            font-size: 0.875rem;
        }
        .dataTables_wrapper .dataTables_paginate {
            padding-top: 0.5rem !important;
        }
        .dataTables_wrapper .dataTables_paginate ul.pagination {
            justify-content: flex-end;
            margin: 0;
        }
        /* Isolamento visual do TinyMCE contra herança de font-weight:700 do AdminLTE */
        .tox.tox-tinymce,
        .tox.tox-tinymce label,
        .tox.tox-tinymce .tox-label,
        .tox.tox-tinymce .tox-tbtn,
        .tox.tox-tinymce .tox-tbtn__select-label,
        .tox.tox-tinymce .tox-collection__item-label,
        .tox.tox-tinymce .tox-statusbar,
        .tox-tinymce-aux,
        .tox-tinymce-aux label {
            font-weight: 400 !important;
        }
        .tox.tox-tinymce .tox-tbtn svg {
            width: 24px !important;
            height: 24px !important;
            max-width: none !important;
            max-height: none !important;
            font-weight: normal !important;
        }
        .tox.tox-tinymce {
            border-radius: 0.25rem;
            border-color: #ced4da;
        }
        .ab-nav-back-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 32px;
            padding: 0 12px;
            margin-left: 6px;
            border-radius: 8px;
            background: #EEF3F0;
            border: 1px solid #C9D8D0;
            color: #1F3029 !important;
            font-size: 13px;
            font-weight: 600;
            line-height: 1;
            text-decoration: none !important;
            transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.12s ease;
        }
        .ab-nav-back-btn:hover {
            background: #DCF0E3;
            border-color: #9FCBAE;
            color: #173E35 !important;
            text-decoration: none !important;
        }
        .ab-nav-back-btn:active {
            transform: translateY(1px);
        }
        .ab-nav-back-btn:focus-visible {
            outline: 3px solid #173E35;
            outline-offset: 2px;
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/sidebar-3d.css') }}?v={{ filemtime(public_path('css/sidebar-3d.css')) }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/relevo.css') }}?v={{ filemtime(public_path('css/relevo.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/interactive-3d.css') }}?v={{ filemtime(public_path('css/interactive-3d.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/notificacao-banho-tosa.css') }}?v={{ filemtime(public_path('css/notificacao-banho-tosa.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/whatsapp-status-button.css') }}?v={{ filemtime(public_path('css/whatsapp-status-button.css')) }}">
</head>
@php
    $isModernDashboard = request()->routeIs('dashboard');
    $clinicName = branding('clinic_name', 'Amigo Bicho - Clínica Veterinária');
    $topLogoFile = public_path('img/logo-amigo-bicho-3d.png');
    $topLogoUrl = asset('img/logo-amigo-bicho-3d.png') . (file_exists($topLogoFile) ? '?v=' . filemtime($topLogoFile) : '');
    $sidebarBannerFile = public_path('img/banner-pets-sidebar.jpg');
    $sidebarBannerUrl = file_exists($sidebarBannerFile)
        ? asset('img/banner-pets-sidebar.jpg') . '?v=' . filemtime($sidebarBannerFile)
        : asset(file_exists(public_path('img/logo-sidebar.png')) ? 'img/logo-sidebar.png' : 'img/logo-amigobicho.png');
@endphp
<body class="hold-transition sidebar-mini layout-fixed{{ $isModernDashboard ? ' is-dashboard-modernizado' : '' }}">
    <div class="wrapper">
        <!-- Navbar -->
        <nav class="main-header navbar navbar-expand navbar-white navbar-light">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link{{ $isModernDashboard ? ' dm-pushmenu-link' : '' }}" data-widget="pushmenu" href="#" role="button" aria-label="Alternar menu lateral" title="Alternar menu lateral"><i class="fas fa-bars" aria-hidden="true"></i></a>
                </li>
                @if($isModernDashboard)
                <li class="nav-item d-flex align-items-center">
                    <span class="dm-breadcrumb" aria-label="Localização atual: Visão geral, Dashboard">Visão geral › <b>Dashboard</b></span>
                </li>
                <li class="nav-item d-flex align-items-center">
                    <button type="button" class="k3d-toggle" id="k3dToggleBtn" aria-pressed="true" title="Ligar ou desligar o efeito 3D">
                        <svg viewBox="0 0 24 24" aria-hidden="true" width="22" height="22">
                            <path class="k3d-top" d="M12 3l8 4.5-8 4.5-8-4.5z"/>
                            <path class="k3d-face" d="M4 7.5V16.5L12 21v-9z"/>
                            <path class="k3d-line" d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/>
                            <path class="k3d-line" d="M4 7.5l8 4.5 8-4.5M12 12v9"/>
                            <path class="k3d-line k3d-slash" d="M4 20L20 4" style="stroke-width:2.2"/>
                        </svg>
                        <span id="k3dToggleText">3D <b>ligado</b></span>
                    </button>
                </li>
                @can('docs.view')
                <li class="nav-item d-flex align-items-center">
                    <a href="{{ route('docs.index') }}"
                       class="dm-nav-btn peach"
                       id="navbar-manual-btn"
                       title="Abrir Manual do Sistema"
                       aria-label="Abrir Manual do Sistema">
                        <i class="fas fa-book" aria-hidden="true"></i>
                        <span>Manual</span>
                    </a>
                </li>
                @endcan
                @else
                @php
                    $adminBackFallback = route('dashboard');
                    $currRouteName = (string) (request()->route()?->getName() ?? '');
                    if ($currRouteName !== '' && str_contains($currRouteName, '.')) {
                        $routeParts = explode('.', $currRouteName);
                        $routeAction = array_pop($routeParts);
                        if ($routeAction !== 'index' && count($routeParts) > 0) {
                            $parentIndexRoute = implode('.', $routeParts) . '.index';
                            if (\Illuminate\Support\Facades\Route::has($parentIndexRoute)) {
                                try {
                                    $adminBackFallback = route($parentIndexRoute);
                                } catch (\Throwable $e) {
                                    $adminBackFallback = route('dashboard');
                                }
                            }
                        }
                    }
                @endphp
                <li class="nav-item d-flex align-items-center">
                    <a href="{{ $adminBackFallback }}"
                       data-fallback-url="{{ $adminBackFallback }}"
                       class="ab-nav-back-btn js-smart-back"
                       id="navbar-back-btn"
                       title="Voltar para a tela anterior"
                       aria-label="Voltar para a tela anterior">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i>
                        <span>Voltar</span>
                    </a>
                </li>
                @endif
            </ul>
            <div class="ab-navbar-brand-center" id="navbar-brand-logo-center" aria-hidden="true">
                <div class="ab-navbar-brand-static">
                    <img src="{{ $topLogoUrl }}"
                         alt=""
                         class="ab-navbar-brand-logo"
                         draggable="false"
                         decoding="async">
                </div>
            </div>
            <ul class="navbar-nav ab-navbar-right">
                @if(Auth::check())
                    <x-whatsapp-status-button />
                @endif
                @if($isModernDashboard && Auth::check() && \Illuminate\Support\Facades\Gate::any(['atendimentos', 'lembrete-vacinas', 'pet-shop-subscriptions.view']))
                    <x-notificacao-banho-tosa />
                @endif
                @if($isModernDashboard)
                @php
                    $navUser = Auth::user();
                    $navUserLogin = $navUser?->email ?: ($navUser?->name ?? 'Usuário');
                    $navCanManageUsers = $navUser && \Illuminate\Support\Facades\Gate::allows('admin') && \Illuminate\Support\Facades\Route::has('users.index');
                    $navUserUrl = $navCanManageUsers
                        ? route('users.index')
                        : (\Illuminate\Support\Facades\Route::has('profile.edit') ? route('profile.edit') : '#');
                    $navUserTitle = $navCanManageUsers ? 'Abrir Configuração de Usuários' : 'Meu Perfil';
                @endphp
                <li class="nav-item dropdown">
                    <a class="nav-link dm-nav-btn green" id="navbar-user-menu-btn" data-toggle="dropdown" href="#" role="button" aria-haspopup="true" aria-expanded="false" title="{{ $navUserLogin }} — Menu do usuário">
                        <span>{{ $navUserLogin }} ▾</span>
                    </a>
                    <div class="dropdown-menu dropdown-menu-right menu-3d" id="navbar-user-menu-dropdown" style="min-width: 240px;">
                        <a class="dropdown-item" href="{{ $navUserUrl }}" title="{{ $navUserTitle }}" id="navbar-user-login-link">
                            <i class="far fa-user mr-2 text-success"></i>
                            <strong>{{ $navUserLogin }}</strong>
                            <div class="small text-muted">{{ $navUserTitle }}</div>
                        </a>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item text-danger" href="{{ route('logout') }}" onclick="event.preventDefault(); try{sessionStorage.removeItem('vetessence:k3d');}catch(e){} document.getElementById('logout-form').submit();">
                            <i class="fas fa-sign-out-alt mr-2"></i> Sair
                        </a>
                    </div>
                    <form id="logout-form" method="POST" action="{{ route('logout') }}" style="display: none;">
                        @csrf
                    </form>
                </li>
                @else
                <li class="nav-item">
                    <a class="nav-link text-danger" id="navbar-logout-btn" href="{{ route('logout') }}" onclick="event.preventDefault(); try{sessionStorage.removeItem('vetessence:k3d');}catch(e){} document.getElementById('logout-form').submit();">
                        <i class="fas fa-sign-out-alt"></i> Sair
                    </a>
                    <form id="logout-form" method="POST" action="{{ route('logout') }}" style="display: none;">
                        @csrf
                    </form>
                </li>
                @endif
            </ul>
        </nav>

        <!-- Sidebar -->
        @php $sidebarBg = branding('sidebar_bg', '#051c12'); @endphp
        <aside class="main-sidebar sidebar-dark-primary elevation-4" style="--sidebar-bg: {{ $sidebarBg }};">
            <div class="brand-link ab-sidebar-pets-brand" id="sidebar-pets-banner" aria-hidden="true">
                <div class="ab-sidebar-pets-frame">
                    <img src="{{ $sidebarBannerUrl }}"
                         alt=""
                         class="ab-sidebar-pets-img"
                         draggable="false"
                         decoding="async">
                </div>
            </div>
            <div class="sidebar">
                <!-- Pesquisa Rápida do Menu -->
                <div class="sidebar-quick-search" id="sidebarQuickSearch">
                    <div class="sidebar-quick-search-box k3d-search">
                        <i class="fas fa-search sidebar-quick-search-icon" aria-hidden="true"></i>
                        <input
                            type="text"
                            id="sidebarQuickSearchInput"
                            class="sidebar-quick-search-input"
                            placeholder="Pesquisar função..."
                            autocomplete="off"
                            aria-label="Pesquisar função no menu"
                        >
                        <span class="sidebar-quick-search-kbd" id="sidebarQuickSearchKbd">Ctrl+K</span>
                        <button
                            type="button"
                            id="sidebarQuickSearchClear"
                            class="sidebar-quick-search-clear"
                            title="Limpar pesquisa"
                            aria-label="Limpar pesquisa"
                        >&times;</button>
                    </div>
                    <div class="sidebar-quick-search-results" id="sidebarQuickSearchResults" role="listbox"></div>
                </div>
                <nav class="mt-2" aria-label="Menu principal">
                    <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" data-accordion="true">
                        <li class="nav-item k3d-c-dash">
                            <a href="{{ route('dashboard') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                                <i class="nav-icon fas fa-tachometer-alt"></i>
                                <p>Dashboard</p>
                            </a>
                        </li>

                        <!-- CADASTROS -->
                        @if(Gate::allows('tutores') || Gate::allows('pets') || Gate::allows('convenios'))
                        <li class="nav-item has-treeview nav-group-cadastros k3d-c-cad {{ request()->routeIs('tutors.*') || request()->routeIs('pets.*') || request()->routeIs('convenios.*') ? 'menu-open' : '' }}">
                            <a href="#" class="nav-link ab-interactive-3d ab-sidebar-item">
                                <i class="nav-icon fas fa-address-book"></i>
                                <p>Cadastros <i class="right fas fa-angle-left"></i></p>
                            </a>
                            <ul class="nav nav-treeview">
                                @can('tutores')
                                <li class="nav-item">
                                    <a href="{{ route('tutors.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('tutors.*') ? 'active' : '' }}">
                                        <i class="fas fa-users nav-icon"></i>
                                        <p>Tutores</p>
                                    </a>
                                </li>
                                @endcan
                                @can('pets')
                                <li class="nav-item">
                                    <a href="{{ route('pets.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('pets.*') ? 'active' : '' }}">
                                        <i class="fas fa-paw nav-icon"></i>
                                        <p>Pets</p>
                                    </a>
                                </li>
                                @endcan
                                @if(feature_enabled('convenios'))
                                @can('convenios')
                                <li class="nav-item">
                                    <a href="{{ route('convenios.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('convenios.*') ? 'active' : '' }}">
                                        <i class="fas fa-handshake nav-icon"></i>
                                        <p>Convênios</p>
                                    </a>
                                </li>
                                @endcan
                                @endif
                            </ul>
                        </li>
                        @endif

                        <!-- ATENDIMENTO -->
                        @if(Gate::allows('atendimentos') || Gate::allows('schedule.consolidated.view') || Gate::allows('resources.view') || Gate::allows('waitlist.view') || Gate::allows('clinical-library.view') || Gate::allows('prontuarios') || Gate::allows('vacinas') || Gate::allows('exames') || Gate::allows('cirurgias') || Gate::allows('prescricoes') || Gate::allows('hospitalizacao') || Gate::allows('laboratorio') || Gate::allows('imagem') || Gate::allows('referral') || Gate::allows('lembrete-vacinas') || Gate::allows('protocolo-vacinas') || Gate::allows('parasitario') || Gate::allows('certificado-sanitario') || Gate::allows('modelo-laudo') || Gate::allows('interacao-medicamentosa') || Gate::allows('hospedagem') || Gate::allows('triage') || Gate::allows('pre-anesthetic') || Gate::allows('diet-plans') || Gate::allows('convenio-claims') || Gate::allows('plano-tratamento') || Gate::allows('odontologia') || Gate::allows('termo-consentimento') || Gate::allows('controle-peso'))
                        <li class="nav-item has-treeview nav-group-atendimento k3d-c-atd {{ request()->routeIs('appointments.*') || request()->routeIs('schedule.*') || request()->routeIs('clinic-resources.*') || request()->routeIs('waitlist.*') || request()->routeIs('clinical-library.*') || request()->routeIs('grooming-board.*') || request()->routeIs('pet-transports.*') || request()->routeIs('medical-records.*') || request()->routeIs('vaccinations.*') || request()->routeIs('vaccination-reminders.*') || request()->routeIs('vaccination-center.*') || request()->routeIs('vaccine-protocols.*') || request()->routeIs('parasite-controls.*') || request()->routeIs('health-certificates.*') || request()->routeIs('clinical-report-templates.*') || request()->routeIs('drug-interactions.*') || request()->routeIs('boardings.*') || request()->routeIs('exams.*') || request()->routeIs('surgeries.*') || request()->routeIs('prescriptions.*') || request()->routeIs('hospitalizations.*') || request()->routeIs('hospitalization-daily-records.*') || request()->routeIs('anesthesia-monitorings.*') || request()->routeIs('dental-charts.*') || request()->routeIs('weight-records.*') || request()->routeIs('treatment-plans.*') || request()->routeIs('consent-forms.*') || request()->routeIs('laboratory-orders.*') || request()->routeIs('imaging-exams.*') || request()->routeIs('referrals.*') || request()->routeIs('triage.*') || request()->routeIs('pre-anesthetic-evaluations.*') || request()->routeIs('diet-plans.*') || request()->routeIs('convenio-claims.*') ? 'menu-open' : '' }}">
                            <a href="#" class="nav-link ab-interactive-3d ab-sidebar-item">
                                <i class="nav-icon fas fa-stethoscope"></i>
                                <p>Atendimento <i class="right fas fa-angle-left"></i></p>
                            </a>
                            <ul class="nav nav-treeview">
                        @if(Gate::allows('atendimentos') || Gate::allows('schedule.consolidated.view'))
                        @php
                            $unifiedAgendaUrl = Gate::allows('atendimentos')
                                ? route('grooming-board.index')
                                : route('schedule.consolidated');
                            $unifiedAgendaActive = request()->routeIs('grooming-board.*')
                                || request()->routeIs('appointments.index')
                                || request()->routeIs('appointments.create')
                                || request()->routeIs('appointments.edit')
                                || request()->routeIs('appointments.show')
                                || request()->routeIs('schedule.consolidated');
                        @endphp
                        <li class="nav-item">
                            <a href="{{ $unifiedAgendaUrl }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ $unifiedAgendaActive ? 'active' : '' }}">
                                <i class="fas fa-calendar-check nav-icon"></i>
                                <p>Agenda &amp; Banho/Tosa</p>
                            </a>
                        </li>
                        @endif
                        @can('atendimentos')
                        <li class="nav-item">
                            <a href="{{ route('appointments.flow-board') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('appointments.flow-board') ? 'active' : '' }}">
                                <i class="fas fa-stream nav-icon"></i>
                                <p>Painel de Fluxo</p>
                            </a>
                        </li>
                        @endcan
                        @can('resources.view')
                        <li class="nav-item">
                            <a href="{{ route('clinic-resources.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('clinic-resources.*') ? 'active' : '' }}">
                                <i class="fas fa-door-open nav-icon"></i>
                                <p>Salas e Recursos</p>
                            </a>
                        </li>
                        @endcan
                        @can('waitlist.view')
                        <li class="nav-item">
                            <a href="{{ route('waitlist.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('waitlist.*') ? 'active' : '' }}">
                                <i class="fas fa-hourglass-half nav-icon"></i>
                                <p>Lista de Espera</p>
                            </a>
                        </li>
                        @endcan
                        @can('atendimentos')
                        @if(feature_enabled('pet_transports'))
                        <li class="nav-item">
                            <a href="{{ route('pet-transports.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('pet-transports.*') ? 'active' : '' }}">
                                <i class="fas fa-shuttle-van nav-icon"></i>
                                <p>Táxi Pet</p>
                            </a>
                        </li>
                        @endif
                        @endcan
                        @can('triage')
                        <li class="nav-item">
                            <a href="{{ route('triage.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('triage.*') ? 'active' : '' }}">
                                <i class="fas fa-sort-amount-up nav-icon"></i>
                                <p>Triagem</p>
                            </a>
                        </li>
                        @endcan
                                @can('prontuarios')
                                <li class="nav-item">
                                    <a href="{{ route('medical-records.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('medical-records.*') ? 'active' : '' }}">
                                        <i class="fas fa-file-medical nav-icon"></i>
                                        <p>Prontuários</p>
                                    </a>
                                </li>
                                @endcan
                                @can('clinical-library.view')
                                <li class="nav-item">
                                    <a href="{{ route('clinical-library.index') }}" class="nav-link {{ request()->routeIs('clinical-library.*') ? 'active' : '' }}">
                                        <i class="fas fa-book-medical nav-icon"></i>
                                        <p>Biblioteca Clínica</p>
                                    </a>
                                </li>
                                @endcan
                        @can('plano-tratamento')
                        <li class="nav-item">
                            <a href="{{ route('treatment-plans.index') }}" class="nav-link {{ request()->routeIs('treatment-plans.*') ? 'active' : '' }}">
                                <i class="fas fa-clipboard-list nav-icon"></i>
                                <p>Planos de Tratamento</p>
                            </a>
                        </li>
                        @endcan
                        @can('modelo-laudo')
                        <li class="nav-item">
                            <a href="{{ route('clinical-report-templates.index') }}" class="nav-link {{ request()->routeIs('clinical-report-templates.*') ? 'active' : '' }}">
                                <i class="fas fa-file-alt nav-icon"></i>
                                <p>Modelos de Laudo</p>
                            </a>
                        </li>
                        @endcan
@can('vacinas')
                        <li class="nav-item">
                            <a href="{{ route('vaccinations.index') }}" class="nav-link {{ request()->routeIs('vaccinations.*') ? 'active' : '' }}">
                                <i class="fas fa-syringe nav-icon"></i>
                                <p>Vacinas</p>
                            </a>
                        </li>
                        @endcan
                        @if(feature_enabled('boardings'))
                        @can('hospedagem')
                        <li class="nav-item">
                            <a href="{{ route('boardings.index') }}" class="nav-link {{ request()->routeIs('boardings.*') ? 'active' : '' }}">
                                <i class="fas fa-dog nav-icon"></i>
                                <p>Hospedagem & Banho/Tosa</p>
                            </a>
                        </li>
                        @endcan
                        @endif
                                @can('protocolo-vacinas')
                                <li class="nav-item">
                                    <a href="{{ route('vaccine-protocols.index') }}" class="nav-link {{ request()->routeIs('vaccine-protocols.*') ? 'active' : '' }}">
                                        <i class="fas fa-clipboard-check nav-icon"></i>
                                        <p>Protocolos de Vacinação</p>
                                    </a>
                                </li>
                                @endcan
                        @can('certificado-sanitario')
                        <li class="nav-item">
                            <a href="{{ route('health-certificates.index') }}" class="nav-link {{ request()->routeIs('health-certificates.*') ? 'active' : '' }}">
                                <i class="fas fa-file-contract nav-icon"></i>
                                <p>Certificados Sanitários</p>
                            </a>
                        </li>
                        @endcan
                        @can('lembrete-vacinas')
                        <li class="nav-item">
                            <a href="{{ route('vaccination-center.index') }}" class="nav-link {{ request()->routeIs('vaccination-center.*') ? 'active' : '' }}">
                                <i class="fab fa-whatsapp nav-icon text-success"></i>
                                <p>Central WhatsApp</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('vaccination-reminders.index') }}" class="nav-link {{ request()->routeIs('vaccination-reminders.*') ? 'active' : '' }}">
                                <i class="fas fa-bell nav-icon"></i>
                                <p>Lembretes de Vacinas</p>
                            </a>
                        </li>
                        @endcan
                                @can('hospitalizacao')
                                <li class="nav-item">
                                    <a href="{{ route('hospitalizations.index') }}" class="nav-link {{ request()->routeIs('hospitalizations.*') ? 'active' : '' }}">
                                        <i class="fas fa-procedures nav-icon"></i>
                                        <p>Internações</p>
                                    </a>
                                </li>
                                @endcan
                                @can('cirurgias')
                                <li class="nav-item">
                                    <a href="{{ route('anesthesia-monitorings.index') }}" class="nav-link {{ request()->routeIs('anesthesia-monitorings.*') ? 'active' : '' }}">
                                        <i class="fas fa-heartbeat nav-icon"></i>
                                        <p>Anestesia</p>
                                    </a>
                                </li>
                                @if(feature_enabled('pre_anesthetic_evaluations'))
                                @can('pre-anesthetic')
                                <li class="nav-item">
                                    <a href="{{ route('pre-anesthetic-evaluations.index') }}" class="nav-link {{ request()->routeIs('pre-anesthetic-evaluations.*') ? 'active' : '' }}">
                                        <i class="fas fa-stethoscope nav-icon"></i>
                                        <p>Aval. Pré-Anestésica</p>
                                    </a>
                                </li>
                                @endcan
                                @endif
                                <li class="nav-item">
                                    <a href="{{ route('surgeries.index') }}" class="nav-link {{ request()->routeIs('surgeries.*') ? 'active' : '' }}">
                                        <i class="fas fa-user-md nav-icon"></i>
                                        <p>Cirurgias</p>
                                    </a>
                                </li>
                                @endcan
                                @can('laboratorio')
                                <li class="nav-item">
                                    <a href="{{ route('laboratory-orders.index') }}" class="nav-link {{ request()->routeIs('laboratory-orders.*') ? 'active' : '' }}">
                                        <i class="fas fa-file-medical-alt nav-icon"></i>
                                        <p>Solicitação de Exames</p>
                                    </a>
                                </li>
                                @endcan
                                @can('imagem')
                                <li class="nav-item">
                                    <a href="{{ route('imaging-exams.index') }}" class="nav-link {{ request()->routeIs('imaging-exams.*') ? 'active' : '' }}">
                                        <i class="fas fa-x-ray nav-icon"></i>
                                        <p>Imagem</p>
                                    </a>
                                </li>
                                @endcan
                                @can('exames')
                                <li class="nav-item">
                                    <a href="{{ route('exams.index') }}" class="nav-link {{ request()->routeIs('exams.*') ? 'active' : '' }}">
                                        <i class="fas fa-flask nav-icon"></i>
                                        <p>Exames</p>
                                    </a>
                                </li>
                                @endcan
                        @can('prescricoes')
                        <li class="nav-item">
                            <a href="{{ route('prescriptions.index') }}" class="nav-link {{ request()->routeIs('prescriptions.*') ? 'active' : '' }}">
                                <i class="fas fa-prescription nav-icon"></i>
                                <p>Prescrições</p>
                            </a>
                        </li>
                        @endcan
                        @can('interacao-medicamentosa')
                        <li class="nav-item">
                            <a href="{{ route('drug-interactions.index') }}" class="nav-link {{ request()->routeIs('drug-interactions.*') ? 'active' : '' }}">
                                <i class="fas fa-exclamation-triangle nav-icon"></i>
                                <p>Interações Medicamentosas</p>
                            </a>
                        </li>
                        @endcan
                                @can('odontologia')
                                <li class="nav-item">
                                    <a href="{{ route('dental-charts.index') }}" class="nav-link {{ request()->routeIs('dental-charts.*') ? 'active' : '' }}">
                                        <i class="fas fa-tooth nav-icon"></i>
                                        <p>Odontologia</p>
                                    </a>
                                </li>
                                @endcan
                                @can('termo-consentimento')
                                <li class="nav-item">
                                    <a href="{{ route('consent-forms.index') }}" class="nav-link {{ request()->routeIs('consent-forms.*') ? 'active' : '' }}">
                                        <i class="fas fa-file-signature nav-icon"></i>
                                        <p>Termos de Consentimento</p>
                                    </a>
                                </li>
                                @endcan
                                @can('controle-peso')
                                <li class="nav-item">
                                    <a href="{{ route('weight-records.index') }}" class="nav-link {{ request()->routeIs('weight-records.*') ? 'active' : '' }}">
                                        <i class="fas fa-weight nav-icon"></i>
                                        <p>Controle de Peso</p>
                                    </a>
                                </li>
                                @endcan
                                @can('diet-plans')
                                <li class="nav-item">
                                    <a href="{{ route('diet-plans.index') }}" class="nav-link {{ request()->routeIs('diet-plans.*') ? 'active' : '' }}">
                                        <i class="fas fa-utensils nav-icon"></i>
                                        <p>Planos Alimentares</p>
                                    </a>
                                </li>
                                @endcan
                        @can('referral')
                        <li class="nav-item">
                            <a href="{{ route('referrals.index') }}" class="nav-link {{ request()->routeIs('referrals.*') ? 'active' : '' }}">
                                <i class="fas fa-share-alt nav-icon"></i>
                                <p>Encaminhamentos</p>
                            </a>
                        </li>
                        @endcan
                        @if(feature_enabled('convenios'))
                        @can('convenio-claims')
                        <li class="nav-item">
                            <a href="{{ route('convenio-claims.index') }}" class="nav-link {{ request()->routeIs('convenio-claims.*') ? 'active' : '' }}">
                                <i class="fas fa-file-invoice nav-icon"></i>
                                <p>Reembolsos Convênios</p>
                            </a>
                        </li>
                        @endcan
                        @endif
                            </ul>
                        </li>
                        @endif

                        <!-- AGENDA -->
                        @if(feature_enabled('staff_schedules') || feature_enabled('on_call'))
                        @can('agenda-equipe')
                        <li class="nav-item has-treeview nav-group-agenda k3d-c-x1 {{ request()->routeIs('staff-schedules.*') || request()->routeIs('staff-time-off.*') ? 'menu-open' : '' }}">
                            <a href="#" class="nav-link">
                                <i class="nav-icon fas fa-calendar-alt"></i>
                                <p>Agenda <i class="right fas fa-angle-left"></i></p>
                            </a>
                            <ul class="nav nav-treeview">
                                @if(feature_enabled('staff_schedules'))
                                <li class="nav-item">
                                    <a href="{{ route('staff-schedules.index') }}" class="nav-link {{ request()->routeIs('staff-schedules.index') || request()->routeIs('staff-schedules.create') || request()->routeIs('staff-schedules.edit') ? 'active' : '' }}">
                                        <i class="fas fa-clock nav-icon"></i>
                                        <p>Escalas</p>
                                    </a>
                                </li>
                                @endif
                                @if(feature_enabled('on_call'))
                                @can('schedules-on-call.view')
                                <li class="nav-item">
                                    <a href="{{ route('staff-schedules.on-call-calendar') }}" class="nav-link {{ request()->routeIs('staff-schedules.on-call-calendar') ? 'active' : '' }}">
                                        <i class="fas fa-phone-alt nav-icon"></i>
                                        <p>Plantão</p>
                                    </a>
                                </li>
                                @endcan
                                @endif
                                @if(feature_enabled('staff_time_off'))
                                <li class="nav-item">
                                    <a href="{{ route('staff-schedules.time-off') }}" class="nav-link {{ request()->routeIs('staff-schedules.time-off') ? 'active' : '' }}">
                                        <i class="fas fa-umbrella-beach nav-icon"></i>
                                        <p>Folgas</p>
                                    </a>
                                </li>
                                @endif
                            </ul>
                        </li>
                        @endcan
                        @endif

                        <!-- FINANCEIRO -->
                        @if(Gate::allows('financeiro') || Gate::allows('pdv.access') || Gate::allows('pricing.view') || Gate::allows('crm.view') || Gate::allows('gateway-pagamento') || Gate::allows('nfse.view') || Gate::allows('nfe.view'))
                        <li class="nav-item has-treeview nav-group-financeiro k3d-c-fin {{ request()->routeIs('invoices.*') || request()->routeIs('pdv.*') || request()->routeIs('cash-sessions.*') || request()->routeIs('pricing.*') || request()->routeIs('crm.*') || request()->routeIs('online-orders.*') || request()->routeIs('reports.*') || request()->routeIs('payment-gateways.*') || request()->routeIs('nfse.*') || request()->routeIs('nfce.*') || request()->routeIs('nfe.*') || request()->routeIs('nf.config') ? 'menu-open' : '' }}">
                            <a href="#" class="nav-link ab-interactive-3d ab-sidebar-item">
                                <i class="nav-icon fas fa-dollar-sign"></i>
                                <p>Financeiro <i class="right fas fa-angle-left"></i></p>
                            </a>
                            <ul class="nav nav-treeview">
                                @can('financeiro')
                                <li class="nav-item">
                                    <a href="{{ route('invoices.index') }}" class="nav-link {{ request()->routeIs('invoices.index') ? 'active' : '' }}">
                                        <i class="fas fa-file-invoice-dollar nav-icon"></i>
                                        <p>Faturas</p>
                                    </a>
                                </li>
                                @endcan
                                @can('crm.view')
                                <li class="nav-item">
                                    <a href="{{ route('crm.index') }}" class="nav-link {{ request()->routeIs('crm.*') ? 'active' : '' }}">
                                        <i class="fas fa-chart-line nav-icon"></i>
                                        <p>CRM / Carteira</p>
                                    </a>
                                </li>
                                @endcan
                                @can('pdv.access')
                                <li class="nav-item">
                                    <a href="{{ route('pdv.index') }}" class="nav-link {{ request()->routeIs('pdv.*') ? 'active' : '' }}">
                                        <i class="fas fa-cash-register nav-icon"></i>
                                        <p>PDV — Ponto de Venda</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('cash-sessions.index') }}" class="nav-link {{ request()->routeIs('cash-sessions.*') ? 'active' : '' }}">
                                        <i class="fas fa-vault nav-icon"></i>
                                        <p>Caixa / Turnos</p>
                                    </a>
                                </li>
                                @endcan
                                @can('pricing.view')
                                <li class="nav-item">
                                    <a href="{{ route('pricing.index') }}" class="nav-link {{ request()->routeIs('pricing.*') ? 'active' : '' }}">
                                        <i class="fas fa-tags nav-icon"></i>
                                        <p>Políticas de Preços</p>
                                    </a>
                                </li>
                                @endcan
                                @can('financeiro')
                                <li class="nav-item">
                                    <a href="{{ route('online-orders.index') }}" class="nav-link {{ request()->routeIs('online-orders.*') ? 'active' : '' }}">
                                        <i class="fab fa-whatsapp nav-icon"></i>
                                        <p>Pedidos Online</p>
                                    </a>
                                </li>
                                @endcan
                                <li class="nav-item">
                                    <a href="{{ route('reports.financial') }}" class="nav-link {{ request()->routeIs('reports.financial') ? 'active' : '' }}">
                                        <i class="fas fa-chart-bar nav-icon"></i>
                                        <p>Relatórios</p>
                                    </a>
                                </li>
                                @can('gateway-pagamento')
                                <li class="nav-item">
                                    <a href="{{ route('payment-gateways.index') }}" class="nav-link {{ request()->routeIs('payment-gateways.*') ? 'active' : '' }}">
                                        <i class="fas fa-credit-card nav-icon"></i>
                                        <p>Gateways de Pagamento</p>
                                    </a>
                                </li>
                                @endcan
                                @can('nfse.view')
                                <li class="nav-item">
                                    <a href="{{ route('nfse.index') }}" class="nav-link {{ request()->routeIs('nfse.index') || request()->routeIs('nfse.show') ? 'active' : '' }}">
                                        <i class="fas fa-file-invoice nav-icon"></i>
                                        <p>NFS-e</p>
                                    </a>
                                </li>
                                @endcan
                                @can('nfe.view')
                                <li class="nav-item">
                                    <a href="{{ route('nfce.index') }}" class="nav-link {{ request()->routeIs('nfce.index') || request()->routeIs('nfce.show') ? 'active' : '' }}">
                                        <i class="fas fa-receipt nav-icon"></i>
                                        <p>NFC-e</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('nfe.index') }}" class="nav-link {{ request()->routeIs('nfe.index') || request()->routeIs('nfe.show') ? 'active' : '' }}">
                                        <i class="fas fa-box nav-icon"></i>
                                        <p>NF-e</p>
                                    </a>
                                </li>
                                @endcan
                                @can('nfse-config.edit')
                                <li class="nav-item">
                                    <a href="{{ route('nf.config') }}" class="nav-link {{ request()->routeIs('nf.config') ? 'active' : '' }}">
                                        <i class="fas fa-cog nav-icon"></i>
                                        <p>Config. NF</p>
                                    </a>
                                </li>
                                @endcan
                            </ul>
                        </li>
                        @endif

                        <!-- ESTOQUE -->
                        @if(Gate::allows('estoque') || Gate::allows('inventory-counts.view') || Gate::allows('labels.print') || Gate::allows('scanner.use'))
                        <li class="nav-item has-treeview nav-group-estoque k3d-c-est {{ request()->routeIs('products.*') || request()->routeIs('stock.*') || request()->routeIs('inventory-counts.*') || request()->routeIs('labels.*') || request()->routeIs('scanner.*') || request()->routeIs('suppliers.*') || request()->routeIs('controlled-substances.*') || request()->routeIs('lab-equipment-integrations.*') || request()->routeIs('pet-shop-packages.*') || request()->routeIs('pet-shop-subscriptions.*') ? 'menu-open' : '' }}">
                            <a href="#" class="nav-link ab-interactive-3d ab-sidebar-item">
                                <i class="nav-icon fas fa-boxes"></i>
                                <p>Estoque <i class="right fas fa-angle-left"></i></p>
                            </a>
                            <ul class="nav nav-treeview">
                                <li class="nav-item">
                                    <a href="{{ route('products.index') }}" class="nav-link {{ request()->routeIs('products.*') ? 'active' : '' }}">
                                        <i class="fas fa-box nav-icon"></i>
                                        <p>Produtos</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('stock.movements') }}" class="nav-link {{ request()->routeIs('stock.movements') ? 'active' : '' }}">
                                        <i class="fas fa-exchange-alt nav-icon"></i>
                                        <p>Movimentações</p>
                                    </a>
                                </li>
                                @can('inventory-counts.view')
                                <li class="nav-item">
                                    <a href="{{ route('inventory-counts.index') }}" class="nav-link {{ request()->routeIs('inventory-counts.*') ? 'active' : '' }}">
                                        <i class="fas fa-clipboard-check nav-icon"></i>
                                        <p>Inventário Físico</p>
                                    </a>
                                </li>
                                @endcan
                                @can('labels.print')
                                <li class="nav-item">
                                    <a href="{{ route('labels.index') }}" class="nav-link {{ request()->routeIs('labels.*') ? 'active' : '' }}">
                                        <i class="fas fa-barcode nav-icon"></i>
                                        <p>Etiquetas</p>
                                    </a>
                                </li>
                                @endcan
                                @can('scanner.use')
                                <li class="nav-item">
                                    <a href="{{ route('scanner.index') }}" class="nav-link {{ request()->routeIs('scanner.*') ? 'active' : '' }}">
                                        <i class="fas fa-qrcode nav-icon"></i>
                                        <p>Scanner</p>
                                    </a>
                                </li>
                                @endcan
                                @can('stock.create')
                                <li class="nav-item">
                                    <a href="{{ route('stock.adjust') }}" class="nav-link {{ request()->routeIs('stock.adjust*') ? 'active' : '' }}">
                                        <i class="fas fa-pen nav-icon"></i>
                                        <p>Ajustar</p>
                                    </a>
                                </li>
                                @endcan
                                @can('stock.forecast')
                                <li class="nav-item">
                                    <a href="{{ route('stock.index') }}" class="nav-link {{ request()->routeIs('stock.index') ? 'active' : '' }}">
                                        <i class="fas fa-chart-line nav-icon"></i>
                                        <p>Dashboard Estoque</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('stock.reorder-suggestions') }}" class="nav-link {{ request()->routeIs('stock.reorder-suggestions') ? 'active' : '' }}">
                                        <i class="fas fa-shopping-cart nav-icon"></i>
                                        <p>Sugestão de Reposição</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('stock.expiring') }}" class="nav-link {{ request()->routeIs('stock.expiring') ? 'active' : '' }}">
                                        <i class="fas fa-clock nav-icon"></i>
                                        <p>Vencimentos</p>
                                    </a>
                                </li>
                                @endcan
                                @can('pet-shop-packages.view')
                                <li class="nav-item">
                                    <a href="{{ route('pet-shop-packages.index') }}" class="nav-link {{ request()->routeIs('pet-shop-packages.*') ? 'active' : '' }}">
                                        <i class="fas fa-gift nav-icon"></i>
                                        <p>Pacotes Petshop</p>
                                    </a>
                                </li>
                                @endcan
                                @can('pet-shop-subscriptions.view')
                                <li class="nav-item">
                                    <a href="{{ route('pet-shop-subscriptions.index') }}" class="nav-link {{ request()->routeIs('pet-shop-subscriptions.*') ? 'active' : '' }}">
                                        <i class="fas fa-file-contract nav-icon"></i>
                                        <p>Assinaturas</p>
                                    </a>
                                </li>
                                @endcan
                                <li class="nav-item">
                                    <a href="{{ route('controlled-substances.index') }}" class="nav-link {{ request()->routeIs('controlled-substances.*') ? 'active' : '' }}">
                                        <i class="fas fa-prescription-bottle nav-icon"></i>
                                        <p>Substâncias Controladas</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('suppliers.index') }}" class="nav-link {{ request()->routeIs('suppliers.*') ? 'active' : '' }}">
                                        <i class="fas fa-truck nav-icon"></i>
                                        <p>Fornecedores</p>
                                    </a>
                                </li>
                                @can('integracao-equipamentos')
                                <li class="nav-item">
                                    <a href="{{ route('lab-equipment-integrations.index') }}" class="nav-link {{ request()->routeIs('lab-equipment-integrations.*') ? 'active' : '' }}">
                                        <i class="fas fa-microscope nav-icon"></i>
                                        <p>Equip. Laboratório</p>
                                    </a>
                                </li>
                                @endcan
                            </ul>
                        </li>
                        @endif

                        <!-- ADMINISTRAÇÃO -->
                        @can('admin')
                        @php $setupWizardBadge = app(\App\Services\SetupWizardService::class)->getMenuBadge(); @endphp
                        <li class="nav-header"><i class="fas fa-cog"></i> ADMINISTRAÇÃO</li>
                        <li class="nav-item has-treeview nav-group-config k3d-c-x2 {{ request()->routeIs('setup-wizard.*') || request()->routeIs('users.*') || request()->routeIs('roles.*') || request()->routeIs('services.*') || request()->routeIs('categories.*') || request()->routeIs('consent-templates.*') || request()->routeIs('branches.*') || request()->routeIs('departments.*') || request()->routeIs('positions.*') || request()->routeIs('employees.*') || request()->routeIs('configuracoes.branding.*') || request()->routeIs('configuracoes.notificacoes.*') || request()->routeIs('notification-logs.*') || request()->routeIs('breed-defaults.*') || request()->routeIs('zoonotic-diseases.*') || request()->routeIs('llm.config') || request()->routeIs('nf.config') ? 'menu-open' : '' }}">
                            <a href="#" class="nav-link">
                                <i class="nav-icon fas fa-shield-alt"></i>
                                <p>
                                    Configurações
                                    <span class="badge {{ $setupWizardBadge['is_complete'] ? 'badge-success' : 'badge-warning' }} ml-1" style="font-size: 0.68rem;" title="{{ $setupWizardBadge['is_complete'] ? 'Configuração inicial concluída (100%)' : 'Configuração inicial: ' . $setupWizardBadge['percent'] . '% concluída' }}">
                                        {{ $setupWizardBadge['percent'] }}%
                                    </span>
                                    <i class="right fas fa-angle-left"></i>
                                </p>
                            </a>
                            <ul class="nav nav-treeview">
                                <li class="nav-item">
                                    <a href="{{ route('setup-wizard.index') }}" class="nav-link {{ request()->routeIs('setup-wizard.*') ? 'active' : '' }}">
                                        <i class="fas fa-magic nav-icon {{ $setupWizardBadge['is_complete'] ? 'text-success' : 'text-warning' }}"></i>
                                        <p>
                                            Assistente Inicial
                                            <span class="right badge {{ $setupWizardBadge['is_complete'] ? 'badge-success' : 'badge-warning' }}">
                                                @if($setupWizardBadge['is_complete'])
                                                    <i class="fas fa-check"></i> 100%
                                                @else
                                                    {{ $setupWizardBadge['percent'] }}%
                                                @endif
                                            </span>
                                        </p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('users.index') }}" class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                                        <i class="fas fa-user-cog nav-icon"></i>
                                        <p>Usuários</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('roles.index') }}" class="nav-link {{ request()->routeIs('roles.*') ? 'active' : '' }}">
                                        <i class="fas fa-user-shield nav-icon"></i>
                                        <p>Perfis/Permissões</p>
                                    </a>
                                </li>
                                @can('employees.view')
                                <li class="nav-item">
                                    <a href="{{ route('employees.index') }}" class="nav-link {{ request()->routeIs('employees.*') ? 'active' : '' }}">
                                        <i class="fas fa-id-badge nav-icon"></i>
                                        <p>Funcionários</p>
                                    </a>
                                </li>
                                @endcan
                                @can('departments.view')
                                <li class="nav-item">
                                    <a href="{{ route('departments.index') }}" class="nav-link {{ request()->routeIs('departments.*') ? 'active' : '' }}">
                                        <i class="fas fa-building nav-icon"></i>
                                        <p>Departamentos</p>
                                    </a>
                                </li>
                                @endcan
                                @can('positions.view')
                                <li class="nav-item">
                                    <a href="{{ route('positions.index') }}" class="nav-link {{ request()->routeIs('positions.*') ? 'active' : '' }}">
                                        <i class="fas fa-briefcase nav-icon"></i>
                                        <p>Cargos</p>
                                    </a>
                                </li>
                                @endcan
                                @if(!feature_enabled('staff_schedules') && !feature_enabled('on_call') && feature_enabled('staff_time_off'))
                                @can('agenda-equipe')
                                <li class="nav-item">
                                    <a href="{{ route('staff-schedules.time-off') }}" class="nav-link {{ request()->routeIs('staff-schedules.time-off') ? 'active' : '' }}">
                                        <i class="fas fa-umbrella-beach nav-icon"></i>
                                        <p>Folgas</p>
                                    </a>
                                </li>
                                @endcan
                                @endif
                                <li class="nav-item">
                                    <a href="{{ route('services.index') }}" class="nav-link {{ request()->routeIs('services.*') ? 'active' : '' }}">
                                        <i class="fas fa-list-ul nav-icon"></i>
                                        <p>Serviços</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('categories.index') }}" class="nav-link {{ request()->routeIs('categories.*') ? 'active' : '' }}">
                                        <i class="fas fa-tags nav-icon"></i>
                                        <p>Categorias</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('consent-templates.index') }}" class="nav-link {{ request()->routeIs('consent-templates.*') ? 'active' : '' }}">
                                        <i class="fas fa-file-contract nav-icon"></i>
                                        <p>Modelos de Termos</p>
                                    </a>
                                </li>
                                @can('unidades')
                                <li class="nav-item">
                                    <a href="{{ route('branches.index') }}" class="nav-link {{ request()->routeIs('branches.*') ? 'active' : '' }}">
                                        <i class="fas fa-building nav-icon"></i>
                                        <p>Unidades</p>
                                    </a>
                                </li>
                                @endcan
                                @can('system-update')
                                <li class="nav-item">
                                    <a href="{{ route('system-update.index') }}" class="nav-link {{ request()->routeIs('system-update.*') ? 'active' : '' }}">
                                        <i class="fas fa-sync-alt nav-icon"></i>
                                        <p>Atualizar Sistema</p>
                                    </a>
                                </li>
                                @endcan
                                @can('configuracoes.branding')
                                <li class="nav-item">
                                    <a href="{{ route('configuracoes.branding.index') }}" class="nav-link {{ request()->routeIs('configuracoes.branding.*') ? 'active' : '' }}">
                                        <i class="fas fa-paint-brush nav-icon"></i>
                                        <p>Personalização</p>
                                    </a>
                                </li>
                                @endcan
                                <li class="nav-item">
                                    <a href="{{ route('configuracoes.notificacoes.index') }}" class="nav-link {{ request()->routeIs('configuracoes.notificacoes.*') ? 'active' : '' }}">
                                        <i class="fas fa-bell nav-icon"></i>
                                        <p>Notificações</p>
                                    </a>
                                </li>
                                @can('notificacoes')
                                <li class="nav-item">
                                    <a href="{{ route('notification-logs.index') }}" class="nav-link {{ request()->routeIs('notification-logs.*') ? 'active' : '' }}">
                                        <i class="fas fa-history nav-icon"></i>
                                        <p>Logs de Notificação</p>
                                    </a>
                                </li>
                                @endcan
                                @can('configuracoes')
                                <li class="nav-item">
                                    <a href="{{ route('breed-defaults.index') }}" class="nav-link {{ request()->routeIs('breed-defaults.*') ? 'active' : '' }}">
                                        <i class="fas fa-paw nav-icon"></i>
                                        <p>Raças</p>
                                    </a>
                                </li>
                                @endcan
                                @can('zoonotic-diseases')
                                <li class="nav-item">
                                    <a href="{{ route('zoonotic-diseases.index') }}" class="nav-link {{ request()->routeIs('zoonotic-diseases.*') ? 'active' : '' }}">
                                        <i class="fas fa-biohazard nav-icon"></i>
                                        <p>Zoonoses</p>
                                    </a>
                                </li>
                                @endcan
                                @can('configuracoes.llm')
                                <li class="nav-item">
                                    <a href="{{ route('llm.config') }}" class="nav-link {{ request()->routeIs('llm.config') ? 'active' : '' }}">
                                        <i class="fas fa-brain nav-icon"></i>
                                        <p>IA Diagnóstica</p>
                                    </a>
                                </li>
                                @endcan
                                @can('nfe-config.edit')
                                <li class="nav-item">
                                    <a href="{{ route('nf.config') }}" class="nav-link {{ request()->routeIs('nf.config') ? 'active' : '' }}">
                                        <i class="fas fa-file-invoice-dollar nav-icon"></i>
                                        <p>Config. NF</p>
                                    </a>
                                </li>
                                @endcan
                            </ul>
                        </li>

                        @can('backup')
                        <li class="nav-item k3d-c-rel">
                            <a href="{{ route('backups.index') }}" class="nav-link ab-interactive-3d ab-sidebar-item {{ request()->routeIs('backups.*') ? 'active' : '' }}">
                                <i class="nav-icon fas fa-database"></i>
                                <p>Backup do Sistema</p>
                            </a>
                        </li>
                        @endcan
                        @endcan
                    </ul>
                </nav>
            </div>
        </aside>

        <!-- Content -->
        <div class="content-wrapper">
            <section class="content-header">
                <div class="container-fluid">
                    <div class="row mb-2">
                        <div class="col-sm-6">
                            <h1>{{ $title ?? 'Dashboard' }}</h1>
                        </div>
                    </div>
                </div>
            </section>
            <section class="content">
                <div class="container-fluid">
                    @php
                        $hasFlashAlerts = session()->has('success') || session()->has('error') || session()->has('warning') || session()->has('info') || (isset($errors) && $errors->any());
                    @endphp
                    @if($isModernDashboard && $hasFlashAlerts)
                    <div class="dm-flash-stack">
                    @endif
                    @if(session()->has('success'))
                    <div class="alert alert-success alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert">&times;</button>
                        <i class="icon fas fa-check"></i> {{ session('success') }}
                    </div>
                    @endif
                    @if(session()->has('error'))
                    <div class="alert alert-danger alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert">&times;</button>
                        <i class="icon fas fa-ban"></i> {{ session('error') }}
                    </div>
                    @endif
                    @if(session()->has('warning'))
                    <div class="alert alert-warning alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert">&times;</button>
                        <i class="icon fas fa-exclamation-triangle"></i> {{ session('warning') }}
                    </div>
                    @endif
                    @if(session()->has('info'))
                    <div class="alert alert-info alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert">&times;</button>
                        <i class="icon fas fa-info-circle"></i> {{ session('info') }}
                    </div>
                    @endif
                    @if(isset($errors) && $errors->any())
                    <div class="alert alert-danger alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert">&times;</button>
                        <strong><i class="icon fas fa-exclamation-circle"></i> Verifique os campos abaixo:</strong>
                        <ul class="mb-0 mt-1 pl-3">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                    @endif
                    @if($isModernDashboard && $hasFlashAlerts)
                    </div>
                    @endif
                    @yield('content')
                </div>
            </section>
        </div>

        <!-- Footer -->
        <footer class="main-footer">
            <div class="float-right d-none d-sm-inline">
                <strong>Amigo Bicho</strong> v{{ config('app.version') }}
            </div>
            <strong>&copy; {{ date('Y') }} {{ branding('clinic_name', config('app.name', 'Amigo Bicho')) }}</strong>
        </footer>
    </div>
    @stack('modals')
    <script src="https://cdn.jsdelivr.net/npm/tinymce@7.6.1/tinymce.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/js/adminlte.min.js"></script>
    <script src="{{ asset('js/menu-recolhido.js') }}?v={{ filemtime(public_path('js/menu-recolhido.js')) }}"></script>
    <script src="{{ asset('js/interactive-3d.js') }}?v={{ filemtime(public_path('js/interactive-3d.js')) }}"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    <script src="{{ asset('js/global-autocomplete.js') }}?v={{ filemtime(public_path('js/global-autocomplete.js')) }}"></script>
    <script>
        // Legacy n() function for views that still call it
        window.n = function() { return true; };

        // Initialize Bootstrap tooltips globally
        $(function() { $('[data-toggle="tooltip"]').tooltip(); });

        // Global SweetAlert2 confirmation using data-confirm attribute
        // Colors: Sim=#455e36, Cancelar=#dc3545
        function swalConfirm(message) {
            return Swal.fire({
                title: 'Confirmação',
                text: message,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#455e36',
                cancelButtonColor: '#dc3545',
                confirmButtonText: 'Sim',
                cancelButtonText: 'Cancelar'
            });
        }

        document.addEventListener('submit', function(e) {
            var form = e.target;
            var message = form.dataset.confirm;
            if (message && !form.dataset.swalConfirmed) {
                e.preventDefault();
                swalConfirm(message).then(function(result) {
                    if (result.isConfirmed) {
                        form.dataset.swalConfirmed = '1';
                        form.submit();
                    }
                });
                return;
            }

            // Proteção global contra duplo clique/reenvio em formulários tradicionais
            if (form.tagName === 'FORM' && !form.hasAttribute('wire:submit') && !form.hasAttribute('wire:submit.prevent') && !form.dataset.allowDoubleSubmit) {
                var method = (form.getAttribute('method') || 'GET').toUpperCase();
                if (method !== 'GET') {
                    if (form.dataset.submitting === '1') {
                        e.preventDefault();
                        return;
                    }
                    form.dataset.submitting = '1';
                    var submitter = e.submitter;
                    if (submitter && submitter.name) {
                        var hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = submitter.name;
                        hidden.value = submitter.value || '1';
                        form.appendChild(hidden);
                    }
                    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function(btn) {
                        btn.disabled = true;
                        if (btn === submitter && btn.tagName === 'BUTTON') {
                            btn.dataset.originalHtml = btn.innerHTML;
                            btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Salvando...';
                        }
                    });
                }
            }
        });

        document.addEventListener('click', function(e) {
            var btn = e.target.closest('[data-confirm]');
            if (!btn) return;
            if (btn.tagName === 'FORM') return; // handled by submit event

            var message = btn.dataset.confirm;
            if (btn.dataset.swalConfirmed) return;

            e.preventDefault();
            swalConfirm(message).then(function(result) {
                if (result.isConfirmed) {
                    btn.dataset.swalConfirmed = '1';
                    btn.click();
                }
            });
        });

        // initTomSelects e destroyTomSelects centralizados em public/js/global-autocomplete.js

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('form').forEach(function(f) {
                if (f.hasAttribute('wire:submit.prevent')) f.setAttribute('novalidate', '');
            });
            initTomSelects();

            if (typeof jQuery !== 'undefined' && typeof jQuery.fn.DataTable === 'function') {
                jQuery('table.table-bordered').each(function() {
                    if (!jQuery(this).find('thead').length) return;
                    var colCount = jQuery(this).find('thead th').length;
                    // Remove empty-state rows with colspan to avoid "Incorrect column count" error
                    jQuery(this).find('tbody tr').each(function() {
                        var $row = jQuery(this);
                        if ($row.find('td').length === 1 && $row.find('td').attr('colspan')) {
                            $row.remove();
                        }
                    });
                    var dtConfig = {
                        "paging": true,
                        "lengthChange": true,
                        "searching": true,
                        "ordering": true,
                        "info": true,
                        "autoWidth": false,
                        "deferRender": true,
                        "columns": Array.from({length: colCount}, function() { return {}; }),
                        "lengthMenu": [[10, 25, 50, 100, -1], [10, 25, 50, 100, "Todos"]],
                    };
                    var $firstBodyCol = jQuery(this).find('tbody tr:first td:first');
                    if ($firstBodyCol.length && $firstBodyCol.attr('data-order')) {
                        dtConfig.order = [[0, 'desc']];
                    }
                    dtConfig.language = {
                            "sEmptyTable": "Nenhum registro encontrado",
                            "sInfo": "Mostrando de _START_ até _END_ de _TOTAL_ registros",
                            "sInfoEmpty": "Mostrando 0 até 0 de 0 registros",
                            "sInfoFiltered": "(Filtrados de _MAX_ registros)",
                            "sLengthMenu": "_MENU_ registros por página",
                            "sLoadingRecords": "Carregando...",
                            "sProcessing": "Processando...",
                            "sSearch": "Pesquisar:",
                            "sSearchPlaceholder": "Buscar...",
                            "sZeroRecords": "Nenhum registro encontrado",
                            "oPaginate": {
                                "sNext": "Próximo",
                                "sPrevious": "Anterior",
                                "sFirst": "Primeiro",
                                "sLast": "Último"
                            },
                            "oAria": {
                                "sSortAscending": ": Ordenar colunas de forma ascendente",
                                "sSortDescending": ": Ordenar colunas de forma descendente"
                            }
                        };
                    jQuery(this).DataTable(dtConfig);
                });
            }
        });

        // Livewire integration
        document.addEventListener('livewire:initialized', function() {
            Livewire.hook('morph.updated', function(params) {
                var el = params.el;
                if (el.matches && el.matches('form')) { el.setAttribute('novalidate', ''); }
                else if (el.querySelectorAll) { el.querySelectorAll('form').forEach(function(f) { f.setAttribute('novalidate', ''); }); }
                setTimeout(function() {
                    initTomSelects(el);
                }, 0);
            });

            Livewire.on('notify', function(data) {
                if (typeof Toast !== 'undefined') {
                    Toast.fire({ icon: data.type || 'info', title: data.message || '' });
                } else if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: data.type || 'info', title: data.message || '', toast: true, position: 'top-end', showConfirmButton: false, timer: 3000 });
                } else if (typeof toastr !== 'undefined') {
                    toastr[data.type || 'info'](data.message || '');
                } else {
                    alert(data.message || '');
                }
            });
        });

        // Bootstrap modal integration
        if (typeof jQuery !== 'undefined') {
            jQuery(document).on('shown.bs.modal', '.modal', function() {
                initTomSelects(this);
            });
        }

        function initTinyMCE(container) {
            container = container || document;
            if (typeof tinymce === 'undefined') return;

            container.querySelectorAll('textarea.wysiwyg').forEach(function(ta) {
                if (ta.id && tinymce.get(ta.id)) return; // already initialized
                if (!ta.id) ta.id = 'wysiwyg-' + ('xxxx' + Math.random().toString(36).substr(2, 9)).slice(-10);

                tinymce.init({
                    target: ta,
                    license_key: 'gpl',
                    height: ta.dataset.editorHeight ? parseInt(ta.dataset.editorHeight, 10) : 300,
                    menubar: false,
                    branding: false,
                    promotion: false,
                    toolbar: 'undo redo | blocks | bold italic underline strikethrough | alignleft aligncenter alignright alignjustify | bullist numlist | removeformat',
                    plugins: 'lists',
                    content_style: 'body { font-family: Arial, Helvetica, sans-serif; font-size: 14px; line-height: 1.55; color: #212529; margin: 12px; } p { margin: 0 0 8px; } h1,h2,h3,h4 { margin: 12px 0 6px; font-weight: 600; }',
                    setup: function(editor) {
                        editor.on('change keyup blur', function() {
                            tinymce.triggerSave();
                            if (!ta.closest('[wire\\:ignore]')) {
                                ta.dispatchEvent(new Event('input', { bubbles: true }));
                            }
                        });
                        editor.on('init', function() {
                            editorSyncValidationBorder(ta);
                        });
                    }
                });
            });
        }

        function destroyTinyMCE(container) {
            container = container || document;
            if (typeof tinymce === 'undefined') return;
            container.querySelectorAll('textarea.wysiwyg').forEach(function(ta) {
                var editorId = ta.id;
                if (editorId && tinymce.get(editorId)) {
                    tinymce.execCommand('mceRemoveEditor', true, editorId);
                }
            });
        }

        function editorSyncValidationBorder(ta) {
            if (!ta || !ta.id) return;
            var editor = tinymce.get(ta.id);
            if (!editor || !editor.editorContainer) return;
            if (ta.classList.contains('is-invalid')) {
                editor.editorContainer.style.border = '2px solid #dc3545';
                editor.editorContainer.style.borderRadius = '0.25rem';
            } else {
                editor.editorContainer.style.border = '';
                editor.editorContainer.style.borderRadius = '';
            }
        }

        function syncTinyMCEValidation() {
            if (typeof tinymce === 'undefined') return;
            document.querySelectorAll('textarea.wysiwyg').forEach(editorSyncValidationBorder);
        }

        // Init on page load
        document.addEventListener('DOMContentLoaded', function() {
            initTinyMCE();
        });

        // Livewire integration: save editor content before commit
        document.addEventListener('livewire:initialized', function() {
            Livewire.hook('commit', function() {
                if (typeof tinymce !== 'undefined') tinymce.triggerSave();
            });
            Livewire.hook('morph.added', function(params) {
                setTimeout(function() { initTinyMCE(params.el); }, 0);
            });
            Livewire.hook('morph.updated', function(params) {
                if (params.el && params.el.closest && params.el.closest('[wire\\:ignore]')) return;
                setTimeout(function() {
                    if (!params.el) return;
                    params.el.querySelectorAll('textarea.wysiwyg').forEach(function(ta) {
                        if (ta.closest('[wire\\:ignore]')) return;
                        if (ta.id && tinymce.get(ta.id)) {
                            tinymce.execCommand('mceRemoveEditor', true, ta.id);
                        }
                    });
                    initTinyMCE(params.el);
                }, 50);
            });
        });

        // Bootstrap modal integration
        if (typeof jQuery !== 'undefined') {
            jQuery(document).on('shown.bs.modal', '.modal', function() {
                initTinyMCE(this);
            });
        }

        // ===== PESQUISA RÁPIDA DE FUNÇÕES NO MENU LATERAL =====
        (function() {
            function normalizeSearchText(str) {
                return String(str || '')
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '')
                    .toLowerCase()
                    .trim();
            }

            function escapeHtml(str) {
                var div = document.createElement('div');
                div.textContent = str || '';
                return div.innerHTML;
            }

            function highlightMatch(text, query) {
                if (!query) return escapeHtml(text);
                var normText = normalizeSearchText(text);
                var normQuery = normalizeSearchText(query);
                var idx = normText.indexOf(normQuery);
                if (idx === -1) return escapeHtml(text);
                var before = text.slice(0, idx);
                var match = text.slice(idx, idx + query.length);
                var after = text.slice(idx + query.length);
                return escapeHtml(before) + '<mark>' + escapeHtml(match) + '</mark>' + escapeHtml(after);
            }

            document.addEventListener('DOMContentLoaded', function() {
                var container = document.getElementById('sidebarQuickSearch');
                var input = document.getElementById('sidebarQuickSearchInput');
                var clearBtn = document.getElementById('sidebarQuickSearchClear');
                var kbdHint = document.getElementById('sidebarQuickSearchKbd');
                var resultsBox = document.getElementById('sidebarQuickSearchResults');
                if (!container || !input || !resultsBox) return;

                // Indexa dinamicamente todos os itens reais renderizados na sidebar (respeitando permissões)
                var items = [];
                var navLinks = document.querySelectorAll('.main-sidebar .nav-sidebar a.nav-link[href]');
                navLinks.forEach(function(link) {
                    var href = link.getAttribute('href') || '';
                    if (!href || href === '#' || href.indexOf('javascript:') === 0) return;

                    var labelEl = link.querySelector('p');
                    var label = labelEl ? labelEl.textContent.replace(/\s+/g, ' ').trim() : link.textContent.trim();
                    if (!label) return;

                    var iconEl = link.querySelector('i.nav-icon, i.fas, i.far, i.fab');
                    var iconClass = iconEl ? iconEl.className.replace('nav-icon', '').trim() : 'fas fa-chevron-right';

                    var groupName = 'Geral';
                    var parentTree = link.closest('li.has-treeview');
                    if (parentTree) {
                        var parentLabelEl = parentTree.querySelector(':scope > a.nav-link > p');
                        if (parentLabelEl) {
                            groupName = parentLabelEl.textContent.replace(/\s+/g, ' ').trim();
                        }
                    }

                    items.push({
                        label: label,
                        group: groupName,
                        href: href,
                        icon: iconClass,
                        searchKey: normalizeSearchText(label + ' ' + groupName)
                    });
                });

                var activeIndex = -1;
                var currentMatches = [];

                function updateClearVisibility() {
                    var hasVal = input.value.trim().length > 0;
                    if (clearBtn) clearBtn.style.display = hasVal ? 'inline-block' : 'none';
                    if (kbdHint) kbdHint.style.display = hasVal ? 'none' : 'inline-block';
                }

                function closeResults() {
                    resultsBox.classList.remove('open');
                    resultsBox.innerHTML = '';
                    activeIndex = -1;
                    currentMatches = [];
                }

                function renderResults(query) {
                    var q = query.trim();
                    updateClearVisibility();
                    if (!q) {
                        closeResults();
                        return;
                    }

                    var normQ = normalizeSearchText(q);
                    var tokens = normQ.split(/\s+/).filter(Boolean);

                    currentMatches = items.filter(function(item) {
                        return tokens.every(function(tok) {
                            return item.searchKey.indexOf(tok) !== -1;
                        });
                    });

                    if (currentMatches.length === 0) {
                        resultsBox.innerHTML = '<div class="sidebar-quick-search-empty"><i class="fas fa-search mr-1"></i>Nenhuma função encontrada para "' + escapeHtml(q) + '"</div>';
                        resultsBox.classList.add('open');
                        activeIndex = -1;
                        return;
                    }

                    var html = currentMatches.map(function(item, idx) {
                        return '<a href="' + escapeHtml(item.href) + '" class="sidebar-quick-search-item' + (idx === 0 ? ' is-selected' : '') + '" data-idx="' + idx + '" role="option">' +
                            '<span class="sidebar-quick-search-item-main">' +
                                '<i class="' + escapeHtml(item.icon) + '"></i>' +
                                '<span class="sidebar-quick-search-item-label">' + highlightMatch(item.label, q) + '</span>' +
                            '</span>' +
                            '<span class="sidebar-quick-search-item-group">' + escapeHtml(item.group) + '</span>' +
                        '</a>';
                    }).join('');

                    resultsBox.innerHTML = html;
                    resultsBox.classList.add('open');
                    activeIndex = 0;
                }

                function setActive(newIndex) {
                    var nodes = resultsBox.querySelectorAll('.sidebar-quick-search-item');
                    if (!nodes.length) return;
                    if (newIndex < 0) newIndex = nodes.length - 1;
                    if (newIndex >= nodes.length) newIndex = 0;
                    activeIndex = newIndex;
                    nodes.forEach(function(node, i) {
                        node.classList.toggle('is-selected', i === activeIndex);
                    });
                    nodes[activeIndex].scrollIntoView({ block: 'nearest' });
                }

                input.addEventListener('input', function() {
                    renderResults(input.value);
                });

                input.addEventListener('focus', function() {
                    if (input.value.trim()) {
                        renderResults(input.value);
                    }
                });

                input.addEventListener('keydown', function(e) {
                    if (!resultsBox.classList.contains('open')) return;
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        setActive(activeIndex + 1);
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive(activeIndex - 1);
                    } else if (e.key === 'Enter') {
                        if (activeIndex >= 0 && currentMatches[activeIndex]) {
                            e.preventDefault();
                            window.location.href = currentMatches[activeIndex].href;
                        }
                    } else if (e.key === 'Escape') {
                        e.preventDefault();
                        input.value = '';
                        updateClearVisibility();
                        closeResults();
                        input.blur();
                    }
                });

                if (clearBtn) {
                    clearBtn.addEventListener('click', function() {
                        input.value = '';
                        updateClearVisibility();
                        closeResults();
                        input.focus();
                    });
                }

                document.addEventListener('click', function(e) {
                    if (!container.contains(e.target)) {
                        closeResults();
                    }
                });

                // Atalho global Ctrl+K para focar a pesquisa rápida de qualquer tela
                document.addEventListener('keydown', function(e) {
                    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                        e.preventDefault();
                        if (document.body.classList.contains('sidebar-collapse')) {
                            document.body.classList.remove('sidebar-collapse');
                        }
                        input.focus();
                        input.select();
                    }
                });
            });
        })();

        (function () {
            var KEY = 'vetessence:k3d';
            function readMode() {
                try {
                    localStorage.removeItem(KEY);
                    return sessionStorage.getItem(KEY) === 'off' ? 'off' : 'on';
                } catch (e) { return 'on'; }
            }
            function syncUi(mode) {
                document.documentElement.dataset.k3d = mode;
                var on = mode === 'on';
                document.documentElement.classList.toggle('tema-relevo', on);
                document.querySelectorAll('.dashboard-modernizado').forEach(function (el) {
                    el.classList.toggle('d3', on);
                });
                var btn = document.getElementById('k3dToggleBtn');
                var txt = document.getElementById('k3dToggleText');
                if (!btn) return;
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
                if (txt) txt.innerHTML = on ? '3D <b>ligado</b>' : '3D desligado';
            }
            function attachSidebarTooltips() {
                document.querySelectorAll('.main-sidebar .nav-sidebar a.nav-link').forEach(function (link) {
                    if (link.getAttribute('title')) return;
                    var p = link.querySelector('p');
                    if (!p) return;
                    var clone = p.cloneNode(true);
                    clone.querySelectorAll('i, .badge').forEach(function (n) { n.remove(); });
                    var label = (clone.textContent || '').replace(/\s+/g, ' ').trim();
                    if (label) link.setAttribute('title', label);
                });
            }
            function init() {
                syncUi(readMode());
                attachSidebarTooltips();
                var btn = document.getElementById('k3dToggleBtn');
                if (btn && !btn.dataset.k3dBound) {
                    btn.dataset.k3dBound = '1';
                    btn.addEventListener('click', function () {
                        var next = document.documentElement.dataset.k3d === 'off' ? 'on' : 'off';
                        try { sessionStorage.setItem(KEY, next); } catch (e) {}
                        syncUi(next);
                    });
                }
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init);
            } else {
                init();
            }
            document.addEventListener('livewire:navigated', init);
            // Fase 4: aplica .menu-3d automaticamente em dropdowns Bootstrap/TomSelect criados dinamicamente
            if (typeof MutationObserver !== 'undefined') {
                new MutationObserver(function (mutations) {
                    mutations.forEach(function (m) {
                        m.addedNodes.forEach(function (node) {
                            if (node.nodeType !== 1) return;
                            if (node.classList && (node.classList.contains('ts-dropdown') || node.classList.contains('dropdown-menu'))) {
                                node.classList.add('menu-3d');
                            }
                            if (node.querySelectorAll) {
                                node.querySelectorAll('.ts-dropdown, .dropdown-menu').forEach(function (el) {
                                    el.classList.add('menu-3d');
                                });
                            }
                        });
                    });
                }).observe(document.documentElement, { childList: true, subtree: true });
            }
        })();
    </script>
    <script src="{{ asset('js/smart-back.js') }}?v={{ filemtime(public_path('js/smart-back.js')) }}" defer></script>
        @stack('scripts')
</body>
</html>
