# Estrategia DENTAR y OFTAR: Nomencladores Habituales → Catálogos Propios

## 1. Principio rector

Los profesionales ya operan con nomencladores nacionales y sectoriales. Exigir un reemplazo inmediato genera fricción. Por eso, Origen Salud usa los **nomencladores habituales como puente** hacia **DENTAR** y **OFTAR** mediante equivalencias revisadas, manteniendo una única valoración UVR por prestación canónica.

---

## 2. Integración con nomencladores habituales

| Especialidad | Nomencladores habituales en `code-api` | Catálogo propio canónico | Mecanismo de vínculo |
| --- | --- | --- | --- |
| **Odontología** | `nomenclador-odontologico-ar` (135 ítems), `ADA CDT 2025` | `dentar-pr` (844 prestaciones) | `os_catalog_relation` (`referencia_literal`, 270 vínculos) + `os_concept_mapping` |
| **Oftalmología** | `nomenclador-oftalmologico-cao-ar`, `nomenclador-oftalmologico-regional-ar` | `oftar-pr` (154 prestaciones) | `os_oftar_nomenclador_match` (`proposed` → `approved` → `referencia_literal`) |
| **Diagnósticos** | CIE-10 (`cie10`), SNOMED CT (`snomed`) | `dentar-dx` (223), `oftar-dx` (CIE-10 H00–H59) | Mapeos terminológicos (`os_concept_mapping`), **nunca** reciben UVR |

### Reglas de equivalencia y no duplicación
1. **No duplicar índices UVR:** la UVR se asigna sobre la prestación canónica (`dentar-pr` u `oftar-pr`), no sobre el nomenclador externo.
2. **Revisión obligatoria:** un par en `os_oftar_nomenclador_match` en estado `proposed` o `rejected` **no** habilita consulta ni herencia de UVR.
3. **Equivalencias parciales:** cuando un código externo agrupa o subdivide prestaciones respecto del catálogo propio, se documenta el rol/equivalencia (`narrower`, `broader`, `related`) antes de mostrar una referencia UVR.

---

## 3. Ruta progresiva de adopción

### Etapa A — Entrada por UVR y nomenclador conocido
- El profesional consulta su código habitual (ej. Nomenclador Odontológico Nacional o CAO).
- Visualiza la correspondencia con `DENTAR-PR` / `OFTAR-PR` y los componentes relativos de valoración.

### Etapa B — Adopción de `DENTAR-PR` y `OFTAR-PR`
- El profesional o institución adopta los códigos permanentes (`DNT-PR-NNNNNN`, `OFT-PR-NNNNNN`) por su granularidad clínica, estabilidad entre versiones y mapeo nativo a SNOMED CT / CDT / FHIR R4 (`/fhir/CodeSystem/$lookup`, `/fhir/ConceptMap/$translate`).

### Etapa C — Incorporación de `DENTAR-DX` y `OFTAR-DX`
- Se suman diagnósticos estructurados para justificar pertinencia clínica y auditoría prestacional, manteniendo estricta separación: **prestaciones = valorables (UVR); diagnósticos = justificación clínica (sin UVR)**.

### Etapa D — Especialidades futuras (Fase 5)
- `kinesiologia`, `salud-mental`, `imagenes-ar` y `nn-pmo`/`pmo-ar` se evaluarán caso por caso solo cuando cuenten con perfil metodológico propio y sin mezclar unidades (`UB`, módulos o pesos fijos).
