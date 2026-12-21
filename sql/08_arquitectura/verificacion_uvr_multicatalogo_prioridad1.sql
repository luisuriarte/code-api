-- =============================================================================
-- UVR multicatálogo / prioridad 1 - VERIFICACIÓN READ ONLY
-- =============================================================================
-- Ejecutar por el responsable, nunca por el agente:
--   sudo -u postgres psql -v ON_ERROR_STOP=1 -d origen_codes \
--     -f sql/08_arquitectura/verificacion_uvr_multicatalogo_prioridad1.sql
--
-- No escribe: BEGIN READ ONLY / ROLLBACK. Se ejecuta DESPUÉS de aplicar
-- `uvr_multicatalogo_prioridad1.sql` con backup verificado.
-- =============================================================================

SET client_encoding = 'UTF8';
\pset pager off

BEGIN READ ONLY;

SELECT '=== 1. Catálogos canónicos habilitados ===' AS seccion;
SELECT e.catalog_code, e.is_active, e.source_reference, c.name, c.product_role
  FROM public.os_uvr_eligible_catalog e
  JOIN public.os_catalog c ON c.code = e.catalog_code
 WHERE e.catalog_code IN ('nn-pmo', 'dentar-pr', 'oftar-pr')
 ORDER BY e.catalog_code;

SELECT '=== 2. Ningún catálogo de diagnóstico habilitado ===' AS seccion;
SELECT e.catalog_code, e.is_active
  FROM public.os_uvr_eligible_catalog e
 WHERE e.catalog_code IN ('dentar-dx', 'oftar-dx')
 ORDER BY e.catalog_code;

SELECT '=== 3. Vista de trabajo y VCS ===' AS seccion;
SELECT to_regclass('public.v_os_uvr_multicatalog_work') IS NOT NULL AS vista_trabajo,
       EXISTS (
           SELECT 1 FROM pg_class c
           JOIN pg_namespace n ON n.oid = c.relnamespace
          WHERE n.nspname = 'public'
            AND c.relname = 'v_os_uvr_multicatalog_work'
            AND c.relkind = 'v'
       ) AS es_vista;

SELECT '=== 4. Índices de apoyo ===' AS seccion;
SELECT indexname, indexdef
  FROM pg_indexes
 WHERE schemaname = 'public'
   AND indexname IN (
       'idx_os_prestacion_codigo_catalog_code',
       'idx_os_prestacion_codigo_catalog_item',
       'idx_os_prestacion_valuation_review',
       'idx_os_catalog_item_status'
   )
 ORDER BY indexname;

SELECT '=== 5. Vínculos gobernados por catálogo y estado ===' AS seccion;
SELECT pc.catalog_code,
       pc.correspondence_type,
       pc.review_status,
       count(*) AS vinculos
  FROM public.os_prestacion_codigo pc
  JOIN public.os_uvr_eligible_catalog e
    ON e.catalog_code = pc.catalog_code AND e.is_active
 WHERE pc.catalog_code IN ('nn-pmo', 'dentar-pr', 'oftar-pr')
 GROUP BY pc.catalog_code, pc.correspondence_type, pc.review_status
 ORDER BY pc.catalog_code, pc.correspondence_type, pc.review_status;

SELECT '=== 6. Sin propagación automática de correspondencias no confirmadas ===' AS seccion;
SELECT count(*) AS vistas_no_confirmadas
  FROM public.v_os_uvr_multicatalog_work w
 WHERE w.link_review_status NOT IN ('approved', 'deprecated')
    OR w.correspondence_type NOT IN ('corresponding', 'equivalent');

SELECT '=== 6b. Ningún diagnóstico en la vista de trabajo ===' AS seccion;
SELECT count(*) AS diagnosticos_en_trabajo
  FROM public.v_os_uvr_multicatalog_work w
 WHERE w.prestacion_type = 'diagnostic_procedure';

SELECT '=== 7. Exposición pública solo publicada y vigente ===' AS seccion;
SELECT count(*) AS filas_publicas_fuera_de_vigencia
  FROM public.v_os_uvr_prestacion_public v
 WHERE v.published_at IS NULL
    OR (v.valid_from IS NOT NULL AND v.valid_from > CURRENT_DATE)
    OR (v.valid_to IS NOT NULL AND v.valid_to < CURRENT_DATE);

SELECT '=== 8. Permisos mínimos de la vista de trabajo ===' AS seccion;
SELECT grantee, string_agg(privilege_type, ',' ORDER BY privilege_type) AS privilegios
  FROM information_schema.role_table_grants
 WHERE table_schema = 'public'
   AND table_name = 'v_os_uvr_multicatalog_work'
 GROUP BY grantee
 ORDER BY grantee;

-- origen_admin debe quedar SOLO con SELECT (el owner aparece con todos).
SELECT bool_and(privilege_type = 'SELECT') AS origen_admin_solo_select
  FROM information_schema.role_table_grants
 WHERE table_schema = 'public'
   AND table_name = 'v_os_uvr_multicatalog_work'
   AND grantee = 'origen_admin';

ROLLBACK;
