# Continuous Delivery Andalas Residence

Implementasi ini hanya mendukung manual `workflow_dispatch` dari `main`. Default `dry_run=true`. CI yang ada tidak diubah. Revisi lokal 13 Desember 2026 belum dideploy: koneksi SSH read-only mengalami timeout saat banner exchange. GET stateless `/up` dan manifest build production menghasilkan HTTP 200, tetapi tidak membuktikan deployment baru atau konsistensi seluruh aplikasi. Tidak ada deployment, akses langsung database production, commit, push, atau merge dalam investigasi ini.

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
| `scripts/deployment/rollback.sh` | Restore source/vendor/build/aset/state, cache dan health versi lama |
| `scripts/deployment/health-check.sh` | /up, manifest/JS/CSS; homepage/login opt-in |
| `scripts/deployment/tests/test_delivery.py` | Pengujian offline gate/artifact/filesystem, kegagalan, worker dan recovery |
| `scripts/deployment/tests/test_runtime.py` | Lock Linux sebenarnya, startup/preflight/backup failure, status, timeout dan reconnect |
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
| `dry_run` | Pertahankan true untuk pemeriksaan awal |
| `account_free_bytes` | Sisa kuota seluruh akun dalam BYTE, integer positif tanpa separator |
| `account_free_inodes` | Sisa inode seluruh akun, integer positif tanpa separator |
| `quota_confirmed` | Centang hanya sesudah memeriksa kuota terbaru akun melalui hPanel/provider |
| `web_php_version` | Pilih 8.2 atau 8.3 sesudah memverifikasi versi PHP WEBSITE; default unconfirmed akan ditolak |
| `check_session_pages` | Default false; true menambahkan GET homepage/login yang dapat menulis session framework |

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
3. Isi byte/inode aktual, konfirmasi kuota, pilih PHP web, pertahankan dry_run=true dan check_session_pages=false.
4. Tinjau preflight/platform/migration/kebutuhan kapasitas serta preview rsync. Jika blocked, perbaiki penyebab; jangan melewati guard.

Dry run membuat dependency/payload pada runner dan men-stream script baca melalui SSH stdin. Tidak membuat staging/state/backup server, maintenance atau cache, tidak menjalankan Artisan/migration, rsync hanya --dry-run tanpa --delete. SSH dapat tercatat di log sistem hosting. Dry run sukses belum menguji aktivasi, cache rebuild, PHP website atau rollback produksi.

## Aktivasi dan worker

Aktivasi memerlukan persetujuan operasional terpisah, kuota baru dan dispatch dry_run=false. Preflight dijalankan sebelum staging dibuat. Payload/control diunggah ke `.delivery/staging/<SHA>-<run>-<attempt>`. Main/CI diperiksa lagi. Worker detached memakai `nohup timeout --signal=TERM --kill-after=600s 1800s`: batas utama 30 menit, grace hingga 10 menit untuk rollback setelah TERM; grace ini bukan waktu tak terbatas.

Worker mengambil flock, mengulangi preflight, memeriksa checksum/platform staging dan menulis status.json atomik. Backup diverifikasi sebelum maintenance dan aktivasi. Rendered maintenance melindungi pergantian unit fixed-path yang **bukan atomic switch seluruh website**. Source/vendor/build dipindah, aset statis dipasang, hanya filename terkelola dari inventory lama yang boleh dihapus. Cache berbasis file dibangun; tidak menjalankan cache:clear/optimize:clear karena default cache store bisa database.

Journal membedakan `acquiring_lock`, `lock_acquired`, `worker_preflight`, `preflight_verified`, `backing_up`, `backup_verified`, `maintenance`, `activating`, `rebuilding_cache`, `health_check`, dan `complete`. Setiap fase mencatat timestamp pada worker.log privat. Pada versi lama, `acquiring_lock` juga mencakup preflight kedua; log lama pada fase itu tidak membuktikan lock macet. Preflight kedua tetap memeriksa umur kuota maksimum 15 menit dan tidak dilewati.

Lock memakai descriptor 9 dan `flock -n -E 75`: konflik menghasilkan kode 75, error lain dilaporkan terpisah. File dibuka append agar tidak ditruncate. File `deploy.lock` yang tertinggal tidak sama dengan lock aktif; lock dilepas setelah seluruh descriptor terkait ditutup. Proses anak dapat mewarisi descriptor. Jangan unlink lock: penggantian inode bisa mengizinkan dua deployment mengunci file berbeda.

Worker tetap detached agar putusnya koneksi monitoring tidak langsung memotong pergantian source/vendor. Ini bukan jaminan terhadap batas resource atau penghentian oleh provider. Launch menunggu singkat journal awal; supervisor yang keluar sebelum journal menghasilkan kegagalan startup yang jelas. Kehadiran journal belum berarti deployment sukses. Tidak ada fallback otomatis ke foreground atau peluncuran kedua.

Bootstrap/DB diperiksa sebelum up; sesudah up health HTTP dijalankan. Hanya keberhasilan semua tahap mencatat current.json dan inventory baru. .git/HEAD server dipertahankan, bukan penanda rilis aktif; jangan campur git pull/manual update pada direktori sama. current.json mencatat SHA/waktu/release id; identitas CI terverifikasi tersedia pada run GitHub.

Runner memonitor hanya result/phase; tidak mengalirkan log privat server yang mungkin berisi detail runtime. Putus SSH, timeout/cancel runner tidak membatalkan worker yang sudah diluncurkan. Jangan dispatch baru sebelum status dan lock diperiksa. Workflow timeout 90 menit memberi ruang untuk assembly/upload dan deadline server; bukan izin worker berjalan tanpa batas.

SSH memakai host verification ketat, satu connection attempt, ConnectTimeout 15 detik dan keepalive 15 detik/4 kegagalan. Setiap status request dibatasi 35 detik dengan kill grace 5 detik. Monitor memakai deadline elapsed time 40 menit, jeda normal 10 detik, backoff 10/20/30 detik dan berhenti setelah enam kegagalan SSH/status berturut-turut dengan hasil UNKNOWN. Fase/heartbeat dicetak setidaknya setiap 60 detik ketika status dapat dibaca. Tidak ada relaunch/rollback otomatis dari monitor.

Tahap runner juga dibatasi: preflight baca 10 menit, masing-masing preview dry run 5 menit, persiapan staging 60 detik, upload payload 15 menit, upload control 2 menit, dan permintaan launch 45 detik. Rsync memiliki idle timeout 60 detik. Timeout upload dapat meninggalkan staging parsial, tetapi worker belum diluncurkan dan aplikasi belum diaktifkan. Timeout launch berarti worker mungkin telah mulai; periksa journal/lock sebelum tindakan lain.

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

Perintah berikut adalah **contoh prosedur**, tidak dijalankan selama review. Ganti SHA, RELEASE dengan rilis gagal dari private journal, dan PHP_MINOR sesuai web yang telah dikonfirmasi. Gunakan path absolut; jangan mengubah .env/database/entrypoint/symlink.

```bash
BASE=/home/u977213750/domains/andalasresidence.hannahguesthouse.id
SHA=<40-karakter-sha-rilis-gagal>
RELEASE=<run-id>-<attempt>
PHP_MINOR=8.3  # atau 8.2 sesuai runtime website
STAGE="$BASE/.delivery/staging/$SHA-$RELEASE"
# Periksa status.json, worker.log dan backup COMPLETE/checksum secara privat dahulu.
# --recover menolak lock aktif dan backup di luar root privat.
nohup timeout --signal=TERM --kill-after=600s 1800s \
  bash "$STAGE/control/deploy.sh" --recover "$BASE" "$SHA" "$RELEASE" "$PHP_MINOR" \
  > "$STAGE/manual-recovery.log" 2>&1 < /dev/null &
```

`--recover` membaca path backup dari journal, memvalidasi batas path, mengunci server dan menjalankan restore terverifikasi. Recovery memakai direktori baru sehingga bisa diulang sesudah restore parsial. Ia tidak memerlukan konfirmasi kuota lama/CI untuk memulihkan versi sebelumnya, tetapi operator **wajib** memeriksa kapasitas sekarang; retry mempertahankan salinan gagal tambahan. Jika backup korup, jangan hapus checksum agar lolos: hentikan dan eskalasi pemulihan dari salinan tepercaya. Jika pemulihan gagal, pertahankan maintenance; jangan sekadar artisan up. File rusak yang mencegah pemasangan maintenance juga memerlukan tindakan operator/provider.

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

Eksekusi final lokal: **49 test, seluruhnya OK, tanpa skip**, 6,853 detik, Linux PHP 8.3.37/Python 3.11.2. Bash/PHP syntax, ShellCheck 0.9.0, actionlint 1.7.12, Python AST dan whitespace CD lolos. Output aktual tersimpan lokal pada `docs/deployment/cd-validation-20261213-final.log`; file log diabaikan Git oleh aturan `*.log` yang sudah ada. Validasi host `git diff --check` juga lolos. Regression deadline yang sebelumnya tidak deterministik pada Windows telah diperbaiki untuk memeriksa batas maksimum pengamatan (SECONDS juga bertambah menurut wall time); pengujian Windows tersebut dijalankan ulang dan lolos.

## Batas hasil investigasi 13 Desember 2026

Koneksi SSH read-only lokal dengan key yang sudah ada gagal saat banner exchange, sebelum autentikasi. GET `/up` dan `/build/manifest.json` masing-masing HTTP 200 pada saat pemeriksaan. Ini menunjukkan kedua endpoint merespons, bukan bukti CD revisi ini berhasil, seluruh fitur normal, database tidak berubah, atau tidak ada worker tertinggal. Root cause server belum dapat ditentukan tanpa journal/log/proses. Revisi lokal harus melalui review/persetujuan commit/push, CI exact SHA sukses, dry run terotorisasi, pemeriksaan worker lama, lalu persetujuan deployment aktual. Tidak ada klaim Definition of Done production sebelum seluruh tahap itu terbukti.

Referensi: [GitHub branch policy API](https://docs.github.com/en/rest/deployments/branch-policies), [GitHub environments](https://docs.github.com/en/actions/reference/workflows-and-actions/deployments-and-environments), [workflow runs API](https://docs.github.com/en/rest/actions/workflow-runs), [artifact API](https://docs.github.com/en/rest/actions/artifacts).

Referensi operasional: [semantik flock dan keterbatasan filesystem](https://man7.org/linux/man-pages/man1/flock.1.html), [diagnostik SSH Hostinger](https://www.hostinger.com/support/5634587-how-to-solve-the-most-common-errors-in-ssh-at-hostinger/), [kapabilitas background process Hostinger](https://www.hostinger.com/support/which-server-capabilities-are-supported-at-hostinger/). Panduan provider bukan bukti konfigurasi aktual akun; konfirmasi operasional tetap diperlukan.
