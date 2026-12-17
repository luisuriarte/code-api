# Métricas de Adopción y Conversión

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**. Ningún consumo de `api_clients` o `api_trial_clients` prueba adopción profesional en la web, ni `os_customer.audit_log` prueba por sí solo el uso específico de DENTAR/OFTAR sin verificar qué catálogo y acción registra.

---

## 1. Métricas separadas por dimensión y canal (A–G)

| Dimensión | Fuente real | Evento o registro necesario | Instrumentación actual | Estado |
| --- | --- | --- | --- | --- |
| **A. Consumo de API por clientes externos** | `public.api_clients`, `public.api_trial_clients`, logs de `api.origen.ar` | Autenticación B2B/Demo y requests a `/v1/*` o `/fhir/*` por cliente/dominio | Parcial (claves emitidas registradas; desagregación por dominio en logs Nginx) | Parcial *(no mide adopción web)* |
| **B. Consulta de catálogos desde Browse** | `/{locale}/browse` (`BrowseController` / `BrowseService`) | Evento de búsqueda indicando `catalog`/`domain`, `q` (sin PII) y timestamp | No existe telemetría dedicada en Browse (solo log HTTP general) | `PENDIENTE DE DESARROLLO` |
| **C. Consulta de prestaciones canónicas** | `/{locale}/browse` | Evento de apertura o agrupación sobre prestación canónica (`os_prestacion` / `dentar-pr` / `oftar-pr`) | No existe | `PENDIENTE DE DESARROLLO` |
| **D. Consulta de equivalencias aprobadas** | `BrowseService` / `CatalogRepository` | Evento sobre equivalencias vigentes (`os_prestacion_codigo.review_status = 'approved'` con `corresponding`/`equivalent`; `os_oftar_nomenclador_match.review_status = 'approved'`; `os_catalog_relation.relation_type = 'referencia_literal'`). Excluir `deprecated`, `rejected`, `draft`, `reviewed`, `proposed`. | No existe | `PENDIENTE DE DESARROLLO` |
| **E. Consulta de UVR publicada** | `UvrPublicRepository` (`v_os_uvr_prestacion_public`, `v_os_uvr_valuation_public`) | Evento de visualización efectiva de valoración UVR publicada y vigente | No existe | `PENDIENTE DE DESARROLLO` |
| **F. Adopción de DENTAR/OFTAR en la experiencia web** | `/{locale}/browse` (sesiones/usuarios web recurrentes) | Uso recurrente (3+ semanas/trimestre) consultando `dentar-pr/dx` u `oftar-pr/dx` en la web *(no usar `api_clients`, `api_trial_clients` ni `os_customer.audit_log` sin verificar registro de catálogo y acción)* | No existe | `PENDIENTE DE DESARROLLO` |
| **G. Participación en gobernanza y validaciones** | `os_governance_review`, `os_governance_decision`, `docs/adopcion/informes/AAAA-MM.md` | Revisiones/decisiones aprobadas y actas institucionales fechadas | Disponible cuando existan registros gobernados en BD/informes | Disponible según registros |

---

## 2. Separación económica obligatoria

Mantener estrictamente separados:
1. **Información económica genérica de catálogos** (`os_fee_item` / `os_fee_schedule` vía `CatalogRepository::itemValues()` — sin telemetría dedicada: `PENDIENTE DE DESARROLLO`).
2. **UVR** (`os_uvr_*` — valoración técnica relativa).
3. **Aranceles contractuales por financiador** (pertenecen exclusivamente a **Fase 6**: `PENDIENTE DE DESARROLLO`).

Nunca contabilizar valores genéricos ni conversiones UVR como convenios o aranceles de financiadores.
