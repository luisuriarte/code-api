-- =============================================================================
-- Origen Salud - Kinesiologia/Fisioterapia: renombre a codigo permanente KIN-PR
-- Archivo: sql/08_arquitectura/kinesiologia_renombre_kin_pr.sql
-- =============================================================================
-- ADITIVO/IDEMPOTENTE (sin DELETE/DROP). Opcion B.
-- - Renombra permanent_code de 6 items base + 18 items KF-* a KIN-PR-000001..000024.
-- - Conserva codigos de fuente (25.01.01, 250101, etc.) como os_catalog_identifier.
-- - No crea valuaciones UVR ni publica precios.
-- - Seguro por FKs: os_catalog_item_version/identifier/etc. referencian item_id.
--
-- NO EJECUTAR EN PRODUCCION SIN BACKUP PREVIO Y AUTORIZACION EXPRESA.
-- =============================================================================

SET client_encoding = 'UTF8';
BEGIN;

DO $$
BEGIN
    IF to_regclass('public.os_catalog_item') IS NULL THEN
        RAISE EXCEPTION 'Se requiere public.os_catalog_item.';
    END IF;
END $$;

-- KIN-250101 -> KIN-PR-000001
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000001'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KIN-250101'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000001'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KIN-250101', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000001'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000001', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000001'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-250102 -> KIN-PR-000002
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000002'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KIN-250102'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000002'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KIN-250102', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000002'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000002', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000002'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-250103 -> KIN-PR-000003
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000003'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KIN-250103'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000003'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KIN-250103', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000003'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000003', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000003'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-250104 -> KIN-PR-000004
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000004'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KIN-250104'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000004'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KIN-250104', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000004'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000004', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000004'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-250105 -> KIN-PR-000005
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000005'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KIN-250105'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000005'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KIN-250105', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000005'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000005', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000005'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KIN-250106 -> KIN-PR-000006
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000006'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KIN-250106'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000006'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KIN-250106', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000006'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000006', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000006'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-COMP-NEB -> KIN-PR-000007
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000007'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-COMP-NEB'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000007'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-COMP-NEB', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000007'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000007', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000007'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-COMP-NEB-O2 -> KIN-PR-000008
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000008'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-COMP-NEB-O2'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000008'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-COMP-NEB-O2', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000008'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000008', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000008'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-CONS-ML -> KIN-PR-000009
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000009'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-CONS-ML'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000009'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-CONS-ML', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000009'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000009', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000009'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-DERMATO -> KIN-PR-000010
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000010'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-DERMATO'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000010'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-DERMATO', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000010'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000010', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000010'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-DOM-ML -> KIN-PR-000011
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000011'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-DOM-ML'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000011'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-DOM-ML', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000011'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000011', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000011'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-ESP-GEN -> KIN-PR-000012
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000012'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-ESP-GEN'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000012'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-ESP-GEN', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000012'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000012', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000012'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-HIDRO -> KIN-PR-000013
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000013'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-HIDRO'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000013'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-HIDRO', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000013'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000013', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000013'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-INTERN -> KIN-PR-000014
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000014'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-INTERN'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000014'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-INTERN', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000014'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000014', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000014'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-NEURO-DOM -> KIN-PR-000015
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000015'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-NEURO-DOM'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000015'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-NEURO-DOM', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000015'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000015', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000015'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-PISO-PEL -> KIN-PR-000016
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000016'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-PISO-PEL'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000016'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-PISO-PEL', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000016'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000016', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000016'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-POSTCOVID -> KIN-PR-000017
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000017'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-POSTCOVID'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000017'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-POSTCOVID', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000017'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000017', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000017'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-PRENATAL -> KIN-PR-000018
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000018'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-PRENATAL'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000018'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-PRENATAL', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000018'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000018', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000018'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-RPG -> KIN-PR-000019
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000019'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-RPG'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000019'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-RPG', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000019'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000019', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000019'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-TTO-ESPECIAL -> KIN-PR-000020
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000020'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-TTO-ESPECIAL'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000020'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-TTO-ESPECIAL', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000020'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000020', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000020'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VESTIB -> KIN-PR-000021
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000021'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-VESTIB'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000021'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VESTIB', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000021'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000021', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000021'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VIRTUAL-CRON -> KIN-PR-000022
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000022'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-VIRTUAL-CRON'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000022'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VIRTUAL-CRON', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000022'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000022', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000022'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VIRTUAL-QUINC -> KIN-PR-000023
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000023'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-VIRTUAL-QUINC'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000023'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VIRTUAL-QUINC', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000023'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000023', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000023'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

-- KF-VIRTUAL-SEM -> KIN-PR-000024
UPDATE public.os_catalog_item i
   SET permanent_code = 'KIN-PR-000024'
  FROM public.os_catalog c
 WHERE i.catalog_id = c.id
   AND c.code = 'kinesiologia'
   AND i.permanent_code = 'KF-VIRTUAL-SEM'
   AND NOT EXISTS (
       SELECT 1 FROM public.os_catalog_item x
        WHERE x.catalog_id = c.id AND x.permanent_code = 'KIN-PR-000024'
   );

-- conservar codigo anterior/fuente como identificador (trazabilidad)
INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'CODIGO_ANTERIOR', 'KF-VIRTUAL-SEM', FALSE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000024'
ON CONFLICT (item_id, system_name, value) DO NOTHING;

INSERT INTO public.os_catalog_identifier (item_id, system_name, value, is_primary)
SELECT i.id, 'ORIGEN_KIN', 'KIN-PR-000024', TRUE
FROM public.os_catalog_item i JOIN public.os_catalog c ON c.id = i.catalog_id
WHERE c.code = 'kinesiologia' AND i.permanent_code = 'KIN-PR-000024'
ON CONFLICT (item_id, system_name, value) DO NOTHING;


-- Desmarcar ORIGEN_KIN primario viejo si quedó duplicado (mantener solo KIN-PR-* como primario ORIGEN_KIN)
UPDATE public.os_catalog_identifier ident
   SET is_primary = FALSE
  FROM public.os_catalog_item i
  JOIN public.os_catalog c ON c.id = i.catalog_id
 WHERE ident.item_id = i.id
   AND c.code = 'kinesiologia'
   AND ident.system_name = 'ORIGEN_KIN'
   AND ident.value NOT LIKE 'KIN-PR-%'
   AND ident.is_primary = TRUE;

COMMIT;
