# Cotejo de códigos CIF-AR contra CIF 2001 y CIF-CY

## Propósito

Explicar por qué 56 de los 182 códigos CIF candidatos extraídos por OCR de
`disp648.pdf` no coinciden con los CSV de la CIF internacional que estaban en
`CIF-OMS`. El objetivo no es validar clínicamente el listado argentino, sino
separar tres causas distintas:

1. códigos oficiales de la **CIF 2001** que la fuente en español rotula con otro
   número;
2. códigos de la **CIF-CY (Children and Youth, 2007)**, que la CIF 2001 no
   contiene;
3. posibles errores de OCR que requieren cotejo visual.

Ninguna fila de este cotejo reemplaza la revisión contra la página escaneada. El
inventario original (`cif_code_unique_candidates.csv`) sigue con
`review_status=pending`.

## Fuentes usadas

| Fuente | Archivo | Uso |
|---|---|---|
| Normativa argentina | `CIF-AR/disp648.pdf` | origen de los códigos candidatos |
| CIF 2001 en español (IMSERSO) | `CIF-OMS/e74e4-cif_2001.pdf` | CSV base `cif_*.csv` |
| CIF 2001 oficial en inglés | `CIF-OMS/icf_2001_en.pdf` | referencia de numeración oficial |
| CIF-CY 2007 oficial en inglés | `CIF-CY/icf-cy_2007_en.pdf` | referencia de códigos de niños/adolescentes |

Los dos PDF en inglés se incorporaron como referencia de cotejo. Origen y
verificación:

- CIF 2001 en inglés: WHO IRIS, handle `10665/42407`. Copia obtenida vía
  Wayback Machine. SHA-256:
  `4F7CC0E81D5BE847EB9D0ED68AAE20AAF1BC5EA1BF942A96503A5F02F9EC2A09`.
- CIF-CY 2007 en inglés: WHO IRIS, handle `10665/43737`. Copia obtenida vía
  Wayback Machine. SHA-256:
  `91B9FF1940C83C88063BB743872DBD12644910F07840F40157034B919243C8F5`.

## Método

`03_reconcile_ar_codes.py`:

1. normaliza cada candidato argentino a `[bsde]` + dígitos;
2. lee el catálogo español `CIF-OMS/cif_*.csv`;
3. extrae el conjunto de códigos de cada PDF oficial en inglés con límites de
   palabra (para no confundir `d131` con `d1313`);
4. clasifica cada candidato y escribe `ar_code_reconciliation.csv` y
   `ar_code_reconciliation_summary.json`.

## Resultado

| Estado | Cantidad | Significado |
|---|---:|---|
| `icf_2001` | 126 | Código CIF 2001 presente en la fuente española y en la oficial |
| `renumbered_spanish_csv` | 5 | Código oficial CIF 2001 que la fuente española rotula distinto |
| `icf_cy` | 50 | Código exclusivo de la CIF-CY (niños y adolescentes) |
| `unresolved_ocr` | 1 | No existe en CIF 2001 ni en CIF-CY; requiere cotejo visual |

De los 50 códigos CIF-CY: 47 son del componente `d` (actividades y
participación), 3 del componente `e` (factores ambientales) y 1 del componente
`b` (funciones corporales).

## Hallazgo 1 — La normativa argentina usa CIF 2001 **y** CIF-CY

Las páginas 11–14 de `disp648.pdf` están organizadas por grupo etario:
0–5, 6–12, 13–18 y adultos. Los códigos que no existen en la CIF 2001
corresponden a la CIF-CY, por ejemplo:

- funciones corporales: `b163` (funciones cognitivas básicas);
- actividades infantiles: `d1200`–`d1203` (chupar, tocar, oler, saborear),
  `d131`–`d137` (aprender, adquirir información, lenguaje, conceptos),
  `d1600`/`d1601`, `d1630`–`d1632`, `d1661`;
- tareas y demandas: `d2104`/`d2105`, `d2204`/`d2205`,
  `d2304`–`d2306`, `d250`, `d2501`–`d2504`;
- autocuidado y vida diaria: `d5601`/`d5602`, `d57020`–`d57022`, `d571`;
- vida escolar/comunitaria: `d816`, `d835`, `d880`, `d8800`–`d8803`;
- factores ambientales: `e1152`, `e11520`, `e11521` (productos y tecnología
  para el juego).

Consecuencia: el catálogo internacional de referencia no puede ser solo la CIF
2001. Hace falta incorporar la **CIF-CY 2007** como segundo catálogo base.

## Hallazgo 2 — La CIF en español tiene numeración distinta de la oficial

La fuente `e74e4-cif_2001.pdf` (edición española IMSERSO) rotula algunos códigos
con un número distinto del oficial. El PDF argentino cita los códigos oficiales,
por eso no coinciden. Mapeo detectado:

| Fuente española | CIF oficial / Argentina |
|---|---|
| `b118` | `b117` |
| `b148`, `b1480`, `b1481`, `b1488`, `b1489` | `b147`, `b1470`, `b1471`, `b1478`, `b1479` |
| `b168`, `b1680`, `b16800`, `b16801`, `b16802`, `b16808`, `b16809`, `b1681`, `b16810`, `b16811`, `b16812`, `b16818`, `b16819`, `b1682`, `b1688`, `b1689` | `b167`, `b1670`, `b16700`, `b16701`, `b16702`, `b16708`, `b16709`, `b1671`, `b16710`, `b16711`, `b16712`, `b16718`, `b16719`, `b1672`, `b1678`, `b1679` |
| `b779` | `b789` |
| `d169` | `d170` |
| `d178` | `d177` |

Los cinco códigos que afectan al inventario argentino son `b117`, `b147`,
`b167`, `d170` y `d177`. La decisión del 2026-12-09 es **mapear en el pipeline**
sin modificar los CSV de `CIF-OMS`: el mapeo vive en
`cif_numbering_spanish_to_official.csv`, `03_reconcile_ar_codes.py` lo consume y
la variante española se conserva como identificador secundario `CIF-2001-ES`. No
se debe cargar `b118`, `b148`, `b168`, `d169` ni `d178` como si fueran códigos
oficiales.

## Hallazgo 3 — Un candidato no resuelto

`d2605` (página 12, contexto “Dirigir el propio tiempo”) no existe en CIF 2001
ni en CIF-CY. Por el contexto y por los códigos vecinos, probablemente sea un
error de OCR; el candidato más plausible es `d2305`, pero **no se corrige
automáticamente**: queda como `unresolved_ocr` hasta el cotejo visual de la
página.

## Consecuencias para el catálogo CIF-AR

1. **Dos bases internacionales**: CIF 2001 y CIF-CY 2007, cada una versionada.
2. **La capa argentina selecciona, no copia**: el catálogo argentino referencia
   categorías de ambas bases y agrega criterios CUD, calificadores y referencias
   CIE-10.
3. **Trazabilidad de numeración**: guardar el código oficial y, cuando
   corresponda, la variante de la fuente española.
4. **Edad como atributo**: las categorías CIF-CY aplican a 0–18 años; no deben
   ofrecerse como equivalentes de adultos.
5. **Nada se importa sin revisión**: el cotejo automático es un filtro, no una
   validación normativa ni clínica.

El modelo concreto de catálogos, identificadores y pipeline está en
`docs/implementation/catalogo-cif-ar-modelo-y-pipeline.md`.

## Limitaciones

- El OCR del PDF argentino sigue siendo preliminar; el cotejo no verifica que el
  contexto de cada código sea el correcto.
- La CIF-CY se usa como referencia de existencia de códigos; falta extraer sus
  títulos y definiciones en español para el catálogo.
- No se relevaron calificadores, criterios CUD ni CIE-10 en este paso.
- No se ejecutó ninguna carga ni migración de base de datos.
