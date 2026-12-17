# Verificación de Prestaciones Canónicas y Equivalencias

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y análisis; sin modificar mapeos ni datos.

---

## 1. Modelo canónico existente (`IMPLEMENTADO EN REPOSITORIO`)

- **Nivel catálogo:** `os_catalog`, `os_catalog_item`, `os_catalog_identifier`.
- **Nivel prestación canónica transversal:** `os_prestacion` (identidad única) y `os_prestacion_codigo` (vínculo con códigos de catálogos).

---

## 2. Reglas de resolución por estado

### 2.1 Reglas para `os_prestacion_codigo`
- **`approved`:** relación aprobada; puede habilitar agrupación y resolución UVR según vigencia activa y tipo de correspondencia compatible.
- **`deprecated`:** relación histórica, nunca activa. No puede agrupar resultados, no puede mostrarse como equivalencia activa, no puede resolver UVR ni propagar aranceles. Puede conservarse exclusivamente en el historial.
- **`draft`:** relación no confirmada; no habilita agrupación ni propagación pública.
- **`reviewed`:** relación revisada pero no confirmada formalmente; no habilita agrupación ni propagación pública.

### 2.2 Reglas para los demás mecanismos (semántica y campos propios)

| Mecanismo | Campo de revisión real | Estados / Tipos reales | Publicación, agrupación y UVR |
| --- | --- | --- | --- |
| **`os_catalog_relation`** | Sin columna `review_status` propia | `relation_type`: `referencia_literal` y 14 tipos CDT-2025 | Inserta relaciones ya aprobadas antes de carga. Solo `referencia_literal` validada hacia catálogo elegible puede habilitar resolución/agrupación; los tipos CDT-2025 son solo referencia clínica/auditoría. |
| **`os_oftar_nomenclador_match`** | `review_status` y `match_basis` | `proposed`, `approved`, `rejected` | Tabla staging para CAO/Regional → `oftar-pr`. Solo `approved` promueve filas a `os_catalog_relation`; `proposed` y `rejected` no se publican ni propagan. |
| **`os_concept_mapping`** | `review_status` (FK a `os_review_state`) | `unknown`, `unreviewed`, `draft`, `in_review`, `reviewed`, `approved`, `published`, `retired` | Mapeos terminológicos externos (`SNOMED CT`, `CIE-10`, `CDT-2025`, D-19). Solo referencia terminológica externa; **nunca** agrupan prestaciones ni propagan UVR o aranceles. |

---

## 3. Requisitos obligatorios para resolver UVR desde un código externo

Una resolución UVR desde un código externo requiere el cumplimiento simultáneo de los **6 requisitos**:
1. Correspondencia aprobada (`approved`).
2. Vigencia activa (no `deprecated`, no `retired`).
3. Tipo de relación compatible (`corresponding`, `equivalent` o `referencia_literal` validada).
4. Prestación canónica activa.
5. Catálogo elegible para UVR (`public.os_uvr_eligible_catalog`).
6. Valoración UVR efectivamente publicada (`published`) y vigente.

**Regla para correspondencias parciales:** los tipos `narrower`, `broader` y `related` no habilitan propagación automática ni implican equivalencia 1:1.

---

## 4. Agrupación y separación clínica vs. arancelaria

1. **Agrupación activa:** exige identidad canónica válida + relación `approved` vigente + tipo compatible + prestación activa + ausencia de conflictos (nunca fusionar por similitud textual; conservar siempre código y catálogo originales).
2. **Separación clínica vs. arancelaria:** una equivalencia clínica aprobada no demuestra reconocimiento contractual en un financiador ni propaga importes o coseguros.

---

## 5. Piloto odontológico (Fase 4) y Expansión oftalmológica (Fase 5)

- **Fase 4 (Odontología):** `nomenclador-odontologico-ar` ↔ `dentar-pr` (snapshot repo `2026-11-19`: `270` relaciones `referencia_literal` en `README.md` raíz; estado vivo en `origen_codes` `NO VERIFICABLE` localmente).
- **Fase 5 (Oftalmología):** `oftar-pr` habilitado en `os_uvr_eligible_catalog` + staging `os_oftar_nomenclador_match`; aprobación editorial `PENDIENTE DE DATOS`.
