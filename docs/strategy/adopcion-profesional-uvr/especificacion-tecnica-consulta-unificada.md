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

## 2. Alcance de parámetros en Fase 3

- **Parámetros permitidos en Fase 3:**
  - `q`: código o descripción (ya existente en Browse).
  - `domain`: especialidad o dominio (ya existente en Browse).
  - `catalog`: catálogo o nomenclador (ya existente en Browse).
  - Facetas existentes (`family`, `type`, `category`, `status`, `version`, `validity`).
  - `has_uvr`: opcional, exclusivamente para filtrar disponibilidad de UVR publicada y vigente (`v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public`).
- **Fuera de Fase 3 (corresponden a Fase 6):** `payer`, `has_fee`, filtros por plan/convenio, consultas batch de aranceles, `FeeAgreementRepository` y resumen arancelario en `BrowseService::search()`.

---

## 3. Componentes técnicos: Reutilización vs. Ampliación de Fase 3

### A. Reutilización inmediata (`IMPLEMENTADO EN REPOSITORIO`)
- `BrowseController` (`portal/Controllers/BrowseController.php`), `BrowseService` (`portal/Services/BrowseService.php`), `CatalogRepository` (`portal/Repositories/CatalogRepository.php`), `UvrPublicRepository` (`portal/Repositories/UvrPublicRepository.php`), `portal/Views/browse.php` y `portal/Views/partials/browse/detail/uvr.php`.
- **Resolución UVR ya existente en ficha (`BrowseService::detail()`):** ya resuelve UVR publicada mediante códigos alternos (`$alternateCodes` extraídos de `os_catalog_identifier`) al llamar a `UvrPublicRepository::publishedForItem()`. No se reconstruye esta funcionalidad.

### B. Ampliaciones de Fase 3 (`PENDIENTE DE DESARROLLO`)
- **Exposición de equivalencias en resultados (`BrowseService::search()`):** actualmente las equivalencias solo se consultan al abrir la ficha (`detail()`); exponer equivalencias aprobadas y vigentes en el listado paginado queda como ampliación de Fase 3.
- `CatalogRepository::relationsBatchForItems(array $itemIds)`: recuperación batch de equivalencias `approved` y vigentes (excluyendo `deprecated`).
- `UvrPublicRepository::publishedBatchForItems(array $itemRefs)`: recuperación batch de UVR publicada y vigente sobre las vistas públicas existentes.
- Agrupación por prestación canónica en `BrowseService::search()` aplicando las reglas de [`verificacion-equivalencias.md`](verificacion-equivalencias.md).
- Ficha profesional con cuatro bloques desacoplados (Identificación, Equivalencias, UVR publicada, y Bloque D de Aranceles y Convenios documentado únicamente como extensión futura de Fase 6, fuera de los requisitos de Fase 3).

---

## 4. Estrategia batch para evitar consultas N+1 (Fase 3)

- **Requisitos obligatorios:**
  1. Ausencia de N+1 (ningún ciclo por ítem que dispare consultas individuales).
  2. Resolución batch de equivalencias aprobadas y vigentes (`IN (...)`).
  3. Resolución batch de UVR publicada y vigente (`IN (...)`).
  4. Mediciones posteriores a la implementación con datos representativos, documentando el volumen real de consultas tras implementar y probar.

---

## 5. Contrato de datos propuesto para Fase 3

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
  fees_extension: {
    phase: 6,
    enabled: false
  }
}
```
> **Reglas del contrato:** nunca devolver una relación `deprecated` dentro de `equivalences_active`; nunca asignar `is_equivalent: true` a relaciones parciales (`narrower`, `broader`, `related`); no incluir valores genéricos ni conversiones UVR como aranceles contractuales.

---

## 6. Criterios de aceptación de la Fase 3

1. Búsqueda única por código/descripción y filtros por especialidad/catálogo sobre Browse Codes (sin buscador paralelo).
2. Identificación de códigos de origen, equivalencias aprobadas vigentes y UVR publicada vigente.
3. Resolución batch de equivalencias y UVR sin consultas N+1, con mediciones reales documentadas tras implementar.
4. Ficha con cuatro bloques desacoplados donde el Bloque D (Aranceles y Convenios) queda como extensión de Fase 6 sin bloquear Fase 3.
