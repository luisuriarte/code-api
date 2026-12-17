# Auditoría de Producto del Módulo UVR

**Objetivo:** relevar las capacidades reales del módulo UVR en el repositorio actual y detectar lo necesario para convertirlo en puerta de entrada para profesionales.

---

## 1. Infraestructura existente verificada (`[REPO]`)

### 1.1 Panel administrativo (`/admin/uvr` — `AdminUvrController.php`)
Cuenta con vistas A–G protegidas por `AdminGuard` (`permission => 'catalog.view'` y RBAC granular por catálogo):
- **A · Valoraciones (`/admin/uvr`):** lista valoraciones gobernadas (`v_os_uvr_valuation_governed`) e importe referencial (`UvrImporteService`).
- **B · Catálogos editables (`/admin/uvr/catalogs`):** muestra únicamente catálogos elegibles en `public.os_uvr_eligible_catalog` (`dentar-pr`, `oftar-pr`).
- **C · Propuestas (`/admin/uvr/proposals`):** creación de propuestas de valoración por ítem (`work`, `practice_expense`, `professional_liability`) con soporte para modo clásico U0–U6 y modo transversal U7-B (`os_prestacion`, `os_uvr_profile`).
- **D · Tareas de revisión / aprobación (`/admin/uvr/tasks`):** flujo de doble revisión y decisión (`decide()`), impidiendo auto-aprobación (`Rbac::canApprove`).
- **E · Comparación (`/admin/uvr/compare`):** comparación entre versiones/metodologías.
- **F · Metodologías (`/admin/uvr/methodologies`):** consulta de metodologías y perfiles.
- **G · Conversión monetaria (`/admin/uvr/monetary`):** administración de `os_uvr_conversion` e índices geográficos (`os_uvr_geo_index`), desacoplada de los valores relativos.

### 1.2 Elegibilidad y seguridad de datos
- Centralizada en `public.os_uvr_eligible_catalog` (`sql/08_arquitectura/uvr_elegibilidad_catalogos.sql`).
- `CatalogReferenceRepository::uvrEligibleCatalogs()` y `isUvrEligible()` gobiernan UI y backend (`propose()`, `decide()`, `publish()`).
- Triggers en PostgreSQL: `trg_os_uvr_valuation_eligible` (U0–U6) y `trg_os_uvr_prestacion_valuation_eligible` (U7-B).
- Vista pública `v_os_uvr_prestacion_public` y `RelatedCodesResolver::collectUvr()` filtran exclusivamente valoraciones publicadas en catálogos elegibles.

### 1.3 Presentación pública (`web/uvr.php` y `README-UVR.md`)
- Página trilingüe (`/{locale}/uvr`) de solo lectura que explica la metodología UVR/SVP sin exponer valores no aprobados.
- `README-UVR.md` documenta la metodología y separación entre unidad relativa e importe.

---

## 2. Brechas y trabajo pendiente para adopción profesional

| Área | Situación actual | Necesidad para Fase 1–2 |
| --- | --- | --- |
| **Acceso de profesionales** | `/admin/uvr` requiere rol administrativo (`os_admin`). Los profesionales externos no tienen vista consultiva/participativa propia. | Evaluar qué parte de las valoraciones publicadas (`v_os_uvr_prestacion_public`) se expone en `/browse`, `/uvr` o `/portal-clientes` en modo lectura/simulación. |
| **Presentación institucional** | `web/uvr.php` explica la teoría metodológica, pero no incluye casos prácticos comparativos con nomencladores habituales. | Incorporar material institucional y ejemplos concretos de odontología (y luego oftalmología) sin declarar aranceles oficiales. |
| **Poblado de tablas transversales U7-B** | El esquema U7-B (`os_prestacion`, `os_uvr_profile`) está preparado; `transversal()` solo se activa cuando existen prestaciones y perfiles cargados. | Cargar perfiles metodológicos piloto para odontología (`dentar-pr`) y oftalmología (`oftar-pr`) con respaldo documental. |
| **Búsqueda desde nomenclador habitual** | Existen 270 relaciones `referencia_literal` entre `nomenclador-odontologico-ar` y `dentar-pr`, y tabla `os_oftar_nomenclador_match` para OFTAR. | Facilitar en la interfaz que un profesional busque su código habitual y visualice la prestación canónica equivalente y su estado UVR. |
| **Canales de feedback** | Existe `/portal-clientes` (SSO + tickets FreeScout + alertas WhatsApp) y contacto público. | Canalizar observaciones de referentes/pilotos hacia tickets etiquetados para trazabilidad. |

---

## 3. Conclusión de auditoría de producto

No es necesario reconstruir ni duplicar el motor UVR: la base técnica (`AdminUvrController`, gobernanza RBAC, versionado, vigencias, separación monetaria y elegibilidad en `os_uvr_eligible_catalog`) ya está resuelta. El foco de la Fase 1–2 está en **documentación institucional, carga piloto gobernada y experiencia de consulta/equivalencias para profesionales**.
