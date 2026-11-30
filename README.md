# EIS_Zona_Web_Lara — Sistema de Gestión Integral

## Descripción

**EIS System** es una aplicación web de gestión empresarial desarrollada en **PHP vanilla (8.x)** con **Materialize CSS** y **jQuery**. Utiliza una arquitectura **Front Controller** con enrutador OOP (clase `Router`), patrón **Singleton** para conexión PDO, y **MVC estricto** con controladores y modelos con namespace (PSR-4 vía Composer).

El flujo de datos es siempre el mismo, en ambas direcciones:

```
Vista → Controlador → Modelo → Base de datos → Modelo → Controlador → Vista
```

Las vistas son **presentación pura**: no instancian modelos, no abren conexiones PDO y no leen `$_GET`/`$_POST`/`$_SESSION` para lógica de negocio. Reciben variables ya preparadas por el controlador (render inicial) o piden datos por AJAX al controlador (actualizaciones dinámicas).

El sistema administra múltiples aspectos de un negocio: ventas (POS), inventario, proveedores, activos fijos y control de cybercafé, asesoría legal, usuarios, roles y permisos, dashboard con KPIs reales y reportes exportables. Cada módulo persiste sus datos en base de datos vía AJAX (JSON) —con **CRUD completo en la mayoría de ellos**— y validación de seguridad (CSRF, XSS, prepared statements). El frontend funciona sin conexión a Internet gracias a assets locales y un Service Worker (PWA).

---

## Estado Actual del Proyecto

> **Estado general: Funcional.** Todos los módulos están conectados a la base de datos MySQL (`zona_web_lara`) con modelo POO + controlador + vista dinámica + JS modular.

### Módulos Completos (con BD)
| Módulo | Vista | Modelo | Controlador | JS | Descripción |
|--------|-------|--------|-------------|----|-------------|
| **Login/Auth** | `login.php` | `Usuario` | `AuthController` | `app.core.js` | Login/logout, session hardening, CSRF |
| **Dashboard** | `dashboard.php` | `Dashboard` | `DashboardController` | `app.init.js`, `app.ui.js` | KPIs reales (ventas, stock crítico, sesiones cyber, solicitudes) |
| **Inventario** | `inventario.php` | `Inventario` | `InventarioController` | `app.inventario.js` | CRUD productos, KPIs, stock, búsqueda/filtros |
| **Ventas (POS)** | `ventas.php` | `Venta` | `VentaController` | `app.pos.js` | Carrito, catálogo, registro transaccional con cliente get-or-create, descuento de stock y generación de factura (PDF/imprimir) |
| **Clientes** | `clientes.php` | `Cliente` | `ClienteController` | `app.clientes.js` | CRUD clientes, get-or-create por cédula |
| **Proveedores (Órdenes)** | `proveedores.php` | `Proveedor` | `ProveedorController` | `app.proveedores.js` | Órdenes de abastecimiento |
| **Proveedores (Gestión)** | `proveedores-gestion.php` | `ProveedorGestion` | `ProveedorGestionController` | `app.proveedores-gestion.js` | CRUD proveedores |
| **Cyber Control** | `ciberControl.php` | `CiberControl` | `CiberController` | `app.cyber.js` | Estaciones, iniciar/finalizar sesiones, tarifas, CRUD de PCs |
| **Activos Fijos** | `activos.php` | `Activo` | `ActivoController` | `app.activos.js` | CRUD activos, tipos, KPIs, estado ciber |
| **Asesoría Legal** | `asesorias.php` | `Asesoria` | `AsesoriaController` | `app.legal.js` | Registro y consulta de asesorías, cliente get-or-create, KPIs |
| **Usuarios** | `usuarios.php` | `Usuario` | `UsuarioController` | `app.usuarios.js` | CRUD usuarios, estados y contraseñas |
| **Roles y Permisos** | `roles.php` | `Rol` | `RolController` | `app.roles.js` | CRUD roles/permisos |
| **Reportes** | `reportes.php` | `Reporte` | `ReporteController` | `app.reportes.js` | KPIs, consultas por rango y **exportación CSV/Excel/PDF** |

### Características transversales
- Autenticación con `session_regenerate_id` y `password_hash()`/`password_verify()` (Bcrypt)
- Token **CSRF** único por sesión (`bin2hex(random_bytes(32))`) verificado en todas las mutaciones (`Router::verifyCsrfToken`)
- Sanitización XSS (escapado en backend y en el render del frontend)
- **Prepared statements** con PDO (sin emulación) y **bindParam**
- **Paginación server-side** en los listados de mayor volumen (inventario, clientes, proveedores y órdenes, activos, asesorías y usuarios): el frontend pide `?pagina=<módulo>&action=dt` y `App\Core\DataTable` resuelve búsqueda, filtros de columna, orden y `LIMIT/OFFSET` en SQL; la acción `listar` se conserva para los select/POS que aún la consumen
- Validación backend estricta de tipos (`App\Core\Validator`) y helpers reutilizables (`App\Core\Model`)
- Registro de errores sin exponer detalles al usuario: `App\Core\Logger` escribe en `src/logs/errores.md` (errores de PHP, excepciones y fatales vía `index.php`)
- Barras de búsqueda en los menús desplegables (selects de Materialize) con filtro en tiempo real (`app.selects.js`); corregidas en v4.3 para que el menú ya no se cierre al hacer clic en la barra (bloqueo en fase de captura) ni el typeahead robe el foco (`keydown`/`keyup` con `stopPropagation`)
- Operaciones **transaccionales** (ventas, asesorías, sesiones cyber) con get-or-create centralizado de clientes
- Exportadores: **CSV**, **Excel (HTML)** y **PDF generado siempre en PHP con FPDF** (`Exporter` + `FpdfDocument`); el POS descarga la factura en PDF desde el servidor y el manual se exporta con el mismo motor
- Assets 100% locales, **Service Worker** (caché offline), **Manifest PWA** y página `offline.php`
- Tema oscuro/claro con persistencia en localStorage, reloj en tiempo real, notificaciones toast

---

## Estructura del Proyecto

```
eis_zona_web_lara/
├── src/                              # Raíz de la aplicación
│   ├── index.php                     # Front Controller (punto de entrada)
│   ├── .htaccess                     # Reglas de reescritura Apache (URLs limpias)
│   ├── manifest.json                 # Manifiesto PWA
│   ├── sw.js                         # Service Worker (caché offline)
│   ├── offline.php                   # Página de fallo offline
│   ├── Config/
│   │   └── database.php              # Conexión PDO (legacy, usada por crud_*.php)
│   ├── cli/
│   │   └── create_user.php           # Script CLI para crear usuarios
│   ├── app/
│   │   ├── core/
│   │   │   ├── Database.php          # Conexión PDO Singleton (env vars con fallback local)
│   │   │   ├── Model.php             # Clase base abstracta con helpers de validación
│   │   │   ├── router.php            # Enrutador OOP (Front Controller)
│   │   │   ├── Validator.php         # Coerción estricta de tipos
│   │   │   ├── ValidationException.php # Excepción de validación con errores por campo
│   │   │   ├── Reglas.php            # Reglas de validación por módulo/campo
│   │   │   ├── RegexRules.php        # Reglas regex compartidas
│   │   │   ├── Permisos.php          # Catálogo y comprobación de permisos por rol
│   │   │   ├── DataTable.php         # Paginación/búsqueda/orden server-side para DataTables
│   │   │   ├── LoginThrottle.php     # Limitación de intentos de login
│   │   │   ├── Logger.php            # Registro de errores en src/logs/errores.md
│   │   │   ├── Exporter.php          # Exportación CSV / Excel / PDF
│   │   │   ├── FpdfDocument.php      # Base de todos los PDF (FPDF): cabecera, pie, tablas
│   │   │   ├── ReportePdf.php        # PDF de reportes estratégicos
│   │   │   ├── FacturaPdf.php        # PDF de facturas del POS
│   │   │   └── ManualPdf.php         # PDF del manual de usuario
│   │   ├── Controllers/              # 15 controladores (Base + 14 de módulo)
│   │   │   ├── BaseController.php            # Base: index(), seguro(), helpers JSON/CSRF
│   │   │   ├── AuthController.php            # Login/logout
│   │   │   ├── ClienteController.php         # CRUD clientes
│   │   │   ├── InventarioController.php      # CRUD inventario
│   │   │   ├── VentaController.php           # POS: productos, clientes, registrar venta, factura
│   │   │   ├── RolController.php             # Roles y permisos
│   │   │   ├── ProveedorController.php       # Órdenes de abastecimiento
│   │   │   ├── ProveedorGestionController.php # Gestión de proveedores
│   │   │   ├── AsesoriaController.php        # Asesoría legal
│   │   │   ├── CiberController.php           # Control de cybercafé
│   │   │   ├── ActivoController.php          # Activos fijos
│   │   │   ├── DashboardController.php       # KPIs del panel
│   │   │   ├── ReporteController.php         # Reportes y exportación
│   │   │   ├── ManualController.php          # Exportación del manual a PDF
│   │   │   └── UsuarioController.php         # CRUD de usuarios
│   │   ├── Models/
│   │   │   ├── Usuario.php, Cliente.php, Inventario.php, Venta.php
│   │   │   ├── Proveedor.php, ProveedorGestion.php, Rol.php
│   │   │   ├── Asesoria.php, Activo.php, CiberControl.php
│   │   │   ├── Dashboard.php, Reporte.php
│   │   │   ├── CiberModel.php       # Modelo legacy de cybercafé
│   │   │   ├── crud_users.php       # CRUD legacy procedural
│   │   │   └── crud_asesorias.php   # CRUD legacy procedural
│   │   ├── template/
│   │   │   └── layout.php           # Layout maestro (sidebar 12 rutas)
│   │   └── Views/                    # 16 vistas (presentación pura, sin acceso a BD)
│   │       ├── login.php, menu.php, acceso_denegado.php
│   │       ├── dashboard.php, inventario.php, ventas.php
│   │       ├── clientes.php, proveedores.php, proveedores-gestion.php
│   │       ├── ciberControl.php, reportes.php, activos.php
│   │       ├── asesorias.php, usuarios.php, roles.php, manual_usuario.php
│   ├── Database/
│   │   ├── estructura.sql            # Esquema BD (21 tablas)
│   │   ├── seed_data.sql             # Datos de prueba
│   │   ├── seed_data_masivo.sql      # Datos masivos de prueba
│   │   ├── reportes_ejemplo.sql      # Consultas de ejemplo
│   │   └── usuario dev.txt           # Credenciales de usuario dev
│   └── Public/
│       ├── css/                      # styles, login, materialize, material-icons, dataTables.materialize (local)
│       ├── js/                       # jQuery, Materialize, DataTables y módulos app.*.js (sin generadores de PDF en cliente)
│       └── fonts/                    # MaterialIcons-Regular.ttf (local)
├── docs/                             # Documentación del proyecto
├── vendor/                           # Autoloader de Composer
└── composer.json                     # PSR-4: "App\\": "src/app/"
```

---

## Tecnologías Utilizadas

### Backend
- **PHP 8.x** — Lenguaje principal (tipado estricto, `match`, arrow functions, `readonly`)
- **PDO (PHP Data Objects)** — Abstracción de BD con prepared statements reales
- **MySQL / MariaDB** — Sistema de gestión de BD (motor InnoDB)
- **Composer** — Autocargador de clases PSR-4

### Frontend
- **Materialize CSS 1.0.0** — Framework Material Design (local)
- **jQuery 3.7.1** — Manipulación DOM y AJAX (local)
- **jQuery DataTables 1.13.8** — Ordenamiento, paginación y búsqueda de tablas (local)
- **jQuery Validation 1.21.0** — Validación de formularios en el navegador (local)
- **jQuery Toast 1.3.2** — Notificaciones no intrusivas (local)
- **Material Icons** — Iconografía (local)
- **HTML5 / CSS3** — Variables CSS, Flexbox, Grid, tema oscuro/claro
- **Service Worker + PWA** — Caché offline, `manifest.json`, `offline.php`

---

## Módulos del Sistema

| Módulo | Vista | Estado |
|--------|-------|--------|
| Login / Autenticación | `login.php` | ✅ Funcional con BD |
| Dashboard | `dashboard.php` | ✅ Funcional con BD (KPIs reales) |
| Inventario | `inventario.php` | ✅ Funcional con BD |
| Punto de Venta (POS) | `ventas.php` | ✅ Funcional con BD (ventas transaccionales) |
| Clientes | `clientes.php` | ✅ Funcional con BD |
| Proveedores (Órdenes) | `proveedores.php` | ✅ Funcional con BD |
| Proveedores (Gestión) | `proveedores-gestion.php` | ✅ Funcional con BD |
| Control de Cybercafé | `ciberControl.php` | ✅ Funcional con BD (sesiones) |
| Activos Fijos | `activos.php` | ✅ Funcional con BD |
| Asesoría Legal | `asesorias.php` | ✅ Funcional con BD |
| Usuarios | `usuarios.php` | ✅ Funcional con BD |
| Roles y Permisos | `roles.php` | ✅ Funcional con BD |
| Reportes | `reportes.php` | ✅ Funcional con BD + exportación |

---

## Instalación y Configuración

### Requisitos
- PHP 8.0 o superior (probado en 8.3)
- MySQL 8.0+ / MariaDB 10.3+
- Servidor web (Apache/Nginx/XAMPP/WAMP/Laragon)
- Composer (para el autoloader)

### Pasos

1. **Instalar dependencias (autoloader)**
   ```bash
   composer install
   ```

2. **Configurar la base de datos**

   La conexión principal usa `src/app/core/Database.php` (Singleton PDO) y lee variables de entorno con fallback local:

   - `DB_HOST` (default `localhost`)
   - `DB_NAME` (default `zona_web_lara`)
   - `DB_USER` (default `root`)
   - `DB_PASS` (default vacío)

   Para Docker/entornos distintos, define esas variables. `src/Config/database.php` se mantiene como configuración legacy para componentes antiguos.

3. **Crear la base de datos**
   ```bash
   mysql -u root -p < src/Database/estructura.sql
   mysql -u root -p < src/Database/seed_data.sql
   ```

4. **Crear un usuario administrador (CLI)** — este script crea un usuario con contraseña cifrada en Bcrypt y comprueba duplicados:
   ```bash
   # Usuario admin con contraseña 1234
   php src/cli/create_user.php --username=admin --password=1234 --nombre="Administrador" --apellido="Sistema" --email=admin@ejemplo.com
   ```
   > El script ignora la longitud mínima de contraseña (a diferencia del login web), por lo que `1234` funciona.

5. **Configurar el servidor web** — el documento raíz del virtual host debe apuntar a `src/`.

6. **Acceder a la aplicación**
   ```
   URL: http://localhost/eis_zona_web_lara/src/
   Usuario: admin
   Contraseña: 1234
   ```

---

## Arquitectura

### Flujo de una petición

```
Navegador → src/.htaccess → src/index.php → App\Core\Router->handle()
                                                    │
                                       session_start (si hace falta)
                                       genera token CSRF (una vez por sesión)
                                                    │
                                       resolvePagina()  (regex ant path-traversal)
                                                    │
                          ┌─────────────────────────┼───────────────────────────┐
                          ▼                         ▼                           ▼
                   Control de acceso           Despacho AJAX                Render vista
              ¿logged_in? ¿página pública?   (?pagina=X&action=Y)     publica (login) o
                          │                         │                 protegida (layout)
                          ▼                         ▼                         │
                    redirect(login)      match(action) → método               ▼
                     o continúa          del controlador → modelo    Controller->index()
                                         → BD → controlador → JSON  → modelo → BD → modelo
                                                                             │
                                                                             ▼
                                                                   extract($datos)
                                                                   require layout.php
                                                                   (incluye $contentView)
```

Ambas ramas respetan el mismo ciclo: la vista nunca habla con la base de datos. En el render inicial el `Router` invoca `index()` del controlador para obtener los datos y los inyecta como variables locales; en AJAX el controlador responde JSON y el JS de la vista actualiza el DOM.

### Enrutador (`src/app/core/router.php` — clase OOP)
- Clase `Router` en namespace `App\Core`, método `handle()`
- Inicia la sesión y genera/reutiliza un token **CSRF** por sesión
- `resolvePagina()` valida el nombre de la página con regex `^[a-zA-Z0-9_-]+$` (anti path-traversal)
- Tabla `CONTROLLERS` mapea `pagina => controlador`; las peticiones con `?action=` se despachan al `handle()` de cada controlador
- `PUBLIC_PAGES = ['login', 'login_validate']`: `login` es la vista pública y `login_validate` solo recibe el `POST` del formulario, que despacha a `AuthController::login()`; el resto de páginas requiere `logged_in`
- Para el render inicial, `Router::datosControlador()` instancia el controlador de la página y llama a `index()`; `renderVista()`/`renderLayout()` exponen el array devuelto con `extract(..., EXTR_SKIP)`
- `login_validate.php` fue eliminado: ya no existe una vista para esa ruta
- `Router::verifyCsrfToken()` compara el token recibido con el de sesión usando `hash_equals`
- Manejo 404 con `http_response_code(404)`

### Controladores (`App\Controllers`)
- Todos heredan de `App\Controllers\BaseController`, que aporta `index(): array` (datos para el render inicial) y `seguro(callable, mixed)` (captura de errores con `Logger::error`)
- Cada módulo expone un endpoint JSON vía `handle()` que despacha `match ($action)` a métodos privados
- `index()` prepara los datos de la vista (KPIs, catálogos, filas iniciales) llamando al modelo; nunca imprime HTML
- Las mutaciones (crear/actualizar/eliminar/estado/finalizar/iniciar/registrar) verifican **CSRF** y método `POST`
- Capturan `\Throwable` (y excepciones específicas como `\PDOException`, `\InvalidArgumentException`) devolviendo JSON `{success, data?, error?, message?}`
- Filtro de error de FK en `ActivoController` para mensajes amigables

### Vistas (`App\Views`)
- **Presentación pura:** no contienen `new Modelo(...)`, `new PDO`, `prepare()`, `query()` ni `exec()`
- No usan `$_GET`/`$_POST`/`$_SESSION` para lógica de negocio; reciben `$datos` ya calculados por el controlador
- Las actualizaciones dinámicas se hacen con **jQuery AJAX** (`EIS.ajax`, `?pagina=X&action=Y`), que vuelve a recorrer Vista → Controlador → Modelo → BD → Controlador → JSON → Vista
- `layout.php` solo recibe contexto de presentación y autorización (`$csrfToken`, `$userId`, `$nombreUsuario`, `$permisosUsuario`, `$paginasPermitidas`, `$puede`)

### Modelos (`App\Models`)
- Heredan de `App\Core\Model` (conexión PDO por Singleton en `$this->db`)
- Helpers de validación: `sanitizeString`, `sanitizeInt`, `sanitizeFloat`, `validateNotEmpty`, `validateMinLength`, `validatePattern`, `validatePositive`, `validateGreaterOrEqual`, `validateEmail`, `existeEnTabla`
- Uso de `bindParam` en todas las consultas (seguro)
- Operaciones transaccionales: `Venta::registrarVenta`, `Asesoria::crear`, `CiberControl::iniciarSesion`
- Cliente **get-or-create** centralizado en `Cliente::obtenerOCrearPorCedula()`

### Validación estricta (`App\Core\Validator`)
- Coerción centralizada de tipos: texto, entero, decimal, fecha, enum, email y booleano
- Rechaza valores fuera de rango/enum y control characters (`rechazarControl`)
- Integrada en los controladores para sanear la entrada antes de delegar en el modelo

### Exportación de Reportes (`App\Core\Exporter` + FPDF)
- `Exporter::csv()`, `excel()` y `pdf()` convierten `{columnas, filas}` en descargas
- `FpdfDocument` centraliza cabecera, pie, tablas y conversión UTF-8 para **todos** los PDF; `ReportePdf`, `FacturaPdf` y `ManualPdf` lo extienden
- Las tablas calculan el número de líneas de cada celda antes de dibujar la fila, evitando el texto superpuesto; la cabecera se repite automáticamente en cada página
- `ReporteController::exportar` valida CSRF, rango de fechas y formato permitido

### JavaScript Modular
- **`app.core.js`** — namespace `EIS`, `debounce`, `EIS.toast` (jQuery Toast con respaldo Materialize), `escHtml` (XSS), `EIS.formSelect` (re-inicialización de selects evitando el bug de doble `formSelect`) y la familia de helpers de **DataTables**: `EIS.datatable`, `EIS.datatableRefresh`, `EIS.datatableWireSearch`, `EIS.datatableWireColumnFilter`, `EIS.datatableDestroy`
- **`app.ajax.js`** — plantilla única de peticiones AJAX: `EIS.ajax`, `EIS.ajax.get`, `EIS.ajax.post` y `EIS.ajax.form`. Centraliza `dataType: 'json'`, la serialización de formularios, los toasts de éxito, el manejo de errores de red/HTTP y el pintado de `fieldErrors` del servidor (tanto en respuestas 200 como en HTTP 4xx/5xx)
- **`app.validate.js`** — validación de formularios con **jQuery Validation** como motor principal y respaldo propio; las reglas se generan desde los atributos HTML5 (`required`, `minlength`, `maxlength`, `min`, `max`, `type`, `pattern`) y desde `data-validate`, reutilizando `regex_validations.json` como fuente única mediante la regla puente `eisRegla`. Incluye mensajes en español, resaltado Materialize, bloqueo de envíos inválidos y protección contra doble clic
- **`jquery.validate.min.js`** + **`jquery.toast.min.js`** + **`jquery.toast.min.css`** + **`forms.eis.css`** — plugins locales de validación y notificaciones, con estilos de error y toast adaptados a los temas claro/oscuro
- **`app.init.js`** — inicia Materialize, reloj, tema oscuro/claro
- **`app.selects.js`** — barra de búsqueda en los menús desplegables (selects) de Materialize con filtro en tiempo real; expone `EIS.habilitarBusquedaEnSelects()` y `EIS.activarBusquedaEnSelect(selector, placeholder)` para selects regenerados dinámicamente (p. ej. el de clientes del POS). Incluye las correcciones v4.3: un bloqueador en **fase de captura** sobre `document` (Materialize 1.0.0 cierra el menú con un handler de `click` en `document.body` en captura, por lo que `stopPropagation` en burbuja no bastaba) y el bloqueo del typeahead (`keydown`/`keyup` con `stopPropagation` en el input), además de `restablecerBusqueda()` al abrir cada menú
- **`app.tables.js`** — punto de extensión genérico; la búsqueda, filtro y paginación ya las gestiona **DataTables** en cada módulo (se mantiene sin handlers manuales para evitar conflictos)
- **`app.ui.js`** — notificaciones, botones, tooltips
- **`jquery.dataTables.min.js`** + **`dataTables.materialize.js`** + **`dataTables.materialize.css`** — motor DataTables (local), integración con tema Materialize oscuro/claro y configuración por defecto (lenguaje español, `pageLength` 10)
- **`app.inventario.js`**, **`app.roles.js`**, **`app.clientes.js`**, **`app.proveedores.js`**, **`app.proveedores-gestion.js`**, **`app.activos.js`**, **`app.legal.js`**, **`app.pos.js`**, **`app.cyber.js`**, **`app.reportes.js`**, **`app.usuarios.js`** — CRUD/acciones AJAX por módulo; cada uno conecta su barra de búsqueda/filtros existente a la instancia de DataTables correspondiente
- **DataTables transversal** — las tablas principales de Inventario, Clientes, Activos, Roles, Usuarios, Proveedores (órdenes y gestión), Asesorías, Reportes (tabla dinámica), Cyber (historial) y Dashboard usan `EIS.datatable()`; los re-render por AJAX se sincronizan con `EIS.datatableRefresh()`
- **CSRF automático** — el layout inyecta `window.EIS.csrfToken` y `$.ajaxSetup` lo agrega a cada POST

### Offline / PWA
- Assets locales (sin CDNs)
- Service Worker (`sw.js`) con estrategia **Stale-While-Revalidate** y caché versionada (`CACHE_NAME = 'eis-cache-v23'`)
- Página offline (`offline.php`) y manifiesto (`manifest.json`)
- Al corregir un JS/CSS servido por el SW hay que subir `CACHE_NAME` para que el navegador reemplace el SW y no sirva assets obsoletos

---

## Base de Datos

Esquema en `src/Database/estructura.sql` con **21 tablas** InnoDB:

`roles, permisos, categoria, clientes, cliente_asesoria, proveedores, status_seguimiento, tipo_asesoria, tarifas, tipo_activo, rol_usuarios, usuarios, permisos_rol, productos, orden_de_venta, lineas_venta, orden_abastecimiento, lineas_abastecimiento, asesoria, activos, sesion_ciber`

> **Nota:** `orden_de_venta.activo` forma parte del esquema base (`estructura.sql`) y de la migración de borrado lógico (`migracion_borrado_logico.sql`) para instalaciones existentes. Esto evita errores al consultar/generar facturas en BD actualizadas.

> **Nota v4.1:** La tabla `roles` ahora incluye las columnas `descripcion` (VARCHAR 500) y `created_at` (TIMESTAMP). Para instalaciones existentes, aplicar el siguiente `ALTER TABLE` (o reimportar `estructura.sql` + `seed_data.sql`):
> ```sql
> ALTER TABLE roles
>   ADD COLUMN descripcion VARCHAR(500) DEFAULT NULL AFTER nombre_rol,
>   ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER descripcion;
> ```

---

## Documentación Disponible

### `docs/Documentacion/`
- **`DOCUMENTACION_COMPLETA.md`** — Documentación completa para NotebookLM
- **`DOCUMENTACION.md`** — Documentación técnica detallada del código fuente
- **`DOCUMENTACION_JQUERY.md`** — Integración de jQuery + Materialize
- **`routing-system.md`**, **`Enrutado del proyecto.md`**, **`Mapa navegacional.md`** — Enrutamiento y navegación
- **`Modulo de Inventario.md`**, **`MANUAL_INVENTARIO.md`**, **`DOCUMENTACION_MODELO_INVENTARIO.md`** — Inventario y modelos
- **`ANALISIS_TECNICO.md`**, **`Base de datos.md`**, **`Documentación App para estudiar.md`**

### `docs/Fases del diseño de la base de datos/`
Diseño conceptual, lógico y físico de la base de datos, ER y diagrama de clases.

### Otros
- **`EXPLICACION_LINEA_POR_LINEA.md`** — Explicación línea por línea del núcleo (index, Database, Model, Router, Auth, CLI, layout, login, offline)
- **`PROMPT_CONTINUACION.md`** — Prompt de continuación con el estado actual y pendientes
- **`docs/VARIABLES_GLOBALES.md`**, planes de formación, planificación (RUP/Gantt, diseño-desarrollo, pruebas-instalación)

---

## Problemas Conocidos

1. **Configuración sin `.env`** — Las credenciales de BD están como constantes en `Database.php` y `Config/database.php` (duplicadas en dos archivos)
2. **Modelos legacy** — `CiberModel.php` y los `crud_*.php` coexisten con los modernos (`CiberControl.php`, modelos POO); se mantienen por compatibilidad
3. **Rama de desarrollo** — El trabajo activo está en la rama `Carlos` (sincronizada con `origin/Carlos`)

---

## Próximos Pasos Recomendados

- [x] Conectar Dashboard a consultas SQL reales
- [x] Persistir ventas del POS en BD (transaccional con descuento de stock)
- [x] Persistir sesiones del cybercafé en BD (iniciar/finalizar)
- [x] CRUD de activos fijos con BD
- [x] Reportes reales con exportación CSV/Excel/PDF
- [x] Integrar jQuery DataTables en todas las tablas principales
- [x] Módulo de Usuarios con controlador propio (`UsuarioController`) y manejo global de errores vía `Logger`
- [x] Barras de búsqueda en los selects con placeholder personalizado (p. ej. clientes del POS)
- [x] Corregir las barras de búsqueda de los selects (v4.3): menú ya no se cierra al hacer clic en la barra (bloqueo en fase de captura sobre `document`) y el typeahead ya no roba el foco; versionado de caché del Service Worker (`eis-cache-v5`)
- [ ] Mover credenciales de BD a variables de entorno (`.env`)
- [ ] Unificar modelos legacy (`CiberModel`, `crud_*`) con los POO modernos
- [ ] Middleware de autenticación/CSRF como capa separada
- [ ] URLs limpias (`/nombre` en lugar de `?pagina=nombre`)

---

## Estadísticas del Proyecto

| Métrica | Valor |
|---------|-------|
| Controladores | 15 (BaseController + 14 módulos) |
| Modelos | 15 (12 POO + 3 legacy) |
| Vistas | 16 |
| Core OOP | 16 (Database, Model, Router, Validator, ValidationException, Reglas, RegexRules, Permisos, DataTable, LoginThrottle, Logger, Exporter, FpdfDocument, ReportePdf, FacturaPdf, ManualPdf) |
| Archivos JS | 25 (18 módulos `app*.js` + 7 librerías/integración) |
| Archivos CSS | 8 |
| Archivos SQL | 8 (estructura + 4 migraciones + 3 seeds/ejemplos) |
| Tablas en BD | 21 |
| Módulos del sistema | 13 |
| Dependencias CDN | 0 (100% local) |
| Exportadores | CSV, Excel y PDF (FPDF en PHP); reportes, factura del POS y manual usan el mismo motor |

---

## Autor

**Carlos Páez Guerra**
Email: carlospaezguerra@gmail.com

---

## Historial de Versiones

| Versión | Fecha | Descripción |
|---------|-------|-------------|
| 4.6 | Nov 2026 | **Todos los PDF se generan en PHP con FPDF**: se eliminó el generador casero `PdfBuilder` y las librerías de cliente `jsPDF`/`html2canvas`. Reportes, factura del POS y manual usan `FpdfDocument` como base común, con tablas que calculan la altura de cada fila (sin texto superpuesto), encabezado repetido por página, resumen ejecutivo, cebra y paginación. El manual se maqueta desde su propio HTML y la factura se descarga desde el servidor con CSRF |
| 4.5 | Nov 2026 | **MVC estricto**: el `Router` es el único punto de entrada y llama a `index()` de cada controlador para preparar los datos de la vista; las vistas dejaron de instanciar modelos y de acceder a PDO/`$_GET`/`$_POST`/`$_SESSION`. Se añadieron `BaseController::index()` y `BaseController::seguro()`, `Router::datosControlador()`/`renderVista()`/`renderLayout()` con `extract(EXTR_SKIP)`, y `calcularKpis()` unificado en `ProveedorController` y `UsuarioController`. Se eliminó la vista `login_validate.php` (el POST se despacha a `AuthController::login()`), se corrigió `CiberController::iniciar()` y se bloquearon por HTTP las capas internas (`src/.htaccess` y vhost de Docker). Las actualizaciones dinámicas siguen usando **jQuery AJAX** (`EIS.ajax`, `?pagina=X&action=Y`) |
| 4.4 | Nov 2026 | Integración de **jQuery Validation 1.21.0** y **jQuery Toast 1.3.2** (locales) en todos los formularios del sistema: reglas generadas desde HTML5 y `data-validate`, reutilizando `regex_validations.json` como fuente única mediante la regla puente `eisRegla`; mensajes en español, resaltado Materialize, panel de errores y notificaciones toast con soporte de tema claro/oscuro. Se añadieron los assets `jquery.validate.min.js`, `jquery.toast.min.js`, `jquery.toast.min.css` y `forms.eis.css`, y se actualizó el Service Worker a `eis-cache-v9` |
| 4.3 | Sep 2026 | Corrección de dos bugs en la **barra de búsqueda de selects** de Materialize (`app.selects.js`): Materialize 1.0.0 cerraba el menú al hacer clic en la barra porque su handler de cierre está en `document.body` en **fase de captura** (fix: bloqueador en captura sobre `document` con `stopPropagation` para `click`/`touchend` dentro de `.eis-select-search`) y el typeahead (`_handleDropdownKeydown`) robaba el foco al escribir (fix: `keydown`/`keyup` con `stopPropagation` en el input, con `restablecerBusqueda()` al abrir el menú). **Versionado de caché del Service Worker**: `sw.js` pasó a `eis-cache-v5` (Stale-While-Revalidate); subir `CACHE_NAME` obliga a reemplazar el SW y deja de servirse el script obsoleto. Verificado el selector de clientes del POS (`EIS.activarBusquedaEnSelect('#posClienteSelect', ...)`) |
| 4.2 | Sep 2026 | Módulo **Usuarios** con controlador propio (`UsuarioController` + `app.usuarios.js`), **manejo global de errores** en `index.php` con `App\Core\Logger` (registro en `src/logs/errores.md`, respuesta genérica al usuario), **`Validator`** de coerción estricta de tipos, barras de búsqueda en selects de Materialize (`EIS.habilitarBusquedaEnSelects`, `EIS.activarBusquedaEnSelect`), pulido visual general y corrección del render de reportes/clientes del POS |
| 4.1 | Sep 2026 | Integración de **jQuery DataTables** (local) en todas las tablas principales (ordenamiento, paginación y búsqueda): Inventario, Clientes, Activos, Roles, Usuarios, Proveedores, Asesorías, Reportes, Cyber historial y Dashboard; helpers `EIS.datatable*` en `app.core.js` y tema Materialize oscuro/claro; corrección de 7 bugs de funcionalidad: eliminación de handlers demo en `app.ui.js` (reportes y `.btn-nuevo`), campos `direccion`/`telefono` opcionales en clientes, checkbox `activa` corregido con `isset()` en activos, `asignarRolAUsuario()` resuelve `rol_usuarios.id`, soporte completo de `descripcion`/`created_at` en roles, e INSERT corregido de `cliente_asesoria` |
| 4.x | Ago 2026 | Dashboard y Reportes conectados a datos reales con exportación (CSV/Excel y PDF vía `Exporter`); registro de clientes en POS; CRUD de Activos; CiberControl con sesiones iniciar/finalizar y CRUD de PCs |
| 3.3 | Jul 2026 | Validación backend completa: helpers reutilizables, existence checks, coherencia de datos |
| 3.2 | Jul 2026 | Seguridad: CSRF, XSS, session hardening, módulos Clientes y ProveedorGestion |
| 3.1 | 2026 | Migración a OOP: Router, Database Singleton, Model abstracto; módulos Usuarios, Roles, Proveedores |
| 3.0 | 2026 | Módulo de Inventario completo con MVC+AJAX |
| 2.x | 2026 | JS modular, assets locales, Service Worker, PWA, offline |
| 1.x | 2024 | Versión inicial — UI Prototype procedural |

---

**Última actualización**: Noviembre 2026
**Estado**: En desarrollo activo (rama `Carlos`). Módulos funcionales con **MVC estricto** + AJAX + BD + DataTables. Base actual: 14 controladores (Base + 13 módulos), 15 modelos (12 POO + 3 legacy), 13 archivos core, validación centralizada (`Validator`/`Reglas`/`RegexRules`), permisos y paginación server-side (`DataTable`). POS con factura PDF/imprimible; exportes de reportes en CSV/Excel/PDF. Service Worker en caché `eis-cache-v23`.
