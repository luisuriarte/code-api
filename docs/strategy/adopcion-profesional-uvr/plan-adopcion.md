# Plan de Adopción Profesional UVR (Fases 1 a 5)

## 1. Objetivos específicos

- Promover la adopción de UVR entre profesionales, asociaciones y colegios.
- Facilitar la utilización de UVR en distintos nomencladores nacionales y sectoriales.
- Aprovechar la infraestructura de administración y gobernanza UVR existente (`/admin/uvr`).
- Vincular nomencladores externos con prestaciones de los catálogos propios (`dentar-pr`, `oftar-pr`).
- Introducir progresivamente **DENTAR** y **OFTAR** como catálogos profesionales de referencia.
- Construir relaciones institucionales para validar metodologías y criterios.
- Generar una comunidad inicial de profesionales usuarios de Origen Salud.

---

## 2. Etapas del proyecto

### Fase 1 — Preparación y auditoría
**Objetivo:** dejar el módulo UVR listo, seguro y comprensible para su presentación profesional.

- Revisar el módulo UVR existente (`AdminUvrController`, `UvrGovernanceService`, `web/uvr.php`, `README-UVR.md`).
- Identificar funcionalidades disponibles y brechas para uso profesional (ver [`auditoria-producto-uvr.md`](auditoria-producto-uvr.md)).
- Consolidar la elegibilidad de catálogos en `public.os_uvr_eligible_catalog` (`dentar-pr`, `oftar-pr`; exclusión de diagnósticos y externos).
- Definir las condiciones técnicas y editoriales para integrar nomencladores externos.
- Elaborar una presentación institucional de UVR basada en la metodología publicada en `/uvr`.

### Fase 2 — Primer piloto profesional (Odontología)
**Objetivo:** validar UVR en un entorno real usando nomencladores odontológicos habituales.

- Seleccionar odontología como primer ámbito demostrativo.
- Presentar UVR a profesionales y referentes odontológicos.
- Facilitar el trabajo desde el **Nomenclador Odontológico Argentino** (`nomenclador-odontologico-ar`).
- Aprovechar y ampliar las equivalencias revisadas hacia `dentar-pr` (270 relaciones `referencia_literal` ya existentes).
- Recopilar observaciones sobre componentes, tiempos/esfuerzo y usabilidad; medir utilización real.

### Fase 3 — Consolidación de DENTAR
**Objetivo:** pasar del uso ocasional del nomenclador tradicional a la adopción de `DENTAR-PR` y `DENTAR-DX`.

- Promover `DENTAR-PR` (844 procedimientos) como catálogo estructurado de prestaciones con soporte `CDT-2025` y SNOMED CT.
- Incorporar progresivamente `DENTAR-DX` (223 diagnósticos) para trazabilidad clínica, manteniendo la regla de **cero UVR en diagnósticos**.
- Mejorar las equivalencias con nomencladores existentes y documentar beneficios prácticos (auditoría, facturación, interoperabilidad `/v1` y `/fhir`).

### Fase 4 — Expansión a oftalmología (OFTAR)
**Objetivo:** replicar el modelo validado en odontología sobre la especialidad oftalmológica.

- Integrar los nomencladores oftalmológicos habituales (`nomenclador-oftalmologico-cao-ar` y `nomenclador-oftalmologico-regional-ar`) mediante revisión en `os_oftar_nomenclador_match`.
- Vincular prestaciones validadas con `OFTAR-PR` (habilitado en `os_uvr_eligible_catalog`).
- Incorporar diagnósticos oftalmológicos mediante `OFTAR-DX` (CIE-10 H00–H59, sin UVR).

### Fase 5 — Expansión interdisciplinaria
**Objetivo:** evaluar nuevas especialidades respetando sus unidades y metodologías propias.

- Evaluar `kinesiologia` (sesiones), `salud-mental` (sesiones/evaluaciones), `imagenes-ar` (estudios/DICOM) y `nn-pmo` / `pmo-ar`.
- Respetar metodologías particulares y evitar mezclar unidades incompatibles (por ejemplo, `nbu` con Unidades Bioquímicas o `nhpgd`/`andis` con aranceles fijos en pesos/módulos).

---

## 3. Reglas de avance entre fases

- Ninguna fase habilita un catálogo externo para asignación directa de UVR sin perfil metodológico y revisión.
- Ningún criterio de cálculo se publica como arancel oficial; todo importe derivado se presenta como estimación metodológica.
- Cada avance de fase se respalda con métricas verificadas según [`metricas-adopcion.md`](metricas-adopcion.md).
