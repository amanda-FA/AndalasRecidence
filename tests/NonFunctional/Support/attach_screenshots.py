"""Expose original Playwright screenshots in the report and a complete local gallery."""
import hashlib
import html
import json
import re
from pathlib import Path

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.opc.constants import RELATIONSHIP_TYPE as RT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt
from PIL import Image

ROOT = Path(__file__).resolve().parents[3]
OUT = ROOT / 'docs/testing/non-functional-security-performance'
HEADING = '17. Lampiran Bukti Screenshot'
BEGIN = '<!-- BEGIN KNF SCREENSHOTS -->'
END = '<!-- END KNF SCREENSHOTS -->'
FOLDER = 'KNF07_BrowserCompatibility/evidence'
SELECTED = [
    'KNF07-CHROME-003-password-salah.png',
    'KNF07-CHROME-005-form.png',
    'KNF07-CHROME-009.png',
    'KNF07-CHROME-010-upload.png',
    'KNF07-CHROME-008-modal.png',
    'KNF07-FIREFOX-008-modal.png',
    'KNF07-EDGE-008-modal.png',
    'KNF07-WEBKIT-008-modal.png',
]
PHASES = {1: 'Form registrasi setelah navigasi dari landing page', 2: 'Login setelah registrasi berhasil',
          3: 'Portal setelah login berhasil', 4: 'Dashboard okupansi', 5: 'Tabel akun setelah penyimpanan',
          6: 'Hasil filter role GO', 7: 'Hasil pencarian akun', 8: 'Daftar kamar setelah modal ditutup',
          9: 'Riwayat hunian setelah filter Selesai', 10: 'Pembayaran setelah pendaftaran dikirim',
          11: 'Dashboard setelah unduhan CSV', 12: 'Halaman login setelah logout'}
VARIANTS = {'-landing': 'Landing page', '-password-salah': 'Login dengan password salah',
            '-form': 'Form tambah akun sebelum disimpan', '-modal': 'Modal detail kamar terbuka',
            '-upload': 'Tiga berkas dipilih sebelum pengiriman'}


def link(paragraph, text, target, size=10):
    rid = paragraph.part.relate_to(target, RT.HYPERLINK, is_external=True)
    node = OxmlElement('w:hyperlink'); node.set(qn('r:id'), rid)
    run = OxmlElement('w:r'); props = OxmlElement('w:rPr')
    for tag, attrs in [('w:rFonts', {'w:ascii': 'Times New Roman', 'w:hAnsi': 'Times New Roman'}),
                       ('w:sz', {'w:val': str(size * 2)}), ('w:color', {'w:val': '0563C1'}),
                       ('w:u', {'w:val': 'single'})]:
        element = OxmlElement(tag)
        for key, value in attrs.items(): element.set(qn(key), value)
        props.append(element)
    run.append(props); content = OxmlElement('w:t'); content.text = text; run.append(content)
    node.append(run); paragraph._p.append(node)


def replace_block(path, content):
    text = path.read_text(encoding='utf-8')
    text = re.sub(re.escape(BEGIN) + r'.*?' + re.escape(END), '', text, flags=re.S).rstrip()
    path.write_text(text + '\n\n' + BEGIN + '\n' + content + '\n' + END + '\n', encoding='utf-8')


def attach_all(out=OUT):
    cases = {c['id']: c for c in json.loads((out / 'case-results.json').read_text(encoding='utf-8'))}
    shots = []
    for file in sorted((out / FOLDER).glob('*.png')):
        match = re.fullmatch(r'(KNF07-(CHROME|FIREFOX|EDGE|WEBKIT)-(\d{3}))(.*?)\.png', file.name)
        if not match: continue
        case_id, browser, number, suffix = match.groups()
        case = cases[case_id]
        proof = json.loads((file.parent / f'{case_id}.json').read_text(encoding='utf-8'))
        if proof['runner_status'] != 'passed': raise RuntimeError(f'Bukti bukan hasil final PASS: {case_id}')
        with Image.open(file) as im: width, height = im.size
        shots.append({'file': f'{FOLDER}/{file.name}', 'filename': file.name, 'id': case_id,
                      'browser': browser, 'version': proof['browser_version'], 'status': case['status'],
                      'scenario': case['name'], 'caption': VARIANTS.get(suffix, PHASES[int(number)]),
                      'time_wib': proof['time_wib'], 'width': width, 'height': height,
                      'sha256': hashlib.sha256(file.read_bytes()).hexdigest()})
    if len(shots) != 68: raise RuntimeError(f'Jumlah screenshot aktual berubah: {len(shots)}. Tinjau katalog dahulu.')
    lookup = {s['filename']: s for s in shots}
    for filename in SELECTED:
        if filename not in lookup: raise FileNotFoundError(filename)
    (out / 'screenshot_catalog.json').write_text(json.dumps(shots, ensure_ascii=False, indent=2), encoding='utf-8')

    intro = ('Screenshot berikut berasal dari eksekusi Playwright final yang telah dijalankan. '
             'Seluruh 68 berkas PNG asli dipertahankan, termasuk bukti antara seperti modal terbuka dan berkas dipilih. '
             'Status PASS mengacu pada hasil kasus uji lengkap. Firefox dan WebKit adalah binary/engine Playwright; '
             'WebKit tidak dinyatakan sebagai Safari asli.')
    md = '# Galeri Bukti Screenshot\n\n' + intro + '\n\n[Buka galeri dengan filter](Galeri_Screenshot.html). Klik tautan PNG untuk ukuran asli.\n\n'
    for browser in ['CHROME', 'FIREFOX', 'EDGE', 'WEBKIT']:
        md += f'## {browser}\n\n'
        for shot in [s for s in shots if s['browser'] == browser]:
            md += (f'### {shot["id"]} — {shot["caption"]}\n\n'
                   f'Browser/engine: {browser} {shot["version"]}. Status kasus: {shot["status"]}. '
                   f'Waktu: {shot["time_wib"]} WIB.\n\n'
                   f'![{shot["id"]}: {shot["caption"]}]({shot["file"]})\n\n'
                   f'[PNG ukuran asli]({shot["file"]}) / [Metadata dan hasil assertion]({FOLDER}/{shot["id"]}.json).\n\n')
    (out / 'Screenshot_Evidence.md').write_text(md, encoding='utf-8')

    esc = html.escape
    cards = []
    for shot in shots:
        label = f'{shot["id"]} — {shot["caption"]}'
        cards.append(f'''<article class="card" data-browser="{shot['browser']}" data-search="{esc(label.lower())}">
<h2>{esc(shot['id'])}</h2><p>{esc(shot['caption'])}</p>
<button class="picture" data-view="{esc(shot['file'])}" data-label="{esc(label)}" aria-label="Perbesar {esc(label)}"><img loading="lazy" src="{esc(shot['file'])}" alt="{esc(label)}"></button>
<p class="meta">{esc(shot['browser'])} {esc(shot['version'])} — {esc(shot['status'])}<br>{esc(shot['time_wib'])} WIB</p>
<a href="{esc(shot['file'])}" target="_blank" rel="noopener">Buka PNG ukuran asli</a> / <a href="{FOLDER}/{shot['id']}.json">Metadata kasus</a></article>''')
    template = '''<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bukti Screenshot Pengujian Andalas Residence</title><style>
*{box-sizing:border-box}body{margin:0;background:#f5f7fa;color:#142434;font:16px/1.55 system-ui,Arial,sans-serif}main{max-width:1240px;margin:auto;padding:32px 24px}h1{font-size:30px;line-height:1.2;margin:0 0 16px}h2{font-size:18px;margin:0}a{color:#245bb2}header p{max-width:1000px}.filters{position:sticky;top:0;z-index:2;background:#f5f7fa;padding:14px 0;border-bottom:1px solid #ccd5df}.buttons{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}button,input{font:inherit}button{cursor:pointer;border:1px solid #b3c3d2;border-radius:8px;background:white;padding:8px 14px}button[aria-pressed="true"]{background:#233b50;color:white}input{width:100%;padding:10px 12px;border:1px solid #aebbc8;border-radius:8px}#count{margin:10px 0 0}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:22px;margin-top:24px}.card{background:white;border:1px solid #d7e0e8;border-radius:12px;padding:18px;min-width:0}.card p{margin:8px 0}.picture{display:block;width:100%;padding:0;background:#eef2f6;margin-top:12px;border:1px solid #d6e0e8;overflow:hidden}.picture img{width:100%;height:310px;object-fit:contain;display:block}.meta{font-size:14px;color:#43576a}article[hidden]{display:none}dialog{width:min(1200px,96vw);max-height:95vh;border:0;border-radius:12px;padding:18px}dialog::backdrop{background:#102030c9}.dialog-head{display:flex;align-items:center;gap:16px;justify-content:space-between;margin-bottom:12px}dialog img{display:block;max-width:100%;max-height:76vh;object-fit:contain;margin:12px auto}dialog h2{font-size:17px}.small{font-size:14px}@media(max-width:740px){.grid{grid-template-columns:1fr}main{padding:24px 14px}h1{font-size:25px}.picture img{height:260px}}@media print{.filters{position:static}.picture img{height:auto}.card{break-inside:avoid}}
</style><main><header><h1>Bukti Screenshot Pengujian Andalas Residence</h1><p>__INTRO__</p><p><strong>68 screenshot asli dari 48 kasus browser.</strong> Klik gambar untuk memperbesar, lalu pilih PNG ukuran asli agar dapat melakukan zoom.</p><p><a href="Laporan_Pengujian_Nonfungsional.docx">Laporan Word dengan screenshot</a> / <a href="Screenshot_Evidence.md">Galeri Markdown</a></p><p class="small">Bukti backend: <a href="KNF02_RolePermission/Test_Results.md">KNF-02 akses</a>, <a href="KNF04_MySQLDataIntegrity/Test_Results.md">KNF-04 MySQL</a>, dan <a href="KNF08_PasswordProtection/Test_Results.md">KNF-08 password</a> berupa assertion, query, dan log eksekusi.</p></header>
<section class="filters" aria-label="Filter screenshot"><div class="buttons"><button data-filter="all" aria-pressed="true">Semua (68)</button><button data-filter="CHROME" aria-pressed="false">Chrome (17)</button><button data-filter="FIREFOX" aria-pressed="false">Firefox (17)</button><button data-filter="EDGE" aria-pressed="false">Edge (17)</button><button data-filter="WEBKIT" aria-pressed="false">WebKit (17)</button></div><label for="search">Cari Test Case ID atau nama bukti</label><input id="search" type="search" placeholder="Contoh: KNF07-FIREFOX-008 atau modal"><p id="count" role="status">68 screenshot ditampilkan</p></section>
<section class="grid" aria-label="Screenshot pengujian">__CARDS__</section>
<dialog id="viewer" aria-labelledby="viewer-title"><div class="dialog-head"><h2 id="viewer-title"></h2><button id="close">Tutup</button></div><a id="original" target="_blank" rel="noopener">Buka PNG ukuran asli</a><img id="large" alt=""></dialog></main>
<script>let browser='all';const cards=[...document.querySelectorAll('.card')];const search=document.querySelector('#search');function filter(){let shown=0;const text=search.value.trim().toLowerCase();for(const card of cards){card.hidden=!((browser==='all'||card.dataset.browser===browser)&&card.dataset.search.includes(text));if(!card.hidden)shown++}document.querySelector('#count').textContent=shown+' screenshot ditampilkan'}document.querySelectorAll('[data-filter]').forEach(button=>button.addEventListener('click',()=>{browser=button.dataset.filter;document.querySelectorAll('[data-filter]').forEach(b=>b.setAttribute('aria-pressed',String(b===button)));filter()}));search.addEventListener('input',filter);const dialog=document.querySelector('#viewer');document.querySelectorAll('[data-view]').forEach(button=>button.addEventListener('click',()=>{document.querySelector('#viewer-title').textContent=button.dataset.label;const image=document.querySelector('#large');image.src=button.dataset.view;image.alt=button.dataset.label;document.querySelector('#original').href=button.dataset.view;dialog.showModal()}));document.querySelector('#close').addEventListener('click',()=>dialog.close());</script></html>'''
    (out / 'Galeri_Screenshot.html').write_text(template.replace('__INTRO__', esc(intro)).replace('__CARDS__', '\n'.join(cards)), encoding='utf-8')

    report = out / 'Laporan_Pengujian_Nonfungsional.md'
    block = f'## {HEADING}\n\nDelapan bukti utama ditampilkan di bawah. [Seluruh 68 screenshot tersedia pada galeri](Galeri_Screenshot.html) dan [galeri Markdown](Screenshot_Evidence.md).\n\n'
    for filename in SELECTED:
        shot = lookup[filename]
        block += f'### {shot["id"]} — {shot["caption"]}\n\n![{shot["caption"]}]({shot["file"]})\n\nSumber: [{filename}]({shot["file"]}). Browser/engine {shot["browser"]} {shot["version"]}, status kasus {shot["status"]}.\n\n'
    replace_block(report, block)

    doc_path = out / 'Laporan_Pengujian_Nonfungsional.docx'
    doc = Document(doc_path)
    body = doc.element.body
    nodes = list(body)
    for index, node in enumerate(nodes):
        if ''.join(node.xpath('.//w:t/text()')) == HEADING:
            start = index - 1 if index and nodes[index-1].xpath('.//w:br[@w:type="page"]') else index
            for old in nodes[start:]:
                if old.tag != qn('w:sectPr'): body.remove(old)
            break
    for i, filename in enumerate(SELECTED):
        shot = lookup[filename]
        doc.add_page_break()
        if i == 0:
            doc.add_paragraph(HEADING, style='Heading 1')
            p = doc.add_paragraph('Delapan screenshot utama dari eksekusi aktual dilampirkan. ')
            link(p, 'Buka seluruh 68 screenshot pada galeri', 'Galeri_Screenshot.html', size=12)
            p.add_run('. Berkas PNG asli tetap tersedia untuk diperbesar.')
        title = doc.add_paragraph(f'{shot["id"]} — {shot["caption"]}', style='Heading 2')
        title.paragraph_format.keep_with_next = True
        meta = doc.add_paragraph(f'{shot["browser"]} {shot["version"]}. Status kasus: {shot["status"]}. Waktu: {shot["time_wib"]} WIB.')
        meta.paragraph_format.keep_with_next = True
        for run in meta.runs: run.font.size = Pt(10)
        image_paragraph = doc.add_paragraph()
        image_paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
        image_paragraph.paragraph_format.line_spacing = 1
        image_paragraph.paragraph_format.keep_with_next = True
        scale = min(6.45 / shot['width'], 6.0 / shot['height'])
        picture = image_paragraph.add_run().add_picture(str(out / shot['file']), width=Inches(shot['width'] * scale), height=Inches(shot['height'] * scale))
        picture._inline.docPr.set('descr', f'{shot["id"]}: {shot["caption"]}. Screenshot asli Playwright.')
        caption = doc.add_paragraph('Sumber PNG asli: ')
        for run in caption.runs: run.font.size = Pt(10)
        link(caption, shot['filename'], shot['file'])
    doc.save(doc_path)

    results_path = out / 'KNF07_BrowserCompatibility/Test_Results.md'
    text = results_path.read_text(encoding='utf-8')
    for case in [c for c in cases.values() if c['requirement'] == 'KNF07']:
        key = case['id']
        text = text.replace(f'{FOLDER}/{key}.png; {FOLDER}/{key}.json', f'[Lihat screenshot](evidence/{key}.png); [Metadata](evidence/{key}.json)')
    results_path.write_text(text, encoding='utf-8')
    replace_block(results_path, '## Screenshot yang dapat langsung dibuka\n\n[Galeri seluruh 68 screenshot](../Galeri_Screenshot.html) / [Screenshot dalam Markdown](../Screenshot_Evidence.md).')
    validation_path = out / 'artifact_validation.json'
    if validation_path.exists():
        validation = json.loads(validation_path.read_text(encoding='utf-8'))
        validation.update(screenshot_files=68, screenshot_images_embedded_in_docx=8, docx_all_pages_visually_reviewed=False, docx_pages=None)
        for name in ['Laporan_Pengujian_Nonfungsional.docx', 'Laporan_Pengujian_Nonfungsional.md', 'Galeri_Screenshot.html', 'Screenshot_Evidence.md']:
            data = (out / name).read_bytes()
            validation['outputs'][name] = {'bytes': len(data), 'sha256': hashlib.sha256(data).hexdigest()}
        validation_path.write_text(json.dumps(validation, indent=2), encoding='utf-8')
    print('68 screenshot tersedia di galeri; 8 screenshot asli terpasang pada laporan Word dan Markdown.')


if __name__ == '__main__': attach_all()
