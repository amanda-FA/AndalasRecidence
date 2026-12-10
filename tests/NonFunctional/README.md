# Pengujian Nonfungsional Andalas Residence

Suite ini berdiri terpisah dari `tests/Feature`, `tests/Unit`, dan `phpunit.xml` anggota kelompok. Kode bisnis tidak diubah. Hasil akhir tersimpan pada `docs/testing/non-functional-security-performance/`.

## Folder dan cakupan

| Folder | Tujuan | Kasus |
|---|---|---:|
| KNF02_RolePermission | Enam role, URL langsung, guest, menu, POST/PUT/DELETE, kepemilikan, kesesuaian Spatie | 69 |
| KNF04_MySQLDataIntegrity | CRUD, FK/unique/NULL, relasi modul hunian, UI, rollback, persistensi PDO baru | 20 |
| KNF07_BrowserCompatibility | 12 alur UI pada Chrome, Firefox Playwright, Edge, dan WebKit | 48 |
| KNF08_PasswordProtection | Hash registrasi/petugas, bcrypt, salt, perubahan dan validasi/login password | 10 |
| Support | Guard koneksi, fixture sintetis, lifecycle lingkungan, katalog, penyusun laporan | — |

KNF-06 berstatus **NOT EXECUTED** karena belum ada hosting. Tidak ada automated test/deployment KNF-06 dan tidak masuk total 147 kasus. WebKit bukan Safari asli. GO merupakan role aktual untuk kebutuhan GO/CS; alias General Officer diuji, sedangkan role CS tersendiri tidak tersedia.

## Dependency

- PHP dengan PDO MySQL, Composer/vendor project, PHPUnit project.
- Binary **Oracle MySQL 8.0**. Database utama project memakai MariaDB dan tidak digunakan untuk pengujian ini.
- Node.js/npm dan `@playwright/test` melalui package-lock pada folder KNF07.
- Chrome dan Edge terpasang untuk channel `chrome`/`msedge`. Firefox serta WebKit diperoleh dari Playwright.
- Untuk pembuatan ulang dokumen: Python `python-docx`, Node `@oai/artifact-tool`, serta helper skill Documents/Spreadsheets. Eksekusi pengujian tidak memerlukan dependency pembuat dokumen tersebut.

## Persiapan aman (PowerShell dari root repository)

```powershell
# Tidak memakai atau memulai service MySQL/MariaDB development.
.\tests\NonFunctional\Support\start-mysql.ps1
php tests/NonFunctional/Support/prepare.php
npm ci --prefix tests/NonFunctional/KNF07_BrowserCompatibility
node tests/NonFunctional/KNF07_BrowserCompatibility/node_modules/playwright/cli.js install firefox webkit
```

`start-mysql.ps1 -MySqlBin 'C:/lokasi/MySQL/bin'` dapat digunakan untuk lokasi binary lain. Script memakai datadir baru bernama `andalas-knf-mysql-*` di TEMP, bind `127.0.0.1`, port **33081**, dan tidak menyentuh datadir/service yang ada. Tidak ada `migrate:fresh`, DROP DATABASE, TRUNCATE, atau penghapusan direktori rekursif.

`prepare.php` membuat database **andalas_residence_knf_testing**, kredensial acak dan `.env.testing` lokal, lalu memverifikasi koneksi sebelum migration/seeder. `.env.testing`, `.local`, dan node_modules diabaikan Git. Jangan membagikan kredensial lokal atau menyalin `.env` development menjadi konfigurasi pengujian.

Guard wajib: APP_ENV=testing, KNF_TESTING=1, DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT=33081, DB_DATABASE=andalas_residence_knf_testing. `SELECT DATABASE(), @@port, VERSION()` harus sesuai dan bukan MariaDB. Auth model, session file, cache array, storage dan cache konfigurasi diarahkan khusus pengujian. Key Midtrans kosong dan tidak ada panggilan gateway pada skenario ini.

## Menjalankan individual

```powershell
php vendor/bin/phpunit -c phpunit.non-functional.xml --testsuite KNF02
php vendor/bin/phpunit -c phpunit.non-functional.xml --testsuite KNF04
php vendor/bin/phpunit -c phpunit.non-functional.xml --testsuite KNF08

# Browser, menggunakan akun baru per browser untuk setiap run:
php tests/NonFunctional/KNF07_BrowserCompatibility/seed.php
.\tests\NonFunctional\Support\start-web.ps1
node tests/NonFunctional/KNF07_BrowserCompatibility/node_modules/@playwright/test/cli.js test --config=tests/NonFunctional/KNF07_BrowserCompatibility/playwright.config.cjs
# Tambahkan --project=chrome / firefox / edge / webkit untuk satu browser.
```

Server browser adalah `http://127.0.0.1:8766`. Endpoint `/__knf/health` hanya disediakan router testing dan diverifikasi sebelum **setiap** kasus browser. Jangan mengganti baseURL ke server development. Vite hot file milik pengguna tidak dipakai/diubah; server testing membaca build assets yang tersedia pada `public/build`.

## Menjalankan seluruh suite

Setelah persiapan lingkungan di atas:

```powershell
.\tests\NonFunctional\Support\run.ps1 -Suite all
```

Runner menjalankan 99 kasus backend lalu 48 kasus browser, menyimpan JUnit dan log, memeriksa hasil MySQL browser, serta membandingkan snapshot utama. `-Suite KNF02`, `KNF04`, `KNF07`, atau `KNF08` tersedia. Exit code PHPUnit **1** pada hasil awal pekerjaan ini adalah temuan KNF02-001: kontrol akses memakai implementasi sendiri, belum memakai trait/middleware Spatie. Jangan mengubah assertion atau kode bisnis hanya untuk mendapatkan PASS.

Kasus backend memakai rollback transaksi. Kasus persistensi commit hanya satu akun sintetis, membacanya melalui PDO baru, lalu menghapus akun tersebut berdasarkan primary key. Fixture browser tetap berada pada database khusus testing sebagai bukti dan memakai suffix run berbeda agar dapat dijalankan ulang. Jangan menjalankan `prepare.php` bersamaan dengan suite yang sedang aktif.

## Hasil dan pembuatan laporan

Screenshot dapat langsung dilihat melalui `docs/testing/non-functional-security-performance/Galeri_Screenshot.html` tanpa menyalakan aplikasi/database. Galeri memuat 68 PNG asli dengan filter browser, pencarian ID, pembesaran, dan tautan ukuran asli. `Screenshot_Evidence.md` menampilkan seluruh gambar dalam Markdown. Laporan Word dan Markdown memuat delapan screenshot utama. `build_reports.py` memasang lampiran otomatis; `python tests/NonFunctional/Support/attach_screenshots.py` dapat digunakan untuk memperbarui lampiran pada laporan yang sudah ada. Validasi galeri dapat dijalankan dengan `node tests/NonFunctional/Support/check_screenshot_gallery.cjs`.

- Sumber backend: `backend-junit.xml` dan JSON per ID, dengan binding query disamarkan.
- Sumber browser final: `KNF07_BrowserCompatibility/logs/case-results.json`, `playwright-results.json`, `final-terminal.txt`, screenshot/JSON per ID, CSV unduhan, serta `browser_database_assertions.json`.
- `logs/diagnostic-initial-*` adalah pemeriksaan skrip awal, **bukan** eksekusi final atau temuan bug produk.
- Matriks konfigurasi semua route tersedia di `KNF02_RolePermission/Access_Matrix.md`. Matriks tersebut dibedakan dari 69 kasus akses yang benar-benar dijalankan.
- `main_database_comparison.json` mencatat semua perbedaan snapshot, termasuk perubahan cache/sessions selama aplikasi utama aktif. Snapshot tidak menetapkan proses penyebab perubahan tersebut.

Setelah eksekusi **lengkap**:

```powershell
php tests/NonFunctional/KNF07_BrowserCompatibility/audit.php
php tests/NonFunctional/Support/verify-main.php
python tests/NonFunctional/Support/build_reports.py
node tests/NonFunctional/Support/build_workbooks.mjs
python tests/NonFunctional/Support/format_workbooks.py
```

Gunakan Python/Node bundled Codex bila dependency dokumen tidak tersedia di runtime biasa. `KNF_DOCUMENT_SKILL` dapat menunjuk folder skill Documents; `KNF_ARTIFACT_ROOT` menunjuk folder node_modules runtime artifact. Script dokumen menghentikan proses apabila ID hasil tidak cocok dengan seluruh katalog, sehingga tidak mengarang hasil untuk kasus yang belum dijalankan. Setelah export, jalankan pemeriksaan tata letak DOCX dan helper `set_default_font.py`, `check_style.py`, `check_formulas.py` dari skill Spreadsheets untuk XLSX. Catatan pelaksanaan verifikasi disimpan dalam laporan validasi.

Perhitungan: keberhasilan = PASS/(PASS+FAIL), cakupan = (PASS+FAIL)/147. KNF-06 dikecualikan. Tidak ada uji beban atau SLA kinerja karena target tersebut tidak diberikan pada ruang lingkup pekerjaan ini.

## Menghentikan lingkungan testing

```powershell
.\tests\NonFunctional\Support\stop-web.ps1
php tests/NonFunctional/Support/stop-testing.php
```

Penghentian hanya menyasar PID/router server web yang terverifikasi dan instance MySQL testing setelah guard koneksi. Datadir testing dipertahankan untuk eksekusi ulang. Server development dan data utama tidak dihentikan atau dihapus.
