-- Verificación SELECT-only del rollback de V7.003.
-- No modifica datos. No consulta secretos ni tokens.

BEGIN READ ONLY;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V7.003: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

SELECT count(*) AS servicios_catalogos_v7303_restantes
FROM os_customer.service
WHERE code IN (
    'api.dentar_dx', 'api.oftar_dx', 'api.kinesiologia',
    'api.nn_pmo', 'api.nbu', 'api.nhpgd', 'api.andis',
    'api.salud_mental', 'api.imagenes_ar', 'api.pmo_ar',
    'api.catalog_releases', 'api.catalog_item'
);

SELECT code, api_route
FROM os_customer.service
WHERE code IN ('api.dentar', 'api.oftar')
ORDER BY code;

SELECT count(*) AS servicios_verificados
FROM os_customer.service
WHERE status = 'available'
  AND api_method = 'GET'
  AND environment = 'production'
  AND verified_source <> ''
  AND api_route <> '';

ROLLBACK;
