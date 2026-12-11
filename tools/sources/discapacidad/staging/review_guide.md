# Guía de cotejo visual

Generada por `build_review_sheet.py`. No reemplaza la revisión profesional.

## 1. Los 182 candidatos argentinos

Planilla: `review_cif_ar.csv` (una fila por candidato).

Para cada fila:
1. Abrir `CIF-AR/disp648.pdf` en `ar_content_page` (la última página del campo
   `pages`; si hay dos, la primera suele ser el índice).
2. Verificar que el código impreso sea el de `permanent_code`. El OCR puede
   confundir `b/6`, `s/5`, `d/cl`, `0/8`. Si el PDF imprime otra cosa,
   anotarlo en `review_notes` (rótulo impreso) y usar `decision=correct`.
3. Verificar que el término argentino coincida con `preferred_term`. Si la
   redacción difiere, copiar la frase exacta del PDF en `reviewed_term`.
4. Revisar `ar_context`. Es el texto que el OCR tomó alrededor del código:
   puede venir cortado, mezclado con una lista de códigos (`*d2304; *d2305;
   *d2306`) o ser solo el código. Si no sirve para identificar el ítem,
   escribir en `reviewed_context` el texto impreso exacto del PDF. No editar
   `ar_context`: es la evidencia OCR y se regenera.
5. Anotar en `age_group` la columna etaria donde aparece (0–5, 6–12, 13–18,
   adultos). Si no es tabla etaria, dejar vacío y decirlo en `review_notes`.
6. Abrir el PDF base en `base_pdf`, página `base_definition_page`, y confirmar
   que el término y la definición correspondan. `base_outline_page` es solo el
   índice de segundo nivel; no alcanza para validar.
7. Completar `decision` y `review_notes`; firmar con `reviewed_by` y
   `reviewed_at`. Valores de `decision`:
   - `confirm`: el código y el término impresos son correctos.
   - `correct`: hay error de OCR o de mapeo; usar `suggested_code` (o el
     código que indiques) y `reviewed_term`.
   - `reject`: el ítem no corresponde a la CIF o no aplica a Argentina.
   - `pending`: todavía no se cotejó (dejar el resto vacío).

No editar `notes`, `check_focus`, `source_label`, `ar_context` ni las
páginas: son columnas generadas y se reconstruyen en cada corrida. Todo lo
que escribas en `decision`, `reviewed_term`, `reviewed_context`, `age_group`,
`reviewed_by`, `reviewed_at` y `review_notes` se conserva al volver a generar
la planilla.

Prioridad sugerida:
1. `d2605` (resuelto como `d2305`; falta la firma).
2. Los 5 renumerados: `b117`, `b147`, `b167`, `d170`, `d177`.
3. Los 50 de CIF-CY (sobre todo los 12 que el staging manda al índice:
   `b163`, `d131`, `d132`, `d133`, `d134`, `d137`, `d161`, `d250`, `d571`,
   `d816`, `d835`, `d880`).
4. Los 126 de CIF 2001 restantes.

Atajos de los casos especiales:

Renumerados (la edición española usa otro rótulo):

| Oficial | Rótulo ES | Página AR | Definición 2001 | Término |
|---|---|---:|---:|---|
| `b117` | `b118` | 5 | 58 | Funciones intelectuales |
| `b147` | `b148` | 7 | 63 | Funciones psicomotoras |
| `b167` | `b168` | 3 | 67 | Funciones mentales del lenguaje |
| `d170` | `d169` | 11 | 141 | Escribir |
| `d177` | `d178` | 11 | 142 | Tomar decisiones |

Candidatos CIF-CY que el staging mandaba al índice:

| Código | Página AR | Índice CY | Definición CY | Término |
|---|---:|---:|---:|---|
| `b163` | 8 | 60 | 85 | Basic cognitive functions |
| `d131` | 11 | 66 | 161 | Learning through actions with objects |
| `d132` | 11 | 66 | 161 | Acquiring information |
| `d133` | 11 | 66 | 161 | Acquiring language |
| `d134` | 11 | 66 | 162 | Acquiring additional language |
| `d137` | 11 | 66 | 162 | Acquiring concepts |
| `d161` | 11 | 66 | 165 | Directing attention |
| `d250` | 12 | 66 | 173 | Managing one’s own behaviour |
| `d571` | 13 | 68 | 195 | Looking after one’s safety |
| `d816` | 14 | 69 | 209 | Preschool life and related activities |
| `d835` | 14 | 69 | 211 | School life and related activities |
| `d880` | 14 | 69 | 213 | Engagement in play |

Distribución por página argentina (página de contenido):

| Página | Candidatos |
|---|---:|
| 2 | 3 |
| 3 | 2 |
| 4 | 3 |
| 5 | 4 |
| 6 | 3 |
| 7 | 3 |
| 8 | 3 |
| 9 | 3 |
| 11 | 38 |
| 12 | 29 |
| 13 | 31 |
| 14 | 29 |
| 16 | 20 |
| 17 | 11 |

## 2. d2605 / d2305

Abrir `disp648.pdf` p. 12, capítulo 2 (“Tareas y demandas generales”), en la
zona donde el OCR leyó:

```
*d2304 Dirigir cambios en la rutina diaria
*d2605 Dirigir el propio tiempo
```

Comparar con `CIF-CY/icf-cy_2007_en.pdf` p. 172:

```
d 2304 Managing changes in daily routine
d 2305 Managing one's time
d 2306 Adapting to time demands
```

El título “Dirigir el propio tiempo” corresponde a `d2305`. `d2605` no existe
en CIF 2001 ni en CIF-CY. Antes de corregir hay que confirmar visualmente si el
PDF argentino imprime `d2605` o `d2305` y si el título es exactamente “Dirigir
el propio tiempo”. Si se confirma, registrar la corrección como error de OCR,
conservar `source_label=d2605` y mapear a `d2305`; no borrar el original. En la
planilla: `decision=correct`, `suggested_code=d2305` (ya viene cargado),
`reviewed_term=Dirigir el propio tiempo` y la observación en `review_notes`.

Estado: el revisor confirmó el 2026-12-11 que el código correcto es `d2305`;
la planilla ya tiene `decision=correct`, `suggested_code=d2305` y
`reviewed_term=Dirigir el propio tiempo`. Falta firmar `reviewed_by` y
`reviewed_at`, y aplicar la decisión al staging en una corrida aparte.

## 3. Capítulos de CIF-CY

Planilla: `review_cif_cy_chapters.csv` (30 filas).

El PDF de CIF-CY imprime los capítulos como “Chapter 1 Mental functions”, sin
código. Por eso el staging tiene 1655 ítems pero 30 padres
(`b1`–`b8`, `s1`–`s8`, `d1`–`d9`, `e1`–`e5`) en `missing_in_staging`.

Para cada fila:
1. Abrir `icf-cy_2007_en.pdf` en `overview_page` (p. 60–71) y confirmar el
   título en inglés.
2. Abrir `first_child_definition_page` para ver el comienzo de las definiciones
   del capítulo.
3. Decidir si se agrega el capítulo al staging como ítem de nivel 1
   (`level=1`, `parent_code` vacío, `language=en`,
   `term_status=raw_en_untranslated`). Con los 30 capítulos, los padres dejan
   de faltar; sin ellos, el import debe tolerar la ausencia.

No traducir los títulos al español sin revisión: quedan como texto crudo del
PDF hasta que se autorice la traducción.

| Código | Página | Primera definición | Título en el PDF |
|---|---:|---:|---|
| `b1` | 60 | 75 | Mental functions |
| `b2` | 60 | 84 | Sensory functions and pain |
| `b3` | 61 | 100 | Voice and speech functions |
| `b4` | 61 | 103 | Functions of the cardiovascular, haematological, immunological and respiratory systems |
| `b5` | 62 | 110 | Functions of the digestive, metabolic and endocrine systems |
| `b6` | 62 | 118 | Genitourinary and reproductive functions |
| `b7` | 62 | 123 | Neuromusculoskeletal and movement-related functions |
| `b8` | 63 | 133 | Functions of the skin and related structures |
| `d1` | 66 | 160 | Learning and applying knowledge |
| `d2` | 66 | 169 | General tasks and demands |
| `d3` | 67 | 174 | Communication |
| `d4` | 67 | 179 | Mobility |
| `d5` | 68 | 190 | Self-care |
| `d6` | 68 | 196 | Domestic life |
| `d7` | 68 | 202 | Interpersonal interactions and relationships |
| `d8` | 69 | 208 | Major life areas |
| `d9` | 69 | 215 | Community, social and civic life |
| `e1` | 70 | 220 | Products and technology |
| `e2` | 70 | 229 | Natural environment and human-made changes to environment |
| `e3` | 70 | 234 | Support and relationships |
| `e4` | 71 | 236 | Attitudes |
| `e5` | 71 | 238 | Services, systems and policies |
| `s1` | 64 | 138 | Structures of the nervous system |
| `s2` | 64 | 140 | The eye, ear and related structures |
| `s3` | 64 | 142 | Structures involved in voice and speech |
| `s4` | 64 | 144 | Structures of the cardiovascular, immunological and respiratory systems |
| `s5` | 64 | 146 | Structures related to the digestive, metabolic and endocrine systems |
| `s6` | 65 | 148 | Structures related to the genitourinary and reproductive systems |
| `s7` | 65 | 150 | Structures related to movement |
| `s8` | 65 | 155 | Skin and related structures |

## 4. Rúbricas argentinas (pp. 1–9)

Planilla: `review_cif_ar_rubrics.csv` (24 filas, una por código de las
pp. 1–9). No reemplaza `review_cif_ar.csv`: esa planilla decide **qué
códigos** seleccionó Argentina; esta transcribe **cómo los califica**.

La versión actual de `disp648.pdf` incluye una capa de texto (OCR). Sirve
para ubicar páginas y códigos con el buscador, pero no es fuente de
transcripción: conserva errores (`bi1101`, `sue±o`, `PÚrdida`), omite
encabezados y aplana las columnas. Transcribir siempre desde la imagen
del PDF, no desde la capa de texto.

En `disp648.pdf` hay dos bloques que no deben mezclarse:

- **pp. 2–4, métodos de evaluación.** No son escalas de severidad. Se
  completa `evaluation_method` con el texto literal (WISC-IV, Vineland II,
  PANSS, etc.) y, si el PDF separa niños/adultos, se conserva esa
  distinción en la misma celda o en `review_notes`.
- **pp. 5–9, cuadro de calibración del calificador.** Tiene columnas 0–4
  con descriptores propios por dominio. Se transcriben en
  `ar_qualifier_0` … `ar_qualifier_4`.

Dos filas llegaron al staging solo como método porque el OCR perdió el
prefijo del código. El cotejo visual las recuperó como `severity_scale`:
`b134` (Funciones del sueño, p. 6, impresa como “34”) y `b167` (Funciones
mentales del lenguaje, p. 9, impresa como “67”).

La p. 4 trae además la **escala genérica CIF-OMS**: `0` sin deficiencia
(0–4 %), `1` leve (5–24 %), `2` moderada (25–49 %), `3` grave (50–95 %),
`4` completa (96–100 %), `8` no especificada y `9` no aplicable. Esa
escala es la referencia internacional; el cuadro de las pp. 5–9 es la
calibración argentina. En algunas filas argentinas el nivel 4 se llama
“profunda”, no “completa”: conservar el texto literal en
`ar_qualifier_4` y anotar la diferencia en `review_notes` si importa.

Para cada fila:
1. Abrir `disp648.pdf` en `ar_content_page`. Para las filas de severidad,
   esa página es el cuadro de calibración; `ar_pages` muestra también las
   páginas de métodos de evaluación relacionadas.
2. Confirmar `rubric_kind`: `severity_scale` o `evaluation_method`. Si el
   PDF muestra otra cosa, corregirlo y explicarlo en `review_notes`.
3. En severidad, copiar el descriptor literal de cada columna 0–4. Si una
   celda está vacía o dice “—”, dejarla vacía y anotarlo. Completar
   `ar_qualifier_8` y `ar_qualifier_9` solo si la fila los imprime; no
   inventarlos a partir de la escala genérica.
4. En métodos, copiar el método literal en `evaluation_method`; no llenar
   los niveles 0–4.
5. Copiar el rótulo impreso de la fila en `reviewed_label` si difiere de
   `preferred_term`. Completar `decision` (`confirm`, `correct`, `reject` o
   `pending`), firmar con `reviewed_by` y `reviewed_at`, y usar
   `review_notes` para dudas, celdas incompletas o diferencias con la
   escala genérica.

No convertir estos descriptores en reglas clínicas ejecutables ni
importarlos automáticamente: son evidencia documental para revisión
profesional. Tampoco copiar el texto del OCR: el OCR aplana las columnas y
confunde rótulos (por ejemplo `b114` puede aparecer como `bii4`).

| Código | Tipo tentativo | Página a mirar | Páginas OCR |
|---|---|---:|---|
| `b110` | severity_scale | 5 | 1, 5 |
| `b1101` | severity_scale | 5 | 5 |
| `b114` | severity_scale | 5 | 1, 5 |
| `b117` | severity_scale | 5 | 2, 5 |
| `b122` | severity_scale | 6 | 2, 6 |
| `b126` | evaluation_method | 2 | 2 |
| `b130` | evaluation_method | 2 | 2 |
| `b1304` | severity_scale | 6 | 6 |
| `b134` | severity_scale | 6 | 2, 6 |
| `b140` | severity_scale | 6 | 2, 6 |
| `b144` | severity_scale | 7 | 2, 7 |
| `b147` | severity_scale | 7 | 2, 7 |
| `b152` | severity_scale | 7 | 3, 7 |
| `b156` | severity_scale | 8 | 3, 8 |
| `b160` | severity_scale | 8 | 3, 8 |
| `b163` | severity_scale | 8 | 8 |
| `b164` | severity_scale | 9 | 3, 9 |
| `b167` | severity_scale | 9 | 3, 9 |
| `b172` | severity_scale | 9 | 3, 9 |
| `b176` | evaluation_method | 3 | 3 |
| `b180` | evaluation_method | 4 | 4 |
| `b7652` | evaluation_method | 4 | 4 |
| `b7653` | evaluation_method | 4 | 4 |
| `s110` | evaluation_method | 9 | 9 |

## 5. Cómo se aplica el resultado

No editar a mano `staging_cif_*.csv`: se regeneran. Completar
`review_cif_ar.csv`, `review_cif_ar_rubrics.csv` y
`review_cif_cy_chapters.csv`. Al volver a correr
`build_review_sheet.py`, las columnas de revisión se conservan y solo se
reconstruyen las columnas derivadas de los PDF.

La planilla es la fuente de verdad del cotejo, pero todavía no se vuelca
automáticamente al staging ni a PostgreSQL. Cuando termine la revisión, el
paso siguiente (a acordar) es aplicar las decisiones al staging en una
corrida aparte, con validación de duplicados y un `review_cif_ar.csv` de
respaldo, para que cada cambio quede trazable y ningún código se reescriba en
silencio. La importación a PostgreSQL sigue bloqueada hasta esa revisión y
hasta contar con autorización explícita.
