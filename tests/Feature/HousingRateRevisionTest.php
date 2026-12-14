<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gedung;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\PendaftaranHunian;
use App\Models\Pengguna;
use App\Models\Role;
use App\Models\TarifHunian;
use App\Models\TipeKamar;
use App\Services\HousingRateService;
use App\Services\PembayaranService;
use Database\Seeders\Support\WorkbookSeedData;
use Database\Seeders\TarifHunianSeeder;
use Database\Seeders\TipeKamarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HousingRateRevisionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $role = Role::create(['nama_role' => 'Fasilitator']);
        $user = Pengguna::create(['id_role' => $role->id_role, 'nama_lengkap' => 'Rates', 'username' => 'rates', 'email' => 'rates@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        $building = Gedung::create(['nama_gedung' => 'Rates', 'jenis_penghuni' => 'putri', 'jumlah_lantai' => 2]);
        $type = TipeKamar::create(['nama_tipe' => 'Standar', 'kapasitas' => 2, 'satuan_tarif' => 'tahun']);
        $room = Kamar::create(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => '101', 'lantai' => 1, 'status_kamar' => 'tersedia']);
        $peer = Kamar::create(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => '102', 'lantai' => 1, 'status_kamar' => 'tersedia']);
        foreach (['mahasiswa' => 1000000, 'umum' => 1200000] as $category => $amount) {
            TarifHunian::create(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'kategori_tarif' => $category, 'satuan_tarif' => 'tahun_orang', 'nominal' => $amount]);
        }

        return compact('user', 'building', 'type', 'room', 'peer');
    }

    private function fields(array $data, int $price): array
    {
        return ['gedung_id' => $data['building']->id_gedung, 'nomor_kamar' => '101', 'lantai' => 1, 'tipe_kamar' => 'Standar', 'kapasitas_bed' => 2, 'satuan_tarif' => 'tahun', 'kategori_tarif' => 'mahasiswa', 'tarif' => $price, 'status' => 'tersedia'];
    }

    public function test_shared_rate_update_requires_confirmation_preserves_type_and_old_invoices_and_reuses_rate(): void
    {
        $data = $this->fixture();
        $rate = TarifHunian::where('kategori_tarif', 'mahasiswa')->sole();
        $kind = JenisClient::create(['jenis' => 'Maba Lokal NON KIP-K']);
        $client = Client::create(['id_pengguna' => $data['user']->id_pengguna, 'id_jenis_client' => $kind->id_jenis_client]);
        $reg = PendaftaranHunian::create(['id_client' => $client->id_client, 'id_gedung' => $data['building']->id_gedung, 'id_tipeKamar' => $data['type']->id_tipeKamar, 'tanggal_daftar' => now(), 'status_pendaftaran' => 'terverifikasi', 'rencana_masuk' => '2026-12-01', 'rencana_keluar' => '2027-12-01', 'satuan_hunian' => 'tahun']);
        $bill = Pembayaran::create(['id_pendaftaran' => $reg->id_pendaftaran, 'jumlah' => 1000000, 'metode_bayar' => 'transfer', 'status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);
        $unpaid = Pembayaran::create(['id_pendaftaran' => $reg->id_pendaftaran, 'jumlah' => 123000, 'metode_bayar' => 'belum_dipilih', 'status_pembayaran' => 'menunggu']);
        $before = $reg->fresh()->getAttributes();
        $this->actingAs($data['user'])->put(route('kamar.update', $data['room']), $this->fields($data, 2000000))->assertSessionHasErrors('konfirmasi_perubahan_tarif');
        $this->assertSame('1000000.00', $rate->fresh()->nominal);
        $this->put(route('kamar.update', $data['room']), $this->fields($data, 2000000) + ['konfirmasi_perubahan_tarif' => true])->assertSessionHasNoErrors();
        $this->assertSame('2000000.00', $rate->fresh()->nominal);
        $this->assertSame($data['type']->id_tipeKamar, $data['room']->fresh()->id_tipeKamar);
        $this->assertSame(1200000.0, $data['peer']->fresh()->tarif);
        $this->assertSame('2000000.00', app(HousingRateService::class)->amount($data['peer']->id_gedung, $data['peer']->id_tipeKamar, 'mahasiswa', 'tahun'));
        $this->assertSame('1200000.00', TarifHunian::where('kategori_tarif', 'umum')->sole()->nominal);
        $this->assertSame('1000000.00', $bill->fresh()->jumlah);
        $this->assertSame('123000.00', $unpaid->fresh()->jumlah);
        $this->assertEquals($before, $reg->fresh()->getAttributes());
        $existing = app(PembayaranService::class)->terbitkanTagihan($reg);
        $this->assertSame($unpaid->id_pembayaran, $existing->id_pembayaran);
        $this->assertSame('123000.00', $existing->jumlah);
        $fields = $this->fields($data, 2000000);
        $fields['nomor_kamar'] = '103';
        $this->post(route('kamar.store'), $fields)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tipe_kamar', 1);
        $this->assertDatabaseCount('tarif_hunian', 2);
        $this->assertDatabaseCount('kamar', 3);
        $this->get(route('kamar.edit', $data['room']))->assertOk()->assertSee('Kategori Tarif')->assertSee('konfirmasi_perubahan_tarif', false);
    }

    public function test_missing_official_rate_never_uses_another_category_and_catalog_uses_official_minimum(): void
    {
        $data = $this->fixture();
        $service = app(HousingRateService::class);
        $this->assertSame('1000000.00', $service->amount($data['building']->id_gedung, $data['type']->id_tipeKamar, 'mahasiswa', 'tahun'));
        TarifHunian::where('kategori_tarif', 'mahasiswa')->delete();
        try {
            $service->amount($data['building']->id_gedung, $data['type']->id_tipeKamar, 'mahasiswa', 'tahun');
            $this->fail('No category fallback is permitted.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('belum tersedia', $e->getMessage());
        }
        $this->assertSame(1200000.0, $data['room']->fresh()->tarif);
        TarifHunian::query()->delete();
        $this->assertNull($service->minimum($data['room']));
        $this->assertSame(0.0, $data['room']->fresh()->tarif);
    }

    public function test_small_seeder_fixture_is_idempotent_and_preserves_existing_type_ids_and_paid_amounts(): void
    {
        $data = $this->fixture();
        $id = $data['type']->id_tipeKamar;
        $source = new class($data['building']) extends WorkbookSeedData
        {
            public function __construct(private Gedung $building) {}

            public function rows(string $table): array
            {
                return match ($table) {
                    'tipe_kamar' => [['konfigurasi_ref' => 'fixture-type', 'gedung_ref' => 'Fixture', 'nama_tipe' => 'Standar', 'kapasitas' => 2, 'satuan_tarif' => 'tahun', 'deskripsi' => null, 'tarif' => 999999]],
                    'tarif_hunian' => [['gedung_ref' => 'Fixture', 'konfigurasi_ref' => 'fixture-type', 'kategori_tarif' => 'mahasiswa', 'satuan_tarif' => 'tahun_orang', 'nominal' => 1000000]],
                    default => [],
                };
            }

            public function id(string $table, string $reference): int
            {
                return $this->building->id_gedung;
            }
        };
        (new TipeKamarSeeder)->run($source);
        (new TarifHunianSeeder)->run($source);
        (new TipeKamarSeeder)->run($source);
        (new TarifHunianSeeder)->run($source);
        $this->assertDatabaseCount('tipe_kamar', 1);
        $this->assertSame($id, TipeKamar::sole()->id_tipeKamar);
        $this->assertDatabaseCount('tarif_hunian', 2);
        $this->assertSame('1000000.00',TarifHunian::where('kategori_tarif','mahasiswa')->sole()->nominal);
        $this->assertFalse(Schema::hasColumn('tipe_kamar','tarif'));
    }
}
