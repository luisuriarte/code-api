-- anexo6b2_organizaciones.sql
-- Fixture de SOLO PRUEBA para el anexo 6B-2 (validación de matching y campos).
-- NO es una migración versionada: no está en la secuencia V5…V12 y nunca debe
-- aplicarse en producción.
-- Ejecutar SOLO en origen_codes_portal_clientes (la base de la acta 6B, con
-- V12.001 aplicada). NO en origen_codes_portal_clientes_test: esa base no tiene
-- las columnas tax_id_cuit/tax_id_kind/tax_id_cuit_verified_at. Los guards lo
-- impiden y explican el error. El responsable lo ejecuta; el asistente no
-- accede al VPS.

\set ON_ERROR_STOP on

BEGIN;

DO $guard$
BEGIN
    IF current_database() <> 'origen_codes_portal_clientes' THEN
        RAISE EXCEPTION 'Fixture 6B-2: base no permitida: %. Usar origen_codes_portal_clientes', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

DO $schema$
DECLARE
    v_missing TEXT;
BEGIN
    SELECT string_agg(t.col, ', ') INTO v_missing
    FROM unnest(ARRAY['tax_id_cuit', 'tax_id_kind', 'tax_id_cuit_verified_at']) AS t(col)
    WHERE NOT EXISTS (
        SELECT 1
        FROM information_schema.columns
        WHERE table_schema = 'os_customer'
          AND table_name = 'organization'
          AND column_name = t.col
    );

    IF v_missing IS NOT NULL THEN
        RAISE EXCEPTION
            'Fixture 6B-2: columnas faltantes en %: % (requiere V12.001; no usar _test)',
            current_database(), v_missing
            USING ERRCODE = '42703';
    END IF;
END
$schema$;

-- ---------------------------------------------------------------------------
-- Organizaciones ficticias A…D. Los CUITs son válidos (Cuit::isValid) y
-- distintos. tax_id_cuit se guarda en 11 dígitos canónicos, con tipo 'cuit' y
-- fecha de verificación, cumpliendo los CHECK de V12.001.
-- ON CONFLICT (code) DO NOTHING hace el script reejecutable: no sobrescribe
-- organizaciones ya creadas. Si otro `code` usara el mismo CUIT, el índice
-- único organization_tax_id_cuit_uq detiene la ejecución (correcto: revisar).
-- ---------------------------------------------------------------------------

INSERT INTO os_customer.organization (
    code, legal_name, display_name,
    tax_id_normalized, tax_id_cuit, tax_id_kind, tax_id_cuit_verified_at,
    country, kind, status
)
VALUES
    (
        'ANEXO6B2-A',
        'Clínica Aurora Ficticia S.R.L.',
        'Clínica Aurora Ficticia S.R.L.',
        '30311100005', '30311100005', 'cuit', now(),
        'AR', 'institution', 'active'
    ),
    (
        'ANEXO6B2-B',
        'Centro Médico Beta Ficticio S.A.',
        'Centro Médico Beta Ficticio S.A.',
        '30311100048', '30311100048', 'cuit', now(),
        'AR', 'institution', 'active'
    ),
    (
        'ANEXO6B2-C',
        'Instituto Diagnóstico Ficticio S.R.L.',
        'Instituto Diagnóstico Ficticio S.R.L.',
        '30311100056', '30311100056', 'cuit', now(),
        'AR', 'institution', 'active'
    ),
    (
        'ANEXO6B2-D',
        'Laboratorio Delta Ficticio S.A.',
        'Laboratorio Delta Ficticio S.A.',
        '30311100099', '30311100099', 'cuit', now(),
        'AR', 'institution', 'active'
    )
ON CONFLICT (code) DO NOTHING;

COMMIT;

-- Mapeo A…D -> id real para completar E3 del anexo.
SELECT v.muestra AS org, o.id, o.code, o.legal_name, o.tax_id_cuit, o.tax_id_kind
FROM (VALUES
    ('A', 'ANEXO6B2-A'),
    ('B', 'ANEXO6B2-B'),
    ('C', 'ANEXO6B2-C'),
    ('D', 'ANEXO6B2-D')
) AS v(muestra, code)
JOIN os_customer.organization o ON o.code = v.code
ORDER BY v.muestra;

-- ---------------------------------------------------------------------------
-- Rollback SOLO antes de ejecutar los casos C1…C8. Después de las búsquedas,
-- invoice_ninja_link_event y audit_log referencian la organización con
-- ON DELETE RESTRICT: no borrar, conservar como evidencia.
--
-- DELETE FROM os_customer.organization WHERE code LIKE 'ANEXO6B2-%';
-- ---------------------------------------------------------------------------
