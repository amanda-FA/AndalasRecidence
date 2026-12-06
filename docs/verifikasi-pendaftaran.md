# Verifikasi pendaftaran

Admin Layanan membuka `/verifikasi-pendaftaran`. Ringkasan, filter jalur/periode/status, tanggal dan jam memakai database. Antrean dan riwayat berada di dua tabel dengan paginasi terpisah: antrean diurutkan berdasarkan tanggal pendaftaran paling lama, riwayat berdasarkan waktu verifikasi paling baru. Kolom tanggal/jam berada di kiri; ID dan berkas tidak ditampilkan pada tabel. Ikon tiga titik membuka halaman detail. Detail merupakan halaman tersendiri. Berkas disimpan di disk lokal privat dan hanya dapat dibuka Admin Layanan melalui route yang memeriksa kecocokan berkas dengan pendaftaran.

Jenis client dan aturan pemilihan kamar didefinisikan pada `JenisClient`. Form registrasi, pendaftaran hunian, dan verifikasi memakai aturan yang sama:

| Jenis client | Pemilihan gedung dan tipe kamar |
| --- | --- |
| Maba Lokal KIP-K | Ditempatkan admin |
| Maba Lokal NON KIP-K | Dipilih client |
| Mahasiswa S1 Non Maba | Dipilih client |
| Internasional/S2/S3 pribadi | Dipilih client |
| Internasional/S2/S3 ditanggung | Ditempatkan admin |
| Non Mahasiswa (UMUM) | Dipilih client |
| Summer Course | Ditempatkan admin |

Jalankan `php artisan db:seed --class=JenisClientSeeder` untuk memperbarui master jenis client. Seeder mengganti nama Mahasiswa Reguler menjadi Maba Lokal NON KIP-K, Mahasiswa KIP-K menjadi Maba Lokal KIP-K, dan Non-Mahasiswa / Tamu menjadi Non Mahasiswa (UMUM). Kategori lama Mahasiswa Internasional dan Mahasiswa Pascasarjana dipetakan ke Internasional/S2/S3 pribadi. ID kategori dipertahankan saat mengganti nama; jika kategori tujuan sudah ada, referensi client dipindahkan sebelum kategori lama dihapus. Jenis lama yang tidak dikenali membatalkan transaksi agar tidak dipetakan sembarangan. Seeder dapat diulang tanpa mengubah pendaftaran, berkas, atau penempatan. `status_KIPK` diselaraskan dengan kategori Maba Lokal KIP-K; aturan pemilihan kamar mengikuti kategori, termasuk internasional ditanggung yang bukan penerima KIP-K.

Registrasi akun menyimpan kategori yang dipilih. Form pendaftaran memiliki unggahan terpisah untuk Kartu Keluarga (KK), KTP, dan Hasil Tes Kesehatan; seluruh jenis berkas yang diwajibkan harus lengkap.

NIM / nomor identitas pada formulir pendaftaran bersifat readonly dan selalu menggunakan data profil. Kiriman formulir tidak dapat mengganti identitas Client. Jika identitas belum terisi, lengkapi melalui Pengaturan Profil sebelum mendaftar.

Periode pendaftaran hanya wajib untuk Maba Lokal KIP-K dan Maba Lokal NON KIP-K. Periode harus berstatus dibuka, tanggal hari ini berada dalam rentang pendaftaran, dan `kategori_client` memuat kategori Client. Admin memilih kategori tersebut pada modal tambah/edit periode. Tahun akademik memakai format `YYYY/YYYY` dengan tahun akhir sama dengan tahun awal ditambah satu. Pencarian, filter, paginasi, dan penyimpanan periode memperbarui tabel tanpa memuat ulang halaman; perubahan status tersedia pada modal edit.

Lima kategori lain (S1 Non Maba, Internasional/S2/S3 pribadi, Internasional/S2/S3 ditanggung, umum, Summer Course) mendaftar tanpa periode. Field periode disembunyikan dan `pendaftaran_hunian.id_periode` disimpan NULL, termasuk ketika request menyisipkan ID periode. Pendaftaran tanpa periode tampil sebagai **Tanpa periode** pada riwayat Client dan verifikasi Admin. Pengajuan aktif ganda ditolak; Client dapat mendaftar kembali setelah pengajuan sebelumnya ditolak/dibatalkan atau hunian selesai.

Pengaturan Profil tersedia untuk seluruh aktor melalui ikon profil header. Role dan kategori Client tidak dapat diubah dari profil. Nomor telepon baru atau yang diubah harus terdiri dari 11–13 digit angka; NIM/nomor identitas hanya menerima angka dan disimpan sebagai string. Registrasi akun mewajibkan keduanya. Menu Keluar pada header dan sidebar membuka konfirmasi sebelum sesi diakhiri.

Admin Layanan mengelola Teknisi, GO, dan Fasilitator melalui `/manajemen-akun`. Penghapusan menonaktifkan akun (`status_aktif = 0`) tanpa menghapus riwayat atau referensi transaksi. Akun nonaktif tidak dapat login dan sesi aktifnya ditutup pada request berikutnya; akun dapat diaktifkan kembali melalui edit. Menu Profil Petugas GO dipindahkan ke Pengaturan Profil; URL profil GO lama mengarah ke halaman baru.

## Upgrade database yang sudah memiliki berkas pendaftaran

Migrasi jenis berkas mempertahankan ID, pendaftaran pemilik, path file, dan tanggal unggahan berkas lama. Kolom `berkas_pendaftaran.id_jenis_berkas` menerima `NULL` untuk berkas lama yang belum diketahui jenisnya. Isi dokumen tidak ditebak dari urutan unggahan atau nama file. Upload baru tetap wajib mengirim jenis berkas yang valid melalui validasi aplikasi; FK tetap menolak ID jenis yang tidak ada.

Migrasi `2026_11_20_000008_allow_unclassified_legacy_registration_documents` menyamakan instalasi yang sudah menjalankan versi awal dengan kolom wajib. Rollback migrasi penyesuaian ini mempertahankan kolom nullable agar berkas yang belum diklasifikasikan tidak dipaksa ke jenis sembarang. Rollback seluruh fitur tetap menghapus kolom relasi melalui migrasi pembuatnya.

Setelah memperbarui kode, jalankan `php artisan migrate` dan `php artisan db:seed --class=JenisBerkasSeeder`. Gunakan migrasi biasa untuk database berisi data. Admin membuka detail Verifikasi Pendaftaran, mencari bagian **Berkas Lama Belum Diklasifikasikan**, membuka masing-masing file, lalu memilih jenis KK, KTP, atau hasil tes kesehatan dan menekan **Simpan Jenis Berkas**. Jenis yang sudah ditetapkan tidak dapat ditimpa melalui endpoint ini. Path, file, dan status pendaftaran tidak diubah oleh klasifikasi. Berkas tambahan dengan jenis sama tetap memiliki tautan akses tersendiri.

Sistem menolak verifikasi selama masih ada berkas tanpa jenis atau persyaratan belum lengkap. Setelah seluruh jenis ditentukan dan file lengkap tersedia, alur verifikasi kembali berjalan seperti biasa. Penyesuaian ini tidak menghapus database atau berkas unggahan.

Empat kategori yang diizinkan memilih sendiri menentukan **gedung dan tipe kamar**. Tanggal hunian diisi otomatis oleh sistem sejak tanggal pendaftaran untuk satu satuan tarif: satu tahun, satu bulan, atau satu hari. Input tanggal dari Client diabaikan; tanggal hanya dapat diubah Admin saat Verifikasi Pendaftaran. Pilihan gedung disimpan pada `pendaftaran_hunian.id_gedung`; `id_kamar` tetap NULL sampai Admin melakukan penempatan. Backend menolak `id_kamar`, `nomor_bed`, dan `pilihan_bed` dari Client, memeriksa jenis kelamin profil, kategori gedung, tipe, harga, kondisi, dan kapasitas. Maba Lokal KIP-K, Internasional/S2/S3 ditanggung, dan Summer Course tidak memilih gedung maupun tipe sendiri.

Setelah pengajuan, Client diarahkan ke Pembayaran. Tagihan mandiri dapat diterbitkan sebelum verifikasi berdasarkan gedung, tipe, harga per orang, satuan tahun/bulan/hari, dan tanggal hunian. Tagihan yang sudah diterbitkan mempertahankan nominalnya. Admin tidak dapat menerima atau menempatkan Client mandiri sebelum pembayaran selesai. KIP-K, beasiswa ditanggung, dan Summer Course tetap mengikuti pembiayaan khusus. Settlement Sandbox yang sudah diverifikasi server hanya memenuhi gerbang pengujian pada lingkungan lokal; tidak mengubah status menjadi pelunasan resmi.

Tombol **Terima Verifikasi** membawa Admin ke pemilihan kamar dan bed untuk seluruh kategori. Untuk kategori mandiri, gedung dan tipe mengikuti pilihan yang dibayar Client. Rentang tanggal otomatis tetap dapat diedit Admin; saat tanggal masuk diganti, tanggal keluar dihitung ulang sesuai satuan tarif dan dapat disesuaikan lagi. Tekan **Terapkan** untuk memperbarui ketersediaan bed sebelum menyimpan penempatan. Admin menentukan gedung/tipe bagi tiga kategori penempatan khusus. Semua penempatan memeriksa ulang gender, kategori, kapasitas, irisan tanggal, serta nomor bed dalam transaksi dan penguncian data. Lokasi kunci diisi dari konfigurasi gedung, dan kontak WhatsApp harus 11-13 digit angka. Penghuni lama dengan posisi bed belum tercatat tidak ditebak; kamar tersebut perlu pendataan sebelum penempatan baru.

Berkas menggunakan nama **Kartu Keluarga (KK)**, **KTP**, dan **Hasil Tes Kesehatan**. Client dapat melihat preview sebelum mengirim. Admin mempunyai preview dan download privat yang memeriksa kepemilikan berkas terhadap pendaftaran. Tindakan **Perlu Perbaikan** membuka modal alasan wajib; Client mengirim ulang dokumen dari Riwayat Pendaftaran, dan unggahan sebelumnya tetap tersimpan. Tindakan Tolak Pendaftaran tidak lagi tersedia. Riwayat Pendaftaran berada di atas Riwayat Penempatan Kamar.

Fasilitator membuka detail gedung untuk melihat informasi, fasilitas, peta, serta status hunian tiap kamar. Detail kamar menampilkan kapasitas, harga per orang, dan penghuni per bed. Kamar baru mengikuti ID gedung yang dikelola dan lantai tidak boleh melebihi jumlah lantainya. Pilihan tipe adalah Premium, Medium, Standar, Umum, dan Umum VIP. Gedung memakai peruntukan putra, putri, atau campuran; A-E putri, F-H putra, Nakes dan ASN campuran. Koordinat Google Maps diisi pengelola tanpa menebak lokasinya.

Upgrade memakai `php artisan migrate`. Data master hunian diperbarui melalui `php artisan db:seed --class=DataAsramaSeeder`, yang memanggil seeder per tabel menggunakan sumber Excel. Konfigurasi tipe dan tarif mengikuti Excel; riwayat penempatan dan pembayaran tetap dipertahankan. Konfigurasi generik lama dengan harga nol diselaraskan dengan kamar sumber tanpa mengubah nominal tagihan yang sudah diterbitkan. Tarif sumber tanpa kamar fisik yang sesuai tidak membuat kamar fiktif. Urutan seeder lengkap dan langkah instalasi tersedia di `docs/seeder-excel.md`.

Input lokasi gedung menerima satu pasangan koordinat hasil salinan Google Maps, misalnya `-0.9175531783646158, 100.45330081273018`. Sistem memvalidasi rentang titik dan menyimpannya pada kolom koordinat yang sudah ada. Detail kamar pada daftar kamar dan halaman detail gedung dibuka melalui modal yang sama. Tombol tambah kamar berada pada Manajemen Kamar; tombol edit tetap berada pada tabel pengelolaan, tanpa tombol edit pada isi detail kamar. Penyimpanan akun langsung memperbarui tabel dan menampilkan pesan berhasil tanpa dialog konfirmasi tambahan.

Verifikasi dan penempatan dijalankan dalam satu transaksi dengan penguncian client, pendaftaran, serta kamar. Sistem memeriksa ulang status, berkas, peruntukan, kondisi kamar, kapasitas/bed, dan penempatan lain milik client. Pengajuan yang sudah diproses tidak dapat diproses ulang. Admin dapat mengembalikan status menjadi perlu perbaikan dengan catatan wajib. Status ditolak pada data historis tetap ditampilkan. Rentang tanggal hunian dihitung inklusif; bed yang berakhir pada suatu tanggal dapat digunakan lagi mulai hari berikutnya.

`tanggal_daftar` dan `tanggal_verifikasi` kini bertipe datetime. Waktu aplikasi menggunakan Asia/Jakarta (WIB). Data lama yang semula hanya bertipe date tidak mempunyai informasi jam asli. `penempatan_kamar.rencana_keluar` adalah akhir hunian yang direncanakan; `tanggal_keluar` tetap dipakai untuk tanggal keluar aktual.

PHP lokal `C:/php84/php.ini` memakai batas file 10 MB dan batas request 64 MB untuk mendukung unggahan beberapa berkas. Mesin lain perlu menggunakan batas yang memadai; file konfigurasi PHP lokal ini tidak ikut Git.
