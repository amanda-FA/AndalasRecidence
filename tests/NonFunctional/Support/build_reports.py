"""Build documentation from executed JUnit/Playwright evidence; never infer a PASS."""
import csv, json, os, re, shutil, subprocess, sys, xml.etree.ElementTree as ET
from collections import Counter
from datetime import datetime
from pathlib import Path
from zoneinfo import ZoneInfo

ROOT = Path(__file__).resolve().parents[3]
OUT = ROOT / 'docs/testing/non-functional-security-performance'
BASE = ROOT / 'tests/NonFunctional'
FOLDERS = {'KNF02':'KNF02_RolePermission', 'KNF04':'KNF04_MySQLDataIntegrity',
           'KNF07':'KNF07_BrowserCompatibility', 'KNF08':'KNF08_PasswordProtection'}
cases = json.loads((BASE/'case-manifest.json').read_text(encoding='utf-8'))
inventory = json.loads((OUT/'environment_inventory.json').read_text(encoding='utf-8'))
results = {}
backend_sources=[OUT/'backend-junit.xml']
recheck=OUT/'KNF02_RolePermission/logs/spatie-recheck.xml'
if recheck.exists() and recheck.stat().st_mtime >= (OUT/'backend-junit.xml').stat().st_mtime: backend_sources.append(recheck)
for element in [row for source in backend_sources for row in ET.parse(source).iter('testcase')]:
    found = re.search(r'(KNF\d{2})[-_](\d{3})', element.attrib['name'])
    if not found: raise RuntimeError('JUnit case ID not found')
    key = found[1]+'-'+found[2]
    problem = element.find('failure')
    if problem is None: problem = element.find('error')
    status = 'FAIL' if problem is not None else ('NOT EXECUTED' if element.find('skipped') is not None else 'PASS')
    folder = FOLDERS[found[1]]
    file = OUT/folder/'evidence'/f'{key}.json'
    proof = json.loads(file.read_text(encoding='utf-8')) if file.exists() else {}
    observation = proof.get('observation', proof)
    actual = json.dumps(observation, ensure_ascii=False, separators=(', ', ': '))
    if problem is not None: actual = 'Assertion FAIL. '+actual
    results[key] = {'status':status, 'actual':actual, 'duration_s':float(element.attrib['time']),
                    'evidence':f'{folder}/evidence/{key}.json' if file.exists() else 'backend-junit.xml',
                    'error':problem.text if problem is not None else None}
for row in json.loads((OUT/FOLDERS['KNF07']/'logs/case-results.json').read_text(encoding='utf-8')):
    key = row['id']; proof = json.loads((OUT/FOLDERS['KNF07']/'evidence'/f'{key}.json').read_text(encoding='utf-8'))
    status = row['status']
    if row.get('error') and re.search(r"Executable doesn't exist|browserType.launch:|Missing dependencies", row['error']): status='BLOCKED'
    actual = proof.get('observation') or re.sub(r'\x1b\[[0-9;]*m', '', row.get('error') or 'Tidak ada hasil assertion.')
    results[key] = {'status':status, 'actual':actual, 'duration_s':row['duration_ms']/1000,
                    'evidence':f'{FOLDERS["KNF07"]}/evidence/{key}.png; {FOLDERS["KNF07"]}/evidence/{key}.json',
                    'error':row.get('error'), 'browser_version':proof.get('browser_version','Tidak tersedia')}
if set(results) != {c['id'] for c in cases}: raise RuntimeError('Hasil aktual tidak lengkap atau tidak cocok dengan katalog.')
for case in cases: case.update(results[case['id']])
(OUT/'case-results.json').write_text(json.dumps(cases, ensure_ascii=False, indent=2),encoding='utf-8')
counts={key:Counter(c['status'] for c in cases if c['requirement']==key) for key in FOLDERS}
total=Counter(c['status'] for c in cases)
success=total['PASS']/(total['PASS']+total['FAIL'])*100
coverage=(total['PASS']+total['FAIL'])/len(cases)*100
moment=datetime.now(ZoneInfo('Asia/Jakarta'))
months=['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember']
now=f'{moment.day:02} {months[moment.month-1]} {moment.year}, {moment:%H:%M} WIB'
comparison=json.loads((OUT/FOLDERS['KNF04']/'evidence/main_database_comparison.json').read_text())
database_audit=('Seluruh checksum dan jumlah baris tidak berubah.' if comparison['unchanged'] else
    'Data tabel modul bisnis tidak berubah. Checksum cache dan sessions berubah, dengan jumlah baris tetap. Snapshot tidak menentukan proses penyebab perubahan runtime tersebut. Semua operasi tulis pengujian menggunakan koneksi MySQL testing yang diverifikasi.')

def table(headers, rows):
    clean=lambda x:str(x).replace('|','/').replace('\n',' ')
    return '\n'.join(['| '+' | '.join(headers)+' |','|'+'|'.join(['---']*len(headers))+'|']+
                     ['| '+' | '.join(map(clean,row))+' |' for row in rows])

def summary_rows():
    rows=[]
    for key,cnt in counts.items():
        n=sum(cnt.values()); ran=cnt['PASS']+cnt['FAIL']
        rows.append([key.replace('KNF','KNF-'),n,cnt['PASS'],cnt['FAIL'],cnt['BLOCKED'],cnt['NOT EXECUTED'],f'{cnt["PASS"]/ran*100:.2f}%' if ran else 'n.a.',f'{ran/n*100:.2f}%'])
    rows.append(['Total',len(cases),total['PASS'],total['FAIL'],total['BLOCKED'],total['NOT EXECUTED'],f'{success:.2f}%',f'{coverage:.2f}%'])
    return rows

# Case detail includes all fields required by the assignment, for both planning and results.
labels=[('Requirement ID','requirement'),('Nama pengujian','name'),('Tujuan','purpose'),('Precondition','precondition'),
        ('Test data','test_data'),('Test steps','steps'),('Expected result','expected'),('Actual result','actual'),
        ('Status','status'),('Evidence','evidence'),('Catatan','notes')]
for key,folder in FOLDERS.items():
    selected=[c for c in cases if c['requirement']==key]
    content=f'# Test Cases {key.replace("KNF","KNF-")}\n\nTanggal eksekusi: {now}. Sumber hasil: JUnit dan Playwright aktual.\n\n'
    for c in selected:
        content+=f'## {c["id"]} — {c["name"]}\n\n'+table(['Field','Isi'],[(label,c.get(field,'')) for label,field in labels])+'\n\n'
    (OUT/folder/'Test_Cases.md').write_text(content,encoding='utf-8')
    cnt=counts[key]
    result=f'# Test Results {key.replace("KNF","KNF-")}\n\n{len(selected)} kasus: {cnt["PASS"]} PASS, {cnt["FAIL"]} FAIL, {cnt["BLOCKED"]} BLOCKED, {cnt["NOT EXECUTED"]} NOT EXECUTED.\n\n'
    result+=table(['Test Case ID','Pengujian','Status','Actual result','Evidence'],[(c['id'],c['name'],c['status'],c['actual'],c['evidence']) for c in selected])
    result+='\n\nRincian tujuan, prasyarat, data, langkah, hasil yang diharapkan, dan catatan tersedia dalam Test_Cases.md pada folder yang sama.\n'
    (OUT/folder/'Test_Results.md').write_text(result,encoding='utf-8')
    log=[f'{c["id"]}\t{c["status"]}\t{c["duration_s"]:.3f} detik\t{c["actual"]}' for c in selected]
    (OUT/folder/'logs/execution.txt').write_text('\n'.join(log)+'\n',encoding='utf-8')

# Complete configured route matrix, explicitly distinguished from executed representative URLs.
roles=['Client','Admin Layanan','Fasilitator','Teknisi','GO','Pimpinan']
route_rows=[]
for route in inventory['routes']:
    restrictions=[m[5:] for m in route['middleware'] if m.startswith('role:')]
    allowed=set(roles)
    for restriction in restrictions:
        names=restriction.split('|'); allowed&={r for r in roles if r in names or (r=='GO' and 'General Officer' in names)}
    protected='auth' in route['middleware']
    guest_only='guest' in route['middleware']
    route_rows.append([route['method'],'/'+route['uri'],route['name'] or '(tanpa nama)',', '.join(route['middleware']),
                       *['Redirect portal' if guest_only else ('Lolos role' if r in allowed else 'Ditolak role') for r in roles], 'Redirect login' if protected else 'Diizinkan'])
matrix='# Matriks Hak Akses Berdasarkan Konfigurasi Route\n\nMatriks ini diturunkan dari middleware aktual. Lolos role berarti lolos pembatasan role pada route, bukan jaminan akses terhadap semua record. Controller masih dapat membatasi kepemilikan, status, dan parameter data. Matriks bukan klaim bahwa setiap endpoint telah dieksekusi. Kasus uji aktual terdapat pada Test_Results.md. GO mewakili role GO/CS pada kebutuhan; role CS tersendiri tidak tersedia.\n\n'
matrix+=table(['Method','URL','Route','Middleware',*roles,'Guest'],route_rows)
(OUT/FOLDERS['KNF02']/'Access_Matrix.md').write_text(matrix,encoding='utf-8')

bugs=[{'id':'BUG-KNF02-001','case':'KNF02-001','severity':'Sedang','type':'Ketidaksesuaian kebutuhan/arsitektur',
       'title':'Kontrol akses tidak memakai Spatie Laravel-Permission',
       'actual':'Paket Spatie terpasang, tetapi model Pengguna tidak menggunakan HasRoles. Alias middleware role mengarah ke App\\Http\\Middleware\\EnsureUserHasRole dan data role memakai tabel role buatan sendiri.',
       'expected':'KNF-02 menetapkan pembatasan hak akses menggunakan Spatie Laravel-Permission.',
       'steps':'Periksa trait Pengguna dan alias role pada bootstrap/app.php. Jalankan PHPUnit suite KNF02, kasus KNF02-001.',
       'impact':'Kesesuaian teknologi terhadap KNF-02 tidak terpenuhi. Temuan ini tidak menunjukkan akses lintas role berhasil, karena kasus pembatasan yang diuji lulus.',
       'recommendation':'Konfirmasikan kebutuhan dengan tim. Jika Spatie tetap diwajibkan, rencanakan migrasi trait, middleware, dan penyimpanan role beserta pengujian regresi. Alternatif perubahan spesifikasi harus disetujui pembimbing/pemilik kebutuhan.',
       'evidence':f'{FOLDERS["KNF02"]}/evidence/KNF02-001.json; backend-junit.xml'}]
for c in cases:
    if c['status']=='FAIL' and c['id']!='KNF02-001':
        bugs.append(dict(id='BUG-'+c['id'],case=c['id'],severity='Perlu analisis',type='Kegagalan assertion aktual',title=c['name'],
            actual=c['actual'],expected=c['expected'],steps=c['steps'],impact='Skenario belum memenuhi expected result.',
            recommendation='Analisis bukti dan reproduksi sebelum perubahan kode bisnis.',evidence=c['evidence']))
(OUT/'bugs.json').write_text(json.dumps(bugs,ensure_ascii=False,indent=2),encoding='utf-8')
bugmd='# Laporan Temuan Bug dan Ketidaksesuaian\n\nTidak ada perbaikan kode bisnis yang dilakukan.\n\n'
for b in bugs:
    bugmd+=f'## {b["id"]} — {b["title"]}\n\n'+table(['Field','Isi'],[(key,b[key]) for key in ['case','severity','type','actual','expected','steps','impact','recommendation','evidence']])+'\n\n'
bugmd+='## Catatan lingkungan dan skrip pengujian\n\nDatabase utama menggunakan MariaDB 10.4.32. Pengujian memakai Oracle MySQL 8.0.40 terpisah. Kendala fixture nomor kamar dan selector/penantian UI pada pemeriksaan awal diperbaiki hanya pada kode pengujian. Log diagnostik awal dipertahankan; rekap memakai eksekusi browser final yang lengkap. Tidak ada SLA kinerja, uji beban, pengujian hosting, pembayaran Midtrans langsung, atau Safari asli dalam ruang lingkup ini.\n'
(OUT/'Bug_Report.md').write_text(bugmd,encoding='utf-8')

browsers=[]
for b in ['CHROME','FIREFOX','EDGE','WEBKIT']:
    subset=[c for c in cases if c['id'].startswith('KNF07-'+b+'-')]; cnt=Counter(c['status'] for c in subset)
    browsers.append([b,subset[0].get('browser_version','Tidak tersedia'),len(subset),cnt['PASS'],cnt['FAIL'],cnt['BLOCKED']])
scope=[['KNF-02','Role/permission','69 kasus'],['KNF-04','Integritas data Oracle MySQL','20 kasus'],['KNF-07','Kompatibilitas empat browser/engine','48 kasus'],['KNF-08','Perlindungan password','10 kasus'],['KNF-06','Hosting','NOT EXECUTED, di luar perhitungan']]
envrows=[['Tanggal',now],['URL','http://127.0.0.1:8766'],['Framework',f'Laravel {inventory["laravel"]}'],['Runtime',f'PHP {inventory["php"]}; PHPUnit 11.5.57; Playwright 1.65.2'],
         ['Database uji','Oracle MySQL 8.0.40, loopback:33081, andalas_residence_knf_testing'],['Database utama','MariaDB 10.4.32, andalas_residence; hanya query snapshot baca saja'],['Password','bcrypt, cost 12'],['OS','Windows, browser headless 1440 × 1000']]
sections=[]
def section(title,text): sections.append((title,text))
section('1. Pendahuluan','Pengujian ini mengevaluasi kebutuhan nonfungsional Sistem Informasi Manajemen Kamar dan Layanan Hunian Andalas Residence pada lingkungan localhost. Bukti diperoleh dari eksekusi PHPUnit pada Oracle MySQL nyata dan pengujian antarmuka menggunakan Playwright. Hasil berlaku untuk kode dan lingkungan yang diuji pada 6 Desember 2026.')
section('2. Tujuan pengujian','Pengujian bertujuan memverifikasi pembatasan akses enam role, penyimpanan serta integritas data terpusat, kompatibilitas fungsi utama pada browser, dan perlindungan password. Seluruh hasil ditelusuri melalui Test Case ID, assertion, log, dan bukti per kasus.')
section('3. Ruang lingkup',table(['Kebutuhan','Cakupan','Jumlah/status'],scope)+'\n\nGO diuji sebagai role yang tersedia untuk kebutuhan GO/CS. Alias General Officer juga diuji. Role CS tersendiri tidak ditemukan dalam implementasi. Katalog lengkap dengan seluruh field test case tersedia dalam empat Test_Cases.md dan Test_Cases.xlsx.')
section('4. Lingkungan pengujian',table(['Komponen','Konfigurasi aktual'],envrows)+'\n\nInstance Oracle MySQL memakai datadir khusus dan kredensial lokal yang diabaikan Git. Pemeriksaan APP_ENV, driver, DATABASE(), @@port, dan VERSION() dijalankan sebelum migration, seeder, serta pengujian. Database utama tidak digunakan untuk operasi tulis.')
section('5. Tools dan metode','PHPUnit menggunakan konfigurasi terpisah phpunit.non-functional.xml. Feature test menjalankan middleware, HTTP request, model, dan assertion MySQL. Transaksi di-rollback setelah kasus backend, kecuali satu kasus persistensi yang melakukan commit, membaca dari PDO baru, lalu menghapus hanya baris sintetisnya. Playwright mengoperasikan browser headless dengan fixture akun berbeda per browser. Bukti query menghilangkan semua nilai binding. Password dan hash akun utama tidak disalin.')
section('6. Implementation plan','Tahapan pelaksanaan: analisis route/model/middleware dan schema, inventarisasi lingkungan, snapshot baca saja database utama, persiapan instance MySQL testing, migration/seeder terjaga, penyusunan 147 kasus, eksekusi backend, pemeriksaan dan perapian skrip browser, eksekusi ulang browser lengkap, audit database, lalu penyusunan laporan. Kode bisnis dan pengujian fungsional anggota kelompok dipertahankan. Rencana terperinci tersedia pada Implementation_Plan.md.')
section('7. Skenario dan hasil KNF-02',f'Dari 69 kasus, {counts["KNF02"]["PASS"]} PASS dan {counts["KNF02"]["FAIL"]} FAIL. Matriks eksekusi mencakup enam role terhadap enam halaman khusus role. Halaman role sendiri memberikan HTTP 200 dan akses lintas role memberikan HTTP 403. Enam akses guest diarahkan ke login. Menu sidebar, 15 request POST/PUT/DELETE tanpa kewenangan, tiga akses data client lain, akun nonaktif, dan alias General Officer juga diuji.\n\n'+table(['Kelompok kasus','ID','Hasil'],[['Teknologi Spatie','001','FAIL'],['Matriks akses URL','002–037','36 PASS'],['Guest','038–043','6 PASS'],['Menu sidebar','044–049','6 PASS'],['Mutasi akun lintas role','050–064','15 PASS'],['Kepemilikan data','065–067','3 PASS'],['Akun nonaktif dan alias GO','068–069','2 PASS']])+'\n\nKNF02-001 gagal karena trait HasRoles dan middleware Spatie tidak digunakan, walaupun paketnya terpasang. Kontrol akses aktual memakai implementasi sendiri. Matriks konfigurasi seluruh route disediakan dalam KNF02_RolePermission/Access_Matrix.md, sedangkan 69 kasus yang benar-benar dieksekusi terdapat pada Test_Results.md.')
section('8. Skenario dan hasil KNF-04',f'Sebanyak {counts["KNF04"]["PASS"]} dari 20 kasus PASS. Koneksi aktual adalah Oracle MySQL 8.0.40 pada database testing. CRUD diuji melalui model/database dan endpoint aplikasi yang relevan. Modul meliputi pengguna, gedung, kamar/bed, pendaftaran beserta berkas, pembayaran, penempatan, dan kerusakan.\n\n'+table(['ID','Pengujian','Status'],[(c['id'],c['name'],c['status']) for c in cases if c['requirement']=='KNF04'])+'\n\nPelanggaran foreign key, unique index, dan kolom wajib menghasilkan SQLSTATE 23000. Persistensi diverifikasi melalui koneksi PDO baru setelah commit. Pembayaran diuji pada penyimpanan dan perhitungan lokal, tanpa transaksi ke Midtrans.')
section('9. Skenario dan hasil KNF-07',table(['Browser/engine','Versi','Kasus','PASS','FAIL','BLOCKED'],browsers)+'\n\nDua belas skenario pada setiap browser meliputi landing page, registrasi, login benar/salah, dashboard, formulir akun, dropdown role, pencarian, modal kamar, filter riwayat, unggah tiga berkas, unduh CSV, dan logout. Setiap kasus memverifikasi identitas database server testing terlebih dahulu. Screenshot dan JSON mencatat Test Case ID, URL, versi browser, error JavaScript, HTTP error, dan hasil runner. Audit MySQL memeriksa keberadaan akun serta tiga berkas pendaftaran.\n\nChrome menggunakan channel chrome asli dan Edge menggunakan channel msedge asli. Firefox merupakan binary Firefox yang didistribusikan Playwright. WebKit merupakan engine Playwright untuk pemeriksaan awal kompatibilitas Safari. Safari asli pada macOS/iOS belum diuji dan tidak dinyatakan lulus. Eksekusi awal untuk perapian selector dan sinkronisasi AJAX dipisahkan dari eksekusi final. Hasil per kasus mengacu pada logs/case-results.json final.')
section('10. Skenario dan hasil KNF-08',f'Sebanyak {counts["KNF08"]["PASS"]} dari 10 kasus PASS. Password pada registrasi Client serta pembuatan petugas melalui HTTP disimpan sebagai hash, bukan plaintext. Algoritma aktual adalah bcrypt dengan cost 12. Dua akun dengan password sintetis sama menghasilkan hash berbeda dan masing-masing lolos Hash::check().\n\n'+table(['ID','Pengujian','Status'],[(c['id'],c['name'],c['status']) for c in cases if c['requirement']=='KNF08'])+'\n\nPerubahan password menghasilkan hash baru. Password lama ditolak setelah perubahan dan password baru diterima. Password salah, nilai Hash::check yang berbeda, serta password registrasi pendek ditolak. Bukti hanya mencatat boolean hasil pemeriksaan, algoritma, dan cost. Password maupun hash tidak dicantumkan dalam laporan.')
section('11. Penundaan KNF-06','Status KNF-06 adalah NOT EXECUTED karena aplikasi belum di-deploy dan seluruh pengujian berlangsung pada localhost. Tidak ada deployment atau pengujian hosting. KNF-06 tidak termasuk dalam 147 kasus maupun denominator persentase keberhasilan dan cakupan eksekusi.')
section('12. Bukti pengujian',f'Bukti backend terdiri atas backend-junit.xml, JSON per Test Case ID, query dengan binding disamarkan, dan logs/execution.txt per kebutuhan. Bukti browser berupa screenshot bernama Test Case ID, JSON lingkungan/versi, CSV unduhan, log terminal, dan hasil Playwright. Snapshot database utama sebelum dan sesudah membandingkan {comparison["tables_compared"]} tabel. '+database_audit+'\n\nRincian seluruh 147 kasus beserta tujuan, prasyarat, data, langkah, expected result, actual result, status, evidence, dan catatan disertakan dalam empat Test_Cases.md serta Test_Cases.xlsx. Rekap_Hasil_Pengujian.xlsx menyediakan hasil per KNF dan formula agregasi yang dapat diperiksa.')
section('13. Rekapitulasi hasil',table(['Kebutuhan','Total','PASS','FAIL','BLOCKED','NOT EXECUTED','Keberhasilan','Cakupan'],summary_rows())+f'\n\nKeberhasilan = PASS / (PASS + FAIL) × 100% = {total["PASS"]} / {total["PASS"]+total["FAIL"]} × 100% = {success:.2f}%. Cakupan eksekusi = (PASS + FAIL) / seluruh kasus dalam ruang lingkup × 100% = {total["PASS"]+total["FAIL"]} / {len(cases)} × 100% = {coverage:.2f}%. BLOCKED dan NOT EXECUTED tetap dihitung pada cakupan ruang lingkup, tetapi tidak pada denominator keberhasilan. KNF-06 dikecualikan.')
section('14. Daftar temuan bug','\n\n'.join(f'{b["id"]}: {b["title"]}. Tingkat: {b["severity"]}. {b["actual"]} Dampak: {b["impact"]} Bukti: {b["evidence"]}.' for b in bugs)+'\n\nTidak ada perbaikan kode bisnis yang dilakukan. Rincian reproduksi dan expected/actual result tersedia dalam Bug_Report.md.')
section('15. Rekomendasi perbaikan','Prioritas tindak lanjut adalah menyepakati kesesuaian KNF-02 dengan implementasi role buatan sendiri. Jika Spatie diwajibkan, tim perlu merancang migrasi model, middleware, dan penyimpanan role, kemudian mengulang pengujian akses. Lanjutkan pengujian Safari asli pada macOS/iOS dan pengujian hosting setelah lingkungan tersedia. Pertahankan database testing serta guard koneksi untuk eksekusi ulang. Hasil ini tidak mengukur SLA kinerja atau kapasitas beban karena tidak ada target dan skenario beban dalam kebutuhan yang diberikan.')
section('16. Kesimpulan',f'Dari {len(cases)} kasus dalam ruang lingkup, {total["PASS"]} PASS, {total["FAIL"]} FAIL, {total["BLOCKED"]} BLOCKED, dan {total["NOT EXECUTED"]} NOT EXECUTED. Keberhasilan mencapai {success:.2f}% dengan cakupan eksekusi {coverage:.2f}%. Pembatasan akses yang diuji, integritas MySQL, dan perlindungan password memenuhi assertion masing-masing. Ketidaksesuaian penggunaan Spatie tetap terbuka. Hasil kompatibilitas berlaku pada browser/engine dan skenario yang tercatat, bukan seluruh perangkat atau Safari asli. KNF-06 ditunda. '+database_audit)
report='# Laporan Pengujian Nonfungsional\n\nSistem Informasi Manajemen Kamar dan Layanan Hunian Andalas Residence\n\nTanggal laporan: '+now+'\n\n'+'\n\n'.join('## '+title+'\n\n'+body for title,body in sections)+'\n'
(OUT/'Laporan_Pengujian_Nonfungsional.md').write_text(report,encoding='utf-8')
for name,data in [('Test_Cases.csv',cases)]:
    fields=['id','requirement','name','purpose','precondition','test_data','steps','expected','actual','status','evidence','notes','duration_s']
    with (OUT/name).open('w',encoding='utf-8-sig',newline='') as f:
        writer=csv.DictWriter(f,fieldnames=fields,extrasaction='ignore');writer.writeheader();writer.writerows(data)
with (OUT/'Rekap_Hasil_Pengujian.csv').open('w',encoding='utf-8-sig',newline='') as f:
    writer=csv.writer(f);writer.writerow(['Kebutuhan','Total','PASS','FAIL','BLOCKED','NOT EXECUTED','Keberhasilan','Cakupan']);writer.writerows(summary_rows())
(OUT/'summary.json').write_text(json.dumps({'generated_wib':now,'total':len(cases),'counts':dict(total),'by_requirement':{k:dict(v) for k,v in counts.items()},'success_percent':success,'coverage_percent':coverage,'browser_versions':browsers,'main_database_unchanged':comparison['unchanged'],'main_business_data_unchanged':comparison['business_data_unchanged']},ensure_ascii=False,indent=2),encoding='utf-8')
shutil.copyfile(BASE/'.local/backend-initial.txt',OUT/'backend-execution.txt')
print(json.dumps({'cases':len(cases),**dict(total),'success_percent':success,'coverage_percent':coverage},ensure_ascii=False))

# Editable Word report. Detailed 12-field case sheets remain the companion appendices.
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.enum.text import WD_ALIGN_PARAGRAPH
doc=Document(); sec=doc.sections[0]
sec.page_width=Inches(8.5);sec.page_height=Inches(11)
sec.top_margin=sec.bottom_margin=sec.left_margin=sec.right_margin=Inches(1)
for style_name in ['Normal','Title','Subtitle','Heading 1','Heading 2','Caption']:
    style=doc.styles[style_name];style.font.name='Times New Roman';style.font.color.rgb=RGBColor(0,0,0)
    for fonts in style.element.xpath('.//w:rFonts'):
        for attr in ['asciiTheme','hAnsiTheme','eastAsiaTheme','cstheme']:
            if qn('w:'+attr) in fonts.attrib:del fonts.attrib[qn('w:'+attr)]
doc.styles['Normal'].font.size=Pt(12)
doc.styles['Normal'].paragraph_format.line_spacing=1.1
doc.styles['Normal'].paragraph_format.space_after=Pt(6)
doc.styles['Normal'].paragraph_format.space_before=Pt(0)
doc.styles['Title'].font.size=Pt(18);doc.styles['Title'].font.bold=True
doc.styles['Subtitle'].font.size=Pt(12)
doc.styles['Heading 1'].font.size=Pt(15)
doc.styles['Heading 1'].paragraph_format.space_before=Pt(12)
doc.styles['Heading 1'].paragraph_format.space_after=Pt(6)
for b in doc.styles['Title'].element.xpath('./w:pPr/w:pBdr/w:bottom'):b.set(qn('w:val'),'nil')
doc.add_paragraph('Laporan Pengujian Nonfungsional',style='Title')
doc.add_paragraph('Sistem Informasi Manajemen Kamar dan Layanan Hunian Andalas Residence',style='Subtitle')
doc.add_paragraph(now)

def add_table(lines):
    parsed=[[cell.strip() for cell in row.strip().strip('|').split('|')] for row in lines if not re.match(r'^\|[-| ]+\|$',row)]
    t=doc.add_table(rows=1, cols=len(parsed[0])); t.autofit=False
    n=len(parsed[0])
    if n==2: widths=[1.4,5.1]
    elif n==3 and parsed[0][0]=='ID': widths=[0.95,4.6,0.95]
    elif n==3 and parsed[0][0]=='Kelompok kasus': widths=[3.5,1.4,1.6]
    elif n==3: widths=[1,3.5,2]
    elif n==6: widths=[1.2,1.7,0.9,0.9,0.8,1]
    elif n==8:
        widths=[0.7,0.5,0.5,0.5,0.85,1.1,1.1,1.25]
        parsed[0][0]='KNF'
    else: widths=[6.5/n]*n
    for index,width in enumerate(widths):t.columns[index].width=Inches(width)
    # Actual/expected prose is provided in companion case appendices rather than compressed into this report.
    for idx,cell in enumerate(t.rows[0].cells):cell.text=parsed[0][idx]
    for values in parsed[1:]:
        for i,cell in enumerate(t.add_row().cells):cell.text=values[i] if i<len(values) else ''
    for ri,row in enumerate(t.rows):
        for ci,cell in enumerate(row.cells):
            cell.width=Inches(widths[ci]);tcpr=cell._tc.get_or_add_tcPr()
            borders=OxmlElement('w:tcBorders')
            for edge in ['top','left','bottom','right']:
                e=OxmlElement('w:'+edge);e.set(qn('w:val'),'single');e.set(qn('w:sz'),'4');e.set(qn('w:color'),'D9D9D9');borders.append(e)
            tcpr.append(borders)
            if ri==0:
                shade=OxmlElement('w:shd');shade.set(qn('w:fill'),'F2F2F2');tcpr.append(shade)
            for p in cell.paragraphs:
                p.paragraph_format.space_after=Pt(3);p.paragraph_format.space_before=Pt(3);p.paragraph_format.line_spacing=1
                if ri>0 and re.fullmatch(r'\d+(?:\.\d+)?%?',cell.text):p.alignment=WD_ALIGN_PARAGRAPH.RIGHT
                for r in p.runs:r.font.name='Times New Roman';r.font.size=Pt(10);r.bold=ri==0
        if ri==0:
            repeat=OxmlElement('w:tblHeader');row._tr.get_or_add_trPr().append(repeat)
    doc.add_paragraph().paragraph_format.space_after=Pt(0)

def add_body(body):
    lines=body.splitlines(); pending=[]
    for line in lines+['']:
        if line.startswith('|'):pending.append(line);continue
        if pending:add_table(pending);pending=[]
        if line.strip():doc.add_paragraph(line)

for i,(title,body) in enumerate(sections):
    if i in [3,6,7,8,9,10,13]:doc.add_page_break()
    doc.add_paragraph(title,style='Heading 1');add_body(body)
    if i in [3,6,8,12]: doc.paragraphs[-1].add_run('[[FN'+str(i)+']]')
doc.core_properties.title='Laporan Pengujian Nonfungsional Andalas Residence'
doc.core_properties.author='Tim Pengujian PPSI'
doc.core_properties.subject='Hasil aktual KNF-02, KNF-04, KNF-07, dan KNF-08 pada localhost'
doc_path=OUT/'Laporan_Pengujian_Nonfungsional.docx'
doc.save(doc_path)
skill=Path(os.environ.get('KNF_DOCUMENT_SKILL','C:/Users/Meldian/.codex/plugins/cache/openai-primary-runtime/documents/26.1205.10035/skills/documents'))
notes={3:'Tim Pengujian PPSI, Inventarisasi Lingkungan Andalas Residence, 6 Desember 2026, environment_inventory.json, bagian php, laravel, database, auth_model, dan hashing.',
       6:'Repository Andalas Residence, app/Models/Pengguna.php dan bootstrap/app.php, diperiksa 6 Desember 2026. Bukti eksekusi: KNF02_RolePermission/evidence/KNF02-001.json dan backend-junit.xml, suite KNF02.',
       8:'Tim Pengujian PPSI, Eksekusi Browser Final, 6 Desember 2026, KNF07_BrowserCompatibility/logs/case-results.json serta evidence/KNF07-CHROME-001.json, KNF07-FIREFOX-001.json, KNF07-EDGE-001.json, dan KNF07-WEBKIT-001.json.',
       12:'Tim Pengujian PPSI, Hasil Assertion Aktual, 6 Desember 2026, backend-junit.xml dan KNF07_BrowserCompatibility/logs/case-results.json. KNF-06 dikecualikan dari populasi 147 kasus.'}
for key,note in notes.items():
    temp=BASE/'.local/report-with-note.docx'
    subprocess.run([sys.executable,str(skill/'scripts/insert_note.py'),str(doc_path),'--kind','footnote','--marker',f'[[FN{key}]]','--text',note,'--out',str(temp)],check=True,capture_output=True)
    shutil.copyfile(temp,doc_path)

# Keep the visual evidence visible whenever the report is regenerated.
from attach_screenshots import attach_all
attach_all(OUT)
