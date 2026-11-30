USE zona_web_lara;
SET NAMES utf8mb4;

-- ============================================================
-- MIGRACIÓN v4.5 — Coherencia entre permisos base y de acción
-- ============================================================
--
-- Problema que corrige
-- --------------------
-- Un rol puede tener permisos de acción ("modulo:verbo") sin tener el
-- permiso base del módulo ("modulo"). En ese caso:
--   * El módulo no aparece en el menú lateral.
--   * Las acciones se deniegan porque primero se exige el permiso base.
--
-- Qué hace esta migración
-- -----------------------
-- 1. Crea los permisos base que falten a partir de los verbos existentes.
-- 2. Asigna el permiso base a cada rol que ya tenga al menos un verbo de
--    ese módulo, pero no tenga la base.
--
-- Garantías
-- ---------
-- * No elimina ni actualiza filas existentes.
-- * No modifica usuarios, roles ni asignaciones ya registradas.
-- * Es idempotente: puede ejecutarse varias veces sin duplicar datos.
-- * Solo agrega lo que falta para que las acciones ya concedidas funcionen.
--
-- Nota: no concede verbos nuevos. Si un rol solo tenía "crear", seguirá
-- pudiendo únicamente crear; lo que se agrega es el acceso al módulo.
-- ============================================================

-- ============================================================
-- 1. Crear permisos base faltantes
-- ============================================================
DROP TEMPORARY TABLE IF EXISTS tmp_permisos_base_v45;

CREATE TEMPORARY TABLE tmp_permisos_base_v45 (
    base VARCHAR(100) NOT NULL,
    PRIMARY KEY (base)
) ENGINE = InnoDB;

INSERT IGNORE INTO tmp_permisos_base_v45 (base)
SELECT DISTINCT SUBSTRING_INDEX(permisos, ':', 1)
FROM permisos
WHERE permisos LIKE '%:%'
  AND SUBSTRING_INDEX(permisos, ':', 1) <> '';

INSERT INTO permisos (permisos)
SELECT t.base
FROM tmp_permisos_base_v45 t
LEFT JOIN permisos p ON p.permisos = t.base
WHERE p.id IS NULL;

DROP TEMPORARY TABLE tmp_permisos_base_v45;

-- ============================================================
-- 2. Asignar la base a los roles que ya tienen verbos del módulo
-- ============================================================
DROP TEMPORARY TABLE IF EXISTS tmp_permisos_base_rol_v45;

CREATE TEMPORARY TABLE tmp_permisos_base_rol_v45 (
    fk_rol     INT NOT NULL,
    fk_permiso INT NOT NULL,
    PRIMARY KEY (fk_rol, fk_permiso)
) ENGINE = InnoDB;

INSERT IGNORE INTO tmp_permisos_base_rol_v45 (fk_rol, fk_permiso)
SELECT DISTINCT pr.fk_rol, b.id
FROM permisos_rol pr
JOIN permisos v ON v.id = pr.fk_permiso
JOIN permisos b ON b.permisos = SUBSTRING_INDEX(v.permisos, ':', 1)
WHERE v.permisos LIKE '%:%'
  AND SUBSTRING_INDEX(v.permisos, ':', 1) <> ''
  AND b.permisos <> v.permisos;

INSERT INTO permisos_rol (fk_rol, fk_permiso)
SELECT t.fk_rol, t.fk_permiso
FROM tmp_permisos_base_rol_v45 t
LEFT JOIN permisos_rol pr
       ON pr.fk_rol = t.fk_rol
      AND pr.fk_permiso = t.fk_permiso
WHERE pr.id IS NULL;

DROP TEMPORARY TABLE tmp_permisos_base_rol_v45;

-- ============================================================
-- 3. Verificación opcional (descomentar para auditar)
-- ============================================================
-- Roles que aún tengan acciones sin su permiso base:
-- SELECT pr.fk_rol, v.permisos AS permiso_accion
-- FROM permisos_rol pr
-- JOIN permisos v ON v.id = pr.fk_permiso
-- LEFT JOIN permisos b
--        ON b.permisos = SUBSTRING_INDEX(v.permisos, ':', 1)
-- LEFT JOIN permisos_rol prb
--        ON prb.fk_rol = pr.fk_rol
--       AND prb.fk_permiso = b.id
-- WHERE v.permisos LIKE '%:%'
--   AND prb.id IS NULL;
