# Verificación de Prestaciones Canónicas y Equivalencias

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y análisis; sin modificar mapeos ni datos.

---

## 1. Arquitectura canónica (`IMPLEMENTADO EN REPOSITORIO`)

Se conserva intacto el modelo existente sin crear segundas entidades canónicas:
- **Nivel catálogo:** `os_catalog`, `os_catalog_item`, `os_catalog_identifier`.
- **Nivel prestación canónica transversal:** `os_prestacion` y `os_prestacion_codigo`.

---

## 2. Mecanismos de equivalencia y sus estados reales

Cada mecanismo tiene su propia máquina de estados; **no** comparten idéntica semántica:

| Mecanismo | Archivo SQL de definición | Estados / Tipos reales | Semántica |
| --- | --- | --- | --- |
| **`os_prestacion_codigo`** | `sql/08_arquitectura/uvr_transversal_prestaciones.sql:80` | `review_status`: `draft`, `reviewed`, `approved`, `deprecated`<br>`correspondence_type`: `corresponding`, `equivalent`, `narrower`, `broader`, `related` | `reviewed` significa revisado **sin** aprobación formal; **solo** `approved` (y `deprecated` para trazabilidad histórica) exponen vínculo en `v_os_uvr_prestacion_public` y `UvrRepository::linkedPrestaciones()`. |
| **`os_oftar_nomenclador_match`** | `sql/03_oftar/nomencladores_oftar_mapping.sql:38` | `review_status`: `proposed`, `approved`, `rejected`<br>`match_basis`: `texto_identico_normalizado`, `revision_manual` | Staging gobernado para CAO/Regional → `oftar-pr`. Solo las filas `approved` publican `referencia_literal` en `os_catalog_relation`. |
| **`os_catalog_relation`** | `sql/03_dentar/nomenclador_odontologico_nacional.sql:534`, `sql/03_oftar/aprobar_mapeo_nomencladores_oftar.sql:196` | `relation_type`: `referencia_literal` y 14 tipos CDT-2025 (`alternate_benefit`, `integral_to`, `interchangeable_with`, etc.) | Tabla de relaciones entre `source_item_id` y `target_item_id`; **no** posee columna `review_status` propia (la gobernanza ocurre antes de insertar filas aprobadas). |

---

## 3. Reglas estrictas de publicación y consulta

1. **Solo relaciones aprobadas y válidas** participan en la agrupación como equivalencias confirmadas.
2. **Relaciones parciales** (`narrower`, `broader`, `related`) deben mostrarse explícitamente como correspondencia parcial.
3. **Relaciones `proposed`, `draft` o `reviewed`** nunca se presentan al público como equivalencias confirmadas ni propagan UVR o aranceles.
4. **Cero propagación automática:** las equivalencias no transfieren automáticamente UVR ni importes arancelarios sin validación explícita.
5. **Trazabilidad de origen:** el código y catálogo de origen se conservan siempre visibles junto con la equivalencia.

---

## 4. Piloto odontológico vs. preparación oftalmológica

- **Odontología (`nomenclador-odontologico-ar` ↔ `dentar-pr`):** estructura implementada en repositorio (`270` filas `referencia_literal` documentadas en `README.md`), pendiente de confirmar conteos y estado vivo en `origen_codes` (`NO VERIFICABLE` localmente).
- **Oftalmología (`CAO` / `Regional` ↔ `oftar-pr`):** infraestructura `os_oftar_nomenclador_match` e `oftar-pr` en `os_uvr_eligible_catalog` implementadas en repositorio; aprobación editorial de correspondencias `proposed` → `approved` **PENDIENTE DE DATOS**.
