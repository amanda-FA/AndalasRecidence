<?php

namespace Tests\Feature;

use App\Models\{Client, Gedung, JenisClient, Kamar, PendaftaranHunian, PenempatanKamar, Pengguna, Role, TipeKamar};
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class HousingScheduleSchemaTest extends TestCase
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
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
        });
    }


    private function revision()
    {
        return require database_path('migrations/2026_12_14_000002_separate_housing_plans_and_handover.php');
    }

    private function fixture(): array
    {
        $role = Role::create(['nama_role' => 'Client']);
        $user = Pengguna::create(['id_role' => $role->id_role, 'nama_lengkap' => 'Schedule Test', 'username' => 'schedule', 'email' => 'schedule@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        $category = JenisClient::create(['jenis' => 'Maba Reguler']);
        $client = Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => $category->id_jenis_client]);
        $building = Gedung::create(['nama_gedung' => 'Schedule', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 1]);
        $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'tarif' => 1000000]);
        $room = \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => '101', 'lantai' => 1, 'status_kamar' => 'tersedia']);
        $record = PendaftaranHunian::create(['id_client' => $client->id_client, 'rencana_masuk' => '2026-12-01', 'rencana_keluar' => '2027-12-01', 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi']);
        $placement = PenempatanKamar::create(['id_pendaftaran' => $record->id_pendaftaran, 'id_kamar' => $room->id_kamar, 'nomor_bed' => 1, 'tanggal_masuk' => '2026-12-05', 'batas_akhir_hunian' => '2027-12-05', 'status_penempatan' => 'aktif']);
        return [$record, $placement];
    }

    public function test_migration_preserves_dates_money_and_copies_only_unambiguous_handover(): void
    {
        [$record, $placement] = $this->fixture();
        DB::table('pembayaran')->insert(['id_pendaftaran' => $record->id_pendaftaran, 'jumlah' => '123456.00', 'status_pembayaran' => 'lunas', 'metode_bayar' => 'transfer']);
        $migration = $this->revision();
        $migration->down();
        DB::table('pendaftaran_hunian')->where('id_pendaftaran', $record->id_pendaftaran)->update(['jadwal_kunci_mulai' => '2026-12-05 09:00:00', 'jadwal_kunci_selesai' => '2026-12-05 12:00:00', 'lokasi_kunci' => 'Pos A', 'penanggung_jawab' => 'PIC', 'kontak_penanggung_jawab' => '081234567890']);
        $migration->up();
        $record->refresh(); $placement->refresh();
        $this->assertSame('2026-12-01', $record->rencana_masuk->toDateString());
        $this->assertSame('2027-12-01', $record->rencana_keluar->toDateString());
        $this->assertSame('2026-12-05', $placement->tanggal_masuk->toDateString());
        $this->assertSame('2027-12-05', $placement->batas_akhir_hunian->toDateString());
        $this->assertSame('Pos A', $placement->lokasi_kunci);
        $this->assertSame('PIC', $placement->penanggung_jawab);
        $this->assertSame('09:00', $placement->jadwal_kunci_mulai->format('H:i'));
        $this->assertNull($placement->tanggal_keluar);
        $this->assertNull($record->satuan_hunian);
        $this->assertSame('123456.00', DB::table('pembayaran')->value('jumlah'));
        $this->assertFalse(Schema::hasColumn('pendaftaran_hunian', 'jadwal_kunci_mulai'));
    }

    public function test_conflicting_or_unallocated_handover_blocks_removal_before_any_write(): void
    {
        [$record, $placement] = $this->fixture();
        $this->revision()->down();
        DB::table('pendaftaran_hunian')->where('id_pendaftaran', $record->id_pendaftaran)->update(['lokasi_kunci' => 'Pos A']);
        DB::table('penempatan_kamar')->where('id_penempatan', $placement->id_penempatan)->update(['lokasi_kunci' => 'Pos B']);
        foreach ([false, true] as $unallocated) {
            if ($unallocated) DB::table('penempatan_kamar')->delete();
            $before = DB::table('pendaftaran_hunian')->get()->toArray();
            try {
                $this->revision()->up();
                $this->fail('Conflicting history must be reviewed.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('requires review', $exception->getMessage());
            }
            $this->assertEquals($before, DB::table('pendaftaran_hunian')->get()->toArray());
            $this->assertTrue(Schema::hasColumn('pendaftaran_hunian', 'tanggal_masuk'));
        }
        // Resolve only the deliberately conflicting test fixture and restore the schema.
        DB::table('pendaftaran_hunian')->update(['lokasi_kunci' => null]);
        $this->revision()->up();
    }
}
