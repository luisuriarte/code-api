-- V14.001__browse_telemetry.verify.sql
-- Verificación solo lectura del almacén P1 de telemetría de Browse.
-- Uso: psql -f V14.001__browse_telemetry.verify.sql
-- No inserta, actualiza ni elimina datos; revierte al finalizar.

BEGIN READ ONLY;

SELECT to_regclass('os_browse_telemetry.browse_event') IS NOT NULL AS tabla_creada;

SELECT count(*) = 25 AS columnas_allowlist_ok
FROM information_schema.columns
WHERE table_schema = 'os_browse_telemetry'
  AND table_name = 'browse_event'
  AND column_name IN (
      'event_id', 'event_name', 'event_version', 'occurred_at_utc', 'channel',
      'request_id', 'operation_id', 'locale', 'outcome', 'has_q', 'has_filters',
      'filter_keys', 'catalog_codes', 'domain_codes', 'result_count',
      'result_status', 'page', 'page_limit', 'cache_hit', 'reason_code',
      'error_code', 'item_key', 'item_kind', 'item_domain', 'catalog_code'
  );

SELECT EXISTS (
    SELECT 1 FROM pg_constraint
    WHERE conname = 'browse_event_operation_uq'
      AND conrelid = to_regclass('os_browse_telemetry.browse_event')
      AND contype = 'u'
) AS unicidad_evento_operacion_ok;

SELECT count(*) >= 6 AS indices_agregados_ok
FROM pg_indexes
WHERE schemaname = 'os_browse_telemetry'
  AND tablename = 'browse_event';

SELECT NOT EXISTS (
    SELECT 1 FROM information_schema.role_table_grants
    WHERE table_schema = 'os_browse_telemetry'
      AND table_name = 'browse_event'
      AND grantee = 'PUBLIC'
) AS sin_acceso_publico_ok;

SELECT obj_description(to_regclass('os_browse_telemetry.browse_event')) IS NOT NULL
    AS comentario_tabla_ok;

ROLLBACK;
