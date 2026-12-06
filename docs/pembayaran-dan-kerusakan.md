# Pembayaran dan penanganan kerusakan

## Pembayaran dan surat

Pendaftaran mandiri disimpan sebagai `menunggu_pembayaran`. Client langsung diarahkan ke Pembayaran. Setelah seluruh tagihan dalam satu pendaftaran/masa hunian selesai, status berubah menjadi `menunggu_verifikasi` dan tampil dalam antrean Admin Layanan. KIP-K, internasional ditanggung, dan Summer Course mengikuti pembiayaan khusus yang sudah ditentukan. Tagihan positif yang masih belum dibayar tetap menghalangi penyelesaian administrasi.

Rincian Tagihan memuat identitas akun, kategori, pilihan hunian, seluruh nilai tagihan dan jumlah pembayaran aktual. Data Pendaftar dan Panduan Pembayaran tidak menjadi bagian terpisah.

Kotak judul pembayaran menampilkan total tagihan di sebelah kanan. Status dan riwayat tagihan berada dalam satu tabel selebar halaman, dengan preview/download surat pada kolom kanan. Riwayat pendaftaran Client yang belum ditempatkan ditampilkan bersama Riwayat Penempatan Kamar; pendaftaran yang telah mempunyai penempatan tidak ditampilkan dua kali. ID pendaftaran dan penempatan tetap disimpan tanpa ditampilkan pada halaman Client. Detail pada Riwayat Verifikasi Admin dibuka dalam modal baca saja.

BNI memakai Core API. BSI memakai Snap Checkout dengan `enabled_payments: [bsi_va]`, sehingga nomor VA tujuan adalah BSI. Server Key perlu izin Core API dan Snap Checkout sesuai kanal yang digunakan. Konfigurasi proyek ini tetap Sandbox. BSI memerlukan webhook HTTPS publik untuk menerima transaction ID; ID tersebut diverifikasi kembali ke Midtrans melalui Get Status dengan header `transaction-source: SNAP_API`. Status dari browser tidak digunakan sebagai bukti pelunasan.

VA Bank Nagari belum terhubung: akun Midtrans yang tersedia tidak menyediakan kanal VA Nagari pada daftar bank yang didokumentasikan. Opsi ditampilkan dengan keterangan belum terhubung, dinonaktifkan, dan ditolak backend. Aktivasi memerlukan layanan VA Nagari atau gateway tambahan beserta kontrak API dan kredensialnya. Nagari tidak dialihkan menjadi VA bank lain.

`PaymentClearanceService` memeriksa semua baris pembayaran terkait. Pelunasan resmi memerlukan status `lunas`/`terverifikasi` dan tanggal bayar. Settlement Sandbox yang telah diverifikasi server memenuhi alur pengujian, tetapi tidak mengubah tagihan menjadi pelunasan uang sungguhan. Status lama `simulasi_lunas` tidak diterima sebagai bukti pembayaran.

Surat disimpan privat pada disk `local`, terhubung ke pendaftaran, mempunyai snapshot data dan fingerprint himpunan tagihan. Pelunasan yang sama memakai surat yang sama. Jika tagihan baru muncul dan belum dibayar, akses surat lama dihentikan sampai seluruh tagihan kembali selesai. Riwayat surat sebelumnya tetap tersimpan. Client pemilik, Admin Layanan, serta Fasilitator pada pengajuan check-out terkait mendapat preview/download melalui endpoint yang memeriksa hak akses.

Desain surat mengikuti struktur dokumen acuan yang diberikan pengguna: kop Universitas Andalas/Andalas Residence, judul, nomor, identitas, pernyataan pelunasan, dan ruang tanda tangan. Nomor dan waktu dibuat sistem; contoh nomor/tanggal tidak disalin. Fakultas yang belum tersedia di database ditampilkan sebagai tanda kosong. Klaim administrasi pengembalian kunci hanya ditambahkan setelah check-out disetujui. Nama penandatangan dapat diatur dengan `HOUSING_PAYMENT_LETTER_SIGNER`; tidak ada gambar tanda tangan yang dibuat. PDF Sandbox ditandai sebagai simulasi pada setiap halaman.

Check-out memeriksa status pembayaran yang sama ketika diajukan dan disetujui. Fasilitator melihat status dan surat tanpa nominal pembayaran. Client tidak diminta mengunggah ulang bukti bayar.

## Kerusakan

Laporan Client dan GO diterima lalu didistribusikan otomatis. Teknisi yang dipilih harus aktif. Urutan pemilihan adalah jumlah pekerjaan aktif paling sedikit, waktu penugasan terakhir paling lama, kemudian ID pengguna terkecil. Pekerjaan selesai/dibatalkan tidak dihitung. Pemilihan dan penulisan menggunakan transaksi dan mutex database `repair_dispatch_locks` sehingga laporan bersamaan dihitung secara berurutan. Kunci unik `laporan_aktif_id` mencegah dua penanggung jawab aktif untuk laporan yang sama; penugasan historis tidak dihapus.

Jika belum tersedia teknisi aktif, laporan tetap tersimpan sebagai `menunggu_distribusi`. Aktivasi akun teknisi memicu percobaan kembali setelah transaksi akun selesai. Scheduler juga menyediakan percobaan berkala.

Lima tahap yang ditampilkan ialah laporan dibuat, laporan diterima, pekerjaan didistribusikan, dalam proses pengerjaan, dan selesai diperbaiki. Hanya tahap yang telah terlaksana dapat dibuka. Foto awal berasal dari laporan; foto pengerjaan dan penyelesaian berasal dari entri riwayat masing-masing, tanpa menggabungkannya. Waktu lama yang tidak tercatat ditampilkan secara jujur. Foto hilang tidak diganti dengan dokumentasi tahap lain.

Teknisi hanya dapat membuka/mengubah penugasan aktif miliknya. Tombol Lanjutkan Pekerjaan membuka modal upload dan catatan. Backend hanya mengizinkan `ditugaskan -> dalam_pengerjaan -> selesai` (pekerjaan tertunda lama dapat dilanjutkan ke pengerjaan), dengan foto JPG/PNG maksimal 5 MB pada kedua transisi. Foto lama tetap tersimpan. Kondisi fasilitas kembali baik hanya jika tidak ada laporan aktif lain pada fasilitas yang sama.

Lihat Detail pada daftar teknisi membuka halaman pekerjaan: informasi pelaporan di atas, lalu tiga tahap pekerjaan yang saling terhubung dan tombol Lanjutkan Pekerjaan. Setelah menyimpan tahapan, teknisi kembali ke halaman detail yang sama. Client melihat deskripsi sebelum pelacakan, dengan tombol preview foto awal di kanan. Berkas route PHP tidak boleh mempunyai output sebelum `<?php`; baris kosong tersebut dapat merusak respons foto/PDF dan Content-Length.

Monitoring Pimpinan menghitung penugasan, pekerjaan menunggu, proses, aktif, selesai, serta rata-rata durasi berdasarkan data sebenarnya. Waktu penyelesaian yang tidak tersedia tidak diganti dengan perkiraan.

## Check-out, pemeriksaan, dan monitoring

Check-out tidak meminta unggahan bukti pembayaran. Pengajuan yang sedang berjalan tidak dapat digandakan. Setelah ditolak, Client membuat pengajuan baru pada penempatan yang sama; pengajuan, pemeriksaan, foto, dan keputusan lama tetap menjadi arsip. Pemeriksaan GO yang lama tidak memenuhi syarat persetujuan pengajuan baru.

Daftar pemeriksaan memakai ID fasilitas aktif milik kamar penghuni. Backend menolak fasilitas kamar lain dan kondisi selain `baik`/`rusak`. Foto disimpan per fasilitas secara privat; unggahan baru tidak menghapus foto dari pengajuan sebelumnya. Kamera langsung tersedia pada pelaporan Client, GO, pemeriksaan per fasilitas, dan bukti pekerjaan teknisi. Kamera dihentikan ketika modal ditutup atau foto selesai diambil.

Persetujuan akhir melalui satu `CheckoutService`: memeriksa pelunasan dan pemeriksaan GO, menutup penempatan, melepas bed, serta memperbarui kondisi/ketersediaan kamar. `CheckoutLetterService` menerbitkan PDF Surat Check-out untuk setiap kategori dan PDF Surat Bebas Asrama hanya bagi kategori `kipk`. Surat lama kategori lain tetap tersimpan, tetapi akses Surat Bebas Asrama untuk kategori tersebut ditolak. Nomor surat per pengajuan tidak digandakan. Preview/download hanya tersedia bagi Client pemilik dan Fasilitator. Jika ada tagihan baru yang belum selesai, akses surat ditahan.

Card kedua Pimpinan menuju Dashboard Keuangan yang membaca tagihan dan pembayaran tersimpan. Penerimaan resmi memakai pembayaran lunas bertanggal bayar; transaksi Sandbox disajikan terpisah dari penerimaan resmi. Monitoring teknisi menghitung status pekerjaan terbaru dan tidak menghitung laporan dibatalkan sebagai pekerjaan aktif. Penyimpanan, pengiriman pengajuan, penyelesaian pemeriksaan, dan persetujuan berjalan langsung setelah validasi. Penghapusan serta keluar akun memakai modal konfirmasi bersama dengan tombol Ya merah dan Batal biru. Menu profil memakai komponen navbar bersama untuk seluruh aktor.

Riwayat Penempatan Kamar yang berstatus **Sudah Check-out** menyediakan tombol **Lihat Detail**. Tombol membuka modal berisi data penghuni, kamar/bed, tanggal masuk dan check-out, serta dokumen penempatan tersebut. Surat Keterangan Telah Membayar, Surat Check-out, dan Surat Keterangan Bebas Asrama ditampilkan hanya jika tersedia sesuai kategori dan status pelunasan. Preview tetap membuka lembar A4 pada tab baru; download memakai endpoint surat privat yang sama. Detail hanya dapat dibuka oleh Client pemilik dan tidak mengambil dokumen dari pendaftaran terbaru yang berbeda.

Halaman serta menu **Monitoring Kerusakan** Pimpinan dihapus. **Kinerja Teknisi** tetap menampilkan produktivitas, beban kerja, dan durasi aktual; metrik kepatuhan/kesesuaian SLA dihapus dari kartu, tabel, detail personil, dan rekap cetak.

## Menjalankan

```powershell
composer install
php artisan migrate
php artisan payments:reconcile
php artisan repairs:distribute
npm run build
```

Untuk pengembangan, jalankan `php artisan schedule:work` pada proses tersendiri. Pada server, jalankan scheduler Laravel melalui cron/task scheduler setiap menit. Distribusi dijadwalkan setiap menit dan rekonsiliasi pembayaran setiap lima menit. Webhook dan sinkronisasi pembayaran tetap bekerja tanpa menunggu scheduler.

Dokumentasi kanal: https://docs.midtrans.com/reference/bsi-virtual-account dan https://docs.midtrans.com/reference/virtual-account-api-bank-transfer.
