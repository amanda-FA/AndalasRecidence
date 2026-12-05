# Master bed dan penempatan penghuni

Migrasi `2026_12_05_000005_create_bed_table.php` membuat tabel `bed` dengan kolom `id_bed`, `id_kamar`, `nomor_bed`, dan `status_operasional`. Kombinasi kamar dan nomor bed harus unik. Nomor 1 ditampilkan sebagai A, 2 sebagai B, dan seterusnya. Status operasional disimpan sebagai `layak`, `perbaikan`, atau `nonaktif`.

`penempatan_kamar.id_bed` adalah foreign key ke master bed. Nomor bed pada penempatan tetap dipertahankan untuk kompatibilitas dan riwayat. Penyimpanan melalui model menyelaraskan ID bed, kamar, dan nomor bed. Identitas bed yang sudah memiliki riwayat penempatan tidak dapat diubah, dan foreign key mencegah penghapusan bed tersebut.

Saat migrasi, bed dibuat berdasarkan kapasitas setiap kamar. Penempatan lama yang sudah memiliki nomor bed dihubungkan ke master yang sesuai, termasuk riwayat hunian selesai. Nomor bed lama yang belum diketahui tetap NULL; sistem tidak menentukan posisi penghuni secara acak. Posisi yang pernah tercatat di luar kapasitas saat ini dipertahankan, tetapi tidak dapat dipilih untuk penempatan baru.

Kamar baru otomatis mendapatkan bed. Perubahan tipe/kapasitas melalui kelola kamar menambahkan nomor bed yang diperlukan tanpa mengganti ID, status operasional, atau menghapus riwayat bed lama. Bed di luar kapasitas tidak ditawarkan; jika kapasitas ditambah kembali, identitas bed tersebut dapat digunakan kembali. Validasi kelola kamar tetap mencegah pengurangan kapasitas di bawah jumlah atau nomor bed penghuni aktif.

`BedSeeder` dijalankan setelah `KamarSeeder` oleh `DatabaseSeeder` dan mengimpor seluruh baris bed dari sumber Excel. Setelah data gedung dan kamar sumber tersedia, seeder bed dapat dijalankan secara terpisah:

```shell
php artisan db:seed --class=BedSeeder
```

Seeder dapat diulang tanpa menggandakan bed, mengatur ulang status operasional, atau menebak nomor bed yang belum tercatat. Seeder juga menghubungkan penempatan lama yang nomor bed-nya sudah diketahui. Untuk rekonsiliasi kapasitas kamar yang ditambahkan melalui aplikasi, model kamar menggunakan `BedInventoryService`; layanan tersebut terpisah dari impor data awal Excel.

Penempatan oleh Admin Layanan hanya menerima bed yang terdaftar, layak, dalam kapasitas, dan kosong pada rentang hunian yang dipilih. Validasi dilakukan ulang dalam transaksi dengan kunci kamar dan bed. Client tetap hanya dapat memilih gedung dan tipe kamar sesuai kategorinya; ID bed tidak dapat dikirim dari form pendaftaran Client. Detail kamar dan pilihan penempatan membaca master bed.

Keterisian tidak disimpan ulang sebagai kolom status. `Bed::status_hunian` membaca penempatan aktif hari ini dan menghasilkan `terisi`, `kosong`, atau `perlu_pendataan` jika posisi bed penghuni lama belum diketahui. Penempatan mendatang tetap diperiksa berdasarkan rentang tanggal saat Admin memilih bed. Ketika checkout selesai, status penempatan ditutup; bed kembali kosong, dan riwayat penghuni tetap terhubung.
