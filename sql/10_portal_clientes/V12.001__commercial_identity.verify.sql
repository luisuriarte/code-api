-- V12.001__commercial_identity.verify.sql
-- Verificación de solo lectura. Todas las consultas deben devolver lo indicado.

BEGIN READ ONLY;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Verificación V12.001 requiere base aislada, no %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

-- 1. Objetos nuevos presentes (debe devolver 2).
SELECT count(*) AS objetos_presentes
FROM information_schema.tables
WHERE table_schema = 'os_customer'
  AND table_name IN ('invoice_ninja_link_event','invoice_ninja_review_candidate');

-- 2. Clave CUIT canónica, tipo explícito y actor administrativo (debe devolver 4).
SELECT table_name, column_name
FROM information_schema.columns
WHERE table_schema = 'os_customer'
  AND ((table_name = 'organization' AND column_name IN ('tax_id_cuit','tax_id_kind'))
    OR (table_name = 'invoice_ninja_client_link' AND column_name = 'admin_actor_user_id')
    OR (table_name = 'invoice_ninja_duplicate_review' AND column_name = 'admin_actor_user_id'))
ORDER BY table_name, column_name;

-- 3. No se duplican datos comerciales en las tablas técnicas (debe devolver 0 filas).
SELECT table_name, column_name
FROM information_schema.columns
WHERE table_schema = 'os_customer'
  AND table_name IN (
      'invoice_ninja_client_link','invoice_ninja_duplicate_review',
      'invoice_ninja_link_event','invoice_ninja_review_candidate'
  )
  AND column_name ~* '(price|amount|total|product|invoice_number|payment|email|legal_name|tax_id)'
ORDER BY table_name, ordinal_position;

-- 4. El CUIT canónico cumple el dígito verificador (debe devolver 0).
SELECT count(*) AS cuit_invalidos
FROM os_customer.organization
WHERE tax_id_cuit IS NOT NULL
  AND NOT os_customer.cuit_is_valid(tax_id_cuit);

-- 5. El tipo declarado coincide con el prefijo y con la presencia de verificador
-- (debe devolver 0). Los valores foreign/unverified nunca tienen CUIT.
SELECT count(*) AS tipos_inconsistentes
FROM os_customer.organization
WHERE tax_id_kind IS NOT NULL
  AND (
      (tax_id_kind IN ('cuit','cuil')
       AND (tax_id_cuit IS NULL OR tax_id_cuit_verified_at IS NULL
            OR os_customer.tax_id_kind_for(tax_id_cuit) IS DISTINCT FROM tax_id_kind))
      OR (tax_id_kind IN ('foreign','unverified') AND tax_id_cuit IS NOT NULL)
      OR tax_id_kind NOT IN ('cuit','cuil','foreign','unverified')
  );

-- 6. No debe quedar UPDATE de tabla completa ni DELETE sobre vínculos/revisiones
-- (debe devolver 0).
SELECT table_name
FROM information_schema.role_table_grants
WHERE grantee = 'origen_customer'
  AND table_schema = 'os_customer'
  AND table_name IN (
      'invoice_ninja_link_event','invoice_ninja_review_candidate',
      'invoice_ninja_client_link','invoice_ninja_duplicate_review'
  )
  AND privilege_type IN ('UPDATE','DELETE')
ORDER BY table_name;

-- 7. UPDATE por columna: 12 en vínculo y 5 en revisión (debe devolver 17).
SELECT count(*) AS columnas_actualizables
FROM information_schema.column_privileges
WHERE grantee = 'origen_customer'
  AND table_schema = 'os_customer'
  AND table_name IN ('invoice_ninja_client_link','invoice_ninja_duplicate_review')
  AND privilege_type = 'UPDATE';

COMMIT;
