-- V14.001__browse_telemetry.up.sql
-- Almacén independiente y append-only de telemetría P1 de Browse.
--
--Decisiones aplicadas:
--  * esquema propio, distinto de catálogos, UVR, os_admin y auditoría;
--  * solo metadatos normalizados por allowlist (sin q, texto libre, IP,
--    User-Agent, cookies, tokens ni datos clínicos);
--  * idempotencia por UNIQUE (event_name, operation_id);
--  * sin eliminación automática ni política de retención ejecutada en P1.
--Aditiva: no modifica estructuras existentes. Reversible solo por revocación
--de privilegios; no se entrega una migración destructiva de reversión.

BEGIN;

DO $guard$
BEGIN
    IF current_database() <> 'origen_codes'
       AND current_database() NOT LIKE 'origen_codes_test%' THEN
        RAISE EXCEPTION 'V14.001 solo aplica a origen_codes o origen_codes_test*: %',
            current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

CREATE SCHEMA IF NOT EXISTS os_browse_telemetry;

CREATE TABLE IF NOT EXISTS os_browse_telemetry.browse_event (
    event_id         UUID         NOT NULL,
    event_name       VARCHAR(80)  NOT NULL,
    event_version    SMALLINT     NOT NULL DEFAULT 1,
    occurred_at_utc  TIMESTAMPTZ  NOT NULL,
    channel          VARCHAR(20)  NOT NULL DEFAULT 'browse',
    request_id       UUID         NOT NULL,
    operation_id     UUID         NOT NULL,
    locale           VARCHAR(12),
    outcome          VARCHAR(20)  NOT NULL,
    has_q            BOOLEAN      NOT NULL DEFAULT false,
    has_filters      BOOLEAN      NOT NULL DEFAULT false,
    filter_keys      JSONB        NOT NULL DEFAULT '[]'::jsonb,
    catalog_codes    JSONB        NOT NULL DEFAULT '[]'::jsonb,
    domain_codes     JSONB        NOT NULL DEFAULT '[]'::jsonb,
    result_count     INTEGER,
    result_status    VARCHAR(20),
    page             INTEGER,
    page_limit       INTEGER,
    cache_hit        BOOLEAN      NOT NULL DEFAULT false,
    reason_code      VARCHAR(40),
    error_code       VARCHAR(40),
    item_key         VARCHAR(140),
    item_kind        VARCHAR(40),
    item_domain      VARCHAR(40),
    catalog_code     VARCHAR(40),

    CONSTRAINT browse_event_pkey PRIMARY KEY (event_id),
    CONSTRAINT browse_event_name_chk CHECK (
        event_name IN (
            'browse.search_executed', 'browse.search_rejected',
            'browse.search_failed', 'browse.item_opened'
        )
    ),
    CONSTRAINT browse_event_channel_chk CHECK (channel = 'browse'),
    CONSTRAINT browse_event_version_chk CHECK (event_version >= 1),
    CONSTRAINT browse_event_locale_chk CHECK (
        locale IS NULL OR locale ~ '^[a-z]{2}([-_][A-Za-z]{2,4})?$'
    ),
    CONSTRAINT browse_event_outcome_chk CHECK (
        outcome IN ('ok', 'no_results', 'rejected', 'failed')
    ),
    CONSTRAINT browse_event_result_chk CHECK (
        (event_name = 'browse.search_executed'
            AND result_status IN ('ok', 'no_results')
            AND result_count IS NOT NULL)
        OR
        (event_name <> 'browse.search_executed'
            AND result_status IS NULL
            AND result_count IS NULL
            AND has_q = false
            AND has_filters = false
            AND filter_keys = '[]'::jsonb
            AND catalog_codes = '[]'::jsonb
            AND domain_codes = '[]'::jsonb)
    ),
    CONSTRAINT browse_event_page_chk CHECK (page IS NULL OR page >= 1),
    CONSTRAINT browse_event_page_limit_chk CHECK (
        page_limit IS NULL OR (page_limit >= 1 AND page_limit <= 100)
    ),
    CONSTRAINT browse_event_reason_chk CHECK (
        (event_name = 'browse.search_rejected'
            AND reason_code IS NOT NULL
            AND reason_code ~ '^[a-z_-]{1,40}$')
        OR (event_name <> 'browse.search_rejected' AND reason_code IS NULL)
    ),
    CONSTRAINT browse_event_error_chk CHECK (
        (event_name = 'browse.search_failed'
            AND error_code IS NOT NULL
            AND error_code ~ '^[a-z_-]{1,40}$')
        OR (event_name <> 'browse.search_failed' AND error_code IS NULL)
    ),
    CONSTRAINT browse_event_item_chk CHECK (
        (event_name = 'browse.item_opened' AND item_key IS NOT NULL
            AND item_key ~ '^[a-z0-9_]+:[A-Za-z0-9_.:-]{1,100}$')
        OR
        (event_name <> 'browse.item_opened'
            AND item_key IS NULL AND item_kind IS NULL
            AND item_domain IS NULL AND catalog_code IS NULL)
    ),
    CONSTRAINT browse_event_kind_chk CHECK (
        item_kind IS NULL OR item_kind ~ '^[a-z_]{1,40}$'
    ),
    CONSTRAINT browse_event_catalog_chk CHECK (
        catalog_code IS NULL OR catalog_code ~ '^[a-z0-9_-]{1,40}$'
    ),
    CONSTRAINT browse_event_operation_uq UNIQUE (event_name, operation_id)
);

CREATE INDEX IF NOT EXISTS browse_event_occurred_idx
    ON os_browse_telemetry.browse_event (occurred_at_utc DESC);
CREATE INDEX IF NOT EXISTS browse_event_name_occurred_idx
    ON os_browse_telemetry.browse_event (event_name, occurred_at_utc DESC);
CREATE INDEX IF NOT EXISTS browse_event_catalog_occurred_idx
    ON os_browse_telemetry.browse_event (catalog_code, occurred_at_utc DESC)
    WHERE catalog_code IS NOT NULL;
CREATE INDEX IF NOT EXISTS browse_event_kind_occurred_idx
    ON os_browse_telemetry.browse_event (item_kind, occurred_at_utc DESC)
    WHERE item_kind IS NOT NULL;
CREATE INDEX IF NOT EXISTS browse_event_catalog_codes_idx
    ON os_browse_telemetry.browse_event USING gin (catalog_codes);
CREATE INDEX IF NOT EXISTS browse_event_domain_codes_idx
    ON os_browse_telemetry.browse_event USING gin (domain_codes);

COMMENT ON SCHEMA os_browse_telemetry IS
    'Telemetría de producto de Browse P1: eventos operativos anónimos, separada de catálogos, UVR, gobernanza y auditoría.';
COMMENT ON TABLE os_browse_telemetry.browse_event IS
    'Eventos P1 de Browse. Append-only; sin persona, sesión persistente ni texto libre.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.event_id IS
    'UUIDv4 generado en backend; identificador técnico del registro, no clave de dedupe.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.request_id IS
    'UUIDv4 efímero de correlación de la solicitud HTTP; no identifica visitante.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.operation_id IS
    'UUIDv4 generado en backend por operación lógica; con event_name forma la unicidad.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.filter_keys IS
    'Solo claves permitidas de filtros normalizados; nunca valores.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.catalog_codes IS
    'Códigos de catálogo publicados, validados contra whitelist.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.domain_codes IS
    'Dominios normalizados, validados contra whitelist.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.item_key IS
    'Clave técnica delÍtem de catálogo abierto; no dato clínico libre.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.item_kind IS
    'kind normalizado por CatalogRepository; no implica prestación salvo lista aprobada.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.reason_code IS
    'Categoría controlada de rechazo; sin valores del request.';
COMMENT ON COLUMN os_browse_telemetry.browse_event.error_code IS
    'Categoría controlada de error técnico; sin SQL ni excepción cruda.';

-- Mínimo privilegio: el rol dedicado se crea fuera de esta migración.
-- Sustituir <ROL_TELEMETRIA> y <ROL_LECTURA_TELEMETRIA> por roles aprobados.
-- La SELECT limitada al writer es una excepción aprobada: PostgreSQL la exige
-- para ON CONFLICT (event_name, operation_id) DO NOTHING.
--   GRANT USAGE ON SCHEMA os_browse_telemetry TO <ROL_TELEMETRIA>;
--   GRANT INSERT ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;
--   GRANT SELECT (event_name, operation_id) ON TABLE os_browse_telemetry.browse_event TO <ROL_TELEMETRIA>;
--   GRANT USAGE ON SCHEMA os_browse_telemetry TO <ROL_LECTURA_TELEMETRIA>;
--   GRANT SELECT ON TABLE os_browse_telemetry.browse_event TO <ROL_LECTURA_TELEMETRIA>;
REVOKE ALL ON SCHEMA os_browse_telemetry FROM PUBLIC;
REVOKE ALL ON TABLE os_browse_telemetry.browse_event FROM PUBLIC;

COMMIT;
