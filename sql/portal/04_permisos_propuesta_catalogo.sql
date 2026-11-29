-- =============================================================================
-- GESTIÓN DE CATÁLOGOS · permisos mínimos para proponer cambios
-- =============================================================================
-- Ejecutar en el VPS como postgres, tras backup verificado:
--   sudo -u postgres psql -X -P pager=off -d origen_codes \
--     -f sql/portal/04_permisos_propuesta_catalogo.sql
--
-- Aditivo e idempotente. NO modifica datos, NO crea objetos, NO concede
-- escritura sobre os_catalog_* ni sobre la API pública.
--
-- Sin USAGE sobre public.os_governance_request_id_seq, el primer INSERT de
-- CatalogGovernanceService::propose() falla y el panel responde
-- "El servicio no está disponible" (admin.errors.database). Si falta INSERT en
-- os_admin.audit_log, la auditoría fail-closed produce el mismo mensaje.
-- =============================================================================

\set ON_ERROR_STOP on

BEGIN;

DO $$
BEGIN
    IF to_regrole('origen_admin') IS NULL THEN
        RAISE EXCEPTION 'Falta el rol origen_admin: ejecute primero sql/09_admin/fase1_identidad.sql';
    END IF;
END
$$;

GRANT USAGE ON SCHEMA public TO origen_admin;
GRANT USAGE ON SCHEMA os_admin TO origen_admin;

GRANT SELECT, INSERT, UPDATE ON TABLE public.os_governance_request TO origen_admin;
GRANT USAGE, SELECT ON SEQUENCE public.os_governance_request_id_seq TO origen_admin;

GRANT SELECT, INSERT ON TABLE os_admin.audit_log TO origen_admin;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA os_admin TO origen_admin;

COMMIT;

-- Verificación READ ONLY: todas las columnas deben devolver t.
SELECT 'public.os_governance_request' AS objeto,
       has_table_privilege('origen_admin', 'public.os_governance_request', 'SELECT') AS seleccionar,
       has_table_privilege('origen_admin', 'public.os_governance_request', 'INSERT') AS insertar,
       NULL::boolean AS usar_secuencia
UNION ALL
SELECT 'public.os_governance_request_id_seq',
       has_sequence_privilege('origen_admin', 'public.os_governance_request_id_seq', 'SELECT'),
       NULL,
       has_sequence_privilege('origen_admin', 'public.os_governance_request_id_seq', 'USAGE')
UNION ALL
SELECT 'os_admin.audit_log',
       has_table_privilege('origen_admin', 'os_admin.audit_log', 'SELECT'),
       has_table_privilege('origen_admin', 'os_admin.audit_log', 'INSERT'),
       NULL
ORDER BY 1;
