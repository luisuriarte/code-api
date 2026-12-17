# Métricas de Adopción y Conversión

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**. Todo indicador sin evento o registro real verificado se informa como `sin datos disponibles` o `PENDIENTE DE DESARROLLO`.

---

## 1. Reglas de conteo y separación obligatoria

- **API externa vs. adopción web:** una llamada a la API REST/FHIR (`/v1/*`, `/fhir/*`) **no** demuestra automáticamente adopción profesional de `DENTAR` u `OFTAR` en la web (`med.origen.ar`). Deben medirse por separado.
- **Excluir siempre de equivalencias activas:** `deprecated`, `rejected`, `draft`, `reviewed` y `proposed`. Contabilizar únicamente equivalencias aprobadas y vigentes por mecanismo y campo real (`os_prestacion_codigo.review_status = 'approved'` con `corresponding`/`equivalent`; `os_oftar_nomenclador_match.review_status = 'approved'`; `os_catalog_relation` solo `referencia_literal` aprobada; `os_concept_mapping` separado como mapeo externo D-19).
- **Separación económica estricta:** mantener totalmente separados (1) **información económica genérica de catálogos** (`os_fee_item` / `os_fee_schedule`), (2) **UVR** (`os_uvr_*`), y (3) **aranceles contractuales por financiador** (Fase 6). Nunca contabilizar valores genéricos ni conversiones UVR como convenios o aranceles.

---

## 2. Métricas separadas por canal y estado real

| Indicador | Canal / Fuente real | Estado de instrumentación |
| --- | --- | --- |
| **Consumo de API por clientes externos** | `public.api_clients` + `public.api_trial_clients` + logs de `api.origen.ar` | Parcial (claves emitidas registradas; telemetría agregada por dominio pendiente de consolidación) |
| **Consulta de catálogos desde Browse (web)** | `/{locale}/browse` (`BrowseController` / `BrowseService`) | `PENDIENTE DE DESARROLLO` |
| **Consulta de prestaciones canónicas** | `/{locale}/browse` | `PENDIENTE DE DESARROLLO` |
| **Consulta de UVR publicada** | `UvrPublicRepository` | `PENDIENTE DE DESARROLLO` |
| **Uso recurrente de DENTAR / OFTAR en Browse** | `/{locale}/browse` (sesiones/usuarios web recurrentes) | `PENDIENTE DE DESARROLLO` *(no mezclar con consumo API)* |
| **Consulta de información económica genérica** | `CatalogRepository::itemValues()` (`os_fee_*`) | `PENDIENTE DE DESARROLLO` |
| **Consulta de aranceles contractuales** | Módulo futuro Fase 6 | `PENDIENTE DE DESARROLLO` *(activar solo en Fase 6)* |
| **Participación en revisiones y validaciones** | `os_governance_review` e informes en `docs/adopcion/informes/AAAA-MM.md` | Disponible cuando existan registros gobernados |

---

## 3. Distinción de usuarios

- **Registrados** (`os_customer.app_user` / `api_trial_clients` — no implica adopción) · **Activos** (30 días) · **Recurrentes** (3+ semanas/trimestre) · **Consumidores API externos** · **Usuarios de consulta web** · **Usuarios de UVR** · **Participantes en validaciones** · **Usuarios web recurrentes de DENTAR/OFTAR**.
