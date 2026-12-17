# Auditoría de Búsqueda Profesional y Consulta Pública

**Proyecto:** Origen Salud (`med.origen.ar`)  
**Alcance:** Auditoría de código del repositorio (`IMPLEMENTADO EN REPOSITORIO`) sobre buscadores, UVR pública, equivalencias y aranceles.  
**Referencias:** [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md), [`verificacion-equivalencias.md`](verificacion-equivalencias.md), [`verificacion-aranceles.md`](verificacion-aranceles.md).

---

## 1. Inventario y arquitectura actual de búsqueda (`IMPLEMENTADO EN REPOSITORIO`)

En `med.origen.ar` existen **dos buscadores públicos**:

| Buscador | Ruta / Front controller | Flujo de código | Acceso a datos |
| --- | --- | --- | --- |
| **Browse principal** | `/{locale}/browse` (`portal/Router.php`) | `BrowseController` → `BrowseService` → `CatalogRepository` + `UvrPublicRepository` | **Conexión backend local directa** (`PortalDatabase::connection()`, rol de solo lectura `origen_med`). No depende de la API REST pública. |
| **Buscador legacy** | `/search` (`web/search.php`, `noindex`) | `web/search.php` → `ApiClient::search()` | Consume `GET /v1/search` vía HTTP (`WEB_API_KEY` en servidor), limitado a 20 ítems, sin UVR ni aranceles. |

> **Decisión arquitectónica:** la consulta profesional unificada debe evolucionar **Browse principal**, sin construir un tercer buscador y sin modificar ni eliminar `/search` en esta etapa (su mantenimiento o retiro futuro queda fuera de alcance).

### Capacidades actuales de Browse (`IMPLEMENTADO EN REPOSITORIO`)
- Búsqueda por código o descripción (`q`, máx. 80 chars), `domain` (15 dominios), `catalog` (`dentar-pr`, `dentar-dx`, `oftar-pr`, `oftar-dx`, `nomenclador-odontologico-ar`, `nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar`) y filtros facetados (`family`, `type`, `category`, `status`, `version`, `validity`).
- Negociación multilingüe (`es-AR`, `en`, `pt-BR`), caché en memoria de 60 s, `RateLimiter`, paginación (`limit <= 100`, offset `<= 5000`), comparación (`<= 4`) e historial (`<= 8`).
- Ficha `/{locale}/browse/{id}` con 6 pestañas (`concept`, `relations`, `values`, `validity`, `clinical`, `trace`).

---

## 2. Brechas detectadas por dimensión

| Dimensión | Estado en repo | Brecha para consulta profesional |
| --- | --- | --- |
| **UVR pública** | `UvrPublicRepository::publishedForItem()` + `detail/uvr.php` (`IMPLEMENTADO EN REPOSITORIO`). | Solo carga en la ficha (`detail()`), no en el listado de resultados (`search()`); datos vivos en producción **NO VERIFICABLE** localmente. |
| **Equivalencias** | `os_prestacion_codigo`, `os_catalog_relation`, `os_oftar_nomenclador_match` (`IMPLEMENTADO EN REPOSITORIO`). | No agrupa por prestación canónica ni muestra estado de equivalencia en el listado de búsqueda. |
| **Aranceles** | `os_fee_schedule` / `os_fee_item` / `os_pricing_unit` en `CatalogRepository::itemValues()` (`IMPLEMENTADO PARCIALMENTE`). | No existen financiadores, planes, convenios, coseguros, autorizaciones ni fuentes (`PENDIENTE DE DESARROLLO`). |

---

## 3. Matriz de visibilidad y permisos

| Tipo de dato | Público (`med.origen.ar`) | Autenticado (`/portal-clientes`) | Administrativo (`/admin`) | Restringido por convenio/fuente |
| --- | --- | --- | --- | --- |
| Catálogos publicados (`dentar-pr/dx`, `oftar-pr/dx`, externos) | **Sí** | **Sí** | **Sí** | — |
| Catálogos no publicados (`dentar-an`, `dentar-cl`) | **No** | **No** | **Sí** | — |
| Equivalencias aprobadas (`approved`) | **Sí** | **Sí** | **Sí** | — |
| Equivalencias `draft` / `reviewed` / `proposed` / `rejected` | **No** | **No** | **Sí** | — |
| Valoraciones UVR publicadas (`published` + vigencia) | **Sí** | **Sí** | **Sí** | — |
| Valoraciones UVR `draft` / `in_review` / `approved` (no publicadas) | **No** | **No** | **Sí** | — |
| Información económica verificada de acceso público | **Sí** (con fuente y vigencia) | **Sí** | **Sí** | — |
| Aranceles contractuales cerrados / `pending_verification` | **No** | Según convenio/permiso | **Sí** | **Solo autorizados** |
