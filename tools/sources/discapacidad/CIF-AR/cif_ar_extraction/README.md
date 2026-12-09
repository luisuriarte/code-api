# CIF-DISC — extracción preliminar del PDF argentino

## Fuente procesada
- Archivo: `disp648.pdf`
- Extensión: 37 páginas
- Tipo: PDF escaneado (sin capa de texto útil)
- Método: renderizado de página + Tesseract OCR (`spa+eng`)

## Alcance de esta entrega
Esta es una **extracción OCR preliminar**, no un catálogo validado. Se conserva el texto por página y se generan menciones candidatas de códigos CIF (b/s/d/e), referencias CIE-10 en páginas 21–24 y una transcripción OCR separada de los criterios de certificación de las páginas 18–20.

El PDF no contiene la CIF internacional completa. Es una normativa argentina titulada “Normativa para la certificación de personas con discapacidad con deficiencia intelectual y mental”. Su contenido mezcla categorías CIF seleccionadas, métodos de evaluación, escalas de calificadores, criterios administrativos de certificación, referencias CIE-10, formularios y glosario.

## Archivos
- `01_ocr_document.py`: vuelve a ejecutar OCR sobre el PDF completo. Dependencias: Python 3, `pymupdf` (`fitz`), `pytesseract`, Pillow y Tesseract con `spa` y `eng`.
- `02_extract_candidates.py`: genera CSV de menciones candidatas CIF y CIE-10, y separa el texto de criterios.
- `ocr_full.txt`: OCR completo, página por página.
- `ocr_full.json`: OCR estructurado por página.
- `cif_code_candidates.csv`: menciones candidatas CIF con página y contexto.
- `cie10_code_candidates.csv`: menciones candidatas CIE-10 de las páginas 21–24.
- `criteria_pages_18_20.txt`: transcripción OCR de criterios y requisitos relacionados.
- `extraction_summary.json` / `candidate_summary.json`: métricas y advertencias.
- `03_reconcile_ar_codes.py`: coteja los códigos candidatos contra la CIF 2001 y la CIF-CY 2007 oficiales.
- `cif_numbering_spanish_to_official.csv`: mapeo explícito y auditable entre la numeración de la edición española y la oficial.
- `ar_code_reconciliation.csv`: una fila por código candidato con el estado del cotejo (sigue `pending` para revisión visual).
- `ar_code_reconciliation_summary.json`: conteos por estado del cotejo.
- `reconciliation_icf2001_icfcy.md`: explicación de los tres hallazgos (CIF-CY, renumeración española y un OCR sin resolver).

El staging posterior se genera fuera de esta carpeta, en
`../../staging/` (`build_staging.py` y `build_staging_ar.py`); ver su `README.md`.

## Estructura documental observada
| Páginas PDF | Contenido identificado por OCR |
|---|---|
| 1–4 | Funciones corporales, métodos de evaluación y calificadores generales |
| 5–9 | Cuadros de calibración de calificadores para funciones corporales |
| 10 | Estructuras corporales y calificadores estructurales; aparece s110 |
| 11–14 | Categorías de actividad y participación organizadas por grupo etario |
| 15 | Calificadores de desempeño/capacidad y definiciones de apoyo/entorno |
| 16–17 | Factores ambientales |
| 18–20 | Criterios para otorgar CUD y requisitos documentales |
| 21–24 | Listado de condiciones de salud y códigos CIE-10 |
| 25–31 | Planillas/formularios de evaluación |
| 32–33 | Bibliografía |
| 34–37 | Glosario y disposiciones complementarias |

## Ejecución
```bash
python -m pip install pymupdf pytesseract pillow
# Instalar Tesseract y los paquetes de idioma español e inglés.
python 01_ocr_document.py disp648.pdf --out cif_ar_extraction --dpi 220 --lang spa+eng --psm 6
python 02_extract_candidates.py cif_ar_extraction/ocr_full.json --out cif_ar_extraction
python 03_reconcile_ar_codes.py
```

`03_reconcile_ar_codes.py` requiere `pypdf` y los dos PDF de referencia en
`tools/sources/discapacidad/CIF-OMS/icf_2001_en.pdf` y
`tools/sources/discapacidad/CIF-CY/icf-cy_2007_en.pdf` (ver
`reconciliation_icf2001_icfcy.md` para origen y SHA-256).

## Limitaciones y controles obligatorios
1. El OCR puede confundir caracteres (por ejemplo `b` con `6`, `s` con `5`, `d` con `cl`) y separar códigos de su descripción.
2. Las tablas de calibración y los cuadros por grupo etario deben cotejarse visualmente; el orden de columnas puede alterarse en OCR.
3. Una mención repetida no equivale a un código único ni a una categoría oficial validada.
4. No convertir los criterios de certificación de las páginas 18–20 en reglas clínicas ejecutables sin revisión normativa y profesional.
5. Mantener separados: categorías CIF, calificadores, métodos de evaluación, criterios administrativos argentinos y códigos CIE-10.
6. Toda fila debe permanecer `pending` hasta revisión visual contra la página original.
7. No importar directamente estos CSV a PostgreSQL. Primero completar normalización, revisión y trazabilidad.
