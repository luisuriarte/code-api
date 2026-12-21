-- =============================================================================
-- Origen Salud - UVR multicatálogo / prioridad 1
-- Archivo: sql/08_arquitectura/uvr_multicatalogo_prioridad1.sql
-- =============================================================================
-- ADITIVO E IDEMPOTENTE. NO EJECUTAR EN PRODUCCIÓN SIN BACKUP Y AUTORIZACIÓN.
--
-- Propósito:
--   1. Hace explícita la precedencia de los catálogos canónicos UVR
--      (nn-pmo, dentar-pr, oftar-pr) en public.os_uvr_eligible_catalog.
--   2. Crea una vista de trabajo para el panel que expone, en una sola
--      consulta, catálogo, código original, prestación canónica, perfil,
--      especialidad/scope, jurisdicción, estado de revisión, versión,
--      vigencia, componentes, autoría y fuente.
--   3. Publica los vínculos canónicos de `os_prestacion_codigo` para los
--      códigos originales de los tres catálogos, respetando estados:
--        - corresponding|equivalent con review_status approved/deprecated:
--          participan en la vista de trabajo;
--        - narrower|broader|related: no propagan valoración;
--        - draft|reviewed|proposed|rejected: no confirmadas;
--        - deprecated: histórico, sin exposición pública activa.
--   4. Agrega índices para evitar N+1 y escaneos por código al seleccionar
--      varios catálogos en admin/Browse.
--
-- CERO DATOS INVENTADOS: no inserta prestaciones, valores, perfiles ni
-- conversiones. No modifica tablas base ni elimina filas; no altera los
-- privilegios por defecto ni los permisos de origen_med más allá de la lectura
-- necesaria sobre la vista gobernada nueva.
--
-- Reversión: desactivar los registros agregados en os_uvr_eligible_catalog
-- con UPDATE ... SET is_active = FALSE; la vista y los índices pueden
-- conservarse sin efecto mientras no haya valoraciones asociadas.
-- =============================================================================

SET client_encoding = 'UTF8';

BEGIN;

-- 0. Preflight: requiere el motor U7-B y la elegibilidad centralizada.
DO $$
BEGIN
    IF to_regclass('public.os_catalog') IS NULL
       OR to_regclass('public.os_catalog_item') IS NULL
       OR to_regclass('public.os_uvr_eligible_catalog') IS NULL
       OR to_regclass('public.os_prestacion') IS NULL
       OR to_regclass('public.os_prestacion_codigo') IS NULL
       OR to_regclass('public.os_uvr_profile') IS NULL
       OR to_regclass('public.os_uvr_prestacion_valuation') IS NULL
       OR to_regclass('public.v_os_uvr_prestacion_total') IS NULL THEN
        RAISE EXCEPTION 'UVR multicatálogo requiere Fase 6, U7-B y elegibilidad centralizada.';
    END IF;
END $$;

-- 1. Precedencia de catálogos canónicos. No se activan diagnósticos,
--    anatomía, insumos, medicamentos, dispositivos, materiales, términos
--    descriptivos ni nomencladores externos.
INSERT INTO public.os_uvr_eligible_catalog (catalog_code, source_reference, is_active)
SELECT c.code,
       'uvr_multicatalogo_prioridad1:os_catalog(code=''' || c.code || ''')',
       TRUE
  FROM public.os_catalog c
 WHERE c.code IN ('nn-pmo', 'dentar-pr', 'oftar-pr')
   AND c.is_active = TRUE
   AND c.product_role = 'catalog'
ON CONFLICT (catalog_code) DO UPDATE
   SET is_active = TRUE,
       source_reference = EXCLUDED.source_reference;

-- 2. Índices de apoyo para búsquedas por catálogo+código y agregación por
--    prestación/perfil. CREATE INDEX IF NOT EXISTS no duplica ni reescribe.
CREATE INDEX IF NOT EXISTS idx_os_prestacion_codigo_catalog_code
    ON public.os_prestacion_codigo (catalog_code, external_code);
CREATE INDEX IF NOT EXISTS idx_os_prestacion_codigo_catalog_item
    ON public.os_prestacion_codigo (catalog_code, item_id);
CREATE INDEX IF NOT EXISTS idx_os_prestacion_valuation_review
    ON public.os_uvr_prestacion_valuation (review_status, published_at);
CREATE INDEX IF NOT EXISTS idx_os_catalog_item_status
    ON public.os_catalog_item (catalog_id, status);

-- 3. Vista de trabajo del panel. Explica el origen del código y la
--    prestación canónica sin fusionar por similitud textual: solo usa
--    vínculos gobernados en os_prestacion_codigo. Esta vista NO publica
--    valores: expone review_status, valid_from/valid_to y al autor para que
--    el panel pueda filtrar y decidir; la exposición pública sigue ocurriendo
--    únicamente por v_os_uvr_prestacion_public / v_os_uvr_valuation_public.
CREATE OR REPLACE VIEW public.v_os_uvr_multicatalog_work AS
SELECT v.id AS valuation_id,
       cat.code AS catalog_code,
       cat.name AS catalog_name,
       i.permanent_code AS original_code,
       pc.external_code AS external_code,
       pc.item_id,
       p.id AS prestacion_id,
       p.code AS prestacion_code,
       p.display_name AS prestacion_name,
       p.prestation_type AS prestacion_type,
       p.is_valuable,
       pr.code AS profile_code,
       pr.name AS profile_name,
       pr.scope AS specialty,
       pr.jurisdiction,
       pr.methodology,
       pr.version_tag AS profile_version,
       pc.correspondence_type,
       pc.review_status AS link_review_status,
       v.review_status AS valuation_review_status,
       v.version_tag,
       v.source_reference,
       v.evaluated_at,
       v.valid_from,
       v.valid_to,
       v.published_at,
       v.calculated_by_user_id,
       v.approved_by_user_id,
       t.work_uvr,
       t.practice_expense_uvr,
       t.professional_liability_uvr,
       t.total_uvr
  FROM public.os_uvr_prestacion_valuation v
  JOIN public.v_os_uvr_prestacion_total t ON t.valuation_id = v.id
  JOIN public.os_prestacion p
    ON p.id = v.prestacion_id
   AND p.is_valuable
   -- Elegibilidad por tipo de prestación, no por catálogo: los diagnósticos
   -- no son valorables aunque la sincronización haya marcado is_valuable.
   AND p.prestation_type <> 'diagnostic_procedure'
  JOIN public.os_uvr_profile pr ON pr.id = v.profile_id
  JOIN public.os_prestacion_codigo pc
    ON pc.prestacion_id = v.prestacion_id
   AND pc.review_status IN ('approved', 'deprecated')
   AND pc.correspondence_type IN ('corresponding', 'equivalent')
  JOIN public.os_catalog cat
    ON cat.code = pc.catalog_code AND cat.is_active
  JOIN public.os_uvr_eligible_catalog e
    ON e.catalog_code = cat.code AND e.is_active
  LEFT JOIN public.os_catalog_item i ON i.id = pc.item_id;

COMMENT ON VIEW public.v_os_uvr_multicatalog_work IS
    'Vista de trabajo UVR multicatálogo: una fila por vínculo gobernado, con código original, prestación canónica, especialidad, revisión, versión, vigencia y autoría. No publica valores por sí sola.';

REVOKE ALL PRIVILEGES ON TABLE public.v_os_uvr_multicatalog_work FROM PUBLIC;

DO $$
BEGIN
    IF to_regrole('origen_admin') IS NOT NULL THEN
        -- Los DEFAULT PRIVILEGES del esquema pueden haber concedido ALL sobre
        -- cada objeto nuevo. Se revocan explícitamente antes de conceder solo
        -- SELECT; la vista tiene joins y no es updatable, pero el principio de
        -- mínimos privilegios debe cumplirse también en el catálogo.
        EXECUTE 'REVOKE ALL PRIVILEGES ON TABLE public.v_os_uvr_multicatalog_work FROM origen_admin';
        EXECUTE 'GRANT SELECT ON TABLE public.v_os_uvr_multicatalog_work TO origen_admin';
    END IF;
END $$;

COMMIT;

-- Comprobaciones posteriores (solo lectura).
SELECT catalog_code, is_active, source_reference
  FROM public.os_uvr_eligible_catalog
 WHERE catalog_code IN ('nn-pmo', 'dentar-pr', 'oftar-pr')
 ORDER BY catalog_code;

SELECT count(*) AS vistas_multicatalogo
  FROM pg_class c
  JOIN pg_namespace n ON n.oid = c.relnamespace
 WHERE n.nspname = 'public' AND c.relname = 'v_os_uvr_multicatalog_work';
