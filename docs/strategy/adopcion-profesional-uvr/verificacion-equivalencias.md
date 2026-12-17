# Verificación de Prestaciones Canónicas y Equivalencias

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y análisis; sin modificar mapeos ni datos.

---

## 1. Arquitectura canónica (`IMPLEMENTADO EN REPOSITORIO`)

- **Nivel de catálogo:** `os_catalog`, `os_catalog_item`, `os_catalog_identifier`.
- **Nivel prestación canónica transversal:** `os_prestacion` (identidad única) y `os_prestacion_codigo` (vínculos hacia códigos de catálogos).

---

## 2. Mecanismos diferentes y sus campos de estado reales

No deben unificarse artificialmente los estados de estos cuatro mecanismos; cada uno conserva su columna de estado y semántica:

| Mecanismo | Tabla SQL | Campo de aprobación / estado | Valores reales | Semántica |
| --- | --- | --- | --- | --- |
| **`os_prestacion_codigo`** | `uvr_transversal_prestaciones.sql:80` | `review_status` + `correspondence_type` | `draft`, `reviewed`, `approved`, `deprecated` | `reviewed` no equivale a `approved`. **Solo `approved` es vigente.** *(Nota técnica: la vista SQL actual `v_os_uvr_prestacion_public` admite `IN ('approved', 'deprecated')`, pero la consulta unificada de Fase 3 **no** debe usar `deprecated` para agrupación activa ni propagación.)* |
| **`os_oftar_nomenclador_match`** | `nomencladores_oftar_mapping.sql:38` | `review_status` + `match_basis` | `proposed`, `approved`, `rejected` | Staging editorial CAO/Regional → `oftar-pr`. Solo `approved` publica filas en `os_catalog_relation`. |
| **`os_catalog_relation`** | `nomenclador_odontologico_nacional.sql:534`, `aprobar_mapeo_nomencladores_oftar.sql:196` | **Sin columna de estado propia** (`relation_type`) | `referencia_literal` y 14 tipos CDT-2025 | Almacena relaciones ya aprobadas antes de su inserción entre `source_item_id` y `target_item_id`. |
| **`os_concept_mapping`** | `origen_catalog_engine.sql` | `review_status` (FK a `os_review_state.code`) | `unknown`, `draft`, `in_review`, `reviewed`, `approved`, `published`, `retired` | Mapeos hacia `SNOMED CT`, `CIE-10`, `CDT-2025` (D-19). **Nunca** propagan UVR ni aranceles. |

---

## 3. Reglas obligatorias por estado y tipo de correspondencia

### 3.1 Estados de relaciones
- **`approved`:** equivalencia aprobada y vigente (si registro y prestación están activos). Habilita agrupación (si el tipo es compatible) y consulta de UVR publicada de la prestación canónica; no hereda aranceles automáticamente.
- **`deprecated`:** relación obsoleta o retirada. **No** participa en agrupación activa ni propaga UVR o aranceles. Se conserva para trazabilidad y puede mostrarse en una sección histórica con su estado explícito.
- **`draft` / `reviewed` / `proposed`:** no son equivalencias confirmadas; no agrupan ni propagan UVR ni aranceles.
- **`rejected`:** no agrupa ni propaga; se conserva para trazabilidad de revisión.

### 3.2 Tipos de correspondencia (`correspondence_type`)
- **`corresponding` y `equivalent`:** habilitan agrupación si existe aprobación `approved` vigente y compatibilidad semántica.
- **`narrower` y `broader`:** correspondencia parcial (no 1:1); **no** habilitan herencia automática de UVR.
- **`related`:** relación semántica, no equivalencia; no agrupa.
- **Tipos desconocidos:** no habilitan agrupación automática.

### 3.3 Cinco condiciones para agrupación activa
1. Prestación canónica identificada.
2. Relación `approved` y vigente (nunca `deprecated`, `draft`, `reviewed` o `proposed`).
3. Tipo de correspondencia compatible (`corresponding`, `equivalent` o `referencia_literal` validada).
4. Prestación activa (`status` vigente).
5. Ausencia de contradicciones o conflictos de mapeo (conservar siempre código, catálogo y descripción originales; nunca fusionar por similitud textual).

### 3.4 Separación obligatoria: equivalencias clínicas vs. equivalencias arancelarias
Una equivalencia clínica aprobada entre un código de nomenclador y una prestación canónica **no** demuestra que un financiador reconozca el mismo código, importe o condición contractual:
- Las **equivalencias clínicas** resuelven identidad y correspondencia entre prestaciones.
- Las **relaciones arancelarias** (Fase 6) resuelven códigos reconocidos por un financiador, plan y convenio mediante correspondencia contractual explícita y validada.
- Nunca propagar importes, coseguros ni condiciones contractuales por el solo hecho de existir una equivalencia clínica, ni asumir que dos prestaciones equivalentes tienen el mismo arancel.

---

## 4. Piloto odontológico (Fase 4) y Expansión oftalmológica (Fase 5)

- **Fase 4 (Odontología):** `nomenclador-odontologico-ar` ↔ `dentar-pr` cuenta en el repositorio con `270` relaciones `referencia_literal` documentadas en `README.md` (corte `2026-11-19`); su estado vivo en `origen_codes` es **`NO VERIFICABLE`** localmente.
- **Fase 5 (Oftalmología):** `oftar-pr` habilitado en `os_uvr_eligible_catalog` + staging `os_oftar_nomenclador_match` (`IMPLEMENTADO EN REPOSITORIO`); aprobación editorial `proposed` → `approved` **`PENDIENTE DE DATOS`**.
