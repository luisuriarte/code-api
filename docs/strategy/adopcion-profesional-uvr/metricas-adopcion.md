# Métricas e Indicadores de Adopción

Este documento define los indicadores para medir el avance del Proyecto de Adopción Profesional UVR, alineado con las reglas de veracidad de [`docs/adopcion/README.md`](../../adopcion/README.md).

---

## 1. Principios de medición

- **Sin estimaciones:** ningún indicador se completa con números aproximados. Si no hay registro o fuente verificable, se informa `sin datos disponibles`.
- **Evidencia por nivel:** interés declarado, validación técnica, piloto activo y adopción efectiva son etapas distintas y **no se suman** en un mismo indicador.
- **Fuente trazable:** cada métrica debe indicar la tabla, log o registro operativo de donde surge.

---

## 2. Tablero de indicadores

### A. Adopción profesional y uso de plataforma
| Indicador | Definición operativa | Fuente en `code-api` |
| --- | --- | --- |
| **Profesionales / organizaciones registradas** | Usuarios y organizaciones activas en el portal de clientes. | `os_customer.app_user` / `os_customer.organization` |
| **Solicitudes de prueba / Demo API** | Claves Demo (`API-DEMO-10D`) emitidas por correo único y activas. | `public.api_trial_clients` |
| **Profesionales activos** | Usuarios con actividad de consulta/soporte en el período (30 días). | `os_customer.audit_log` / logs API por `api_client_id` |
| **Prestaciones consultadas y valoradas** | Consultas a `dentar-pr` / `oftar-pr` y valoraciones creadas/publicadas en UVR. | Logs API (`/v1/*`, `/fhir/*`) y `os_uvr_valuation` / `os_uvr_prestacion_valuation` |
| **Retención y frecuencia de uso** | Usuarios/clientes que repiten consultas en semanas consecutivas. | Logs de acceso y auditoría |

### B. Cobertura terminológica y equivalencias
| Indicador | Definición operativa | Fuente en `code-api` |
| --- | --- | --- |
| **Nomencladores externos integrados** | Nomencladores cargados con relación trazable hacia catálogos propios. | `public.os_catalog` + `os_catalog_relation` |
| **Equivalencias aprobadas** | Pares aprobados por revisión humana hacia `dentar-pr` / `oftar-pr`. | `os_catalog_relation`, `os_oftar_nomenclador_match` (`review_status = 'approved'`) |
| **Cobertura UVR sobre elegibles** | Porcentaje de ítems activos de `dentar-pr` y `oftar-pr` con valoración publicada. | `os_catalog_item` vs. `v_os_uvr_prestacion_public` / `v_os_uvr_valuation_governed` |

### C. Vinculación institucional y adopción DENTAR / OFTAR
| Indicador | Definición operativa | Fuente |
| --- | --- | --- |
| **Instituciones contactadas** | Colegios, asociaciones, federaciones y cátedras con contacto verificado y fecha. | Registro en `docs/adopcion/informes/AAAA-MM.md` |
| **Instituciones participantes** | Instituciones en validación técnica o piloto formalizado. | Registro documental + tickets en FreeScout (`soporte.uriarte.ar`) |
| **Adopción DENTAR / OFTAR** | Profesionales e instituciones que consultan o integran `DNT-PR`/`DNT-DX`/`OFT-PR`/`OFT-DX`. | `api_clients` + `os_customer` + informes mensuales |

---

## 3. Cadencia de seguimiento

- Consolidación mensual dentro del circuito de [`docs/adopcion/README.md`](../../adopcion/README.md) (`docs/adopcion/informes/AAAA-MM.md`).
- Revisión trimestral de metas por fase (Fase 1 Auditoría → Fase 2 Piloto Odontología → Fase 3 DENTAR → Fase 4 OFTAR → Fase 5 Interdisciplinaria).
