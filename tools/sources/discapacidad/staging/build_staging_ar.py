#!/usr/bin/env python3
"""Construye el staging de la selección argentina (Disposición 648/2015).

Toma el cotejo automático de los 182 candidatos CIF y arma una planilla de
revisión con el término sugerido de la base internacional. No valida el
contenido, no asigna edad y no toca PostgreSQL.

Entradas:
  - ../CIF-AR/cif_ar_extraction/ar_code_reconciliation.csv
  - ../CIF-AR/cif_ar_extraction/cie10_code_unique_candidates.csv
  - ../CIF-AR/disp648.pdf
  - staging_cif_2001.csv / staging_cif_cy.csv (salida de build_staging.py)

Salidas (junto a este script):
  - staging_cif_ar.csv
  - staging_cie10_ar.csv
  - staging_ar_summary.json

Dependencias: Python 3 (sin librerías externas).
"""
import argparse
import csv
import hashlib
import json
import re
from collections import Counter
from pathlib import Path

AR_FIELDS = [
    'catalog',
    'release',
    'permanent_code',
    'source_label',
    'reconciliation_status',
    'base_catalog',
    'base_code',
    'preferred_term',
    'term_status',
    'age_group',
    'age_status',
    'ar_pages',
    'ar_context',
    'source_document',
    'source_sha256',
    'import_status',
    'review_status',
    'reviewed_by',
    'reviewed_at',
    'notes',
]

CIE10_FIELDS = [
    'catalog',
    'release',
    'code',
    'code_normalized',
    'source_label',
    'ar_pages',
    'ar_context',
    'target_system',
    'source_document',
    'source_sha256',
    'import_status',
    'review_status',
    'reviewed_by',
    'reviewed_at',
    'notes',
]


def sha256(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open('rb') as fh:
        for chunk in iter(lambda: fh.read(1024 * 1024), b''):
            digest.update(chunk)
    return digest.hexdigest()


def rel(path: Path, base: Path) -> str:
    return path.resolve().relative_to(base.resolve()).as_posix()


def normalize_code(value: str) -> str:
    return re.sub(r'[^bsde0-9]', '', (value or '').lower())


def normalize_cie10(value: str) -> str:
    return re.sub(r'[^A-Z0-9]', '', (value or '').upper())


def read_csv(path: Path, delimiter=','):
    with path.open(encoding='utf-8-sig', newline='') as fh:
        return list(csv.DictReader(fh, delimiter=delimiter))


def load_base_terms(path: Path):
    return {
        row['permanent_code']: row['preferred_term']
        for row in read_csv(path, delimiter=';')
        if row.get('preferred_term')
    }


def write_csv(path: Path, rows, fields):
    with path.open('w', encoding='utf-8-sig', newline='') as fh:
        writer = csv.DictWriter(fh, fieldnames=fields, delimiter=';', lineterminator='\n')
        writer.writeheader()
        writer.writerows(rows)


def join_notes(notes):
    """Une notas sin duplicar, sin puntos finales y sin separadores vacíos."""
    cleaned = []
    seen = set()
    for note in notes:
        text = re.sub(r'\s+', ' ', note or '').strip().rstrip('.; ')
        if not text:
            continue
        key = text.lower()
        if key in seen:
            continue
        seen.add(key)
        cleaned.append(text)
    return '; '.join(cleaned)


def main():
    parser = argparse.ArgumentParser()
    base = Path(__file__).resolve().parents[1]  # tools/sources/discapacidad
    parser.add_argument('--discapacidad-dir', type=Path, default=base)
    parser.add_argument('--out', type=Path, default=Path(__file__).resolve().parent)
    args = parser.parse_args()

    discapacidad = args.discapacidad_dir
    out = args.out
    out.mkdir(parents=True, exist_ok=True)

    extraction = discapacidad / 'CIF-AR' / 'cif_ar_extraction'
    reconciliation_path = extraction / 'ar_code_reconciliation.csv'
    cie10_path = extraction / 'cie10_code_unique_candidates.csv'
    norm_path = discapacidad / 'CIF-AR' / 'disp648.pdf'

    reconciliation = read_csv(reconciliation_path, delimiter=',')
    cie10 = read_csv(cie10_path, delimiter=',')

    terms_2001 = load_base_terms(out / 'staging_cif_2001.csv')
    terms_cy = load_base_terms(out / 'staging_cif_cy.csv')

    norm_hash = sha256(norm_path)
    norm_doc = rel(norm_path, discapacidad)

    rows = []
    status_counts = Counter()
    blocked = 0
    for item in reconciliation:
        status = item['status']
        status_counts[status] += 1
        code = normalize_code(item['normalized'])
        term = ''
        term_status = 'missing'
        base_catalog = ''
        base_code = ''
        notes = [item.get('note', '').strip()] if item.get('note') else []

        if status in ('icf_2001', 'renumbered_spanish_csv'):
            base_catalog = 'cif-2001'
            base_code = code
            term = terms_2001.get(code, '')
            term_status = 'base_es_suggested' if term else 'missing'
            variant = (item.get('spanish_csv_variant') or '').strip()
            if variant and 'rotula' not in (item.get('note') or ''):
                notes.append(f'la edición española lo rotula {variant}')
        elif status == 'icf_cy':
            base_catalog = 'cif-cy'
            base_code = code
            term = terms_cy.get(code, '')
            term_status = 'base_en_untranslated' if term else 'missing'
            notes.append('código CIF-CY; aplicabilidad etaria pendiente de revisión visual')
        else:
            if not notes:
                notes.append('código sin resolver: bloqueado hasta cotejo visual')
            blocked += 1

        import_status = 'blocked' if status == 'unresolved_ocr' else 'ready_for_review'
        if code.startswith('d'):
            notes.append('edad pendiente de revisión visual en la tabla original')

        rows.append({
            'catalog': 'cif-ar',
            'release': 'disp648-2015',
            'permanent_code': code,
            'source_label': item['code_candidate'].strip(),
            'reconciliation_status': status,
            'base_catalog': base_catalog,
            'base_code': base_code,
            'preferred_term': term,
            'term_status': term_status,
            'age_group': '',
            'age_status': 'pending_visual',
            'ar_pages': item.get('pages', ''),
            'ar_context': item.get('first_context', ''),
            'source_document': norm_doc,
            'source_sha256': norm_hash,
            'import_status': import_status,
            'review_status': 'pending',
            'reviewed_by': '',
            'reviewed_at': '',
            'notes': join_notes(notes),
        })

    codes = [row['permanent_code'] for row in rows]
    duplicates = [code for code, count in Counter(codes).items() if count > 1]
    if duplicates:
        raise ValueError(f'Códigos duplicados en el staging CIF-AR: {duplicates[:10]}')

    cie10_rows = []
    for item in cie10:
        code = item['code_candidate'].strip().upper()
        cie10_rows.append({
            'catalog': 'cif-ar',
            'release': 'disp648-2015',
            'code': code,
            'code_normalized': normalize_cie10(code),
            'source_label': item['code_candidate'].strip(),
            'ar_pages': item.get('pages', ''),
            'ar_context': item.get('first_context', ''),
            'target_system': 'CIE-10',
            'source_document': norm_doc,
            'source_sha256': norm_hash,
            'import_status': 'blocked',
            'review_status': 'pending',
            'reviewed_by': '',
            'reviewed_at': '',
            'notes': 'referencia CIE-10 candidata; requiere revisión profesional y no se carga como equivalente automático',
        })

    write_csv(out / 'staging_cif_ar.csv', rows, AR_FIELDS)
    write_csv(out / 'staging_cie10_ar.csv', cie10_rows, CIE10_FIELDS)

    summary = {
        'review_status': 'pending',
        'cif_ar': {
            'rows': len(rows),
            'unique_codes': len(set(codes)),
            'by_reconciliation_status': dict(sorted(status_counts.items())),
            'blocked': blocked,
            'ready_for_review': len(rows) - blocked,
            'with_base_term': sum(1 for row in rows if row['preferred_term']),
            'without_base_term': sum(1 for row in rows if not row['preferred_term']),
            'age_pending': sum(1 for row in rows if row['age_status'] == 'pending_visual'),
        },
        'cie10': {
            'rows': len(cie10_rows),
            'unique_normalized': len({row['code_normalized'] for row in cie10_rows}),
            'blocked': sum(1 for row in cie10_rows if row['import_status'] == 'blocked'),
        },
        'sources': {
            'disp648_pdf': {'path': norm_doc, 'sha256': norm_hash},
            'reconciliation': {
                'path': rel(reconciliation_path, discapacidad),
                'sha256': sha256(reconciliation_path),
            },
            'cie10_candidates': {
                'path': rel(cie10_path, discapacidad),
                'sha256': sha256(cie10_path),
            },
        },
        'note': 'Staging sin validar. No importar directo a PostgreSQL.',
    }
    (out / 'staging_ar_summary.json').write_text(
        json.dumps(summary, ensure_ascii=False, indent=2) + '\n', encoding='utf-8'
    )

    print(json.dumps(summary, ensure_ascii=False, indent=2))
    print(f'\nEscrito: {out / "staging_cif_ar.csv"}')
    print(f'Escrito: {out / "staging_cie10_ar.csv"}')
    print(f'Escrito: {out / "staging_ar_summary.json"}')


if __name__ == '__main__':
    main()
