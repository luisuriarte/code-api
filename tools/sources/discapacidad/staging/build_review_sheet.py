#!/usr/bin/env python3
"""Genera planillas de cotejo visual para CIF-AR y los capítulos de CIF-CY.

No modifica el staging, no valida contenido y no toca PostgreSQL. Solo prepara
lo que hay que mirar en los PDF, con la página de definición de cada término.

Entradas:
  - staging_cif_ar.csv
  - staging_cif_2001.csv
  - staging_cif_cy.csv
  - ../CIF-OMS/e74e4-cif_2001.pdf
  - ../CIF-CY/icf-cy_2007_en.pdf

Salidas:
  - review_cif_ar.csv
  - review_cif_ar_rubrics.csv
  - review_cif_cy_chapters.csv
  - review_guide.md

Dependencias: Python 3 y `pypdfium2`.
"""
import argparse
import csv
import re
from collections import Counter
from pathlib import Path

import pypdfium2 as pdfium

HEAD_RE = re.compile(r'(?m)^[ \t]*([bsde])[ \t]?(\d{2,5})(?!\d)(?!\.\d)')
AR_FIELDS = [
    'catalog',
    'permanent_code',
    'source_label',
    'reconciliation_status',
    'base_catalog',
    'base_code',
    'base_source_label',
    'preferred_term',
    'ar_index_pages',
    'ar_content_page',
    'ar_context',
    'base_outline_page',
    'base_definition_page',
    'base_pdf',
    'check_focus',
    'suggested_code',
    'suggested_reason',
    'decision',
    'reviewed_term',
    'reviewed_context',
    'age_group',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
    'notes',
]
CHAPTER_FIELDS = [
    'proposed_code',
    'component',
    'chapter_number',
    'english_title',
    'overview_page',
    'first_child_definition_page',
    'current_status',
    'decision',
    'review_notes',
    'notes',
]
RUBRIC_FIELDS = [
    'catalog',
    'permanent_code',
    'source_label',
    'preferred_term',
    'ar_pages',
    'ar_content_page',
    'ar_context',
    'rubric_kind',
    'qualifier_construct',
    'ar_qualifier_0',
    'ar_qualifier_1',
    'ar_qualifier_2',
    'ar_qualifier_3',
    'ar_qualifier_4',
    'ar_qualifier_8',
    'ar_qualifier_9',
    'evaluation_method',
    'reviewed_label',
    'decision',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
    'notes',
]

# Columnas que completa la persona que hace el cotejo. Se conservan al
# regenerar la planilla para no perder trabajo; el resto se reconstruye.
REVIEWER_FIELDS = [
    'decision',
    'reviewed_term',
    'reviewed_context',
    'age_group',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
]
CHAPTER_REVIEWER_FIELDS = ['decision', 'review_notes']
RUBRIC_REVIEWER_FIELDS = [
    'rubric_kind',
    'qualifier_construct',
    'ar_qualifier_0',
    'ar_qualifier_1',
    'ar_qualifier_2',
    'ar_qualifier_3',
    'ar_qualifier_4',
    'ar_qualifier_8',
    'ar_qualifier_9',
    'evaluation_method',
    'reviewed_label',
    'decision',
    'reviewed_by',
    'reviewed_at',
    'review_notes',
]

# Las páginas 1–9 de disp648 mezclan dos cosas: tablas de calificación 0–4
# (pp. 5–9) y tablas de métodos de evaluación (pp. 2–4). s110 aparece al final
# de la p. 9 como método, no como escala.
RUBRIC_PAGE_MAX = 9

# El OCR perdió el prefijo del código en dos filas del cuadro de calibración:
# la p. 6 imprime "34" por b134 y la p. 9 imprime "67" por b167. Por eso el
# staging solo registró su página de método. El cotejo visual confirmó que
# ambas tienen escala 0–4; se fija la página para no depender del OCR.
SEVERITY_PAGE_OVERRIDES = {'b134': 6, 'b167': 9}


def read_csv(path: Path, delimiter=';'):
    with path.open(encoding='utf-8-sig', newline='') as fh:
        return list(csv.DictReader(fh, delimiter=delimiter))


def write_csv(path: Path, rows, fields):
    with path.open('w', encoding='utf-8-sig', newline='') as fh:
        writer = csv.DictWriter(fh, fieldnames=fields, delimiter=';', lineterminator='\n')
        writer.writeheader()
        writer.writerows(rows)


def load_previous(path: Path, key: str, fields):
    """Decisiones ya cargadas, para no pisarlas al regenerar la planilla."""
    if not path.exists():
        return {}
    return {
        row.get(key, ''): {field: row.get(field, '') for field in fields}
        for row in read_csv(path)
    }


def definition_index(pdf_path: Path, start_page: int):
    """Primera página (1-based) donde cada código aparece como encabezado."""
    pdf = pdfium.PdfDocument(str(pdf_path))
    index = {}
    try:
        for page in range(start_page - 1, len(pdf)):
            text = pdf[page].get_textpage().get_text_range()
            for match in HEAD_RE.finditer(text):
                code = (match.group(1) + match.group(2)).lower()
                index.setdefault(code, page + 1)
    finally:
        pdf.close()
    return index


def pages_of(value: str):
    return [int(part.strip()) for part in value.replace(' ', '').split(',') if part.strip().isdigit()]


def chapter_overview(pdf_path: Path):
    """Devuelve {(componente, capítulo): (página, título_en)} desde el PDF."""
    pdf = pdfium.PdfDocument(str(pdf_path))
    sections = {
        'BODY FUNCTIONS': 'b',
        'BODY STRUCTURES': 's',
        'ACTIVITIES AND PARTICIPATION': 'd',
        'ENVIRONMENTAL FACTORS': 'e',
    }
    current = None
    chapters = {}
    try:
        for page in range(59, 73):  # páginas 60–72: índice de capítulos
            lines = [line.strip() for line in pdf[page].get_textpage().get_text_range().splitlines()]
            for position, line in enumerate(lines):
                if line in sections:
                    current = sections[line]
                    continue
                match = re.match(r'^Chapter\s+(\d+)\s*(.*)$', line)
                if not (match and current):
                    continue
                number = int(match.group(1))
                title = match.group(2).strip()
                # Algunos títulos siguen en la línea siguiente: o terminan en
                # una palabra que pide continuación, o la línea siguiente
                # empieza en minúscula (p. ej. "respiratory" / "systems").
                following = lines[position + 1].strip() if position + 1 < len(lines) else ''
                continues = (
                    title.endswith((' and', ' of', ' the', ' to', ' with', ' for'))
                    or title.endswith(',')
                    or (
                        following[:1].islower()
                        and not re.match(r'^[bsde]\s?\d', following)
                    )
                )
                if continues and following and not following.startswith(
                    ('Chapter', 'BODY', 'ACTIVITIES', 'ENVIRONMENTAL')
                ):
                    title = f'{title} {following}'.strip()
                chapters.setdefault((current, number), (page + 1, title))
    finally:
        pdf.close()
    return chapters


def main():
    parser = argparse.ArgumentParser()
    base = Path(__file__).resolve().parents[1]  # tools/sources/discapacidad
    parser.add_argument('--discapacidad-dir', type=Path, default=base)
    parser.add_argument('--out', type=Path, default=Path(__file__).resolve().parent)
    args = parser.parse_args()

    discapacidad = args.discapacidad_dir
    out = args.out
    out.mkdir(parents=True, exist_ok=True)

    staging = out
    spanish_pdf = discapacidad / 'CIF-OMS' / 'e74e4-cif_2001.pdf'
    cy_pdf = discapacidad / 'CIF-CY' / 'icf-cy_2007_en.pdf'

    ar = read_csv(staging / 'staging_cif_ar.csv')
    base_2001 = {row['permanent_code']: row for row in read_csv(staging / 'staging_cif_2001.csv')}
    base_cy = {row['permanent_code']: row for row in read_csv(staging / 'staging_cif_cy.csv')}

    # Las definiciones de CIF 2001 empiezan en la p. 53; las de CIF-CY en la p. 74.
    def_2001 = definition_index(spanish_pdf, 53)
    def_cy = definition_index(cy_pdf, 74)

    previous = load_previous(out / 'review_cif_ar.csv', 'permanent_code', REVIEWER_FIELDS)
    previous_chapters = load_previous(
        out / 'review_cif_cy_chapters.csv', 'proposed_code', CHAPTER_REVIEWER_FIELDS
    )
    previous_rubrics = load_previous(
        out / 'review_cif_ar_rubrics.csv', 'permanent_code', RUBRIC_REVIEWER_FIELDS
    )

    # Migración de planillas viejas: si alguien corrigió `ar_context` a mano
    # antes de que existiera `reviewed_context`, rescatar esa corrección en vez
    # de pisarla. Solo aplica a archivos sin la columna nueva.
    previous_ar_context = {}
    previous_has_context_column = False
    previous_path = out / 'review_cif_ar.csv'
    if previous_path.exists():
        previous_rows = read_csv(previous_path)
        previous_has_context_column = bool(previous_rows) and 'reviewed_context' in previous_rows[0]
        previous_ar_context = {
            row['permanent_code']: row.get('ar_context', '') for row in previous_rows
        }

    rows = []
    for item in ar:
        code = item['permanent_code']
        status = item['reconciliation_status']
        pages = pages_of(item['ar_pages'])
        content_page = max(pages) if pages else ''
        index_pages = ','.join(str(page) for page in pages if page != content_page)
        base_outline = ''
        base_definition = ''
        base_source_label = ''
        base_pdf = ''
        suggested_code = ''
        suggested_reason = ''
        notes = []

        if item['base_catalog'] == 'cif-2001':
            base_row = base_2001.get(code, {})
            base_outline = base_row.get('source_page', '')
            # La edición española rotula algunos códigos distinto: buscar por
            # source_label para llegar a la definición real.
            lookup = base_row.get('source_label', code)
            base_source_label = lookup
            base_definition = def_2001.get(lookup, '')
            base_pdf = 'CIF-OMS/e74e4-cif_2001.pdf'
            if code == 's7301':
                base_definition = base_outline
                notes.append('s7301 sin código impreso; página 132 asignada por posición')
            if not base_definition:
                base_definition = base_outline
                notes.append('sin definición propia en el PDF; página del índice de segundo nivel')
            if status == 'renumbered_spanish_csv':
                check = (
                    f'La edición española rotula {base_row.get("source_label", "")}; '
                    f'confirmar que el término argentino coincide con "{item["preferred_term"]}" '
                    f'y usar el código oficial {code} (CIF 2001, definición p. {base_definition}).'
                )
            else:
                check = (
                    f'Confirmar código y término impresos en disp648 p. {content_page} contra '
                    f'"{item["preferred_term"]}" (CIF 2001, definición p. {base_definition}).'
                )
        elif item['base_catalog'] == 'cif-cy':
            base_row = base_cy.get(code, {})
            base_outline = base_row.get('source_page', '')
            base_source_label = base_row.get('source_label', code)
            base_definition = def_cy.get(code, '')
            base_pdf = 'CIF-CY/icf-cy_2007_en.pdf'
            if not base_definition:
                base_definition = base_outline
                notes.append('sin definición localizada; revisar el índice de capítulos')
            check = (
                f'Código de CIF-CY: confirmar en CIF-CY definición p. {base_definition} que existe '
                f'y que corresponde a "{item["preferred_term"]}"; anotar si la tabla argentina lo ubica en 0–18.'
            )
        else:
            check = (
                f'OCR dudoso: disp648 p. {content_page} imprime "{item["ar_context"]}". '
                'Comparar con CIF-CY d2305, p. 172, "Managing one\'s time" (español: "Dirigir el propio tiempo").'
            )
            suggested_code = 'd2305'
            suggested_reason = (
                'El título "Dirigir el propio tiempo" coincide con d2305; d2605 no existe en CIF 2001 ni CIF-CY.'
            )
            notes.append('El OCR corta el título en "Dirigir el propio"; en el PDF continúa "tiempo"')

        row = {
            'catalog': item['catalog'],
            'permanent_code': code,
            'source_label': item['source_label'],
            'reconciliation_status': status,
            'base_catalog': item['base_catalog'],
            'base_code': item['base_code'],
            'base_source_label': base_source_label,
            'preferred_term': item['preferred_term'],
            'ar_index_pages': index_pages,
            'ar_content_page': content_page,
            'ar_context': item['ar_context'],
            'base_outline_page': base_outline,
            'base_definition_page': base_definition,
            'base_pdf': base_pdf,
            'check_focus': check,
            'suggested_code': suggested_code,
            'suggested_reason': suggested_reason,
            'decision': '',
            'reviewed_term': '',
            'reviewed_context': '',
            'age_group': '',
            'reviewed_by': '',
            'reviewed_at': '',
            'review_notes': '',
            'notes': '; '.join(notes),
        }
        row.update(previous.get(code, {}))
        if (
            not previous_has_context_column
            and not row['reviewed_context']
            and previous_ar_context.get(code)
            and previous_ar_context[code] != row['ar_context']
        ):
            row['reviewed_context'] = previous_ar_context[code]
        rows.append(row)

    write_csv(out / 'review_cif_ar.csv', rows, AR_FIELDS)

    # Capítulos de CIF-CY: 30 encabezados que el parser de códigos no crea
    # porque el PDF los imprime como "Chapter N ...", sin código.
    chapters = chapter_overview(cy_pdf)
    children = {}
    for code, row in base_cy.items():
        parent = row.get('parent_code', '')
        if parent:
            children.setdefault(parent, []).append(code)

    chapter_rows = []
    for (component, number), (page, title) in sorted(chapters.items()):
        proposed = f'{component}{number}'
        child_pages = [def_cy[child] for child in children.get(proposed, []) if child in def_cy]
        chapter_row = {
            'proposed_code': proposed,
            'component': component,
            'chapter_number': number,
            'english_title': title,
            'overview_page': page,
            'first_child_definition_page': min(child_pages) if child_pages else '',
            'current_status': 'missing_in_staging',
            'decision': '',
            'review_notes': '',
            'notes': 'Título y página del PDF CIF-CY; no se agregó al staging.',
        }
        chapter_row.update(previous_chapters.get(proposed, {}))
        chapter_rows.append(chapter_row)

    write_csv(out / 'review_cif_cy_chapters.csv', chapter_rows, CHAPTER_FIELDS)

    # Rúbricas argentinas de las pp. 1–9. Hay dos bloques distintos:
    #   - pp. 1–4: métodos de evaluación (WISC, Vineland, PANSS, etc.);
    #   - pp. 5–9: cuadro de calibración del calificador, con descriptores 0–4.
    # Varios códigos aparecen en ambos bloques; la fila de rúbrica apunta a la
    # página de calificación cuando existe, y deja el método de evaluación como
    # dato adicional en `notes`. `s110` es la excepción: su aparición en la p. 9
    # es un método (TAC/RM), no una escala.
    # No se transcribe nada desde el OCR: los cinco niveles se completan mirando
    # el PDF, porque el OCR aplana las columnas y confunde rótulos.
    pages_by_code = {item['permanent_code']: item['ar_pages'] for item in ar}
    rubric_rows = []
    for row in rows:
        code = row['permanent_code']
        try:
            page_number = int(row['ar_content_page'])
        except (TypeError, ValueError):
            continue
        if not 1 <= page_number <= RUBRIC_PAGE_MAX:
            continue
        pages = pages_of(pages_by_code.get(code, '')) or [page_number]
        severity_pages = [number for number in pages if 5 <= number <= RUBRIC_PAGE_MAX]
        method_pages = [number for number in pages if 1 <= number <= 4]
        if code == 's110':
            hint = 'evaluation_method'
            rubric_page = 9
            method_pages = [9]
        elif code in SEVERITY_PAGE_OVERRIDES:
            hint = 'severity_scale'
            rubric_page = SEVERITY_PAGE_OVERRIDES[code]
        elif severity_pages:
            hint = 'severity_scale'
            rubric_page = severity_pages[0]
        else:
            hint = 'evaluation_method'
            rubric_page = method_pages[0] if method_pages else page_number

        if hint == 'severity_scale':
            note_parts = [
                f'Cuadro de calibración en disp648 p. {rubric_page}.',
                'Escala genérica del calificador en disp648 p. 4: '
                '0 sin deficiencia (0–4 %), 1 leve (5–24 %), 2 moderada (25–49 %), '
                '3 grave (50–95 %), 4 completa (96–100 %), 8 no especificada, '
                '9 no aplicable.',
            ]
            if method_pages:
                note_parts.append(
                    'Método de evaluación en p. ' + ', '.join(str(n) for n in method_pages) + '.'
                )
            if code in SEVERITY_PAGE_OVERRIDES:
                note_parts.append(
                    'Página asignada por cotejo visual: el OCR leyó el código sin el '
                    'prefijo y el staging solo tenía la página de método.'
                )
        else:
            note_parts = [
                f'Método de evaluación en disp648 p. {rubric_page}.',
                'Transcribir el método y, si corresponde, el grupo etario; '
                'no completar los niveles 0–4.',
            ]
        note_parts.append(
            'Transcribir el texto literal del PDF; no copiarlo del OCR ni de esta guía.'
        )

        display_pages = pages_by_code.get(code, '')
        if code in SEVERITY_PAGE_OVERRIDES:
            override = SEVERITY_PAGE_OVERRIDES[code]
            known = pages_of(display_pages)
            if override not in known:
                display_pages = ', '.join(str(n) for n in sorted(known + [override]))

        rubric_row = {
            'catalog': row['catalog'],
            'permanent_code': code,
            'source_label': row['source_label'],
            'preferred_term': row['preferred_term'],
            'ar_pages': display_pages,
            'ar_content_page': str(rubric_page),
            'ar_context': row['ar_context'],
            'rubric_kind': hint,
            'qualifier_construct': 'deficiency' if hint == 'severity_scale' else '',
            'ar_qualifier_0': '',
            'ar_qualifier_1': '',
            'ar_qualifier_2': '',
            'ar_qualifier_3': '',
            'ar_qualifier_4': '',
            'ar_qualifier_8': '',
            'ar_qualifier_9': '',
            'evaluation_method': '',
            'reviewed_label': '',
            'decision': '',
            'reviewed_by': '',
            'reviewed_at': '',
            'review_notes': '',
            'notes': ' '.join(note_parts),
        }
        rubric_row.update(previous_rubrics.get(code, {}))
        rubric_rows.append(rubric_row)

    write_csv(out / 'review_cif_ar_rubrics.csv', rubric_rows, RUBRIC_FIELDS)

    counts = Counter(row['reconciliation_status'] for row in rows)
    content_counts = Counter(int(row['ar_content_page']) for row in rows if row['ar_content_page'])
    distribution = '\n'.join(
        f'| {page} | {content_counts[page]} |' for page in sorted(content_counts)
    )
    renumbered_rows = [row for row in rows if row['reconciliation_status'] == 'renumbered_spanish_csv']
    renumbered_table = '\n'.join(
        f'| `{row["permanent_code"]}` | `{row["base_source_label"]}` | {row["ar_content_page"]} | '
        f'{row["base_definition_page"]} | {row["preferred_term"]} |'
        for row in renumbered_rows
    )
    cy_outline_rows = [
        row for row in rows
        if row['base_catalog'] == 'cif-cy'
        and row['base_outline_page'].isdigit()
        and int(row['base_outline_page']) <= 71
    ]
    cy_outline_table = '\n'.join(
        f'| `{row["permanent_code"]}` | {row["ar_content_page"]} | {row["base_outline_page"]} | '
        f'{row["base_definition_page"]} | {row["preferred_term"]} |'
        for row in cy_outline_rows
    )
    chapter_table = '\n'.join(
        f'| `{row["proposed_code"]}` | {row["overview_page"]} | {row["first_child_definition_page"]} | '
        f'{row["english_title"]} |'
        for row in chapter_rows
    )
    rubric_table = '\n'.join(
        f'| `{row["permanent_code"]}` | {row["rubric_kind"]} | {row["ar_content_page"]} | '
        f'{row["ar_pages"]} |'
        for row in rubric_rows
    )
    guide = [
        '# Guía de cotejo visual',
        '',
        'Generada por `build_review_sheet.py`. No reemplaza la revisión profesional.',
        '',
        '## 1. Los 182 candidatos argentinos',
        '',
        'Planilla: `review_cif_ar.csv` (una fila por candidato).',
        '',
        'Para cada fila:',
        '1. Abrir `CIF-AR/disp648.pdf` en `ar_content_page` (la última página del campo',
        '   `pages`; si hay dos, la primera suele ser el índice).',
        '2. Verificar que el código impreso sea el de `permanent_code`. El OCR puede',
        '   confundir `b/6`, `s/5`, `d/cl`, `0/8`. Si el PDF imprime otra cosa,',
        '   anotarlo en `review_notes` (rótulo impreso) y usar `decision=correct`.',
        '3. Verificar que el término argentino coincida con `preferred_term`. Si la',
        '   redacción difiere, copiar la frase exacta del PDF en `reviewed_term`.',
        '4. Revisar `ar_context`. Es el texto que el OCR tomó alrededor del código:',
        '   puede venir cortado, mezclado con una lista de códigos (`*d2304; *d2305;',
        '   *d2306`) o ser solo el código. Si no sirve para identificar el ítem,',
        '   escribir en `reviewed_context` el texto impreso exacto del PDF. No editar',
        '   `ar_context`: es la evidencia OCR y se regenera.',
        '5. Anotar en `age_group` la columna etaria donde aparece (0–5, 6–12, 13–18,',
        '   adultos). Si no es tabla etaria, dejar vacío y decirlo en `review_notes`.',
        '6. Abrir el PDF base en `base_pdf`, página `base_definition_page`, y confirmar',
        '   que el término y la definición correspondan. `base_outline_page` es solo el',
        '   índice de segundo nivel; no alcanza para validar.',
        '7. Completar `decision` y `review_notes`; firmar con `reviewed_by` y',
        '   `reviewed_at`. Valores de `decision`:',
        '   - `confirm`: el código y el término impresos son correctos.',
        '   - `correct`: hay error de OCR o de mapeo; usar `suggested_code` (o el',
        '     código que indiques) y `reviewed_term`.',
        '   - `reject`: el ítem no corresponde a la CIF o no aplica a Argentina.',
        '   - `pending`: todavía no se cotejó (dejar el resto vacío).',
        '',
        'No editar `notes`, `check_focus`, `source_label`, `ar_context` ni las',
        'páginas: son columnas generadas y se reconstruyen en cada corrida. Todo lo',
        'que escribas en `decision`, `reviewed_term`, `reviewed_context`, `age_group`,',
        '`reviewed_by`, `reviewed_at` y `review_notes` se conserva al volver a generar',
        'la planilla.',
        '',
        'Prioridad sugerida:',
        '1. `d2605` (resuelto como `d2305`; falta la firma).',
        '2. Los 5 renumerados: `b117`, `b147`, `b167`, `d170`, `d177`.',
        '3. Los 50 de CIF-CY (sobre todo los 12 que el staging manda al índice:',
        '   `b163`, `d131`, `d132`, `d133`, `d134`, `d137`, `d161`, `d250`, `d571`,',
        '   `d816`, `d835`, `d880`).',
        '4. Los 126 de CIF 2001 restantes.',
        '',
        'Atajos de los casos especiales:',
        '',
        'Renumerados (la edición española usa otro rótulo):',
        '',
        '| Oficial | Rótulo ES | Página AR | Definición 2001 | Término |',
        '|---|---|---:|---:|---|',
        renumbered_table,
        '',
        'Candidatos CIF-CY que el staging mandaba al índice:',
        '',
        '| Código | Página AR | Índice CY | Definición CY | Término |',
        '|---|---:|---:|---:|---|',
        cy_outline_table,
        '',
        'Distribución por página argentina (página de contenido):',
        '',
        '| Página | Candidatos |',
        '|---|---:|',
        distribution,
        '',
        '## 2. d2605 / d2305',
        '',
        'Abrir `disp648.pdf` p. 12, capítulo 2 (“Tareas y demandas generales”), en la',
        'zona donde el OCR leyó:',
        '',
        '```',
        '*d2304 Dirigir cambios en la rutina diaria',
        '*d2605 Dirigir el propio tiempo',
        '```',
        '',
        'Comparar con `CIF-CY/icf-cy_2007_en.pdf` p. 172:',
        '',
        '```',
        'd 2304 Managing changes in daily routine',
        'd 2305 Managing one\'s time',
        'd 2306 Adapting to time demands',
        '```',
        '',
        'El título “Dirigir el propio tiempo” corresponde a `d2305`. `d2605` no existe',
        'en CIF 2001 ni en CIF-CY. Antes de corregir hay que confirmar visualmente si el',
        'PDF argentino imprime `d2605` o `d2305` y si el título es exactamente “Dirigir',
        'el propio tiempo”. Si se confirma, registrar la corrección como error de OCR,',
        'conservar `source_label=d2605` y mapear a `d2305`; no borrar el original. En la',
        'planilla: `decision=correct`, `suggested_code=d2305` (ya viene cargado),',
        '`reviewed_term=Dirigir el propio tiempo` y la observación en `review_notes`.',
        '',
        'Estado: el revisor confirmó el 2026-12-11 que el código correcto es `d2305`;',
        'la planilla ya tiene `decision=correct`, `suggested_code=d2305` y',
        '`reviewed_term=Dirigir el propio tiempo`. Falta firmar `reviewed_by` y',
        '`reviewed_at`, y aplicar la decisión al staging en una corrida aparte.',
        '',
        '## 3. Capítulos de CIF-CY',
        '',
        'Planilla: `review_cif_cy_chapters.csv` (30 filas).',
        '',
        'El PDF de CIF-CY imprime los capítulos como “Chapter 1 Mental functions”, sin',
        'código. Por eso el staging tiene 1655 ítems pero 30 padres',
        '(`b1`–`b8`, `s1`–`s8`, `d1`–`d9`, `e1`–`e5`) en `missing_in_staging`.',
        '',
        'Para cada fila:',
        '1. Abrir `icf-cy_2007_en.pdf` en `overview_page` (p. 60–71) y confirmar el',
        '   título en inglés.',
        '2. Abrir `first_child_definition_page` para ver el comienzo de las definiciones',
        '   del capítulo.',
        '3. Decidir si se agrega el capítulo al staging como ítem de nivel 1',
        '   (`level=1`, `parent_code` vacío, `language=en`,',
        '   `term_status=raw_en_untranslated`). Con los 30 capítulos, los padres dejan',
        '   de faltar; sin ellos, el import debe tolerar la ausencia.',
        '',
        'No traducir los títulos al español sin revisión: quedan como texto crudo del',
        'PDF hasta que se autorice la traducción.',
        '',
        '| Código | Página | Primera definición | Título en el PDF |',
        '|---|---:|---:|---|',
        chapter_table,
        '',
        '## 4. Rúbricas argentinas (pp. 1–9)',
        '',
        'Planilla: `review_cif_ar_rubrics.csv` (24 filas, una por código de las',
        'pp. 1–9). No reemplaza `review_cif_ar.csv`: esa planilla decide **qué',
        'códigos** seleccionó Argentina; esta transcribe **cómo los califica**.',
        '',
        'La versión actual de `disp648.pdf` incluye una capa de texto (OCR). Sirve',
        'para ubicar páginas y códigos con el buscador, pero no es fuente de',
        'transcripción: conserva errores (`bi1101`, `sue±o`, `PÚrdida`), omite',
        'encabezados y aplana las columnas. Transcribir siempre desde la imagen',
        'del PDF, no desde la capa de texto.',
        '',
        'En `disp648.pdf` hay dos bloques que no deben mezclarse:',
        '',
        '- **pp. 2–4, métodos de evaluación.** No son escalas de severidad. Se',
        '  completa `evaluation_method` con el texto literal (WISC-IV, Vineland II,',
        '  PANSS, etc.) y, si el PDF separa niños/adultos, se conserva esa',
        '  distinción en la misma celda o en `review_notes`.',
        '- **pp. 5–9, cuadro de calibración del calificador.** Tiene columnas 0–4',
        '  con descriptores propios por dominio. Se transcriben en',
        '  `ar_qualifier_0` … `ar_qualifier_4`.',
        '',
        'Dos filas llegaron al staging solo como método porque el OCR perdió el',
        'prefijo del código. El cotejo visual las recuperó como `severity_scale`:',
        '`b134` (Funciones del sueño, p. 6, impresa como “34”) y `b167` (Funciones',
        'mentales del lenguaje, p. 9, impresa como “67”).',
        '',
        'La p. 4 trae además la **escala genérica CIF-OMS**: `0` sin deficiencia',
        '(0–4 %), `1` leve (5–24 %), `2` moderada (25–49 %), `3` grave (50–95 %),',
        '`4` completa (96–100 %), `8` no especificada y `9` no aplicable. Esa',
        'escala es la referencia internacional; el cuadro de las pp. 5–9 es la',
        'calibración argentina. En algunas filas argentinas el nivel 4 se llama',
        '“profunda”, no “completa”: conservar el texto literal en',
        '`ar_qualifier_4` y anotar la diferencia en `review_notes` si importa.',
        '',
        'Para cada fila:',
        '1. Abrir `disp648.pdf` en `ar_content_page`. Para las filas de severidad,',
        '   esa página es el cuadro de calibración; `ar_pages` muestra también las',
        '   páginas de métodos de evaluación relacionadas.',
        '2. Confirmar `rubric_kind`: `severity_scale` o `evaluation_method`. Si el',
        '   PDF muestra otra cosa, corregirlo y explicarlo en `review_notes`.',
        '3. En severidad, copiar el descriptor literal de cada columna 0–4. Si una',
        '   celda está vacía o dice “—”, dejarla vacía y anotarlo. Completar',
        '   `ar_qualifier_8` y `ar_qualifier_9` solo si la fila los imprime; no',
        '   inventarlos a partir de la escala genérica.',
        '4. En métodos, copiar el método literal en `evaluation_method`; no llenar',
        '   los niveles 0–4.',
        '5. Copiar el rótulo impreso de la fila en `reviewed_label` si difiere de',
        '   `preferred_term`. Completar `decision` (`confirm`, `correct`, `reject` o',
        '   `pending`), firmar con `reviewed_by` y `reviewed_at`, y usar',
        '   `review_notes` para dudas, celdas incompletas o diferencias con la',
        '   escala genérica.',
        '',
        'No convertir estos descriptores en reglas clínicas ejecutables ni',
        'importarlos automáticamente: son evidencia documental para revisión',
        'profesional. Tampoco copiar el texto del OCR: el OCR aplana las columnas y',
        'confunde rótulos (por ejemplo `b114` puede aparecer como `bii4`).',
        '',
        '| Código | Tipo tentativo | Página a mirar | Páginas OCR |',
        '|---|---|---:|---|',
        rubric_table,
        '',
        '## 5. Cómo se aplica el resultado',
        '',
        'No editar a mano `staging_cif_*.csv`: se regeneran. Completar',
        '`review_cif_ar.csv`, `review_cif_ar_rubrics.csv` y',
        '`review_cif_cy_chapters.csv`. Al volver a correr',
        '`build_review_sheet.py`, las columnas de revisión se conservan y solo se',
        'reconstruyen las columnas derivadas de los PDF.',
        '',
        'La planilla es la fuente de verdad del cotejo, pero todavía no se vuelca',
        'automáticamente al staging ni a PostgreSQL. Cuando termine la revisión, el',
        'paso siguiente (a acordar) es aplicar las decisiones al staging en una',
        'corrida aparte, con validación de duplicados y un `review_cif_ar.csv` de',
        'respaldo, para que cada cambio quede trazable y ningún código se reescriba en',
        'silencio. La importación a PostgreSQL sigue bloqueada hasta esa revisión y',
        'hasta contar con autorización explícita.',
        '',
    ]
    (out / 'review_guide.md').write_text('\n'.join(guide), encoding='utf-8')

    decision_counts = Counter(row['decision'] or 'pending' for row in rows)
    summary = {
        'review_status': 'pending',
        'cif_ar_rows': len(rows),
        'cif_ar_by_status': dict(sorted(counts.items())),
        'cif_ar_by_decision': dict(sorted(decision_counts.items())),
        'cif_ar_with_definition_page': sum(1 for row in rows if row['base_definition_page']),
        'cif_cy_chapters': len(chapter_rows),
        'cif_ar_rubric_rows': len(rubric_rows),
        'cif_ar_rubric_by_kind': dict(
            sorted(Counter(row['rubric_kind'] for row in rubric_rows).items())
        ),
        'outputs': [
            'review_cif_ar.csv',
            'review_cif_ar_rubrics.csv',
            'review_cif_cy_chapters.csv',
            'review_guide.md',
        ],
        'note': 'Planillas de cotejo; no modifican el staging ni importan datos.',
    }
    print(summary)
    for name in summary['outputs']:
        print(f'Escrito: {out / name}')


if __name__ == '__main__':
    main()
