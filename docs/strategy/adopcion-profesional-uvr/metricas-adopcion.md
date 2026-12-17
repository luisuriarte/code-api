# Métricas de Adopción y Conversión

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**. Todo indicador sin log o esquema verificado se reporta como `sin datos disponibles` o `pendiente de verificación técnica`.

---

## 1. Reglas de conteo y exclusión

- **Excluir siempre:** `deprecated`, `rejected`, `draft`, `reviewed`, `proposed`.
- **Contar equivalencias por mecanismo y campo real** (nunca aplicar `review_status = 'approved'` indiscriminadamente sobre tablas distintas):
  - `public.os_prestacion_codigo`: contar únicamente `review_status = 'approved'` con `correspondence_type IN ('corresponding', 'equivalent')` hacia catálogos elegibles.
  - `public.os_oftar_nomenclador_match`: contar únicamente `review_status = 'approved'` (tabla de staging OFTAR).
  - `public.os_catalog_relation`: **no posee `review_status`**; contar filas activas con `relation_type = 'referencia_literal'` (pendiente de verificación en `origen_codes`).
  - `public.os_concept_mapping`: contar únicamente mapeos externos vigentes con `review_status IN ('approved', 'published')` según D-19; **no** sumarlos como equivalencias prestacionales UVR.
- **Sin confusión económica:** no contabilizar conversiones UVR ni valores genéricos (`os_fee_item` / `os_fee_schedule`) como aranceles contractuales.
- **Registro vs. adopción:** un registro en `os_customer.app_user` o `api_trial_clients` no equivale a adopción efectiva.

---

## 2. Métricas por fase y estado de instrumentación

| Métrica | Fase | Estado real de instrumentación / fuente |
| --- | --- | --- |
| **Consulta de nomencladores y prestaciones** | Base / Fase 3 | `PENDIENTE DE DESARROLLO` (solo log HTTP Nginx). |
| **Consulta de equivalencias aprobadas y vigentes** | Fase 3 | `PENDIENTE DE DESARROLLO` (requiere evento en Browse). |
| **Consulta de UVR publicada** | Fase 3 | `PENDIENTE DE DESARROLLO` (lectura en `UvrPublicRepository` sin telemetría). |
| **Consulta de valores monetarios genéricos** | Base / Fase 3 | `PENDIENTE DE DESARROLLO` (`CatalogRepository::itemValues()` sin contador). |
| **Consulta de aranceles contractuales** | **Fase 6** | **Condicionada a implementación efectiva de Fase 6.** |
| **Adopción DENTAR / OFTAR** | Fases 4–5 | Consumo en `api_clients`, `api_trial_clients` y `os_customer.audit_log`. |
| **Participación en validaciones e institucional** | Fases 4–6 | `os_governance_review` e informes documentados en `docs/adopcion/informes/AAAA-MM.md`. |

---

## 3. Distinción obligatoria de usuarios

- **Registrados** *(no implica uso)* · **Activos** *(30 días)* · **Recurrentes** *(3+ semanas/trimestre)* · **Usuarios de consulta** · **Usuarios de UVR** · **Participantes en validaciones** · **Usuarios que integran DENTAR / OFTAR**.
