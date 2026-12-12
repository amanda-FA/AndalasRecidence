<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePimpinanAccess;
use App\Models\Pengguna;
use App\Models\Role;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class PimpinanAccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'Pimpinan'): Pengguna
    {
        $number = Pengguna::count() + 1;

        return Pengguna::create([
            'id_role' => Role::firstOrCreate(['nama_role' => $role])->id_role,
            'nama_lengkap' => $role.' Uji',
            'username' => 'access'.$number,
            'email' => 'access'.$number.'@example.test',
            'password' => 'Password123!',
            'status_aktif' => true,
        ]);
    }

    public function test_pimpinan_can_view_all_three_dashboards_and_apply_filters(): void
    {
        $this->actingAs($this->user());
        $this->get(route('dashboard.okupansi', ['klaster' => 'putra', 'periode' => 'all']))
            ->assertOk()->assertViewIs('dashboard.index');
        $this->get(route('dashboard.keuangan', ['bank' => 'bni', 'q' => 'Client Uji']))
            ->assertOk()->assertViewIs('dashboard.keuangan');
        $this->get(route('pimpinan.kinerja-teknisi.index', [
            'periode' => 'semua', 'status_beban' => 'semua', 'search' => 'Teknisi',
        ]))->assertOk()->assertViewIs('pimpinan.kinerja-teknisi');
    }

    public function test_pimpinan_can_export_occupancy_and_read_technician_details(): void
    {
        $technician = $this->user('Teknisi');
        $this->actingAs($this->user());
        $this->get(route('dashboard.okupansi.pdf', ['klaster' => 'putri', 'periode' => 'all']))
            ->assertOk()->assertViewIs('dashboard.pdf');
        $this->get(route('dashboard.okupansi.csv', ['klaster' => 'putri', 'periode' => 'all']))
            ->assertOk()->assertDownload();
        $this->getJson(route('pimpinan.kinerja-teknisi.show', $technician->id_pengguna))
            ->assertOk()->assertJsonStructure(['data']);
    }

    public function test_pimpinan_sidebar_has_exactly_three_main_links_in_order(): void
    {
        $this->actingAs($this->user());
        $html = $this->get(route('dashboard.okupansi'))->assertOk()->getContent();
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//aside[@id="app-sidebar"]//nav//a');
        $urls = [];
        foreach ($links as $link) {
            $urls[] = $link->getAttribute('href');
        }
        $this->assertSame([
            route('dashboard.okupansi'), route('dashboard.keuangan'), route('pimpinan.kinerja-teknisi.index'),
        ], $urls);
        $this->assertStringContainsString('Dashboard Okupansi', $links->item(0)->textContent);
        $this->assertStringContainsString('Dashboard Keuangan', $links->item(1)->textContent);
        $this->assertStringContainsString('Kinerja Teknisi', $links->item(2)->textContent);
        $this->assertSame(1, $xpath->query('//aside[@id="app-sidebar"]//*[@data-logout]')->length);
    }

    public function test_pimpinan_is_forbidden_from_every_registered_operational_endpoint(): void
    {
        $this->actingAs($this->user());
        // Independent inventory of the existing reports and shared account features.
        $allowed = [
            'dashboard.okupansi', 'dashboard.okupansi.pdf', 'dashboard.okupansi.csv',
            'dashboard.keuangan', 'pimpinan.kinerja-teknisi.index', 'pimpinan.kinerja-teknisi.show',
            'portal', 'profile.edit', 'profile.update', 'logout',
        ];
        $checked = [];
        foreach (app('router')->getRoutes() as $route) {
            if (! in_array('auth', $route->gatherMiddleware(), true)
                || in_array($route->getName(), $allowed, true)) {
                continue;
            }
            $parameters = [];
            foreach ($route->parameterNames() as $name) {
                // Missing records deliberately verify authorization precedes binding.
                $parameters[$name] = $name === 'type' ? 'checkout' : 999999999;
            }
            $url = route($route->getName(), $parameters);
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->json($method, $url)->assertForbidden();
                $checked[] = $route->getName();
            }
        }
        foreach (['accounts.store', 'accounts.update', 'accounts.destroy', 'pilihan-fasilitas.store',
            'gedung.index', 'go.dashboard', 'teknisi.kerusakan.index', 'pendaftaran.create',
            'checkout.letter', 'inspection.photo', 'payment-letter.show', 'repair.initial-photo'] as $name) {
            $this->assertContains($name, $checked);
        }
    }

    public function test_pimpinan_cannot_mutate_existing_employee_accounts_or_add_facilities(): void
    {
        $employee = $this->user('Teknisi');
        $this->actingAs($this->user());
        $payload = [
            'nama_lengkap' => 'Tidak Diizinkan', 'username' => 'blocked', 'email' => 'blocked@example.test',
            'id_role' => $employee->id_role, 'status_aktif' => 1,
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ];
        $this->postJson(route('accounts.store'), $payload)->assertForbidden();
        $this->putJson(route('accounts.update', $employee), $payload)->assertForbidden();
        $this->deleteJson(route('accounts.destroy', $employee))->assertForbidden();
        $this->postJson(route('pilihan-fasilitas.store'), [
            'nama_fasilitas' => 'Kipas Uji', 'lingkup' => 'gedung',
        ])->assertForbidden();
        $this->assertDatabaseCount('pengguna', 2);
        $this->assertSame('Teknisi Uji', $employee->fresh()->nama_lengkap);
        $this->assertTrue($employee->fresh()->status_aktif);
        $this->assertDatabaseCount('fasilitas', 0);
    }

    public function test_pimpinan_keeps_profile_public_catalog_portal_and_logout_access(): void
    {
        $leader = $this->user();
        $this->actingAs($leader);
        $this->get(route('profile.edit'))->assertOk();
        $this->put(route('profile.update'), [
            'nama_lengkap' => 'Pimpinan Diperbarui', 'username' => $leader->username,
            'email' => $leader->email, 'no_hp' => '081234567890',
        ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
        $this->assertSame('Pimpinan Diperbarui', $leader->fresh()->nama_lengkap);
        $this->get(route('hunian.index'))->assertOk();
        $this->get(route('portal'))->assertRedirect(route('dashboard.okupansi'));
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_operational_roles_keep_their_own_pages_and_shared_profile(): void
    {
        foreach ([
            'Admin Layanan' => 'accounts.index', 'Fasilitator' => 'gedung.index',
            'GO' => 'go.dashboard', 'General Officer' => 'go.dashboard',
            'Teknisi' => 'teknisi.kerusakan.index',
        ] as $role => $route) {
            $this->actingAs($this->user($role))->get(route($route))->assertOk();
            $this->get(route('profile.edit'))->assertOk();
            $this->get(route('dashboard.okupansi'))->assertForbidden();
        }
    }

    public function test_pimpinan_guard_does_not_restrict_other_roles_or_guests(): void
    {
        foreach ([null, 'Admin Layanan', 'Fasilitator', 'GO', 'General Officer', 'Teknisi', 'Client'] as $role) {
            $request = Request::create('/checkout', 'POST');
            $request->setRouteResolver(fn () => (new Route('POST', '/checkout', fn () => null))->name('checkout.store'));
            $user = $role ? $this->user($role) : null;
            $request->setUserResolver(fn () => $user);
            $response = (new EnsurePimpinanAccess)->handle($request, fn () => new Response('', 204));
            $this->assertSame(204, $response->getStatusCode());
        }
    }
}
