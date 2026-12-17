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

- **Incluidos en Fase 3:** `q` (código o descripción), `domain` (especialidad/dominio), `catalog` (catálogo/nomenclador), facetas existentes (`family`, `type`, `category`, `status`, `version`, `validity`) y `has_uvr` (resuelto exclusivamente contra UVR publicada y vigente en `v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public`).
- **Fuera de Fase 3 (pertenecen a Fase 6):** `payer`, `has_fee`, filtros por plan/convenio y cualquier parámetro de aranceles contractuales.
- **`mode=pro`:** fuera de alcance mientras no exista una diferencia funcional y de permisos justificada respecto de Browse actual.

---

## 3. Componentes técnicos: Reutilización vs. Ampliación de Fase 3

### A. Reutilización inmediata (`IMPLEMENTADO EN REPOSITORIO`)
- `BrowseController` (`portal/Controllers/BrowseController.php`), `BrowseService` (`portal/Services/BrowseService.php`), `CatalogRepository` (`portal/Repositories/CatalogRepository.php`), `UvrPublicRepository` (`portal/Repositories/UvrPublicRepository.php`), `portal/Views/browse.php` y `portal/Views/partials/browse/detail/uvr.php`.

### B. Ampliaciones de Fase 3 (`PENDIENTE DE DESARROLLO`)
- `CatalogRepository::relationsBatchForItems(array $itemIds)`: recuperación por lotes (batch) de equivalencias `approved` vigentes (excluyendo `deprecated`).
- `UvrPublicRepository::publishedBatchForItems(array $itemRefs)`: recuperación por lotes (batch) de UVR publicada y vigente sobre vistas públicas existentes.
- Agrupación por prestación canónica en `BrowseService::search()` aplicando las reglas de [`verificacion-equivalencias.md`](verificacion-equivalencias.md#4-reglas-de-estados-y-agrupación).
- Ficha profesional con cuatro bloques desacoplados (Identificación, Equivalencias, UVR publicada y el Bloque D de Aranceles documentado únicamente como extensión futura de Fase 6, fuera del criterio de aceptación de Fase 3).
- Métricas de consulta sin datos clínicos personales.

*(Nota: el módulo completo de aranceles, financiadores, planes y convenios corresponde exclusivamente a la **Fase 6** y no forma parte de esta especificación de Fase 3.)*

---

## 4. Estrategia batch para evitar consultas N+1 (Fase 3)

- **Requisitos obligatorios:**
  1. Ausencia de consultas N+1 (ningún loop que dispare queries por cada ítem listado).
  2. Consultas batch para equivalencias aprobadas y vigentes (`IN (...)`).
  3. Consultas batch para UVR publicada y vigente (`IN (...)`).
  4. Medición de consultas reales y pruebas de rendimiento con datos representativos, documentando el número efectivo de queries tras implementar y probar (sin asumir ni fijar de antemano un máximo arbitrario).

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
2. Identificación clara de códigos de origen, equivalencias vigentes (`approved`) y UVR publicada y vigente.
3. Carga por lotes de equivalencias y UVR sin consultas N+1, con medición real documentada post-implementación.
4. Ficha en 4 bloques desacoplados donde el Bloque D (Aranceles) queda como extensión futura de Fase 6 sin bloquear Fase 3.
