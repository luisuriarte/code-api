-- =============================================================================
-- Origen Salud - Catalogo Kinesiologia/Fisioterapia (ampliacion desde Regional IV)
-- Archivo: sql/08_arquitectura/kinesiologia_fisioterapia_catalogo_uvr.sql
-- =============================================================================
-- ADITIVO E IDEMPOTENTE.
-- - NO crea catalogo nuevo: amplia `os_catalog.code='kinesiologia'` existente.
-- - NO modifica/elimina items existentes.
-- - NO importa precios/aranceles por financiador (van a modulo convenios futuro).
-- - NO importa filas no-prestacion (discap referencia, carnet, vacias).
-- - Habilita `kinesiologia` en os_uvr_eligible_catalog (UVR), sin tocar otros.
-- - Codigo permanente Origen: KIN-PR-NNNNNN (estable). Codigos fuente se guardan
--   como identificadores/referencia, no como codigo permanente.
-- - Fuente staging: tools/sources/kinesiologia/aranceles_20261221_100408.csv
--   (Regional IV, vigencia pagina 01/12/2026; 276 registros depurados).
-- - Catalogo final staging: tools/sources/kinesiologia/kinesiologia_fisioterapia_catalogo_final.csv
--
-- NO EJECUTAR EN PRODUCCION SIN BACKUP PREVIO Y AUTORIZACION EXPRESA.
-- Reversion (solo elegibilidad UVR): UPDATE public.os_uvr_eligible_catalog
--   SET is_active = FALSE WHERE catalog_code = 'kinesiologia';
-- Los items insertados quedan como historico (no borrar sin decision).
-- =============================================================================

SET client_encoding = 'UTF8';
BEGIN;

DO $$
BEGIN
    IF to_regclass('public.os_catalog') IS NULL
       OR to_regclass('public.os_catalog_item') IS NULL THEN
        RAISE EXCEPTION 'Se requiere esquema de catalogo (os_catalog/os_catalog_item).';
    END IF;
END $$;

-- Asegurar metadatos del catalogo existente (no crea uno nuevo).
UPDATE public.os_catalog
   SET name = 'Nomenclador de Kinesiologia y Fisioterapia',
       domain_type = 'rehabilitation',
       family_code = 'kinesiologia',
       product_role = 'catalog',
       is_active = TRUE,
       description = 'Codificacion para kinesiologia/fisioterapia. Codigos permanentes KIN-PR-NNNNNN. Incluye base historica 25.01.xx y ampliacion depurada Regional IV (staging, sin aranceles por financiador).'
 WHERE code = 'kinesiologia';

-- Release de referencia para la ampliacion (no pisa 2026-v1 existente).
INSERT INTO os_catalog_release (catalog_id, version_tag, valid_from, official_norm_reference, status)
SELECT id, '2026-regional4-cap-v1', '2026-12-01', 'Depuracion Regional IV Capital (staging CSV aranceles_20261221_100408.csv)', 'published'
  FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, version_tag) DO NOTHING;


-- KIN-PR-000007: Nebulización / terapia inhalatoria (componente)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000007', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización / terapia inhalatoria (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000007'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización / terapia inhalatoria (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000007'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000007', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000007'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-COMP-NEB', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000007'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000008: Nebulización con oxígeno (componente)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000008', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización con oxígeno (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000008'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización con oxígeno (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000008'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000008', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000008'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-COMP-NEB-O2', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000008'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000009: Sesión fisiokinesia consultorio + magnetoterapia/láser
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000009', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia consultorio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000009'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia consultorio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000009'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000009', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000009'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-CONS-ML', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000009'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000010: Dermatofuncional
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000010', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Dermatofuncional', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000010'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Dermatofuncional', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000010'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000010', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000010'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-DERMATO', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000010'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000011: Sesión fisiokinesia a domicilio + magnetoterapia/láser
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000011', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia a domicilio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000011'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia a domicilio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000011'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000011', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000011'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-DOM-ML', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000011'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000012: Práctica generalizada (kinesiología/fisioterapia)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000012', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Práctica generalizada (kinesiología/fisioterapia)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000012'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Práctica generalizada (kinesiología/fisioterapia)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000012'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000012', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000012'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-ESP-GEN', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000012'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000013: Hidroterapia
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000013', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Hidroterapia', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000013'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Hidroterapia', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000013'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000013', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000013'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-HIDRO', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000013'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000014: Sesión kinesiológica en internación
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000014', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión kinesiológica en internación', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000014'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión kinesiológica en internación', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000014'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000014', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000014'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-INTERN', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000014'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000015: Neurorrehabilitación a domicilio
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000015', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Neurorrehabilitación a domicilio', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000015'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Neurorrehabilitación a domicilio', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000015'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000015', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000015'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-NEURO-DOM', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000015'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000016: Piso pélvico / biofeedback urinario
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000016', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Piso pélvico / biofeedback urinario', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000016'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Piso pélvico / biofeedback urinario', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000016'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000016', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000016'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-PISO-PEL', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000016'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000017: Módulo post-COVID
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000017', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo post-COVID', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000017'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo post-COVID', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000017'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000017', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000017'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-POSTCOVID', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000017'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000018: Módulo prenatal/preparto
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000018', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo prenatal/preparto', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000018'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo prenatal/preparto', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000018'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000018', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000018'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-PRENATAL', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000018'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000019: Reeducación postural global (RPG)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000019', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Reeducación postural global (RPG)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000019'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Reeducación postural global (RPG)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000019'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000019', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000019'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-RPG', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000019'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000020: Tratamientos especiales / no convenidos (requiere autorización)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000020', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Tratamientos especiales / no convenidos (requiere autorización)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000020'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Tratamientos especiales / no convenidos (requiere autorización)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000020'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000020', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000020'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-TTO-ESPECIAL', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000020'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000021: Rehabilitación vestibular
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000021', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación vestibular', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000021'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación vestibular', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000021'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000021', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000021'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VESTIB', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000021'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000022: Rehabilitación virtual crónicos (módulo)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000022', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual crónicos (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000022'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual crónicos (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000022'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000022', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000022'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VIRTUAL-CRON', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000022'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000023: Rehabilitación virtual quincenal (módulo)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000023', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual quincenal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000023'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual quincenal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000023'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000023', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000023'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VIRTUAL-QUINC', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000023'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-PR-000024: Rehabilitación virtual semanal (módulo)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KIN-PR-000024', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual semanal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000024'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual semanal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000024'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000024', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000024'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VIRTUAL-SEM', FALSE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000024'
ON CONFLICT (item_id, system_name, value) DO NOTHING;


-- Elegibilidad UVR (gobernada). No crea valuaciones ni publica precios.
DO $$
BEGIN
    IF to_regclass('public.os_uvr_eligible_catalog') IS NOT NULL THEN
        INSERT INTO public.os_uvr_eligible_catalog (catalog_code, source_reference, is_active)
        SELECT c.code, 'os_catalog(code=''kinesiologia'')', TRUE
          FROM public.os_catalog c
         WHERE c.code = 'kinesiologia' AND c.is_active = TRUE AND c.product_role = 'catalog'
        ON CONFLICT (catalog_code) DO UPDATE
           SET is_active = TRUE;
    END IF;
END $$;

COMMIT;
