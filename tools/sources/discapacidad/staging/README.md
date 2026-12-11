# Staging CIF 2001 / CIF-CY / CIF-AR

Genera los CSV intermedios para importar los catálogos CIF al motor
`os_catalog*`. **No toca PostgreSQL, no ejecuta DDL y no valida contenido.**

## Ejecución

```bash
# Bases internacionales
python tools/sources/discapacidad/staging/build_staging.py

# Selección argentina (requiere los CSV anteriores)
python tools/sources/discapacidad/staging/build_staging_ar.py

# Planillas de cotejo visual (requiere los CSV anteriores)
python tools/sources/discapacidad/staging/build_review_sheet.py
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
| `review_cif_ar.csv` | `build_review_sheet.py` | 182 candidatos con página argentina y página de definición en la base |
| `review_cif_ar_rubrics.csv` | `build_review_sheet.py` | 24 rúbricas argentinas de las pp. 1–9: métodos de evaluación y calibración 0–4 |
| `review_cif_cy_chapters.csv` | `build_review_sheet.py` | 30 capítulos de CIF-CY que el staging no crea |
| `review_guide.md` | `build_review_sheet.py` | guía paso a paso del cotejo visual |

Dependencias: Python 3 y, para las bases internacionales, `pypdfium2`.

## Estado de la fuente argentina

`CIF-AR/disp648.pdf` es un PDF de 37 páginas al que se le agregó una capa de
texto (OCR). El staging y las planillas se generaron contra la versión anterior
del archivo, así que hoy hay un desfase de hash:

| Archivo | SHA-256 |
|---|---|
| `disp648.pdf` actual | `df86fe1db00c288ae68d97306c47f7472c9a588e1ab93a2c5777aa4013554d26` |
| `staging_cif_ar.csv` (vigente) | `44d140e8991190c442218079da7f13bd1ce57c5c8c11bbaa1cc4449ea6a1a82f` |

La paginación no cambió (37 páginas; pp. 1–17 con la misma numeración), pero el
hash queda desfasado a propósito hasta re-extraer y re-conciliar contra el PDF
nuevo. La capa de texto sirve para ubicar páginas y códigos; no se usa para
transcribir contenido clínico.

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

## Cotejo visual

`build_review_sheet.py` separa dos páginas que el staging original mezclaba:

- `base_outline_page`: primera aparición del código en el índice de segundo nivel
  (CIF 2001, p. 41–52; CIF-CY, p. 60–71). No sirve para validar la definición.
- `base_definition_page`: primera aparición en la sección de definiciones
  (CIF 2001 desde p. 53; CIF-CY desde p. 74). Es la página que hay que mirar.

Para CIF 2001 el índice se busca por `source_label` porque la edición española
rotula distinto los 5 códigos renumerados. Para CIF-CY, 12 candidatos argentinos
caían en el índice; la planilla ahora indica su definición (por ejemplo `b163`
p. 85 y `d250` p. 173).

La planilla `review_cif_cy_chapters.csv` lista los 30 capítulos que el PDF
imprime como “Chapter N …”, sin código. No se agregan al staging todavía: la
planilla solo registra código propuesto, título inglés, página del índice y
página de la primera definición del capítulo.

### Columnas de la planilla de cotejo

`review_cif_ar.csv` mezcla columnas generadas y columnas de revisión:

- Generadas (no editar): `catalog`, `permanent_code`, `source_label`,
  `reconciliation_status`, `base_*`, `preferred_term`, `ar_*`,
  `check_focus`, `suggested_*` y `notes`.
- De revisión: `decision` (`confirm`, `correct`, `reject`, `pending`),
  `reviewed_term`, `reviewed_context`, `age_group`, `reviewed_by`,
  `reviewed_at` y `review_notes`.

`ar_context` es el texto crudo del OCR y puede venir cortado, mezclado con una
lista de códigos o reducido al código. No se edita: la corrección va en
`reviewed_context`, que conserva el texto exacto del PDF sin perder la evidencia
OCR original.

`build_review_sheet.py` conserva las columnas de revisión si la planilla ya
existe: se puede regenerar sin perder el trabajo hecho. Las columnas generadas
se reconstruyen desde los PDF y el staging.

`review_cif_cy_chapters.csv` tiene las mismas columnas de revisión
(`decision`, `review_notes`) y también las conserva.

### Rúbricas argentinas (pp. 1–9)

`review_cif_ar_rubrics.csv` es una planilla aparte de 24 filas. No decide qué
códigos seleccionó Argentina (`review_cif_ar.csv`): transcribe **cómo los
califica** la Disposición 648/2015.

Hay dos bloques que no se mezclan:

- **pp. 2–4, métodos de evaluación.** Se completa `evaluation_method` con el
  texto literal (WISC-IV, Vineland II, PANSS, etc.) y, si el PDF separa
  niños/adultos, se conserva esa distinción en la misma celda o en
  `review_notes`. No se llenan los niveles 0–4.
- **pp. 5–9, cuadro de calibración del calificador.** Se transcriben los
  descriptores literales de las columnas 0–4 en `ar_qualifier_0` …
  `ar_qualifier_4`. Si la fila imprime 8/9, se completan `ar_qualifier_8` y
  `ar_qualifier_9`; si no, quedan vacíos.

La p. 4 trae la escala genérica CIF-OMS (`0` 0–4 %, `1` 5–24 %, `2` 25–49 %,
`3` 50–95 %, `4` 96–100 %, `8` no especificada, `9` no aplicable). El cuadro
argentino usa los mismos números pero con descriptores propios; en varias filas
el nivel 4 se llama “profunda” en lugar de “completa”. Esa diferencia se
conserva en el texto literal y, si importa, se anota en `review_notes`.

Varios códigos aparecen en los dos bloques. La fila de rúbrica apunta a la
página de calibración cuando existe y deja el método en `notes`; `s110` es la
excepción porque su aparición en la p. 9 es un método (TAC/RM), no una escala.

El cotejo visual recuperó dos escalas que el OCR había perdido: `b134`
(Funciones del sueño, p. 6, impresa como “34”) y `b167` (Funciones mentales del
lenguaje, p. 9, impresa como “67”). Con eso quedan 17 filas de severidad y 7 de
método.

Columnas de revisión que se conservan: `rubric_kind`, `qualifier_construct`,
`ar_qualifier_0` … `ar_qualifier_4`, `ar_qualifier_8`, `ar_qualifier_9`,
`evaluation_method`, `reviewed_label`, `decision`, `reviewed_by`,
`reviewed_at` y `review_notes`. El resto se reconstruye desde el staging.

No se transcribe desde el OCR: el OCR aplana las columnas y confunde rótulos
(por ejemplo `b114` puede aparecer como `bii4`). Tampoco se convierten estos
descriptores en reglas clínicas ejecutables ni se importan automáticamente.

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

## Resultado actual (2026-12-10)

- CIF 2001: 1450 filas, 1450 códigos únicos, 25 renumerados, 30 capítulos con
  página inferida, 0 códigos sin página, 0 padres ausentes, 211 códigos de
  bloque no presentes en la fuente. `s7301` se ubica por posición (p. 132).
- CIF-CY: 1655 filas, 1655 códigos únicos, 1655 títulos sin traducir, 30 padres
  de capítulo ausentes del staging.
- CIF-AR: 182 filas (126 CIF 2001, 5 renumeradas, 50 CIF-CY, 1 bloqueada),
  181 con término sugerido, 182 con edad pendiente.
- CIE-10: 65 filas, todas bloqueadas.
- Rúbricas argentinas: 24 filas (17 escalas 0–4 y 7 métodos); 24 con
  transcripción preliminar desde el texto provisto por el revisor, pendientes
  de cotejo visual y firma.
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
- `d2605` resuelto como error de OCR o errata: el revisor confirmó el 2026-12-11
  que el código correcto es `d2305` (“Dirigir el propio tiempo”). Se conserva
  `source_label=d2605` como rótulo fuente y el mapeo a `d2305`; falta firmar
  `reviewed_by`/`reviewed_at` y aplicar la decisión al staging.
- La edad de los códigos `d` y las categorías argentinas se toman de la tabla
  original; el staging no las interpreta.
- El staging no reemplaza la revisión normativa de Luis A. Uriarte ni la
  validación clínica.
