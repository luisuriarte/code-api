-- V12.002__service_request_lifecycle.up.sql
-- Fase 2: ciclo validado de solicitudes de servicios sobre tablas existentes.
-- No crea un módulo paralelo, no publica precios, no factura y no habilita
-- accesos. Aditivo y reversible. Solo bases origen_codes_portal_clientes*.
-- NO ejecutar sin acta y backup.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V12.002: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

-- V7.001 definía status VARCHAR(24), pero el estado canónico
-- 'additional_information_required' tiene 30 caracteres. Se amplía antes de
-- instalar el CHECK y de escribir cualquier solicitud con el nuevo ciclo.
ALTER TABLE os_customer.service_request
    ALTER COLUMN status TYPE VARCHAR(32);

-- ---------------------------------------------------------------------------
-- Estados del ciclo. La definición original de V7.001 es:
--   CHECK (status IN ('received','under_review','needs_info','approved',
--                     'rejected','converted'))
-- Se reemplaza solo si la restricción existente contiene exclusivamente los
-- seis valores históricos (o los nueve ya instalados por V12.002). Cualquier
-- definición desconocida aborta la migración: nunca se descarta un CHECK
-- ajeno con DROP CONSTRAINT IF EXISTS indiscriminado.
-- ---------------------------------------------------------------------------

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
        RAISE EXCEPTION 'V12.002: no existe service_request_status_check; no se crea una restricción sobre una definición desconocida.'
            USING ERRCODE = '42704';
    END IF;

    FOR v_valor IN
        SELECT (regexp_matches(v_definicion, '''([a-z_]+)''', 'g'))[1]
    LOOP
        IF NOT (v_valor = ANY (v_conocidos)) THEN
            RAISE EXCEPTION 'V12.002: definición desconocida de service_request_status_check (%), no se reemplaza.', v_valor
                USING ERRCODE = '42809';
        END IF;
    END LOOP;

    FOREACH v_valor IN ARRAY ARRAY[
        'received','under_review','needs_info','approved','rejected','converted'
    ] LOOP
        IF v_definicion NOT LIKE '%''' || v_valor || '''%' THEN
            RAISE EXCEPTION 'V12.002: falta el estado histórico % en service_request_status_check.', v_valor
                USING ERRCODE = '42809';
        END IF;
    END LOOP;

    ALTER TABLE os_customer.service_request
        DROP CONSTRAINT service_request_status_check;

    ALTER TABLE os_customer.service_request
        ADD CONSTRAINT service_request_status_check
        CHECK (status IN (
            'submitted','received','under_review',
            'additional_information_required','needs_info','approved',
            'rejected','cancelled','converted'
        ));
END
$check$;

ALTER TABLE os_customer.service_request
    ADD COLUMN IF NOT EXISTS reference VARCHAR(32),
    ADD COLUMN IF NOT EXISTS information_request TEXT,
    ADD COLUMN IF NOT EXISTS information_answer TEXT,
    ADD COLUMN IF NOT EXISTS information_requested_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS information_answered_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS resolution_note TEXT,
    ADD COLUMN IF NOT EXISTS admin_actor_user_id BIGINT;

-- Participantes de la comunicación: el solicitante del portal-clientes o el
-- operador del panel /admin. Nunca se cruza identidad entre sesiones.
DO $check$
BEGIN
    ALTER TABLE os_customer.service_request
        ADD CONSTRAINT service_request_reference_format
        CHECK (reference IS NULL OR reference ~ '^SR-[A-Z0-9]{8}$');
EXCEPTION
    WHEN duplicate_object THEN NULL;
END
$check$;

CREATE UNIQUE INDEX IF NOT EXISTS service_request_reference_uq
    ON os_customer.service_request (reference)
    WHERE reference IS NOT NULL;

CREATE INDEX IF NOT EXISTS service_request_status_created_idx
    ON os_customer.service_request (status, created_at DESC);

-- ---------------------------------------------------------------------------
-- Historial append-only. Las notas internas nunca son visibles para el cliente;
-- los mensajes al cliente se marcan explícitamente como 'client_visible'.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS os_customer.service_request_event (
    id                    BIGSERIAL PRIMARY KEY,
    request_id            BIGINT NOT NULL
        REFERENCES os_customer.service_request(id) ON DELETE CASCADE,
    operation             VARCHAR(32) NOT NULL
        CHECK (operation IN ('created','status_changed','information_requested',
                             'information_answered','note_added')),
    from_status           VARCHAR(32),
    to_status             VARCHAR(32),
    visibility            VARCHAR(16) NOT NULL DEFAULT 'internal'
        CHECK (visibility IN ('internal','client_visible')),
    reason                VARCHAR(64),
    note                  TEXT,
    context               JSONB NOT NULL DEFAULT '{}'::jsonb,
    actor_user_id         BIGINT,
    actor_admin_user_id   BIGINT,
    occurred_at           TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT service_request_event_status_from
        CHECK (from_status IS NULL OR from_status IN (
            'submitted','received','under_review',
            'additional_information_required','needs_info','approved',
            'rejected','cancelled','converted'
        )),
    CONSTRAINT service_request_event_status_to
        CHECK (to_status IS NULL OR to_status IN (
            'submitted','received','under_review',
            'additional_information_required','needs_info','approved',
            'rejected','cancelled','converted'
        ))
);

CREATE INDEX IF NOT EXISTS service_request_event_request_idx
    ON os_customer.service_request_event (request_id, occurred_at DESC);

-- ---------------------------------------------------------------------------
-- Privilegios mínimos: V7.001 dio SELECT/INSERT sobre service_request. V12.002
-- sustituye cualquier UPDATE de tabla completa heredado de una ejecución previa
-- por un UPDATE por columna con las diez columnas que el ciclo realmente
-- escribe. organization_id, requested_by, note y created_at quedan fuera.
-- El historial es append-only a nivel de privilegios: SELECT e INSERT, sin
-- UPDATE ni DELETE. Sin DDL cluster-wide y sin roles nuevos.
-- ---------------------------------------------------------------------------

DO $priv$
BEGIN
    EXECUTE 'REVOKE ALL ON TABLE os_customer.service_request_event FROM PUBLIC';
    EXECUTE 'GRANT SELECT, INSERT ON TABLE os_customer.service_request_event TO origen_customer';
    EXECUTE 'GRANT USAGE ON SEQUENCE os_customer.service_request_event_id_seq TO origen_customer';

    EXECUTE 'REVOKE UPDATE ON TABLE os_customer.service_request FROM origen_customer';
    EXECUTE 'GRANT UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id, '
         || 'resolution_note, information_request, information_answer, '
         || 'information_requested_at, information_answered_at, updated_at) '
         || 'ON TABLE os_customer.service_request TO origen_customer';
END
$priv$;

COMMENT ON TABLE os_customer.service_request_event IS
    'Historial append-only de decisiones, notas internas y mensajes al cliente.';
COMMENT ON COLUMN os_customer.service_request.reference IS
    'Identificador legible entregado al cliente; no representa factura ni pago.';
COMMENT ON COLUMN os_customer.service_request.information_request IS
    'Solicitud de información visible para el cliente. No es una nota interna.';
COMMENT ON COLUMN os_customer.service_request_event.context IS
    'Metadatos técnicos sin secretos ni datos personales; no es una nota visible.';

COMMIT;
