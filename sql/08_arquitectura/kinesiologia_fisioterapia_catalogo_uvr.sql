-- =============================================================================
-- Origen Salud - Catalogo Kinesiologia/Fisioterapia (ampliacion desde Regional IV)
-- Archivo: sql/08_arquitectura/kinesiologia_fisioterapia_catalogo_uvr.sql
-- =============================================================================
-- ADITIVO E IDEMPOTENTE.
-- - NO crea catalogo nuevo: amplia `os_catalog.code='kinesiologia'` existente.
-- - NO modifica/elimina items existentes (KIN-250101..250106).
-- - NO importa precios/aranceles por financiador (van a modulo convenios futuro).
-- - NO importa filas no-prestacion (discap referencia, carnet, vacias).
-- - Habilita `kinesiologia` en os_uvr_eligible_catalog (UVR), sin tocar otros.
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
       description = 'Codificacion para kinesiologia/fisioterapia. Incluye base historica 25.01.xx y ampliacion depurada Regional IV (staging, sin aranceles por financiador).'
 WHERE code = 'kinesiologia';

-- Release de referencia para la ampliacion (no pisa 2026-v1 existente).
INSERT INTO os_catalog_release (catalog_id, version_tag, valid_from, official_norm_reference, status)
SELECT id, '2026-regional4-cap-v1', '2026-12-01', 'Depuracion Regional IV Capital (staging CSV aranceles_20261221_100408.csv)', 'published'
  FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, version_tag) DO NOTHING;


-- KF-DERMATO: Dermatofuncional
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-DERMATO', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Dermatofuncional', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-DERMATO'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Dermatofuncional', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-DERMATO'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-DERMATO', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-DERMATO'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-ESP-GEN: Práctica generalizada (kinesiología/fisioterapia)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-ESP-GEN', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Práctica generalizada (kinesiología/fisioterapia)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-ESP-GEN'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Práctica generalizada (kinesiología/fisioterapia)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-ESP-GEN'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-ESP-GEN', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-ESP-GEN'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-HIDRO: Hidroterapia
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-HIDRO', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Hidroterapia', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-HIDRO'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Hidroterapia', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-HIDRO'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-HIDRO', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-HIDRO'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-INTERN: Sesión kinesiológica en internación
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-INTERN', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión kinesiológica en internación', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-INTERN'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión kinesiológica en internación', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-INTERN'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-INTERN', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-INTERN'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-NEURO-DOM: Neurorrehabilitación a domicilio
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-NEURO-DOM', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Neurorrehabilitación a domicilio', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-NEURO-DOM'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Neurorrehabilitación a domicilio', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-NEURO-DOM'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-NEURO-DOM', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-NEURO-DOM'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-PISO-PEL: Piso pélvico / biofeedback urinario
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-PISO-PEL', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Piso pélvico / biofeedback urinario', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-PISO-PEL'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Piso pélvico / biofeedback urinario', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-PISO-PEL'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-PISO-PEL', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-PISO-PEL'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-RPG: Reeducación postural global (RPG)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-RPG', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Reeducación postural global (RPG)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-RPG'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Reeducación postural global (RPG)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-RPG'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-RPG', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-RPG'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-TTO-ESPECIAL: Tratamientos especiales / no convenidos (requiere autorización)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-TTO-ESPECIAL', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Tratamientos especiales / no convenidos (requiere autorización)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-TTO-ESPECIAL'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Tratamientos especiales / no convenidos (requiere autorización)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-TTO-ESPECIAL'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-TTO-ESPECIAL', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-TTO-ESPECIAL'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VESTIB: Rehabilitación vestibular
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-VESTIB', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación vestibular', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VESTIB'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación vestibular', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VESTIB'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-VESTIB', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VESTIB'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-COMP-NEB: Nebulización / terapia inhalatoria (componente)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-COMP-NEB', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización / terapia inhalatoria (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-COMP-NEB'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización / terapia inhalatoria (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-COMP-NEB'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-COMP-NEB', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-COMP-NEB'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-COMP-NEB-O2: Nebulización con oxígeno (componente)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-COMP-NEB-O2', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización con oxígeno (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-COMP-NEB-O2'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Nebulización con oxígeno (componente)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-COMP-NEB-O2'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-COMP-NEB-O2', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-COMP-NEB-O2'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-CONS-ML: Sesión fisiokinesia consultorio + magnetoterapia/láser
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-CONS-ML', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia consultorio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-CONS-ML'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia consultorio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-CONS-ML'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-CONS-ML', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-CONS-ML'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-DOM-ML: Sesión fisiokinesia a domicilio + magnetoterapia/láser
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-DOM-ML', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia a domicilio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-DOM-ML'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Sesión fisiokinesia a domicilio + magnetoterapia/láser', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-DOM-ML'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-DOM-ML', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-DOM-ML'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-POSTCOVID: Módulo post-COVID
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-POSTCOVID', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo post-COVID', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-POSTCOVID'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo post-COVID', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-POSTCOVID'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-POSTCOVID', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-POSTCOVID'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-PRENATAL: Módulo prenatal/preparto
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-PRENATAL', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo prenatal/preparto', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-PRENATAL'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Módulo prenatal/preparto', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-PRENATAL'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-PRENATAL', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-PRENATAL'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VIRTUAL-CRON: Rehabilitación virtual crónicos (módulo)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-VIRTUAL-CRON', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual crónicos (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-CRON'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual crónicos (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-CRON'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-VIRTUAL-CRON', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-CRON'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VIRTUAL-QUINC: Rehabilitación virtual quincenal (módulo)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-VIRTUAL-QUINC', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual quincenal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-QUINC'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual quincenal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-QUINC'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-VIRTUAL-QUINC', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-QUINC'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VIRTUAL-SEM: Rehabilitación virtual semanal (módulo)
INSERT INTO os_catalog_item (catalog_id, permanent_code, status)
SELECT id, 'KF-VIRTUAL-SEM', 'active' FROM os_catalog WHERE code = 'kinesiologia'
ON CONFLICT (catalog_id, permanent_code) DO NOTHING;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual semanal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-regional4-cap-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-SEM'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_item_version (item_id, release_id, preferred_term, language_code)
SELECT i.id, r.id, E'Rehabilitación virtual semanal (módulo)', 'es-AR'
FROM os_catalog_item i
JOIN os_catalog cat ON cat.id = i.catalog_id
JOIN os_catalog_release r ON r.catalog_id = cat.id AND r.version_tag = '2026-v1'
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-SEM'
ON CONFLICT (item_id, release_id, language_code) DO UPDATE SET preferred_term = EXCLUDED.preferred_term;

INSERT INTO os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KF-VIRTUAL-SEM', TRUE
FROM os_catalog_item i JOIN os_catalog cat ON cat.id = i.catalog_id
WHERE cat.code = 'kinesiologia' AND i.permanent_code = 'KF-VIRTUAL-SEM'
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
