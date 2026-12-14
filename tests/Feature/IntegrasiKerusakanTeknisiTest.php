<?php

namespace Tests\Feature;

use App\Http\Controllers\Teknisi\TeknisiKerusakanController;
use App\Models\Client;
use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use App\Models\Pengguna;
use App\Models\PeriodePendaftaran;
use App\Models\Role;
use App\Models\TipeKamar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use RuntimeException;

class IntegrasiKerusakanTeknisiTest extends TestCase
{
    private function useIsolatedMysql(): void
    {
        $dbName = env('DB_DATABASE');
        $host = env('DB_HOST');
        $port = env('DB_PORT');
        $username = env('DB_USERNAME');
        $isGithubActions = getenv('GITHUB_ACTIONS') === 'true';

        if (! app()->environment('testing') || env('APP_ENV') !== 'testing'
            || env('DB_CONNECTION') !== 'mysql'
            || ! is_string($dbName) || ! preg_match('/\A[a-zA-Z0-9_]+_testing\z/', $dbName)
            || $host !== '127.0.0.1' || ! ctype_digit((string) $port)
            || (int) $port < 1 || (int) $port > 65535
            || ! is_string($username) || $username === ''
            || env('DB_URL') || env('DB_SOCKET')
            || ($isGithubActions && ($dbName !== 'andalas_residence_ci_testing'
                || (string) $port !== '33060' || $username !== 'andalas_ci'))) {
            throw new RuntimeException('MySQL integration tests require an explicit isolated testing database.');
        }

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $host,
            'database.connections.mysql.port' => $port,
            'database.connections.mysql.database' => $dbName,
            'database.connections.mysql.username' => $username,
            'database.connections.mysql.password' => env('DB_PASSWORD', ''),
        ]);

        // Connection failures must fail the test, never turn it into a passing no-op.
        DB::purge('mysql');
        $connection = DB::connection('mysql');
        $identity = $connection->selectOne('SELECT DATABASE() AS db');
        if ($connection->getDriverName() !== 'mysql' || $identity->db !== $dbName) {
            throw new RuntimeException('Connected database does not match the isolated testing database.');
        }
    }

    /**
     * Test 1: Tag urgensi eksplisit dari laporan audit GO terbaca presisi oleh klasifikasi SLA Teknisi.
     */
    public function test_go_urgency_tags_are_classified_accurately_by_teknisi(): void
    {
        [$u1, $sla1] = TeknisiKerusakanController::classifyUrgencyAndSla(
            '[Pengecekan Kamar #CHK-2026-0001] Fasilitas Kursi Belajar rusak per temuan audit GO: Sandaran patah. [Urgensi: MENDESAK]',
            'Kursi Belajar'
        );
        $this->assertSame('Tinggi', $u1);
        $this->assertSame(24, $sla1);

        [$u2, $sla2] = TeknisiKerusakanController::classifyUrgencyAndSla(
            '[Pengecekan Kamar #CHK-2026-0002] Fasilitas Meja Belajar rusak per temuan audit GO: Bahaya tajam. [Urgensi: DARURAT]',
            'Meja Belajar'
        );
        $this->assertSame('Darurat', $u2);
        $this->assertSame(4, $sla2);

        [$u3, $sla3] = TeknisiKerusakanController::classifyUrgencyAndSla(
            '[Pengecekan Kamar #CHK-2026-0003] Fasilitas Pintu Kamar rusak ringan. [Urgensi: REGULER]',
            'Pintu Kamar'
        );
        $this->assertSame('Sedang', $u3);
        $this->assertSame(48, $sla3);
    }

    /**
     * Test 2: Siklus hidup penuh Client melapor -> Teknisi menunda -> Teknisi menyelesaikan + bukti -> terbaca di Client & Pimpinan.
     */
    public function test_end_to_end_client_to_teknisi_to_client_and_pimpinan_lifecycle(): void
    {
        $this->useIsolatedMysql();

        Storage::fake('local');
        DB::connection('mysql')->beginTransaction();

        try {
            $roleClient = Role::firstOrCreate(['nama_role' => 'Client']);
            $roleTeknisi = Role::firstOrCreate(['nama_role' => 'Teknisi']);
            $rolePimpinan = Role::firstOrCreate(['nama_role' => 'Pimpinan']);
            $jenisClient = JenisClient::first() ?? JenisClient::create(['jenis' => 'Mahasiswa Reguler']);

            $clientUser = Pengguna::create([
                'id_role' => $roleClient->id_role,
                'nama_lengkap' => 'Client Integrasi Penuh',
                'email' => 'client.e2e.'.uniqid().'@unand.ac.id',
                'username' => 'cli_e2e_'.uniqid(),
                'no_hp' => '081299990001',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);
            $clientProfile = Client::create([
                'id_pengguna' => $clientUser->id_pengguna,
                'id_jenis_client' => $jenisClient->id_jenis_client,
                'nomor_identitas' => '2211529999',
                'pekerjaan' => 'Mahasiswa S1 Sistem Informasi',
                'jenis_kelamin' => 'Perempuan',
                'status_KIPK' => 0,
                'alamat_asal' => 'Padang',
            ]);

            $otherClient = Pengguna::create([
                'id_role' => $roleClient->id_role,
                'nama_lengkap' => 'Penghuni Lain',
                'email' => 'other.e2e.'.uniqid().'@unand.ac.id',
                'username' => 'oth_e2e_'.uniqid(),
                'no_hp' => '081299990002',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $teknisiUser = Pengguna::create([
                'id_role' => $roleTeknisi->id_role,
                'nama_lengkap' => 'Budi Teknisi Integrasi',
                'email' => 'tek.e2e.'.uniqid().'@unand.ac.id',
                'username' => 'tek_e2e_'.uniqid(),
                'no_hp' => '081299990003',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $pimpinanUser = Pengguna::create([
                'id_role' => $rolePimpinan->id_role,
                'nama_lengkap' => 'Pimpinan Integrasi',
                'email' => 'pimp.e2e.'.uniqid().'@unand.ac.id',
                'username' => 'pimp_e2e_'.uniqid(),
                'no_hp' => '081299990004',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $periode = PeriodePendaftaran::first() ?? PeriodePendaftaran::create([
                'nama_periode' => 'Periode Uji E2E',
                'tahun_akademik' => '2026/2027',
                'tanggal_buka' => '2026-11-01',
                'tanggal_tutup' => '2026-12-30',
                'status' => 'dibuka',
            ]);
            $tipe = TipeKamar::first() ?? \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar E2E', 'kapasitas' => 4, 'tarif' => 1200000]);
            $gedung = Gedung::create(['nama_gedung' => 'Gedung Integrasi E2E', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 3]);
            $kamar = \Tests\Support\HousingPriceFixture::room([
                'id_gedung' => $gedung->id_gedung,
                'id_tipeKamar' => $tipe->id_tipeKamar,
                'nomor_kamar' => '208',
                'lantai' => 2,
                'status_kamar' => 'tersedia',
            ]);
            $pendaftaran = PendaftaranHunian::create([
                'id_client' => $clientProfile->id_client,
                'id_periode' => $periode->id_periode,
                'id_tipeKamar' => $tipe->id_tipeKamar,
                'tanggal_daftar' => Carbon::today('Asia/Jakarta')->toDateString(),
                'status_pendaftaran' => 'terverifikasi',
            ]);
            PenempatanKamar::create([
                'id_pendaftaran' => $pendaftaran->id_pendaftaran,
                'id_kamar' => $kamar->id_kamar,
                'tanggal_masuk' => Carbon::today('Asia/Jakarta')->toDateString(),
                'tanggal_keluar' => null,
                'status_penempatan' => 'aktif',
            ]);

            $fasilitas = \Tests\Support\FacilityFixture::create([
                'id_gedung' => $gedung->id_gedung,
                'id_kamar' => $kamar->id_kamar,
                'nama_fasilitas' => 'AC Kamar E2E',
                'kondisi' => 'Baik',
                'aktif' => true,
            ]);

            $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB1sAAAAASUVORK5CYII=');
            $fotoAwal = UploadedFile::fake()->createWithContent('kondisi-awal.png', $pngBytes);

            // 1. Client mengajukan laporan kerusakan baru dengan foto
            $postRes = $this->actingAs($clientUser)->post(route('kerusakan.store'), [
                'jenis_fasilitas' => 'kamar',
                'id_fasilitas' => $fasilitas->id_fasilitas,
                'deskripsi' => 'AC Kamar E2E meneteskan air ke lantai kamar sejak semalam.',
                'foto' => $fotoAwal,
            ]);
            $postRes->assertRedirect(route('kerusakan.index'))->assertSessionHasNoErrors();

            $reportId = (int) session('created_report_id');
            $this->assertGreaterThan(0, $reportId);

            $teknisiUser = LaporanKerusakan::findOrFail($reportId)->penugasanPerbaikans()->where('aktif', true)->firstOrFail()->pengguna;
            // 2. Teknisi melihat laporan baru dari Client beserta foto kondisinya
            $tekClientRes = $this->actingAs($teknisiUser)
                ->get(route('teknisi.kerusakan.index'))
                ->assertOk()
                ->assertSee('AC Kamar E2E meneteskan air ke lantai kamar sejak semalam.');
            $this->get(route('teknisi.kerusakan.show', $reportId))->assertOk()->assertSee('Detail Pelaporan Kerusakan');

            $tekClientItem = collect($tekClientRes->viewData('reports'))->firstWhere('id_laporan', $reportId);
            $this->assertSame('NIM/ID: 2211529999', $tekClientItem['pelapor_identitas']);

            $this->actingAs($teknisiUser)
                ->get(route('teknisi.kerusakan.photo', $reportId))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');

            // 3. Teknisi mengubah status ke Tertunda
            $this->actingAs($teknisiUser)
                ->put(route('teknisi.kerusakan.update-status', $reportId), [
                    'status_perbaikan' => 'dalam_pengerjaan',
                    'bukti_perbaikan' => UploadedFile::fake()->createWithContent('proses.png', $pngBytes),
                    'catatan' => 'Kran pembuangan AC sudah dibersihkan awal.',
                ])
                ->assertRedirect(route('teknisi.kerusakan.show', $reportId));

            $fasilitas->refresh();
            $this->assertSame('Dalam Perbaikan', $fasilitas->kondisi);

            // 4. Client membuka halaman riwayat dan melihat status Tertunda terpetakan di Stage 3 + nama Teknisi + alasan
            $clientDelayedRes = $this->actingAs($clientUser)->get(route('kerusakan.index'))->assertOk();
            $statusesView = $clientDelayedRes->viewData('statuses');
            $this->assertSame(4, $statusesView['dalam_pengerjaan']['stage']);

            $clientReportDelayed = collect($clientDelayedRes->viewData('reports'))->firstWhere('id_laporan', $reportId);
            $this->assertNotNull($clientReportDelayed);
            $this->assertSame('dalam_pengerjaan', $clientReportDelayed['status_perbaikan']);
            $this->assertSame($teknisiUser->nama_lengkap, $clientReportDelayed['teknisi']);
            $this->assertNotNull($clientReportDelayed['tanggal_disposisi']);
            $this->assertNotNull($clientReportDelayed['tanggal_pengerjaan']);
            $this->assertNull($clientReportDelayed['alasan_tertunda']);

            // 5. Teknisi menyelesaikan perbaikan dengan unggah foto bukti perbaikan
            $fotoBukti = UploadedFile::fake()->createWithContent('bukti-perbaikan.png', $pngBytes);
            $this->actingAs($teknisiUser)
                ->put(route('teknisi.kerusakan.update-status', $reportId), [
                    'status_perbaikan' => 'selesai',
                    'catatan' => 'Selang baru terpasang dan AC dingin normal tanpa bocor.',
                    'bukti_perbaikan' => $fotoBukti,
                ])
                ->assertRedirect(route('teknisi.kerusakan.show', $reportId));

            $fasilitas->refresh();
            $this->assertSame('Baik', $fasilitas->kondisi);

            // 6. Client melihat status Selesai beserta 2 foto dokumentasi (foto awal + foto bukti teknisi)
            $clientDoneRes = $this->actingAs($clientUser)->get(route('kerusakan.index'))->assertOk();
            $clientReportDone = collect($clientDoneRes->viewData('reports'))->firstWhere('id_laporan', $reportId);
            $this->assertSame('selesai', $clientReportDone['status_perbaikan']);
            $this->assertNotNull($clientReportDone['tanggal_selesai']);
            $this->assertCount(2, $clientReportDone['photos']);
            $this->assertSame('Foto laporan', $clientReportDone['photos'][0]['label']);
            $this->assertSame('Bukti perbaikan', $clientReportDone['photos'][1]['label']);

            // Client pemilik dapat mengakses bukti perbaikan, sedangkan penghuni lain ditolak (404)
            $this->actingAs($clientUser)
                ->get(route('kerusakan.bukti', $reportId))
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');
            $this->actingAs($otherClient)
                ->get(route('kerusakan.bukti', $reportId))
                ->assertNotFound();

            // Pimpinan memantau tiket yang selesai melalui kinerja teknisi.
            $pimpinanRes = $this->actingAs($pimpinanUser)
                ->get(route('pimpinan.kinerja-teknisi.index'))
                ->assertOk()->assertSee('AC Kamar E2E')->assertSee($teknisiUser->nama_lengkap)
                ->assertDontSee('SLA')->assertDontSee('Monitoring Kerusakan');
        } finally {
            DB::connection('mysql')->rollBack();
        }
    }

    /**
     * Test 3: Laporan kerusakan dari inspeksi GO ditangani Teknisi hingga selesai dan mengembalikan status kamar ke tersedia.
     */
    public function test_end_to_end_go_inspection_report_handled_by_teknisi_restores_room_status(): void
    {
        $this->useIsolatedMysql();

        Storage::fake('public');
        Storage::fake('local');
        DB::connection('mysql')->beginTransaction();

        try {
            $roleGo = Role::firstOrCreate(['nama_role' => 'GO']);
            $roleTeknisi = Role::firstOrCreate(['nama_role' => 'Teknisi']);

            $goUser = Pengguna::create([
                'id_role' => $roleGo->id_role,
                'nama_lengkap' => 'Petugas GO Integrasi',
                'email' => 'go.e2e.'.uniqid().'@unand.ac.id',
                'username' => 'go_e2e_'.uniqid(),
                'no_hp' => '081288880001',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $teknisiUser = Pengguna::create([
                'id_role' => $roleTeknisi->id_role,
                'nama_lengkap' => 'Hendri Teknisi Plumbing',
                'email' => 'hen.go.e2e.'.uniqid().'@unand.ac.id',
                'username' => 'hen_go_e2e_'.uniqid(),
                'no_hp' => '081288880002',
                'password' => 'Password123!',
                'status_aktif' => 1,
            ]);

            $tipe = TipeKamar::first() ?? \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar GO', 'kapasitas' => 4, 'tarif' => 1000000]);
            $gedung = Gedung::create(['nama_gedung' => 'Gedung Audit GO', 'jenis_penghuni' => 'putra', 'jumlah_lantai' => 2]);
            $kamar = \Tests\Support\HousingPriceFixture::room([
                'id_gedung' => $gedung->id_gedung,
                'id_tipeKamar' => $tipe->id_tipeKamar,
                'nomor_kamar' => '105',
                'lantai' => 1,
                'status_kamar' => 'tersedia',
            ]);
            $fasilitas = \Tests\Support\FacilityFixture::create([
                'id_gedung' => $gedung->id_gedung,
                'id_kamar' => $kamar->id_kamar,
                'nama_fasilitas' => 'Meja Belajar Kayu',
                'kondisi' => 'Rusak Ringan',
                'aktif' => true,
            ]);

            // 1. GO menerbitkan laporan kerusakan kamar dengan tingkat_urgensi = mendesak
            $this->actingAs($goUser)->post(route('go.laporan-kerusakan.store'), [
                'id_fasilitas' => $fasilitas->id_fasilitas,
                'judul_kerusakan' => 'Kaki meja patah saat audit check-out',
                'deskripsi' => 'Penyangga kaki kanan meja belajar patah dan harus diperkuat sebelum ditempati.',
                'tingkat_urgensi' => 'mendesak',
                'catatan_disposisi' => 'Bawa siku besi dan sekrup kayu 2 inch',
            ])->assertRedirect(route('go.laporan-kerusakan.index'));

            $kamar->refresh();
            $this->assertSame('dalam_perbaikan', $kamar->status_kamar);

            $goReport = LaporanKerusakan::where('id_pengguna', $goUser->id_pengguna)->latest('id_laporan')->firstOrFail();

            $teknisiUser = $goReport->penugasanPerbaikans()->where('aktif', true)->firstOrFail()->pengguna;
            // 2. Teknisi melihat laporan GO dengan urgensi Tinggi (dari tag MENDESAK), identitas Petugas GO, & catatan disposisi
            $tekIndex = $this->actingAs($teknisiUser)->get(route('teknisi.kerusakan.index'))->assertOk();
            $tekItem = collect($tekIndex->viewData('reports'))->firstWhere('id_laporan', $goReport->id_laporan);
            $this->assertNotNull($tekItem);
            $this->assertSame('Tinggi', $tekItem['urgensi']);
            $this->assertSame('Petugas GO (Inspeksi Kamar)', $tekItem['pelapor_identitas']);
            $this->assertStringContainsString('Bawa siku besi dan sekrup kayu 2 inch', $tekItem['catatan_teknisi']);

            $this->actingAs($teknisiUser)->put(route('teknisi.kerusakan.update-status', $goReport->id_laporan), ['status_perbaikan' => 'dalam_pengerjaan', 'bukti_perbaikan' => UploadedFile::fake()->createWithContent('proses.png', file_get_contents(public_path('images/logo_unand.png')))])->assertSessionHasNoErrors();
            // 3. Teknisi menyelesaikan perbaikan -> status kamar kembali ke 'tersedia' & fasilitas 'Baik'
            $this->actingAs($teknisiUser)
                ->put(route('teknisi.kerusakan.update-status', $goReport->id_laporan), [
                    'status_perbaikan' => 'selesai',
                    'catatan' => 'Kaki meja telah dipasang siku besi dan kokoh kembali.',
                    'bukti_perbaikan' => UploadedFile::fake()->createWithContent('selesai.png', file_get_contents(public_path('images/logo_unand.png'))),
                ])
                ->assertRedirect(route('teknisi.kerusakan.show', $goReport->id_laporan));

            $kamar->refresh();
            $fasilitas->refresh();
            $this->assertSame('tersedia', $kamar->status_kamar);
            $this->assertSame('Baik', $fasilitas->kondisi);

            // 4. GO melihat status tiket berubah menjadi Selesai Diperbaiki beserta nama Teknisi
            $this->actingAs($goUser)
                ->get(route('go.laporan-kerusakan.index'))
                ->assertOk()
                ->assertSee($teknisiUser->nama_lengkap)
                ->assertSee('Selesai Diperbaiki');
        } finally {
            DB::connection('mysql')->rollBack();
        }
    }
}
