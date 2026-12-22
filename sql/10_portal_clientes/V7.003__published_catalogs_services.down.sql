-- V7.003__published_catalogs_services.down.sql
-- Revierte únicamente la alineación de V7.003: restaura los valores previos de
-- api.dentar y api.oftar (V7.002) y elimina las 12 filas incorporadas.
-- No toca V7.001, V7.002, V8, V10, la auditoría ni las habilitaciones.
-- Sin cascada: si existen habilitaciones o relaciones de servicio, el DELETE
-- falla y debe revisarse antes de cualquier acción.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V7.003: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

UPDATE os_customer.service
   SET name            = 'DENTAR',
       description     = 'Familia odontológica DENTAR-PR y DENTAR-DX. Rutas verificadas en la API; sin precios ni UVR en este catálogo.',
       domain          = 'odontologia',
       api_route       = '/v1/odontologia/diagnosticos',
       verified_source = 'api/index.php;docs/api/openapi-3.1.yaml;docs/dentar/README.md'
 WHERE code = 'api.dentar';

UPDATE os_customer.service
   SET name            = 'OFTAR',
       description     = 'Familia oftalmológica OFTAR-PR y OFTAR-DX. Consultar con catalog_code=oftar-pr u oftar-dx; sin UVR en diagnósticos.',
       domain          = 'oftar',
       api_route       = '/v1/catalogs/{catalog_code}/items',
       verified_source = 'api/services/TerminologySearchService.php;docs/api/openapi-3.1.yaml'
 WHERE code = 'api.oftar';

DELETE FROM os_customer.service
 WHERE code IN (
     'api.dentar_dx', 'api.oftar_dx', 'api.kinesiologia',
     'api.nn_pmo', 'api.nbu', 'api.nhpgd', 'api.andis',
     'api.salud_mental', 'api.imagenes_ar', 'api.pmo_ar',
     'api.catalog_releases', 'api.catalog_item'
 );

COMMIT;
