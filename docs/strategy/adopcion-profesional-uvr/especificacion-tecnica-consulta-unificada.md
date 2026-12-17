# Especificación Técnica — Consulta Profesional Unificada

**Proyecto:** Adopción Profesional UVR (`med.origen.ar`)  
**Estado:** Especificación lista para revisión y autorización (Fase 2). No implementada en código.

---

## 1. Arquitectura y principios obligatorios

- **Acceso interno directo a PostgreSQL:** `med.origen.ar` consulta PostgreSQL desde el backend PHP (`PortalDatabase::connection()`, rol de solo lectura `origen_med`). El navegador nunca accede a BD y la experiencia interna **no** depende de la API pública `/v1/*`.
- **Evolución de Browse Codes (sin buscador paralelo):** toda la implementación se construye extendiendo `BrowseController`, `BrowseService`, `CatalogRepository`, `UvrPublicRepository` y las vistas de `portal/Views/browse.php`.
- **Dimensiones desacopladas:** Identificación, Equivalencias, UVR y Aranceles operan como bloques independientes; la falta de datos en uno nunca oculta los otros.

---

## 2. Reutilización de componentes existentes (`[REPO]`)

| Componente existente | Qué se reutiliza | Ampliación requerida en Fase 3 |
| --- | --- | --- |
| `portal/Controllers/BrowseController.php` | Enrutado `/{locale}/browse`, fragmentos AJAX (`fragment=results\|detail`), paginación, facetas y 404 SEO. | Añadir parámetros opcionales `payer`, `has_uvr`, `has_fee`, `mode=pro` (vista profesional). |
| `portal/Services/BrowseService.php` | `RateLimiter::hit('browse', ...)`, caché 60 s, normalización de dominios/catálogos/filtros. | Enriquecer `search()` en lote (batch) con equivalencias aprobadas, resumen UVR y resumen arancelario. |
| `portal/Repositories/CatalogRepository.php` | `search()`, `find()`, `itemRelations()`, `itemValues()`, `catalogFacets()`. | Añadir consultas batch por lista de `item_id` (`IN (...)`) para evitar N+1. |
| `portal/Repositories/UvrPublicRepository.php` | `publishedForItem()` sobre `v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public`. | Añadir `publishedBatchForItems(array $itemRefs)` para traer UVR de toda la página en 1 sola consulta. |
| `portal/Views/browse.php` y `partials/browse/detail/uvr.php` | Layout de explorador, tabla UVR y badges multilingües. | Tarjeta de resultado agrupada + Ficha en 4 bloques independientes (A–D). |

---

## 3. Estrategia de rendimiento (Cero consultas N+1)

Para una página de `limit` resultados (ej. 20 ítems):
1. **Consulta 1 (búsqueda base):** `CatalogRepository::search()` devuelve los `N` ítems paginados (`item_id`, `catalog_code`, `official_code`, `permanent_code`, `term`, `domain`).
2. **Consulta 2 (equivalencias batch):** 1 query `WHERE item_id IN (...)` sobre `os_catalog_relation` / `os_prestacion_codigo` (solo `approved`/`deprecated`).
3. **Consulta 3 (UVR publicada batch):** 1 query `WHERE item_id IN (...) OR external_code IN (...)` sobre `v_os_uvr_prestacion_public` y `v_os_uvr_valuation_public` (excluyendo `dentar-dx`, `oftar-dx`).
4. **Consulta 4 (aranceles vigentes batch — cuando exista el módulo):** 1 query `WHERE canonical_item_id IN (...)` sobre el futuro repositorio `FeeAgreementRepository`.

Total por búsqueda paginada: **3–4 consultas SQL constantes**, independiente de `N`.

---

## 4. Reglas de agrupación y contrato de datos propuesto

- **Agrupación:** si un resultado de un nomenclador externo (`nomenclador-odontologico-ar`) posee una equivalencia `approved` hacia una prestación canónica (`dentar-pr` / `os_prestacion`), el resultado conserva visible el **código de origen buscado**, muestra un badge con la **prestación canónica** y evita duplicar filas idénticas cuando varios códigos convergen en la misma página.
- **Contrato de cada ítem en resultados / ficha:**
  ```text
  {
    identification: { item_id, domain, catalog_code, catalog_label, official_code, permanent_code, term, is_diagnosis },
    equivalences:   [ { target_catalog, target_code, target_term, relation_type, review_status, source } ],
    uvr:            { eligible: bool, published: bool, items: [ { profile_code, version_tag, methodology, work_uvr, practice_expense_uvr, professional_liability_uvr, total_uvr, valid_from, valid_to, currency, reference_amount, is_estimate: true } ] },
    fees:           { available: bool, items: [ { payer, plan, agreement, external_code, amount, currency, valid_from, valid_to, conditions, source_type, validation_status } ] }
  }
  ```

---

## 5. Diseño de Ficha de Prestación (4 bloques independientes)

1. **Bloque A — Identificación:** nombre, código oficial, código permanente, catálogo de origen, especialidad, marca explícita si es diagnóstico (`sin UVR`).
2. **Bloque B — Equivalencias:** prestación canónica, códigos relacionados, tipo (`exact`/`narrower`/`broader`/`referencia_literal`) y estado (`approved` vs. `proposed` sin propagación).
3. **Bloque C — Valoración UVR:** total UVR, componentes (`work`, `practice_expense`, `professional_liability`), perfil, versión, vigencia y aclaración *"Valoración técnica relativa; no constituye arancel oficial"*.
4. **Bloque D — Aranceles y Convenios:** listado filtrable por financiador/plan con importe, moneda, vigencia, coseguro, autorización, tope de sesiones, fuente y estado de verificación *(muestra aviso honesto cuando aún no hay aranceles cargados)*.

---

## 6. Permisos, visibilidad y seguridad

- Datos públicos (`med.origen.ar`): catálogos publicados, equivalencias `approved`, UVR en `v_os_uvr_*_public` y aranceles públicos con fuente verificada.
- Datos restringidos: propuestas `draft`/`review`/rechazadas, aranceles `pending_verification` o convenios cerrados, y datos de prueba nunca se exponen al público.
- La validación de acceso y filtrado ocurre siempre en el backend PHP (`PortalDatabase` / `AdminGuard`).

---

## 7. Criterios de aceptación para la implementación posterior

1. Buscar un código del `nomenclador-odontologico-ar` muestra su nombre original, su equivalencia aprobada a `DENTAR-PR` (si existe) y la UVR publicada de la prestación canónica.
2. Buscar un diagnóstico (`dentar-dx`, `oftar-dx`) muestra bloque A completo y **nunca** muestra UVR ni permite propagación.
3. Una página de 20 resultados ejecuta como máximo 4 consultas SQL (sin N+1).
4. La ausencia de aranceles o de UVR no rompe ni oculta los demás bloques de la ficha.
5. Replicable a `OFTAR-PR` y nomencladores CAO/Regionales cambiando únicamente datos aprobados, sin duplicar motor.
