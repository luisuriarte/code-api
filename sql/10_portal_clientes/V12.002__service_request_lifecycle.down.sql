-- V12.002__service_request_lifecycle.down.sql
-- Reversible sin borrar solicitudes. Los estados nuevos se equivalen a los
-- históricos antes de restaurar el CHECK original; la auditoría se conserva.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V12.002 down: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

UPDATE os_customer.service_request
SET status = CASE status
    WHEN 'submitted' THEN 'received'
    WHEN 'additional_information_required' THEN 'needs_info'
    WHEN 'cancelled' THEN 'rejected'
    ELSE status
END
WHERE status IN ('submitted','additional_information_required','cancelled');

ALTER TABLE os_customer.service_request
    DROP CONSTRAINT IF EXISTS service_request_status_check;

DO $check$
BEGIN
    ALTER TABLE os_customer.service_request
        ADD CONSTRAINT service_request_status_check
        CHECK (status IN ('received','under_review','needs_info','approved','rejected','converted'));
EXCEPTION
    WHEN duplicate_object THEN NULL;
END
$check$;

DROP TABLE IF EXISTS os_customer.service_request_event;

DROP INDEX IF EXISTS os_customer.service_request_status_created_idx;
DROP INDEX IF EXISTS os_customer.service_request_reference_uq;

ALTER TABLE os_customer.service_request
    DROP CONSTRAINT IF EXISTS service_request_reference_format,
    DROP COLUMN IF EXISTS admin_actor_user_id,
    DROP COLUMN IF EXISTS resolution_note,
    DROP COLUMN IF EXISTS information_answered_at,
    DROP COLUMN IF EXISTS information_requested_at,
    DROP COLUMN IF EXISTS information_answer,
    DROP COLUMN IF EXISTS information_request,
    DROP COLUMN IF EXISTS reference;

COMMIT;
