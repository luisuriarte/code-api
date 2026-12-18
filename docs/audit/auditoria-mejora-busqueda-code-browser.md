# Auditoría: mejora de búsqueda multi-palabra en Code Browser

**Fecha:** 2026-12-18  
**Estado:** auditoría y diseño técnico. **No se implementó nada.**  
**Alcance:** solo lectura de código y documentación. No se modificaron PHP, SQL, índices, configuración ni datos; no se ejecutaron migraciones ni sentencias contra ninguna base de datos; no se desplegó; no se tocó el VPS; no se hicieron commits ni push.  
**Base de datos de referencia para cualquier validación futura:** `origen_codes_test_browse_p1` (prueba aislada). **Producción: no ejecutar nada.**  
**Restricciones conservadas:** contrato HTTP actual, filtros, paginación, búsqueda por código, catálogos publicados, arquitectura PostgreSQL existente, telemetría Browse P1 y permisos de `origen_med`.

---

## 1. Resumen ejecutivo

El buscador del Code Browser no tiene un defecto de índices: tiene un **defecto semántico**. Todas las ramas de `CatalogRepository` filtran con `ILIKE '%<término>%'` sobre el texto completo y usan `similarity()` de `pg_trgm` como mecanismo difuso. Eso exige que la consulta aparezca como **subcadena contigua, en el mismo orden y con los mismos acentos** que el texto almacenado.

Consecuencias directas sobre los casos pedidos:

| Consulta | Comportamiento esperado según el código |
| --- | --- |
| `corneal` | Funciona: `%corneal%` coincide con cualquier texto que contenga esa palabra. |
| `leucoma corneal` | Coincide solo si el texto almacenado contiene literalmente esa frase contigua (la comparación ignora mayúsculas, **no** acentos). |
| `corneal leucoma` | No coincide con `Leucoma corneal`: el orden de las palabras cambia la subcadena. |
| `nervio optico` / `optico nervio` | Ambos fallan frente a `Nervio óptico`: `ILIKE` es insensible a mayúsculas pero **sensible a acentos**, y además el orden importa. |
| `extraccion tercer molar` / `molar tercer extraccion` | Solo coincide el orden que reproduce la subcadena almacenada; el inverso no. |

`similarity()` no corrige esto: compara la cadena completa, no conjuntos de palabras, y no implementa «todas las palabras en cualquier orden». `normalizeTerm()` (`portal/Repositories/CatalogRepository.php:1774-1788`) solo hace `trim`, colapso de espacios y validación UTF-8/longitud; no baja a minúsculas, no pliega acentos ni tokeniza.

**Estrategia recomendada (en etapas, a ejecutar solo tras aprobación de esta auditoría):**

1. Centralizar normalización y tokenización sin tocar la rama de búsqueda por código exacto ni el contrato HTTP.
2. Sustituir el filtro de subcadena única por **AND de todos los tokens** (sin stopwords: `sin`, `con`, `no` se conservan), con plegado de acentos y escapado de metacaracteres `LIKE` por token.
3. Mantener `similarity()` solo como componente de ranking, no como filtro principal.
4. Medir con `EXPLAIN (ANALYZE, BUFFERS)` **únicamente en la base de prueba**; solo si aparecen secuenciales o tiempos que superen el `statement_timeout` de 3 s, añadir índices funcionales justificados (`f_unaccent(...) gin_trgm_ops`) o, como opción de mejor equilibrio precisión/rendimiento a mediano plazo, `to_tsvector('simple', f_unaccent(...))` con GIN. El diccionario `simple` evita stemming: no degenera `sin`/`no` ni confunde términos clínicos.

**Alternativa de mejor equilibrio precisión/rendimiento:** búsqueda de texto completo con diccionario `simple` + `unaccent` sobre columnas generadas o expresiones indexadas con GIN. Requiere migración aditiva y validación en prueba; no se propone ejecutarla sin medición previa. El incremento de menor riesgo inmediato es el AND de tokens sobre los índices trigram ya existentes.

La telemetría P1 quedó validada en prueba y no debe modificarse: mismos eventos, mismos campos, mismo fail-open y misma política de privacidad. Los cambios de ranking alterarán `result_count` en `search_executed`; eso es un efecto esperado de la mejora, no un cambio de contrato.

---

## 2. Arquitectura actual del buscador

Flujo real, de la petición HTTP a PostgreSQL:

1. **`portal/Controllers/BrowseController.php`**
   - `explorer()` (`:29-190`) lee `fragment` (`:33`), `q` con `Validator::text(..., 80)` (`:37`), `domain`, `catalog`, `filters`, `page`, `limit` (`:38-47`), `focus`, `tab`, `rel_view`, `compare`, `history` (`:49-58`).
   - Los parámetros múltiples `domain[]`/`catalog[]` y CSV se combinan en `paramValues()` (`:198-224`); `__all__` se descarta (`:216`).
   - Llama a `BrowseService::search()` (`:60-62`) y renderiza `browse`, `browse-results-fragment` o `browse-fragment` (`:186-189`). Adjunta `browse-explorer.js` solo en la página completa (`:182-184`).

2. **`portal/Services/BrowseService.php`**
   - `search()` (`:53-178`): genera `operationId`/`requestId` (`:62-63`), acota `limit` 1..100, `page >= 1` y `offset <= 5000` (`:64-66`), normaliza dominios/catálogos/filtros (`:67-69`), emite rechazos controlados (`:71-78`, `:100-132`), aplica rate limit solo con `q` (`:125-132`).
   - Clave de caché en proceso (`:134-136`): `$query, $domains, $language, $page, $limit, $catalogs, $filters`; TTL 60 s (`:20`, `:174`).
   - Llama al gateway (`:145-153`), construye la respuesta `{ok, error, items, total, page, pages, has_more}` (`:165-174`) y emite `search_executed` con `cache_hit` (`:79-98`, `:175`).

3. **`portal/Services/BrowseCatalogGateway.php` / `PortalBrowseCatalogGateway.php`**
   - Interfaz sin lógica; `PortalBrowseCatalogGateway::search()` (`:17-35`) delega literalmente en `CatalogRepository::search()`. Es el punto de sustitución usado por los tests con un fake.

4. **`portal/Repositories/CatalogRepository.php`**
   - `search()` (`:577-655`): `normalizeTerm()` (`:587`), `contentLanguage()` (`:588`), resolución de ámbito dominios/catálogos/filtros (`:593-620`), retorno vacío si `term === ''` (`:623-625`), modo «Todos» por lotes (`:627-642`) o `searchResolved()` (`:644-654`).
   - `searchResolved()` (`:670-722`): `buildUnion()`, `countRows()`, orden `score DESC, length(term) ASC, term ASC`, `LIMIT :page_limit OFFSET :page_offset` con `limit + 1` para `has_more`.
   - `searchByDomainChunks()` (`:734-811`): lotes de `SEARCH_DOMAIN_CHUNK = 3`, fusión en PHP con `usort()` por el mismo criterio, `array_slice()` para paginar.
   - `buildUnion()` (`:874-952`): por dominio decide rama nativa y/u `os_catalog`, une con `UNION ALL`; `branch()` (`:957-983`) despacha a `snomedBranch`, `cie10Branch`, `anmatBranch`, `loincBranch` o `catalogBranch`.
   - `hydrateAll()` (`:1802-1870`): convierte filas en ítems HTTP; `match_type = score >= 1.0 ? 'exact' : 'partial'` (`:1853`).

5. **`portal/Repositories/PortalDatabase.php`**
   - Conexión de solo lectura con rol `origen_med` (`:14-16`), `PDO::ATTR_EMULATE_PREPARES => false` (`:46`) y `set_config('statement_timeout', ...)` (`:52-53`). El valor por defecto es `PORTAL_DB_STATEMENT_TIMEOUT=3` segundos (`portal/Config.php:40`). Los errores PDO se traducen a `RepositoryException` y nunca se exponen al navegador.

6. **Cliente** (`web/assets/js/browse-explorer.js`)
   - `searchUrls()` (`:903-965`), `fetchResults()` (`:1148-1185`), `replaceResults()` (`:1187-1199`), búsqueda reactiva con debounce (`:1297-1368`), `popstate` (`:1392-1418`). El fix de Enter está en `:1262-1295`: cancela el timer, fija `lastQuery` y llama a `form.requestSubmit()` con fallback a `submitBtn.click()` y a `dispatchEvent`.

**Contrato que se conserva:** parámetros `q/domain/catalog/family/type/category/status/version/validity/page/limit/fragment/focus/compare/history/tab/rel_view`; respuesta `{ok, error, items, total, page, pages, has_more}`; campos de ítem `id, source_id, code, term, subtitle, domain, kind, score, match_type, relation_count, description, concept_id, catalog_code, official_code, official_system` más la sección editorial. No se introducen nuevos dominios ni catálogos.

---

## 3. Diagnóstico del comportamiento multi-palabra

**Causa raíz confirmada por inspección de código** (no por ejecución contra la base): el término normalizado se trata como **una sola cadena contigua** en el filtro y en el ranking.

Evidencia concreta:

- `termParams()` (`:1631-1644`) produce cuatro variantes: `:exact` (cadena), `:prefix` (`cadena%`), `:contains` (`%cadena%`) y `:sim` (cadena para `similarity`). No produce tokens.
- Cada rama usa `:contains` como filtro real:
  - SNOMED: `d.term ILIKE :p_contains` (`:1234`).
  - CIE-10: `d.descripcion ILIKE :p_contains OR c.codigo ILIKE ... OR replace(upper(c.codigo), '.', '') ILIKE ...` (`:1290-1292`).
  - ANMAT: `a.nombre_comercial ILIKE :p_filter_c OR a.nombre_generico ILIKE :p_filter_g` (`:1349-1351`, parámetros `:1367-1368`).
  - LOINC: conjunto conductor `l.value ILIKE :p_contains` sobre `loinc_localized_text` (`:1421-1426`); luego filtro sobre el término ya resuelto (`:1505-1510`).
  - Catálogos nativos: cada columna de `$config['filters']` con `ILIKE :p_contains` (`:1562-1567`).
  - `os_catalog`: `ver.preferred_term`, `item.permanent_code`, `os_catalog_identifier.value` y `os_catalog_term.term` con `ILIKE :p_contains` (`:1137-1141`).
- `scoreSql()` (`:1597-1607`) calcula `GREATEST()` entre igualdad exacta, prefijo, contención y `similarity()`. `similarity()` mide similitud de cadena completa; no es un operador de «todas las palabras».
- `normalizeTerm()` (`:1774-1788`) conserva mayúsculas y acentos: `trim`, `preg_replace('/\s+/u', ' ', ...)`, validación UTF-8 y longitud 2..80. Por tanto `optico` no se convierte en `óptico`.
- `escapeLike()` (`:1790-1793`) escapa `\`, `%` y `_`, pero no hay tokenización ni plegado diacrítico.

**Lectura por caso:**

- `corneal` → `%corneal%`: coincide con «Medida de poder corneal central…» y con cualquier descripción que contenga esa palabra. Por eso el caso de una palabra sí funciona.
- `leucoma corneal` → `%leucoma corneal%`: coincide solo si la descripción contiene «leucoma corneal» contiguo. Si la fila dice «Leucoma corneal», `ILIKE` sí la encuentra (ignora mayúsculas); si dice «Leucoma de córnea», no.
- `corneal leucoma` → `%corneal leucoma%`: exige el orden inverso; sobre «Leucoma corneal» no hay coincidencia aunque las dos palabras estén presentes.
- `nervio optico` y `optico nervio`: sobre «Nervio óptico» fallan por el acento y, en el segundo caso, además por el orden. El path `f_unaccent()` existe en la API (`api/services/TerminologySearchService.php:1963-1990`, `sql/04_pmo/06_pmo_unaccent.sql:17-20`) pero **no** en las ramas de `CatalogRepository`.
- `extraccion tercer molar` / `molar tercer extraccion`: ambos requieren subcadena contigua; solo el orden coincidente con la fila devuelve resultados. Además, `extraccion` sin acento no iguala `extracción`.

**Limitación de esta auditoría:** no se ejecutaron consultas ni se comprobó la fila exacta en la base de prueba. El diagnóstico es válido para el código tal como está; la confirmación fila por fila debe hacerse en `origen_codes_test_browse_p1` durante la fase de pruebas, sin tocar producción.

**Factores agravantes (no causalidad alternativa):**

- `SEARCH_DOMAIN_CHUNK = 3` (`:57-63`) divide «Todos» en lotes y fusiona en PHP; cualquier cambio de ranking debe aplicarse de forma idéntica en `searchResolved()` y en el `usort()` de `searchByDomainChunks()` (`:780-793`).
- `countRows()` (`:1681-1694`) ejecuta un `count(*)` separado sobre la misma `UNION`: el coste del filtro se paga dos veces.
- La rama LOINC restringe primero por `value ILIKE :contains` (`:1421-1426`): si la frase no aparece contigua, el código candidato ni entra en la consulta, aunque el texto resuelto contenga todas las palabras.
- La caché en proceso (TTL 60 s) puede seguir sirviendo respuestas antiguas tras un despliegue; hay que invalidarla o esperar al expiración en la validación.

---

## 4. Tablas y columnas involucradas

Las proyecciones son las declaradas en `CatalogRepository` (`:12-15`, `:93-106`, `:109-227`) y en `api/services/TerminologySearchService.php`; no se inventan tablas.

| Dominio | Tabla | Columna(s) de texto usadas en búsqueda | Términos alternos / notas |
| --- | --- | --- | --- |
| `snomed` | `snomed_descriptions` | `term` | `type_id`: FSN `900000000000003001`, sinónimo `900000000000013009` (`:53-54`, `:1214-1216`); `language_code`; join `snomed_concepts.active`. |
| `cie10` | `cie10_descriptions`, `cie10_codes` | `descripcion`; `codigo` | `language_code`, `tipo`; el código se normaliza con `strtoupper()` y `str_replace(['.',' '], '', ...)` (`:1266-1269`). |
| `anmat` | `anmat_medicamentos` | `nombre_comercial`, `nombre_generico` | `certificado_number`, `laboratorio`, `forma_farmaceutica`, `presentacion` solo como metadata. |
| `loinc` | `loinc`, `loinc_localized_text` | `long_common_name`, `component`, `shortname`, `consumer_name`, `relatednames2`, `display_name`; `l.value` | Cadena de idiomas `es-AR → es-MX → en` (`:1381-1386`); `field_name`, `source_release='2.83'`, `source_priority` (`:1404-1407`, `:1451-1462`). |
| `laboratorio` | `laboratorio_practicas` | `nombre_prueba`, `codigo_loinc`, `unidad_medida` | — |
| `vacunas` | `vacunas_catalogo` | `nombre_comercial`, `principio_activo`, `codigo_vacuna_msal`, `dosis_esquema` | `principio_activo` funciona como alterno. |
| `odontologia` | `odontologia_prestaciones` | `descripcion`, `codigo_nomenclador`, `cdt_code`, `capitulo` | `snomed_concept_id` se usa para el `snomed_term` de metadata (`:1554-1559`). |
| `prestaciones` | `prestaciones_medicas` | `nombre`, `categoria`, `codigo_prestacion` | — |
| `programas` | `programas_sociales` | `nombre_programa`, `codigo`, `descripcion` | `descripcion` entra como subtítulo, no tiene índice propio. |
| `imagenes` | `imagenes_practicas` | `nombre_estudio`, `modalidad_dicom`, `codigo_estudio` | — |
| `nomenclador` | `nomencladores_argentina` | `descripcion`, `codigo`, `tipo_nomenclador`, `capitulo` | `snomed_concept_id` en metadata. |
| `vademecum` | `vademecum_comercial` | `nombre_comercial`, `monodroga`, `numero_troquel`, `presentacion`, `laboratorio` | `codigo_alfabeta`, `codigo_kairos`, `codigo_barras_gtin`. |
| `oftar` (y DENTAR) | `os_catalog_item`, `os_catalog_item_version`, `os_catalog_term`, `os_catalog_identifier`, `os_catalog`, `os_catalog_release` | `permanent_code`; `preferred_term`, `definition`, `clinical_criteria`, `short_definition`, `lay_terms`, `clinical_scope`; `term`; `value` | `os_catalog_term.term_type` incluye `preferred`, `synonym`, `acronym`, `search_variant` (`sql/02_catalogs/origen_catalog_engine.sql:84-90`). `family_code='oftar'` delimita OFTAR (`:1062-1066`). |

Definiciones a tener en cuenta antes de cualquier migración futura:

- `nomencladores_argentina` y `vademecum_comercial` aparecen definidos en tres sitios: `sql/01_schema/design.sql:310`/`:344`, `sql/06_nomencladores/nomencladores_argentina.sql:19`/`:50`, `sql/02_catalogs/origen_catalog_engine.sql:7594`/`:7614`. Cualquier índice nuevo debe crear se contra el esquema vigente verificado con `to_regclass`, no contra una copia histórica.
- Columnas multilenguaje aditivas: `sql/07_multilingue/04_fase3_columnas.sql:24-52` (`short_definition`, `lay_terms`, `clinical_scope`, `rf2_language_tag`, campos de revisión/provenance).
- No se propone crear tablas ni columnas nuevas en esta auditoría. Si se elige la opción FTS, serían columnas generadas o índices de expresión aditivos, nunca sustitutivos.

---

## 5. SQL actual de búsqueda

Estructura común generada por `buildUnion()` (`:874-952`):

```sql
SELECT <dominio> AS domain, <source> AS source,
       <result_key> AS result_key, <code>, <term>, <subtitle>,
       <language>, <kind>, <score> AS score, <metadata>
FROM <tablas del dominio>
WHERE <active/status/language> AND <filtro con ILIKE :p_contains>
UNION ALL
...
```

Parámetros por rama (`termParams()`, `:1631-1644`):

```php
':p_exact'    => $term
':p_prefix'   => escapeLike($term) . '%'
':p_contains' => '%' . escapeLike($term) . '%'
':p_sim'      => $term
```

Ejemplos literales de los filtros:

- SNOMED (`:1232-1246`):
  ```sql
  WHERE d.active = TRUE AND c.active = TRUE
    AND d.language_code = :p_lang
    AND d.term ILIKE :p_contains
  ```
  con `score = GREATEST(lower(d.term)=lower(:p_exact) → 1.0, d.term ILIKE :p_prefix → 0.90, d.term ILIKE :p_contains → 0.75, similarity(d.term, :p_sim))`.

- CIE-10 (`:1266-1303`): código en mayúsculas y sin puntos/espacios; `where` incluye descripción, código prefijo y código normalizado; `score` da `1.0` a código/descripción exactos y `0.96`/`0.94` a prefijo de código.

- `os_catalog` (`:1125-1141`, `:1154-1190`):
  ```sql
  WHERE cat.is_active = TRUE AND item.status = :p_status
    AND cat.domain_type IN (...) AND <filtros de catálogo>
    AND (ver.preferred_term ILIKE :p_contains
         OR item.permanent_code ILIKE :p_contains
         OR EXISTS (SELECT 1 FROM os_catalog_identifier pi
                    WHERE pi.item_id = item.id AND pi.value ILIKE :p_contains)
         OR EXISTS (SELECT 1 FROM os_catalog_term ot
                    WHERE ot.item_version_id = ver.id AND ot.term ILIKE :p_contains))
  ```
  con resolución de release publicado y versión por `DISTINCT` implícito en subconsultas ordenadas (`:1168-1183`).

- LOINC (`:1418-1521`): conjunto conductor con `l.value ILIKE :p_contains` sobre `loinc_localized_text` en la cadena de idiomas, más rama por código solo si el término contiene dígitos; resolución por `DISTINCT ON (field_name)` en `LATERAL`; filtro final sobre el término resuelto.

- Catálogos nativos (`:1562-1577`): `t.activo = TRUE AND (<filters> ILIKE :p_contains OR ...)`, con `similarity({$config['term']}, :p_sim)` en el score.

Orden y paginación (`:698-704`, `:771-774`):

```sql
SELECT * FROM ( <union> ) AS candidates
ORDER BY score DESC, length(term) ASC, term ASC
LIMIT :page_limit OFFSET :page_offset
```

`countRows()` (`:1681-1694`) ejecuta `SELECT count(*) FROM (<union>) candidates` con los mismos parámetros. En modo «Todos» se omite el `OFFSET` por lote y se aplica `usort()` + `array_slice()` en PHP (`:780-795`).

**Búsqueda por código (no se toca):** `find()` (`:818-857`) usa una regex estricta `^([a-z0-9_]+):([A-Za-z0-9_.:-]{1,100})$` y una rama `byKey` con igualdad (`CAST(... AS text) = :key`), no `ILIKE`. Las comparaciones de código en CIE-10, `os_catalog_identifier` y LOINC deben conservar esa precedencia.

---

## 6. Índices actuales

Mecanismo vigente: `ILIKE`/`LIKE` + `similarity()` sobre índices GIN `gin_trgm_ops`. **No existe ningún índice FULL TEXT (`tsvector`/`tsquery`) en las tablas de catálogo del producto.** El único `to_tsvector` encontrado está en una fuente auxiliar (`tools/sources/nn/Nomenclador_Nacional_2025.sql:3534`, tabla `nomenclador_2025`), no en el esquema de búsqueda del Browser.

| Tabla | Índice de texto | Definición (archivo:línea) |
| --- | --- | --- |
| `snomed_descriptions` | `idx_descriptions_term_trgm` | `USING gin (term gin_trgm_ops)` — `sql/01_schema/design.sql:33`. También `idx_descriptions_concept`, `idx_descriptions_lang` (`:34-35`). |
| `cie10_descriptions` | `idx_cie10_desc_trgm` | `USING gin (descripcion gin_trgm_ops)` — `design.sql:107`; `idx_cie10_desc_lang` (`:108`). |
| `anmat_medicamentos` | `idx_anmat_comercial_trgm`, `idx_anmat_generico_trgm` | `design.sql:70-71`. |
| `laboratorio_practicas` | `idx_lab_trgm` | `USING gin (nombre_prueba gin_trgm_ops)` — `design.sql:186`; `idx_lab_loinc`, `idx_lab_snomed` (`:187-188`). |
| `vacunas_catalogo` | `idx_vacunas_trgm` | `nombre_comercial` — `design.sql:204`. **Sin índice sobre `principio_activo`.** |
| `odontologia_prestaciones` | `idx_odontologia_trgm` | `descripcion` — `design.sql:232`; códigos en `:233-234`. |
| `prestaciones_medicas` | `idx_prestaciones_trgm` | `nombre` — `design.sql:249`. |
| `programas_sociales` | `idx_programas_trgm` | `nombre_programa` — `design.sql:264`. **Sin índice sobre `descripcion`.** |
| `imagenes_practicas` | `idx_imagenes_nombre_trgm` | `nombre_estudio` — `design.sql:282`; `idx_imagenes_modalidad`, `idx_imagenes_snomed` (`:283-284`). |
| `nomencladores_argentina` | `idx_nom_arg_trgm` | `descripcion` — `design.sql:335`, también `sql/06_nomencladores/nomencladores_argentina.sql:42-44`. |
| `vademecum_comercial` | `idx_vad_comercial_trgm`, `idx_vad_monodroga_trgm` | `design.sql:369-370`; códigos en `:366-368`; `idx_vad_snomed` en `sql/06_programas/03_vademecum_snomed.sql:68-72`. **Sin índice sobre `presentacion`/`laboratorio`.** |
| `loinc` | `idx_loinc_lcn_trgm`, `idx_loinc_display_trgm`, `idx_loinc_component_trgm`, `idx_loinc_shortname_trgm`, `idx_loinc_consumer_trgm` | `sql/05_loinc/importar_loinc.sql:265-269`; `idx_loinc_code` único (`:259`), `idx_loinc_class_type`, `idx_loinc_status`, `idx_loinc_system_type` (`:260-262`). |
| `loinc_localized_text` | `idx_llt_value_trgm` | `CREATE INDEX CONCURRENTLY ... USING gin (value gin_trgm_ops)` — `sql/07_multilingue/08_fase5_loinc_indices.sql:40-41`; btree `idx_llt_identity` (`:31-32`) y `idx_llt_resolution` (`:34-38`). |
| `os_catalog_item_version` | `idx_os_item_ver_trgm` | `preferred_term gin_trgm_ops` — `sql/02_catalogs/origen_catalog_engine.sql:103`. **Sin índice sobre `definition`, `clinical_criteria`, `lay_terms`, `clinical_scope`.** |
| `os_catalog_term` | `idx_os_term_trgm` | `term gin_trgm_ops` — `origen_catalog_engine.sql:104`; `uq_oct_identity` en `sql/07_multilingue/10_fase6_dentar.sql:104-105`. |
| `os_catalog_identifier` | `idx_os_identifier_val` | btree sobre `value` — `origen_catalog_engine.sql:105`. Un `ILIKE '%valor%'` **no** usa este btree. |
| `os_localized_text` | `idx_olt_value_trgm` | `USING gin (value gin_trgm_ops)` — `sql/07_multilingue/02_fase2_indices.sql:67-68`. |

Infraestructura adicional:

- `pg_trgm` se crea de forma idempotente en `sql/01_schema/design.sql:2`, `sql/02_catalogs/origen_catalog_engine.sql:7`, `sql/05_loinc/importar_loinc.sql:33`, `sql/06_nomencladores/nomencladores_argentina.sql:14`, `sql/07_multilingue/02_fase2_indices.sql:14`, `sql/07_multilingue/08_fase5_loinc_indices.sql:11`, entre otros.
- `unaccent` y el wrapper inmutable `f_unaccent(text)` existen en `sql/04_pmo/06_pmo_unaccent.sql:13-20`, con índices funcionales en `pmo_practicas` (`:23-27`) y `pmo_odontologia` (`:39-40`). También hay índices `f_unaccent(...) gin_trgm_ops` en `programas_sociales_items` (`sql/06_programas/01_sumar.sql:53-54`), `generic_drug` (`02_generic_drug.sql:50-51`) y `dispositivos_medicos` (`04_vacunas_eno_dispositivos.sql:43-44`). Estas tablas no son las que consulta `CatalogRepository`, pero demuestran que el patrón ya está aprobado en el repositorio.
- Umbral de similitud de sesión: `DB_TRGM_THRESHOLD` por defecto `0.25` (`api/config/database.php:163-175`). El portal usa su propio `statement_timeout` de 3 s; la API, 5 s por defecto.

**Conclusión sobre índices:** no se recomienda crear índices nuevos en esta etapa. Los índices GIN actuales sí pueden soportar recuperación trigram; el riesgo está en los filtros con `f_unaccent(...)` o `to_tsvector(...)` calculados al vuelo, que exigirían índices funcionales. Solo se propondrán tras `EXPLAIN (ANALYZE, BUFFERS)` en la base de prueba.

---

## 7. Alternativas consideradas

| Opción | Qué hace | Precisión | Rendimiento | Coste / riesgo |
| --- | --- | --- | --- | --- |
| **A. Tokenizar solo en PHP** | Divide la consulta y la compara con filas ya devueltas por el `ILIKE` actual. | No corrige el recall: una fila que no pasa el filtro contiguo nunca llega al comparisons. | No mejora la recuperación. | **Descartada.** Rompe `total` y paginación. |
| **B. AND de tokens con plegado en PHP + recuperación trigram** | Recupera candidatos por similitud/`ILIKE` laxo sobre los índices GIN existentes y exige todos los tokens en el texto (plegado de acentos en PHP o `f_unaccent` en SQL). | Alta: todas las palabras presentes, sin stemming; conserva `sin/con/no`. | Sin migración, pero el filtro fino puede encarecerse; requiere medición. | Bajo riesgo de contrato; riesgo de timeout si el conjunto candidato crece. **Incremento 1 recomendado.** |
| **C. AND de tokens con `f_unaccent(col) ILIKE '%token%'` encadenado** | Misma semántica, pero aplicando `f_unaccent` en SQL sobre cada columna. | Alta. | **Peligroso sin índices funcionales**: `f_unaccent(col)` no usa los GIN actuales → secuencial. | Requiere migración de índices justificada. |
| **D. `websearch_to_tsquery('simple', f_unaccent(q))` + `to_tsvector('simple', f_unaccent(col))` con GIN** | Texto completo real, AND por defecto, orden irrelevante, sin stemming. | **La mejor**: `simple` no elimina `sin`/`no` ni hace stemming clínico; `unaccent` neutraliza acentos. | Muy buena con GIN; columnas generadas o índices de expresión. | Migración aditiva sobre ~13 dominios y validación de idiomas; coste de indexación inicial. **Mejor equilibrio a mediano plazo.** |
| **E. `websearch_to_tsquery('spanish', ...)`** | Igual que D con analizador español. | **Descartada**: stemming y stopwords pueden eliminar o transformar términos funcionales y clínicos (`sin`, `con`, `no`, formas verbales). | Similar a D. | Riesgo clínico inaceptable. |
| **F. `word_similarity()` / operadores trigram `%>` con umbral** | Ranking difuso por similitud de palabras. | No garantiza «todas las palabras»; útil solo como realce. | Depende de GIN; barato. | **No como filtro principal**; puede complementar el ranking. |

**Decisión propuesta:** B como primer incremento (solo PHP/SQL existente, sin migración), con D como objetivo de diseño si la medición en prueba muestra que B no cumple el presupuesto de 3 s. C queda como camino intermedio solo si se aprueban índices funcionales. E y A se descartan; F se reserva para ranking.

---

## 8. Estrategia recomendada

**Etapa 1 — Normalización centralizada (sin tocar SQL).** Extraer la normalización/tokenización a un helper de búsqueda reutilizable y conservar la consulta original para la vista de pantalla, clave de caché y telemetría. El helper debe:

- Mantener la validación UTF-8, control chars y longitud 2..80 actual (`normalizeTerm()`).
- Producir una forma canónica: espacios colapsados, minúsculas, acentos plegados.
- Producir una lista de tokens con regex Unicode `/[\p{L}\p{N}]+/u`, sin eliminar `sin`, `con`, `no`.
- Escapar `%`, `_` y `\` por token.
- Detectar entradas de código (dígitos, guiones, prefijos conocidos) y derivar a la rama exacta existente sin tokenizar.

**Etapa 2 — Semántica AND y ranking (sin migración).** En las ramas de `CatalogRepository`, sustituir el `ILIKE` de frase por «todos los tokens presentes» sobre los campos ya configurados (`$config['filters']`, `d.term`, `d.descripcion`, `ver.preferred_term`, `os_catalog_term.term`, `loinc_localized_text.value`). `similarity()` pasa a ser componente de ranking, nunca condición de existencia. Conservar `UNION ALL`, `byKey`, filtros estructurados, `countRows()`, `searchResolved()` y `searchByDomainChunks()` con el mismo criterio de orden.

**Etapa 3 — Medición en prueba aislada.** Ejecutar `EXPLAIN (ANALYZE, BUFFERS)` con los cinco casos clave y con términos frecuentes (`caries`, `otitis`) en `origen_codes_test_browse_p1`. Comparar el plan de `searchResolved()` y el de cada lote de `searchByDomainChunks()`. No inventar métricas: solo registrar lo medido.

**Etapa 4 — Índices condicionados.** Si y solo si el plan muestra escaneos secuenciales sobre tablas grandes o tiempos por encima del presupuesto, proponer:

- índices funcionales `USING gin (f_unaccent(<columna>) gin_trgm_ops)` sobre las columnas realmente filtradas, o
- columnas generadas/índices GIN `to_tsvector('simple', f_unaccent(<columna>))` si se adopta la opción D,

siempre con `CREATE INDEX CONCURRENTLY` fuera de transacción, siguiendo el patrón de `sql/07_multilingue/02_fase2_indices.sql:1-11`, y verificando primero que no existan índices inválidos (D-24/D-34).

**Etapa 5 — Validación funcional y telemetría.** Repetir casos, códigos exactos, filtros y paginación; verificar que los eventos P1 siguen idénticos y que `result_count` refleja el nuevo conjunto de resultados. La caché de 60 s debe invalidarse o esperarse en la ventana de prueba.

**Etapa 6 — Aprobación y despliegue controlado.** Requiere decisión explícita posterior a esta auditoría. Nada de esto se ejecuta ahora.

**Rollback:** revertir el change-set de PHP; si se crearon índices, `DROP INDEX CONCURRENTLY` de los nuevos nombres, sin tocar los preexistentes; mantener la telemetría P1 intacta.

---

## 9. Relevancia y ranking

Se conserva el contrato de salida: `score` numérico y `match_type` derivado de `score >= 1.0` (`hydrateAll()`, `:1843-1853`). El orden global sigue siendo `score DESC, length(term) ASC, term ASC`, tanto en SQL como en la fusión PHP.

Propuesta de pesos (diseño; ajustable tras medición):

| Situación | Peso propuesto | Equivalencia con el peso actual |
| --- | --- | --- |
| Código exacto o `find()` por clave | `1.0` | Igual (`:1224`, `:1279`, `:1563`). |
| Igualdad exacta del texto normalizado | `1.0` | Igual (`:1226`, `:1282`, `:1613`). |
| Prefijo de código | `0.96` | Igual (`:1280`, `:1614`). |
| Prefijo del texto normalizado | `0.92` | Igual (`:1227`, `:1615`). |
| Frase completa presente (todos los tokens en orden adyacente) | `0.90` | Sustituye al antiguo prefijo de frase. |
| Todos los tokens presentes, orden cualquiera | `0.85` | **Nuevo**: es el caso que hoy devuelve 0. |
| Subconjunto de tokens / similitud parcial | `0.75` o `similarity()` | Igual que la contención actual; actúa como cola. |

Reglas:

- Un resultado con **todos** los tokens debe puntuar siempre por encima de uno con menos tokens, aunque la similitud de cadena del segundo sea mayor.
- `similarity()` no debe decidir la inclusión; solo desempata dentro del mismo nivel de coincidencia de tokens.
- El bonus por adyacencia debe calcularse sobre la forma **normalizada**, no sobre el texto original con acentos, para que `nervio optico` y `optico nervio` reciban el mismo trato cuando la fila dice `Nervio óptico`.
- No se altera `length(term) ASC` como desempate: conserva el comportamiento de preferir términos más cortos.

---

## 10. Normalización de la consulta

Pipeline propuesto para la forma canónica (sin ejecutar):

1. **Validación** (la actual, sin cambios): UTF-8 válido (`:1776-1778`), sin caracteres de control (`:1780-1782`), `trim` y colapso de `\s+` (`:1784`), longitud 2..80 (`:1785-1787`).
2. **Minúsculas Unicode** con `mb_strtolower($value, 'UTF-8')`.
3. **Plegado de diacríticos**: `Transliterator::create('Any-Latin; Latin-ASCII')` en PHP o `f_unaccent()` en SQL. Verificar disponibilidad de `intl` o de la función en el entorno de prueba antes de elegir.
4. **Tokenización Unicode**: `preg_match_all('/[\p{L}\p{N}]+/u', $canonical, $tokens)`. Los números se conservan como tokens, pero una consulta que parezca código se deriva a la rama exacta (§11).
5. **Sin stopwords**: no se eliminan `sin`, `con`, `no`, ni ningún otro token. El diccionario de texto completo, si se adopta, debe ser `simple`.
6. **Deduplicación opcional de tokens** para evitar repetir cláusulas idénticas; conservar el orden para calcular el bonus de frase.
7. **Escapado `LIKE` por token**: reutilizar `escapeLike()` (`:1790-1793`).
8. **Consulta original intacta**: `$query` sigue alimentando la clave de caché (`BrowseService.php:134-136`), la visualización y la telemetría; no se sustituye por la forma normalizada.

Riesgo concreto del plegado: `ñ → n`, `á → a` pueden colisionar términos distintos (`año`/`ano`, `si`/`sí`). Mitigación: usar la forma plegada solo para **recuperar**, y calcular el bonus de frase/igualdad con una comparación que conserve el texto original cuando sea posible; así la colisión no cambia el orden de relevancia.

---

## 11. Precisión clínica

- **Sin stemming**: se descarta el diccionario `spanish` (opción E). `simple` solo normaliza a minúsculas y separa tokens; no transforma `extracción` en `extracc` ni trata `sin`/`no` como stopwords.
- **Términos funcionales conservados**: `sin`, `con`, `no` deben permanecer como tokens obligatorios. En textos como «extracción sin anestesia» o «con contraste», eliminarlos cambiaría el significado clínico.
- **AND estricto con contrapartida de sinónimos**: exigir todos los tokens mejora precisión pero puede perder resultados cuando el término buscado vive en un sinónimo. Por eso el AND debe aplicarse también sobre `snomed_descriptions` (`type_id` de sinónimo), `os_catalog_term` (`term_type IN ('synonym','acronym','search_variant')`) y `loinc_localized_text` (`field_name` de la cadena de idiomas), sin mezclar idiomas fuera de la cadena aprobada (`loincLanguageChain()`, `:1381-1386`; `contentLanguage()`, `:1721-1727`).
- **FSN vs sinónimo**: se mantiene la distinción `kind` de SNOMED (`:1214-1216`) y el orden de prioridad D-33/D-39 de LOINC (`:1451-1462`). El nuevo ranking no debe promover un sinónimo por encima del FSN solo por ser más corto.
- **Códigos primero**: `find()` (`:818-857`) y las ramas `byKey` siguen con igualdad exacta. Un código como `DNT-PR-000001`, `58258-5`, `A09` o `306005` no debe tokenizarse ni plegarse; se mantiene su precedencia de `score = 1.0`.
- **Estado editorial**: los filtros `status/version/validity` y `family/type/category` siguen aplicándose antes del texto; no se relajan para recuperar más coincidencias.
- **Permisos**: no se modifica el rol `origen_med` ni se amplía el acceso a tablas. Los errores PDO siguen traduciéndose a códigos seguros (`PortalDatabase.php:54-56`, `prepare()` `:1651-1674`).

---

## 12. Rendimiento y límites operativos

- Presupuesto: `statement_timeout` de 3 s en el portal (`portal/Config.php:40`; `PortalDatabase.php:52-53`). La API usa 5 s por defecto (`api/config/database.php:161`), pero el Browser no debe apoyarse en esa diferencia.
- «Todos» ya evita un `UNION` de 13 ramas con `SEARCH_DOMAIN_CHUNK = 3` (`:57-63`) y `MAX_PAGE_SIZE = 100`, `MAX_OFFSET = 5000` (`:55-56`). Cualquier cláusula nueva debe aplicarse por igual en cada lote.
- `countRows()` (`:1681-1694`) duplica la evaluación del filtro. Si el AND de tokens encarece la consulta, el coste se paga dos veces por lote.
- LOINC tiene ~1,1 M filas y la rama actual evita el `ILIKE` sobre `loinc` para texto sin dígitos (`:1414-1418`). Una implementación ingenua que aplique AND sobre `loinc.long_common_name` sin usar el conjunto conductor `loinc_localized_text` podría reintroducir el escaneo completo.
- `os_catalog` resuelve release y versión mediante subconsultas correlacionadas (`:1168-1183`) y después filtra por texto; añadir `EXISTS` por token multiplica el trabajo. Conviene agrupar los tokens en una sola expresión por columna.
- Las columnas sin índice de texto propio (`programas_sociales.descripcion`, `vacunas_catalogo.principio_activo`, `vademecum_comercial.presentacion`, `os_catalog_item_version.definition/clinical_criteria/lay_terms/clinical_scope`, `os_catalog_identifier.value` para `%...%`) son candidatas a secuencial si se incluyen en el filtro AND. Deben excluirse del primer incremento o medirse antes de incluirlas.
- La caché en proceso con TTL 60 s (`BrowseService.php:20`, `:134-174`) amortigua consultas repetidas, pero no cubre la primera petición ni la invalida automáticamente tras un despliegue.
- **No se han medido latencias ni se inventan cifras.** La decisión de añadir índices depende exclusivamente de `EXPLAIN (ANALYZE, BUFFERS)` ejecutado en `origen_codes_test_browse_p1`, nunca en producción.

---

## 13. Pruebas existentes y brechas

**Inventario:**

- `tests/run.php` — aserciones estáticas sobre código fuente y algo de reflexión; al final (`:7465-7467`) incluye `browse_telemetry_cases.php` y ejecuta `run_browse_telemetry_cases($check)`.
- `tests/browse_telemetry.php` — solo define el closure `[OK]/[FAIL]` y llama al archivo de casos (`:14-27`).
- `tests/browse_telemetry_cases.php` — 22 casos P1 con un `BrowseCatalogGateway` falso (`BrowseTelemetryFakeCatalog::search()` `:70-84`) y telemetría SQLite. **No ejercita SQL ni ranking real.**
- `tests/functional_postgres.php` — sin referencias a Browse ni `CatalogRepository`.
- `package.json` — solo scripts de build CSS/JS (`:6-13`); no hay framework de tests JS, ni `*.test.js`/`*.spec.js`, Playwright, Cypress o Jest.

**Lo que ya está cubierto (y debe seguir verde):**

- Telemetría P1: `P1-01` búsqueda con resultados (`:156`), `P1-02` sin resultados (`:168`), `P1-03` dominio inválido (`:180`), `P1-04` rate limit (`:193`), `P1-05` fallo técnico (`:208`), `P1-09` caché con `cache_hit` (`:267`), `P1-11` allowlist (`:355`), `P1-18`/`P1-19` fail-open (`:452`, `:464`), `P1-21` control HTTP sin persistir telemetría (`:499`).
- Contrato y estructura: `Los parámetros catalog/domain deben admitir la lista completa...` (`run.php:1377`), `El parámetro domain debe aceptar una lista CSV...` (`:1382`), `El repositorio debe combinar dominios y catálogos...` (`:1391`), `Sin filtros, el browser debe consultar todas las fuentes...` (`:1438`), `«Todos» debe buscar por lotes para no superar el statement_timeout...` (`:5051`), `SEO-05/SEO-06: limit no integra la canónica...` (`:7347`).
- Códigos e identificadores: `Los resultados DENTAR deben mostrar el código permanente...` (`:1215`), `El identificador externo... no debe reemplazar al código DENTAR` (`:1219`), `La búsqueda debe consultar cualquier identificador real...` (`:1262`).
- AJAX: `Los resultados y la ficha deben conservar los hooks del explorador AJAX` (`:1366`), `Todos debe significar sin filtro y la selección por familia debe sobrevivir a la búsqueda AJAX` (`:5063`).

**Brechas críticas:**

1. **No hay ningún test de búsqueda multi-palabra ni de orden independiente.** No aparecen casos con `corneal leucoma`, `optico nervio`, `molar tercer extraccion`, ni pruebas de tokenización, `word_similarity` o AND por token.
2. No hay test de orden de resultados (`score DESC, length(term) ASC, term ASC`, `CatalogRepository.php:699`, `:772`, `:780-793`).
3. No hay test de paginación real (`limit`/`page`/`offset` en `BrowseService.php:64-67`, `pages`/`has_more` en `:166-174`).
4. No hay test de precedencia de código exacto ni de `match_type => 'exact'` (`CatalogRepository.php:1853`).
5. No hay test del fix de Enter: no existen aserciones sobre `keydown`, `Enter`, `requestSubmit`, `submitBtn` ni `dispatchEvent`; solo la nota manual en `docs/audit/implementacion-p1-telemetria-browse.md:181`.
6. Los tests de telemetría usan un gateway falso con total fijo (`total => 7`), por lo que un cambio de ranking no los detectaría.

**Propuesta de cobertura futura (diseño, sin implementar):**

- Tests unitarios puros del normalizador/tokenizador con los cinco casos clave, `sin/con/no`, acentos, mayúsculas, puntuación y códigos.
- Tests estáticos en `tests/run.php` que comprueben que la rama de código exacto y el orden `score DESC, length(term) ASC, term ASC` siguen presentes.
- Test de integración aislado contra `origen_codes_test_browse_p1` con fixtures mínimas, ejecutando `EXPLAIN (ANALYZE, BUFFERS)` y verificando conjuntos de resultados (no solo conteos).
- Test JS del flujo Enter → `requestSubmit` → fragmento `results`, si se incorpora un framework; mientras tanto, verificación manual en el entorno de prueba.

---

## 14. Plan por etapas

| Etapa | Acción | Ámbito | Estado |
| --- | --- | --- | --- |
| 0 | Auditoría de código, SQL, índices y tests; tanpa ejecución contra DB | Solo lectura | **Completada** (este documento). |
| 1 | Helper de normalización/tokenización; consulta original intacta | PHP, sin DB | Propuesta, **no implementada**. |
| 2 | AND de tokens + ranking por tokens; `similarity()` solo como desempate | PHP, sin migración | Propuesta, **no implementada**. |
| 3 | `EXPLAIN (ANALYZE, BUFFERS)` de los casos clave y de términos frecuentes | Solo `origen_codes_test_browse_p1` | Propuesta, **no ejecutada**. |
| 4 | Índices funcionales/FTS condicionados a la medición | SQL aditivo en prueba | Propuesta condicional, **no ejecutada**. |
| 5 | Pruebas funcionales, códigos exactos, filtros, paginación y telemetría P1 | Prueba aislada | Propuesta, **no ejecutada**. |
| 6 | Aprobación explícita y despliegue controlado | Requiere decisión del usuario | **Pendiente**. |
| 7 | Rollback: revertir PHP y, si aplica, `DROP INDEX CONCURRENTLY` solo de índices nuevos | Controlado | Plan de contingencia. |

Ninguna etapa posterior a la 0 se ha iniciado. La decisión de avanzar se toma después de revisar esta auditoría.

---

## 15. Riesgos y mitigaciones

| Riesgo | Impacto | Mitigación |
| --- | --- | --- |
| Regresión de búsqueda por código exacto (`find()`, CIE-10, LOINC, DENTAR) | Fallos en navegación a fichas y pérdida de `score = 1.0` | Derivar a la rama `byKey` antes de tokenizar; tests estáticos y funcionales de código exacto. |
| Cambio de `total`, `pages` o `has_more` por doble filtrado | Paginación incoherente | Aplicar el mismo predicado en `countRows()` y en la consulta de página; conservar `limit + 1`. |
| Pérdida de recall por AND estricto con sinónimos | Resultados clínicos válidos desaparecen | Aplicar AND también sobre sinónimos/terminologías alternas; no usar stemming. |
| Colisiones por plegado (`año`/`ano`, `si`/`sí`) | Relevancia incorrecta | Plegar solo para recuperar; conservar el texto original para igualdad y frase. |
| Eliminación accidental de `sin`/`con`/`no` | Cambio de significado clínico | Sin stopwords; prohibir el diccionario `spanish`; test explícito de estos tokens. |
| Secuencial en LOINC o `os_catalog` | `statement_timeout` de 3 s y `error_query` | Mantener conjuntos conductores; medir con EXPLAIN en prueba; índices solo si se justifican. |
| Duplicados por `UNION ALL` o por la fusión de lotes | Resultados repetidos | No cambiar la lógica de `buildUnion()`; conservar el `usort()` actual. |
| Caché TTL 60 s devolviendo respuestas previas | Validación engañosa | Invalidar caché en la ventana de prueba o esperar el expiración; no cambiar la clave. |
| Telemetría P1 alterada | Pérdida de evidencia ya aprobada | No tocar esquema, eventos ni `BrowseTelemetryRepository.php`; solo cambia `result_count` por el nuevo conjunto. |
| Permisos de `origen_med` ampliados por error | Riesgo de seguridad | No modificar GRANTs; la consulta nueva usa las mismas tablas y columnas. |
| Índices inválidos preexistentes (D-24/D-34) | Fallo de migración futura | Verificar `pg_index.indisvalid/indisready` antes de crear cualquier índice; nunca borrar índices existentes. |
| Definiciones duplicadas de `nomencladores_argentina`/`vademecum_comercial` | Aplicar el índice a una copia obsoleta | Resolver contra `to_regclass` del esquema vigente en la base de prueba. |

---

## 16. Archivos a modificar (propuestos, sin ejecutar)

| Archivo | Cambio previsto | Momento |
| --- | --- | --- |
| `portal/Repositories/CatalogRepository.php` | Normalización/tokenización, predicado AND por token, ajuste de `score`, posible helper privado. Conservar `buildUnion()`, `byKey`, chunking y `hydrateAll()`. | Etapas 1-2 |
| `portal/Services/CatalogSearchQuery.php` (**nuevo, opcional**) | Centralizar `normalize`, `tokens`, `escapeLike` y detección de código para evitar duplicación. | Etapa 1 |
| `portal/Services/BrowseService.php` | **Preferiblemente sin cambios.** Solo si la validación exige ajustar la clave de caché o el `result_count` de telemetría. | Solo si es necesario |
| `tests/run.php` | Añadir aserciones estáticas de contrato y del helper; no debilitar las existentes. | Etapa 5 |
| `tests/browse_search_multiterm.php` (**nuevo, propuesto**) | Casos unitarios de normalización/tokenización y, si se habilita DB de prueba, integración aislada. | Etapas 3-5 |
| `sql/...` (nombre a definir) | Solo si EXPLAIN lo justifica: índices funcionales `f_unaccent` o expresiones `to_tsvector('simple', ...)`; `CREATE INDEX CONCURRENTLY`, aditivo e idempotente. | Etapa 4 condicional |
| `docs/audit/implementacion-p1-telemetria-browse.md` | Registrar, si procede, que el cambio de ranking no alteró la telemetría P1. | Etapa 5 |

**No se modificarán:** `portal/Controllers/BrowseController.php`, `portal/Services/BrowseCatalogGateway.php`, `portal/Services/PortalBrowseCatalogGateway.php`, `portal/Repositories/BrowseTelemetryRepository.php`, `portal/Services/BrowseTelemetry*.php`, `web/assets/js/browse-explorer.js`, `web/assets/js` en general, `.env`, permisos de `origen_med`, ni ningún archivo del VPS.

**En esta auditoría no se ha modificado ninguno de los archivos anteriores.** El único archivo creado es este documento.

---

## 17. Criterios de aceptación

1. En la base de prueba `origen_codes_test_browse_p1`, con el mismo conjunto de filtros y dominios:
   - `corneal` sigue devolviendo los resultados que devuelve hoy.
   - `leucoma corneal` y `corneal leucoma` devuelven el mismo conjunto de resultados (el orden por relevancia puede diferir; el conjunto no).
   - `nervio optico` y `optico nervio` encuentran «Nervio óptico».
   - `extraccion tercer molar` y `molar tercer extraccion` encuentran el mismo ítem.
2. La búsqueda por código exacto conserva su precedencia y `match_type = 'exact'` para claves de `find()` y códigos normalizados.
3. Los filtros `family/type/category/status/version/validity`, `domain` y `catalog` siguen restringiendo igual que antes; «Todos» sigue significando ausencia de filtro.
4. Paginación y fragmentos AJAX quedan intactos: `limit`, `page`, `offset <= 5000`, `pages`, `has_more`, `fragment=results`, y el Enter en el campo `q` continúa disparando el submit del formulario.
5. La forma normalizada nunca se filtra en la visualización, la clave de caché ni la telemetría; la consulta original se conserva.
6. `php -l` sobre los archivos PHP tocados, `php tests/run.php` y `php tests/browse_telemetry.php` terminan en verde, con los 22 casos P1 y las comprobaciones previas sin regresión.
7. `EXPLAIN (ANALYZE, BUFFERS)` **solo en prueba** muestra que las consultas de texto usan los índices GIN disponibles y no escaneos secuenciales completos en `loinc`/`os_catalog`; se documentan únicamente las cifras realmente medidas.
8. La telemetría P1 conserva eventos, campos, fail-open y privacidad; `browse.search_executed` sigue sin incluir `q` libre y `cache_hit` mantiene su significado.
9. No se ejecuta nada en producción, no se modifican GRANTs, no se despliega sin aprobación y no se crean commits ni push como parte de esta auditoría.
10. Si se decide no avanzar, el repositorio queda exactamente como estaba salvo por este documento.

---

**Cierre:** la causa del fallo es la búsqueda por subcadena contigua y sensible a acentos, no la falta de índices. La mejora es viable sin cambiar el contrato HTTP ni la telemetría P1, pero debe decidirse e implementarse en una fase posterior, con medición previa en el entorno de prueba antes de proponer cualquier índice nuevo.
