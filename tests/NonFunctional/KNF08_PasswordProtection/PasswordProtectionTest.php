<?php
namespace Tests\NonFunctional\KNF08_PasswordProtection;

use App\Models\{Pengguna, Role};
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\NonFunctional\Support\{NonFunctionalTestCase, Registry, Fixtures};

class PasswordProtectionTest extends NonFunctionalTestCase
{
    public static function cases(): array { return Registry::cases('KNF08'); }

    #[DataProvider('cases')]
    public function test_password_protection(array $case): void
    {
        $id = $case['id']; $kind = $case['group'];
        $password = Fixtures::PASSWORD;
        if (in_array($kind, ['register', 'validation'])) {
            $input = ['name' => 'Client Registrasi KNF', 'identity_number' => '0012345678901234', 'applicant_category' => 'reguler',
                'email' => 'knf_register@example.test', 'phone' => '081234567890', 'password' => $kind === 'validation' ? 'short' : $password,
                'password_confirmation' => $kind === 'validation' ? 'short' : $password];
            $response = $this->post('/register', $input);
            $user = Pengguna::where('email', $input['email'])->first();
            $this->evidence($id, ['actual_http' => $response->status(), 'account_created' => $user !== null,
                'plaintext_equal' => $user ? $user->getRawOriginal('password') === $password : null,
                'hash_check' => $user ? Hash::check($password, $user->password) : null, 'password_and_hash' => '[DISAMARKAN]']);
            if ($kind === 'validation') { $response->assertSessionHasErrors('password'); $this->assertNull($user); }
            else { $response->assertRedirect(route('login')); $this->assertNotNull($user); $this->assertNotSame($password, $user->password); $this->assertTrue(Hash::check($password, $user->password)); }
            return;
        }
        if ($kind === 'employee') {
            $admin = Fixtures::user('Admin Layanan', 'admin');
            $response = $this->actingAs($admin)->postJson(route('accounts.store'), ['nama_lengkap' => 'Petugas KNF', 'email' => 'knf_employee@example.test',
                'username' => 'knf_employee', 'id_role' => Role::where('nama_role', 'GO')->value('id_role'), 'status_aktif' => 1,
                'password' => $password, 'password_confirmation' => $password]);
            $user = Pengguna::where('username', 'knf_employee')->first();
            $this->evidence($id, ['actual_http' => $response->status(), 'hash_check' => $user ? Hash::check($password, $user->password) : false,
                'plaintext_equal' => $user?->password === $password, 'password_and_hash' => '[DISAMARKAN]']);
            $response->assertCreated(); $this->assertTrue(Hash::check($password, $user->password)); $this->assertNotSame($password, $user->password);
            return;
        }
        $user = Fixtures::user('Client', 'password');
        switch ($kind) {
            case 'algorithm':
                $info = password_get_info($user->password);
                $this->evidence($id, ['algorithm' => $info['algoName'], 'cost' => $info['options']['cost'], 'configured_cost' => (int) config('hashing.bcrypt.rounds')]);
                $this->assertSame('bcrypt', $info['algoName']); $this->assertSame((int) config('hashing.bcrypt.rounds'), $info['options']['cost']);
                break;
            case 'salt':
                $other = Fixtures::user('Client', 'same_password');
                $this->evidence($id, ['hashes_different' => $user->password !== $other->password, 'first_check' => Hash::check($password, $user->password), 'second_check' => Hash::check($password, $other->password)]);
                $this->assertNotSame($user->password, $other->password); $this->assertTrue(Hash::check($password, $other->password));
                break;
            case 'change': case 'login_old':
                $new = 'KnfChanged2026!';
                $response = $this->actingAs($user)->put(route('profile.update'), ['nama_lengkap' => $user->nama_lengkap, 'username' => $user->username,
                    'email' => $user->email, 'current_password' => $password, 'password' => $new, 'password_confirmation' => $new]);
                $fresh = $user->fresh(); $observation = ['actual_http' => $response->status(), 'new_hash_check' => Hash::check($new, $fresh->password), 'old_hash_check' => Hash::check($password, $fresh->password)];
                $response->assertSessionHasNoErrors();
                if ($kind === 'login_old') {
                    auth()->logout(); $this->app['auth']->forgetGuards();
                    $oldResponse = $this->post('/login', ['email' => $user->email, 'password' => $password]);
                    $observation['old_login_authenticated'] = auth()->check();
                    $oldResponse->assertSessionHasErrors('email'); $this->assertGuest();
                    $this->post('/login', ['email' => $user->email, 'password' => $new])->assertRedirect();
                    $observation['new_login_authenticated'] = auth()->check(); $this->assertAuthenticated();
                }
                $this->evidence($id, $observation); $this->assertTrue($observation['new_hash_check']); $this->assertFalse($observation['old_hash_check']);
                break;
            case 'login_correct': case 'login_wrong':
                $response = $this->post('/login', ['email' => $user->email, 'password' => $kind === 'login_correct' ? $password : 'WrongKnf2026!']);
                $this->evidence($id, ['actual_http' => $response->status(), 'authenticated' => auth()->check()]);
                if ($kind === 'login_correct') { $response->assertRedirect(route('pendaftaran.create')); $this->assertAuthenticated(); }
                else { $response->assertSessionHasErrors('email'); $this->assertGuest(); }
                break;
            case 'hash_wrong':
                $result = Hash::check('WrongKnf2026!', $user->password);
                $this->evidence($id, ['hash_check_wrong_password' => $result]); $this->assertFalse($result);
                break;
        }
    }
}
