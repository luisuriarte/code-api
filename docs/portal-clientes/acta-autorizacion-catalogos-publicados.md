# Adenda — Catálogos publicados en el catálogo técnico (V7.003)

> **Estado:** APROBADA por el responsable del proyecto (2026-12-22), **ejecutada y verificada en producción**. Backup previo y `V7.003 up` + `verify` aplicados en `origen_codes_portal_clientes` (14 filas alineadas, 27 servicios verificados); PHP desplegado y verificación HTTP `GET` exitosa en las 13 rutas concretas (`OK: 69 comprobaciones de endpoints (local + HTTP GET)`). El asistente **no ejecutó SQL en producción, no hizo commit, push ni deploy**.

## Motivo

En `/portal-clientes/{locale}/servicios`, la sección **«Catálogo verificado»** y el formulario **«Solicitar servicios»** leen el mismo `os_customer.service` (`ServiceCatalogRepository::available()`, `status = 'available'`). Ese catálogo tenía 13 filas de V7.001 más 2 de V7.002 (DENTAR/OFTAR) y no reflejaba los catálogos publicados recientemente (odontología DENTAR-PR/DX, OFTAR-PR/DX, kinesiología y nomencladores argentinos). Además:

- `api.dentar` exponía `/v1/odontologia/diagnosticos` (diagnósticos DENTAR-DX) con un nombre de familia, sin mostrar la ruta de procedimientos DENTAR-PR.
- `api.oftar` exponía la plantilla `/v1/catalogs/{catalog_code}/items` en lugar de una ruta concreta.

## Alcance propuesto

Migración aditiva `sql/10_portal_clientes/V7.003__published_catalogs_services.{up,down,verify,verify_rollback}.sql`, aplicable solo en `origen_codes_portal_clientes`:

| Código | Nombre | Dominio | Ruta GET verificada |
| --- | --- | --- | --- |
| `api.dentar` *(actualiza fila existente, conserva `id`)* | DENTAR-PR · Procedimientos odontológicos | `odontologia` | `/v1/catalogs/dentar-pr/items` |
| `api.dentar_dx` | DENTAR-DX · Diagnósticos odontológicos | `odontologia` | `/v1/odontologia/diagnosticos` |
| `api.oftar` *(actualiza fila existente, conserva `id`)* | OFTAR-PR · Procedimientos oftalmológicos | `oftar` | `/v1/catalogs/oftar-pr/items` |
| `api.oftar_dx` | OFTAR-DX · Diagnósticos oftalmológicos | `oftar` | `/v1/catalogs/oftar-dx/items` |
| `api.kinesiologia` | Kinesiología y Fisiatría | `kinesiologia` | `/v1/catalogs/kinesiologia/items` |
| `api.nn_pmo` | Nomenclador Nacional (NN-PMO) | `nomenclator` | `/v1/catalogs/nn-pmo/items` |
| `api.nbu` | Nomenclador Bioquímico Único (NBU) | `laboratory` | `/v1/catalogs/nbu/items` |
| `api.nhpgd` | Nomenclador NHPGD | `nomenclator` | `/v1/catalogs/nhpgd/items` |
| `api.andis` | Nomenclador ANDIS | `rehabilitation` | `/v1/catalogs/andis/items` |
| `api.salud_mental` | Nomenclador de Salud Mental | `mental_health` | `/v1/catalogs/salud-mental/items` |
| `api.imagenes_ar` | Diagnóstico por Imágenes (AR) | `imaging` | `/v1/catalogs/imagenes-ar/items` |
| `api.pmo_ar` | Programa Médico Obligatorio (PMO) | `nomenclator` | `/v1/catalogs/pmo-ar/items` |
| `api.catalog_releases` | Versiones de catálogos | `catalogs` | `/v1/catalogs/{catalog_code}/releases` |
| `api.catalog_item` | Ficha de prestación por catálogo | `catalogs` | `/v1/catalogs/{catalog_code}/items/{item}` |

- Todas las filas: `GET`, `auth_required = true`, `environment = 'production'`, `status = 'available'`, `verified_source` apuntando a `api/index.php`, `api/services/CatalogEngineService.php` o `api/services/TerminologySearchService.php`, `docs/api/openapi-3.1.yaml` y `README-API.md`.
- Total esperado: **27** servicios verificados (15 previos + 12 nuevos).
- No crea tablas, columnas, grants ni precios. No guarda importes, UVR, facturas ni pagos. `os_customer.service` sigue siendo catálogo informativo: no deriva permisos ni habilita accesos (API-18).
- No modifica V7.001, V7.002, V8 ni V10. La vista `services.php` pasa a mostrar dominio y descripción desde las columnas ya existentes, con una clave i18n nueva (`customer.service.domain`) en los tres idiomas.

## Endpoint verification

Fuentes de verdad revisadas: `api/index.php` (rutas `/v1/catalogs`, `/v1/catalogs/{catalog_code}/releases`, `/v1/catalogs/{catalog_code}/items`, `/v1/catalogs/{catalog_code}/items/{item}` y `/v1/odontologia/diagnosticos`), `api/services/CatalogEngineService.php`, `api/services/TerminologySearchService.php`, `docs/api/openapi-3.1.yaml` y `README-API.md`.

`portal-clientes/bin/verificar_endpoints_catalogos.php` valida localmente las 14 rutas contra `api/index.php`, el motor de catálogos, OpenAPI, el registro SQL de catálogos y la documentación (56 comprobaciones, sin red ni secretos). En el servidor, con `--http` y `PORTAL_CUSTOMER_API_TEST_KEY`, hace `GET` sobre las rutas concretas contra `https://api.origen.ar` y solo imprime códigos HTTP; nunca imprime la clave ni el cuerpo.

La clave de prueba debe estar vigente: un `403` con clave `org_demo_*` suele originarse en `trial_expired` (`api/http/ApiKeyAuthenticator.php`, `public.api_trial_clients.expires_at`) y no indica un problema de rutas. Las claves demo también aplican límite de 1 req/s y cuota diaria (`api/index.php`, `ApiRateLimiter`), por lo que una ráfaga de GET produce `429` sin implicar rutas ausentes. El verificador espacia los GET ≈1,15 s, reintenta `429` según `Retry-After` (hasta 3 intentos), corta ante `401`/`403` o cuota diaria agotada, y muestra solo `error.code` (también disponible con `--error-code`), sin exponer claves ni cuerpos.

## Condiciones de ejecución y resultado (2026-12-22)

1. Backup previo de `origen_codes_portal_clientes`: **ejecutado** (`/tmp/origen_codes_antes_kinesiologia_uvr_*.dmp`).
2. `V7.003 up` (`UPDATE 1`, `UPDATE 1`, `INSERT 0 12`) y `verify`: **ejecutados**; 14 filas alineadas, `servicios_verificados = 27`.
3. Publicar PHP modificado y recargar PHP-FPM/OPcache: **ejecutado**.
4. Verificador de endpoints con clave demo vigente: **OK, 13/13 rutas HTTP 200**, `OK: 69 comprobaciones de endpoints (local + HTTP GET)`. Los `403` iniciales correspondieron a `trial_expired` y los `429` intermedios al límite de 1 req/s de la clave demo (resuelto con espaciado y reintento en el verificador); ninguno indicó ruta inexistente.
5. Rollback: `V7.003 down` antes de `V7.002 down`; sin `CASCADE`. Si hay habilitaciones referenciadas, el `DELETE` falla y se revisan antes de cualquier acción.
