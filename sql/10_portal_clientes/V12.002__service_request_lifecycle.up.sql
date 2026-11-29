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

-- ---------------------------------------------------------------------------
-- Estados del ciclo. Se conservan los valores históricos para no reescribir
-- registros; el flujo PHP solo permite transiciones explícitas.
-- ---------------------------------------------------------------------------

ALTER TABLE os_customer.service_request
    DROP CONSTRAINT IF EXISTS service_request_status_check;

DO $check$
BEGIN
    ALTER TABLE os_customer.service_request
        ADD CONSTRAINT service_request_status_check
        CHECK (status IN (
            'submitted','received','under_review',
            'additional_information_required','needs_info','approved',
            'rejected','cancelled','converted'
        ));
EXCEPTION
    WHEN duplicate_object THEN NULL;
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
    from_status           VARCHAR(24),
    to_status             VARCHAR(24),
    visibility            VARCHAR(16) NOT NULL DEFAULT 'internal'
        CHECK (visibility IN ('internal','client_visible')),
    reason                VARCHAR(64),
    note                  TEXT,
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
-- Privilegios mínimos: el rol operativo ya tiene SELECT/INSERT. Ahora necesita
-- UPDATE acotado para el ciclo y lectura del historial. Sin DDL cluster-wide.
-- ---------------------------------------------------------------------------

DO $priv$
BEGIN
    EXECUTE 'REVOKE ALL ON TABLE os_customer.service_request_event FROM PUBLIC';
    EXECUTE 'GRANT SELECT, INSERT ON TABLE os_customer.service_request_event TO origen_customer';
    EXECUTE 'GRANT USAGE ON SEQUENCE os_customer.service_request_event_id_seq TO origen_customer';
    EXECUTE 'GRANT UPDATE ON TABLE os_customer.service_request TO origen_customer';
END
$priv$;

COMMENT ON TABLE os_customer.service_request_event IS
    'Historial append-only de decisiones, notas internas y mensajes al cliente.';
COMMENT ON COLUMN os_customer.service_request.reference IS
    'Identificador legible entregado al cliente; no representa factura ni pago.';
COMMENT ON COLUMN os_customer.service_request.information_request IS
    'Solicitud de información visible para el cliente. No es una nota interna.';

COMMIT;
