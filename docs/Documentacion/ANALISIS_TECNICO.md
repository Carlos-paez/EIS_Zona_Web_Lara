# ANÁLISIS TÉCNICO — EIS System (Zona Web Lara)

**Arquitectura:** MVC con POO, Router OOP (Front Controller), Database Singleton, PDO estricto  
**Base de datos:** MySQL 8+ (InnoDB, utf8mb4) — `zona_web_lara`, 21 tablas  
**Frontend:** Materialize CSS 1.0.0 + jQuery 3.7.1 + JS modular  
**Namespace:** `App\Core`, `App\Models`, `App\Controllers` (PSR-4)  
**Seguridad:** CSRF tokens, XSS sanitización, session hardening, validación backend, prepared statements  
**Estado:** Nov 2026 — Módulos funcionales con BD (MVC + AJAX). POS con factura PDF/imprimir; SW `eis-cache-v23`.

---

## Índice de Módulos

1. [Arquitectura General](#1-arquitectura-general)
2. [Módulo de Autenticación](#2-módulo-de-autenticación)
3. [Módulo Dashboard](#3-módulo-dashboard)
4. [Módulo Inventario](#4-módulo-inventario)
5. [Módulo Ventas (POS)](#5-módulo-ventas-pos)
6. [Módulo Clientes](#6-módulo-clientes)
7. [Módulo Proveedores / Ordenes](#7-módulo-proveedores--ordenes)
8. [Módulo Reportes](#8-módulo-reportes)
9. [Módulo Activos Fijos](#9-módulo-activos-fijos)
10. [Módulo Cybercafé](#10-módulo-cybercafé)
11. [Módulo Asesoría Legal](#11-módulo-asesoría-legal)
12. [Módulo Usuarios](#12-módulo-usuarios)
13. [Módulo Roles y Permisos](#13-módulo-roles-y-permisos)

---

## 1. Arquitectura General

### 1.1 Estructura de Directorios

```
eis_zona_web_lara/
├── composer.json                        # PSR-4 autoloading ("App\\": "src/app/")
├── src/                                 # Document root
│   ├── .htaccess                        # Apache Rewrite Rules
│   ├── index.php                        # Front Controller (autoloader + Router OOP)
│   ├── manifest.json                    # Manifiesto PWA
│   ├── sw.js                            # Service Worker
│   ├── offline.php                      # Página offline fallback
│   ├── Config/
│   │   └── database.php                 # Conexión PDO (legacy)
│   ├── cli/
│   │   └── create_user.php              # Script CLI para crear usuarios
│   ├── Database/
│   │   ├── estructura.sql               # Esquema completo (21 tablas)
│   │   ├── seed_data.sql                # Datos de prueba
│   │   ├── seed_data_masivo.sql         # Datos masivos de prueba
│   │   └── reportes_ejemplo.sql         # Consultas de ejemplo
│   ├── app/
│   │   ├── core/
│   │   │   ├── Database.php             # Conexión PDO Singleton (env vars + fallback)
│   │   │   ├── Model.php                # Clase base abstracta con helpers
│   │   │   ├── router.php               # Enrutador OOP (Front Controller)
│   │   │   ├── Validator.php            # Validación/coerción estricta
│   │   │   ├── ValidationException.php  # Errores de validación por campo
│   │   │   ├── Reglas.php / RegexRules.php
│   │   │   ├── Permisos.php / LoginThrottle.php
│   │   │   ├── DataTable.php            # Server-side DataTables
│   │   │   ├── Logger.php               # Registro de errores en src/logs/errores.md
│   │   │   ├── Exporter.php             # Exportación CSV/Excel/PDF
│   │   │   ├── FpdfDocument.php         # Base FPDF común (cabecera, pie, tablas, paginación)
│   │   │   ├── ReportePdf.php           # PDF de reportes
│   │   │   ├── FacturaPdf.php           # Factura del POS
│   │   │   └── ManualPdf.php            # Manual de usuario
│   │   ├── Controllers/                 # 14 controladores (Base + 13 módulos)
│   │   │   ├── BaseController.php           # Base común
│   │   │   ├── AuthController.php           # Login/logout
│   │   │   ├── UsuarioController.php        # CRUD usuarios, estados, password
│   │   │   ├── ClienteController.php        # CRUD clientes
│   │   │   ├── InventarioController.php     # CRUD inventario
│   │   │   ├── VentaController.php          # POS + factura
│   │   │   ├── RolController.php            # Roles/permisos
│   │   │   ├── ProveedorController.php      # Ordenes de abastecimiento
│   │   │   ├── ProveedorGestionController.php # Gestión de proveedores
│   │   │   ├── AsesoriaController.php       # Asesoría legal
│   │   │   ├── CiberController.php          # Cybercafé
│   │   │   ├── ActivoController.php         # Activos
│   │   │   ├── DashboardController.php      # KPIs
│   │   │   └── ReporteController.php        # Reportes/exportación
│   │   ├── Models/                     # 12 POO + 3 legacy
│   │   ├── template/
│   │   │   └── layout.php               # Layout maestro (12 módulos)
│   │   └── Views/                       # 16 vistas (incluye acceso_denegado, manual_usuario)
│   └── Public/
│       ├── css/                        # styles, login, materialize, material-icons (locales)
│       ├── js/                         # jquery + materialize + DataTables + 18 módulos app.*.js
│       └── fonts/                      # MaterialIcons-Regular.ttf (local)
├── docs/                               # Documentación detallada
└── vendor/                             # Composer dependencies
```

### 1.2 Patrón MVC

| Capa | Ubicación | Responsabilidad |
|------|-----------|-----------------|
| **Model** | `src/app/Models/*.php` | Lógica de negocio, acceso a datos con PDO prepared statements, validación con helpers reutilizables |
| **View** | `src/app/Views/*.php` | Presentación HTML, datos del modelo |
| **Controller** | `src/app/Controllers/*.php` (14, Base + 13 módulos) | Orquestación: recibe request AJAX, valida, llama a modelos, retorna JSON |
| **Core** | `src/app/core/` (Database, Model, **Validator**, **Logger**, Router, Exporter, FpdfDocument, ReportePdf, FacturaPdf, ManualPdf) | Conexión Singleton, clase base + reglas de validación, registro de errores, enrutamiento con CSRF, exportación y PDF con FPDF |
| **Config** | `src/Config/database.php` | Conexión PDO legacy |

### 1.3 Principios PDO Estricto

```
PDO::ATTR_ERRMODE            → PDO::ERRMODE_EXCEPTION
PDO::ATTR_DEFAULT_FETCH_MODE → PDO::FETCH_ASSOC
PDO::ATTR_EMULATE_PREPARES   → false  (prepared statements reales)
```

- Toda consulta parametrizada usa `prepare()` + `execute()` / `bindParam()` con placeholders `?`
- Transacciones multi-tabla con `beginTransaction()`, `commit()`, `rollback()` (ventas, asesorías, cyber)
- Excepciones PDO capturadas para manejo centralizado de errores

### 1.4 Flujo de Trabajo Global (Request → Response)

```
Navegador → .htaccess → index.php → new Router() → Router::handle()
    → session_start (si hace falta) + token CSRF (una vez por sesión)
    → resolvePagina()  (regex ^[a-zA-Z0-9_-]+$)
    → control de acceso (páginas privadas requieren $_SESSION['logged_in'])
    → si ?action= en página con controlador → dispatchAction() → handle() → JSON
    → si login_validate POST → AuthController::login()
    → si no → render(): pública directa | protegida con layout.php
```

---

## 2. Módulo de Autenticación

### 2.1 Archivos

| Archivo | Ruta | Función |
|---------|------|---------|
| `login.php` | `src/app/Views/login.php` | Formulario de inicio de sesión |
| `login_validate` | — (ruta POST, sin vista) | `AuthController::login()` | Redirección de seguridad / procesamiento del login |
| `AuthController.php` | `src/app/Controllers/AuthController.php` | Login/logout con CSRF y session hardening |
| `Usuario.php` | `src/app/Models/Usuario.php` | Autenticación, crear/actualizar usuarios |

### 2.2 Seguridad implementada
- `password_hash()`/`password_verify()` con Bcrypt (`PASSWORD_BCRYPT`)
- `session_regenerate_id(true)` en login y logout
- CSRF token: `bin2hex(random_bytes(32))` verificado en mutaciones vía `Router::verifyCsrfToken()`
- `MIN_PASSWORD = 8` en el modelo (validación de longitud en operaciones web)
- Prepared statements con `ATTR_EMULATE_PREPARES => false`
- Credenciales en constantes (pendiente migración a `.env`)

### 2.3 Rutas

| Método | Ruta | Acción |
|--------|------|--------|
| GET | `?pagina=login` | Muestra formulario de login |
| POST | `?pagina=login_validate` | Procesa credenciales (AuthController::login) |
| GET | `?pagina=login&logout=1` | Cierra sesión |

**Páginas públicas:** `login`, `login_validate`  
**Páginas protegidas:** el resto (`dashboard`, `inventario`, `ventas`, etc.)

### 2.4 Crear usuario por consola (CLI)
```bash
php src/cli/create_user.php --username=admin --password=1234 --nombre="Administrador" \
     --apellido="Sistema" --email=admin@ejemplo.com
```
- El script detecta duplicados (username/email) y crea con hash Bcrypt.
- Acepta contraseñas cortas (no aplica `MIN_PASSWORD`).

---

## 3. Módulo Dashboard

### 3.1 Archivos
- `dashboard.php` — vista
- `DashboardController` — endpoint AJAX `kpis`
- `Dashboard` model — consultas agregadas

### 3.2 KPIs reales (desde BD)
| Métrica | Fuente |
|---------|--------|
| Ventas Hoy | `orden_de_venta` (SUM) |
| Ventas últimos 7 días | agregación por día |
| Stock crítico / agotado | `productos` (stock <= mínimo / = 0) |
| Sesiones cyber activas | `sesion_ciber` (finalizada = 0) |
| Solicitudes pendientes | `orden_abastecimiento` |
| Actividad reciente | feed de eventos |

---

## 4. Módulo Inventario

### 4.1 Archivos
- `inventario.php` — vista
- `InventarioController` — CRUD AJAX
- `Inventario` model — POO con getters/setters y validación

### 4.2 Funcionalidad
- CRUD de productos (crear, listar, editar, eliminar)
- KPIs: total, stock crítico/bajo, valor total del inventario
- Búsqueda por término, filtros, paginación (gestionadas por **jQuery DataTables** vía `EIS.datatable('#tabla-productos')`)
- `app.inventario.js` para las operaciones AJAX

---

## 5. Módulo Ventas (POS)

### 5.1 Archivos
- `ventas.php` — vista
- `VentaController` — `productos`, `clientes`, `buscarCliente`, `registrar`
- `Venta` model — transaccional

### 5.2 Funcionalidad
- Catálogo dinámico desde `?pagina=ventas&action=productos` (productos con stock > 0)
- Carrito con cantidades en `app.pos.js`
- Formulario de cliente (ciudadano, cédula, dirección, teléfono) con prefill al blur de cédula
- `Venta::registrarVenta(items, ciudadano, cedula, ...)` transaccional:
  - Cliente get-or-create
  - `orden_de_venta` + `lineas_venta` (precio tomado de BD)
  - descuento de stock
- CSRF obligatorio en `registrar`
- Tras venta exitosa: `obtenerFactura()` genera datos de factura y el frontend ofrece **Descargar PDF** desde el servidor (FPDF) e **Imprimir**

---

## 6. Módulo Clientes

### 6.1 Archivos
- `clientes.php` — vista
- `ClienteController` — CRUD AJAX
- `Cliente` model

### 6.2 Funcionalidad
- CRUD de clientes
- **Get-or-create centralizado**: `Cliente::obtenerOCrearPorCedula(cedula, nombre, apellido,
  direccion, telefono): int` (crea si no existe, actualiza solo campos no vacíos)
- `obtenerClientePorCedula()` para búsqueda por cédula (usado por POS y cyber)
- Validación de unicidad de cédula

---

## 7. Módulo Proveedores / Ordenes

### 7.1 Archivos
- `proveedores.php` (órdenes de abastecimiento) + `ProveedorController` + `Proveedor` model
- `proveedores-gestion.php` (gestión) + `ProveedorGestionController` + `ProveedorGestion` model

### 7.2 Funcionalidad
- CRUD de proveedores (gestión)
- Órdenes de abastecimiento (`orden_abastecimiento`, `lineas_abastecimiento`)
- Búsqueda, filtros, paginación

---

## 8. Módulo Reportes

### 8.1 Archivos
- `reportes.php` — vista
- `ReporteController` — `kpis`, `consultar`, `exportar`
- `Reporte` model — consultas por tipo y rango de fechas
- `Exporter` + `ReportePdf` / `FpdfDocument` (core, FPDF)

### 8.2 Funcionalidad
- KPIs (ventas del período, productos, horas cyber, solicitudes)
- Consulta por tipo de reporte + rango de fechas `YYYY-MM-DD`
- **Exportación** en **CSV / Excel (HTML) / PDF** (PDF generado en PHP con FPDF)
- `exportar` valida CSRF, formato permitido y rango

---

## 9. Módulo Activos Fijos

### 9.1 Archivos
- `activos.php` — vista
- `ActivoController` — `listar`, `detalle`, `crear`, `actualizar`, `estado`, `eliminar`, `kpis`, `tipos`
- `Activo` model

### 9.2 Funcionalidad
- CRUD de activos (marca, descripción, tipo, activa, is_ciber)
- KPIs: total, ciber, ocupados, inactivos, por tipo
- Filtro de FK para errores de eliminación amigables
- Gestión de tipos de activo

---

## 10. Módulo Cybercafé

### 10.1 Archivos
- `ciberControl.php` — vista
- `CiberController` — `estaciones`, `tarifas`, `buscarCliente`, `iniciar`, `finalizar`,
  `estadisticas`, `historial`, `tiposActivo`, `obtenerPC`, `crearPC`, `actualizarPC`,
  `cambiarEstadoPC`, `eliminarPC`
- `CiberControl` model

### 10.2 Funcionalidad
- Listado de estaciones con estado (disponible/ocupada)
- **Iniciar sesión**: cliente get-or-create + `sesion_ciber` (transaccional)
- **Finalizar sesión**: marca `finalizada=1`
- Tarifas, historial por estación, CRUD de PCs (activos cyber)
- Chips de cabecera `#hdrDisponibles` / `#hdrOcupadas`

---

## 11. Módulo Asesoría Legal

### 11.1 Archivos
- `asesorias.php` — vista
- `AsesoriaController` — `listar`, `detalle`, `buscar`, `crear`, `kpis`
- `Asesoria` model

### 11.2 Funcionalidad
- Registro y consulta de asesorías (las opciones de editar y eliminar se retiraron del historial)
- `Asesoria::crear` transaccional: cliente get-or-create + `cliente_asesoria` + `asesoria`
- KPIs: total, permitidas, derivadas
- Búsqueda por cédula, aviso de "cliente ya registrado" al blur de cédula

---

## 12. Módulo Usuarios

### 12.1 Archivos
- `usuarios.php` — vista
- `UsuarioController` (nuevo) — `listar`, `detalle`, `kpis`, `roles`, `crear`, `actualizar`, `estado`, `eliminar`, `password`
- `Usuario` model + `rol_usuarios` (rol del usuario)

### 12.2 Funcionalidad
- CRUD de usuarios (`user_name` único, `password_hash`, `estatus` 1/0)
- Activar/desactivar (`estado`) y cambio de contraseña (`password`) via AJAX
- Selector de rol poblado desde BD (`action=roles`); `usuarios` historico se gestionaba con `app.core.js`/`crud_users.php`, hoy con `app.usuarios.js`

---

## 13. Módulo Roles y Permisos

### 13.1 Archivos
- `roles.php` — vista
- `RolController` — `listar`, `detalle`, `crear`, `actualizar`, `eliminar`, `permisos`, `permisosRol`, `guardarPermisos`, `usuarios`, `asignarRol`
- `Rol` model (incluye `descripcion`/`created_at`)

### 13.2 Funcionalidad
- CRUD de roles con validación de unicidad y protección del rol Administrador (id=1)
- Asignación de permisos via `guardarPermisos` (`permisos[]` serializado por jQuery)
- `eliminarRol()` borra primero `permisos_rol` y luego `roles` en transacción (corrección v4.2, FK de `permisos_rol`)
- Asignación de rol a usuario (`asignarRol` → `rol_usuarios`)
- Verificación extremo a extremo: roles + permisos 100% funcionales (suite v4.2)

---

## Apéndice A: Temas (Claro/Oscuro)

Persistencia vía `localStorage`; toggle en la sidebar; CSS variables con `[data-theme="dark"]`.

## Apéndice B: Exportación de Reportes

`Exporter::csv()/excel()/pdf($titulo, $columnas, $filas)` construye el contenido y encabezados HTTP
de descarga. `ReportePdf` genera el PDF con FPDF (texto, resumen y tabla con paginación).

## Apéndice C: Corrección v4.3 (barra de búsqueda en selects y cache del SW)

- **`app.selects.js` (bug 1):** Materialize 1.0.0 cierra el desplegable al hacer clic en la barra de
  búsqueda porque registra su handler de cierre con `document.body.addEventListener("click", handler, true)`
  en **fase de captura**. El fix es un bloqueador en fase de captura sobre `document` (ancestro de `body`)
  que hace `e.stopPropagation()` para `click`/`touchend` cuando el objetivo está dentro de `.eis-select-search`;
  sin esto, `stopPropagation` en fase de burbuja no basta.
- **`app.selects.js` (bug 2):** el typeahead del dropdown de Materialize (`_handleDropdownKeydown`) robaba el
  foco al escribir. Fix: handlers `keydown`/`keyup` con `e.stopPropagation()` en el input de búsqueda (el input
  está dentro del `<ul>`, así el teclado no llega al dropdown).
- El módulo incluye además: inyección idempotente de la barra (placeholder "Buscar opción..."), filtro en tiempo
  real (`aplicarFiltro` con aviso "Sin resultados"), `restablecerBusqueda()` al abrir el menú, y handlers
  globales `focusin/click` en `.select-wrapper input.select-dropdown`. Utilidades públicas:
  `EIS.habilitarBusquedaEnSelects()` y `EIS.activarBusquedaEnSelect(selector, placeholder)`.
- **POS:** el selector de clientes del carrito (`ventas.php`, `#posClienteSelect`) usa
  `EIS.activarBusquedaEnSelect('#posClienteSelect', 'Buscar cliente por nombre o cédula...')` tras cada
  `formSelect()` (función `refrescarSelect` en `app.pos.js`) y al abrir el carrito (`#openCartBtn`).
- **`sw.js`:** estrategia Stale-While-Revalidate con `CACHE_NAME = 'eis-cache-v5'`. Mecanismo de invalidación:
  cuando se corrige un JS servido por el SW hay que subir `CACHE_NAME` (p. ej. v4→v5, y a futuro v6/v7...) para
  que el navegador reemplace el SW y deje de servir el script viejo (aplicado tras corregir `app.selects.js`).

---

*Documento de análisis técnico — EIS System (Zona Web Lara)*  
*Última actualización: Noviembre 2026 — módulos funcionales con BD (MVC + AJAX + exportación). POS con factura PDF/imprimir. SW `eis-cache-v23`.*  
*Arquitectura: MVC + POO + PDO estricto | Base de datos: MySQL 8+ / InnoDB / utf8mb4 | 14 controladores, 21 tablas*
