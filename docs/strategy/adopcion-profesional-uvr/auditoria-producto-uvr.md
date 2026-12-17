# Auditoría de Producto del Módulo UVR y Capacidades Existentes

**Objetivo:** relevar las capacidades reales del módulo UVR en el repositorio (`[REPO]`), usando los nombres exactos de tablas, vistas y rutas.

> [!NOTE]
> Las rutas del panel de gestión en el repositorio se enrutan bajo `/admin/uvr/*` en `portal/Router.php` (`AdminUvrController`), no duplicando el motor existente.

---

## 1. Infraestructura existente verificada (`IMPLEMENTADO EN REPOSITORIO`)

### 1.1 Panel de gestión UVR (`portal/Controllers/AdminUvrController.php`)
- **A · Valoraciones (`/admin/uvr`):** lista valoraciones gobernadas (`public.v_os_uvr_valuation_governed`) e importe referencial (`UvrImporteService::calcular()`).
- **B · Catálogos editables (`/admin/uvr/catalogs`):** lista exclusivamente los catálogos habilitados en `public.os_uvr_eligible_catalog` mediante `UvrGovernanceService::editableCatalogs()` → `CatalogReferenceRepository::uvrCatalogs()`.
- **C · Propuestas (`/admin/uvr/proposals`):** alta de propuestas en flujo U0–U6 (`os_uvr_valuation`, `os_uvr_component`) o transversal U7-B (`os_prestacion`, `os_uvr_profile`, `os_uvr_prestacion_valuation`, `os_uvr_prestacion_component`).
- **D · Revisión / Aprobación (`/admin/uvr/tasks`):** doble revisión (`os_governance_review`) y decisión (`os_governance_decision`), bloqueando auto-aprobación (`Rbac::canApprove()`).
- **E · Comparación (`/admin/uvr/compare`)** y **F · Metodologías (`/admin/uvr/methodologies`)**.
- **G · Conversión monetaria (`/admin/uvr/monetary`):** gestiona `os_uvr_conversion` y `os_uvr_geo_index`, separados de las unidades relativas.

### 1.2 Elegibilidad y consulta pública
- **Elegibilidad centralizada (`IMPLEMENTADO EN REPOSITORIO`):** `public.os_uvr_eligible_catalog` es la fuente única de verdad en SQL (`sql/08_arquitectura/fase6_uvr.sql`, `uvr_elegibilidad_catalogos.sql`) y en PHP (`CatalogReferenceRepository::uvrEligibleCatalogs()`, `isUvrEligible()`). Contempla `dentar-pr` y `oftar-pr`.
- **Consulta pública (`IMPLEMENTADO EN REPOSITORIO`):** `UvrPublicRepository::publishedForItem()` lee `public.v_os_uvr_prestacion_public` y `public.v_os_uvr_valuation_public`, excluyendo `dentar-dx` y `oftar-dx` y ocultando estados no publicados.
- **Presentación web (`IMPLEMENTADO EN REPOSITORIO`):** `/{locale}/uvr` (`web/uvr.php`) explica la metodología en modo solo lectura; `/{locale}/browse` (`portal/Views/partials/browse/detail/uvr.php`) renderiza la UVR publicada dentro de la ficha de detalle.

---

## 2. Estado de verificación y brechas para adopción profesional

| Aspecto | Clasificación | Detalle |
| --- | --- | --- |
| Elegibilidad centralizada en `os_uvr_eligible_catalog` y validaciones PHP | **IMPLEMENTADO EN REPOSITORIO** | Ya implementada; no requiere re-proponer su centralización. |
| Estado vivo de tablas y valoraciones publicadas en producción | **NO VERIFICABLE** *(local)* | `PortalDatabase::connection()` devuelve `database_not_configured` en este entorno; falta confirmar en el VPS mediante `verificacion-operativa-uvr.md`. |
| UVR visible en listado de resultados de Browse | **PENDIENTE DE DESARROLLO** | Hoy solo se consulta al abrir la ficha individual (`BrowseService::detail()`). |
| Casos prácticos por especialidad en `/uvr` | **PENDIENTE DE DESARROLLO** | `web/uvr.php` es puramente metodológico. |
| Módulo de aranceles por financiador | **PENDIENTE DE DESARROLLO** | `os_fee_schedule` / `os_fee_item` son genéricos (`verificacion-aranceles.md`). |
