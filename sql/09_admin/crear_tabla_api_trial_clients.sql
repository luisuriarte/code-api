-- =============================================================================
-- Tabla de claves Demo / Trial (10 días) por email para api.origen.ar.
--
-- Se mantiene separada de public.api_clients para conservar intacto el esquema
-- original de api_clients y registrar fecha de inicio, vencimiento y email
-- único por solicitante.
-- =============================================================================

BEGIN;

CREATE TABLE IF NOT EXISTS public.api_trial_clients (
    id SERIAL PRIMARY KEY,
    email_normalized VARCHAR(254) NOT NULL UNIQUE,
    organization_name VARCHAR(150) NOT NULL,
    contact_name VARCHAR(150) NOT NULL,
    country VARCHAR(64) NOT NULL DEFAULT '',
    service_request_reference VARCHAR(64) NOT NULL DEFAULT '',
    key_prefix VARCHAR(16) NOT NULL,
    key_hash CHAR(64) NOT NULL UNIQUE,
    rate_limit_per_second INT NOT NULL DEFAULT 1,
    daily_limit INT NOT NULL DEFAULT 100,
    started_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    expires_at TIMESTAMPTZ NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_api_trial_clients_prefix_active
    ON public.api_trial_clients (key_prefix, is_active);

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'origen_api') THEN
        GRANT SELECT, INSERT ON TABLE public.api_trial_clients TO origen_api;
        GRANT USAGE, SELECT ON SEQUENCE public.api_trial_clients_id_seq TO origen_api;
    END IF;
END $$;

COMMIT;
