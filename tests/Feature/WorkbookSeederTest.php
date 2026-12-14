<?php

namespace Tests\Feature;

use App\Models\Bed;
use App\Models\Fasilitas;
use App\Models\Gedung;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\PendaftaranHunian;
use App\Models\PenempatanKamar;
use App\Models\Pengguna;
use App\Models\TipeKamar;
use App\Services\FacilitySelectionService;
use App\Services\PembayaranService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\GedungSeeder;
use Database\Seeders\Support\WorkbookSeedData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkbookSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function seedWorkbook(): WorkbookSeedData
    {
        $this->seed(DatabaseSeeder::class);

        return new WorkbookSeedData;
    }

    public function test_every_workbook_master_row_is_imported_with_valid_relations(): void
    {
        $source = $this->seedWorkbook();
        foreach (['role' => 6, 'pengguna' => 12, 'client' => 1, 'jenis_client' => 7, 'gedung' => 10,
            'gedung_jenis_client' => 46, 'tipe_kamar' => 34, 'kamar' => 798, 'bed' => 2482,
            'jenis_fasilitas' => 12, 'fasilitas' => 2334, 'jenis_berkas' => 3, 'periode_pendaftaran' => 1, 'tarif_hunian' => 40] as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        foreach (['pendaftaran_hunian', 'berkas_pendaftaran', 'penempatan_kamar', 'pembayaran',
            'laporan_kerusakan', 'penugasan_perbaikan', 'pengajuan_checkout', 'pengecekan',
            'detail_pengecekan', 'surat_checkout', 'surat_bebas_asrama', 'surat_pembayaran'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertSame(['id_bed', 'id_kamar', 'nomor_bed', 'status_operasional'], Schema::getColumnListing('bed'));
        $this->assertFalse(Schema::hasColumn('tipe_kamar', 'konfigurasi_ref'));
        $this->assertFalse(Schema::hasColumn('fasilitas', 'sumber'));
        $this->assertFalse(Schema::hasColumn('gedung', 'kode'));

        $expectedTypes = collect($source->rows('tipe_kamar'))->keyBy('konfigurasi_ref');
        $rooms = Kamar::with(['gedung', 'tipeKamar'])->get()->keyBy(fn ($room) => $room->gedung->nama_gedung.'|'.$room->nomor_kamar);
        foreach ($source->rows('kamar') as $row) {
            $room = $rooms[$row['gedung_ref'].'|'.$row['nomor_kamar']];
            $type = $expectedTypes[$row['konfigurasi_ref']];
            $actual = $room->getRelation('tipeKamar');
            $this->assertSame($type['nama_tipe'], $actual->nama_tipe);
            $this->assertSame($type['kapasitas'], $actual->kapasitas);
            $this->assertTrue($actual->tarifHunians()->where('id_gedung', $room->id_gedung)->where('nominal', $type['tarif'])->exists());
            $this->assertSame($type['satuan_tarif'], $actual->satuan_tarif);
            $this->assertSame($row['lantai'], $room->lantai);
        }
        $this->assertSame(2482, (int) DB::table('kamar')->join('tipe_kamar', 'kamar.id_tipeKamar', '=', 'tipe_kamar.id_tipeKamar')->sum('kapasitas'));
        $this->assertSame(12, \App\Models\JenisFasilitas::pilihan()->count());
        $this->assertSame(11, \App\Models\JenisFasilitas::pilihan('kamar')->count());
        $this->assertSame(1, \App\Models\JenisFasilitas::pilihan('gedung')->count());
        $this->assertSame(4, Fasilitas::whereNotNull('id_gedung')->whereNull('id_kamar')->count());
        $this->assertSame(2330, Fasilitas::whereNotNull('id_kamar')->count());
        $this->assertSame(0, Fasilitas::whereNull('id_jenis_fasilitas')->count());
        $this->assertSame(['Pimpinan' => 1, 'Admin Layanan' => 1, 'Fasilitator' => 3, 'GO' => 3, 'Teknisi' => 3, 'Client' => 1],
            Pengguna::with('role')->get()->groupBy(fn ($user) => $user->role->nama_role)->map->count()->all());
        $client = Pengguna::where('email', 'client@unand.ac.id')->firstOrFail()->client;
        $this->assertSame('2611521001', $client->nomor_identitas);
        $this->assertSame('perempuan', $client->jenis_kelamin);
    }

    public function test_reseeding_preserves_primary_keys_and_does_not_duplicate_any_master(): void
    {
        $this->seedWorkbook();
        $keys = ['role' => 'id_role', 'pengguna' => 'id_pengguna', 'client' => 'id_client', 'jenis_client' => 'id_jenis_client',
            'gedung' => 'id_gedung', 'tipe_kamar' => 'id_tipeKamar', 'kamar' => 'id_kamar', 'bed' => 'id_bed',
            'jenis_fasilitas' => 'id_jenis_fasilitas', 'fasilitas' => 'id_fasilitas', 'jenis_berkas' => 'id_jenis_berkas', 'periode_pendaftaran' => 'id_periode', 'tarif_hunian' => 'id_tarif'];
        $before = [];
        foreach ($keys as $table => $key) {
            $before[$table] = DB::table($table)->orderBy($key)->get()->toJson();
        }
        $this->seed(DatabaseSeeder::class);
        foreach ($keys as $table => $key) {
            $this->assertSame($before[$table], DB::table($table)->orderBy($key)->get()->toJson(), $table);
        }
        $this->assertDatabaseCount('gedung_jenis_client', 46);
    }

    public function test_prefixing_legacy_building_names_keeps_ids_and_all_room_relationships(): void
    {
        $this->seedWorkbook();
        $names = Gedung::orderBy('id_gedung')->pluck('nama_gedung', 'id_gedung')->all();
        $keys = ['kamar' => 'id_kamar', 'bed' => 'id_bed', 'fasilitas' => 'id_fasilitas', 'tarif_hunian' => 'id_tarif'];
        $before = [];
        foreach ($keys as $table => $key) {
            $before[$table] = DB::table($table)->orderBy($key)->get()->toJson();
        }
        foreach ($names as $id => $name) {
            $legacy = preg_replace('/^Asrama\s+/', '', $name);
            if ($id === array_key_first($names)) {
                $legacy = 'Gedung Asrama '.$legacy;
            }
            Gedung::whereKey($id)->update(['nama_gedung' => $legacy]);
        }

        $this->seed(GedungSeeder::class);
        $this->seed(GedungSeeder::class);

        $this->assertSame($names, Gedung::orderBy('id_gedung')->pluck('nama_gedung', 'id_gedung')->all());
        $this->assertDatabaseCount('gedung', 10);
        foreach ($keys as $table => $key) {
            $this->assertSame($before[$table], DB::table($table)->orderBy($key)->get()->toJson(), $table);
        }
    }

    public function test_reseeding_preserves_resident_history_repair_conditions_and_changed_passwords(): void
    {
        $this->seedWorkbook();
        $user = Pengguna::where('email', 'client@unand.ac.id')->firstOrFail();
        $user->update(['password' => Hash::make('ChangedPassword123!')]);
        $room = Kamar::whereHas('gedung', fn ($query) => $query->where('nama_gedung', 'Asrama RPX (A)'))->where('nomor_kamar', '1A.01')->firstOrFail();
        $record = PendaftaranHunian::create(['id_client' => $user->client->id_client, 'id_gedung' => $room->id_gedung,
            'id_tipeKamar' => $room->id_tipeKamar, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi']);
        $placement = PenempatanKamar::create(['id_pendaftaran' => $record->id_pendaftaran, 'id_kamar' => $room->id_kamar,
            'nomor_bed' => 1, 'tanggal_masuk' => today()->subDay(), 'batas_akhir_hunian' => today()->addMonth(), 'status_penempatan' => 'aktif']);
        $room->update(['status_kamar' => 'perbaikan']);
        $placement->bed->update(['status_operasional' => 'perbaikan']);
        $facility = $room->fasilitas()->firstOrFail();
        $facility->update(['kondisi' => 'Rusak Ringan']);
        $before = $placement->fresh()->toArray();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($before, $placement->fresh()->toArray());
        $this->assertSame('perbaikan', $placement->fresh()->bed->status_operasional);
        $this->assertSame('perbaikan', $room->fresh()->status_kamar);
        $this->assertSame('Rusak Ringan', $facility->fresh()->kondisi);
        $this->assertTrue(Hash::check('ChangedPassword123!', $user->fresh()->password));
        $this->assertDatabaseCount('penempatan_kamar', 1);
    }

    public function test_facility_form_uses_database_choices_and_exact_installed_selections(): void
    {
        $source = $this->seedWorkbook();
        $facilitator = Pengguna::where('email', 'fasilitator@unand.ac.id')->firstOrFail();
        $room = Kamar::whereHas('gedung', fn ($query) => $query->where('nama_gedung', 'Asrama RPX (A)'))->where('nomor_kamar', '1A.01')->firstOrFail();
        $this->actingAs($facilitator)->get(route('kamar.edit', $room))->assertOk()
            ->assertSee('Full Furniture')->assertDontSee('AC Pendingin Ruangan')
            ->assertViewHas('selectedFacilityIds', fn ($ids) => \App\Models\JenisFasilitas::whereIn('id_jenis_fasilitas', $ids)->orderBy('nama_fasilitas')->pluck('nama_fasilitas')->all() === ['Dipan', 'Lemari', 'Meja Belajar']);
        $new = \App\Models\JenisFasilitas::create(['nama_fasilitas' => 'Kipas Angin Baru', 'lingkup' => 'kamar', 'aktif' => true]);
        $this->get(route('kamar.edit', $room))->assertOk()->assertSee('Kipas Angin Baru');
        $new->update(['aktif' => false]);
        $this->get(route('kamar.edit', $room))->assertOk()->assertSee('Kipas Angin Baru')->assertSee('Jenis nonaktif');
        $shared = Gedung::where('nama_gedung', 'Asrama Pupera Putri (C)')->firstOrFail();
        $this->get(route('gedung.edit', $shared))->assertOk()->assertSee('Kamar Mandi Luar')
            ->assertViewHas('selectedFacilityIds', fn ($ids) => count($ids) === 1);
        $this->assertEqualsCanonicalizing(array_column(array_filter($source->rows('fasilitas_master'), fn ($row) => $row['lingkup'] === 'kamar'), 'nama_fasilitas'),
            app(FacilitySelectionService::class)->formData('kamar')['facilityOptions']->where('aktif', true)->pluck('nama_fasilitas')->all());
    }

    public function test_all_building_photos_coordinates_and_source_prices_are_available(): void
    {
        $source = $this->seedWorkbook();
        foreach ($source->rows('gedung') as $row) {
            $building = Gedung::where('nama_gedung', $row['nama_gedung'])->firstOrFail();
            $this->assertSame($row['latitude'], $building->latitude);
            $this->assertSame($row['longitude'], $building->longitude);
            Storage::disk('public')->assertExists($row['foto']);
            $this->assertSame(hash_file('sha256', resource_path('images/'.$row['foto'])), hash('sha256', Storage::disk('public')->get($building->foto)));
            $this->get(route('hunian.show', $building))->assertOk()->assertSee($building->foto_url, false)->assertSee('maps?q=', false);
        }
        foreach ($source->rows('tarif_hunian') as $row) {
            $this->assertDatabaseHas('tarif_hunian', ['id_gedung' => $source->id('gedung', $row['gedung_ref']),
                'id_tipeKamar' => $source->typeId($row['konfigurasi_ref']), 'kategori_tarif' => $row['kategori_tarif'],
                'satuan_tarif' => $row['satuan_tarif'], 'nominal' => $row['nominal']]);
        }
        $this->assertSame(34, TipeKamar::count());
        $this->assertSame(2482, Bed::count());
    }

    public function test_workbook_usernames_with_dots_can_be_saved_in_management_and_profiles(): void
    {
        $this->seedWorkbook();
        $employee = Pengguna::where('username', 'like', '%.%')->firstOrFail();
        $payload = $employee->only(['nama_lengkap', 'email', 'no_hp', 'username', 'id_role', 'status_aktif']);
        $admin = Pengguna::where('email', 'admin@unand.ac.id')->firstOrFail();
        $this->actingAs($admin)->putJson(route('accounts.update', $employee), $payload)->assertOk();
        $this->actingAs($employee)->put(route('profile.update'), $employee->only(['nama_lengkap', 'email', 'no_hp', 'username']))
            ->assertSessionHasNoErrors();
        $this->put(route('profile.update'), array_replace($payload, ['username' => 'nama tidak valid']))->assertSessionHasErrors('username');
    }

    public function test_displayed_daily_price_matches_the_invoice_for_student_and_public_categories(): void
    {
        $source = $this->seedWorkbook();
        $user = Pengguna::where('email', 'client@unand.ac.id')->firstOrFail();
        $user->client->update(['jenis_kelamin' => 'laki-laki']);
        $buildingId = $source->id('gedung', 'Oren (F)');
        $typeId = $source->typeId('06-UMUM-4');
        foreach (['reguler' => '75000.00', 'guest' => '100000.00'] as $category => $expected) {
            $user->client->update(['id_jenis_client' => JenisClient::where('jenis', JenisClient::CATEGORIES[$category])->value('id_jenis_client')]);
            $this->actingAs($user->fresh())->get(route('pendaftaran.create'))->assertOk()
                ->assertViewHas('roomChoices', fn ($choices) => $choices->first(fn ($choice) => $choice['building_id'] === $buildingId && $choice['type_id'] === $typeId)['rate'] === $expected);
            $record = PendaftaranHunian::create(['id_client' => $user->client->id_client, 'id_gedung' => $buildingId,
                'id_tipeKamar' => $typeId, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'menunggu_pembayaran',
                'rencana_masuk' => today(), 'rencana_keluar' => today()->addDays(2)]);
            $this->assertSame(number_format((float) $expected * 2, 2, '.', ''), app(PembayaranService::class)->hitungTarif($record));
            $record->update(['status_pendaftaran' => 'dibatalkan']);
        }
    }
}
