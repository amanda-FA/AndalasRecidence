<?php

namespace Tests\Feature;

use App\Models\{JenisClient, Pengguna, PeriodePendaftaran, Role};
use Database\Seeders\JenisClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RegistrationRevisionTest extends TestCase
{
    use RefreshDatabase;

    private function payload(string $category, string $identity = '2612345678'): array
    {
        return ['name' => 'Pendaftar Revisi', 'applicant_category' => $category,
            'identity_number' => $identity, 'email' => $category.'@example.test',
            'phone' => '081234567890', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'];
    }

    private function period(array $categories = ['reguler', 'kipk']): PeriodePendaftaran
    {
        return PeriodePendaftaran::create(['nama_periode' => 'Periode Revisi', 'tahun_akademik' => '2026/2027',
            'tanggal_buka' => today()->subDay(), 'tanggal_tutup' => today()->addMonth(),
            'status' => 'dibuka', 'kategori_client' => $categories]);
    }

    private function user(string $role): Pengguna
    {
        $n = Pengguna::count() + 1;
        return Pengguna::create(['id_role' => Role::firstOrCreate(['nama_role' => $role])->id_role,
            'nama_lengkap' => 'Penguji '.$n, 'username' => 'revision'.$n, 'email' => 'revision'.$n.'@example.test',
            'password' => 'Password123!', 'status_aktif' => true]);
    }

    public function test_maba_requires_an_open_period_for_its_own_category(): void
    {
        foreach (JenisClient::PERIOD_REQUIRED_CATEGORIES as $category) {
            $this->postJson(route('register'), $this->payload($category))->assertUnprocessable()->assertJsonValidationErrors('applicant_category');
        }
        $this->assertDatabaseCount('pengguna', 0);
        $period = $this->period(['reguler']);
        $this->postJson(route('register'), $this->payload('kipk'))->assertUnprocessable()->assertJsonValidationErrors('applicant_category');
        $period->update(['status' => 'ditutup']);
        $this->postJson(route('register'), $this->payload('reguler'))->assertUnprocessable()->assertJsonValidationErrors('applicant_category');
        $period->update(['status' => 'dibuka', 'tanggal_tutup' => today()->subDay()]);
        $this->postJson(route('register'), $this->payload('reguler'))->assertUnprocessable()->assertJsonValidationErrors('applicant_category');
        $this->assertDatabaseCount('pengguna', 0);
    }

    public function test_maba_nim_must_have_ten_digits_and_the_active_academic_year_prefix(): void
    {
        $this->period();
        foreach (['1234567890', '261234567', '26123456789', '0012345678901234'] as $identity) {
            $this->postJson(route('register'), $this->payload('reguler', $identity))->assertUnprocessable()->assertJsonValidationErrors('identity_number');
        }
        $this->assertDatabaseCount('pengguna', 0);
        $this->post(route('register'), $this->payload('reguler'))->assertSessionHasNoErrors()->assertRedirect(route('login'));
        $this->assertDatabaseHas('client', ['nomor_identitas' => '2612345678']);
    }

    public function test_non_maba_categories_still_register_without_an_open_period(): void
    {
        foreach (['s1_non_maba', 'international_private', 'international_funded', 'guest', 'summer_course'] as $category) {
            $this->post(route('register'), $this->payload($category, '0012345678901234'))->assertSessionHasNoErrors()->assertRedirect(route('login'));
            $client = Pengguna::where('email', $category.'@example.test')->sole()->client;
            $this->assertSame('0012345678901234', $client->nomor_identitas);
            $this->assertSame(JenisClient::CATEGORIES[$category], $client->jenisClient->jenis);
        }
        $this->assertDatabaseCount('client', 5);
    }

    public function test_admin_csv_import_limits_kipk_registration_to_listed_nim(): void
    {
        $admin = $this->user('Admin Layanan');
        $this->actingAs($admin)->postJson(route('periode.store'), [
            'nama_periode' => 'Daftar KIP-K', 'tahun_akademik' => '2026/2027',
            'tanggal_buka' => today()->subDay()->toDateString(), 'tanggal_tutup' => today()->addMonth()->toDateString(),
            'status' => 'dibuka', 'kategori_client' => ['kipk'],
            'dokumen_kipk' => UploadedFile::fake()->createWithContent('penerima.csv', "nim,nama\n2612345678,Peserta Satu\n2612345679,Peserta Dua\n"),
        ])->assertCreated();
        $this->assertDatabaseCount('penerima_kipk_periode', 2);
        Auth::guard('web')->logout();
        $this->postJson(route('register'), $this->payload('kipk', '2612345000'))->assertUnprocessable()->assertJsonValidationErrors('identity_number');
        $this->assertDatabaseMissing('pengguna', ['email' => 'kipk@example.test']);
        $this->post(route('register'), $this->payload('kipk'))->assertSessionHasNoErrors()->assertRedirect(route('login'));
        $this->assertDatabaseHas('client', ['nomor_identitas' => '2612345678', 'status_KIPK' => true]);
    }

    public function test_sample_csv_is_deliverable_only_to_admin_using_the_existing_payload(): void
    {
        $url = route('periode.sample-kipk');
        $this->get($url)->assertRedirect(route('login'));
        foreach (['Client', 'Fasilitator', 'GO', 'Teknisi', 'Pimpinan'] as $role) {
            $this->actingAs($this->user($role))->get($url)->assertForbidden();
        }
        $this->actingAs($this->user('Admin Layanan'))->get($url)->assertOk()->assertDownload('daftar_nim_kipk_dummy.csv');
        $lines = file(resource_path('samples/daftar_nim_kipk_dummy.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertCount(31, $lines);
    }
}
