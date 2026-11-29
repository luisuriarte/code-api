-- V12.001__commercial_identity.verify_rollback.sql
-- Verificación posterior al down: objetos eliminados, auditoría conservada.
-- Solo lectura.

BEGIN READ ONLY;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Verificación V12.001 requiere base aislada, no %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

-- Objetos nuevos ausentes (debe devolver 0).
SELECT count(*) AS objetos_restantes
FROM information_schema.tables
WHERE table_schema = 'os_customer'
  AND table_name IN ('invoice_ninja_link_event','invoice_ninja_review_candidate');

-- Columnas aditivas eliminadas (debe devolver 0).
SELECT count(*) AS columnas_restantes
FROM information_schema.columns
WHERE table_schema = 'os_customer'
  AND ((table_name = 'organization' AND column_name IN ('tax_id_cuit','tax_id_cuit_verified_at','tax_id_kind'))
    OR (table_name = 'invoice_ninja_client_link'
        AND column_name IN ('admin_actor_user_id','review_id','unlinked_at','unlinked_by','unlink_reason'))
    OR (table_name = 'invoice_ninja_duplicate_review' AND column_name = 'admin_actor_user_id'));

-- Funciones de V12.001 ausentes (debe devolver 0).
SELECT count(*) AS funciones_restantes
FROM pg_proc p
JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'os_customer'
  AND p.proname IN ('cuit_is_valid','tax_id_kind_for');

-- La auditoría técnica se conserva (no hay resultados esperados; solo información).
SELECT count(*) AS auditoria_conservada FROM os_customer.audit_log;

COMMIT;
