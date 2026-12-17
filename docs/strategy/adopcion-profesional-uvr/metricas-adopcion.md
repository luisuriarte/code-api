# Métricas de Adopción — Origen Salud

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md) y con las seis fases de la estrategia: **cero estimaciones**.

---

## 1. Reorganización en cuatro dimensiones independientes (A, B, C y D)

### A. Integración API

Mide el consumo externo de `DENTAR` y `OFTAR` mediante clientes API (integración tecnológica, **no adopción profesional individual ni uso web**). No deben contabilizarse registros sin consumo como adopción.

- **Clientes registrados:** registros en `public.api_clients` (`sql/01_schema/design.sql`: `id`, `institution_name`, `api_key`, `rate_limit_per_second`, `is_active`, `created_at`).
- **Clientes habilitados:** registros de `public.api_clients` con `is_active = TRUE`.
- **Clientes de prueba:** registros en `public.api_trial_clients` (`sql/09_admin/crear_tabla_api_trial_clients.sql`: `id`, `email_normalized`, `organization_name`, `key_prefix`, `rate_limit_per_second`, `daily_limit`, `started_at`, `expires_at`, `is_active`).
- **Clientes con consumo efectivo:** `PENDIENTE DE VERIFICACIÓN` (ni `api_clients` ni `api_trial_clients` almacenan contadores de requests efectivos ni desagregación por catálogo).
- **Clientes con consumo recurrente:** `PENDIENTE DE VERIFICACIÓN` (requiere registros de consumo API verificados en producción por cliente, endpoint y período).

### B. Uso web Browse

Mide consultas realizadas desde la plataforma web (`/{locale}/browse` vía `BrowseController` / `BrowseService`). Actualmente no existe instrumentación específica (`PENDIENTE DE DESARROLLO`):

- Consultas de nomencladores (`PENDIENTE DE DESARROLLO`).
- Consultas de prestaciones canónicas (`PENDIENTE DE DESARROLLO`).
- Consultas de equivalencias aprobadas y vigentes (`PENDIENTE DE DESARROLLO`).
- Consultas de UVR publicada (`PENDIENTE DE DESARROLLO`).
- Consultas de información económica (`PENDIENTE DE DESARROLLO`).
- Catálogo consultado (`PENDIENTE DE DESARROLLO`).
- Canal de acceso (`PENDIENTE DE DESARROLLO`).

### C. Adopción profesional

Define adopción como utilización profesional comprobable, diferenciando uso individual y organizacional cuando la fuente lo permita. No deben afirmarse métricas de usuarios activos o recurrentes sin eventos reales que permitan calcularlas:

- **Usuario registrado:** `PENDIENTE DE VERIFICACIÓN` en `os_customer` / portal de clientes según esquema de identidad.
- **Usuario activo:** `PENDIENTE DE DESARROLLO` (requiere eventos reales de Browse o sesión autenticada vinculados a acción).
- **Usuario recurrente:** `PENDIENTE DE DESARROLLO` (requiere serie temporal de eventos reales de consulta).
- **Organización activa:** `PENDIENTE DE DESARROLLO` (requiere vinculación `organization_id` con eventos reales de uso).
- **Profesional que consulta nomencladores:** `PENDIENTE DE DESARROLLO`.
- **Profesional que consulta UVR:** `PENDIENTE DE DESARROLLO`.
- **Profesional que utiliza DENTAR:** `PENDIENTE DE DESARROLLO`.
- **Profesional que utiliza OFTAR:** `PENDIENTE DE DESARROLLO`.

### D. Participación en gobernanza

Utiliza `public.os_governance_review` (`sql/08_arquitectura/fase4_gobernanza.sql`: `id`, `request_id`, `reviewer_actor`, `reviewer_user_id`, `reviewer_role`, `outcome`, `rationale`, `reviewed_at`) y `public.os_governance_decision` (`evidence_reference`) exclusivamente para medir actividad de revisión y gobernanza (**no** es indicador directo de adopción de Browse ni de uso profesional):

- **Revisiones realizadas:** filas en `os_governance_review` (`PENDIENTE DE VERIFICACIÓN` de datos reales en producción).
- **Participantes:** `reviewer_user_id` / `reviewer_actor` distintos en `os_governance_review` (`PENDIENTE DE VERIFICACIÓN` en producción).
- **Revisiones aprobadas:** `outcome = 'approved'` con decisión en `os_governance_decision` (`PENDIENTE DE VERIFICACIÓN` en producción).
- **Revisiones pendientes:** solicitudes en `os_governance_request` sin cierre aprobado (`PENDIENTE DE VERIFICACIÓN` en producción).
- **Participación institucional documentada:** sujeta a actas y `evidence_reference` verificables (`PENDIENTE DE VERIFICACIÓN`).

---

## 2. Revisión de fuentes reales en el repositorio

| Fuente | Qué existe comprobado en repositorio | Qué NO demuestra / Limitación | Estado |
| --- | --- | --- | --- |
| `public.api_clients` | Esquema (`sql/01_schema/design.sql`) con `institution_name`, `is_active`, `rate_limit_per_second`, `created_at` | No demuestra consumo efectivo, catálogo consultado ni adopción profesional individual | `PENDIENTE DE VERIFICACIÓN` (datos en producción) |
| `public.api_trial_clients` | Esquema (`sql/09_admin/crear_tabla_api_trial_clients.sql`) con `organization_name`, `daily_limit`, `started_at`, `expires_at`, `is_active` | No demuestra consumo efectivo ni adopción web | `PENDIENTE DE VERIFICACIÓN` (datos en producción) |
| `os_customer.audit_log` | Esquema (`sql/10_portal_clientes/V5.001__os_customer_identity.up.sql`) con `occurred_at`, `actor_user_id`, `organization_id`, `action`, `object_type`, `object_id`, `result`, `context` | No garantiza registro sistemático de catálogo, canal ni consultas de Browse | `PENDIENTE DE VERIFICACIÓN` / `PENDIENTE DE DESARROLLO` |
| `public.os_governance_review` | Esquema (`sql/08_arquitectura/fase4_gobernanza.sql`) con `reviewer_user_id`, `reviewer_role`, `outcome`, `reviewed_at` | No representa actividad de consulta profesional en la plataforma | Implementado en repositorio (`PENDIENTE DE VERIFICACIÓN` en producción) |
| Logs HTTP de Nginx | Log de acceso HTTP de servidor web | No identifica de forma fiable el catálogo consultado ni la identidad profesional | No apto como métrica de adopción profesional |
| Telemetría específica de Browse | Inexistente en el repositorio actual | No hay eventos ni tablas dedicadas para uso web de Browse | `PENDIENTE DE DESARROLLO` |

---

## 3. Privacidad

- No almacenar términos de búsqueda (`q`) que puedan contener información clínica personal.
- La futura instrumentación deberá registrar eventos mínimos, con identificación de **canal**, **tipo de acción**, **catálogo** y **usuario u organización** cuando corresponda, aplicando controles de privacidad y acceso compatibles con la política de privacidad vigente.

---

## 4. Separación económica

Mantener estrictamente separados: (1) valores genéricos de catálogo (`os_fee_item` / `os_fee_schedule` vía `CatalogRepository::itemValues()`, sin telemetría: `PENDIENTE DE DESARROLLO`), (2) valoración técnica relativa UVR (`os_uvr_*`), y (3) aranceles contractuales por financiador (Fase 6: `PENDIENTE DE DESARROLLO`).
