#!/usr/bin/env python3
"""OCR de documentos CIF escaneados. Conserva texto por página y evidencia.
Uso: python 01_ocr_document.py disp648.pdf --out cif_ar_extraction --dpi 300 --lang spa+eng
"""
from __future__ import annotations
import argparse, csv, json, re, shutil, sys
from pathlib import Path
import fitz
import pytesseract
from PIL import Image

CODE_RE = re.compile(r'(?i)(?<![A-Z0-9])([BSDE])\s*[-.]?\s*(\d{2,5})(?:\s*\.\s*(\d{1,2}))?(?!\d)')

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('pdf', type=Path)
    ap.add_argument('--out', type=Path, default=Path('cif_ar_extraction'))
    ap.add_argument('--dpi', type=int, default=300)
    ap.add_argument('--lang', default='spa+eng')
    ap.add_argument('--psm', type=int, default=6)
    ap.add_argument('--start', type=int, default=1)
    ap.add_argument('--end', type=int)
    args = ap.parse_args()
    if not args.pdf.is_file(): ap.error(f'No existe el PDF: {args.pdf}')
    if shutil.which('tesseract') is None: ap.error('No se encuentra Tesseract en PATH')
    args.out.mkdir(parents=True, exist_ok=True)
    pages_dir = args.out / 'pages'
    pages_dir.mkdir(exist_ok=True)
    doc = fitz.open(args.pdf)
    end = min(args.end or len(doc), len(doc))
    if args.start < 1 or args.start > end: ap.error('Rango de páginas inválido')
    all_pages, occurrences = [], []
    scale = args.dpi / 72
    for page_no in range(args.start, end + 1):
        page = doc[page_no - 1]
        pix = page.get_pixmap(matrix=fitz.Matrix(scale, scale), colorspace=fitz.csGRAY, alpha=False)
        img_path = pages_dir / f'page-{page_no:03d}.png'
        pix.save(img_path)
        img = Image.open(img_path)
        
        try:
            text = pytesseract.image_to_string(img, lang=args.lang, config=f'--oem 1 --psm {args.psm}', timeout=35)
        except RuntimeError as exc:
            text = f'[OCR_TIMEOUT_OR_ERROR: {exc}]'

        (pages_dir / f'page-{page_no:03d}.txt').write_text(text, encoding='utf-8')
        lines = text.splitlines()
        page_codes = []
        for i, line in enumerate(lines):
            for m in CODE_RE.finditer(line):
                code = m.group(1).lower() + m.group(2)
                if m.group(3): code += '.' + m.group(3)
                item = {'page': page_no, 'code_candidate': code, 'line': line.strip(),
                        'context_before': lines[i-1].strip() if i else '',
                        'context_after': lines[i+1].strip() if i+1 < len(lines) else '',
                        'review_status': 'pending'}
                occurrences.append(item); page_codes.append(code)
        all_pages.append({'page': page_no, 'text': text, 'code_candidates': page_codes,
                          'image': str(img_path.relative_to(args.out))})
        print(f'[{page_no}/{end}] OCR listo; {len(page_codes)} menciones candidatas')
    (args.out / 'ocr_full.json').write_text(json.dumps({'source_pdf': args.pdf.name,
        'page_count_pdf': len(doc), 'processed_pages': [args.start, end], 'dpi': args.dpi,
        'language': args.lang, 'pages': all_pages}, ensure_ascii=False, indent=2), encoding='utf-8')
    (args.out / 'ocr_full.txt').write_text('\n\n'.join(f'===== PÁGINA {p["page"]} =====\n{p["text"]}' for p in all_pages), encoding='utf-8')
    with (args.out / 'cif_code_candidates.csv').open('w', newline='', encoding='utf-8-sig') as f:
        fields = ['page','code_candidate','line','context_before','context_after','review_status']
        w = csv.DictWriter(f, fieldnames=fields); w.writeheader(); w.writerows(occurrences)
    summary = {'source_pdf': args.pdf.name, 'pdf_pages': len(doc), 'processed_pages': len(all_pages),
               'dpi': args.dpi, 'language': args.lang, 'candidate_mentions': len(occurrences),
               'distinct_candidate_codes': len({x['code_candidate'] for x in occurrences}),
               'note': 'Los códigos son candidatos OCR, no un inventario validado. Requieren cotejo visual.'}
    (args.out / 'extraction_summary.json').write_text(json.dumps(summary, ensure_ascii=False, indent=2), encoding='utf-8')
    print(json.dumps(summary, ensure_ascii=False, indent=2))

if __name__ == '__main__': main()
