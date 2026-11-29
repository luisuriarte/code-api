-- V12.001__commercial_identity.up.sql
-- Fase 1: identificación comercial por CUIT y vinculación organización ↔ cliente.
-- Aditiva y reversible. No crea clientes en Invoice Ninja ni duplica datos
-- comerciales: solo claves canónicas, identificadores opacos y metadatos técnicos.
-- NO ejecutar sin acta y backup. Solo bases origen_codes_portal_clientes*.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V12.001: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

-- ---------------------------------------------------------------------------
-- Validación canónica de identificadores argentinos de 11 dígitos en base.
-- IMMUTABLE: misma entrada, misma salida. No inventa identidad comercial;
-- solo valida el dígito verificador. El tipo (`cuit`, `cuil`, `foreign`,
-- `unverified`) se registra explícitamente en organization.tax_id_kind.
-- ---------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION os_customer.cuit_is_valid(p_value TEXT)
RETURNS BOOLEAN
LANGUAGE plpgsql
IMMUTABLE
STRICT
AS $fn$
DECLARE
    v_digits TEXT := regexp_replace(p_value, '\D', '', 'g');
    v_sum INTEGER := 0;
    v_weights INTEGER[] := ARRAY[5,4,3,2,7,6,5,4,3,2];
    v_expected INTEGER;
    v_i INTEGER;
BEGIN
    IF char_length(v_digits) <> 11 THEN
        RETURN false;
    END IF;

    FOR v_i IN 1..10 LOOP
        v_sum := v_sum + (substr(v_digits, v_i, 1)::INTEGER * v_weights[v_i]);
    END LOOP;

    IF v_sum % 11 = 0 THEN
        v_expected := 0;
    ELSE
        v_expected := 11 - (v_sum % 11);
    END IF;

    RETURN v_expected <= 9 AND v_expected = substr(v_digits, 11, 1)::INTEGER;
END
$fn$;

-- El mismo valor de 11 dígitos puede ser CUIT o CUIL: se distingue por prefijo.
-- Los identificadores extranjeros y los no verificados no se inventan: nunca
-- se escriben en tax_id_cuit y se registran con su tipo explícito.
CREATE OR REPLACE FUNCTION os_customer.tax_id_kind_for(p_value TEXT)
RETURNS TEXT
LANGUAGE sql
IMMUTABLE
STRICT
AS $fn$
    SELECT CASE
        WHEN os_customer.cuit_is_valid(p_value)
             AND left(regexp_replace(p_value, '\D', '', 'g'), 2) IN ('30','33','34') THEN 'cuit'
        WHEN os_customer.cuit_is_valid(p_value)
             AND left(regexp_replace(p_value, '\D', '', 'g'), 2) IN ('20','23','24','27') THEN 'cuil'
        ELSE NULL
    END
$fn$;

-- ---------------------------------------------------------------------------
-- Organización: clave CUIT canónica opcional. Las organizaciones extranjeras
-- o profesionales pueden no tener CUIT; por eso la columna es nullable.
-- ---------------------------------------------------------------------------

ALTER TABLE os_customer.organization
    ADD COLUMN IF NOT EXISTS tax_id_cuit VARCHAR(11),
    ADD COLUMN IF NOT EXISTS tax_id_cuit_verified_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS tax_id_kind VARCHAR(16);

DO $check$
BEGIN
    ALTER TABLE os_customer.organization
        ADD CONSTRAINT organization_tax_id_cuit_format
        CHECK (tax_id_cuit IS NULL OR tax_id_cuit ~ '^[0-9]{11}$');
EXCEPTION
    WHEN duplicate_object THEN NULL;
END
$check$;

DO $check$
BEGIN
    ALTER TABLE os_customer.organization
        ADD CONSTRAINT organization_tax_id_cuit_valid
        CHECK (tax_id_cuit IS NULL OR os_customer.cuit_is_valid(tax_id_cuit));
EXCEPTION
    WHEN duplicate_object THEN NULL;
END
$check$;

-- Tipo explícito: cuit/cuil exigen verificador y dígito verificador coherente;
-- foreign/unverified nunca pueden portar un CUIT canónico. NULL significa
-- "no informado", no "CUIT válido".
DO $check$
BEGIN
    ALTER TABLE os_customer.organization
        ADD CONSTRAINT organization_tax_id_kind_check
        CHECK (
            tax_id_kind IS NULL
            OR (
                tax_id_kind IN ('cuit','cuil')
                AND tax_id_cuit IS NOT NULL
                AND tax_id_cuit_verified_at IS NOT NULL
                AND tax_id_kind = os_customer.tax_id_kind_for(tax_id_cuit)
            )
            OR (
                tax_id_kind IN ('foreign','unverified')
                AND tax_id_cuit IS NULL
            )
        );
EXCEPTION
    WHEN duplicate_object THEN NULL;
END
$check$;

CREATE INDEX IF NOT EXISTS organization_tax_id_cuit_idx
    ON os_customer.organization (tax_id_cuit)
    WHERE tax_id_cuit IS NOT NULL;

-- Unicidad solo si los datos actuales lo permiten. Si hay duplicados, se
-- conserva el índice no único y la resolución queda para revisión humana.
DO $unique$
DECLARE
    v_duplicates BIGINT := 0;
BEGIN
    SELECT count(*) INTO v_duplicates
    FROM (
        SELECT tax_id_cuit
        FROM os_customer.organization
        WHERE tax_id_cuit IS NOT NULL
        GROUP BY tax_id_cuit
        HAVING count(*) > 1
    ) AS duplicated;

    IF v_duplicates = 0 THEN
        CREATE UNIQUE INDEX IF NOT EXISTS organization_tax_id_cuit_uq
            ON os_customer.organization (tax_id_cuit)
            WHERE tax_id_cuit IS NOT NULL;
    ELSE
        RAISE NOTICE 'V12.001: % CUIT duplicados; no se crea índice único. Revisión humana requerida.', v_duplicates;
    END IF;
END
$unique$;

-- ---------------------------------------------------------------------------
-- Vínculo: historial, desvinculación lógica y actor administrativo.
-- ---------------------------------------------------------------------------

ALTER TABLE os_customer.invoice_ninja_client_link
    ADD COLUMN IF NOT EXISTS admin_actor_user_id BIGINT,
    ADD COLUMN IF NOT EXISTS review_id BIGINT
        REFERENCES os_customer.invoice_ninja_duplicate_review(id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS unlinked_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS unlinked_by BIGINT,
    ADD COLUMN IF NOT EXISTS unlink_reason TEXT;

ALTER TABLE os_customer.invoice_ninja_duplicate_review
    ADD COLUMN IF NOT EXISTS admin_actor_user_id BIGINT;

ALTER TABLE os_customer.audit_log
    ADD COLUMN IF NOT EXISTS actor_admin_user_id BIGINT;

-- Un cliente Invoice Ninja no puede estar activo en dos organizaciones.
-- Si existe conflicto previo, se documenta y se deja a revisión humana.
DO $unique$
DECLARE
    v_duplicates BIGINT := 0;
BEGIN
    SELECT count(*) INTO v_duplicates
    FROM (
        SELECT invoice_ninja_client_id
        FROM os_customer.invoice_ninja_client_link
        WHERE status = 'active'
        GROUP BY invoice_ninja_client_id
        HAVING count(*) > 1
    ) AS duplicated;

    IF v_duplicates = 0 THEN
        CREATE UNIQUE INDEX IF NOT EXISTS invoice_ninja_link_client_active_uq
            ON os_customer.invoice_ninja_client_link (invoice_ninja_client_id)
            WHERE status = 'active';
    ELSE
        RAISE NOTICE 'V12.001: % clientes Invoice Ninja vinculados a varias organizaciones; no se crea índice único. Revisión humana requerida.', v_duplicates;
    END IF;
END
$unique$;

CREATE TABLE IF NOT EXISTS os_customer.invoice_ninja_link_event (
    id                    BIGSERIAL PRIMARY KEY,
    organization_id       BIGINT NOT NULL
        REFERENCES os_customer.organization(id) ON DELETE RESTRICT,
    link_id               BIGINT,
    operation             VARCHAR(32) NOT NULL
        CHECK (operation IN ('search','tax_id_updated','link_created','linked_from_review',
                             'unlinked','conflict','review_requested','review_resolved')),
    from_client_id        VARCHAR(64),
    to_client_id          VARCHAR(64),
    actor_user_id         BIGINT,
    actor_admin_user_id   BIGINT,
    result                VARCHAR(20) NOT NULL DEFAULT 'success'
        CHECK (result IN ('success','denied','failure')),
    context               JSONB NOT NULL DEFAULT '{}'::jsonb,
    occurred_at           TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS invoice_ninja_link_event_org_idx
    ON os_customer.invoice_ninja_link_event (organization_id, occurred_at DESC);

-- Alternativas de una revisión ambigua. Solo identificadores opacos: ni razón
-- social, ni correo, ni datos de facturación.
CREATE TABLE IF NOT EXISTS os_customer.invoice_ninja_review_candidate (
    id                    BIGSERIAL PRIMARY KEY,
    review_id             BIGINT NOT NULL
        REFERENCES os_customer.invoice_ninja_duplicate_review(id) ON DELETE CASCADE,
    candidate_client_id   VARCHAR(64) NOT NULL,
    candidate_contact_id  VARCHAR(64),
    match_reason          VARCHAR(32) NOT NULL
        CHECK (match_reason IN ('tax_id','legal_name','contact_email','manual')),
    rank                  INTEGER NOT NULL DEFAULT 1 CHECK (rank BETWEEN 1 AND 20),
    created_at            TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (review_id, candidate_client_id)
);

-- ---------------------------------------------------------------------------
-- Privilegios explícitos: sin ALTER DEFAULT PRIVILEGES.
-- Los permisos funcionales de la sección comercial pertenecen a os_admin
-- (panel de colaboradores) y se preparan en sql/09_admin/fase3_comercial_permisos.sql.
-- V6.001 concedió UPDATE y DELETE de tabla completa sobre vínculos y revisiones.
-- V12.001 reduce ese baseline: sin DELETE (no existe borrado físico en el flujo)
-- y UPDATE solo sobre las columnas que el ciclo administrativo escribe.
-- organization mantiene el GRANT de V5.001: el mismo rol SQL atiende ambos
-- portales, por lo que la separación admin/cliente la aplica RBAC en PHP.
-- No se crean roles ni ALTER DEFAULT PRIVILEGES.
-- ---------------------------------------------------------------------------

DO $priv$
BEGIN
    EXECUTE 'REVOKE ALL ON TABLE os_customer.invoice_ninja_link_event FROM PUBLIC';
    EXECUTE 'GRANT SELECT, INSERT ON TABLE os_customer.invoice_ninja_link_event TO origen_customer';
    EXECUTE 'GRANT USAGE ON SEQUENCE os_customer.invoice_ninja_link_event_id_seq TO origen_customer';

    EXECUTE 'REVOKE ALL ON TABLE os_customer.invoice_ninja_review_candidate FROM PUBLIC';
    EXECUTE 'GRANT SELECT, INSERT ON TABLE os_customer.invoice_ninja_review_candidate TO origen_customer';
    EXECUTE 'GRANT USAGE ON SEQUENCE os_customer.invoice_ninja_review_candidate_id_seq TO origen_customer';

    EXECUTE 'REVOKE UPDATE ON TABLE os_customer.invoice_ninja_client_link FROM origen_customer';
    EXECUTE 'REVOKE UPDATE (invoice_ninja_client_id, status, matched_by, match_confidence, '
         || 'admin_actor_user_id, reviewed_by, reviewed_at, review_id, notes, '
         || 'unlinked_at, unlinked_by, unlink_reason) '
         || 'ON TABLE os_customer.invoice_ninja_client_link FROM origen_customer';
    EXECUTE 'GRANT UPDATE (invoice_ninja_client_id, status, matched_by, match_confidence, '
         || 'admin_actor_user_id, reviewed_by, reviewed_at, review_id, notes, '
         || 'unlinked_at, unlinked_by, unlink_reason) '
         || 'ON TABLE os_customer.invoice_ninja_client_link TO origen_customer';
    EXECUTE 'REVOKE DELETE ON TABLE os_customer.invoice_ninja_client_link FROM origen_customer';

    EXECUTE 'REVOKE UPDATE ON TABLE os_customer.invoice_ninja_duplicate_review FROM origen_customer';
    EXECUTE 'REVOKE UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id, resolution_note) '
         || 'ON TABLE os_customer.invoice_ninja_duplicate_review FROM origen_customer';
    EXECUTE 'GRANT UPDATE (status, reviewed_by, reviewed_at, admin_actor_user_id, resolution_note) '
         || 'ON TABLE os_customer.invoice_ninja_duplicate_review TO origen_customer';
    EXECUTE 'REVOKE DELETE ON TABLE os_customer.invoice_ninja_duplicate_review FROM origen_customer';
END
$priv$;

COMMENT ON TABLE os_customer.invoice_ninja_link_event IS
    'Historial append-only de altas, bajas y conflictos de vinculación comercial.';
COMMENT ON COLUMN os_customer.organization.tax_id_cuit IS
    'CUIT o CUIL argentino canónico de 11 dígitos; solo cuando tax_id_kind es cuit o cuil. No es dato comercial de verdad.';
COMMENT ON COLUMN os_customer.organization.tax_id_kind IS
    'Tipo explícito: cuit, cuil, foreign o unverified. Nunca se infiere del correo ni se usa para vinculación automática.';

COMMIT;
