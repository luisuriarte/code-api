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

-- Restauración simétrica del baseline de V6.001 sobre tablas preexistentes.
-- Se ejecuta antes de eliminar columnas para que la lista de columnas siga
-- existiendo. Los GRANT de las tablas nuevas desaparecen con DROP TABLE;
-- los permisos RBAC de /admin viven en os_admin y no se eliminan aquí.
DO $priv$
BEGIN
    EXECUTE 'REVOKE UPDATE ON TABLE os_customer.invoice_ninja_client_link FROM origen_customer';
    EXECUTE 'REVOKE UPDATE (invoice_ninja_client_id, status, matched_by, match_confidence, '
         || 'admin_actor_user_id, reviewed_by, reviewed_at, review_id, notes, '
         || 'unlinked_at, unlinked_by, unlink_reason) '
         || 'ON TABLE os_customer.invoice_ninja_client_link FROM origen_customer';
    EXECUTE 'GRANT UPDATE ON TABLE os_customer.invoice_ninja_client_link TO origen_customer';
    EXECUTE 'GRANT DELETE ON TABLE os_customer.invoice_ninja_client_link TO origen_customer';

    EXECUTE 'REVOKE UPDATE ON TABLE os_customer.invoice_ninja_duplicate_review FROM origen_customer';
    EXECUTE 'REVOKE UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id, resolution_note) '
         || 'ON TABLE os_customer.invoice_ninja_duplicate_review FROM origen_customer';
    EXECUTE 'GRANT UPDATE ON TABLE os_customer.invoice_ninja_duplicate_review TO origen_customer';
    EXECUTE 'GRANT DELETE ON TABLE os_customer.invoice_ninja_duplicate_review TO origen_customer';
END
$priv$;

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
    DROP CONSTRAINT IF EXISTS organization_tax_id_kind_check,
    DROP CONSTRAINT IF EXISTS organization_tax_id_cuit_valid,
    DROP CONSTRAINT IF EXISTS organization_tax_id_cuit_format,
    DROP COLUMN IF EXISTS tax_id_kind,
    DROP COLUMN IF EXISTS tax_id_cuit_verified_at,
    DROP COLUMN IF EXISTS tax_id_cuit;

DROP FUNCTION IF EXISTS os_customer.tax_id_kind_for(TEXT);
DROP FUNCTION IF EXISTS os_customer.cuit_is_valid(TEXT);

COMMIT;
