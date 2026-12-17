# Verificación Operativa UVR — Origen Salud

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo diagnóstico y documentación; sin cambios de código ni BD.

---

## 1. Estado de verificación en producción (`NO VERIFICABLE` desde este entorno)

- **Limitación técnica:** en el entorno local (`Windows`), `PortalDatabase::connection()` devuelve `database_not_configured`.
- **Evidencia documental en el repositorio:** existen los artefactos SQL (`sql/08_arquitectura/fase6_uvr.sql`, `uvr_transversal_prestaciones.sql`, `uvr_publicacion_legacy.sql`, `uvr_elegibilidad_catalogos.sql`), pero **no** existe en el repositorio un registro de ejecución fechado contra la base viva de producción.
- **Clasificación:** la presencia efectiva de filas en `os_uvr_eligible_catalog`, `os_uvr_valuation`, `os_uvr_prestacion_valuation`, `os_prestacion`, `os_uvr_profile` y vistas públicas en `origen_codes` queda clasificada como **`NO VERIFICABLE`** hasta ejecutar las consultas de solo lectura del §5 en el VPS. *(Nota: no asumir que `origen_codes` y `origen_salud` son la misma base.)*

---

## 2. Tablas, vistas y flujo real (`IMPLEMENTADO EN REPOSITORIO`)

### Nombres canónicos verificados en SQL y PHP
- **Elegibilidad:** `public.os_uvr_eligible_catalog`
- **Flujo clásico U0–U6:** `os_uvr_valuation`, `os_uvr_component`, `v_os_uvr_valuation_governed`, `v_os_uvr_valuation_public`
- **Flujo transversal U7-B:** `os_prestacion`, `os_prestacion_codigo`, `os_uvr_profile`, `os_uvr_profile_component`, `os_uvr_prestacion_valuation`, `os_uvr_prestacion_component`, `v_os_uvr_prestacion_total`, `v_os_uvr_prestacion_public`
- **Conversión e índices:** `os_uvr_conversion`, `os_uvr_geo_index`

### Controladores, servicios y repositorios
- `AdminUvrController` → `UvrGovernanceService` (`editableCatalogs()`, `proposalCatalogs()`, `propose()`, `recordReview()`, `decide()`, `publish()`) → `UvrRepository` + `CatalogReferenceRepository` (`uvrEligibleCatalogs()`, `isUvrEligible()`).
- Consulta pública: `BrowseService::detail()` → `UvrPublicRepository::publishedForItem()` → `portal/Views/partials/browse/detail/uvr.php`.

---

## 3. Estados reales (`os_review_state`) y regla de publicación

Definidos en `sql/08_arquitectura/fase1_infraestructura.sql:91-99` y usados en U0–U6 / U7-B:
- **No publicables (`is_publication_allowed = FALSE`):** `unknown`, `unreviewed`, `draft`, `in_review`, `reviewed`, `retired` (además de `review` en el `CHECK` de `os_prestacion`/`os_uvr_profile`).
- **Aprobado (`approved`, `is_publication_allowed = TRUE`):** decisión aprobatoria emitida (`decide()`), **pero aún no publicada** al público.
- **Publicado (`published` con `published_at IS NOT NULL`):** único estado visible en `v_os_uvr_prestacion_public` / `v_os_uvr_valuation_public` y `UvrPublicRepository::publishedForItem()`, respetando además vigencia (`valid_to IS NULL OR valid_to >= CURRENT_DATE`).

> **Regla estricta:** aprobación (`approved`) y publicación (`published`) **no** son sinónimos. Una valoración aprobada no se muestra en Browse hasta ejecutarse `publish()`.

---

## 4. Elegibilidad de catálogos (`IMPLEMENTADO EN REPOSITORIO`)

- Fuente única de verdad: `public.os_uvr_eligible_catalog` (sin inferencias por nombre, sufijos `-PR`, `LIKE` ni listas negras).
- `sql/08_arquitectura/uvr_elegibilidad_catalogos.sql` habilita explícitamente `dentar-pr` y `oftar-pr` y protege `v_os_uvr_prestacion_public` y `os_uvr_prestacion_valuation`.
- `UvrGovernanceService` valida `isUvrCatalog()` en `editableCatalogs()`, `proposalCatalogs()`, `propose()` (ambos modos), `decide()` y `publish()`.

---

## 5. Consultas de verificación de solo lectura para ejecutar en el VPS (`origen_codes`)

```sql
BEGIN READ ONLY;

SELECT 'os_uvr_eligible_catalog' AS objeto, count(*) AS filas
  FROM public.os_uvr_eligible_catalog WHERE is_active = TRUE
UNION ALL SELECT 'os_uvr_valuation', count(*) FROM public.os_uvr_valuation
UNION ALL SELECT 'v_os_uvr_valuation_public', count(*) FROM public.v_os_uvr_valuation_public
UNION ALL SELECT 'os_prestacion', count(*) FROM public.os_prestacion
UNION ALL SELECT 'os_uvr_profile', count(*) FROM public.os_uvr_profile
UNION ALL SELECT 'os_uvr_prestacion_valuation', count(*) FROM public.os_uvr_prestacion_valuation
UNION ALL SELECT 'v_os_uvr_prestacion_public', count(*) FROM public.v_os_uvr_prestacion_public;

SELECT catalog_code, is_active, source_reference
  FROM public.os_uvr_eligible_catalog
 ORDER BY catalog_code;

ROLLBACK;
```
