-- V7.003__published_catalogs_services.up.sql
-- Alineación aditiva del catálogo técnico de /portal-clientes con los catálogos
-- publicados en la API (Origen Catalog Engine: DENTAR, OFTAR, kinesiología y
-- nomencladores argentinos).
--
-- No modifica V7.001, V7.002 ni V8/V10. No crea tablas, columnas ni grants.
-- No guarda precios, importes, UVR, facturas ni pagos: os_customer.service es
-- un catálogo técnico informativo y no deriva permisos ni habilitaciones.
-- Todas las rutas son GET y existen en api/index.php y docs/api/openapi-3.1.yaml.
--
-- Aplicar después de V7.002, en la base aislada origen_codes_portal_clientes.

BEGIN;

DO $guard$
BEGIN
    IF current_database() NOT LIKE 'origen_codes_portal_clientes%' THEN
        RAISE EXCEPTION 'Base no permitida para V7.003: %', current_database()
            USING ERRCODE = '42501';
    END IF;
END
$guard$;

-- Las dos filas de V7.002 conservan su identidad (id) para no romper
-- habilitaciones ni relaciones existentes, pero se corrige la ruta exhibida:
-- api.dentar pasa a DENTAR-PR (procedimientos) y api.oftar a una ruta concreta
-- de OFTAR-PR en lugar de la plantilla {catalog_code}.
UPDATE os_customer.service
   SET name            = 'DENTAR-PR · Procedimientos odontológicos',
       description     = 'Prestaciones odontológicas DENTAR-PR (DNT-PR-NNNNNN) con mapeos y vigencia; sin precios en este catálogo.',
       domain          = 'odontologia',
       api_route       = '/v1/catalogs/dentar-pr/items',
       verified_source = 'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'
 WHERE code = 'api.dentar';

UPDATE os_customer.service
   SET name            = 'OFTAR-PR · Procedimientos oftalmológicos',
       description     = 'Prestaciones oftalmológicas OFTAR-PR (OFT-PR-NNNNNN) con mapeos y vigencia; OFTAR-DX se consulta por su propia ruta.',
       domain          = 'oftar',
       api_route       = '/v1/catalogs/oftar-pr/items',
       verified_source = 'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'
 WHERE code = 'api.oftar';

-- Catálogos publicados y rutas de descubrimiento verificadas en la API.
INSERT INTO os_customer.service
    (code, name, description, domain, api_route, api_method, auth_required, verified_source)
VALUES
    ('api.dentar_dx', 'DENTAR-DX · Diagnósticos odontológicos',
     'Diagnósticos bucomaxilofaciales DENTAR-DX (CIE-10 K00-K14 / SNOMED CT), sin precios en este catálogo.',
     'odontologia', '/v1/odontologia/diagnosticos', 'GET', true,
     'api/index.php;api/services/TerminologySearchService.php;docs/api/openapi-3.1.yaml;docs/dentar/README.md'),
    ('api.oftar_dx', 'OFTAR-DX · Diagnósticos oftalmológicos',
     'Diagnósticos oftalmológicos OFTAR-DX (CIE-10 H00-H59), sin precios en este catálogo.',
     'oftar', '/v1/catalogs/oftar-dx/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.kinesiologia', 'Kinesiología y Fisiatría',
     'Prestaciones de kinesiología y fisioterapia (KIN-PR-NNNNNN) con identificadores de origen y vigencia; sin aranceles ni convenios en este catálogo.',
     'kinesiologia', '/v1/catalogs/kinesiologia/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.nn_pmo', 'Nomenclador Nacional (NN-PMO)',
     'Prestaciones médicas y sanatoriales del Nomenclador Nacional (PMO) con mapeos y vigencia.',
     'nomenclator', '/v1/catalogs/nn-pmo/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.nbu', 'Nomenclador Bioquímico Único (NBU)',
     'Prácticas bioquímicas NBU de CUBRA con códigos, Unidades Bioquímicas y mapeos.',
     'laboratory', '/v1/catalogs/nbu/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.nhpgd', 'Nomenclador NHPGD',
     'Prestaciones del Nomenclador de Hospitales Públicos de Gestión Descentralizada.',
     'nomenclator', '/v1/catalogs/nhpgd/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.andis', 'Nomenclador ANDIS',
     'Prestaciones básicas para personas con discapacidad (ANDIS): módulos y rehabilitación.',
     'rehabilitation', '/v1/catalogs/andis/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.salud_mental', 'Nomenclador de Salud Mental',
     'Prestaciones de psicología y salud mental: psicoterapia, evaluaciones y peritajes.',
     'mental_health', '/v1/catalogs/salud-mental/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.imagenes_ar', 'Diagnóstico por Imágenes (AR)',
     'Prácticas prescribibles de diagnóstico por imágenes vinculadas a SNOMED CT AR y modalidad DICOM.',
     'imaging', '/v1/catalogs/imagenes-ar/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.pmo_ar', 'Programa Médico Obligatorio (PMO)',
     'Canasta básica obligatoria de prestaciones médicas (Res. MSAL 201/2002).',
     'nomenclator', '/v1/catalogs/pmo-ar/items', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.catalog_releases', 'Versiones de catálogos',
     'Consulta de releases, versión, vigencia y estado de cualquier catálogo publicado.',
     'catalogs', '/v1/catalogs/{catalog_code}/releases', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md'),
    ('api.catalog_item', 'Ficha de prestación por catálogo',
     'Ficha técnica de una prestación por catálogo y código permanente, con mapeos y vigencia.',
     'catalogs', '/v1/catalogs/{catalog_code}/items/{item}', 'GET', true,
     'api/index.php;api/services/CatalogEngineService.php;docs/api/openapi-3.1.yaml;README-API.md')
ON CONFLICT (code) DO NOTHING;

COMMIT;
