#!/usr/bin/env python3
"""Construye inventarios preliminares a partir del OCR: CIF, CIE-10 y criterios.
No valida semánticamente los códigos: toda fila queda marcada para revisión.
"""
import argparse, csv, json, re
from pathlib import Path

CIF_RE = re.compile(r'(?i)(?<![A-Z0-9])([bsde])\s*[-.]?\s*(\d{2,5})(?:\s*\.\s*(\d{1,2}))?(?!\d)')
CIE_RE = re.compile(r'(?i)(?<![A-Z0-9])([A-Z]\d{2})(?:\.(\d{1,2}))?(?!\d)')

def main():
    p=argparse.ArgumentParser(); p.add_argument('ocr_json',type=Path); p.add_argument('--out',type=Path,required=True); a=p.parse_args()
    data=json.loads(a.ocr_json.read_text(encoding='utf-8')); a.out.mkdir(parents=True,exist_ok=True)
    cif=[]; cie=[]
    for page in data['pages']:
        lines=page['text'].splitlines()
        for i,line in enumerate(lines):
            for m in CIF_RE.finditer(line):
                code=m.group(1).lower()+m.group(2)+(('.'+m.group(3)) if m.group(3) else '')
                cif.append({'page':page['page'],'code_candidate':code,'line':line.strip(),
                    'context_before':lines[i-1].strip() if i else '',
                    'context_after':lines[i+1].strip() if i+1<len(lines) else '',
                    'review_status':'pending'})
            if 21 <= page['page'] <= 24:
                for m in CIE_RE.finditer(line):
                    code=m.group(1).upper()+(('.'+m.group(2)) if m.group(2) else '')
                    cie.append({'page':page['page'],'code_candidate':code,'line':line.strip(),'review_status':'pending'})
    def write(name, rows, fields):
        with (a.out/name).open('w',newline='',encoding='utf-8-sig') as f:
            w=csv.DictWriter(f,fieldnames=fields); w.writeheader(); w.writerows(rows)
    write('cif_code_candidates.csv',cif,['page','code_candidate','line','context_before','context_after','review_status'])
    write('cie10_code_candidates.csv',cie,['page','code_candidate','line','review_status'])
    criteria='\n\n'.join(f'===== PÁGINA {x["page"]} =====\n{x["text"]}' for x in data['pages'] if 18<=x['page']<=20)
    (a.out/'criteria_pages_18_20.txt').write_text(criteria,encoding='utf-8')
    summary={'source_pdf':data.get('source_pdf'),'pages':len(data['pages']),
      'cif_candidate_mentions':len(cif),'cif_distinct_candidates':len({x['code_candidate'] for x in cif}),
      'cie10_candidate_mentions_pages_21_24':len(cie),
      'warning':'OCR candidates only. Not a validated or exhaustive official code inventory.'}
    (a.out/'candidate_summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2),encoding='utf-8')
    print(json.dumps(summary,ensure_ascii=False,indent=2))
if __name__=='__main__': main()
