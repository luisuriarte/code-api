# Especificación Técnica — Consulta Profesional Unificada

**Proyecto:** Adopción Profesional UVR (`med.origen.ar`)  
**Estado:** Especificación técnica de Fase 2 lista para revisión antes de autorizar la **Fase 3**. No implementada en código.

---

## 1. Arquitectura obligatoria y buscadores

- **PostgreSQL desde backend:** `med.origen.ar` consulta PostgreSQL desde el backend PHP (`PortalDatabase::connection()`, rol de solo lectura `origen_med`). El navegador nunca accede directamente a la base de datos.
- **Independencia de la API pública:** la consulta interna no depende de `api.origen.ar` (`/v1/*`).
- **Evolución de Browse Codes (`/{locale}/browse`):** la Fase 3 evoluciona Browse sin crear un tercer buscador.
- **Buscador legacy (`/search` — `web/search.php`):** permanece intacto; su mantenimiento o retiro queda fuera de alcance y sujeto a decisión posterior.

---

## 2. Clasificación de parámetros de consulta

### Fase 3 (sobre infraestructura existente)
- `q` (código o descripción — ya implementado en Browse).
- `domain` (especialidad/dominio — ya implementado en Browse).
- `catalog` (catálogo de origen — ya implementado en Browse).
- Facetas actuales (`family`, `type`, `category`, `status`, `version`, `validity` — ya implementadas en Browse).
- `has_uvr` — implementable en Fase 3 únicamente resuelto contra `v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public` (valoraciones **publicadas y vigentes**).

### Fase 6 (condicionados al módulo de aranceles y convenios)
- `payer`, `has_fee` (cuando represente arancel contractual) y filtros por plan/convenio.
- `mode=pro`: **no se incorporará** salvo justificación funcional explícita de qué cambia respecto de Browse actual y con qué modelo de permisos se respalda.

---

## 3. Componentes técnicos: Reutilización vs. Ampliación vs. Futuro

### A. Reutilización inmediata (`IMPLEMENTADO EN REPOSITORIO`)
- `BrowseController` (`portal/Controllers/BrowseController.php`), `BrowseService` (`portal/Services/BrowseService.php`), `CatalogRepository` (`portal/Repositories/CatalogRepository.php`), `UvrPublicRepository` (`portal/Repositories/UvrPublicRepository.php`), `portal/Views/browse.php` y `portal/Views/partials/browse/detail/uvr.php`.

### B. Ampliaciones necesarias en Fase 3 (`PENDIENTE DE DESARROLLO`)
- `CatalogRepository::relationsBatchForItems(array $itemIds)` → equivalencias **`approved` y vigentes** por `IN (...)`.
- `UvrPublicRepository::publishedBatchForItems(array $itemRefs)` → UVR **publicada y vigente** por `IN (...)` sobre vistas públicas existentes.
- Agrupación por prestación canónica en `BrowseService::search()` respetando las 5 reglas de [`verificacion-equivalencias.md`](verificacion-equivalencias.md#33-cinco-condiciones-para-agrupación-activa).
- Ficha en 4 bloques y mejoras visuales sobre Browse.

### C. Componentes futuros de Fase 6 (`PENDIENTE DE DISEÑO E IMPLEMENTACIÓN`)
- El futuro `FeeAgreementRepository` (financiadores, planes, convenios, aranceles y condiciones contractuales) **no existe actualmente** en el repositorio y queda fuera del alcance obligatorio de la Fase 3.

---

## 4. Consultas batch (cero N+1)

- **Fase 3 (3 consultas SQL constantes por página de `N` ítems):**
  1. Búsqueda base paginada (`CatalogRepository::search()`).
  2. Equivalencias `approved` y vigentes (`relationsBatchForItems()`).
  3. UVR publicada y vigente (`publishedBatchForItems()`).
- **Fase 6 (futura, no obligatoria en Fase 3):** consultas batch de financiadores, convenios, aranceles y condiciones contractuales.

---

## 5. Contrato de datos propuesto

```text
{
  identification: { item_id, domain, catalog_code, catalog_label, official_code, permanent_code, term, is_diagnosis },
  equivalences_active: [
    { target_catalog, target_code, target_term, correspondence_type, is_equivalent, review_status: "approved", source }
  ],
  equivalences_partial: [
    { target_catalog, target_code, target_term, correspondence_type, is_equivalent: false, review_status: "approved", source }
  ],
  equivalences_historical: [
    { target_catalog, target_code, target_term, correspondence_type, is_equivalent: false, review_status: "deprecated", source }
  ],
  uvr: {
    eligible: bool,
    published_current: bool,
    items: [ { profile_code, version_tag, methodology, work_uvr, practice_expense_uvr, professional_liability_uvr, total_uvr, valid_from, valid_to, currency, reference_amount, is_estimate: true } ]
  },
  economic_info: {
    contractual_fees_enabled: false,
    generic_values: []
  }
}
```
> **Reglas del contrato:** nunca devolver una relación `deprecated` dentro de `equivalences_active`; nunca asignar `is_equivalent: true` a relaciones parciales (`narrower`, `broader`, `related`).
