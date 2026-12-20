-- =============================================================================
-- Origen Salud · Elegibilidad centralizada de catálogos UVR
-- Archivo: sql/08_arquitectura/uvr_elegibilidad_catalogos.sql
-- =============================================================================
-- ADITIVO E IDEMPOTENTE:
--   1. Habilita 'nn-pmo' y 'oftar-pr' en public.os_uvr_eligible_catalog
--      (manteniendo 'dentar-pr' activo y sin incorporar diagnósticos,
--      familias ni nomencladores externos).
--   2. Otorga SELECT (solo lectura) sobre public.os_uvr_eligible_catalog al rol
--      de lectura pública (origen_med), manteniendo revocada toda escritura.
--   3. Si el esquema U7-B existe, actualiza v_os_uvr_prestacion_public para
--      exigir os_uvr_eligible_catalog.is_active = TRUE y agrega trigger de
--      respaldo sobre os_uvr_prestacion_valuation.
--   4. No elimina ni altera valoraciones históricas, códigos ni mapeos.
--
-- NO EJECUTAR EN PRODUCCIÓN SIN BACKUP PREVIO Y AUTORIZACIÓN EXPRESA.
-- Reversión: UPDATE public.os_uvr_eligible_catalog SET is_active = FALSE
--            WHERE catalog_code IN ('nn-pmo', 'oftar-pr');
-- =============================================================================

SET client_encoding = 'UTF8';

BEGIN;

DO $$
BEGIN
    IF to_regclass('public.os_catalog') IS NULL
       OR to_regclass('public.os_uvr_eligible_catalog') IS NULL THEN
        RAISE EXCEPTION 'Se requiere public.os_catalog y public.os_uvr_eligible_catalog.';
    END IF;
END $$;

-- 1. Habilitar nn-pmo y oftar-pr (y confirmar dentar-pr activo) sin borrar nada.
--    NO se habilitan 'nbu', 'imagenes-ar' ni otros complementos: la elegibilidad
--    por tipo de prestación se resuelve en os_prestacion (U7-B), no por
--    pertenencia al nomenclador.
INSERT INTO public.os_uvr_eligible_catalog (catalog_code, source_reference, is_active)
SELECT c.code, 'os_catalog(code=''' || c.code || ''')', TRUE
  FROM public.os_catalog c
 WHERE c.code IN ('dentar-pr', 'nn-pmo', 'oftar-pr')
   AND c.is_active = TRUE
   AND c.product_role = 'catalog'
ON CONFLICT (catalog_code) DO UPDATE
   SET is_active = TRUE;

-- 2. Lectura mínima para el rol público de consultas del panel (solo SELECT)
DO $$
BEGIN
    IF to_regrole('origen_med') IS NOT NULL THEN
        EXECUTE 'GRANT SELECT ON TABLE public.os_uvr_eligible_catalog TO origen_med';
    END IF;
END $$;

-- 3. Protección transversal U7-B (si las tablas/vistas U7-B están presentes)
DO $$
BEGIN
    IF to_regclass('public.v_os_uvr_prestacion_public') IS NOT NULL
       AND to_regclass('public.v_os_uvr_prestacion_total') IS NOT NULL
       AND to_regclass('public.os_prestacion_codigo') IS NOT NULL THEN
        EXECUTE $view$
            CREATE OR REPLACE VIEW public.v_os_uvr_prestacion_public AS
            SELECT c.code AS catalog_code,
                   pc.item_id,
                   pc.external_code,
                   t.valuation_id,
                   t.prestacion_id,
                   t.prestacion_code,
                   t.prestacion_name,
                   t.profile_id,
                   t.profile_code,
                   t.methodology,
                   t.scope,
                   t.jurisdiction,
                   t.version_tag,
                   t.review_status,
                   t.published_at,
                   t.valid_from,
                   t.valid_to,
                   t.work_uvr,
                   t.practice_expense_uvr,
                   t.professional_liability_uvr,
                   t.total_uvr,
                   money.currency,
                   money.importe_referencial
              FROM public.v_os_uvr_prestacion_total t
              JOIN public.os_prestacion p
                ON p.id = t.prestacion_id AND p.status = 'published' AND p.is_valuable
              JOIN public.os_uvr_profile pr
                ON pr.id = t.profile_id AND pr.status = 'published'
              JOIN public.os_prestacion_codigo pc
                ON pc.prestacion_id = t.prestacion_id
               AND pc.review_status IN ('approved', 'deprecated')
              JOIN public.os_catalog c
                ON c.code = pc.catalog_code AND c.is_active
              JOIN public.os_uvr_eligible_catalog e
                ON e.catalog_code = c.code AND e.is_active = TRUE
              LEFT JOIN LATERAL (
                  SELECT conv.currency,
                         ROUND(t.total_uvr * conv.uvr_value, 2) AS importe_referencial
                    FROM public.os_uvr_conversion conv
                   WHERE conv.review_status IN ('approved', 'published')
                     AND (conv.period_start IS NULL OR conv.period_start <= CURRENT_DATE)
                     AND (conv.period_end IS NULL OR conv.period_end >= CURRENT_DATE)
                   ORDER BY CASE WHEN conv.review_status = 'published' THEN 1 ELSE 0 END DESC,
                            conv.period_start DESC NULLS LAST,
                            conv.id DESC
                   LIMIT 1
              ) money ON TRUE
             WHERE t.review_status = 'published'
               AND t.published_at IS NOT NULL
        $view$;
    END IF;
END $$;

DO $$
BEGIN
    IF to_regclass('public.os_uvr_prestacion_valuation') IS NOT NULL
       AND to_regclass('public.os_prestacion_codigo') IS NOT NULL THEN
        EXECUTE $fn$
            CREATE OR REPLACE FUNCTION public.os_uvr_assert_prestacion_eligible_catalog()
            RETURNS TRIGGER
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $body$
            DECLARE
                v_allowed BOOLEAN;
            BEGIN
                SELECT EXISTS (
                    SELECT 1
                      FROM public.os_prestacion_codigo pc
                      JOIN public.os_catalog c ON c.code = pc.catalog_code AND c.is_active = TRUE
                      JOIN public.os_uvr_eligible_catalog e ON e.catalog_code = c.code AND e.is_active = TRUE
                     WHERE pc.prestacion_id = NEW.prestacion_id
                       AND pc.review_status IN ('approved', 'deprecated')
                ) INTO v_allowed;

                IF NOT v_allowed THEN
                    RAISE EXCEPTION
                        'La prestación % no tiene vínculos aprobados en catálogos elegibles para UVR.',
                        NEW.prestacion_id;
                END IF;

                RETURN NEW;
            END;
            $body$;
        $fn$;

        EXECUTE 'DROP TRIGGER IF EXISTS trg_os_uvr_prestacion_valuation_eligible ON public.os_uvr_prestacion_valuation';
        EXECUTE 'CREATE TRIGGER trg_os_uvr_prestacion_valuation_eligible BEFORE INSERT OR UPDATE OF prestacion_id ON public.os_uvr_prestacion_valuation FOR EACH ROW EXECUTE FUNCTION public.os_uvr_assert_prestacion_eligible_catalog()';
    END IF;
END $$;

COMMIT;
