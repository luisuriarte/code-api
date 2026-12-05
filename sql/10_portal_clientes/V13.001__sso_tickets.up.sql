-- V13.001__sso_tickets.up.sql
-- Tablas para tickets SSO de un solo uso y nonces anti-replay entre
-- Origen Salud (/portal-clientes) y FreeScout (OrigenSaludSso).
-- Aditiva y reversible. Solo bases origen_codes_portal_clientes*.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V13.001: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

CREATE TABLE IF NOT EXISTS os_customer.sso_ticket (
    id              BIGSERIAL PRIMARY KEY,
    token_hash      VARCHAR(64)  NOT NULL UNIQUE,
    user_id         BIGINT       NOT NULL REFERENCES os_customer.app_user(id) ON DELETE CASCADE,
    organization_id BIGINT       NOT NULL REFERENCES os_customer.organization(id) ON DELETE CASCADE,
    audience        VARCHAR(120) NOT NULL,
    expires_at      TIMESTAMPTZ  NOT NULL,
    consumed_at     TIMESTAMPTZ,
    consumed_ip_hash VARCHAR(64),
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS sso_ticket_user_org_idx
    ON os_customer.sso_ticket (user_id, organization_id, created_at DESC);
CREATE INDEX IF NOT EXISTS sso_ticket_expires_idx
    ON os_customer.sso_ticket (expires_at)
    WHERE consumed_at IS NULL;

CREATE TABLE IF NOT EXISTS os_customer.sso_nonce (
    nonce_hash  VARCHAR(64)  PRIMARY KEY,
    audience    VARCHAR(120) NOT NULL,
    expires_at  TIMESTAMPTZ  NOT NULL,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS sso_nonce_expires_idx
    ON os_customer.sso_nonce (expires_at);

DO $grants$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'origen_customer') THEN
        GRANT SELECT, INSERT, UPDATE ON TABLE
            os_customer.sso_ticket,
            os_customer.sso_nonce
        TO origen_customer;
        GRANT USAGE, SELECT ON SEQUENCE
            os_customer.sso_ticket_id_seq
        TO origen_customer;
    END IF;
END
$grants$;

COMMENT ON TABLE os_customer.sso_ticket IS
    'Tickets SSO de un solo uso (hash SHA-256) emitidos para FreeScout; TTL <= 60s.';
COMMENT ON TABLE os_customer.sso_nonce IS
    'Registro de nonces HMAC-SHA256 consumidos en /api/sso/consume para evitar replay.';

COMMIT;
