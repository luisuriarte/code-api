-- V13.001__sso_tickets.down.sql
-- Reversión de V13.001. Solo bases origen_codes_portal_clientes*.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para rollback V13.001: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

DROP TABLE IF EXISTS os_customer.sso_nonce;
DROP TABLE IF EXISTS os_customer.sso_ticket;

COMMIT;
