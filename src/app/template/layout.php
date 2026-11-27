<!DOCTYPE html>
<!-- ============================================================
     LAYOUT PRINCIPAL (MASTER TEMPLATE)
     Este archivo define la estructura HTML común a todas las
     páginas protegidas (que requieren autenticación).
     Incluye: sidebar, barra de navegación, contenedor principal,
     botón "volver arriba" y scripts globales.
     La variable $contentView (definida en router.php) inyecta
     el contenido específico de cada página.
     ============================================================ -->
<html lang="es">

<head>
    <meta charset="UTF-8"> <!-- Codificación UTF-8 para caracteres especiales -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover"> <!-- Diseño responsive con safe-area -->
    <meta name="theme-color" content="#1a237e"> <!-- Color de la barra de navegación del navegador en móviles -->
    <meta name="apple-mobile-web-app-capable" content="yes"> <!-- Permitir modo app en iOS -->
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent"> <!-- Barra de estado translúcida en iOS -->
    <link rel="manifest" href="manifest.json"> <!-- Archivo de manifiesto para PWA (Progressive Web App) -->
    <link rel="icon" type="image/svg+xml" href="Public/img/favicon.svg"> <!-- Favicon del sistema -->
    <title><?php echo $pageTitle; ?> - EIS System</title> <!-- Título dinámico de la pestaña del navegador -->
    <!-- Material Icons (locales) -->
    <link rel="stylesheet" href="Public/css/material-icons.css">
    <!-- Materialize CSS v1.0.0 (local) -->
    <link rel="stylesheet" href="Public/css/materialize.min.css">
    <!-- Estilos personalizados de la aplicación -->
    <link rel="stylesheet" href="Public/css/styles.css">
    <!-- Estilos de jQuery DataTables adaptados a Materialize y al tema -->
    <link rel="stylesheet" href="Public/css/dataTables.materialize.css">
    <!-- Estilos base de jQuery Toast Plugin (local) -->
    <link rel="stylesheet" href="Public/css/jquery.toast.min.css">
    <!-- Estilos EIS de validación (jQuery Validation) y notificaciones (jQuery Toast) -->
    <link rel="stylesheet" href="Public/css/forms.eis.css">
    <!-- Spinner de carga 3D Tower Loader -->
    <link rel="stylesheet" href="Public/css/loader.css">
    <!-- Estilos del submenú de Solicitudes -->
    <style>
        .has-submenu .submenu-list {
            display: none;
            padding: 0 0 0 1rem;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease, padding 0.3s ease;
        }

        .has-submenu.open .submenu-list {
            display: block;
            max-height: 200px;
            padding: 0.25rem 0 0.25rem 1rem;
        }

        .has-submenu .submenu-arrow {
            transition: transform 0.25s ease;
        }

        .has-submenu.open .submenu-arrow {
            transform: rotate(90deg);
        }

        .has-submenu .submenu-list li a {
            padding: 0 1rem;
            font-size: 0.9rem;
            line-height: 2.5rem;
        }

        .has-submenu .submenu-parent {
            position: relative;
        }
    </style>
    <!-- jQuery 3.7.1 (local) - Biblioteca JS para manipulación del DOM y peticiones AJAX -->
    <script src="Public/js/jquery-3.7.1.min.js"></script>
</head>

<body>

    <!-- ========== BARRA LATERAL (SIDENAV) ========== -->
    <!-- Lista no ordenada que Materialize convierte en un menú lateral fijo -->
    <ul id="slide-out" class="sidenav sidenav-fixed">
        <li>
            <!-- Encabezado del sidebar con el logo y nombre del sistema -->
            <div class="user-view">
                <div class="background indigo darken-4"></div> <!-- Fondo de color oscuro para el encabezado -->
                <span class="white-text name" style="font-size:1.5rem;font-weight:700;display:flex;align-items:center;gap:0.5rem;">
                    <img src="Public/img/favicon.svg" alt="Logo de EIS System" style="width:32px;height:32px;flex-shrink:0;">
                    EIS System
                </span>
                <span class="white-text email">Sistema de Gestión Integral</span>
            </div>
        </li>
        <!-- Cada ítem del menú: enlace a ?pagina=[sección]; se marca como 'active' si coincide con $pagina actual -->
        <!-- Dashboard - Panel principal de indicadores -->
        <li><a href="?pagina=dashboard" class="sidenav-link<?php echo $pagina === 'dashboard' ? ' active' : ''; ?>"><i
                    class="material-icons left">dashboard</i>Dashboard</a></li>
        <!-- Inventario - Gestión de productos y stock -->
        <?php if ($puede('gestion_productos')): ?>
            <li><a href="?pagina=inventario" class="sidenav-link<?php echo $pagina === 'inventario' ? ' active' : ''; ?>"><i
                        class="material-icons left">inventory_2</i>Inventario</a></li>
        <?php endif; ?>
        <!-- Ventas (POS) - Punto de venta -->
        <?php if ($puede('gestion_ventas')): ?>
            <li><a href="?pagina=ventas" class="sidenav-link<?php echo $pagina === 'ventas' ? ' active' : ''; ?>"><i
                        class="material-icons left">shopping_cart</i>Ventas (POS)</a></li>
        <?php endif; ?>
        <!-- Clientes - Gestión de información de clientes -->
        <?php if ($puede('gestion_clientes')): ?>
            <li><a href="?pagina=clientes" class="sidenav-link<?php echo $pagina === 'clientes' ? ' active' : ''; ?>"><i
                        class="material-icons left">badge</i>Clientes</a></li>
        <?php endif; ?>
        <!-- Solicitudes - Menú desplegable con submódulos -->
        <?php if ($puede('gestion_abastecimiento') || $puede('gestion_proveedores')): ?>
            <li class="has-submenu<?php echo in_array($pagina, ['proveedores', 'proveedores-gestion']) ? ' open' : ''; ?>">
                <a href="javascript:void(0);" class="sidenav-link submenu-parent<?php echo in_array($pagina, ['proveedores', 'proveedores-gestion']) ? ' active' : ''; ?>">
                    <i class="material-icons left">request_quote</i>
                    <span>Solicitudes</span>
                    <i class="material-icons submenu-arrow" style="position:absolute;right:1rem;">arrow_right</i>
                </a>
                <ul class="submenu-list">
                    <?php if ($puede('gestion_abastecimiento')): ?>
                        <li><a href="?pagina=proveedores" class="sidenav-link<?php echo $pagina === 'proveedores' ? ' active' : ''; ?>">Órdenes de Compra</a></li>
                    <?php endif; ?>
                    <?php if ($puede('gestion_proveedores')): ?>
                        <li><a href="?pagina=proveedores-gestion" class="sidenav-link<?php echo $pagina === 'proveedores-gestion' ? ' active' : ''; ?>">Proveedores</a></li>
                    <?php endif; ?>
                </ul>
            </li>
        <?php endif; ?>
        <!-- Cyber - Control de estaciones de cybercafé -->
        <?php if ($puede('gestion_ciber')): ?>
            <li><a href="?pagina=ciberControl"
                    class="sidenav-link<?php echo $pagina === 'ciberControl' ? ' active' : ''; ?>"><i
                        class="material-icons left">computer</i>Cyber</a></li>
        <?php endif; ?>
        <!-- Reportes - Generación de reportes -->
        <?php if ($puede('ver_reportes')): ?>
            <li><a href="?pagina=reportes" class="sidenav-link<?php echo $pagina === 'reportes' ? ' active' : ''; ?>"><i
                        class="material-icons left">bar_chart</i>Reportes</a></li>
        <?php endif; ?>
        <!-- Activos - Gestión de activos fijos -->
        <?php if ($puede('gestion_activos')): ?>
            <li><a href="?pagina=activos" class="sidenav-link<?php echo $pagina === 'activos' ? ' active' : ''; ?>"><i
                        class="material-icons left">build</i>Activos</a></li>
        <?php endif; ?>
        <!-- Asesoría Legal - Módulo de consultas legales -->
        <?php if ($puede('gestion_asesoria')): ?>
            <li><a href="?pagina=asesorias" class="sidenav-link<?php echo $pagina === 'asesorias' ? ' active' : ''; ?>"><i
                        class="material-icons left">gavel</i>Asesoría Legal</a></li>
        <?php endif; ?>
        <?php if ($puede('gestion_usuarios') || $puede('configuracion')): ?>
            <li>
                <div class="divider"></div>
            </li> <!-- Separador visual entre menú principal y configuración -->
        <?php endif; ?>
        <!-- Usuarios/Configuración - Administración de usuarios del sistema -->
        <?php if ($puede('gestion_usuarios')): ?>
            <li><a href="?pagina=usuarios" class="sidenav-link<?php echo $pagina === 'usuarios' ? ' active' : ''; ?>"><i
                        class="material-icons left">settings</i>Configuración</a></li>
        <?php endif; ?>
        <!-- Roles y Permisos -->
        <?php if ($puede('configuracion')): ?>
            <li><a href="?pagina=roles" class="sidenav-link<?php echo $pagina === 'roles' ? ' active' : ''; ?>"><i
                        class="material-icons left">admin_panel_settings</i>Roles y Permisos</a></li>
        <?php endif; ?>
        <!-- Manual de Usuario - Ayuda incrustada en el sistema -->
        <li><a href="?pagina=manual_usuario" class="sidenav-link<?php echo $pagina === 'manual_usuario' ? ' active' : ''; ?>"><i
                    class="material-icons left">menu_book</i>Manual de Usuario</a></li>
        <!-- Cerrar sesión - Redirige al login -->
        <li><a href="?pagina=login" class="sidenav-link"><i class="material-icons left">logout</i>Cerrar Sesión</a></li>
    </ul>

    <!-- ========== BARRA DE NAVEGACIÓN SUPERIOR ========== -->
    <header>
        <!-- Barra de navegación extendida de Materialize con color índigo oscuro -->
        <nav class="nav-extended indigo darken-3">
            <div class="nav-wrapper">
                <!-- Botón hamburguesa para mostrar/ocultar sidebar en pantallas pequeñas -->
                <a href="#" data-target="slide-out" class="sidenav-trigger"><i class="material-icons">menu</i></a>
                <!-- Título de la página visible en desktop (pantallas medianas y grandes) -->
                <span class="brand-logo hide-on-med-and-down page-title-desktop"
                    style="position:static;font-size:1.25rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;min-width:0;padding-left:1rem;transform:none;"><?php echo $pageTitle; ?></span>
                <!-- Título en móviles (solo visible en pantallas pequeñas) -->
                <span class="brand-logo hide-on-large-only page-title-mobile"
                    style="position:static;font-size:1rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:left;flex:1;min-width:0;padding:0 8px;transform:none;"><?php echo $pageTitle; ?></span>
                <ul id="nav-mobile" class="right">
                    <!-- Header extra opcional (ej: chips de estado en ciberControl) -->
                    <!-- Se muestra solo si la variable $headerExtra no está vacía, definida desde el controlador -->
                    <?php if (!empty($headerExtra)): ?>
                        <li class="header-extra"><?php echo $headerExtra; ?></li>
                    <?php endif; ?>
                    <!-- Alternar tema oscuro/claro en la barra superior (manejado por JS en app.init.js) -->
                    <li>
                        <a class="tooltipped nav-theme-toggle white-text" id="themeToggle" data-position="bottom"
                            data-tooltip="Cambiar tema">
                            <i class="material-icons" id="themeIcon">dark_mode</i>
                            <span class="hide-on-small-only" id="themeLabel">Modo Oscuro</span>
                        </a>
                    </li>
                    <!-- Reloj digital actualizado por JS (solo ícono en móvil) -->
                    <li><span id="clock" class="white-text"
                            style="font-size:0.8rem;padding-right:0.5rem;opacity:0.85;"><i class="material-icons left"
                                style="font-size:1rem;">schedule</i><span class="hide-on-small-only">Cargando...</span></span></li>
                    <!-- Campana de notificaciones con badge contador -->
                    <li>
                        <a class="tooltipped" data-position="bottom" data-tooltip="Notificaciones" id="notifBell"
                            style="cursor:pointer;position:relative;display:flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;">
                            <i class="material-icons">notifications</i>
                            <!-- Badge rojo con número de notificaciones no leídas -->
                            <span id="notifBadge" class="new badge red"
                                style="position:absolute;top:6px;right:2px;min-width:20px;height:20px;line-height:20px;font-size:0.6rem;padding:0 5px;border-radius:50%;pointer-events:none;">3</span>
                        </a>
                    </li>
                    <!-- Badge con el nombre del usuario (solo avatar en móvil) -->
                    <li><span class="badge indigo lighten-2 white-text"
                            style="margin-right:0.5rem;font-size:0.8rem;padding:0.25rem 0.6rem;display:flex;align-items:center;min-height:44px;"><i
                                class="material-icons left" style="font-size:1rem;">person</i><span class="hide-on-small-only"><?php echo htmlspecialchars($nombreUsuario); ?></span></span></li>
                </ul>
            </div>
        </nav>
    </header>

    <!-- ========== CONTENIDO PRINCIPAL ========== -->
    <main>
        <div class="container" style="padding-top:1.5rem;padding-bottom:2rem;max-width:1400px;width:95%;">
            <?php require $contentView; ?>
            <!-- Aquí se inyecta la vista específica de cada página mediante require -->
            <!-- $contentView es la ruta absoluta al archivo .php de la vista activa -->
        </div>
    </main>

    <!-- Botón flotante "Volver arriba" (visible al hacer scroll hacia abajo) -->
    <div id="backToTop" class="btn-floating indigo"
        style="position:fixed;bottom:2rem;right:2rem;z-index:999;display:none;">
        <i class="material-icons">keyboard_arrow_up</i>
    </div>

    <!-- ========== SCRIPTS GLOBALES ========== -->

    <!-- Materialize JS - Framework de componentes UI (modales, sidenav, tooltips, selects, etc.) -->
    <script src="Public/js/materialize.min.js"></script>

    <!-- jQuery DataTables - ordenamiento, paginación y búsqueda de tablas -->
    <script src="Public/js/jquery.dataTables.min.js"></script>
    <!-- Integración ligera de DataTables con Materialize y config por defecto -->
    <script src="Public/js/dataTables.materialize.js"></script>

    <!-- jQuery Validation Plugin (local): validación de formularios -->
    <script src="Public/js/jquery.validate.min.js"></script>
    <!-- jQuery Toast Plugin (local): notificaciones del sistema -->
    <script src="Public/js/jquery.toast.min.js"></script>

    <!-- Core: funciones compartidas en todas las páginas (namespace EIS, utilidades) -->
    <script src="Public/js/app.core.js"></script>
    <!-- AJAX: plantilla única para todas las peticiones de los módulos -->
    <script src="Public/js/app.ajax.js"></script>
    <!-- Regex: patrones generados desde regex_validations.json (fuente única) -->
    <script src="Public/js/regex_validations.js"></script>
    <!-- Validate: validación de formularios del lado del cliente (lado navegador) -->
    <script src="Public/js/app.validate.js"></script>
    <!-- Init: inicialización de componentes Materialize, reloj, tema oscuro/claro, animaciones -->
    <script src="Public/js/app.init.js"></script>
    <!-- Selects: barra de búsqueda en los menús desplegables (selects de Materialize) -->
    <script src="Public/js/app.selects.js"></script>
    <!-- Tables: punto de extensión genérico (la búsqueda/filtro/paginación la gestiona DataTables en cada módulo) -->
    <script src="Public/js/app.tables.js"></script>
    <!-- UI: notificaciones, botones de acción, reportes, tooltips -->
    <script src="Public/js/app.ui.js"></script>

    <!-- CSRF Token global para peticiones AJAX -->
    <script>
        window.EIS = window.EIS || {};
        window.EIS.csrfToken = '<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>';
        window.EIS.userId = '<?php echo $userId; ?>';
        $.ajaxSetup({
            beforeSend: function(xhr, settings) {
                if (settings.type === 'POST' || settings.type === 'post') {
                    if (typeof settings.data === 'string') {
                        settings.data += '&csrf_token=' + encodeURIComponent(window.EIS.csrfToken);
                    } else if (typeof settings.data === 'object' && settings.data !== null) {
                        settings.data.csrf_token = window.EIS.csrfToken;
                    }
                }
            }
        });
    </script>

    <!-- ========== SCRIPTS ESPECÍFICOS POR PÁGINA (CARGA CONDICIONAL) ========== -->
    <!-- Solo se cargan si la página actual coincide con el módulo correspondiente -->

    <!-- Módulo POS (Punto de Venta) -->
    <?php if ($pagina === 'ventas'): ?>
        <script src="Public/js/html2canvas.min.js"></script>
        <script src="Public/js/jspdf.umd.min.js"></script>
        <script src="Public/js/app.pos.js"></script>
    <?php endif; ?>

    <!-- Módulo Cyber (Control de estaciones) -->
    <?php if ($pagina === 'ciberControl'): ?>
        <script src="Public/js/app.cyber.js"></script>
    <?php endif; ?>

    <!-- Módulo Asesoría Legal -->
    <?php if ($pagina === 'asesorias'): ?>
        <script src="Public/js/app.legal.js"></script>
    <?php endif; ?>

    <!-- Módulo de Inventario -->
    <?php if ($pagina === 'inventario'): ?>
        <script src="Public/js/app.inventario.js"></script>
    <?php endif; ?>

    <!-- Módulo de Roles y Permisos -->
    <?php if ($pagina === 'roles'): ?>
        <script src="Public/js/app.roles.js"></script>
    <?php endif; ?>

    <!-- Módulo de Proveedores/Solicitudes -->
    <?php if ($pagina === 'proveedores'): ?>
        <script src="Public/js/app.proveedores.js"></script>
    <?php endif; ?>

    <!-- Módulo de Gestión de Proveedores -->
    <?php if ($pagina === 'proveedores-gestion'): ?>
        <script src="Public/js/app.proveedores-gestion.js"></script>
    <?php endif; ?>

    <!-- Módulo de Clientes -->
    <?php if ($pagina === 'clientes'): ?>
        <script src="Public/js/app.clientes.js"></script>
    <?php endif; ?>

    <!-- Módulo de Reportes -->
    <?php if ($pagina === 'reportes'): ?>
        <script src="Public/js/app.reportes.js"></script>
    <?php endif; ?>

    <!-- Módulo de Gestión de Activos -->
    <?php if ($pagina === 'activos'): ?>
        <script src="Public/js/app.activos.js"></script>
    <?php endif; ?>

    <!-- Módulo de Usuarios -->
    <?php if ($pagina === 'usuarios'): ?>
        <script src="Public/js/app.usuarios.js"></script>
    <?php endif; ?>

    <!-- Manual de usuario: generación directa del PDF (librerías locales) -->
    <?php if ($pagina === 'manual_usuario'): ?>
        <script src="Public/js/html2canvas.min.js"></script>
        <script src="Public/js/jspdf.umd.min.js"></script>
    <?php endif; ?>

    <!-- Global 403 handler for AJAX requests -->
    <script>
        $(document).ajaxError(function(event, jqxhr) {
            if (jqxhr.status === 403) {
                try {
                    var response = jqxhr.responseJSON;
                    var message = (response && response.error) ? response.error : 'No tienes permisos para realizar esta acción.';
                } catch (e) {
                    var message = 'No tienes permisos para realizar esta acción.';
                }
                if (typeof M !== 'undefined' && M.toast) {
                    M.toast({
                        html: '<i class="material-icons left">block</i>' + message,
                        classes: 'red darken-2'
                    });
                } else {
                    alert(message);
                }
            }
        });
    </script>

    <!-- Registrar Service Worker para funcionamiento offline (PWA) -->
    <script>
        // Verifico si el navegador soporta Service Workers
        if ('serviceWorker' in navigator) {
            // Registro el archivo sw.js para habilitar caché offline y funcionalidad PWA
            navigator.serviceWorker.register('sw.js');
        }
    </script>
</body>

</html>
