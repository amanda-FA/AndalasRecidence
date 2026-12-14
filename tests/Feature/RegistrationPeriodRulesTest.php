<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Gedung;
use App\Models\JenisBerkas;
use App\Models\JenisClient;
use App\Models\Kamar;
use App\Models\Pengguna;
use App\Models\PeriodePendaftaran;
use App\Models\Role;
use App\Models\TipeKamar;
use Database\Seeders\JenisBerkasSeeder;
use Database\Seeders\JenisClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegistrationPeriodRulesTest extends TestCase
{
    use RefreshDatabase;

    private Kamar $room;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([JenisClientSeeder::class, JenisBerkasSeeder::class]);
        $type = \Tests\Support\HousingPriceFixture::type(['nama_tipe' => 'Standar', 'kapasitas' => 10, 'tarif' => 1000000]);
        $building = Gedung::create(['nama_gedung' => 'Gedung Pengujian', 'jenis_penghuni' => 'putra', 'jumlah_lantai' => 2]);
        $building->eligibleJenisClients()->sync(JenisClient::pluck('id_jenis_client'));
        $this->room = \Tests\Support\HousingPriceFixture::room(['id_gedung' => $building->id_gedung, 'id_tipeKamar' => $type->id_tipeKamar, 'nomor_kamar' => '101', 'lantai' => 1, 'status_kamar' => 'tersedia']);
    }

    private function user(string $role = 'Client', string $category = 'reguler'): Pengguna
    {
        $number = Pengguna::count() + 1;
        $user = Pengguna::create(['id_role' => Role::firstOrCreate(['nama_role' => $role])->id_role, 'nama_lengkap' => 'Pendaftar '.$number, 'username' => 'perioduser'.$number, 'email' => 'perioduser'.$number.'@example.test', 'password' => 'Password123!', 'status_aktif' => 1]);
        if ($role === 'Client') {
            Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => JenisClient::where('jenis', JenisClient::CATEGORIES[$category])->sole()->id_jenis_client, 'jenis_kelamin' => 'laki-laki', 'nomor_identitas' => '00123456789']);
        }

        return $user;
    }

    private function periodData(array $overrides = []): array
    {
        return array_replace(['nama_periode' => 'Penerimaan Maba', 'tahun_akademik' => '2026/2027', 'tanggal_buka' => today()->subDay()->toDateString(), 'tanggal_tutup' => today()->addMonth()->toDateString(), 'status' => 'dibuka'], $overrides);
    }

    private function application(string $category): array
    {
        $data = ['nomor_identitas' => '00123456789', 'jenis_kelamin' => 'laki-laki', 'alamat_asal' => 'Padang', 'persetujuan' => 1, 'berkas' => [], 'id_jenis_berkas' => []];
        if (! in_array($category, JenisClient::ADMIN_PLACEMENT_CATEGORIES, true)) {
            $data += ['id_gedung' => $this->room->id_gedung, 'id_tipeKamar' => $this->room->id_tipeKamar, 'tanggal_masuk' => today()->toDateString(), 'rencana_keluar' => today()->addMonth()->toDateString()];
        }
        foreach (JenisBerkas::all() as $type) {
            $data['berkas'][$type->id_jenis_berkas] = UploadedFile::fake()->createWithContent('dokumen.png', file_get_contents(public_path('images/logo_andalasresidence.png')));
            $data['id_jenis_berkas'][$type->id_jenis_berkas] = $type->id_jenis_berkas;
        }

        return $data;
    }

    public function test_admin_creates_edits_searches_and_closes_periods_with_academic_year_validation(): void
    {
        $this->actingAs($this->user('Admin Layanan'));
        foreach (['2026', '2026-2027', '2026/2028', '2026/2025'] as $year) {
            $this->postJson(route('periode.store'), $this->periodData(['tahun_akademik' => $year]))->assertUnprocessable()->assertJsonValidationErrors('tahun_akademik');
        }
        $this->postJson(route('periode.store'), $this->periodData(['kategori_client' => ['guest']]))->assertUnprocessable()->assertJsonValidationErrors('kategori_client');
        $this->postJson(route('periode.store'), $this->periodData(['tanggal_tutup' => today()->subDays(2)->toDateString()]))->assertUnprocessable()->assertJsonValidationErrors('tanggal_tutup');
        $this->postJson(route('periode.store'), $this->periodData())->assertCreated();
        $period = PeriodePendaftaran::sole();
        $this->putJson(route('periode.update', $period), $this->periodData(['nama_periode' => 'Periode Diperbarui', 'status' => 'ditutup', 'tahun_akademik' => '2027/2028']))->assertOk();
        $this->assertSame('ditutup', $period->fresh()->status);
        $this->assertTrue($period->fresh()->acceptsCategory('kipk'));
        $this->assertTrue($period->fresh()->acceptsCategory('reguler'));
        $this->get(route('periode.index'))->assertOk()->assertDontSee('name="kategori_client[]"', false);
        $this->getJson(route('periode.index', ['q' => 'Diperbarui']))->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Periode Diperbarui') && str_contains($html, '2027/2028'));
        $this->getJson(route('periode.index', ['q' => 'Tidak Cocok']))->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Tidak ada periode'));
        foreach (['Client', 'Teknisi', 'GO', 'Fasilitator', 'Pimpinan'] as $role) {
            $this->actingAs($this->user($role))->putJson(route('periode.update', $period), $this->periodData())->assertForbidden();
        }
    }

    public function test_both_maba_categories_require_an_open_shared_period_in_range(): void
    {
        foreach (JenisClient::PERIOD_REQUIRED_CATEGORIES as $category) {
            $user = $this->user(category: $category);
            $this->actingAs($user)->get(route('pendaftaran.create'))->assertOk()->assertSee('Saat ini belum terdapat periode pendaftaran yang dibuka untuk kategori Anda.')->assertSee('name="id_periode"', false);
            $this->post(route('pendaftaran.store'), $this->application($category))->assertSessionHasErrors('id_periode');
            foreach ([['status' => 'ditutup'], ['tanggal_buka' => today()->addDay()->toDateString()], ['tanggal_buka' => today()->subMonth()->toDateString(), 'tanggal_tutup' => today()->subDay()->toDateString()]] as $overrides) {
                $period = PeriodePendaftaran::create($this->periodData($overrides));
                $this->post(route('pendaftaran.store'), $this->application($category) + ['id_periode' => $period->id_periode])->assertSessionHasErrors('id_periode');
            }
            $period = PeriodePendaftaran::create($this->periodData());
            $this->post(route('pendaftaran.store'), $this->application($category) + ['id_periode' => $period->id_periode])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('pendaftaran_hunian', ['id_client' => $user->client->id_client, 'id_periode' => $period->id_periode]);
            $this->post(route('pendaftaran.store'), $this->application($category) + ['id_periode' => $period->id_periode])->assertSessionHasErrors('id_periode');
            PeriodePendaftaran::query()->update(['status' => 'ditutup']);
        }
    }

    public function test_all_five_other_categories_register_without_period_and_appear_in_admin_verification_and_client_history(): void
    {
        $admin = $this->user('Admin Layanan');
        $closed = PeriodePendaftaran::create($this->periodData(['status' => 'ditutup']));
        $schedule = ['tanggal_masuk' => today()->toDateString(), 'rencana_keluar' => today()->addMonth()->toDateString(), 'jadwal_kunci_mulai' => today()->format('Y-m-d').'T09:00', 'jadwal_kunci_selesai' => today()->format('Y-m-d').'T12:00', 'lokasi_kunci' => 'Kantor Asrama', 'penanggung_jawab' => 'Petugas', 'kontak_penanggung_jawab' => '081234567890'];
        foreach (array_values(array_diff(array_keys(JenisClient::CATEGORIES), JenisClient::PERIOD_REQUIRED_CATEGORIES)) as $index => $category) {
            if ($index === 2) {
                $closed->delete();
            }
            $this->room = \Tests\Support\HousingPriceFixture::room(['id_gedung' => $this->room->id_gedung, 'id_tipeKamar' => $this->room->id_tipeKamar, 'nomor_kamar' => 'Kamar-'.$index, 'lantai' => 1, 'status_kamar' => 'tersedia']);
            $user = $this->user(category: $category);
            $this->actingAs($user)->get(route('pendaftaran.create'))->assertOk()->assertDontSee('name="id_periode"', false)->assertDontSee('Saat ini belum terdapat periode');
            $payload = $this->application($category);
            if ($index % 2) {
                $payload['id_periode'] = $closed->id_periode;
            }
            $this->post(route('pendaftaran.store'), $payload)->assertSessionHasNoErrors();
            $record = $user->client->pendaftaranHunians()->sole();
            $this->assertNull($record->id_periode);
            $this->get(route('penempatan.index'))->assertOk()->assertSee('Tanpa periode');
            $this->post(route('pendaftaran.store'), $this->application($category))->assertSessionHasErrors('pendaftaran');
            if (!in_array($category, JenisClient::ADMIN_PLACEMENT_CATEGORIES, true)) {
                $this->assertSame('menunggu_pembayaran', $record->fresh()->status_pendaftaran);
                $this->actingAs($admin)->get(route('verifikasi-pendaftaran.index'))->assertOk()->assertDontSee($user->nama_lengkap);
                $invoice = app(\App\Services\PembayaranService::class)->terbitkanTagihan($record);
                $invoice->update(['status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);
                app(\App\Services\PaymentClearanceService::class)->sync($record);
            }
            $this->actingAs($admin)->get(route('verifikasi-pendaftaran.index'))->assertOk()->assertSee($user->nama_lengkap)->assertSee('Tanpa periode');
            $this->get(route('verifikasi-pendaftaran.show', $record))->assertOk()->assertSee('Tanpa periode');
            if (!in_array($category, JenisClient::ADMIN_PLACEMENT_CATEGORIES, true)) {
                $payment = app(\App\Services\PembayaranService::class)->terbitkanTagihan($record);
                $payment->update(['status_pembayaran' => 'lunas', 'tanggal_bayar' => today()]);
            }
            $this->post(route('verifikasi-pendaftaran.assign', $record), $schedule + ['id_kamar' => $this->room->id_kamar, 'id_gedung' => $this->room->id_gedung, 'nomor_bed' => $index + 1])->assertSessionHasNoErrors();
            $this->assertSame('terverifikasi', $record->fresh()->status_pendaftaran);
        }
    }

    public function test_the_same_period_accepts_both_maba_categories_including_opening_and_closing_day(): void
    {
        $period = PeriodePendaftaran::create($this->periodData(['tanggal_buka' => today()->toDateString(), 'tanggal_tutup' => today()->toDateString()]));
        foreach (JenisClient::PERIOD_REQUIRED_CATEGORIES as $category) {
            $user = $this->user(category: $category);
            $this->actingAs($user)->get(route('pendaftaran.create'))->assertOk()->assertSee($period->nama_periode);
            $this->post(route('pendaftaran.store'), $this->application($category) + ['id_periode' => $period->id_periode])->assertSessionHasNoErrors();
            $this->assertDatabaseHas('pendaftaran_hunian', ['id_client' => $user->client->id_client, 'id_periode' => $period->id_periode]);
        }
        $this->assertDatabaseCount('periode_pendaftaran', 1);
        $this->assertDatabaseCount('pendaftaran_hunian', 2);
    }

    public function test_category_override_cannot_change_the_fixed_period_audience(): void
    {
        $this->actingAs($this->user('Admin Layanan'));
        foreach ([[], ['kipk'], ['reguler'], ['guest'], ['kipk', 'reguler']] as $categories) {
            $this->postJson(route('periode.store'), $this->periodData(['kategori_client' => $categories]))->assertUnprocessable()->assertJsonValidationErrors('kategori_client');
        }
        $this->assertDatabaseCount('periode_pendaftaran', 0);
        $this->postJson(route('periode.store'), $this->periodData())->assertCreated();
        $period = PeriodePendaftaran::sole();
        $this->putJson(route('periode.update', $period), $this->periodData(['kategori_client' => ['guest']]))->assertUnprocessable()->assertJsonValidationErrors('kategori_client');
        $this->assertTrue($period->fresh()->acceptsCategory('kipk'));
        $this->assertTrue($period->fresh()->acceptsCategory('reguler'));
        $this->assertFalse($period->fresh()->acceptsCategory('guest'));
        $this->assertSame(0, PeriodePendaftaran::forCategory('guest')->count());
    }

    public function test_maba_cannot_bypass_required_period_by_forging_a_category_in_the_request(): void
    {
        $user = $this->user(category: 'reguler');
        $this->actingAs($user)->post(route('pendaftaran.store'), $this->application('reguler') + ['applicant_category' => 'guest', 'kategori' => 'guest'])->assertSessionHasErrors('id_periode');
        $this->assertDatabaseCount('pendaftaran_hunian', 0);
        $this->assertSame('Maba Lokal NON KIP-K', $user->client->fresh()->jenisClient->jenis);
    }

    public function test_closing_period_immediately_blocks_an_application_from_an_already_open_form(): void
    {
        $period = PeriodePendaftaran::create($this->periodData());
        $user = $this->user(category: 'kipk');
        $this->actingAs($user)->get(route('pendaftaran.create'))->assertSee($period->nama_periode);
        $this->actingAs($this->user('Admin Layanan'))->putJson(route('periode.update', $period), $this->periodData(['status' => 'ditutup']))->assertOk();
        $this->actingAs($user)->post(route('pendaftaran.store'), $this->application('kipk') + ['id_periode' => $period->id_periode])->assertSessionHasErrors('id_periode');
        $this->assertDatabaseCount('pendaftaran_hunian', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
