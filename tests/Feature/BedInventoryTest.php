<?php

namespace Tests\Feature;

use App\Models\Bed;
use App\Models\Client;
use App\Models\Gedung;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use App\Models\Pengguna;
use App\Models\Role;
use App\Models\TipeKamar;
use App\Services\BedInventoryService;
use Database\Seeders\JenisClientSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BedInventoryTest extends TestCase
{
    use RefreshDatabase;

    private Kamar $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JenisClientSeeder::class);
        $building = Gedung::create(['nama_gedung' => 'Gedung Bed', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 1]);
        $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'tarif' => 1000000, 'satuan_tarif' => 'tahun']);
        $this->room = \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => '101', 'lantai' => 1, 'status_kamar' => 'tersedia']);
    }

    private function placement(?int $number = 1): PenempatanKamar
    {
        $n = Pengguna::count() + 1;
        $user = Pengguna::create(['id_role' => Role::firstOrCreate(['nama_role' => 'Client'])->id_role, 'nama_lengkap' => 'Penghuni '.$n, 'username' => 'bed'.$n, 'email' => 'bed'.$n.'@example.test', 'password' => 'Password123!', 'status_aktif' => true]);
        $client = Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => JenisClient::where('jenis', JenisClient::CATEGORIES['kipk'])->value('id_jenis_client'), 'jenis_kelamin' => 'perempuan', 'nomor_identitas' => '00123456789']);
        $record = PendaftaranHunian::create(['id_client' => $client->id_client, 'id_gedung' => $this->room->id_gedung, 'id_tipeKamar' => $this->room->id_tipeKamar, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi']);

        return PenempatanKamar::create(['id_pendaftaran' => $record->id_pendaftaran, 'id_kamar' => $this->room->id_kamar, 'nomor_bed' => $number, 'tanggal_masuk' => today()->subDay(), 'batas_akhir_hunian' => today()->addMonth(), 'status_penempatan' => 'aktif']);
    }

    public function test_room_and_reconciliation_create_stable_beds_without_resetting_operational_status(): void
    {
        $this->assertSame([1, 2], $this->room->beds->pluck('nomor_bed')->all());
        $this->assertSame(['A', 'B'], $this->room->beds->pluck('label')->all());
        $ids = $this->room->beds->pluck('id_bed')->all();
        $this->room->beds->last()->update(['status_operasional' => 'perbaikan']);
        $placement = $this->placement();
        DB::table('penempatan_kamar')->where('id_penempatan', $placement->id_penempatan)->update(['id_bed' => null]);

        $inventory = app(BedInventoryService::class);
        $inventory->syncRoom($this->room);
        $inventory->linkKnownPlacements();
        $inventory->syncRoom($this->room);
        $inventory->linkKnownPlacements();

        $this->assertSame($ids, $this->room->beds()->pluck('id_bed')->all());
        $this->assertSame('perbaikan', $this->room->beds()->where('nomor_bed', 2)->value('status_operasional'));
        $this->assertSame($ids[0], $placement->fresh()->id_bed);
    }

    public function test_bed_occupancy_follows_placement_and_preserves_history_after_departure(): void
    {
        $placement = $this->placement();
        $bed = $placement->bed;
        $this->assertNotNull($bed);
        $this->assertSame('terisi', $bed->status_hunian);
        $this->assertSame($placement->id_penempatan, $bed->penempatanAktif->id_penempatan);

        $placement->update(['status_penempatan' => 'selesai', 'tanggal_keluar' => today()]);

        $this->assertSame('kosong', $bed->fresh()->status_hunian);
        $this->assertSame(1, $bed->penempatanKamars()->count());
        $this->assertSame($bed->id_bed, $placement->fresh()->id_bed);
    }

    public function test_unknown_legacy_bed_is_not_guessed_or_offered_to_another_resident(): void
    {
        $placement = $this->placement(null);
        app(BedInventoryService::class)->syncRoom($this->room);
        app(BedInventoryService::class)->linkKnownPlacements();

        $this->assertNull($placement->fresh()->id_bed);
        $this->assertNull($placement->fresh()->nomor_bed);
        $this->assertSame('perlu_pendataan', $this->room->beds()->first()->status_hunian);
        $this->assertFalse(Kamar::whereKey($this->room->id_kamar)->withAvailableBeds()->exists());
    }

    public function test_capacity_changes_preserve_bed_identity_history_and_manual_operational_state(): void
    {
        $placement = $this->placement(2);
        $placement->update(['status_penempatan' => 'selesai', 'tanggal_keluar' => today()]);
        $bed = $placement->bed;
        $bed->update(['status_operasional' => 'perbaikan']);
        $small = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 1, 'tarif' => 1000000]);
        $this->room->update(['id_tipeKamar' => $small->id_tipeKamar]);

        $this->assertSame([$this->room->beds()->first()->id_bed], $this->room->beds()->operasional()->pluck('id_bed')->all());
        $this->assertSame($bed->id_bed, $placement->fresh()->id_bed);
        $large = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 3, 'tarif' => 1000000]);
        $this->room->update(['id_tipeKamar' => $large->id_tipeKamar]);

        $this->assertSame([1, 2, 3], $this->room->beds()->pluck('nomor_bed')->all());
        $this->assertSame('perbaikan', $bed->fresh()->status_operasional);
        $this->assertSame($bed->id_bed, $this->room->beds()->where('nomor_bed', 2)->value('id_bed'));
    }

    public function test_bed_identity_is_unique_inside_each_room(): void
    {
        $this->expectException(QueryException::class);
        DB::table('bed')->insert(['id_kamar' => $this->room->id_kamar, 'nomor_bed' => 1, 'status_operasional' => 'layak']);
    }

    public function test_foreign_key_prevents_deleting_a_bed_with_placement_history(): void
    {
        $placement = $this->placement();
        $this->expectException(QueryException::class);
        DB::table('bed')->where('id_bed', $placement->id_bed)->delete();
    }

    public function test_a_placement_cannot_reference_a_bed_from_a_different_room(): void
    {
        $placement = $this->placement();
        $otherRoom = $this->room->replicate();
        $otherRoom->nomor_kamar = '102';
        $otherRoom->save();

        $this->expectException(ValidationException::class);
        $placement->update(['id_bed' => $otherRoom->beds()->first()->id_bed, 'id_kamar' => $this->room->id_kamar + 100]);
    }

    public function test_migration_links_known_beds_and_preserves_all_legacy_placement_fields(): void
    {
        $known = $this->placement();
        $unknown = $this->placement(null);
        $outside = $this->placement(2);
        $outside->update(['status_penempatan' => 'selesai', 'tanggal_keluar' => today()]);
        $migration = require database_path('migrations/2026_12_05_000005_create_bed_table.php');
        $migration->down();
        DB::table('penempatan_kamar')->where('id_penempatan', $outside->id_penempatan)->update(['nomor_bed' => 5]);
        $before = DB::table('penempatan_kamar')->orderBy('id_penempatan')->get()->map(fn ($row) => (array) $row)->all();

        $migration->up();

        $after = DB::table('penempatan_kamar')->orderBy('id_penempatan')->get()
            ->map(fn ($row) => \Illuminate\Support\Arr::except((array) $row, ['id_bed']))->all();
        $this->assertSame($before, $after);
        $this->assertSame(3, Bed::count());
        $this->assertSame(1, $known->fresh()->bed->nomor_bed);
        $this->assertNull($unknown->fresh()->id_bed);
        $this->assertSame(5, $outside->fresh()->bed->nomor_bed);
        $this->assertFalse(Bed::whereKey($outside->fresh()->id_bed)->operasional()->exists());

        $migration->down();
        $this->assertSame($before, DB::table('penempatan_kamar')->orderBy('id_penempatan')->get()->map(fn ($row) => (array) $row)->all());
        $migration->up();
    }
}
