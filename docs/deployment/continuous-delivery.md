# Continuous Delivery Andalas Residence

Implementasi ini hanya mendukung manual `workflow_dispatch` dari `main`. Default `dry_run=true`. CI yang ada tidak diubah. Revisi lokal 13 Desember 2026 belum dideploy: koneksi SSH read-only mengalami timeout saat banner exchange. GET stateless `/up` dan manifest build production menghasilkan HTTP 200, tetapi tidak membuktikan deployment baru atau konsistensi seluruh aplikasi. Tidak ada deployment, akses langsung database production, commit, push, atau merge dalam investigasi ini.

Pembaruan mode Diagnostics dan Recovery manual masih lokal sampai mendapat persetujuan commit/push. Dry Run #9 pada commit d3c2462 berhasil menurut laporan pengguna. Mode baru belum dijalankan pada hosting. SSH laptop tidak diperlukan untuk operasi melalui runner GitHub yang memiliki akses SSH terverifikasi.

## Keputusan final review

| Temuan | Risiko | Penanganan dan batasnya |
|---|---|---|
| Empat repository variables sulit diperbarui operator | Sedang | Ganti dengan input dispatch untuk sisa byte, inode, konfirmasi kuota dan PHP web. Timestamp berasal dari record dispatch GitHub, bukan input bebas. Validitas tetap 15 menit. |
| Kuota digunakan bersama tiga website | Tinggi | Kuota akun dari hPanel wajib dikonfirmasi ulang. `df` hanya pemeriksaan tambahan filesystem. Staging, backup, recovery dan margin tetap dihitung. |
| Session database dapat menulis saat GET homepage/login | Tinggi | Default HTTP hanya `/up` dan aset build; route/global middleware diperiksa agar tidak mengandung StartSession. Homepage/login hanya opt-in eksplisit. Tidak mengubah driver session atau environment. |
| Putus SSH/cancel dapat memotong aktivasi | Tinggi | Worker `nohup` terpisah, deadline GNU timeout, lock server, journal privat, monitor runner, rollback pada TERM dan perintah pemulihan manual. SIGKILL/host mati tetap membutuhkan operator. |
| Rollback gagal tetapi layanan dibuka | Tinggi | Maintenance dipasang sebelum restore dan dipertahankan bila backup/cache/health pemulihan gagal. Tidak ada best-effort `up` setelah kegagalan rollback. |
| Secrets tingkat repository dapat dipakai workflow lain | Tinggi, perlu tindakan owner | Job memakai environment `production`. Owner perlu memindahkan enam secrets ke environment, menghapus salinan repository, membatasi hanya branch main dan melindungi perubahan main/workflow. Kode tidak dapat membuktikan bahwa salinan repository sudah dihapus. |
| API policy GitHub tidak selalu menyertakan jenis branch/tag | Sedang | Gate memeriksa satu pola tepat main dan menolak tag bila jenis dilaporkan. Jika jenis tidak tersedia, log menyatakan keterbatasan; owner wajib memverifikasi jenis BRANCH melalui Settings. Tidak menganggap field yang hilang sebagai bukti branch. |
| Runtime/permission/tool Hostinger belum diuji | Tinggi, belum terbukti | Preflight menolak prasyarat yang tidak cocok. Wajib dry run terotorisasi dan uji operasional terkontrol sebelum klaim siap produksi. |

## File implementasi

| File | Fungsi |
|---|---|
| `.github/workflows/deploy.yml` | Manual trigger/input, environment, permission, setup runner dan cleanup |
| `docs/deployment/continuous-delivery.md` | Keputusan, konfigurasi, operasi, pemulihan dan batas validasi |
| `scripts/deployment/ci_gate.py` | Main SHA, CI sukses yang tepat, environment policy, input kuota, artifact/digest |
| `scripts/deployment/payload.py` | Ekstraksi aman, allowlist source, vendor produksi, inventory/checksum |
| `scripts/deployment/runner.sh` | SSH strict, preflight, dry run/upload, peluncuran dan monitor worker |
| `scripts/deployment/monitor.sh` | Polling berbatas waktu, reconnect/backoff dan hasil UNKNOWN tanpa relaunch otomatis |
| `scripts/deployment/common.sh` | Path tetap, layout, kuota, cache file, maintenance dan journal |
| `scripts/deployment/preflight.sh` | Prasyarat server, platform, migration, kapasitas dan inode |
| `scripts/deployment/read_only.php` | Environment/config consistency, PHP/extensions, transaksi SELECT read-only, bootstrap dan middleware /up |
| `scripts/deployment/verify_files.php` | Checksum staging/live dan manifest/aset Vite |
| `scripts/deployment/backup.sh` | Backup terverifikasi sebelum perubahan aplikasi |
| `scripts/deployment/deploy.sh` | Worker, aktivasi, lock, status, failure trap, pemulihan manual |
| `scripts/deployment/status.php` | Validasi identitas journal, observasi PID/start time, hasil tidak pasti tanpa false interrupted |
| `scripts/deployment/diagnostics.sh` | Snapshot proses melalui Bash /proc, observasi HTTP stateless dan guard di bawah lock |
| `scripts/deployment/diagnostics.php` | Journal mentah, backup/checksum/current/build dan laporan tersanitasi GO/NO-GO/UNKNOWN |
| `scripts/deployment/operations.sh` | Jalur runner Diagnostics dan Recovery eksplisit memakai SSH/cleanup yang sama |
| `scripts/deployment/transfer.sh` | Upload terkompresi, partial staging privat, progress/statistik dan retry transport berbatas waktu |
| `scripts/deployment/rollback.sh` | Restore source/vendor/build/aset/state, cache dan health versi lama |
| `scripts/deployment/health-check.sh` | /up, manifest/JS/CSS; homepage/login opt-in |
| `scripts/deployment/tests/test_delivery.py` | Pengujian offline gate/artifact/filesystem, kegagalan, worker dan recovery |
| `scripts/deployment/tests/test_runtime.py` | Lock Linux sebenarnya, startup/preflight/backup failure, status, timeout dan reconnect |
| `scripts/deployment/tests/test_diagnostics.py` | Diagnostik tanpa perubahan file, unsafe history, locked recheck, routing mode dan recovery aktual pada fixture sintetis |
| `scripts/deployment/tests/test_transfer.py` | Budget/retry, deadline, rsync nyata yang diputus/dilanjutkan dan inspeksi staging parsial |
| `scripts/deployment/tests/Dockerfile` | Linux PHP 8.3 terisolasi; image digest dan checksum actionlint dipin |
| `scripts/deployment/tests/validate.sh` | Bash/PHP syntax, ShellCheck, actionlint, seluruh regression CD dan whitespace |

Pemisahan ini menjaga Bash untuk filesystem/SSH, Python untuk API/ZIP di runner dan PHP untuk kompatibilitas Laravel/MySQL. Tidak menambahkan Python/Node pada hosting. Tidak ada konfigurasi database baru atau perubahan CI/migration/aplikasi.

## GitHub: tindakan owner satu kali

Enam repository secrets sudah dikonfigurasi menurut konfirmasi pengguna: `SSH_HOST`, `SSH_PORT`, `SSH_USERNAME`, `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`, `DEPLOY_PATH`. Tidak perlu key baru dan jangan mengirim nilainya melalui chat/log.

Sebelum workflow dipakai, owner perlu:

1. Membuat environment bernama persis `production` dengan Deployment branches and tags: Selected branches and tags, **satu rule jenis Branch bernama main**, tanpa wildcard/tag. Gate membaca environment ini dan menolak jika konfigurasi yang dilaporkan tidak sesuai. Rule type yang tidak dikembalikan API harus diverifikasi manual di Settings.
2. Memindahkan enam nilai yang sama menjadi environment secrets, lalu menghapus salinan repository secrets. Selama salinan repository masih ada, workflow lain pada branch lain tetap berpotensi mengaksesnya. Referensi `secrets.*` pada job akan memakai environment secrets ketika tersedia; gate tidak bisa memverifikasi asal scope nilai tersebut.
3. Melindungi main dari push langsung/perubahan workflow tanpa review. Pertimbangkan CODEOWNERS/reviewer yang sesuai; required reviewers environment dan pembatasan bypass jika tersedia dalam paket/visibilitas repository. Jika fitur protection tidak tersedia, jangan menganggap pembatasan kode setara dengannya; owner perlu menyelesaikan kontrol akses sebelum penggunaan.
4. Mereview dan menyetujui commit/push/merge secara terpisah. Perubahan lokal ini tidak menjalankan tindakan tersebut.

Token workflow hanya `contents: read` dan `actions: read`; tidak ada PAT atau API write. Constant concurrency `cancel-in-progress: false` dan flock server melindungi dari aktivasi tumpang tindih. Perubahan manual di luar workflow tetap harus dikoordinasikan. Third-party actions dipin SHA, checkout tidak menyimpan credential Git.

## Input setiap dispatch dan kuota

Empat `DEPLOY_ACCOUNT_*`/`DEPLOY_WEB_PHP_VERSION` repository variables sebelumnya tidak lagi digunakan. Tidak perlu akses Settings setiap rilis.

| Input | Cara isi |
|---|---|
| `mode` | Default delivery; diagnostics untuk inspeksi baca; recovery hanya untuk pemulihan yang diotorisasi |
| `recovery_target` | Hanya recovery: basename staging tepat `<SHA>-<CD_RUN_ID>-<ATTEMPT>` dari laporan diagnostik |
| `recovery_confirmation` | Hanya recovery: teks persis `RECOVER <recovery_target>` |
| `dry_run` | Pertahankan true untuk pemeriksaan awal |
| `account_free_bytes` | Sisa kuota seluruh akun dalam BYTE, integer positif tanpa separator |
| `account_free_inodes` | Sisa inode seluruh akun, integer positif tanpa separator |
| `quota_confirmed` | Centang hanya sesudah memeriksa kuota terbaru akun melalui hPanel/provider |
| `web_php_version` | Pilih 8.2 atau 8.3 sesudah memverifikasi versi PHP WEBSITE; default unconfirmed akan ditolak |
| `check_session_pages` | Default false; true menambahkan GET homepage/login yang dapat menulis session framework |

Byte/inode boleh kosong pada UI hanya untuk Diagnostics. Gate/runner tetap mewajibkan angka positif, quota_confirmed dan snapshot segar untuk delivery/recovery. Diagnostics wajib dry_run=true dan check_session_pages=false. Recovery wajib dry_run=false, target dan konfirmasi khusus; pilihan mode lain tidak memanggil --recover.

Snapshot pengguna: Cloud Startup 100 GB total, 0,91 GB terpakai, 99,09 GB tersedia; 2.000.000 inode total, 17.769 terpakai dan 1.982.231 tersedia; tiga website berbagi akun. Aplikasi sekitar 239 MB dan public_html 8 MB saat audit. Angka ini **bukan default atau kuota permanen**. Bila hPanel membulatkan unit GB/GiB, pastikan unit konversi dan gunakan nilai konservatif; jangan melebihkan ruang tersedia.

GitHub `created_at` record dispatch menjadi timestamp konfirmasi. Gate memvalidasi record yang sama dengan run/SHA/main, angka positif, confirmation dan versi PHP. Runner dan server memeriksa umur maksimum 900 detik termasuk antrean/setup/upload. Konfirmasi kedaluwarsa berarti periksa ulang kuota dan **dispatch baru**; rerun record lama tidak memperbarui timestamp. Jangan melemahkan pemeriksaan agar antrean lolos.

Kebutuhan ruang mencakup staging + dua ukuran backup (backup dan recovery copy) + margin 25% dari staging/backup + 64 MiB. Inode dihitung dengan komponen yang sama dan margin 25% + 1024. Snapshot akun dan ruang/inode filesystem harus sama-sama cukup. Staging yang sudah terupload dikurangi hanya dari kebutuhan filesystem tambahan, bukan dari snapshot akun awal. Perubahan pemakaian tiga website setelah snapshot tetap risiko; tidak ada API kuota Hostinger otomatis yang diasumsikan tersedia. Backup/staging lama tidak dihapus otomatis.

## PHP, dependency dan prasyarat

PHP CLI yang dilaporkan adalah 8.2.36; alternatif 8.3 tersedia di `/opt/alt/php83/usr/bin/php`. Untuk web 8.2 gunakan command php yang cocok; untuk web 8.3 gunakan path tersebut. Script tidak mengubah runtime, php.ini maupun konfigurasi hosting. Dependency runner dipasang dari composer.lock pada minor PHP yang dikonfirmasi, `--no-dev --no-scripts --no-plugins`, lalu check-platform-reqs. Server memeriksa actual PHP minor/extensions dan platform dependency lama serta staging. Tidak menggunakan composer update atau ignore-platform-reqs.

Prasyarat yang belum dibuktikan melalui Hostinger:

- PHP/Composer 2 entrypoint, rsync, flock dengan `--conflict-exit-code`, curl, GNU timeout/nohup dan coreutils GNU (termasuk realpath/stat/du/df/find/sort/xargs/sha256sum/base64), awk/grep dan permission yang diperlukan tersedia. Kehadiran utilitas bukan bukti filesystem mendukung flock: kegagalan operasional lock tetap menghentikan worker sebelum aktivasi.
- Root hanya `/home/u977213750/domains/andalasresidence.hannahguesthouse.id`, application `laravel`, web `public_html`, state `.delivery` privat di luar public_html. Root/managed unit kanonik tanpa symlink; semua unit aktivasi pada filesystem sama.
- `public_html/index.php` mempertahankan `usePublicPath(__DIR__)`, autoload/bootstrap `../laravel/...` dan include `../laravel/storage/framework/maintenance.php` **sebelum autoload/bootstrap**. HTTP harus 503 setelah rendered maintenance. Script menolak ketidakcocokan dan tidak mengganti entrypoint otomatis.
- `public_html/storage/gedung` tetap symlink ke `laravel/storage/app/public/gedung`. .env, APP_KEY, storage, .git, index.php, .htaccess dan konfigurasi Midtrans dipertahankan; fingerprint dibandingkan. File mode salinan memakai cp -a/rsync, direktori runtime harus tetap writable. Semantik permission/symlink Unix belum dibuktikan oleh simulasi Windows.
- Environment/cache produksi konsisten untuk APP_ENV=production, APP_KEY, APP_URL, database, session, file maintenance dan Midtrans. DB URL/socket khusus belum didukung dan ditolak. Semua migration target sudah applied; file migration lama tidak berubah/dihapus.
- Bootstrap/provider dan event health /up perlu aman di lingkungan nyata. Pemeriksaan middleware memastikan StartSession tidak terpasang pada /up; bukan bukti bahwa setiap custom provider/event tidak memiliki side effect.

## CI dan artifact

Hanya SHA main saat ini diterima; CI harus push main, workflow ID/path ci.yml, head_repository sama, head_sha sama. Run terbaru yang cocok harus completed/success. Tidak memilih PR artifact atau run sukses lama untuk menutupi run baru yang gagal/berjalan. Gate diulang setelah staging dan sebelum launch; perubahan main setelah pemeriksaan terakhir masih merupakan jendela race kecil, bukan penguncian main.

Artifact tepat satu bernama `vite-build-<SHA>` dari run tersebut, belum expired, digest SHA-256 dibandingkan dengan ZIP hasil download. Request redirect download tidak membawa Authorization GitHub. Traversal, path absolut/Windows, duplicate/symlink ZIP, ukuran berlebihan, executable PHP/.env dan manifest/aset tidak valid ditolak. Payload memakai source tracked allowlist dan vendor produksi, bukan .env/storage/.git/tests/CI. Cache bootstrap runner tidak disalin selain placeholder. Seeder/factory hanya file, tidak dijalankan.

## Session dan database

GET homepage/login Laravel melalui web middleware bisa membuat atau memperbarui row sessions walaupun tanpa login. Karena default session aplikasi database, kebijakan awal menolak driver itu agar janji health tanpa write tidak dilanggar. Penolakan tersebut sekarang diganti health stateless, sesuai persetujuan pengguna.

Default health: bootstrap Console, periksa route dan middleware global/route `/up` tidak memakai StartSession, SELECT read-only, kemudian HTTP `/up`, manifest dan JS/CSS. Session driver database dipertahankan. Bila `check_session_pages=true`, GET `/` dan `/login` juga harus 200; Laravel dapat menulis session. Tidak ada credential user atau payload bisnis yang dikirim. Pemeriksaan opsional itu berjalan pada deployment aktual/rollback, bukan pada dry run.

Probe PDO dan koneksi Laravel menjalankan SET TRANSACTION READ ONLY, transaksi SELECT dan rollback transaksi. Probe inspect pada dry run tidak bootstrap aplikasi/Artisan; memuat autoload dan konfigurasi yang ada. Credential dibaca hanya di server ketika workflow kelak dijalankan dan tidak diekspor ke runner/log. Read-only pada koneksi probe tidak mengubah mode database secara global, juga tidak mengendalikan koneksi lain dari provider/HTTP. Tidak ada migrate/fresh/reset/wipe/seed. Backup file bukan backup database. Pending/changed migration membutuhkan review/persetujuan terpisah.

## Dry run

Setelah owner menyelesaikan kontrol GitHub dan workflow kelak tersedia di main:

1. Tunggu CI push main sukses untuk SHA main yang sama; artifact masih tersedia.
2. Periksa kuota akun dan PHP website. Buka Actions > Continuous Delivery > Run workflow, branch main.
3. Pilih mode=delivery. Isi byte/inode aktual, konfirmasi kuota, pilih PHP web, pertahankan dry_run=true dan check_session_pages=false.
4. Tinjau preflight/platform/migration/kebutuhan kapasitas serta preview rsync. Jika blocked, perbaiki penyebab; jangan melewati guard.

Dry run membuat dependency/payload pada runner dan men-stream script baca melalui SSH stdin. Tidak membuat staging/state/backup server, maintenance atau cache, tidak menjalankan Artisan/migration, rsync hanya --dry-run tanpa --delete. SSH dapat tercatat di log sistem hosting. Dry run sukses belum menguji aktivasi, cache rebuild, PHP website atau rollback produksi.

## Diagnostics melalui GitHub Actions

Setelah revisi disetujui dan tersedia di main, buka Actions > Continuous Delivery > Run workflow:

1. Branch main; mode=diagnostics.
2. dry_run=true, web_php_version=8.3, check_session_pages=false.
3. Biarkan recovery_target/recovery_confirmation kosong. Byte/inode boleh kosong dan quota_confirmed=false.
4. Jalankan workflow. Baca log langkah SSH dan Job Summary. Jangan pilih dry_run=false hanya untuk mengetahui lock.

Gate tetap memvalidasi manual main dispatch dan production environment. Diagnostics tidak memerlukan CI artifact, Composer install, payload atau upload control. Source diagnostik dari checkout tepercaya di-stream melalui SSH stdin; helper lama pada staging tidak dijalankan. Tidak memuat .env/config Laravel, tidak bootstrap aplikasi/Artisan, tidak membuka koneksi DB langsung, tidak mengubah cache/maintenance, tidak membuat file server dan tidak menjalankan backup/rollback. HTTP hanya GET /up tanpa cookie/login. Log sistem hosting dan metadata akses baca OS dapat tetap tercatat normal.

Snapshot /proc dibaca oleh Bash agar tidak memerlukan perubahan PHP open_basedir. Untuk proses akun yang dapat diobservasi, laporan memuat PID, PPID, start ticks, waktu mulai UTC, state dan peran. Command line lengkap, environment proses, data pengguna, raw worker.log, isi config/.env dan hash file privat tidak dipublikasikan. Journal dicocokkan dengan PID/start ticks, proses deployment aktif, supervisor, keturunan dan descriptor lock. Journal yang belum terselesaikan tetap UNKNOWN meskipun PID tidak ditemukan. PID tidak terbaca atau scope observasi tidak lengkap tidak dianggap bukti proses berhenti.

Lock existing dibuka rb (read-only). Probe shared/nonblocking native flock dilakukan sesaat lalu dilepas; tidak membuat, men-truncate, mengganti inode atau menghapus deploy.lock. Ini menguji mekanisme kernel yang sama dengan flock eksklusif Bash. Lock sibuk menghasilkan NO-GO sekalipun pemegang tidak dapat diidentifikasi; keterbatasan itu dilaporkan. File lock hilang padahal ada riwayat deployment menghasilkan UNKNOWN. Descriptor lock dengan inode terhapus menghasilkan NO-GO. Lock bebas hanyalah snapshot, bukan izin untuk aktivasi nanti.

Inspeksi mencakup fase allowlist dari ekor 256 KiB log privat (hanya nama fase ditampilkan), indikasi displaced/aktivasi parsial, marker maintenance, current.json, checksum source/build rilis aktif bila current tersedia, manifest/aset Vite, kelengkapan file aplikasi, /up, utilitas recovery, serta marker dan checksum backup. Basename rilis dan field keluaran divalidasi; raw journal tidak dicetak. Batas 200 staging, 50.000 entry checksum, 8.192 proses dan 180 detik observasi. Batas/izin yang menghalangi pembuktian menghasilkan UNKNOWN, bukan GO.

| Hasil | Makna dan tindakan |
|---|---|
| GO | Tidak ada deployment lama aktif/ambigu yang teramati; lock, aplikasi/build dan /up siap. Minta persetujuan actual; pemeriksaan diulang di bawah lock |
| NO-GO | Kondisi tidak aman teramati: worker/lock aktif, maintenance, aktivasi parsial atau integritas tidak sesuai. Jangan deploy atau menghapus lock |
| UNKNOWN | Bukti tidak cukup: journal belum selesai, proses/log tak terbaca, metadata tidak valid atau operasi lock tidak terverifikasi. Minta inspeksi operator/provider; tidak ada bypass |

Exit code Diagnostics/guard: 0=GO, 2=NO-GO, 3=UNKNOWN. Dua hasil terakhir menggagalkan langkah dengan laporan yang jelas. Tidak ada auto-recovery, penghentian proses atau pembersihan journal. Journal running sebelum aktivasi tanpa backup tidak dapat diselesaikan dengan rollback; operator perlu membuktikan kondisi sebenarnya dan menentukan tindak lanjut terpisah.

## Aktivasi dan worker

Aktivasi memerlukan persetujuan operasional terpisah, kuota baru dan dispatch dry_run=false. Preflight dijalankan sebelum staging dibuat. Payload/control diunggah ke `.delivery/staging/<SHA>-<run>-<attempt>`. Main/CI diperiksa lagi. Worker detached memakai `nohup timeout --signal=TERM --kill-after=600s 1800s`: batas utama 30 menit, grace hingga 10 menit untuk rollback setelah TERM; grace ini bukan waktu tak terbatas.

Worker mengambil flock, mengulangi preflight, memeriksa checksum/platform staging dan menulis status.json atomik. Backup diverifikasi sebelum maintenance dan aktivasi. Rendered maintenance melindungi pergantian unit fixed-path yang **bukan atomic switch seluruh website**. Source/vendor/build dipindah, aset statis dipasang, hanya filename terkelola dari inventory lama yang boleh dihapus. Cache berbasis file dibangun; tidak menjalankan cache:clear/optimize:clear karena default cache store bisa database.

Actual delivery menjalankan Diagnostics sebelum membuat staging/upload. Setelah worker memperoleh lock eksklusif, fase previous_release_check mengulangi pemeriksaan dengan mengabaikan hanya worker/staging miliknya sendiri. Guard wajib GO sebelum preflight worker, backup, maintenance atau aktivasi. UNKNOWN/NO-GO menolak aktivasi; lock tetap dipegang sampai worker keluar. Perubahan status antara observasi awal dan peluncuran worker diperiksa kembali di bawah lock. Penulis yang mengikuti protokol lock diserialisasi; perubahan manual di luar protokol tetap memerlukan koordinasi operator.

Journal membedakan `acquiring_lock`, `lock_acquired`, `worker_preflight`, `preflight_verified`, `backing_up`, `backup_verified`, `maintenance`, `activating`, `rebuilding_cache`, `health_check`, dan `complete`. Setiap fase mencatat timestamp pada worker.log privat. Pada versi lama, `acquiring_lock` juga mencakup preflight kedua; log lama pada fase itu tidak membuktikan lock macet. Preflight kedua tetap memeriksa umur kuota maksimum 15 menit dan tidak dilewati.

Lock memakai descriptor 9 dan `flock -n -E 75`: konflik menghasilkan kode 75, error lain dilaporkan terpisah. File dibuka append agar tidak ditruncate. File `deploy.lock` yang tertinggal tidak sama dengan lock aktif; lock dilepas setelah seluruh descriptor terkait ditutup. Proses anak dapat mewarisi descriptor. Jangan unlink lock: penggantian inode bisa mengizinkan dua deployment mengunci file berbeda.

Worker tetap detached agar putusnya koneksi monitoring tidak langsung memotong pergantian source/vendor. Ini bukan jaminan terhadap batas resource atau penghentian oleh provider. Launch menunggu singkat journal awal; supervisor yang keluar sebelum journal menghasilkan kegagalan startup yang jelas. Kehadiran journal belum berarti deployment sukses. Tidak ada fallback otomatis ke foreground atau peluncuran kedua.

Bootstrap/DB diperiksa sebelum up; sesudah up health HTTP dijalankan. Hanya keberhasilan semua tahap mencatat current.json dan inventory baru. .git/HEAD server dipertahankan, bukan penanda rilis aktif; jangan campur git pull/manual update pada direktori sama. current.json mencatat SHA/waktu/release id; identitas CI terverifikasi tersedia pada run GitHub.

Runner memonitor hanya result/phase; tidak mengalirkan log privat server yang mungkin berisi detail runtime. Putus SSH, timeout/cancel runner tidak membatalkan worker yang sudah diluncurkan. Jangan dispatch baru sebelum status dan lock diperiksa. Workflow timeout 90 menit memberi ruang untuk assembly/upload dan deadline server; bukan izin worker berjalan tanpa batas.

SSH memakai host verification ketat, satu connection attempt, ConnectTimeout 15 detik dan keepalive 15 detik/4 kegagalan. Setiap status request dibatasi 35 detik dengan kill grace 5 detik. Monitor memakai deadline elapsed time 40 menit, jeda normal 10 detik, backoff 10/20/30 detik dan berhenti setelah enam kegagalan SSH/status berturut-turut dengan hasil UNKNOWN. Fase/heartbeat dicetak setidaknya setiap 60 detik ketika status dapat dibaca. Tidak ada relaunch/rollback otomatis dari monitor.

Tahap runner juga dibatasi: preflight baca 10 menit, masing-masing preview dry run 5 menit, persiapan staging 60 detik, upload payload maksimum 15 menit bersama seluruh retry, upload control 2 menit, dan permintaan launch 45 detik. Budget payload diperkecil bila perlu agar tersisa 60 detik sebelum konfirmasi kuota 15 menit kedaluwarsa; timestamp kuota tidak diperbarui oleh retry. Rsync memiliki idle timeout 60 detik. Timeout upload dapat meninggalkan staging parsial, tetapi worker belum diluncurkan dan aplikasi belum diaktifkan. Timeout launch berarti worker mungkin telah mulai; periksa journal/lock sebelum tindakan lain.

`status.php` memvalidasi SHA/release/result/phase dan membaca start time PID bila `/proc` tersedia. PID hilang, digunakan ulang, zombie, atau tidak dapat diverifikasi menghasilkan UNKNOWN selama journal masih running; bukan terminal interrupted. Journal dibaca ulang sebelum melaporkan ketidakpastian agar terminal result yang baru ditulis dapat diamati. Hanya journal `succeeded complete` diterima sebagai sukses. PID check bukan kontrol concurrency; flock tetap mengendalikan aktivasi.

## Backup, rollback dan pemulihan manual

Backup di `.delivery/backups/<UTC>-<SHA>-<run>-<attempt>` berisi unit terdampak, build, aset terkelola, state/inventory lama, checksum, target metadata, fingerprint protected dan marker COMPLETE. Backup bootstrap config dapat berisi secret; pertahankan privat dan jangan upload sebagai artifact. Tidak menghapus backup/staging/displaced otomatis. Kebutuhan retensi harus ditinjau sebelum rilis berikutnya.

Kegagalan setelah aktivasi menjalankan rollback: pasang kembali rendered maintenance dari snapshot privat (tetap dapat dipasang saat vendor rusak), verifikasi backup, siapkan recovery copy, simpan unit gagal, restore source/vendor/build/aset/state termasuk file baru/hilang. Bangun cache lama dan cek bootstrap/health. Up hanya menuju versi yang diverifikasi; jika health sesudah up gagal, pasang maintenance lagi. Rollback sukses tetap menghasilkan workflow gagal. Backup korup/restore gagal menghasilkan rollback_failed dan maintenance dipertahankan; jangan membuka aplikasi secara membabi buta.

SIGKILL, reboot, disk/permission failure, deadline rollback habis dan gangguan hosting tidak dijamin tertangani trap. Worker menulis status.json dan worker.log privat; exit trap mencatat kode keluar apabila masih dapat berjalan. Operator berwenang perlu memeriksa status, log, proses, lock, backup COMPLETE/checksum dan kapasitas sebelum recovery. Jangan menghapus lock atau membunuh proses lain sembarangan.

### Pemeriksaan read-only sebelum recovery

Masuk menggunakan key yang sudah ada, IP/port sesuai hPanel dan host verification aktif. Timeout banner terjadi sebelum autentikasi: jangan membuat ulang key atau menghapus known_hosts sebagai solusi tanpa bukti.

```powershell
ssh -i "$env:USERPROFILE/.ssh/andalas_cd" -p 65002 `
  -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes `
  -o ConnectTimeout=15 -o ConnectionAttempts=1 `
  u977213750@77.37.78.183
```

Di Bash server, pilih folder rilis gagal yang tepat. Run CI bukan run CD; RELEASE adalah `<run-id-CD>-<attempt>`.

```bash
BASE=/home/u977213750/domains/andalasresidence.hannahguesthouse.id
SHA=0f44178ce0bdd8f8486f19bc74f64651444060a2
STATE="$BASE/.delivery"
find "$STATE/staging" -mindepth 1 -maxdepth 1 -type d -name "$SHA-*" -printf '%f\n'
RELEASE='GANTI_DENGAN_RUN_ID_CD-ATTEMPT'
STAGE="$STATE/staging/$SHA-$RELEASE"
date -u
cat -- "$STAGE/status.json"
cat -- "$STAGE/supervisor.pid"
tail -n 120 -- "$STAGE/worker.log"
stat -- "$STATE/deploy.lock"
ps -u "$(id -u)" -o pid,ppid,pgid,sid,stat,lstart,etime,comm
if command -v lslocks >/dev/null 2>&1; then
    lslocks -o PID,COMMAND,TYPE,MODE,PATH | grep -F -- "$STATE/deploy.lock"
fi
for name in down maintenance.php; do
    path="$BASE/laravel/storage/framework/$name"
    if [[ -e $path ]]; then stat -- "$path"; else printf 'Tidak ada: %s\n' "$path"; fi
done
if [[ -f $STATE/current.json ]]; then cat -- "$STATE/current.json"; fi
df -PB1 -- "$BASE"
df -Pi -- "$BASE"
flock --version
stat -f -c 'filesystem=%T' -- "$STATE"
```

Log tetap privat: jangan upload raw worker.log atau backup konfigurasi ke GitHub artifact. Tidak adanya hasil lslocks belum membuktikan lock bebas pada hosting yang membatasi visibilitas. Cocokkan worker_pid dan supervisor.pid dengan proses serta waktu mulai. `/proc/<worker_pid>/fd/9` dapat diperiksa dengan `ls -l` bila diizinkan. Bila SSH tetap timeout, minta Hostinger memeriksa layanan SSH, resource akun, dan proses akun; jangan memakai tombol penghentian seluruh proses atau mengulang deployment.

| Kondisi terverifikasi | Tindakan |
|---|---|
| Worker hidup/progres berjalan | Pantau rilis yang sama; jangan deploy/recover lagi |
| Worker/proses anak memegang lock | Identifikasi pemilik; jangan unlink lock atau kill massal |
| Worker berhenti sebelum aktivasi, maintenance tidak aktif dan aplikasi sehat | Tidak perlu rollback; pertahankan evidence, perbaiki penyebab, minta persetujuan dispatch baru |
| Hanya file lock tersisa tanpa pemegang yang terverifikasi | Biarkan file; tidak perlu dibersihkan |
| Unknown atau visibilitas proses tidak memadai | Hentikan tindakan tulis; minta bukti/provider, bukan mengasumsikan worker mati |
| Aktivasi parsial/rollback_failed dan backup valid | Periksa kapasitas, marker COMPLETE/checksum dan lock; lakukan recovery terotorisasi |

Jika `backup` pada journal kosong, `--recover` ditolak: tidak ada backup rilis ini untuk dipulihkan. Journal fase lama acquiring_lock harus dibaca bersama worker.log untuk membedakan lock dan preflight kedua. Jangan membuka layanan dengan `artisan up` sebelum konsistensi rilis dibuktikan.

### Recovery manual melalui workflow yang sama

Recovery tidak dipilih atau dijalankan otomatis oleh Diagnostics, Dry Run, monitor UNKNOWN, atau kegagalan deployment. Menyiapkan mode ini bukan persetujuan menjalankannya pada production.

Setelah operator membaca laporan dan pemulihan mendapat persetujuan eksplisit:

1. Pilih branch main, mode=recovery, dry_run=false, web_php_version=8.3 dan check_session_pages=false.
2. Isi recovery_target dengan basename rilis gagal persis dari Diagnostics, bukan SHA terbaru atau run CI. Isi recovery_confirmation dengan `RECOVER <recovery_target>` persis.
3. Isi sisa byte/inode akun yang baru diperiksa dan quota_confirmed=true. Umur konfirmasi maksimum 15 menit tetap berlaku.
4. Jalankan workflow hanya untuk target tersebut. Gate memverifikasi manual main dispatch/environment yang sama. Pemulihan backup tidak bergantung pada artifact build baru atau kelulusan CI rilis yang sedang rusak.

Runner terlebih dahulu men-stream diagnostik tepercaya dengan target recovery. Field **verdict** tetap menyatakan kesiapan Actual Deployment; field **recovery_readiness** menyatakan kesiapan memulihkan target. Aplikasi maintenance dapat menghasilkan verdict=NO-GO sekaligus recovery_readiness=GO, bila backup, proses dan lock terverifikasi. Bukan izin menjalankan deployment baru. Hanya recovery_readiness=GO DAN status remote sukses yang mengizinkan persiapan recovery. Target sukses/sudah rolled_back, backup tidak lengkap/korup, target sebelum aktivasi, worker/lock aktif atau bukti lain UNKNOWN ditolak.

Control scripts dari checkout saat ini diunggah ke `.delivery/recovery-control/<SHA-checkout>-<run-CD>-<attempt>`, bukan menimpa helper lama. `--recover` yang sudah ada dipanggil dari control tepercaya ini dan tetap menargetkan staging/backup rilis gagal yang eksplisit. Supervisor PID dan recovery.log disimpan privat di direktori control baru; raw log tidak dicetak atau diunggah sebagai artifact. No secret/key baru.

Di server, --recover mengambil lock eksklusif lalu mengulang diagnostik target, verifikasi backup dan kapasitas SEBELUM menulis journal tahap recovery atau mengubah aplikasi. Journal asli rilis gagal tidak ditimpa bila guard awal menolak. Perhitungan kapasitas mencakup dua ukuran backup, margin 25%/64 MiB serta inode dan dibandingkan dengan konfirmasi akun segar dan df. Pemeriksaan di bawah lock mencegah race antara readiness awal dan pemulihan.

Supervisor memakai nohup dan GNU timeout 30 menit + grace 10 menit. SSH menunggu hasilnya dengan heartbeat 15 detik dan batas luar 2450 detik; tidak bergantung pada polling journal lama. Hanya exit sukses script rollback yang mencetak pemulihan terverifikasi. Jika SSH terputus, nohup melindungi worker; job gagal/UNKNOWN tidak berarti recovery berhenti. Jalankan Diagnostics sebelum tindakan berikutnya, bukan retry otomatis. --recover mempertahankan maintenance bila restore/cache/health gagal, menyimpan salinan gagal, dan tidak mengubah DB atau persistent storage.

Implementasi recovery dan locked guard diuji pada Linux sintetis: backup lengkap memulihkan versi lama dan mempertahankan .env/upload; backup korup, proses aktif dan visibilitas tidak lengkap ditolak tanpa mengubah versi parsial, marker maintenance atau journal awal. Tidak ada recovery production yang dijalankan. Jika backup tidak tepercaya atau file yang diperlukan untuk memasang maintenance rusak, gunakan operator/provider dengan salinan yang telah diverifikasi; jangan menghapus checksum/lock atau sekadar artisan up.

Operator alternatif yang memakai terminal provider harus menggunakan control script revisi terbaru yang telah direview, bukan otomatis helper di staging lama. Pemanggilan --recover juga memerlukan environment RECOVERY_ACCOUNT_FREE_BYTES, RECOVERY_ACCOUNT_FREE_INODES dan RECOVERY_QUOTA_CHECKED_AT yang segar; guard di bawah lock tetap berlaku. Tidak perlu mengubah php.ini, membuat key baru atau mengatur cron untuk jalur Actions ini.

## Validasi lokal

```text
bash scripts/deployment/tests/validate.sh
```

Memerlukan Linux, PHP, Python 3, ShellCheck, actionlint, Git dan utilitas GNU. Test tanpa /dev/fd menggunakan chroot sintetis sehingga dijalankan sebagai root di container terisolasi, bukan sebagai root pada hosting. Windows tetap dapat menjalankan regression lintas platform; flock/chroot harus diuji pada Linux, bukan dianggap lulus karena diskip pada Windows.

PowerShell, dari root proyek, menggunakan Docker Desktop Linux yang sudah berjalan:

```powershell
docker build -t andalas-cd-validation:local -f scripts/deployment/tests/Dockerfile scripts/deployment/tests
$deliverySource = (Resolve-Path scripts/deployment).Path
$workflowSource = (Resolve-Path .github/workflows).Path
$gitSource = (Resolve-Path .git).Path
docker run --rm --network none `
  --mount "type=bind,source=$deliverySource,target=/workspace/scripts/deployment,readonly" `
  --mount "type=bind,source=$workflowSource,target=/workspace/.github/workflows,readonly" `
  --mount "type=bind,source=$gitSource,target=/workspace/.git,readonly" `
  andalas-cd-validation:local bash -c 'git config --global --add safe.directory /workspace && bash scripts/deployment/tests/validate.sh'
git diff --check
```

Hanya kode CD, workflow dan metadata Git dipasang read-only; tidak memasang .env, aplikasi, key SSH, folder KNF atau database. Container validasi tanpa jaringan. Image resmi PHP dipin digest; binary actionlint diperiksa dengan SHA-256 rilis resminya. ShellCheck mengikuti entrypoint beserta seluruh library, tanpa menonaktifkan pemeriksaan script workflow actionlint. PHP memakai php -l. git diff --check host tetap diperlukan karena working tree lengkap tidak dipasang ke container.

Test sebelumnya dipertahankan dan diperluas. Regression mencakup input kuota/umur/identitas dispatch, environment policy, stateless health/opt-in, TERM rollback, pemulihan manual berulang, HUP launcher, startup tanpa journal, kegagalan preflight worker/backup, validasi journal, PID reuse/tidak dapat diverifikasi, timeout SSH, reconnect/backoff dan deadline. Linux menguji flock sebenarnya: contention, pelepasan lock, pemakaian ulang inode file lama, kegagalan utility/open file, serta worker end-to-end. Chroot tanpa /dev/fd maupun /proc menjalankan inventory, lock dan journal sebenarnya. Test menggunakan TEMP synthetic files, mock GitHub/SSH/HTTP/DB, tanpa bootstrap Laravel atau koneksi hosting/DB. Aktivasi file, backup, checksum dan restore memakai implementasi sebenarnya. Hasil lokal tidak membuktikan kebijakan resource/provider atau kondisi Hostinger aktual.

Validasi revisi sebelum penambahan Diagnostics/Recovery: **49 test, seluruhnya OK, tanpa skip**, 6,853 detik, Linux PHP 8.3.37/Python 3.11.2. Bash/PHP syntax, ShellCheck 0.9.0, actionlint 1.7.12, Python AST dan whitespace CD lolos. Output historis tetap lokal pada `docs/deployment/cd-validation-20261213-final.log`; log diabaikan Git oleh aturan `*.log` yang sudah ada. Regression deadline Windows yang sebelumnya tidak deterministik telah diperbaiki dan dijalankan ulang dengan hasil lolos.

Validasi final penambahan Diagnostics/Recovery: **77 test OK, tanpa skip, 26,208 detik** pada Linux PHP 8.3.37/Python 3.11.2; Bash/PHP syntax, ShellCheck 0.9.0, actionlint 1.7.12, Python AST dan whitespace lolos. Output aktual disimpan pada `docs/deployment/cd-diagnostics-validation-20261213.log` (lokal/ignored). Seluruh 49 test sebelumnya tetap dijalankan; 28 regression baru mencakup observasi read-only, metadata privat yang disanitasi, lock/proses/journal tidak pasti, aktivasi parsial, guard yang benar-benar memegang flock, routing mode, serta pemulihan file sintetis dan penolakan backup korup/worker aktif/bukti tidak lengkap. Tidak ada PHPUnit aplikasi, SSH hosting, Diagnostics hosting, recovery production, atau Actual Deployment dijalankan pada pekerjaan penambahan mode ini.

## Batas hasil investigasi 13 Desember 2026

Koneksi SSH read-only lokal dengan key yang sudah ada gagal saat banner exchange, sebelum autentikasi. GET `/up` dan `/build/manifest.json` masing-masing HTTP 200 pada saat pemeriksaan. Ini menunjukkan kedua endpoint merespons, bukan bukti CD revisi ini berhasil, seluruh fitur normal, database tidak berubah, atau tidak ada worker tertinggal. Root cause server belum dapat ditentukan tanpa journal/log/proses. Revisi lokal harus melalui review/persetujuan commit/push, CI exact SHA sukses, dry run terotorisasi, pemeriksaan worker lama, lalu persetujuan deployment aktual. Tidak ada klaim Definition of Done production sebelum seluruh tahap itu terbukti.

## Investigasi upload CD #12 dan perbaikan transfer

Log lengkap diambil dengan GitHub CLI portable resmi (archive SHA-256 diverifikasi). Autentikasi GitHub lokal hanya diteruskan di memori; tidak mengubah GitHub Secrets atau menyimpan token baru. Run gagal: [49081889858](https://github.com/amanda-FA/AndalasRecidence/actions/runs/49081889858), commit 40a933f970d6d3776174b1f6f772da2fcb7b33e6.

| Tahap workflow #12 | Durasi berdasarkan timestamp Actions |
|---|---|
| Set up job | 1 detik |
| Validasi manual main | kurang dari 1 detik |
| Checkout | 2 detik |
| CI/artifact gate | 3 detik |
| Setup PHP | 3 detik |
| Composer, lint dan payload | 13 detik |
| SSH preflight/diagnostics/upload | 15 menit 11 detik |
| Cleanup SSH, post-checkout dan complete | kurang dari 1 detik per langkah |

Upload dimulai 13 Desember 2026 pukul **14:28:14,736 WIB**, error muncul **14:43:15,137 WIB**: sekitar 900,4 detik. Kode runner memang membungkus rsync dengan `timeout ... 900s`. Exit utama 124 membuktikan deadline lokal habis; error rsync 255 muncul bersamaan penghentian tersebut. Tidak ada bukti bahwa kredensial salah, ruang habis, atau koneksi terputus lebih awal. Log lama tidak mencetak progress/throughput sehingga tidak membuktikan throttling Hostinger, kecepatan jaringan, atau bottleneck metadata filesystem. Ukuran bukan satu-satunya kemungkinan; penyebab lambatnya transfer belum dapat dipastikan dari log yang tersedia.

Payload aktual: **6.984 file, 73.408.286 byte**. Metadata tree GitHub menunjukkan 313 file source aplikasi berjumlah 27.938.331 byte dan 9 aset statis berjumlah 7.933.316 byte; sisanya dependency produksi, autoloader dan Vite. Beberapa PNG di resources/images berukuran 1-7,3 MB. Aset tidak dihapus/diubah karena dipakai aplikasi.

Pembanding dry run #9 memakai jumlah file/byte payload yang persis sama. Seluruh preflight dan tiga preview rsync selesai sekitar 20,87 detik (12:48:26,635-12:48:47,506 WIB); inventory Laravel meliputi 7.983 entry (6.972 file/1.011 direktori) dan selesai beberapa detik setelah preflight. Ini memperkuat bahwa penyiapan SSH dan inventory dapat berjalan; masalah muncul pada fase transfer data/penulisan nyata. Statistik bytes/sec DRY RUN tidak boleh ditafsirkan sebagai throughput upload payload. Bukti ini belum membedakan pembatasan bandwidth dengan I/O hosting.

Benchmark lokal terpisah pada 85 package produksi yang metadata versi/reference-nya sesuai composer.lock: 6.644 file, 35.656.808 byte menjadi 11.438.615 byte dengan zlib level 3 (32,08%). Ini hanya pengukuran kompresibilitas file package lokal, BUKAN ukuran payload terkompresi keseluruhan atau throughput Hostinger. Gambar yang telah terkompresi mengurangi potensi penghematan total.

Diagnostics read-only benar-benar dijalankan melalui CLI: [CD #13 / 49083718928](https://github.com/amanda-FA/AndalasRecidence/actions/runs/49083718928), hasil GO pukul **14:48:49 WIB**. Proses deployment kosong, lock FREE_AT_OBSERVATION, lock_holder_pids kosong, maintenance=false, manifest VALID dan /up=200. Worker lama #7 STOPPED. Staging `40a933f970d6d3776174b1f6f772da2fcb7b33e6-49081889858-1` masih ada dengan NO_JOURNAL. Ini membuktikan percobaan upload belum meluncurkan worker, bukan membuktikan semua file staging lengkap. SSH laptop tetap banner timeout ketika dicoba untuk menghitung staging; versi Diagnostics saat itu belum menghitung byte/checksum staging tanpa journal. Staging lama tidak dihapus atau digunakan ulang otomatis.

Perbaikan minimal mempertahankan rsync dan format payload/checksum:

- Native compression level 3, agregat `--info=progress2,stats2`, line buffering; SSH identity/host verification tetap sama.
- Setelah run 49093931029 berhenti pada budget 799 detik (progress terakhir sekitar 35,75 kB/detik), upload memakai `--checksum --copy-dest="$DEPLOY_PATH"`. Rsync dapat menyalin file `laravel/` yang identik dari aplikasi aktif ke staging baru secara lokal; namespace build/static yang tidak cocok tetap diunggah. Source aktif hanya dibaca. Tidak memakai hard link/`--link-dest`, tidak mempercayai ukuran/mtime saja, tidak memakai ulang staging lama, dan tidak memperpanjang masa kuota. Checksum SHA-256 penuh tetap diperiksa sebelum aktivasi. Regression rsync nyata memeriksa penghematan literal data, file berbeda dengan ukuran/mtime sama, inode salinan terpisah, dan source production sintetis tetap identik.
- Partial data disimpan pada `$REMOTE_STAGE/.transfer-partials`, di luar laravel/public-build/public-static yang diaktifkan. Tidak memakai --inplace, --append, --delete atau --whole-file.
- Maksimum tiga percobaan hanya untuk error transport/protokol 10/12/30/35/255, backoff 5/10 detik, pada source/staging yang sama dalam SATU budget maksimum 900 detik. Exit 124, kesalahan opsi, permission/disk dan source tidak ditemukan tidak diulang.
- Tidak memperpanjang deadline, memperbarui kuota, meluncurkan worker di tengah retry atau memakai kembali staging run lama. Default quota segar menyisakan paling banyak 840 detik sejak dispatch untuk transfer; setup yang sudah berjalan mengurangi budget lagi.
- Diagnostics baru dapat menghitung expected/present/verified/missing-or-invalid file dan byte payload pada staging NO_JOURNAL, tanpa mencetak nama file/hash/private data. State COMPLETE_UNLAUNCHED berbeda dengan deployment sukses. Metadata tidak lengkap menghasilkan UNVERIFIED; staging tidak pernah dieksekusi karena hasil ini.

Archive tar dipertimbangkan tetapi belum dipilih: menambah fase ekstraksi dan validasi server. Langkah pertama menggunakan kompresi/resume rsync yang lebih kecil cakupannya, terukur pada data package dan tidak mengubah format payload. Jika pengukuran transfer berikutnya membuktikan overhead banyak file masih dominan, archive dapat dievaluasi dengan bukti baru.

Source perbaikan ini hanya diuji lokal. Pengujian rsync nyata memakai sender/receiver Linux melalui pipe pengganti SSH; receiver pertama diputus, partial file nonkosong diamati, retry memulihkan hash seluruh file termasuk nama berulang, dan sentinel production sintetis tetap sama. Pengujian bukan transfer ke Hostinger dan tidak membuktikan performa WAN. Semua 77 regression sebelumnya tetap dijalankan bersama test baru.

Validasi final lokal: **85 test OK tanpa skip, 31,227 detik**, mencakup seluruh 77 test sebelumnya dan 8 test baru. Linux PHP 8.3.37, rsync 3.5.0; sender Actions pada run gagal adalah 3.2.7. Bash/PHP syntax, ShellCheck 0.9.0, actionlint 1.7.12, Python AST dan whitespace lolos. Log: `cd-transfer-validation-20261213.log`. Pengujian lokal tidak menyatakan versi/utilitas receiver Hostinger atau performa jaringan yang belum diukur.

Log aktual lokal/ignored: `cd-run-9-dryrun-comparison.log`, `cd-run-12-transfer-failure.log`, `cd-run-13-readonly-diagnostics.log` dan `cd-transfer-validation-20261213.log`. Tidak ada recovery, penghapusan lock/staging, commit, push atau pengulangan Actual Deployment dalam investigasi ini. Setelah perubahan disetujui, masuk main dan CI SHA baru berhasil, jalankan Diagnostics dan dispatch delivery BARU dengan kuota terbaru. Re-run run #12 memakai revisi/timestamp lama dan bukan cara memakai perbaikan.

Referensi: [GitHub branch policy API](https://docs.github.com/en/rest/deployments/branch-policies), [GitHub environments](https://docs.github.com/en/actions/reference/workflows-and-actions/deployments-and-environments), [workflow runs API](https://docs.github.com/en/rest/actions/workflow-runs), [artifact API](https://docs.github.com/en/rest/actions/artifacts), [rsync compression/partial-dir/progress](https://download.samba.org/pub/rsync/rsync.1).

Referensi operasional: [semantik flock dan keterbatasan filesystem](https://man7.org/linux/man-pages/man1/flock.1.html), [diagnostik SSH Hostinger](https://www.hostinger.com/support/5634587-how-to-solve-the-most-common-errors-in-ssh-at-hostinger/), [kapabilitas background process Hostinger](https://www.hostinger.com/support/which-server-capabilities-are-supported-at-hostinger/). Panduan provider bukan bukti konfigurasi aktual akun; konfirmasi operasional tetap diperlukan.


## Coordinated housing schema release (14 December 2026)

Ordinary manual delivery keeps `migration_plan=none`: pending migrations still block delivery. Only the reviewed `housing-20261214` plan permits the six pinned migration hashes from the cumulative housing revision. No arbitrary migration path, SQL, seeder, password rotation, or environment change is accepted. Schema mode requires stateless health checks.

Additional manual inputs: `migration_plan=housing-20261214`, `writers_confirmed=true`, and `writers_checked_at` containing the Unix timestamp of an actual hPanel/operator check (maximum age 15 minutes at preflight). Confirmation means no cron/background/direct database writer during the release. The operator verified web limits of 300 seconds execution and 240 seconds input; different limits require review. Existing fresh account quota, PHP baseline, main CI/artifact checks, strict SSH host verification, exclusive deployment lock and previous-worker diagnostics remain mandatory.

After verified application backup, rendered maintenance blocks traffic before Laravel autoload/session handling. Existing single-thread lsphp workers must either exit, change process identity, or acknowledge a private nonce from the maintenance page; an idle process title or elapsed timer alone is insufficient. Unknown PHP processes or missing process visibility block migration. Five consecutive checks must find no other application-account database connections. The process has a bounded 600-second drain deadline and never kills processes. This does not provide visibility into other privileged database accounts; the operator must ensure no external administrative writer is active.

Under the same lock and maintenance, the server captures a private consistent native MariaDB dump plus all schema/row fingerprints. Backup digests are sealed with the application backup. The runner downloads only this private backup, restores it into an ephemeral MariaDB 12.3.4 container pinned by image digest, verifies every table/schema/row, removes the container, and returns only a receipt bound to both hashes. SQL, personal data, cookies and detailed logs are never workflow artifacts or public output; temporary runner backup files are removed in the always-cleanup step. The server accepts no migration before this receipt and rechecks the frozen database immediately before mutation.

The six migrations run through the staged release, with the unchanged production environment and persistent storage. Final checks require 37 tables, 41 foreign keys, and the exact approved historical row transformations, including unchanged transaction IDs/payment values. File activation and cache rebuilding follow; a private maintenance bypass checks stateless `/up`, manifest and referenced Vite assets while ordinary requests still return 503. Only then may publication remove maintenance.

Before publication, failure restores the verified application and original database snapshot together, checks all restored fingerprints and compatibility, and opens maintenance only after private health succeeds. Restoration rejects unexplained new/changed/deleted historical data. An interrupted restore is resumable only against the same verified backup. After publication is requested, the pipeline never automatically restores an older database: new writes may exist. Failure retains maintenance and requires investigation/reconciliation rather than blindly discarding transactions.

Manual recovery remains a separate explicit workflow action with exact target and `RECOVER <target>` confirmation, fresh capacity and writer evidence, lock, verified backup and process guards. For a schema backup use the same schema plan and stateless checks. A published schema release is deliberately ineligible for snapshot recovery. Diagnostics and Dry Run never invoke recovery/migration.

Local validation uses synthetic CD regressions and separately isolated MariaDB copies. Real clone rehearsal verified the six migrations (37 tables/41 FK), approved row transformations, and native restoration to all 36 original tables/5,981 rows with matching schema/row fingerprints. A local HTTP smoke test verified actual Laravel rendered maintenance, nonce PID proof, bypass cookie and stateless health without opening ordinary traffic. These local checks do not claim a production release has occurred; production results must be reported from the actual workflow and private verification.

The nonce drain challenge and final unauthenticated maintenance guard use `/`, not `/up`: Laravel can explicitly exempt `/up` from maintenance. A public stateless `/up` HTTP 200 is therefore not evidence that business routes are open; `/` must still return 503. The production down marker confirmed this exemption.

Hostinger uses native LSAPI ProcessGroup (observed `LSAPI_CHILDREN=180`). Its persistent manager does not serve PHP requests. Drain exempts a manager only when strict executable/cwd/session/parent/thread/environment identity matches and a nonce-gated pre-bootstrap `litespeed` request proves it is that worker?s native parent. Every initial child remains subject to acknowledgement/exit proof; an idle bare process name, missing role evidence, CLI process, mismatched nonce or unknown parent never suffices. No process is terminated and no hosting/credential setting changes. Reference: https://docs.litespeedtech.com/lsws/extapp/php/configuration/options/

## Rollback journal follow-up (14 December 2026)

Actual delivery [49280911945](https://github.com/amanda-FA/AndalasRecidence/actions/runs/49280911945), SHA `5d2b30be8bb39c639f9d76840b481b12c7410813`, stopped at the read-only previous-release guard at 18:59 WIB. It did not upload or launch a worker, capture a database backup, or migrate. Main CI and the preceding Dry Run succeeded.

The preceding attempt `7c71850308fa744ae809f02bca96027727d4e974-49276725948-1` exhausted its writer drain deadline and successfully reopened the unchanged application after verified rollback. Its producer recorded `rolled_back` with phase `writer_drain`, rather than `recovered`. Diagnostics correctly refused the unrecognized phase. Successful schema rollback before activation now writes the canonical terminal phase; failed rollback remains `manual_recovery_required`.

The original historical journal is retained unchanged. Diagnostics recognizes this one exact historical release only when its recorded nonzero exit, terminal rollback result, complete verified backup, SHA-bound housing plan, exact pre-migration phase history, and SHA-256-pinned original deploy/rollback controls all agree. Database capture/validation/mutation markers, database backup directory, displaced files, altered controls or corrupt backup reject this recognition. The existing process visibility, active worker, lock, maintenance, application integrity and stateless health guards still apply. This recognition never authorizes snapshot recovery. The historical `DATABASE_PUBLISHED` marker was written while reopening the unchanged application during rollback; neither database capture nor migration had started.

All five schema phases are now observable by Diagnostics; a running journal still blocks delivery. Local isolated Linux validation passed **121 tests, no skips**, plus PHP/Bash syntax, ShellCheck, actionlint, Python AST and whitespace checks. New regressions execute the exit handler and exercise historical evidence tampering and mutation markers. A streamed read-only inspection using the corrected validator returned **GO**, SSH exit 0, at **19:22:19 WIB**: no deployment processes, lock free, maintenance false, current source/build integrity verified and `/up` 200. No production journal, file, credential or database was changed by this inspection. This is readiness evidence, not deployment success.
