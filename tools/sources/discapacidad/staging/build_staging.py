#!/usr/bin/env python3
"""Construye el staging CSV de las bases CIF 2001 y CIF-CY.

No toca PostgreSQL ni importa datos: genera CSV intermedios para revisión.

Entradas:
  - ../CIF-OMS/cif_*.csv                                (contenido CIF 2001 en español)
  - ../CIF-OMS/e74e4-cif_2001.pdf                       (páginas de la edición española)
  - ../CIF-CY/icf-cy_2007_en.pdf                        (códigos, títulos y páginas CIF-CY)
  - ../CIF-AR/cif_ar_extraction/cif_numbering_spanish_to_official.csv

Salidas (por defecto, junto a este script):
  - staging_cif_2001.csv
  - staging_cif_cy.csv
  - staging_summary.json

Reglas:
  - El código canónico es el oficial; el rótulo de la fuente se conserva en
    `source_label` y, cuando difiere, se anota la renumeración.
  - Cada fila queda `review_status=pending`; el staging no valida contenido.
  - `source_page` es la página física del PDF (1-based), no la impresa.
  - CIF-CY se genera con títulos en inglés sin traducir y se marca como draft.

Dependencias: Python 3, `pypdfium2`.
"""
import argparse
import csv
import hashlib
import json
import re
from collections import Counter
from pathlib import Path

import pypdfium2 as pdfium

COMPONENTS = ('b', 's', 'd', 'e')
SPANISH_CSVS = (
    'cif_funciones_corporales.csv',
    'cif_estructuras_corporales.csv',
    'cif_actividades_participacion.csv',
    'cif_factores_ambientales.csv',
)
SPANISH_HEAD_RE = re.compile(r'(?m)^[ \t]*([bsde])[ \t]?(\d{2,5})\b')
SPANISH_ANY_RE = re.compile(r'(?<![A-Za-z0-9])([bsde])[ \t]?(\d{2,5})(?![0-9])')
CY_HEAD_RE = re.compile(r'(?m)^[ \t]*([bsde])[ \t]?(\d{2,5})(?!\d)(?!\.\d)[ \t]*(.*)$')

# Páginas localizadas manualmente cuando el PDF impreso omite el código.
# Cada entrada debe indicar por qué se asigna esa página.
PAGE_OVERRIDES = {
    's7301': {
        'page': 132,
        'reason': 'el PDF imprime el rotulo "Estructura del antebrazo" sin codigo, entre s7300 y s73010',
    },
}

FIELDS = [
    'catalog',
    'release',
    'permanent_code',
    'source_label',
    'level',
    'source_level',
    'parent_code',
    'parent_status',
    'chapter',
    'language',
    'preferred_term',
    'description',
    'includes',
    'excludes',
    'source_document',
    'source_page',
    'page_source',
    'source_sha256',
    'content_source',
    'content_sha256',
    'term_status',
    'review_status',
    'reviewed_by',
    'reviewed_at',
    'notes',
]


def normalize_code(value: str) -> str:
    """Deja el componente y los dígitos, en minúsculas, sin espacios."""
    return re.sub(r'[^bsde0-9]', '', (value or '').lower())


def clean_text(value: str) -> str:
    return re.sub(r'\s+', ' ', value or '').strip()


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open('rb') as fh:
        for chunk in iter(lambda: fh.read(1024 * 1024), b''):
            digest.update(chunk)
    return digest.hexdigest()


def rel(path: Path, base: Path) -> str:
    return path.resolve().relative_to(base.resolve()).as_posix()


def read_numbering_map(path: Path):
    mapping = {}
    with path.open(encoding='utf-8-sig', newline='') as fh:
        for row in csv.DictReader(fh, delimiter=';'):
            source = normalize_code(row['spanish_label'])
            official = normalize_code(row['official_code'])
            if source in mapping and mapping[source] != official:
                raise ValueError(f'Mapeo contradictorio para {source}')
            mapping[source] = official
    if not mapping:
        raise ValueError('El mapeo de numeración está vacío')
    return mapping


def build_pdf_page_index(pdf_path: Path):
    """Devuelve (encabezados, menciones) con página física 1-based."""
    pdf = pdfium.PdfDocument(str(pdf_path))
    headings = {}
    mentions = {}
    try:
        for index in range(len(pdf)):
            text = pdf[index].get_textpage().get_text_range()
            for match in SPANISH_HEAD_RE.finditer(text):
                code = (match.group(1) + match.group(2)).lower()
                headings.setdefault(code, index + 1)
            for match in SPANISH_ANY_RE.finditer(text):
                code = (match.group(1) + match.group(2)).lower()
                mentions.setdefault(code, index + 1)
    finally:
        pdf.close()
    return headings, mentions


def read_spanish_rows(csv_dir: Path, numbering_map):
    """Lee los cuatro CSV y devuelve filas normalizadas y metadatos."""
    rows = []
    hashes = {}
    used_map = set()
    for filename in SPANISH_CSVS:
        path = csv_dir / filename
        hashes[filename] = sha256(path)
        with path.open(encoding='utf-8-sig', newline='') as fh:
            for raw in csv.DictReader(fh, delimiter=';'):
                label = normalize_code(raw['codigo'])
                canonical = numbering_map.get(label, label)
                if label in numbering_map:
                    used_map.add(label)
                parent_label = normalize_code(raw.get('codigo_padre', ''))
                parent = numbering_map.get(parent_label, parent_label) if parent_label else ''
                digits = re.sub(r'\D', '', canonical)
                rows.append({
                    'source_file': filename,
                    'source_label': label,
                    'code': canonical,
                    'digits': digits,
                    'level': len(digits),
                    'source_level': (raw.get('nivel') or '').strip(),
                    'parent': parent,
                    'chapter': (raw.get('capitulo') or '').strip(),
                    'title': clean_text(raw.get('titulo', '')),
                    'description': clean_text(raw.get('descripcion', '')),
                    'includes': clean_text(raw.get('incluye', '')),
                    'excludes': clean_text(raw.get('excluye', '')),
                    'renumbered': label != canonical,
                })
    return rows, hashes, used_map


def find_parent(code: str, present: set):
    """Sube por prefijos hasta encontrar un padre presente en el staging."""
    body = code[1:]
    for cut in range(len(body) - 1, 0, -1):
        candidate = code[0] + body[:cut]
        if candidate in present:
            return candidate, 'present'
    chapter = code[0] + body[0]
    return chapter, 'missing_in_staging'


def read_cy_rows(pdf_path: Path):
    pdf = pdfium.PdfDocument(str(pdf_path))
    pages = {}
    titles = {}
    order = []
    try:
        for index in range(len(pdf)):
            text = pdf[index].get_textpage().get_text_range()
            for match in CY_HEAD_RE.finditer(text):
                code = (match.group(1) + match.group(2)).lower()
                title = clean_text(match.group(3))
                # Descarta ejemplos de codificación (d115.2), formularios y
                # referencias del índice: un encabezado real empieza con
                # mayúscula, dígito o paréntesis después del código.
                if not title or not re.match(r'^[A-Z0-9(]', title):
                    continue
                if code in pages:
                    continue
                pages[code] = index + 1
                titles[code] = title
                order.append(code)
    finally:
        pdf.close()

    present = set(pages)
    rows = []
    for code in order:
        digits = re.sub(r'\D', '', code)
        if len(digits) <= 1:
            parent, parent_status = '', 'root'
        else:
            parent, parent_status = find_parent(code, present)
        rows.append({
            'code': code,
            'digits': digits,
            'level': len(digits),
            'source_level': str(len(digits)),
            'parent': parent,
            'parent_status': parent_status,
            'chapter': digits[0] if digits else '',
            'title': titles.get(code, ''),
            'source_page': pages[code],
        })
    return rows


def write_csv(path: Path, rows):
    with path.open('w', encoding='utf-8-sig', newline='') as fh:
        writer = csv.DictWriter(fh, fieldnames=FIELDS, delimiter=';', lineterminator='\n')
        writer.writeheader()
        writer.writerows(rows)


def main():
    parser = argparse.ArgumentParser()
    base = Path(__file__).resolve().parents[1]  # tools/sources/discapacidad
    parser.add_argument('--discapacidad-dir', type=Path, default=base)
    parser.add_argument('--out', type=Path, default=Path(__file__).resolve().parent)
    args = parser.parse_args()

    discapacidad = args.discapacidad_dir
    out = args.out
    out.mkdir(parents=True, exist_ok=True)

    spanish_csv_dir = discapacidad / 'CIF-OMS'
    spanish_pdf = discapacidad / 'CIF-OMS' / 'e74e4-cif_2001.pdf'
    cy_pdf = discapacidad / 'CIF-CY' / 'icf-cy_2007_en.pdf'
    numbering_map_path = discapacidad / 'CIF-AR' / 'cif_ar_extraction' / 'cif_numbering_spanish_to_official.csv'

    numbering_map = read_numbering_map(numbering_map_path)
    spanish_rows, csv_hashes, used_map = read_spanish_rows(spanish_csv_dir, numbering_map)

    codes = [row['code'] for row in spanish_rows]
    duplicates = [code for code, count in Counter(codes).items() if count > 1]
    if duplicates:
        raise ValueError(f'Códigos canónicos duplicados en CIF 2001: {duplicates[:10]}')

    present = set(codes)
    unknown_parents = sorted({row['parent'] for row in spanish_rows if row['parent'] and row['parent'] not in present})
    if unknown_parents:
        raise ValueError(f'Padres CIF 2001 ausentes del staging: {unknown_parents[:10]}')

    # La fuente española omite los códigos de bloque (nivel 2): una categoría
    # como b110 cuelga directo del capítulo b1. Se registran los prefijos
    # intermedios ausentes para que el importador no los invente en silencio.
    intermediate_missing = set()
    for row in spanish_rows:
        level = len(row['digits'])
        if level > 2:
            intermediate = row['code'][0] + row['digits'][:level - 1]
            if intermediate not in present:
                intermediate_missing.add(intermediate)
    level_counts = Counter(len(row['digits']) for row in spanish_rows)

    headings, mentions = build_pdf_page_index(spanish_pdf)
    chapter_pages = {}
    for row in spanish_rows:
        if len(row['digits']) > 1 and row['chapter']:
            key = row['code'][0] + row['chapter']
            page = headings.get(row['source_label']) or mentions.get(row['source_label'])
            if page:
                chapter_pages.setdefault(key, page)
                chapter_pages[key] = min(chapter_pages[key], page)

    spanish_2001_pdf_hash = sha256(spanish_pdf)
    rows_2001 = []
    missing_pages = []
    chapter_inferred = 0
    for row in spanish_rows:
        page = headings.get(row['source_label']) or mentions.get(row['source_label'])
        page_source = 'heading' if row['source_label'] in headings else 'first_mention'
        override = PAGE_OVERRIDES.get(row['code'])
        if not page and override:
            page = override['page']
            page_source = 'positional_override'
        if not page and len(row['digits']) == 1:
            page = chapter_pages.get(row['code'], 0)
            page_source = 'chapter_inferred'
            chapter_inferred += 1
        if not page:
            page_source = 'missing'
            missing_pages.append(row['code'])
            page = ''

        notes = []
        if row['renumbered']:
            notes.append(f"renumeracion: fuente espanola {row['source_label']} -> oficial {row['code']}")
        if page_source == 'chapter_inferred':
            notes.append('pagina inferida del primer codigo hijo')
        if page_source == 'positional_override' and override:
            notes.append(f"pagina asignada por posicion: {override['reason']}")
        if page_source == 'missing':
            notes.append('sin pagina localizada en el PDF; revisar')
        if row['source_level'] and str(row['level']) != row['source_level']:
            notes.append(f"nivel CIF {row['level']}; la fuente declara nivel {row['source_level']}")

        rows_2001.append({
            'catalog': 'cif-2001',
            'release': '2001-es',
            'permanent_code': row['code'],
            'source_label': row['source_label'],
            'level': row['level'],
            'source_level': row['source_level'],
            'parent_code': row['parent'],
            'parent_status': 'root' if not row['parent'] else 'present',
            'chapter': row['chapter'],
            'language': 'es',
            'preferred_term': row['title'],
            'description': row['description'],
            'includes': row['includes'],
            'excludes': row['excludes'],
            'source_document': rel(spanish_pdf, discapacidad),
            'source_page': page,
            'page_source': page_source,
            'source_sha256': spanish_2001_pdf_hash,
            'content_source': rel(spanish_csv_dir / row['source_file'], discapacidad),
            'content_sha256': csv_hashes[row['source_file']],
            'term_status': 'source_es',
            'review_status': 'pending',
            'reviewed_by': '',
            'reviewed_at': '',
            'notes': '; '.join(notes),
        })

    cy_rows = read_cy_rows(cy_pdf)
    cy_pdf_hash = sha256(cy_pdf)
    present_cy = {row['code'] for row in cy_rows}
    cy_missing_parents = sorted({row['parent'] for row in cy_rows if row['parent_status'] == 'missing_in_staging'})
    rows_cy = []
    untranslated = 0
    for row in cy_rows:
        notes = ['titulo crudo del PDF en ingles; sin traduccion']
        if row['parent_status'] == 'missing_in_staging':
            notes.append(f"padre {row['parent']} no presente en el staging")
        if not row['title']:
            notes.append('titulo vacio; revisar')
        untranslated += 1
        rows_cy.append({
            'catalog': 'cif-cy',
            'release': '2007-en',
            'permanent_code': row['code'],
            'source_label': row['code'],
            'level': row['level'],
            'source_level': row['source_level'],
            'parent_code': row['parent'],
            'parent_status': row['parent_status'],
            'chapter': row['chapter'],
            'language': 'en',
            'preferred_term': row['title'],
            'description': '',
            'includes': '',
            'excludes': '',
            'source_document': rel(cy_pdf, discapacidad),
            'source_page': row['source_page'],
            'page_source': 'heading',
            'source_sha256': cy_pdf_hash,
            'content_source': rel(cy_pdf, discapacidad),
            'content_sha256': cy_pdf_hash,
            'term_status': 'raw_en_untranslated',
            'review_status': 'pending',
            'reviewed_by': '',
            'reviewed_at': '',
            'notes': '; '.join(notes),
        })

    unused_map = sorted(set(numbering_map) - used_map)
    if unused_map:
        raise ValueError(f'Códigos del mapeo sin fila en los CSV: {unused_map}')

    write_csv(out / 'staging_cif_2001.csv', rows_2001)
    write_csv(out / 'staging_cif_cy.csv', rows_cy)

    summary = {
        'review_status': 'pending',
        'cif_2001': {
            'rows': len(rows_2001),
            'unique_codes': len(present),
            'renumbered_rows': sum(1 for row in spanish_rows if row['renumbered']),
            'chapter_rows': sum(1 for row in spanish_rows if len(row['digits']) == 1),
            'chapter_pages_inferred': chapter_inferred,
            'missing_pages': sorted(missing_pages),
            'unknown_parents': unknown_parents,
            'positional_overrides': {
                code: value for code, value in sorted(PAGE_OVERRIDES.items())
            },
            'level_counts': dict(sorted(level_counts.items())),
            'intermediate_codes_missing': {
                'count': len(intermediate_missing),
                'sample': sorted(intermediate_missing)[:20],
                'note': 'La fuente española omite los códigos de bloque (nivel 2); no se sintetizan.',
            },
        },
        'cif_cy': {
            'rows': len(rows_cy),
            'unique_codes': len(present_cy),
            'chapter_rows': 0,
            'parent_missing_in_staging': len(cy_missing_parents),
            'parent_missing_sample': cy_missing_parents[:10],
            'level_counts': dict(sorted(Counter(len(row['digits']) for row in cy_rows).items())),
            'untranslated_titles': untranslated,
        },
        'numbering_map': {
            'path': rel(numbering_map_path, discapacidad),
            'sha256': sha256(numbering_map_path),
            'entries': len(numbering_map),
            'used': len(used_map),
        },
        'sources': {
            'spanish_pdf': {'path': rel(spanish_pdf, discapacidad), 'sha256': spanish_2001_pdf_hash},
            'cy_pdf': {'path': rel(cy_pdf, discapacidad), 'sha256': cy_pdf_hash},
            'csv': {name: digest for name, digest in sorted(csv_hashes.items())},
        },
        'note': 'Staging sin validar. No importar directo a PostgreSQL.',
    }
    (out / 'staging_summary.json').write_text(
        json.dumps(summary, ensure_ascii=False, indent=2) + '\n', encoding='utf-8'
    )

    print(json.dumps(summary, ensure_ascii=False, indent=2))
    print(f'\nEscrito: {out / "staging_cif_2001.csv"}')
    print(f'Escrito: {out / "staging_cif_cy.csv"}')
    print(f'Escrito: {out / "staging_summary.json"}')


if __name__ == '__main__':
    main()
