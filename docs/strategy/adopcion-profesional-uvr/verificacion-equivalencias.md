# Verificación de Prestaciones Canónicas y Equivalencias

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y análisis; sin modificar mapeos ni datos.

---

## 1. Modelo canónico existente (`IMPLEMENTADO EN REPOSITORIO`)

- **Nivel catálogo:** `os_catalog`, `os_catalog_item`, `os_catalog_identifier`.
- **Nivel prestación canónica transversal:** `os_prestacion` (identidad única) y `os_prestacion_codigo` (vínculo con códigos de distintos catálogos).

---

## 2. Análisis individual por mecanismo (sin unificación artificial)

Cada mecanismo posee tablas, campos de revisión y máquinas de estado propias:

### 2.1 `os_prestacion_codigo` (`sql/08_arquitectura/uvr_transversal_prestaciones.sql:80`)
- **Campo de revisión real:** `review_status` (`draft`, `reviewed`, `approved`, `deprecated`) y `correspondence_type` (`corresponding`, `equivalent`, `narrower`, `broader`, `related`).
- **Qué estados se publican en consulta profesional:** únicamente `approved` (para correspondencia activa). `deprecated` solo puede mostrarse en historial/trazabilidad rotulado como obsoleto. `draft` y `reviewed` no se publican como equivalencias confirmadas. *(Nota técnica de auditoría: la vista SQL actual `v_os_uvr_prestacion_public` en `uvr_elegibilidad_catalogos.sql` mantiene `pc.review_status IN ('approved', 'deprecated')` por diseño heredado de U7-B; en Fase 3 la consulta profesional debe restringirse estrictamente a `approved` vigente).*
- **Cuáles permiten agrupación activa:** `approved` vigente con `correspondence_type IN ('corresponding', 'equivalent')`.
- **Cuáles permiten resolución UVR:** únicamente `approved` vigente con tipo compatible, prestación activa y catálogo elegible.
- **Cuáles solo sirven para referencia o trazabilidad:** `deprecated` (histórico), `draft`/`reviewed` (trabajo interno), y `narrower`/`broader`/`related` (parciales/semánticos sin propagación automática).

### 2.2 `os_catalog_relation` (`sql/03_dentar/nomenclador_odontologico_nacional.sql:534`, `sql/03_oftar/aprobar_mapeo_nomencladores_oftar.sql:196`)
- **Campo de revisión real:** **no posee columna `review_status` ni `review_state` propia.** Posee `relation_type` (`referencia_literal` y 14 tipos CDT-2025) y `source_system_code`.
- **Qué estados se publican:** todas las filas insertadas tras aprobación editorial previa (en `Browse` pestaña `relations`).
- **Cuáles permiten agrupación activa / resolución UVR:** únicamente `referencia_literal` validada hacia catálogo elegible (ej. `dentar-pr`, `oftar-pr`).
- **Cuáles solo sirven para referencia o trazabilidad:** los 14 tipos CDT-2025 (`alternate_benefit`, `billed_in_conjunction_with`, `integral_to`, `interchangeable_with`, etc.) son referencia clínica/auditoría, **no** habilitan propagación UVR ni agrupación automática.

### 2.3 `os_oftar_nomenclador_match` (`sql/03_oftar/nomencladores_oftar_mapping.sql:38`)
- **Campo de revisión real:** `review_status` (`proposed`, `approved`, `rejected`) y `match_basis` (`texto_identico_normalizado`, `revision_manual`).
- **Qué estados se publican:** ninguno directamente desde esta tabla de staging; solo las filas `approved` generan `referencia_literal` en `os_catalog_relation` al ejecutar `aprobar_mapeo_nomencladores_oftar.sql`.
- **Cuáles permiten agrupación / resolución UVR:** solo una vez promovidas a `approved` y materializadas como `referencia_literal` verificada hacia `oftar-pr`.
- **Cuáles solo sirven para referencia o trazabilidad:** `proposed` (pendiente de revisión humana) y `rejected` (descartada, conservada para auditoría).

### 2.4 `os_concept_mapping` (`sql/02_catalogs/origen_catalog_engine.sql`)
- **Campo de revisión real:** `review_status` (FK a `os_review_state.code`: `unknown`, `unreviewed`, `draft`, `in_review`, `reviewed`, `approved`, `published`, `retired`).
- **Qué estados se publican:** gobernado por D-19 (`os_field_review` con `is_publication_allowed = TRUE`, es decir `approved` / `published`).
- **Cuáles permiten agrupación activa / resolución UVR:** **ninguno.** Son mapeos terminológicos externos (`SNOMED CT`, `CIE-10`, `CDT-2025`).
- **Cuáles solo sirven para referencia o trazabilidad:** todos los mapeos aprobados/publicados se muestran únicamente como referencia terminológica externa; **nunca** propagan UVR ni aranceles.

---

## 3. Reglas definitivas de estados y requisitos UVR

- **`approved`:** habilita agrupación o resolución según tipo de correspondencia, vigencia y elegibilidad.
- **`deprecated`:** **histórico exclusivamente**; sin agrupación activa, sin equivalencia pública activa y sin propagación de UVR ni aranceles.
- **`draft` / `reviewed` / `proposed`:** no confirmados; no habilitan propagación pública.
- **`rejected`:** excluido de exposición pública y propagación.
- **`narrower` / `broader` / `related`:** no asumen equivalencia 1:1 ni habilitan propagación automática.

### Cinco requisitos obligatorios para resolver UVR desde un código externo
1. Correspondencia aprobada y vigente (`approved`).
2. Tipo de correspondencia compatible con resolución (`corresponding`, `equivalent` o `referencia_literal` validada).
3. Prestación canónica activa.
4. Catálogo elegible para UVR (`public.os_uvr_eligible_catalog`).
5. Valoración efectivamente publicada (`published`) y vigente.

*(Si el esquema real de producción en `origen_codes` no pudo verificarse desde el entorno local, la presencia efectiva de filas y tipos queda marcada como pendiente de verificación.)*

---

## 4. Reglas de agrupación y separación clínica vs. arancelaria

1. Agrupación activa exige: identidad canónica válida + relación `approved` vigente + tipo compatible + prestación activa + ausencia de conflictos (nunca fusionar por similitud textual).
2. **Equivalencias clínicas vs. arancelarias:** una equivalencia clínica aprobada no demuestra reconocimiento contractual en un financiador; nunca propagar importes ni coseguros por equivalencia clínica.

---

## 5. Piloto odontológico (Fase 4) vs. Expansión oftalmológica (Fase 5)

- **Fase 4 (Odontología):** `nomenclador-odontologico-ar` ↔ `dentar-pr` (snapshot repo `2026-11-19`: `270` relaciones `referencia_literal` en `README.md` raíz; estado vivo en `origen_codes` `NO VERIFICABLE` localmente).
- **Fase 5 (Oftalmología):** `oftar-pr` habilitado en `os_uvr_eligible_catalog` + staging `os_oftar_nomenclador_match`; aprobación editorial `PENDIENTE DE DATOS`.
