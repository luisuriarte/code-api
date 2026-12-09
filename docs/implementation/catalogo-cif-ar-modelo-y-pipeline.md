# Catálogo CIF-AR — modelo propuesto y pipeline de importación

Fecha: 2026-12-09
Estado: propuesta de diseño; sin DDL ejecutado, sin migraciones y sin carga de
datos. No reemplaza la revisión normativa ni la validación profesional.
Antecedentes:
- `tools/sources/discapacidad/CIF-AR/cif_ar_extraction/README.md`
- `tools/sources/discapacidad/CIF-AR/cif_ar_extraction/reconciliation_icf2001_icfcy.md`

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
| `ar_code_reconciliation.csv` | cotejo automático | 126 CIF 2001 + 5 renumerados + 50 CIF-CY + 1 sin resolver |

El cotejo automático es un filtro de existencia, no una validación de contexto ni
de criterio clínico.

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
| `cif-ar` | catalog | selección y capa normativa argentina | `disp648` |

Decisión pendiente: `os_catalog.domain_type` solo admite
`dental|medical|biochemical|rehabilitation|mental_health|pharma|terminology`.
Para no alterar el `CHECK` sin aprobación, la propuesta inicial usa
`terminology` en las bases y `rehabilitation` en `cif-ar`. Si se prefiere un
valor propio (`functioning`), requiere migración explícita y aprobación.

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

Regla: **nunca** se renumera en silencio. Si se corrige `extrae.py` o los CSV,
debe quedar el mapeo y la variante original registrada como identificador
secundario.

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
- Calificadores (escala 0–4): no tienen representación estructurada en el motor
  actual. Se propone una tabla de aplicabilidad en una migración posterior; por
  ahora quedan como categoría + texto, nunca como dato calculado.
- CIE-10 (páginas 21–24): `os_concept_mapping` con
  `relationship_role = 'justifying_diagnosis'`, `mapping_type` explícito y
  `review_status = 'draft'`. No se cargan como equivalentes automáticos.
- Aplicabilidad etaria: `os_catalog_item_version` admite una sola
  `category_id`; un mismo código puede aparecer en varios grupos etarios. Es una
  limitación real del esquema. Opciones: (a) categoría del grupo etario
  principal + edad en `clinical_criteria`; (b) tabla
  `os_catalog_item_applicability`. Decidir antes de importar actividades.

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

1. **Normalizar**: aplicar el mapeo español→oficial (`b118→b117`, etc.) solo en
   el pipeline, conservando el valor original como identificador secundario.
2. **Cotejar**: ejecutar `03_reconcile_ar_codes.py`; ningún código sin estado
   puede avanzar.
3. **Revisar**: cotejo visual de cada candidato contra la página OCR/PDF;
   completar `review_status`, revisor y fecha. `d2605` sigue bloqueado hasta
   resolverlo (`d2305` es el candidato probable, no confirmado).
4. **Staging**: CSV con claves deterministas
   (`catalog|release|permanent_code|language`), sin inserciones directas.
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

## 5. Decisiones pendientes (bloquean la importación)

1. Fijar la edición/vigencia de `disp648.pdf` como `official_norm_reference` del
   release `cif-ar` (no inventar año ni número de norma).
2. Elegir entre corregir los CSV de `CIF-OMS` o mapear en el pipeline; la
   recomendación es mapear sin tocar la fuente y registrar `CIF-2001-ES`.
3. Resolver aplicabilidad etaria (§3.4) antes de cargar actividades.
4. Decidir si `domain_type` incorpora `functioning` o se reutiliza
   `terminology`/`rehabilitation`.
5. Definir quién firma la revisión normativa/profesional y con qué criterio de
   aceptación.

## 6. Fuera de alcance

- No se ejecutó DDL ni migración.
- No se importó ningún dato a PostgreSQL.
- No se modificó el core de FreeScout ni el motor de catálogos.
- No se validaron clínicamente los criterios CUD ni las referencias CIE-10.
