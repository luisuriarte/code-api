# Staging CIF 2001 / CIF-CY / CIF-AR

Genera los CSV intermedios para importar los catálogos CIF al motor
`os_catalog*`. **No toca PostgreSQL, no ejecuta DDL y no valida contenido.**

## Ejecución

```bash
# Bases internacionales
python tools/sources/discapacidad/staging/build_staging.py

# Selección argentina (requiere los CSV anteriores)
python tools/sources/discapacidad/staging/build_staging_ar.py
```

Salidas en esta misma carpeta:

| Archivo | Script | Contenido |
|---|---|---|
| `staging_cif_2001.csv` | `build_staging.py` | 1450 filas de la CIF 2001 en español, con código oficial y páginas del PDF |
| `staging_cif_cy.csv` | `build_staging.py` | 1655 filas de la CIF-CY 2007, con títulos en inglés sin traducir |
| `staging_summary.json` | `build_staging.py` | conteos, hashes de fuente y advertencias de las bases |
| `staging_cif_ar.csv` | `build_staging_ar.py` | 182 candidatos de la Disposición 648/2015 con término sugerido de la base |
| `staging_cie10_ar.csv` | `build_staging_ar.py` | 65 referencias CIE-10 candidatas, todas bloqueadas |
| `staging_ar_summary.json` | `build_staging_ar.py` | conteos, hashes y estado de la selección argentina |

Dependencias: Python 3 y, para las bases internacionales, `pypdfium2`.

## Entradas

| Fuente | Uso |
|---|---|
| `../CIF-OMS/cif_*.csv` | contenido de la CIF 2001 en español |
| `../CIF-OMS/e74e4-cif_2001.pdf` | página física de cada código |
| `../CIF-CY/icf-cy_2007_en.pdf` | códigos, títulos y páginas de la CIF-CY |
| `../CIF-AR/cif_ar_extraction/cif_numbering_spanish_to_official.csv` | renumeración española→oficial |
| `../CIF-AR/cif_ar_extraction/ar_code_reconciliation.csv` | cotejo de los 182 candidatos argentinos |
| `../CIF-AR/cif_ar_extraction/cie10_code_unique_candidates.csv` | 65 candidatos CIE-10 |
| `../CIF-AR/disp648.pdf` | norma argentina y hash de trazabilidad |

## Reglas aplicadas

1. **Código canónico oficial.** La fila `b118` de la fuente española se emite
   como `b117`; el rótulo original queda en `source_label` y la renumeración en
   `notes`.
2. **Sin reescritura de la fuente.** Los CSV de `CIF-OMS` no se modifican.
3. **Página física.** `source_page` es la página 1-based del PDF, no la impresa.
   Para los 30 códigos de capítulo (`b1`, `s1`, …) se infiere la página del
   primer hijo y se marca `page_source=chapter_inferred`. Cuando el PDF omite
   el código impreso, la página se asigna por posición y se marca
   `page_source=positional_override` (hoy solo `s7301`, p. 132, entre `s7300` y
   `s73010`).
4. **Jerarquía declarada, no inventada.** `parent_code` sale de `codigo_padre`
   (canonicalizado). La fuente española omite los códigos de bloque de nivel 2
   (`b11`, `b12`, …): se registran como `intermediate_codes_missing` y no se
   sintetizan.
5. **Niveles.** `level` es la profundidad por dígitos (1 capítulo, 2 bloque,
   3 categoría, 4 subcategoría, 5 quinto nivel). `source_level` conserva el
   valor declarado por el CSV, que usa otra convención.
6. **CIF-CY cruda.** Los títulos están en inglés y sin traducir
   (`term_status=raw_en_untranslated`); no se ofrecen como contenido final.
   La CIF-CY tampoco trae filas de capítulo en el PDF, por eso 30 ítems de
   nivel 2 apuntan a un padre `missing_in_staging`.
7. **Selección argentina sin inventar.** `staging_cif_ar.csv` solo replica los
   182 candidatos del cotejo; el término se toma de la base internacional y
   queda como sugerencia (`term_status`). No se asigna edad, no se traducen
   títulos CIF-CY y no se corrige `d2605`.
8. **CIE-10 bloqueada.** Las 65 referencias quedan `import_status=blocked`:
   son candidatas de la norma, no equivalencias automáticas.
9. **Todo pendiente.** Cada fila queda `review_status=pending`, con
   `reviewed_by` y `reviewed_at` vacíos para completar en el cotejo visual.

## Columnas

### Bases internacionales (`staging_cif_2001.csv`, `staging_cif_cy.csv`)

| Columna | Significado |
|---|---|
| `catalog` / `release` | `cif-2001` (`2001-es`) o `cif-cy` (`2007-en`) |
| `permanent_code` | código oficial canónico |
| `source_label` | código tal como aparece en la fuente |
| `level` / `source_level` | profundidad CIF / nivel declarado por la fuente |
| `parent_code` / `parent_status` | padre canónico y si está presente (`present`, `root`, `missing_in_staging`) |
| `chapter` | dígito de capítulo |
| `language` | `es` para CIF 2001; `en` para CIF-CY |
| `preferred_term` | título de la fuente |
| `description` / `includes` / `excludes` | definición y notas de la CIF 2001 |
| `source_document` / `source_page` / `page_source` | PDF y página física |
| `source_sha256` | hash del PDF usado para la página |
| `content_source` / `content_sha256` | CSV o PDF del que sale el contenido |
| `term_status` | `source_es` o `raw_en_untranslated` |
| `review_status` | siempre `pending` en esta etapa |
| `notes` | renumeración, página inferida/faltante, saltos de nivel |

### Selección argentina (`staging_cif_ar.csv`)

| Columna | Significado |
|---|---|
| `catalog` / `release` | `cif-ar` / `disp648-2015` |
| `permanent_code` | código normalizado del candidato argentino |
| `source_label` | código tal como lo extrajo el OCR |
| `reconciliation_status` | `icf_2001`, `renumbered_spanish_csv`, `icf_cy` o `unresolved_ocr` |
| `base_catalog` / `base_code` | base internacional de la que se sugiere el término |
| `preferred_term` / `term_status` | término sugerido y su estado (`base_es_suggested`, `base_en_untranslated`, `missing`) |
| `age_group` / `age_status` | vacío y `pending_visual`: la edad se revisa contra la tabla original |
| `ar_pages` / `ar_context` | páginas y contexto OCR en `disp648.pdf` |
| `source_document` / `source_sha256` | norma y hash |
| `import_status` | `ready_for_review` o `blocked` (`d2605`) |
| `review_status` / `reviewed_by` / `reviewed_at` | control de revisión |
| `notes` | renumeración, alcance CIF-CY, edad pendiente |

## Resultado actual (2026-12-09)

- CIF 2001: 1450 filas, 1450 códigos únicos, 25 renumerados, 30 capítulos con
  página inferida, 0 códigos sin página, 0 padres ausentes, 211 códigos de
  bloque no presentes en la fuente. `s7301` se ubica por posición (p. 132).
- CIF-CY: 1655 filas, 1655 códigos únicos, 1655 títulos sin traducir, 30 padres
  de capítulo ausentes del staging.
- CIF-AR: 182 filas (126 CIF 2001, 5 renumeradas, 50 CIF-CY, 1 bloqueada),
  181 con término sugerido, 182 con edad pendiente.
- CIE-10: 65 filas, todas bloqueadas.
- Los tres CSV son deterministas: dos ejecuciones producen el mismo hash.
- Hashes de todas las fuentes en `staging_summary.json` y
  `staging_ar_summary.json`.

## Limitaciones

- No se cotejó visualmente cada página: la página es la primera aparición del
  código como encabezado (o mención), no una verificación de definición.
- Los títulos de CIF-CY son la línea del encabezado del PDF; pueden requerir
  revisión y traducción.
- `s7301` no aparece con su código en el texto del PDF español; la página 132 se
  asignó por posición entre `s7300` y `s73010` y así quedó marcada en `notes`.
- `d2605` sigue sin resolver: el candidato probable es `d2305`, pero no se
  corrige automáticamente.
- La edad de los códigos `d` y las categorías argentinas se toman de la tabla
  original; el staging no las interpreta.
- El staging no reemplaza la revisión normativa de Luis A. Uriarte ni la
  validación clínica.
