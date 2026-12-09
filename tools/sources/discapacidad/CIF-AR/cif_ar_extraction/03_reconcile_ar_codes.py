#!/usr/bin/env python3
"""Coteja los códigos CIF candidatos del PDF argentino contra las fuentes OMS.

Entradas:
  - cif_code_unique_candidates.csv          (salida de 02_extract_candidates.py)
  - cif_numbering_spanish_to_official.csv   (mapeo explícito español→oficial)
  - ../../CIF-OMS/cif_*.csv                  (CIF 2001 en español, extraída del PDF IMSERSO)
  - ../../CIF-OMS/icf_2001_en.pdf            (CIF 2001 oficial en inglés, referencia de códigos)
  - ../../CIF-CY/icf-cy_2007_en.pdf          (CIF-CY 2007 oficial en inglés)

Salidas (junto a este script):
  - ar_code_reconciliation.csv               (una fila por código candidato argentino)
  - ar_code_reconciliation_summary.json      (conteos por estado)

No valida clínicamente los criterios ni importa nada a la base. Todos los
resultados siguen siendo insumos de revisión: `review_status` permanece `pending`
en el inventario original y este cotejo solo explica por qué un código no
coincide con la CIF 2001 en español.

Dependencias: Python 3 y `pypdf`.
"""
import argparse
import csv
import json
import re
from collections import Counter
from pathlib import Path

import pypdf

# La CIF en español (IMSERSO) que usamos como fuente numera distinto de la CIF
# oficial en inglés en un puñado de códigos. El PDF argentino cita los códigos
# oficiales, por lo que hay que mapear la variante en español al código oficial.
# El mapeo vive en un CSV para que sea auditable y reutilizable por el pipeline
# de importación; la fuente original no se renumera.
NUMBERING_MAP = Path(__file__).with_name('cif_numbering_spanish_to_official.csv')


def normalize(code: str) -> str:
    """Deja solo el prefijo b/s/d/e y los dígitos (saca puntos, espacios, etc.)."""
    return re.sub(r'[^bsde0-9]', '', code.lower())


def read_numbering_map(path: Path):
    """Lee el mapeo español→oficial y lo devuelve en ambas direcciones."""
    spanish_to_official = {}
    with path.open(encoding='utf-8-sig', newline='') as fh:
        for row in csv.DictReader(fh, delimiter=';'):
            spanish_to_official[normalize(row['spanish_label'])] = normalize(row['official_code'])
    official_to_spanish = {v: k for k, v in spanish_to_official.items()}
    return spanish_to_official, official_to_spanish


def read_spanish_catalog(base: Path):
    catalog = {}
    for filename in (
        'cif_funciones_corporales.csv',
        'cif_estructuras_corporales.csv',
        'cif_actividades_participacion.csv',
        'cif_factores_ambientales.csv',
    ):
        with (base / 'CIF-OMS' / filename).open(encoding='utf-8-sig', newline='') as fh:
            for row in csv.DictReader(fh, delimiter=';'):
                catalog[normalize(row['codigo'])] = row['titulo']
    return catalog


def read_english_codes(pdf_path: Path):
    """Devuelve (códigos que aparecen como encabezado, códigos mencionados)."""
    reader = pypdf.PdfReader(str(pdf_path))
    text = '\n'.join((page.extract_text() or '') for page in reader.pages)

    def clean(value: str) -> str:
        return value.lower().replace(' ', '')

    headings = {
        clean(m.group(1))
        for m in re.finditer(r'(?m)^\s*([bsde]\s?\d{2,5})\b', text)
    }
    # Coincidencia en cualquier parte del texto, con límites para no confundir
    # d131 con d1313 ni d250 con d2501.
    anywhere = {
        clean(m.group(1))
        for m in re.finditer(r'(?<![A-Za-z0-9])([bsde]\s?\d{2,5})(?![0-9])', text)
    }
    return headings, anywhere


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--candidates', type=Path,
                        default=Path(__file__).with_name('cif_code_unique_candidates.csv'))
    parser.add_argument('--out', type=Path,
                        default=Path(__file__).with_name('ar_code_reconciliation.csv'))
    parser.add_argument('--summary', type=Path,
                        default=Path(__file__).with_name('ar_code_reconciliation_summary.json'))
    args = parser.parse_args()

    base = Path(__file__).resolve().parents[2]  # tools/sources/discapacidad
    spanish_to_official, official_to_spanish = read_numbering_map(NUMBERING_MAP)
    spanish = read_spanish_catalog(base)
    icf2001_headings, icf2001 = read_english_codes(base / 'CIF-OMS' / 'icf_2001_en.pdf')
    cy_headings, cy = read_english_codes(base / 'CIF-CY' / 'icf-cy_2007_en.pdf')

    with args.candidates.open(encoding='utf-8-sig', newline='') as fh:
        candidates = list(csv.DictReader(fh))

    rows = []
    for row in candidates:
        code = normalize(row['code_candidate'])
        in_spanish = code in spanish
        in_icf2001 = code in icf2001
        in_cy = code in cy

        spanish_variant = ''
        if code in official_to_spanish:
            spanish_variant = official_to_spanish[code]

        if in_icf2001:
            status = 'icf_2001' if in_spanish else 'renumbered_spanish_csv'
            note = (
                'Coincide con la CIF 2001 (español y oficial en inglés).'
                if in_spanish
                else f'Código oficial CIF 2001; la fuente en español lo rotula como {spanish_variant}.'
            )
            target = ''
        elif in_cy:
            status = 'icf_cy'
            note = 'Código de la CIF-CY (niños y adolescentes); no existe en la CIF 2001.'
            target = 'CIF-CY 2007'
        else:
            status = 'unresolved_ocr'
            note = 'No aparece en CIF 2001 ni en CIF-CY: probable error de OCR; requiere cotejo visual.'
            target = ''

        rows.append({
            'code_candidate': row['code_candidate'].strip(),
            'normalized': code,
            'pages': row.get('pages', ''),
            'first_context': row.get('first_context', ''),
            'component': code[0] if code else '',
            'in_spanish_cif_2001_csv': int(in_spanish),
            'in_official_icf_2001_en': int(in_icf2001),
            'in_official_icf_cy_2007_en': int(in_cy),
            'spanish_csv_variant': spanish_variant,
            'status': status,
            'catalog_target': target,
            'note': note,
            'review_status': 'pending',
        })

    fieldnames = list(rows[0].keys())
    with args.out.open('w', encoding='utf-8-sig', newline='') as fh:
        writer = csv.DictWriter(fh, fieldnames=fieldnames)
        writer.writeheader()
        writer.writerows(rows)

    counts = Counter(r['status'] for r in rows)
    components = Counter(r['component'] for r in rows if r['status'] in ('icf_cy', 'unresolved_ocr'))
    summary = {
        'source': str(args.candidates),
        'total_candidates': len(rows),
        'by_status': dict(sorted(counts.items())),
        'icf_cy_or_unresolved_by_component': dict(sorted(components.items())),
        'spanish_csv_renumberings': len(spanish_to_official),
        'numbering_map': str(NUMBERING_MAP),
        'note': 'Cotejo automático; no reemplaza la revisión visual ni la validación normativa.',
    }
    args.summary.write_text(json.dumps(summary, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')

    print(json.dumps(summary, ensure_ascii=False, indent=2))
    print(f'\nEscrito: {args.out}')
    print(f'Escrito: {args.summary}')


if __name__ == '__main__':
    main()
