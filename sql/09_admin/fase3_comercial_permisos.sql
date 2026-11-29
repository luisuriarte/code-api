-- =====================================================================
-- Permisos de la sección comercial (Fases 1 y 2 de Invoice Ninja)
-- =====================================================================
-- PREPARADO, NO EJECUTADO. Requiere acta nueva, backup y verificación.
-- Solo agrega tres permisos al catálogo existente de os_admin y los
-- concede a superadmin. No crea clientes, no duplica datos comerciales
-- y no modifica catálogos, API pública ni roles distintos de superadmin.
-- =====================================================================

BEGIN;

DO $guard$
BEGIN
    IF current_database() <> 'origen_codes' THEN
        RAISE EXCEPTION 'Permisos comerciales requieren la base exacta origen_codes, no %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

INSERT INTO os_admin.permission (code, description) VALUES
    ('commercial.link.read',    'Consultar vínculos comerciales de organizaciones'),
    ('commercial.link.manage',  'Vincular, desvincular y resolver coincidencias comerciales'),
    ('commercial.request.review','Revisar y decidir solicitudes comerciales de servicios')
ON CONFLICT (code) DO NOTHING;

INSERT INTO os_admin.role_permission (role_code, permission_code)
SELECT 'superadmin', permisos.code
  FROM (VALUES
      ('commercial.link.read'),
      ('commercial.link.manage'),
      ('commercial.request.review')
  ) AS permisos(code)
ON CONFLICT (role_code, permission_code) DO NOTHING;

COMMIT;

-- Verificación (solo lectura):
-- SELECT code FROM os_admin.permission
--  WHERE code LIKE 'commercial.%' ORDER BY code;  -- debe devolver 3.
-- SELECT role_code, permission_code FROM os_admin.role_permission
--  WHERE permission_code LIKE 'commercial.%' ORDER BY 1, 2;  -- debe devolver 3 filas de superadmin.
