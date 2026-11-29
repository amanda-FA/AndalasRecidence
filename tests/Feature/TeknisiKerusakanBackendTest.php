<?php

namespace Tests\Feature;

use App\Http\Controllers\Teknisi\TeknisiKerusakanController;
use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\PenugasanPerbaikan;
use App\Models\RiwayatPerbaikan;
use App\Models\Role;
use App\Models\TipeKamar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;
use Throwable;

class TeknisiKerusakanBackendTest extends TestCase
{
    private function defaultViewData(array $extra = []): array
    {
        return array_merge([
            'errors' => new ViewErrorBag(),
        ], $extra);
    }

    private function useMysqlIfAvailable(): bool
    {
        $dbName = env('DB_DATABASE');
        if (! $dbName || $dbName === ':memory:') {
            $dbName = 'andalas_residence';
        }

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => env('DB_HOST', '127.0.0.1'),
            'database.connections.mysql.port' => env('DB_PORT', '3306'),
            'database.connections.mysql.database' => $dbName,
            'database.connections.mysql.username' => env('DB_USERNAME', 'root'),
            'database.connections.mysql.password' => env('DB_PASSWORD', ''),
        ]);

        try {
            DB::purge('mysql');
            DB::connection('mysql')->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Test 1: Aturan validasi Ubah Status Perbaikan menerima input valid.
     */
    public function test_update_status_validation_rules_accept_valid_inputs(): void
    {
        $rules = [
            'status_perbaikan' => ['required', 'string', 'in:diajukan,menunggu,ditugaskan,dalam_pengerjaan,diproses,tertunda,selesai'],
            'alasan_tertunda' => ['nullable', 'string', 'max:500', 'required_if:status_perbaikan,tertunda'],
            'catatan' => ['nullable', 'string', 'max:2000'],
            'bukti_perbaikan' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];

        $this->assertTrue(Validator::make([
            'status_perbaikan' => 'dalam_pengerjaan',
            'catatan' => 'Sedang memeriksa kompresor AC.',
        ], $rules)->passes());

        $this->assertTrue(Validator::make([
            'status_perbaikan' => 'selesai',
            'catatan' => 'Pembersihan filter telah tuntas.',
        ], $rules)->passes());

        $this->assertTrue(Validator::make([
            'status_perbaikan' => 'tertunda',
            'alasan_tertunda' => 'Menunggu kran stainless steel dari logistik.',
            'catatan' => 'Pipa utama sementara ditutup.',
        ], $rules)->passes());
    }

    /**
     * Test 2: Validasi menolak status Tertunda bila alasan penundaan kosong.
     */
    public function test_update_status_validation_fails_when_alasan_tertunda_missing(): void
    {
        $rules = [
            'status_perbaikan' => ['required', 'string', 'in:diajukan,menunggu,ditugaskan,dalam_pengerjaan,diproses,tertunda,selesai'],
            'alasan_tertunda' => ['nullable', 'string', 'max:500', 'required_if:status_perbaikan,tertunda'],
        ];

        $validator = Validator::make([
            'status_perbaikan' => 'tertunda',
            'alasan_tertunda' => '',
        ], $rules);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('alasan_tertunda', $validator->errors()->toArray());
    }

    /**
     * Test 3: Klasifikasi tingkat urgensi dan SLA otomatis bekerja akurat.
     */
    public function test_urgency_and_sla_classifier_assigns_accurate_tiers(): void
    {
        [$urgDarurat, $slaDarurat] = TeknisiKerusakanController::classifyUrgencyAndSla('Terjadi korsleting listrik dan percikan api', 'Instalasi Listrik');
        $this->assertSame('Darurat', $urgDarurat);
        $this->assertSame(4, $slaDarurat);

        [$urgTinggi, $slaTinggi] = TeknisiKerusakanController::classifyUrgencyAndSla('Unit pendingin meneteskan air bocor', 'AC Kamar');
        $this->assertSame('Tinggi', $urgTinggi);
        $this->assertSame(24, $slaTinggi);

        [$urgSedang, $slaSedang] = TeknisiKerusakanController::classifyUrgencyAndSla('Bohlam berkedip saat malam hari', 'Lampu Plafon');
        $this->assertSame('Sedang', $urgSedang);
        $this->assertSame(48, $slaSedang);

        [$urgRendah, $slaRendah] = TeknisiKerusakanController::classifyUrgencyAndSla('Cat sandaran kursi sedikit terkelupas', 'Kursi Belajar');
        $this->assertSame('Rendah', $urgRendah);
        $this->assertSame(72, $slaRendah);
    }

    /**
     * Test 4: View daftar laporan teknisi menampilkan empty state bersih saat belum ada data.
     */
    public function test_teknisi_index_view_renders_clean_empty_state_when_no_reports(): void
    {
        $view = $this->view('teknisi.kerusakan.index', $this->defaultViewData([
            'reports' => collect(),
            'gedungs' => collect(),
            'kpi' => [
                'total_ditangani' => 0,
                'menunggu' => 0,
                'dalam_pengerjaan' => 0,
                'tertunda' => 0,
                'selesai' => 0,
                'butuh_tindakan_cepat' => 0,
            ],
            'teknisi' => (object) ['nama_lengkap' => 'Teknisi Uji'],
        ]));

        $view->assertSee('Belum ada laporan kerusakan fasilitas yang ditugaskan atau masuk saat ini.');
    }

    /**
     * Test 5: View formulir Ubah Status dan Cetak PK terintegrasi penuh dengan atribut backend.
     */
    public function test_edit_status_and_print_pk_views_bind_backend_fields(): void
    {
        $dummyReport = [
            'id_laporan' => 101,
            'nomor_tiket' => 'TKT-2026-0101',
            'fasilitas_nama' => 'AC Split 1 PK',
            'kategori_fasilitas' => 'Fasilitas Kamar',
            'subkomponen' => 'Saluran Drainase',
            'gedung_nama' => 'Gedung Menpera (D)',
            'lantai' => 2,
            'kamar_nomor' => 'Kamar 204',
            'pelapor_nama' => 'Muhammad Fadhil',
            'pelapor_identitas' => 'NIM/ID: 2111522001',
            'pelapor_telepon' => '0812-7788-9900',
            'teknisi_id' => 4,
            'teknisi_nama' => 'Teknisi Pemeliharaan',
            'deskripsi' => 'Unit pendingin ruangan meneteskan air.',
            'tanggal_lapor' => '26 Nov 2026',
            'waktu_lapor' => '08:15 WIB',
            'sla_target' => 'Maks. 1 Hari (24 Jam)',
            'status_perbaikan' => 'tertunda',
            'status_badge' => ['class' => 'bg-[#ffdad6] text-[#ba1a1a]', 'label' => 'Tertunda'],
            'catatan_teknisi' => 'Pemeriksaan pipa drainase.',
            'alasan_tertunda' => 'Menunggu selang fleksibel 5/8 inch',
            'bukti_perbaikan_url' => '/teknisi/laporan-kerusakan/101/bukti',
        ];

        $editView = $this->view('teknisi.kerusakan.edit-status', $this->defaultViewData([
            'report' => $dummyReport,
            'teknisi' => (object) ['id_pengguna' => 4, 'nama_lengkap' => 'Teknisi Pemeliharaan'],
        ]));

        $editView->assertSee('teknisi/laporan-kerusakan/101/status');
        $editView->assertSee('value="PUT"', false);
        $editView->assertSee('Menunggu selang fleksibel 5/8 inch');
        $editView->assertSee('Lihat Bukti Perbaikan');
        $editView->assertSee('modal-peringatan-status');
        $editView->assertDontSee('alert(');

        $pkView = $this->view('teknisi.kerusakan.print-pk', $this->defaultViewData([
            'report' => $dummyReport,
            'teknisi' => (object) ['id_pengguna' => 4, 'nama_lengkap' => 'Teknisi Pemeliharaan'],
            'nomor_spk' => 'SPK/TKN/202611/0101',
        ]));

        $pkView->assertSee('Surat Perintah Kerja (SPK) Pemeliharaan Fasilitas');
        $pkView->assertSee('SPK/TKN/202611/0101');
        $pkView->assertSee('TKN-04');
        $pkView->assertSee('logo_unand.png');
    }

    /**
     * Test 6: End-to-End HTTP + Database (ketika koneksi MySQL tersedia) untuk Lihat Laporan & Ubah Status Perbaikan.
     */
    public function test_end_to_end_teknisi_view_and_update_status_in_database(): void
    {
        if (! $this->useMysqlIfAvailable()) {
            $this->assertTrue(true);

            return;
        }

        Storage::fake('local');
        DB::connection('mysql')->beginTransaction();

        try {
            $roleTeknisi = Role::firstOrCreate(['nama_role' => 'Teknisi']);
            $roleClient = Role::firstOrCreate(['nama_role' => 'Client']);

            $teknisiA = Pengguna::create([
                'id_role' => $roleTeknisi->id_role,
                'nama_lengkap' => 'Teknisi Integrasi A',
                'email' => 'teknisi.integrasi.a.' . uniqid() . '@unand.ac.id',
                'username' => 'tek_int_a_' . uniqid(),
                'no_hp' => '081200001111',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $teknisiB = Pengguna::create([
                'id_role' => $roleTeknisi->id_role,
                'nama_lengkap' => 'Teknisi Integrasi B',
                'email' => 'teknisi.integrasi.b.' . uniqid() . '@unand.ac.id',
                'username' => 'tek_int_b_' . uniqid(),
                'no_hp' => '081200002222',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $client = Pengguna::create([
                'id_role' => $roleClient->id_role,
                'nama_lengkap' => 'Mahasiswa Pelapor Uji',
                'email' => 'client.uji.' . uniqid() . '@unand.ac.id',
                'username' => 'cli_uji_' . uniqid(),
                'no_hp' => '081200003333',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $tipe = TipeKamar::first() ?? TipeKamar::create(['nama_tipe' => 'Uji Tipe', 'kapasitas' => 4, 'tarif' => 1000000]);
            $gedung = Gedung::create(['nama_gedung' => 'Gedung Uji Teknisi', 'jenis_penghuni' => 'putra', 'jumlah_lantai' => 2]);
            $kamar = Kamar::create(['id_gedung' => $gedung->id_gedung, 'id_tipeKamar' => $tipe->id_tipeKamar, 'nomor_kamar' => '999', 'lantai' => 2, 'status_kamar' => 'tersedia']);
            $fasilitas = Fasilitas::create(['id_gedung' => $gedung->id_gedung, 'id_kamar' => $kamar->id_kamar, 'nama_fasilitas' => 'AC Uji Integrasi', 'kondisi' => 'Rusak Ringan', 'aktif' => 1]);

            $fotoAwal = UploadedFile::fake()->createWithContent('awal.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB1sAAAAASUVORK5CYII='));
            $fotoAwalPath = $fotoAwal->store('laporan-kerusakan', 'local');

            // Tiket baru belum ditugaskan (harus tampil pada Teknisi A)
            $laporan = LaporanKerusakan::create([
                'id_pengguna' => $client->id_pengguna,
                'id_fasilitas' => $fasilitas->id_fasilitas,
                'deskripsi' => 'AC Uji Integrasi bocor menetes pada kamar 999.',
                'foto' => $fotoAwalPath,
                'tanggal_lapor' => Carbon::now('Asia/Jakarta')->toDateString(),
                'status_perbaikan' => 'diajukan',
                'tanggal_selesai' => null,
            ]);

            // Tiket milik Teknisi B (tidak boleh bisa diakses/diubah oleh Teknisi A)
            $laporanB = LaporanKerusakan::create([
                'id_pengguna' => $client->id_pengguna,
                'id_fasilitas' => $fasilitas->id_fasilitas,
                'deskripsi' => 'Tiket khusus milik Teknisi B.',
                'tanggal_lapor' => Carbon::now('Asia/Jakarta')->toDateString(),
                'status_perbaikan' => 'dalam_pengerjaan',
            ]);
            PenugasanPerbaikan::create([
                'id_laporan' => $laporanB->id_laporan,
                'id_pengguna' => $teknisiB->id_pengguna,
            ]);

            // Client ditolak mengakses halaman teknisi
            $this->actingAs($client)->get(route('teknisi.kerusakan.index'))->assertForbidden();

            // Teknisi A melihat daftar tiket miliknya + tiket belum ditugaskan, tapi tidak melihat tiket Teknisi B
            $this->actingAs($teknisiA)
                ->get(route('teknisi.kerusakan.index'))
                ->assertOk()
                ->assertSee('AC Uji Integrasi bocor menetes pada kamar 999.')
                ->assertDontSee('Tiket khusus milik Teknisi B.');

            // Teknisi A dapat melihat foto kondisi awal dari Client
            $this->actingAs($teknisiA)
                ->get(route('teknisi.kerusakan.photo', $laporan->id_laporan))
                ->assertOk();

            // Teknisi A ditolak mengubah tiket milik Teknisi B
            $this->actingAs($teknisiA)
                ->put(route('teknisi.kerusakan.update-status', $laporanB->id_laporan), [
                    'status_perbaikan' => 'selesai',
                ])->assertNotFound();

            // Ubah status ke Tertunda tanpa alasan -> gagal validasi
            $this->actingAs($teknisiA)
                ->from(route('teknisi.kerusakan.edit-status', $laporan->id_laporan))
                ->put(route('teknisi.kerusakan.update-status', $laporan->id_laporan), [
                    'status_perbaikan' => 'tertunda',
                    'alasan_tertunda' => '',
                ])
                ->assertRedirect(route('teknisi.kerusakan.edit-status', $laporan->id_laporan))
                ->assertSessionHasErrors('alasan_tertunda');

            // Ubah status ke Tertunda dengan alasan -> tersimpan ke laporan_kerusakan, penugasan_perbaikan, dan riwayat_perbaikan
            $this->actingAs($teknisiA)
                ->put(route('teknisi.kerusakan.update-status', $laporan->id_laporan), [
                    'status_perbaikan' => 'tertunda',
                    'alasan_tertunda' => 'Menunggu selang drainase baru',
                    'catatan' => 'Unit dimatikan sementara.',
                ])
                ->assertRedirect(route('teknisi.kerusakan.index'))
                ->assertSessionHas('success');

            $laporan->refresh();
            $this->assertSame('tertunda', $laporan->status_perbaikan);
            $this->assertSame($fotoAwalPath, $laporan->foto); // Foto awal Client TIDAK tertimpa!

            // Ubah status ke Selesai dengan unggah bukti perbaikan
            $buktiFile = UploadedFile::fake()->createWithContent('bukti.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB1sAAAAASUVORK5CYII='));
            $this->actingAs($teknisiA)
                ->put(route('teknisi.kerusakan.update-status', $laporan->id_laporan), [
                    'status_perbaikan' => 'selesai',
                    'catatan' => 'Selang baru sudah dipasang dan AC kembali dingin.',
                    'bukti_perbaikan' => $buktiFile,
                ])
                ->assertRedirect(route('teknisi.kerusakan.index'))
                ->assertSessionHas('success');

            $laporan->refresh();
            $fasilitas->refresh();
            $this->assertSame('selesai', $laporan->status_perbaikan);
            $this->assertNotNull($laporan->tanggal_selesai);
            $this->assertSame('Baik', $fasilitas->kondisi);
            $this->assertSame($fotoAwalPath, $laporan->foto); // Foto kondisi awal tetap utuh

            $penugasan = PenugasanPerbaikan::where('id_laporan', $laporan->id_laporan)->first();
            $this->assertNotNull($penugasan);
            $this->assertSame($teknisiA->id_pengguna, $penugasan->id_pengguna);
            $this->assertNotNull($penugasan->bukti_perbaikan);
            Storage::disk('local')->assertExists($penugasan->bukti_perbaikan);

            $this->assertSame(2, RiwayatPerbaikan::where('id_laporan', $laporan->id_laporan)->count());

            // Bukti perbaikan dapat diakses melalui route bukti
            $this->actingAs($teknisiA)
                ->get(route('teknisi.kerusakan.bukti', $laporan->id_laporan))
                ->assertOk();

            // Exception E1 Use Case 3.15: Laporan yang sudah Selesai menolak perubahan status ulang
            $this->actingAs($teknisiA)
                ->put(route('teknisi.kerusakan.update-status', $laporan->id_laporan), [
                    'status_perbaikan' => 'dalam_pengerjaan',
                ])
                ->assertRedirect(route('teknisi.kerusakan.index'))
                ->assertSessionHas('error');

            $laporan->refresh();
            $this->assertSame('selesai', $laporan->status_perbaikan);
        } finally {
            DB::connection('mysql')->rollBack();
        }
    }
}
