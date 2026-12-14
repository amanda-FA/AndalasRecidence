<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Fasilitas;
use App\Models\JenisClient;
use App\Models\LaporanKerusakan;
use App\Models\Pengguna;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'Client'): Pengguna
    {
        $number = Pengguna::count() + 1;

        return Pengguna::create(['id_role' => Role::firstOrCreate(['nama_role' => $role])->id_role, 'nama_lengkap' => 'Pengguna '.$number, 'username' => 'user'.$number, 'email' => 'user'.$number.'@example.test', 'password' => 'Password123!', 'status_aktif' => true]);
    }

    public function test_registration_validates_digits_and_phone_length_and_preserves_leading_zeroes(): void
    {
        $data = ['applicant_category' => 'guest', 'name' => 'Pendaftar', 'email' => 'register@example.test', 'identity_number' => '00123456789', 'phone' => '081234567890', 'password' => 'Password123!', 'password_confirmation' => 'Password123!'];
        foreach (['0812abc78901', '+628123456789', '0812-34567890', '0812345678', '08123456789012', '０８１２３４５６７８９'] as $phone) {
            $this->postJson('/register', array_replace($data, ['phone' => $phone]))->assertUnprocessable()->assertJsonValidationErrors('phone');
        }
        foreach (['123abc', '12-34', '1e10'] as $identity) {
            $this->postJson('/register', array_replace($data, ['identity_number' => $identity]))->assertUnprocessable()->assertJsonValidationErrors('identity_number');
        }
        $this->assertDatabaseCount('pengguna', 0);
        foreach (['08123456789', '0812345678901'] as $index => $phone) {
            $this->post('/register', array_replace($data, ['email' => 'register'.$index.'@example.test', 'phone' => $phone]))->assertSessionHasNoErrors()->assertRedirect(route('login'));
            $user = Pengguna::where('email', 'register'.$index.'@example.test')->sole();
            $this->assertSame($phone, $user->no_hp);
            $this->assertSame('00123456789', $user->client->nomor_identitas);
        }
    }

    public function test_all_actors_can_edit_their_own_profile_but_cannot_change_access(): void
    {
        foreach (['Client', 'Admin Layanan', 'Fasilitator', 'GO', 'Teknisi', 'Pimpinan'] as $index => $role) {
            $user = $this->user($role);
            $data = ['nama_lengkap' => 'Nama Baru '.$index, 'username' => 'updated'.$index, 'email' => 'updated'.$index.'@example.test', 'no_hp' => '081234567890'];
            $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Pengaturan Profil')->assertSee('Konfirmasi Keluar')->assertDontSee('Profil Petugas');
            $this->putJson(route('profile.update'), $data + ['id_role' => $this->user('Pimpinan')->id_role])->assertUnprocessable()->assertJsonValidationErrors('id_role');
            $this->put(route('profile.update'), $data)->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
            $this->assertSame($data['email'], $user->fresh()->email);
            $this->assertTrue($user->fresh()->hasRole($role));
            $this->get(route('profile.edit'))->assertSee($data['nama_lengkap'])->assertSee($data['email']);
        }
    }

    public function test_client_profile_saves_client_attributes_and_checks_password_and_duplicate_email(): void
    {
        $user = $this->user();
        $other = $this->user();
        Client::create(['id_pengguna' => $user->id_pengguna, 'id_jenis_client' => JenisClient::create(['jenis' => JenisClient::CATEGORIES['reguler']])->id_jenis_client]);
        $data = ['nama_lengkap' => $user->nama_lengkap, 'username' => $user->username, 'email' => $user->email, 'no_hp' => '081234567890', 'nomor_identitas' => '00123456', 'alamat_asal' => 'Padang', 'jenis_kelamin' => 'perempuan', 'pekerjaan' => 'Mahasiswa'];
        $this->actingAs($user)->putJson(route('profile.update'), array_replace($data, ['email' => $other->email, 'no_hp' => '08abc', 'nomor_identitas' => '12ab']))->assertUnprocessable()->assertJsonValidationErrors(['email', 'no_hp', 'nomor_identitas']);
        $password = ['password' => 'NewPassword123!', 'password_confirmation' => 'NewPassword123!'];
        $this->putJson(route('profile.update'), $data + $password + ['current_password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->put(route('profile.update'), $data + $password + ['current_password' => 'Password123!'])->assertSessionHasNoErrors();
        $this->assertSame('00123456', $user->fresh()->client->nomor_identitas);
        $this->assertSame('Padang', $user->fresh()->client->alamat_asal);
        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
    }

    public function test_only_admin_can_manage_employee_accounts_and_higher_roles_cannot_be_targeted(): void
    {
        $admin = $this->user('Admin Layanan');
        $employee = $this->user('Teknisi');
        $payload = ['nama_lengkap' => 'Karyawan Baru', 'username' => 'karyawan', 'email' => 'karyawan@example.test', 'no_hp' => '081234567890', 'id_role' => $employee->id_role, 'status_aktif' => 1, 'password' => 'Password123!', 'password_confirmation' => 'Password123!'];
        foreach (['Client', 'Teknisi', 'GO', 'Fasilitator', 'Pimpinan'] as $role) {
            $this->actingAs($this->user($role))->getJson(route('accounts.index'))->assertForbidden();
            $this->postJson(route('accounts.store'), $payload)->assertForbidden();
            $this->putJson(route('accounts.update', $employee), $payload)->assertForbidden();
            $this->deleteJson(route('accounts.destroy', $employee))->assertForbidden();
        }
        $this->actingAs($admin)->putJson(route('accounts.update', $admin), $payload)->assertForbidden();
        $this->deleteJson(route('accounts.destroy', $admin))->assertForbidden();
        $this->postJson(route('accounts.store'), array_replace($payload, ['id_role' => $admin->id_role]))->assertUnprocessable()->assertJsonValidationErrors('id_role');
        $this->postJson(route('accounts.store'), $payload)->assertCreated();
        $account = Pengguna::where('email', $payload['email'])->sole();
        $this->assertTrue(Hash::check($payload['password'], $account->password));
        $this->postJson(route('accounts.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors(['email', 'username']);
        $this->getJson(route('accounts.index', ['q' => 'Karyawan Baru', 'role' => 'Teknisi']))->assertOk()->assertJsonPath('html', fn ($html) => str_contains($html, 'Karyawan Baru') && ! str_contains($html, 'user1@example.test'));
        $this->putJson(route('accounts.update', $account), array_replace($payload, ['nama_lengkap' => 'Nama Diperbarui', 'password' => '', 'password_confirmation' => '']))->assertOk();
        $this->assertSame('Nama Diperbarui', $account->fresh()->nama_lengkap);
        $this->assertTrue(Hash::check('Password123!', $account->fresh()->password));
        $this->deleteJson(route('accounts.destroy', $account))->assertOk();
        $this->assertDatabaseHas('pengguna', ['id_pengguna' => $account->id_pengguna, 'status_aktif' => 0]);
        $this->post(route('logout'));
        $this->post('/login', ['email' => $account->email, 'password' => 'Password123!'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($account->fresh())->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_new_employee_accounts_can_log_in_to_their_respective_portals(): void
    {
        $admin = $this->user('Admin Layanan');
        foreach (['Teknisi' => 'teknisi.kerusakan.index', 'GO' => 'go.dashboard', 'Fasilitator' => 'gedung.index'] as $role => $destination) {
            $accountRole = Role::firstOrCreate(['nama_role' => $role]);
            $email = strtolower($role).'baru@example.test';
            $this->actingAs($admin)->postJson(route('accounts.store'), ['nama_lengkap' => $role.' Baru', 'username' => strtolower($role).'baru', 'email' => $email, 'no_hp' => '081234567890', 'id_role' => $accountRole->id_role, 'status_aktif' => 1, 'password' => 'Password123!', 'password_confirmation' => 'Password123!'])->assertCreated();
            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->post(route('login'), ['email' => $email, 'password' => 'Password123!'])->assertRedirect(route($destination));
            $this->assertAuthenticated();
            $this->get(route($destination))->assertOk();
            $this->post(route('logout'));
        }
    }

    public function test_deactivating_an_employee_preserves_their_activity_history(): void
    {
        $admin = $this->user('Admin Layanan');
        $employee = $this->user('GO');
        $building = \App\Models\Gedung::create(['nama_gedung' => 'Activity History', 'jenis_penghuni' => 'putra', 'jumlah_lantai' => 1]);
        $facility = \Tests\Support\FacilityFixture::create(['nama_fasilitas' => 'Lampu', 'kondisi' => 'Rusak Ringan', 'id_gedung' => $building->id_gedung]);
        $report = LaporanKerusakan::create(['id_pengguna' => $employee->id_pengguna, 'id_fasilitas' => $facility->id_fasilitas, 'deskripsi' => 'Lampu perlu diperbaiki', 'tanggal_lapor' => today(), 'status_perbaikan' => 'menunggu']);
        $this->actingAs($admin)->deleteJson(route('accounts.destroy', $employee))->assertOk();
        $this->assertSame($employee->id_pengguna, $report->fresh()->id_pengguna);
        $this->assertSame($employee->nama_lengkap, $report->fresh()->pengguna->nama_lengkap);
        $this->assertFalse($employee->fresh()->status_aktif);
    }
}
