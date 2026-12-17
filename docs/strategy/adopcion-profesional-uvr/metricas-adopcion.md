# Métricas de Adopción — Origen Salud

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md) y con las seis fases de la estrategia: **cero estimaciones**.

---

## 1. Separación de dimensiones (A, B, C y D)

### A. Integración API

Mide integración tecnológica externa, **no adopción profesional web**:

- Solicitudes a endpoints de `DENTAR` (`/v1/*`, `/fhir/*`).
- Solicitudes a endpoints de `OFTAR` (`/v1/*`, `/fhir/*`).
- Clientes externos activos.
- Volumen de consumo por catálogo.

**Fuentes y campos reales identificados en el repositorio:**
- `public.api_clients` (`sql/01_schema/design.sql`): `id`, `institution_name`, `api_key`, `rate_limit_per_second`, `is_active`, `created_at`. Registra clientes configurados, pero **no** almacena volumen de consumo ni desagregación por catálogo.
- `public.api_trial_clients` (`sql/09_admin/crear_tabla_api_trial_clients.sql`): `id`, `email_normalized`, `organization_name`, `contact_name`, `country`, `service_request_reference`, `key_prefix`, `key_hash`, `rate_limit_per_second`, `daily_limit`, `started_at`, `expires_at`, `is_active`, `created_at`. Registra claves demo emitidas, pero **no** almacena consumo por catálogo.
- Registros reales de consumo de API: `PENDIENTE DE VERIFICACIÓN` en producción para confirmar si registran catálogo consultado y cliente sin ambigüedad.

### B. Uso web de Browse

Mide la interacción real en `/{locale}/browse` (`BrowseController` / `BrowseService`):

- Consultas de nomencladores.
- Consultas de prestaciones canónicas.
- Consultas de equivalencias.
- Consultas de UVR.
- Catálogo consultado.
- Usuarios u organizaciones activos y recurrentes.

Requiere eventos específicos de Browse. Actualmente no existen (`PENDIENTE DE DESARROLLO`). No debe asumirse que los logs HTTP de Nginx identifican el catálogo consultado ni la identidad profesional.

### C. Adopción profesional

Mide adopción efectiva por profesionales u organizaciones:

- Profesionales u organizaciones que utilizan Browse.
- Uso recurrente durante distintos períodos.
- Consulta de prestaciones de `DENTAR` / `OFTAR`.
- Consulta de UVR publicada.
- Participación en pilotos (Fases 4–5) y validaciones.

No debe considerarse el consumo de API externa como adopción profesional individual, ni los registros de gobernanza como prueba de uso recurrente de la plataforma.

### D. Participación en gobernanza

Métrica separada basada en `os_governance_review` (`sql/08_arquitectura/fase4_gobernanza.sql`: `id`, `request_id`, `reviewer_actor`, `reviewer_user_id`, `reviewer_role`, `outcome`, `rationale`, `reviewed_at`) y `os_governance_decision` (`decision_code`, `approved_by_user_id`, `approved_at`, `evidence_reference`).

Esta fuente demuestra participación en revisiones gobernadas, pero **no** actividad de consulta profesional cotidiana.

---

## 2. E. Estado de instrumentación

| Indicador | Fuente | Evento o registro requerido | Existencia comprobada | Estado de implementación | Limitaciones |
| --- | --- | --- | --- | --- | --- |
| **Clientes API configurados y demo** | `api_clients`, `api_trial_clients` | Alta y estado activo (`is_active`, `expires_at`) | Sí (esquema en repositorio; contenido real pendiente en producción) | Implementado en repositorio (`PENDIENTE DE VERIFICACIÓN` de datos reales) | No mide consumo por endpoint ni adopción web. |
| **Solicitudes API a DENTAR/OFTAR y volumen por catálogo** | Registros de consumo de `api.origen.ar` | Registro de request con cliente, endpoint y catálogo | No comprobada en repositorio | `PENDIENTE DE VERIFICACIÓN` | `api_clients` y `api_trial_clients` no almacenan contadores por catálogo; solo mide integración tecnológica. |
| **Consultas web en Browse** (nomencladores, prestaciones, equivalencias, UVR, catálogo) | `BrowseController` / `BrowseService` | Evento de consulta en Browse con acción, catálogo/dominio y timestamp | No existe | `PENDIENTE DE DESARROLLO` | Los logs HTTP de Nginx no identifican catálogo consultado ni identidad profesional. |
| **Usuarios/organizaciones activos y recurrentes en Browse** | Sesiones web autenticadas / telemetría de Browse | Identificador mínimo de usuario/organización compatible con privacidad y marca temporal | No existe | `PENDIENTE DE DESARROLLO` | `os_customer.audit_log` no tiene verificada la captura de catálogo, canal y acción (`PENDIENTE DE VERIFICACIÓN`). |
| **Adopción profesional de DENTAR/OFTAR y UVR publicada** | Telemetría web de Browse + registros de pilotos (Fases 4–5) | Uso web recurrente sobre `dentar-pr/dx`, `oftar-pr/dx` y UVR publicada | No existe | `PENDIENTE DE DESARROLLO` | No puede inferirse desde llamadas API ni desde revisiones de gobernanza. |
| **Participación en gobernanza** | `os_governance_review`, `os_governance_decision` | Registro de revisión y decisión con `evidence_reference` | Sí (esquema en repositorio; actividad real pendiente de verificación en producción) | Implementado en repositorio (`PENDIENTE DE VERIFICACIÓN` en producción) | Demuestra revisión gobernada, no uso recurrente de consulta profesional. |

---

## 3. Privacidad

- **Sin términos de búsqueda clínicos identificables:** no registrar términos de búsqueda (`q`) que puedan contener información clínica personal.
- **Identificadores mínimos:** utilizar identificadores de usuario u organización únicamente cuando sean necesarios para medir recurrencia y siempre en compatibilidad con la política de privacidad vigente.

---

## 4. Separación económica

Mantener estrictamente separados: (1) valores genéricos de catálogo (`os_fee_item` / `os_fee_schedule` vía `CatalogRepository::itemValues()`, sin telemetría dedicada: `PENDIENTE DE DESARROLLO`), (2) valoración técnica relativa UVR (`os_uvr_*`), y (3) aranceles contractuales por financiador (Fase 6: `PENDIENTE DE DESARROLLO`).
