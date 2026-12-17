# Verificación de Prestaciones Canónicas y Equivalencias

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y análisis; sin modificar mapeos ni datos.

---

## 1. Modelo canónico existente (`IMPLEMENTADO EN REPOSITORIO`)

Se mantiene la arquitectura existente sin crear una segunda entidad canónica:
- **Nivel de catálogo:** `os_catalog`, `os_catalog_item`, `os_catalog_identifier`.
- **Nivel transversal de prestación canónica:** `os_prestacion` (identidad única) y `os_prestacion_codigo` (vínculo con códigos de distintos catálogos).

---

## 2. Semántica real de cada mecanismo de relación

Los mecanismos del repositorio **no** comparten las mismas máquinas de estados:

| Mecanismo | Archivo SQL | Estados / Tipos reales | Semántica real |
| --- | --- | --- | --- |
| **`os_prestacion_codigo`** | `sql/08_arquitectura/uvr_transversal_prestaciones.sql:80` | `review_status`: `draft`, `reviewed`, `approved`, `deprecated`<br>`correspondence_type`: `corresponding`, `equivalent`, `narrower`, `broader`, `related` | `draft` / `reviewed` no son aprobaciones formales. `approved` es vigente. `deprecated` es histórico/obsoleto (aunque la vista SQL actual `v_os_uvr_prestacion_public` incluye `IN ('approved', 'deprecated')`, en la consulta profesional unificada `deprecated` **no** debe usarse para agrupación activa ni propagación vigente). |
| **`os_oftar_nomenclador_match`** | `sql/03_oftar/nomencladores_oftar_mapping.sql:38` | `review_status`: `proposed`, `approved`, `rejected`<br>`match_basis`: `texto_identico_normalizado`, `revision_manual` | Staging de revisión editorial para CAO/Regional → `oftar-pr`. Solo `approved` publica relaciones en `os_catalog_relation`. |
| **`os_catalog_relation`** | `sql/03_dentar/nomenclador_odontologico_nacional.sql:534`, `sql/03_oftar/aprobar_mapeo_nomencladores_oftar.sql:196` | `relation_type`: `referencia_literal` y 14 tipos CDT-2025 (`alternate_benefit`, `integral_to`, `interchangeable_with`, etc.) | Relación directa entre `source_item_id` y `target_item_id`; carece de columna `review_status` propia (la gobernanza se aplica antes de insertar filas aprobadas). |
| **`os_concept_mapping`** | `sql/02_catalogs/origen_catalog_engine.sql` | `SNOMED CT`, `CIE-10`, `CDT-2025`; gobernado por D-19 (`os_field_review`) | Mapeos terminológicos externos. **Nunca** propagan UVR ni aranceles. |

---

## 3. Reglas obligatorias de estados y agrupación

### 3.1 Tratamiento por estado en consulta unificada
- **`approved`:** única equivalencia confirmada vigente; habilita agrupación por prestación canónica y resolución de UVR publicada (si se cumplen el resto de condiciones de vigencia y elegibilidad).
- **`deprecated`:** relación histórica u obsoleta. **No** participa en agrupación activa como equivalencia vigente, **no** propaga UVR ni aranceles; solo puede mostrarse en la ficha como antecedente histórico rotulado como obsoleto.
- **`draft` / `reviewed` / `proposed`:** no son equivalencias confirmadas; no agrupan ni propagan UVR o aranceles, y nunca deben presentarse como aprobadas.
- **`rejected`:** excluida de exposición pública y propagación.
- **`narrower` / `broader` / `related`:** correspondencias parciales o relacionadas (no equivalencia 1:1); se muestran explícitamente como parciales y **no** habilitan propagación automática.

### 3.2 Cinco condiciones obligatorias para agrupar por prestación canónica
1. Identidad canónica válida (`os_prestacion` o ítem canónico verificado).
2. Relación en estado `approved` y vigente (nunca `deprecated` ni `proposed`).
3. Tipo de correspondencia compatible con agrupación (`corresponding` / `equivalent` / `referencia_literal`, excluyendo parciales no equivalentes).
4. Prestación en estado activo (`is_active` / `status` vigente).
5. Ausencia de contradicciones en los mapeos (no fusionar prestaciones distintas por similitud textual; conservar siempre código y catálogo de origen).

---

## 4. Piloto odontológico (Fase 4) vs. Expansión oftalmológica (Fase 5)

- **Odontología (`nomenclador-odontologico-ar` ↔ `dentar-pr`):** artefactos y `270` relaciones `referencia_literal` documentados en `README.md` (`IMPLEMENTADO EN REPOSITORIO`); conteo y estado vivo en `origen_codes` **`NO VERIFICABLE`** desde entorno local.
- **Oftalmología (`CAO` / `Regional` ↔ `oftar-pr`):** `oftar-pr` habilitado en `os_uvr_eligible_catalog` y tabla `os_oftar_nomenclador_match` (`IMPLEMENTADO EN REPOSITORIO`); aprobación editorial de correspondencias `proposed` → `approved` **`PENDIENTE DE DATOS`**.
