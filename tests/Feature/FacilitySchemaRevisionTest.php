<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FacilitySchemaRevisionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $connection = DB::connection();
        if (! $this->app->environment('testing') || $connection->getDriverName() !== 'mysql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost'], true)
            || $connection->getConfig('url') || $connection->getConfig('unix_socket')
            || ! str_ends_with($connection->getDatabaseName(), '_testing')) {
            throw new \RuntimeException('Schema tests require an isolated testing database.');
        }
        RefreshDatabaseState::$migrated = false;
        $paths = array_values(array_filter(glob(database_path('migrations/*.php')), fn ($path) => ! str_contains($path, '000004_separate_facility_types') && ! str_contains($path, '000005_remove_room_type_price')));
        $this->artisan('migrate:fresh', ['--path' => $paths, '--realpath' => true])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
        });
    }

    private function revision()
    {
        return require database_path('migrations/2026_12_14_000004_separate_facility_types_and_inventory.php');
    }

    private function fixture(): array
    {
        $role = DB::table('role')->insertGetId(['nama_role' => 'Client'], 'id_role');
        $user = DB::table('pengguna')->insertGetId(['id_role' => $role, 'nama_lengkap' => 'History', 'username' => 'history', 'email' => 'history@example.test', 'password' => 'test-hash', 'status_aktif' => 1], 'id_pengguna');
        $kind = DB::table('jenis_client')->insertGetId(['jenis' => 'Maba Reguler'], 'id_jenis_client');
        $client = DB::table('client')->insertGetId(['id_pengguna' => $user, 'id_jenis_client' => $kind], 'id_client');
        $building = DB::table('gedung')->insertGetId(['nama_gedung' => 'History', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 1], 'id_gedung');
        $type = DB::table('tipe_kamar')->insertGetId(['nama_tipe' => 'Standar', 'kapasitas' => 4, 'tarif' => 1000000], 'id_tipeKamar');
        DB::table('tarif_hunian')->insert(['id_gedung'=>$building,'id_tipeKamar'=>$type,'kategori_tarif'=>'mahasiswa','satuan_tarif'=>'tahun_orang','nominal'=>1000000]);
        $room = DB::table('kamar')->insertGetId(['id_gedung' => $building, 'id_tipeKamar' => $type, 'nomor_kamar' => '101', 'lantai' => 1, 'status_kamar' => 'tersedia'], 'id_kamar');
        $reg = DB::table('pendaftaran_hunian')->insertGetId(['id_client' => $client, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi'], 'id_pendaftaran');
        $placement = DB::table('penempatan_kamar')->insertGetId(['id_pendaftaran' => $reg, 'id_kamar' => $room, 'tanggal_masuk' => '2026-12-01', 'status_penempatan' => 'aktif'], 'id_penempatan');
        $checkout = DB::table('pengajuan_checkout')->insertGetId(['id_penempatan' => $placement, 'tanggal_pengajuan' => '2026-12-01', 'tanggal_rencanaKeluar' => '2026-12-10', 'alasan' => 'History', 'status_pengajuan' => 'audit_go'], 'id_pengajuan');
        $inspection = DB::table('pengecekan')->insertGetId(['id_pengajuan' => $checkout, 'id_pengguna' => $user, 'tanggal_cek' => '2026-12-02', 'status_verifikasi' => 'draft', 'kondisi_kamar' => 'dalam_pengecekan'], 'id_pengecekan');
        foreach ([[100, 'Lemari', 'kamar'], [101, 'CCTV', 'gedung'], [900, 'AC', 'keduanya']] as [$id,$name,$scope]) {
            DB::table('fasilitas')->insert(['id_fasilitas' => $id, 'nama_fasilitas' => $name, 'lingkup' => $scope, 'aktif' => 1]);
        }
        DB::table('fasilitas')->insert(['id_fasilitas' => 200, 'id_fasilitas_acuan' => 101, 'nama_fasilitas' => 'CCTV', 'lingkup' => 'gedung', 'id_gedung' => $building, 'kondisi' => 'Baik', 'aktif' => 1]);
        DB::table('fasilitas')->insert(['id_fasilitas' => 300, 'id_fasilitas_acuan' => 100, 'nama_fasilitas' => 'Lemari A', 'lingkup' => 'kamar', 'id_gedung' => $building, 'id_kamar' => $room, 'kondisi' => 'Rusak Berat', 'aktif' => 0]);
        DB::table('fasilitas')->insert(['id_fasilitas' => 301, 'nama_fasilitas' => 'Full Furniture', 'lingkup' => 'kamar', 'id_gedung' => $building, 'id_kamar' => $room, 'kondisi' => 'Baik', 'aktif' => 1]);
        $report = DB::table('laporan_kerusakan')->insertGetId(['id_pengguna' => $user, 'id_fasilitas' => 300, 'deskripsi' => 'Riwayat unit', 'tanggal_lapor' => now(), 'status_perbaikan' => 'selesai'], 'id_laporan');
        DB::table('riwayat_perbaikan')->insert(['id_laporan' => $report, 'id_pengguna' => $user, 'status_perbaikan' => 'selesai', 'waktu_perubahan' => now()]);
        DB::table('detail_pengecekan')->insert(['id_pengecekan' => $inspection, 'id_fasilitas' => 300, 'kondisi' => 'rusak', 'keterangan' => 'Histori']);

        return compact('building', 'room', 'report', 'inspection');
    }

    public function test_historical_inventory_ids_transactions_locations_labels_and_group_granularity_survive(): void
    {
        $data = $this->fixture();
        $before = [];
        foreach (['laporan_kerusakan', 'riwayat_perbaikan', 'detail_pengecekan', 'penempatan_kamar'] as $table) {
            $before[$table] = DB::table($table)->get()->toArray();
        }
        $this->artisan('migrate', ['--path' => database_path('migrations/2026_12_14_000004_separate_facility_types_and_inventory.php'), '--realpath' => true])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame([200, 300, 301], DB::table('fasilitas')->orderBy('id_fasilitas')->pluck('id_fasilitas')->all());
        $this->assertDatabaseCount('fasilitas', 3);
        $this->assertDatabaseCount('jenis_fasilitas', 4);
        $this->assertDatabaseHas('fasilitas', ['id_fasilitas' => 300, 'id_jenis_fasilitas' => 100, 'label_unit' => 'Lemari A', 'kondisi' => 'Rusak Berat', 'aktif' => 0, 'id_gedung' => null, 'id_kamar' => $data['room']]);
        foreach ($before as $table => $rows) {
            $this->assertEquals($rows, DB::table($table)->get()->toArray());
        }
        $this->assertDatabaseHas('jenis_fasilitas', ['nama_fasilitas' => 'Full Furniture']);
        $new = DB::table('fasilitas')->insertGetId(['id_jenis_fasilitas' => 101, 'id_gedung' => $data['building'], 'aktif' => 1], 'id_fasilitas');
        $this->assertGreaterThan(900, $new);
        $this->assertFalse(Schema::hasColumn('fasilitas', 'nama_fasilitas'));
        $this->assertFalse(Schema::hasColumn('fasilitas', 'id_fasilitas_acuan'));
    }

    public function test_conflicts_are_rejected_before_schema_or_history_changes(): void
    {
        $data = $this->fixture();
        $otherBuilding = DB::table('gedung')->insertGetId(['nama_gedung' => 'Other Building', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 1], 'id_gedung');
        $cases = [
            fn () => DB::table('fasilitas')->where('id_fasilitas', 300)->update(['id_gedung' => $otherBuilding]),
            fn () => DB::table('fasilitas')->where('id_fasilitas', 300)->update(['id_gedung' => null, 'id_kamar' => null]),
            fn () => DB::table('fasilitas')->where('id_fasilitas', 300)->update(['id_fasilitas_acuan' => 200]),
            fn () => DB::table('fasilitas')->where('id_fasilitas', 300)->update(['lingkup' => 'gedung']),
            fn () => DB::table('fasilitas')->where('id_fasilitas', 900)->update(['nama_fasilitas' => '  lemari  ']),
            fn () => DB::table('laporan_kerusakan')->where('id_laporan', $data['report'])->update(['id_fasilitas' => 100]),
        ];
        foreach ($cases as $change) {
            DB::beginTransaction();
            $change();
            $before = DB::table('fasilitas')->get()->toArray();
            try {
                $this->revision()->up();
                $this->fail('Conflict must block migration.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('requires review', $e->getMessage());
            }
            $this->assertFalse(Schema::hasTable('jenis_fasilitas'));
            $this->assertEquals($before, DB::table('fasilitas')->get()->toArray());
            DB::rollBack();
        }
        $this->artisan('migrate', ['--path' => database_path('migrations/2026_12_14_000004_separate_facility_types_and_inventory.php'), '--realpath' => true])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();
    }
}
