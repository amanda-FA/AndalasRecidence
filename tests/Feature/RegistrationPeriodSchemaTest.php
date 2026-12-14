<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class RegistrationPeriodSchemaTest extends TestCase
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
        // DDL commits implicitly on MySQL. Rebuild this dedicated test schema,
        // and exercise ONLY the new migration's rollback, not unrelated old downs.
        RefreshDatabaseState::$migrated = false;
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
        });
    }

    private function revision()
    {
        return require database_path('migrations/2026_12_13_000002_remove_period_category_json.php');
    }

    private function period(?string $categories = null): int
    {
        $row = ['nama_periode' => 'Periode Historis', 'tahun_akademik' => '2026/2027',
            'tanggal_buka' => '2026-01-01', 'tanggal_tutup' => '2026-12-31', 'status' => 'ditutup'];
        if (Schema::hasColumn('periode_pendaftaran', 'kategori_client')) {
            $row['kategori_client'] = $categories;
        }
        return DB::table('periode_pendaftaran')->insertGetId($row, 'id_periode');
    }

    public function test_column_removal_preserves_historical_periods_recipients_and_nullable_registration_links(): void
    {
        $migration = $this->revision();
        $migration->down();
        $id = $this->period('["reguler","kipk"]');
        $this->period(null);
        $role = DB::table('role')->insertGetId(['nama_role' => 'Client'], 'id_role');
        $user = DB::table('pengguna')->insertGetId(['id_role' => $role, 'nama_lengkap' => 'Historis', 'username' => 'history', 'email' => 'history@example.test', 'password' => 'test-only-hash', 'status_aktif' => 1], 'id_pengguna');
        $type = DB::table('jenis_client')->insertGetId(['jenis' => 'Maba Lokal KIP-K'], 'id_jenis_client');
        $client = DB::table('client')->insertGetId(['id_pengguna' => $user, 'id_jenis_client' => $type], 'id_client');
        $registration = DB::table('pendaftaran_hunian')->insertGetId(['id_client' => $client, 'id_periode' => $id, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi'], 'id_pendaftaran');
        DB::table('penerima_kipk_periode')->insert(['id_periode' => $id, 'nim' => '2612345678', 'nama' => 'Penerima Historis']);
        $beforeRegistration = DB::table('pendaftaran_hunian')->where('id_pendaftaran', $registration)->first();
        $beforeRecipients = DB::table('penerima_kipk_periode')->get()->toArray();
        $migration->up();
        $this->assertFalse(Schema::hasColumn('periode_pendaftaran', 'kategori_client'));
        $this->assertDatabaseCount('periode_pendaftaran', 2);
        $this->assertEquals($beforeRegistration, DB::table('pendaftaran_hunian')->where('id_pendaftaran', $registration)->first());
        $this->assertEquals($beforeRecipients, DB::table('penerima_kipk_periode')->get()->toArray());
        DB::table('pendaftaran_hunian')->insert(['id_client' => $client, 'id_periode' => null, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'menunggu_verifikasi']);
        $this->assertSame(1, DB::table('pendaftaran_hunian')->whereNull('id_periode')->count());
        $this->assertTrue(Schema::hasTable('jenis_client'));
        $this->assertTrue(Schema::hasTable('penerima_kipk_periode'));
        $this->assertFalse(Schema::hasTable('periode_jenis_client'));
    }

    public function test_category_specific_or_invalid_history_blocks_column_removal_without_rewriting_rows(): void
    {
        $migration = $this->revision();
        $migration->down();
        $this->period('["kipk","reguler"]');
        $id = $this->period();
        foreach (['["kipk"]', '["reguler"]', '[]', '["kipk","guest"]', '"kipk"', '{"category":"kipk"}'] as $legacy) {
            DB::table('periode_pendaftaran')->where('id_periode', $id)->update(['kategori_client' => $legacy]);
            $before = DB::table('periode_pendaftaran')->orderBy('id_periode')->get()->toArray();
            try {
                $migration->up();
                $this->fail('Unsafe historical values must block removal.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('require review', $exception->getMessage());
            }
            $this->assertTrue(Schema::hasColumn('periode_pendaftaran', 'kategori_client'));
            $this->assertEquals($before, DB::table('periode_pendaftaran')->orderBy('id_periode')->get()->toArray());
        }
    }

    public function test_local_schema_rollback_restores_equivalent_fixed_categories(): void
    {
        $id = $this->period();
        $migration = $this->revision();
        // Exercise only the category migration, regardless of later migrations.
        $migrationLedger = DB::table('migrations')->orderBy('id')->get()->toArray();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('tipe_kamar', 'tarif'));
        $this->assertEquals($migrationLedger, DB::table('migrations')->orderBy('id')->get()->toArray());
        $this->assertSame(['kipk', 'reguler'], json_decode(DB::table('periode_pendaftaran')->where('id_periode', $id)->value('kategori_client'), true));
        $migration->up();
        $this->assertFalse(Schema::hasColumn('periode_pendaftaran', 'kategori_client'));
        $this->assertDatabaseHas('periode_pendaftaran', ['id_periode' => $id, 'nama_periode' => 'Periode Historis']);
    }

    public function test_kipk_unique_and_foreign_key_constraints_remain_enforced(): void
    {
        $one = $this->period();
        $two = $this->period();
        $row = ['id_periode' => $one, 'nim' => '2612345678', 'nama' => 'Mahasiswa'];
        DB::table('penerima_kipk_periode')->insert($row);
        try {
            DB::table('penerima_kipk_periode')->insert($row);
            $this->fail('Duplicate period/NIM must fail.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }
        DB::table('penerima_kipk_periode')->insert(array_replace($row, ['id_periode' => $two]));
        try {
            DB::table('penerima_kipk_periode')->insert(array_replace($row, ['id_periode' => 99999999]));
            $this->fail('Orphan recipient must fail.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }
        $this->assertDatabaseCount('penerima_kipk_periode', 2);
        DB::table('periode_pendaftaran')->where('id_periode', $two)->delete();
        $this->assertDatabaseCount('penerima_kipk_periode', 1);
        $this->assertDatabaseHas('penerima_kipk_periode', $row);
    }
}
