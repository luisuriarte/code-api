# Métricas de Adopción — Origen Salud

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md) y con las seis fases de la estrategia: **cero estimaciones**.

---

## 1. Definiciones de usuarios y canales de consumo

Toda métrica debe identificar explícitamente el canal de consumo (`API externa` o `Web Browse`) y distinguir cuatro perfiles sin inferencias cruzadas:

- **Cliente API con consumo efectivo:** clave emitida en `api_clients` o `api_trial_clients` con requests comprobados en registros de consumo API. **No** permite inferir identidad profesional individual.
- **Usuario web con consulta verificada:** sesión o usuario en `/{locale}/browse` respaldado por evento verificable de consulta en Browse. **No** equivale a cuenta registrada (`os_customer` / `app_user` sin actividad comprobada).
- **Profesional con uso recurrente comprobado:** usuario individual con consultas web verificadas en múltiples períodos, diferenciando `dentar-*`, `oftar-*`, nomencladores y UVR publicada.
- **Organización con uso comprobado:** entidad (`organization_id`) con actividad web verificada y atribuible, diferenciada del uso individual cuando la fuente lo permita.

> **Reglas de exclusión:** no inferir identidad profesional a partir de una clave API, no contabilizar cuentas registradas como usuarios activos, y no presentar conjuntamente `api_clients`, `api_trial_clients` y `os_customer.audit_log` como prueba de adopción profesional.

---

## 2. Separación estricta de DENTAR y OFTAR por canal

| Métrica | Canal | Qué mide | Fuente real / Estado |
| --- | --- | --- | --- |
| **Integración API DENTAR** | API externa (`/v1/*`, `/fhir/*`) | Consumo externo de `dentar-*` por clientes API | `api_clients`, `api_trial_clients` (solo registro de claves) + logs de consumo API (`PENDIENTE DE VERIFICACIÓN` por catálogo). Mide integración tecnológica, no adopción profesional. |
| **Integración API OFTAR** | API externa (`/v1/*`, `/fhir/*`) | Consumo externo de `oftar-*` por clientes API | `api_clients`, `api_trial_clients` (solo registro de claves) + logs de consumo API (`PENDIENTE DE VERIFICACIÓN` por catálogo). Mide integración tecnológica, no adopción profesional. |
| **Uso web DENTAR** | Web Browse (`/{locale}/browse`) | Consultas web verificadas sobre `dentar-pr`, `dentar-dx` o equivalencias DENTAR | Sin telemetría de Browse en repositorio (`PENDIENTE DE DESARROLLO`). |
| **Uso web OFTAR** | Web Browse (`/{locale}/browse`) | Consultas web verificadas sobre `oftar-pr`, `oftar-dx` o equivalencias OFTAR | Sin telemetría de Browse en repositorio (`PENDIENTE DE DESARROLLO`). |
| **Adopción profesional DENTAR** | Web Browse + Pilotos (Fase 4) | Uso profesional recurrente verificable (individual y organizacional) sobre `dentar-pr`/`dentar-dx` | Sin eventos verificables suficientes (`PENDIENTE DE DESARROLLO`). |
| **Adopción profesional OFTAR** | Web Browse + Pilotos (Fase 5) | Uso profesional recurrente verificable (individual y organizacional) sobre `oftar-pr`/`oftar-dx` | Sin eventos verificables suficientes (`PENDIENTE DE DESARROLLO`). |

---

## 3. Participación profesional y gobernanza

Se separan seis indicadores independientes, restringiendo `os_governance_review` exclusivamente a gobernanza:

| Indicador | Qué mide | Fuente / Estado | Restricción |
| --- | --- | --- | --- |
| **Usuarios activos de la plataforma** | Usuarios web con al menos una consulta verificada en el período | `PENDIENTE DE DESARROLLO` | No contar cuentas registradas sin actividad ni claves API. |
| **Usuarios recurrentes** | Usuarios web con consultas verificadas en múltiples períodos | `PENDIENTE DE DESARROLLO` | No deducir de logs HTTP de Nginx ni de API. |
| **Profesionales que consultan Browse** | Consultas web verificadas de nomencladores, prestaciones canónicas, equivalencias aprobadas e información económica | `PENDIENTE DE DESARROLLO` | Requiere eventos específicos de Browse. |
| **Profesionales que consultan UVR** | Visualizaciones verificadas de UVR publicada y vigente (`UvrPublicRepository`) | `PENDIENTE DE DESARROLLO` | No inferir de revisiones administrativas UVR. |
| **Participantes en revisiones de gobernanza** | Revisores y aprobadores en `os_governance_review` y `os_governance_decision` | Implementado en repositorio (`sql/08_arquitectura/fase4_gobernanza.sql`); datos reales `PENDIENTE DE VERIFICACIÓN` | **Solo** respalda métricas de revisión y gobernanza; nunca actividad web ni adopción profesional. |
| **Instituciones con participación documentada** | Entidades con respaldo o participación formal verificable (`docs/adopcion/informes/AAAA-MM.md`, `evidence_reference`) | Según registros documentales fechados (`PENDIENTE DE VERIFICACIÓN`) | No incluir actores en estado `Potencial`. |

---

## 4. Revisión de fuentes verificadas en el repositorio

| Fuente verificada | Qué contiene realmente | Qué NO demuestra | Estado |
| --- | --- | --- | --- |
| `public.api_clients` (`sql/01_schema/design.sql`) | `id`, `institution_name`, `api_key`, `rate_limit_per_second`, `is_active`, `created_at` | No registra consumo efectivo, catálogo consultado ni identidad profesional | Implementado (datos en producción `PENDIENTE DE VERIFICACIÓN`) |
| `public.api_trial_clients` (`sql/09_admin/crear_tabla_api_trial_clients.sql`) | `id`, `email_normalized`, `organization_name`, `key_prefix`, `rate_limit_per_second`, `daily_limit`, `started_at`, `expires_at`, `is_active` | No demuestra consumo efectivo ni adopción web | Implementado (datos en producción `PENDIENTE DE VERIFICACIÓN`) |
| `os_customer.audit_log` (`sql/10_portal_clientes/V5.001__os_customer_identity.up.sql`) | `occurred_at`, `actor_user_id`, `organization_id`, `action`, `object_type`, `object_id`, `result`, `context` | No garantiza registro de catálogo, canal ni consultas de Browse | `PENDIENTE DE VERIFICACIÓN` / `PENDIENTE DE DESARROLLO` |
| `public.os_governance_review` (`sql/08_arquitectura/fase4_gobernanza.sql`) | `id`, `request_id`, `reviewer_actor`, `reviewer_user_id`, `reviewer_role`, `outcome`, `rationale`, `reviewed_at` | No mide actividad web ni adopción profesional | Implementado (solo gobernanza) |
| Logs HTTP de Nginx | Trazas HTTP de servidor web | No identifican de forma fiable catálogo consultado ni identidad profesional | No apto para métricas de adopción |

---

## 5. Instrumentación futura pendiente de Browse y privacidad

La instrumentación de Browse permanece **`PENDIENTE DE DESARROLLO`** hasta contar con eventos verificables (sin implementar código ni definir nuevas tablas en esta etapa). Los eventos futuros deberán registrar únicamente metadatos mínimos:

- **Catálogo** consultado (por ejemplo `dentar-pr`, `oftar-pr`, nomenclador externo).
- **Acción** realizada (búsqueda, apertura de detalle, consulta de equivalencias aprobadas, consulta de UVR publicada, consulta económica genérica).
- **Canal** de acceso (`web_browse`).
- **Usuario u organización** únicamente cuando corresponda para medir recurrencia y en compatibilidad con la política de privacidad vigente.
- **Prohibición de términos clínicos personales:** no almacenar términos de búsqueda (`q`) que puedan contener información clínica identificable.

---

## 6. Separación económica

Mantener estrictamente separados: (1) valores genéricos de catálogo (`os_fee_item` / `os_fee_schedule` vía `CatalogRepository::itemValues()`, sin telemetría: `PENDIENTE DE DESARROLLO`), (2) valoración técnica relativa UVR (`os_uvr_*`), y (3) aranceles contractuales por financiador (Fase 6: `PENDIENTE DE DESARROLLO`).
