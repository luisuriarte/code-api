# Métricas de Adopción y Conversión

Alineado con [`docs/adopcion/README.md`](../../adopcion/README.md): **cero estimaciones**. Todo dato sin registro verificable se reporta como `sin datos disponibles`.

---

## 1. Distinción obligatoria de usuarios

- **Registrados:** cuentas creadas en `os_customer.app_user` o claves `api_trial_clients` emitidas. *(No equivale a adopción.)*
- **Activos:** usuarios/organizaciones con al menos una consulta o interacción efectiva en los últimos 30 días.
- **Recurrentes (vuelven a consultar):** usuarios/organizaciones que consultan en 3 o más semanas distintas dentro de un trimestre.
- **Desglose por dimensión (sin doble conteo):** separar explícitamente usuarios que consultan **prestaciones**, **equivalencias**, **UVR**, **aranceles**, y quienes integran **DENTAR** u **OFTAR**, sin registrar datos clínicos personales ni sensibles.

---

## 2. Métricas por dimensión

### A. Dimensión Aranceles y Convenios *(cuando el módulo esté implementado)*
- Consultas de aranceles por período.
- Financiadores consultados (distintos) y convenios disponibles.
- Prestaciones arancelarias consultadas.
- Porcentaje de registros con **vigencia confirmada** vs. **pendientes de verificación**.
- Consultas segmentadas por **especialidad** y **región/jurisdicción**.

### B. Dimensión UVR y Equivalencias
- Consultas a `/uvr`, `/browse` (fichas con UVR/equivalencias) y a valoraciones UVR publicadas (`v_os_uvr_prestacion_public`).
- Prestaciones valoradas y publicadas en `os_uvr_valuation` / `os_uvr_prestacion_valuation`.
- Equivalencias aprobadas (`os_catalog_relation`, `os_oftar_nomenclador_match` con `review_status = 'approved'`).

### C. Embudo de conversión y adopción real
| Etapa del embudo | Indicador medible |
| --- | --- |
| **1. Conocimiento** | Profesionales que visitan `/uvr`, `/dentar`, `/oftar` o solicitan contacto / Demo (`API-DEMO-10D`). |
| **2. Consulta cotidiana** | Profesionales activos que consultan nomencladores o aranceles. |
| **3. Valoración** | Profesionales que consultan componentes/criterios UVR. |
| **4. Uso de equivalencias** | Consultas que cruzan código externo con prestación canónica validada. |
| **5. Participación en validaciones** | Referentes o entidades que revisan equivalencias o metodologías con registro trazable. |
| **6. Adopción DENTAR / OFTAR** | Clientes/profesionales con consumo sostenido de `DNT-PR/DX` u `OFT-PR/DX` vía API o portal. |

---

## 3. Cadencia de reporte

Consolidación mensual en `docs/adopcion/informes/AAAA-MM.md`, separando explícitamente métricas verificadas de logs/BD y estado cualitativo de vinculación institucional.
