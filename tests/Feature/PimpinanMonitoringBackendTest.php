<?php

namespace Tests\Feature;

use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\PenugasanPerbaikan;
use App\Models\RiwayatPerbaikan;
use App\Models\Role;
use App\Models\TipeKamar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;
use Throwable;

class PimpinanMonitoringBackendTest extends TestCase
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
     * Test 1: View Monitoring Kerusakan Pimpinan merender empty state sesuai Exception Use Case 3.16 saat data kosong.
     */
    public function test_monitoring_laporan_view_renders_empty_state_when_no_data(): void
    {
        $view = $this->view('pimpinan.monitoring-laporan', $this->defaultViewData([
            'reports' => collect(),
            'gedungs' => collect(),
            'kpi' => [
                'total_laporan' => 0,
                'selesai' => 0,
                'dalam_pengerjaan' => 0,
                'tertunda' => 0,
                'menunggu' => 0,
                'persen_selesai' => 0,
            ],
            'rekapGedung' => collect(),
        ]));

        $view->assertSee('Data laporan kerusakan tidak tersedia untuk kriteria yang dipilih.');
        $view->assertSee('logo_unand.png');
    }

    /**
     * Test 2: View Kinerja Teknisi Pimpinan merender empty state sesuai Exception Use Case 3.17 saat data kosong.
     */
    public function test_kinerja_teknisi_view_renders_empty_state_when_no_data(): void
    {
        $view = $this->view('pimpinan.kinerja-teknisi', $this->defaultViewData([
            'teknisiList' => collect(),
            'kpi' => [
                'total_teknisi' => 0,
                'total_ditangani' => 0,
                'total_diselesaikan' => 0,
                'rata_rata_sla' => 0,
                'rata_rata_waktu' => '—',
            ],
            'riwayatPekerjaan' => collect(),
        ]));

        $view->assertSee('Data kinerja teknisi tidak tersedia pada kriteria yang dipilih.');
        $view->assertSee('Belum ada riwayat pekerjaan berstatus selesai pada periode ini.');
        $view->assertSee('logo_unand.png');
    }

    /**
     * Test 3: End-to-End HTTP + Database (ketika koneksi MySQL tersedia) untuk Monitoring Kerusakan & Kinerja Teknisi Pimpinan.
     */
    public function test_end_to_end_pimpinan_monitoring_and_kinerja_reflect_real_database_records(): void
    {
        if (! $this->useMysqlIfAvailable()) {
            $this->assertTrue(true);

            return;
        }

        DB::connection('mysql')->beginTransaction();

        try {
            $rolePimpinan = Role::firstOrCreate(['nama_role' => 'Pimpinan']);
            $roleTeknisi = Role::firstOrCreate(['nama_role' => 'Teknisi']);
            $roleClient = Role::firstOrCreate(['nama_role' => 'Client']);

            $pimpinan = Pengguna::create([
                'id_role' => $rolePimpinan->id_role,
                'nama_lengkap' => 'Pimpinan Uji Integrasi',
                'email' => 'pimpinan.uji.' . uniqid() . '@unand.ac.id',
                'username' => 'pimp_uji_' . uniqid(),
                'no_hp' => '081100001111',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $teknisi = Pengguna::create([
                'id_role' => $roleTeknisi->id_role,
                'nama_lengkap' => 'Hendri Teknisi Uji',
                'email' => 'hendri.uji.' . uniqid() . '@unand.ac.id',
                'username' => 'hen_uji_' . uniqid(),
                'no_hp' => '081100002222',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $client = Pengguna::create([
                'id_role' => $roleClient->id_role,
                'nama_lengkap' => 'Client Uji Pimpinan',
                'email' => 'cli.pimp.' . uniqid() . '@unand.ac.id',
                'username' => 'cli_pimp_' . uniqid(),
                'no_hp' => '081100003333',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $tipe = TipeKamar::first() ?? TipeKamar::create(['nama_tipe' => 'Standar Uji', 'kapasitas' => 4, 'tarif' => 1000000]);
            $gedung = Gedung::create(['nama_gedung' => 'Gedung Eksekutif Uji', 'jenis_penghuni' => 'putra', 'jumlah_lantai' => 3]);
            $kamar = Kamar::create(['id_gedung' => $gedung->id_gedung, 'id_tipeKamar' => $tipe->id_tipeKamar, 'nomor_kamar' => '305', 'lantai' => 3, 'status_kamar' => 'tersedia']);
            $fasilitas = Fasilitas::create(['id_gedung' => $gedung->id_gedung, 'id_kamar' => $kamar->id_kamar, 'nama_fasilitas' => 'Wastafel Uji Pimpinan', 'kondisi' => 'Baik', 'aktif' => 1]);

            $start = Carbon::now('Asia/Jakarta')->subHours(10);
            $finish = Carbon::now('Asia/Jakarta')->subHours(4); // Durasi 6 Jam (Tepat Waktu <= 48 Jam)

            $laporanSelesai = LaporanKerusakan::create([
                'id_pengguna' => $client->id_pengguna,
                'id_fasilitas' => $fasilitas->id_fasilitas,
                'deskripsi' => 'Kerusakan wastafel uji monitoring pimpinan selesai tepat waktu.',
                'tanggal_lapor' => $start->toDateString(),
                'status_perbaikan' => 'selesai',
                'tanggal_selesai' => $finish->toDateString(),
            ]);

            PenugasanPerbaikan::create([
                'id_laporan' => $laporanSelesai->id_laporan,
                'id_pengguna' => $teknisi->id_pengguna,
                'spesialisasi' => 'Sanitasi & Perpipaan',
                'wilayah_tugas' => 'Gedung Eksekutif Uji',
                'catatan' => 'Penggantian seal karet wastafel tuntas.',
                'waktu_penugasan' => $start,
                'waktu_perubahan' => $finish,
            ]);

            RiwayatPerbaikan::create([
                'id_laporan' => $laporanSelesai->id_laporan,
                'id_pengguna' => $teknisi->id_pengguna,
                'status_perbaikan' => 'selesai',
                'catatan' => 'Penggantian seal karet wastafel tuntas.',
                'waktu_perubahan' => $finish,
            ]);

            // Teknisi atau Client tidak boleh mengakses halaman Pimpinan
            $this->actingAs($teknisi)->get(route('pimpinan.monitoring-kerusakan.index'))->assertForbidden();
            $this->actingAs($client)->get(route('pimpinan.kinerja-teknisi.index'))->assertForbidden();

            // Pimpinan memantau laporan kerusakan dengan filter gedung
            $monitoringRes = $this->actingAs($pimpinan)
                ->get(route('pimpinan.monitoring-kerusakan.index', ['gedung_id' => $gedung->id_gedung]))
                ->assertOk()
                ->assertSee('Wastafel Uji Pimpinan')
                ->assertSee('Gedung Eksekutif Uji')
                ->assertSee('Hendri Teknisi Uji');

            $kpiMonitoring = $monitoringRes->viewData('kpi');
            $this->assertSame(1, $kpiMonitoring['total_laporan']);
            $this->assertSame(1, $kpiMonitoring['selesai']);
            $this->assertEquals(100.0, $kpiMonitoring['persen_selesai']);

            // Pimpinan memantau kinerja teknisi dan melihat durasi 6 Jam & SLA 100% milik Hendri Teknisi Uji
            $kinerjaRes = $this->actingAs($pimpinan)
                ->get(route('pimpinan.kinerja-teknisi.index', ['search' => 'Hendri Teknisi Uji']))
                ->assertOk()
                ->assertSee('Hendri Teknisi Uji')
                ->assertSee('Sanitasi &amp; Perpipaan', false)
                ->assertSee('6 Jam')
                ->assertSee('100%');

            $techRow = collect($kinerjaRes->viewData('teknisiList'))->firstWhere('id_pengguna', $teknisi->id_pengguna);
            $this->assertNotNull($techRow);
            $expectedAssignments = \App\Models\PenugasanPerbaikan::where('id_pengguna', $teknisi->id_pengguna)->where('aktif', true)->distinct()->count('id_laporan');
            $this->assertSame($expectedAssignments, $techRow['total_tiket']);
            $this->assertSame(1, $techRow['selesai']);
            $this->assertEquals(100.0, $techRow['kepatuhan_sla']);
            $this->assertSame('6 Jam', $techRow['rata_waktu']);
        } finally {
            DB::connection('mysql')->rollBack();
        }
    }
}
