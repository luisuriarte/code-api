# Verificación de Prestaciones Canónicas y Equivalencias

**Fase:** 2 (Verificación operativa y especificación técnica)  
**Restricción:** Solo lectura y análisis; sin modificar mapeos ni datos.

---

## 1. Modelo canónico verificado (`IMPLEMENTADO EN REPOSITORIO`)

El repositorio ya cuenta con una arquitectura canónica de dos niveles, evitando crear una segunda entidad:

1. **Nivel de catálogo (`os_catalog`, `os_catalog_item`, `os_catalog_identifier`):**
   - Almacena cada código dentro de su catálogo de origen (`dentar-pr`, `nomenclador-odontologico-ar`, `oftar-pr`, `nomenclador-oftalmologico-cao-ar`, etc.) con su `permanent_code` e identificadores primarios/secundarios (`os_catalog_identifier`).
2. **Nivel transversal de prestación (`os_prestacion`, `os_prestacion_codigo` — U7-B):**
   - `os_prestacion` representa la **identidad canónica única** de una prestación valorable (`code`, `display_name`, `prestation_type`, `is_valuable`, `status`).
   - `os_prestacion_codigo` vincula múltiples códigos/catálogos (`catalog_code`, `item_id`, `external_code`) hacia una misma `prestacion_id` sin duplicarla, indicando `correspondence_type` (`corresponding`, `equivalent`, `narrower`, `broader`, `related`) y `review_status` (`draft`, `reviewed`, `approved`, `deprecated`).

---

## 2. Mecanismos de equivalencia existentes y estados de revisión

| Mecanismo | Tabla / Método | Estados / Reglas | Estado en repo / prod |
| --- | --- | --- | --- |
| **Vínculo prestación ↔ código** | `os_prestacion_codigo` / `UvrRepository::linkedPrestaciones()` | `draft`, `reviewed`, `approved`, `deprecated`. Exige `os_uvr_eligible_catalog.is_active = TRUE`. | **IMPLEMENTADO EN REPOSITORIO** / Datos **NO VERIFICABLE** localmente |
| **Relaciones entre catálogos** | `os_catalog_relation` / `CatalogRepository::itemRelations()` | `referencia_literal` y tipos CDT (`333` filas CDT, `270` relaciones odontológicas documentadas en `README.md`). | **IMPLEMENTADO EN REPOSITORIO** |
| **Gobernanza OFTAR** | `os_oftar_nomenclador_match` (`sql/03_oftar/nomencladores_oftar_mapping.sql`) | `proposed` → `approved` / `rejected`. Solo `approved` publica `referencia_literal` e identificadores. | **IMPLEMENTADO EN REPOSITORIO** / Aprobación editorial **PENDIENTE DE DATOS** |
| **Mapeos externos** | `os_concept_mapping` (`SNOMED CT`, `CIE-10`, `CDT-2025`) | Gobernado por D-19 (`os_field_review`). Nunca propaga UVR. | **IMPLEMENTADO EN REPOSITORIO** |
| **Resolución de UVR por código alterno** | `UvrPublicRepository::publishedForItem()` + `BrowseService::detail()` | Pasa `$alternateCodes` desde `os_catalog_identifier` para resolver UVR de códigos mapeados a `DNT-PR-*`. | **IMPLEMENTADO EN REPOSITORIO** |

---

## 3. Reglas de resolución por estado de equivalencia

- **Aprobada (`approved` / `deprecated`):** muestra la prestación canónica equivalente, permite cruzar con su UVR publicada y agrupa sin duplicar.
- **Propuesta (`proposed` / `draft` / `reviewed`):** puede mostrarse en panel administrativo; en consulta pública **nunca** propaga UVR ni aranceles.
- **Parcial (`narrower` / `broader` / `related`):** se muestra indicando explícitamente el tipo de correspondencia parcial; no se asume equivalencia 1:1 automática.
- **Rechazada (`rejected`):** excluida de toda exposición pública y propagación.
- **Sin equivalencia:** se muestra normalmente el código del nomenclador original en el bloque de Identificación sin bloquear la ficha.

---

## 4. Piloto odontológico vs. preparación oftalmológica

### Piloto odontológico (`nomenclador-odontologico-ar` ↔ `dentar-pr`)
- **Disponible:** `nomenclador-odontologico-ar` (`135` ítems) y `dentar-pr` (`844` ítems) con `270` relaciones `referencia_literal` verificadas en `README.md`, más resolución de `$alternateCodes` en `BrowseService::detail()`.
- **Cómo evita duplicación:** un código del Nomenclador Nacional (`02.10`) apunta por identificador/relación a `dentar-pr` (`DNT-PR-...`) o a una misma fila de `os_prestacion` vía `os_prestacion_codigo`.
- **Pendiente:** confirmar en `origen_codes` cuántas prestaciones tienen UVR publicada y exponer la equivalencia directamente en el listado de resultados.

### Preparación oftalmológica (`CAO` / `Regional` ↔ `oftar-pr`)
- **Reutilizable:** mismo motor `BrowseService`, `UvrPublicRepository`, `os_uvr_eligible_catalog` (ya incluye `oftar-pr`), y `os_prestacion` / `os_prestacion_codigo`.
- **Diferencia clave:** las correspondencias de `nomenclador-oftalmologico-cao-ar` y `nomenclador-oftalmologico-regional-ar` pasan primero por revisión humana en `os_oftar_nomenclador_match` antes de publicar `referencia_literal` (`aprobar_mapeo_nomencladores_oftar.sql`).
