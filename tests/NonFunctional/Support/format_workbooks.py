"""Apply bundled spreadsheet checks without changing any result or formula cache."""
import json, os, runpy, subprocess, sys
from pathlib import Path

root=Path(__file__).resolve().parents[3]
out=root/'docs/testing/non-functional-security-performance'
skill=Path(os.environ.get('KNF_SPREADSHEET_SKILL','C:/Users/Meldian/.codex/plugins/cache/openai-primary-runtime/spreadsheets/26.1205.10035/skills/spreadsheets'))/'container_tools'
# The bundled helper calls POSIX fchmod. Windows preserves native ACLs via os.replace.
if not hasattr(os,'fchmod'):os.fchmod=lambda fd,mode:None
checks=[]
for name,end in [('Test_Cases.xlsx','M'),('Rekap_Hasil_Pengujian.xlsx','H')]:
    roles=['--print-output','Rekap','--print-output','KNF06']
    for key in ['KNF02','KNF04','KNF07','KNF08']:roles+=['--print-input',key]
    sys.argv=[str(skill/'set_default_font.py'),str(out/name),'--middle',*roles]
    runpy.run_path(str(skill/'set_default_font.py'),run_name='__main__')
    args=[sys.executable,str(skill/'check_style.py'),str(out/name),'--middle',*roles,
          '--title','Rekap!B2:I2','--gutter','Rekap!A','--neutral-header','Rekap!B5:I5','--result-body','Rekap!C6:I10',
          '--title','KNF06!B2:E2','--gutter','KNF06!A','--neutral-header','KNF06!B5:E5']
    for key in ['KNF02','KNF04','KNF07','KNF08']:
        args+=['--title',f'{key}!B2:{end}2','--gutter',f'{key}!A','--neutral-header',f'{key}!B8:{end}8',
               '--neutral-header',f'{key}!B5:H5','--result-body',f'{key}!B6:H6']
    commands=[('style',args),('formulas',[sys.executable,str(skill/'check_formulas.py'),str(out/name),
               '--direct-link','Rekap!C6:I9','--subtotal','Rekap!C10:G10']),
              ('worksheet_order',[sys.executable,str(skill/'check_worksheet_order.py'),str(out/name)])]
    for label,args in commands:
        result=subprocess.run(args,capture_output=True,text=True)
        checks.append({'file':name,'check':label,'exit_code':result.returncode,'stdout':result.stdout,'stderr':result.stderr})
        print(name,label,result.returncode)
(out/'spreadsheet_validation.json').write_text(json.dumps(checks,indent=2),encoding='utf-8')
if any(row['exit_code'] for row in checks):raise SystemExit('Pemeriksaan workbook gagal; baca spreadsheet_validation.json.')
