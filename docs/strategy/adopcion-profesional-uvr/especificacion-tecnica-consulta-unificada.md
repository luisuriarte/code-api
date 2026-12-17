# Especificación Técnica — Consulta Profesional Unificada

**Proyecto:** Adopción Profesional UVR (`med.origen.ar`)  
**Estado:** Especificación lista para revisión previa a autorización de la Fase 3. No implementada en código.

---

## 1. Arquitectura y buscadores existentes

- **Acceso interno directo a PostgreSQL:** `med.origen.ar` consulta PostgreSQL desde el backend PHP (`PortalDatabase::connection()`, rol de solo lectura `origen_med`). El navegador nunca accede a PostgreSQL y la consulta interna **no** depende de la API REST pública `/v1/*`.
- **Evolución de Browse principal (`/{locale}/browse`):** la Fase 3 evoluciona Browse Codes sin crear un tercer buscador.
- **Buscador legacy (`/search` — `web/search.php`):** permanece intacto; su mantenimiento o retiro futuro queda fuera de alcance y sujeto a decisión posterior.

---

## 2. Clasificación de componentes técnicos

### A. Reutilización inmediata (`IMPLEMENTADO EN REPOSITORIO`)
- `portal/Controllers/BrowseController.php` (`index()`, `detail()`, fragmentos AJAX `fragment=results|detail`, 404 SEO-07).
- `portal/Services/BrowseService.php` (`search()`, `detail()`, `facets()`, `RateLimiter::hit('browse', ...)`, caché 60 s).
- `portal/Repositories/CatalogRepository.php` (`search()`, `find()`, `itemRelations()`, `itemValues()`, `catalogFacets()`).
- `portal/Repositories/UvrPublicRepository.php` (`publishedForItem()` sobre `v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public`).
- `portal/Views/browse.php` y `portal/Views/partials/browse/detail/uvr.php`.

### B. Ampliaciones necesarias para la Fase 3 (`PENDIENTE DE DESARROLLO`)
- **Recuperación batch de equivalencias:** nuevo método en `CatalogRepository` (`relationsBatchForItems(array $itemIds)`) por `WHERE item_id IN (...)` filtrando relaciones `approved` vigentes (excluyendo `deprecated` de la agrupación activa).
- **Recuperación batch de UVR publicada:** nuevo método en `UvrPublicRepository` (`publishedBatchForItems(array $itemRefs)`) sobre las vistas públicas existentes.
- **Agrupación por prestación canónica:** en `BrowseService::search()`, aplicando estrictamente las 5 reglas de [`verificacion-equivalencias.md`](verificacion-equivalencias.md#32-cinco-condiciones-obligatorias-para-agrupar-por-prestación-canónica).
- **Ficha profesional en 4 bloques y mejoras visuales** en vistas de Browse.
- **Métricas de consulta** sin datos clínicos personales.

### C. Funcionalidades condicionadas o futuras (`PENDIENTE DE DESARROLLO` / `DATOS`, Fase 6)
- Módulo completo de financiadores, planes, convenios, coseguros, autorizaciones, restricciones y comparación de convenios (`modelo-datos-aranceles.md`).
- Consultas batch futuras contra el repositorio de convenios que se diseñe en la Fase 6 (hoy **no** existe en código un repositorio de financiadores/convenios).

---

## 3. Clasificación de parámetros de búsqueda

| Parámetro | Clasificación | Justificación |
| --- | --- | --- |
| `q`, `domain`, `catalog`, facetas actuales (`family`, `type`, `category`, `status`, `version`, `validity`) | **Disponible / reutilizable** | Ya implementados en `BrowseController` y `BrowseService`. |
| `has_uvr` | **Implementable en Fase 3** | Puede resolverse contra `v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public` si existen valoraciones publicadas en producción. |
| `payer` | **Condicionado (Fase 6)** | Requiere modelo de financiadores y convenios hoy inexistente. |
| `has_fee` | **Condicionado (Fase 6)** | Requiere definir qué valor monetario califica legítimamente como arancel contractual/verificado. |
| `mode=pro` | **Condicionado (pendiente de definición)** | Requiere justificar qué cambia funcionalmente y en permisos respecto de Browse actual. |

---

## 4. Separación del bloque económico y estrategia sin N+1

### Bloque económico
Debe distinguir tres realidades incompatibles entre sí:
1. Valores genéricos existentes en `os_fee_schedule` / `os_fee_item` (nunca llamarlos aranceles de obra social).
2. Valores de conversión UVR (`os_uvr_conversion` → `importe_referencial`, estimación metodológica).
3. Aranceles contractuales por financiador (futuro, Fase 6).
Si una información monetaria existente no puede clasificarse con certeza, no se muestra como arancel.

### Consultas batch de Fase 3 (cero N+1)
Para una página de `N` resultados: (1) `CatalogRepository::search()`, (2) `CatalogRepository::relationsBatchForItems()`, (3) `UvrPublicRepository::publishedBatchForItems()`. Total: **3 consultas SQL constantes** en Fase 3 sobre estructuras ya existentes en el repositorio, sin depender del módulo futuro de aranceles.

---

## 5. Criterios de aceptación para autorizar la Fase 3

1. Reutiliza `BrowseController`, `BrowseService`, `CatalogRepository` y `UvrPublicRepository` sin duplicar buscadores ni motor UVR.
2. Cero consultas N+1 por ítem en el listado paginado.
3. Solo agrupa y propaga UVR a través de relaciones `approved` y vigentes (nunca `deprecated`, `draft`, `reviewed`, `proposed` ni parciales).
4. Bloquea exposición de UVR no publicada y no depende de la Fase 6.
