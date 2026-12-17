# Métricas de Adopción y Conversión

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**. Todo dato sin registro o instrumentación verificable se informa como `sin datos disponibles` / `PENDIENTE DE DESARROLLO`.

---

## 1. Principios de medición

- **Sin doble conteo:** no contabilizar una misma sesión o usuario varias veces como adopción de productos distintos sin explicitar el desglose.
- **Privacidad:** no almacenar datos clínicos personales ni identificadores de pacientes para medir adopción.
- **Separación de registro vs. adopción:** un registro en `os_customer.app_user` o una clave en `api_trial_clients` no equivale a adopción efectiva.

---

## 2. Métricas por dimensión y estado real de instrumentación

### A. Consultas por dimensión *(evitando suponer logs inexistentes)*
| Indicador | Fuente / Estado actual en repositorio |
| --- | --- |
| **Consultas de catálogo (`/browse`)** | Instrumentación detallada por ítem/filtro **PENDIENTE DE DESARROLLO** (solo existe log HTTP de Nginx). |
| **Consultas con equivalencias** | **PENDIENTE DE DESARROLLO** (requiere evento específico al implementar Fase 3). |
| **Consultas con UVR publicada** | **PENDIENTE DE DESARROLLO** (lectura actual en `UvrPublicRepository` sin contador propio). |
| **Consultas de información económica genérica** | **PENDIENTE DE DESARROLLO** (`os_fee_item` / `itemValues()` sin telemetría dedicada). |
| **Consultas de aranceles por financiador** | **Activar únicamente cuando exista el módulo Aranceles y convenios** (`PENDIENTE DE DESARROLLO`). No contabilizar `os_fee_item` como arancel contractual. |

### B. Datos estructurales y uso verificables
| Indicador | Tabla / Vista canónica real en `[REPO]` |
| --- | --- |
| **Prestaciones valoradas (legacy U0–U6)** | `public.os_uvr_valuation`, `public.v_os_uvr_valuation_governed`, `public.v_os_uvr_valuation_public` |
| **Prestaciones valoradas (transversal U7-B)** | `public.os_prestacion`, `public.os_uvr_prestacion_valuation`, `public.v_os_uvr_prestacion_public` |
| **Equivalencias aprobadas** | `public.os_catalog_relation`, `public.os_oftar_nomenclador_match` (`review_status = 'approved'`), `public.os_prestacion_codigo` (`review_status = 'approved'`) |
| **Adopción DENTAR / OFTAR (API y Demo)** | `public.api_clients`, `public.api_trial_clients`, `os_customer.audit_log` |
| **Instituciones contactadas / participantes** | Informes mensuales en `docs/adopcion/informes/AAAA-MM.md` |

---

## 3. Distinción de usuarios y embudo

- **Registrados:** cuentas en `os_customer.app_user` o claves en `api_trial_clients`.
- **Activos:** usuarios/clientes con actividad verificada en los últimos 30 días.
- **Recurrentes (vuelven a consultar):** usuarios/clientes activos en 3 o más semanas distintas dentro de un trimestre.
- **Adopción DENTAR / OFTAR:** consumo sostenido de `dentar-pr`/`dentar-dx` u `oftar-pr`/`oftar-dx` en `/v1/*`, `/fhir/*` o `/browse`.
