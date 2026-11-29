<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\PenugasanPerbaikan;
use App\Models\RiwayatPerbaikan;
use App\Models\Role;
use App\Models\TipeKamar;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class KerusakanBackendSeeder extends Seeder
{
    /**
     * Mengisi data laporan kerusakan, penugasan teknisi, dan riwayat perbaikan untuk pengujian & demonstrasi.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $roleTeknisi = Role::firstOrCreate(['nama_role' => 'Teknisi']);
            $roleClient = Role::firstOrCreate(['nama_role' => 'Client']);
            $jenisReguler = JenisClient::first() ?? JenisClient::create(['jenis' => 'Mahasiswa Reguler']);

            // 1. Pastikan 3 personil Teknisi aktif tersedia
            $techniciansSpec = [
                [
                    'email' => 'teknisi@unand.ac.id',
                    'nama_lengkap' => 'Teknisi Pemeliharaan',
                    'username' => 'teknisi',
                    'no_hp' => '081234567804',
                    'spesialisasi' => 'Mekanikal & Elektrikal (AC & Kelistrikan)',
                    'wilayah_tugas' => 'Klaster Asrama Putra',
                ],
                [
                    'email' => 'hendri.teknisi@unand.ac.id',
                    'nama_lengkap' => 'Hendri Kurniawan',
                    'username' => 'hendri_teknisi',
                    'no_hp' => '081388997711',
                    'spesialisasi' => 'Sanitasi & Perpipaan (Plumbing)',
                    'wilayah_tugas' => 'Klaster Asrama Putri & Fasilitas Bersama',
                ],
                [
                    'email' => 'agus.teknisi@unand.ac.id',
                    'nama_lengkap' => 'Agus Priyanto',
                    'username' => 'agus_teknisi',
                    'no_hp' => '085244556677',
                    'spesialisasi' => 'Pertukangan, Pintu & Fasilitas Kamar',
                    'wilayah_tugas' => 'Seluruh Gedung Asrama',
                ],
            ];

            $technicians = [];
            foreach ($techniciansSpec as $spec) {
                $tech = Pengguna::firstOrCreate(
                    ['email' => $spec['email']],
                    [
                        'id_role' => $roleTeknisi->id_role,
                        'nama_lengkap' => $spec['nama_lengkap'],
                        'username' => $spec['username'],
                        'no_hp' => $spec['no_hp'],
                        'password' => Hash::make('password'),
                        'status_aktif' => 1,
                    ]
                );
                $technicians[] = ['user' => $tech, 'meta' => $spec];
            }

            // 2. Pastikan pelapor Client tersedia
            $clientsSpec = [
                ['nama' => 'Muhammad Fadhil', 'email' => 'client@unand.ac.id', 'username' => 'fadhil_client', 'nim' => '2111522001', 'hp' => '081234567806'],
                ['nama' => 'Ahmad Rizky Pratama', 'email' => 'ahmad.rizky@unand.ac.id', 'username' => 'ahmad_rizky', 'nim' => '2111522002', 'hp' => '082165432109'],
                ['nama' => 'Farhan Maulana', 'email' => 'farhan.maulana@unand.ac.id', 'username' => 'farhan_maulana', 'nim' => '2111522003', 'hp' => '085211223344'],
                ['nama' => 'Bayu Nugraha', 'email' => 'bayu.nugraha@unand.ac.id', 'username' => 'bayu_nugraha', 'nim' => '2111522004', 'hp' => '087799881122'],
                ['nama' => 'Doni Irawan', 'email' => 'doni.irawan@unand.ac.id', 'username' => 'doni_irawan', 'nim' => '2111522005', 'hp' => '081322334455'],
            ];

            $clients = [];
            foreach ($clientsSpec as $cSpec) {
                $cUser = Pengguna::firstOrCreate(
                    ['email' => $cSpec['email']],
                    [
                        'id_role' => $roleClient->id_role,
                        'nama_lengkap' => $cSpec['nama'],
                        'username' => $cSpec['username'],
                        'no_hp' => $cSpec['hp'],
                        'password' => Hash::make('password'),
                        'status_aktif' => 1,
                    ]
                );

                Client::firstOrCreate(
                    ['id_pengguna' => $cUser->id_pengguna],
                    [
                        'id_jenis_client' => $jenisReguler->id_jenis_client,
                        'nomor_identitas' => $cSpec['nim'],
                        'pekerjaan' => 'Mahasiswa S1 Sistem Informasi',
                        'jenis_kelamin' => 'Laki-laki',
                        'status_KIPK' => 0,
                        'alamat_asal' => 'Padang, Sumatera Barat',
                    ]
                );
                $clients[] = $cUser;
            }

            // 3. Pastikan Gedung, Tipe Kamar, dan Kamar tersedia sesuai skema tabel kamar
            $tipeKamar = TipeKamar::first() ?? TipeKamar::create([
                'nama_tipe' => 'Reguler 4 Bed',
                'kapasitas' => 4,
                'tarif' => 1500000,
            ]);

            $gedungs = Gedung::orderBy('id_gedung')->get();
            if ($gedungs->isEmpty()) {
                $gedungs = collect([
                    Gedung::create(['nama_gedung' => 'Gedung Menpera (D)', 'jenis_penghuni' => 'putra', 'jumlah_lantai' => 3]),
                    Gedung::create(['nama_gedung' => 'Gedung Rusunawa 1', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 4]),
                ]);
            }

            $gedungUtama = $gedungs->first();
            $gedungKedua = $gedungs->skip(1)->first() ?? $gedungUtama;

            $kamarA = Kamar::where('id_gedung', $gedungUtama->id_gedung)->first() ?? Kamar::create([
                'id_gedung' => $gedungUtama->id_gedung,
                'id_tipeKamar' => $tipeKamar->id_tipeKamar,
                'nomor_kamar' => '204',
                'lantai' => 2,
                'status_kamar' => 'tersedia',
            ]);

            $kamarB = Kamar::where('id_gedung', $gedungKedua->id_gedung)->where('id_kamar', '!=', $kamarA->id_kamar)->first() ?? Kamar::create([
                'id_gedung' => $gedungKedua->id_gedung,
                'id_tipeKamar' => $tipeKamar->id_tipeKamar,
                'nomor_kamar' => '108',
                'lantai' => 1,
                'status_kamar' => 'tersedia',
            ]);

            // 4. Pastikan Fasilitas tersedia
            $fasAc = Fasilitas::firstOrCreate(
                ['id_gedung' => $gedungUtama->id_gedung, 'id_kamar' => $kamarA->id_kamar, 'nama_fasilitas' => 'AC Pendingin Ruangan'],
                ['kondisi' => 'Dalam Perbaikan', 'aktif' => true]
            );
            $fasWastafel = Fasilitas::firstOrCreate(
                ['id_gedung' => $gedungUtama->id_gedung, 'id_kamar' => null, 'nama_fasilitas' => 'Wastafel Koridor Bersama'],
                ['kondisi' => 'Dalam Perbaikan', 'aktif' => true]
            );
            $fasLampu = Fasilitas::firstOrCreate(
                ['id_gedung' => $gedungKedua->id_gedung, 'id_kamar' => $kamarB->id_kamar, 'nama_fasilitas' => 'Lampu LED Plafon Kamar'],
                ['kondisi' => 'Rusak Ringan', 'aktif' => true]
            );
            $fasPintu = Fasilitas::firstOrCreate(
                ['id_gedung' => $gedungUtama->id_gedung, 'id_kamar' => $kamarA->id_kamar, 'nama_fasilitas' => 'Pintu Kamar & Silinder Kunci'],
                ['kondisi' => 'Baik', 'aktif' => true]
            );
            $fasJendela = Fasilitas::firstOrCreate(
                ['id_gedung' => $gedungKedua->id_gedung, 'id_kamar' => $kamarB->id_kamar, 'nama_fasilitas' => 'Jendela & Engsel Kamar'],
                ['kondisi' => 'Baik', 'aktif' => true]
            );
            $fasKran = Fasilitas::firstOrCreate(
                ['id_gedung' => $gedungKedua->id_gedung, 'id_kamar' => $kamarB->id_kamar, 'nama_fasilitas' => 'Kran Kamar Mandi Dalam'],
                ['kondisi' => 'Baik', 'aktif' => true]
            );

            $now = Carbon::now('Asia/Jakarta');

            // 5. Data Laporan Kerusakan + Penugasan + Riwayat Perbaikan
            $samples = [
                [
                    'client' => $clients[0],
                    'fasilitas' => $fasAc,
                    'deskripsi' => 'Unit AC pendingin ruangan meneteskan air cukup deras ke meja belajar dan hembusan udara kurang dingin.',
                    'tanggal_lapor' => $now->copy()->subDays(1)->toDateString(),
                    'status' => 'dalam_pengerjaan',
                    'tanggal_selesai' => null,
                    'tech' => $technicians[0],
                    'catatan' => 'Saluran pembuangan kondensasi sedang dibersihkan dan tekanan refrigeran diperiksa.',
                    'alasan_tertunda' => null,
                    'start_offset_hours' => 18,
                    'end_offset_hours' => null,
                ],
                [
                    'client' => $clients[1],
                    'fasilitas' => $fasWastafel,
                    'deskripsi' => 'Gagang kran air wastafel koridor patah sehingga air mengalir terus dan membasahi lantai.',
                    'tanggal_lapor' => $now->copy()->subDays(2)->toDateString(),
                    'status' => 'tertunda',
                    'tanggal_selesai' => null,
                    'tech' => $technicians[1],
                    'catatan' => 'Stop kran jalur utama sementara ditutup agar lantai tetap kering.',
                    'alasan_tertunda' => 'Menunggu kran leher angsa 1/2 inch dari gudang logistik',
                    'start_offset_hours' => 42,
                    'end_offset_hours' => null,
                ],
                [
                    'client' => $clients[2],
                    'fasilitas' => $fasLampu,
                    'deskripsi' => 'Lampu utama plafon kamar berkedip dan redup pada malam hari sehingga mengganggu belajar.',
                    'tanggal_lapor' => $now->toDateString(),
                    'status' => 'diajukan',
                    'tanggal_selesai' => null,
                    'tech' => null,
                    'catatan' => null,
                    'alasan_tertunda' => null,
                    'start_offset_hours' => null,
                    'end_offset_hours' => null,
                ],
                [
                    'client' => $clients[3],
                    'fasilitas' => $fasPintu,
                    'deskripsi' => 'Silinder kunci pintu kamar macet dan aus sehingga sulit dikunci dari luar.',
                    'tanggal_lapor' => $now->copy()->subDays(4)->toDateString(),
                    'status' => 'selesai',
                    'tanggal_selesai' => $now->copy()->subDays(3)->toDateString(),
                    'tech' => $technicians[2],
                    'catatan' => 'Silinder kunci diganti baru ukuran 60mm kuningan dan 2 anak kunci diserahkan ke penghuni.',
                    'alasan_tertunda' => null,
                    'start_offset_hours' => 92,
                    'end_offset_hours' => 78, // Durasi 14 Jam (Tepat Waktu <= 24 Jam)
                ],
                [
                    'client' => $clients[4],
                    'fasilitas' => $fasJendela,
                    'deskripsi' => 'Engsel daun jendela longgar dan satu sekrup penahan bingkai terlepas.',
                    'tanggal_lapor' => $now->copy()->subDays(6)->toDateString(),
                    'status' => 'selesai',
                    'tanggal_selesai' => $now->copy()->subDays(5)->toDateString(),
                    'tech' => $technicians[2],
                    'catatan' => 'Engsel dilumasi dan dipasang sekrup penahan baru sehingga jendela kembali rapat.',
                    'alasan_tertunda' => null,
                    'start_offset_hours' => 140,
                    'end_offset_hours' => 122, // Durasi 18 Jam (Tepat Waktu <= 72 Jam)
                ],
                [
                    'client' => $clients[0],
                    'fasilitas' => $fasKran,
                    'deskripsi' => 'Sambungan kran air kamar mandi bocor merembes pada drat dinding.',
                    'tanggal_lapor' => $now->copy()->subDays(8)->toDateString(),
                    'status' => 'selesai',
                    'tanggal_selesai' => $now->copy()->subDays(8)->toDateString(),
                    'tech' => $technicians[0],
                    'catatan' => 'Seal tape diperbarui dan ring karet kran diganti baru, kebocoran teratasi.',
                    'alasan_tertunda' => null,
                    'start_offset_hours' => 190,
                    'end_offset_hours' => 182, // Durasi 8 Jam (Tepat Waktu <= 24 Jam)
                ],
            ];

            foreach ($samples as $s) {
                $laporan = LaporanKerusakan::firstOrCreate(
                    [
                        'id_pengguna' => $s['client']->id_pengguna,
                        'id_fasilitas' => $s['fasilitas']->id_fasilitas,
                        'deskripsi' => $s['deskripsi'],
                    ],
                    [
                        'foto' => null,
                        'tanggal_lapor' => $s['tanggal_lapor'],
                        'status_perbaikan' => $s['status'],
                        'tanggal_selesai' => $s['tanggal_selesai'],
                    ]
                );

                if ($s['tech']) {
                    $techUser = $s['tech']['user'];
                    $techMeta = $s['tech']['meta'];
                    $startTime = $now->copy()->subHours($s['start_offset_hours']);
                    $endTime = $s['end_offset_hours'] !== null
                        ? $now->copy()->subHours($s['end_offset_hours'])
                        : $startTime->copy()->addHours(2);

                    PenugasanPerbaikan::updateOrCreate(
                        ['id_laporan' => $laporan->id_laporan],
                        [
                            'id_pengguna' => $techUser->id_pengguna,
                            'spesialisasi' => $techMeta['spesialisasi'],
                            'wilayah_tugas' => $techMeta['wilayah_tugas'],
                            'catatan' => $s['catatan'],
                            'alasan_tertunda' => $s['alasan_tertunda'],
                            'waktu_penugasan' => $startTime,
                            'waktu_perubahan' => $endTime,
                        ]
                    );

                    if ($laporan->riwayatPerbaikans()->count() === 0) {
                        RiwayatPerbaikan::create([
                            'id_laporan' => $laporan->id_laporan,
                            'id_pengguna' => $techUser->id_pengguna,
                            'status_perbaikan' => 'dalam_pengerjaan',
                            'catatan' => 'Penugasan diterima dan pemeriksaan awal dilakukan.',
                            'waktu_perubahan' => $startTime,
                        ]);

                        if (in_array($s['status'], ['tertunda', 'selesai'], true)) {
                            RiwayatPerbaikan::create([
                                'id_laporan' => $laporan->id_laporan,
                                'id_pengguna' => $techUser->id_pengguna,
                                'status_perbaikan' => $s['status'],
                                'catatan' => $s['catatan'],
                                'alasan_tertunda' => $s['alasan_tertunda'],
                                'waktu_perubahan' => $endTime,
                            ]);
                        }
                    }
                }
            }
        });
    }
}
