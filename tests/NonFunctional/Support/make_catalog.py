import json
from pathlib import Path

base = Path(__file__).resolve().parents[1]
cases = []
def add(knf, group, name, expected, params=None, steps=None, note=''):
    count = sum(c['requirement'] == knf for c in cases) + 1
    case = dict(id=f'{knf}-{count:03}', requirement=knf, group=group, name=name,
        purpose=name, precondition='Aplikasi testing localhost, Oracle MySQL KNF terverifikasi, migration dan seeder testing tersedia.',
        test_data='Akun dan data sintetis KNF; password dan kredensial disamarkan.',
        steps=steps or 'Siapkan fixture transaksi testing; jalankan skenario dan verifikasi assertion serta query database.',
        expected=expected, notes=note, params=params or {})
    cases.append(case)

roles = ['Client', 'Admin Layanan', 'Fasilitator', 'Teknisi', 'GO', 'Pimpinan']
homes = ['pendaftaran.create', 'accounts.index', 'gedung.index', 'teknisi.kerusakan.index', 'go.dashboard', 'dashboard.okupansi']
add('KNF02','spatie','Penggunaan Spatie Laravel-Permission dalam kontrol akses','Model menggunakan HasRoles dan middleware role dari Spatie.', steps='Periksa trait model autentikasi, alias middleware role, dan struktur tabel permission.')
for role in roles:
    for owner, route in zip(roles, homes):
        add('KNF02','access',f'{role} mengakses {route}', 'HTTP '+('200' if role == owner else '403'),
            dict(role=role,route=route,status=200 if role == owner else 403), f'Login sebagai {role}; akses URL route {route} langsung; periksa HTTP status.')
for route in homes:
    add('KNF02','guest',f'Guest mengakses {route}','HTTP 302 menuju login.',dict(route=route),f'Akses URL {route} tanpa login; verifikasi redirect login.')
for role, route in zip(roles, homes):
    add('KNF02','menu',f'Pembatasan menu {role}','Menu role sendiri tersedia; menu halaman khusus role lain tidak tersedia.',dict(role=role,route=route,homes=homes),f'Login {role}; render halaman {route}; periksa isi sidebar.')
for role in [r for r in roles if r != 'Admin Layanan']:
    for method in ['POST','PUT','DELETE']:
        add('KNF02','mutation',f'{role} mengirim {method} manajemen akun','HTTP 403 dan data akun tidak berubah.',dict(role=role,method=method),f'Login {role}; kirim request {method} langsung ke endpoint akun; bandingkan data sebelum/sesudah.')
for kind,label in [('document','berkas pendaftaran'),('letter','surat pembayaran'),('photo','foto kerusakan')]:
    add('KNF02','ownership',f'Client mengakses {label} pengguna lain','HTTP 404 tanpa kebocoran data.',dict(kind=kind),f'Buat dua client; login client kedua; akses {label} milik client pertama.')
add('KNF02','inactive','Akun nonaktif ditolak saat login','Login ditolak dan sesi tetap guest.')
add('KNF02','go_alias','Alias General Officer mengakses halaman GO','HTTP 200 pada dashboard GO.')

integrity = [
 ('engine','Koneksi aktual Oracle MySQL','DATABASE() dan @@port sesuai target; VERSION() merupakan Oracle MySQL.'),
 ('user_create','Penyimpanan pengguna baru','Baris pengguna tersimpan dengan foreign key role yang sesuai.'),
 ('user_update','Perubahan data pengguna','Nilai pengguna pada MySQL berubah sesuai input valid.'),
 ('employee_delete','Penghapusan akun petugas','Akun dinonaktifkan; baris dan referensi riwayat tetap tersedia.'),
 ('building_create','Penyimpanan gedung','Data gedung tersimpan dan tampil pada antarmuka Fasilitator.'),
 ('building_update','Perubahan gedung','Nama gedung terbaru konsisten pada MySQL dan UI.'),
 ('building_delete','Penghapusan gedung tanpa dependensi','Gedung kosong terhapus dari MySQL.'),
 ('fk_restrict','Penolakan hapus gedung yang memiliki kamar','Foreign key menolak penghapusan parent yang masih direferensikan.'),
 ('fk_invalid','Penolakan foreign key tidak valid','MySQL menolak referensi role yang tidak tersedia.'),
 ('room_beds','Relasi kamar dan bed','Kamar berkapasitas dua memiliki dua bed terkait.'),
 ('registration','Pendaftaran dan unggah berkas','Pendaftaran, jenis berkas, serta lokasi file tersimpan konsisten.'),
 ('payment','Relasi dan nominal pembayaran','Pembayaran terkait pendaftaran dan ringkasan tagihan sesuai jumlah tersimpan.'),
 ('placement','Relasi penempatan hunian','Penempatan terkait pendaftaran, client, kamar, dan bed yang tepat.'),
 ('damage','Penyimpanan laporan kerusakan','Laporan mengacu pada pelapor dan fasilitas kamar yang sesuai.'),
 ('invalid','Penolakan input tidak valid','Registrasi dengan identitas lebih dari 16 digit ditolak; tidak ada akun baru.'),
 ('unique','Penolakan username duplikat','Unique index MySQL menolak username yang sama.'),
 ('rollback','Rollback transaksi gagal','Semua perubahan dalam transaksi gagal dibatalkan.'),
 ('ui','Konsistensi penempatan pada database dan UI','Nomor kamar/gedung pada UI sama dengan hasil query MySQL.'),
 ('required','Penolakan kolom wajib NULL','Constraint MySQL menolak email NULL.'),
 ('persistence','Persistensi setelah commit dan koneksi baru','Data yang sudah commit tetap terbaca dari koneksi PDO baru; data sintetis kemudian dibersihkan.')]
for group,name,expected in integrity: add('KNF04',group,name,expected)
passwords = [
 ('register','Hash password registrasi Client','Password tersimpan bukan plaintext dan Hash::check berhasil.'),
 ('employee','Hash password pembuatan petugas','Password petugas dari HTTP tersimpan dalam hash yang valid.'),
 ('algorithm','Algoritma hashing dan cost','Hash memakai bcrypt dengan cost sesuai konfigurasi aktual (12).'),
 ('salt','Salt dua akun dengan password sama','Dua hash berbeda dan masing-masing lolos Hash::check.'),
 ('change','Perubahan password','Password baru tersimpan dalam hash dan cocok dengan Hash::check.'),
 ('login_correct','Login dengan password benar','Login berhasil dan sesi terautentikasi.'),
 ('login_wrong','Login dengan password salah','Login ditolak dan sesi tetap guest.'),
 ('login_old','Login password lama setelah perubahan','Password lama ditolak; password baru diterima.'),
 ('hash_wrong','Hash::check menolak password berbeda','Hash::check bernilai false untuk password yang salah.'),
 ('validation','Penolakan password pendek','Registrasi password kurang dari delapan karakter ditolak.')]
for group,name,expected in passwords: add('KNF08',group,name,expected)

browser_cases = [
 ('Landing page','Landing page dan navigasi login/registrasi tampil.'),
 ('Registrasi Client','Registrasi valid tersimpan dan diarahkan ke login.'),
 ('Login benar dan salah','Password salah ditolak dan password benar membuka portal.'),
 ('Dashboard Pimpinan','Dashboard okupansi menampilkan metrik dan menu sesuai role.'),
 ('Form tambah akun','Modal form akun menerima input dan menyimpan petugas baru.'),
 ('Dropdown role','Pilihan role menyaring akun GO sesuai filter.'),
 ('Pencarian akun','Pencarian menampilkan akun yang sesuai kata kunci.'),
 ('Modal detail kamar','Ikon detail membuka modal berisi data kamar.'),
 ('Filter riwayat hunian','Filter selesai menampilkan hanya baris Sudah Check-out.'),
 ('Unggah berkas pendaftaran','Tiga berkas valid terunggah dan pendaftaran tersimpan.'),
 ('Unduh laporan CSV','Unduhan laporan okupansi tersedia dan memiliki isi CSV.'),
 ('Logout','Konfirmasi logout menutup sesi dan menampilkan halaman login.')]
for browser in ['CHROME','FIREFOX','EDGE','WEBKIT']:
    for i,(name,expected) in enumerate(browser_cases,1):
        cases.append(dict(id=f'KNF07-{browser}-{i:03}',requirement='KNF07',group='browser',name=f'{name} pada {browser}',purpose=name,
            precondition=f'Server testing MySQL aktif pada localhost:8766; browser {browser} tersedia; fixture browser terpisah.',
            test_data=f'Akun sintetis khusus {browser}; berkas PNG testing.',steps=f'Jalankan Playwright project {browser.lower()}, skenario {i:03}: {name}; simpan screenshot, trace, versi, dan log.',
            expected=expected,notes='WebKit hanya pengujian awal Safari; bukan Safari asli.' if browser=='WEBKIT' else ('Firefox bawaan Playwright; bukan instalasi Firefox asli.' if browser=='FIREFOX' else 'Browser channel asli.'),params=dict(browser=browser,scenario=i)))
procedures = {
 'engine':'1. Bootstrap aplikasi testing. 2. Jalankan SELECT DATABASE(), @@port, VERSION(), @@version_comment. 3. Bandingkan dengan database dan port KNF serta tolak MariaDB.',
 'user_create':'1. Buat role GO dan pengguna sintetis melalui model Pengguna. 2. Baca kembali baris dari MySQL. 3. Periksa primary key dan foreign key role.',
 'user_update':'1. Buat akun GO sintetis. 2. Ubah nama_lengkap menjadi Nama Baru KNF. 3. Baca fresh model dan assertDatabaseHas nilai terbaru.',
 'employee_delete':'1. Buat akun GO dan Admin Layanan. 2. Login Admin. 3. Kirim DELETE /manajemen-akun/{id}. 4. Periksa HTTP 200, baris tetap ada, status_aktif=false.',
 'building_create':'1. Buat Fasilitator dan gedung putri dua lantai melalui model. 2. Akses GET /gedung. 3. Periksa MySQL dan keberadaan nama gedung pada HTML.',
 'building_update':'1. Buat gedung uji. 2. Ubah nama menjadi Gedung KNF Diperbarui melalui model. 3. Login Fasilitator dan buka /gedung. 4. Cocokkan nama pada UI dan MySQL.',
 'building_delete':'1. Buat gedung tanpa kamar/dependensi. 2. Login Fasilitator. 3. Kirim DELETE /gedung/{id}. 4. Periksa redirect dan ketiadaan baris gedung.',
 'fk_restrict':'1. Buat client, gedung, tipe, kamar, bed, dan penempatan terkait. 2. Kirim SQL DELETE parent gedung. 3. Tangkap SQLSTATE 23000. 4. Periksa parent masih ada.',
 'fk_invalid':'1. Buat pengguna valid. 2. Dalam transaksi, ubah id_role menjadi 2147483647 yang tidak tersedia. 3. Periksa MySQL menolak dengan SQLSTATE 23000.',
 'room_beds':'1. Buat tipe Standar kapasitas dua dan kamar terkait. 2. Baca relasi beds. 3. Bandingkan jumlah dua bed dengan kapasitas tipe kamar.',
 'registration':'1. Buat client pemilik kamar dan client pendaftar baru. 2. Buka periode reguler. 3. POST formulir dengan gedung/tipe valid dan tiga PNG. 4. Periksa redirect pembayaran, satu pendaftaran, tiga relasi berkas, dan file pada storage testing.',
 'payment':'1. Buat pendaftaran terkait client/kamar. 2. Simpan pembayaran menunggu sebesar 1000000. 3. Baca relasi pendaftaran dan PaymentClearanceService.summary(). 4. Periksa total=due=1000000 dan paid=0.',
 'placement':'1. Buat rangkaian client, pendaftaran, gedung, kamar dan dua bed. 2. Simpan penempatan bed pertama. 3. Baca fresh model. 4. Cocokkan ID pendaftaran, client, kamar, dan bed.',
 'damage':'1. Buat client dengan hunian dan fasilitas Lampu. 2. Simpan laporan kerusakan sintetis melalui model. 3. Baca relasi pengguna dan fasilitas. 4. Periksa relasi sesuai fixture.',
 'invalid':'1. POST /register dengan email unik dan identity_number 17 digit. 2. Periksa validation error identity_number. 3. Query MySQL untuk memastikan akun tidak tersimpan.',
 'unique':'1. Buat pengguna dengan username unik. 2. Dalam transaksi, INSERT akun lain dengan username sama dan email berbeda. 3. Tangkap SQLSTATE 23000 dari unique index.',
 'rollback':'1. Mulai transaksi MySQL. 2. Buat pengguna knf_rollback. 3. Picu referensi id_role tidak valid. 4. Tangkap error. 5. Periksa pengguna knf_rollback tidak tersimpan setelah rollback.',
 'ui':'1. Buat penempatan aktif untuk Client. 2. Login Client dan GET /penempatan-kamar. 3. Bandingkan nomor kamar dan nama gedung pada HTML dengan data MySQL.',
 'required':'1. Buat pengguna valid. 2. Dalam transaksi, UPDATE email menjadi NULL. 3. Periksa MySQL menolak kolom wajib dengan SQLSTATE 23000.',
 'persistence':'1. Guard koneksi khusus testing. 2. Commit akun GO sintetis. 3. Buka PDO baru memakai konfigurasi testing. 4. SELECT username berdasarkan primary key. 5. Periksa transaksi selesai dan data cocok. 6. Guard ulang, hapus hanya akun sintetis tersebut.',
 'register':'1. POST /register dengan profil Client reguler dan password sintetis valid. 2. Query akun baru. 3. Bandingkan password tersimpan dengan plaintext hanya di memori. 4. Jalankan Hash::check dan periksa redirect login.',
 'employee':'1. Login Admin Layanan. 2. POST JSON akun GO dengan password sintetis valid. 3. Periksa HTTP 201. 4. Baca akun dan periksa bukan plaintext serta Hash::check=true.',
 'algorithm':'1. Buat akun testing. 2. Jalankan password_get_info pada hash di memori. 3. Bandingkan algoName dengan bcrypt dan cost dengan konfigurasi 12. 4. Simpan hanya algoritma/cost pada bukti.',
 'salt':'1. Buat dua Client dengan password sintetis sama. 2. Bandingkan hash di memori. 3. Periksa hash berbeda. 4. Jalankan Hash::check pada masing-masing akun tanpa menulis hash ke bukti.',
 'change':'1. Login Client sintetis. 2. PUT /pengaturan-profil dengan current_password serta password baru dan konfirmasi. 3. Periksa tidak ada validation error. 4. Hash::check password baru harus true dan password lama false.',
 'login_correct':'1. Buat Client aktif. 2. POST /login dengan email dan password benar. 3. Periksa redirect ke pendaftaran dan sesi terautentikasi.',
 'login_wrong':'1. Buat Client aktif. 2. POST /login dengan password berbeda. 3. Periksa error autentikasi pada email dan sesi tetap guest.',
 'login_old':'1. Ubah password Client melalui endpoint profil. 2. Logout dan buat guard sesi baru. 3. Login memakai password lama, periksa ditolak. 4. Login memakai password baru, periksa diterima.',
 'hash_wrong':'1. Buat akun testing dengan password sintetis. 2. Panggil Hash::check dengan nilai berbeda. 3. Periksa hasil false tanpa mencetak password atau hash.',
 'validation':'1. POST /register dengan password kurang dari delapan karakter dan konfirmasi sama. 2. Periksa error password. 3. Query akun berdasarkan email dan pastikan tidak ada akun baru.'}
browser_steps = [
 '1. Buka /. 2. Periksa HTTP 200, judul Andalas dan link login terlihat. 3. Simpan screenshot landing. 4. Klik Daftar dan periksa form registrasi.',
 '1. Buka /register. 2. Pilih reguler dan isi nama, identitas 16 digit, email unik, nomor telepon, password sintetis dan konfirmasi. 3. Kirim. 4. Periksa redirect login dan pesan berhasil.',
 '1. Buka login manual. 2. Isi email fixture dan password salah. 3. Periksa tetap di login dan simpan bukti penolakan. 4. Login dengan password benar. 5. Periksa redirect pendaftaran.',
 '1. Login sebagai Pimpinan. 2. Buka dashboard okupansi. 3. Periksa konten hunian/okupansi dan menu khusus Pimpinan.',
 '1. Login Admin dan buka Manajemen Akun. 2. Buka modal tambah. 3. Isi akun unik, nomor telepon, role GO dan password sintetis. 4. Simpan bukti formulir. 5. Klik Simpan Akun dan periksa modal tertutup serta pesan berhasil.',
 '1. Login Admin. 2. Pilih GO pada dropdown filter role. 3. Kirim filter dan tunggu respons AJAX. 4. Periksa seluruh sel kolom role pada hasil adalah GO.',
 '1. Login Admin. 2. Isi pencarian dengan username GO fixture browser. 3. Kirim pencarian. 4. Periksa hanya satu baris dengan username tersebut.',
 '1. Login Fasilitator. 2. Buka /kamar?gedung_id=fixture. 3. Klik ikon detail kamar fixture. 4. Periksa modal dan nomor kamar. 5. Simpan screenshot modal. 6. Tutup modal.',
 '1. Login Client dengan penempatan aktif dan riwayat selesai. 2. Buka Penempatan Kamar. 3. Periksa dua baris awal. 4. Pilih filter selesai. 5. Periksa hanya satu baris berstatus selesai terlihat.',
 '1. Login Client pendaftar fixture. 2. Isi jenis kelamin, alamat, periode, gedung dan tipe. 3. Unggah tiga PNG. 4. Centang pernyataan dan simpan screenshot. 5. Kirim formulir. 6. Periksa halaman pembayaran.',
 '1. Login Pimpinan. 2. Buka dropdown Ekspor Laporan Eksekutif. 3. Klik Dataset Spreadsheet (.CSV). 4. Tangkap unduhan. 5. Periksa nama .csv, ukuran dan header/konten hunian. 6. Simpan file sebagai bukti.',
 '1. Login Client dan tunggu halaman selesai dimuat. 2. Buka menu profil lalu Keluar. 3. Konfirmasi Ya, Keluar. 4. Periksa login tampil. 5. Akses URL penempatan langsung dan periksa kembali diarahkan ke login.'
]
for case in cases:
    if case['group'] in procedures: case['steps']=procedures[case['group']]
    if case['requirement']=='KNF07': case['steps']=browser_steps[case['params']['scenario']-1]
    if case['requirement']=='KNF04': case['test_data']='Fixture sintetis KNF: role GO/Fasilitator/Client/Admin sesuai skenario, gedung putri, kamar Standar kapasitas 2, tarif 1000000/tahun, tiga PNG; ID relasi berasal dari MySQL testing.'
    elif case['requirement']=='KNF08': case['test_data']='Akun testing dengan email @example.test; password benar/baru/salah [DISAMARKAN]. Identitas valid 16 digit, nomor telepon 12 digit, kategori reguler; petugas memakai role GO.'
    elif case['group']=='guest': case['test_data']='Tanpa akun dan tanpa sesi login.'
(base/'case-manifest.json').write_text(json.dumps(cases,ensure_ascii=False,indent=2),encoding='utf-8')
print(f'{len(cases)} test cases planned.')
