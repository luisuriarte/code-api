# Verificación Operativa UVR — Origen Salud

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo diagnóstico y documentación; sin cambios de código ni BD.

> [!NOTE]
> **Limitación de acceso a producción (`NO VERIFICABLE` localmente):** En este entorno local (`Windows`) `PortalDatabase::connection()` devuelve `database_not_configured`. Por lo tanto, los hallazgos de código y esquema corresponden a **IMPLEMENTADO EN REPOSITORIO**, la migración `uvr_elegibilidad_catalogos.sql` fue **VERIFICADO EN PRODUCCIÓN** en sesión previa (COMMIT aplicado sobre `origen_codes`), y los conteos vivos de valoraciones/tablas quedan clasificados como **NO VERIFICABLE** hasta ejecutar las consultas de solo lectura del §5.

---

## 1. Flujo completo del sistema UVR (Administración → Consulta pública)

### 1.1 Administración (`/admin/uvr/*` — `AdminUvrController`)
- **Estado:** **IMPLEMENTADO EN REPOSITORIO** (`portal/Controllers/AdminUvrController.php`, `portal/Admin/UvrGovernanceService.php`, `portal/Admin/UvrImporteService.php`, `portal/Repositories/UvrRepository.php`).
- **Flujo gobernado:**
  1. `propose()` → crea valoración en estado `draft`/`unknown` con 3 componentes (`work`, `practice_expense`, `professional_liability`) y registra solicitud en `os_governance_request`.
  2. `recordReview()` → doble revisión técnica/editorial en `os_governance_review`.
  3. `decide()` → decisión aprobatoria (`approved`) en `os_governance_decision`; `Rbac::canApprove()` impide auto-aprobación.
  4. `publish()` → publica la valoración (`published_at`, `review_status = 'published'`); trigger de inmutabilidad (`C12`) impide modificar filas publicadas (nueva versión = nueva fila).
- **Dos ramas soportadas:**
  - **Legacy U0–U6:** `os_uvr_valuation` + `os_uvr_component` → vista gobernada `v_os_uvr_valuation_governed` → vista pública `v_os_uvr_valuation_public` (`sql/08_arquitectura/uvr_publicacion_legacy.sql`).
  - **Transversal U7-B:** `os_prestacion` + `os_prestacion_codigo` + `os_uvr_profile` + `os_uvr_prestacion_valuation` + `os_uvr_prestacion_component` → `v_os_uvr_prestacion_total` → `v_os_uvr_prestacion_public` (`sql/08_arquitectura/uvr_transversal_prestaciones.sql`). *(Nota: en el repositorio la tabla se llama `os_uvr_prestacion_valuation`, no `os_uvr_valuation_prestacion`.)*
- **Conversión monetaria e índices:** `os_uvr_conversion` y `os_uvr_geo_index` están aislados de los valores relativos. `UvrImporteService::calcular()` solo calcula `importe_referencial` si `review_status IN ('approved', 'published')` y `uvr_value > 0`.

### 1.2 Consulta pública (`med.origen.ar/browse` — `UvrPublicRepository`)
- **Estado:** **IMPLEMENTADO EN REPOSITORIO** (`portal/Repositories/UvrPublicRepository.php`, `portal/Services/BrowseService.php:179-186`, `portal/Views/partials/browse/detail/uvr.php`).
- `UvrPublicRepository::publishedForItem()` consulta exclusivamente `public.v_os_uvr_prestacion_public` y `public.v_os_uvr_valuation_public` mediante `PortalDatabase::connection()` (`origen_med`), ordenando por `published_at DESC`.
- **Privacidad garantizada:** propuestas pendientes, borradores (`draft`), en revisión y rechazadas **no** forman parte de ninguna vista pública.

---

## 2. Elegibilidad de catálogos

- **Fuente única de verdad:** `public.os_uvr_eligible_catalog` (**VERIFICADO EN PRODUCCIÓN** tras ejecutar `sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`).
- **Habilitados actualmente:** `dentar-pr` y `oftar-pr`.
- **Excluidos:** diagnósticos (`dentar-dx`, `oftar-dx`), auxiliares (`dentar-an`, `dentar-cl`), familias (`dentar`, `oftar`) y nomencladores externos.
- **Controles consistentes (`IMPLEMENTADO EN REPOSITORIO`):**
  - UI y selector: `CatalogReferenceRepository::uvrEligibleCatalogs()` en `editableCatalogs()` y `proposalCatalogs()`.
  - Backend: `propose()` (legacy y transversal), `decide()` y `publish()` validan `isUvrCatalog()` → `CatalogReferenceRepository::isUvrEligible()`.
  - Base de datos: triggers `trg_os_uvr_valuation_eligible` y `trg_os_uvr_prestacion_valuation_eligible` + filtro en `v_os_uvr_prestacion_public` + bloqueo en `UvrPublicRepository::DIAGNOSIS_CATALOGS`.

---

## 3. Datos publicados, versiones y vigencias

| Elemento | Clasificación | Evidencia / Nota |
| --- | --- | --- |
| Esquema UVR U0–U6 y vista `v_os_uvr_valuation_public` | **IMPLEMENTADO EN REPOSITORIO** | `fase6_uvr.sql`, `uvr_publicacion_legacy.sql` |
| Esquema U7-B (`os_prestacion*`, `os_uvr_prestacion_valuation`) | **IMPLEMENTADO EN REPOSITORIO** | `uvr_transversal_prestaciones.sql` |
| Elegibilidad `dentar-pr` y `oftar-pr` en `os_uvr_eligible_catalog` | **VERIFICADO EN PRODUCCIÓN** | Migración `uvr_elegibilidad_catalogos.sql` (`INSERT 0 2`, `COMMIT`) |
| Existencia de valoraciones publicadas en `origen_codes` | **NO VERIFICABLE** *(local)* | `verificacion_uvr_browse.sql` referencia ejemplo `DNT-PR-000001` / `valuation_id = 8`; requiere `SELECT` en VPS |
| Perfiles cargados en `os_uvr_profile` y prestaciones en `os_prestacion` | **NO VERIFICABLE** *(local)* | Sin acceso directo a BD desde el entorno local |

---

## 4. Limitaciones detectadas para la consulta profesional

1. **Listado vs. ficha (`IMPLEMENTADO PARCIALMENTE`):** Hoy la UVR publicada aparece únicamente dentro de la **ficha de detalle** (`BrowseService::detail()`), no en la lista de resultados de búsqueda de `BrowseService::search()`.
2. **Transversalidad U7-B condicionada:** `UvrGovernanceService::transversal()` solo se activa si `os_prestacion` y `os_uvr_profile` tienen filas; mientras estén vacías opera el flujo legacy U0–U6.

---

## 5. Consultas de verificación de solo lectura (VPS `origen_codes`)

```sql
BEGIN READ ONLY;
SELECT 'os_uvr_eligible_catalog' AS tabla, count(*) FROM public.os_uvr_eligible_catalog WHERE is_active
UNION ALL SELECT 'os_uvr_valuation (total)', count(*) FROM public.os_uvr_valuation
UNION ALL SELECT 'v_os_uvr_valuation_public', count(*) FROM public.v_os_uvr_valuation_public
UNION ALL SELECT 'os_prestacion', count(*) FROM public.os_prestacion
UNION ALL SELECT 'os_uvr_profile', count(*) FROM public.os_uvr_profile
UNION ALL SELECT 'os_uvr_prestacion_valuation', count(*) FROM public.os_uvr_prestacion_valuation
UNION ALL SELECT 'v_os_uvr_prestacion_public', count(*) FROM public.v_os_uvr_prestacion_public;
ROLLBACK;
```
