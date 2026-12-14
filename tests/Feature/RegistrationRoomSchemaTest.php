<?php

namespace Tests\Feature;

use App\Models\{Client, Gedung, JenisClient, Kamar, PendaftaranHunian, PenempatanKamar, Pengguna, Role, TipeKamar};
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class RegistrationRoomSchemaTest extends TestCase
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
        return require database_path('migrations/2026_12_14_000001_remove_registration_room_allocation.php');
    }

    private function fixture(): array
    {
        $role = Role::create(['nama_role' => 'Client']);
        $user = Pengguna::create(['id_role' => $role->id_role, 'nama_lengkap' => 'Allocation Test',
            'username' => 'allocation', 'email' => 'allocation@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        $category = JenisClient::create(['jenis' => 'Maba Reguler']);
        $client = Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => $category->id_jenis_client]);
        $building = Gedung::create(['nama_gedung' => 'Allocation Test', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 1]);
        $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'tarif' => 1000000]);
        $rooms = collect(['101', '102'])->map(fn ($number) => \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung,
            'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => $number, 'lantai' => 1, 'status_kamar' => 'tersedia']));
        $record = PendaftaranHunian::create(['id_client' => $client->id_client, 'id_gedung' => $building->id_gedung,
            'id_tipeKamar' => $type->id_tipeKamar, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi']);
        return [$record, $rooms[0], $rooms[1]];
    }

    private function place(PendaftaranHunian $record, Kamar $room, string $start, bool $active): PenempatanKamar
    {
        return PenempatanKamar::create(['id_pendaftaran' => $record->id_pendaftaran, 'id_kamar' => $room->id_kamar,
            'nomor_bed' => 1, 'tanggal_masuk' => $start, 'tanggal_keluar' => $active ? null : '2026-11-30',
            'status_penempatan' => $active ? 'aktif' : 'dipindahkan']);
    }

    public function test_removal_preserves_preferences_placements_beds_and_room_reads(): void
    {
        [$record, $oldRoom, $currentRoom] = $this->fixture();
        $this->assertNull($record->kamar);
        // Insert historical placement last: insertion order must not override stay chronology.
        $current = $this->place($record, $currentRoom, '2026-12-01', true);
        $this->place($record, $oldRoom, '2026-11-01', false);
        $migration = $this->revision();
        $migration->down();
        // A redundant legacy room may refer to an older, preserved allocation.
        DB::table('pendaftaran_hunian')->where('id_pendaftaran', $record->id_pendaftaran)->update(['id_kamar' => $oldRoom->id_kamar]);
        $before = (array) DB::table('pendaftaran_hunian')->first();
        unset($before['id_kamar']);
        $placements = DB::table('penempatan_kamar')->get()->toArray();
        $beds = DB::table('bed')->get()->toArray();
        $migration->up();
        $this->assertFalse(Schema::hasColumn('pendaftaran_hunian', 'id_kamar'));
        $this->assertSame($before, (array) DB::table('pendaftaran_hunian')->first());
        $this->assertEquals($placements, DB::table('penempatan_kamar')->get()->toArray());
        $this->assertEquals($beds, DB::table('bed')->get()->toArray());
        $this->assertSame($currentRoom->id_kamar, $record->fresh()->kamar?->id_kamar);
        $eager = PendaftaranHunian::with(['kamar.gedung', 'kamar.tipeKamar'])->findOrFail($record->id_pendaftaran);
        $this->assertSame($currentRoom->id_kamar, $eager->kamar?->id_kamar);
        $this->assertSame($record->id_gedung, $eager->kamar->gedung->id_gedung);
        $this->assertSame($current->id_bed, $currentRoom->beds()->where('nomor_bed', 1)->value('id_bed'));
        $this->assertSame(1, $current->nomor_bed);
        $this->assertFalse($record->isFillable('id_kamar'));
        $this->assertTrue(Schema::hasColumn('penempatan_kamar', 'id_kamar'));
    }

    public function test_missing_or_mismatched_placement_blocks_removal_without_data_changes(): void
    {
        [$record, $room, $otherRoom] = $this->fixture();
        $migration = $this->revision();
        $migration->down();
        DB::table('pendaftaran_hunian')->where('id_pendaftaran', $record->id_pendaftaran)->update(['id_kamar' => $room->id_kamar]);
        foreach ([false, true] as $mismatched) {
            if ($mismatched) {
                $this->place($record, $otherRoom, '2026-12-01', true);
            }
            $before = DB::table('pendaftaran_hunian')->get()->toArray();
            try {
                $migration->up();
                $this->fail('Unpreserved room references must block migration.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('missing matching placements', $exception->getMessage());
            }
            $this->assertTrue(Schema::hasColumn('pendaftaran_hunian', 'id_kamar'));
            $this->assertEquals($before, DB::table('pendaftaran_hunian')->get()->toArray());
        }
    }

    public function test_rollback_restores_nullable_foreign_key_without_changing_placements(): void
    {
        [$record, $room] = $this->fixture();
        $placement = $this->place($record, $room, '2026-12-01', true);
        $before = $placement->fresh()->getAttributes();
        $migration = $this->revision();
        $migration->down();
        $this->assertSame($room->id_kamar, DB::table('pendaftaran_hunian')->value('id_kamar'));
        $this->assertSame($before, $placement->fresh()->getAttributes());
        $this->assertTrue(collect(Schema::getForeignKeys('pendaftaran_hunian'))
            ->contains(fn ($key) => $key['name'] === 'fk_pendaftaran_kamar'));
        $migration->up();
        $this->assertFalse(Schema::hasColumn('pendaftaran_hunian', 'id_kamar'));
    }
}
