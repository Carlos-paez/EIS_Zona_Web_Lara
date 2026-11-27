-- ============================================================
-- EIS Zona Web Lara (ZWL) — Semilla mínima de instalación
-- ============================================================
--
-- Cuándo ejecutar
-- ---------------
-- Después de src/Database/estructura.sql, sobre la base recién creada:
--
--   mysql -u root -p < src/Database/estructura.sql
--   mysql -u root -p zona_web_lara < src/Database/seed_inicial_minimo.sql
--
-- Qué incluye
-- -----------
-- Solo lo necesario para entrar al sistema y empezar a cargar la data real:
--
--   · 1 rol Administrador (id = 1 en una instalación limpia).
--   · 43 permisos canónicos, asignados todos a ese rol.
--   · 1 usuario administrador.
--   · Catálogos mínimos: categoría, estatus de seguimiento, tipos de
--     asesoría que usa el formulario, 1 tarifa y 1 tipo de activo.
--
-- Qué NO incluye (a propósito)
-- ----------------------------
-- Clientes, proveedores, productos, activos ni movimientos de ejemplo.
-- Esos se registran desde la interfaz con los datos reales del negocio.
--
-- Usuario inicial
-- ---------------
--   Usuario:     admin
--   Contraseña:  Venezuela2026*   (se recomienda cambiarla tras el primer ingreso)
--   Hash bcrypt: $2y$10$UwTcz0g.4UYAOzDwVor3L.J7uk7RjrlgiQHFmRtKiXXyf6rjMrhpi
--
-- Idempotencia
-- ------------
-- Puede ejecutarse varias veces: no duplica registros ni sobrescribe la
-- contraseña de un usuario admin que ya exista.
--
-- Nota importante
-- ---------------
-- Permisos::SUPERUSUARIOS = [1]. En una BD ya poblada, verifica que el rol
-- "Administrador" tenga id = 1 antes de usar este script como migración.
-- ============================================================

USE zona_web_lara;
SET NAMES utf8mb4;

START TRANSACTION;

-- ============================================================
-- 1. ROL ADMINISTRADOR
-- ============================================================
INSERT INTO roles (nombre_rol, descripcion, activo)
SELECT 'Administrador', 'Acceso total al sistema; tratado como superusuario por la aplicación.', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE nombre_rol = 'Administrador');

SET @rol_admin_id = (
    SELECT id FROM roles WHERE nombre_rol = 'Administrador' ORDER BY id LIMIT 1
);

-- ============================================================
-- 2. PERMISOS (11 base + 32 acciones "base:verbo")
-- ============================================================
INSERT INTO permisos (permisos, activo)
SELECT n.permiso, 1
FROM (
    SELECT 'gestion_usuarios' AS permiso UNION ALL
    SELECT 'gestion_productos' UNION ALL
    SELECT 'gestion_ventas' UNION ALL
    SELECT 'gestion_abastecimiento' UNION ALL
    SELECT 'gestion_asesoria' UNION ALL
    SELECT 'gestion_activos' UNION ALL
    SELECT 'gestion_clientes' UNION ALL
    SELECT 'gestion_proveedores' UNION ALL
    SELECT 'ver_reportes' UNION ALL
    SELECT 'configuracion' UNION ALL
    SELECT 'gestion_ciber' UNION ALL
    SELECT 'gestion_productos:crear' UNION ALL
    SELECT 'gestion_productos:editar' UNION ALL
    SELECT 'gestion_productos:eliminar' UNION ALL
    SELECT 'gestion_productos:categoria' UNION ALL
    SELECT 'gestion_ventas:registrar' UNION ALL
    SELECT 'gestion_clientes:crear' UNION ALL
    SELECT 'gestion_clientes:editar' UNION ALL
    SELECT 'gestion_clientes:eliminar' UNION ALL
    SELECT 'gestion_abastecimiento:crear' UNION ALL
    SELECT 'gestion_abastecimiento:editar' UNION ALL
    SELECT 'gestion_abastecimiento:eliminar' UNION ALL
    SELECT 'gestion_abastecimiento:linea' UNION ALL
    SELECT 'gestion_proveedores:crear' UNION ALL
    SELECT 'gestion_proveedores:editar' UNION ALL
    SELECT 'gestion_proveedores:eliminar' UNION ALL
    SELECT 'gestion_ciber:iniciar' UNION ALL
    SELECT 'gestion_ciber:finalizar' UNION ALL
    SELECT 'gestion_ciber:pc' UNION ALL
    SELECT 'gestion_activos:crear' UNION ALL
    SELECT 'gestion_activos:editar' UNION ALL
    SELECT 'gestion_activos:eliminar' UNION ALL
    SELECT 'gestion_activos:estado' UNION ALL
    SELECT 'gestion_asesoria:crear' UNION ALL
    SELECT 'gestion_usuarios:crear' UNION ALL
    SELECT 'gestion_usuarios:editar' UNION ALL
    SELECT 'gestion_usuarios:eliminar' UNION ALL
    SELECT 'gestion_usuarios:estado' UNION ALL
    SELECT 'gestion_usuarios:password' UNION ALL
    SELECT 'configuracion:rol' UNION ALL
    SELECT 'configuracion:permisos' UNION ALL
    SELECT 'configuracion:asignacion' UNION ALL
    SELECT 'ver_reportes:exportar'
) AS n
WHERE NOT EXISTS (
    SELECT 1 FROM permisos p WHERE p.permisos = n.permiso
);

-- El administrador recibe todos los permisos activos, incluidos los que se
-- agreguen en el futuro. La restricción UNIQUE evita duplicados.
INSERT INTO permisos_rol (fk_rol, fk_permiso)
SELECT @rol_admin_id, p.id
FROM permisos p
WHERE p.activo = 1
  AND @rol_admin_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM permisos_rol pr
      WHERE pr.fk_rol = @rol_admin_id AND pr.fk_permiso = p.id
  );

-- ============================================================
-- 3. ROL DE USUARIO Y USUARIO ADMINISTRADOR
-- ============================================================
INSERT INTO rol_usuarios (fk_rol, activo)
SELECT @rol_admin_id, 1
FROM DUAL
WHERE @rol_admin_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM rol_usuarios WHERE fk_rol = @rol_admin_id);

SET @rol_usuario_admin_id = (
    SELECT id FROM rol_usuarios WHERE fk_rol = @rol_admin_id ORDER BY id LIMIT 1
);

INSERT INTO usuarios (
    nombre, apellido, user_name, password_hash, email, estatus, activo, fk_rol_usuario
)
SELECT
    'Admin',
    'Principal',
    'admin',
    '$2y$10$UwTcz0g.4UYAOzDwVor3L.J7uk7RjrlgiQHFmRtKiXXyf6rjMrhpi',
    'admin@zonaweb.local',
    '1',
    1,
    @rol_usuario_admin_id
FROM DUAL
WHERE @rol_usuario_admin_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM usuarios WHERE user_name = 'admin');

-- ============================================================
-- 4. CATÁLOGOS MÍNIMOS
-- ============================================================

-- Categoría genérica: permite dar de alta el primer producto real.
INSERT INTO categoria (nombre_categoria, activo)
SELECT 'General', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categoria WHERE nombre_categoria = 'General');

-- Estatus usados por el dashboard y los reportes de abastecimiento.
INSERT INTO status_seguimiento (status, activo)
SELECT n.status, 1
FROM (
    SELECT 'Pendiente' AS status UNION ALL
    SELECT 'Aprobado' UNION ALL
    SELECT 'En Tránsito' UNION ALL
    SELECT 'Recibido Parcial' UNION ALL
    SELECT 'Recibido Completo' UNION ALL
    SELECT 'Cancelado'
) AS n
WHERE NOT EXISTS (
    SELECT 1 FROM status_seguimiento s WHERE s.status = n.status
);

-- Tipos de documento que el formulario de asesoría marca como permitidos
-- (los demás requieren derivación a una oficina oficial).
INSERT INTO tipo_asesoria (tipo, permitido, activo)
SELECT n.tipo, n.permitido, 1
FROM (
    SELECT 'Consulta Laboral' AS tipo, 1 AS permitido UNION ALL
    SELECT 'Consulta Civil', 1 UNION ALL
    SELECT 'Consulta Familiar', 1 UNION ALL
    SELECT 'Orientación Legal General', 1 UNION ALL
    SELECT 'Revisión de Contrato', 1 UNION ALL
    SELECT 'Elaboración de Documento Simple', 1 UNION ALL
    SELECT 'Asesoría Prevencional', 1 UNION ALL
    SELECT 'Juicio / Litigio', 0 UNION ALL
    SELECT 'Demanda Formal', 0 UNION ALL
    SELECT 'Apelación', 0 UNION ALL
    SELECT 'Recurso de Amparo', 0 UNION ALL
    SELECT 'Divorcio Contencioso', 0 UNION ALL
    SELECT 'Herencia / Sucesión', 0 UNION ALL
    SELECT 'Penal / Delito', 0
) AS n
WHERE NOT EXISTS (
    SELECT 1 FROM tipo_asesoria t WHERE t.tipo = n.tipo
);

-- Tarifa base para poder iniciar sesiones de cybercafé.
INSERT INTO tarifas (tarifa_hora, precio_tiempo, activo)
SELECT 2.50, 5.00, 1
FROM DUAL
WHERE NOT EXISTS (
    SELECT 1 FROM tarifas t WHERE t.tarifa_hora = 2.50 AND t.precio_tiempo = 5.00
);

-- Tipo de activo base para dar de alta la primera estación / equipo real.
INSERT INTO tipo_activo (nombre_tipo, activo)
SELECT 'PC Escritorio', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM tipo_activo WHERE nombre_tipo = 'PC Escritorio');

COMMIT;

-- ============================================================
-- VERIFICACIÓN RÁPIDA (opcional)
-- ============================================================
-- SELECT id, nombre_rol FROM roles WHERE nombre_rol = 'Administrador';
-- SELECT COUNT(*) AS permisos_totales FROM permisos;
-- SELECT COUNT(*) AS permisos_admin FROM permisos_rol WHERE fk_rol = 1;
-- SELECT user_name, estatus, fk_rol_usuario FROM usuarios WHERE user_name = 'admin';
-- SELECT COUNT(*) AS estatus FROM status_seguimiento;
-- SELECT COUNT(*) AS tipos_asesoria, SUM(permitido) AS permitidos FROM tipo_asesoria;
