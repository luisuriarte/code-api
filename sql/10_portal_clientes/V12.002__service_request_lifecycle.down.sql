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

-- Solo se restaura la definición V7 si la actual es la conocida por V12.002.
-- Una definición ajena aborta el down en lugar de sobrescribirla.
DO $check$
DECLARE
    v_definicion TEXT;
    v_valor TEXT;
    v_conocidos TEXT[] := ARRAY[
        'received','under_review','needs_info','approved','rejected','converted',
        'submitted','additional_information_required','cancelled'
    ];
BEGIN
    SELECT pg_get_constraintdef(oid) INTO v_definicion
      FROM pg_constraint
     WHERE conrelid = 'os_customer.service_request'::regclass
       AND conname = 'service_request_status_check';

    IF v_definicion IS NULL THEN
        RAISE EXCEPTION 'V12.002 down: no existe service_request_status_check; no se inventa la definición original.'
            USING ERRCODE = '42704';
    END IF;

    FOR v_valor IN
        SELECT (regexp_matches(v_definicion, '''([a-z_]+)''', 'g'))[1]
    LOOP
        IF NOT (v_valor = ANY (v_conocidos)) THEN
            RAISE EXCEPTION 'V12.002 down: definición desconocida de service_request_status_check (%), no se reemplaza.', v_valor
                USING ERRCODE = '42809';
        END IF;
    END LOOP;

    -- Down re-ejecutable: si el CHECK ya está en la definición V7, no se toca.
    IF v_definicion NOT LIKE '%''submitted''%'
       AND v_definicion NOT LIKE '%''additional_information_required''%'
       AND v_definicion NOT LIKE '%''cancelled''%' THEN
        RAISE NOTICE 'V12.002 down: CHECK ya restaurado a la definición V7; sin cambios.';
        RETURN;
    END IF;

    ALTER TABLE os_customer.service_request
        DROP CONSTRAINT service_request_status_check;

    ALTER TABLE os_customer.service_request
        ADD CONSTRAINT service_request_status_check
        CHECK (status IN ('received','under_review','needs_info','approved','rejected','converted'));
END
$check$;

-- Una vez reescritos los estados nuevos, se restaura la anchura de V7.001.
ALTER TABLE os_customer.service_request
    ALTER COLUMN status TYPE VARCHAR(24);

-- Revocación simétrica de los privilegios introducidos por V12.002. V7.001 no
-- concedía UPDATE sobre service_request; el historial desaparece con su tabla.
DO $priv$
BEGIN
    EXECUTE 'REVOKE UPDATE ON TABLE os_customer.service_request FROM origen_customer';
    EXECUTE 'REVOKE UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id, '
         || 'resolution_note, information_request, information_answer, '
         || 'information_requested_at, information_answered_at, updated_at) '
         || 'ON TABLE os_customer.service_request FROM origen_customer';
    EXECUTE 'REVOKE ALL ON TABLE os_customer.service_request_event FROM origen_customer';
    EXECUTE 'REVOKE ALL ON SEQUENCE os_customer.service_request_event_id_seq FROM origen_customer';
END
$priv$;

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
