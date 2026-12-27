-- provision_customer_organization.sql
-- Aprovisionamiento AUTORIZADO de una organización de cliente y de su primer
-- owner en la base aislada del portal de clientes (esquema os_customer).
--
-- NO ejecutar sin autorización explícita. Probar antes en
-- origen_codes_portal_clientes_test con datos ficticios.
--
-- Ejecución (requiere psql por el uso de variables y \gset):
--   psql -v ON_ERROR_STOP=1 \
--     -v org_code='CLI-NUEVA' \
--     -v legal_name='Clínica Ejemplo S.R.L.' \
--     -v display_name='Clínica Ejemplo' \
--     -v owner_email='owner.ejemplo@origen.ar' \
--     -v invite_token_hash='<sha256-hex-del-token>' \
--     -v invite_expires_at='2026-12-30T12:00:00Z' \
--     -f tools/sql/portal_clientes/provision_customer_organization.sql
--
-- Variables obligatorias:
--   org_code, legal_name, display_name, owner_email,
--   invite_token_hash (SHA-256 hex de 64 caracteres), invite_expires_at
-- Variables opcionales (valores por defecto si no se pasan):
--   country_code ('AR'), kind ('institution'), tax_id_normalized (''),
--   tax_id_cuit (''), tax_id_kind (''), tax_id_verified (false), invited_by ('')
-- Si se informa tax_id_cuit/tax_id_kind ('cuit' o 'cuil'), tax_id_verified
-- debe ser true para cumplir el CHECK de V12.001. invited_by, si se informa,
-- debe ser un os_customer.app_user.id existente.
--
-- Generar token y hash sin almacenar el token en claro:
--   php -r '$raw = bin2hex(random_bytes(32)); echo "TOKEN=" . $raw . PHP_EOL . "HASH=" . hash("sha256", $raw) . PHP_EOL;'
-- El TOKEN en claro viaja SOLO por correo al owner en
-- /portal-clientes/{locale}/invitations/{token}; nunca se guarda ni se loguea.
-- Al aceptar, AuthService::acceptInvitation() crea os_customer.app_user y
-- os_customer.membership con rol organization_owner y audita invitation.accepted.
-- Desde entonces el owner invita al resto en /portal-clientes/{locale}/members.

\set ON_ERROR_STOP on
\if :{?country_code}
\else
    \set country_code AR
\endif
\if :{?kind}
\else
    \set kind institution
\endif
\if :{?tax_id_normalized}
\else
    \set tax_id_normalized ''
\endif
\if :{?tax_id_cuit}
\else
    \set tax_id_cuit ''
\endif
\if :{?tax_id_kind}
\else
    \set tax_id_kind ''
\endif
\if :{?tax_id_verified}
\else
    \set tax_id_verified false
\endif
\if :{?invited_by}
\else
    \set invited_by ''
\endif

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para aprovisionamiento de cliente: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

INSERT INTO os_customer.organization (
    code, legal_name, display_name, country, kind, status,
    tax_id_normalized, tax_id_cuit, tax_id_kind, tax_id_cuit_verified_at
) VALUES (
    :'org_code', :'legal_name', :'display_name', :'country_code', :'kind', 'active',
    NULLIF(:'tax_id_normalized', ''),
    NULLIF(:'tax_id_cuit', ''),
    NULLIF(:'tax_id_kind', ''),
    CASE WHEN :tax_id_verified THEN now() ELSE NULL END
)
RETURNING id AS organization_id \gset

INSERT INTO os_customer.invitation (
    organization_id, email, role_code, token_hash, status, expires_at, invited_by
) VALUES (
    :organization_id, :'owner_email', 'organization_owner', :'invite_token_hash', 'pending',
    :'invite_expires_at'::timestamptz,
    NULLIF(:'invited_by', '')::bigint
)
RETURNING id AS invitation_id \gset

INSERT INTO os_customer.audit_log (actor_user_id, organization_id, action, object_type, object_id, context)
VALUES (
    NULLIF(:'invited_by', '')::bigint, :organization_id,
    'organization_created', 'organization', :'org_code',
    jsonb_build_object('provisioned_by', 'sql')
);

INSERT INTO os_customer.audit_log (actor_user_id, organization_id, action, object_type, object_id, context)
VALUES (
    NULLIF(:'invited_by', '')::bigint, :organization_id,
    'invitation.created', 'invitation', :invitation_id::text,
    jsonb_build_object('role_code', 'organization_owner')
);

SELECT o.id AS organization_id, o.code, o.display_name, i.email AS owner_email,
       i.role_code, i.status AS invitation_status, i.expires_at
FROM os_customer.organization o
JOIN os_customer.invitation i ON i.organization_id = o.id
WHERE o.id = :organization_id;

COMMIT;
