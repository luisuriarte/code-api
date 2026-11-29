-- V12.001__commercial_identity.down.sql
-- Reversible y re-ejecutable. Conservative os_customer.audit_log: la auditoría
-- técnica nunca se elimina. Solo bases origen_codes_portal_clientes*.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V12.001 down: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

DROP TABLE IF EXISTS os_customer.invoice_ninja_review_candidate;
DROP TABLE IF EXISTS os_customer.invoice_ninja_link_event;

DROP INDEX IF EXISTS os_customer.invoice_ninja_link_client_active_uq;
DROP INDEX IF EXISTS os_customer.organization_tax_id_cuit_uq;
DROP INDEX IF EXISTS os_customer.organization_tax_id_cuit_idx;

ALTER TABLE os_customer.invoice_ninja_duplicate_review
    DROP COLUMN IF EXISTS admin_actor_user_id;

ALTER TABLE os_customer.audit_log
    DROP COLUMN IF EXISTS actor_admin_user_id;

ALTER TABLE os_customer.invoice_ninja_client_link
    DROP COLUMN IF EXISTS unlink_reason,
    DROP COLUMN IF EXISTS unlinked_by,
    DROP COLUMN IF EXISTS unlinked_at,
    DROP COLUMN IF EXISTS review_id,
    DROP COLUMN IF EXISTS admin_actor_user_id;

ALTER TABLE os_customer.organization
    DROP CONSTRAINT IF EXISTS organization_tax_id_cuit_valid,
    DROP CONSTRAINT IF EXISTS organization_tax_id_cuit_format,
    DROP COLUMN IF EXISTS tax_id_cuit_verified_at,
    DROP COLUMN IF EXISTS tax_id_cuit;

-- Los permisos comerciales viven en os_admin y no se eliminan desde este
-- artefacto. Véase sql/09_admin/fase3_comercial_permisos.sql.

DROP FUNCTION IF EXISTS os_customer.cuit_is_valid(TEXT);

COMMIT;
