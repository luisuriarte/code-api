# Especificación Técnica — Consulta Profesional Unificada

**Proyecto:** Adopción Profesional UVR (`med.origen.ar`)  
**Estado:** Especificación técnica lista para revisión (Fase 2). No implementada en código.

---

## 1. Arquitectura y decisión sobre los buscadores actuales

- **Conexión interna directa:** `med.origen.ar` consulta PostgreSQL desde el backend PHP (`PortalDatabase::connection()`, rol de solo lectura `origen_med`). El navegador nunca accede a BD y la consulta interna **no** depende de la API pública `/v1/*`.
- **Evolución de Browse principal (`/{locale}/browse`):** la consulta profesional unificada se implementa extendiendo Browse Codes, sin crear un tercer buscador.
- **Buscador legacy (`/search` — `web/search.php`):** permanece intacto en esta etapa; su mantenimiento o retiro futuro queda fuera de alcance y sujeto a decisión posterior.

---

## 2. Clasificación de componentes técnicos

### A. Reutilización inmediata (`IMPLEMENTADO EN REPOSITORIO`)
- `portal/Controllers/BrowseController.php` (`index()`, `detail()`, fragmentos AJAX `fragment=results|detail`, manejo 404 SEO-07).
- `portal/Services/BrowseService.php` (`search()`, `detail()`, `facets()`, `RateLimiter::hit('browse', ...)`, caché en memoria de 60 s).
- `portal/Repositories/CatalogRepository.php` (`search()`, `find()`, `itemRelations()`, `itemValues()`, `catalogFacets()`).
- `portal/Repositories/UvrPublicRepository.php` (`publishedForItem()` sobre `v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public`, exclusión de `dentar-dx`/`oftar-dx`).
- `portal/Views/browse.php` y `portal/Views/partials/browse/detail/uvr.php`.

### B. Ampliaciones necesarias para la Fase 3 (`PENDIENTE DE DESARROLLO`)
- **Recuperación batch de equivalencias:** nuevo método en `CatalogRepository` (`relationsBatchForItems(array $itemIds)`) con `WHERE item_id IN (...)` (solo relaciones aprobadas).
- **Recuperación batch de UVR publicada:** nuevo método `UvrPublicRepository::publishedBatchForItems(array $itemRefs)` para cargar el resumen UVR de toda la página en 1–2 consultas SQL (cero N+1).
- **Agrupación por prestación canónica:** consolidación en `BrowseService::search()` preservando código y catálogo de origen de cada coincidencia.
- **Filtro `has_uvr`:** implementable en Fase 3 si existe información UVR publicada recuperable en producción.
- **Ficha profesional en 4 bloques y mejoras visuales** sobre `portal/Views/browse.php` y parciales de detalle.
- **Métricas de consulta** sin datos clínicos personales.

### C. Funcionalidades condicionadas o futuras (`PENDIENTE DE DESARROLLO` / `DATOS`)
- **Módulo de financiadores, planes, convenios, coseguros, autorizaciones, restricciones y comparación** (`modelo-datos-aranceles.md`).
- **Parámetros condicionados:**
  - `payer`: **condicionado** a la existencia del modelo de financiadores y relaciones en BD.
  - `has_fee`: **condicionado** a la existencia de valores monetarios clasificados legítimamente como aranceles contractuales/verificados.
  - `mode=pro`: **pendiente de definición funcional y de permisos** respecto de Browse actual antes de incorporarse como parámetro.

---

## 3. Estrategia de consultas SQL sin N+1 (Fase 3)

Para una página de `N` resultados (`limit <= 100`):
1. `CatalogRepository::search()` → ítems paginados (`N`).
2. `CatalogRepository::relationsBatchForItems()` → equivalencias aprobadas (`IN (...)`).
3. `UvrPublicRepository::publishedBatchForItems()` → UVR publicada (`IN (...)` sobre vistas públicas).
4. *(Futuro, Fase 6)*: consulta batch de aranceles vigentes por prestación canónica.

Total: **3 consultas SQL constantes** por búsqueda en Fase 3 (independiente de `N`).

---

## 4. Contrato de datos propuesto por prestación

```text
{
  identification: { item_id, domain, catalog_code, catalog_label, official_code, permanent_code, term, is_diagnosis },
  equivalences:   [ { target_catalog, target_code, target_term, relation_type, is_partial, review_status, source } ],
  uvr:            { eligible: bool, published: bool, items: [ { profile_code, version_tag, methodology, work_uvr, practice_expense_uvr, professional_liability_uvr, total_uvr, valid_from, valid_to, currency, reference_amount, is_estimate: true } ] },
  fees:           { status: "not_enabled" | "no_data" | "available", items: [] }
}
```

---

## 5. Criterios de aceptación para autorizar la Fase 3

1. Reutiliza `BrowseController`, `BrowseService`, `CatalogRepository` y `UvrPublicRepository` sin duplicar buscadores ni motor UVR.
2. Cero consultas N+1 por ítem en el listado paginado.
3. Bloquea toda exposición de estados `draft`, `in_review`, `reviewed`, `approved` (no publicados), `proposed` y `rejected`.
4. La ausencia de UVR o aranceles no impide consultar identificación ni equivalencias.
