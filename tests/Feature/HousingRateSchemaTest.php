<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HousingRateSchemaTest extends TestCase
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
        $paths = array_values(array_filter(glob(database_path('migrations/*.php')), fn ($p) => ! str_contains($p, '000005_remove_room_type_price')));
        $this->artisan('migrate:fresh', ['--path' => $paths, '--realpath' => true])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
        });
    }

    private function fixture(): array
    {
        $building = DB::table('gedung')->insertGetId(['nama_gedung' => 'Price History', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 1], 'id_gedung');
        $type = DB::table('tipe_kamar')->insertGetId(['nama_tipe' => 'Umum', 'kapasitas' => 2, 'tarif' => 100000, 'satuan_tarif' => 'hari'], 'id_tipeKamar');
        $room = DB::table('kamar')->insertGetId(['id_gedung' => $building, 'id_tipeKamar' => $type, 'nomor_kamar' => '101', 'lantai' => 1, 'status_kamar' => 'tersedia'], 'id_kamar');
        DB::table('tarif_hunian')->insert(['id_gedung' => $building, 'id_tipeKamar' => $type, 'kategori_tarif' => 'umum', 'satuan_tarif' => 'hari', 'nominal' => 100000]);
        DB::table('tarif_hunian')->insert(['id_gedung' => $building, 'id_tipeKamar' => $type, 'kategori_tarif' => 'mahasiswa', 'satuan_tarif' => 'hari', 'nominal' => 75000]);
        $role = DB::table('role')->insertGetId(['nama_role' => 'Client'], 'id_role');
        $user = DB::table('pengguna')->insertGetId(['id_role' => $role, 'nama_lengkap' => 'Price Client', 'username' => 'price', 'email' => 'price@example.test', 'password' => 'test-hash', 'status_aktif' => 1], 'id_pengguna');
        $kind = DB::table('jenis_client')->insertGetId(['jenis' => 'Maba Lokal NON KIP-K'], 'id_jenis_client');
        $client = DB::table('client')->insertGetId(['id_pengguna' => $user, 'id_jenis_client' => $kind], 'id_client');
        $reg = DB::table('pendaftaran_hunian')->insertGetId(['id_client' => $client, 'id_gedung' => $building, 'id_tipeKamar' => $type, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi', 'rencana_masuk' => '2026-12-01', 'rencana_keluar' => '2026-12-04', 'satuan_hunian' => 'hari'], 'id_pendaftaran');
        DB::table('pembayaran')->insert(['id_pendaftaran' => $reg, 'jumlah' => 225000, 'metode_bayar' => 'transfer', 'status_pembayaran' => 'lunas', 'tanggal_bayar' => '2026-12-01']);
        DB::table('pembayaran')->insert(['id_pendaftaran' => $reg, 'jumlah' => 75000, 'metode_bayar' => 'belum_dipilih', 'status_pembayaran' => 'menunggu']);
        DB::table('penempatan_kamar')->insert(['id_pendaftaran' => $reg, 'id_kamar' => $room, 'tanggal_masuk' => '2026-12-02', 'batas_akhir_hunian' => '2026-12-05', 'status_penempatan' => 'aktif']);
        DB::table('surat_pembayaran')->insert(['id_pendaftaran' => $reg, 'nomor_surat' => 'TEST/HISTORY', 'fingerprint' => str_repeat('a', 64), 'snapshot' => json_encode(['total' => 225000, 'tanggal_masuk' => '01/12/2026']), 'file_surat' => 'test-only.pdf', 'tanggal_terbit' => now(), 'sandbox' => false]);

        return compact('building', 'type');
    }

    public function test_migration_preserves_ids_official_discounts_paid_unpaid_invoices_and_snapshots(): void
    {
        $this->fixture();
        $before = [];
        foreach (DB::select('SHOW TABLES') as $row) {
            $t = array_values((array) $row)[0];
            if ($t === 'migrations') {
                continue;
            }
            $before[$t] = DB::table($t)->get()->map(function ($r) use ($t) {
                $a = (array) $r;
                if ($t === 'tipe_kamar') {
                    unset($a['tarif']);
                }

return $a;
            })->all();
        }
        $this->artisan('migrate')->assertSuccessful();
        foreach ($before as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->get()->map(fn ($r) => (array) $r)->all(), $table);
        }
        $this->assertFalse(Schema::hasColumn('tipe_kamar', 'tarif'));
        $this->assertTrue(Schema::hasColumn('tipe_kamar', 'satuan_tarif'));
        $this->assertSame(['225000.00', '75000.00'], DB::table('pembayaran')->orderBy('id_pembayaran')->pluck('jumlah')->all());
    }

    public function test_missing_conflicting_and_invalid_rates_block_before_any_data_or_schema_change(): void
    {
        $ids = $this->fixture();
        foreach (['missing', 'conflict', 'invalid'] as $case) {
            DB::beginTransaction();
            if ($case === 'missing') {
                DB::table('tarif_hunian')->delete();
            }
            if ($case === 'conflict') {
                DB::table('tipe_kamar')->update(['tarif' => 900000]);
            }
            if ($case === 'invalid') {
                DB::table('tarif_hunian')->update(['nominal' => 0]);
            }
            $before = DB::table('pembayaran')->get()->toArray();
            try {
                (require database_path('migrations/2026_12_14_000005_remove_room_type_price.php'))->up();
                $this->fail('Unsafe prices must require review.');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('review', $e->getMessage());
            }
            $this->assertTrue(Schema::hasColumn('tipe_kamar', 'tarif'));
            $this->assertEquals($before, DB::table('pembayaran')->get()->toArray());
            DB::rollBack();
        }
        $this->artisan('migrate')->assertSuccessful();
    }
}
