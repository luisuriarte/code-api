# Métricas de Adopción — Origen Salud

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**.

- No deducir adopción profesional a partir de llamadas API.
- No confundir consumo de API externa con uso web de Browse, ni uso web puntual con adopción profesional recurrente.
- No asumir que `os_customer.audit_log` registra catálogo, canal y acción necesarios; debe verificarse su esquema y contenido real antes de usarlo como fuente (`PENDIENTE DE VERIFICACIÓN`).

---

## 1. Separación obligatoria de métricas (A, B y C)

### A. Consumo de API externa

| Métrica | Qué mide | Fuentes potenciales (según esquema real) | Estado |
| --- | --- | --- | --- |
| **A1. Consultas de clientes integrados** | Volumen de solicitudes de integraciones B2B activas | `api_clients` y registros de consumo HTTP/API | `PENDIENTE DE VERIFICACIÓN` |
| **A2. Clientes de prueba** | Altas y consumo de claves de evaluación temporal | `api_trial_clients` y registros de consumo HTTP/API | `PENDIENTE DE VERIFICACIÓN` |
| **A3. Volumen de solicitudes por catálogo** | Tráfico desagregado por dominio o catálogo en `/v1/*` y `/fhir/*` | Registros de consumo de `api.origen.ar` (si discriminan catálogo/dominio) | `PENDIENTE DE VERIFICACIÓN` |

### B. Uso web de Browse

Requiere instrumentación específica en `/{locale}/browse` (`BrowseController` / `BrowseService`) si todavía no existe:

| Métrica | Qué mide | Estado |
| --- | --- | --- |
| **B1. Consultas de nomencladores** | Búsquedas y filtros aplicados sobre nomencladores en Browse | `PENDIENTE DE DESARROLLO` |
| **B2. Consultas de prestaciones** | Aperturas de ficha o detalle de prestaciones en Browse | `PENDIENTE DE DESARROLLO` |
| **B3. Consultas de equivalencias** | Visualización de equivalencias aprobadas (`os_prestacion_codigo` / `os_oftar_nomenclador_match` / `os_catalog_relation`) excluyendo `deprecated`, `rejected`, `draft`, `reviewed` y `proposed` | `PENDIENTE DE DESARROLLO` |
| **B4. Consultas de UVR publicada** | Visualización efectiva de valoración UVR publicada y vigente (`UvrPublicRepository`) | `PENDIENTE DE DESARROLLO` |
| **B5. Catálogo consultado** | Distribución de consultas web por catálogo (`dentar-pr`, `oftar-pr`, nomencladores externos, etc.) | `PENDIENTE DE DESARROLLO` |
| **B6. Recurrencia de usuarios** | Frecuencia temporal de sesiones o usuarios autenticados en Browse | `PENDIENTE DE DESARROLLO` |

### C. Adopción profesional

| Métrica | Qué mide | Fuente / Requisito | Estado |
| --- | --- | --- | --- |
| **C1. Profesionales u organizaciones activos** | Cuentas profesionales u organizaciones con actividad web verificable | Requiere verificación de `os_customer.audit_log` (catálogo, canal y acción) o instrumentación específica | `PENDIENTE DE VERIFICACIÓN` |
| **C2. Uso recurrente** | Profesionales u organizaciones con uso sostenido en el tiempo (sin contar tráfico API) | Instrumentación web autenticada | `PENDIENTE DE DESARROLLO` |
| **C3. Adopción de prestaciones DENTAR/OFTAR** | Uso web recurrente sobre `dentar-pr/dx` u `oftar-pr/dx` | Instrumentación web por catálogo y acción (no usar `api_clients` ni `api_trial_clients`) | `PENDIENTE DE DESARROLLO` |
| **C4. Participación en validaciones** | Revisiones técnicas y actas documentadas de referentes o instituciones | `os_governance_review`, `os_governance_decision` y registros documentales fechados | `PENDIENTE DE VERIFICACIÓN` |

---

## 2. Privacidad y trazabilidad

1. **Sin datos clínicos personales:** las métricas deben evitar almacenar datos clínicos personales o información que permita identificar pacientes.
2. **Identificadores mínimos:** utilizar identificadores de usuario u organización únicamente cuando sean necesarios para medir recurrencia y siempre en compatibilidad con la política de privacidad vigente.
3. **Sin registro de búsquedas clínicas identificables:** no registrar términos de búsqueda (`q`) que puedan contener información clínica identificable; registrar únicamente metadatos agregados o estructurales (por ejemplo, catálogo, dominio, acción y timestamp).

---

## 3. Separación económica obligatoria

Mantener estrictamente separados:
1. **Información económica genérica de catálogos** (`os_fee_item` / `os_fee_schedule` vía `CatalogRepository::itemValues()` — sin telemetría dedicada: `PENDIENTE DE DESARROLLO`).
2. **UVR** (`os_uvr_*` — valoración técnica relativa).
3. **Aranceles contractuales por financiador** (pertenecen exclusivamente a **Fase 6**: `PENDIENTE DE DESARROLLO`).

Nunca contabilizar valores genéricos ni conversiones UVR como convenios o aranceles de financiadores.
