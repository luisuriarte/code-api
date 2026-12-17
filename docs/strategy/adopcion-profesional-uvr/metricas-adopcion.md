# Métricas de Adopción y Conversión

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**. Todo dato sin registro o instrumentación verificable se reporta como `sin datos disponibles` / `PENDIENTE DE DESARROLLO`.

---

## 1. Principios de medición

- **Sin doble conteo:** no contabilizar una misma sesión o usuario varias veces como adopción de productos distintos sin explicitar el desglose.
- **Sin relaciones obsoletas:** no contabilizar relaciones `deprecated` como equivalencias activas vigentes.
- **Sin confusión económica:** no contabilizar consultas de valores genéricos (`os_fee_item` / `os_fee_schedule`) como consultas de aranceles contractuales por financiador.
- **Privacidad:** no almacenar datos clínicos personales ni identificadores de pacientes para medir adopción.
- **Registro vs. adopción:** un registro en `os_customer.app_user` o una clave en `api_trial_clients` no equivale a adopción efectiva.

---

## 2. Métricas por dimensión y estado real de instrumentación

### A. Consultas e interacción *(no se asume instrumentación inexistente)*
| Indicador | Estado real de instrumentación en repositorio |
| --- | --- |
| **Consultas de catálogos (`/browse`)** | Instrumentación específica por catálogo/filtro **PENDIENTE DE DESARROLLO** (solo existe log HTTP Nginx). |
| **Consultas de prestaciones** | **PENDIENTE DE DESARROLLO** (requiere evento en Fase 3). |
| **Consultas de equivalencias `approved` y vigentes** | **PENDIENTE DE DESARROLLO** (nunca contar `deprecated`). |
| **Consultas de UVR publicada** | **PENDIENTE DE DESARROLLO** (lectura en `UvrPublicRepository` sin telemetría dedicada). |
| **Consultas de valores monetarios genéricos** | **PENDIENTE DE DESARROLLO** (`CatalogRepository::itemValues()` sin contador propio). |
| **Consultas de aranceles contractuales** | **Activar únicamente cuando exista el módulo Aranceles y convenios (Fase 6)** (`PENDIENTE DE DESARROLLO`). |

### B. Cobertura estructural y adopción verificable en tablas existentes
| Indicador | Tabla / Vista canónica real en `[REPO]` |
| --- | --- |
| **Prestaciones valoradas (legacy U0–U6)** | `public.os_uvr_valuation`, `public.v_os_uvr_valuation_governed`, `public.v_os_uvr_valuation_public` |
| **Prestaciones valoradas (transversal U7-B)** | `public.os_prestacion`, `public.os_uvr_prestacion_valuation`, `public.v_os_uvr_prestacion_public` |
| **Equivalencias `approved` vigentes** | `public.os_catalog_relation`, `public.os_oftar_nomenclador_match` (`review_status = 'approved'`), `public.os_prestacion_codigo` (`review_status = 'approved'`) |
| **Uso de DENTAR y OFTAR** | Consumo en `public.api_clients`, `public.api_trial_clients` y `os_customer.audit_log` |
| **Participación en validaciones y adopción institucional** | Registros gobernados (`os_governance_review`, `os_governance_decision`) e informes documentados en `docs/adopcion/informes/AAAA-MM.md` |

---

## 3. Distinción de usuarios

- **Registrados:** cuentas en `os_customer.app_user` o claves emitidas en `api_trial_clients`.
- **Activos:** usuarios/organizaciones con actividad verificada en los últimos 30 días.
- **Recurrentes:** usuarios/organizaciones activos en 3 o más semanas distintas dentro de un trimestre.
