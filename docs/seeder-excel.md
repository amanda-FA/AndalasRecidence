# Data awal Andalas Residence dari Excel

Sumber utama adalah `Data_Seeder_Andalas_Residence.xlsx` di folder proyek. Salinan tersebut lebih baru daripada salinan Downloads saat implementasi. Workbook dibaca sebagai data; sheet panduan dan catatan tidak dijalankan sebagai perintah. Tidak ada migration atau kolom database baru untuk mengakomodasi workbook.

Seluruh baris operasional diimpor ke `database/seeders/data/*.json`. File JSON menggunakan nama kelompok tabel, menyimpan referensi lookup yang diperlukan, dan dapat digunakan langsung di hosting tanpa Python atau pustaka Excel untuk PHP. `manifest.json` mencatat SHA-256 workbook, jumlah baris setiap sheet, jumlah data hasil normalisasi, dan pemetaan yang diterapkan. Password awal dikompilasi menjadi bcrypt; plaintext tidak ditulis ke JSON.

## Susunan seeder

`DatabaseSeeder` memanggil seeder berikut dalam satu transaksi, dengan event model dinonaktifkan selama pengisian data awal:

1. `RoleSeeder`: 6 role.
2. `JenisClientSeeder`: 7 kategori Client.
3. `PenggunaSeeder`: 12 akun, yaitu Pimpinan 1, Admin Layanan 1, GO 3, Fasilitator 3, Teknisi 3, Client 1.
4. `ClientSeeder`: 1 profil Client, terhubung ke akun dan kategori.
5. `GedungSeeder`: 10 gedung beserta foto dan koordinat.
6. `GedungJenisClientSeeder`: 46 hubungan gedung dengan kategori Client.
7. `TipeKamarSeeder`: 34 konfigurasi tipe, kapasitas, harga, dan satuan.
8. `KamarSeeder`: 798 kamar unik.
9. `BedSeeder`: 2.482 bed sesuai baris workbook.
10. `FasilitasSeeder`: 12 pilihan master dan 2.334 fasilitas terpasang.
11. `JenisBerkasSeeder`: 3 jenis dokumen persyaratan.
12. `PeriodePendaftaranSeeder`: 1 periode pendaftaran.
13. `TarifHunianSeeder`: 40 tarif hunian.

Seeder utama tidak membuat pendaftaran, pembayaran, penempatan penghuni, laporan kerusakan, checkout, atau surat contoh. Empat seeder demo transaksi lama beserta pengujian dan petunjuk khususnya sudah dihapus. `DataAsramaSeeder` tetap menjadi pintu kompatibilitas untuk kelompok hunian, dan `PilihanFasilitasSeeder` untuk pilihan fasilitas saja; keduanya mengambil sumber JSON yang sama dan masih digunakan pengujian data master.

## Pemetaan ke skema yang ada

- Kolom `*_ref` adalah lookup, bukan kolom database baru. Nama gedung, email, nomor kamar, dan kode konfigurasi dihubungkan ke foreign key yang sebenarnya.
- Nama gedung memakai awalan `Asrama`, misalnya `Asrama Hijau (G)`. Compiler menyamakan seluruh referensi gedung dengan nama tersebut. Nama lama tanpa awalan, dengan awalan `Gedung`, atau `Gedung Asrama` dikenali saat seeding agar ID gedung dan hubungan kamar tetap dipertahankan.
- Kode `konfigurasi_ref` tidak disisipkan ke `deskripsi` dan tidak menjadi kolom `tipe_kamar`. Konfigurasi tiap gedung tetap berbeda walaupun sebagian nama, kapasitas, dan harga sama. ID dapat ditemukan kembali dari hubungan kamar/tarif dan konfigurasi yang belum terpakai; pengulangan seeder mempertahankan ID.
- Input koordinat gabungan dipisahkan ke kolom `latitude` dan `longitude` yang sudah ada, dengan presisi database tujuh angka desimal.
- Satuan tarif tahunan dan bulanan dipetakan ke `tahun_orang` dan `bulan_orang` di `tarif_hunian`, sesuai pembacaan pembayaran. `tipe_kamar.satuan_tarif` tetap `tahun`, `bulan`, atau `hari`. Nominal Excel tidak diubah.
- Harga pada form pendaftaran menggunakan tarif kategori Client yang sama dengan perhitungan pembayaran. Contohnya, Umum di Oren menggunakan tarif harian mahasiswa Rp75.000 dan umum Rp100.000 sesuai workbook.
- Master fasilitas kamar berjumlah 11; master gedung adalah `Kamar Mandi Luar`. Seluruh 293 referensi kamar untuk fasilitas bersama tersebut dikelompokkan menjadi empat fasilitas gedung: Pupera Putri, Menpera, Hijau, dan Nakes. Referensi berulang tidak dianggap sebagai 293 unit kamar mandi fisik.
- `Full Furniture` dipertahankan sebagai nama sumber; isinya tidak ditebak menjadi inventaris baru. Kolom sumber/catatan dan sheet `sumber_tarif` digunakan sebagai acuan audit, tanpa membuat tabel tambahan.
- Kapasitas 1 pada ASN mengikuti workbook sebagai satu slot keluarga. Seeder tidak menebak jumlah anggota keluarga atau menambah bed.

## Foto gedung

Foto diambil dari `resources/images/gedung`, disalin ke disk `public` pada path `gedung/<nama-file>`, dan path-nya disimpan di `gedung.foto`.

| Gedung | File |
| --- | --- |
| Asrama RPX (A) | `rpx.png` |
| Asrama Rusunawa (B) | `rusunawa.png` |
| Asrama Pupera Putri (C) | `pupera_putri.png` |
| Asrama Menpera (D) | `menpera.png` |
| Asrama RMS (E) | `asrama_RMS.png` |
| Asrama Oren (F) | `asrama_oren.png` |
| Asrama Hijau (G) | `asrama_hijau.png` |
| Asrama Pupera Putera (H) | `pupera_putra.png` |
| Asrama Nakes | `rusun_nakes.webp` |
| Asrama ASN | `rusun_ASN.png` |

Gunakan nama file dan huruf besar/kecil yang sama saat memindahkan proyek ke hosting.

## Memperbarui sumber

Setelah mengedit dan menyimpan Excel, jalankan dari folder proyek:

```powershell
python tools/import-seed-workbook.py
```

Compiler memeriksa duplikasi kunci, referensi, jumlah kamar setiap gedung, lantai, kapasitas, bed, kategori, tanggal periode, serta foto sebelum menulis hasil normalisasi. Baris formula/error memerlukan pemeriksaan dan tidak dijadikan nilai diam-diam. Password hash lama digunakan kembali jika password sumber tidak berubah, sehingga pengulangan compiler juga stabil.

Untuk instalasi pada database kosong:

```powershell
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
```

Di hosting hanya file aplikasi, JSON hasil kompilasi, dan gambar sumber yang dibutuhkan untuk menjalankan seeder. Python digunakan saat menyiapkan ulang data dari Excel, bukan pada request aplikasi.

## Pengulangan pada database yang sudah digunakan

`db:seed` tidak menghapus transaksi lama. Akun dicocokkan melalui email dan kata sandi yang sudah diubah tidak diatur ulang. Nama gedung lama dengan awalan `Gedung Asrama` dapat dipetakan ke nama Excel tanpa mengganti ID gedung. Kondisi kamar, bed, dan fasilitas terpasang yang sudah ada dipertahankan; kapasitas yang bertentangan dengan penempatan aktif membatalkan transaksi.

Pilihan fasilitas master yang memiliki lingkup tetapi tidak ada dalam Excel dinonaktifkan agar tidak tampil sebagai pilihan lama. Inventaris dan sejarahnya tetap tersedia. Fasilitas lama yang namanya cocok dihubungkan ke master tanpa mengganti ID atau kondisi inventaris.

Pengulangan seeder bukan reset database. Data di luar Excel dan riwayat lama tidak dihapus secara otomatis. Untuk membuat database lokal benar-benar sama dengan instalasi awal, lakukan reset terpisah setelah mencadangkan database dan memastikan riwayat lama memang boleh dikosongkan.
