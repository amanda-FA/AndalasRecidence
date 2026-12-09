<?php
namespace Tests\NonFunctional\KNF02_RolePermission;

use App\Models\{BerkasPendaftaran, JenisBerkas, LaporanKerusakan};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\NonFunctional\Support\{NonFunctionalTestCase, Registry, Fixtures};

class RolePermissionTest extends NonFunctionalTestCase
{
    public static function cases(): array { return Registry::cases('KNF02'); }

    #[DataProvider('cases')]
    public function test_role_permission(array $case): void
    {
        $id = $case['id']; $p = $case['params'];
        switch ($case['group']) {
            case 'spatie':
                $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
                $uses = in_array(\Spatie\Permission\Traits\HasRoles::class, class_uses_recursive(\App\Models\Pengguna::class));
                $middleware = app('router')->getMiddleware()['role'] ?? null;
                $this->evidence($id, ['spatie_installed' => class_exists(\Spatie\Permission\PermissionRegistrar::class),
                    'uses_spatie_has_roles' => $uses, 'middleware' => $middleware, 'expected' => $case['expected']]);
                $this->assertTrue($uses && str_starts_with($middleware ?? '', 'Spatie\\Permission\\'), 'Paket Spatie terpasang, tetapi trait HasRoles dan middleware Spatie tidak digunakan.');
                break;
            case 'access':
                $user = Fixtures::user($p['role'], 'actor');
                $response = $this->actingAs($user)->get(route($p['route']));
                $this->evidence($id, ['role' => $p['role'], 'route' => $p['route'], 'expected_http' => $p['status'], 'actual_http' => $response->status()]);
                $response->assertStatus($p['status']);
                break;
            case 'guest':
                $response = $this->get(route($p['route']));
                $this->evidence($id, ['actual_http' => $response->status(), 'location' => $response->headers->get('Location')]);
                $response->assertRedirect(route('login'));
                break;
            case 'menu':
                $response = $this->actingAs(Fixtures::user($p['role'], 'actor'))->get(route($p['route']));
                preg_match('/<aside\b.*?<\/aside>/s', $response->getContent(), $matches);
                $sidebar = $matches[0] ?? '';
                $visibility = [];
                foreach ($p['homes'] as $route) $visibility[$route] = str_contains($sidebar, route($route));
                $this->evidence($id, ['role' => $p['role'], 'sidebar_present' => $sidebar !== '', 'menu_visibility' => $visibility]);
                $response->assertOk(); $this->assertNotEmpty($sidebar);
                foreach ($visibility as $route => $visible) $this->assertSame($route === $p['route'], $visible, 'Menu '.$route.' untuk '.$p['role']);
                break;
            case 'mutation':
                $employee = Fixtures::user('GO', 'employee');
                $before = $employee->fresh()->getAttributes();
                $actor = Fixtures::user($p['role'], 'actor');
                $uri = $p['method'] === 'POST' ? route('accounts.store') : route('accounts.update', $employee);
                $response = $this->actingAs($actor)->call($p['method'], $uri, ['nama_lengkap' => 'Perubahan tidak sah', 'id_role' => $actor->id_role]);
                $unchanged = $employee->fresh()->getAttributes() === $before;
                $this->evidence($id, ['role' => $p['role'], 'method' => $p['method'], 'actual_http' => $response->status(), 'record_unchanged' => $unchanged]);
                $response->assertForbidden(); $this->assertTrue($unchanged);
                break;
            case 'ownership':
                $owner = Fixtures::user('Client', 'owner'); $other = Fixtures::user('Client', 'other');
                $housing = Fixtures::housing($owner, 'OWN');
                if ($p['kind'] === 'document') {
                    $document = BerkasPendaftaran::create(['id_pendaftaran' => $housing['registration']->id_pendaftaran,
                        'id_jenis_berkas' => JenisBerkas::first()->id_jenis_berkas, 'path_file' => 'knf-private/example.png', 'tanggal_upload' => today()]);
                    $uri = route('pendaftaran.document', [$housing['registration'], $document]);
                } elseif ($p['kind'] === 'letter') {
                    $uri = route('payment-letter.show', $housing['registration']);
                } else {
                    $report = LaporanKerusakan::create(['id_pengguna' => $owner->id_pengguna, 'id_fasilitas' => $housing['facility']->id_fasilitas,
                        'deskripsi' => 'Foto privat KNF', 'foto' => 'knf-private/example.png', 'tanggal_lapor' => today(), 'status_perbaikan' => 'diajukan']);
                    $uri = route('kerusakan.photo', $report);
                }
                $response = $this->actingAs($other)->get($uri);
                $this->evidence($id, ['kind' => $p['kind'], 'different_owners' => $owner->id_pengguna !== $other->id_pengguna, 'actual_http' => $response->status()]);
                $response->assertNotFound();
                break;
            case 'inactive':
                $user = Fixtures::user('Client', 'inactive'); $user->update(['status_aktif' => false]);
                $response = $this->post(route('login'), ['email' => $user->email, 'password' => Fixtures::PASSWORD]);
                $this->evidence($id, ['actual_http' => $response->status(), 'authenticated' => auth()->check(), 'account_active' => false]);
                $response->assertSessionHasErrors('email'); $this->assertGuest();
                break;
            case 'go_alias':
                $response = $this->actingAs(Fixtures::user('General Officer', 'alias'))->get(route('go.dashboard'));
                $this->evidence($id, ['alias' => 'General Officer', 'actual_http' => $response->status()]);
                $response->assertOk();
                break;
        }
    }
}
