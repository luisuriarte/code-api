# Auditoría de Producto del Módulo UVR y Capacidades Existentes

**Objetivo:** verificar qué existe realmente en el código del repositorio (`[REPO]`), qué requiere mejoras y qué falta para las dimensiones **Consultar**, **Valorar** y **Normalizar**.

> [!NOTE]
> Las rutas del panel de gestión en el repositorio se enrutan bajo `/admin/uvr/*` en `portal/Router.php` (accedidas desde `web/admin.php` / `portal/Controllers/AdminUvrController.php`).

---

## 1. Funcionalidades ya existentes verificadas en el código (`[REPO]`)

### 1.1 Panel de gestión UVR (`portal/Controllers/AdminUvrController.php`)
- **A · Valoraciones (`/admin/uvr`):** lista valoraciones gobernadas e importe referencial calculado (`UvrImporteService`).
- **B · Catálogos editables (`/admin/uvr/catalogs`):** muestra únicamente catálogos habilitados en `public.os_uvr_eligible_catalog` (`dentar-pr`, `oftar-pr`).
- **C · Propuestas (`/admin/uvr/proposals`):** alta de propuestas por ítem (`work`, `practice_expense`, `professional_liability`) en modo clásico U0–U6 y transversal U7-B.
- **D · Tareas de revisión / aprobación (`/admin/uvr/tasks`):** flujo de doble revisión y decisión (`decide()`), con bloqueo de auto-aprobación (`Rbac::canApprove`).
- **E · Comparación (`/admin/uvr/compare`):** contraste entre versiones/metodologías.
- **F · Metodologías (`/admin/uvr/methodologies`):** visualización de perfiles y metodologías.
- **G · Conversión monetaria (`/admin/uvr/monetary`):** tabla `os_uvr_conversion` e índices geográficos (`os_uvr_geo_index`) aislados de las unidades relativas.

### 1.2 Elegibilidad, API pública y sitio web
- **Elegibilidad centralizada:** `CatalogReferenceRepository::uvrEligibleCatalogs()` y `isUvrEligible()` contra `public.os_uvr_eligible_catalog` (`sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`).
- **Exposición pública en API y Browse:** `RelatedCodesResolver::collectUvr()` y `UvrPublicRepository::publishedForItem()` leen `public.v_os_uvr_prestacion_public` (y `v_os_uvr_valuation_public`), excluyendo diagnósticos (`dentar-dx`, `oftar-dx`).
- **Buscadores existentes (ver [`auditoria-busqueda-profesional.md`](auditoria-busqueda-profesional.md)):** `/{locale}/browse` (`BrowseController` + `BrowseService` + `CatalogRepository` directo a PostgreSQL con `ALLOW_RESTRICTED_SELECTS = true`) y `/search` legacy (`web/search.php` → `/v1/search`).
- **Sitio público y Demo:** `/{locale}/uvr` (`web/uvr.php`) explica la metodología de solo lectura; `TrialApiProvisioner` emite claves Demo `org_demo_...` (10 días, rate limitado) en Solicitud de Servicios (`API-DEMO-10D`).

---

## 2. Qué requiere mejoras y qué falta para adopción profesional

| Dimensión | Estado actual (`[REPO]`) | Qué requiere mejora o falta implementar |
| --- | --- | --- |
| **Valorar (UVR)** | Motor completo en `/admin/uvr/*` y vista pública teórica en `/uvr`. | 1) Verificar en producción si `os_prestacion` y `os_uvr_profile` están poblados o vacíos.<br>2) Agregar ejemplos prácticos por especialidad en `/uvr` sin presentar aranceles oficiales.<br>3) Mejorar la consulta pública para profesionales sin acceso a `/admin`. |
| **Consultar (Aranceles y convenios)** | Solo existen tablas genéricas (`os_fee_schedule`, `os_fee_item`) sin financiadores, planes, coseguros ni flujo de validación. | **Falta completo:** módulo `Administración → Gestión → Aranceles y convenios`, modelo de datos (`modelo-datos-aranceles.md`), buscador profesional tipo referencia Regional IV y trazabilidad de fuentes. |
| **Normalizar (DENTAR / OFTAR)** | Catálogos publicados y navegables en `/browse`, `/v1/*` y `/fhir/*`. 270 relaciones `referencia_literal` en odontología; tabla `os_oftar_nomenclador_match` en oftalmología. | Facilitar búsqueda inversa *"mi código habitual → código canónico → UVR/arancel"* y completar revisión humana de pares `proposed` en oftalmología. |
| **Verificación en producción** | Validado en repo local (`php tests/run.php`: 4680 checks) y migración de elegibilidad aplicada en `origen_codes`. | Confirmar en producción el volumen de filas reales en `os_uvr_valuation`, `os_uvr_prestacion_valuation`, `os_fee_schedule` y `os_oftar_nomenclador_match` (ver consultas en [`verificacion-operativa-uvr.md`](verificacion-operativa-uvr.md)). |
