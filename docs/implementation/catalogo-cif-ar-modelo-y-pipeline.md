# Catálogo CIF-AR — modelo propuesto y pipeline de importación

Fecha: 2026-12-09
Estado: diseño con decisiones 1–5 resueltas; staging 2001/CY/AR generado y
**sin validar**; migración `domain_type` redactada pero **no ejecutada**, sin
carga de datos. No reemplaza la revisión normativa ni la validación profesional.
Antecedentes:
- `tools/sources/discapacidad/CIF-AR/cif_ar_extraction/README.md`
- `tools/sources/discapacidad/CIF-AR/cif_ar_extraction/reconciliation_icf2001_icfcy.md`

Decisiones registradas (2026-12-09):
1. Norma: **Disposición 648/2015** del ex Servicio Nacional de Rehabilitación;
   anexo dictado el 27/07/2015 y publicado en el Boletín Oficial el 31/07/2015.
2. Numeración: mapear español→oficial en el pipeline, sin modificar los CSV de
   `CIF-OMS`.
3. Aplicabilidad etaria: texto en `clinical_criteria`, sin tabla nueva.
4. `domain_type`: migrar el `CHECK` para agregar `functioning`.
5. Revisión normativa/profesional: **Luis A. Uriarte (Origen Salud)**.

## 1. Objetivo

Construir el catálogo argentino de funcionamiento y discapacidad a partir de la
normativa `disp648.pdf`, sin copiar el PDF y sin inventar códigos:

1. reutilizar la **CIF 2001** y la **CIF-CY 2007** como bases internacionales
   versionadas;
2. agregar una **capa argentina** que selecciona categorías, criterios de CUD,
   calificadores y referencias CIE-10;
3. mantener trazabilidad de fuente, página y estado de revisión en cada fila.

No es objetivo de esta etapa cargar datos, definir reglas clínicas ejecutables ni
reemplazar el catálogo ANDIS de prestaciones
(`sql/06_nomencladores/nomencladores_argentina.sql`), que es otra cosa.

## 2. Insumos y estado

| Insumo | Contenido | Estado |
|---|---|---|
| `CIF-OMS/cif_*.csv` | CIF 2001 en español, 1450 filas | estructura validada; numeración española distinta de la oficial en 5 códigos |
| `CIF-OMS/icf_2001_en.pdf` | CIF 2001 oficial en inglés | referencia de códigos (1424) |
| `CIF-CY/icf-cy_2007_en.pdf` | CIF-CY 2007 oficial en inglés | referencia de códigos (1655); faltan títulos en español |
| `disp648.pdf` + OCR | normativa argentina | 182 candidatos CIF, 100 % `pending` |
| `cif_numbering_spanish_to_official.csv` | mapeo explícito español→oficial (25 códigos) | fuente única del pipeline |
| `staging/staging_cif_2001.csv` | 1450 filas CIF 2001 con código oficial y página | generado, `pending` |
| `staging/staging_cif_cy.csv` | 1655 filas CIF-CY con título inglés y página | generado, `pending` |
| `staging/staging_cif_ar.csv` | 182 candidatos argentinos con término sugerido | generado, `pending`; 1 bloqueado |
| `staging/staging_cie10_ar.csv` | 65 referencias CIE-10 candidatas | generado, todas `blocked` |
| `staging/review_cif_ar.csv` | 182 candidatos con página argentina y página de definición base | generado, `pending` |
| `staging/review_cif_ar_rubrics.csv` | 24 rúbricas argentinas (métodos de evaluación y calibración 0–4) | generado, `pending` |
| `staging/review_cif_cy_chapters.csv` | 30 capítulos de CIF-CY sin código impreso | generado, `pending` |
| `ar_code_reconciliation.csv` | cotejo automático | 126 CIF 2001 + 5 renumerados + 50 CIF-CY + 1 sin resolver |

El cotejo automático es un filtro de existencia, no una validación de contexto ni
de criterio clínico.

`disp648.pdf` fue reemplazado por una versión de 37 páginas con capa de texto
(OCR). El staging sigue apuntando al hash anterior (`44d140e8…`); la paginación
no cambió, y el hash se actualizará recién cuando se re-extraiga y reconcilie
contra el PDF nuevo (`df86fe1d…`). La capa de texto se usa para navegar, no para
transcribir descriptores clínicos.

## 3. Modelo propuesto

Se reutiliza el motor existente (`sql/02_catalogs/origen_catalog_engine.sql`):
`os_catalog`, `os_catalog_release`, `os_catalog_category`, `os_catalog_item`,
`os_catalog_item_version`, `os_catalog_term`, `os_catalog_identifier` y
`os_concept_mapping`.

### 3.1 Catálogos

| `code` | Rol | Contenido | Release inicial |
|---|---|---|---|
| `cif` | family | marca paraguas; no publica ítems | — |
| `cif-2001` | catalog | CIF 2001 completa (1450 códigos) | `2001-es` |
| `cif-cy` | catalog | CIF-CY 2007 (1655 códigos) | `2007-en` (draft) |
| `cif-ar` | catalog | selección y capa normativa argentina | `disp648-2015` |

`domain_type`: los tres catálogos usan **`functioning`**. El valor no existe hoy
en el `CHECK`; la migración `sql/02_catalogs/cif_01_domain_functioning.sql`
queda redactada y **no ejecutada**. El portal todavía no tiene un dominio
navegable para `functioning`: publicar CIF en el portal es un paso posterior y
separado de esta migración.

Release `cif-ar`:

| Campo | Valor |
|---|---|
| `version_tag` | `disp648-2015` |
| `valid_from` | `2015-07-31` |
| `official_norm_reference` | `Disposición 648/2015 SNR — anexo dictado 27/07/2015, BO 31/07/2015` |
| `status` inicial | `review` hasta completar el cotejo visual |

### 3.2 Categorías

- `cif-2001`: capítulos (`b1`…`b8`, `s1`…`s8`, `d1`…`d9`, `e1`…`e5`) como
  `os_catalog_category`, con jerarquía por `parent_category_id`.
- `cif-cy`: mismos componentes, más las categorías adicionales de la CIF-CY.
- `cif-ar`: categorías normativas, no clínicas:
  - grupos etarios usados por la normativa (`0–5`, `6–12`, `13–18`, adultos);
  - bloques de criterios CUD;
  - escalas de calificadores;
  - referencias CIE-10.

### 3.3 Ítems e identificadores

Cada ítem de `cif-2001`/`cif-cy` usa el código oficial como `permanent_code`
(`b117`, `d2305`, `e1152`). Los rótulos alternativos no se pierden:

| `system_name` | `value` | Uso |
|---|---|---|
| `CIF-2001` | `b117` | código oficial |
| `CIF-2001-ES` | `b118` | rótulo de la edición española (solo cuando difiere) |
| `CIF-CY` | `d2305` | código de la CIF-CY |

Regla: **nunca** se renumera en silencio. El mapeo vive en
`cif_numbering_spanish_to_official.csv` (25 filas, con nivel y páginas del
inventario argentino) y lo consume `03_reconcile_ar_codes.py`; los CSV de
`CIF-OMS` no se modifican. La variante española queda como identificador
secundario `CIF-2001-ES` cuando corresponde.

Los ítems de `cif-ar` representan la selección normativa y se vinculan a la base
internacional con `os_concept_mapping`:

- `mapping_type = 'equivalent'` cuando el código es el mismo;
- `mapping_type = 'narrower'`/`'broader'` cuando la normativa usa una categoría
  más específica o más general;
- `relationship_role = 'observation_concept'`;
- `review_status = 'draft'` hasta revisión profesional.

### 3.4 Criterios, calificadores y CIE-10

- Criterios CUD (páginas 18–20): texto en
  `os_catalog_item_version.clinical_criteria`, con prefijo de fuente
  (`disp648 p.18`) y sin convertirlos en reglas ejecutables.
- Calificadores: no tienen representación estructurada en el motor actual. Hay
  que distinguir dos capas. La CIF-OMS define la escala genérica `0` (0–4 %),
  `1` (5–24 %), `2` (25–49 %), `3` (50–95 %), `4` (96–100 %), `8` y `9`. La
  Disposición 648/2015 trae, además, un cuadro argentino de calibración con
  descriptores propios por dominio en las pp. 5–9, y tablas de métodos de
  evaluación en las pp. 2–4. Ambas capas quedan como texto en
  `review_cif_ar_rubrics.csv`, separadas de la selección de códigos y nunca como
  dato calculado ni regla clínica ejecutable. El cotejo visual recuperó dos
  escalas que el OCR había perdido (`b134`, p. 6, y `b167`, p. 9): la planilla
  queda con 17 escalas y 7 métodos.
- CIE-10 (páginas 21–24): `os_concept_mapping` con
  `relationship_role = 'justifying_diagnosis'`, `mapping_type` explícito y
  `review_status = 'draft'`. No se cargan como equivalentes automáticos.
- Aplicabilidad etaria: `os_catalog_item_version` admite una sola
  `category_id`; un mismo código puede aparecer en varios grupos etarios. Por
  decisión del 2026-12-09, la edad va como texto en `clinical_criteria` (por
  ejemplo `Aplicabilidad: 6–12 años; fuente disp648 p.11`) y no se crea una
  tabla nueva. La categoría del ítem queda en el grupo etario principal.

## 4. Pipeline propuesto

```
PDF/CSV de origen
  → normalización (código canónico, sin perder rótulo fuente)
  → cotejo automático (03_reconcile_ar_codes.py, ya implementado)
  → revisión visual página por página (review_status: pending → reviewed)
  → staging CSV (sin FK, con página, fuente, revisor y fecha)
  → dry-run transaccional contra os_catalog*
  → validaciones
  → import idempotente por release
```

### 4.1 Etapas

1. **Normalizar**: aplicar el mapeo de
   `cif_numbering_spanish_to_official.csv` (`b118→b117`, etc.) solo en el
   pipeline, conservando el valor original como identificador secundario.
2. **Cotejar**: ejecutar `03_reconcile_ar_codes.py`; ningún código sin estado
   puede avanzar.
3. **Revisar**: cotejo visual de cada candidato contra la página OCR/PDF;
   completar `review_status`, revisor y fecha. `d2605` fue confirmado el
   2026-12-11 como error de OCR o errata: el código correcto es `d2305`
   (“Dirigir el propio tiempo”), conservando `source_label=d2605`; falta la
   firma y la aplicación al staging.
4. **Staging**: construido por `tools/sources/discapacidad/staging/build_staging.py`
   (bases 2001/CY) y `build_staging_ar.py` (selección argentina y CIE-10);
   claves deterministas (`catalog|release|permanent_code|language`), hashes de
   fuente y `review_status=pending`. No hay inserciones directas.
5. **Dry-run**: importar dentro de `BEGIN … ROLLBACK` y correr validaciones.
6. **Importar**: release en `draft`/`review`; recién pasa a `published` con
   aprobación explícita.

### 4.2 Validaciones mínimas

- 0 códigos sin fila en `ar_code_reconciliation.csv`.
- Conteos por componente iguales al resumen del cotejo (b/s/d/e).
- 0 ítems sin página de origen ni hash de documento.
- 0 mapeos CIE-10 con `review_status` distinto de `draft` en la primera carga.
- 0 códigos CIF-CY ofrecidos a población adulta sin advertencia de edad.
- Idempotencia: reejecutar el import no duplica ítems ni versiones.

## 5. Decisiones resueltas y próximos pasos

Las cinco decisiones que bloqueaban la importación quedaron resueltas
(2026-12-09):

| # | Decisión | Estado |
|---|---|---|
| 1 | Disposición 648/2015 SNR; anexo 27/07/2015, BO 31/07/2015 | resuelta |
| 2 | Mapear numeración en el pipeline; no tocar los CSV de `CIF-OMS` | resuelta |
| 3 | Edad en `clinical_criteria`; sin tabla nueva | resuelta |
| 4 | Migrar `domain_type` para agregar `functioning` | resuelta (migración redactada, no ejecutada) |
| 5 | Revisor: Luis A. Uriarte (Origen Salud) | resuelta |

Orden de implementación propuesto:

1. Aprobar y ejecutar `sql/02_catalogs/cif_01_domain_functioning.sql`.
2. Validar el staging ya generado (`staging_cif_2001.csv`, `staging_cif_cy.csv`)
   y resolver los 30 capítulos faltantes de CIF-CY. `s7301` ya quedó ubicado en
   la p. 132 por posición (marcado en `notes`).
3. Cotejo visual de los 182 candidatos argentinos (`staging_cif_ar.csv` y
   `review_cif_ar.csv`); completar `decision`, edad, revisor y fecha. La planilla
   distingue el índice de segundo nivel (`base_outline_page`) de la definición
   real (`base_definition_page`). Cuando `ar_context` viene cortado o mezclado
   por el OCR, el texto impreso se corrige en `reviewed_context` (no en
   `ar_context`). Las columnas de revisión se conservan al regenerarse. En
   paralelo, `review_cif_ar_rubrics.csv` transcribe las pp. 1–9: métodos de
   evaluación y descriptores argentinos 0–4 (con 8/9 solo si la fila los
   imprime). Las decisiones todavía no se vuelcan solas al staging: ese paso
   se hace aparte y con respaldo. Los 30 capítulos de CIF-CY quedan en
   `review_cif_cy_chapters.csv` para decidir si se agregan al staging.
4. Resolver `d2605` (`d2305` probable) contra la página original.
5. Generar el import de `cif-ar` en `review`, dry-run y validaciones.
6. Publicar `cif-2001` y `cif-ar`; dejar `cif-cy` en `draft` hasta traducir sus
   títulos al español.
7. Evaluar la publicación de CIF en el portal (dominio navegable nuevo).

## 6. Fuera de alcance

- No se ejecutó DDL ni migración: el archivo
  `sql/02_catalogs/cif_01_domain_functioning.sql` es un borrador.
- No se importó ningún dato a PostgreSQL.
- No se modificó el core de FreeScout ni el motor de catálogos.
- No se validaron clínicamente los criterios CUD ni las referencias CIE-10.
