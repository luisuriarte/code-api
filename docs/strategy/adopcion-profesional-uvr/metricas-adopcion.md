# Métricas de Adopción y Conversión

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**. Todo indicador sin log o registro verificado se reporta como `sin datos disponibles` / `PENDIENTE DE DESARROLLO`.

---

## 1. Reglas de conteo y exclusión

- **No contar** equivalencias `deprecated` como equivalencias activas.
- **No contar** propuestas (`draft`, `reviewed`, `proposed`) como equivalencias aprobadas.
- **No contar** conversiones UVR ni valores genéricos (`os_fee_item` / `os_fee_schedule`) como aranceles contractuales.
- **No contar** usuarios registrados (`os_customer.app_user` o `api_trial_clients`) como adopción efectiva.
- **No asumir** logs o eventos inexistentes ni almacenar datos clínicos personales.

---

## 2. Métricas alineadas a las seis fases

| Métrica | Fase asociada | Estado real de instrumentación / fuente en `[REPO]` |
| --- | --- | --- |
| **Consulta de nomencladores** | Base / Fase 3 | **PENDIENTE DE DESARROLLO** (solo log HTTP Nginx). |
| **Consulta de prestaciones canónicas** | Fase 3 | **PENDIENTE DE DESARROLLO** (requiere evento en Browse). |
| **Consulta de equivalencias vigentes (`approved`)** | Fase 3 | **PENDIENTE DE DESARROLLO** (excluye `deprecated`). |
| **Consulta de UVR publicada** | Fase 3 | **PENDIENTE DE DESARROLLO** (lectura en `UvrPublicRepository` sin telemetría). |
| **Consulta de información económica genérica** | Base / Fase 3 | **PENDIENTE DE DESARROLLO** (`CatalogRepository::itemValues()` sin contador). |
| **Consulta de aranceles contractuales** | **Fase 6** | **PENDIENTE DE DESARROLLO** (activar solo tras implementar Fase 6). |
| **Adopción DENTAR** | **Fase 4** | Consumo en `api_clients`, `api_trial_clients` y `os_customer.audit_log`. |
| **Adopción OFTAR** | **Fase 5** | Consumo en `api_clients`, `api_trial_clients` y `os_customer.audit_log`. |
| **Participación profesional** | Fases 4–5 | Usuarios activos (30 días), recurrentes (3+ semanas/trimestre) y revisiones gobernadas (`os_governance_review`). |
| **Validación institucional documentada** | Fases 4–6 | Actas/referencias documentadas en `docs/adopcion/informes/AAAA-MM.md`. |

---

## 3. Distinción obligatoria de usuarios

- **Registrados:** cuentas en `os_customer.app_user` o claves en `api_trial_clients` *(sin evidencia de uso, se reporta `sin datos disponibles`)*.
- **Activos:** usuarios/organizaciones con actividad verificada en los últimos 30 días.
- **Recurrentes:** usuarios/organizaciones activos en 3 o más semanas distintas dentro de un trimestre.
- **Usuarios de consulta:** profesionales/organizaciones que consultan nomencladores o prestaciones canónicas.
- **Usuarios de UVR:** profesionales/organizaciones que consultan valoraciones UVR publicadas.
- **Participantes en validaciones:** referentes o comisiones técnicas con registros de revisión (`os_governance_review`).
- **Usuarios que integran DENTAR / OFTAR:** consumo verificado de `dentar-pr`/`dentar-dx` u `oftar-pr`/`oftar-dx`.
