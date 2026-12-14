<?php

namespace Tests\Feature;

use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\JenisFasilitas;
use App\Models\Kamar;
use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\Role;
use App\Models\TipeKamar;
use App\Services\FacilitySelectionService;
use Database\Seeders\FasilitasSeeder;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FacilityInventoryRevisionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $building = Gedung::create(['nama_gedung' => 'Unit Test', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 1]);
        $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 4, 'tarif' => 1000000]);
        $room = \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => '101', 'lantai' => 1, 'status_kamar' => 'tersedia']);
        $kind = JenisFasilitas::create(['nama_fasilitas' => 'Lemari', 'lingkup' => 'kamar', 'aktif' => true]);

        return [$building, $room, $kind];
    }

    private function sync(Kamar $room, array $ids, array $input): void
    {
        DB::transaction(function () use ($room, $ids, $input) {
            $room = Kamar::whereKey($room->id_kamar)->lockForUpdate()->firstOrFail();
            app(FacilitySelectionService::class)->sync($room, $ids, $input);
        });
    }

    public function test_quantities_labels_and_selected_retirement_preserve_old_units_and_history(): void
    {
        [$building,$room,$kind] = $this->fixture();
        $id = $kind->id_jenis_fasilitas;
        $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 4]]);
        $units = $room->fasilitas()->orderBy('id_fasilitas')->get();
        $this->assertCount(4, $units);
        $this->assertCount(4, $units->pluck('label_unit')->unique());
        $units[0]->update(['kondisi' => 'Rusak Berat', 'label_unit' => 'Lemari A']);
        $before = $units->mapWithKeys(fn ($u) => [$u->id_fasilitas => $u->fresh()->getAttributes()]);
        $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 5]]);
        foreach ($before as $key => $attributes) {
            $this->assertSame($attributes, Fasilitas::findOrFail($key)->getAttributes());
        }
        $this->assertSame(5, $room->fasilitas()->count());
        $retire = $units[1]->id_fasilitas;
        $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 4], 'nonaktifkan_fasilitas' => [$retire]]);
        $this->assertFalse(Fasilitas::findOrFail($retire)->aktif);
        $this->assertDatabaseCount('fasilitas', 5);
        $this->assertSame(4, $room->fasilitas()->count());
        $this->assertSame('Rusak Berat', $units[0]->fresh()->kondisi);
        $kind->update(['aktif' => false]);
        $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 4]]);
        $this->assertSame(4, $room->fasilitas()->count());
        try {
            $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 5]]);
            $this->fail('Inactive type must not add units.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fasilitas', $e->errors());
        }
        try {
            $kind->update(['lingkup' => 'gedung']);
            $this->fail('Scope cannot invalidate existing units.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('lingkup', $e->errors());
        }
    }

    public function test_location_check_foreign_key_and_backend_scope_are_enforced(): void
    {
        [$building,$room,$kind] = $this->fixture();
        foreach ([[null, null], [$building->id_gedung, $room->id_kamar]] as [$b,$r]) {
            try {
                DB::transaction(fn () => DB::table('fasilitas')->insert(['id_jenis_fasilitas' => $kind->id_jenis_fasilitas, 'id_gedung' => $b, 'id_kamar' => $r]));
                $this->fail('CHECK must reject location.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('chk_fasilitas_location', $e->getMessage());
            }
        }
        try {
            Fasilitas::create(['id_jenis_fasilitas' => $kind->id_jenis_fasilitas, 'id_gedung' => $building->id_gedung]);
            $this->fail('Scope must match.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fasilitas', $e->errors());
        }
        $this->sync($room, [$kind->id_jenis_fasilitas], ['jumlah_fasilitas' => [$kind->id_jenis_fasilitas => 1]]);
        try {
            DB::transaction(fn () => DB::table('jenis_fasilitas')->where('id_jenis_fasilitas', $kind->id_jenis_fasilitas)->delete());
            $this->fail('Referenced master must remain.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('fk_fasilitas_jenis', $e->getMessage());
        }
    }

    public function test_open_report_reduction_fails_atomically_and_labels_only_apply_to_owner(): void
    {
        [$building,$room,$kind] = $this->fixture();
        $id = $kind->id_jenis_fasilitas;
        $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 2]]);
        $units = $room->fasilitas()->get();
        $role = Role::create(['nama_role' => 'GO']);
        $user = Pengguna::create(['id_role' => $role->id_role, 'nama_lengkap' => 'GO', 'username' => 'go', 'email' => 'go@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        LaporanKerusakan::create(['id_pengguna' => $user->id_pengguna, 'id_fasilitas' => $units[0]->id_fasilitas, 'deskripsi' => 'Kerusakan unit', 'tanggal_lapor' => now(), 'status_perbaikan' => 'dalam_pengerjaan']);
        try {
            $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 1], 'nonaktifkan_fasilitas' => [$units[0]->id_fasilitas], 'label_fasilitas' => [$units[1]->id_fasilitas => 'Tidak boleh tersimpan']]);
            $this->fail('Busy unit must remain.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('nonaktifkan_fasilitas', $e->errors());
        }
        $this->assertSame(2, $room->fasilitas()->count());
        $this->assertNotSame('Tidak boleh tersimpan', $units[1]->fresh()->label_unit);
        try {
            $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 2], 'label_fasilitas' => [999999 => 'Other']]);
            $this->fail('Foreign label must fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('label_fasilitas', $e->errors());
        }
    }

    public function test_small_seed_fixture_is_idempotent_and_never_resets_units_labels_or_conditions(): void
    {
        [$building,$room,$kind] = $this->fixture();
        $source = new class($building, $room) extends WorkbookSeedData
        {
            public function __construct(private Gedung $building, private Kamar $room) {}

            public function rows(string $table): array
            {
                return match ($table) {
                    'fasilitas_master' => [['nama_fasilitas' => 'Lemari', 'lingkup' => 'kamar', 'aktif' => 1]],
                    'fasilitas_terpasang' => [['nama_fasilitas' => 'Lemari', 'gedung_ref' => 'Fixture', 'nomor_kamar_ref' => '101', 'fasilitas_acuan_ref' => 'Lemari', 'kondisi' => 'Baik', 'lingkup' => 'kamar', 'aktif' => 1]],
                    default => [],
                };
            }

            public function id(string $table, string $reference): int
            {
                return $this->building->id_gedung;
            }

            public function roomId(string $building, string $number): int
            {
                return $this->room->id_kamar;
            }
        };
        $seeder = new FasilitasSeeder;
        $seeder->run($source);
        $id = $kind->id_jenis_fasilitas;
        $this->sync($room, [$id], ['jumlah_fasilitas' => [$id => 4]]);
        $first = $room->fasilitas()->first();
        $first->update(['kondisi' => 'Rusak Berat', 'label_unit' => 'Lemari Historis']);
        $before = Fasilitas::orderBy('id_fasilitas')->get()->map->getAttributes()->all();
        $seeder->run($source);
        $seeder->run($source);
        $this->assertSame($before, Fasilitas::orderBy('id_fasilitas')->get()->map->getAttributes()->all());
        $this->assertDatabaseCount('fasilitas', 4);
        $this->assertDatabaseCount('jenis_fasilitas', 1);
    }

    public function test_quantity_bounds_and_master_management_auth_are_enforced_over_http(): void
    {
        [$building,$room,$kind] = $this->fixture();
        $role = Role::create(['nama_role' => 'Fasilitator']);
        $user = Pengguna::create(['id_role' => $role->id_role, 'nama_lengkap' => 'Facility', 'username' => 'facility', 'email' => 'facility@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        $fields = ['gedung_id' => $building->id_gedung, 'nomor_kamar' => '101', 'lantai' => 1, 'tipe_kamar' => 'Standar', 'kapasitas_bed' => 4, 'tarif' => 1000000, 'satuan_tarif' => 'tahun', 'status' => 'tersedia', 'fasilitas_present' => 1, 'fasilitas' => [$kind->id_jenis_fasilitas]];
        foreach ([0, -1, 101, '1.5'] as $number) {
            $this->actingAs($user)->put(route('kamar.update', $room), $fields + ['jumlah_fasilitas' => [$kind->id_jenis_fasilitas => $number]])->assertSessionHasErrors('jumlah_fasilitas.'.$kind->id_jenis_fasilitas);
        }
        $this->putJson(route('pilihan-fasilitas.update', $kind), ['nama_fasilitas' => '  Lemari   Khusus ', 'lingkup' => 'keduanya', 'aktif' => false])->assertOk();
        $this->assertSame('Lemari Khusus', $kind->fresh()->nama_fasilitas);
        $this->assertFalse($kind->fresh()->aktif);
        $role2 = Role::create(['nama_role' => 'Pimpinan']);
        $other = Pengguna::create(['id_role' => $role2->id_role, 'nama_lengkap' => 'Leader', 'username' => 'leader', 'email' => 'leader@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        $this->actingAs($other)->putJson(route('pilihan-fasilitas.update',$kind),['nama_fasilitas' => 'Unauthorized', 'lingkup' => 'kamar', 'aktif' => true])->assertForbidden();
    }
}
