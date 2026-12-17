# Auditoría de Búsqueda Profesional y Consulta Pública

**Proyecto:** Origen Salud (`med.origen.ar`)  
**Alcance:** Auditoría de código del repositorio (`[REPO]`) sobre buscadores, UVR pública, equivalencias y aranceles.  
**Estado:** Auditoría y diseño (sin modificaciones de código ni base de datos). Ver verificación detallada por dimensión en [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md), [`verificacion-equivalencias.md`](verificacion-equivalencias.md) y [`verificacion-aranceles.md`](verificacion-aranceles.md).

---

## 1. Inventario y arquitectura actual de búsqueda (`[REPO]`)

En `med.origen.ar` coexisten **dos buscadores públicos** con arquitecturas distintas:

| Buscador | Ruta / Front controller | Controlador / Servicio / Repositorio | Cómo accede a PostgreSQL |
| --- | --- | --- | --- |
| **Explorador principal (Browse)** | `/{locale}/browse` (`portal/Router.php`) | `BrowseController` → `BrowseService` → `CatalogRepository` + `UvrPublicRepository` | **Conexión backend local directa** vía `PortalDatabase::connection()` (rol de solo lectura `origen_med`). No depende de la API REST pública. |
| **Buscador legacy** | `/search` (`web/search.php`, marcado `noindex`) | `web/search.php` → `ApiClient::search()` | Consume `GET /v1/search` vía HTTP (`WEB_API_KEY` en servidor). Pensado para demostrar la API pública, limitado a 20 ítems. |

> **Regla arquitectónica verificada:** `BrowseService` consulta PostgreSQL directamente desde el backend PHP con `RateLimiter` y caché en memoria de 60 s, sin exponer credenciales al navegador y sin depender de `api.origen.ar`. El diseño futuro debe conservar esta arquitectura para las consultas internas de `med.origen.ar`.

### Capacidades reales de `BrowseController` / `BrowseService` / `CatalogRepository`
- **Búsqueda y filtrado:** `q` (código o descripción, hasta 80 chars), `domain` (15 dominios), `catalog` (`dentar-pr`, `dentar-dx`, `oftar-pr`, `oftar-dx`, `nomenclador-odontologico-ar`, `nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar`), filtros facetados (`family`, `type`, `category`, `status`, `version`, `validity`).
- **Multilingüe:** resuelve `es-AR`, `en`, `pt-BR` mediante `I18n::metadata($locale)['api_language']`.
- **Paginación y extras:** `page`, `limit <= 100`, offset máx. `5000`, comparación (`compare <= 4`) e historial (`history <= 8`).
- **Ficha de detalle (`/{locale}/browse/{id}`):** 6 pestañas (`concept`, `relations`, `values`, `validity`, `clinical`, `trace`).

---

## 2. Auditoría de consulta pública UVR

Verificado en `portal/Repositories/UvrPublicRepository.php` y `portal/Views/partials/browse/detail/uvr.php`:
- **Implementado en repositorio:**
  - Lee exclusivamente las vistas públicas filtradas `public.v_os_uvr_prestacion_public` (modelo transversal U7-B) y `public.v_os_uvr_valuation_public` (modelo legacy).
  - Muestra: perfil/código de prestación, `version_tag`, `methodology`, componentes (`work_uvr`, `practice_expense_uvr`, `professional_liability_uvr`), `total_uvr`, `importe_referencial` (si existe conversión aprobada) y vigencia (`valid_from` — `valid_to`).
  - Bloquea explícitamente `dentar-dx` y `oftar-dx` en `UvrPublicRepository::DIAGNOSIS_CATALOGS`, y `v_os_uvr_prestacion_public` exige además `os_uvr_eligible_catalog.is_active = TRUE` y `review_status = 'published'`.
  - No expone propuestas pendientes, borradores ni valoraciones rechazadas.
- **Pendiente de verificación en producción:** comprobar si en `origen_codes` existen filas publicadas en `v_os_uvr_prestacion_public` / `v_os_uvr_valuation_public` o si ambas vistas devuelven 0 filas actualmente.

---

## 3. Auditoría de equivalencias

| Mecanismo (`[REPO]`) | Dónde vive | Estado de revisión y propagación |
| --- | --- | --- |
| **Prestación ↔ Código (`os_prestacion_codigo`)** | `sql/08_arquitectura/uvr_transversal_prestaciones.sql` | Admite `approved`, `deprecated`, `draft`. Solo `approved`/`deprecated` en catálogos elegibles exponen UVR en `v_os_uvr_prestacion_public`. |
| **Relaciones entre catálogos (`os_catalog_relation`)** | `CatalogRepository::itemRelations()` (`ALLOW_RESTRICTED_SELECTS = true`) | Muestra `referencia_literal` y relaciones CDT en la pestaña `relations` de Browse (ej. 270 vínculos `nomenclador-odontologico-ar` ↔ `dentar-pr`). |
| **Mapeos OFTAR (`os_oftar_nomenclador_match`)** | `sql/03_oftar/nomencladores_oftar_mapping.sql` | Ciclo `proposed` → `approved` / `rejected`. Solo los `approved` generan `referencia_literal` al ejecutar el script de aprobación. |
| **Mapeos externos (`os_concept_mapping`)** | `CatalogEngineService::searchMappings()` | Mapeos hacia SNOMED CT, CIE-10 y CDT-2025; gobernados por D-19 (`os_field_review`). Nunca propagan UVR. |

**Brecha funcional:** hoy el profesional ve las relaciones dentro de la pestaña `relations` recién al abrir una ficha, pero **no** ve en el listado principal si un código externo tiene equivalencia canónica aprobada, propuesta o ausente, ni puede filtrar por ese estado.

---

## 4. Auditoría de aranceles

| Estructura (`[REPO]`) | Qué hace hoy | Limitación frente a aranceles de financiadores |
| --- | --- | --- |
| `os_fee_schedule`, `os_fee_item`, `os_pricing_unit` (`CatalogRepository::itemValues()`, líneas 3385–3439) | Activo (`ALLOW_RESTRICTED_SELECTS = true`), lee `schedule_name`, `currency`, `valid_from`, `valid_to`, `unit_monetary_value`, `units_amount`, `fixed_price`, `expenses_amount` por `item_id` y marca si está vigente (`current`). | **No** modela financiador (obra social/prepaga), plan, convenio, coseguro, autorización, tope de sesiones, restricciones, prestaciones agrupadas, fuente ni estado de validación editorial. |
| `os_pricing_values` | Valores RVU legacy por `catalog_code`. | No representa convenios contractuales ni múltiples financiadores. |
| `InvoiceNinjaCatalogService` / `os_customer` | Precios de **servicios propios de Origen Salud** y clientes B2B. | Uso comercial propio; no son aranceles de prestaciones médicas/odontológicas. |

### Qué puede mostrarse hoy vs. qué falta
- **Disponible hoy en código:** códigos/descripciones (`CatalogRepository`), relaciones (`itemRelations()`), UVR publicadas (`UvrPublicRepository`) y valores genéricos de `os_fee_item` (si existen filas cargadas para `item_id`).
- **Inexistente hoy (pendiente de desarrollo):** tablas y repositorio de financiadores, planes, convenios, coseguros, autorizaciones, límites de sesiones, fuentes de aranceles y buscador profesional unificado orientado a consultorio.

---

## 5. Matriz de visibilidad y permisos

| Tipo de dato | Público (`med.origen.ar`) | Autenticado (`/portal-clientes`) | Administrativo (`/admin`) | Restringido por convenio/fuente |
| --- | --- | --- | --- | --- |
| Nomencladores y catálogos publicados (`dentar-pr/dx`, `oftar-pr/dx`, externos) | **Sí** | **Sí** | **Sí** | — |
| Catálogos no publicados (`dentar-an`, `dentar-cl`) | **No** | **No** | **Sí** (gestión) | — |
| Equivalencias aprobadas (`approved`) | **Sí** (con estado visible) | **Sí** | **Sí** | — |
| Equivalencias `proposed` / `rejected` | **No propagan UVR** (solo trazabilidad si se aprueba mostrar estado) | **No propagan** | **Sí** (revisión) | — |
| Valoraciones UVR publicadas (`v_os_uvr_prestacion_public`) | **Sí** | **Sí** | **Sí** | — |
| Propuestas UVR (`draft`/`review`/rechazadas) | **No** | **No** | **Sí** | — |
| Aranceles públicos con fuente verificada (ej. entidad profesional / publicación oficial) | **Sí** (con fuente y vigencia) | **Sí** | **Sí** | — |
| Aranceles de convenios cerrados o aportes `pending_verification` | **No** | Según convenio/permiso | **Sí** (revisión) | **Solo autorizados** |
| Precios comerciales de Origen Salud / contratos B2B | Solo catálogo público `/solicitud` | Organización propia | **Sí** | **Privado** |
